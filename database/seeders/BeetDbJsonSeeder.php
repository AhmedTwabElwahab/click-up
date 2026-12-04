<?php

namespace Database\Seeders;

use App\Domains\Tools\Actions\ImportBeetJsonSnapshotAction;
use Illuminate\Database\Seeder;

class BeetDbJsonSeeder extends Seeder
{
    public function run(?string $jsonPath = null, bool $replaceExisting = false): void
    {
        $resolvedPath = $jsonPath ?: base_path('u260370518_beet_db.json');

        $summary = app(ImportBeetJsonSnapshotAction::class)->execute(
            jsonPath: $resolvedPath,
            replaceExisting: $replaceExisting,
        );

        if ($this->command) {
            $this->command->info(sprintf(
                'BeetDbJsonSeeder (Global Tools): branches=%d, devices=%d, cashiers=%d, metrics=%d, transactions=%d, cashier_inputs=%d, audits=%d, cash_entries=%d, network_entries=%d, branch_metrics=%d (orphans skipped=%d).',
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
}
