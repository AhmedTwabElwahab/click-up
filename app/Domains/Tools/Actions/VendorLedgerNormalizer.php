<?php

namespace App\Domains\Tools\Actions;

use App\Domains\Tools\Services\SpreadsheetService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;

class VendorLedgerNormalizer
{
    public const POLARITY_SYSTEM_LIABILITY = 'system_liability';

    public const POLARITY_STANDARD_ASSET = 'standard_asset';

    public const POLARITY_INVERTED_LIABILITY = 'inverted_liability';

    /** @var array<int, string> */
    private const OPENING_KEYWORDS = [
        'الرصيد الافتتاحي',
        'رصيد افتتاحي',
        'رصيد اول المدة',
        'رصيد اول الفتره',
        'رصيد مرحل',
        'opening balance',
        'balance b/f',
        'balance b/d',
        'brought forward',
        'opening bal',
        'b/f',
    ];

    /** @var array<int, string> */
    private const ENDING_KEYWORDS = [
        'اجمالي الرصيد لكم',
        'اجمالي الرصيد عليكم',
        'الرصيد الختامي',
        'الرصيد النهائي',
        'رصيد الاغلاق',
        'رصيد اخر المدة',
        'closing balance',
        'ending balance',
        'balance c/f',
        'balance due',
        'net balance',
        'total balance',
    ];

    /** @var array<int, string> */
    private const SUMMARY_IGNORE_KEYWORDS = [
        'اجمالي العمليات',
        'اجمالي الحركات',
        'مجموع الحركات',
        'عدد العمليات',
        'grand total',
        'sub total',
        'subtotal',
    ];

    /** @var array<int, string> */
    private const INVOICE_KEYWORDS = [
        'فاتورة', 'فاتوره', 'مبيعات', 'مشتريات', 'invoice', 'inv ', 'inv-', 'inv#', 'tax invoice', 'bill', 'debit note', 'sales',
    ];

    /** @var array<int, string> */
    private const PAYMENT_OR_CREDIT_KEYWORDS = [
        'سداد', 'دفعة', 'دفعه', 'سند قبض', 'سند صرف', 'تحويل', 'حوالة', 'حواله',
        'اشعار دائن', 'مرتجع', 'خصم', 'تسوية', 'تسويه',
        'payment', 'receipt', 'credit note', 'return', 'rebate', 'discount', 'settlement', 'wire', 'transfer', 'allocation',
    ];

    /** @var array<int, string> */
    private const RETURN_OR_CN_KEYWORDS = [
        'مرتجع', 'اشعار دائن', 'خصم', 'مردودات', 'credit note', 'credit memo', 'return', 'rebate', 'discount', 'cn-', 'cn ',
    ];

    public function __construct(
        private readonly SpreadsheetService $spreadsheets,
        private readonly AlRajhiBankStatementParser $alRajhiParser,
    ) {}

    /**
     * Load raw rows from `.xlsx`, `.xls`, or `.csv` cleanly (Shared Hosting safe).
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
     * Detect CSV delimiter across the first 15 non-empty lines so banner/title rows
     * above the CSV header (with no commas) never mislead PhpSpreadsheet's delimiter detector.
     */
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
     * Inspect an uploaded spreadsheet (first 25 rows) to auto-detect header row, column mapping,
     * split vs single signed amount mode, and accounting polarity.
     *
     * @return array<string, mixed>
     */
    public function inspectFile(UploadedFile|string $file, string $side = 'vendor'): array
    {
        $rawRows = $this->loadRawRows($file);
        $detected = $this->detectHeaderAndColumns($rawRows);

        $headerIdx = $detected['header_row_index'];
        $dataStartIdx = $detected['data_start_index'];
        $mapping = $detected['mapping'];
        $amountMode = $detected['amount_mode'];

        $maxCols = 0;
        $scanLimit = min(count($rawRows), max(($headerIdx ?? 0) + 8, 12));
        for ($r = 0; $r < $scanLimit; $r++) {
            if (is_array($rawRows[$r])) {
                $maxCols = max($maxCols, count($rawRows[$r]));
            }
        }

        $columns = [];
        $headerRow = $headerIdx !== null ? ($rawRows[$headerIdx] ?? []) : ($rawRows[0] ?? []);
        $sampleRow = $this->findFirstSampleDataRow($rawRows, $dataStartIdx ?? (($headerIdx ?? 0) + 1));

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

        $previewRows = [];
        $start = $dataStartIdx ?? (($headerIdx ?? 0) + 1);
        for ($r = $start; $r < count($rawRows) && count($previewRows) < 5; $r++) {
            if (is_array($rawRows[$r]) && ! $this->alRajhiParser->isBlankRow($rawRows[$r])) {
                $previewRows[] = array_map(fn ($v) => trim((string) ($v ?? '')), array_slice($rawRows[$r], 0, $maxCols));
            }
        }

        $detectedPolarity = self::POLARITY_SYSTEM_LIABILITY;
        $polarityAutoInverted = false;
        if ($side === 'vendor') {
            [$detectedPolarity, $polarityAutoInverted] = $this->detectVendorPolarity(
                $rawRows,
                $start,
                $mapping,
                $amountMode,
            );
        }

        return [
            'is_detected' => $headerIdx !== null,
            'side' => $side,
            'header_row_index' => $headerIdx ?? 0,
            'header_row_number' => ($headerIdx ?? 0) + 1,
            'data_start_index' => $start,
            'amount_mode' => $amountMode,
            'mapping' => $mapping,
            'columns' => $columns,
            'detected_polarity' => $detectedPolarity,
            'polarity_auto_inverted' => $polarityAutoInverted,
            'preview_rows' => $previewRows,
            'total_raw_rows' => count($rawRows),
        ];
    }

    /**
     * Parse our System Supplier Ledger (Onyx ERP — Vendor is a Liability: Credit = Invoices +, Debit = Payments/Returns -).
     *
     * @param  array<string, mixed>|null  $mappingOverride
     * @return array<string, mixed>
     */
    public function parseSystemLedger(UploadedFile|string $file, ?array $mappingOverride = null): array
    {
        return $this->parseLedger($file, 'system', $mappingOverride, self::POLARITY_SYSTEM_LIABILITY);
    }

    /**
     * Parse any External Vendor Statement (Arabic/English, Debit/Credit OR Single Signed Amount, Auto-Polarity).
     *
     * @param  array<string, mixed>|null  $mappingOverride
     * @return array<string, mixed>
     */
    public function parseVendorStatement(
        UploadedFile|string $file,
        ?array $mappingOverride = null,
        ?string $polarityOverride = null,
    ): array {
        return $this->parseLedger($file, 'vendor', $mappingOverride, $polarityOverride);
    }

    /**
     * Extract and normalize an alphanumeric invoice/document reference key from messy Arabic/English text.
     * Example: "فاتورة مبيعات رقم INV-004512" or "PO/004512" -> "4512".
     */
    public function normalizeInvoiceRef(?string $primaryRef, ?string $description = null): string
    {
        $candidate = trim((string) $primaryRef);
        if ($candidate !== '') {
            $cleaned = $this->cleanRefToken($candidate);
            if ($cleaned !== '') {
                return $cleaned;
            }
        }

        $desc = trim((string) $description);
        if ($desc === '') {
            return '';
        }

        $descDigits = $this->normalizeDigits($desc);

        // Pattern 1: Explicit English or Arabic invoice/reference keyword followed by alphanumeric ID
        if (preg_match(
            '/(?:INV|SI|PI|PO|FT|CN|DN|REF|INVOICE|BILL|فاتور[ةه](?:\s+(?:مبيعات|مشتريات|ضريبي[ةه]))?(?:\s+رقم)?|رقم\s+(?:الفاتور[ةه]|المرجع))\s*[:#\- \/]*([A-Za-z0-9\-\/]*\d+[A-Za-z0-9]*)/iu',
            $descDigits,
            $m
        )) {
            // Avoid matching a full date like 2026-10-01
            if (! preg_match('/^\d{1,4}[\/\-]\d{1,2}[\/\-]\d{1,4}$/', $m[1])) {
                $cleaned = $this->cleanRefToken($m[1]);
                if ($cleaned !== '') {
                    return $cleaned;
                }
            }
        }

        // Pattern 2: Hashtag reference like `#004512`
        if (preg_match('/#\s*([A-Za-z0-9\-]*\d+[A-Za-z0-9]*)/u', $descDigits, $m)) {
            $cleaned = $this->cleanRefToken($m[1]);
            if ($cleaned !== '') {
                return $cleaned;
            }
        }

        return '';
    }

    /**
     * Unified parser for both System (Onyx) and External Vendor ledgers with optional column mapping & polarity override.
     *
     * @param  array<string, mixed>|null  $mappingOverride
     * @return array<string, mixed>
     */
    private function parseLedger(
        UploadedFile|string $file,
        string $side,
        ?array $mappingOverride,
        ?string $polarityOverride,
    ): array {
        $rawRows = $this->loadRawRows($file);
        $detected = $this->detectHeaderAndColumns($rawRows);

        $headerIdx = isset($mappingOverride['header_row_index']) && is_numeric($mappingOverride['header_row_index'])
            ? (int) $mappingOverride['header_row_index']
            : $detected['header_row_index'];

        $dataStartIdx = isset($mappingOverride['header_row_index']) && is_numeric($mappingOverride['header_row_index'])
            ? ((int) $mappingOverride['header_row_index']) + 1
            : ($detected['data_start_index'] ?? (($headerIdx ?? 0) + 1));

        $mapping = $detected['mapping'];
        if (is_array($mappingOverride)) {
            foreach (['date', 'doc_type', 'doc_number', 'reference', 'description', 'debit', 'credit', 'amount', 'balance'] as $field) {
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
                    ? 'لم يتم التعرف على أعمدة كشف حساب السيستم (التاريخ / مدين / دائن). يرجى التحقق من تعيين الأعمدة.'
                    : 'لم يتم التعرف تلقائياً على أعمدة كشف حساب المورد (التاريخ / المبلغ أو مدين ودائن). يمكنك ضبط تعيين الأعمدة يدوياً والمحاولة مجدداً.',
                'opening_balance' => 0.0,
                'ending_balance' => 0.0,
                'transactions' => [],
            ];
        }

        $polarityAutoInverted = false;
        if ($side === 'system') {
            $polarity = self::POLARITY_SYSTEM_LIABILITY;
        } elseif ($polarityOverride !== null && in_array($polarityOverride, [self::POLARITY_STANDARD_ASSET, self::POLARITY_INVERTED_LIABILITY], true)) {
            $polarity = $polarityOverride;
        } else {
            [$polarity, $polarityAutoInverted] = $this->detectVendorPolarity($rawRows, $dataStartIdx, $mapping, $amountMode);
        }

        // True when positive liability balance is Credit - Debit (System Onyx OR Inverted Vendor Statement)
        $isCreditCharge = in_array($polarity, [self::POLARITY_SYSTEM_LIABILITY, self::POLARITY_INVERTED_LIABILITY], true);

        // Check top metadata rows (above header) for opening/closing balance if present
        $openingBalance = $this->scanMetadataBalance($rawRows, 0, $headerIdx - 1, self::OPENING_KEYWORDS);
        $reportedEndingBalance = $this->scanMetadataBalance($rawRows, 0, $headerIdx - 1, self::ENDING_KEYWORDS);

        $transactions = [];
        $totalCharges = 0.0;
        $totalSettlements = 0.0;
        $firstRunningBalance = null;
        $firstCharge = 0.0;
        $firstSettlement = 0.0;
        $lastRunningBalance = null;
        $seq = 1;
        $prefix = $side === 'system' ? 'sys_' : 'vnd_';

        for ($i = $dataStartIdx; $i < count($rawRows); $i++) {
            $row = $rawRows[$i];
            if (! is_array($row) || $this->alRajhiParser->isBlankRow($row)) {
                continue;
            }

            $rawDate = $row[$mapping['date']] ?? null;
            $docType = $mapping['doc_type'] !== null ? trim((string) ($row[$mapping['doc_type']] ?? '')) : '';
            $docNumber = $mapping['doc_number'] !== null ? trim((string) ($row[$mapping['doc_number']] ?? '')) : '';
            $reference = $mapping['reference'] !== null ? trim((string) ($row[$mapping['reference']] ?? '')) : '';
            $description = $mapping['description'] !== null ? trim((string) ($row[$mapping['description']] ?? '')) : '';
            $rawDebit = $mapping['debit'] !== null ? ($row[$mapping['debit']] ?? null) : null;
            $rawCredit = $mapping['credit'] !== null ? ($row[$mapping['credit']] ?? null) : null;
            $rawAmount = $mapping['amount'] !== null ? ($row[$mapping['amount']] ?? null) : null;
            $rawBalance = $mapping['balance'] !== null ? ($row[$mapping['balance']] ?? null) : null;

            $combinedKey = $this->normalizeArabicKey("{$docType} {$docNumber} {$reference} {$description}");
            $fullRowKey = $this->normalizeArabicKey(implode(' ', array_map(fn ($v) => (string) ($v ?? ''), $row)));

            // 1. Opening Balance row inside table
            if ($openingBalance === null && $this->containsAny($combinedKey !== '' ? $combinedKey : $fullRowKey, self::OPENING_KEYWORDS)) {
                $openingBalance = $this->extractRowBalance($rawDebit, $rawCredit, $rawAmount, $rawBalance, $amountMode, $isCreditCharge);

                continue;
            }

            // 2. Ending / Closing Balance footer row
            if ($this->containsAny($combinedKey !== '' ? $combinedKey : $fullRowKey, self::ENDING_KEYWORDS)) {
                $bal = $this->extractRowBalance($rawDebit, $rawCredit, $rawAmount, $rawBalance, $amountMode, $isCreditCharge);
                if ($bal !== null) {
                    // Explicit Onyx Arabic sign convention on summary row
                    if (mb_strpos($fullRowKey, 'اجمالي الرصيد لكم') !== false) {
                        $bal = abs($bal);
                    } elseif (mb_strpos($fullRowKey, 'اجمالي الرصيد عليكم') !== false) {
                        $bal = -abs($bal);
                    }
                    $reportedEndingBalance = round($bal, 2);
                }

                continue;
            }

            // 3. Summary / totals footer rows to ignore
            if (
                $this->containsAny($combinedKey !== '' ? $combinedKey : $fullRowKey, self::SUMMARY_IGNORE_KEYWORDS)
                || in_array($combinedKey, ['الاجمالي', 'المجموع', 'total', 'totals'], true)
            ) {
                continue;
            }

            $parsedDate = $this->spreadsheets->parseFlexibleDate($rawDate);
            if (! $parsedDate) {
                continue;
            }
            $dateYmd = $parsedDate->format('Y-m-d');

            $chargeAmount = 0.0;
            $settlementAmount = 0.0;

            if ($amountMode === 'single') {
                $signed = round($this->alRajhiParser->parseNumericAmount($rawAmount), 2);
                if (abs($signed) < 0.01) {
                    continue;
                }
                if ($polarity === self::POLARITY_INVERTED_LIABILITY) {
                    $signed = -$signed;
                }
                if ($signed > 0) {
                    $chargeAmount = $signed;
                } else {
                    $settlementAmount = abs($signed);
                }
            } else {
                $debitVal = round(abs($this->alRajhiParser->parseNumericAmount($rawDebit)), 2);
                $creditVal = round(abs($this->alRajhiParser->parseNumericAmount($rawCredit)), 2);

                if ($debitVal < 0.01 && $creditVal < 0.01) {
                    continue;
                }

                if ($isCreditCharge) {
                    $chargeAmount = $creditVal;
                    $settlementAmount = $debitVal;
                } else {
                    $chargeAmount = $debitVal;
                    $settlementAmount = $creditVal;
                }
            }

            if ($rawBalance !== null && trim((string) $rawBalance) !== '') {
                $balVal = round($this->alRajhiParser->parseNumericAmount($rawBalance), 2);
                if ($firstRunningBalance === null) {
                    $firstRunningBalance = $balVal;
                    $firstCharge = $chargeAmount;
                    $firstSettlement = $settlementAmount;
                }
                $lastRunningBalance = $balVal;
            }

            // Reference normalization: explicit `reference` col first, then extract from `description`,
            // and on vendor side fallback to `doc_number` if `reference` wasn't populated
            $primaryRef = $reference !== '' ? $reference : ($side === 'vendor' ? $docNumber : '');
            $normalizedRef = $this->normalizeInvoiceRef($primaryRef, $description);
            $displayRef = $reference !== '' ? $reference : ($docNumber !== '' ? $docNumber : $normalizedRef);
            $isReturnOrCn = $this->containsAny($this->normalizeArabicKey("{$docType} {$description} {$reference}"), self::RETURN_OR_CN_KEYWORDS);

            if ($chargeAmount > 0) {
                $totalCharges = round($totalCharges + $chargeAmount, 2);
                $transactions[] = [
                    'id' => $prefix.$seq++,
                    'row_number' => $i + 1,
                    'date' => $dateYmd,
                    'doc_type' => $docType,
                    'doc_number' => $docNumber,
                    'reference' => $displayRef,
                    'invoice_ref' => $normalizedRef,
                    'description' => $description,
                    'charge' => $chargeAmount,
                    'settlement' => 0.0,
                    'amount' => $chargeAmount,
                    'direction' => 'charge',
                    'sub_type' => 'invoice',
                ];
            }

            if ($settlementAmount > 0) {
                $totalSettlements = round($totalSettlements + $settlementAmount, 2);
                $transactions[] = [
                    'id' => $prefix.$seq++,
                    'row_number' => $i + 1,
                    'date' => $dateYmd,
                    'doc_type' => $docType,
                    'doc_number' => $docNumber,
                    'reference' => $displayRef,
                    'invoice_ref' => $normalizedRef,
                    'description' => $description,
                    'charge' => 0.0,
                    'settlement' => $settlementAmount,
                    'amount' => $settlementAmount,
                    'direction' => 'settlement',
                    'sub_type' => $isReturnOrCn ? 'return_or_credit_note' : 'payment',
                ];
            }
        }

        if ($openingBalance === null) {
            $openingBalance = $firstRunningBalance !== null
                ? round($firstRunningBalance - $firstCharge + $firstSettlement, 2)
                : 0.0;
        }

        $computedEnding = round($openingBalance + $totalCharges - $totalSettlements, 2);
        $resolvedEnding = $reportedEndingBalance ?? $lastRunningBalance ?? $computedEnding;

        $dates = array_column($transactions, 'date');
        sort($dates);

        Log::info('Normalized ledger for vendor reconciliation.', [
            'side' => $side,
            'header_row' => $headerIdx + 1,
            'amount_mode' => $amountMode,
            'polarity' => $polarity,
            'polarity_auto_inverted' => $polarityAutoInverted,
            'rows_count' => count($transactions),
            'opening_balance' => $openingBalance,
            'ending_balance' => $resolvedEnding,
        ]);

        return [
            'is_valid' => true,
            'side' => $side,
            'header_row_number' => $headerIdx + 1,
            'amount_mode' => $amountMode,
            'polarity' => $polarity,
            'polarity_auto_inverted' => $polarityAutoInverted,
            'mapping' => $mapping,
            'opening_balance' => round($openingBalance, 2),
            'ending_balance' => round($resolvedEnding, 2),
            'computed_ending_balance' => $computedEnding,
            'total_charges' => $totalCharges,
            'total_settlements' => $totalSettlements,
            'date_from' => $dates[0] ?? null,
            'date_to' => $dates !== [] ? $dates[count($dates) - 1] : null,
            'transactions' => $transactions,
        ];
    }

    /**
     * Score the first 25 rows to locate the true table header row (with 2-row merged header support).
     *
     * @param  array<int, array<int, mixed>>  $rawRows
     * @return array{header_row_index: int|null, data_start_index: int|null, merged_sub_row: bool, amount_mode: string, mapping: array<string, int|null>}
     */
    private function detectHeaderAndColumns(array $rawRows): array
    {
        $maxScan = min(count($rawRows), 25);
        $bestScore = 0;
        $best = [
            'header_row_index' => null,
            'data_start_index' => null,
            'merged_sub_row' => false,
            'amount_mode' => 'split',
            'mapping' => $this->emptyMapping(),
        ];

        for ($r = 0; $r < $maxScan; $r++) {
            $row = $rawRows[$r] ?? null;
            if (! is_array($row) || $this->alRajhiParser->isBlankRow($row)) {
                continue;
            }

            [$score, $map, $mode] = $this->scoreHeaderCells($row);

            // Check for merged 2-row headers (e.g., row r has Date/Particulars and row r+1 has Debit/Credit)
            $mergedSubRow = false;
            if ($map['date'] !== null && $map['debit'] === null && $map['credit'] === null && $map['amount'] === null && isset($rawRows[$r + 1]) && is_array($rawRows[$r + 1])) {
                $combinedRow = $row;
                foreach ($rawRows[$r + 1] as $cIdx => $subCell) {
                    $subStr = trim((string) ($subCell ?? ''));
                    if ($subStr !== '') {
                        $baseStr = trim((string) ($combinedRow[$cIdx] ?? ''));
                        $combinedRow[$cIdx] = $baseStr !== '' ? "{$baseStr} {$subStr}" : $subStr;
                    }
                }
                [$mergedScore, $mergedMap, $mergedMode] = $this->scoreHeaderCells($combinedRow);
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
                $best = [
                    'header_row_index' => $r,
                    'data_start_index' => $r + ($mergedSubRow ? 2 : 1),
                    'merged_sub_row' => $mergedSubRow,
                    'amount_mode' => $mode,
                    'mapping' => $map,
                ];
            }
        }

        return $best;
    }

    /**
     * Score candidate column headers against canonical bilingual (Arabic/English) accounting labels.
     *
     * @param  array<int, mixed>  $row
     * @return array{0: int, 1: array<string, int|null>, 2: string}
     */
    private function scoreHeaderCells(array $row): array
    {
        $map = $this->emptyMapping();
        $score = 0;

        foreach ($row as $colIdx => $cell) {
            $key = $this->normalizeArabicKey((string) $cell);
            $lower = mb_strtolower($key);
            if ($lower === '' || mb_strlen($lower) > 50) {
                continue;
            }

            // Date
            if ($map['date'] === null && $this->matchesHeaderList($lower, [
                'التاريخ', 'تاريخ', 'التاريخ الميلادي', 'تاريخ المستند', 'تاريخ الفاتورة', 'تاريخ القيد',
                'date', 'doc date', 'inv date', 'invoice date', 'posting date', 'trans date', 'transaction date', 'entry date',
            ]) && mb_strpos($lower, 'هجري') === false) {
                $map['date'] = (int) $colIdx;
                $score += 3;

                continue;
            }

            // Credit (check before Debit because Arabic `مدين` doesn't contain `دائن` and vice-versa, but guard cleanly)
            if ($map['credit'] === null && $this->matchesHeaderList($lower, [
                'دائن', 'الدائن', 'دائن محلي', 'مبلغ دائن', 'credit', 'cr', 'cr.', 'credit amount', 'payments', 'paid', 'receipts',
            ]) && mb_strpos($lower, 'مدين') === false && mb_strpos($lower, 'debit') === false) {
                $map['credit'] = (int) $colIdx;
                $score += 3;

                continue;
            }

            // Debit
            if ($map['debit'] === null && $this->matchesHeaderList($lower, [
                'مدين', 'المدين', 'مدين محلي', 'مبلغ مدين', 'debit', 'dr', 'dr.', 'debit amount', 'charges', 'billed',
            ]) && mb_strpos($lower, 'دائن') === false && mb_strpos($lower, 'credit') === false) {
                $map['debit'] = (int) $colIdx;
                $score += 3;

                continue;
            }

            // Single Signed Amount
            if ($map['amount'] === null && $this->matchesHeaderList($lower, [
                'المبلغ', 'مبلغ', 'القيمة', 'القيمه', 'صافي المبلغ', 'الصافي',
                'amount', 'value', 'net amount', 'trans amount', 'total amount',
            ])) {
                $map['amount'] = (int) $colIdx;
                $score += 2;

                continue;
            }

            // Balance
            if ($map['balance'] === null && $this->matchesHeaderList($lower, [
                'الرصيد', 'رصيد', 'الرصيد التراكمي', 'balance', 'running balance', 'bal', 'ending balance',
            ])) {
                $map['balance'] = (int) $colIdx;
                $score += 2;

                continue;
            }

            // Doc Type
            if ($map['doc_type'] === null && $this->matchesHeaderList($lower, [
                'نوع المستند', 'نوع الحركة', 'نوع القيد', 'النوع', 'doc type', 'document type', 'voucher type', 'type', 'trans type',
            ])) {
                $map['doc_type'] = (int) $colIdx;
                $score += 2;

                continue;
            }

            // Reference / Invoice Number
            if ($map['reference'] === null && $this->matchesHeaderList($lower, [
                'رقم المرجع', 'المرجع', 'رقم الفاتورة', 'رقم الفاتوره', 'الفاتورة', 'الفاتوره',
                'inv / ref', 'inv/ref', 'inv no', 'inv #', 'inv#', 'inv', 'invoice', 'invoice no', 'invoice number',
                'ref', 'ref no', 'reference', 'reference no', 'bill no', 'po', 'po no',
            ])) {
                $map['reference'] = (int) $colIdx;
                $score += 2;

                continue;
            }

            // Doc Number (separate from reference in Onyx ERP; can act as reference fallback on Vendor side)
            if ($map['doc_number'] === null && $this->matchesHeaderList($lower, [
                'رقم المستند', 'المستند', 'رقم القيد', 'doc no', 'doc #', 'doc#', 'doc', 'document', 'document no', 'voucher', 'voucher no',
            ])) {
                $map['doc_number'] = (int) $colIdx;
                $score += 2;

                continue;
            }

            // Description / Particulars
            if ($map['description'] === null && $this->matchesHeaderList($lower, [
                'البيان', 'بيان', 'التفاصيل', 'تفاصيل العملية', 'الوصف', 'ملاحظات',
                'description', 'particulars', 'details', 'narration', 'memo', 'remarks', 'notes',
            ])) {
                $map['description'] = (int) $colIdx;
                $score += 2;

                continue;
            }
        }

        // If no explicit `reference` column was found, promote `doc_number` into `reference`
        if ($map['reference'] === null && $map['doc_number'] !== null) {
            $map['reference'] = $map['doc_number'];
        }

        $mode = ($map['debit'] !== null || $map['credit'] !== null) ? 'split' : 'single';

        return [$score, $map, $mode];
    }

    /**
     * Auto-verify whether a vendor statement uses standard AR polarity (Debit = Invoice, Credit = Payment)
     * or inverted AP polarity (Credit = Invoice, Debit = Payment) by scoring row descriptions.
     *
     * @param  array<int, array<int, mixed>>  $rawRows
     * @param  array<string, int|null>  $mapping
     * @return array{0: string, 1: bool}
     */
    private function detectVendorPolarity(array $rawRows, int $dataStartIdx, array $mapping, string $amountMode): array
    {
        if ($amountMode !== 'split' || $mapping['debit'] === null || $mapping['credit'] === null) {
            return [self::POLARITY_STANDARD_ASSET, false];
        }

        $standardScore = 0;
        $invertedScore = 0;
        $maxRow = min(count($rawRows), $dataStartIdx + 120);

        for ($r = $dataStartIdx; $r < $maxRow; $r++) {
            $row = $rawRows[$r] ?? null;
            if (! is_array($row)) {
                continue;
            }

            $text = $this->normalizeArabicKey(
                ($mapping['doc_type'] !== null ? (string) ($row[$mapping['doc_type']] ?? '') : '').' '.
                ($mapping['description'] !== null ? (string) ($row[$mapping['description']] ?? '') : '')
            );

            if ($text === '' || $this->containsAny($text, self::OPENING_KEYWORDS) || $this->containsAny($text, self::ENDING_KEYWORDS)) {
                continue;
            }

            $debit = abs($this->alRajhiParser->parseNumericAmount($row[$mapping['debit']] ?? null));
            $credit = abs($this->alRajhiParser->parseNumericAmount($row[$mapping['credit']] ?? null));

            if ($debit > 0 && $credit < 0.01) {
                if ($this->containsAny($text, self::INVOICE_KEYWORDS)) {
                    $standardScore += 2;
                }
                if ($this->containsAny($text, self::PAYMENT_OR_CREDIT_KEYWORDS)) {
                    $invertedScore += 2;
                }
            } elseif ($credit > 0 && $debit < 0.01) {
                if ($this->containsAny($text, self::PAYMENT_OR_CREDIT_KEYWORDS)) {
                    $standardScore += 2;
                }
                if ($this->containsAny($text, self::INVOICE_KEYWORDS)) {
                    $invertedScore += 2;
                }
            }
        }

        if ($invertedScore > $standardScore && $invertedScore >= 2) {
            return [self::POLARITY_INVERTED_LIABILITY, true];
        }

        return [self::POLARITY_STANDARD_ASSET, false];
    }

    private function extractRowBalance(
        mixed $rawDebit,
        mixed $rawCredit,
        mixed $rawAmount,
        mixed $rawBalance,
        string $amountMode,
        bool $isCreditCharge,
    ): ?float {
        if ($amountMode === 'split') {
            $debit = abs($this->alRajhiParser->parseNumericAmount($rawDebit));
            $credit = abs($this->alRajhiParser->parseNumericAmount($rawCredit));

            if ($debit > 0 || $credit > 0) {
                return round($isCreditCharge ? ($credit - $debit) : ($debit - $credit), 2);
            }
        }

        if ($rawBalance !== null && trim((string) $rawBalance) !== '') {
            return round($this->alRajhiParser->parseNumericAmount($rawBalance), 2);
        }

        if ($amountMode === 'single' && $rawAmount !== null && trim((string) $rawAmount) !== '') {
            $val = $this->alRajhiParser->parseNumericAmount($rawAmount);

            return round($isCreditCharge ? -$val : $val, 2);
        }

        return 0.0;
    }

    /**
     * @param  array<int, array<int, mixed>>  $rawRows
     * @param  array<int, string>  $needles
     */
    private function scanMetadataBalance(array $rawRows, int $startRow, int $endRow, array $needles): ?float
    {
        $end = min($endRow, count($rawRows) - 1);
        for ($r = max(0, $startRow); $r <= $end; $r++) {
            $row = $rawRows[$r] ?? null;
            if (! is_array($row)) {
                continue;
            }
            foreach ($row as $c => $cell) {
                $key = $this->normalizeArabicKey((string) $cell);
                if ($key === '' || ! $this->containsAny($key, $needles)) {
                    continue;
                }

                // Inline number in same cell
                $text = $this->normalizeDigits((string) $cell);
                if (preg_match('/(-?\d{1,3}(?:,\d{3})*(?:\.\d+)?|-?\d+(?:\.\d+)?)/', $text, $m)) {
                    $num = str_replace(',', '', $m[1]);
                    if (strlen(ltrim($num, '+-')) < 12 || str_contains($num, '.')) {
                        return round((float) $num, 2);
                    }
                }

                // Immediate neighbor cell
                foreach ([1, -1] as $dir) {
                    $adj = $c + $dir;
                    if (isset($row[$adj]) && trim((string) $row[$adj]) !== '') {
                        $clean = str_replace([',', '٬', '،', 'SAR', 'ر.س', ' '], '', $this->normalizeDigits((string) $row[$adj]));
                        if (is_numeric($clean)) {
                            return round((float) $clean, 2);
                        }
                    }
                }
            }
        }

        return null;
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

    private function cleanRefToken(string $raw): string
    {
        $val = strtoupper($this->normalizeDigits(trim($raw)));

        // Strip known English & Arabic invoice prefixes
        $val = preg_replace('/^(?:TAX\s*INV|INVOICE|INV|SI|PI|PO|FT|CN|DN|DOC|REF|BILL|NO|رقم|فاتورة|فاتوره|ف)\s*[:#\- \/._]*/iu', '', $val) ?? $val;

        // Remove separators, spaces, and non-alphanumeric characters
        $val = preg_replace('/[^A-Z0-9]/', '', $val) ?? '';
        if ($val === '') {
            return '';
        }

        // Pure numeric: strip leading zeros (`004512` -> `4512`)
        if (ctype_digit($val)) {
            $trimmed = ltrim($val, '0');

            return $trimmed === '' ? '0' : $trimmed;
        }

        // Alphanumeric like `AB00451` -> strip leading zeros in numeric suffix (`AB451`)
        $val = preg_replace('/^([A-Z]+)0+(\d+)$/', '$1$2', $val) ?? $val;

        return $val;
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
            'doc_type' => null,
            'doc_number' => null,
            'reference' => null,
            'description' => null,
            'debit' => null,
            'credit' => null,
            'amount' => null,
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
