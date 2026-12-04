<?php

namespace App\Domains\TimeTracking\Actions;

use App\Domains\Tasks\Models\Task;
use App\Domains\TimeTracking\Events\TimerStateChangedEvent;
use App\Domains\TimeTracking\Models\TimeEntry;
use App\Models\User;
use App\Shared\Support\SafeBroadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class StartTimerAction
{
    /**
     * Enforces Single Active Timer per user across the workspace atomically.
     *
     * @return array{entry: TimeEntry, stopped_entries: array<int, TimeEntry>}
     */
    public function execute(Task $task, User $user, ?string $description = null, bool $isBillable = false): array
    {
        $now = now();
        $stoppedEntries = [];

        $newEntry = DB::transaction(function () use ($task, $user, $description, $isBillable, $now, &$stoppedEntries): TimeEntry {
            $running = TimeEntry::where('user_id', $user->id)
                ->whereNull('ended_at')
                ->lockForUpdate()
                ->get();

            foreach ($running as $active) {
                $elapsed = max(0, (int) $active->started_at->diffInSeconds($now, false));
                $active->update([
                    'ended_at' => $now,
                    'duration_seconds' => $elapsed,
                ]);
                $stoppedEntries[] = $active->fresh();
            }

            return TimeEntry::create([
                'workspace_id' => $task->workspace_id,
                'task_id' => $task->id,
                'user_id' => $user->id,
                'started_at' => $now,
                'ended_at' => null,
                'duration_seconds' => 0,
                'description' => $description,
                'is_billable' => $isBillable,
            ]);
        });

        Log::info('Timer started.', [
            'time_entry_id' => $newEntry->id,
            'task_id' => $task->id,
            'user_id' => $user->id,
            'auto_stopped_count' => count($stoppedEntries),
        ]);

        foreach ($stoppedEntries as $stopped) {
            SafeBroadcast::dispatch(new TimerStateChangedEvent($stopped, 'auto_stopped'));
        }
        SafeBroadcast::dispatch(new TimerStateChangedEvent($newEntry, 'started'));

        return [
            'entry' => $newEntry->load('user:id,name,email'),
            'stopped_entries' => $stoppedEntries,
        ];
    }
}
