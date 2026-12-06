<?php

namespace App\Domains\Automation\Controllers;

use App\Domains\Automation\Models\TaskRecurrence;
use App\Domains\Hierarchy\Models\Workspace;
use App\Domains\Tasks\Models\Task;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class TaskRecurrenceController extends Controller
{
    public function upsert(Request $request, Task $task): JsonResponse
    {
        $workspace = Workspace::findOrFail((int) session('current_workspace_id'));
        abort_unless($workspace->isMemberOrHigher($request->user()), 403, 'Guests cannot configure recurring schedules.');

        if ($task->parent_id !== null) {
            return response()->json([
                'message' => 'Only top-level tasks can be configured as recurring templates.',
            ], 422);
        }

        $data = $request->validate([
            'frequency' => ['required', Rule::in(TaskRecurrence::FREQUENCIES)],
            'interval' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'days_of_week' => ['nullable', 'array'],
            'days_of_week.*' => [Rule::in(array_keys(TaskRecurrence::WEEKDAY_ISO_MAP))],
            'day_of_month' => ['nullable', 'integer', 'min:1', 'max:31'],
            'next_run_at' => ['nullable', 'date'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $frequency = $data['frequency'];
        $interval = max(1, (int) ($data['interval'] ?? 1));
        $daysOfWeek = $frequency === 'weekly'
            ? array_values(array_unique(array_map('strtolower', $data['days_of_week'] ?? [])))
            : null;
        $dayOfMonth = $frequency === 'monthly'
            ? (int) ($data['day_of_month'] ?? now()->day)
            : null;

        $draft = new TaskRecurrence([
            'frequency' => $frequency,
            'interval' => $interval,
            'days_of_week' => $daysOfWeek,
            'day_of_month' => $dayOfMonth,
        ]);

        $nextRunAt = ! empty($data['next_run_at'])
            ? Carbon::parse($data['next_run_at'])
            : $draft->calculateNextRunAt(now()->setTime(9, 0, 0));

        $recurrence = TaskRecurrence::updateOrCreate(
            ['task_id' => $task->id],
            [
                'workspace_id' => $task->workspace_id,
                'frequency' => $frequency,
                'interval' => $interval,
                'days_of_week' => $daysOfWeek !== [] ? $daysOfWeek : null,
                'day_of_month' => $dayOfMonth,
                'next_run_at' => $nextRunAt,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                'created_by' => $request->user()->id,
            ]
        );

        Task::where('id', $task->id)->update(['updated_at' => now()]);

        Log::info('Task recurrence schedule saved.', [
            'workspace_id' => $task->workspace_id,
            'task_id' => $task->id,
            'frequency' => $recurrence->frequency,
            'next_run_at' => $recurrence->next_run_at?->toIso8601String(),
        ]);

        return response()->json([
            'recurrence' => $this->serializeRecurrence($recurrence),
        ]);
    }

    public function destroy(Request $request, Task $task): JsonResponse
    {
        $workspace = Workspace::findOrFail((int) session('current_workspace_id'));
        abort_unless($workspace->isMemberOrHigher($request->user()), 403, 'Guests cannot remove recurring schedules.');

        TaskRecurrence::where('task_id', $task->id)->delete();
        Task::where('id', $task->id)->update(['updated_at' => now()]);

        Log::info('Task recurrence schedule removed.', [
            'workspace_id' => $task->workspace_id,
            'task_id' => $task->id,
        ]);

        return response()->json(['deleted' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeRecurrence(TaskRecurrence $recurrence): array
    {
        return [
            'id' => $recurrence->id,
            'task_id' => $recurrence->task_id,
            'frequency' => $recurrence->frequency,
            'interval' => $recurrence->interval,
            'days_of_week' => $recurrence->days_of_week ?? [],
            'day_of_month' => $recurrence->day_of_month,
            'next_run_at' => $recurrence->next_run_at?->toIso8601String(),
            'last_run_at' => $recurrence->last_run_at?->toIso8601String(),
            'is_active' => $recurrence->is_active,
        ];
    }
}
