<?php

namespace App\Domains\Hierarchy\Controllers;

use App\Domains\Hierarchy\Actions\AddWorkspaceMemberAction;
use App\Domains\Hierarchy\Models\Workspace;
use App\Domains\Tasks\Models\Task;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Shared\Support\ActivityRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WorkspaceMemberController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        $workspace = $this->currentWorkspace();
        Gate::authorize('manageMembers', $workspace);

        $members = $workspace->users()
            ->select('users.id', 'users.name', 'users.email')
            ->orderByRaw('CASE WHEN users.id = ? THEN 0 ELSE 1 END', [$workspace->owner_id])
            ->orderByRaw("CASE workspace_user.role WHEN 'admin' THEN 1 WHEN 'member' THEN 2 ELSE 3 END")
            ->orderBy('users.name')
            ->get()
            ->map(fn (User $member): array => $this->formatMember($workspace, $member, (string) $member->pivot->role, $member->pivot->created_at?->toIso8601String()))
            ->values()
            ->all();

        if ($request->expectsJson()) {
            return response()->json([
                'workspace' => $workspace->only(['id', 'name', 'slug', 'owner_id']),
                'members' => $members,
            ]);
        }

        Log::debug('Workspace members view rendered.', [
            'workspace_id' => $workspace->id,
            'actor_id' => $request->user()->id,
            'members_count' => count($members),
        ]);

        return view('hierarchy.members.index', [
            'workspace' => $workspace->only(['id', 'name', 'slug', 'owner_id']),
            'currentUser' => $request->user()->only(['id', 'name', 'email']),
            'members' => $members,
            'roles' => Workspace::ROLES,
        ]);
    }

    public function store(Request $request, AddWorkspaceMemberAction $action): JsonResponse
    {
        $workspace = $this->currentWorkspace();
        Gate::authorize('manageMembers', $workspace);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'role' => ['required', Rule::in(Workspace::ROLES)],
        ]);

        $result = $action->execute(
            $workspace,
            $request->user(),
            $data['name'],
            $data['email'],
            $data['role'],
        );

        return response()->json([
            'member' => $this->formatMember($workspace, $result['user'], $result['role'], now()->toIso8601String()),
            'was_created' => $result['was_created'],
        ], 201);
    }

    public function updateRole(Request $request, User $user): JsonResponse
    {
        $workspace = $this->currentWorkspace();
        Gate::authorize('manageMembers', $workspace);

        $memberRecord = $workspace->users()->where('users.id', $user->id)->first();
        abort_unless($memberRecord !== null, 404, 'Member not found in this workspace.');

        Gate::authorize('modifyMember', [$workspace, $user]);

        $data = $request->validate([
            'role' => ['required', Rule::in(Workspace::ROLES)],
        ]);

        $previousRole = (string) $memberRecord->pivot->role;
        $workspace->users()->updateExistingPivot($user->id, ['role' => $data['role']]);

        Log::info('Workspace member role updated.', [
            'workspace_id' => $workspace->id,
            'actor_id' => $request->user()->id,
            'member_id' => $user->id,
            'from_role' => $previousRole,
            'to_role' => $data['role'],
        ]);

        ActivityRecorder::record(
            workspaceId: $workspace->id,
            subjectType: 'WorkspaceMember',
            subjectId: $user->id,
            subjectTitle: $user->name,
            event: 'member_role_updated',
            properties: ['old' => $previousRole, 'new' => $data['role']],
            userId: $request->user()->id,
        );

        return response()->json([
            'member' => $this->formatMember($workspace, $user, $data['role'], $memberRecord->pivot->created_at?->toIso8601String()),
        ]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $workspace = $this->currentWorkspace();
        Gate::authorize('manageMembers', $workspace);

        $isMember = $workspace->users()->where('users.id', $user->id)->exists();
        abort_unless($isMember, 404, 'Member not found in this workspace.');

        Gate::authorize('modifyMember', [$workspace, $user]);

        $unassignedCount = DB::transaction(function () use ($workspace, $user): int {
            $openTaskIds = Task::where('workspace_id', $workspace->id)
                ->whereHas('status', fn ($query) => $query->where('type', '!=', 'closed'))
                ->pluck('id');

            $removedAssignments = 0;
            if ($openTaskIds->isNotEmpty()) {
                $removedAssignments = DB::table('task_assignees')
                    ->where('user_id', $user->id)
                    ->whereIn('task_id', $openTaskIds)
                    ->delete();
            }

            $workspace->users()->detach($user->id);

            return $removedAssignments;
        });

        Log::info('Workspace member removed.', [
            'workspace_id' => $workspace->id,
            'actor_id' => $request->user()->id,
            'removed_member_id' => $user->id,
            'unassigned_open_tasks' => $unassignedCount,
        ]);

        ActivityRecorder::record(
            workspaceId: $workspace->id,
            subjectType: 'WorkspaceMember',
            subjectId: $user->id,
            subjectTitle: $user->name,
            event: 'member_removed',
            properties: ['email' => $user->email, 'unassigned_tasks_count' => $unassignedCount],
            userId: $request->user()->id,
        );

        return response()->json([
            'deleted' => true,
            'unassigned_tasks_count' => $unassignedCount,
        ]);
    }

    private function currentWorkspace(): Workspace
    {
        return Workspace::findOrFail((int) session('current_workspace_id'));
    }

    private function formatMember(Workspace $workspace, User $user, string $role, ?string $joinedAt): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $role,
            'is_owner' => $workspace->isOwner($user),
            'joined_at' => $joinedAt,
        ];
    }
}
