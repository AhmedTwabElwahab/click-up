<?php

namespace App\Domains\Tasks\Actions;

use App\Domains\Hierarchy\Models\Status;
use App\Domains\Tasks\Events\TaskMovedEvent;
use App\Domains\Tasks\Models\Task;
use App\Domains\Tasks\Services\TaskDependencyGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class MoveTaskStatusAction
{
    public function __construct(
        private readonly TaskDependencyGuard $dependencyGuard,
    ) {}

    public function execute(
        Task $task,
        int $statusId,
        ?int $order = null,
        ?array $orderedIds = null,
        bool $forceOverride = false,
    ): Task {
        $targetStatus = Status::where('id', $statusId)
            ->where('task_list_id', $task->task_list_id)
            ->first();

        if (! $targetStatus) {
            throw ValidationException::withMessages([
                'status_id' => ['Target status must belong to the same list.'],
            ]);
        }

        $statusChanged = (int) $task->status_id !== (int) $targetStatus->id;
        $this->dependencyGuard->guardStatusTransition($task, $targetStatus, $forceOverride);

        DB::transaction(function () use ($task, $statusId, $order, $orderedIds): void {
            $newOrder = $order ?? ((int) Task::where('task_list_id', $task->task_list_id)
                ->where('status_id', $statusId)
                ->where('parent_id', $task->parent_id)
                ->max('order') + 1);

            $task->update([
                'status_id' => $statusId,
                'order' => $newOrder,
            ]);

            if (! empty($orderedIds)) {
                foreach (array_values($orderedIds) as $index => $id) {
                    if ((int) $id === $task->id && (int) $task->status_id !== $statusId) {
                        continue;
                    }
                    Task::where('id', (int) $id)
                        ->where('task_list_id', $task->task_list_id)
                        ->update(['status_id' => $statusId, 'order' => $index]);
                }
            }
        });

        if ($statusChanged) {
            $this->dependencyGuard->touchDependentTasks($task);
        }

        $task->refresh();

        Log::info('Task moved.', [
            'task_id' => $task->id,
            'status_id' => $task->status_id,
            'order' => $task->order,
        ]);

        event(new TaskMovedEvent($task));

        return $task;
    }
}
