<?php

namespace App\Http\Controllers;

use App\Domains\Collaboration\Models\TaskComment;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class AppController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $currentWorkspaceId = (int) session('current_workspace_id');
        $currentWorkspace = Workspace::findOrFail($currentWorkspaceId);
        $workspaces = $user->workspaces()
            ->orderBy('workspaces.name')
            ->get(['workspaces.id', 'workspaces.name', 'workspaces.slug']);

        $activeMembership = $workspaces->firstWhere('id', $currentWorkspaceId);
        $workspaceRole = ucfirst((string) ($activeMembership?->pivot?->role ?? 'member'));

        $spaces = Space::withHierarchyTree()->get();

        $unresolvedCommentsTotal = TaskComment::whereNotNull('assigned_to')
            ->where('is_resolved', false)
            ->count();

        $firstListId = null;
        foreach ($spaces as $space) {
            if ($space->folderlessLists->isNotEmpty()) {
                $firstListId = $space->folderlessLists->first()->id;
                break;
            }
            foreach ($space->folders as $folder) {
                if ($folder->taskLists->isNotEmpty()) {
                    $firstListId = $folder->taskLists->first()->id;
                    break 2;
                }
            }
        }

        Log::debug('Workspace shell rendered.', [
            'user_id' => $user->id,
            'workspace_id' => $currentWorkspaceId,
            'spaces_count' => $spaces->count(),
            'initial_list_id' => $firstListId,
        ]);

        return view('app.workspace', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $workspaceRole,
                'can_manage_members' => $currentWorkspace->isAdminOrOwner($user),
                'can_view_activity' => $currentWorkspace->isOwner($user) || in_array(strtolower($workspaceRole), ['admin', 'member'], true),
            ],
            'currentWorkspace' => $currentWorkspace->only(['id', 'name', 'slug']),
            'workspaces' => $workspaces,
            'initialSpaces' => $spaces,
            'initialListId' => $firstListId,
            'unresolvedCommentsTotal' => $unresolvedCommentsTotal,
        ]);
    }
}
