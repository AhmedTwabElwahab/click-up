<?php

namespace App\Domains\Tools\Actions;

use App\Domains\Tools\Models\ToolDevice;
use App\Domains\Tools\Models\ToolTransaction;
use App\Domains\Tools\Services\SpreadsheetService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\IOFactory;

class AlRajhiBankStatementParser
{
    public const CATEGORY_POS_CREDIT = 'pos_credit';

    public const CATEGORY_MERCHANT_OPS = 'merchant_ops';

    public const CATEGORY_MASTERCARD_PAYMENT = 'mastercard_payment';

    public const CATEGORY_BANK_COMMISSION = 'bank_commission';

    public const CATEGORY_BANK_FEE = 'bank_fee';

    public const FORMAT_A = 'format_a';

    public const FORMAT_B = 'format_b';

    /**
     * Exact general bank fee descriptions included in the Onyx ERP Commission & Fees sheet (Cost Center 106).
     *
     * @var array<int, string>
     */
    public const EXACT_BANK_FEE_TYPES = [
        'رسوم حوالة سريع',
        'رسوم حوالة فورية صادرة',
        'رسوم نقاط البيع الشهري',
        'رسوم رواتب الشركات مداد',
    ];

    public function __construct(
        private readonly SpreadsheetService $spreadsheets,
    ) {}

    /**
     * Dynamically parse a raw Al Rajhi Bank statement (.xls / .xlsx), extract 8-digit POS
     * terminal IDs, classify POS deposits & bank commissions, map Cost Centers from tool_devices,
     * and flag duplicates & unmapped terminals.
     *
     * @return array<string, mixed>
     */
    public function parse(UploadedFile|string $file): array
    {
        $path = $file instanceof UploadedFile ? $file->getRealPath() : $file;
        $spreadsheet = IOFactory::load($path);
        $sheet = $spreadsheet->getActiveSheet();
        $rawRows = $sheet->toArray(null, true, false, false);

        [$headerIdx, $colMap, $statementFormat] = $this->detectHeaderRow($rawRows);

        if ($headerIdx === null || $statementFormat === null) {
            return [
                'is_bank_statement' => false,
                'deposits' => [],
                'commissions' => [],
                'unmapped_devices' => [],
                'summary' => [],
            ];
        }

        // Index registered devices by both exact device_number and first-8-digit prefix
        $devicesByPrefix = $this->indexDevicesByPrefix();

        $defaultFeeCostCenter = trim((string) config(
            'tools.bank_commission.fee_cost_center',
            config('tools.bank_commission.debit_cost_center', '106')
        ));

        $deposits = [];
        $commissions = [];
        $ignoredCount = 0;

        for ($i = $headerIdx + 1; $i < count($rawRows); $i++) {
            $row = $rawRows[$i];
            if (! is_array($row) || $this->isBlankRow($row)) {
                continue;
            }

            $notes = trim((string) ($row[$colMap['notes']] ?? ''));
            $detailsRaw = trim((string) ($row[$colMap['details']] ?? ''));
            $rawDate = $colMap['date'] !== null ? ($row[$colMap['date']] ?? null) : null;
            $rawCredit = $colMap['credit'] !== null ? ($row[$colMap['credit']] ?? null) : null;
            $rawDebit = $colMap['debit'] !== null ? ($row[$colMap['debit']] ?? null) : null;

            $category = $this->classifyDetails($detailsRaw);
            if ($category === null) {
                $ignoredCount++;

                continue;
            }

            $isDepositCategory = in_array($category, [
                self::CATEGORY_POS_CREDIT,
                self::CATEGORY_MERCHANT_OPS,
                self::CATEGORY_MASTERCARD_PAYMENT,
            ], true);

            // General bank fees map directly to Cost Center 106 (no device lookup needed)
            $deviceNumber = null;
            if ($category !== self::CATEGORY_BANK_FEE) {
                $deviceNumber = $this->extractDeviceNumber($notes, allowStandaloneSixteenDigits: $isDepositCategory);
                if ($deviceNumber === null) {
                    $ignoredCount++;

                    continue;
                }
            }

            $parsedDate = $this->spreadsheets->parseFlexibleDate($rawDate);
            if (! $parsedDate) {
                $ignoredCount++;

                continue;
            }
            $dateYmd = $parsedDate->format('Y-m-d');

            /** @var ToolDevice|null $device */
            $device = $deviceNumber !== null ? ($devicesByPrefix[$deviceNumber] ?? null) : null;
            $costCenter = $device ? trim((string) ($device->branch?->cost_center ?? '')) : '';
            $hasCostCenter = $device !== null && $costCenter !== '';

            if ($isDepositCategory) {
                $creditAmount = $this->parseNumericAmount($rawCredit);
                if ($creditAmount <= 0) {
                    $ignoredCount++;

                    continue;
                }

                $deposits[] = [
                    'row_number' => $i + 1,
                    'device_number' => $deviceNumber,
                    'amount' => round($creditAmount, 2),
                    'date' => $dateYmd,
                    'category' => $category,
                    'details' => $detailsRaw,
                    'notes' => $notes,
                    'device_id' => $device?->id,
                    'branch_id' => $device?->branch_id,
                    'branch_name' => $device?->branch?->name,
                    'cost_center' => $hasCostCenter ? $costCenter : null,
                    'is_mapped' => $device !== null,
                    'has_cost_center' => $hasCostCenter,
                    'is_duplicate' => false,
                ];
            } else {
                $debitAmount = abs($this->parseNumericAmount($rawDebit));
                if ($debitAmount <= 0) {
                    $ignoredCount++;

                    continue;
                }

                $isGeneralFee = $category === self::CATEGORY_BANK_FEE;
                $normalizedDetails = $isGeneralFee ? $this->normalizeArabic($detailsRaw) : $detailsRaw;
                $resolvedCostCenter = $isGeneralFee
                    ? ($defaultFeeCostCenter !== '' ? $defaultFeeCostCenter : '106')
                    : ($hasCostCenter ? $costCenter : null);

                $commissions[] = [
                    'row_number' => $i + 1,
                    'device_number' => $deviceNumber,
                    'amount' => round($debitAmount, 2),
                    'date' => $dateYmd,
                    'category' => $category,
                    'details' => $normalizedDetails,
                    'notes' => $notes,
                    'device_id' => $isGeneralFee ? null : $device?->id,
                    'branch_id' => $isGeneralFee ? null : $device?->branch_id,
                    'branch_name' => $isGeneralFee ? null : $device?->branch?->name,
                    'cost_center' => $resolvedCostCenter,
                    'is_mapped' => $isGeneralFee ? true : ($device !== null),
                    'has_cost_center' => $resolvedCostCenter !== null,
                ];
            }
        }

        // Batched duplicate check for POS deposits (multiset occurrence index — zero N+1)
        $duplicateCount = $this->markDuplicateDeposits($deposits);

        // Build unmapped / missing cost-center diagnostics
        $unmappedDevices = $this->collectUnmappedDevices($deposits, $commissions);

        // Compute reconciliation summaries
        $posCreditCount = 0;
        $posCreditTotal = 0.0;
        $merchantOpsCount = 0;
        $merchantOpsTotal = 0.0;
        $mastercardCount = 0;
        $mastercardTotal = 0.0;
        $allDates = [];

        foreach ($deposits as $dep) {
            $allDates[$dep['date']] = true;
            if ($dep['category'] === self::CATEGORY_POS_CREDIT) {
                $posCreditCount++;
                $posCreditTotal += $dep['amount'];
            } elseif ($dep['category'] === self::CATEGORY_MERCHANT_OPS) {
                $merchantOpsCount++;
                $merchantOpsTotal += $dep['amount'];
            } else {
                $mastercardCount++;
                $mastercardTotal += $dep['amount'];
            }
        }

        $commissionsTotal = 0.0;
        $posCommissionsCount = 0;
        $posCommissionsTotal = 0.0;
        $bankFeesCount = 0;
        $bankFeesTotal = 0.0;
        $commByDate = [];
        $feesByType = [];

        foreach ($commissions as $comm) {
            $allDates[$comm['date']] = true;
            $commissionsTotal += $comm['amount'];
            if ($comm['category'] === self::CATEGORY_BANK_FEE) {
                $bankFeesCount++;
                $bankFeesTotal += $comm['amount'];
                $feeLabel = (string) $comm['details'];
                if (! isset($feesByType[$feeLabel])) {
                    $feesByType[$feeLabel] = ['type' => $feeLabel, 'count' => 0, 'total' => 0.0];
                }
                $feesByType[$feeLabel]['count']++;
                $feesByType[$feeLabel]['total'] = round($feesByType[$feeLabel]['total'] + $comm['amount'], 2);
            } else {
                $posCommissionsCount++;
                $posCommissionsTotal += $comm['amount'];
            }
            $d = $comm['date'];
            if (! isset($commByDate[$d])) {
                $commByDate[$d] = ['date' => $d, 'count' => 0, 'total' => 0.0];
            }
            $commByDate[$d]['count']++;
            $commByDate[$d]['total'] = round($commByDate[$d]['total'] + $comm['amount'], 2);
        }
        ksort($commByDate);

        $sortedDates = array_keys($allDates);
        sort($sortedDates);
        $dateFrom = $sortedDates[0] ?? null;
        $dateTo = $sortedDates !== [] ? $sortedDates[count($sortedDates) - 1] : null;

        $formatLabel = $statementFormat === self::FORMAT_B
            ? 'كشف الراجحي الشهري (Format B · .xlsx)'
            : 'كشف الراجحي اليومي (Format A · .xls)';

        $summary = [
            'statement_format' => $statementFormat,
            'statement_format_label' => $formatLabel,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'header_row_number' => $headerIdx + 1,
            'deposits_count' => count($deposits),
            'deposits_total' => round($posCreditTotal + $merchantOpsTotal + $mastercardTotal, 2),
            'pos_credit_count' => $posCreditCount,
            'pos_credit_total' => round($posCreditTotal, 2),
            'merchant_ops_count' => $merchantOpsCount,
            'merchant_ops_total' => round($merchantOpsTotal, 2),
            'mastercard_payment_count' => $mastercardCount,
            'mastercard_payment_total' => round($mastercardTotal, 2),
            'commissions_count' => count($commissions),
            'commissions_total' => round($commissionsTotal, 2),
            'pos_commissions_count' => $posCommissionsCount,
            'pos_commissions_total' => round($posCommissionsTotal, 2),
            'bank_fees_count' => $bankFeesCount,
            'bank_fees_total' => round($bankFeesTotal, 2),
            'bank_fees_by_type' => array_values($feesByType),
            'commissions_by_date' => array_values($commByDate),
            'duplicate_deposits_count' => $duplicateCount,
            'ignored_rows_count' => $ignoredCount,
        ];

        Log::info('Parsed Al Rajhi bank statement.', [
            'statement_format' => $statementFormat,
            'header_row' => $summary['header_row_number'],
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'deposits_count' => $summary['deposits_count'],
            'mastercard_payment_count' => $mastercardCount,
            'commissions_count' => $summary['commissions_count'],
            'bank_fees_count' => $bankFeesCount,
            'duplicate_deposits' => $duplicateCount,
            'unmapped_devices' => count($unmappedDevices),
        ]);

        return [
            'is_bank_statement' => true,
            'deposits' => $deposits,
            'commissions' => $commissions,
            'unmapped_devices' => $unmappedDevices,
            'summary' => $summary,
        ];
    }

    /**
     * Index registered POS devices by exact device_number and 8-digit prefix (zero N+1).
     *
     * @return array<string, ToolDevice>
     */
    public function indexDevicesByPrefix(): array
    {
        $devices = ToolDevice::with('branch:id,name,cost_center')->get();
        $devicesByPrefix = [];

        foreach ($devices as $device) {
            $num = trim((string) $device->device_number);
            if ($num === '') {
                continue;
            }
            $devicesByPrefix[$num] = $device;
            $prefix = substr($num, 0, 8);
            $devicesByPrefix[$prefix] ??= $device;
        }

        return $devicesByPrefix;
    }

    /**
     * Dynamically detect either Al Rajhi format:
     * - Format A (Daily .xls): `ملاحظات` + `التفاصيل`
     * - Format B (Monthly .xlsx): two adjacent `تفاصيل العملية` columns (type + notes)
     *
     * @param  array<int, array<int, mixed>>  $rawRows
     * @return array{0: int|null, 1: array{notes: int|null, details: int|null, credit: int|null, debit: int|null, date: int|null}, 2: string|null}
     */
    public function detectHeaderRow(array $rawRows): array
    {
        $maxScan = min(count($rawRows), 100);

        for ($i = 0; $i < $maxScan; $i++) {
            $row = $rawRows[$i];
            if (! is_array($row)) {
                continue;
            }

            $notesIdx = null;
            $detailsIdx = null;
            $opDetailCols = [];
            $creditIdx = null;
            $debitIdx = null;
            $dateIdx = null;
            $fallbackDateIdx = null;

            foreach ($row as $colIdx => $cell) {
                $text = $this->normalizeArabic((string) $cell);
                if ($text === '') {
                    continue;
                }

                if ($text === 'تفاصيل العملية' || mb_strpos($text, 'تفاصيل العملية') !== false) {
                    $opDetailCols[] = (int) $colIdx;
                }
                if ($notesIdx === null && mb_strpos($text, 'ملاحظات') !== false) {
                    $notesIdx = (int) $colIdx;
                }
                if ($detailsIdx === null && mb_strpos($text, 'التفاصيل') !== false) {
                    $detailsIdx = (int) $colIdx;
                }
                if ($creditIdx === null && mb_strpos($text, 'دائن') !== false && mb_strpos($text, 'مدين') === false) {
                    $creditIdx = (int) $colIdx;
                }
                if ($debitIdx === null && mb_strpos($text, 'مدين') !== false) {
                    $debitIdx = (int) $colIdx;
                }
                if ($dateIdx === null && mb_strpos($text, 'التاريخ الميلادي') !== false) {
                    $dateIdx = (int) $colIdx;
                } elseif ($fallbackDateIdx === null && mb_strpos($text, 'التاريخ') !== false && mb_strpos($text, 'هجري') === false) {
                    $fallbackDateIdx = (int) $colIdx;
                }
            }

            // Format A: Daily .xls export (`ملاحظات` & `التفاصيل`)
            if ($notesIdx !== null && $detailsIdx !== null) {
                return [
                    $i,
                    [
                        'notes' => $notesIdx,
                        'details' => $detailsIdx,
                        'credit' => $creditIdx,
                        'debit' => $debitIdx,
                        'date' => $dateIdx ?? $fallbackDateIdx,
                    ],
                    self::FORMAT_A,
                ];
            }

            // Format B: Monthly .xlsx export (two adjacent `تفاصيل العملية` columns or merged across 2 columns)
            $hasMonetaryAndDate = ($creditIdx !== null || $debitIdx !== null) && ($dateIdx !== null || $fallbackDateIdx !== null);
            if ($hasMonetaryAndDate && count($opDetailCols) >= 2) {
                return [
                    $i,
                    [
                        'details' => $opDetailCols[0],
                        'notes' => $opDetailCols[1],
                        'credit' => $creditIdx,
                        'debit' => $debitIdx,
                        'date' => $dateIdx ?? $fallbackDateIdx,
                    ],
                    self::FORMAT_B,
                ];
            }

            if ($hasMonetaryAndDate && count($opDetailCols) === 1) {
                $firstOp = $opDetailCols[0];
                $nextCellEmpty = ! array_key_exists($firstOp + 1, $row) || trim((string) ($row[$firstOp + 1] ?? '')) === '';
                if ($nextCellEmpty) {
                    return [
                        $i,
                        [
                            'details' => $firstOp,
                            'notes' => $firstOp + 1,
                            'credit' => $creditIdx,
                            'debit' => $debitIdx,
                            'date' => $dateIdx ?? $fallbackDateIdx,
                        ],
                        self::FORMAT_B,
                    ];
                }
            }
        }

        return [null, ['notes' => null, 'details' => null, 'credit' => null, 'debit' => null, 'date' => null], null];
    }

    public function extractDeviceNumber(string $notes, bool $allowStandaloneSixteenDigits = false): ?string
    {
        if (preg_match('/Term\s+(\d{8})/i', $notes, $matches)) {
            return substr($matches[1], 0, 8);
        }

        if ($allowStandaloneSixteenDigits && preg_match('/\b(\d{8})\d{8}\b/', $notes, $matches)) {
            return substr($matches[1], 0, 8);
        }

        return null;
    }

    public function classifyDetails(string $detailsRaw): ?string
    {
        $norm = $this->normalizeArabic($detailsRaw);
        $norm = str_replace(['–', '—', '−'], '-', $norm);
        $norm = preg_replace('/\s*-\s*/u', ' - ', $norm) ?? $norm;
        $lower = mb_strtolower($norm);

        if ($norm === 'نقاط بيع - دائنة التاجر' || $norm === 'نقاط بيع - دائنه التاجر') {
            return self::CATEGORY_POS_CREDIT;
        }

        if ($norm === 'عمليات التجار') {
            return self::CATEGORY_MERCHANT_OPS;
        }

        if ($lower === 'merchant payment mastercard') {
            return self::CATEGORY_MASTERCARD_PAYMENT;
        }

        if ($norm === 'نقاط بيع - مدين التاجر') {
            return self::CATEGORY_BANK_COMMISSION;
        }

        if (in_array($norm, self::EXACT_BANK_FEE_TYPES, true)) {
            return self::CATEGORY_BANK_FEE;
        }

        return null;
    }

    /**
     * Mark deposits that already exist in `tool_transactions` using multiset occurrence counting
     * so legitimate duplicate amounts in a single statement import once while re-uploads skip cleanly.
     *
     * @param  array<int, array<string, mixed>>  $deposits
     */
    private function markDuplicateDeposits(array &$deposits): int
    {
        $deviceIds = [];
        $dates = [];

        foreach ($deposits as $dep) {
            if (! empty($dep['device_id'])) {
                $deviceIds[(int) $dep['device_id']] = true;
                $dates[$dep['date']] = true;
            }
        }

        if ($deviceIds === [] || $dates === []) {
            return 0;
        }

        $existingCounts = [];
        $existingRows = ToolTransaction::whereIn('device_id', array_keys($deviceIds))
            ->whereIn('transaction_date', array_keys($dates))
            ->get(['device_id', 'transaction_date', 'amount']);

        foreach ($existingRows as $row) {
            $key = $this->depositTupleKey(
                (int) $row->device_id,
                Carbon::parse($row->transaction_date)->format('Y-m-d'),
                (float) $row->amount,
            );
            $existingCounts[$key] = ($existingCounts[$key] ?? 0) + 1;
        }

        $seenInStatement = [];
        $duplicates = 0;

        foreach ($deposits as &$dep) {
            if (empty($dep['device_id'])) {
                continue;
            }

            $key = $this->depositTupleKey((int) $dep['device_id'], $dep['date'], (float) $dep['amount']);
            $seenIdx = $seenInStatement[$key] ?? 0;
            $seenInStatement[$key] = $seenIdx + 1;

            if ($seenIdx < ($existingCounts[$key] ?? 0)) {
                $dep['is_duplicate'] = true;
                $duplicates++;
            }
        }
        unset($dep);

        return $duplicates;
    }

    private function depositTupleKey(int $deviceId, string $dateYmd, float $amount): string
    {
        return "{$deviceId}|{$dateYmd}|".number_format($amount, 2, '.', '');
    }

    /**
     * @param  array<int, array<string, mixed>>  $deposits
     * @param  array<int, array<string, mixed>>  $commissions
     * @return array<int, array<string, mixed>>
     */
    private function collectUnmappedDevices(array $deposits, array $commissions): array
    {
        $map = [];

        foreach ($deposits as $dep) {
            if ($dep['is_mapped'] && $dep['has_cost_center']) {
                continue;
            }
            $num = $dep['device_number'];
            $map[$num] ??= [
                'device_number' => $num,
                'reason' => $dep['is_mapped'] ? 'missing_cost_center' : 'unregistered',
                'device_id' => $dep['device_id'],
                'branch_id' => $dep['branch_id'],
                'branch_name' => $dep['branch_name'],
                'deposits_count' => 0,
                'commissions_count' => 0,
            ];
            $map[$num]['deposits_count']++;
        }

        foreach ($commissions as $comm) {
            if (empty($comm['device_number']) || ($comm['is_mapped'] && $comm['has_cost_center'])) {
                continue;
            }
            $num = $comm['device_number'];
            $map[$num] ??= [
                'device_number' => $num,
                'reason' => $comm['is_mapped'] ? 'missing_cost_center' : 'unregistered',
                'device_id' => $comm['device_id'],
                'branch_id' => $comm['branch_id'],
                'branch_name' => $comm['branch_name'],
                'deposits_count' => 0,
                'commissions_count' => 0,
            ];
            $map[$num]['commissions_count']++;
        }

        return array_values($map);
    }

    public function parseNumericAmount(mixed $raw): float
    {
        if ($raw === null || $raw === '') {
            return 0.0;
        }
        if (is_int($raw) || is_float($raw)) {
            return (float) $raw;
        }

        $str = strtr(trim((string) $raw), [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '٬' => '', '،' => '', ',' => '',
        ]);

        // Support accounting negative format "(23.32)"
        $isParenNegative = str_starts_with($str, '(') && str_ends_with($str, ')');
        $cleaned = preg_replace('/[^0-9.\-]/', '', $str);

        if ($cleaned === null || $cleaned === '' || ! is_numeric($cleaned)) {
            return 0.0;
        }

        $val = (float) $cleaned;

        return $isParenNegative ? -abs($val) : $val;
    }

    public function normalizeArabic(string $value): string
    {
        $clean = preg_replace('/^\xEF\xBB\xBF/u', '', $value) ?? $value;
        $clean = preg_replace('/[\x{064B}-\x{065F}\x{0670}]/u', '', $clean) ?? $clean;
        $clean = str_replace(["\xC2\xA0", 'ـ'], [' ', ''], $clean);
        $clean = preg_replace('/\s+/u', ' ', trim($clean)) ?? trim($clean);

        return $clean;
    }

    /**
     * @param  array<int, mixed>  $row
     */
    public function isBlankRow(array $row): bool
    {
        foreach ($row as $val) {
            if ($val !== null && trim((string) $val) !== '') {
                return false;
            }
        }

        return true;
    }
}
