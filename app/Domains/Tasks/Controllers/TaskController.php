<?php

namespace App\Domains\Tasks\Controllers;

use App\Domains\Automation\Services\AutomationEngineService;
use App\Domains\Hierarchy\Models\CustomField;
use App\Domains\Hierarchy\Models\Status;
use App\Domains\Hierarchy\Models\TaskList;
use App\Domains\Tasks\Actions\CreateTaskAction;
use App\Domains\Tasks\Actions\MoveTaskStatusAction;
use App\Domains\Tasks\Actions\ReorderTasksAction;
use App\Domains\Tasks\Actions\UpdateTaskDatesAction;
use App\Domains\Tasks\Events\TaskUpdatedEvent;
use App\Domains\Tasks\Models\CustomFieldValue;
use App\Domains\Tasks\Models\Task;
use App\Domains\Tasks\Models\TaskDependency;
use App\Domains\Tasks\Services\TaskDependencyGuard;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Shared\Support\ActivityRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class TaskController extends Controller
{
    public function store(Request $request, TaskList $list, CreateTaskAction $action): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'parent_id' => ['nullable', 'integer'],
            'status_id' => ['nullable', 'integer'],
            'priority' => ['nullable', Rule::in(Task::PRIORITIES)],
            'start_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'assignee_ids' => ['nullable', 'array'],
            'assignee_ids.*' => ['integer'],
            'custom_fields' => ['nullable', 'array'],
        ]);

        $task = $action->execute($list, $request->user(), $data);

        return response()->json(['task' => $task], 201);
    }

    public function show(Task $task, TaskDependencyGuard $dependencyGuard): JsonResponse
    {
        $task->load([
            'status',
            'assignees:id,name,email',
            'customFieldValues',
            'dependencies.dependsOnTask.status:id,name,type,color',
            'subtasks.assignees:id,name,email',
            'subtasks.customFieldValues',
            'attachments.uploader:id,name,email',
            'attachments.pinComments.author:id,name',
            'attachments.pinComments.assignee:id,name',
            'comments.author:id,name,email',
            'comments.assignee:id,name,email',
            'comments.resolver:id,name',
            'comments.attachment:id,file_name,mime_type',
            'timeEntries.user:id,name,email',
            'recurrence',
        ]);

        $blockingTasks = $dependencyGuard->incompleteBlockingTasks($task);
        $payload = $task->toArray();
        $payload['is_blocked'] = count($blockingTasks) > 0;
        $payload['blocking_tasks_count'] = count($blockingTasks);
        $payload['blocking_tasks'] = $blockingTasks;

        return response()->json(['task' => $payload]);
    }

    public function update(
        Request $request,
        Task $task,
        UpdateTaskDatesAction $datesAction,
        TaskDependencyGuard $dependencyGuard,
    ): JsonResponse {
        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'status_id' => ['sometimes', 'integer'],
            'force_override' => ['sometimes', 'boolean'],
            'priority' => ['sometimes', 'nullable', Rule::in(Task::PRIORITIES)],
            'start_date' => ['sometimes', 'nullable', 'date'],
            'due_date' => ['sometimes', 'nullable', 'date'],
            'assignee_ids' => ['sometimes', 'array'],
            'assignee_ids.*' => ['integer'],
            'custom_fields' => ['sometimes', 'array'],
        ]);

        $statusChanged = false;
        if (array_key_exists('status_id', $data)) {
            $targetStatus = Status::where('id', $data['status_id'])
                ->where('task_list_id', $task->task_list_id)
                ->first();
            abort_unless($targetStatus !== null, 422, 'Status must belong to this task list.');

            $statusChanged = (int) $task->status_id !== (int) $targetStatus->id;
            $dependencyGuard->guardStatusTransition($task, $targetStatus, (bool) ($data['force_override'] ?? false));
        }

        $hasStart = array_key_exists('start_date', $data);
        $hasDue = array_key_exists('due_date', $data);

        if (($hasStart || $hasDue) && count($data) === ($hasStart + $hasDue)) {
            $updated = $datesAction->execute(
                $task,
                $data['start_date'] ?? null,
                $data['due_date'] ?? null,
                $hasStart,
                $hasDue,
            );

            return response()->json(['task' => $updated->load('assignees:id,name,email', 'customFieldValues', 'dependencies')]);
        }

        if ($hasStart || $hasDue) {
            $datesAction->execute(
                $task,
                $data['start_date'] ?? null,
                $data['due_date'] ?? null,
                $hasStart,
                $hasDue,
            );
        }

        DB::transaction(function () use ($task, $data): void {
            $fields = array_intersect_key($data, array_flip(['title', 'description', 'status_id', 'priority']));
            if ($fields !== []) {
                $task->update($fields);
            }

            if (array_key_exists('assignee_ids', $data)) {
                $allowedIds = $task->workspace->users()
                    ->whereIn('users.id', $data['assignee_ids'])
                    ->pluck('users.id')
                    ->all();
                $syncChanges = $task->assignees()->sync($allowedIds);

                if (! empty($syncChanges['attached'])) {
                    $addedNames = User::whereIn('id', $syncChanges['attached'])->pluck('name')->values()->all();
                    ActivityRecorder::record(
                        workspaceId: $task->workspace_id,
                        subjectType: 'Task',
                        subjectId: $task->id,
                        subjectTitle: $task->title,
                        event: 'assigned',
                        properties: ['task_id' => $task->parent_id ?: $task->id, 'users' => $addedNames],
                    );

                    app(AutomationEngineService::class)->handle($task, 'assignee_added', [
                        'added_user_ids' => $syncChanges['attached'],
                    ]);
                }

                if (! empty($syncChanges['detached'])) {
                    $removedNames = User::whereIn('id', $syncChanges['detached'])->pluck('name')->values()->all();
                    ActivityRecorder::record(
                        workspaceId: $task->workspace_id,
                        subjectType: 'Task',
                        subjectId: $task->id,
                        subjectTitle: $task->title,
                        event: 'unassigned',
                        properties: ['task_id' => $task->parent_id ?: $task->id, 'users' => $removedNames],
                    );
                }
            }

            if (array_key_exists('custom_fields', $data)) {
                $validFieldIds = CustomField::where('task_list_id', $task->task_list_id)->pluck('id')->all();
                foreach ($data['custom_fields'] as $fieldId => $value) {
                    if (in_array((int) $fieldId, $validFieldIds, true)) {
                        CustomFieldValue::updateOrCreate(
                            ['task_id' => $task->id, 'custom_field_id' => (int) $fieldId],
                            ['workspace_id' => $task->workspace_id, 'value' => $value !== null ? (string) $value : null]
                        );
                    }
                }
            }

            if ($fields === [] && (array_key_exists('assignee_ids', $data) || array_key_exists('custom_fields', $data))) {
                Task::where('id', $task->id)->update(['updated_at' => now()]);
            }
        });

        if ($statusChanged) {
            $dependencyGuard->touchDependentTasks($task);
        }

        $task->refresh();
        Log::info('Task updated.', ['task_id' => $task->id]);
        event(new TaskUpdatedEvent($task));

        return response()->json([
            'task' => $task->load(['assignees:id,name,email', 'customFieldValues', 'dependencies', 'subtasks']),
        ]);
    }

    public function move(Request $request, Task $task, MoveTaskStatusAction $action): JsonResponse
    {
        $data = $request->validate([
            'status_id' => ['required', 'integer'],
            'order' => ['nullable', 'integer', 'min:0'],
            'ordered_ids' => ['nullable', 'array'],
            'ordered_ids.*' => ['integer'],
            'force_override' => ['sometimes', 'boolean'],
        ]);

        $moved = $action->execute(
            $task,
            (int) $data['status_id'],
            $data['order'] ?? null,
            $data['ordered_ids'] ?? null,
            (bool) ($data['force_override'] ?? false),
        );

        return response()->json(['task' => $moved]);
    }

    public function reorder(Request $request, TaskList $list, ReorderTasksAction $action): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
            'status_id' => ['nullable', 'integer'],
        ]);

        if (! empty($data['status_id'])) {
            $validStatus = Status::where('id', $data['status_id'])
                ->where('task_list_id', $list->id)
                ->exists();
            abort_unless($validStatus, 422, 'Status must belong to this list.');
        }

        $action->execute($list, $data['ids'], $data['status_id'] ?? null);

        return response()->json(['reordered' => true]);
    }

    public function destroy(Task $task): JsonResponse
    {
        $taskId = $task->id;
        $listId = $task->task_list_id;
        $parentId = $task->parent_id;
        $task->delete();

        if ($parentId) {
            Task::where('id', $parentId)->update(['updated_at' => now()]);
        }

        Log::info('Task deleted.', ['task_id' => $taskId, 'task_list_id' => $listId]);

        return response()->json(['deleted' => true]);
    }

    public function storeDependency(Request $request, Task $task, TaskDependencyGuard $dependencyGuard): JsonResponse
    {
        $data = $request->validate([
            'depends_on_task_id' => ['required', 'integer'],
            'type' => ['required', Rule::in(TaskDependency::TYPES)],
        ]);

        if ((int) $data['depends_on_task_id'] === $task->id) {
            return response()->json(['message' => 'A task cannot depend on itself.'], 422);
        }

        $targetTask = Task::where('id', $data['depends_on_task_id'])
            ->where('task_list_id', $task->task_list_id)
            ->first();

        if (! $targetTask) {
            return response()->json(['message' => 'Target dependency task must belong to the same list.'], 422);
        }

        $dependencyGuard->assertNoCircularDependency($task, $targetTask, $data['type']);

        $dependency = TaskDependency::firstOrCreate([
            'workspace_id' => $task->workspace_id,
            'task_id' => $task->id,
            'depends_on_task_id' => $targetTask->id,
            'type' => $data['type'],
        ]);

        Log::info('Task dependency linked.', [
            'task_id' => $task->id,
            'depends_on_task_id' => $targetTask->id,
            'type' => $data['type'],
        ]);

        Task::where('id', $task->id)->update(['updated_at' => now()]);
        event(new TaskUpdatedEvent($task));

        return response()->json(['dependency' => $dependency->load('dependsOnTask.status:id,name,type')], 201);
    }

    public function destroyDependency(Task $task, TaskDependency $dependency): JsonResponse
    {
        abort_unless($dependency->task_id === $task->id, 404);
        $dependency->delete();
        Task::where('id', $task->id)->update(['updated_at' => now()]);
        event(new TaskUpdatedEvent($task));

        return response()->json(['deleted' => true]);
    }
}
