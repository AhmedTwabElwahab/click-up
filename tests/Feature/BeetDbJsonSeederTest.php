<?php

namespace Tests\Feature;

use App\Domains\Hierarchy\Models\Workspace;
use App\Domains\Tools\Actions\ImportBeetJsonSnapshotAction;
use App\Domains\Tools\Models\ToolAccountingEntry;
use App\Domains\Tools\Models\ToolBranch;
use App\Domains\Tools\Models\ToolBranchMetric;
use App\Domains\Tools\Models\ToolCashierAudit;
use App\Domains\Tools\Models\ToolCashierInput;
use App\Domains\Tools\Models\ToolCashierUser;
use App\Domains\Tools\Models\ToolDevice;
use App\Domains\Tools\Models\ToolMetric;
use App\Domains\Tools\Models\ToolTransaction;
use App\Models\User;
use Database\Seeders\BeetDbJsonSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Tests\TestCase;

class BeetDbJsonSeederTest extends TestCase
{
    use RefreshDatabase;

    private function createWorkspace(string $slug): Workspace
    {
        $user = User::factory()->create();
        $workspace = Workspace::create([
            'name' => "WS {$slug}",
            'slug' => $slug,
            'owner_id' => $user->id,
        ]);
        $workspace->users()->attach($user->id, ['role' => 'admin']);

        return $workspace;
    }

    private function writeFixtureJson(): string
    {
        $payload = [
            ['type' => 'header', 'version' => '5.2.2'],
            ['type' => 'database', 'name' => 'u260370518_beet_db'],
            [
                'type' => 'table',
                'name' => 'branches',
                'data' => [
                    ['id' => '8', 'name' => 'توفير 8', 'cost_center' => '107', 'acc_number' => '1111010010', 'created_at' => null, 'updated_at' => null],
                    ['id' => '22', 'name' => 'توفير 22', 'cost_center' => '122', 'acc_number' => '1111010049', 'created_at' => null, 'updated_at' => null],
                ],
            ],
            [
                'type' => 'table',
                'name' => 'devices',
                'data' => [
                    ['id' => '4', 'branch_id' => '8', 'device_number' => '81096203', 'created_at' => null, 'updated_at' => null],
                    ['id' => '21', 'branch_id' => '8', 'device_number' => '81096203', 'created_at' => null, 'updated_at' => null],
                    ['id' => '49', 'branch_id' => '22', 'device_number' => '15720734', 'created_at' => '2026-11-11 12:53:28', 'updated_at' => '2026-11-11 12:53:28'],
                ],
            ],
            [
                'type' => 'table',
                'name' => 'cashier_users',
                'data' => [
                    ['id' => '1', 'branch_id' => '8', 'user_id' => '203', 'cashier_number' => '16', 'created_at' => null, 'updated_at' => null],
                ],
            ],
            [
                'type' => 'table',
                'name' => 'metrics',
                'data' => [
                    ['id' => '2', 'key' => 'sales_today', 'name' => 'مبيعات اليوم', 'category' => 'sales', 'order' => '1', 'created_at' => '2026-07-01 20:45:16', 'updated_at' => '2026-07-01 20:45:16'],
                ],
            ],
            [
                'type' => 'table',
                'name' => 'transactions',
                'data' => [
                    ['id' => '1', 'branch_id' => '8', 'device_id' => '4', 'amount' => '1200.50', 'transaction_date' => '2026-12-01', 'created_at' => '2026-12-02 10:00:00', 'updated_at' => '2026-12-02 10:00:00'],
                    ['id' => '2', 'branch_id' => '8', 'device_id' => '21', 'amount' => '350.00', 'transaction_date' => '2026-12-01', 'created_at' => '2026-12-02 10:05:00', 'updated_at' => '2026-12-02 10:05:00'],
                    // Orphan legacy device_id should be skipped safely without crashing
                    ['id' => '3', 'branch_id' => '8', 'device_id' => '9999', 'amount' => '10.00', 'transaction_date' => '2026-12-01', 'created_at' => null, 'updated_at' => null],
                ],
            ],
            [
                'type' => 'table',
                'name' => 'cashier_inputs',
                'data' => [
                    ['id' => '10', 'cashier_number' => '16', 'branch_id' => '8', 'cash_value' => '800.00', 'network_value' => '1200.50', 'bond_number' => '0.00', 'sales_return' => '15.00', 'input_date' => '2026-12-01', 'created_at' => '2026-12-02 10:10:00', 'updated_at' => '2026-12-02 10:10:00'],
                    ['id' => '11', 'cashier_number' => '79', 'branch_id' => '22', 'cash_value' => '500.00', 'network_value' => '400.00', 'bond_number' => '10845.00', 'sales_return' => '0.00', 'input_date' => '2026-12-01', 'created_at' => '2026-12-02 10:12:00', 'updated_at' => '2026-12-02 10:12:00'],
                ],
            ],
            [
                'type' => 'table',
                'name' => 'cashier_audits',
                'data' => [
                    ['id' => '1', 'branch_id' => '8', 'user_id' => '203', 'cashier_number' => '16', 'balance' => '2015.50', 'audit_date' => '2026-12-01', 'created_at' => null, 'updated_at' => null],
                ],
            ],
            [
                'type' => 'table',
                'name' => 'cashier_entries',
                'data' => [
                    ['id' => '1', 'account_number' => '1111010008', 'analytical_account' => '', 'description' => 'قيد نقد', 'debit_local' => '0.00', 'credit_local' => '800.00', 'currency' => 'SAR', 'cost_center' => '107', 'due_date' => '2026-12-01', 'created_at' => '2026-12-02 11:30:32', 'updated_at' => '2026-12-02 11:30:32'],
                ],
            ],
            [
                'type' => 'table',
                'name' => 'network_entries',
                'data' => [
                    ['id' => '1', 'account_number' => '1112010002', 'analytical_account' => '2', 'description' => 'قيد شبكة', 'debit_local' => '1200.50', 'credit_local' => '0.00', 'currency' => 'SAR', 'cost_center' => '107', 'due_date' => '2026-12-01', 'created_at' => '2026-12-02 11:30:32', 'updated_at' => '2026-12-02 11:30:32'],
                ],
            ],
            [
                'type' => 'table',
                'name' => 'branch_metrics',
                'data' => [
                    ['id' => '1', 'branch_id' => '8', 'metric_id' => '2', 'metric_date' => '2026-12-01', 'value' => '9500.00', 'created_at' => null, 'updated_at' => null],
                ],
            ],
        ];

        $path = storage_path('framework/testing/beet_fixture_'.uniqid().'.json');
        @mkdir(dirname($path), 0777, true);
        file_put_contents($path, json_encode($payload, JSON_UNESCAPED_UNICODE));

        return $path;
    }

    public function test_beet_json_seeder_imports_all_tables_deduplicates_devices_and_is_idempotent(): void
    {
        $ws = $this->createWorkspace('beet-fixture');
        $fixture = $this->writeFixtureJson();

        try {
            $action = app(ImportBeetJsonSnapshotAction::class);

            $first = $action->execute($ws->id, $fixture);

            $this->assertSame(2, $first['branches']);
            $this->assertSame(2, $first['devices']); // Deduplicated 3 -> 2
            $this->assertSame(1, $first['cashiers']);
            $this->assertSame(1, $first['metrics']);
            $this->assertSame(2, $first['transactions']); // 2 valid mapped across both legacy IDs 4 & 21; 1 orphan skipped
            $this->assertSame(2, $first['cashier_inputs']);
            $this->assertSame(1, $first['cashier_audits']);
            $this->assertSame(1, $first['cash_entries']);
            $this->assertSame(1, $first['network_entries']);
            $this->assertSame(1, $first['branch_metrics']);
            $this->assertSame(1, $first['skipped_orphans']);

            // Verify both legacy device IDs (4 and 21) mapped onto the single deduplicated ToolDevice
            $device = ToolDevice::withoutGlobalScope('workspace')
                ->where('workspace_id', $ws->id)
                ->where('device_number', '81096203')
                ->firstOrFail();
            $this->assertSame(2, ToolTransaction::withoutGlobalScope('workspace')
                ->where('workspace_id', $ws->id)
                ->where('device_id', $device->id)
                ->count());

            // Verify bond_number normalization ("0.00" -> null, "10845.00" -> "10845")
            $this->assertDatabaseHas('tool_cashier_inputs', [
                'workspace_id' => $ws->id,
                'cashier_number' => '16',
                'bond_number' => null,
            ]);
            $this->assertDatabaseHas('tool_cashier_inputs', [
                'workspace_id' => $ws->id,
                'cashier_number' => '79',
                'bond_number' => '10845',
            ]);

            // Idempotent 2nd run must NOT duplicate any records
            $second = $action->execute($ws->id, $fixture);
            $this->assertSame(0, $second['branches']);
            $this->assertSame(0, $second['devices']);
            $this->assertSame(0, $second['transactions']);
            $this->assertSame(0, $second['cashier_inputs']);
            $this->assertSame(0, $second['cash_entries']);
            $this->assertSame(0, $second['network_entries']);

            $this->assertSame(2, ToolTransaction::withoutGlobalScope('workspace')->where('workspace_id', $ws->id)->count());
            $this->assertSame(2, ToolCashierInput::withoutGlobalScope('workspace')->where('workspace_id', $ws->id)->count());
            $this->assertSame(1, ToolCashierAudit::withoutGlobalScope('workspace')->where('workspace_id', $ws->id)->count());
            $this->assertSame(2, ToolAccountingEntry::withoutGlobalScope('workspace')->where('workspace_id', $ws->id)->count());
            $this->assertSame(1, ToolBranchMetric::withoutGlobalScope('workspace')->where('workspace_id', $ws->id)->count());

            // Deferred activity log recorded with zero queued jobs
            app(DeferredCallbackCollection::class)->invoke();
            $this->assertDatabaseCount('jobs', 0);
            $this->assertDatabaseHas('activity_logs', [
                'workspace_id' => $ws->id,
                'event' => 'tool_seeded',
            ]);
        } finally {
            @unlink($fixture);
        }
    }

    public function test_beet_json_seeder_enforces_workspace_isolation_and_replace_mode(): void
    {
        $wsA = $this->createWorkspace('beet-iso-a');
        $wsB = $this->createWorkspace('beet-iso-b');
        $fixture = $this->writeFixtureJson();

        try {
            $seeder = app(BeetDbJsonSeeder::class);
            $seeder->run($wsA->id, $fixture);

            // Workspace B must remain completely untouched
            $this->assertSame(2, ToolBranch::withoutGlobalScope('workspace')->where('workspace_id', $wsA->id)->count());
            $this->assertSame(0, ToolBranch::withoutGlobalScope('workspace')->where('workspace_id', $wsB->id)->count());
            $this->assertSame(2, ToolTransaction::withoutGlobalScope('workspace')->where('workspace_id', $wsA->id)->count());
            $this->assertSame(0, ToolTransaction::withoutGlobalScope('workspace')->where('workspace_id', $wsB->id)->count());

            // Seed Workspace B too, then verify replaceExisting on A does NOT wipe B
            $seeder->run($wsB->id, $fixture);
            app(ImportBeetJsonSnapshotAction::class)->execute($wsA->id, $fixture, replaceExisting: true);

            $this->assertSame(2, ToolTransaction::withoutGlobalScope('workspace')->where('workspace_id', $wsA->id)->count());
            $this->assertSame(2, ToolTransaction::withoutGlobalScope('workspace')->where('workspace_id', $wsB->id)->count());
        } finally {
            @unlink($fixture);
        }
    }

    public function test_real_beet_json_snapshot_imports_complete_production_dataset_idempotently(): void
    {
        $realPath = base_path('u260370518_beet_db.json');
        if (! is_file($realPath)) {
            $this->markTestSkipped('u260370518_beet_db.json not present in workspace root.');
        }

        $ws = $this->createWorkspace('beet-real');
        $action = app(ImportBeetJsonSnapshotAction::class);

        $summary = $action->execute($ws->id, $realPath);

        $this->assertSame(15, $summary['branches']);
        $this->assertSame(47, $summary['devices']);
        $this->assertSame(29, $summary['cashiers']);
        $this->assertSame(5, $summary['metrics']);
        $this->assertSame(12664, $summary['transactions']);
        $this->assertSame(6675, $summary['cashier_inputs']);
        $this->assertSame(92, $summary['cash_entries']);
        $this->assertSame(483, $summary['network_entries']);
        $this->assertSame(0, $summary['skipped_orphans']);

        $this->assertDatabaseHas('tool_branches', [
            'workspace_id' => $ws->id,
            'name' => 'توفير 22',
            'cost_center' => '122',
            'acc_number' => '1111010049',
        ]);

        // Second run must be completely idempotent
        $second = $action->execute($ws->id, $realPath);
        $this->assertSame(0, $second['transactions']);
        $this->assertSame(0, $second['cashier_inputs']);
        $this->assertSame(12664, ToolTransaction::withoutGlobalScope('workspace')->where('workspace_id', $ws->id)->count());
        $this->assertSame(6675, ToolCashierInput::withoutGlobalScope('workspace')->where('workspace_id', $ws->id)->count());
        $this->assertSame(575, ToolAccountingEntry::withoutGlobalScope('workspace')->where('workspace_id', $ws->id)->count());
    }
}
