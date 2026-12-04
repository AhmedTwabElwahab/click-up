<?php

namespace App\Domains\TimeTracking\Controllers;

use App\Domains\Tasks\Models\Task;
use App\Domains\TimeTracking\Actions\StartTimerAction;
use App\Domains\TimeTracking\Actions\StopTimerAction;
use App\Domains\TimeTracking\Actions\StoreManualTimeAction;
use App\Domains\TimeTracking\Models\TimeEntry;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class TimeEntryController extends Controller
{
    public function index(Task $task): JsonResponse
    {
        $entries = $task->timeEntries()->with('user:id,name,email')->get();
        $totalSeconds = (int) $entries->sum('duration_seconds');

        return response()->json([
            'time_entries' => $entries,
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

        return response()->json(['time_entry' => $entry]);
    }

    public function storeManual(Request $request, Task $task, StoreManualTimeAction $action): JsonResponse
    {
        $data = $request->validate([
            'duration_seconds' => ['required', 'integer', 'min:1', 'max:864000'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_billable' => ['sometimes', 'boolean'],
            'started_at' => ['nullable', 'date'],
            'ended_at' => ['nullable', 'date'],
        ]);

        $entry = $action->execute($task, $request->user(), $data);

        return response()->json(['time_entry' => $entry], 201);
    }

    public function destroy(TimeEntry $timeEntry): JsonResponse
    {
        $entryId = $timeEntry->id;
        $timeEntry->delete();
        Log::info('Time entry deleted.', ['time_entry_id' => $entryId]);

        return response()->json(['deleted' => true]);
    }
}
