<?php

namespace App\Domains\Hierarchy\Policies;

use App\Domains\Hierarchy\Models\Workspace;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class WorkspaceMemberPolicy
{
    public function manageHierarchy(User $actor, Workspace $workspace): Response
    {
        return $workspace->isAdminOrOwner($actor)
            ? Response::allow()
            : Response::deny('Only workspace admins or the workspace owner can modify workspace hierarchy.');
    }

    public function manageMembers(User $actor, Workspace $workspace): Response
    {
        return $workspace->isAdminOrOwner($actor)
            ? Response::allow()
            : Response::deny('Only workspace admins or the workspace owner can manage members.');
    }

    public function modifyMember(User $actor, Workspace $workspace, User $target): Response
    {
        if (! $workspace->isAdminOrOwner($actor)) {
            return Response::deny('Only workspace admins or the workspace owner can modify members.');
        }

        if ($workspace->isOwner($target)) {
            return Response::deny('The workspace owner cannot have their role changed or be removed.');
        }

        return Response::allow();
    }
}
