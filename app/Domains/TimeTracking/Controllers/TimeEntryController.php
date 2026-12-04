<?php

namespace App\Domains\TimeTracking\Controllers;

use App\Domains\Tasks\Models\Task;
use App\Domains\TimeTracking\Actions\StartTimerAction;
use App\Domains\TimeTracking\Actions\StopTimerAction;
use App\Domains\TimeTracking\Actions\StoreManualTimeAction;
use App\Domains\TimeTracking\Actions\UpdateTimeEntryAction;
use App\Domains\TimeTracking\Events\TimerStateChangedEvent;
use App\Domains\TimeTracking\Models\TimeEntry;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class TimeEntryController extends Controller
{
    public function index(Task $task): JsonResponse
    {
        $entries = $task->timeEntries()->with('user:id,name,email')->get();
        $totalSeconds = (int) $entries->sum('duration_seconds');

        return response()->json([
            'time_entries' => $entries,
            'total_seconds' => $totalSeconds,
            'total_tracked_seconds' => $totalSeconds,
        ]);
    }

    public function start(Request $request, Task $task, StartTimerAction $action): JsonResponse
    {
        $data = $request->validate([
            'description' => ['nullable', 'string', 'max:255'],
            'is_billable' => ['sometimes', 'boolean'],
        ]);

        $result = $action->execute(
            $task,
            $request->user(),
            $data['description'] ?? null,
            (bool) ($data['is_billable'] ?? false),
        );

        return response()->json([
            'time_entry' => $result['entry'],
            'stopped_entries' => $result['stopped_entries'],
        ], 201);
    }

    public function stop(Request $request, Task $task, StopTimerAction $action): JsonResponse
    {
        $entry = $action->execute($task, $request->user());
        $totalSeconds = $this->taskTotalSeconds($task->id);

        return response()->json([
            'time_entry' => $entry,
            'total_seconds' => $totalSeconds,
            'total_tracked_seconds' => $totalSeconds,
        ]);
    }

    public function storeManual(Request $request, Task $task, StoreManualTimeAction $action): JsonResponse
    {
        $data = $request->validate([
            'duration_seconds' => ['nullable', 'integer', 'min:1', 'max:864000'],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:14400'],
            'hours' => ['nullable', 'integer', 'min:0', 'max:240'],
            'minutes' => ['nullable', 'integer', 'min:0', 'max:59'],
            'date' => ['nullable', 'date'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_billable' => ['sometimes', 'boolean'],
            'started_at' => ['nullable', 'date'],
            'ended_at' => ['nullable', 'date'],
        ]);

        $entry = $action->execute($task, $request->user(), $data);
        $totalSeconds = $this->taskTotalSeconds($task->id);

        return response()->json([
            'time_entry' => $entry,
            'total_seconds' => $totalSeconds,
            'total_tracked_seconds' => $totalSeconds,
        ], 201);
    }

    public function update(Request $request, TimeEntry $timeEntry, UpdateTimeEntryAction $action): JsonResponse
    {
        Gate::authorize('modify', $timeEntry);

        $data = $request->validate([
            'duration_seconds' => ['nullable', 'integer', 'min:1', 'max:864000'],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:14400'],
            'hours' => ['nullable', 'integer', 'min:0', 'max:240'],
            'minutes' => ['nullable', 'integer', 'min:0', 'max:59'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'is_billable' => ['sometimes', 'boolean'],
        ]);

        $updated = $action->execute($timeEntry, $request->user(), $data);
        $totalSeconds = $this->taskTotalSeconds($updated->task_id);

        return response()->json([
            'time_entry' => $updated,
            'total_seconds' => $totalSeconds,
            'total_tracked_seconds' => $totalSeconds,
        ]);
    }

    public function destroy(Request $request, TimeEntry $timeEntry): JsonResponse
    {
        Gate::authorize('modify', $timeEntry);

        if ($timeEntry->ended_at === null) {
            throw ValidationException::withMessages([
                'timer' => ['Stop the running timer before deleting this time entry.'],
            ]);
        }

        $entryId = $timeEntry->id;
        $taskId = $timeEntry->task_id;
        $broadcastEvent = new TimerStateChangedEvent($timeEntry, 'deleted');

        $timeEntry->delete();
        Task::where('id', $taskId)->update(['updated_at' => now()]);

        Log::info('Time entry deleted.', [
            'time_entry_id' => $entryId,
            'task_id' => $taskId,
            'actor_id' => $request->user()->id,
        ]);

        event($broadcastEvent);

        $totalSeconds = $this->taskTotalSeconds($taskId);

        return response()->json([
            'deleted' => true,
            'total_seconds' => $totalSeconds,
            'total_tracked_seconds' => $totalSeconds,
        ]);
    }

    private function taskTotalSeconds(int $taskId): int
    {
        return (int) TimeEntry::where('task_id', $taskId)->sum('duration_seconds');
    }
}
