<?php

namespace App\Domains\TimeTracking\Actions;

use App\Domains\Tasks\Models\Task;
use App\Domains\TimeTracking\Events\TimerStateChangedEvent;
use App\Domains\TimeTracking\Models\TimeEntry;
use App\Models\User;
use App\Shared\Support\SafeBroadcast;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class StoreManualTimeAction
{
    public function execute(Task $task, User $user, array $data): TimeEntry
    {
        $duration = (int) $data['duration_seconds'];
        $endedAt = ! empty($data['ended_at']) ? Carbon::parse($data['ended_at']) : now();
        $startedAt = ! empty($data['started_at'])
            ? Carbon::parse($data['started_at'])
            : $endedAt->copy()->subSeconds($duration);

        $entry = TimeEntry::create([
            'workspace_id' => $task->workspace_id,
            'task_id' => $task->id,
            'user_id' => $user->id,
            'started_at' => $startedAt,
            'ended_at' => $endedAt,
            'duration_seconds' => $duration,
            'description' => $data['description'] ?? null,
            'is_billable' => (bool) ($data['is_billable'] ?? false),
        ]);

        Log::info('Manual time entry logged.', [
            'time_entry_id' => $entry->id,
            'task_id' => $task->id,
            'user_id' => $user->id,
            'duration_seconds' => $duration,
        ]);

        SafeBroadcast::dispatch(new TimerStateChangedEvent($entry, 'manual_added'));

        return $entry->load('user:id,name,email');
    }
}
