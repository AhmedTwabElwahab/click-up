<?php

namespace App\Domains\Tasks\Actions;

use App\Domains\Automation\Services\AutomationEngineService;
use App\Domains\Hierarchy\Models\CustomField;
use App\Domains\Hierarchy\Models\Status;
use App\Domains\Hierarchy\Models\TaskList;
use App\Domains\Tasks\Events\TaskCreatedEvent;
use App\Domains\Tasks\Models\CustomFieldValue;
use App\Domains\Tasks\Models\Task;
use App\Models\User;
use App\Shared\Support\ActivityRecorder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class CreateTaskAction
{
    public function execute(TaskList $list, User $actor, array $data): Task
    {
        $parentId = $data['parent_id'] ?? null;

        if ($parentId !== null) {
            $parent = Task::where('id', $parentId)
                ->where('task_list_id', $list->id)
                ->first();

            if (! $parent) {
                throw ValidationException::withMessages([
                    'parent_id' => ['Parent task must exist in the same list.'],
                ]);
            }

            if ($parent->parent_id !== null) {
                throw ValidationException::withMessages([
                    'parent_id' => ['Subtasks are strictly limited to 1 level deep.'],
                ]);
            }
        }

        $statusId = $data['status_id'] ?? $list->statuses()->orderBy('order')->value('id');

        $validStatus = Status::where('id', $statusId)
            ->where('task_list_id', $list->id)
            ->exists();

        if (! $validStatus) {
            throw ValidationException::withMessages([
                'status_id' => ['Status must belong to this list.'],
            ]);
        }

        $task = DB::transaction(function () use ($list, $actor, $data, $parentId, $statusId): Task {
            $nextOrder = (int) Task::where('task_list_id', $list->id)
                ->where('status_id', $statusId)
                ->where('parent_id', $parentId)
                ->max('order') + 1;

            $task = Task::create([
                'workspace_id' => $list->workspace_id,
                'task_list_id' => $list->id,
                'parent_id' => $parentId,
                'status_id' => $statusId,
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'priority' => $data['priority'] ?? null,
                'start_date' => $data['start_date'] ?? null,
                'due_date' => $data['due_date'] ?? null,
                'order' => $nextOrder,
                'created_by' => $actor->id,
            ]);

            if (! empty($data['assignee_ids'])) {
                $allowedUsers = $list->workspace->users()
                    ->whereIn('users.id', $data['assignee_ids'])
                    ->get(['users.id', 'users.name']);
                $attachedIds = $allowedUsers->pluck('id')->all();
                $task->assignees()->syncWithoutDetaching($attachedIds);

                if ($allowedUsers->isNotEmpty()) {
                    ActivityRecorder::record(
                        workspaceId: $list->workspace_id,
                        subjectType: 'Task',
                        subjectId: $task->id,
                        subjectTitle: $task->title,
                        event: 'assigned',
                        properties: [
                            'task_id' => $task->parent_id ?: $task->id,
                            'users' => $allowedUsers->pluck('name')->values()->all(),
                        ],
                        userId: $actor->id,
                    );

                    app(AutomationEngineService::class)->handle($task, 'assignee_added', [
                        'added_user_ids' => $attachedIds,
                    ]);
                }
            }

            if (! empty($data['custom_fields']) && is_array($data['custom_fields'])) {
                $validFieldIds = CustomField::where('task_list_id', $list->id)->pluck('id')->all();
                foreach ($data['custom_fields'] as $fieldId => $value) {
                    if (in_array((int) $fieldId, $validFieldIds, true)) {
                        CustomFieldValue::updateOrCreate(
                            ['task_id' => $task->id, 'custom_field_id' => (int) $fieldId],
                            ['workspace_id' => $list->workspace_id, 'value' => $value !== null ? (string) $value : null]
                        );
                    }
                }
            }

            return $task;
        });

        Log::info('Task created.', [
            'task_id' => $task->id,
            'task_list_id' => $list->id,
            'parent_id' => $task->parent_id,
            'created_by' => $actor->id,
        ]);

        $task->refresh();
        event(new TaskCreatedEvent($task));

        return $task->load(['assignees:id,name,email', 'customFieldValues', 'dependencies', 'subtasks']);
    }
}
