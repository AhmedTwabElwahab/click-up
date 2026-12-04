<?php

namespace App\Domains\Tasks\Controllers;

use App\Domains\Collaboration\Models\Attachment;
use App\Domains\Collaboration\Models\TaskComment;
use App\Domains\Hierarchy\Models\TaskList;
use App\Domains\Tasks\Models\Task;
use App\Domains\TimeTracking\Models\TimeEntry;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ListViewDataController extends Controller
{
    public function projection(Request $request, TaskList $list): JsonResponse
    {
        $statuses = $list->statuses()->orderBy('order')->get();
        $customFields = $list->customFields()->orderBy('order')->get();

        // Direct join avoids lazy-loading $list->workspace
        $members = User::query()
            ->join('workspace_user', 'users.id', '=', 'workspace_user.user_id')
            ->where('workspace_user.workspace_id', $list->workspace_id)
            ->orderBy('users.name')
            ->get(['users.id', 'users.name', 'users.email']);

        $tasks = Task::where('task_list_id', $list->id)
            ->whereNull('parent_id')
            ->with([
                'assignees:id,name,email',
                'customFieldValues',
                'dependencies.dependsOnTask:id,title',
                'subtasks' => fn ($query) => $query->orderBy('order')->with([
                    'assignees:id,name,email',
                    'customFieldValues',
                ]),
            ])
            ->orderBy('order')
            ->get();

        $allTaskIds = $tasks->pluck('id')
            ->merge($tasks->flatMap(fn (Task $t) => $t->subtasks->pluck('id')))
            ->all();

        // Single conditional aggregation query for both total and unresolved assigned comments
        $commentStats = $this->loadCommentAggregates($allTaskIds);
        $trackedSeconds = $this->loadTrackedSeconds($allTaskIds);
        $attachmentCounts = $this->loadAttachmentCounts($allTaskIds);
        $activeTimer = $this->loadActiveTimer($request->user()->id);
        $workspaceUnresolvedCommentsCount = TaskComment::whereNotNull('assigned_to')
            ->where('is_resolved', false)
            ->count();

        $serializedTasks = $tasks->map(function (Task $task) use ($commentStats, $trackedSeconds, $attachmentCounts): array {
            $stats = $commentStats[$task->id] ?? ['total' => 0, 'unresolved' => 0];
            $data = $task->toArray();
            $data['start_date'] = $task->start_date?->toIso8601String();
            $data['due_date'] = $task->due_date?->toIso8601String();
            $data['comments_count'] = $stats['total'];
            $data['unresolved_comments_count'] = $stats['unresolved'];
            $data['total_tracked_seconds'] = $trackedSeconds[$task->id] ?? 0;
            $data['attachments_count'] = $attachmentCounts[$task->id] ?? 0;
            $data['subtasks'] = $task->subtasks->map(function (Task $sub) use ($commentStats, $trackedSeconds, $attachmentCounts): array {
                $subStats = $commentStats[$sub->id] ?? ['total' => 0, 'unresolved' => 0];
                $subData = $sub->toArray();
                $subData['start_date'] = $sub->start_date?->toIso8601String();
                $subData['due_date'] = $sub->due_date?->toIso8601String();
                $subData['comments_count'] = $subStats['total'];
                $subData['unresolved_comments_count'] = $subStats['unresolved'];
                $subData['total_tracked_seconds'] = $trackedSeconds[$sub->id] ?? 0;
                $subData['attachments_count'] = $attachmentCounts[$sub->id] ?? 0;

                return $subData;
            })->values()->all();

            return $data;
        })->values()->all();

        Log::debug('List projection served.', [
            'task_list_id' => $list->id,
            'workspace_id' => $list->workspace_id,
            'tasks_count' => count($serializedTasks),
        ]);

        return response()->json([
            'workspace_id' => $list->workspace_id,
            'list' => $list->only(['id', 'space_id', 'folder_id', 'name', 'order']),
            'members' => $members,
            'statuses' => $statuses,
            'custom_fields' => $customFields,
            'tasks' => $serializedTasks,
            'active_timer' => $activeTimer,
            'workspace_unresolved_comments_count' => $workspaceUnresolvedCommentsCount,
        ]);
    }

    /**
     * @param  array<int, int>  $taskIds
     * @return array<int, array{total: int, unresolved: int}>
     */
    protected function loadCommentAggregates(array $taskIds): array
    {
        if ($taskIds === []) {
            return [];
        }

        $rows = TaskComment::whereIn('task_id', $taskIds)
            ->select(
                'task_id',
                DB::raw('COUNT(*) as total'),
                DB::raw('SUM(CASE WHEN assigned_to IS NOT NULL AND is_resolved = 0 THEN 1 ELSE 0 END) as unresolved')
            )
            ->groupBy('task_id')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row->task_id] = [
                'total' => (int) $row->total,
                'unresolved' => (int) $row->unresolved,
            ];
        }

        return $result;
    }

    /**
     * @param  array<int, int>  $taskIds
     * @return array<int, int>
     */
    protected function loadTrackedSeconds(array $taskIds): array
    {
        if ($taskIds === []) {
            return [];
        }

        return TimeEntry::whereIn('task_id', $taskIds)
            ->select('task_id', DB::raw('SUM(duration_seconds) as total'))
            ->groupBy('task_id')
            ->pluck('total', 'task_id')
            ->map(fn ($seconds) => (int) $seconds)
            ->all();
    }

    /**
     * @param  array<int, int>  $taskIds
     * @return array<int, int>
     */
    protected function loadAttachmentCounts(array $taskIds): array
    {
        if ($taskIds === []) {
            return [];
        }

        return Attachment::whereIn('task_id', $taskIds)
            ->select('task_id', DB::raw('COUNT(*) as total'))
            ->groupBy('task_id')
            ->pluck('total', 'task_id')
            ->map(fn ($count) => (int) $count)
            ->all();
    }

    protected function loadActiveTimer(int $userId): ?array
    {
        $active = TimeEntry::where('user_id', $userId)
            ->whereNull('ended_at')
            ->with('task:id,title,task_list_id')
            ->latest('started_at')
            ->first();

        if (! $active) {
            return null;
        }

        return [
            'id' => $active->id,
            'task_id' => $active->task_id,
            'task_title' => $active->task?->title,
            'task_list_id' => $active->task?->task_list_id,
            'started_at' => $active->started_at?->toIso8601String(),
            'description' => $active->description,
            'is_billable' => $active->is_billable,
        ];
    }
}
