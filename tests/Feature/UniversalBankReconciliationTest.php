<?php

namespace Tests\Feature;

use App\Domains\Tools\Models\ToolBranch;
use App\Domains\Tools\Models\ToolDevice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class UniversalBankReconciliationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function makeXlsx(array $rows, string $filename): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray($rows, null, 'A1');

        $tmp = tempnam(sys_get_temp_dir(), 'ubank_');
        $path = $tmp.'.xlsx';
        @unlink($tmp);

        (new Xlsx($spreadsheet))->save($path);

        return new UploadedFile(
            $path,
            $filename,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
    }

    public function test_inspect_endpoint_auto_detects_single_amount_bank_and_english_erp_ledger(): void
    {
        $user = User::factory()->create();

        // Riyad / SNB style bank statement using a SINGLE signed Amount column + English headers
        $bankFile = $this->makeXlsx([
            ['Riyad Bank — Corporate Statement'],
            ['Opening Balance', 15000.00],
            [],
            ['Value Date', 'Reference', 'Narrative', 'Amount', 'Balance'],
            ['2026-11-02', 'TXN-1001', 'POS Settlement Term 1572273801787090', 3200.00, 18200.00],
            ['2026-11-03', 'FEE-1002', 'SARIE Transfer Fee', -5.75, 18194.25],
            ['Closing Balance', 18194.25],
        ], 'riyad-bank-nov.xlsx');

        $resBank = $this->actingAs($user)
            ->post('/tools/bank-reconciliation/inspect', [
                'file' => $bankFile,
                'side' => 'bank',
            ], ['Accept' => 'application/json'])
            ->assertOk()
            ->json();

        $this->assertTrue($resBank['is_detected']);
        $this->assertEquals(4, $resBank['header_row_number']);
        $this->assertEquals('single', $resBank['amount_mode']);
        $this->assertEquals(0, $resBank['mapping']['date']);
        $this->assertEquals(1, $resBank['mapping']['reference']);
        $this->assertEquals(2, $resBank['mapping']['description']);
        $this->assertEquals(3, $resBank['mapping']['amount']);
        $this->assertEquals(4, $resBank['mapping']['balance']);
        $this->assertEquals(15000.00, $resBank['opening_balance']);
        $this->assertEquals(18194.25, $resBank['ending_balance']);

        // Qoyod / SAP / Daftra English ERP Ledger CSV
        $csv = "Qoyod General Ledger - Bank Account\nPosting Date,Doc No,Description,Debit,Credit,Running Balance\n2026-11-01,,Opening Balance,15000.00,0,15000.00\n2026-11-02,JV-50,POS Sales Deposit,3200.00,0,18200.00\n";
        $erpCsv = UploadedFile::fake()->createWithContent('qoyod-ledger.csv', $csv);

        $resErp = $this->actingAs($user)
            ->post('/tools/bank-reconciliation/inspect', [
                'file' => $erpCsv,
                'side' => 'system',
            ], ['Accept' => 'application/json'])
            ->assertOk()
            ->json();

        $this->assertTrue($resErp['is_detected']);
        $this->assertEquals(2, $resErp['header_row_number']);
        $this->assertEquals('split', $resErp['amount_mode']);
        $this->assertEquals(0, $resErp['mapping']['date']);
        $this->assertEquals(3, $resErp['mapping']['debit']);
        $this->assertEquals(4, $resErp['mapping']['credit']);
        $this->assertEquals(15000.00, $resErp['opening_balance']);
    }

    public function test_excel_date_swap_normalizer_fixes_dd_mm_yyyy_vs_mm_dd_yyyy_corruption_in_same_sheet(): void
    {
        $user = User::factory()->create();

        // Build a November 2026 bank statement where:
        // - Days 13..22 are string DD/MM/YYYY (`13/11/2026` .. `22/11/2026`) -> correctly Nov 2026 (10 rows > 60%)
        // - Days 1 & 5 were corrupted by Excel US locale into Excel serial dates for Jan 11 (`2026-01-11`) & May 11 (`2026-05-11`)!
        $corruptedJan11Serial = ExcelDate::PHPToExcel(new \DateTimeImmutable('2026-01-11'));
        $corruptedMay11Serial = ExcelDate::PHPToExcel(new \DateTimeImmutable('2026-05-11'));

        $bankRows = [
            ['SNB / AlAhli Monthly Bank Statement — Nov 2026'],
            ['Opening Balance', 10000.00],
            ['Transaction Date', 'Reference', 'Description', 'Withdrawal', 'Deposit'],
            // Corrupted Excel date serials that truly belong to 2026-11-01 and 2026-11-05
            [$corruptedJan11Serial, 'REF-01', 'POS Deposit Nov 1', '', 1111.00],
            [$corruptedMay11Serial, 'REF-05', 'POS Deposit Nov 5', '', 2222.00],
            // 8 normal Nov 2026 rows (days 13..20) -> dominant statement month is 2026-11 (80% of rows!)
            ['13/11/2026', 'REF-13', 'Daily Sales 13', '', 500.00],
            ['14/11/2026', 'REF-14', 'Daily Sales 14', '', 500.00],
            ['15/11/2026', 'REF-15', 'Daily Sales 15', '', 500.00],
            ['16/11/2026', 'REF-16', 'Daily Sales 16', '', 500.00],
            ['17/11/2026', 'REF-17', 'Daily Sales 17', '', 500.00],
            ['18/11/2026', 'REF-18', 'Daily Sales 18', '', 500.00],
            ['19/11/2026', 'REF-19', 'Daily Sales 19', '', 500.00],
            ['20/11/2026', 'REF-20', 'Daily Sales 20', '', 500.00],
            ['Closing Balance', 17333.00],
        ];

        $erpRows = [
            ['Posting Date', 'Doc No', 'Description', 'Debit', 'Credit'],
            ['', '', 'Opening Balance', 10000.00, 0],
            ['2026-11-01', 'JV-01', 'POS Deposit Nov 1', 1111.00, ''],
            ['2026-11-05', 'JV-05', 'POS Deposit Nov 5', 2222.00, ''],
            ['2026-11-13', 'JV-13', 'Daily Sales 13', 500.00, ''],
            ['2026-11-14', 'JV-14', 'Daily Sales 14', 500.00, ''],
            ['2026-11-15', 'JV-15', 'Daily Sales 15', 500.00, ''],
            ['2026-11-16', 'JV-16', 'Daily Sales 16', 500.00, ''],
            ['2026-11-17', 'JV-17', 'Daily Sales 17', 500.00, ''],
            ['2026-11-18', 'JV-18', 'Daily Sales 18', 500.00, ''],
            ['2026-11-19', 'JV-19', 'Daily Sales 19', 500.00, ''],
            ['2026-11-20', 'JV-20', 'Daily Sales 20', 500.00, ''],
        ];

        $res = $this->actingAs($user)
            ->post('/tools/bank-reconciliation/analyze', [
                'system_file' => $this->makeXlsx($erpRows, 'erp-nov.xlsx'),
                'bank_file' => $this->makeXlsx($bankRows, 'snb-nov-corrupted-dates.xlsx'),
            ], ['Accept' => 'application/json'])
            ->assertOk()
            ->json();

        // Both corrupted Excel serial dates MUST have been swapped (2026-01-11 -> 2026-11-01, 2026-05-11 -> 2026-11-05)
        // and therefore ALL 10 rows MUST match in Pass 1 (date_diff == 0) with 0 unmatched!
        $this->assertEquals(2, $res['meta']['bank_date_swaps_fixed']);
        $this->assertEquals(10, $res['stats']['pass1_exact_count']);
        $this->assertEquals(0, $res['stats']['unmatched_total_count']);
        $this->assertEquals(0.00, $res['proof']['net_variance']);
        $this->assertTrue($res['proof']['is_reconciled']);
    }

    public function test_universal_matching_prioritizes_terminal_and_ref_handles_4_day_lag_universal_fees_and_overrides(): void
    {
        $user = User::factory()->create();

        $branch1 = ToolBranch::create(['name' => 'فرع العليا', 'acc_number' => '1111010011', 'cost_center' => '201']);
        $branch2 = ToolBranch::create(['name' => 'فرع النخيل', 'acc_number' => '1111010012', 'cost_center' => '202']);
        ToolDevice::create(['branch_id' => $branch1->id, 'device_number' => '15722738']);
        ToolDevice::create(['branch_id' => $branch2->id, 'device_number' => '81096203']);

        // ERP Ledger (Qoyod / Daftra style English/Arabic mix)
        $erpRows = [
            ['Date', 'Ref', 'Description', 'Debit', 'Credit'],
            ['', '', 'Opening Balance', 20000.00, 0],
            // Pass 1 Terminal Priority: Two identical 1,500.00 rows on 2026-11-10 in OPPOSITE order to Bank!
            ['2026-11-10', 'POS-B', 'POS Settlement Term 81096203', 1500.00, ''],
            ['2026-11-10', 'POS-A', 'POS Settlement Term 15722738', 1500.00, ''],
            // Pass 2 ±4 Days Settlement Lag: ERP 2026-10-30 vs Bank 2026-11-03 (+4 days!)
            ['2026-10-30', 'EOM-1', 'End of Month POS Cutoff', 4200.00, ''],
            // Deposit in transit (unmatched ERP Debit)
            ['2026-11-30', 'DIT-1', 'Late Nov Deposit', 1000.00, ''],
        ];

        // Single-amount column Bank Statement (Alinma / Riyad style) with universal fee keywords
        $bankRows = [
            ['Alinma Bank Corporate Account'],
            ['Transaction Date', 'Reference', 'Details', 'Transaction Amount'],
            // Opposite order to ERP: 15722738 first, 81096203 second!
            ['2026-11-10', 'BNK-1', 'POS Credit Term 1572273801787090', 1500.00],
            ['2026-11-10', 'BNK-2', 'POS Credit Term 8109620300112233', 1500.00],
            // +4 days settlement lag match
            ['2026-11-03', 'BNK-3', 'Merchant Settlement Cutoff', 4200.00],
            // Universal fee keywords (Arabic & English) -> unrecorded_bank_fees!
            ['2026-11-15', 'FEE-1', 'International Wire Transfer Fee', -35.00],
            ['2026-11-15', 'VAT-1', 'VAT on Bank Service Charge', -5.25],
            ['2026-11-16', 'COM-1', 'عمولة نقاط بيع Term 1572273801787090', -12.50],
            // Non-fee withdrawal (contains "Private" -> must NOT falsely match "VAT"!) -> unrecorded_bank_debits!
            ['2026-11-20', 'WDR-1', 'Private Supplier Wire Transfer', -800.00],
        ];

        // Pass explicit balance overrides (simulating editable Opening/Closing balance inputs in UI)
        $res = $this->actingAs($user)
            ->post('/tools/bank-reconciliation/analyze', [
                'system_file' => $this->makeXlsx($erpRows, 'erp-multi.xlsx'),
                'bank_file' => $this->makeXlsx($bankRows, 'alinma-single-amt.xlsx'),
                'bank_opening_balance' => '20000.00',
                'bank_ending_balance' => '26347.25', // 20000 + (1500+1500+4200) - (35+5.25+12.50+800) = 26347.25
            ], ['Accept' => 'application/json'])
            ->assertOk()
            ->json();

        // Verify Pass 1 matched Term 81096203 with Term 81096203 (NOT blindly FIFO!)
        $matched = collect($res['matched']);
        $posBMatch = $matched->first(fn ($g) => ($g['system_rows'][0]['reference'] ?? '') === 'POS-B');
        $this->assertNotNull($posBMatch);
        $this->assertEquals('81096203', $posBMatch['bank_rows'][0]['device_number']);

        // Verify Pass 2 matched ±4 days lag
        $this->assertEquals(1, $res['stats']['pass2_tolerance_count']);
        $lagMatch = $matched->firstWhere('match_type', 'date_tolerance');
        $this->assertEquals(4, $lagMatch['date_diff']);

        // Verify Pass 4 universal fee keywords (3 fee rows: Fee, VAT/Charge, عمولة POS) vs 1 non-fee debit ("Private" NOT misclassified as VAT!)
        $fees = collect($res['unmatched']['unrecorded_bank_fees']);
        $this->assertCount(3, $fees);
        $this->assertEquals(52.75, $res['proof']['unrecorded_bank_fees_total']);
        $this->assertEquals('201', $fees->firstWhere('amount', 12.50)['cost_center']);
        $this->assertEquals('106', $fees->firstWhere('amount', 35.00)['cost_center']);

        $this->assertCount(1, $res['unmatched']['unrecorded_bank_debits']);
        $this->assertEquals(800.00, $res['proof']['unrecorded_bank_debits_total']);

        // Verify Two-Sided Proof === 0.00 SAR!
        // System Ending = 20000 + (1500+1500+4200+1000) = 28200.00
        // Adjusted Bank = 26347.25 + 1000.00 = 27347.25
        // Adjusted Book = 28200.00 - (52.75 + 800.00) = 27347.25
        $this->assertEquals(27347.25, $res['proof']['adjusted_bank_balance']);
        $this->assertEquals(27347.25, $res['proof']['adjusted_book_balance']);
        $this->assertEquals(0.00, $res['proof']['net_variance']);
        $this->assertTrue($res['proof']['is_reconciled']);

        // Verify UI renders the collapsible Auto-Detected Column Mapping bar
        $this->actingAs($user)
            ->get('/tools/bank-reconciliation')
            ->assertOk()
            ->assertSee('إعدادات أعمدة الملفين');
    }
}
