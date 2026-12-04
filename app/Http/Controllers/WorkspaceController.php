<?php

namespace App\Http\Controllers;

use App\Domains\Hierarchy\Actions\CreateTaskListAction;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class WorkspaceController extends Controller
{
    public function store(Request $request, CreateTaskListAction $createTaskList): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
        ]);

        $user = $request->user();

        $workspace = DB::transaction(function () use ($data, $user, $createTaskList): Workspace {
            $workspace = Workspace::create([
                'name' => $data['name'],
                'slug' => Str::slug($data['name']).'-'.Str::lower(Str::random(5)),
                'owner_id' => $user->id,
            ]);

            $workspace->users()->attach($user->id, ['role' => 'admin']);
            session(['current_workspace_id' => $workspace->id]);

            $space = Space::create([
                'workspace_id' => $workspace->id,
                'name' => 'General',
                'color' => '#7B68EE',
                'icon' => 'layers',
                'order' => 0,
            ]);
            $createTaskList->execute($space, 'Backlog');

            return $workspace;
        });

        Log::info('Workspace created.', ['workspace_id' => $workspace->id, 'owner_id' => $user->id]);

        return response()->json(['workspace' => $workspace], 201);
    }

    public function switch(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'workspace_id' => ['required', 'integer'],
        ]);

        $isMember = $request->user()
            ->workspaces()
            ->where('workspaces.id', $data['workspace_id'])
            ->exists();

        abort_unless($isMember, 403, 'You do not belong to the selected workspace.');

        session(['current_workspace_id' => (int) $data['workspace_id']]);
        Log::info('Workspace switched.', [
            'user_id' => $request->user()->id,
            'workspace_id' => (int) $data['workspace_id'],
        ]);

        if ($request->expectsJson()) {
            return response()->json(['workspace_id' => (int) $data['workspace_id']]);
        }

        return redirect()->route('app.index');
    }
}
