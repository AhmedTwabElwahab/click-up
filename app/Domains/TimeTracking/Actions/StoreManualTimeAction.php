<?php

namespace App\Domains\TimeTracking\Actions;

use App\Domains\Tasks\Models\Task;
use App\Domains\TimeTracking\Events\TimerStateChangedEvent;
use App\Domains\TimeTracking\Models\TimeEntry;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class StoreManualTimeAction
{
    public function execute(Task $task, User $user, array $data): TimeEntry
    {
        [$startedAt, $endedAt, $duration] = $this->resolveTimeWindow($data);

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

        event(new TimerStateChangedEvent($entry, 'manual_added'));

        return $entry->load('user:id,name,email');
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: int}
     */
    private function resolveTimeWindow(array $data): array
    {
        if (! empty($data['started_at']) && ! empty($data['ended_at'])) {
            $startedAt = Carbon::parse($data['started_at']);
            $endedAt = Carbon::parse($data['ended_at']);
            $duration = (int) $startedAt->diffInSeconds($endedAt, false);

            if ($duration <= 0) {
                throw ValidationException::withMessages([
                    'ended_at' => ['End time must be after start time.'],
                ]);
            }

            return [$startedAt, $endedAt, $duration];
        }

        $duration = 0;
        if (isset($data['duration_seconds'])) {
            $duration = (int) $data['duration_seconds'];
        } elseif (isset($data['duration_minutes'])) {
            $duration = (int) $data['duration_minutes'] * 60;
        } elseif (isset($data['hours']) || isset($data['minutes'])) {
            $duration = ((int) ($data['hours'] ?? 0) * 3600) + ((int) ($data['minutes'] ?? 0) * 60);
        }

        if ($duration <= 0 || $duration > 864000) {
            throw ValidationException::withMessages([
                'duration' => ['Duration must be between 1 second and 240 hours.'],
            ]);
        }

        if (! empty($data['date'])) {
            $startedAt = Carbon::parse($data['date'])->setTime(9, 0, 0);
            $endedAt = $startedAt->copy()->addSeconds($duration);

            return [$startedAt, $endedAt, $duration];
        }

        $endedAt = ! empty($data['ended_at']) ? Carbon::parse($data['ended_at']) : now();
        $startedAt = ! empty($data['started_at'])
            ? Carbon::parse($data['started_at'])
            : $endedAt->copy()->subSeconds($duration);

        return [$startedAt, $endedAt, $duration];
    }
}
