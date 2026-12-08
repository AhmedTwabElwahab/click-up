<?php

namespace App\Domains\Tools\Actions;

use App\Domains\Tools\Services\SpreadsheetService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;

class UniversalStatementParser
{
    /** @var array<int, string> */
    private const OPENING_KEYWORDS = [
        'الرصيد الافتتاحي',
        'رصيد افتتاحي',
        'رصيد اول المدة',
        'رصيد اول الفتره',
        'رصيد مرحل',
        'opening balance',
        'opening bal',
        'balance b/f',
        'balance b/d',
        'brought forward',
        'b/f',
    ];

    /** @var array<int, string> */
    private const ENDING_KEYWORDS = [
        'رصيد الاغلاق',
        'الرصيد الختامي',
        'الرصيد النهائي',
        'اجمالي الرصيد عليكم',
        'اجمالي الرصيد لكم',
        'closing balance',
        'ending balance',
        'closing bal',
        'balance c/f',
        'final balance',
    ];

    /** @var array<int, string> */
    private const SUMMARY_FOOTER_KEYWORDS = [
        'اجمالي العمليات',
        'اجمالي الحركات',
        'عدد عمليات الايداع',
        'مجموع مبلغ الايداعات',
        'عدد عمليات السحب',
        'مجموع مبلغ السحوبات',
        'grand total',
        'sub total',
        'subtotal',
        'total deposits',
        'total withdrawals',
        'total debit',
        'total credit',
    ];

    /** @var array<int, string> */
    private const ARABIC_FEE_KEYWORDS = [
        'عمولة',
        'عموله',
        'رسوم',
        'رسم',
        'مدين التاجر',
        'ضريبة',
        'ضريبه',
    ];

    public function __construct(
        private readonly SpreadsheetService $spreadsheets,
        private readonly AlRajhiBankStatementParser $alRajhiParser,
    ) {}

    /**
     * Load raw rows from `.xlsx`, `.xls`, or `.csv` with multi-line CSV delimiter sniffing.
     *
     * @return array<int, array<int, mixed>>
     */
    public function loadRawRows(UploadedFile|string $file): array
    {
        $path = $file instanceof UploadedFile ? $file->getRealPath() : $file;
        $ext = strtolower($file instanceof UploadedFile
            ? (string) $file->getClientOriginalExtension()
            : pathinfo($file, PATHINFO_EXTENSION));

        if (in_array($ext, ['csv', 'txt'], true)) {
            $reader = new Csv;
            $reader->setInputEncoding('UTF-8');
            $reader->setFallbackEncoding('CP1256');
            $reader->setDelimiter($this->sniffCsvDelimiter($path));
            $spreadsheet = $reader->load($path);
        } else {
            $spreadsheet = IOFactory::load($path);
        }

        return $spreadsheet->getActiveSheet()->toArray(null, true, false, false);
    }

    /**
     * Inspect an uploaded bank or ERP file (scanning first 30 rows) and return auto-detected
     * header row, column mapping, columns dropdown options, and auto-extracted opening/closing balances.
     *
     * @return array<string, mixed>
     */
    public function inspectFile(UploadedFile|string $file, string $side = 'bank'): array
    {
        $rawRows = $this->loadRawRows($file);
        $detected = $this->detectHeaderAndColumns($rawRows, $side);

        $headerIdx = $detected['header_row_index'];
        $dataStartIdx = $detected['data_start_index'] ?? (($headerIdx ?? 0) + 1);
        $mapping = $detected['mapping'];
        $amountMode = $detected['amount_mode'];

        $maxCols = 0;
        $scanLimit = min(count($rawRows), max(($headerIdx ?? 0) + 10, 14));
        for ($r = 0; $r < $scanLimit; $r++) {
            if (is_array($rawRows[$r])) {
                $maxCols = max($maxCols, count($rawRows[$r]));
            }
        }

        $headerRow = $headerIdx !== null ? ($rawRows[$headerIdx] ?? []) : ($rawRows[0] ?? []);
        $sampleRow = $this->findFirstSampleDataRow($rawRows, $dataStartIdx);
        $columns = [];

        for ($c = 0; $c < $maxCols; $c++) {
            $label = trim((string) ($headerRow[$c] ?? ''));
            if ($detected['merged_sub_row'] && $headerIdx !== null) {
                $sub = trim((string) ($rawRows[$headerIdx + 1][$c] ?? ''));
                if ($sub !== '' && $sub !== $label) {
                    $label = $label !== '' ? "{$label} / {$sub}" : $sub;
                }
            }
            $sample = $sampleRow !== null ? trim((string) ($sampleRow[$c] ?? '')) : '';

            $columns[] = [
                'index' => $c,
                'letter' => Coordinate::stringFromColumnIndex($c + 1),
                'label' => $label !== '' ? $label : 'Column '.Coordinate::stringFromColumnIndex($c + 1),
                'sample' => mb_substr($sample, 0, 48),
            ];
        }

        // Also run a lightweight parse pass to pre-populate detected Opening & Closing balances in UI
        $parsedPreview = $headerIdx !== null
            ? $this->parseFromRawRows($rawRows, $side, null, null, null, $detected)
            : null;

        return [
            'is_detected' => $headerIdx !== null,
            'side' => $side,
            'header_row_index' => $headerIdx ?? 0,
            'header_row_number' => ($headerIdx ?? 0) + 1,
            'data_start_index' => $dataStartIdx,
            'amount_mode' => $amountMode,
            'statement_format' => $detected['statement_format'],
            'statement_format_label' => $detected['statement_format_label'],
            'mapping' => $mapping,
            'columns' => $columns,
            'opening_balance' => $parsedPreview['opening_balance'] ?? 0.0,
            'ending_balance' => $parsedPreview['ending_balance'] ?? 0.0,
            'rows_count' => count($parsedPreview['transactions'] ?? []),
            'date_swaps_fixed' => $parsedPreview['date_swaps_fixed'] ?? 0,
            'date_from' => $parsedPreview['date_from'] ?? null,
            'date_to' => $parsedPreview['date_to'] ?? null,
        ];
    }

    /**
     * Parse ANY ERP System Ledger (Onyx ERP, Qoyod, Daftra, SAP, etc.).
     * Polarity: Debit = Inflow (+), Credit = Outflow (-).
     *
     * @param  array<string, mixed>|null  $mappingOverride
     * @return array<string, mixed>
     */
    public function parseSystemLedger(
        UploadedFile|string $file,
        ?array $mappingOverride = null,
        ?float $openingOverride = null,
        ?float $endingOverride = null,
    ): array {
        $rawRows = $this->loadRawRows($file);

        return $this->parseFromRawRows($rawRows, 'system', $mappingOverride, $openingOverride, $endingOverride);
    }

    /**
     * Parse ANY Bank Statement (Al Rajhi A/B, Riyad, SNB/AlAhli, Alinma, AlBilad, SAB, International).
     * Polarity: Credit / positive Amount = Inflow (+), abs(Debit) / negative Amount = Outflow (-).
     *
     * @param  array<string, mixed>|null  $mappingOverride
     * @return array<string, mixed>
     */
    public function parseBankStatement(
        UploadedFile|string $file,
        ?array $mappingOverride = null,
        ?float $openingOverride = null,
        ?float $endingOverride = null,
    ): array {
        $rawRows = $this->loadRawRows($file);

        return $this->parseFromRawRows($rawRows, 'bank', $mappingOverride, $openingOverride, $endingOverride);
    }

    /**
     * Critical Excel Date-Swap Fix (`DD/MM/YYYY` vs `MM/DD/YYYY`):
     * Detects the dominant (Year, Month) cluster across all statement rows (e.g., >60% in 2026-11).
     * Whenever a cell parsed from an Excel date serial (or distant month outlier) has `day <= 12`
     * and `month !== dominantMonth` while swapping `month <-> day` matches `dominantMonth`
     * (e.g. `2026-01-11` -> `2026-11-01`), automatically swaps month and day!
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{rows: array<int, array<string, mixed>>, swaps_fixed: int, dominant_period: string|null}
     */
    public function normalizeStatementDates(array $rows): array
    {
        $total = count($rows);
        if ($total < 3) {
            return ['rows' => $rows, 'swaps_fixed' => 0, 'dominant_period' => null];
        }

        $ymCounts = [];
        foreach ($rows as $row) {
            $date = (string) ($row['date'] ?? '');
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
                $ym = "{$m[1]}-{$m[2]}";
                $ymCounts[$ym] = ($ymCounts[$ym] ?? 0) + 1;
            }
        }

        if ($ymCounts === []) {
            return ['rows' => $rows, 'swaps_fixed' => 0, 'dominant_period' => null];
        }

        arsort($ymCounts);
        $dominantPeriod = (string) array_key_first($ymCounts);
        $dominantCount = (int) $ymCounts[$dominantPeriod];
        [$dominantYear, $dominantMonth] = array_map('intval', explode('-', $dominantPeriod));

        $swappableCount = 0;
        foreach ($rows as $row) {
            $date = (string) ($row['date'] ?? '');
            if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
                continue;
            }
            $y = (int) $m[1];
            $mo = (int) $m[2];
            $d = (int) $m[3];

            if ($y === $dominantYear && $d <= 12 && $mo !== $dominantMonth && $d === $dominantMonth && checkdate($d, $mo, $y)) {
                $swappableCount++;
            }
        }

        $dominantRatio = $dominantCount / $total;
        $clusterCoverage = ($dominantCount + $swappableCount) / $total;

        // Require either >60% dominant month cluster OR >=85% combined cluster with >=3 dominant rows
        if ($dominantRatio < 0.60 && ! ($dominantCount >= 3 && $clusterCoverage >= 0.85)) {
            return ['rows' => $rows, 'swaps_fixed' => 0, 'dominant_period' => $dominantPeriod];
        }

        $swapsFixed = 0;
        foreach ($rows as &$row) {
            $date = (string) ($row['date'] ?? '');
            if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
                continue;
            }
            $y = (int) $m[1];
            $mo = (int) $m[2];
            $d = (int) $m[3];

            if ($y !== $dominantYear || $d > 12 || $mo === $dominantMonth || $d !== $dominantMonth) {
                continue;
            }
            if (! checkdate($d, $mo, $y)) {
                continue;
            }

            $isSerial = ! empty($row['is_excel_serial']);
            $isDistantMonth = abs($mo - $dominantMonth) >= 2;

            if ($isSerial || $isDistantMonth) {
                $row['date'] = sprintf('%04d-%02d-%02d', $y, $d, $mo);
                $row['date_was_swapped'] = true;
                $swapsFixed++;
            }
        }
        unset($row);

        if ($swapsFixed > 0) {
            Log::info('Auto-corrected Excel DD/MM vs MM/DD swapped dates in bank reconciliation statement.', [
                'dominant_period' => $dominantPeriod,
                'swaps_fixed' => $swapsFixed,
                'total_rows' => $total,
            ]);
        }

        return [
            'rows' => $rows,
            'swaps_fixed' => $swapsFixed,
            'dominant_period' => $dominantPeriod,
        ];
    }

    /**
     * Classify whether a bank outflow row is a Bank Fee / Commission / VAT charge across ANY bank.
     */
    public function isUniversalBankFee(string $type, string $notes): bool
    {
        $alRajhiCat = $this->alRajhiParser->classifyDetails($type);
        if (in_array($alRajhiCat, [
            AlRajhiBankStatementParser::CATEGORY_BANK_COMMISSION,
            AlRajhiBankStatementParser::CATEGORY_BANK_FEE,
        ], true)) {
            return true;
        }

        $combined = $this->normalizeArabicKey("{$type} {$notes}");
        foreach (self::ARABIC_FEE_KEYWORDS as $kw) {
            if (mb_strpos($combined, $kw) !== false) {
                return true;
            }
        }

        // Word-boundary English check so unrelated words like "Private" never match "VAT"
        if (preg_match('/\b(?:fee|fees|charge|charges|commission|commissions|vat)\b/i', "{$type} {$notes}")) {
            return true;
        }

        return false;
    }

    /**
     * @param  array<int, array<int, mixed>>  $rawRows
     * @param  array<string, mixed>|null  $mappingOverride
     * @param  array<string, mixed>|null  $preDetected
     * @return array<string, mixed>
     */
    private function parseFromRawRows(
        array $rawRows,
        string $side,
        ?array $mappingOverride,
        ?float $openingOverride,
        ?float $endingOverride,
        ?array $preDetected = null,
    ): array {
        $detected = $preDetected ?? $this->detectHeaderAndColumns($rawRows, $side);

        $headerIdx = isset($mappingOverride['header_row_index']) && is_numeric($mappingOverride['header_row_index'])
            ? (int) $mappingOverride['header_row_index']
            : $detected['header_row_index'];

        $dataStartIdx = isset($mappingOverride['header_row_index']) && is_numeric($mappingOverride['header_row_index'])
            ? ((int) $mappingOverride['header_row_index']) + 1
            : ($detected['data_start_index'] ?? (($headerIdx ?? 0) + 1));

        $mapping = $detected['mapping'];
        if (is_array($mappingOverride)) {
            foreach (['date', 'debit', 'credit', 'amount', 'description', 'notes', 'reference', 'doc_number', 'doc_type', 'balance'] as $field) {
                if (array_key_exists($field, $mappingOverride)) {
                    $val = $mappingOverride[$field];
                    $mapping[$field] = ($val === null || $val === '') ? null : (int) $val;
                }
            }
        }

        $amountMode = isset($mappingOverride['amount_mode']) && in_array($mappingOverride['amount_mode'], ['split', 'single'], true)
            ? (string) $mappingOverride['amount_mode']
            : (
                ($mapping['debit'] !== null || $mapping['credit'] !== null)
                    ? 'split'
                    : ($mapping['amount'] !== null ? 'single' : $detected['amount_mode'])
            );

        $hasMonetaryCol = $amountMode === 'single'
            ? $mapping['amount'] !== null
            : ($mapping['debit'] !== null || $mapping['credit'] !== null);

        if ($headerIdx === null || $mapping['date'] === null || ! $hasMonetaryCol) {
            return [
                'is_valid' => false,
                'error' => $side === 'system'
                    ? 'لم يتم العثور على صف الترويسة في كشف حساب السيستم (التاريخ، مدين/دائن أو المبلغ). يمكنك تحديد الأعمدة يدوياً من إعدادات الأعمدة.'
                    : 'لم يتم العثور على صف الترويسة في كشف حساب البنك (التاريخ، مدين/دائن أو المبلغ). يمكنك تحديد الأعمدة يدوياً من إعدادات الأعمدة.',
                'opening_balance' => 0.0,
                'ending_balance' => 0.0,
                'transactions' => [],
            ];
        }

        $devicesByPrefix = $side === 'bank' ? $this->alRajhiParser->indexDevicesByPrefix() : [];
        $defaultFeeCostCenter = trim((string) config(
            'tools.bank_commission.fee_cost_center',
            config('tools.bank_commission.debit_cost_center', '106')
        )) ?: '106';

        // Scan top metadata rows (above header) for opening & closing balances
        $openingBalance = $this->scanMetadataBalance($rawRows, 0, $headerIdx - 1, self::OPENING_KEYWORDS);
        $reportedEndingBalance = $this->scanMetadataBalance($rawRows, 0, $headerIdx - 1, self::ENDING_KEYWORDS);

        $transactions = [];
        $totalInflows = 0.0;
        $totalOutflows = 0.0;
        $firstRunningBalance = null;
        $firstInflow = 0.0;
        $firstOutflow = 0.0;
        $lastRunningBalance = null;
        $seq = 1;
        $prefix = $side === 'system' ? 'sys_' : 'bnk_';

        for ($i = $dataStartIdx; $i < count($rawRows); $i++) {
            $row = $rawRows[$i];
            if (! is_array($row) || $this->alRajhiParser->isBlankRow($row)) {
                continue;
            }

            $rawDate = $row[$mapping['date']] ?? null;
            $docType = $mapping['doc_type'] !== null ? trim((string) ($row[$mapping['doc_type']] ?? '')) : '';
            $docNumber = $mapping['doc_number'] !== null ? trim((string) ($row[$mapping['doc_number']] ?? '')) : '';
            $reference = $mapping['reference'] !== null ? trim((string) ($row[$mapping['reference']] ?? '')) : '';
            $desc1 = $mapping['description'] !== null ? trim((string) ($row[$mapping['description']] ?? '')) : '';
            $desc2 = $mapping['notes'] !== null ? trim((string) ($row[$mapping['notes']] ?? '')) : '';
            $rawDebit = $mapping['debit'] !== null ? ($row[$mapping['debit']] ?? null) : null;
            $rawCredit = $mapping['credit'] !== null ? ($row[$mapping['credit']] ?? null) : null;
            $rawAmount = $mapping['amount'] !== null ? ($row[$mapping['amount']] ?? null) : null;
            $rawBalance = $mapping['balance'] !== null ? ($row[$mapping['balance']] ?? null) : null;

            $textKey = $this->normalizeArabicKey("{$docType} {$docNumber} {$reference} {$desc1} {$desc2}");
            $fullRowKey = $this->normalizeArabicKey(implode(' ', array_map(fn ($v) => (string) ($v ?? ''), $row)));

            // 1. Opening Balance row inside table (e.g., Onyx `الرصيد الإفتتاحي` or Qoyod `Opening Balance`)
            if ($openingBalance === null && $this->containsAny($textKey !== '' ? $textKey : $fullRowKey, self::OPENING_KEYWORDS)) {
                $openingBalance = $this->extractRowBalance($rawRows, $i, $mapping, $rawDebit, $rawCredit, $rawAmount, $rawBalance, $amountMode, $side, self::OPENING_KEYWORDS);

                continue;
            }

            // 2. Ending / Closing Balance footer row (e.g., `إجمالي الرصيد عليكم`, `رصيد الاغلاق`, `Closing Balance`)
            if ($this->containsAny($textKey !== '' ? $textKey : $fullRowKey, self::ENDING_KEYWORDS)) {
                $bal = $this->extractRowBalance($rawRows, $i, $mapping, $rawDebit, $rawCredit, $rawAmount, $rawBalance, $amountMode, $side, self::ENDING_KEYWORDS);
                if ($bal !== null) {
                    if ($side === 'system' && mb_strpos($fullRowKey, 'اجمالي الرصيد لكم') !== false && $bal > 0) {
                        $bal = -abs($bal);
                    }
                    $reportedEndingBalance = round($bal, 2);
                }

                continue;
            }

            // 3. Summary / totals footer rows to ignore
            if (
                $this->containsAny($textKey !== '' ? $textKey : $fullRowKey, self::SUMMARY_FOOTER_KEYWORDS)
                || in_array($textKey, ['الاجمالي', 'المجموع', 'total', 'totals'], true)
            ) {
                continue;
            }

            // Parse date & remember if cell was a numeric Excel date serial (for Date-Swap normalization!)
            $isExcelSerial = is_numeric($rawDate) && (float) $rawDate > 20000 && (float) $rawDate < 80000;
            $parsedDate = $this->spreadsheets->parseFlexibleDate($rawDate);

            // Rows without a valid date are bottom metadata/summary rows — scan them for ending balance just in case
            if (! $parsedDate) {
                if ($openingBalance === null) {
                    $openingBalance = $this->scanMetadataBalance($rawRows, $i, $i, self::OPENING_KEYWORDS);
                }
                if ($reportedEndingBalance === null) {
                    $reportedEndingBalance = $this->scanMetadataBalance($rawRows, $i, $i, self::ENDING_KEYWORDS);
                }

                continue;
            }

            $dateYmd = $parsedDate->format('Y-m-d');

            $inflow = 0.0;
            $outflow = 0.0;

            if ($amountMode === 'single') {
                $signed = round($this->alRajhiParser->parseNumericAmount($rawAmount), 2);
                if (abs($signed) < 0.01) {
                    continue;
                }
                if ($signed > 0) {
                    $inflow = $signed;
                } else {
                    $outflow = abs($signed);
                }
            } else {
                $debitVal = round(abs($this->alRajhiParser->parseNumericAmount($rawDebit)), 2);
                $creditVal = round(abs($this->alRajhiParser->parseNumericAmount($rawCredit)), 2);

                if ($debitVal < 0.01 && $creditVal < 0.01) {
                    continue;
                }

                if ($side === 'system') {
                    // ERP Asset Cash/Bank Account: Debit = Inflow +, Credit = Outflow -
                    $inflow = $debitVal;
                    $outflow = $creditVal;
                } else {
                    // Bank Statement: Credit = Inflow +, Debit = Outflow -
                    $inflow = $creditVal;
                    $outflow = $debitVal;
                }
            }

            if ($rawBalance !== null && trim((string) $rawBalance) !== '') {
                $balVal = round($this->alRajhiParser->parseNumericAmount($rawBalance), 2);
                if ($firstRunningBalance === null) {
                    $firstRunningBalance = $balVal;
                    $firstInflow = $inflow;
                    $firstOutflow = $outflow;
                }
                $lastRunningBalance = $balVal;
            }

            $combinedNarrative = trim($desc1.($desc2 !== '' && $desc2 !== $desc1 ? " — {$desc2}" : ''));
            $deviceNumber = $this->alRajhiParser->extractDeviceNumber("{$desc2} {$desc1} {$reference}", allowStandaloneSixteenDigits: true);

            if ($side === 'system') {
                $displayRef = $reference !== '' ? $reference : $docNumber;

                if ($inflow > 0) {
                    $totalInflows = round($totalInflows + $inflow, 2);
                    $transactions[] = [
                        'id' => $prefix.$seq++,
                        'row_number' => $i + 1,
                        'date' => $dateYmd,
                        'is_excel_serial' => $isExcelSerial,
                        'doc_type' => $docType,
                        'doc_number' => $docNumber,
                        'description' => $combinedNarrative,
                        'reference' => $displayRef,
                        'device_number' => $deviceNumber,
                        'inflow' => $inflow,
                        'outflow' => 0.0,
                        'amount' => $inflow,
                        'direction' => 'inflow',
                    ];
                }

                if ($outflow > 0) {
                    $totalOutflows = round($totalOutflows + $outflow, 2);
                    $transactions[] = [
                        'id' => $prefix.$seq++,
                        'row_number' => $i + 1,
                        'date' => $dateYmd,
                        'is_excel_serial' => $isExcelSerial,
                        'doc_type' => $docType,
                        'doc_number' => $docNumber,
                        'description' => $combinedNarrative,
                        'reference' => $displayRef,
                        'device_number' => $deviceNumber,
                        'inflow' => 0.0,
                        'outflow' => $outflow,
                        'amount' => $outflow,
                        'direction' => 'outflow',
                    ];
                }
            } else {
                $type = $desc1 !== '' ? $desc1 : ($docType !== '' ? $docType : $desc2);
                $notes = $desc2 !== '' ? $desc2 : $desc1;
                $detailsCategory = $this->alRajhiParser->classifyDetails($type);
                $isUniversalFee = $this->isUniversalBankFee($type, $notes);
                $isGeneralFee = $detailsCategory === AlRajhiBankStatementParser::CATEGORY_BANK_FEE
                    || ($isUniversalFee && $deviceNumber === null);

                $device = $deviceNumber !== null ? ($devicesByPrefix[$deviceNumber] ?? null) : null;
                if ($isGeneralFee) {
                    $costCenter = $defaultFeeCostCenter;
                    $branchName = null;
                    $deviceId = null;
                } elseif ($device !== null) {
                    $cc = trim((string) ($device->branch?->cost_center ?? ''));
                    $costCenter = $cc !== '' ? $cc : ($isUniversalFee ? $defaultFeeCostCenter : null);
                    $branchName = $device->branch?->name;
                    $deviceId = $device->id;
                } else {
                    $costCenter = $isUniversalFee ? $defaultFeeCostCenter : null;
                    $branchName = null;
                    $deviceId = null;
                }

                $normalizedType = $detailsCategory === AlRajhiBankStatementParser::CATEGORY_BANK_FEE
                    ? $this->alRajhiParser->normalizeArabic($type)
                    : $type;

                if ($inflow > 0) {
                    $totalInflows = round($totalInflows + $inflow, 2);
                    $transactions[] = [
                        'id' => $prefix.$seq++,
                        'row_number' => $i + 1,
                        'date' => $dateYmd,
                        'is_excel_serial' => $isExcelSerial,
                        'type' => $normalizedType,
                        'notes' => $notes,
                        'reference' => $reference !== '' ? $reference : $docNumber,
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
                        'id' => $prefix.$seq++,
                        'row_number' => $i + 1,
                        'date' => $dateYmd,
                        'is_excel_serial' => $isExcelSerial,
                        'type' => $normalizedType,
                        'notes' => $notes,
                        'reference' => $reference !== '' ? $reference : $docNumber,
                        'device_number' => $isGeneralFee ? null : $deviceNumber,
                        'device_id' => $deviceId,
                        'branch_name' => $branchName,
                        'cost_center' => $costCenter,
                        'category' => $detailsCategory,
                        'is_bank_fee_or_commission' => $isUniversalFee,
                        'inflow' => 0.0,
                        'outflow' => $outflow,
                        'amount' => $outflow,
                        'direction' => 'outflow',
                    ];
                }
            }
        }

        // Apply Critical Excel Date-Swap Fix (`DD/MM/YYYY` vs `MM/DD/YYYY`) across all normalized rows
        $dateNorm = $this->normalizeStatementDates($transactions);
        $transactions = $dateNorm['rows'];
        $dateSwapsFixed = $dateNorm['swaps_fixed'];

        // Resolve Opening & Ending balances (with UI numeric overrides taking highest priority)
        if ($openingBalance === null) {
            $openingBalance = $firstRunningBalance !== null
                ? round($firstRunningBalance - $firstInflow + $firstOutflow, 2)
                : 0.0;
        }
        $resolvedOpening = $openingOverride !== null ? round($openingOverride, 2) : round($openingBalance, 2);

        $computedEnding = round($resolvedOpening + $totalInflows - $totalOutflows, 2);
        $resolvedEnding = $endingOverride !== null
            ? round($endingOverride, 2)
            : ($reportedEndingBalance ?? $lastRunningBalance ?? $computedEnding);

        $dates = array_column($transactions, 'date');
        sort($dates);

        Log::info('UniversalStatementParser normalized statement.', [
            'side' => $side,
            'statement_format' => $detected['statement_format'],
            'header_row' => $headerIdx + 1,
            'amount_mode' => $amountMode,
            'rows_count' => count($transactions),
            'date_swaps_fixed' => $dateSwapsFixed,
            'opening_balance' => $resolvedOpening,
            'ending_balance' => $resolvedEnding,
        ]);

        return [
            'is_valid' => true,
            'side' => $side,
            'statement_format' => $detected['statement_format'],
            'statement_format_label' => $detected['statement_format_label'],
            'header_row_number' => $headerIdx + 1,
            'amount_mode' => $amountMode,
            'mapping' => $mapping,
            'opening_balance' => $resolvedOpening,
            'ending_balance' => round($resolvedEnding, 2),
            'computed_ending_balance' => $computedEnding,
            'total_inflows' => $totalInflows,
            'total_outflows' => $totalOutflows,
            'date_swaps_fixed' => $dateSwapsFixed,
            'dominant_period' => $dateNorm['dominant_period'],
            'date_from' => $dates[0] ?? null,
            'date_to' => $dates !== [] ? $dates[count($dates) - 1] : null,
            'transactions' => $transactions,
        ];
    }

    /**
     * Scan first 30 rows to detect the true table header row and score Arabic & English keywords.
     * Preserves native Al Rajhi Format A/B detection while supporting ANY Saudi/International bank or ERP.
     *
     * @param  array<int, array<int, mixed>>  $rawRows
     * @return array{header_row_index: int|null, data_start_index: int|null, merged_sub_row: bool, amount_mode: string, statement_format: string, statement_format_label: string, mapping: array<string, int|null>}
     */
    private function detectHeaderAndColumns(array $rawRows, string $side): array
    {
        // Fast-path: preserve exact Al Rajhi Format A / Format B detection on Bank side
        if ($side === 'bank') {
            [$rajhiIdx, $rajhiCols, $rajhiFormat] = $this->alRajhiParser->detectHeaderRow($rawRows);
            if ($rajhiIdx !== null && $rajhiFormat !== null) {
                $headerRow = $rawRows[$rajhiIdx] ?? [];
                $balanceCol = null;
                $refCol = null;
                foreach ($headerRow as $cIdx => $cell) {
                    $k = mb_strtolower($this->normalizeArabicKey((string) $cell));
                    if ($balanceCol === null && mb_strpos($k, 'الرصيد') !== false) {
                        $balanceCol = (int) $cIdx;
                    }
                    if ($refCol === null && (mb_strpos($k, 'المرجع') !== false || mb_strpos($k, 'ref') !== false)) {
                        $refCol = (int) $cIdx;
                    }
                }

                return [
                    'header_row_index' => $rajhiIdx,
                    'data_start_index' => $rajhiIdx + 1,
                    'merged_sub_row' => false,
                    'amount_mode' => 'split',
                    'statement_format' => $rajhiFormat,
                    'statement_format_label' => $rajhiFormat === AlRajhiBankStatementParser::FORMAT_B
                        ? 'كشف الراجحي الشهري (Format B · .xlsx)'
                        : 'كشف الراجحي اليومي (Format A · .xls)',
                    'mapping' => [
                        'date' => $rajhiCols['date'],
                        'debit' => $rajhiCols['debit'],
                        'credit' => $rajhiCols['credit'],
                        'amount' => null,
                        'description' => $rajhiCols['details'],
                        'notes' => $rajhiCols['notes'],
                        'reference' => $refCol,
                        'doc_number' => null,
                        'doc_type' => null,
                        'balance' => $balanceCol,
                    ],
                ];
            }
        }

        // Universal keyword-scoring scanner across the first 30 rows
        $maxScan = min(count($rawRows), 30);
        $bestScore = 0;
        $best = [
            'header_row_index' => null,
            'data_start_index' => null,
            'merged_sub_row' => false,
            'amount_mode' => 'split',
            'statement_format' => 'universal',
            'statement_format_label' => $this->detectBannerLabel($rawRows, $side),
            'mapping' => $this->emptyMapping(),
        ];

        for ($r = 0; $r < $maxScan; $r++) {
            $row = $rawRows[$r] ?? null;
            if (! is_array($row) || $this->alRajhiParser->isBlankRow($row)) {
                continue;
            }

            [$score, $map, $mode] = $this->scoreHeaderCells($row);

            // Handle 2-row merged headers (e.g., row r has Date/Description, row r+1 has Debit/Credit)
            $mergedSubRow = false;
            if ($map['date'] !== null && $map['debit'] === null && $map['credit'] === null && $map['amount'] === null && isset($rawRows[$r + 1]) && is_array($rawRows[$r + 1])) {
                $combined = $row;
                foreach ($rawRows[$r + 1] as $cIdx => $subCell) {
                    $subStr = trim((string) ($subCell ?? ''));
                    if ($subStr !== '') {
                        $baseStr = trim((string) ($combined[$cIdx] ?? ''));
                        $combined[$cIdx] = $baseStr !== '' ? "{$baseStr} {$subStr}" : $subStr;
                    }
                }
                [$mergedScore, $mergedMap, $mergedMode] = $this->scoreHeaderCells($combined);
                if ($mergedScore > $score && ($mergedMap['debit'] !== null || $mergedMap['credit'] !== null || $mergedMap['amount'] !== null)) {
                    $score = $mergedScore;
                    $map = $mergedMap;
                    $mode = $mergedMode;
                    $mergedSubRow = true;
                }
            }

            $hasCore = $map['date'] !== null && ($map['debit'] !== null || $map['credit'] !== null || $map['amount'] !== null);
            if ($hasCore && $score > $bestScore) {
                $bestScore = $score;
                $best['header_row_index'] = $r;
                $best['data_start_index'] = $r + ($mergedSubRow ? 2 : 1);
                $best['merged_sub_row'] = $mergedSubRow;
                $best['amount_mode'] = $mode;
                $best['mapping'] = $map;
            }
        }

        return $best;
    }

    /**
     * @param  array<int, mixed>  $row
     * @return array{0: int, 1: array<string, int|null>, 2: string}
     */
    private function scoreHeaderCells(array $row): array
    {
        $map = $this->emptyMapping();
        $score = 0;

        foreach ($row as $colIdx => $cell) {
            $lower = mb_strtolower($this->normalizeArabicKey((string) $cell));
            if ($lower === '' || mb_strlen($lower) > 55) {
                continue;
            }

            // Date
            if ($map['date'] === null && $this->matchesHeaderList($lower, [
                'التاريخ الميلادي', 'تاريخ العملية', 'تاريخ العمليه', 'تاريخ القيد', 'تاريخ المستند', 'التاريخ', 'تاريخ',
                'transaction date', 'posting date', 'value date', 'trans date', 'doc date', 'date',
            ]) && mb_strpos($lower, 'هجري') === false) {
                $map['date'] = (int) $colIdx;
                $score += 3;

                continue;
            }

            // Credit / Deposit
            if ($map['credit'] === null && $this->matchesHeaderList($lower, [
                'دائن محلي', 'دائن', 'الدائن', 'ايداع', 'ايداعات', 'مبلغ دائن',
                'credit', 'cr', 'cr.', 'deposit', 'deposits', 'credit amount',
            ]) && mb_strpos($lower, 'مدين') === false && mb_strpos($lower, 'debit') === false) {
                $map['credit'] = (int) $colIdx;
                $score += 3;

                continue;
            }

            // Debit / Withdrawal
            if ($map['debit'] === null && $this->matchesHeaderList($lower, [
                'مدين محلي', 'مدين', 'المدين', 'سحب', 'مسحوبات', 'خصم', 'مبلغ مدين',
                'debit', 'dr', 'dr.', 'withdrawal', 'withdrawals', 'debit amount',
            ]) && mb_strpos($lower, 'دائن') === false && mb_strpos($lower, 'credit') === false) {
                $map['debit'] = (int) $colIdx;
                $score += 3;

                continue;
            }

            // Single Signed Amount
            if ($map['amount'] === null && $this->matchesHeaderList($lower, [
                'قيمة العملية', 'قيمة العمليه', 'المبلغ', 'مبلغ', 'صافي المبلغ', 'القيمة', 'القيمه',
                'transaction amount', 'trans amount', 'amount', 'net amount', 'value',
            ])) {
                $map['amount'] = (int) $colIdx;
                $score += 2;

                continue;
            }

            // Balance
            if ($map['balance'] === null && $this->matchesHeaderList($lower, [
                'الرصيد', 'رصيد', 'الرصيد التراكمي', 'running balance', 'balance', 'bal',
            ])) {
                $map['balance'] = (int) $colIdx;
                $score += 2;

                continue;
            }

            // Doc Type
            if ($map['doc_type'] === null && $this->matchesHeaderList($lower, [
                'نوع المستند', 'نوع العملية', 'نوع الحركة', 'doc type', 'voucher type', 'trans type', 'type',
            ])) {
                $map['doc_type'] = (int) $colIdx;
                $score += 2;

                continue;
            }

            // Reference
            if ($map['reference'] === null && $this->matchesHeaderList($lower, [
                'رقم المرجع', 'المرجع', 'reference', 'ref no', 'ref #', 'ref', 'trx ref', 'transaction ref',
            ])) {
                $map['reference'] = (int) $colIdx;
                $score += 2;

                continue;
            }

            // Doc Number
            if ($map['doc_number'] === null && $this->matchesHeaderList($lower, [
                'رقم المستند', 'رقم القيد', 'doc no', 'doc #', 'document no', 'voucher no', 'voucher',
            ])) {
                $map['doc_number'] = (int) $colIdx;
                $score += 2;

                continue;
            }

            // Description / Notes (supports up to 2 description columns like Al Rajhi's dual `تفاصيل العملية`)
            if ($this->matchesHeaderList($lower, [
                'تفاصيل العملية', 'تفاصيل العمليه', 'التفاصيل', 'تفاصيل', 'البيان', 'بيان', 'ملاحظات', 'الوصف',
                'description', 'narrative', 'particulars', 'details', 'narration', 'memo', 'remarks', 'notes',
            ])) {
                if ($map['description'] === null) {
                    $map['description'] = (int) $colIdx;
                    $score += 2;
                } elseif ($map['notes'] === null) {
                    $map['notes'] = (int) $colIdx;
                    $score += 1;
                }

                continue;
            }
        }

        $mode = ($map['debit'] !== null || $map['credit'] !== null) ? 'split' : 'single';

        return [$score, $map, $mode];
    }

    /**
     * @param  array<int, array<int, mixed>>  $rawRows
     */
    private function detectBannerLabel(array $rawRows, string $side): string
    {
        $topText = '';
        for ($r = 0; $r < min(count($rawRows), 8); $r++) {
            if (is_array($rawRows[$r])) {
                $topText .= ' '.implode(' ', array_map(fn ($v) => (string) ($v ?? ''), $rawRows[$r]));
            }
        }
        $norm = mb_strtolower($this->normalizeArabicKey($topText));

        if ($side === 'bank') {
            if (mb_strpos($norm, 'الراجحي') !== false || mb_strpos($norm, 'rajhi') !== false) {
                return 'كشف حساب مصرف الراجحي';
            }
            if (mb_strpos($norm, 'الرياض') !== false || mb_strpos($norm, 'riyad') !== false) {
                return 'كشف حساب بنك الرياض (Riyad Bank)';
            }
            if (mb_strpos($norm, 'الاهلي') !== false || mb_strpos($norm, 'snb') !== false || mb_strpos($norm, 'alahli') !== false) {
                return 'كشف حساب البنك الأهلي السعودي (SNB)';
            }
            if (mb_strpos($norm, 'الانماء') !== false || mb_strpos($norm, 'alinma') !== false) {
                return 'كشف حساب مصرف الإنماء (Alinma)';
            }
            if (mb_strpos($norm, 'البلاد') !== false || mb_strpos($norm, 'albilad') !== false) {
                return 'كشف حساب بنك البلاد (AlBilad)';
            }
            if (mb_strpos($norm, 'ساب') !== false || preg_match('/\b(?:sab|sabb)\b/i', $norm)) {
                return 'كشف حساب البنك السعودي الأول (SAB)';
            }

            return 'كشف حساب بنكي موحّد (Universal Bank Statement)';
        }

        if (mb_strpos($norm, 'qoyod') !== false || mb_strpos($norm, 'قيود') !== false) {
            return 'دفتر أستاذ قيود (Qoyod ERP)';
        }
        if (mb_strpos($norm, 'daftra') !== false || mb_strpos($norm, 'دفترة') !== false) {
            return 'دفتر أستاذ دفترة (Daftra ERP)';
        }
        if (preg_match('/\bsap\b/i', $norm)) {
            return 'دفتر أستاذ SAP ERP';
        }

        return 'كشف حساب السيستم (Onyx / Universal ERP)';
    }

    /**
     * @param  array<int, array<int, mixed>>  $rawRows
     * @param  array<string, int|null>  $mapping
     * @param  array<int, string>  $needles
     */
    private function extractRowBalance(
        array $rawRows,
        int $rowIdx,
        array $mapping,
        mixed $rawDebit,
        mixed $rawCredit,
        mixed $rawAmount,
        mixed $rawBalance,
        string $amountMode,
        string $side,
        array $needles,
    ): ?float {
        // First check if this is a key-value metadata summary row (e.g. `['رصيد الاغلاق', 25597.07, 'مجموع مبلغ السحوبات', 1806.75]`)
        // where the numeric balance sits inline or immediately next to the label outside the table's Debit/Credit columns.
        $row = $rawRows[$rowIdx] ?? [];
        $monetaryCols = array_filter([$mapping['debit'], $mapping['credit']], fn ($v) => $v !== null);

        foreach ($row as $c => $cell) {
            $key = $this->normalizeArabicKey((string) $cell);
            if ($key === '' || ! $this->containsAny($key, $needles)) {
                continue;
            }

            // Check inline number inside the same label cell
            $cellText = $this->normalizeDigits((string) $cell);
            if (preg_match('/(-?\d{1,3}(?:,\d{3})*(?:\.\d+)?|-?\d+(?:\.\d+)?)/', $cellText, $m)) {
                $cand = str_replace(',', '', $m[1]);
                if (! $this->looksLikeAccountId($cand)) {
                    return round((float) $cand, 2);
                }
            }

            // Check immediate neighbor cell if it is NOT a table Debit/Credit column
            foreach ([1, -1] as $dir) {
                $adj = (int) $c + $dir;
                if (array_key_exists($adj, $row) && ! in_array($adj, $monetaryCols, true)) {
                    $parsed = $this->tryParseBalanceCell($row[$adj]);
                    if ($parsed !== null) {
                        return round($parsed, 2);
                    }
                }
            }
        }

        // Table-aligned opening/closing balance row (Onyx / Qoyod / SAP)
        if ($amountMode === 'split') {
            $debit = abs($this->alRajhiParser->parseNumericAmount($rawDebit));
            $credit = abs($this->alRajhiParser->parseNumericAmount($rawCredit));

            if ($debit > 0 || $credit > 0) {
                return $side === 'system'
                    ? round($debit - $credit, 2)
                    : round($credit - $debit, 2);
            }
        }

        if ($rawBalance !== null && trim((string) $rawBalance) !== '') {
            return round($this->alRajhiParser->parseNumericAmount($rawBalance), 2);
        }

        if ($amountMode === 'single' && $rawAmount !== null && trim((string) $rawAmount) !== '') {
            return round($this->alRajhiParser->parseNumericAmount($rawAmount), 2);
        }

        return $this->scanMetadataBalance($rawRows, $rowIdx, $rowIdx, $needles);
    }

    /**
     * Scan metadata cells for an opening/closing balance label (inline, adjacent padding-aware, or directly below).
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
                if ($key === '' || ! $this->containsAny($key, $labelNeedles)) {
                    continue;
                }

                $val = $this->extractMetadataNumericValue($rawRows, $r, (int) $c);
                if ($val !== null) {
                    return round($val, 2);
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

        // 1. Inline number in the same cell
        $cellText = $this->normalizeDigits((string) ($row[$colIdx] ?? ''));
        if (preg_match('/(-?\d{1,3}(?:,\d{3})*(?:\.\d+)?|-?\d+(?:\.\d+)?)/', $cellText, $m)) {
            $candidate = str_replace(',', '', $m[1]);
            if (! $this->looksLikeAccountId($candidate)) {
                return (float) $candidate;
            }
        }

        // 2. Immediate neighbors on same row (only step +2/-2 if immediate neighbor is blank padding)
        foreach ([1, -1] as $dir) {
            $adj1 = $colIdx + $dir;
            if (! array_key_exists($adj1, $row)) {
                continue;
            }
            $parsed1 = $this->tryParseBalanceCell($row[$adj1]);
            if ($parsed1 !== null) {
                return $parsed1;
            }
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

        // 3. Cell directly below the label (Al Rajhi / SNB header grid)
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
            return $this->looksLikeAccountId((string) $raw) ? null : (float) $raw;
        }

        $str = $this->normalizeDigits(trim((string) $raw));
        if ($str === '' || preg_match('/\d{1,4}[\/\-]\d{1,2}[\/\-]\d{1,4}/', $str)) {
            return null;
        }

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

    private function sniffCsvDelimiter(string $path): string
    {
        $handle = @fopen($path, 'rb');
        if (! $handle) {
            return ',';
        }

        $counts = [',' => 0, ';' => 0, "\t" => 0, '|' => 0];
        $linesRead = 0;

        while (($line = fgets($handle)) !== false && $linesRead < 15) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }
            $linesRead++;
            foreach (array_keys($counts) as $delim) {
                $counts[$delim] += substr_count($trimmed, $delim);
            }
        }
        fclose($handle);

        arsort($counts);
        $best = array_key_first($counts);

        return ($best !== null && $counts[$best] > 0) ? $best : ',';
    }

    /**
     * @param  array<int, array<int, mixed>>  $rawRows
     * @return array<int, mixed>|null
     */
    private function findFirstSampleDataRow(array $rawRows, int $startIdx): ?array
    {
        for ($r = $startIdx; $r < min(count($rawRows), $startIdx + 10); $r++) {
            if (isset($rawRows[$r]) && is_array($rawRows[$r]) && ! $this->alRajhiParser->isBlankRow($rawRows[$r])) {
                return $rawRows[$r];
            }
        }

        return null;
    }

    /**
     * @param  array<int, string>  $candidates
     */
    private function matchesHeaderList(string $lowerCell, array $candidates): bool
    {
        foreach ($candidates as $needle) {
            if ($lowerCell === $needle) {
                return true;
            }
        }
        foreach ($candidates as $needle) {
            if (mb_strlen($needle) >= 3 && mb_strpos($lowerCell, $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, string>  $needles
     */
    private function containsAny(string $normalizedText, array $needles): bool
    {
        $lower = mb_strtolower($normalizedText);
        foreach ($needles as $needle) {
            if (mb_strpos($lower, $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, int|null>
     */
    private function emptyMapping(): array
    {
        return [
            'date' => null,
            'debit' => null,
            'credit' => null,
            'amount' => null,
            'description' => null,
            'notes' => null,
            'reference' => null,
            'doc_number' => null,
            'doc_type' => null,
            'balance' => null,
        ];
    }

    private function normalizeDigits(string $value): string
    {
        return strtr($value, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
    }

    private function normalizeArabicKey(string $value): string
    {
        $clean = $this->alRajhiParser->normalizeArabic($value);
        $clean = str_replace(['أ', 'إ', 'آ', 'ٱ'], 'ا', $clean);
        $clean = str_replace('ى', 'ي', $clean);

        return $clean;
    }
}
