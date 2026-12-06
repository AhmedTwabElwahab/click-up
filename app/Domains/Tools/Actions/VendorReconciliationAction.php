<?php

namespace App\Domains\Tools\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

class VendorReconciliationAction
{
    public const MATCH_REF_EXACT = 'exact_ref_amount';

    public const MATCH_DATE_PROXIMITY = 'amount_date_proximity';

    public const MATCH_BATCH = 'batch_match';

    public const MATCH_MANUAL = 'manual_match';

    private const MAX_BATCH_NODES = 6000;

    private const DATE_PROXIMITY_DAYS = 7;

    /**
     * Execute the deterministic 4-Pass CPA Vendor Reconciliation Engine separating
     * Invoices/Charges (`charge`) and Payments/Credit Notes (`settlement`),
     * classifying all reconciling differences, and computing the exact Two-Sided Proof.
     *
     * @param  array<string, mixed>  $systemData
     * @param  array<string, mixed>  $vendorData
     * @return array<string, mixed>
     */
    public function execute(array $systemData, array $vendorData, ?string $vendorName = null): array
    {
        $sysCharges = [];
        $sysSettlements = [];
        foreach ($systemData['transactions'] ?? [] as $row) {
            if (($row['direction'] ?? '') === 'charge') {
                $sysCharges[] = $row;
            } else {
                $sysSettlements[] = $row;
            }
        }

        $vndCharges = [];
        $vndSettlements = [];
        foreach ($vendorData['transactions'] ?? [] as $row) {
            if (($row['direction'] ?? '') === 'charge') {
                $vndCharges[] = $row;
            } else {
                $vndSettlements[] = $row;
            }
        }

        $chargeResult = $this->reconcilePool($sysCharges, $vndCharges, 'charge');
        $settlementResult = $this->reconcilePool($sysSettlements, $vndSettlements, 'settlement');

        $matched = array_merge($chargeResult['matched'], $settlementResult['matched']);
        usort($matched, static function (array $a, array $b): int {
            $d = strcmp((string) ($a['date'] ?? ''), (string) ($b['date'] ?? ''));

            return $d !== 0 ? $d : strcmp((string) ($a['id'] ?? ''), (string) ($b['id'] ?? ''));
        });

        // ── PASS 4: Classify all remaining unmatched items into CPA buckets ──
        // 4A: Detect Invoice Price / VAT Discrepancies (same normalized invoice_ref, different amounts)
        [
            $priceDiscrepancies,
            $remainingSysCharges,
            $remainingVndCharges,
        ] = $this->extractPriceDiscrepancies(
            $chargeResult['unmatched_system'],
            $chargeResult['unmatched_vendor'],
        );

        // 4B: Split unmatched System settlements into Payments in Transit vs Purchase Returns / Credit Notes
        $paymentsInTransit = [];
        $systemReturnsNotCredited = [];
        foreach ($settlementResult['unmatched_system'] as $sysSet) {
            if (($sysSet['sub_type'] ?? '') === 'return_or_credit_note') {
                $systemReturnsNotCredited[] = $sysSet;
            } else {
                $paymentsInTransit[] = $sysSet;
            }
        }

        $unmatched = [
            'unrecorded_vendor_invoices' => array_values($remainingVndCharges),
            'payments_in_transit' => array_values($paymentsInTransit),
            'system_returns_not_credited' => array_values($systemReturnsNotCredited),
            'vendor_credit_notes_missing' => array_values($settlementResult['unmatched_vendor']),
            'price_discrepancies' => array_values($priceDiscrepancies),
            'system_invoices_missing_in_vendor' => array_values($remainingSysCharges),
        ];

        $proof = self::computeProof(
            systemOpening: (float) ($systemData['opening_balance'] ?? 0.0),
            systemEnding: (float) ($systemData['ending_balance'] ?? 0.0),
            vendorOpening: (float) ($vendorData['opening_balance'] ?? 0.0),
            vendorEnding: (float) ($vendorData['ending_balance'] ?? 0.0),
            unmatched: $unmatched,
        );

        $pass1Count = $chargeResult['counts']['pass1'] + $settlementResult['counts']['pass1'];
        $pass2Count = $chargeResult['counts']['pass2'] + $settlementResult['counts']['pass2'];
        $pass3Count = $chargeResult['counts']['pass3'] + $settlementResult['counts']['pass3'];

        $stats = [
            'system_rows_count' => count($systemData['transactions'] ?? []),
            'vendor_rows_count' => count($vendorData['transactions'] ?? []),
            'matched_groups_count' => count($matched),
            'pass1_ref_exact_count' => $pass1Count,
            'pass2_date_proximity_count' => $pass2Count,
            'pass3_batch_count' => $pass3Count,
            'manual_match_count' => 0,
            'unmatched_total_count' => count($unmatched['unrecorded_vendor_invoices'])
                + count($unmatched['payments_in_transit'])
                + count($unmatched['system_returns_not_credited'])
                + count($unmatched['vendor_credit_notes_missing'])
                + count($unmatched['price_discrepancies'])
                + count($unmatched['system_invoices_missing_in_vendor']),
        ];

        $meta = [
            'vendor_name' => trim((string) $vendorName) !== '' ? trim((string) $vendorName) : 'المورد',
            'vendor_polarity' => $vendorData['polarity'] ?? VendorLedgerNormalizer::POLARITY_STANDARD_ASSET,
            'polarity_auto_inverted' => (bool) ($vendorData['polarity_auto_inverted'] ?? false),
            'vendor_amount_mode' => $vendorData['amount_mode'] ?? 'split',
            'system_date_from' => $systemData['date_from'] ?? null,
            'system_date_to' => $systemData['date_to'] ?? null,
            'vendor_date_from' => $vendorData['date_from'] ?? null,
            'vendor_date_to' => $vendorData['date_to'] ?? null,
        ];

        Log::info('Executed 4-Pass CPA vendor reconciliation.', [
            'vendor_name' => $meta['vendor_name'],
            'system_rows' => $stats['system_rows_count'],
            'vendor_rows' => $stats['vendor_rows_count'],
            'pass1_ref_exact' => $pass1Count,
            'pass2_date_proximity' => $pass2Count,
            'pass3_batch' => $pass3Count,
            'unrecorded_vendor_invoices' => count($unmatched['unrecorded_vendor_invoices']),
            'payments_in_transit' => count($unmatched['payments_in_transit']),
            'system_returns_not_credited' => count($unmatched['system_returns_not_credited']),
            'vendor_credit_notes_missing' => count($unmatched['vendor_credit_notes_missing']),
            'price_discrepancies' => count($unmatched['price_discrepancies']),
            'opening_balance_diff' => $proof['opening_balance_diff'],
            'adjusted_system_balance' => $proof['adjusted_system_balance'],
            'adjusted_vendor_balance' => $proof['adjusted_vendor_balance'],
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
     * Compute the exact Two-Sided Vendor Reconciliation Statement Proof.
     * Mathematical identity: Adjusted System Balance - Adjusted Vendor Balance === System Opening - Vendor Opening.
     *
     * @param  array<string, array<int, array<string, mixed>>>  $unmatched
     * @return array<string, mixed>
     */
    public static function computeProof(
        float $systemOpening,
        float $systemEnding,
        float $vendorOpening,
        float $vendorEnding,
        array $unmatched,
    ): array {
        $unrecVendorInv = self::sumField($unmatched['unrecorded_vendor_invoices'] ?? [], 'amount');
        $paymentsInTransit = self::sumField($unmatched['payments_in_transit'] ?? [], 'amount');
        $sysReturnsNotCredited = self::sumField($unmatched['system_returns_not_credited'] ?? [], 'amount');
        $vendorCnMissing = self::sumField($unmatched['vendor_credit_notes_missing'] ?? [], 'amount');
        $priceDiscNet = self::sumField($unmatched['price_discrepancies'] ?? [], 'variance');
        $sysInvMissingInVendor = self::sumField($unmatched['system_invoices_missing_in_vendor'] ?? [], 'amount');

        $openingDiff = round($systemOpening - $vendorOpening, 2);
        $hasOpeningMismatch = abs($openingDiff) >= 0.01;

        // Side A (Our System Ledger — Onyx ERP):
        // Ending System + Unrecorded Vendor Invoices - Unrecorded Vendor Credit Notes/Rebates + Net Price/VAT Discrepancies
        $adjustedSystem = round($systemEnding + $unrecVendorInv - $vendorCnMissing + $priceDiscNet, 2);

        // Side B (External Vendor Statement):
        // Ending Vendor - Payments in Transit - System Returns Not Credited + System Invoices Missing in Vendor
        $adjustedVendor = round($vendorEnding - $paymentsInTransit - $sysReturnsNotCredited + $sysInvMissingInVendor, 2);

        $netVariance = round($adjustedSystem - $adjustedVendor, 2);
        $rawBalanceDiff = round($vendorEnding - $systemEnding, 2);

        return [
            'system_opening_balance' => round($systemOpening, 2),
            'vendor_opening_balance' => round($vendorOpening, 2),
            'opening_balance_diff' => $openingDiff,
            'has_opening_mismatch' => $hasOpeningMismatch,
            'system_ending_balance' => round($systemEnding, 2),
            'vendor_ending_balance' => round($vendorEnding, 2),
            'raw_balance_diff' => $rawBalanceDiff,
            'unrecorded_vendor_invoices_total' => $unrecVendorInv,
            'payments_in_transit_total' => $paymentsInTransit,
            'system_returns_not_credited_total' => $sysReturnsNotCredited,
            'vendor_credit_notes_missing_total' => $vendorCnMissing,
            'price_discrepancies_net_total' => $priceDiscNet,
            'system_invoices_missing_in_vendor_total' => $sysInvMissingInVendor,
            'adjusted_system_balance' => $adjustedSystem,
            'adjusted_vendor_balance' => $adjustedVendor,
            'net_variance' => $netVariance,
            'is_reconciled' => abs($netVariance) < 0.01 && ! $hasOpeningMismatch,
        ];
    }

    /**
     * Run Passes 1, 2, and 3 on a single accounting direction (`charge` or `settlement`).
     *
     * @param  array<int, array<string, mixed>>  $sysRows
     * @param  array<int, array<string, mixed>>  $vndRows
     * @return array<string, mixed>
     */
    private function reconcilePool(array $sysRows, array $vndRows, string $direction): array
    {
        $sortFn = static function (array $a, array $b): int {
            $d = strcmp((string) $a['date'], (string) $b['date']);

            return $d !== 0 ? $d : ((int) ($a['row_number'] ?? 0) <=> (int) ($b['row_number'] ?? 0));
        };

        usort($sysRows, $sortFn);
        usort($vndRows, $sortFn);

        $sysCount = count($sysRows);
        $vndCount = count($vndRows);

        $sysCents = [];
        $sysDays = [];
        $sysMatched = array_fill(0, $sysCount, false);
        foreach ($sysRows as $i => $row) {
            $sysCents[$i] = $this->toCents((float) $row['amount']);
            $sysDays[$i] = $this->toEpochDay((string) $row['date']);
        }

        $vndCents = [];
        $vndDays = [];
        $vndMatched = array_fill(0, $vndCount, false);
        foreach ($vndRows as $j => $row) {
            $vndCents[$j] = $this->toCents((float) $row['amount']);
            $vndDays[$j] = $this->toEpochDay((string) $row['date']);
        }

        $matched = [];
        $pass1Count = 0;
        $pass2Count = 0;
        $pass3Count = 0;
        $seq = 1;

        // ── PASS 1: Exact Normalized Reference + Exact Amount Match (any date lag) ──
        $vndByRefCents = [];
        for ($j = 0; $j < $vndCount; $j++) {
            $ref = (string) ($vndRows[$j]['invoice_ref'] ?? '');
            if ($ref !== '') {
                $vndByRefCents[$ref.'|'.$vndCents[$j]][] = $j;
            }
        }

        for ($i = 0; $i < $sysCount; $i++) {
            $ref = (string) ($sysRows[$i]['invoice_ref'] ?? '');
            if ($ref === '') {
                continue;
            }
            $key = $ref.'|'.$sysCents[$i];
            if (! isset($vndByRefCents[$key])) {
                continue;
            }

            // Prefer closest date if multiple rows share identical ref & amount
            $bestJ = null;
            $bestDiff = PHP_INT_MAX;
            foreach ($vndByRefCents[$key] as $j) {
                if ($vndMatched[$j]) {
                    continue;
                }
                $diff = abs($vndDays[$j] - $sysDays[$i]);
                if ($diff < $bestDiff) {
                    $bestDiff = $diff;
                    $bestJ = $j;
                }
            }

            if ($bestJ === null) {
                continue;
            }

            $sysMatched[$i] = true;
            $vndMatched[$bestJ] = true;
            $pass1Count++;

            $matched[] = $this->buildMatchGroup(
                id: "{$direction}_p1_".$seq++,
                matchType: self::MATCH_REF_EXACT,
                matchLabel: "مطابقة مرجع ومبلغ ({$ref})",
                direction: $direction,
                systemRows: [$sysRows[$i]],
                vendorRows: [$vndRows[$bestJ]],
                dateDiff: $bestDiff,
            );
        }

        // ── PASS 2: Exact Amount + Date Proximity ±7 Days (closest day first: 0 .. 7) ──
        $vndByCents = [];
        for ($j = 0; $j < $vndCount; $j++) {
            if (! $vndMatched[$j]) {
                $vndByCents[$vndCents[$j]][] = $j;
            }
        }

        for ($tol = 0; $tol <= self::DATE_PROXIMITY_DAYS; $tol++) {
            for ($i = 0; $i < $sysCount; $i++) {
                if ($sysMatched[$i]) {
                    continue;
                }
                $cents = $sysCents[$i];
                if (! isset($vndByCents[$cents])) {
                    continue;
                }

                foreach ($vndByCents[$cents] as $j) {
                    if ($vndMatched[$j]) {
                        continue;
                    }
                    $diff = abs($vndDays[$j] - $sysDays[$i]);
                    if ($diff === $tol) {
                        $sysMatched[$i] = true;
                        $vndMatched[$j] = true;
                        $pass2Count++;

                        $matched[] = $this->buildMatchGroup(
                            id: "{$direction}_p2_".$seq++,
                            matchType: self::MATCH_DATE_PROXIMITY,
                            matchLabel: $diff === 0 ? 'مطابقة مبلغ ونفس التاريخ' : "مطابقة مبلغ وتقارب تاريخ (±{$diff} يوم)",
                            direction: $direction,
                            systemRows: [$sysRows[$i]],
                            vendorRows: [$vndRows[$j]],
                            dateDiff: $diff,
                        );
                        break;
                    }
                }
            }
        }

        // ── PASS 3A: Many-to-One Batch Match (1 System row === sum of >=2 Vendor rows within ±7 days) ──
        for ($i = 0; $i < $sysCount; $i++) {
            if ($sysMatched[$i]) {
                continue;
            }
            $target = $sysCents[$i];
            $targetDay = $sysDays[$i];

            $candidates = [];
            for ($j = 0; $j < $vndCount; $j++) {
                if ($vndMatched[$j] || $vndCents[$j] >= $target) {
                    continue;
                }
                $diff = abs($vndDays[$j] - $targetDay);
                if ($diff <= self::DATE_PROXIMITY_DAYS) {
                    $candidates[] = ['idx' => $j, 'cents' => $vndCents[$j], 'diff' => $diff];
                }
            }

            if (count($candidates) < 2) {
                continue;
            }

            $chosen = $this->findBoundedBatchSubset($candidates, $target);
            if ($chosen === null) {
                continue;
            }

            $sysMatched[$i] = true;
            $batchVndRows = [];
            $maxDiff = 0;
            foreach ($chosen as $j) {
                $vndMatched[$j] = true;
                $batchVndRows[] = $vndRows[$j];
                $maxDiff = max($maxDiff, abs($vndDays[$j] - $targetDay));
            }

            $pass3Count++;
            $matched[] = $this->buildMatchGroup(
                id: "{$direction}_p3a_".$seq++,
                matchType: self::MATCH_BATCH,
                matchLabel: 'تسوية مجمّعة (1 دفاترنا × '.count($batchVndRows).' المورد)',
                direction: $direction,
                systemRows: [$sysRows[$i]],
                vendorRows: $batchVndRows,
                dateDiff: $maxDiff,
            );
        }

        // ── PASS 3B: One-to-Many Batch Match (1 Vendor row === sum of >=2 System rows within ±7 days) ──
        for ($j = 0; $j < $vndCount; $j++) {
            if ($vndMatched[$j]) {
                continue;
            }
            $target = $vndCents[$j];
            $targetDay = $vndDays[$j];

            $candidates = [];
            for ($i = 0; $i < $sysCount; $i++) {
                if ($sysMatched[$i] || $sysCents[$i] >= $target) {
                    continue;
                }
                $diff = abs($sysDays[$i] - $targetDay);
                if ($diff <= self::DATE_PROXIMITY_DAYS) {
                    $candidates[] = ['idx' => $i, 'cents' => $sysCents[$i], 'diff' => $diff];
                }
            }

            if (count($candidates) < 2) {
                continue;
            }

            $chosen = $this->findBoundedBatchSubset($candidates, $target);
            if ($chosen === null) {
                continue;
            }

            $vndMatched[$j] = true;
            $batchSysRows = [];
            $maxDiff = 0;
            foreach ($chosen as $i) {
                $sysMatched[$i] = true;
                $batchSysRows[] = $sysRows[$i];
                $maxDiff = max($maxDiff, abs($sysDays[$i] - $targetDay));
            }

            $pass3Count++;
            $matched[] = $this->buildMatchGroup(
                id: "{$direction}_p3b_".$seq++,
                matchType: self::MATCH_BATCH,
                matchLabel: 'تسوية مجمّعة ('.count($batchSysRows).' دفاترنا × 1 المورد)',
                direction: $direction,
                systemRows: $batchSysRows,
                vendorRows: [$vndRows[$j]],
                dateDiff: $maxDiff,
            );
        }

        $unmatchedSystem = [];
        for ($i = 0; $i < $sysCount; $i++) {
            if (! $sysMatched[$i]) {
                $unmatchedSystem[] = $sysRows[$i];
            }
        }

        $unmatchedVendor = [];
        for ($j = 0; $j < $vndCount; $j++) {
            if (! $vndMatched[$j]) {
                $unmatchedVendor[] = $vndRows[$j];
            }
        }

        return [
            'matched' => $matched,
            'unmatched_system' => $unmatchedSystem,
            'unmatched_vendor' => $unmatchedVendor,
            'counts' => [
                'pass1' => $pass1Count,
                'pass2' => $pass2Count,
                'pass3' => $pass3Count,
            ],
        ];
    }

    /**
     * Identify same-invoice-reference price / VAT discrepancies among unmatched charge rows.
     *
     * @param  array<int, array<string, mixed>>  $unmatchedSysCharges
     * @param  array<int, array<string, mixed>>  $unmatchedVndCharges
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>, 2: array<int, array<string, mixed>>}
     */
    private function extractPriceDiscrepancies(array $unmatchedSysCharges, array $unmatchedVndCharges): array
    {
        $vndByRef = [];
        foreach ($unmatchedVndCharges as $j => $vRow) {
            $ref = (string) ($vRow['invoice_ref'] ?? '');
            if ($ref !== '') {
                $vndByRef[$ref][] = $j;
            }
        }

        $sysUsed = [];
        $vndUsed = [];
        $discrepancies = [];
        $seq = 1;

        foreach ($unmatchedSysCharges as $i => $sRow) {
            $ref = (string) ($sRow['invoice_ref'] ?? '');
            if ($ref === '' || ! isset($vndByRef[$ref])) {
                continue;
            }

            foreach ($vndByRef[$ref] as $j) {
                if (isset($vndUsed[$j])) {
                    continue;
                }
                $vRow = $unmatchedVndCharges[$j];
                $sysAmt = round((float) $sRow['amount'], 2);
                $vndAmt = round((float) $vRow['amount'], 2);
                $variance = round($vndAmt - $sysAmt, 2);

                if (abs($variance) >= 0.01) {
                    $sysUsed[$i] = true;
                    $vndUsed[$j] = true;

                    $discrepancies[] = [
                        'id' => 'disc_'.$seq++,
                        'invoice_ref' => $ref,
                        'date' => $vRow['date'] ?: $sRow['date'],
                        'system_date' => $sRow['date'],
                        'vendor_date' => $vRow['date'],
                        'system_doc' => trim((string) ($sRow['doc_type'] ?? '').' '.(string) ($sRow['doc_number'] ?? '')),
                        'description' => $vRow['description'] ?: $sRow['description'],
                        'system_amount' => $sysAmt,
                        'vendor_amount' => $vndAmt,
                        'variance' => $variance,
                        'system_row' => $sRow,
                        'vendor_row' => $vRow,
                    ];
                    break;
                }
            }
        }

        $remSys = [];
        foreach ($unmatchedSysCharges as $i => $row) {
            if (! isset($sysUsed[$i])) {
                $remSys[] = $row;
            }
        }

        $remVnd = [];
        foreach ($unmatchedVndCharges as $j => $row) {
            if (! isset($vndUsed[$j])) {
                $remVnd[] = $row;
            }
        }

        return [$discrepancies, $remSys, $remVnd];
    }

    /**
     * @param  array<int, array{idx: int, cents: int, diff: int}>  $candidates
     * @return array<int, int>|null
     */
    private function findBoundedBatchSubset(array $candidates, int $target): ?array
    {
        $totalPossible = array_sum(array_column($candidates, 'cents'));
        if ($totalPossible < $target) {
            return null;
        }
        if ($totalPossible === $target && count($candidates) >= 2) {
            return array_column($candidates, 'idx');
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

            if ($candidates[$pos]['cents'] <= $remaining) {
                $chosen[] = $candidates[$pos]['idx'];
                if ($dfs($pos + 1, $remaining - $candidates[$pos]['cents'])) {
                    return true;
                }
                array_pop($chosen);
            }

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
     * @param  array<int, array<string, mixed>>  $vendorRows
     * @return array<string, mixed>
     */
    private function buildMatchGroup(
        string $id,
        string $matchType,
        string $matchLabel,
        string $direction,
        array $systemRows,
        array $vendorRows,
        int $dateDiff,
    ): array {
        return [
            'id' => $id,
            'match_type' => $matchType,
            'match_label' => $matchLabel,
            'direction' => $direction,
            'date' => $systemRows[0]['date'] ?? ($vendorRows[0]['date'] ?? ''),
            'date_diff' => $dateDiff,
            'amount' => self::sumField($systemRows, 'amount'),
            'vendor_amount' => self::sumField($vendorRows, 'amount'),
            'system_rows' => $systemRows,
            'vendor_rows' => $vendorRows,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private static function sumField(array $rows, string $field): float
    {
        $cents = 0;
        foreach ($rows as $row) {
            $cents += (int) round(((float) ($row[$field] ?? 0)) * 100);
        }

        return round($cents / 100, 2);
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
