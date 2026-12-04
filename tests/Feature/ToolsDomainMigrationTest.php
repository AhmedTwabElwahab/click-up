<?php

namespace Tests\Feature;

use App\Domains\Hierarchy\Actions\CreateTaskListAction;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\Workspace;
use App\Domains\Tools\Actions\SeedWorkspaceToolsDefaultsAction;
use App\Domains\Tools\Models\ToolAccountingEntry;
use App\Domains\Tools\Models\ToolBranch;
use App\Domains\Tools\Models\ToolCashierAudit;
use App\Domains\Tools\Models\ToolCashierInput;
use App\Domains\Tools\Models\ToolCashierUser;
use App\Domains\Tools\Models\ToolDevice;
use App\Domains\Tools\Models\ToolTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ToolsDomainMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function bootstrapWorkspace(string $slug = 'tools-ws'): array
    {
        $user = User::factory()->create(['name' => 'Ahmed Architect']);
        $workspace = Workspace::create([
            'name' => "Workspace {$slug}",
            'slug' => $slug,
            'owner_id' => $user->id,
        ]);
        $workspace->users()->attach($user->id, ['role' => 'admin']);

        session(['current_workspace_id' => $workspace->id]);
        $space = Space::create([
            'workspace_id' => $workspace->id,
            'name' => 'Operations',
            'color' => '#4F46E5',
            'icon' => 'layers',
            'order' => 0,
        ]);
        $list = app(CreateTaskListAction::class)->execute($space, 'Follow-ups');
        session()->forget('current_workspace_id');

        return [$workspace, $user, $list];
    }

    public function test_sidebar_and_all_six_migrated_tool_pages_render_and_expose_convert_to_task(): void
    {
        [$workspace, $user] = $this->bootstrapWorkspace('tools-ui');

        // Main workspace sidebar exposes collapsible Tools section (without removed Anjaz/Jahiziya)
        $this->actingAs($user)
            ->get('/')
            ->assertOk()
            ->assertSee('data-sidebar-tools-section', false)
            ->assertSee('/tools/cashier-inputs', false)
            ->assertDontSee('/tools/jahiziya', false);

        foreach ([
            '/tools',
            '/tools/cashier-inputs',
            '/tools/transaction-import',
            '/tools/balance-audits',
            '/tools/accounting-exports',
            '/tools/branch-directory',
            '/tools/branch-metrics',
        ] as $url) {
            $this->actingAs($user)
                ->get($url)
                ->assertOk()
                ->assertSee('data-convert-to-task-modal', false);
        }

        // Removed Anjaz/Jahiziya route returns 404
        $this->actingAs($user)
            ->get('/tools/jahiziya')
            ->assertNotFound();
    }

    public function test_branch_directory_cashier_inputs_imports_accounting_exports_and_discrepancies_work_end_to_end(): void
    {
        [$workspace, $user, $list] = $this->bootstrapWorkspace('tools-e2e');

        // 1. Seed workspace defaults idempotently
        $this->actingAs($user)
            ->postJson('/tools/branch-directory/seed-defaults')
            ->assertOk()
            ->assertJsonPath('seeded.branches', 14)
            ->assertJsonPath('seeded.metrics', 5);

        $branch = ToolBranch::where('acc_number', '1111010010') // توفير 8
            ->firstOrFail();

        // 2. Import POS Transactions CSV matched automatically to Device 81096203 (Branch 8)
        $txCsv = "device_number,amount,date\n81096203,1500.00,2026-12-04\n99999999,250.00,2026-12-04\n";
        $txFile = UploadedFile::fake()->createWithContent('tx.csv', $txCsv);

        $this->actingAs($user)
            ->postJson('/tools/transaction-import', ['file' => $txFile])
            ->assertCreated()
            ->assertJsonPath('imported_count', 1)
            ->assertJsonPath('unmatched_devices.0', '99999999')
            ->assertJsonPath('transactions.0.creator.name', 'Ahmed Architect');

        $this->assertDatabaseHas('tool_transactions', [
            'branch_id' => $branch->id,
            'amount' => 1500.00,
            'created_by' => $user->id,
        ]);

        // 3. Bulk store Cashier Inputs (Cash 800, Network 1400, Return 50, Bond 77)
        $this->actingAs($user)
            ->postJson('/tools/cashier-inputs', [
                'input_date' => '2026-12-04',
                'rows' => [
                    [
                        'branch_id' => $branch->id,
                        'cashier_number' => '16',
                        'cash_value' => 800,
                        'network_value' => 1400,
                        'sales_return' => 50,
                        'bond_number' => '77',
                    ],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('created_count', 1)
            ->assertJsonPath('inputs.0.creator.name', 'Ahmed Architect');

        // 4. Import Balance Audit CSV for external_user_id 203 (Branch 8, Cashier 16) with balance 2300 (diff = +50)
        $balCsv = "user_id,balance,date\n203,2300.00,2026-12-04\n";
        $balFile = UploadedFile::fake()->createWithContent('balances.csv', $balCsv);

        $this->actingAs($user)
            ->postJson('/tools/balance-audits/import', ['file' => $balFile])
            ->assertCreated()
            ->assertJsonPath('imported_count', 1)
            ->assertJsonPath('audits.0.creator.name', 'Ahmed Architect');

        // 5. Export Network Accounting Entries -> generates 3 rows (debit 1500, credit 1400, diff credit 100 on 3221010004)
        $netRes = $this->actingAs($user)
            ->post('/tools/accounting-exports/network', ['date' => '2026-12-04'])
            ->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $netRes->headers->get('content-type')
        );

        $this->assertDatabaseHas('tool_accounting_entries', [
            'entry_type' => ToolAccountingEntry::TYPE_NETWORK,
            'account_number' => '3221010004',
            'credit_local' => 100.00,
        ]);

        // 6. Export Cash Accounting Entries -> includes bond 77 description
        $this->actingAs($user)
            ->post('/tools/accounting-exports/cash', ['date' => '2026-12-04'])
            ->assertOk();

        $cashEntry = ToolAccountingEntry::where('entry_type', ToolAccountingEntry::TYPE_CASH)
            ->where('account_number', $branch->acc_number)
            ->firstOrFail();
        $this->assertStringContainsString('77', $cashEntry->description);

        // 7. Export Box Audit Excel (single + range modes)
        $this->actingAs($user)
            ->post('/tools/accounting-exports/audits', [
                'export_type' => 'single',
                'date' => '2026-12-04',
            ])
            ->assertOk();

        $this->actingAs($user)
            ->post('/tools/accounting-exports/audits', [
                'export_type' => 'range',
                'from_date' => '2026-12-01',
                'to_date' => '2026-12-05',
            ])
            ->assertOk();

        // 8. Branch Metrics import & date-filtered Excel export
        $this->actingAs($user)
            ->postJson('/tools/branch-metrics/import', [
                'branch_id' => $branch->id,
                'date' => '2026-12-04',
                'metrics' => [
                    ['key' => 'sales_today', 'value' => 12500.50],
                    ['key' => 'sales_smoke', 'value' => 3200.00],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('status', true);

        $this->actingAs($user)
            ->get('/tools/branch-metrics/export?date=2026-12-04')
            ->assertOk();

        // 9. Verify Convert to Task creates a real Task in the chosen TaskList (e.g. Box Discrepancy follow-up)
        $this->actingAs($user)
            ->postJson("/lists/{$list->id}/tasks", [
                'title' => 'مراجعة فرق صندوق كاشير 16 — توفير 8 (+50.00)',
                'description' => 'Generated from Accounting Exports Discrepancy',
                'priority' => 'high',
            ])
            ->assertCreated()
            ->assertJsonPath('task.title', 'مراجعة فرق صندوق كاشير 16 — توفير 8 (+50.00)');

        // Deferred global tool activity logs recorded with nullable workspace_id and zero queue jobs
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseHas('activity_logs', [
            'workspace_id' => null,
            'user_id' => $user->id,
            'event' => 'tool_exported',
        ]);
    }

    public function test_tools_data_is_globally_shared_across_all_authenticated_users_while_tasks_stay_isolated(): void
    {
        [$wsA, $userA, $listA] = $this->bootstrapWorkspace('tools-shared-a');
        [$wsB, $userB] = $this->bootstrapWorkspace('tools-shared-b');
        $userNoWorkspace = User::factory()->create(['name' => 'Standalone Analyst']);

        // User A seeds defaults and creates shared records in Tools
        $this->actingAs($userA)
            ->postJson('/tools/branch-directory/seed-defaults')
            ->assertOk();

        $branch = ToolBranch::firstOrFail();

        $createdRes = $this->actingAs($userA)
            ->postJson('/tools/cashier-inputs', [
                'input_date' => '2026-12-04',
                'rows' => [[
                    'branch_id' => $branch->id,
                    'cashier_number' => '10',
                    'cash_value' => 500,
                    'network_value' => 300,
                    'sales_return' => 0,
                ]],
            ])
            ->assertCreated();
        $inputId = $createdRes->json('inputs.0.id');

        // User B (different workspace) immediately sees User A's branch & cashier input + creator attribution
        $this->actingAs($userB)
            ->get('/tools/cashier-inputs')
            ->assertOk()
            ->assertSee($userA->name)
            ->assertViewHas('initialInputs', fn ($inputs) => $inputs->contains(fn ($i) => $i->id === $inputId && $i->branch?->name === $branch->name && $i->creator?->id === $userA->id));

        // User C (no workspace at all) can also access /tools/* seamlessly via auth-only middleware
        $this->actingAs($userNoWorkspace)
            ->get('/tools')
            ->assertOk()
            ->assertSee('Workspace Tools');

        $this->actingAs($userNoWorkspace)
            ->get('/tools/branch-directory')
            ->assertOk()
            ->assertViewHas('initialBranches', fn ($branches) => $branches->contains('name', $branch->name));

        // User B can update User A's shared cashier input — preserves created_by=User A and sets updated_by=User B
        $this->actingAs($userB)
            ->patchJson("/tools/cashier-inputs/{$inputId}", [
                'input_date' => '2026-12-04',
                'branch_id' => $branch->id,
                'cashier_number' => '10',
                'cash_value' => 650,
                'network_value' => 300,
                'sales_return' => 0,
            ])
            ->assertOk()
            ->assertJsonPath('input.creator.id', $userA->id)
            ->assertJsonPath('input.updater.id', $userB->id);

        $this->assertDatabaseHas('tool_cashier_inputs', [
            'id' => $inputId,
            'created_by' => $userA->id,
            'updated_by' => $userB->id,
            'cash_value' => 650,
        ]);

        // User B can also delete the shared record
        $this->actingAs($userB)
            ->deleteJson("/tools/cashier-inputs/{$inputId}")
            ->assertOk()
            ->assertJsonPath('deleted', true);

        // Meanwhile, Tasks & Hierarchy MUST remain strictly isolated per workspace
        $this->actingAs($userB)
            ->getJson("/lists/{$listA->id}/projection")
            ->assertNotFound();

        $this->actingAs($userNoWorkspace)
            ->get('/')
            ->assertForbidden();
    }
}
