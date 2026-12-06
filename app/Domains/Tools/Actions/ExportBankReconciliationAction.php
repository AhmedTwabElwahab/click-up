<?php

namespace App\Domains\Tools\Actions;

use App\Domains\Tools\Services\SpreadsheetService;
use App\Shared\Support\ActivityRecorder;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportBankReconciliationAction
{
    public function __construct(
        private readonly SpreadsheetService $spreadsheets,
    ) {}

    /**
     * Build and stream a 7-sheet RTL CPA Bank Reconciliation Workbook (.xlsx):
     * 1. مذكرة التسوية البنكية (Formal Two-Sided Proof with live Excel formulas)
     * 2. إيداعات بالطريق (Deposits in Transit)
     * 3. مدفوعات لم تصرف (Outstanding Payments)
     * 4. عمولات ورسوم غير مسجلة (Unrecorded Bank Fees & POS Commissions)
     * 5. تحويلات ومصروفات غير مسجلة (Unrecorded Bank Debits)
     * 6. إيداعات بنكية غير مسجلة (Unrecorded Bank Credits)
     * 7. الحركات المطابقة (Matched Audit Log)
     *
     * @param  array<string, mixed>  $reconciliation
     */
    public function download(array $reconciliation, ?string $filename = null): StreamedResponse
    {
        $unmatched = [
            'deposits_in_transit' => array_values((array) ($reconciliation['unmatched']['deposits_in_transit'] ?? [])),
            'outstanding_payments' => array_values((array) ($reconciliation['unmatched']['outstanding_payments'] ?? [])),
            'unrecorded_bank_fees' => array_values((array) ($reconciliation['unmatched']['unrecorded_bank_fees'] ?? [])),
            'unrecorded_bank_debits' => array_values((array) ($reconciliation['unmatched']['unrecorded_bank_debits'] ?? [])),
            'unrecorded_bank_credits' => array_values((array) ($reconciliation['unmatched']['unrecorded_bank_credits'] ?? [])),
        ];

        $rawProof = (array) ($reconciliation['proof'] ?? []);
        $proof = BankReconciliationAction::computeProof(
            systemOpening: (float) ($rawProof['system_opening_balance'] ?? 0.0),
            systemEnding: (float) ($rawProof['system_ending_balance'] ?? 0.0),
            bankOpening: (float) ($rawProof['bank_opening_balance'] ?? 0.0),
            bankEnding: (float) ($rawProof['bank_ending_balance'] ?? 0.0),
            unmatched: $unmatched,
        );

        $matched = array_values((array) ($reconciliation['matched'] ?? []));
        $meta = (array) ($reconciliation['meta'] ?? []);
        $stats = (array) ($reconciliation['stats'] ?? []);

        $spreadsheet = new Spreadsheet;

        // Sheet 1: Formal Reconciliation Statement
        $summarySheet = $spreadsheet->getActiveSheet();
        $this->buildStatementSheet($summarySheet, $proof, $unmatched, $matched, $meta, $stats);

        // Sheet 2: Deposits in Transit
        $this->buildSystemBucketSheet(
            $spreadsheet->createSheet(),
            'إيداعات بالطريق',
            $unmatched['deposits_in_transit'],
            'المبلغ (مدين)',
        );

        // Sheet 3: Outstanding Payments
        $this->buildSystemBucketSheet(
            $spreadsheet->createSheet(),
            'مدفوعات لم تصرف',
            $unmatched['outstanding_payments'],
            'المبلغ (دائن)',
        );

        // Sheet 4: Unrecorded Bank Fees & POS Commissions
        $this->buildBankFeesSheet(
            $spreadsheet->createSheet(),
            'عمولات ورسوم غير مسجلة',
            $unmatched['unrecorded_bank_fees'],
        );

        // Sheet 5: Unrecorded Bank Transfers/Debits
        $this->buildBankGenericSheet(
            $spreadsheet->createSheet(),
            'تحويلات ومصروفات غير مسجلة',
            $unmatched['unrecorded_bank_debits'],
            'المبلغ (مدين)',
        );

        // Sheet 6: Unrecorded Bank Credits
        $this->buildBankCreditsSheet(
            $spreadsheet->createSheet(),
            'إيداعات بنكية غير مسجلة',
            $unmatched['unrecorded_bank_credits'],
        );

        // Sheet 7: Matched Audit Log
        $this->buildMatchedAuditSheet(
            $spreadsheet->createSheet(),
            'الحركات المطابقة',
            $matched,
        );

        $spreadsheet->setActiveSheetIndex(0);

        $safeFilename = $filename ?: 'bank-reconciliation-statement-'.now()->format('Y-m-d').'.xlsx';

        $manualCount = count(array_filter($matched, fn ($m) => ($m['match_type'] ?? '') === BankReconciliationAction::MATCH_MANUAL));
        $notesCount = count(array_filter($matched, fn ($m) => trim((string) ($m['audit_note'] ?? $m['note'] ?? '')) !== ''));

        Log::info('Exported multi-sheet bank reconciliation workbook.', [
            'filename' => $safeFilename,
            'matched_groups' => count($matched),
            'manual_matches' => $manualCount,
            'audit_notes_count' => $notesCount,
            'adjusted_bank_balance' => $proof['adjusted_bank_balance'],
            'adjusted_book_balance' => $proof['adjusted_book_balance'],
            'net_variance' => $proof['net_variance'],
        ]);

        ActivityRecorder::record(
            workspaceId: null,
            subjectType: 'ToolAccountingEntry',
            subjectId: 0,
            subjectTitle: "مذكرة التسوية البنكية ({$safeFilename})",
            event: 'tool_exported',
            properties: [
                'entry_type' => 'bank_reconciliation_statement',
                'adjusted_bank_balance' => $proof['adjusted_bank_balance'],
                'adjusted_book_balance' => $proof['adjusted_book_balance'],
                'net_variance' => $proof['net_variance'],
                'matched_groups' => count($matched),
            ],
        );

        return $this->spreadsheets->streamXlsx($spreadsheet, $safeFilename);
    }

    /**
     * @param  array<string, mixed>  $proof
     * @param  array<string, array<int, array<string, mixed>>>  $unmatched
     * @param  array<int, array<string, mixed>>  $matched
     * @param  array<string, mixed>  $meta
     * @param  array<string, mixed>  $stats
     */
    private function buildStatementSheet(
        Worksheet $sheet,
        array $proof,
        array $unmatched,
        array $matched,
        array $meta,
        array $stats,
    ): void {
        $sheet->setRightToLeft(true);
        $sheet->setTitle('مذكرة التسوية البنكية');

        // Title Banner
        $sheet->mergeCells('A1:D1');
        $sheet->setCellValue('A1', 'مذكرة التسوية البنكية — Bank Reconciliation Statement');
        $sheet->getStyle('A1:D1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => 'FFFFFF']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '4F46E5']],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(30);

        $periodBank = trim((string) ($meta['bank_date_from'] ?? '').' → '.(string) ($meta['bank_date_to'] ?? ''));
        $sheet->mergeCells('A2:D2');
        $sheet->setCellValue('A2', 'تاريخ التصدير: '.now()->format('Y-m-d H:i').($periodBank !== '→' ? "  |  فترة كشف البنك: {$periodBank}" : ''));
        $sheet->getStyle('A2:D2')->applyFromArray([
            'font' => ['size' => 10, 'color' => ['rgb' => '475569']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F8FAFC']],
        ]);

        // Opening Balance Verification Block
        $sheet->mergeCells('A4:D4');
        $sheet->setCellValue('A4', 'أولاً: فحص الرصيد الافتتاحي (Opening Balance Verification)');
        $this->styleSectionBanner($sheet, 'A4:D4', '334155');

        $sheet->fromArray(['البند', 'المبلغ (SAR)', 'الحالة / الملاحظات', ''], null, 'A5');
        $this->styleTableHeader($sheet, 'A5:D5');

        $sheet->setCellValue('A6', 'الرصيد الافتتاحي بكشف حساب البنك');
        $sheet->setCellValue('B6', (float) $proof['bank_opening_balance']);
        $sheet->setCellValue('C6', (string) ($meta['bank_format_label'] ?? 'كشف حساب مصرف الراجحي'));

        $sheet->setCellValue('A7', 'الرصيد الافتتاحي بكشف السيستم (أونكس)');
        $sheet->setCellValue('B7', (float) $proof['system_opening_balance']);
        $sheet->setCellValue('C7', 'دفتر أستاذ أونكس ERP');

        $sheet->setCellValue('A8', 'فرق الرصيد الافتتاحي (البنك - السيستم)');
        $sheet->setCellValue('B8', '=B6-B7');
        $sheet->setCellValue('C8', ! empty($proof['has_opening_mismatch']) ? 'يوجد فرق من فترة سابقة يجب مراجعته' : 'الرصيد الافتتاحي متطابق تماماً');
        $this->styleTotalRow($sheet, 'A8:D8', ! empty($proof['has_opening_mismatch']) ? 'FEF2F2' : 'ECFDF5');

        // Side A: Bank Balance Reconciliation
        $sheet->mergeCells('A10:D10');
        $sheet->setCellValue('A10', 'ثانياً — الجانب (أ): تسوية رصيد كشف البنك (Adjusted Bank Balance)');
        $this->styleSectionBanner($sheet, 'A10:D10', '4F46E5');

        $sheet->setCellValue('A11', 'رصيد البنك الختامي كما في الكشف');
        $sheet->setCellValue('B11', (float) $proof['bank_ending_balance']);
        $sheet->setCellValue('C11', 'رصيد الإغلاق');

        $sheet->setCellValue('A12', '(+) يُضاف: إيداعات بالطريق (Deposits in Transit)');
        $sheet->setCellValue('B12', (float) $proof['deposits_in_transit_total']);
        $sheet->setCellValue('C12', count($unmatched['deposits_in_transit']).' حركة');

        $sheet->setCellValue('A13', '(-) يُخصم: مدفوعات / سندات صرف لم تُصرف بالبنك (Outstanding Payments)');
        $sheet->setCellValue('B13', (float) $proof['outstanding_payments_total']);
        $sheet->setCellValue('C13', count($unmatched['outstanding_payments']).' حركة');

        $sheet->setCellValue('A14', 'الرصيد البنكي المعدّل (Adjusted Bank Balance)');
        $sheet->setCellValue('B14', '=B11+B12-B13');
        $sheet->setCellValue('C14', 'الجانب (أ)');
        $this->styleTotalRow($sheet, 'A14:D14', 'EEF2FF');

        // Side B: Book Balance Reconciliation (Onyx)
        $sheet->mergeCells('A16:D16');
        $sheet->setCellValue('A16', 'ثالثاً — الجانب (ب): تسوية رصيد الدفاتر - أونكس (Adjusted Book Balance)');
        $this->styleSectionBanner($sheet, 'A16:D16', '0F766E');

        $sheet->setCellValue('A17', 'رصيد الدفاتر الختامي كما في أونكس');
        $sheet->setCellValue('B17', (float) $proof['system_ending_balance']);
        $sheet->setCellValue('C17', 'إجمالي الرصيد عليكم');

        $sheet->setCellValue('A18', '(+) يُضاف: إيداعات وتحويلات واردة غير مسجلة بالدفاتر');
        $sheet->setCellValue('B18', (float) $proof['unrecorded_bank_credits_total']);
        $sheet->setCellValue('C18', count($unmatched['unrecorded_bank_credits']).' حركة');

        $sheet->setCellValue('A19', '(-) يُخصم: عمولات ورسوم بنكية غير مسجلة بالدفاتر');
        $sheet->setCellValue('B19', (float) $proof['unrecorded_bank_fees_total']);
        $sheet->setCellValue('C19', count($unmatched['unrecorded_bank_fees']).' حركة (جاهزة لقيد أونكس)');

        $sheet->setCellValue('A20', '(-) يُخصم: تحويلات ومصروفات بنكية أخرى غير مسجلة بالدفاتر');
        $sheet->setCellValue('B20', (float) $proof['unrecorded_bank_debits_total']);
        $sheet->setCellValue('C20', count($unmatched['unrecorded_bank_debits']).' حركة');

        $sheet->setCellValue('A21', 'الرصيد الدفتري المعدّل (Adjusted Book Balance)');
        $sheet->setCellValue('B21', '=B17+B18-B19-B20');
        $sheet->setCellValue('C21', 'الجانب (ب)');
        $this->styleTotalRow($sheet, 'A21:D21', 'F0FDFA');

        // Net Reconciliation Variance Proof
        $sheet->setCellValue('A23', 'صافي الفرق غير المفسر (Adjusted Bank - Adjusted Book)');
        $sheet->setCellValue('B23', '=B14-B21');
        $sheet->setCellValue('C23', abs((float) $proof['net_variance']) < 0.01 ? 'التسوية متوازنة 100% (0.00 SAR)' : 'يوجد فرق غير مفسر يحتاج مراجعة');
        $this->styleTotalRow($sheet, 'A23:D23', abs((float) $proof['net_variance']) < 0.01 ? 'DCFCE7' : 'FEE2E2');

        // Matching Summary
        $sheet->mergeCells('A25:D25');
        $sheet->setCellValue('A25', 'ملخص محرك المطابقة الذكي (4-Pass Matching Summary)');
        $this->styleSectionBanner($sheet, 'A25:D25', '475569');

        $pass1 = (int) ($stats['pass1_exact_count'] ?? 0);
        $pass2 = (int) ($stats['pass2_tolerance_count'] ?? 0);
        $pass3 = (int) ($stats['pass3_batch_count'] ?? 0);
        $manualCount = count(array_filter($matched, fn ($m) => ($m['match_type'] ?? '') === BankReconciliationAction::MATCH_MANUAL));

        $sheet->fromArray([
            ['المرحلة 1 — مطابقة تامة (نفس التاريخ والمبلغ)', $pass1, 'مجموعة مطابقة'],
            ['المرحلة 2 — مطابقة بفارق تاريخ (±3 أيام)', $pass2, 'مجموعة مطابقة'],
            ['المرحلة 3 — مطابقة مجمّعة (Batch Many-to-One)', $pass3, 'مجموعة مطابقة'],
            ['مطابقات يدوية بواسطة المحاسب (Manual Pairing)', $manualCount, 'مجموعة مطابقة'],
            ['إجمالي المجموعات المطابقة', count($matched), 'مراجعة كاملة في ورقة الحركات المطابقة'],
        ], null, 'A26');

        // Formats & Borders
        $sheet->getStyle('B6:B23')->getNumberFormat()->setFormatCode('#,##0.00');
        $sheet->getStyle('A5:D23')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $sheet->getStyle('A26:D30')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        $sheet->getColumnDimension('A')->setWidth(48);
        $sheet->getColumnDimension('B')->setWidth(20);
        $sheet->getColumnDimension('C')->setWidth(36);
        $sheet->getColumnDimension('D')->setWidth(14);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function buildSystemBucketSheet(Worksheet $sheet, string $title, array $rows, string $amountHeader): void
    {
        $sheet->setRightToLeft(true);
        $sheet->setTitle($title);

        $headers = ['التاريخ', 'نوع المستند', 'رقم المستند', 'البيان', 'رقم المرجع', $amountHeader];
        $sheet->fromArray($headers, null, 'A1');
        $this->styleTableHeader($sheet, 'A1:F1');

        $r = 2;
        foreach ($rows as $row) {
            $sheet->setCellValueExplicit("A{$r}", (string) ($row['date'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValue("B{$r}", (string) ($row['doc_type'] ?? ''));
            $sheet->setCellValueExplicit("C{$r}", (string) ($row['doc_number'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValue("D{$r}", (string) ($row['description'] ?? ''));
            $sheet->setCellValueExplicit("E{$r}", (string) ($row['reference'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValue("F{$r}", round((float) ($row['amount'] ?? 0), 2));
            $r++;
        }

        $this->appendTotalRow($sheet, $r, 6, 6);
        $this->applyDataTableStyles($sheet, $r, 6, [6]);
        foreach (['A' => 14, 'B' => 18, 'C' => 16, 'D' => 44, 'E' => 16, 'F' => 16] as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function buildBankFeesSheet(Worksheet $sheet, string $title, array $rows): void
    {
        $sheet->setRightToLeft(true);
        $sheet->setTitle($title);

        $headers = ['التاريخ', 'نوع العمولة / الرسم', 'تفاصيل البنك', 'رقم الجهاز (8 أرقام)', 'الفرع', 'مركز التكلفة', 'المبلغ (مدين)'];
        $sheet->fromArray($headers, null, 'A1');
        $this->styleTableHeader($sheet, 'A1:G1');

        $r = 2;
        foreach ($rows as $row) {
            $sheet->setCellValueExplicit("A{$r}", (string) ($row['date'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValue("B{$r}", (string) ($row['type'] ?? ''));
            $sheet->setCellValue("C{$r}", (string) ($row['notes'] ?? ''));
            $sheet->setCellValueExplicit("D{$r}", (string) ($row['device_number'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValue("E{$r}", (string) ($row['branch_name'] ?? ''));
            $sheet->setCellValueExplicit("F{$r}", (string) ($row['cost_center'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValue("G{$r}", round((float) ($row['amount'] ?? 0), 2));
            $r++;
        }

        $this->appendTotalRow($sheet, $r, 7, 7);
        $this->applyDataTableStyles($sheet, $r, 7, [7]);
        foreach (['A' => 14, 'B' => 28, 'C' => 42, 'D' => 18, 'E' => 18, 'F' => 14, 'G' => 16] as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function buildBankGenericSheet(Worksheet $sheet, string $title, array $rows, string $amountHeader): void
    {
        $sheet->setRightToLeft(true);
        $sheet->setTitle($title);

        $headers = ['التاريخ', 'نوع العملية', 'التفاصيل / الملاحظات', $amountHeader];
        $sheet->fromArray($headers, null, 'A1');
        $this->styleTableHeader($sheet, 'A1:D1');

        $r = 2;
        foreach ($rows as $row) {
            $sheet->setCellValueExplicit("A{$r}", (string) ($row['date'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValue("B{$r}", (string) ($row['type'] ?? ''));
            $sheet->setCellValue("C{$r}", (string) ($row['notes'] ?? ''));
            $sheet->setCellValue("D{$r}", round((float) ($row['amount'] ?? 0), 2));
            $r++;
        }

        $this->appendTotalRow($sheet, $r, 4, 4);
        $this->applyDataTableStyles($sheet, $r, 4, [4]);
        foreach (['A' => 14, 'B' => 26, 'C' => 48, 'D' => 16] as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function buildBankCreditsSheet(Worksheet $sheet, string $title, array $rows): void
    {
        $sheet->setRightToLeft(true);
        $sheet->setTitle($title);

        $headers = ['التاريخ', 'نوع العملية', 'التفاصيل / الملاحظات', 'رقم الجهاز (8 أرقام)', 'الفرع', 'المبلغ (دائن)'];
        $sheet->fromArray($headers, null, 'A1');
        $this->styleTableHeader($sheet, 'A1:F1');

        $r = 2;
        foreach ($rows as $row) {
            $sheet->setCellValueExplicit("A{$r}", (string) ($row['date'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValue("B{$r}", (string) ($row['type'] ?? ''));
            $sheet->setCellValue("C{$r}", (string) ($row['notes'] ?? ''));
            $sheet->setCellValueExplicit("D{$r}", (string) ($row['device_number'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValue("E{$r}", (string) ($row['branch_name'] ?? ''));
            $sheet->setCellValue("F{$r}", round((float) ($row['amount'] ?? 0), 2));
            $r++;
        }

        $this->appendTotalRow($sheet, $r, 6, 6);
        $this->applyDataTableStyles($sheet, $r, 6, [6]);
        foreach (['A' => 14, 'B' => 26, 'C' => 44, 'D' => 18, 'E' => 18, 'F' => 16] as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $matched
     */
    private function buildMatchedAuditSheet(Worksheet $sheet, string $title, array $matched): void
    {
        $sheet->setRightToLeft(true);
        $sheet->setTitle($title);

        $headers = [
            'رقم المجموعة',
            'المرحلة / تفاصيل المطابقة',
            'نوع المطابقة (Auto / Manual)',
            'الاتجاه',
            'تاريخ السيستم',
            'مستند السيستم',
            'بيان السيستم',
            'تاريخ البنك',
            'تفاصيل البنك',
            'فارق الأيام',
            'مبلغ السيستم',
            'مبلغ البنك',
            'ملاحظة التسوية',
        ];
        $sheet->fromArray($headers, null, 'A1');
        $this->styleTableHeader($sheet, 'A1:M1');

        $r = 2;
        foreach ($matched as $group) {
            $sysRows = (array) ($group['system_rows'] ?? []);
            $bankRows = (array) ($group['bank_rows'] ?? []);
            $isManual = ($group['match_type'] ?? '') === BankReconciliationAction::MATCH_MANUAL;

            $sysDates = implode('، ', array_unique(array_filter(array_column($sysRows, 'date'))));
            $sysDocs = implode('، ', array_filter(array_map(
                fn ($s) => trim((string) ($s['doc_type'] ?? '').' '.(string) ($s['doc_number'] ?? '')),
                $sysRows
            )));
            $sysDesc = implode(' | ', array_filter(array_column($sysRows, 'description')));

            $bankDates = implode('، ', array_unique(array_filter(array_column($bankRows, 'date'))));
            $bankDesc = implode(' | ', array_filter(array_map(
                fn ($b) => trim((string) ($b['type'] ?? '').' — '.(string) ($b['notes'] ?? ''), ' —'),
                $bankRows
            )));

            $sheet->setCellValueExplicit("A{$r}", (string) ($group['id'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValue("B{$r}", (string) ($group['match_label'] ?? $group['match_type'] ?? ''));
            $sheet->setCellValue("C{$r}", $isManual ? 'يدوي (Manual)' : 'آلي (Auto)');
            $sheet->setCellValue("D{$r}", ($group['direction'] ?? '') === 'inflow' ? 'إيداع (+)' : 'صرف (-)');
            $sheet->setCellValueExplicit("E{$r}", $sysDates, DataType::TYPE_STRING);
            $sheet->setCellValue("F{$r}", $sysDocs);
            $sheet->setCellValue("G{$r}", $sysDesc);
            $sheet->setCellValueExplicit("H{$r}", $bankDates, DataType::TYPE_STRING);
            $sheet->setCellValue("I{$r}", $bankDesc);
            $sheet->setCellValue("J{$r}", (int) ($group['date_diff'] ?? 0));
            $sheet->setCellValue("K{$r}", round((float) ($group['amount'] ?? 0), 2));
            $sheet->setCellValue("L{$r}", round((float) ($group['bank_amount'] ?? $group['amount'] ?? 0), 2));
            $sheet->setCellValue("M{$r}", trim((string) ($group['audit_note'] ?? $group['note'] ?? '')));
            $r++;
        }

        $this->appendTotalRow($sheet, $r, 13, 11, [11, 12]);
        $this->applyDataTableStyles($sheet, $r, 13, [11, 12]);

        foreach (['A' => 14, 'B' => 26, 'C' => 20, 'D' => 12, 'E' => 14, 'F' => 20, 'G' => 32, 'H' => 14, 'I' => 36, 'J' => 12, 'K' => 15, 'L' => 15, 'M' => 34] as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }
    }

    private function styleSectionBanner(Worksheet $sheet, string $range, string $rgb): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['bold' => true, 'size' => 11, 'color' => ['rgb' => 'FFFFFF']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT, 'vertical' => Alignment::VERTICAL_CENTER],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $rgb]],
        ]);
    }

    private function styleTableHeader(Worksheet $sheet, string $range): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10.5],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '4F46E5']],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);
    }

    private function styleTotalRow(Worksheet $sheet, string $range, string $fillRgb): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['bold' => true, 'size' => 11],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $fillRgb]],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);
    }

    /**
     * @param  array<int, int>|null  $sumCols
     */
    private function appendTotalRow(Worksheet $sheet, int $rowIdx, int $colCount, int $primaryAmountCol, ?array $sumCols = null): void
    {
        $lastCol = Coordinate::stringFromColumnIndex($colCount);
        $sheet->setCellValue("A{$rowIdx}", 'الإجمالي');

        $targets = $sumCols ?? [$primaryAmountCol];
        foreach ($targets as $colNum) {
            $colLetter = Coordinate::stringFromColumnIndex($colNum);
            if ($rowIdx > 2) {
                $prev = $rowIdx - 1;
                $sheet->setCellValue("{$colLetter}{$rowIdx}", "=SUM({$colLetter}2:{$colLetter}{$prev})");
            } else {
                $sheet->setCellValue("{$colLetter}{$rowIdx}", 0);
            }
        }

        $this->styleTotalRow($sheet, "A{$rowIdx}:{$lastCol}{$rowIdx}", 'F1F5F9');
    }

    /**
     * @param  array<int, int>  $moneyCols
     */
    private function applyDataTableStyles(Worksheet $sheet, int $lastRow, int $colCount, array $moneyCols): void
    {
        $lastCol = Coordinate::stringFromColumnIndex($colCount);
        $sheet->getStyle("A2:{$lastCol}{$lastRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        foreach ($moneyCols as $colNum) {
            $colLetter = Coordinate::stringFromColumnIndex($colNum);
            $sheet->getStyle("{$colLetter}2:{$colLetter}{$lastRow}")
                ->getNumberFormat()
                ->setFormatCode('#,##0.00');
        }
    }
}
