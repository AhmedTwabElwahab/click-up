<?php

namespace App\Domains\Automation\Models;

use App\Domains\Hierarchy\Models\TaskList;
use App\Models\User;
use App\Shared\Traits\BelongsToWorkspace;
use App\Shared\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Automation extends Model
{
    use BelongsToWorkspace, LogsActivity;

    public const TRIGGER_EVENTS = [
        'status_changed',
        'task_created',
        'assignee_added',
        'due_date_passed',
    ];

    public const ACTION_TYPES = [
        'assign_user',
        'change_status',
        'change_priority',
        'add_comment',
    ];

    protected $fillable = [
        'workspace_id',
        'task_list_id',
        'name',
        'is_active',
        'trigger_event',
        'trigger_conditions',
        'action_type',
        'action_payload',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'trigger_conditions' => 'array',
            'action_payload' => 'array',
        ];
    }

    public function taskList(): BelongsTo
    {
        return $this->belongsTo(TaskList::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Match active rules scoped to a specific TaskList OR workspace-wide (task_list_id IS NULL).
     */
    public function scopeForTaskContext(Builder $query, int $taskListId, string $triggerEvent): Builder
    {
        return $query->where('is_active', true)
            ->where('trigger_event', $triggerEvent)
            ->where(function (Builder $sub) use ($taskListId): void {
                $sub->where('task_list_id', $taskListId)
                    ->orWhereNull('task_list_id');
            });
    }
}
