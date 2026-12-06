<?php

namespace Tests\Feature;

use App\Domains\Tools\Models\ToolBranch;
use App\Domains\Tools\Models\ToolDevice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class BankReconciliationToolTest extends TestCase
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

        $tmpPath = tempnam(sys_get_temp_dir(), 'recon_');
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
     * Build a realistic Onyx ERP System Ledger (`سيستم شهر اكتوبر.xlsx`).
     *
     * @param  array<int, array{date: string, doc_type: string, doc_number: string, description: string, reference?: string, debit?: float|string, credit?: float|string}>  $entries
     */
    private function makeOnyxLedgerUpload(
        float $openingBalance,
        array $entries,
        ?float $endingBalanceOverride = null,
        string $filename = 'onyx-october.xlsx',
    ): UploadedFile {
        $rows = [
            ['شركة بيت التوفير التجارية'],
            ['كشف حساب تفصيلي - البنك الأهلي / مصرف الراجحي'],
            ['من تاريخ: 2026-10-01 إلى تاريخ: 2026-10-31'],
            [],
            ['التاريخ', 'نوع المستند', 'رقم المستند', 'البيان', 'رقم المرجع', 'مدين', 'دائن'],
            ['', '', '', 'الرصيد الإفتتاحي', '', $openingBalance, 0],
        ];

        $sumDebit = 0.0;
        $sumCredit = 0.0;

        foreach ($entries as $entry) {
            $debit = (float) ($entry['debit'] ?? 0);
            $credit = (float) ($entry['credit'] ?? 0);
            $sumDebit += $debit;
            $sumCredit += $credit;

            $rows[] = [
                $entry['date'],
                $entry['doc_type'],
                $entry['doc_number'],
                $entry['description'],
                $entry['reference'] ?? '',
                $debit > 0 ? $debit : '',
                $credit > 0 ? $credit : '',
            ];
        }

        $ending = $endingBalanceOverride ?? round($openingBalance + $sumDebit - $sumCredit, 2);

        $rows[] = ['', '', 'إجمالي العمليات', '', '', round($sumDebit, 2), round($sumCredit, 2)];
        $rows[] = ['', '', 'إجمالي الرصيد عليكم', '', '', $ending >= 0 ? $ending : '', $ending < 0 ? abs($ending) : ''];

        return $this->makeSpreadsheetUpload($rows, $filename);
    }

    /**
     * Build a realistic Al Rajhi Monthly Bank Statement (Format B: dual `تفاصيل  العملية` + `d/m/Y`).
     *
     * @param  array<int, array{date: string, type: string, notes: string, debit?: float|string, credit?: float|string}>  $entries
     */
    private function makeAlRajhiMonthlyUpload(
        float $openingBalance,
        array $entries,
        ?float $endingBalanceOverride = null,
        string $filename = 'alrajhi-october.xlsx',
    ): UploadedFile {
        $rows = [
            ['مصرف الراجحي - كشف حساب شهري'],
            ['رقم الحساب', '123000010006080123456', '', 'الرصيد الافتتاحي', $openingBalance],
            [],
            ['تفاصيل  العملية', 'تفاصيل  العملية', 'الرصيد', 'مدين', 'دائن', 'التاريخ الميلادي'],
        ];

        $running = $openingBalance;
        $totalDeposits = 0.0;
        $totalWithdrawals = 0.0;
        $depositCount = 0;

        foreach ($entries as $entry) {
            $debit = abs((float) ($entry['debit'] ?? 0));
            $credit = abs((float) ($entry['credit'] ?? 0));
            $running = round($running + $credit - $debit, 2);

            if ($credit > 0) {
                $totalDeposits += $credit;
                $depositCount++;
            }
            if ($debit > 0) {
                $totalWithdrawals += $debit;
            }

            $rows[] = [
                $entry['type'],
                $entry['notes'],
                $running,
                $debit > 0 ? -$debit : '',
                $credit > 0 ? $credit : '',
                $entry['date'],
            ];
        }

        $ending = $endingBalanceOverride ?? $running;

        $rows[] = [];
        $rows[] = ['عدد عمليات الايداع', $depositCount, 'مجموع مبلغ الايداعات', round($totalDeposits, 2)];
        $rows[] = ['رصيد الاغلاق', $ending, 'مجموع مبلغ السحوبات', round($totalWithdrawals, 2)];

        return $this->makeSpreadsheetUpload($rows, $filename);
    }

    /**
     * Build a realistic Al Rajhi Daily Bank Statement (Format A: `ملاحظات` + `التفاصيل` + `Y-m-d`).
     *
     * @param  array<int, array{date: string, details: string, notes: string, debit?: float|string, credit?: float|string}>  $entries
     */
    private function makeAlRajhiDailyUpload(
        float $openingBalance,
        array $entries,
        string $filename = 'alrajhi-daily.xlsx',
    ): UploadedFile {
        $rows = [
            ['كشف حساب يومي - مصرف الراجحي'],
            ['الرصيد الافتتاحي', $openingBalance],
            [],
            ['ملاحظات', 'التفاصيل', 'التاريخ الميلادي', 'مدين', 'دائن'],
        ];

        $running = $openingBalance;
        foreach ($entries as $entry) {
            $debit = abs((float) ($entry['debit'] ?? 0));
            $credit = abs((float) ($entry['credit'] ?? 0));
            $running = round($running + $credit - $debit, 2);

            $rows[] = [
                $entry['notes'],
                $entry['details'],
                $entry['date'],
                $debit > 0 ? -$debit : '',
                $credit > 0 ? $credit : '',
            ];
        }

        $rows[] = ['رصيد الاغلاق', $running];

        return $this->makeSpreadsheetUpload($rows, $filename);
    }

    public function test_bank_reconciliation_page_is_globally_accessible_without_workspace_isolation_and_listed_in_tools(): void
    {
        $userWithoutWorkspace = User::factory()->create(['name' => 'CPA Auditor']);

        $this->actingAs($userWithoutWorkspace)
            ->get('/tools/bank-reconciliation')
            ->assertOk()
            ->assertSee('مذكرة التسوية البنكية')
            ->assertSee('data-convert-to-task-modal', false);

        // Listed in Tools Hub navigation
        $this->actingAs($userWithoutWorkspace)
            ->get('/tools')
            ->assertOk()
            ->assertSee('/tools/bank-reconciliation', false)
            ->assertSee('التسوية البنكية');
    }

    public function test_full_four_pass_cpa_matching_reconciliation_proof_and_both_excel_exports(): void
    {
        $user = User::factory()->create(['name' => 'Principal Accountant']);

        // Seed branches & 8-digit POS devices for cost center attribution
        $branch1 = ToolBranch::create([
            'name' => 'توفير 8',
            'acc_number' => '1111010010',
            'cost_center' => '108',
        ]);
        $branch2 = ToolBranch::create([
            'name' => 'توفير 10',
            'acc_number' => '1111010012',
            'cost_center' => '110',
        ]);
        ToolDevice::create(['branch_id' => $branch1->id, 'device_number' => '15722738']);
        ToolDevice::create(['branch_id' => $branch2->id, 'device_number' => '81096203']);

        $opening = 22973.07;

        // System Ledger (Onyx ERP) entries covering all 4 matching passes + unmatched buckets:
        $systemFile = $this->makeOnyxLedgerUpload($opening, [
            // Pass 1: Exact 1-to-1 same-day duplicate amounts (two 500.00 inflows on 2026-10-01)
            ['date' => '2026-10-01', 'doc_type' => 'قيد يومية', 'doc_number' => 'JV-101', 'description' => 'مبيعات شبكة فرع 8', 'reference' => 'R1', 'debit' => 500.00],
            ['date' => '2026-10-01', 'doc_type' => 'قيد يومية', 'doc_number' => 'JV-102', 'description' => 'مبيعات شبكة فرع 10', 'reference' => 'R2', 'debit' => 500.00],

            // Pass 1: Exact 1-to-1 outflow on 2026-10-02
            ['date' => '2026-10-02', 'doc_type' => 'سند صرف بنكي', 'doc_number' => 'PV-201', 'description' => 'سداد مورد أ', 'reference' => 'S1', 'credit' => 1200.00],

            // Pass 2: Date-tolerance ±3 days (System 2026-10-03, Bank settles 2026-10-05 => +2 days)
            ['date' => '2026-10-03', 'doc_type' => 'قيد يومية', 'doc_number' => 'JV-103', 'description' => 'شبكة نهاية الأسبوع', 'reference' => 'R3', 'debit' => 2450.50],

            // Pass 3: Many-to-One Batch Match (Onyx recorded 1 lump-sum commission 45.00 on 2026-10-06; Bank has 3 rows 15.00 + 20.00 + 10.00 on 06/10 & 07/10)
            ['date' => '2026-10-06', 'doc_type' => 'قيد يومية', 'doc_number' => 'JV-104', 'description' => 'إثبات عمولات شبكة مجمعة', 'reference' => 'C1', 'credit' => 45.00],

            // Pass 4 Bucket 1 (Deposits in Transit): Unmatched System Debit (inflow)
            ['date' => '2026-10-31', 'doc_type' => 'قيد يومية', 'doc_number' => 'JV-199', 'description' => 'إيداع مبيعات شبكة آخر الشهر بالطريق', 'reference' => 'DIT1', 'debit' => 3100.00],

            // Pass 4 Bucket 2 (Outstanding Payments): Unmatched System Credit (outflow)
            ['date' => '2026-10-30', 'doc_type' => 'سند صرف بنكي', 'doc_number' => 'PV-299', 'description' => 'حوالة مورد لم تصرف بعد', 'reference' => 'OP1', 'credit' => 850.00],
        ]);

        // Bank Statement (Al Rajhi Monthly Format B) entries:
        $bankFile = $this->makeAlRajhiMonthlyUpload($opening, [
            // Pass 1 matches (01/10/2026)
            ['date' => '01/10/2026', 'type' => 'نقاط بيع - دائنة التاجر', 'notes' => 'Term 1572273801787090', 'credit' => 500.00],
            ['date' => '01/10/2026', 'type' => 'نقاط بيع - دائنة التاجر', 'notes' => 'Term 8109620300112233', 'credit' => 500.00],

            // Pass 1 outflow match (02/10/2026)
            ['date' => '02/10/2026', 'type' => 'تحويل', 'notes' => 'سداد مورد أ', 'debit' => 1200.00],

            // Pass 2 match (+2 days lag: 05/10/2026)
            ['date' => '05/10/2026', 'type' => 'عمليات التجار', 'notes' => 'Term 1572273801787090', 'credit' => 2450.50],

            // Pass 3 Many-to-One Batch Match (15.00 + 20.00 on 06/10 + 10.00 on 07/10 = 45.00)
            ['date' => '06/10/2026', 'type' => 'نقاط بيع - مدين التاجر', 'notes' => 'Term 1572273801787090', 'debit' => 15.00],
            ['date' => '06/10/2026', 'type' => 'نقاط بيع - مدين التاجر', 'notes' => 'Term 8109620300112233', 'debit' => 20.00],
            ['date' => '07/10/2026', 'type' => 'رسوم حوالة سريع', 'notes' => 'SARIE Fee Batch', 'debit' => 10.00],

            // Pass 4 Bucket 3 (Unrecorded Bank Fees & POS Commissions -> Onyx Export!)
            ['date' => '10/10/2026', 'type' => 'نقاط بيع - مدين التاجر', 'notes' => 'Term 1572273801787090', 'debit' => 6.69],
            ['date' => '10/10/2026', 'type' => 'رسوم حوالة فورية صادرة', 'notes' => 'Instant transfer fee', 'debit' => 5.75],
            ['date' => '12/10/2026', 'type' => 'نقاط بيع - مدين التاجر', 'notes' => 'Term 8109620300112233', 'debit' => 14.31],
            ['date' => '12/10/2026', 'type' => 'رسوم نقاط البيع الشهري', 'notes' => 'Monthly POS Rental', 'debit' => 115.00],

            // Pass 4 Bucket 4 (Unrecorded Bank Debits / Transfers)
            ['date' => '15/10/2026', 'type' => 'مدفوعات سداد', 'notes' => 'فاتورة كهرباء لم تسجل', 'debit' => 420.00],

            // Pass 4 Bucket 5 (Unrecorded Bank Credits)
            ['date' => '18/10/2026', 'type' => 'Merchant Payment MasterCard', 'notes' => '1572273899887766 MC Settle', 'credit' => 980.25],
        ]);

        // 1. Analyze via POST /tools/bank-reconciliation/analyze
        $res = $this->actingAs($user)
            ->post('/tools/bank-reconciliation/analyze', [
                'system_file' => $systemFile,
                'bank_file' => $bankFile,
            ], ['Accept' => 'application/json'])
            ->assertOk();

        $payload = $res->json();

        // Opening Balance Verification
        $this->assertEquals(22973.07, $payload['proof']['system_opening_balance']);
        $this->assertEquals(22973.07, $payload['proof']['bank_opening_balance']);
        $this->assertEquals(0.00, $payload['proof']['opening_balance_diff']);
        $this->assertFalse($payload['proof']['has_opening_mismatch']);

        // Matching Pass counts
        $this->assertEquals(3, $payload['stats']['pass1_exact_count']);
        $this->assertEquals(1, $payload['stats']['pass2_tolerance_count']);
        $this->assertEquals(1, $payload['stats']['pass3_batch_count']);
        $this->assertEquals(5, count($payload['matched']));

        // Verify Pass 3 Batch Group contains 1 system row and 3 bank rows summing to 45.00
        $batchGroup = collect($payload['matched'])->firstWhere('match_type', 'batch_match');
        $this->assertNotNull($batchGroup);
        $this->assertCount(1, $batchGroup['system_rows']);
        $this->assertCount(3, $batchGroup['bank_rows']);
        $this->assertEquals(45.00, $batchGroup['amount']);

        // Verify all 5 Unmatched CPA Buckets
        $this->assertCount(1, $payload['unmatched']['deposits_in_transit']);
        $this->assertEquals(3100.00, $payload['proof']['deposits_in_transit_total']);

        $this->assertCount(1, $payload['unmatched']['outstanding_payments']);
        $this->assertEquals(850.00, $payload['proof']['outstanding_payments_total']);

        $this->assertCount(4, $payload['unmatched']['unrecorded_bank_fees']);
        $this->assertEquals(141.75, $payload['proof']['unrecorded_bank_fees_total']);

        $this->assertCount(1, $payload['unmatched']['unrecorded_bank_debits']);
        $this->assertEquals(420.00, $payload['proof']['unrecorded_bank_debits_total']);

        $this->assertCount(1, $payload['unmatched']['unrecorded_bank_credits']);
        $this->assertEquals(980.25, $payload['proof']['unrecorded_bank_credits_total']);
        $this->assertEquals('15722738', $payload['unmatched']['unrecorded_bank_credits'][0]['device_number']);

        // Formal Two-Sided Reconciliation Proof: Side A === Side B, Net Variance === 0.00 SAR!
        // System Ending = 22973.07 + (500 + 500 + 2450.50 + 3100) - (1200 + 45 + 850) = 27428.57
        // Bank Ending   = 22973.07 + (500 + 500 + 2450.50 + 980.25) - (1200 + 45 + 141.75 + 420) = 25597.07
        // Adjusted Bank = 25597.07 + 3100.00 - 850.00 = 27847.07
        // Adjusted Book = 27428.57 + 980.25 - (141.75 + 420.00) = 27847.07
        $this->assertEquals(27428.57, $payload['proof']['system_ending_balance']);
        $this->assertEquals(25597.07, $payload['proof']['bank_ending_balance']);
        $this->assertEquals(27847.07, $payload['proof']['adjusted_bank_balance']);
        $this->assertEquals(27847.07, $payload['proof']['adjusted_book_balance']);
        $this->assertEquals(0.00, $payload['proof']['net_variance']);
        $this->assertTrue($payload['proof']['is_reconciled']);

        // Verify Cost Center mapping on unrecorded bank fees
        $fees = collect($payload['unmatched']['unrecorded_bank_fees']);
        $this->assertEquals('108', $fees->firstWhere('amount', 6.69)['cost_center']);
        $this->assertEquals('106', $fees->firstWhere('amount', 5.75)['cost_center']);
        $this->assertEquals('110', $fees->firstWhere('amount', 14.31)['cost_center']);
        $this->assertEquals('106', $fees->firstWhere('amount', 115.00)['cost_center']);

        // 2. Export 1: Multi-sheet Bank Reconciliation Statement (.xlsx)
        $stmtRes = $this->actingAs($user)
            ->postJson('/tools/bank-reconciliation/export-statement', [
                'reconciliation' => $payload,
            ])
            ->assertOk();

        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $stmtRes->headers->get('content-type')
        );

        $tmpStmt = tempnam(sys_get_temp_dir(), 'stmt_out_').'.xlsx';
        file_put_contents($tmpStmt, $stmtRes->streamedContent());
        $stmtBook = IOFactory::load($tmpStmt);
        @unlink($tmpStmt);

        $sheetNames = $stmtBook->getSheetNames();
        $this->assertContains('مذكرة التسوية البنكية', $sheetNames);
        $this->assertContains('إيداعات بالطريق', $sheetNames);
        $this->assertContains('مدفوعات لم تصرف', $sheetNames);
        $this->assertContains('عمولات ورسوم غير مسجلة', $sheetNames);
        $this->assertContains('تحويلات ومصروفات غير مسجلة', $sheetNames);
        $this->assertContains('إيداعات بنكية غير مسجلة', $sheetNames);
        $this->assertContains('الحركات المطابقة', $sheetNames);

        // Ensure Matched Audit Log sheet populated all 5 matched groups (+ header + total row = 7 rows)
        $matchedAuditRows = $stmtBook->getSheetByName('الحركات المطابقة')->toArray(null, true, false, false);
        $this->assertCount(7, $matchedAuditRows);

        // 3. Export 2: Ready-to-import 22-column Onyx ERP Journal Entry for Unrecorded Bank Fees (.xlsx)
        $onyxRes = $this->actingAs($user)
            ->postJson('/tools/bank-reconciliation/export-onyx', [
                'items' => $payload['unmatched']['unrecorded_bank_fees'],
            ])
            ->assertOk();

        $tmpOnyx = tempnam(sys_get_temp_dir(), 'onyx_out_').'.xlsx';
        file_put_contents($tmpOnyx, $onyxRes->streamedContent());
        $onyxBook = IOFactory::load($tmpOnyx);
        @unlink($tmpOnyx);

        $onyxRows = $onyxBook->getActiveSheet()->toArray(null, true, false, false);
        // Header row has 22 columns
        $this->assertCount(22, $onyxRows[0]);
        $this->assertEquals('رقم الحساب', $onyxRows[0][0]);

        // 2 dates (2026-10-10 & 2026-10-12): each date has 1 debit line + 2 credit lines => 6 journal rows + 1 header = 7
        $this->assertCount(7, $onyxRows);

        $totalDebit = 0.0;
        $totalCredit = 0.0;
        $creditCostCenters = [];
        for ($r = 1; $r < count($onyxRows); $r++) {
            $debit = (float) ($onyxRows[$r][3] ?? 0);
            $credit = (float) ($onyxRows[$r][5] ?? 0);
            $totalDebit += $debit;
            $totalCredit += $credit;
            if ($debit > 0) {
                $this->assertEquals('3219010001', (string) $onyxRows[$r][0]);
                $this->assertEquals('106', (string) $onyxRows[$r][8]);
            }
            if ($credit > 0) {
                $this->assertEquals('1112010002', (string) $onyxRows[$r][0]);
                $this->assertEquals('2', (string) $onyxRows[$r][1]);
                $creditCostCenters[] = (string) $onyxRows[$r][8];
            }
        }

        $this->assertEquals(141.75, round($totalDebit, 2));
        $this->assertEquals(141.75, round($totalCredit, 2));
        $this->assertEquals(['108', '106', '110', '106'], $creditCostCenters);
    }

    public function test_detects_opening_balance_mismatch_and_supports_alrajhi_daily_format_a(): void
    {
        $user = User::factory()->create(['name' => 'Daily Auditor']);

        // System opening = 10000.00, Bank opening = 10250.00 => prior-period opening diff = +250.00
        $systemFile = $this->makeOnyxLedgerUpload(10000.00, [
            ['date' => '2026-10-15', 'doc_type' => 'قيد يومية', 'doc_number' => 'JV-500', 'description' => 'إيداع شبكة يومي', 'debit' => 750.00],
        ]);

        $bankFile = $this->makeAlRajhiDailyUpload(10250.00, [
            ['date' => '2026-10-15', 'details' => 'نقاط بيع - دائنة التاجر', 'notes' => 'Term 1572273801787090', 'credit' => 750.00],
            ['date' => '2026-10-15', 'details' => 'رسوم رواتب الشركات مداد', 'notes' => 'Mudad Payroll Fee', 'debit' => 25.00],
        ]);

        $res = $this->actingAs($user)
            ->post('/tools/bank-reconciliation/analyze', [
                'system_file' => $systemFile,
                'bank_file' => $bankFile,
            ], ['Accept' => 'application/json'])
            ->assertOk();

        $proof = $res->json('proof');
        $this->assertTrue($proof['has_opening_mismatch']);
        $this->assertEquals(250.00, $proof['opening_balance_diff']);
        $this->assertEquals(250.00, $proof['net_variance']);
        $this->assertFalse($proof['is_reconciled']);

        // Format A detected & Mudad fee classified into unrecorded_bank_fees with CC 106
        $this->assertEquals('format_a', $res->json('meta.bank_format'));
        $this->assertCount(1, $res->json('unmatched.unrecorded_bank_fees'));
        $this->assertEquals('106', $res->json('unmatched.unrecorded_bank_fees.0.cost_center'));
    }

    public function test_returns_validation_error_for_unrecognized_ledger_or_empty_onyx_fees_export(): void
    {
        $user = User::factory()->create();

        $invalidFile = $this->makeSpreadsheetUpload([
            ['ColA', 'ColB'],
            ['foo', 'bar'],
        ], 'invalid.xlsx');

        $validBank = $this->makeAlRajhiDailyUpload(1000.00, [
            ['date' => '2026-10-15', 'details' => 'تحويل', 'notes' => 'Test', 'credit' => 100.00],
        ]);

        $this->actingAs($user)
            ->post('/tools/bank-reconciliation/analyze', [
                'system_file' => $invalidFile,
                'bank_file' => $validBank,
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable();

        $this->actingAs($user)
            ->postJson('/tools/bank-reconciliation/export-onyx', [
                'items' => [],
            ])
            ->assertUnprocessable();
    }

    public function test_manual_pairing_updates_exported_reconciliation_statement_and_supports_below_cell_metadata_balances(): void
    {
        $user = User::factory()->create();

        // Al Rajhi layout where opening & closing balance labels sit directly above their numeric values
        $bankRows = [
            ['الرصيد الافتتاحي', 'رصيد الإغلاق'],
            ['5,000.00 SAR', '5,600.00 SAR'],
            [],
            ['تفاصيل  العملية', 'تفاصيل  العملية', 'الرصيد', 'مدين', 'دائن', 'التاريخ الميلادي'],
            ['نقاط بيع - دائنة التاجر', 'Term 1572273801787090', 5600.00, '', 600.00, '12/10/2026'],
        ];
        $bankFile = $this->makeSpreadsheetUpload($bankRows, 'alrajhi-header-grid.xlsx');

        // System ledger recorded 600.00 10 days earlier (outside ±3d Pass 2 tolerance -> remains unmatched for Manual Pairing)
        $systemFile = $this->makeOnyxLedgerUpload(5000.00, [
            ['date' => '2026-10-01', 'doc_type' => 'قيد يومية', 'doc_number' => 'JV-900', 'description' => 'إيداع مؤجل للربط اليدوي', 'debit' => 600.00],
        ]);

        $analyze = $this->actingAs($user)
            ->post('/tools/bank-reconciliation/analyze', [
                'system_file' => $systemFile,
                'bank_file' => $bankFile,
            ], ['Accept' => 'application/json'])
            ->assertOk()
            ->json();

        $this->assertEquals(5000.00, $analyze['proof']['bank_opening_balance']);
        $this->assertEquals(5600.00, $analyze['proof']['bank_ending_balance']);
        $this->assertCount(1, $analyze['unmatched']['deposits_in_transit']);
        $this->assertCount(1, $analyze['unmatched']['unrecorded_bank_credits']);
        $this->assertEquals(0.00, $analyze['proof']['net_variance']);

        // Simulate Interactive Manual Pairing in UI (pair the 600.00 system & bank rows)
        $sysRow = $analyze['unmatched']['deposits_in_transit'][0];
        $bnkRow = $analyze['unmatched']['unrecorded_bank_credits'][0];
        $analyze['unmatched']['deposits_in_transit'] = [];
        $analyze['unmatched']['unrecorded_bank_credits'] = [];
        $analyze['matched'][] = [
            'id' => 'manual_1',
            'match_type' => 'manual_match',
            'match_label' => 'مطابقة يدوية (Manual)',
            'direction' => 'inflow',
            'date' => $sysRow['date'],
            'date_diff' => 11,
            'amount' => 600.00,
            'bank_amount' => 600.00,
            'system_rows' => [$sysRow],
            'bank_rows' => [$bnkRow],
        ];

        $stmtRes = $this->actingAs($user)
            ->postJson('/tools/bank-reconciliation/export-statement', [
                'reconciliation' => $analyze,
            ])
            ->assertOk();

        $tmpStmt = tempnam(sys_get_temp_dir(), 'manual_stmt_').'.xlsx';
        file_put_contents($tmpStmt, $stmtRes->streamedContent());
        $book = IOFactory::load($tmpStmt);
        @unlink($tmpStmt);

        $summarySheet = $book->getSheetByName('مذكرة التسوية البنكية');
        $this->assertNotNull($summarySheet);
        // Deposits in Transit cell B12 should now be 0 after manual pairing, Adjusted Bank = 5600.00, Adjusted Book = 5600.00
        $this->assertEquals(0.0, (float) $summarySheet->getCell('B12')->getValue());
        $this->assertEquals(5600.0, (float) $summarySheet->getCell('B14')->getCalculatedValue());
        $this->assertEquals(5600.0, (float) $summarySheet->getCell('B21')->getCalculatedValue());
        $this->assertEquals(0.0, (float) $summarySheet->getCell('B23')->getCalculatedValue());

        $matchedSheet = $book->getSheetByName('الحركات المطابقة');
        $this->assertEquals('مطابقة يدوية (Manual)', $matchedSheet->getCell('B2')->getValue());
    }
}
