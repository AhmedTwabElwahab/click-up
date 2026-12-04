<?php

namespace App\Domains\TimeTracking\Actions;

use App\Domains\TimeTracking\Events\TimerStateChangedEvent;
use App\Domains\TimeTracking\Models\TimeEntry;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class UpdateTimeEntryAction
{
    public function execute(TimeEntry $entry, User $actor, array $data): TimeEntry
    {
        if ($entry->ended_at === null) {
            throw ValidationException::withMessages([
                'timer' => ['Stop the running timer before editing this time entry.'],
            ]);
        }

        $updates = [];

        $hasDurationInput = array_key_exists('duration_seconds', $data)
            || array_key_exists('duration_minutes', $data)
            || array_key_exists('hours', $data)
            || array_key_exists('minutes', $data);

        if ($hasDurationInput) {
            $duration = isset($data['duration_seconds'])
                ? (int) $data['duration_seconds']
                : (isset($data['duration_minutes'])
                    ? (int) $data['duration_minutes'] * 60
                    : ((int) ($data['hours'] ?? 0) * 3600) + ((int) ($data['minutes'] ?? 0) * 60));

            if ($duration <= 0 || $duration > 864000) {
                throw ValidationException::withMessages([
                    'duration' => ['Duration must be greater than zero.'],
                ]);
            }

            $updates['duration_seconds'] = $duration;
            $updates['ended_at'] = $entry->started_at->copy()->addSeconds($duration);
        }

        if (array_key_exists('description', $data)) {
            $updates['description'] = $data['description'];
        }

        if (array_key_exists('is_billable', $data)) {
            $updates['is_billable'] = (bool) $data['is_billable'];
        }

        if ($updates !== []) {
            $entry->update($updates);
            $entry->refresh();
        }

        Log::info('Time entry updated.', [
            'time_entry_id' => $entry->id,
            'task_id' => $entry->task_id,
            'actor_id' => $actor->id,
            'duration_seconds' => $entry->duration_seconds,
        ]);

        event(new TimerStateChangedEvent($entry, 'updated'));

        return $entry->load('user:id,name,email');
    }
}
