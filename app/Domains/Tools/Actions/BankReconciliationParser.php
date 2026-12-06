<?php

namespace App\Domains\Tools\Actions;

use App\Domains\Tools\Services\SpreadsheetService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\IOFactory;

class BankReconciliationParser
{
    public function __construct(
        private readonly SpreadsheetService $spreadsheets,
        private readonly AlRajhiBankStatementParser $alRajhiParser,
    ) {}

    /**
     * Parse Onyx ERP System Ledger Excel file (`.xls` or `.xlsx`).
     * Extracts opening balance (`الرصيد الإفتتاحي`), ending book balance (`إجمالي الرصيد عليكم` / `الرصيد الختامي`),
     * and normalizes every transaction row (Cash Debit = Inflow +, Cash Credit = Outflow -).
     *
     * @return array<string, mixed>
     */
    public function parseSystemLedger(UploadedFile|string $file): array
    {
        $path = $file instanceof UploadedFile ? $file->getRealPath() : $file;
        $spreadsheet = IOFactory::load($path);
        $rawRows = $spreadsheet->getActiveSheet()->toArray(null, true, false, false);

        [$headerIdx, $colMap] = $this->detectSystemHeaderRow($rawRows);
        if ($headerIdx === null) {
            return [
                'is_valid' => false,
                'error' => 'لم يتم العثور على صف الترويسة في كشف حساب السيستم (التاريخ، نوع المستند، رقم المستند، البيان، مدين، دائن).',
                'opening_balance' => 0.0,
                'ending_balance' => 0.0,
                'transactions' => [],
            ];
        }

        $openingBalance = null;
        $reportedEndingBalance = null;
        $transactions = [];
        $totalInflows = 0.0;
        $totalOutflows = 0.0;
        $seq = 1;

        for ($i = $headerIdx + 1; $i < count($rawRows); $i++) {
            $row = $rawRows[$i];
            if (! is_array($row) || $this->alRajhiParser->isBlankRow($row)) {
                continue;
            }

            $rawDate = $colMap['date'] !== null ? ($row[$colMap['date']] ?? null) : null;
            $docType = $colMap['doc_type'] !== null ? trim((string) ($row[$colMap['doc_type']] ?? '')) : '';
            $docNumber = $colMap['doc_number'] !== null ? trim((string) ($row[$colMap['doc_number']] ?? '')) : '';
            $description = $colMap['description'] !== null ? trim((string) ($row[$colMap['description']] ?? '')) : '';
            $reference = $colMap['reference'] !== null ? trim((string) ($row[$colMap['reference']] ?? '')) : '';
            $rawDebit = $colMap['debit'] !== null ? ($row[$colMap['debit']] ?? null) : null;
            $rawCredit = $colMap['credit'] !== null ? ($row[$colMap['credit']] ?? null) : null;
            $rawBalance = $colMap['balance'] !== null ? ($row[$colMap['balance']] ?? null) : null;

            $combinedKeys = $this->normalizeArabicKey("{$docType} {$docNumber} {$description}");

            // 1. Opening Balance row (`الرصيد الإفتتاحي`)
            if ($openingBalance === null && mb_strpos($combinedKeys, 'الرصيد الافتتاحي') !== false) {
                $openDebit = abs($this->alRajhiParser->parseNumericAmount($rawDebit));
                $openCredit = abs($this->alRajhiParser->parseNumericAmount($rawCredit));

                if ($openDebit > 0 || $openCredit > 0) {
                    $openingBalance = round($openDebit - $openCredit, 2);
                } elseif ($rawBalance !== null && trim((string) $rawBalance) !== '') {
                    $openingBalance = round($this->alRajhiParser->parseNumericAmount($rawBalance), 2);
                } else {
                    $openingBalance = 0.0;
                }

                continue;
            }

            // 2. Ending Book Balance footer row (`إجمالي الرصيد عليكم` / `إجمالي الرصيد لكم` / `الرصيد الختامي`)
            if (
                mb_strpos($combinedKeys, 'اجمالي الرصيد عليكم') !== false
                || mb_strpos($combinedKeys, 'اجمالي الرصيد لكم') !== false
                || mb_strpos($combinedKeys, 'الرصيد الختامي') !== false
            ) {
                $endDebit = abs($this->alRajhiParser->parseNumericAmount($rawDebit));
                $endCredit = abs($this->alRajhiParser->parseNumericAmount($rawCredit));

                if ($endDebit > 0 || $endCredit > 0) {
                    $reportedEndingBalance = round($endDebit - $endCredit, 2);
                } elseif ($rawBalance !== null && trim((string) $rawBalance) !== '') {
                    $val = $this->alRajhiParser->parseNumericAmount($rawBalance);
                    $reportedEndingBalance = mb_strpos($combinedKeys, 'اجمالي الرصيد لكم') !== false
                        ? -abs(round($val, 2))
                        : round($val, 2);
                }

                continue;
            }

            // 3. Ignore `إجمالي العمليات` and other summary footers
            if (
                mb_strpos($combinedKeys, 'اجمالي العمليات') !== false
                || mb_strpos($combinedKeys, 'اجمالي الحركات') !== false
                || $combinedKeys === 'الاجمالي'
                || $combinedKeys === 'المجموع'
            ) {
                continue;
            }

            $parsedDate = $this->spreadsheets->parseFlexibleDate($rawDate);
            if (! $parsedDate) {
                continue;
            }
            $dateYmd = $parsedDate->format('Y-m-d');

            $inflow = round(abs($this->alRajhiParser->parseNumericAmount($rawDebit)), 2);
            $outflow = round(abs($this->alRajhiParser->parseNumericAmount($rawCredit)), 2);

            if ($inflow <= 0 && $outflow <= 0) {
                continue;
            }

            // Emit inflow entry (Cash Debit = +)
            if ($inflow > 0) {
                $totalInflows = round($totalInflows + $inflow, 2);
                $transactions[] = [
                    'id' => 'sys_'.$seq++,
                    'row_number' => $i + 1,
                    'date' => $dateYmd,
                    'doc_type' => $docType,
                    'doc_number' => $docNumber,
                    'description' => $description,
                    'reference' => $reference,
                    'inflow' => $inflow,
                    'outflow' => 0.0,
                    'amount' => $inflow,
                    'direction' => 'inflow',
                ];
            }

            // Emit outflow entry (Cash Credit = -)
            if ($outflow > 0) {
                $totalOutflows = round($totalOutflows + $outflow, 2);
                $transactions[] = [
                    'id' => 'sys_'.$seq++,
                    'row_number' => $i + 1,
                    'date' => $dateYmd,
                    'doc_type' => $docType,
                    'doc_number' => $docNumber,
                    'description' => $description,
                    'reference' => $reference,
                    'inflow' => 0.0,
                    'outflow' => $outflow,
                    'amount' => $outflow,
                    'direction' => 'outflow',
                ];
            }
        }

        $resolvedOpening = $openingBalance ?? 0.0;
        $computedEnding = round($resolvedOpening + $totalInflows - $totalOutflows, 2);
        $resolvedEnding = $reportedEndingBalance ?? $computedEnding;

        $dates = array_column($transactions, 'date');
        sort($dates);

        Log::info('Parsed Onyx ERP system ledger for bank reconciliation.', [
            'header_row' => $headerIdx + 1,
            'rows_count' => count($transactions),
            'opening_balance' => $resolvedOpening,
            'ending_balance' => $resolvedEnding,
            'computed_ending_balance' => $computedEnding,
        ]);

        return [
            'is_valid' => true,
            'header_row_number' => $headerIdx + 1,
            'opening_balance' => $resolvedOpening,
            'ending_balance' => $resolvedEnding,
            'computed_ending_balance' => $computedEnding,
            'total_inflows' => $totalInflows,
            'total_outflows' => $totalOutflows,
            'date_from' => $dates[0] ?? null,
            'date_to' => $dates !== [] ? $dates[count($dates) - 1] : null,
            'transactions' => $transactions,
        ];
    }

    /**
     * Parse full Al Rajhi Bank Statement (Format B monthly `.xlsx` or Format A daily `.xls`)
     * capturing ALL inflows & outflows plus opening/closing balances and 8-digit device cost centers.
     *
     * @return array<string, mixed>
     */
    public function parseBankStatement(UploadedFile|string $file): array
    {
        $path = $file instanceof UploadedFile ? $file->getRealPath() : $file;
        $spreadsheet = IOFactory::load($path);
        $rawRows = $spreadsheet->getActiveSheet()->toArray(null, true, false, false);

        [$headerIdx, $colMap, $statementFormat] = $this->alRajhiParser->detectHeaderRow($rawRows);
        if ($headerIdx === null || $statementFormat === null) {
            return [
                'is_valid' => false,
                'error' => 'لم يتم العثور على صف الترويسة في كشف حساب مصرف الراجحي (تفاصيل العملية أو ملاحظات / التفاصيل).',
                'opening_balance' => 0.0,
                'ending_balance' => 0.0,
                'transactions' => [],
            ];
        }

        $balanceColIdx = $this->detectBalanceColumn($rawRows[$headerIdx] ?? []);
        $devicesByPrefix = $this->alRajhiParser->indexDevicesByPrefix();
        $defaultFeeCostCenter = trim((string) config(
            'tools.bank_commission.fee_cost_center',
            config('tools.bank_commission.debit_cost_center', '106')
        ));
        if ($defaultFeeCostCenter === '') {
            $defaultFeeCostCenter = '106';
        }

        // Scan top metadata rows (above header) for opening/ending balances
        $openingBalance = $this->scanMetadataBalance($rawRows, 0, $headerIdx - 1, ['الرصيد الافتتاحي']);
        $endingBalance = $this->scanMetadataBalance($rawRows, 0, $headerIdx - 1, ['رصيد الاغلاق', 'الرصيد الختامي']);

        $transactions = [];
        $totalInflows = 0.0;
        $totalOutflows = 0.0;
        $firstRunningBalance = null;
        $firstRowInflow = 0.0;
        $firstRowOutflow = 0.0;
        $lastRunningBalance = null;
        $seq = 1;

        for ($i = $headerIdx + 1; $i < count($rawRows); $i++) {
            $row = $rawRows[$i];
            if (! is_array($row) || $this->alRajhiParser->isBlankRow($row)) {
                continue;
            }

            $rawDate = $colMap['date'] !== null ? ($row[$colMap['date']] ?? null) : null;
            $parsedDate = $this->spreadsheets->parseFlexibleDate($rawDate);

            // Rows without a valid Gregorian date are summary/metadata footer rows (e.g., `عدد عمليات الايداع`, `رصيد الاغلاق`)
            if (! $parsedDate) {
                if ($openingBalance === null) {
                    $openingBalance = $this->scanMetadataBalance($rawRows, $i, $i, ['الرصيد الافتتاحي']);
                }
                if ($endingBalance === null) {
                    $endingBalance = $this->scanMetadataBalance($rawRows, $i, $i, ['رصيد الاغلاق', 'الرصيد الختامي']);
                }

                continue;
            }

            $dateYmd = $parsedDate->format('Y-m-d');
            $type = trim((string) ($row[$colMap['details']] ?? ''));
            $notes = trim((string) ($row[$colMap['notes']] ?? ''));
            $rawCredit = $colMap['credit'] !== null ? ($row[$colMap['credit']] ?? null) : null;
            $rawDebit = $colMap['debit'] !== null ? ($row[$colMap['debit']] ?? null) : null;

            $inflow = round(max(0.0, $this->alRajhiParser->parseNumericAmount($rawCredit)), 2);
            $outflow = round(abs($this->alRajhiParser->parseNumericAmount($rawDebit)), 2);

            if ($inflow <= 0 && $outflow <= 0) {
                continue;
            }

            if ($balanceColIdx !== null && isset($row[$balanceColIdx]) && trim((string) $row[$balanceColIdx]) !== '') {
                $balVal = round($this->alRajhiParser->parseNumericAmount($row[$balanceColIdx]), 2);
                if ($firstRunningBalance === null) {
                    $firstRunningBalance = $balVal;
                    $firstRowInflow = $inflow;
                    $firstRowOutflow = $outflow;
                }
                $lastRunningBalance = $balVal;
            }

            $detailsCategory = $this->alRajhiParser->classifyDetails($type);
            $isPosCommission = $detailsCategory === AlRajhiBankStatementParser::CATEGORY_BANK_COMMISSION;
            $isGeneralBankFee = $detailsCategory === AlRajhiBankStatementParser::CATEGORY_BANK_FEE;
            $isBankFeeOrCommission = $isPosCommission || $isGeneralBankFee;

            $deviceNumber = $this->alRajhiParser->extractDeviceNumber($notes, allowStandaloneSixteenDigits: true);
            $device = $deviceNumber !== null ? ($devicesByPrefix[$deviceNumber] ?? null) : null;

            if ($isGeneralBankFee) {
                $costCenter = $defaultFeeCostCenter;
                $branchName = null;
                $deviceId = null;
            } elseif ($device !== null) {
                $cc = trim((string) ($device->branch?->cost_center ?? ''));
                $costCenter = $cc !== '' ? $cc : null;
                $branchName = $device->branch?->name;
                $deviceId = $device->id;
            } else {
                $costCenter = null;
                $branchName = null;
                $deviceId = null;
            }

            $normalizedType = $isGeneralBankFee ? $this->alRajhiParser->normalizeArabic($type) : $type;

            if ($inflow > 0) {
                $totalInflows = round($totalInflows + $inflow, 2);
                $transactions[] = [
                    'id' => 'bnk_'.$seq++,
                    'row_number' => $i + 1,
                    'date' => $dateYmd,
                    'type' => $normalizedType,
                    'notes' => $notes,
                    'device_number' => $deviceNumber,
                    'device_id' => $deviceId,
                    'branch_name' => $branchName,
                    'cost_center' => $costCenter,
                    'category' => $detailsCategory,
                    'is_bank_fee_or_commission' => false,
                    'inflow' => $inflow,
                    'outflow' => 0.0,
                    'amount' => $inflow,
                    'direction' => 'inflow',
                ];
            }

            if ($outflow > 0) {
                $totalOutflows = round($totalOutflows + $outflow, 2);
                $transactions[] = [
                    'id' => 'bnk_'.$seq++,
                    'row_number' => $i + 1,
                    'date' => $dateYmd,
                    'type' => $normalizedType,
                    'notes' => $notes,
                    'device_number' => $isGeneralBankFee ? null : $deviceNumber,
                    'device_id' => $deviceId,
                    'branch_name' => $branchName,
                    'cost_center' => $costCenter,
                    'category' => $detailsCategory,
                    'is_bank_fee_or_commission' => $isBankFeeOrCommission,
                    'inflow' => 0.0,
                    'outflow' => $outflow,
                    'amount' => $outflow,
                    'direction' => 'outflow',
                ];
            }
        }

        // Fallbacks when opening/ending metadata cells are absent
        if ($openingBalance === null) {
            $openingBalance = $firstRunningBalance !== null
                ? round($firstRunningBalance - $firstRowInflow + $firstRowOutflow, 2)
                : 0.0;
        }

        $computedEnding = round($openingBalance + $totalInflows - $totalOutflows, 2);
        $resolvedEnding = $endingBalance ?? $lastRunningBalance ?? $computedEnding;

        $dates = array_column($transactions, 'date');
        sort($dates);

        $formatLabel = $statementFormat === AlRajhiBankStatementParser::FORMAT_B
            ? 'كشف الراجحي الشهري (Format B · .xlsx)'
            : 'كشف الراجحي اليومي (Format A · .xls)';

        Log::info('Parsed Al Rajhi bank statement for bank reconciliation.', [
            'statement_format' => $statementFormat,
            'header_row' => $headerIdx + 1,
            'rows_count' => count($transactions),
            'opening_balance' => $openingBalance,
            'ending_balance' => $resolvedEnding,
            'computed_ending_balance' => $computedEnding,
        ]);

        return [
            'is_valid' => true,
            'statement_format' => $statementFormat,
            'statement_format_label' => $formatLabel,
            'header_row_number' => $headerIdx + 1,
            'opening_balance' => $openingBalance,
            'ending_balance' => $resolvedEnding,
            'computed_ending_balance' => $computedEnding,
            'total_inflows' => $totalInflows,
            'total_outflows' => $totalOutflows,
            'date_from' => $dates[0] ?? null,
            'date_to' => $dates !== [] ? $dates[count($dates) - 1] : null,
            'transactions' => $transactions,
        ];
    }

    /**
     * Dynamically detect Onyx ERP System Ledger header row containing:
     * `التاريخ`, `نوع المستند`, `رقم المستند`, `البيان`, `رقم المرجع`, `مدين`, `دائن`.
     *
     * @param  array<int, array<int, mixed>>  $rawRows
     * @return array{0: int|null, 1: array{date: int|null, doc_type: int|null, doc_number: int|null, description: int|null, reference: int|null, debit: int|null, credit: int|null, balance: int|null}}
     */
    private function detectSystemHeaderRow(array $rawRows): array
    {
        $maxScan = min(count($rawRows), 100);

        for ($i = 0; $i < $maxScan; $i++) {
            $row = $rawRows[$i];
            if (! is_array($row)) {
                continue;
            }

            $map = [
                'date' => null,
                'doc_type' => null,
                'doc_number' => null,
                'description' => null,
                'reference' => null,
                'debit' => null,
                'credit' => null,
                'balance' => null,
            ];

            foreach ($row as $colIdx => $cell) {
                $key = $this->normalizeArabicKey((string) $cell);
                if ($key === '') {
                    continue;
                }

                if ($map['date'] === null && mb_strpos($key, 'التاريخ') !== false && mb_strpos($key, 'هجري') === false) {
                    $map['date'] = (int) $colIdx;
                } elseif ($map['doc_type'] === null && mb_strpos($key, 'نوع المستند') !== false) {
                    $map['doc_type'] = (int) $colIdx;
                } elseif ($map['doc_number'] === null && mb_strpos($key, 'رقم المستند') !== false) {
                    $map['doc_number'] = (int) $colIdx;
                } elseif ($map['description'] === null && mb_strpos($key, 'البيان') !== false) {
                    $map['description'] = (int) $colIdx;
                } elseif ($map['reference'] === null && mb_strpos($key, 'رقم المرجع') !== false) {
                    $map['reference'] = (int) $colIdx;
                } elseif ($map['credit'] === null && mb_strpos($key, 'دائن') !== false && mb_strpos($key, 'مدين') === false) {
                    $map['credit'] = (int) $colIdx;
                } elseif ($map['debit'] === null && mb_strpos($key, 'مدين') !== false) {
                    $map['debit'] = (int) $colIdx;
                } elseif ($map['balance'] === null && mb_strpos($key, 'الرصيد') !== false) {
                    $map['balance'] = (int) $colIdx;
                }
            }

            if (
                $map['date'] !== null
                && $map['description'] !== null
                && $map['debit'] !== null
                && $map['credit'] !== null
                && ($map['doc_number'] !== null || $map['doc_type'] !== null)
            ) {
                return [$i, $map];
            }
        }

        return [null, [
            'date' => null,
            'doc_type' => null,
            'doc_number' => null,
            'description' => null,
            'reference' => null,
            'debit' => null,
            'credit' => null,
            'balance' => null,
        ]];
    }

    /**
     * @param  array<int, mixed>  $headerRow
     */
    private function detectBalanceColumn(array $headerRow): ?int
    {
        foreach ($headerRow as $colIdx => $cell) {
            $key = $this->normalizeArabicKey((string) $cell);
            if ($key === 'الرصيد' || mb_strpos($key, 'الرصيد') !== false) {
                return (int) $colIdx;
            }
        }

        return null;
    }

    /**
     * Scan metadata cells in rows [$startRow .. $endRow] for an Arabic balance label
     * and extract its associated numeric value (inline, adjacent cell, or cell directly below).
     *
     * @param  array<int, array<int, mixed>>  $rawRows
     * @param  array<int, string>  $labelNeedles
     */
    private function scanMetadataBalance(array $rawRows, int $startRow, int $endRow, array $labelNeedles): ?float
    {
        $end = min($endRow, count($rawRows) - 1);

        for ($r = max(0, $startRow); $r <= $end; $r++) {
            $row = $rawRows[$r] ?? null;
            if (! is_array($row)) {
                continue;
            }

            foreach ($row as $c => $cell) {
                $key = $this->normalizeArabicKey((string) $cell);
                if ($key === '') {
                    continue;
                }

                $matched = false;
                foreach ($labelNeedles as $needle) {
                    if (mb_strpos($key, $needle) !== false) {
                        $matched = true;
                        break;
                    }
                }

                if (! $matched) {
                    continue;
                }

                $extracted = $this->extractMetadataNumericValue($rawRows, $r, (int) $c);
                if ($extracted !== null) {
                    return round($extracted, 2);
                }
            }
        }

        return null;
    }

    /**
     * @param  array<int, array<int, mixed>>  $rawRows
     */
    private function extractMetadataNumericValue(array $rawRows, int $rowIdx, int $colIdx): ?float
    {
        $row = $rawRows[$rowIdx] ?? [];

        // 1. Check inline number inside the same label cell (e.g., `الرصيد الافتتاحي: 22,973.07 SAR`)
        $cellText = $this->normalizeDigits((string) ($row[$colIdx] ?? ''));
        if (preg_match('/(-?\d{1,3}(?:,\d{3})*(?:\.\d+)?|-?\d+(?:\.\d+)?)/', $cellText, $m)) {
            $candidate = str_replace(',', '', $m[1]);
            if (! $this->looksLikeAccountId($candidate)) {
                return (float) $candidate;
            }
        }

        // 2. Check immediate neighboring cells on the same row (only step 2 cols if the adjacent cell is empty padding)
        $directions = [1, -1];
        foreach ($directions as $dir) {
            $adj1 = $colIdx + $dir;
            if (! array_key_exists($adj1, $row)) {
                continue;
            }
            $parsed1 = $this->tryParseBalanceCell($row[$adj1]);
            if ($parsed1 !== null) {
                return $parsed1;
            }
            // Only look one cell further in this direction if the immediate cell was blank (merged-cell padding)
            if (trim((string) ($row[$adj1] ?? '')) === '') {
                $adj2 = $colIdx + (2 * $dir);
                if (array_key_exists($adj2, $row)) {
                    $parsed2 = $this->tryParseBalanceCell($row[$adj2]);
                    if ($parsed2 !== null) {
                        return $parsed2;
                    }
                }
            }
        }

        // 3. Check cell directly below the label (common Al Rajhi header summary table)
        if (isset($rawRows[$rowIdx + 1][$colIdx])) {
            $parsed = $this->tryParseBalanceCell($rawRows[$rowIdx + 1][$colIdx]);
            if ($parsed !== null) {
                return $parsed;
            }
        }

        return null;
    }

    private function tryParseBalanceCell(mixed $raw): ?float
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        if (is_int($raw) || is_float($raw)) {
            $str = (string) $raw;

            return $this->looksLikeAccountId($str) ? null : (float) $raw;
        }

        $str = $this->normalizeDigits(trim((string) $raw));
        if ($str === '') {
            return null;
        }

        // Reject text labels or dates (e.g. 01/10/2026)
        if (preg_match('/\d{1,4}[\/\-]\d{1,2}[\/\-]\d{1,4}/', $str)) {
            return null;
        }

        // Strip common currency suffixes (SAR, ر.س, ريال) before checking strictly numeric
        $stripped = trim(str_ireplace(['SAR', 'ر.س', 'ريال', 'CR', 'DR'], '', $str));
        $stripped = str_replace([',', '٬', '،', ' '], '', $stripped);

        $isParenNeg = str_starts_with($stripped, '(') && str_ends_with($stripped, ')');
        if ($isParenNeg) {
            $stripped = substr($stripped, 1, -1);
        }

        if ($stripped === '' || ! is_numeric($stripped) || $this->looksLikeAccountId($stripped)) {
            return null;
        }

        $val = (float) $stripped;

        return $isParenNeg ? -abs($val) : $val;
    }

    private function looksLikeAccountId(string $numericStr): bool
    {
        $digitsOnly = ltrim($numericStr, '+-');

        return ! str_contains($digitsOnly, '.') && strlen($digitsOnly) >= 12;
    }

    private function normalizeDigits(string $value): string
    {
        return strtr($value, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
    }

    /**
     * Normalize Arabic text for tolerant keyword matching (hamza/diacritic/spacing insensitive).
     */
    private function normalizeArabicKey(string $value): string
    {
        $clean = $this->alRajhiParser->normalizeArabic($value);
        $clean = str_replace(['أ', 'إ', 'آ', 'ٱ'], 'ا', $clean);
        $clean = str_replace('ى', 'ي', $clean);

        return $clean;
    }
}
