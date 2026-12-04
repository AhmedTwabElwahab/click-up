<?php

namespace App\Http\Middleware;

use App\Domains\Hierarchy\Models\Workspace;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class EnsureWorkspaceAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Unauthenticated.'], 401)
                : redirect()->route('login');
        }

        $explicitWorkspace = $request->header('X-Workspace-Id') ?? $request->route('workspace');

        if ($explicitWorkspace instanceof Workspace) {
            $explicitWorkspace = $explicitWorkspace->id;
        }

        if ($explicitWorkspace !== null) {
            $workspaceId = (int) $explicitWorkspace;
            $isMember = $user->workspaces()->where('workspaces.id', $workspaceId)->exists();

            if (! $isMember) {
                Log::warning('Unauthorized workspace access attempt.', [
                    'user_id' => $user->id,
                    'workspace_id' => $workspaceId,
                    'path' => $request->path(),
                ]);

                abort(403, 'You do not have access to this workspace.');
            }

            session(['current_workspace_id' => $workspaceId]);

            return $next($request);
        }

        $sessionWorkspaceId = session('current_workspace_id');
        if ($sessionWorkspaceId !== null) {
            $isMember = $user->workspaces()->where('workspaces.id', (int) $sessionWorkspaceId)->exists();
            if ($isMember) {
                return $next($request);
            }

            session()->forget('current_workspace_id');
        }

        $defaultWorkspace = $user->workspaces()->orderBy('workspaces.id')->first();

        if (! $defaultWorkspace) {
            Log::warning('User has no workspace membership.', ['user_id' => $user->id]);
            abort(403, 'No workspace assigned to your account.');
        }

        session(['current_workspace_id' => $defaultWorkspace->id]);

        return $next($request);
    }
}
