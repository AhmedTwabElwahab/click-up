<?php

namespace App\Domains\Tasks\Controllers;

use App\Domains\Collaboration\Models\Attachment;
use App\Domains\Collaboration\Models\TaskComment;
use App\Domains\Hierarchy\Models\TaskList;
use App\Domains\Tasks\Models\Task;
use App\Domains\Tasks\Services\TaskDependencyGuard;
use App\Domains\TimeTracking\Models\TimeEntry;
use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ListViewDataController extends Controller
{
    public function projection(Request $request, TaskList $list): JsonResponse
    {
        $serverTimestamp = now()->toIso8601String();
        $statuses = $list->statuses()->orderBy('order')->get();
        $customFields = $list->customFields()->orderBy('order')->get();

        // Direct join avoids lazy-loading $list->workspace
        $members = User::query()
            ->join('workspace_user', 'users.id', '=', 'workspace_user.user_id')
            ->where('workspace_user.workspace_id', $list->workspace_id)
            ->orderBy('users.name')
            ->get(['users.id', 'users.name', 'users.email']);

        $tasks = $this->loadHydratedTopTasks($list->id);

        $topTaskIds = $tasks->pluck('id')->map(fn ($id) => (int) $id)->all();
        $subTasks = $tasks->flatMap(fn (Task $t) => $t->subtasks);
        $subTaskIds = $subTasks->pluck('id')->map(fn ($id) => (int) $id)->all();
        $allTaskIds = array_merge($topTaskIds, $subTaskIds);

        // Single conditional aggregation query for both total and unresolved assigned comments
        $commentStats = $this->loadCommentAggregates($allTaskIds);
        $trackedSeconds = $this->loadTrackedSeconds($allTaskIds);
        $attachmentCounts = $this->loadAttachmentCounts($allTaskIds);
        $activeTimer = $this->loadActiveTimer($request->user()->id);
        $workspaceUnresolvedCommentsCount = TaskComment::whereNotNull('assigned_to')
            ->where('is_resolved', false)
            ->count();

        $maxTaskTimestamp = $tasks->concat($subTasks)
            ->max(fn (Task $t) => $t->updated_at?->getTimestamp() ?? 0) ?? 0;

        $stateHash = $this->buildStateHash(
            list: $list,
            statuses: $statuses,
            customFields: $customFields,
            topTaskIds: $topTaskIds,
            subTaskIds: $subTaskIds,
            maxTaskTimestamp: (int) $maxTaskTimestamp,
            totalComments: array_sum(array_column($commentStats, 'total')),
            unresolvedComments: array_sum(array_column($commentStats, 'unresolved')),
            totalTrackedSeconds: array_sum($trackedSeconds),
            totalAttachments: array_sum($attachmentCounts),
            activeTimer: $activeTimer,
            workspaceUnresolvedCommentsCount: $workspaceUnresolvedCommentsCount,
        );

        $serializedTasks = $this->serializeTasks($tasks, $statuses, $commentStats, $trackedSeconds, $attachmentCounts);

        Log::debug('List projection served.', [
            'task_list_id' => $list->id,
            'workspace_id' => $list->workspace_id,
            'tasks_count' => count($serializedTasks),
        ]);

        return response()->json([
            'workspace_id' => $list->workspace_id,
            'server_timestamp' => $serverTimestamp,
            'state_hash' => $stateHash,
            'list' => $list->only(['id', 'space_id', 'folder_id', 'name', 'order']),
            'members' => $members,
            'statuses' => $statuses,
            'custom_fields' => $customFields,
            'tasks' => $serializedTasks,
            'active_timer' => $activeTimer,
            'workspace_unresolved_comments_count' => $workspaceUnresolvedCommentsCount,
        ]);
    }

    public function sync(Request $request, TaskList $list): JsonResponse|Response
    {
        $serverTimestamp = now()->toIso8601String();
        $sinceParam = $request->query('since');
        $clientHash = is_string($request->query('hash')) && $request->query('hash') !== ''
            ? $request->query('hash')
            : null;

        $since = null;
        if (is_string($sinceParam) && $sinceParam !== '') {
            try {
                $since = Carbon::parse($sinceParam);
            } catch (Throwable) {
                $since = null;
            }
        }

        $statuses = $list->statuses()->orderBy('order')->get();
        $customFields = $list->customFields()->orderBy('order')->get();

        $taskRows = Task::where('task_list_id', $list->id)
            ->orderBy('order')
            ->get(['id', 'parent_id', 'updated_at']);

        $topTaskIds = [];
        $subTaskIds = [];
        $taskToParent = [];
        $touchedTopIds = [];
        $maxTaskTimestamp = 0;

        foreach ($taskRows as $row) {
            $id = (int) $row->id;
            $parentId = $row->parent_id ? (int) $row->parent_id : $id;
            $taskToParent[$id] = $parentId;

            if ($row->parent_id === null) {
                $topTaskIds[] = $id;
            } else {
                $subTaskIds[] = $id;
            }

            $ts = $row->updated_at?->getTimestamp() ?? 0;
            if ($ts > $maxTaskTimestamp) {
                $maxTaskTimestamp = $ts;
            }

            if ($since === null || ($row->updated_at && $row->updated_at->gt($since))) {
                $touchedTopIds[$parentId] = true;
            }
        }

        $allTaskIds = array_merge($topTaskIds, $subTaskIds);

        [$commentStats, $commentTouched] = $this->loadCommentAggregatesWithChanges($allTaskIds, $since);
        [$trackedSeconds, $timeTouched] = $this->loadTrackedSecondsWithChanges($allTaskIds, $since);
        [$attachmentCounts, $attachmentTouched] = $this->loadAttachmentCountsWithChanges($allTaskIds, $since);

        foreach (array_merge($commentTouched, $timeTouched, $attachmentTouched) as $changedTaskId) {
            if (isset($taskToParent[$changedTaskId])) {
                $touchedTopIds[$taskToParent[$changedTaskId]] = true;
            }
        }

        $activeTimer = $this->loadActiveTimer($request->user()->id);
        $workspaceUnresolvedCommentsCount = TaskComment::whereNotNull('assigned_to')
            ->where('is_resolved', false)
            ->count();

        $currentHash = $this->buildStateHash(
            list: $list,
            statuses: $statuses,
            customFields: $customFields,
            topTaskIds: $topTaskIds,
            subTaskIds: $subTaskIds,
            maxTaskTimestamp: $maxTaskTimestamp,
            totalComments: array_sum(array_column($commentStats, 'total')),
            unresolvedComments: array_sum(array_column($commentStats, 'unresolved')),
            totalTrackedSeconds: array_sum($trackedSeconds),
            totalAttachments: array_sum($attachmentCounts),
            activeTimer: $activeTimer,
            workspaceUnresolvedCommentsCount: $workspaceUnresolvedCommentsCount,
        );

        $metaChanged = $since !== null && (
            ($list->updated_at && $list->updated_at->gt($since))
            || $statuses->contains(fn ($s) => $s->updated_at && $s->updated_at->gt($since))
            || $customFields->contains(fn ($f) => $f->updated_at && $f->updated_at->gt($since))
        );

        $validTouchedIds = array_values(array_intersect(array_keys($touchedTopIds), $topTaskIds));

        if ($since !== null && $validTouchedIds === [] && ! $metaChanged && ($clientHash === null || $clientHash === $currentHash)) {
            return response()->noContent();
        }

        $updatedTasks = $validTouchedIds !== []
            ? $this->serializeTasks(
                $this->loadHydratedTopTasks($list->id, $validTouchedIds),
                $statuses,
                $commentStats,
                $trackedSeconds,
                $attachmentCounts,
            )
            : [];

        Log::debug('List delta sync served.', [
            'task_list_id' => $list->id,
            'workspace_id' => $list->workspace_id,
            'updated_tasks_count' => count($updatedTasks),
        ]);

        return response()->json([
            'server_timestamp' => $serverTimestamp,
            'state_hash' => $currentHash,
            'list' => $list->only(['id', 'space_id', 'folder_id', 'name', 'order']),
            'statuses' => $statuses,
            'custom_fields' => $customFields,
            'existing_task_ids' => array_values($topTaskIds),
            'updated_tasks' => $updatedTasks,
            'active_timer' => $activeTimer,
            'workspace_unresolved_comments_count' => $workspaceUnresolvedCommentsCount,
        ]);
    }

    /**
     * @param  array<int, int>|null  $onlyTaskIds
     * @return Collection<int, Task>
     */
    protected function loadHydratedTopTasks(int $listId, ?array $onlyTaskIds = null): Collection
    {
        $query = Task::where('task_list_id', $listId)
            ->whereNull('parent_id')
            ->with([
                'assignees:id,name,email',
                'customFieldValues',
                'dependencies.dependsOnTask:id,title,status_id',
                'subtasks' => fn ($q) => $q->orderBy('order')->with([
                    'assignees:id,name,email',
                    'customFieldValues',
                ]),
            ])
            ->orderBy('order');

        if ($onlyTaskIds !== null) {
            $query->whereIn('id', $onlyTaskIds);
        }

        return $query->get();
    }

    /**
     * @param  Collection<int, Task>  $tasks
     * @param  array<int, array{total: int, unresolved: int}>  $commentStats
     * @param  array<int, int>  $trackedSeconds
     * @param  array<int, int>  $attachmentCounts
     * @return array<int, array<string, mixed>>
     */
    protected function serializeTasks(
        Collection $tasks,
        Collection $statuses,
        array $commentStats,
        array $trackedSeconds,
        array $attachmentCounts,
    ): array {
        $statusById = $statuses->keyBy('id');
        $dependencyGuard = app(TaskDependencyGuard::class);

        return $tasks->map(function (Task $task) use ($statusById, $dependencyGuard, $commentStats, $trackedSeconds, $attachmentCounts): array {
            $stats = $commentStats[$task->id] ?? ['total' => 0, 'unresolved' => 0];
            $blockingTasks = $dependencyGuard->extractIncompleteBlockingTasks($task, $statusById);
            $data = $task->toArray();
            $data['start_date'] = $task->start_date?->toIso8601String();
            $data['due_date'] = $task->due_date?->toIso8601String();
            $data['comments_count'] = $stats['total'];
            $data['unresolved_comments_count'] = $stats['unresolved'];
            $data['total_tracked_seconds'] = $trackedSeconds[$task->id] ?? 0;
            $data['attachments_count'] = $attachmentCounts[$task->id] ?? 0;
            $data['is_blocked'] = count($blockingTasks) > 0;
            $data['blocking_tasks_count'] = count($blockingTasks);
            $data['blocking_tasks'] = $blockingTasks;
            $data['subtasks'] = $task->subtasks->map(function (Task $sub) use ($commentStats, $trackedSeconds, $attachmentCounts): array {
                $subStats = $commentStats[$sub->id] ?? ['total' => 0, 'unresolved' => 0];
                $subData = $sub->toArray();
                $subData['start_date'] = $sub->start_date?->toIso8601String();
                $subData['due_date'] = $sub->due_date?->toIso8601String();
                $subData['comments_count'] = $subStats['total'];
                $subData['unresolved_comments_count'] = $subStats['unresolved'];
                $subData['total_tracked_seconds'] = $trackedSeconds[$sub->id] ?? 0;
                $subData['attachments_count'] = $attachmentCounts[$sub->id] ?? 0;
                $subData['is_blocked'] = false;
                $subData['blocking_tasks_count'] = 0;
                $subData['blocking_tasks'] = [];

                return $subData;
            })->values()->all();

            return $data;
        })->values()->all();
    }

    /**
     * @param  array<int, int>  $topTaskIds
     * @param  array<int, int>  $subTaskIds
     */
    protected function buildStateHash(
        TaskList $list,
        Collection $statuses,
        Collection $customFields,
        array $topTaskIds,
        array $subTaskIds,
        int $maxTaskTimestamp,
        int $totalComments,
        int $unresolvedComments,
        int $totalTrackedSeconds,
        int $totalAttachments,
        ?array $activeTimer,
        int $workspaceUnresolvedCommentsCount,
    ): string {
        sort($topTaskIds);
        sort($subTaskIds);

        $signature = implode('#', [
            $list->id,
            $list->name,
            $list->updated_at?->getTimestamp() ?? 0,
            $statuses->map(fn ($s) => "{$s->id}:{$s->name}:{$s->color}:{$s->type}:{$s->order}")->implode('|'),
            $customFields->map(fn ($f) => "{$f->id}:{$f->name}:{$f->type}:{$f->order}")->implode('|'),
            implode(',', $topTaskIds),
            implode(',', $subTaskIds),
            $maxTaskTimestamp,
            $totalComments,
            $unresolvedComments,
            $totalTrackedSeconds,
            $totalAttachments,
            $activeTimer ? "{$activeTimer['id']}:{$activeTimer['task_id']}:{$activeTimer['started_at']}" : 'none',
            $workspaceUnresolvedCommentsCount,
        ]);

        return substr(sha1($signature), 0, 20);
    }

    /**
     * @param  array<int, int>  $taskIds
     * @return array<int, array{total: int, unresolved: int}>
     */
    protected function loadCommentAggregates(array $taskIds): array
    {
        [$result] = $this->loadCommentAggregatesWithChanges($taskIds, null);

        return $result;
    }

    /**
     * @param  array<int, int>  $taskIds
     * @return array{0: array<int, array{total: int, unresolved: int}>, 1: array<int, int>}
     */
    protected function loadCommentAggregatesWithChanges(array $taskIds, ?Carbon $since): array
    {
        if ($taskIds === []) {
            return [[], []];
        }

        $selects = [
            'task_id',
            DB::raw('COUNT(*) as total'),
            DB::raw('SUM(CASE WHEN assigned_to IS NOT NULL AND is_resolved = 0 THEN 1 ELSE 0 END) as unresolved'),
        ];

        if ($since !== null) {
            $selects[] = DB::raw('MAX(updated_at) as max_updated');
        }

        $rows = TaskComment::whereIn('task_id', $taskIds)
            ->select($selects)
            ->groupBy('task_id')
            ->get();

        $result = [];
        $touched = [];
        foreach ($rows as $row) {
            $tid = (int) $row->task_id;
            $result[$tid] = [
                'total' => (int) $row->total,
                'unresolved' => (int) $row->unresolved,
            ];
            if ($since !== null && ! empty($row->max_updated) && Carbon::parse($row->max_updated)->gt($since)) {
                $touched[] = $tid;
            }
        }

        return [$result, $touched];
    }

    /**
     * @param  array<int, int>  $taskIds
     * @return array<int, int>
     */
    protected function loadTrackedSeconds(array $taskIds): array
    {
        [$result] = $this->loadTrackedSecondsWithChanges($taskIds, null);

        return $result;
    }

    /**
     * @param  array<int, int>  $taskIds
     * @return array{0: array<int, int>, 1: array<int, int>}
     */
    protected function loadTrackedSecondsWithChanges(array $taskIds, ?Carbon $since): array
    {
        if ($taskIds === []) {
            return [[], []];
        }

        $selects = [
            'task_id',
            DB::raw('SUM(duration_seconds) as total'),
        ];

        if ($since !== null) {
            $selects[] = DB::raw('MAX(updated_at) as max_updated');
        }

        $rows = TimeEntry::whereIn('task_id', $taskIds)
            ->select($selects)
            ->groupBy('task_id')
            ->get();

        $result = [];
        $touched = [];
        foreach ($rows as $row) {
            $tid = (int) $row->task_id;
            $result[$tid] = (int) $row->total;
            if ($since !== null && ! empty($row->max_updated) && Carbon::parse($row->max_updated)->gt($since)) {
                $touched[] = $tid;
            }
        }

        return [$result, $touched];
    }

    /**
     * @param  array<int, int>  $taskIds
     * @return array<int, int>
     */
    protected function loadAttachmentCounts(array $taskIds): array
    {
        [$result] = $this->loadAttachmentCountsWithChanges($taskIds, null);

        return $result;
    }

    /**
     * @param  array<int, int>  $taskIds
     * @return array{0: array<int, int>, 1: array<int, int>}
     */
    protected function loadAttachmentCountsWithChanges(array $taskIds, ?Carbon $since): array
    {
        if ($taskIds === []) {
            return [[], []];
        }

        $selects = [
            'task_id',
            DB::raw('COUNT(*) as total'),
        ];

        if ($since !== null) {
            $selects[] = DB::raw('MAX(updated_at) as max_updated');
        }

        $rows = Attachment::whereIn('task_id', $taskIds)
            ->select($selects)
            ->groupBy('task_id')
            ->get();

        $result = [];
        $touched = [];
        foreach ($rows as $row) {
            $tid = (int) $row->task_id;
            $result[$tid] = (int) $row->total;
            if ($since !== null && ! empty($row->max_updated) && Carbon::parse($row->max_updated)->gt($since)) {
                $touched[] = $tid;
            }
        }

        return [$result, $touched];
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
