<?php

namespace App\Shared\Traits;

use App\Shared\Support\ActivityRecorder;
use Illuminate\Database\Eloquent\Model;

trait LogsActivity
{
    public static function bootLogsActivity(): void
    {
        static::created(function (Model $model): void {
            $model->dispatchActivityForHook('created');
        });

        static::updated(function (Model $model): void {
            $model->dispatchActivityForHook('updated');
        });

        static::deleted(function (Model $model): void {
            $model->dispatchActivityForHook('deleted');
        });
    }

    protected function dispatchActivityForHook(string $hook): void
    {
        $workspaceId = (int) ($this->workspace_id ?? session('current_workspace_id') ?? 0);
        if ($workspaceId <= 0) {
            return;
        }

        foreach ($this->resolveActivityEntries($hook) as $entry) {
            ActivityRecorder::record(
                workspaceId: $workspaceId,
                subjectType: $entry['subject_type'] ?? $this->activitySubjectType(),
                subjectId: (int) ($entry['subject_id'] ?? $this->getKey()),
                subjectTitle: (string) ($entry['subject_title'] ?? $this->activitySubjectTitle()),
                event: (string) $entry['event'],
                properties: $entry['properties'] ?? null,
                userId: $entry['user_id'] ?? null,
            );
        }
    }

    protected function activitySubjectType(): string
    {
        return class_basename(static::class);
    }

    protected function activitySubjectTitle(): string
    {
        return (string) ($this->title ?? $this->name ?? "#{$this->getKey()}");
    }

    /**
     * @return array<int, array{event: string, properties?: array<string, mixed>|null, subject_type?: string, subject_id?: int, subject_title?: string, user_id?: int|null}>
     */
    protected function resolveActivityEntries(string $hook): array
    {
        if ($hook === 'created') {
            return [['event' => 'created']];
        }

        if ($hook === 'deleted') {
            return [['event' => 'deleted']];
        }

        $ignored = ['updated_at', 'order'];
        $changes = array_diff_key($this->getChanges(), array_flip($ignored));
        if ($changes === []) {
            return [];
        }

        $old = [];
        foreach (array_keys($changes) as $key) {
            $old[$key] = $this->getOriginal($key);
        }

        return [[
            'event' => 'updated',
            'properties' => ['old' => $old, 'new' => $changes],
        ]];
    }
}
