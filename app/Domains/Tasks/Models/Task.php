<?php

namespace App\Domains\Tasks\Models;

use App\Domains\Automation\Models\TaskRecurrence;
use App\Domains\Collaboration\Models\Attachment;
use App\Domains\Collaboration\Models\TaskComment;
use App\Domains\Hierarchy\Models\Status;
use App\Domains\Hierarchy\Models\TaskList;
use App\Domains\TimeTracking\Models\TimeEntry;
use App\Models\User;
use App\Shared\Traits\BelongsToWorkspace;
use App\Shared\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Task extends Model
{
    use BelongsToWorkspace, LogsActivity;

    public const PRIORITIES = ['urgent', 'high', 'normal', 'low'];

    protected $fillable = [
        'workspace_id',
        'task_list_id',
        'parent_id',
        'status_id',
        'title',
        'description',
        'priority',
        'start_date',
        'due_date',
        'order',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'datetime',
            'due_date' => 'datetime',
            'order' => 'integer',
        ];
    }

    public function taskList(): BelongsTo
    {
        return $this->belongsTo(TaskList::class);
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(Status::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function subtasks(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('order');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assignees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'task_assignees');
    }

    public function customFieldValues(): HasMany
    {
        return $this->hasMany(CustomFieldValue::class);
    }

    public function dependencies(): HasMany
    {
        return $this->hasMany(TaskDependency::class, 'task_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class)->latest();
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class)->oldest();
    }

    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class)->latest('started_at');
    }

    public function recurrence(): HasOne
    {
        return $this->hasOne(TaskRecurrence::class, 'task_id');
    }

    protected function resolveActivityEntries(string $hook): array
    {
        $baseProps = array_filter([
            'task_id' => $this->parent_id ?: $this->id,
            'parent_id' => $this->parent_id,
            'task_list_id' => $this->task_list_id,
        ], fn ($v) => $v !== null);

        if ($hook === 'created') {
            return [['event' => 'created', 'properties' => $baseProps]];
        }

        if ($hook === 'deleted') {
            return [['event' => 'deleted', 'properties' => $baseProps]];
        }

        $entries = [];
        $changes = $this->getChanges();

        if (array_key_exists('status_id', $changes)) {
            $oldId = (int) $this->getOriginal('status_id');
            $newId = (int) $this->status_id;
            $statusMap = Status::withoutGlobalScope('workspace')
                ->whereIn('id', array_filter([$oldId, $newId]))
                ->get(['id', 'name', 'color', 'type'])
                ->keyBy('id');

            $entries[] = [
                'event' => 'status_changed',
                'properties' => array_merge($baseProps, [
                    'old' => $statusMap[$oldId]?->toArray() ?? ['id' => $oldId, 'name' => 'Unknown', 'type' => 'open'],
                    'new' => $statusMap[$newId]?->toArray() ?? ['id' => $newId, 'name' => 'Unknown', 'type' => 'open'],
                ]),
            ];
        }

        if (array_key_exists('priority', $changes)) {
            $entries[] = [
                'event' => 'priority_changed',
                'properties' => array_merge($baseProps, [
                    'old' => $this->getOriginal('priority'),
                    'new' => $this->priority,
                ]),
            ];
        }

        if (array_key_exists('due_date', $changes)) {
            $oldDue = $this->getOriginal('due_date');
            $entries[] = [
                'event' => 'due_date_changed',
                'properties' => array_merge($baseProps, [
                    'old' => $oldDue ? (string) $oldDue : null,
                    'new' => $this->due_date?->toDateString(),
                ]),
            ];
        }

        $other = array_intersect_key($changes, array_flip(['title', 'description', 'start_date']));
        if ($other !== []) {
            $old = [];
            foreach (array_keys($other) as $field) {
                $old[$field] = $this->getOriginal($field);
            }
            $entries[] = [
                'event' => 'updated',
                'properties' => array_merge($baseProps, ['old' => $old, 'new' => $other]),
            ];
        }

        return $entries;
    }
}
