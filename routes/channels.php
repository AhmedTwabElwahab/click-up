<?php

use App\Domains\Hierarchy\Models\TaskList;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('workspace.{workspaceId}', function (User $user, int $workspaceId): bool {
    return $user->workspaces()->where('workspaces.id', $workspaceId)->exists();
});

Broadcast::channel('workspace.{workspaceId}.list.{listId}', function (User $user, int $workspaceId, int $listId): bool {
    $isMember = $user->workspaces()->where('workspaces.id', $workspaceId)->exists();

    if (! $isMember) {
        return false;
    }

    return TaskList::withoutGlobalScope('workspace')
        ->where('id', $listId)
        ->where('workspace_id', $workspaceId)
        ->exists();
});
