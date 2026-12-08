<?php

namespace App\Domains\Tools\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

class BankReconciliationAction
{
    public const MATCH_EXACT = 'exact_match';

    public const MATCH_TOLERANCE = 'date_tolerance';

    public const MATCH_BATCH = 'batch_match';

    public const MATCH_MANUAL = 'manual_match';

    private const MAX_BATCH_NODES = 6000;

    /**
     * Run the deterministic 4-Pass CPA Bank Reconciliation Engine separating Inflows and Outflows,
     * classifying all unmatched items into the 5 CPA reconciliation buckets, and computing the
     * complete two-sided Reconciliation Proof.
     *
     * @param  array<string, mixed>  $systemData
     * @param  array<string, mixed>  $bankData
     * @return array<string, mixed>
     */
    public function execute(array $systemData, array $bankData): array
    {
        $sysInflows = [];
        $sysOutflows = [];
        foreach ($systemData['transactions'] ?? [] as $row) {
            if (($row['direction'] ?? '') === 'inflow') {
                $sysInflows[] = $row;
            } else {
                $sysOutflows[] = $row;
            }
        }

        $bankInflows = [];
        $bankOutflows = [];
        foreach ($bankData['transactions'] ?? [] as $row) {
            if (($row['direction'] ?? '') === 'inflow') {
                $bankInflows[] = $row;
            } else {
                $bankOutflows[] = $row;
            }
        }

        $inflowResult = $this->reconcileDirection($sysInflows, $bankInflows, 'inflow');
        $outflowResult = $this->reconcileDirection($sysOutflows, $bankOutflows, 'outflow');

        $matched = array_merge($inflowResult['matched'], $outflowResult['matched']);
        usort($matched, function (array $a, array $b): int {
            $dateCmp = strcmp((string) ($a['date'] ?? ''), (string) ($b['date'] ?? ''));

            return $dateCmp !== 0 ? $dateCmp : strcmp((string) ($a['id'] ?? ''), (string) ($b['id'] ?? ''));
        });

        // Pass 4: Classify every remaining unmatched row into the 5 standard CPA buckets
        $depositsInTransit = array_values($inflowResult['unmatched_system']);
        $outstandingPayments = array_values($outflowResult['unmatched_system']);
        $unrecordedBankCredits = array_values($inflowResult['unmatched_bank']);

        $unrecordedBankFees = [];
        $unrecordedBankDebits = [];
        foreach ($outflowResult['unmatched_bank'] as $bankRow) {
            if (! empty($bankRow['is_bank_fee_or_commission'])) {
                $unrecordedBankFees[] = $bankRow;
            } else {
                $unrecordedBankDebits[] = $bankRow;
            }
        }

        $unmatched = [
            'deposits_in_transit' => $depositsInTransit,
            'outstanding_payments' => $outstandingPayments,
            'unrecorded_bank_fees' => $unrecordedBankFees,
            'unrecorded_bank_debits' => $unrecordedBankDebits,
            'unrecorded_bank_credits' => $unrecordedBankCredits,
        ];

        $proof = self::computeProof(
            systemOpening: (float) ($systemData['opening_balance'] ?? 0.0),
            systemEnding: (float) ($systemData['ending_balance'] ?? 0.0),
            bankOpening: (float) ($bankData['opening_balance'] ?? 0.0),
            bankEnding: (float) ($bankData['ending_balance'] ?? 0.0),
            unmatched: $unmatched,
        );

        $pass1Count = $inflowResult['counts']['pass1'] + $outflowResult['counts']['pass1'];
        $pass2Count = $inflowResult['counts']['pass2'] + $outflowResult['counts']['pass2'];
        $pass3Count = $inflowResult['counts']['pass3'] + $outflowResult['counts']['pass3'];

        $stats = [
            'system_rows_count' => count($systemData['transactions'] ?? []),
            'bank_rows_count' => count($bankData['transactions'] ?? []),
            'matched_groups_count' => count($matched),
            'pass1_exact_count' => $pass1Count,
            'pass2_tolerance_count' => $pass2Count,
            'pass3_batch_count' => $pass3Count,
            'manual_match_count' => 0,
            'unmatched_total_count' => count($depositsInTransit)
                + count($outstandingPayments)
                + count($unrecordedBankFees)
                + count($unrecordedBankDebits)
                + count($unrecordedBankCredits),
        ];

        $meta = [
            'bank_format' => $bankData['statement_format'] ?? null,
            'bank_format_label' => $bankData['statement_format_label'] ?? null,
            'system_format_label' => $systemData['statement_format_label'] ?? null,
            'bank_date_swaps_fixed' => (int) ($bankData['date_swaps_fixed'] ?? 0),
            'system_date_swaps_fixed' => (int) ($systemData['date_swaps_fixed'] ?? 0),
            'system_date_from' => $systemData['date_from'] ?? null,
            'system_date_to' => $systemData['date_to'] ?? null,
            'bank_date_from' => $bankData['date_from'] ?? null,
            'bank_date_to' => $bankData['date_to'] ?? null,
            'system_total_inflows' => round((float) ($systemData['total_inflows'] ?? 0.0), 2),
            'system_total_outflows' => round((float) ($systemData['total_outflows'] ?? 0.0), 2),
            'bank_total_inflows' => round((float) ($bankData['total_inflows'] ?? 0.0), 2),
            'bank_total_outflows' => round((float) ($bankData['total_outflows'] ?? 0.0), 2),
        ];

        Log::info('Executed 4-Pass CPA bank reconciliation.', [
            'bank_format' => $meta['bank_format'],
            'bank_date_swaps_fixed' => $meta['bank_date_swaps_fixed'],
            'system_date_swaps_fixed' => $meta['system_date_swaps_fixed'],
            'system_rows' => $stats['system_rows_count'],
            'bank_rows' => $stats['bank_rows_count'],
            'pass1_exact' => $pass1Count,
            'pass2_tolerance' => $pass2Count,
            'pass3_batch' => $pass3Count,
            'deposits_in_transit' => count($depositsInTransit),
            'outstanding_payments' => count($outstandingPayments),
            'unrecorded_bank_fees' => count($unrecordedBankFees),
            'unrecorded_bank_debits' => count($unrecordedBankDebits),
            'unrecorded_bank_credits' => count($unrecordedBankCredits),
            'opening_balance_diff' => $proof['opening_balance_diff'],
            'adjusted_bank_balance' => $proof['adjusted_bank_balance'],
            'adjusted_book_balance' => $proof['adjusted_book_balance'],
            'net_variance' => $proof['net_variance'],
        ]);

        return [
            'meta' => $meta,
            'stats' => $stats,
            'proof' => $proof,
            'matched' => $matched,
            'unmatched' => $unmatched,
        ];
    }

    /**
     * Compute the formal two-sided CPA Bank Reconciliation Proof.
     *
     * @param  array<string, array<int, array<string, mixed>>>  $unmatched
     * @return array<string, mixed>
     */
    public static function computeProof(
        float $systemOpening,
        float $systemEnding,
        float $bankOpening,
        float $bankEnding,
        array $unmatched,
    ): array {
        $ditTotal = self::sumAmounts($unmatched['deposits_in_transit'] ?? []);
        $outPayTotal = self::sumAmounts($unmatched['outstanding_payments'] ?? []);
        $feesTotal = self::sumAmounts($unmatched['unrecorded_bank_fees'] ?? []);
        $debitsTotal = self::sumAmounts($unmatched['unrecorded_bank_debits'] ?? []);
        $creditsTotal = self::sumAmounts($unmatched['unrecorded_bank_credits'] ?? []);

        $openingDiff = round($bankOpening - $systemOpening, 2);
        $hasOpeningMismatch = abs($openingDiff) >= 0.01;

        // Side A: Adjusted Bank Balance = Ending Bank + Deposits in Transit - Outstanding Payments
        $adjustedBank = round($bankEnding + $ditTotal - $outPayTotal, 2);

        // Side B: Adjusted Book Balance = Ending Book + Unrecorded Bank Credits - (Unrecorded Bank Fees + Debits)
        $totalBookDeductions = round($feesTotal + $debitsTotal, 2);
        $adjustedBook = round($systemEnding + $creditsTotal - $totalBookDeductions, 2);

        $netVariance = round($adjustedBank - $adjustedBook, 2);

        return [
            'system_opening_balance' => round($systemOpening, 2),
            'bank_opening_balance' => round($bankOpening, 2),
            'opening_balance_diff' => $openingDiff,
            'has_opening_mismatch' => $hasOpeningMismatch,
            'system_ending_balance' => round($systemEnding, 2),
            'bank_ending_balance' => round($bankEnding, 2),
            'deposits_in_transit_total' => $ditTotal,
            'outstanding_payments_total' => $outPayTotal,
            'unrecorded_bank_fees_total' => $feesTotal,
            'unrecorded_bank_debits_total' => $debitsTotal,
            'unrecorded_bank_deductions_total' => $totalBookDeductions,
            'unrecorded_bank_credits_total' => $creditsTotal,
            'adjusted_bank_balance' => $adjustedBank,
            'adjusted_book_balance' => $adjustedBook,
            'net_variance' => $netVariance,
            'is_reconciled' => abs($netVariance) < 0.01 && ! $hasOpeningMismatch,
        ];
    }

    /**
     * Run Passes 1, 2, and 3 on a single direction pool (inflow or outflow).
     *
     * @param  array<int, array<string, mixed>>  $sysRows
     * @param  array<int, array<string, mixed>>  $bankRows
     * @return array<string, mixed>
     */
    private function reconcileDirection(array $sysRows, array $bankRows, string $direction): array
    {
        $sortFn = static function (array $a, array $b): int {
            $d = strcmp((string) $a['date'], (string) $b['date']);

            return $d !== 0 ? $d : ((int) ($a['row_number'] ?? 0) <=> (int) ($b['row_number'] ?? 0));
        };

        usort($sysRows, $sortFn);
        usort($bankRows, $sortFn);

        $sysCount = count($sysRows);
        $bankCount = count($bankRows);

        $sysCents = [];
        $sysDays = [];
        $sysMatched = array_fill(0, $sysCount, false);
        foreach ($sysRows as $i => $row) {
            $sysCents[$i] = $this->toCents((float) $row['amount']);
            $sysDays[$i] = $this->toEpochDay((string) $row['date']);
        }

        $bankCents = [];
        $bankDays = [];
        $bankMatched = array_fill(0, $bankCount, false);
        foreach ($bankRows as $j => $row) {
            $bankCents[$j] = $this->toCents((float) $row['amount']);
            $bankDays[$j] = $this->toEpochDay((string) $row['date']);
        }

        $matched = [];
        $pass1Count = 0;
        $pass2Count = 0;
        $pass3Count = 0;
        $groupSeq = 1;

        // ── PASS 1: Exact 1-to-1 Match (identical amount & exact same date) ──
        // Prioritize matching 8-digit POS terminal ID or reference number before falling back to FIFO.
        $exactBankIndex = [];
        for ($j = 0; $j < $bankCount; $j++) {
            $key = $bankDays[$j].'|'.$bankCents[$j];
            $exactBankIndex[$key][] = $j;
        }

        // Pass 1a: Exact (date, cents) + matching 8-digit POS terminal ID
        for ($i = 0; $i < $sysCount; $i++) {
            $sysTerm = trim((string) ($sysRows[$i]['device_number'] ?? ''));
            if ($sysTerm === '') {
                continue;
            }
            $key = $sysDays[$i].'|'.$sysCents[$i];
            if (! isset($exactBankIndex[$key])) {
                continue;
            }

            foreach ($exactBankIndex[$key] as $j) {
                if ($bankMatched[$j]) {
                    continue;
                }
                if (trim((string) ($bankRows[$j]['device_number'] ?? '')) === $sysTerm) {
                    $sysMatched[$i] = true;
                    $bankMatched[$j] = true;
                    $pass1Count++;

                    $matched[] = $this->buildMatchGroup(
                        id: "{$direction}_p1_".$groupSeq++,
                        matchType: self::MATCH_EXACT,
                        matchLabel: "مطابقة تامة بالجهاز ({$sysTerm})",
                        direction: $direction,
                        systemRows: [$sysRows[$i]],
                        bankRows: [$bankRows[$j]],
                        dateDiff: 0,
                    );
                    break;
                }
            }
        }

        // Pass 1b: Exact (date, cents) + matching normalized reference number
        for ($i = 0; $i < $sysCount; $i++) {
            if ($sysMatched[$i]) {
                continue;
            }
            $sysRef = $this->normalizeRefKey((string) ($sysRows[$i]['reference'] ?? ''));
            if ($sysRef === '') {
                continue;
            }
            $key = $sysDays[$i].'|'.$sysCents[$i];
            if (! isset($exactBankIndex[$key])) {
                continue;
            }

            foreach ($exactBankIndex[$key] as $j) {
                if ($bankMatched[$j]) {
                    continue;
                }
                $bnkRef = $this->normalizeRefKey((string) ($bankRows[$j]['reference'] ?? ''));
                if ($bnkRef !== '' && $bnkRef === $sysRef) {
                    $sysMatched[$i] = true;
                    $bankMatched[$j] = true;
                    $pass1Count++;

                    $matched[] = $this->buildMatchGroup(
                        id: "{$direction}_p1_".$groupSeq++,
                        matchType: self::MATCH_EXACT,
                        matchLabel: "مطابقة تامة بالمرجع ({$sysRef})",
                        direction: $direction,
                        systemRows: [$sysRows[$i]],
                        bankRows: [$bankRows[$j]],
                        dateDiff: 0,
                    );
                    break;
                }
            }
        }

        // Pass 1c: Remaining exact (date, cents) chronological FIFO
        for ($i = 0; $i < $sysCount; $i++) {
            if ($sysMatched[$i]) {
                continue;
            }
            $key = $sysDays[$i].'|'.$sysCents[$i];
            if (! isset($exactBankIndex[$key])) {
                continue;
            }

            foreach ($exactBankIndex[$key] as $j) {
                if ($bankMatched[$j]) {
                    continue;
                }
                $sysMatched[$i] = true;
                $bankMatched[$j] = true;
                $pass1Count++;

                $matched[] = $this->buildMatchGroup(
                    id: "{$direction}_p1_".$groupSeq++,
                    matchType: self::MATCH_EXACT,
                    matchLabel: 'مطابقة تامة (نفس اليوم)',
                    direction: $direction,
                    systemRows: [$sysRows[$i]],
                    bankRows: [$bankRows[$j]],
                    dateDiff: 0,
                );
                break;
            }
        }

        // ── PASS 2: Settlement Lag / Date-Tolerance Match (±1, ±2, ±3, then ±4 days) ──
        $bankByCents = [];
        for ($j = 0; $j < $bankCount; $j++) {
            if (! $bankMatched[$j]) {
                $bankByCents[$bankCents[$j]][] = $j;
            }
        }

        for ($tol = 1; $tol <= 4; $tol++) {
            for ($i = 0; $i < $sysCount; $i++) {
                if ($sysMatched[$i]) {
                    continue;
                }
                $cents = $sysCents[$i];
                if (! isset($bankByCents[$cents])) {
                    continue;
                }

                foreach ($bankByCents[$cents] as $j) {
                    if ($bankMatched[$j]) {
                        continue;
                    }
                    $diff = abs($bankDays[$j] - $sysDays[$i]);
                    if ($diff === $tol) {
                        $sysMatched[$i] = true;
                        $bankMatched[$j] = true;
                        $pass2Count++;

                        $matched[] = $this->buildMatchGroup(
                            id: "{$direction}_p2_".$groupSeq++,
                            matchType: self::MATCH_TOLERANCE,
                            matchLabel: "مطابقة بفارق تاريخ (±{$diff} يوم)",
                            direction: $direction,
                            systemRows: [$sysRows[$i]],
                            bankRows: [$bankRows[$j]],
                            dateDiff: $diff,
                        );
                        break;
                    }
                }
            }
        }

        // ── PASS 3: Many-to-One Batch Match (1 Onyx line === sum of >=2 Bank rows within ±1 day) ──
        for ($i = 0; $i < $sysCount; $i++) {
            if ($sysMatched[$i]) {
                continue;
            }
            $target = $sysCents[$i];
            $targetDay = $sysDays[$i];

            $sameDayCandidates = [];
            $nearCandidates = [];

            for ($j = 0; $j < $bankCount; $j++) {
                if ($bankMatched[$j] || $bankCents[$j] >= $target) {
                    continue;
                }
                $diff = abs($bankDays[$j] - $targetDay);
                if ($diff <= 1) {
                    $item = [
                        'idx' => $j,
                        'cents' => $bankCents[$j],
                        'diff' => $diff,
                    ];
                    $nearCandidates[] = $item;
                    if ($diff === 0) {
                        $sameDayCandidates[] = $item;
                    }
                }
            }

            if (count($nearCandidates) < 2) {
                continue;
            }

            $chosenIndices = $this->findBatchMatch($sameDayCandidates, $nearCandidates, $target);
            if ($chosenIndices === null) {
                continue;
            }

            $sysMatched[$i] = true;
            $batchBankRows = [];
            $maxDiff = 0;

            foreach ($chosenIndices as $j) {
                $bankMatched[$j] = true;
                $batchBankRows[] = $bankRows[$j];
                $maxDiff = max($maxDiff, abs($bankDays[$j] - $targetDay));
            }

            $pass3Count++;
            $matched[] = $this->buildMatchGroup(
                id: "{$direction}_p3_".$groupSeq++,
                matchType: self::MATCH_BATCH,
                matchLabel: 'مطابقة مجمّعة (Batch · '.count($batchBankRows).' حركات بنكية)',
                direction: $direction,
                systemRows: [$sysRows[$i]],
                bankRows: $batchBankRows,
                dateDiff: $maxDiff,
            );
        }

        $unmatchedSystem = [];
        for ($i = 0; $i < $sysCount; $i++) {
            if (! $sysMatched[$i]) {
                $unmatchedSystem[] = $sysRows[$i];
            }
        }

        $unmatchedBank = [];
        for ($j = 0; $j < $bankCount; $j++) {
            if (! $bankMatched[$j]) {
                $unmatchedBank[] = $bankRows[$j];
            }
        }

        return [
            'matched' => $matched,
            'unmatched_system' => $unmatchedSystem,
            'unmatched_bank' => $unmatchedBank,
            'counts' => [
                'pass1' => $pass1Count,
                'pass2' => $pass2Count,
                'pass3' => $pass3Count,
            ],
        ];
    }

    /**
     * Deterministic bounded subset-sum for Pass 3 (Many-to-One Batch Match).
     * Prefers exact same-day batch first, then full ±1 day group, then pruned backtracking.
     *
     * @param  array<int, array{idx: int, cents: int, diff: int}>  $sameDayCandidates
     * @param  array<int, array{idx: int, cents: int, diff: int}>  $nearCandidates
     * @return array<int, int>|null
     */
    private function findBatchMatch(array $sameDayCandidates, array $nearCandidates, int $target): ?array
    {
        // Fast path 1: all same-day candidates sum exactly to target
        if (count($sameDayCandidates) >= 2 && array_sum(array_column($sameDayCandidates, 'cents')) === $target) {
            return array_column($sameDayCandidates, 'idx');
        }

        // Fast path 2: all ±1 day candidates sum exactly to target
        if (count($nearCandidates) >= 2 && array_sum(array_column($nearCandidates, 'cents')) === $target) {
            return array_column($nearCandidates, 'idx');
        }

        // Fast path 3: subset within exact same-day first
        if (count($sameDayCandidates) >= 2) {
            $subset = $this->boundedSubsetSum($sameDayCandidates, $target);
            if ($subset !== null) {
                return $subset;
            }
        }

        // General path: subset across ±1 day candidates (prefer same-day & larger amounts first)
        return $this->boundedSubsetSum($nearCandidates, $target);
    }

    /**
     * @param  array<int, array{idx: int, cents: int, diff: int}>  $candidates
     * @return array<int, int>|null
     */
    private function boundedSubsetSum(array $candidates, int $target): ?array
    {
        $totalPossible = array_sum(array_column($candidates, 'cents'));
        if ($totalPossible < $target) {
            return null;
        }

        usort($candidates, static function (array $a, array $b): int {
            if ($a['diff'] !== $b['diff']) {
                return $a['diff'] <=> $b['diff'];
            }
            if ($a['cents'] !== $b['cents']) {
                return $b['cents'] <=> $a['cents'];
            }

            return $a['idx'] <=> $b['idx'];
        });

        $n = count($candidates);
        $suffixSum = array_fill(0, $n + 1, 0);
        for ($k = $n - 1; $k >= 0; $k--) {
            $suffixSum[$k] = $suffixSum[$k + 1] + $candidates[$k]['cents'];
        }

        $chosen = [];
        $nodesVisited = 0;

        $dfs = function (int $pos, int $remaining) use (&$dfs, &$chosen, &$nodesVisited, $candidates, $suffixSum, $n): bool {
            if ($remaining === 0) {
                return count($chosen) >= 2;
            }
            if ($pos >= $n || $remaining < 0 || $suffixSum[$pos] < $remaining) {
                return false;
            }
            if (++$nodesVisited > self::MAX_BATCH_NODES) {
                return false;
            }

            // Include candidate $pos
            if ($candidates[$pos]['cents'] <= $remaining) {
                $chosen[] = $candidates[$pos]['idx'];
                if ($dfs($pos + 1, $remaining - $candidates[$pos]['cents'])) {
                    return true;
                }
                array_pop($chosen);
            }

            // Exclude candidate $pos
            return $dfs($pos + 1, $remaining);
        };

        if ($dfs(0, $target)) {
            sort($chosen);

            return $chosen;
        }

        return null;
    }

    /**
     * @param  array<int, array<string, mixed>>  $systemRows
     * @param  array<int, array<string, mixed>>  $bankRows
     * @return array<string, mixed>
     */
    private function buildMatchGroup(
        string $id,
        string $matchType,
        string $matchLabel,
        string $direction,
        array $systemRows,
        array $bankRows,
        int $dateDiff,
    ): array {
        $sysAmount = self::sumAmounts($systemRows);
        $bankAmount = self::sumAmounts($bankRows);

        return [
            'id' => $id,
            'match_type' => $matchType,
            'match_label' => $matchLabel,
            'direction' => $direction,
            'date' => $systemRows[0]['date'] ?? ($bankRows[0]['date'] ?? ''),
            'date_diff' => $dateDiff,
            'amount' => $sysAmount,
            'bank_amount' => $bankAmount,
            'system_rows' => $systemRows,
            'bank_rows' => $bankRows,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private static function sumAmounts(array $rows): float
    {
        $cents = 0;
        foreach ($rows as $row) {
            $cents += (int) round(((float) ($row['amount'] ?? 0)) * 100);
        }

        return round($cents / 100, 2);
    }

    private function normalizeRefKey(string $raw): string
    {
        $clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim($raw)) ?? '');
        if ($clean === '') {
            return '';
        }

        return ctype_digit($clean) ? (ltrim($clean, '0') ?: '0') : $clean;
    }

    private function toCents(float $amount): int
    {
        return (int) round(abs($amount) * 100);
    }

    private function toEpochDay(string $ymd): int
    {
        $dt = CarbonImmutable::createFromFormat('!Y-m-d', $ymd, 'UTC');

        return $dt ? (int) floor($dt->timestamp / 86400) : 0;
    }
}
