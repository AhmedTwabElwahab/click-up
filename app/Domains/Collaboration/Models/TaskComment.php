<?php

namespace App\Domains\Collaboration\Models;

use App\Domains\Tasks\Models\Task;
use App\Models\User;
use App\Shared\Traits\BelongsToWorkspace;
use App\Shared\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskComment extends Model
{
    use BelongsToWorkspace, LogsActivity;

    protected $fillable = [
        'workspace_id',
        'task_id',
        'user_id',
        'assigned_to',
        'is_resolved',
        'resolved_by',
        'resolved_at',
        'body',
        'edited_at',
        'attachment_id',
        'pin_x',
        'pin_y',
        'page_number',
    ];

    protected function casts(): array
    {
        return [
            'is_resolved' => 'boolean',
            'resolved_at' => 'datetime',
            'edited_at' => 'datetime',
            'pin_x' => 'float',
            'pin_y' => 'float',
            'page_number' => 'integer',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function attachment(): BelongsTo
    {
        return $this->belongsTo(Attachment::class);
    }

    protected function activitySubjectType(): string
    {
        return 'Comment';
    }

    protected function activitySubjectTitle(): string
    {
        return (string) (Task::withoutGlobalScope('workspace')->where('id', $this->task_id)->value('title') ?? "Task #{$this->task_id}");
    }

    protected function resolveActivityEntries(string $hook): array
    {
        $excerpt = mb_substr(trim((string) $this->body), 0, 120);
        $baseProps = [
            'task_id' => $this->task_id,
            'excerpt' => $excerpt,
        ];

        if ($hook === 'created') {
            $isPin = $this->attachment_id !== null && $this->pin_x !== null && $this->pin_y !== null;

            return [[
                'event' => $isPin ? 'proofing_pin_added' : 'comment_added',
                'properties' => array_filter(array_merge($baseProps, [
                    'assigned_to' => $this->assigned_to,
                    'attachment_id' => $this->attachment_id,
                    'page_number' => $this->page_number,
                ]), fn ($v) => $v !== null),
            ]];
        }

        if ($hook === 'updated') {
            $entries = [];
            if (array_key_exists('is_resolved', $this->getChanges())) {
                $entries[] = [
                    'event' => $this->is_resolved ? 'comment_resolved' : 'comment_reopened',
                    'properties' => $baseProps,
                ];
            }
            if (array_key_exists('body', $this->getChanges())) {
                $entries[] = [
                    'event' => 'comment_edited',
                    'properties' => $baseProps,
                ];
            }

            return $entries;
        }

        if ($hook === 'deleted') {
            return [['event' => 'deleted', 'properties' => $baseProps]];
        }

        return [];
    }
}
