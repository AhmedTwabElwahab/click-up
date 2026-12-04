<?php

namespace App\Domains\TimeTracking\Actions;

use App\Domains\Tasks\Models\Task;
use App\Domains\TimeTracking\Events\TimerStateChangedEvent;
use App\Domains\TimeTracking\Models\TimeEntry;
use App\Models\User;
use App\Shared\Support\SafeBroadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class StopTimerAction
{
    public function execute(Task $task, User $user): TimeEntry
    {
        $now = now();

        $stopped = DB::transaction(function () use ($task, $user, $now): TimeEntry {
            $active = TimeEntry::where('task_id', $task->id)
                ->where('user_id', $user->id)
                ->whereNull('ended_at')
                ->lockForUpdate()
                ->first();

            if (! $active) {
                throw ValidationException::withMessages([
                    'timer' => ['No active timer running on this task.'],
                ]);
            }

            $elapsed = max(0, (int) $active->started_at->diffInSeconds($now, false));
            $active->update([
                'ended_at' => $now,
                'duration_seconds' => $elapsed,
            ]);

            return $active->fresh();
        });

        Log::info('Timer stopped.', [
            'time_entry_id' => $stopped->id,
            'task_id' => $task->id,
            'user_id' => $user->id,
            'duration_seconds' => $stopped->duration_seconds,
        ]);

        SafeBroadcast::dispatch(new TimerStateChangedEvent($stopped, 'stopped'));

        return $stopped->load('user:id,name,email');
    }
}
