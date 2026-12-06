<?php

namespace App\Domains\Automation\Console;

use App\Domains\Automation\Actions\CloneRecurringTaskAction;
use App\Domains\Automation\Models\TaskRecurrence;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessRecurringTasksCommand extends Command
{
    protected $signature = 'tasks:process-recurring';

    protected $description = 'Clone due recurring template tasks and advance their next scheduled run timestamps.';

    public function handle(CloneRecurringTaskAction $action): int
    {
        $dueIds = TaskRecurrence::withoutGlobalScope('workspace')
            ->due()
            ->orderBy('next_run_at')
            ->pluck('id')
            ->all();

        $clonedCount = 0;
        $failedCount = 0;

        foreach ($dueIds as $recurrenceId) {
            try {
                if ($action->execute((int) $recurrenceId) !== null) {
                    $clonedCount++;
                }
            } catch (Throwable $e) {
                $failedCount++;
                Log::error('Failed processing recurring task schedule.', [
                    'recurrence_id' => $recurrenceId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if ($clonedCount > 0 || $failedCount > 0) {
            Log::info('Recurring tasks cron run finished.', [
                'due_checked' => count($dueIds),
                'cloned_count' => $clonedCount,
                'failed_count' => $failedCount,
            ]);
        }

        $this->info("Processed recurring tasks: {$clonedCount} cloned, {$failedCount} failed.");

        return $failedCount > 0 ? self::FAILURE : self::SUCCESS;
    }
}
