<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ReconciliationProductivityFeaturesTest extends TestCase
{
    use RefreshDatabase;

    public function test_both_reconciliation_views_render_shared_workspace_productivity_controls(): void
    {
        $user = User::factory()->create(['name' => 'Productivity CPA']);

        foreach (['/tools/bank-reconciliation', '/tools/vendor-reconciliation'] as $url) {
            $this->actingAs($user)
                ->get($url)
                ->assertOk()
                ->assertSee('reconciliationWorkspace', false)
                ->assertSee('نفس المبلغ')
                ->assertSee('تقريب ±1 ريال')
                ->assertSee('نفس الأسبوع')
                ->assertSee('إعادة ضبط الفلاتر')
                ->assertSee('قبول الربط المقترح')
                ->assertSee('ملاحظة الربط')
                ->assertSee('فك الربط');
        }
    }

    public function test_bank_reconciliation_excel_export_includes_auto_manual_column_and_audit_note(): void
    {
        $user = User::factory()->create();

        $reconciliation = [
            'meta' => ['bank_format_label' => 'كشف الراجحي الشهري'],
            'stats' => [
                'pass1_exact_count' => 1,
                'pass2_tolerance_count' => 0,
                'pass3_batch_count' => 0,
                'manual_match_count' => 1,
            ],
            'proof' => [
                'system_opening_balance' => 10000.00,
                'system_ending_balance' => 12500.00,
                'bank_opening_balance' => 10000.00,
                'bank_ending_balance' => 12500.00,
            ],
            'unmatched' => [
                'deposits_in_transit' => [],
                'outstanding_payments' => [],
                'unrecorded_bank_fees' => [],
                'unrecorded_bank_debits' => [],
                'unrecorded_bank_credits' => [],
            ],
            'matched' => [
                [
                    'id' => 'inflow_p1_1',
                    'match_type' => 'exact_match',
                    'match_label' => 'مطابقة تامة (نفس اليوم)',
                    'direction' => 'inflow',
                    'date' => '2026-10-05',
                    'date_diff' => 0,
                    'amount' => 1000.00,
                    'bank_amount' => 1000.00,
                    'audit_note' => '',
                    'system_rows' => [
                        ['id' => 'sys_1', 'date' => '2026-10-05', 'doc_type' => 'قيد يومية', 'doc_number' => 'JV-1', 'description' => 'شبكة يومية', 'amount' => 1000.00],
                    ],
                    'bank_rows' => [
                        ['id' => 'bnk_1', 'date' => '2026-10-05', 'type' => 'نقاط بيع', 'notes' => 'Term 15722738', 'amount' => 1000.00],
                    ],
                ],
                [
                    'id' => 'manual_1',
                    'match_type' => 'manual_match',
                    'match_label' => 'مطابقة يدوية (Manual)',
                    'direction' => 'inflow',
                    'date' => '2026-10-10',
                    'date_diff' => 4,
                    'amount' => 1500.00,
                    'bank_amount' => 1500.00,
                    'audit_note' => 'تأكيد إيداع مجمع حسب إفادة البنك',
                    'system_rows' => [
                        ['id' => 'sys_2', 'date' => '2026-10-10', 'doc_type' => 'قيد يومية', 'doc_number' => 'JV-2', 'description' => 'إيداع مجمع', 'amount' => 1500.00],
                    ],
                    'bank_rows' => [
                        ['id' => 'bnk_2', 'date' => '2026-10-12', 'type' => 'تحويل', 'notes' => 'جزء 1', 'amount' => 900.00],
                        ['id' => 'bnk_3', 'date' => '2026-10-14', 'type' => 'تحويل', 'notes' => 'جزء 2', 'amount' => 600.00],
                    ],
                ],
            ],
        ];

        $res = $this->actingAs($user)
            ->postJson('/tools/bank-reconciliation/export-statement', [
                'reconciliation' => $reconciliation,
            ])
            ->assertOk();

        $tmp = tempnam(sys_get_temp_dir(), 'bnk_note_').'.xlsx';
        file_put_contents($tmp, $res->streamedContent());
        $book = IOFactory::load($tmp);
        @unlink($tmp);

        $rows = $book->getSheetByName('الحركات المطابقة')->toArray(null, true, false, false);
        $headers = $rows[0];

        $typeCol = array_search('نوع المطابقة (Auto / Manual)', $headers, true);
        $noteCol = array_search('ملاحظة التسوية', $headers, true);

        $this->assertNotFalse($typeCol, 'Matched Audit Log sheet must include "نوع المطابقة (Auto / Manual)" column.');
        $this->assertNotFalse($noteCol, 'Matched Audit Log sheet must include "ملاحظة التسوية" column.');

        // Row 1 = Auto match, Row 2 = Manual match with audit note
        $this->assertEquals('آلي (Auto)', $rows[1][$typeCol]);
        $this->assertEquals('يدوي (Manual)', $rows[2][$typeCol]);
        $this->assertEquals('تأكيد إيداع مجمع حسب إفادة البنك', $rows[2][$noteCol]);
    }

    public function test_vendor_reconciliation_excel_export_includes_auto_manual_column_and_audit_note(): void
    {
        $user = User::factory()->create();

        $reconciliation = [
            'meta' => ['vendor_name' => 'شركة الصافي للأغذية'],
            'stats' => [
                'pass1_ref_exact_count' => 1,
                'pass2_date_proximity_count' => 0,
                'pass3_batch_count' => 0,
                'manual_match_count' => 1,
            ],
            'proof' => [
                'system_opening_balance' => 5000.00,
                'system_ending_balance' => 23450.00,
                'vendor_opening_balance' => 5000.00,
                'vendor_ending_balance' => 23450.00,
            ],
            'unmatched' => [
                'unrecorded_vendor_invoices' => [],
                'payments_in_transit' => [],
                'system_returns_not_credited' => [],
                'vendor_credit_notes_missing' => [],
                'price_discrepancies' => [],
                'system_invoices_missing_in_vendor' => [],
            ],
            'matched' => [
                [
                    'id' => 'charge_p1_1',
                    'match_type' => 'exact_ref_amount',
                    'match_label' => 'مطابقة مرجع ومبلغ (4512)',
                    'direction' => 'charge',
                    'date' => '2026-10-03',
                    'date_diff' => 1,
                    'amount' => 10000.00,
                    'vendor_amount' => 10000.00,
                    'audit_note' => '',
                    'system_rows' => [
                        ['id' => 'sys_1', 'date' => '2026-10-03', 'reference' => 'INV-4512', 'description' => 'فاتورة 4512', 'amount' => 10000.00],
                    ],
                    'vendor_rows' => [
                        ['id' => 'vnd_1', 'date' => '2026-10-02', 'reference' => '4512', 'description' => 'Invoice 4512', 'amount' => 10000.00],
                    ],
                ],
                [
                    'id' => 'manual_1',
                    'match_type' => 'manual_match',
                    'match_label' => 'ربط يدوي مجمّع (Manual Batch)',
                    'direction' => 'settlement',
                    'date' => '2026-10-15',
                    'date_diff' => 3,
                    'amount' => 18450.00,
                    'vendor_amount' => 18450.00,
                    'audit_note' => 'سداد مجمع لفواتير أكتوبر حسب إيميل المورد',
                    'system_rows' => [
                        ['id' => 'sys_2', 'date' => '2026-10-15', 'reference' => 'TRF-55', 'description' => 'حوالة مجمعة', 'amount' => 18450.00],
                    ],
                    'vendor_rows' => [
                        ['id' => 'vnd_2', 'date' => '2026-10-16', 'reference' => 'AL-1', 'description' => 'تخصيص 1', 'amount' => 10000.00],
                        ['id' => 'vnd_3', 'date' => '2026-10-18', 'reference' => 'AL-2', 'description' => 'تخصيص 2', 'amount' => 8450.00],
                    ],
                ],
            ],
        ];

        $res = $this->actingAs($user)
            ->postJson('/tools/vendor-reconciliation/export-statement', [
                'reconciliation' => $reconciliation,
            ])
            ->assertOk();

        $tmp = tempnam(sys_get_temp_dir(), 'vnd_note_').'.xlsx';
        file_put_contents($tmp, $res->streamedContent());
        $book = IOFactory::load($tmp);
        @unlink($tmp);

        $rows = $book->getSheetByName('العمليات المطابقة')->toArray(null, true, false, false);
        $headers = $rows[0];

        $typeCol = array_search('نوع المطابقة (Auto / Manual)', $headers, true);
        $noteCol = array_search('ملاحظة التسوية', $headers, true);

        $this->assertNotFalse($typeCol, 'Vendor Matched Audit Log sheet must include "نوع المطابقة (Auto / Manual)" column.');
        $this->assertNotFalse($noteCol, 'Vendor Matched Audit Log sheet must include "ملاحظة التسوية" column.');

        $this->assertEquals('آلي (Auto)', $rows[1][$typeCol]);
        $this->assertEquals('يدوي (Manual)', $rows[2][$typeCol]);
        $this->assertEquals('سداد مجمع لفواتير أكتوبر حسب إيميل المورد', $rows[2][$noteCol]);
    }

    public function test_compiled_vite_bundle_registers_reconciliation_workspace_and_build_dir_is_git_trackable(): void
    {
        $manifestPath = public_path('build/manifest.json');
        $this->assertFileExists($manifestPath);

        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        $appEntry = $manifest['resources/js/app.js']['file'] ?? null;
        $this->assertNotNull($appEntry, 'Vite manifest missing resources/js/app.js entry.');

        $bundlePath = public_path('build/'.$appEntry);
        $this->assertFileExists($bundlePath);

        $bundleJs = (string) file_get_contents($bundlePath);
        $this->assertStringContainsString('reconciliationWorkspace', $bundleJs);
        $this->assertMatchesRegularExpression('/window\.reconciliationWorkspace\s*=/', $bundleJs);
        $this->assertMatchesRegularExpression('/\.data\(\s*["\']reconciliationWorkspace["\']/', $bundleJs);

        // Ensure Shared Hosting Git deployments include pre-built public/build assets
        $gitignore = (string) file_get_contents(base_path('.gitignore'));
        $this->assertDoesNotMatchRegularExpression('/^\/?public\/build\/?$/m', $gitignore);
    }
}
