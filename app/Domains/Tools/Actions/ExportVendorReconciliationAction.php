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

class ExportVendorReconciliationAction
{
    public function __construct(
        private readonly SpreadsheetService $spreadsheets,
    ) {}

    /**
     * Export multi-sheet RTL Vendor Reconciliation Workbook (.xlsx) ready to share with the vendor's accountant.
     *
     * @param  array<string, mixed>  $reconciliation
     */
    public function downloadStatement(array $reconciliation, ?string $filename = null): StreamedResponse
    {
        $unmatched = [
            'unrecorded_vendor_invoices' => array_values((array) ($reconciliation['unmatched']['unrecorded_vendor_invoices'] ?? [])),
            'payments_in_transit' => array_values((array) ($reconciliation['unmatched']['payments_in_transit'] ?? [])),
            'system_returns_not_credited' => array_values((array) ($reconciliation['unmatched']['system_returns_not_credited'] ?? [])),
            'vendor_credit_notes_missing' => array_values((array) ($reconciliation['unmatched']['vendor_credit_notes_missing'] ?? [])),
            'price_discrepancies' => array_values((array) ($reconciliation['unmatched']['price_discrepancies'] ?? [])),
            'system_invoices_missing_in_vendor' => array_values((array) ($reconciliation['unmatched']['system_invoices_missing_in_vendor'] ?? [])),
        ];

        $rawProof = (array) ($reconciliation['proof'] ?? []);
        $proof = VendorReconciliationAction::computeProof(
            systemOpening: (float) ($rawProof['system_opening_balance'] ?? 0.0),
            systemEnding: (float) ($rawProof['system_ending_balance'] ?? 0.0),
            vendorOpening: (float) ($rawProof['vendor_opening_balance'] ?? 0.0),
            vendorEnding: (float) ($rawProof['vendor_ending_balance'] ?? 0.0),
            unmatched: $unmatched,
        );

        $matched = array_values((array) ($reconciliation['matched'] ?? []));
        $meta = (array) ($reconciliation['meta'] ?? []);
        $stats = (array) ($reconciliation['stats'] ?? []);
        $vendorName = trim((string) ($meta['vendor_name'] ?? 'المورد'));

        $spreadsheet = new Spreadsheet;

        // Sheet 1: Formal Vendor Reconciliation Statement
        $this->buildStatementSheet($spreadsheet->getActiveSheet(), $proof, $unmatched, $matched, $meta, $stats);

        // Sheet 2: Unrecorded Vendor Invoices (missing in Onyx)
        $this->buildUnrecordedInvoicesSheet(
            $spreadsheet->createSheet(),
            'فواتير غير مسجلة لدينا',
            $unmatched['unrecorded_vendor_invoices'],
            $unmatched['system_invoices_missing_in_vendor'],
        );

        // Sheet 3: Payments in Transit (missing in Vendor Statement)
        $this->buildPaymentsInTransitSheet(
            $spreadsheet->createSheet(),
            'سدادات لم يقيدها المورد',
            $unmatched['payments_in_transit'],
        );

        // Sheet 4: Invoice Price / VAT Discrepancies
        $this->buildPriceDiscrepanciesSheet(
            $spreadsheet->createSheet(),
            'فروقات أسعار الفواتير',
            $unmatched['price_discrepancies'],
        );

        // Sheet 5: Missing Credit Notes, Rebates & Purchase Returns
        $this->buildReturnsAndCreditNotesSheet(
            $spreadsheet->createSheet(),
            'مرتجعات وإشعارات دائنة',
            $unmatched['system_returns_not_credited'],
            $unmatched['vendor_credit_notes_missing'],
        );

        // Sheet 6: Matched Audit Log
        $this->buildMatchedAuditSheet(
            $spreadsheet->createSheet(),
            'العمليات المطابقة',
            $matched,
        );

        $spreadsheet->setActiveSheetIndex(0);

        $safeFilename = $filename ?: 'vendor-reconciliation-'.now()->format('Y-m-d').'.xlsx';

        $manualCount = count(array_filter($matched, fn ($m) => ($m['match_type'] ?? '') === VendorReconciliationAction::MATCH_MANUAL));
        $notesCount = count(array_filter($matched, fn ($m) => trim((string) ($m['audit_note'] ?? $m['note'] ?? '')) !== ''));

        Log::info('Exported multi-sheet vendor reconciliation statement.', [
            'vendor_name' => $vendorName,
            'filename' => $safeFilename,
            'adjusted_system_balance' => $proof['adjusted_system_balance'],
            'adjusted_vendor_balance' => $proof['adjusted_vendor_balance'],
            'net_variance' => $proof['net_variance'],
            'matched_groups' => count($matched),
            'manual_matches' => $manualCount,
            'audit_notes_count' => $notesCount,
        ]);

        ActivityRecorder::record(
            workspaceId: null,
            subjectType: 'ToolAccountingEntry',
            subjectId: 0,
            subjectTitle: "مذكرة مطابقة رصيد المورد — {$vendorName} ({$safeFilename})",
            event: 'tool_exported',
            properties: [
                'entry_type' => 'vendor_reconciliation_statement',
                'vendor_name' => $vendorName,
                'adjusted_system_balance' => $proof['adjusted_system_balance'],
                'adjusted_vendor_balance' => $proof['adjusted_vendor_balance'],
                'net_variance' => $proof['net_variance'],
            ],
        );

        return $this->spreadsheets->streamXlsx($spreadsheet, $safeFilename);
    }

    /**
     * Build and stream balanced 22-column Onyx ERP adjustment journal entries (.xlsx)
     * for missing vendor invoices, missing vendor credit notes, and invoice price/VAT discrepancies.
     *
     * @param  array<string, mixed>  $payload
     */
    public function downloadOnyxAdjustments(array $payload, ?string $filename = null): StreamedResponse
    {
        $vendorName = trim((string) ($payload['vendor_name'] ?? 'المورد'));
        $vendorAccount = trim((string) ($payload['vendor_account'] ?? '')) ?: (string) config('tools.vendor_reconciliation.vendor_account', '2111010001');
        $vendorAnalytical = trim((string) ($payload['vendor_analytical'] ?? ''));
        $purchasesAccount = trim((string) ($payload['purchases_account'] ?? '')) ?: (string) config('tools.vendor_reconciliation.purchases_account', '4111010001');
        $returnsAccount = trim((string) ($payload['returns_account'] ?? '')) ?: (string) config('tools.vendor_reconciliation.returns_account', '4112010001');
        $costCenter = trim((string) ($payload['cost_center'] ?? '')) ?: (string) config('tools.vendor_reconciliation.cost_center', '106');
        $currency = (string) config('tools.vendor_reconciliation.currency', 'SAR');

        $rows = [];
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        // 1. Unrecorded Vendor Invoices -> Dr Purchases / Cr Vendor Payable
        foreach ((array) ($payload['unrecorded_vendor_invoices'] ?? []) as $inv) {
            $amt = round(abs((float) ($inv['amount'] ?? 0)), 2);
            if ($amt <= 0) {
                continue;
            }
            $date = (string) ($inv['date'] ?? now()->format('Y-m-d'));
            $ref = trim((string) ($inv['reference'] ?? $inv['invoice_ref'] ?? ''));
            $desc = "إثبات فاتورة مورد غير مسجلة ({$vendorName})".($ref !== '' ? " — مرجع {$ref}" : '');

            $rows[] = $this->onyxRow($purchasesAccount, null, $desc, $amt, null, $currency, $costCenter, $ref, $date);
            $rows[] = $this->onyxRow($vendorAccount, $vendorAnalytical !== '' ? $vendorAnalytical : null, $desc, null, $amt, $currency, null, $ref, $date);
            $totalDebit = round($totalDebit + $amt, 2);
            $totalCredit = round($totalCredit + $amt, 2);
        }

        // 2. Missing Vendor Credit Notes / Rebates -> Dr Vendor Payable / Cr Purchase Returns/Rebates
        foreach ((array) ($payload['vendor_credit_notes_missing'] ?? []) as $cn) {
            $amt = round(abs((float) ($cn['amount'] ?? 0)), 2);
            if ($amt <= 0) {
                continue;
            }
            $date = (string) ($cn['date'] ?? now()->format('Y-m-d'));
            $ref = trim((string) ($cn['reference'] ?? $cn['invoice_ref'] ?? ''));
            $desc = "إثبات إشعار دائن / خصم مورد ({$vendorName})".($ref !== '' ? " — مرجع {$ref}" : '');

            $rows[] = $this->onyxRow($vendorAccount, $vendorAnalytical !== '' ? $vendorAnalytical : null, $desc, $amt, null, $currency, null, $ref, $date);
            $rows[] = $this->onyxRow($returnsAccount, null, $desc, null, $amt, $currency, $costCenter, $ref, $date);
            $totalDebit = round($totalDebit + $amt, 2);
            $totalCredit = round($totalCredit + $amt, 2);
        }

        // 3. Invoice Price / VAT Discrepancies (variance = vendor_amount - system_amount)
        foreach ((array) ($payload['price_discrepancies'] ?? []) as $disc) {
            $variance = round((float) ($disc['variance'] ?? 0), 2);
            if (abs($variance) < 0.01) {
                continue;
            }
            $amt = abs($variance);
            $date = (string) ($disc['date'] ?? now()->format('Y-m-d'));
            $ref = trim((string) ($disc['invoice_ref'] ?? ''));
            $desc = "تسوية فرق سعر/ضريبة فاتورة ({$vendorName})".($ref !== '' ? " — فاتورة {$ref}" : '');

            if ($variance > 0) {
                // Vendor billed more than Onyx -> Dr Purchases/VAT Adj, Cr Vendor Payable
                $rows[] = $this->onyxRow($purchasesAccount, null, $desc, $amt, null, $currency, $costCenter, $ref, $date);
                $rows[] = $this->onyxRow($vendorAccount, $vendorAnalytical !== '' ? $vendorAnalytical : null, $desc, null, $amt, $currency, null, $ref, $date);
            } else {
                // Onyx recorded more than Vendor -> Dr Vendor Payable, Cr Purchases/VAT Adj
                $rows[] = $this->onyxRow($vendorAccount, $vendorAnalytical !== '' ? $vendorAnalytical : null, $desc, $amt, null, $currency, null, $ref, $date);
                $rows[] = $this->onyxRow($purchasesAccount, null, $desc, null, $amt, $currency, $costCenter, $ref, $date);
            }
            $totalDebit = round($totalDebit + $amt, 2);
            $totalCredit = round($totalCredit + $amt, 2);
        }

        if ($totalDebit !== $totalCredit) {
            Log::error('Onyx vendor adjustment journal imbalance detected.', [
                'vendor_name' => $vendorName,
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
            ]);
            throw new \RuntimeException("Unbalanced vendor adjustment journal: debit {$totalDebit} !== credit {$totalCredit}.");
        }

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setRightToLeft(true);
        $sheet->setTitle('قيود تسوية المورد');

        $sheet->fromArray(SpreadsheetService::ONYX_JOURNAL_HEADERS, null, 'A1');
        $sheet->getStyle('A1:V1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '4F46E5']],
        ]);

        $r = 2;
        foreach ($rows as $line) {
            $sheet->setCellValueExplicit("A{$r}", (string) $line[0], DataType::TYPE_STRING);
            if ($line[1] !== null && $line[1] !== '') {
                $sheet->setCellValueExplicit("B{$r}", (string) $line[1], DataType::TYPE_STRING);
            }
            $sheet->setCellValue("C{$r}", (string) $line[2]);
            if ($line[3] !== null) {
                $sheet->setCellValue("D{$r}", (float) $line[3]);
            }
            if ($line[5] !== null) {
                $sheet->setCellValue("F{$r}", (float) $line[5]);
            }
            $sheet->setCellValue("H{$r}", (string) $line[7]);
            if ($line[8] !== null && $line[8] !== '') {
                $sheet->setCellValueExplicit("I{$r}", (string) $line[8], DataType::TYPE_STRING);
            }
            if ($line[11] !== null && $line[11] !== '') {
                $sheet->setCellValueExplicit("L{$r}", (string) $line[11], DataType::TYPE_STRING);
            }
            $sheet->setCellValueExplicit("V{$r}", (string) $line[21], DataType::TYPE_STRING);
            $r++;
        }

        if ($r > 2) {
            $last = $r - 1;
            $sheet->getStyle("D2:D{$last}")->getNumberFormat()->setFormatCode('0.00');
            $sheet->getStyle("F2:F{$last}")->getNumberFormat()->setFormatCode('0.00');
        }

        foreach (['A' => 16, 'B' => 14, 'C' => 48, 'D' => 14, 'F' => 14, 'H' => 10, 'I' => 14, 'L' => 16, 'V' => 15] as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }

        $safeFilename = $filename ?: 'onyx-vendor-adjustments-'.now()->format('Y-m-d').'.xlsx';

        Log::info('Exported Onyx ERP 22-column vendor adjustment journal.', [
            'vendor_name' => $vendorName,
            'rows_count' => count($rows),
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'filename' => $safeFilename,
        ]);

        ActivityRecorder::record(
            workspaceId: null,
            subjectType: 'ToolAccountingEntry',
            subjectId: 0,
            subjectTitle: "قيود تسوية المورد لأونكس — {$vendorName} ({$safeFilename})",
            event: 'tool_exported',
            properties: [
                'entry_type' => 'vendor_reconciliation_onyx_journal',
                'vendor_name' => $vendorName,
                'rows_count' => count($rows),
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
            ],
        );

        return $this->spreadsheets->streamXlsx($spreadsheet, $safeFilename);
    }

    /**
     * @return array<int, mixed>
     */
    private function onyxRow(
        string $account,
        ?string $analytical,
        string $description,
        ?float $debit,
        ?float $credit,
        string $currency,
        ?string $costCenter,
        ?string $reference,
        string $dueDate,
    ): array {
        return [
            $account,       // 0: رقم الحساب
            $analytical,    // 1: الحساب التحليلي
            $description,   // 2: البيان
            $debit,         // 3: مدين محلي
            null,           // 4: مدين أجنبي
            $credit,        // 5: دائن محلي
            null,           // 6: دائن أجنبي
            $currency,      // 7: العملة
            $costCenter,    // 8: مركز التكلفة
            null,           // 9: رقم المشروع
            null,           // 10: رقم النشاط
            $reference,     // 11: رقم المرجع
            null,           // 12: الفرع المستفيد
            null,           // 13: رقم المستفيد
            null,           // 14: رقم المديونية
            null,           // 15: طريقة احتساب الضريبة
            null,           // 16: رقم العقد
            null,           // 17: رقم الدفعة
            null,           // 18: المندوب
            null,           // 19: رقم المحصل
            null,           // 20: رقم المسوق
            $dueDate,       // 21: تاريخ الإستحقاق
        ];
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
        $sheet->setTitle('مذكرة مطابقة المورد');

        $vendorName = trim((string) ($meta['vendor_name'] ?? 'المورد'));

        $sheet->mergeCells('A1:D1');
        $sheet->setCellValue('A1', "مذكرة مطابقة رصيد المورد — {$vendorName}");
        $sheet->getStyle('A1:D1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => 'FFFFFF']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '4F46E5']],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(30);

        $period = trim((string) ($meta['vendor_date_from'] ?? '').' → '.(string) ($meta['vendor_date_to'] ?? ''));
        $sheet->mergeCells('A2:D2');
        $sheet->setCellValue('A2', 'تاريخ الإعداد: '.now()->format('Y-m-d H:i').($period !== '→' ? "  |  فترة الكشف: {$period}" : ''));
        $sheet->getStyle('A2:D2')->applyFromArray([
            'font' => ['size' => 10, 'color' => ['rgb' => '475569']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F8FAFC']],
        ]);

        // Section 1: Opening Balance Verification
        $sheet->mergeCells('A4:D4');
        $sheet->setCellValue('A4', 'أولاً: فحص الرصيد الافتتاحي (Opening Balance Verification)');
        $this->styleBanner($sheet, 'A4:D4', '334155');

        $sheet->fromArray(['البند', 'المبلغ (SAR)', 'الحالة / التفاصيل', ''], null, 'A5');
        $this->styleHeader($sheet, 'A5:D5');

        $sheet->setCellValue('A6', 'الرصيد الافتتاحي بدفاترنا (أونكس ERP)');
        $sheet->setCellValue('B6', (float) $proof['system_opening_balance']);
        $sheet->setCellValue('C6', 'رصيد دائن مستحق للمورد');

        $sheet->setCellValue('A7', 'الرصيد الافتتاحي بكشف حساب المورد');
        $sheet->setCellValue('B7', (float) $proof['vendor_opening_balance']);
        $sheet->setCellValue('C7', 'رصيد مدين بكشف المورد');

        $sheet->setCellValue('A8', 'فرق الرصيد الافتتاحي (دفاترنا - المورد)');
        $sheet->setCellValue('B8', '=B6-B7');
        $sheet->setCellValue('C8', ! empty($proof['has_opening_mismatch']) ? 'يوجد فرق من فترة سابقة يجب تسويته أولاً' : 'الرصيد الافتتاحي متطابق تماماً');
        $this->styleHighlightRow($sheet, 'A8:D8', ! empty($proof['has_opening_mismatch']) ? 'FEF2F2' : 'ECFDF5');

        // Section 2: Side A — Adjusted System Balance (Onyx)
        $sheet->mergeCells('A10:D10');
        $sheet->setCellValue('A10', 'ثانياً — الجانب (أ): تسوية رصيد المورد حسب دفاترنا — أونكس (Adjusted System Balance)');
        $this->styleBanner($sheet, 'A10:D10', '4F46E5');

        $sheet->setCellValue('A11', 'رصيد المورد حسب دفاترنا (System Ending Balance)');
        $sheet->setCellValue('B11', (float) $proof['system_ending_balance']);
        $sheet->setCellValue('C11', 'إجمالي الرصيد لكم في أونكس');

        $sheet->setCellValue('A12', '(+) يُضاف: فواتير عند المورد غير مسجلة بدفاترنا');
        $sheet->setCellValue('B12', (float) $proof['unrecorded_vendor_invoices_total']);
        $sheet->setCellValue('C12', count($unmatched['unrecorded_vendor_invoices']).' فاتورة');

        $sheet->setCellValue('A13', '(-) يُخصم: إشعارات دائنة / خصومات بكشف المورد لم تُقيّد لدينا');
        $sheet->setCellValue('B13', (float) $proof['vendor_credit_notes_missing_total']);
        $sheet->setCellValue('C13', count($unmatched['vendor_credit_notes_missing']).' إشعار/دفعة');

        $sheet->setCellValue('A14', '(+/-) فروقات أسعار أو ضريبة الفواتير (المورد - دفاترنا)');
        $sheet->setCellValue('B14', (float) $proof['price_discrepancies_net_total']);
        $sheet->setCellValue('C14', count($unmatched['price_discrepancies']).' فاتورة بها فرق');

        $sheet->setCellValue('A15', 'الرصيد الدفتري المعدّل (Adjusted System Balance)');
        $sheet->setCellValue('B15', '=B11+B12-B13+B14');
        $sheet->setCellValue('C15', 'الجانب (أ)');
        $this->styleHighlightRow($sheet, 'A15:D15', 'EEF2FF');

        // Section 3: Side B — Adjusted Vendor Balance
        $sheet->mergeCells('A17:D17');
        $sheet->setCellValue('A17', 'ثالثاً — الجانب (ب): تسوية رصيد كشف حساب المورد (Adjusted Vendor Balance)');
        $this->styleBanner($sheet, 'A17:D17', '0F766E');

        $sheet->setCellValue('A18', 'الرصيد حسب كشف حساب المورد (Vendor Statement Ending Balance)');
        $sheet->setCellValue('B18', (float) $proof['vendor_ending_balance']);
        $sheet->setCellValue('C18', 'الرصيد الختامي بكشف المورد');

        $sheet->setCellValue('A19', '(-) يُخصم: سدادات / حوالات صادرة لم يقيدها المورد بعد');
        $sheet->setCellValue('B19', (float) $proof['payments_in_transit_total']);
        $sheet->setCellValue('C19', count($unmatched['payments_in_transit']).' سداد/حوالة');

        $sheet->setCellValue('A20', '(-) يُخصم: مرتجعات / إشعارات دائنة مسجلة لدينا ولم يخصمها المورد');
        $sheet->setCellValue('B20', (float) $proof['system_returns_not_credited_total']);
        $sheet->setCellValue('C20', count($unmatched['system_returns_not_credited']).' مرتجع/إشعار');

        $sheet->setCellValue('A21', '(+) يُضاف: فواتير / استحقاقات مسجلة لدينا ولم ترد بكشف المورد');
        $sheet->setCellValue('B21', (float) $proof['system_invoices_missing_in_vendor_total']);
        $sheet->setCellValue('C21', count($unmatched['system_invoices_missing_in_vendor']).' حركة');

        $sheet->setCellValue('A22', 'رصيد المورد المعدّل (Adjusted Vendor Balance)');
        $sheet->setCellValue('B22', '=B18-B19-B20+B21');
        $sheet->setCellValue('C22', 'الجانب (ب)');
        $this->styleHighlightRow($sheet, 'A22:D22', 'F0FDFA');

        // Section 4: Unexplained Variance Proof
        $sheet->setCellValue('A24', 'الفرق المتبقي غير المفسر (Adjusted System - Adjusted Vendor)');
        $sheet->setCellValue('B24', '=B15-B22');
        $sheet->setCellValue('C24', abs((float) $proof['net_variance']) < 0.01 ? 'المطابقة متوازنة 100% (0.00 SAR)' : 'يوجد فرق غير مفسر يحتاج مراجعة');
        $this->styleHighlightRow($sheet, 'A24:D24', abs((float) $proof['net_variance']) < 0.01 ? 'DCFCE7' : 'FEE2E2');

        // Matching Summary
        $sheet->mergeCells('A26:D26');
        $sheet->setCellValue('A26', 'ملخص محرك المطابقة الذكي (4-Pass Vendor Engine)');
        $this->styleBanner($sheet, 'A26:D26', '475569');

        $manualCount = count(array_filter($matched, fn ($m) => ($m['match_type'] ?? '') === VendorReconciliationAction::MATCH_MANUAL));
        $sheet->fromArray([
            ['المرحلة 1 — مطابقة مرجع الفاتورة والمبلغ بدقة', (int) ($stats['pass1_ref_exact_count'] ?? 0), 'عملية مطابقة'],
            ['المرحلة 2 — مطابقة المبلغ وتقارب التاريخ (±7 أيام)', (int) ($stats['pass2_date_proximity_count'] ?? 0), 'عملية مطابقة'],
            ['المرحلة 3 — تسويات مجمّعة / سدادات مقسّمة (Batch)', (int) ($stats['pass3_batch_count'] ?? 0), 'مجموعة مطابقة'],
            ['مطابقات يدوية بواسطة المحاسب (Manual Pairing)', $manualCount, 'مجموعة مطابقة'],
            ['إجمالي المجموعات المطابقة', count($matched), 'التفاصيل في ورقة العمليات المطابقة'],
        ], null, 'A27');

        $sheet->getStyle('B6:B24')->getNumberFormat()->setFormatCode('#,##0.00');
        $sheet->getStyle('A5:D24')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $sheet->getStyle('A27:D31')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        $sheet->getColumnDimension('A')->setWidth(52);
        $sheet->getColumnDimension('B')->setWidth(20);
        $sheet->getColumnDimension('C')->setWidth(36);
        $sheet->getColumnDimension('D')->setWidth(14);
    }

    /**
     * @param  array<int, array<string, mixed>>  $vendorInvoices
     * @param  array<int, array<string, mixed>>  $systemOnlyInvoices
     */
    private function buildUnrecordedInvoicesSheet(Worksheet $sheet, string $title, array $vendorInvoices, array $systemOnlyInvoices): void
    {
        $sheet->setRightToLeft(true);
        $sheet->setTitle($title);

        $sheet->fromArray(['المصدر', 'التاريخ', 'رقم الفاتورة / المرجع', 'المرجع الموحّد', 'البيان / التفاصيل', 'المبلغ (SAR)'], null, 'A1');
        $this->styleHeader($sheet, 'A1:F1');

        $r = 2;
        foreach ($vendorInvoices as $row) {
            $sheet->setCellValue("A{$r}", 'كشف المورد (غير مسجلة لدينا)');
            $sheet->setCellValueExplicit("B{$r}", (string) ($row['date'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("C{$r}", (string) ($row['reference'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("D{$r}", (string) ($row['invoice_ref'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValue("E{$r}", (string) ($row['description'] ?? ''));
            $sheet->setCellValue("F{$r}", round((float) ($row['amount'] ?? 0), 2));
            $r++;
        }

        foreach ($systemOnlyInvoices as $row) {
            $sheet->setCellValue("A{$r}", 'دفاترنا (غير واردة بكشف المورد)');
            $sheet->setCellValueExplicit("B{$r}", (string) ($row['date'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("C{$r}", (string) ($row['reference'] ?? $row['doc_number'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("D{$r}", (string) ($row['invoice_ref'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValue("E{$r}", (string) ($row['description'] ?? ''));
            $sheet->setCellValue("F{$r}", round((float) ($row['amount'] ?? 0), 2));
            $r++;
        }

        $this->appendSumFooter($sheet, $r, 6, [6]);
        $this->styleGrid($sheet, $r, 6, [6]);
        foreach (['A' => 28, 'B' => 14, 'C' => 20, 'D' => 16, 'E' => 44, 'F' => 16] as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function buildPaymentsInTransitSheet(Worksheet $sheet, string $title, array $rows): void
    {
        $sheet->setRightToLeft(true);
        $sheet->setTitle($title);

        $sheet->fromArray(['التاريخ', 'نوع المستند', 'رقم المستند', 'رقم المرجع', 'البيان', 'مبلغ السداد (SAR)'], null, 'A1');
        $this->styleHeader($sheet, 'A1:F1');

        $r = 2;
        foreach ($rows as $row) {
            $sheet->setCellValueExplicit("A{$r}", (string) ($row['date'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValue("B{$r}", (string) ($row['doc_type'] ?? ''));
            $sheet->setCellValueExplicit("C{$r}", (string) ($row['doc_number'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("D{$r}", (string) ($row['reference'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValue("E{$r}", (string) ($row['description'] ?? ''));
            $sheet->setCellValue("F{$r}", round((float) ($row['amount'] ?? 0), 2));
            $r++;
        }

        $this->appendSumFooter($sheet, $r, 6, [6]);
        $this->styleGrid($sheet, $r, 6, [6]);
        foreach (['A' => 14, 'B' => 18, 'C' => 16, 'D' => 18, 'E' => 44, 'F' => 18] as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function buildPriceDiscrepanciesSheet(Worksheet $sheet, string $title, array $rows): void
    {
        $sheet->setRightToLeft(true);
        $sheet->setTitle($title);

        $sheet->fromArray(['رقم الفاتورة الموحّد', 'تاريخ دفاترنا', 'تاريخ كشف المورد', 'البيان', 'مبلغ دفاترنا (SAR)', 'مبلغ المورد (SAR)', 'الفرق (المورد - دفاترنا)'], null, 'A1');
        $this->styleHeader($sheet, 'A1:G1');

        $r = 2;
        foreach ($rows as $row) {
            $sheet->setCellValueExplicit("A{$r}", (string) ($row['invoice_ref'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("B{$r}", (string) ($row['system_date'] ?? $row['date'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("C{$r}", (string) ($row['vendor_date'] ?? $row['date'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValue("D{$r}", (string) ($row['description'] ?? ''));
            $sheet->setCellValue("E{$r}", round((float) ($row['system_amount'] ?? 0), 2));
            $sheet->setCellValue("F{$r}", round((float) ($row['vendor_amount'] ?? 0), 2));
            $sheet->setCellValue("G{$r}", "=F{$r}-E{$r}");
            $r++;
        }

        $this->appendSumFooter($sheet, $r, 7, [5, 6, 7]);
        $this->styleGrid($sheet, $r, 7, [5, 6, 7]);
        foreach (['A' => 20, 'B' => 14, 'C' => 16, 'D' => 38, 'E' => 18, 'F' => 18, 'G' => 20] as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $sysReturns
     * @param  array<int, array<string, mixed>>  $vendorCreditNotes
     */
    private function buildReturnsAndCreditNotesSheet(Worksheet $sheet, string $title, array $sysReturns, array $vendorCreditNotes): void
    {
        $sheet->setRightToLeft(true);
        $sheet->setTitle($title);

        $sheet->fromArray(['التصنيف', 'التاريخ', 'المرجع / المستند', 'البيان / التفاصيل', 'المبلغ (SAR)'], null, 'A1');
        $this->styleHeader($sheet, 'A1:E1');

        $r = 2;
        foreach ($sysReturns as $row) {
            $sheet->setCellValue("A{$r}", 'مرتجع/إشعار مسجل لدينا ولم يخصمه المورد');
            $sheet->setCellValueExplicit("B{$r}", (string) ($row['date'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("C{$r}", (string) ($row['reference'] ?? $row['doc_number'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValue("D{$r}", (string) ($row['description'] ?? ''));
            $sheet->setCellValue("E{$r}", round((float) ($row['amount'] ?? 0), 2));
            $r++;
        }
        foreach ($vendorCreditNotes as $row) {
            $sheet->setCellValue("A{$r}", 'إشعار دائن/خصم بكشف المورد لم يُسجل لدينا');
            $sheet->setCellValueExplicit("B{$r}", (string) ($row['date'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("C{$r}", (string) ($row['reference'] ?? $row['invoice_ref'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValue("D{$r}", (string) ($row['description'] ?? ''));
            $sheet->setCellValue("E{$r}", round((float) ($row['amount'] ?? 0), 2));
            $r++;
        }

        $this->appendSumFooter($sheet, $r, 5, [5]);
        $this->styleGrid($sheet, $r, 5, [5]);
        foreach (['A' => 36, 'B' => 14, 'C' => 20, 'D' => 42, 'E' => 16] as $col => $w) {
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

        $sheet->fromArray([
            'رقم المجموعة',
            'المرحلة / تفاصيل المطابقة',
            'نوع المطابقة (Auto / Manual)',
            'النوع المحاسبي',
            'تاريخ دفاترنا',
            'مرجع دفاترنا',
            'بيان دفاترنا',
            'تاريخ المورد',
            'مرجع المورد',
            'بيان المورد',
            'فارق الأيام',
            'مبلغ دفاترنا',
            'مبلغ المورد',
            'ملاحظة التسوية',
        ], null, 'A1');
        $this->styleHeader($sheet, 'A1:N1');

        $r = 2;
        foreach ($matched as $grp) {
            $sysRows = (array) ($grp['system_rows'] ?? []);
            $vndRows = (array) ($grp['vendor_rows'] ?? []);
            $isManual = ($grp['match_type'] ?? '') === VendorReconciliationAction::MATCH_MANUAL;

            $sheet->setCellValueExplicit("A{$r}", (string) ($grp['id'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValue("B{$r}", (string) ($grp['match_label'] ?? $grp['match_type'] ?? ''));
            $sheet->setCellValue("C{$r}", $isManual ? 'يدوي (Manual)' : 'آلي (Auto)');
            $sheet->setCellValue("D{$r}", ($grp['direction'] ?? '') === 'charge' ? 'فاتورة / مشتريات (+)' : 'سداد / إشعار (-)');
            $sheet->setCellValueExplicit("E{$r}", implode('، ', array_unique(array_filter(array_column($sysRows, 'date')))), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("F{$r}", implode('، ', array_filter(array_column($sysRows, 'reference'))), DataType::TYPE_STRING);
            $sheet->setCellValue("G{$r}", implode(' | ', array_filter(array_column($sysRows, 'description'))));
            $sheet->setCellValueExplicit("H{$r}", implode('، ', array_unique(array_filter(array_column($vndRows, 'date')))), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("I{$r}", implode('، ', array_filter(array_column($vndRows, 'reference'))), DataType::TYPE_STRING);
            $sheet->setCellValue("J{$r}", implode(' | ', array_filter(array_column($vndRows, 'description'))));
            $sheet->setCellValue("K{$r}", (int) ($grp['date_diff'] ?? 0));
            $sheet->setCellValue("L{$r}", round((float) ($grp['amount'] ?? 0), 2));
            $sheet->setCellValue("M{$r}", round((float) ($grp['vendor_amount'] ?? $grp['amount'] ?? 0), 2));
            $sheet->setCellValue("N{$r}", trim((string) ($grp['audit_note'] ?? $grp['note'] ?? '')));
            $r++;
        }

        $this->appendSumFooter($sheet, $r, 14, [12, 13]);
        $this->styleGrid($sheet, $r, 14, [12, 13]);
        foreach (['A' => 14, 'B' => 28, 'C' => 20, 'D' => 18, 'E' => 14, 'F' => 18, 'G' => 28, 'H' => 14, 'I' => 18, 'J' => 28, 'K' => 12, 'L' => 15, 'M' => 15, 'N' => 34] as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }
    }

    private function styleBanner(Worksheet $sheet, string $range, string $rgb): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['bold' => true, 'size' => 11, 'color' => ['rgb' => 'FFFFFF']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT, 'vertical' => Alignment::VERTICAL_CENTER],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $rgb]],
        ]);
    }

    private function styleHeader(Worksheet $sheet, string $range): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10.5],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '4F46E5']],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);
    }

    private function styleHighlightRow(Worksheet $sheet, string $range, string $fillRgb): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['bold' => true, 'size' => 11],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $fillRgb]],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);
    }

    /**
     * @param  array<int, int>  $sumCols
     */
    private function appendSumFooter(Worksheet $sheet, int $rowIdx, int $colCount, array $sumCols): void
    {
        $lastCol = Coordinate::stringFromColumnIndex($colCount);
        $sheet->setCellValue("A{$rowIdx}", 'الإجمالي');

        foreach ($sumCols as $colNum) {
            $colLetter = Coordinate::stringFromColumnIndex($colNum);
            if ($rowIdx > 2) {
                $prev = $rowIdx - 1;
                $sheet->setCellValue("{$colLetter}{$rowIdx}", "=SUM({$colLetter}2:{$colLetter}{$prev})");
            } else {
                $sheet->setCellValue("{$colLetter}{$rowIdx}", 0);
            }
        }

        $this->styleHighlightRow($sheet, "A{$rowIdx}:{$lastCol}{$rowIdx}", 'F1F5F9');
    }

    /**
     * @param  array<int, int>  $moneyCols
     */
    private function styleGrid(Worksheet $sheet, int $lastRow, int $colCount, array $moneyCols): void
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
