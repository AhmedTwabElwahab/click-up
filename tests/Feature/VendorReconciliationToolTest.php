<?php

namespace Tests\Feature;

use App\Domains\Hierarchy\Actions\CreateTaskListAction;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\Workspace;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class VendorReconciliationToolTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Build a temporary `.xlsx` UploadedFile from raw rows.
     *
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function makeSpreadsheetUpload(array $rows, string $filename): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray($rows, null, 'A1');

        $tmpPath = tempnam(sys_get_temp_dir(), 'vrecon_');
        $xlsxPath = $tmpPath.'.xlsx';
        @unlink($tmpPath);

        $writer = new Xlsx($spreadsheet);
        $writer->save($xlsxPath);

        return new UploadedFile(
            $xlsxPath,
            $filename,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
    }

    /**
     * Build a realistic Onyx ERP Supplier Ledger (Vendor is a Liability: Credit = Invoices +, Debit = Payments/Returns -).
     *
     * @param  array<int, array{date: string, doc_type: string, doc_number: string, description: string, reference?: string, debit?: float|string, credit?: float|string}>  $entries
     */
    private function makeOnyxVendorLedgerUpload(
        float $openingCreditBalance,
        array $entries,
        string $filename = 'onyx-vendor-ledger.xlsx',
    ): UploadedFile {
        $rows = [
            ['شركة بيت التوفير التجارية'],
            ['كشف حساب مورد - شركة الصافي للأغذية'],
            [],
            ['التاريخ', 'نوع المستند', 'رقم المستند', 'البيان', 'رقم المرجع', 'مدين', 'دائن', 'الرصيد'],
            ['', '', '', 'الرصيد الإفتتاحي', '', $openingCreditBalance < 0 ? abs($openingCreditBalance) : 0, $openingCreditBalance >= 0 ? $openingCreditBalance : 0, $openingCreditBalance],
        ];

        $running = $openingCreditBalance;
        $sumDebit = 0.0;
        $sumCredit = 0.0;

        foreach ($entries as $entry) {
            $debit = (float) ($entry['debit'] ?? 0);
            $credit = (float) ($entry['credit'] ?? 0);
            $sumDebit += $debit;
            $sumCredit += $credit;
            $running = round($running + $credit - $debit, 2);

            $rows[] = [
                $entry['date'],
                $entry['doc_type'],
                $entry['doc_number'],
                $entry['description'],
                $entry['reference'] ?? '',
                $debit > 0 ? $debit : '',
                $credit > 0 ? $credit : '',
                $running,
            ];
        }

        $rows[] = ['', '', 'إجمالي العمليات', '', '', round($sumDebit, 2), round($sumCredit, 2), ''];
        $rows[] = ['', '', 'إجمالي الرصيد لكم', '', '', $running < 0 ? abs($running) : '', $running >= 0 ? $running : '', $running];

        return $this->makeSpreadsheetUpload($rows, $filename);
    }

    /**
     * Build a realistic External Vendor Statement in English AR format (Debit = Invoices +, Credit = Payments/CN -).
     *
     * @param  array<int, array{date: string, ref: string, particulars: string, dr?: float|string, cr?: float|string}>  $entries
     */
    private function makeEnglishVendorStatementUpload(
        float $openingDebitBalance,
        array $entries,
        string $filename = 'vendor-statement-en.xlsx',
    ): UploadedFile {
        $rows = [
            ['AL-SAFI TRADING CO.'],
            ['Customer Statement of Account — Bait Al-Tawfeer'],
            ['Statement Date: 2026-10-31', '', '', '', '', ''],
            [],
            ['Date', 'Inv / Ref', 'Particulars', 'Dr', 'Cr', 'Balance'],
            ['2026-10-01', '', 'Opening Balance B/F', $openingDebitBalance >= 0 ? $openingDebitBalance : '', $openingDebitBalance < 0 ? abs($openingDebitBalance) : '', $openingDebitBalance],
        ];

        $running = $openingDebitBalance;
        foreach ($entries as $entry) {
            $dr = (float) ($entry['dr'] ?? 0);
            $cr = (float) ($entry['cr'] ?? 0);
            $running = round($running + $dr - $cr, 2);

            $rows[] = [
                $entry['date'],
                $entry['ref'],
                $entry['particulars'],
                $dr > 0 ? $dr : '',
                $cr > 0 ? $cr : '',
                $running,
            ];
        }

        $rows[] = ['', '', 'Closing Balance', '', '', $running];

        return $this->makeSpreadsheetUpload($rows, $filename);
    }

    public function test_vendor_reconciliation_page_is_globally_accessible_and_registered_in_sidebar_and_tools_hub(): void
    {
        $standaloneUser = User::factory()->create(['name' => 'AP Auditor']);

        // Accessible globally without workspace isolation
        $this->actingAs($standaloneUser)
            ->get('/tools/vendor-reconciliation')
            ->assertOk()
            ->assertSee('مطابقة كشوف الموردين')
            ->assertSee('data-convert-to-task-modal', false);

        // Listed in Tools Hub
        $this->actingAs($standaloneUser)
            ->get('/tools')
            ->assertOk()
            ->assertSee('/tools/vendor-reconciliation', false)
            ->assertSee('مطابقة كشوف الموردين');

        // Listed in main Workspace responsive Sidebar Drawer
        $wsUser = User::factory()->create();
        $ws = Workspace::create(['name' => 'WS Vendor', 'slug' => 'ws-vendor', 'owner_id' => $wsUser->id]);
        $ws->users()->attach($wsUser->id, ['role' => 'admin']);
        session(['current_workspace_id' => $ws->id]);
        $space = Space::create(['workspace_id' => $ws->id, 'name' => 'Finance', 'color' => '#4F46E5', 'icon' => 'layers', 'order' => 0]);
        app(CreateTaskListAction::class)->execute($space, 'Payables');
        session()->forget('current_workspace_id');

        $this->actingAs($wsUser)
            ->get('/')
            ->assertOk()
            ->assertSee('/tools/vendor-reconciliation', false)
            ->assertSee('مطابقة كشوف الموردين');
    }

    public function test_inspect_endpoint_auto_detects_columns_single_signed_amount_and_inverted_polarity(): void
    {
        $user = User::factory()->create();

        // 1. Standard English Debit/Credit layout
        $enStmt = $this->makeEnglishVendorStatementUpload(10000.00, [
            ['date' => '2026-10-05', 'ref' => 'INV-004512', 'particulars' => 'Sales Invoice 4512', 'dr' => 5000.00],
            ['date' => '2026-10-10', 'ref' => 'REC-100', 'particulars' => 'Bank Payment Received', 'cr' => 3000.00],
        ]);

        $res1 = $this->actingAs($user)
            ->post('/tools/vendor-reconciliation/inspect', [
                'file' => $enStmt,
                'side' => 'vendor',
            ], ['Accept' => 'application/json'])
            ->assertOk()
            ->json();

        $this->assertEquals(5, $res1['header_row_number']);
        $this->assertEquals('split', $res1['amount_mode']);
        $this->assertEquals(0, $res1['mapping']['date']);
        $this->assertEquals(1, $res1['mapping']['reference']);
        $this->assertEquals(3, $res1['mapping']['debit']);
        $this->assertEquals(4, $res1['mapping']['credit']);
        $this->assertEquals('standard_asset', $res1['detected_polarity']);
        $this->assertFalse($res1['polarity_auto_inverted']);

        // 2. Single signed Amount column CSV layout
        $csvContent = "Company: Al-Jomaih\nDate,Doc No,Description,Amount,Balance\n2026-10-01,,Opening Balance,0,2000.00\n2026-10-04,INV-881,Tax Invoice 881,1500.00,3500.00\n2026-10-08,PAY-20,Payment Received,-1000.00,2500.00\n";
        $csvFile = UploadedFile::fake()->createWithContent('vendor-single-amount.csv', $csvContent);

        $res2 = $this->actingAs($user)
            ->post('/tools/vendor-reconciliation/inspect', [
                'file' => $csvFile,
                'side' => 'vendor',
            ], ['Accept' => 'application/json'])
            ->assertOk()
            ->json();

        $this->assertEquals('single', $res2['amount_mode']);
        $this->assertEquals(3, $res2['mapping']['amount']);
        $this->assertEquals('standard_asset', $res2['detected_polarity']);

        // 3. Inverted Arabic Vendor statement (Vendor put Invoices in دائن and Payments in مدين!)
        $invertedRows = [
            ['كشف حساب المورد - تنسيق معكوس'],
            ['التاريخ', 'رقم الفاتورة', 'البيان', 'مدين', 'دائن'],
            ['2026-10-02', 'INV-101', 'فاتورة مبيعات رقم 101', '', 4000.00],
            ['2026-10-03', 'INV-102', 'فاتورة مبيعات رقم 102', '', 2500.00],
            ['2026-10-05', 'RV-50', 'سند قبض سداد تحويل بنكي', 3000.00, ''],
        ];
        $invFile = $this->makeSpreadsheetUpload($invertedRows, 'vendor-inverted.xlsx');

        $res3 = $this->actingAs($user)
            ->post('/tools/vendor-reconciliation/inspect', [
                'file' => $invFile,
                'side' => 'vendor',
            ], ['Accept' => 'application/json'])
            ->assertOk()
            ->json();

        $this->assertEquals('inverted_liability', $res3['detected_polarity']);
        $this->assertTrue($res3['polarity_auto_inverted']);
    }

    public function test_full_four_pass_vendor_reconciliation_proof_and_both_excel_exports(): void
    {
        $user = User::factory()->create(['name' => 'Senior AP Accountant']);

        $opening = 50000.00;

        // Our System Ledger (Onyx ERP — Vendor Liability: Credit = Invoice +, Debit = Payment/Return -)
        $systemFile = $this->makeOnyxVendorLedgerUpload($opening, [
            // Pass 1: Normalized Invoice Ref match (`فاتورة مبيعات رقم INV-004512` -> `4512`) despite 5-day receipt date lag
            ['date' => '2026-10-07', 'doc_type' => 'فاتورة مشتريات', 'doc_number' => 'PI-301', 'description' => 'فاتورة مبيعات رقم INV-004512', 'reference' => 'INV-004512', 'credit' => 12500.00],

            // Pass 2: Exact Amount + Date Proximity ±7 days (no invoice ref, 4 days lag)
            ['date' => '2026-10-08', 'doc_type' => 'سند صرف بنكي', 'doc_number' => 'PV-401', 'description' => 'حوالة بنكية دفعة على الحساب', 'reference' => '', 'debit' => 8400.00],

            // Pass 3: Batch / Split Settlement Match (1 lump-sum 25,000.00 payment in Onyx === 3 vendor receipt allocations 10,000 + 8,000 + 7,000 within ±7 days)
            ['date' => '2026-10-15', 'doc_type' => 'سند صرف بنكي', 'doc_number' => 'PV-402', 'description' => 'سداد مجمع حوالة الراجحي', 'reference' => 'TRF-99', 'debit' => 25000.00],

            // Pass 4 Bucket 4: Price / VAT Discrepancy (same ref `9001`, Onyx recorded 1,000.00 excluding VAT vs Vendor 1,150.00 -> Variance +150.00)
            ['date' => '2026-10-18', 'doc_type' => 'فاتورة مشتريات', 'doc_number' => 'PI-302', 'description' => 'شراء بضاعة فاتورة 9001', 'reference' => 'PO-009001', 'credit' => 1000.00],

            // Pass 4 Bucket 2: Payment in Transit (Onyx paid 6,200.00 on Oct 30, Vendor hasn't posted yet)
            ['date' => '2026-10-30', 'doc_type' => 'سند صرف بنكي', 'doc_number' => 'PV-499', 'description' => 'حوالة بنكية نهاية الشهر', 'reference' => 'TRF-888', 'debit' => 6200.00],

            // Pass 4 Bucket 3 (System side): Purchase Return recorded in Onyx (750.00 Debit), Vendor hasn't issued credit note yet
            ['date' => '2026-10-28', 'doc_type' => 'مرتجع مشتريات', 'doc_number' => 'PR-105', 'description' => 'مرتجع بضاعة تالفة', 'reference' => 'RET-55', 'debit' => 750.00],
        ]);

        // External Vendor Statement (AR perspective: Dr = Invoices +, Cr = Payments / Credit Notes -)
        $vendorFile = $this->makeEnglishVendorStatementUpload($opening, [
            // Pass 1 match (issue date Oct 2 vs Onyx Oct 7, ref `4512`)
            ['date' => '2026-10-02', 'ref' => '4512', 'particulars' => 'Sales Invoice #004512', 'dr' => 12500.00],

            // Pass 2 match (+4 days lag: Oct 12, exact 8,400.00)
            ['date' => '2026-10-12', 'ref' => 'RV-9910', 'particulars' => 'Wire Transfer Received', 'cr' => 8400.00],

            // Pass 3 Split/Batch settlement allocations (10,000 + 8,000 + 7,000 = 25,000.00 on Oct 16-18)
            ['date' => '2026-10-16', 'ref' => 'AL-01', 'particulars' => 'Payment Allocation Inv A', 'cr' => 10000.00],
            ['date' => '2026-10-17', 'ref' => 'AL-02', 'particulars' => 'Payment Allocation Inv B', 'cr' => 8000.00],
            ['date' => '2026-10-18', 'ref' => 'AL-03', 'particulars' => 'Payment Allocation Inv C', 'cr' => 7000.00],

            // Pass 4 Bucket 4: Price / VAT Discrepancy on ref `9001` (Vendor billed 1,150.00 vs Onyx 1,000.00)
            ['date' => '2026-10-18', 'ref' => 'INV-9001', 'particulars' => 'Tax Invoice 9001 incl VAT', 'dr' => 1150.00],

            // Pass 4 Bucket 1: Unrecorded Vendor Invoice (missing in Onyx -> +4,300.00 to System)
            ['date' => '2026-10-25', 'ref' => 'INV-7700', 'particulars' => 'Urgent Delivery Invoice 7700', 'dr' => 4300.00],

            // Pass 4 Bucket 3 (Vendor side): Missing Credit Note / Rebate granted by Vendor (900.00 Cr, missing in Onyx -> -900.00 to System)
            ['date' => '2026-10-27', 'ref' => 'CN-2026-12', 'particulars' => 'Quarterly Volume Rebate Credit Note', 'cr' => 900.00],
        ]);

        // 1. Analyze via POST /tools/vendor-reconciliation/analyze
        $res = $this->actingAs($user)
            ->post('/tools/vendor-reconciliation/analyze', [
                'system_file' => $systemFile,
                'vendor_file' => $vendorFile,
                'vendor_name' => 'شركة الصافي للأغذية',
            ], ['Accept' => 'application/json'])
            ->assertOk();

        $payload = $res->json();

        // Opening Balance Check
        $this->assertEquals(50000.00, $payload['proof']['system_opening_balance']);
        $this->assertEquals(50000.00, $payload['proof']['vendor_opening_balance']);
        $this->assertEquals(0.00, $payload['proof']['opening_balance_diff']);
        $this->assertFalse($payload['proof']['has_opening_mismatch']);

        // Matching Passes Verification
        $this->assertEquals(1, $payload['stats']['pass1_ref_exact_count']);
        $this->assertEquals(1, $payload['stats']['pass2_date_proximity_count']);
        $this->assertEquals(1, $payload['stats']['pass3_batch_count']);
        $this->assertEquals(3, count($payload['matched']));

        // Verify Pass 3 Batch group (1 system payment 25,000 === 3 vendor allocations)
        $batch = collect($payload['matched'])->firstWhere('match_type', 'batch_match');
        $this->assertNotNull($batch);
        $this->assertCount(1, $batch['system_rows']);
        $this->assertCount(3, $batch['vendor_rows']);
        $this->assertEquals(25000.00, $batch['amount']);

        // Verify Pass 4 Reconciling Categories
        $this->assertCount(1, $payload['unmatched']['unrecorded_vendor_invoices']);
        $this->assertEquals(4300.00, $payload['proof']['unrecorded_vendor_invoices_total']);

        $this->assertCount(1, $payload['unmatched']['payments_in_transit']);
        $this->assertEquals(6200.00, $payload['proof']['payments_in_transit_total']);

        $this->assertCount(1, $payload['unmatched']['system_returns_not_credited']);
        $this->assertEquals(750.00, $payload['proof']['system_returns_not_credited_total']);

        $this->assertCount(1, $payload['unmatched']['vendor_credit_notes_missing']);
        $this->assertEquals(900.00, $payload['proof']['vendor_credit_notes_missing_total']);

        $this->assertCount(1, $payload['unmatched']['price_discrepancies']);
        $disc = $payload['unmatched']['price_discrepancies'][0];
        $this->assertEquals('9001', $disc['invoice_ref']);
        $this->assertEquals(1000.00, $disc['system_amount']);
        $this->assertEquals(1150.00, $disc['vendor_amount']);
        $this->assertEquals(150.00, $disc['variance']);
        $this->assertEquals(150.00, $payload['proof']['price_discrepancies_net_total']);

        // Two-Sided Mathematical Identity Proof:
        // System Ending = 50000 + (12500 + 1000) - (8400 + 25000 + 6200 + 750) = 23150.00
        // Vendor Ending = 50000 + (12500 + 1150 + 4300) - (8400 + 25000 + 900) = 33650.00
        // Adjusted System = 23150 + 4300 (unrecorded inv) - 900 (vendor CN) + 150 (price var) = 26700.00
        // Adjusted Vendor = 33650 - 6200 (payments in transit) - 750 (system returns) = 26700.00
        // Unexplained Variance = 26700.00 - 26700.00 = 0.00 SAR!
        $this->assertEquals(23150.00, $payload['proof']['system_ending_balance']);
        $this->assertEquals(33650.00, $payload['proof']['vendor_ending_balance']);
        $this->assertEquals(26700.00, $payload['proof']['adjusted_system_balance']);
        $this->assertEquals(26700.00, $payload['proof']['adjusted_vendor_balance']);
        $this->assertEquals(0.00, $payload['proof']['net_variance']);
        $this->assertTrue($payload['proof']['is_reconciled']);

        // 2. Export 1: Multi-sheet Vendor Reconciliation Statement (.xlsx)
        $stmtRes = $this->actingAs($user)
            ->postJson('/tools/vendor-reconciliation/export-statement', [
                'reconciliation' => $payload,
            ])
            ->assertOk();

        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $stmtRes->headers->get('content-type')
        );

        $tmpStmt = tempnam(sys_get_temp_dir(), 'vstmt_').'.xlsx';
        file_put_contents($tmpStmt, $stmtRes->streamedContent());
        $stmtBook = IOFactory::load($tmpStmt);
        @unlink($tmpStmt);

        $sheetNames = $stmtBook->getSheetNames();
        $this->assertContains('مذكرة مطابقة المورد', $sheetNames);
        $this->assertContains('فواتير غير مسجلة لدينا', $sheetNames);
        $this->assertContains('سدادات لم يقيدها المورد', $sheetNames);
        $this->assertContains('فروقات أسعار الفواتير', $sheetNames);
        $this->assertContains('مرتجعات وإشعارات دائنة', $sheetNames);
        $this->assertContains('العمليات المطابقة', $sheetNames);

        $summarySheet = $stmtBook->getSheetByName('مذكرة مطابقة المورد');
        $this->assertEquals(26700.0, (float) $summarySheet->getCell('B15')->getCalculatedValue());
        $this->assertEquals(26700.0, (float) $summarySheet->getCell('B22')->getCalculatedValue());
        $this->assertEquals(0.0, (float) $summarySheet->getCell('B24')->getCalculatedValue());

        // Matched sheet contains header + 3 matched groups + total row = 5 rows
        $matchedSheetRows = $stmtBook->getSheetByName('العمليات المطابقة')->toArray(null, true, false, false);
        $this->assertCount(5, $matchedSheetRows);

        // 3. Export 2: Ready-to-import 22-column Onyx ERP Journal Entries (.xlsx)
        $onyxRes = $this->actingAs($user)
            ->postJson('/tools/vendor-reconciliation/export-onyx', [
                'vendor_name' => 'شركة الصافي للأغذية',
                'vendor_account' => '2111010055',
                'vendor_analytical' => '55',
                'purchases_account' => '4111010001',
                'cost_center' => '106',
                'unrecorded_vendor_invoices' => $payload['unmatched']['unrecorded_vendor_invoices'],
                'vendor_credit_notes_missing' => $payload['unmatched']['vendor_credit_notes_missing'],
                'price_discrepancies' => $payload['unmatched']['price_discrepancies'],
            ])
            ->assertOk();

        $tmpOnyx = tempnam(sys_get_temp_dir(), 'vonyx_').'.xlsx';
        file_put_contents($tmpOnyx, $onyxRes->streamedContent());
        $onyxBook = IOFactory::load($tmpOnyx);
        @unlink($tmpOnyx);

        $onyxRows = $onyxBook->getActiveSheet()->toArray(null, true, false, false);
        $this->assertCount(22, $onyxRows[0]);
        $this->assertEquals('رقم الحساب', $onyxRows[0][0]);
        // 3 adjustment items * 2 lines (Debit + Credit) + 1 header = 7 rows
        $this->assertCount(7, $onyxRows);

        $totalDebit = 0.0;
        $totalCredit = 0.0;
        for ($r = 1; $r < count($onyxRows); $r++) {
            $totalDebit += (float) ($onyxRows[$r][3] ?? 0);
            $totalCredit += (float) ($onyxRows[$r][5] ?? 0);
        }
        // Expected total = 4300 (missing inv) + 900 (missing CN) + 150 (price var) = 5350.00 balanced!
        $this->assertEquals(5350.00, round($totalDebit, 2));
        $this->assertEquals(5350.00, round($totalCredit, 2));
    }

    public function test_handles_single_amount_column_custom_mapping_opening_mismatch_and_validation_errors(): void
    {
        $user = User::factory()->create();

        // System opening = 2000.00, Vendor opening = 2500.00 => prior-period opening diff = -500.00
        $systemFile = $this->makeOnyxVendorLedgerUpload(2000.00, [
            ['date' => '2026-10-05', 'doc_type' => 'فاتورة مشتريات', 'doc_number' => 'PI-10', 'description' => 'فاتورة 881', 'reference' => '881', 'credit' => 1500.00],
            ['date' => '2026-10-08', 'doc_type' => 'سند صرف بنكي', 'doc_number' => 'PV-10', 'description' => 'سداد', 'debit' => 1000.00],
        ]);

        // Vendor file uses unusual custom column titles & single signed Amount column
        $customVendorRows = [
            ['CustomDt', 'VoucherCode', 'MemoText', 'NetSignedVal', 'RunBal'],
            ['2026-10-01', '', 'Opening Balance', 0, 2500.00],
            ['2026-10-05', 'FT-00881', 'Supply Invoice', 1500.00, 4000.00],
            ['2026-10-08', 'RCP-1', 'Receipt', -1000.00, 3000.00],
        ];
        $vendorFile = $this->makeSpreadsheetUpload($customVendorRows, 'custom-vendor.xlsx');

        $res = $this->actingAs($user)
            ->post('/tools/vendor-reconciliation/analyze', [
                'system_file' => $systemFile,
                'vendor_file' => $vendorFile,
                'vendor_mapping' => json_encode([
                    'header_row_index' => 0,
                    'date' => 0,
                    'reference' => 1,
                    'description' => 2,
                    'amount' => 3,
                    'balance' => 4,
                    'amount_mode' => 'single',
                ]),
            ], ['Accept' => 'application/json'])
            ->assertOk()
            ->json();

        $this->assertTrue($res['proof']['has_opening_mismatch']);
        $this->assertEquals(-500.00, $res['proof']['opening_balance_diff']);
        $this->assertEquals(-500.00, $res['proof']['net_variance']);
        $this->assertEquals(2, count($res['matched']));
        $this->assertEquals(0, $res['stats']['unmatched_total_count']);

        // Empty Onyx adjustment export returns 422
        $this->actingAs($user)
            ->postJson('/tools/vendor-reconciliation/export-onyx', [
                'unrecorded_vendor_invoices' => [],
                'vendor_credit_notes_missing' => [],
                'price_discrepancies' => [],
            ])
            ->assertUnprocessable();
    }

    public function test_auto_inverted_vendor_statement_and_one_to_many_partial_payments_reconcile_to_zero(): void
    {
        $user = User::factory()->create();

        // System ledger: 1 invoice (10,000) + 2 partial payments (6,000 + 4,000) within 3 days
        $systemFile = $this->makeOnyxVendorLedgerUpload(0.00, [
            ['date' => '2026-10-02', 'doc_type' => 'فاتورة مشتريات', 'doc_number' => 'PI-1', 'description' => 'فاتورة رقم 550', 'reference' => '550', 'credit' => 10000.00],
            ['date' => '2026-10-05', 'doc_type' => 'سند صرف بنكي', 'doc_number' => 'PV-1', 'description' => 'دفعة جزئية أولى', 'debit' => 6000.00],
            ['date' => '2026-10-07', 'doc_type' => 'سند صرف بنكي', 'doc_number' => 'PV-2', 'description' => 'دفعة جزئية ثانية', 'debit' => 4000.00],
        ]);

        // Vendor sent an INVERTED Arabic ledger (Invoices in دائن, single combined Receipt 10,000 in مدين!)
        $invertedVendorRows = [
            ['التاريخ', 'رقم الفاتورة', 'البيان', 'مدين', 'دائن'],
            ['2026-10-02', 'INV-00550', 'فاتورة مبيعات رقم 550', '', 10000.00],
            ['2026-10-08', 'RV-900', 'سند قبض سداد كامل', 10000.00, ''],
        ];
        $vendorFile = $this->makeSpreadsheetUpload($invertedVendorRows, 'inverted-vendor-partial.xlsx');

        $res = $this->actingAs($user)
            ->post('/tools/vendor-reconciliation/analyze', [
                'system_file' => $systemFile,
                'vendor_file' => $vendorFile,
            ], ['Accept' => 'application/json'])
            ->assertOk()
            ->json();

        $this->assertTrue($res['meta']['polarity_auto_inverted']);
        $this->assertEquals('inverted_liability', $res['meta']['vendor_polarity']);
        $this->assertEquals(1, $res['stats']['pass1_ref_exact_count']);
        $this->assertEquals(1, $res['stats']['pass3_batch_count']);
        $this->assertEquals(0, $res['stats']['unmatched_total_count']);
        $this->assertEquals(0.00, $res['proof']['net_variance']);
        $this->assertTrue($res['proof']['is_reconciled']);
    }
}
