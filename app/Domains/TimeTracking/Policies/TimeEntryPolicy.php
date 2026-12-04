<?php

namespace App\Domains\TimeTracking\Policies;

use App\Domains\Hierarchy\Models\Workspace;
use App\Domains\TimeTracking\Models\TimeEntry;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class TimeEntryPolicy
{
    public function modify(User $actor, TimeEntry $timeEntry): Response
    {
        if ((int) $timeEntry->user_id === (int) $actor->id) {
            return Response::allow();
        }

        $workspace = Workspace::find($timeEntry->workspace_id);
        if ($workspace && $workspace->isAdminOrOwner($actor)) {
            return Response::allow();
        }

        return Response::deny('You can only edit or delete your own time entries.');
    }
}
