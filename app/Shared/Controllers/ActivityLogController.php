<?php

namespace App\Shared\Controllers;

use App\Domains\Hierarchy\Models\Workspace;
use App\Domains\Tasks\Models\Task;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Shared\Models\ActivityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class ActivityLogController extends Controller
{
    public const FILTERABLE_EVENTS = [
        'created',
        'updated',
        'deleted',
        'status_changed',
        'priority_changed',
        'due_date_changed',
        'assigned',
        'unassigned',
        'comment_added',
        'comment_edited',
        'proofing_pin_added',
        'comment_resolved',
        'comment_reopened',
        'attachment_added',
        'timer_started',
        'timer_stopped',
        'manual_time_logged',
        'time_entry_updated',
        'member_added',
        'member_role_updated',
        'member_removed',
        'automation_executed',
        'recurring_task_created',
    ];

    public function index(Request $request): View|JsonResponse
    {
        $workspace = Workspace::findOrFail((int) session('current_workspace_id'));
        $user = $request->user();

        $role = $workspace->users()->where('users.id', $user->id)->value('workspace_user.role');
        $allowed = $workspace->isOwner($user) || in_array($role, ['admin', 'member'], true);
        abort_unless($allowed, 403, 'Guests cannot access the workspace-wide activity log.');

        $data = $request->validate([
            'user_id' => ['nullable', 'integer'],
            'event' => ['nullable', 'string', 'max:60'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);

        $query = ActivityLog::with('user:id,name,email')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (! empty($data['user_id'])) {
            $query->where('user_id', (int) $data['user_id']);
        }

        if (! empty($data['event'])) {
            $query->where('event', $data['event']);
        }

        if (! empty($data['date_from'])) {
            $query->where('created_at', '>=', $data['date_from'].' 00:00:00');
        }

        if (! empty($data['date_to'])) {
            $query->where('created_at', '<=', $data['date_to'].' 23:59:59');
        }

        $perPage = (int) ($data['per_page'] ?? 25);
        $paginator = $query->paginate($perPage);

        $serializedItems = collect($paginator->items())
            ->map(fn (ActivityLog $log): array => $this->serializeLog($log))
            ->values()
            ->all();

        $payload = [
            'data' => $serializedItems,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];

        if ($request->expectsJson()) {
            return response()->json($payload);
        }

        $members = User::query()
            ->join('workspace_user', 'users.id', '=', 'workspace_user.user_id')
            ->where('workspace_user.workspace_id', $workspace->id)
            ->orderBy('users.name')
            ->get(['users.id', 'users.name', 'users.email']);

        Log::debug('Workspace activity feed rendered.', [
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'total_logs' => $paginator->total(),
        ]);

        return view('shared.activity.index', [
            'workspace' => $workspace->only(['id', 'name', 'slug']),
            'currentUser' => $user->only(['id', 'name', 'email']),
            'members' => $members,
            'events' => self::FILTERABLE_EVENTS,
            'initialFeed' => $payload,
        ]);
    }

    public function taskActivity(Task $task): JsonResponse
    {
        $logs = ActivityLog::with('user:id,name,email')
            ->where(function ($query) use ($task): void {
                $query->where(function ($sub) use ($task): void {
                    $sub->where('subject_type', 'Task')
                        ->where('subject_id', $task->id);
                })->orWhere('properties->task_id', $task->id);
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(60)
            ->get()
            ->map(fn (ActivityLog $log): array => $this->serializeLog($log))
            ->values()
            ->all();

        return response()->json([
            'task_id' => $task->id,
            'activities' => $logs,
        ]);
    }

    private function serializeLog(ActivityLog $log): array
    {
        return [
            'id' => $log->id,
            'user' => $log->user ? $log->user->only(['id', 'name', 'email']) : null,
            'subject_type' => $log->subject_type,
            'subject_id' => $log->subject_id,
            'subject_title' => $log->subject_title,
            'event' => $log->event,
            'properties' => $log->properties ?? [],
            'created_at' => $log->created_at?->toIso8601String(),
        ];
    }
}
