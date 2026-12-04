<?php

namespace App\Domains\Hierarchy\Controllers;

use App\Domains\Hierarchy\Actions\DeleteHierarchyItemAction;
use App\Domains\Hierarchy\Actions\ReorderHierarchyAction;
use App\Domains\Hierarchy\Events\HierarchyUpdatedEvent;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\Workspace;
use App\Http\Controllers\Controller;
use App\Shared\Support\SafeBroadcast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class SpaceController extends Controller
{
    public function index(): JsonResponse
    {
        $spaces = Space::withHierarchyTree()->get();

        return response()->json(['spaces' => $spaces]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'icon' => ['nullable', 'string', 'max:50'],
        ]);

        $space = Space::create([
            'name' => $data['name'],
            'color' => $data['color'] ?? '#7B68EE',
            'icon' => $data['icon'] ?? 'layers',
            'order' => (int) Space::max('order') + 1,
        ]);

        Log::info('Space created.', ['space_id' => $space->id, 'workspace_id' => $space->workspace_id]);

        return response()->json(['space' => $space->load('folders.taskLists', 'folderlessLists')], 201);
    }

    public function update(Request $request, Space $space): JsonResponse
    {
        Gate::authorize('manageHierarchy', Workspace::findOrFail($space->workspace_id));

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'color' => ['sometimes', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'icon' => ['sometimes', 'string', 'max:50'],
        ]);

        $space->update($data);

        Log::info('Space updated.', ['space_id' => $space->id, 'workspace_id' => $space->workspace_id]);
        SafeBroadcast::dispatch(new HierarchyUpdatedEvent((int) $space->workspace_id, 'space', (int) $space->id, 'updated', $space->name));

        return response()->json(['space' => $space]);
    }

    public function destroy(Space $space, DeleteHierarchyItemAction $action): JsonResponse
    {
        Gate::authorize('manageHierarchy', Workspace::findOrFail($space->workspace_id));

        $deletedTasks = $action->deleteSpace($space);

        return response()->json(['deleted' => true, 'deleted_tasks' => $deletedTasks]);
    }

    public function reorder(Request $request, ReorderHierarchyAction $action): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $action->execute('space', $data['ids']);

        return response()->json(['reordered' => true]);
    }
}
