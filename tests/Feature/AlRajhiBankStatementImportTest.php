<?php

namespace Tests\Feature;

use App\Domains\Tools\Models\ToolBranch;
use App\Domains\Tools\Models\ToolDevice;
use App\Domains\Tools\Models\ToolTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class AlRajhiBankStatementImportTest extends TestCase
{
    use RefreshDatabase;

    private function buildAlRajhiStatementXlsx(array $dataRows, string $format = 'xlsx'): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();

        // Simulate 18 rows of Al Rajhi top account summary metadata before header row 19
        $sheet->setCellValue('A1', 'مصرف الراجحي - كشف حساب');
        $sheet->setCellValue('A2', 'رقم الحساب: SA0080000123456789012345');
        $sheet->setCellValue('A5', 'الرصيد الافتتاحي: 150,000.00');
        $sheet->setCellValue('A12', 'الفترة: 2026/12/01 - 2026/12/06');

        // Row 19: Actual table headers
        $headers = [
            'التاريخ الميلادي',
            'التاريخ الهجري',
            'التفاصيل',
            'ملاحظات',
            'مدين',
            'دائن',
            'الرصيد',
        ];
        $sheet->fromArray($headers, null, 'A19');

        $rowNum = 20;
        foreach ($dataRows as $row) {
            $sheet->fromArray($row, null, "A{$rowNum}");
            $rowNum++;
        }

        $ext = $format === 'xls' ? 'xls' : 'xlsx';
        $tmpPath = tempnam(sys_get_temp_dir(), 'alrajhi_').".{$ext}";
        $writer = $ext === 'xls' ? new Xls($spreadsheet) : new Xlsx($spreadsheet);
        $writer->save($tmpPath);

        $content = file_get_contents($tmpPath);
        @unlink($tmpPath);

        return UploadedFile::fake()->createWithContent("alrajhi-statement.{$ext}", $content);
    }

    private function buildAlRajhiMonthlyFormatBXlsx(array $dataRows): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();

        // Top monthly statement account header metadata
        $sheet->setCellValue('A1', 'كشف حساب مصرف الراجحي الشهري');
        $sheet->setCellValue('A3', 'رقم الآيبان: SA0080000123456789012345');

        // Row 15: Format B headers — two adjacent "تفاصيل  العملية" columns (double space as in real Al Rajhi export)
        $headers = [
            'التاريخ الميلادي',
            'تفاصيل  العملية',
            'تفاصيل  العملية',
            'مدين',
            'دائن',
            'الرصيد',
        ];
        $sheet->fromArray($headers, null, 'A15');

        $rowNum = 16;
        foreach ($dataRows as $row) {
            $sheet->fromArray($row, null, "A{$rowNum}");
            $rowNum++;
        }

        $tmpPath = tempnam(sys_get_temp_dir(), 'alrajhi_fmtb_').'.xlsx';
        $writer = new Xlsx($spreadsheet);
        $writer->save($tmpPath);

        $content = file_get_contents($tmpPath);
        @unlink($tmpPath);

        return UploadedFile::fake()->createWithContent('alrajhi-monthly-statement.xlsx', $content);
    }

    private function seedDevicesFixture(): array
    {
        $user = User::factory()->create(['name' => 'Accountant Ali']);

        $branch1 = ToolBranch::create([
            'name' => 'توفير 8',
            'cost_center' => '107',
            'acc_number' => '1111010010',
        ]);
        $branch2 = ToolBranch::create([
            'name' => 'توفير 9',
            'cost_center' => '108',
            'acc_number' => '1111010022',
        ]);

        $dev1 = ToolDevice::create([
            'branch_id' => $branch1->id,
            'device_number' => '15722738',
        ]);
        $dev2 = ToolDevice::create([
            'branch_id' => $branch2->id,
            'device_number' => '81823241',
        ]);

        return [$user, $branch1, $branch2, $dev1, $dev2];
    }

    public function test_preview_parses_alrajhi_statement_extracts_8_digit_devices_and_classifies_rows(): void
    {
        [$user, $branch1, $branch2] = $this->seedDevicesFixture();

        $file = $this->buildAlRajhiStatementXlsx([
            // Deposit 1: نقاط بيع - دائنة التاجر (16-digit terminal -> 15722738)
            ['2026/12/04', '1448/06/24', 'نقاط بيع - دائنة التاجر', 'POS Settlement Term 1572273801787090 Batch 1', '', '1,500.50', '200000'],
            // Deposit 2: عمليات التجار (16-digit terminal -> 81823241)
            ['04/12/2026', '1448/06/24', 'عمليات التجار', 'MADA Term 8182324101385235 Ref 99', '', '2500.00', '202500'],
            // Deposit 3: Unregistered terminal (99887766)
            ['2026-12-04', '1448/06/24', 'نقاط بيع - دائنة التاجر', 'Term 9988776612345678', '', '300.00', '202800'],
            // Commission 1: نقاط بيع - مدين التاجر (negative debit -> abs positive 23.32)
            ['2026/12/04', '1448/06/24', 'نقاط بيع - مدين التاجر', 'Commission Term 1572273801787090', '-23.32', '', '202776.68'],
            // Commission 2: نقاط بيع - مدين التاجر (positive debit -> 45.18)
            ['2026/12/04', '1448/06/24', 'نقاط بيع - مدين التاجر', 'Commission Term 8182324101385235', '45.18', '', '202731.50'],
            // Commission 3: Unregistered terminal (99887766)
            ['2026/12/05', '1448/06/25', 'نقاط بيع - مدين التاجر', 'Commission Term 9988776612345678', '-12.50', '', '202719.00'],
            // Ignored wire transfer (no Term ID)
            ['2026/12/04', '1448/06/24', 'تحويل داخل الراجحي', 'تحويل لمورد خارجي رقم 4412', '5000.00', '', '197719.00'],
        ]);

        $res = $this->actingAs($user)
            ->postJson('/tools/transaction-import/preview', ['file' => $file])
            ->assertOk();

        $res->assertJsonPath('summary.header_row_number', 19)
            ->assertJsonPath('summary.deposits_count', 3)
            ->assertJsonPath('summary.deposits_total', 4300.5)
            ->assertJsonPath('summary.pos_credit_count', 2)
            ->assertJsonPath('summary.pos_credit_total', 1800.5)
            ->assertJsonPath('summary.merchant_ops_count', 1)
            ->assertJsonPath('summary.merchant_ops_total', 2500)
            ->assertJsonPath('summary.commissions_count', 3)
            ->assertJsonPath('summary.commissions_total', 81)
            ->assertJsonPath('summary.ignored_rows_count', 1);

        // First 8 digits extracted and mapped to branch cost centers
        $deposits = $res->json('deposits');
        $this->assertSame('15722738', $deposits[0]['device_number']);
        $this->assertSame('2026-12-04', $deposits[0]['date']);
        $this->assertSame('107', $deposits[0]['cost_center']);
        $this->assertTrue($deposits[0]['is_mapped']);

        $this->assertSame('81823241', $deposits[1]['device_number']);
        $this->assertSame('2026-12-04', $deposits[1]['date']);
        $this->assertSame('108', $deposits[1]['cost_center']);

        $commissions = $res->json('commissions');
        $this->assertEquals(23.32, $commissions[0]['amount']);
        $this->assertSame('107', $commissions[0]['cost_center']);
        $this->assertEquals(45.18, $commissions[1]['amount']);
        $this->assertSame('108', $commissions[1]['cost_center']);

        // Unregistered 8-digit terminal flagged cleanly
        $unmapped = $res->json('unmapped_devices');
        $this->assertCount(1, $unmapped);
        $this->assertSame('99887766', $unmapped[0]['device_number']);
        $this->assertSame('unregistered', $unmapped[0]['reason']);

        // Also verify legacy binary .xls format parses identically
        $xlsFile = $this->buildAlRajhiStatementXlsx([
            ['2026/12/04', '1448/06/24', 'نقاط بيع - دائنة التاجر', 'Term 1572273801787090', '', '750.00', ''],
            ['2026/12/04', '1448/06/24', 'نقاط بيع - مدين التاجر', 'Term 1572273801787090', '-11.25', '', ''],
        ], 'xls');

        $this->actingAs($user)
            ->postJson('/tools/transaction-import/preview', ['file' => $xlsFile])
            ->assertOk()
            ->assertJsonPath('summary.deposits_count', 1)
            ->assertJsonPath('summary.deposits_total', 750)
            ->assertJsonPath('summary.commissions_count', 1)
            ->assertJsonPath('summary.commissions_total', 11.25);
    }

    public function test_importing_alrajhi_statement_saves_deposits_and_prevents_duplicates_on_reupload(): void
    {
        [$user, $branch1, $branch2, $dev1, $dev2] = $this->seedDevicesFixture();

        $rows = [
            ['2026/12/04', '', 'نقاط بيع - دائنة التاجر', 'Term 1572273801787090', '', '1200.00', ''],
            // Legitimate second identical deposit on the same day in the same statement
            ['2026/12/04', '', 'نقاط بيع - دائنة التاجر', 'Term 1572273801787090', '', '1200.00', ''],
            ['2026/12/04', '', 'عمليات التجار', 'Term 8182324101385235', '', '850.75', ''],
            // Commission must NOT be imported into tool_transactions
            ['2026/12/04', '', 'نقاط بيع - مدين التاجر', 'Term 1572273801787090', '-15.25', '', ''],
            // Wire transfer must be ignored
            ['2026/12/04', '', 'تحويل داخل الراجحي', 'حوالة بنكية', '900.00', '', ''],
            // Unregistered terminal
            ['2026/12/04', '', 'نقاط بيع - دائنة التاجر', 'Term 5544332299990000', '', '400.00', ''],
        ];

        $firstFile = $this->buildAlRajhiStatementXlsx($rows);

        $firstRes = $this->actingAs($user)
            ->postJson('/tools/transaction-import', ['file' => $firstFile])
            ->assertCreated();

        $firstRes->assertJsonPath('imported_count', 3)
            ->assertJsonPath('duplicate_count', 0)
            ->assertJsonPath('unmatched_devices.0', '55443322');

        $this->assertDatabaseCount('tool_transactions', 3);
        $this->assertDatabaseHas('tool_transactions', [
            'branch_id' => $branch1->id,
            'device_id' => $dev1->id,
            'amount' => 1200.00,
            'created_by' => $user->id,
        ]);
        $this->assertDatabaseHas('tool_transactions', [
            'branch_id' => $branch2->id,
            'device_id' => $dev2->id,
            'amount' => 850.75,
        ]);

        // Re-uploading the exact same statement must prevent duplicate imports
        $secondFile = $this->buildAlRajhiStatementXlsx($rows);

        $secondRes = $this->actingAs($user)
            ->postJson('/tools/transaction-import', ['file' => $secondFile])
            ->assertCreated();

        $secondRes->assertJsonPath('imported_count', 0)
            ->assertJsonPath('duplicate_count', 3);

        $this->assertDatabaseCount('tool_transactions', 3);
    }

    public function test_inline_map_device_endpoint_assigns_branch_and_cost_center_globally(): void
    {
        [$user, $branch1] = $this->seedDevicesFixture();

        // Map newly discovered 8-digit terminal to branch1
        $this->actingAs($user)
            ->postJson('/tools/transaction-import/map-device', [
                'device_number' => '99887766',
                'branch_id' => $branch1->id,
            ])
            ->assertOk()
            ->assertJsonPath('device.device_number', '99887766')
            ->assertJsonPath('device.branch.cost_center', '107');

        $this->assertDatabaseHas('tool_devices', [
            'device_number' => '99887766',
            'branch_id' => $branch1->id,
            'created_by' => $user->id,
        ]);
    }

    public function test_export_bank_commission_generates_balanced_22_column_onyx_erp_xlsx(): void
    {
        [$user] = $this->seedDevicesFixture();

        $file = $this->buildAlRajhiStatementXlsx([
            // Date 1: 2026-12-04 -> 2 commissions: 23.32 (cost_center 107) + 45.18 (cost_center 108) = 68.50
            ['2026/12/04', '', 'نقاط بيع - مدين التاجر', 'Term 1572273801787090', '-23.32', '', ''],
            ['2026/12/04', '', 'نقاط بيع - مدين التاجر', 'Term 8182324101385235', '45.18', '', ''],
            // Date 2: 2026-12-05 -> 1 commission: 19.99 (cost_center 107)
            ['2026/12/05', '', 'نقاط بيع - مدين التاجر', 'Term 1572273801787090', '-19.99', '', ''],
            // Deposit row must NOT appear in commission journal
            ['2026/12/04', '', 'نقاط بيع - دائنة التاجر', 'Term 1572273801787090', '', '3000.00', ''],
        ]);

        $response = $this->actingAs($user)
            ->post('/tools/transaction-import/export-commissions', ['file' => $file])
            ->assertOk();

        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $response->headers->get('content-type')
        );

        $binary = $response->streamedContent();
        $tmpOut = tempnam(sys_get_temp_dir(), 'onyx_comm_').'.xlsx';
        file_put_contents($tmpOut, $binary);

        try {
            $loaded = IOFactory::load($tmpOut);
            $sheet = $loaded->getActiveSheet();
            $rows = $sheet->toArray(null, true, false, false);
        } finally {
            @unlink($tmpOut);
        }

        // Exact 22 columns in order
        $expectedHeaders = [
            'رقم الحساب',
            'الحساب التحليلي',
            'البيان',
            'مدين محلي',
            'مدين أجنبي',
            'دائن محلي',
            'دائن أجنبي',
            'العملة',
            'مركز التكلفة',
            'رقم المشروع',
            'رقم النشاط',
            'رقم المرجع',
            'الفرع المستفيد',
            'رقم المستفيد',
            'رقم المديونية',
            'طريقة احتساب الضريبة',
            'رقم العقد',
            'رقم الدفعة',
            'المندوب',
            'رقم المحصل',
            'رقم المسوق',
            'تاريخ الإستحقاق',
        ];
        $this->assertSame($expectedHeaders, $rows[0]);
        $this->assertCount(22, $rows[0]);

        // Total rows: 1 header + (1 debit + 2 credits for 12-04) + (1 debit + 1 credit for 12-05) = 6 rows
        $this->assertCount(6, $rows);

        // Date group 1 (2026-12-04) — Row 1: Total Debit
        $this->assertSame('3219010001', (string) $rows[1][0]);
        $this->assertEmpty($rows[1][1]);
        $this->assertSame('اثبات عموله بنك الراجحي بتاريخ 2026/12/04م', $rows[1][2]);
        $this->assertEquals(68.50, (float) $rows[1][3]);
        $this->assertEmpty($rows[1][5]);
        $this->assertSame('SAR', $rows[1][7]);
        $this->assertSame('106', (string) $rows[1][8]);
        $this->assertSame('2026-12-04', (string) $rows[1][21]);

        // Date group 1 — Row 2: Individual Credit 1
        $this->assertSame('1112010002', (string) $rows[2][0]);
        $this->assertSame('2', (string) $rows[2][1]);
        $this->assertSame('اثبات عموله بنك الراجحي بتاريخ 2026/12/04م', $rows[2][2]);
        $this->assertEmpty($rows[2][3]);
        $this->assertEquals(23.32, (float) $rows[2][5]);
        $this->assertSame('SAR', $rows[2][7]);
        $this->assertSame('107', (string) $rows[2][8]);
        $this->assertSame('2026-12-04', (string) $rows[2][21]);

        // Date group 1 — Row 3: Individual Credit 2
        $this->assertSame('1112010002', (string) $rows[3][0]);
        $this->assertSame('2', (string) $rows[3][1]);
        $this->assertEquals(45.18, (float) $rows[3][5]);
        $this->assertSame('108', (string) $rows[3][8]);

        // Date group 2 (2026-12-05) — Row 4: Total Debit, Row 5: Credit
        $this->assertSame('3219010001', (string) $rows[4][0]);
        $this->assertSame('اثبات عموله بنك الراجحي بتاريخ 2026/12/05م', $rows[4][2]);
        $this->assertEquals(19.99, (float) $rows[4][3]);
        $this->assertSame('106', (string) $rows[4][8]);
        $this->assertSame('2026-12-05', (string) $rows[4][21]);

        $this->assertSame('1112010002', (string) $rows[5][0]);
        $this->assertEquals(19.99, (float) $rows[5][5]);
        $this->assertSame('107', (string) $rows[5][8]);

        // Strict Accounting Balance check across the whole sheet: SUM(debit) === SUM(credit)
        $sumDebit = 0.0;
        $sumCredit = 0.0;
        for ($i = 1; $i < count($rows); $i++) {
            $sumDebit += (float) ($rows[$i][3] ?? 0);
            $sumCredit += (float) ($rows[$i][5] ?? 0);
        }
        $this->assertSame(round($sumDebit, 2), round($sumCredit, 2));
        $this->assertEquals(88.49, round($sumDebit, 2));
    }

    public function test_bank_fees_like_instant_and_sarie_transfer_fees_are_included_with_commissions_and_exported_balanced(): void
    {
        [$user] = $this->seedDevicesFixture();

        $rows = [
            // POS commission (has Term -> cost_center 107)
            ['2026/12/04', '', 'نقاط بيع - مدين التاجر', 'Commission Term 1572273801787090', '-23.32', '', ''],
            // Exact fee 1: رسوم حوالة فورية صادرة (-> cost_center 106)
            ['2026/12/04', '', 'رسوم حوالة فورية صادرة', 'حوالة رقم 998123', '-0.58', '', ''],
            // Exact fee 2: رسوم حوالة سريع (-> cost_center 106)
            ['2026/12/04', '', 'رسوم حوالة سريع', 'تحويل سريع لمورد', '5.75', '', ''],
            // Exact fee 3: رسوم نقاط البيع الشهري (with diacritics -> cost_center 106)
            ['2026/12/05', '', 'رُسوم نقاط البيع الشهري', 'رسوم شهرية', '-100.00', '', ''],
            // Exact fee 4: رسوم رواتب الشركات مداد (-> cost_center 106)
            ['2026/12/05', '', 'رسوم رواتب الشركات مداد', 'ملف رواتب', '-15.00', '', ''],
            // Regular wire transfer WITHOUT fee -> MUST be ignored!
            ['2026/12/04', '', 'حوالة فورية صادرة', 'سداد فاتورة مورد', '-5000.00', '', ''],
            // Non-whitelisted fee type -> MUST be ignored!
            ['2026/12/04', '', 'رسوم أخرى غير مصنفة', 'اختبار تجاهل', '-10.00', '', ''],
            // Credit refund of fee (debit empty, credit > 0) -> MUST be ignored!
            ['2026/12/04', '', 'رسوم حوالة سريع', 'استرداد بنكي', '', '5.00', ''],
        ];

        $previewRes = $this->actingAs($user)
            ->postJson('/tools/transaction-import/preview', [
                'file' => $this->buildAlRajhiStatementXlsx($rows),
            ])
            ->assertOk();

        $previewRes
            ->assertJsonPath('summary.statement_format', 'format_a')
            ->assertJsonPath('summary.commissions_count', 5)
            ->assertJsonPath('summary.commissions_total', 144.65)
            ->assertJsonPath('summary.pos_commissions_count', 1)
            ->assertJsonPath('summary.pos_commissions_total', 23.32)
            ->assertJsonPath('summary.bank_fees_count', 4)
            ->assertJsonPath('summary.bank_fees_total', 121.33)
            ->assertJsonPath('summary.deposits_count', 0)
            ->assertJsonPath('summary.ignored_rows_count', 3)
            ->assertJsonCount(0, 'unmapped_devices')
            ->assertJsonCount(4, 'summary.bank_fees_by_type');

        $commissions = $previewRes->json('commissions');
        $this->assertSame('bank_fee', $commissions[1]['category']);
        $this->assertNull($commissions[1]['device_number']);
        $this->assertSame('رسوم حوالة فورية صادرة', $commissions[1]['details']);
        $this->assertSame('106', $commissions[1]['cost_center']);

        $this->assertSame('bank_fee', $commissions[2]['category']);
        $this->assertSame('رسوم حوالة سريع', $commissions[2]['details']);
        $this->assertEquals(5.75, $commissions[2]['amount']);

        // Export Onyx Commission Journal and verify exact balanced rows
        $exportRes = $this->actingAs($user)
            ->post('/tools/transaction-import/export-commissions', [
                'file' => $this->buildAlRajhiStatementXlsx($rows),
            ])
            ->assertOk();

        $tmpOut = tempnam(sys_get_temp_dir(), 'onyx_fees_').'.xlsx';
        file_put_contents($tmpOut, $exportRes->streamedContent());

        try {
            $loaded = IOFactory::load($tmpOut);
            $sheetRows = $loaded->getActiveSheet()->toArray(null, true, false, false);
        } finally {
            @unlink($tmpOut);
        }

        // 1 header + (1 debit + 3 credits for 12-04) + (1 debit + 2 credits for 12-05) = 8 rows
        $this->assertCount(8, $sheetRows);

        // Date 2026-12-04: Debit total = 23.32 + 0.58 + 5.75 = 29.65
        $this->assertSame('3219010001', (string) $sheetRows[1][0]);
        $this->assertEquals(29.65, (float) $sheetRows[1][3]);
        $this->assertSame('106', (string) $sheetRows[1][8]);

        // Individual credit lines for 2026-12-04
        $this->assertEquals(23.32, (float) $sheetRows[2][5]);
        $this->assertSame('107', (string) $sheetRows[2][8]);
        $this->assertEquals(0.58, (float) $sheetRows[3][5]);
        $this->assertSame('106', (string) $sheetRows[3][8]);
        $this->assertEquals(5.75, (float) $sheetRows[4][5]);
        $this->assertSame('106', (string) $sheetRows[4][8]);

        // Date 2026-12-05: Debit total = 100.00 + 15.00 = 115.00
        $this->assertEquals(115.00, (float) $sheetRows[5][3]);
        $this->assertEquals(100.00, (float) $sheetRows[6][5]);
        $this->assertSame('106', (string) $sheetRows[6][8]);
        $this->assertEquals(15.00, (float) $sheetRows[7][5]);
        $this->assertSame('106', (string) $sheetRows[7][8]);

        // Strict global balance: SUM(debit) === SUM(credit) === 144.65
        $sumDebit = 0.0;
        $sumCredit = 0.0;
        for ($i = 1; $i < count($sheetRows); $i++) {
            $sumDebit += (float) ($sheetRows[$i][3] ?? 0);
            $sumCredit += (float) ($sheetRows[$i][5] ?? 0);
        }
        $this->assertSame(round($sumDebit, 2), round($sumCredit, 2));
        $this->assertEquals(144.65, round($sumDebit, 2));

        // Importing deposits does NOT insert bank fees into tool_transactions
        $this->actingAs($user)
            ->postJson('/tools/transaction-import', [
                'file' => $this->buildAlRajhiStatementXlsx($rows),
            ])
            ->assertCreated()
            ->assertJsonPath('imported_count', 0);

        $this->assertDatabaseCount('tool_transactions', 0);
    }

    public function test_format_b_monthly_xlsx_parses_adjacent_operation_details_mastercard_dmy_dates_and_exports_balanced(): void
    {
        [$user, $branch1, $branch2] = $this->seedDevicesFixture();

        // Register MasterCard terminal 81555580 on branch2 (cost_center 108)
        $mcDevice = ToolDevice::create([
            'branch_id' => $branch2->id,
            'device_number' => '81555580',
        ]);

        $monthlyRows = [
            // d/m/Y date (01/10/2026 -> 2026-10-01): Merchant Payment MasterCard WITHOUT "Term" prefix (16-digit fallback!)
            ['01/10/2026', 'Merchant Payment MasterCard', 'MC Settlement 8155558001385170 Batch 44', '', '3,450.25', '120000'],
            // d/m/Y date (02/10/2026 -> 2026-10-02): نقاط بيع - دائنة التاجر with Term
            ['02/10/2026', 'نقاط بيع - دائنة التاجر', 'POS Term 1572273801787090', '', '1,100.00', '121100'],
            // d/m/Y date (02/10/2026): عمليات التجار
            ['02/10/2026', 'عمليات التجار', 'Term 8182324101385235', '', '900.00', '122000'],
            // POS Commission on 01/10/2026
            ['01/10/2026', 'نقاط بيع - مدين التاجر', 'Term 1572273801787090', '-18.40', '', '121981.60'],
            // General Bank Fee on 01/10/2026
            ['01/10/2026', 'رسوم نقاط البيع الشهري', 'رسوم أجهزة أكتوبر', '-150.00', '', '121831.60'],
            // General Bank Fee on 02/10/2026
            ['02/10/2026', 'رسوم رواتب الشركات مداد', 'تحويل رواتب', '-25.00', '', '121806.60'],
        ];

        $previewRes = $this->actingAs($user)
            ->postJson('/tools/transaction-import/preview', [
                'file' => $this->buildAlRajhiMonthlyFormatBXlsx($monthlyRows),
            ])
            ->assertOk();

        $previewRes
            ->assertJsonPath('summary.statement_format', 'format_b')
            ->assertJsonPath('summary.header_row_number', 15)
            ->assertJsonPath('summary.date_from', '2026-10-01')
            ->assertJsonPath('summary.date_to', '2026-10-02')
            ->assertJsonPath('summary.deposits_count', 3)
            ->assertJsonPath('summary.deposits_total', 5450.25)
            ->assertJsonPath('summary.pos_credit_count', 1)
            ->assertJsonPath('summary.pos_credit_total', 1100)
            ->assertJsonPath('summary.merchant_ops_count', 1)
            ->assertJsonPath('summary.merchant_ops_total', 900)
            ->assertJsonPath('summary.mastercard_payment_count', 1)
            ->assertJsonPath('summary.mastercard_payment_total', 3450.25)
            ->assertJsonPath('summary.commissions_count', 3)
            ->assertJsonPath('summary.commissions_total', 193.4)
            ->assertJsonPath('summary.pos_commissions_count', 1)
            ->assertJsonPath('summary.bank_fees_count', 2)
            ->assertJsonCount(0, 'unmapped_devices');

        // Verify d/m/Y parsed strictly as 2026-10-01 and MasterCard 16-digit fallback extracted 81555580
        $deposits = $previewRes->json('deposits');
        $this->assertSame('mastercard_payment', $deposits[0]['category']);
        $this->assertSame('81555580', $deposits[0]['device_number']);
        $this->assertSame('2026-10-01', $deposits[0]['date']);
        $this->assertSame('108', $deposits[0]['cost_center']);

        // Import Format B deposits & confirm deduplication on second upload
        $this->actingAs($user)
            ->postJson('/tools/transaction-import', [
                'file' => $this->buildAlRajhiMonthlyFormatBXlsx($monthlyRows),
            ])
            ->assertCreated()
            ->assertJsonPath('imported_count', 3)
            ->assertJsonPath('duplicate_count', 0);

        $this->assertDatabaseHas('tool_transactions', [
            'device_id' => $mcDevice->id,
            'branch_id' => $branch2->id,
            'amount' => 3450.25,
            'transaction_date' => '2026-10-01',
        ]);

        // Re-upload must skip all 3 duplicates
        $this->actingAs($user)
            ->postJson('/tools/transaction-import', [
                'file' => $this->buildAlRajhiMonthlyFormatBXlsx($monthlyRows),
            ])
            ->assertCreated()
            ->assertJsonPath('imported_count', 0)
            ->assertJsonPath('duplicate_count', 3);

        // Export Onyx Commission & Fees .xlsx from Format B and verify chronological balance
        $exportRes = $this->actingAs($user)
            ->post('/tools/transaction-import/export-commissions', [
                'file' => $this->buildAlRajhiMonthlyFormatBXlsx($monthlyRows),
            ])
            ->assertOk();

        $tmpOut = tempnam(sys_get_temp_dir(), 'onyx_fmtb_').'.xlsx';
        file_put_contents($tmpOut, $exportRes->streamedContent());

        try {
            $loaded = IOFactory::load($tmpOut);
            $sheetRows = $loaded->getActiveSheet()->toArray(null, true, false, false);
        } finally {
            @unlink($tmpOut);
        }

        // 1 header + (1 debit + 2 credits for 2026-10-01) + (1 debit + 1 credit for 2026-10-02) = 6 rows
        $this->assertCount(6, $sheetRows);
        $this->assertSame('اثبات عموله بنك الراجحي بتاريخ 2026/10/01م', $sheetRows[1][2]);
        $this->assertEquals(168.40, (float) $sheetRows[1][3]);
        $this->assertSame('2026-10-01', (string) $sheetRows[1][21]);
        $this->assertEquals(18.40, (float) $sheetRows[2][5]);
        $this->assertSame('107', (string) $sheetRows[2][8]);
        $this->assertEquals(150.00, (float) $sheetRows[3][5]);
        $this->assertSame('106', (string) $sheetRows[3][8]);

        $this->assertSame('اثبات عموله بنك الراجحي بتاريخ 2026/10/02م', $sheetRows[4][2]);
        $this->assertEquals(25.00, (float) $sheetRows[4][3]);
        $this->assertEquals(25.00, (float) $sheetRows[5][5]);
        $this->assertSame('106', (string) $sheetRows[5][8]);
    }

    public function test_transaction_import_page_renders_alrajhi_upload_preview_and_commission_export_ui(): void
    {
        [$user] = $this->seedDevicesFixture();

        $this->actingAs($user)
            ->get('/tools/transaction-import')
            ->assertOk()
            ->assertSee('data-alrajhi-dropzone', false)
            ->assertSee('حفظ الإيداعات في النظام')
            ->assertSee('تحميل شيت العمولات والرسوم لأونكس (.xlsx)')
            ->assertSee('Merchant Payment MasterCard')
            ->assertSee('data-map-device-modal', false);
    }
}
