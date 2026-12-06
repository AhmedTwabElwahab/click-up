<?php

namespace App\Domains\Automation\Services;

use App\Domains\Automation\Models\Automation;
use App\Domains\Collaboration\Models\TaskComment;
use App\Domains\Hierarchy\Models\Status;
use App\Domains\Tasks\Models\Task;
use App\Shared\Support\ActivityRecorder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class AutomationEngineService
{
    /**
     * Static infinite-loop guard preventing automated task updates from re-triggering automations.
     */
    private static bool $isAutomating = false;

    public static function isRunning(): bool
    {
        return self::$isAutomating;
    }

    /**
     * Run a callback with workflow automations temporarily suspended.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public static function withoutAutomations(callable $callback): mixed
    {
        $previous = self::$isAutomating;
        self::$isAutomating = true;

        try {
            return $callback();
        } finally {
            self::$isAutomating = $previous;
        }
    }

    /**
     * Evaluate and execute active workflow automations matching a task event.
     *
     * @param  array<string, mixed>  $context
     */
    public function handle(Task $task, string $triggerEvent, array $context = []): int
    {
        if (self::$isAutomating) {
            return 0;
        }

        if (! $task->workspace_id || ! $task->task_list_id) {
            return 0;
        }

        $rules = Automation::withoutGlobalScope('workspace')
            ->where('workspace_id', $task->workspace_id)
            ->forTaskContext((int) $task->task_list_id, $triggerEvent)
            ->orderBy('id')
            ->get();

        if ($rules->isEmpty()) {
            return 0;
        }

        $executed = 0;
        $eventSnapshot = [
            'status_id' => (int) ($context['to_status_id'] ?? $task->status_id),
            'from_status_id' => (int) ($context['from_status_id'] ?? 0),
            'priority' => $task->priority,
        ];
        self::$isAutomating = true;

        try {
            foreach ($rules as $rule) {
                if (! $this->matchesConditions($rule, $task, $triggerEvent, $context, $eventSnapshot)) {
                    continue;
                }

                try {
                    if ($this->executeAction($rule, $task)) {
                        $executed++;

                        Log::info('Workflow automation executed.', [
                            'workspace_id' => $task->workspace_id,
                            'automation_id' => $rule->id,
                            'automation_name' => $rule->name,
                            'task_id' => $task->id,
                            'trigger_event' => $triggerEvent,
                            'action_type' => $rule->action_type,
                        ]);

                        ActivityRecorder::record(
                            workspaceId: (int) $task->workspace_id,
                            subjectType: 'Task',
                            subjectId: (int) $task->id,
                            subjectTitle: (string) $task->title,
                            event: 'automation_executed',
                            properties: [
                                'actor_label' => 'System Automation',
                                'automation_id' => $rule->id,
                                'automation_name' => $rule->name,
                                'trigger_event' => $triggerEvent,
                                'action_type' => $rule->action_type,
                                'task_id' => (int) ($task->parent_id ?: $task->id),
                            ],
                            userId: null,
                            systemActor: true,
                        );
                    }
                } catch (Throwable $e) {
                    Log::error('Workflow automation execution failed.', [
                        'workspace_id' => $task->workspace_id,
                        'automation_id' => $rule->id,
                        'task_id' => $task->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        } finally {
            self::$isAutomating = false;
        }

        return $executed;
    }

    /**
     * Evaluate trigger conditions against the immutable event snapshot.
     *
     * @param  array<string, mixed>  $context
     * @param  array{status_id: int, from_status_id: int, priority: mixed}  $eventSnapshot
     */
    private function matchesConditions(Automation $rule, Task $task, string $triggerEvent, array $context, array $eventSnapshot): bool
    {
        $cond = is_array($rule->trigger_conditions) ? $rule->trigger_conditions : [];

        if ($triggerEvent === 'status_changed') {
            if (! empty($cond['to_status_id']) && $eventSnapshot['status_id'] !== (int) $cond['to_status_id']) {
                return false;
            }

            if (! empty($cond['from_status_id']) && $eventSnapshot['from_status_id'] !== (int) $cond['from_status_id']) {
                return false;
            }

            if (! empty($cond['to_status_type'])) {
                $statusType = Status::withoutGlobalScope('workspace')
                    ->where('id', $eventSnapshot['status_id'])
                    ->value('type');
                if ($statusType !== $cond['to_status_type']) {
                    return false;
                }
            }

            return true;
        }

        if ($triggerEvent === 'task_created') {
            if (! empty($cond['priority']) && (string) $eventSnapshot['priority'] !== (string) $cond['priority']) {
                return false;
            }

            if (! empty($cond['status_id']) && $eventSnapshot['status_id'] !== (int) $cond['status_id']) {
                return false;
            }

            return true;
        }

        if ($triggerEvent === 'assignee_added') {
            if (! empty($cond['user_id'])) {
                $addedIds = array_map('intval', $context['added_user_ids'] ?? []);

                return in_array((int) $cond['user_id'], $addedIds, true);
            }

            return ! empty($context['added_user_ids']);
        }

        if ($triggerEvent === 'due_date_passed') {
            if (! $task->due_date || ! $task->due_date->isPast()) {
                return false;
            }

            $statusType = Status::withoutGlobalScope('workspace')
                ->where('id', $task->status_id)
                ->value('type');

            return $statusType !== 'closed';
        }

        return true;
    }

    /**
     * Execute the configured action payload safely within tenant boundaries.
     */
    private function executeAction(Automation $rule, Task $task): bool
    {
        $payload = is_array($rule->action_payload) ? $rule->action_payload : [];

        return match ($rule->action_type) {
            'assign_user' => $this->actionAssignUser($task, $payload),
            'change_status' => $this->actionChangeStatus($task, $payload),
            'change_priority' => $this->actionChangePriority($task, $payload),
            'add_comment' => $this->actionAddComment($rule, $task, $payload),
            default => false,
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function actionAssignUser(Task $task, array $payload): bool
    {
        $userId = (int) ($payload['user_id'] ?? 0);
        if ($userId <= 0) {
            return false;
        }

        $isMember = DB::table('workspace_user')
            ->where('workspace_id', $task->workspace_id)
            ->where('user_id', $userId)
            ->exists();

        if (! $isMember) {
            return false;
        }

        $task->assignees()->syncWithoutDetaching([$userId]);
        Task::withoutGlobalScope('workspace')->where('id', $task->id)->update(['updated_at' => now()]);

        return true;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function actionChangeStatus(Task $task, array $payload): bool
    {
        $targetStatusId = (int) ($payload['status_id'] ?? 0);
        if ($targetStatusId <= 0 || (int) $task->status_id === $targetStatusId) {
            return false;
        }

        $validStatus = Status::withoutGlobalScope('workspace')
            ->where('id', $targetStatusId)
            ->where('task_list_id', $task->task_list_id)
            ->exists();

        if (! $validStatus) {
            return false;
        }

        $task->update(['status_id' => $targetStatusId]);

        return true;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function actionChangePriority(Task $task, array $payload): bool
    {
        $priority = (string) ($payload['priority'] ?? '');
        if (! in_array($priority, Task::PRIORITIES, true) || $task->priority === $priority) {
            return false;
        }

        $task->update(['priority' => $priority]);

        return true;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function actionAddComment(Automation $rule, Task $task, array $payload): bool
    {
        $body = trim((string) ($payload['comment_body'] ?? ''));
        if ($body === '') {
            return false;
        }

        $authorId = (int) ($rule->created_by ?: $task->created_by ?: 0);
        if ($authorId <= 0) {
            return false;
        }

        $assignedTo = null;
        if (! empty($payload['assigned_to'])) {
            $candidate = (int) $payload['assigned_to'];
            $isMember = DB::table('workspace_user')
                ->where('workspace_id', $task->workspace_id)
                ->where('user_id', $candidate)
                ->exists();
            if ($isMember) {
                $assignedTo = $candidate;
            }
        }

        TaskComment::withoutGlobalScope('workspace')->create([
            'workspace_id' => $task->workspace_id,
            'task_id' => $task->id,
            'user_id' => $authorId,
            'assigned_to' => $assignedTo,
            'is_resolved' => false,
            'body' => $body,
        ]);

        Task::withoutGlobalScope('workspace')->where('id', $task->id)->update(['updated_at' => now()]);

        return true;
    }
}
