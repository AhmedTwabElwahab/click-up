<?php

namespace App\Domains\Tasks\Services;

use App\Domains\Hierarchy\Models\Status;
use App\Domains\Tasks\Exceptions\BlockedTaskTransitionException;
use App\Domains\Tasks\Models\Task;
use App\Domains\Tasks\Models\TaskDependency;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class TaskDependencyGuard
{
    /**
     * Prevent self-linking and transitive circular dependency loops (A -> B -> ... -> A) within a TaskList.
     *
     * Directed prerequisite edge semantics:
     * - `waiting_on`: $task waits on $targetTask  => edge ($task->id -> $targetTask->id)
     * - `blocking`:   $task blocks $targetTask    => edge ($targetTask->id -> $task->id)
     */
    public function assertNoCircularDependency(Task $task, Task $targetTask, string $type): void
    {
        if ($task->id === $targetTask->id) {
            throw ValidationException::withMessages([
                'depends_on_task_id' => ['A task cannot depend on itself.'],
            ]);
        }

        [$fromId, $toId] = $type === 'blocking'
            ? [$targetTask->id, $task->id]
            : [$task->id, $targetTask->id];

        $listTaskIds = Task::where('task_list_id', $task->task_list_id)->pluck('id')->all();

        $existingLinks = TaskDependency::whereIn('task_id', $listTaskIds)
            ->get(['task_id', 'depends_on_task_id', 'type']);

        // Adjacency list of prerequisite edges: dependent -> [prerequisites]
        $graph = [];
        foreach ($existingLinks as $link) {
            $u = $link->type === 'blocking' ? (int) $link->depends_on_task_id : (int) $link->task_id;
            $v = $link->type === 'blocking' ? (int) $link->task_id : (int) $link->depends_on_task_id;
            $graph[$u][] = $v;
        }

        // Adding edge ($fromId -> $toId) forms a cycle iff $fromId is already reachable from $toId
        $visited = [];
        $queue = [$toId];

        while ($queue !== []) {
            $current = array_shift($queue);
            if ($current === $fromId) {
                Log::warning('Circular task dependency rejected.', [
                    'task_id' => $task->id,
                    'depends_on_task_id' => $targetTask->id,
                    'type' => $type,
                    'task_list_id' => $task->task_list_id,
                ]);

                throw ValidationException::withMessages([
                    'depends_on_task_id' => ['Circular dependency detected: this link creates a dependency loop.'],
                ]);
            }

            if (isset($visited[$current])) {
                continue;
            }
            $visited[$current] = true;

            foreach ($graph[$current] ?? [] as $next) {
                if (! isset($visited[$next])) {
                    $queue[] = $next;
                }
            }
        }
    }

    /**
     * Query incomplete `waiting_on` blocking tasks for a single task (used during mutations & Task::show).
     *
     * @return array<int, array{id: int, title: string, status_name: string}>
     */
    public function incompleteBlockingTasks(Task $task): array
    {
        $dependencies = $task->relationLoaded('dependencies')
            ? $task->dependencies
            : $task->dependencies()->with('dependsOnTask.status:id,name,type')->get();

        $needsStatusHydration = $dependencies->contains(function (TaskDependency $dep): bool {
            if ($dep->type !== 'waiting_on') {
                return false;
            }
            if (! $dep->relationLoaded('dependsOnTask') || ! $dep->dependsOnTask) {
                return true;
            }

            return ! $dep->dependsOnTask->relationLoaded('status');
        });

        if ($needsStatusHydration) {
            $dependencies = $task->dependencies()
                ->where('type', 'waiting_on')
                ->with('dependsOnTask.status:id,name,type')
                ->get();
        }

        $blocking = [];
        foreach ($dependencies as $dep) {
            if ($dep->type !== 'waiting_on') {
                continue;
            }
            $target = $dep->dependsOnTask;
            if (! $target) {
                continue;
            }
            $status = $target->status;
            if (($status?->type ?? 'open') !== 'closed') {
                $blocking[] = [
                    'id' => (int) $target->id,
                    'title' => (string) $target->title,
                    'status_name' => (string) ($status?->name ?? 'Open'),
                ];
            }
        }

        return $blocking;
    }

    /**
     * Zero-extra-query extraction using already-loaded dependencies and list statuses (for /projection & /sync).
     *
     * @param  Collection<int, Status>  $statusById
     * @return array<int, array{id: int, title: string, status_name: string}>
     */
    public function extractIncompleteBlockingTasks(Task $task, Collection $statusById): array
    {
        $blocking = [];

        foreach ($task->dependencies as $dep) {
            if ($dep->type !== 'waiting_on') {
                continue;
            }
            $target = $dep->dependsOnTask;
            if (! $target) {
                continue;
            }
            $status = $statusById->get((int) $target->status_id);
            if (($status?->type ?? 'open') !== 'closed') {
                $blocking[] = [
                    'id' => (int) $target->id,
                    'title' => (string) $target->title,
                    'status_name' => (string) ($status?->name ?? 'Open'),
                ];
            }
        }

        return $blocking;
    }

    /**
     * Guard status transitions to `in_progress` or `closed` when unresolved `waiting_on` dependencies exist.
     *
     * @throws BlockedTaskTransitionException
     */
    public function guardStatusTransition(Task $task, Status $targetStatus, bool $forceOverride = false): void
    {
        if ((int) $task->status_id === (int) $targetStatus->id) {
            return;
        }

        if (! in_array($targetStatus->type, ['in_progress', 'closed'], true)) {
            return;
        }

        $blocking = $this->incompleteBlockingTasks($task);
        if ($blocking === []) {
            return;
        }

        if ($forceOverride) {
            Log::info('Blocked task status transition overridden by user.', [
                'task_id' => $task->id,
                'target_status_id' => $targetStatus->id,
                'target_status_type' => $targetStatus->type,
                'blocking_count' => count($blocking),
            ]);

            return;
        }

        Log::info('Blocked task status transition halted pending confirmation.', [
            'task_id' => $task->id,
            'target_status_id' => $targetStatus->id,
            'target_status_type' => $targetStatus->type,
            'blocking_count' => count($blocking),
        ]);

        throw new BlockedTaskTransitionException($task, $targetStatus, $blocking);
    }

    /**
     * Touch tasks waiting on `$task` whenever `$task` changes status so Smart Delta-Polling refreshes their `is_blocked` flag.
     */
    public function touchDependentTasks(Task $task): void
    {
        $dependentIds = TaskDependency::where('depends_on_task_id', $task->id)
            ->where('type', 'waiting_on')
            ->pluck('task_id')
            ->all();

        if ($dependentIds !== []) {
            Task::whereIn('id', $dependentIds)->update(['updated_at' => now()]);
        }
    }
}
