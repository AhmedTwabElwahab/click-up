<?php

namespace App\Domains\Tools\Actions;

use App\Domains\Tools\Models\ToolAccountingEntry;
use App\Domains\Tools\Models\ToolBranch;
use App\Domains\Tools\Models\ToolCashierUser;
use App\Domains\Tools\Models\ToolDevice;
use App\Domains\Tools\Models\ToolMetric;
use App\Shared\Support\ActivityRecorder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class ImportBeetJsonSnapshotAction
{
    private const INSERT_CHUNK_SIZE = 250;

    /**
     * Idempotently import a phpMyAdmin JSON export (`u260370518_beet_db.json`) into the
     * tenant-isolated `tool_*` tables for a specific workspace.
     *
     * @return array{
     *     branches: int,
     *     devices: int,
     *     cashiers: int,
     *     metrics: int,
     *     transactions: int,
     *     cashier_inputs: int,
     *     cashier_audits: int,
     *     cash_entries: int,
     *     network_entries: int,
     *     branch_metrics: int,
     *     skipped_orphans: int,
     *     skipped_tables: array<int, string>,
     * }
     */
    public function execute(
        int $workspaceId,
        ?string $jsonPath = null,
        bool $replaceExisting = false,
    ): array {
        $resolvedPath = $jsonPath ?: base_path('u260370518_beet_db.json');
        $tables = $this->loadTables($resolvedPath);
        $startedAt = microtime(true);
        $now = now()->toDateTimeString();

        $summary = DB::transaction(function () use ($workspaceId, $tables, $replaceExisting, $now): array {
            $skippedOrphans = 0;
            $skippedTables = [];

            // 1. Branches (idempotent by workspace_id + acc_number)
            $branchIdMap = [];
            $branchesCreated = 0;
            foreach ($tables['branches'] ?? [] as $row) {
                $accNumber = trim((string) ($row['acc_number'] ?? ''));
                $name = trim((string) ($row['name'] ?? ''));
                if ($accNumber === '' || $name === '') {
                    $skippedOrphans++;

                    continue;
                }

                $branch = ToolBranch::withoutGlobalScope('workspace')->firstOrCreate(
                    ['workspace_id' => $workspaceId, 'acc_number' => $accNumber],
                    [
                        'name' => $name,
                        'cost_center' => trim((string) ($row['cost_center'] ?? '')),
                    ],
                );
                if ($branch->wasRecentlyCreated) {
                    $branchesCreated++;
                }

                if (isset($row['id'])) {
                    $branchIdMap[(string) $row['id']] = $branch->id;
                }
            }

            // 2. POS Devices (deduplicate duplicate legacy device_number rows while mapping ALL legacy IDs)
            $deviceIdMap = [];
            $devicesCreated = 0;
            foreach ($tables['devices'] ?? [] as $row) {
                $legacyBranchId = (string) ($row['branch_id'] ?? '');
                $deviceNumber = trim((string) ($row['device_number'] ?? ''));
                if ($deviceNumber === '' || ! isset($branchIdMap[$legacyBranchId])) {
                    $skippedOrphans++;

                    continue;
                }

                $device = ToolDevice::withoutGlobalScope('workspace')->firstOrCreate(
                    ['workspace_id' => $workspaceId, 'device_number' => $deviceNumber],
                    ['branch_id' => $branchIdMap[$legacyBranchId]],
                );
                if ($device->wasRecentlyCreated) {
                    $devicesCreated++;
                }

                if (isset($row['id'])) {
                    $deviceIdMap[(string) $row['id']] = $device->id;
                }
            }

            // 3. Cashier Users (idempotent by workspace_id + external_user_id)
            $cashiersCreated = 0;
            foreach ($tables['cashier_users'] ?? [] as $row) {
                $legacyBranchId = (string) ($row['branch_id'] ?? '');
                $externalUserId = (int) ($row['user_id'] ?? 0);
                if ($externalUserId <= 0 || ! isset($branchIdMap[$legacyBranchId])) {
                    $skippedOrphans++;

                    continue;
                }

                $cashier = ToolCashierUser::withoutGlobalScope('workspace')->firstOrCreate(
                    ['workspace_id' => $workspaceId, 'external_user_id' => $externalUserId],
                    [
                        'branch_id' => $branchIdMap[$legacyBranchId],
                        'cashier_number' => trim((string) ($row['cashier_number'] ?? '')),
                    ],
                );
                if ($cashier->wasRecentlyCreated) {
                    $cashiersCreated++;
                }
            }

            // 4. Metrics (idempotent by workspace_id + key)
            $metricIdMap = [];
            $metricsCreated = 0;
            foreach ($tables['metrics'] ?? [] as $row) {
                $key = trim((string) ($row['key'] ?? ''));
                if ($key === '') {
                    $skippedOrphans++;

                    continue;
                }

                $metric = ToolMetric::withoutGlobalScope('workspace')->firstOrCreate(
                    ['workspace_id' => $workspaceId, 'key' => $key],
                    [
                        'name' => trim((string) ($row['name'] ?? $key)),
                        'category' => isset($row['category']) ? trim((string) $row['category']) : null,
                        'order' => (int) ($row['order'] ?? 0),
                    ],
                );
                if ($metric->wasRecentlyCreated) {
                    $metricsCreated++;
                }

                if (isset($row['id'])) {
                    $metricIdMap[(string) $row['id']] = $metric->id;
                }
            }

            // 5. Historical POS Transactions
            $transactionsCreated = $this->seedHistoricalTable(
                table: 'tool_transactions',
                workspaceId: $workspaceId,
                replaceExisting: $replaceExisting,
                sourceRows: $tables['transactions'] ?? [],
                skippedTables: $skippedTables,
                mapRow: function (array $row) use ($workspaceId, $branchIdMap, $deviceIdMap, $now, &$skippedOrphans): ?array {
                    $legacyBranchId = (string) ($row['branch_id'] ?? '');
                    $legacyDeviceId = (string) ($row['device_id'] ?? '');
                    $date = trim((string) ($row['transaction_date'] ?? ''));

                    if ($date === '' || ! isset($branchIdMap[$legacyBranchId]) || ! isset($deviceIdMap[$legacyDeviceId])) {
                        $skippedOrphans++;

                        return null;
                    }

                    return [
                        'workspace_id' => $workspaceId,
                        'branch_id' => $branchIdMap[$legacyBranchId],
                        'device_id' => $deviceIdMap[$legacyDeviceId],
                        'amount' => (float) ($row['amount'] ?? 0),
                        'transaction_date' => $date,
                        'created_at' => $this->normalizeTimestamp($row['created_at'] ?? null, $now),
                        'updated_at' => $this->normalizeTimestamp($row['updated_at'] ?? null, $now),
                    ];
                },
            );

            // 6. Historical Cashier Inputs
            $cashierInputsCreated = $this->seedHistoricalTable(
                table: 'tool_cashier_inputs',
                workspaceId: $workspaceId,
                replaceExisting: $replaceExisting,
                sourceRows: $tables['cashier_inputs'] ?? [],
                skippedTables: $skippedTables,
                mapRow: function (array $row) use ($workspaceId, $branchIdMap, $now, &$skippedOrphans): ?array {
                    $legacyBranchId = (string) ($row['branch_id'] ?? '');
                    $date = trim((string) ($row['input_date'] ?? ''));

                    if ($date === '' || ! isset($branchIdMap[$legacyBranchId])) {
                        $skippedOrphans++;

                        return null;
                    }

                    return [
                        'workspace_id' => $workspaceId,
                        'branch_id' => $branchIdMap[$legacyBranchId],
                        'cashier_number' => trim((string) ($row['cashier_number'] ?? '')),
                        'cash_value' => (float) ($row['cash_value'] ?? 0),
                        'network_value' => (float) ($row['network_value'] ?? 0),
                        'sales_return' => (float) ($row['sales_return'] ?? 0),
                        'bond_number' => $this->normalizeBondNumber($row['bond_number'] ?? null),
                        'input_date' => $date,
                        'created_at' => $this->normalizeTimestamp($row['created_at'] ?? null, $now),
                        'updated_at' => $this->normalizeTimestamp($row['updated_at'] ?? null, $now),
                    ];
                },
            );

            // 7. Historical Cashier Audits (if present in export)
            $cashierAuditsCreated = $this->seedHistoricalTable(
                table: 'tool_cashier_audits',
                workspaceId: $workspaceId,
                replaceExisting: $replaceExisting,
                sourceRows: $tables['cashier_audits'] ?? [],
                skippedTables: $skippedTables,
                mapRow: function (array $row) use ($workspaceId, $branchIdMap, $now, &$skippedOrphans): ?array {
                    $legacyBranchId = (string) ($row['branch_id'] ?? '');
                    $date = trim((string) ($row['audit_date'] ?? ''));

                    if ($date === '' || ! isset($branchIdMap[$legacyBranchId])) {
                        $skippedOrphans++;

                        return null;
                    }

                    $extUserId = $row['user_id'] ?? $row['external_user_id'] ?? null;

                    return [
                        'workspace_id' => $workspaceId,
                        'branch_id' => $branchIdMap[$legacyBranchId],
                        'external_user_id' => is_numeric($extUserId) ? (int) $extUserId : null,
                        'cashier_number' => trim((string) ($row['cashier_number'] ?? '')),
                        'balance' => (float) ($row['balance'] ?? 0),
                        'audit_date' => $date,
                        'created_at' => $this->normalizeTimestamp($row['created_at'] ?? null, $now),
                        'updated_at' => $this->normalizeTimestamp($row['updated_at'] ?? null, $now),
                    ];
                },
            );

            // 8. Accounting Entries — Cash (`cashier_entries`) & Network (`network_entries`)
            $cashEntriesCreated = $this->seedAccountingEntries(
                workspaceId: $workspaceId,
                entryType: ToolAccountingEntry::TYPE_CASH,
                sourceRows: $tables['cashier_entries'] ?? [],
                replaceExisting: $replaceExisting,
                now: $now,
                skippedTables: $skippedTables,
            );

            $networkEntriesCreated = $this->seedAccountingEntries(
                workspaceId: $workspaceId,
                entryType: ToolAccountingEntry::TYPE_NETWORK,
                sourceRows: $tables['network_entries'] ?? [],
                replaceExisting: $replaceExisting,
                now: $now,
                skippedTables: $skippedTables,
            );

            // 9. Branch Metrics (if present in export — idempotent upsert on composite unique key)
            $branchMetricsCreated = $this->seedBranchMetrics(
                workspaceId: $workspaceId,
                sourceRows: $tables['branch_metrics'] ?? [],
                branchIdMap: $branchIdMap,
                metricIdMap: $metricIdMap,
                replaceExisting: $replaceExisting,
                now: $now,
                skippedOrphans: $skippedOrphans,
            );

            return [
                'branches' => $branchesCreated,
                'devices' => $devicesCreated,
                'cashiers' => $cashiersCreated,
                'metrics' => $metricsCreated,
                'transactions' => $transactionsCreated,
                'cashier_inputs' => $cashierInputsCreated,
                'cashier_audits' => $cashierAuditsCreated,
                'cash_entries' => $cashEntriesCreated,
                'network_entries' => $networkEntriesCreated,
                'branch_metrics' => $branchMetricsCreated,
                'skipped_orphans' => $skippedOrphans,
                'skipped_tables' => $skippedTables,
            ];
        });

        $elapsedMs = (int) round((microtime(true) - $startedAt) * 1000);

        Log::info('Beet JSON snapshot seeded into workspace.', array_merge($summary, [
            'workspace_id' => $workspaceId,
            'source_file' => basename($resolvedPath),
            'replace_existing' => $replaceExisting,
            'elapsed_ms' => $elapsedMs,
        ]));

        if ($summary['skipped_orphans'] > 0) {
            Log::warning('Skipped orphaned records while importing Beet JSON snapshot.', [
                'workspace_id' => $workspaceId,
                'source_file' => basename($resolvedPath),
                'skipped_orphans' => $summary['skipped_orphans'],
            ]);
        }

        ActivityRecorder::record(
            workspaceId: $workspaceId,
            subjectType: 'ToolDirectory',
            subjectId: $workspaceId,
            subjectTitle: 'JSON Snapshot: '.basename($resolvedPath),
            event: 'tool_seeded',
            properties: $summary,
        );

        return $summary;
    }

    /**
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function loadTables(string $jsonPath): array
    {
        if (! is_file($jsonPath) || ! is_readable($jsonPath)) {
            throw new RuntimeException("Beet JSON snapshot file not found or unreadable: {$jsonPath}");
        }

        $raw = file_get_contents($jsonPath);
        if ($raw === false) {
            throw new RuntimeException("Unable to read Beet JSON snapshot file: {$jsonPath}");
        }

        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($decoded)) {
            throw new RuntimeException("Invalid phpMyAdmin JSON export structure in: {$jsonPath}");
        }

        $tables = [];
        foreach ($decoded as $entry) {
            if (is_array($entry) && ($entry['type'] ?? null) === 'table' && isset($entry['name'])) {
                $tables[(string) $entry['name']] = is_array($entry['data'] ?? null) ? $entry['data'] : [];
            }
        }

        return $tables;
    }

    /**
     * @param  array<int, array<string, mixed>>  $sourceRows
     * @param  array<int, string>  $skippedTables
     * @param  callable(array<string, mixed>): ?array<string, mixed>  $mapRow
     */
    private function seedHistoricalTable(
        string $table,
        int $workspaceId,
        bool $replaceExisting,
        array $sourceRows,
        array &$skippedTables,
        callable $mapRow,
    ): int {
        if ($sourceRows === []) {
            return 0;
        }

        if ($replaceExisting) {
            DB::table($table)->where('workspace_id', $workspaceId)->delete();
        } elseif (DB::table($table)->where('workspace_id', $workspaceId)->exists()) {
            $skippedTables[] = $table;

            return 0;
        }

        $batch = [];
        $inserted = 0;

        foreach ($sourceRows as $row) {
            $mapped = $mapRow($row);
            if ($mapped === null) {
                continue;
            }

            $batch[] = $mapped;
            if (count($batch) >= self::INSERT_CHUNK_SIZE) {
                DB::table($table)->insert($batch);
                $inserted += count($batch);
                $batch = [];
            }
        }

        if ($batch !== []) {
            DB::table($table)->insert($batch);
            $inserted += count($batch);
        }

        return $inserted;
    }

    /**
     * @param  array<int, array<string, mixed>>  $sourceRows
     * @param  array<int, string>  $skippedTables
     */
    private function seedAccountingEntries(
        int $workspaceId,
        string $entryType,
        array $sourceRows,
        bool $replaceExisting,
        string $now,
        array &$skippedTables,
    ): int {
        if ($sourceRows === []) {
            return 0;
        }

        $query = DB::table('tool_accounting_entries')
            ->where('workspace_id', $workspaceId)
            ->where('entry_type', $entryType);

        if ($replaceExisting) {
            $query->delete();
        } elseif ($query->exists()) {
            $skippedTables[] = "tool_accounting_entries:{$entryType}";

            return 0;
        }

        $batch = [];
        $inserted = 0;

        foreach ($sourceRows as $row) {
            $batch[] = [
                'workspace_id' => $workspaceId,
                'entry_type' => $entryType,
                'account_number' => trim((string) ($row['account_number'] ?? '')),
                'analytical_account' => isset($row['analytical_account']) ? trim((string) $row['analytical_account']) : null,
                'description' => isset($row['description']) ? mb_substr((string) $row['description'], 0, 255) : null,
                'debit_local' => (float) ($row['debit_local'] ?? 0),
                'credit_local' => (float) ($row['credit_local'] ?? 0),
                'currency' => trim((string) ($row['currency'] ?? 'SAR')) ?: 'SAR',
                'cost_center' => isset($row['cost_center']) ? trim((string) $row['cost_center']) : null,
                'due_date' => ! empty($row['due_date']) ? trim((string) $row['due_date']) : null,
                'created_at' => $this->normalizeTimestamp($row['created_at'] ?? null, $now),
                'updated_at' => $this->normalizeTimestamp($row['updated_at'] ?? null, $now),
            ];

            if (count($batch) >= self::INSERT_CHUNK_SIZE) {
                DB::table('tool_accounting_entries')->insert($batch);
                $inserted += count($batch);
                $batch = [];
            }
        }

        if ($batch !== []) {
            DB::table('tool_accounting_entries')->insert($batch);
            $inserted += count($batch);
        }

        return $inserted;
    }

    /**
     * @param  array<int, array<string, mixed>>  $sourceRows
     * @param  array<string, int>  $branchIdMap
     * @param  array<string, int>  $metricIdMap
     */
    private function seedBranchMetrics(
        int $workspaceId,
        array $sourceRows,
        array $branchIdMap,
        array $metricIdMap,
        bool $replaceExisting,
        string $now,
        int &$skippedOrphans,
    ): int {
        if ($sourceRows === []) {
            return 0;
        }

        if ($replaceExisting) {
            DB::table('tool_branch_metrics')->where('workspace_id', $workspaceId)->delete();
        }

        $beforeCount = DB::table('tool_branch_metrics')->where('workspace_id', $workspaceId)->count();
        $batch = [];

        foreach ($sourceRows as $row) {
            $legacyBranchId = (string) ($row['branch_id'] ?? '');
            $legacyMetricId = (string) ($row['metric_id'] ?? '');
            $date = trim((string) ($row['metric_date'] ?? $row['date'] ?? ''));

            if ($date === '' || ! isset($branchIdMap[$legacyBranchId]) || ! isset($metricIdMap[$legacyMetricId])) {
                $skippedOrphans++;

                continue;
            }

            $batch[] = [
                'workspace_id' => $workspaceId,
                'branch_id' => $branchIdMap[$legacyBranchId],
                'metric_id' => $metricIdMap[$legacyMetricId],
                'metric_date' => $date,
                'value' => (float) ($row['value'] ?? 0),
                'created_at' => $this->normalizeTimestamp($row['created_at'] ?? null, $now),
                'updated_at' => $this->normalizeTimestamp($row['updated_at'] ?? null, $now),
            ];

            if (count($batch) >= self::INSERT_CHUNK_SIZE) {
                DB::table('tool_branch_metrics')->upsert(
                    $batch,
                    ['workspace_id', 'branch_id', 'metric_id', 'metric_date'],
                    ['value', 'updated_at'],
                );
                $batch = [];
            }
        }

        if ($batch !== []) {
            DB::table('tool_branch_metrics')->upsert(
                $batch,
                ['workspace_id', 'branch_id', 'metric_id', 'metric_date'],
                ['value', 'updated_at'],
            );
        }

        $afterCount = DB::table('tool_branch_metrics')->where('workspace_id', $workspaceId)->count();

        return max(0, $afterCount - $beforeCount);
    }

    private function normalizeBondNumber(mixed $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $trimmed = trim((string) $raw);
        if ($trimmed === '' || (is_numeric($trimmed) && (float) $trimmed == 0.0)) {
            return null;
        }

        if (preg_match('/^(\d+)\.0+$/', $trimmed, $matches) === 1) {
            return $matches[1];
        }

        return mb_substr($trimmed, 0, 64);
    }

    private function normalizeTimestamp(mixed $raw, string $fallback): string
    {
        if (is_string($raw) && trim($raw) !== '') {
            return trim($raw);
        }

        return $fallback;
    }
}
