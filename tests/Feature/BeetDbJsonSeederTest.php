<?php

namespace Tests\Feature;

use App\Domains\Tools\Actions\ImportBeetJsonSnapshotAction;
use App\Domains\Tools\Models\ToolAccountingEntry;
use App\Domains\Tools\Models\ToolBranch;
use App\Domains\Tools\Models\ToolBranchMetric;
use App\Domains\Tools\Models\ToolCashierAudit;
use App\Domains\Tools\Models\ToolCashierInput;
use App\Domains\Tools\Models\ToolDevice;
use App\Domains\Tools\Models\ToolTransaction;
use App\Models\User;
use Database\Seeders\BeetDbJsonSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Tests\TestCase;

class BeetDbJsonSeederTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_beet_json_seeder_imports_globally_without_workspace_deduplicates_devices_and_is_idempotent(): void
    {
        $fixture = $this->writeFixtureJson();

        try {
            $action = app(ImportBeetJsonSnapshotAction::class);

            // Works globally even with zero workspaces in DB
            $first = $action->execute($fixture);

            $this->assertSame(2, $first['branches']);
            $this->assertSame(2, $first['devices']);
            $this->assertSame(1, $first['cashiers']);
            $this->assertSame(1, $first['metrics']);
            $this->assertSame(2, $first['transactions']);
            $this->assertSame(2, $first['cashier_inputs']);
            $this->assertSame(1, $first['cashier_audits']);
            $this->assertSame(1, $first['cash_entries']);
            $this->assertSame(1, $first['network_entries']);
            $this->assertSame(1, $first['branch_metrics']);
            $this->assertSame(1, $first['skipped_orphans']);

            $device = ToolDevice::where('device_number', '81096203')->firstOrFail();
            $this->assertSame(2, ToolTransaction::where('device_id', $device->id)->count());

            $this->assertDatabaseHas('tool_cashier_inputs', [
                'cashier_number' => '16',
                'bond_number' => null,
            ]);
            $this->assertDatabaseHas('tool_cashier_inputs', [
                'cashier_number' => '79',
                'bond_number' => '10845',
            ]);

            // Idempotent 2nd run must NOT duplicate any records
            $second = $action->execute($fixture);
            $this->assertSame(0, $second['branches']);
            $this->assertSame(0, $second['devices']);
            $this->assertSame(0, $second['transactions']);
            $this->assertSame(0, $second['cashier_inputs']);
            $this->assertSame(0, $second['cash_entries']);
            $this->assertSame(0, $second['network_entries']);

            $this->assertSame(2, ToolTransaction::count());
            $this->assertSame(2, ToolCashierInput::count());
            $this->assertSame(1, ToolCashierAudit::count());
            $this->assertSame(2, ToolAccountingEntry::count());
            $this->assertSame(1, ToolBranchMetric::count());

            // Deferred global activity log recorded with workspace_id = null and zero queued jobs
            app(DeferredCallbackCollection::class)->invoke();
            $this->assertDatabaseCount('jobs', 0);
            $this->assertDatabaseHas('activity_logs', [
                'workspace_id' => null,
                'event' => 'tool_seeded',
            ]);
        } finally {
            @unlink($fixture);
        }
    }

    public function test_beet_json_seeder_cli_and_replace_mode_are_visible_to_all_authenticated_users(): void
    {
        $fixture = $this->writeFixtureJson();

        try {
            app(BeetDbJsonSeeder::class)->run($fixture);

            $userA = User::factory()->create();
            $userB = User::factory()->create();

            $this->actingAs($userA)
                ->get('/tools/branch-directory')
                ->assertOk()
                ->assertViewHas('initialBranches', fn ($branches) => $branches->contains('name', 'توفير 22'));
            $this->actingAs($userB)
                ->get('/tools/cashier-inputs')
                ->assertOk()
                ->assertViewHas('initialInputs', fn ($inputs) => $inputs->contains('bond_number', '10845'));

            app(ImportBeetJsonSnapshotAction::class)->execute($fixture, replaceExisting: true);
            $this->assertSame(2, ToolTransaction::count());
            $this->assertSame(2, ToolBranch::count());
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

        $action = app(ImportBeetJsonSnapshotAction::class);
        $summary = $action->execute($realPath);

        $this->assertSame(15, $summary['branches']);
        $this->assertSame(47, $summary['devices']);
        $this->assertSame(29, $summary['cashiers']);
        $this->assertSame(5, $summary['metrics']);
        $this->assertSame(12664, $summary['transactions']);
        $this->assertSame(6675, $summary['cashier_inputs']);
        $this->assertSame(92, $summary['cash_entries']);
        $this->assertSame(483, $summary['network_entries']);
        $this->assertSame(0, $summary['skipped_orphans']);

        $second = $action->execute($realPath);
        $this->assertSame(0, $second['transactions']);
        $this->assertSame(12664, ToolTransaction::count());
        $this->assertSame(6675, ToolCashierInput::count());
        $this->assertSame(575, ToolAccountingEntry::count());
    }
}
