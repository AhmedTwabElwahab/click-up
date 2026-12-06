<?php

namespace App\Domains\Automation\Actions;

use App\Domains\Automation\Models\TaskRecurrence;
use App\Domains\Hierarchy\Models\Status;
use App\Domains\Tasks\Models\CustomFieldValue;
use App\Domains\Tasks\Models\Task;
use App\Shared\Support\ActivityRecorder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CloneRecurringTaskAction
{
    /**
     * Atomically clone a due recurring template task (with assignees, custom fields, and 1-level subtasks)
     * into the same TaskList with its initial `open` status, then advance `next_run_at`.
     */
    public function execute(int $recurrenceId): ?Task
    {
        return DB::transaction(function () use ($recurrenceId): ?Task {
            $now = now();

            $recurrence = TaskRecurrence::withoutGlobalScope('workspace')
                ->where('id', $recurrenceId)
                ->lockForUpdate()
                ->first();

            if (! $recurrence || ! $recurrence->is_active || ! $recurrence->next_run_at || $recurrence->next_run_at->gt($now)) {
                return null;
            }

            $template = Task::withoutGlobalScope('workspace')
                ->with([
                    'assignees:id',
                    'customFieldValues',
                    'subtasks' => fn ($q) => $q->withoutGlobalScope('workspace')
                        ->orderBy('order')
                        ->with(['assignees:id', 'customFieldValues']),
                ])
                ->find($recurrence->task_id);

            if (! $template) {
                $recurrence->update(['is_active' => false]);

                return null;
            }

            $statuses = Status::withoutGlobalScope('workspace')
                ->where('task_list_id', $template->task_list_id)
                ->orderBy('order')
                ->get();

            $initialStatus = $statuses->firstWhere('type', 'open') ?? $statuses->first();
            if (! $initialStatus) {
                return null;
            }

            $scheduledAt = $recurrence->next_run_at->copy();
            $newDueDate = $template->due_date
                ? $scheduledAt->copy()->setTimeFrom($template->due_date)
                : $scheduledAt->copy();

            $newStartDate = null;
            if ($template->start_date && $template->due_date) {
                $durationSeconds = max(0, (int) $template->start_date->diffInSeconds($template->due_date, false));
                $newStartDate = $newDueDate->copy()->subSeconds($durationSeconds);
            } elseif ($template->start_date) {
                $newStartDate = $scheduledAt->copy()->setTimeFrom($template->start_date);
            }

            $nextOrder = (int) Task::withoutGlobalScope('workspace')
                ->where('task_list_id', $template->task_list_id)
                ->where('status_id', $initialStatus->id)
                ->whereNull('parent_id')
                ->max('order') + 1;

            $cloned = Task::withoutGlobalScope('workspace')->create([
                'workspace_id' => $template->workspace_id,
                'task_list_id' => $template->task_list_id,
                'parent_id' => null,
                'status_id' => $initialStatus->id,
                'title' => $template->title,
                'description' => $template->description,
                'priority' => $template->priority,
                'start_date' => $newStartDate,
                'due_date' => $newDueDate,
                'order' => $nextOrder,
                'created_by' => $recurrence->created_by ?: $template->created_by,
            ]);

            $assigneeIds = $template->assignees->pluck('id')->all();
            if ($assigneeIds !== []) {
                $cloned->assignees()->syncWithoutDetaching($assigneeIds);
            }

            foreach ($template->customFieldValues as $cfv) {
                CustomFieldValue::withoutGlobalScope('workspace')->create([
                    'workspace_id' => $template->workspace_id,
                    'task_id' => $cloned->id,
                    'custom_field_id' => $cfv->custom_field_id,
                    'value' => $cfv->value,
                ]);
            }

            foreach ($template->subtasks as $idx => $sub) {
                $clonedSub = Task::withoutGlobalScope('workspace')->create([
                    'workspace_id' => $template->workspace_id,
                    'task_list_id' => $template->task_list_id,
                    'parent_id' => $cloned->id,
                    'status_id' => $initialStatus->id,
                    'title' => $sub->title,
                    'description' => $sub->description,
                    'priority' => $sub->priority,
                    'start_date' => null,
                    'due_date' => null,
                    'order' => $idx,
                    'created_by' => $recurrence->created_by ?: $sub->created_by,
                ]);

                $subAssigneeIds = $sub->assignees->pluck('id')->all();
                if ($subAssigneeIds !== []) {
                    $clonedSub->assignees()->syncWithoutDetaching($subAssigneeIds);
                }

                foreach ($sub->customFieldValues as $subCfv) {
                    CustomFieldValue::withoutGlobalScope('workspace')->create([
                        'workspace_id' => $template->workspace_id,
                        'task_id' => $clonedSub->id,
                        'custom_field_id' => $subCfv->custom_field_id,
                        'value' => $subCfv->value,
                    ]);
                }
            }

            // Advance schedule cleanly past current time (prevents duplicate catch-up storms)
            $nextRunAt = $recurrence->calculateNextRunAt($scheduledAt);
            $guard = 0;
            while ($nextRunAt->lte($now) && $guard < 366) {
                $nextRunAt = $recurrence->calculateNextRunAt($nextRunAt);
                $guard++;
            }

            $recurrence->update([
                'last_run_at' => $now,
                'next_run_at' => $nextRunAt,
            ]);

            Log::info('Recurring task cloned.', [
                'workspace_id' => $template->workspace_id,
                'recurrence_id' => $recurrence->id,
                'template_task_id' => $template->id,
                'cloned_task_id' => $cloned->id,
                'next_run_at' => $nextRunAt->toIso8601String(),
            ]);

            ActivityRecorder::record(
                workspaceId: (int) $template->workspace_id,
                subjectType: 'Task',
                subjectId: (int) $cloned->id,
                subjectTitle: (string) $cloned->title,
                event: 'recurring_task_created',
                properties: [
                    'actor_label' => 'System Automation',
                    'recurrence_id' => $recurrence->id,
                    'template_task_id' => $template->id,
                    'task_id' => $cloned->id,
                    'frequency' => $recurrence->frequency,
                    'next_run_at' => $nextRunAt->toIso8601String(),
                ],
                userId: null,
                systemActor: true,
            );

            return $cloned;
        });
    }
}
