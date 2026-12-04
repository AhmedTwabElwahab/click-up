<?php

namespace Database\Seeders;

use App\Domains\Hierarchy\Models\Workspace;
use App\Domains\Tools\Actions\ImportBeetJsonSnapshotAction;
use Illuminate\Database\Seeder;
use RuntimeException;

class BeetDbJsonSeeder extends Seeder
{
    public function run(?int $workspaceId = null, ?string $jsonPath = null, bool $replaceExisting = false): void
    {
        $resolvedWorkspaceId = $this->resolveWorkspaceId($workspaceId);
        $resolvedPath = $jsonPath ?: base_path('u260370518_beet_db.json');

        $summary = app(ImportBeetJsonSnapshotAction::class)->execute(
            workspaceId: $resolvedWorkspaceId,
            jsonPath: $resolvedPath,
            replaceExisting: $replaceExisting,
        );

        if ($this->command) {
            $this->command->info(sprintf(
                'BeetDbJsonSeeder (workspace #%d): branches=%d, devices=%d, cashiers=%d, metrics=%d, transactions=%d, cashier_inputs=%d, audits=%d, cash_entries=%d, network_entries=%d, branch_metrics=%d (orphans skipped=%d).',
                $resolvedWorkspaceId,
                $summary['branches'],
                $summary['devices'],
                $summary['cashiers'],
                $summary['metrics'],
                $summary['transactions'],
                $summary['cashier_inputs'],
                $summary['cashier_audits'],
                $summary['cash_entries'],
                $summary['network_entries'],
                $summary['branch_metrics'],
                $summary['skipped_orphans'],
            ));

            if ($summary['skipped_tables'] !== []) {
                $this->command->warn('Skipped already-populated historical tables: '.implode(', ', $summary['skipped_tables']));
            }
        }
    }

    private function resolveWorkspaceId(?int $explicitWorkspaceId): int
    {
        if ($explicitWorkspaceId !== null && $explicitWorkspaceId > 0) {
            return $explicitWorkspaceId;
        }

        $envWorkspaceId = env('BEET_SEED_WORKSPACE_ID');
        if (is_numeric($envWorkspaceId) && (int) $envWorkspaceId > 0) {
            $workspace = Workspace::find((int) $envWorkspaceId);
            if (! $workspace) {
                throw new RuntimeException("Workspace #{$envWorkspaceId} specified by BEET_SEED_WORKSPACE_ID was not found.");
            }

            return $workspace->id;
        }

        $workspace = Workspace::orderBy('id')->first();
        if (! $workspace) {
            throw new RuntimeException('No workspace exists yet. Run DatabaseSeeder (or register a workspace) before running BeetDbJsonSeeder.');
        }

        return $workspace->id;
    }
}
