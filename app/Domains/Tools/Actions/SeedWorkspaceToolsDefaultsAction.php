<?php

namespace App\Domains\Tools\Actions;

use App\Domains\Tools\Models\ToolBranch;
use App\Domains\Tools\Models\ToolCashierUser;
use App\Domains\Tools\Models\ToolDevice;
use App\Domains\Tools\Models\ToolMetric;
use App\Shared\Support\ActivityRecorder;
use Illuminate\Support\Facades\DB;

class SeedWorkspaceToolsDefaultsAction
{
    /**
     * Idempotently populate the standard Beet Tofer branches, POS devices, cashiers, and metrics
     * scoped strictly to the given workspace.
     *
     * @return array{branches: int, devices: int, cashiers: int, metrics: int}
     */
    public function execute(int $workspaceId): array
    {
        return DB::transaction(function () use ($workspaceId): array {
            $defaultBranches = [
                ['code' => 6,  'name' => 'توفير 6',  'cost_center' => '105', 'acc_number' => '1111010015'],
                ['code' => 7,  'name' => 'توفير 7',  'cost_center' => '106', 'acc_number' => '1111010017'],
                ['code' => 8,  'name' => 'توفير 8',  'cost_center' => '107', 'acc_number' => '1111010010'],
                ['code' => 9,  'name' => 'توفير 9',  'cost_center' => '108', 'acc_number' => '1111010022'],
                ['code' => 10, 'name' => 'توفير 10', 'cost_center' => '109', 'acc_number' => '1111010023'],
                ['code' => 11, 'name' => 'توفير 11', 'cost_center' => '111', 'acc_number' => '1111010024'],
                ['code' => 12, 'name' => 'توفير 12', 'cost_center' => '112', 'acc_number' => '1111010025'],
                ['code' => 14, 'name' => 'توفير 14', 'cost_center' => '114', 'acc_number' => '1111010027'],
                ['code' => 16, 'name' => 'توفير 16', 'cost_center' => '116', 'acc_number' => '1111010033'],
                ['code' => 17, 'name' => 'توفير 17', 'cost_center' => '117', 'acc_number' => '1111010030'],
                ['code' => 18, 'name' => 'توفير 18', 'cost_center' => '118', 'acc_number' => '1111010037'],
                ['code' => 19, 'name' => 'توفير 19', 'cost_center' => '119', 'acc_number' => '1111010040'],
                ['code' => 20, 'name' => 'توفير 20', 'cost_center' => '120', 'acc_number' => '1111010042'],
                ['code' => 21, 'name' => 'توفير 21', 'cost_center' => '121', 'acc_number' => '1111010044'],
            ];

            $branchIdByCode = [];
            $branchesCreated = 0;

            foreach ($defaultBranches as $b) {
                $branch = ToolBranch::withoutGlobalScope('workspace')->firstOrCreate(
                    ['workspace_id' => $workspaceId, 'acc_number' => $b['acc_number']],
                    ['name' => $b['name'], 'cost_center' => $b['cost_center']],
                );
                if ($branch->wasRecentlyCreated) {
                    $branchesCreated++;
                }
                $branchIdByCode[$b['code']] = $branch->id;
            }

            // Deduplicated POS devices from legacy DeviceSeeder
            $defaultDevices = [
                [6, '81393557'], [6, '63282484'], [6, '64217119'],
                [7, '81386544'], [7, '63282476'], [7, '15100002'],
                [8, '81826252'], [8, '81096203'], [8, '15100003'],
                [9, '81397918'], [9, '81393341'], [9, '63282488'], [9, '81382929'],
                [10, '81392710'], [10, '64217132'], [10, '63282480'],
                [11, '81826331'], [11, '81096215'], [11, '64217162'],
                [12, '81388125'], [12, '81096207'], [12, '64217165'],
                [14, '81391322'], [14, '81382924'], [14, '81382902'],
                [16, '81395291'], [16, '81096219'], [16, '15100430'],
                [17, '81550085'], [17, '81382893'],
                [18, '81826262'],
                [19, '81555580'],
                [20, '81394365'], [20, '63211983'],
            ];

            $devicesCreated = 0;
            foreach ($defaultDevices as [$code, $devNum]) {
                $device = ToolDevice::withoutGlobalScope('workspace')->firstOrCreate(
                    ['workspace_id' => $workspaceId, 'device_number' => $devNum],
                    ['branch_id' => $branchIdByCode[$code]],
                );
                if ($device->wasRecentlyCreated) {
                    $devicesCreated++;
                }
            }

            $defaultCashiers = [
                [21, '2', 2023], [21, '3', 2025],
                [6, '24', 207], [6, '25', 208],
                [11, '42', 205], [11, '43', 206],
                [9, '34', 213], [9, '35', 214],
                [7, '26', 209], [7, '27', 210],
                [8, '16', 203], [8, '17', 204], [8, '66', 248],
                [10, '36', 215], [10, '37', 216],
                [12, '44', 219], [12, '45', 220],
                [14, '48', 221], [14, '49', 222],
                [17, '55', 241], [17, '54', 242],
                [16, '58', 243], [16, '57', 244],
                [18, '63', 245], [18, '62', 246],
                [19, '68', 249], [19, '67', 250],
                [20, '70', 251], [20, '71', 252],
            ];

            $cashiersCreated = 0;
            foreach ($defaultCashiers as [$code, $cashierNum, $extUserId]) {
                $cu = ToolCashierUser::withoutGlobalScope('workspace')->firstOrCreate(
                    ['workspace_id' => $workspaceId, 'external_user_id' => $extUserId],
                    ['branch_id' => $branchIdByCode[$code], 'cashier_number' => $cashierNum],
                );
                if ($cu->wasRecentlyCreated) {
                    $cashiersCreated++;
                }
            }

            $defaultMetrics = [
                ['key' => 'sales_today',   'name' => 'مبيعات اليوم',             'category' => 'sales', 'order' => 1],
                ['key' => 'sales_smoke',   'name' => 'مبيعات الدخان',            'category' => 'sales', 'order' => 2],
                ['key' => 'sales_telecom', 'name' => 'مبيعات الاتصالات',         'category' => 'sales', 'order' => 3],
                ['key' => 'sales_dezrt',   'name' => 'مبيعات الدزرت',            'category' => 'sales', 'order' => 4],
                ['key' => 'sales_veeb',    'name' => 'مبيعات الفيبات + التيريا', 'category' => 'sales', 'order' => 5],
            ];

            $metricsCreated = 0;
            foreach ($defaultMetrics as $m) {
                $metric = ToolMetric::withoutGlobalScope('workspace')->firstOrCreate(
                    ['workspace_id' => $workspaceId, 'key' => $m['key']],
                    ['name' => $m['name'], 'category' => $m['category'], 'order' => $m['order']],
                );
                if ($metric->wasRecentlyCreated) {
                    $metricsCreated++;
                }
            }

            ActivityRecorder::record(
                workspaceId: $workspaceId,
                subjectType: 'ToolDirectory',
                subjectId: $workspaceId,
                subjectTitle: 'Default Branches, Devices & Metrics',
                event: 'tool_seeded',
                properties: [
                    'branches' => $branchesCreated,
                    'devices' => $devicesCreated,
                    'cashiers' => $cashiersCreated,
                    'metrics' => $metricsCreated,
                ],
            );

            return [
                'branches' => $branchesCreated,
                'devices' => $devicesCreated,
                'cashiers' => $cashiersCreated,
                'metrics' => $metricsCreated,
            ];
        });
    }
}
