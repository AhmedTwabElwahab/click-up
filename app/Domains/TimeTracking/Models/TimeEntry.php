<?php

namespace App\Domains\TimeTracking\Models;

use App\Domains\Tasks\Models\Task;
use App\Models\User;
use App\Shared\Traits\BelongsToWorkspace;
use App\Shared\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TimeEntry extends Model
{
    use BelongsToWorkspace, LogsActivity;

    protected $fillable = [
        'workspace_id',
        'task_id',
        'user_id',
        'started_at',
        'ended_at',
        'duration_seconds',
        'description',
        'is_billable',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'duration_seconds' => 'integer',
            'is_billable' => 'boolean',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function activitySubjectType(): string
    {
        return 'TimeEntry';
    }

    protected function activitySubjectTitle(): string
    {
        return (string) (Task::withoutGlobalScope('workspace')->where('id', $this->task_id)->value('title') ?? "Task #{$this->task_id}");
    }

    protected function resolveActivityEntries(string $hook): array
    {
        $props = [
            'task_id' => $this->task_id,
            'duration_seconds' => (int) $this->duration_seconds,
            'is_billable' => (bool) $this->is_billable,
            'description' => $this->description,
        ];

        if ($hook === 'created') {
            return [[
                'event' => $this->ended_at === null ? 'timer_started' : 'manual_time_logged',
                'properties' => $props,
            ]];
        }

        if ($hook === 'updated') {
            if ($this->getOriginal('ended_at') === null && $this->ended_at !== null) {
                return [[
                    'event' => 'timer_stopped',
                    'properties' => $props,
                ]];
            }

            if (array_intersect(array_keys($this->getChanges()), ['duration_seconds', 'description', 'is_billable']) !== []) {
                return [[
                    'event' => 'time_entry_updated',
                    'properties' => $props,
                ]];
            }

            return [];
        }

        if ($hook === 'deleted') {
            return [['event' => 'deleted', 'properties' => $props]];
        }

        return [];
    }
}
