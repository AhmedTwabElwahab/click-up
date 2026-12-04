<?php

namespace App\Domains\Hierarchy\Controllers;

use App\Domains\Hierarchy\Actions\DeleteHierarchyItemAction;
use App\Domains\Hierarchy\Actions\ReorderHierarchyAction;
use App\Domains\Hierarchy\Events\HierarchyUpdatedEvent;
use App\Domains\Hierarchy\Models\Folder;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\Workspace;
use App\Http\Controllers\Controller;
use App\Shared\Support\SafeBroadcast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class FolderController extends Controller
{
    public function store(Request $request, Space $space): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
        ]);

        $folder = Folder::create([
            'space_id' => $space->id,
            'name' => $data['name'],
            'order' => (int) Folder::where('space_id', $space->id)->max('order') + 1,
        ]);

        Log::info('Folder created.', ['folder_id' => $folder->id, 'space_id' => $space->id]);

        return response()->json(['folder' => $folder->load('taskLists')], 201);
    }

    public function update(Request $request, Folder $folder): JsonResponse
    {
        Gate::authorize('manageHierarchy', Workspace::findOrFail($folder->workspace_id));

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
        ]);

        $folder->update($data);

        Log::info('Folder updated.', ['folder_id' => $folder->id, 'workspace_id' => $folder->workspace_id]);
        SafeBroadcast::dispatch(new HierarchyUpdatedEvent((int) $folder->workspace_id, 'folder', (int) $folder->id, 'updated', $folder->name));

        return response()->json(['folder' => $folder]);
    }

    public function destroy(Folder $folder, DeleteHierarchyItemAction $action): JsonResponse
    {
        Gate::authorize('manageHierarchy', Workspace::findOrFail($folder->workspace_id));

        $deletedTasks = $action->deleteFolder($folder);

        return response()->json(['deleted' => true, 'deleted_tasks' => $deletedTasks]);
    }

    public function reorder(Request $request, ReorderHierarchyAction $action): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $action->execute('folder', $data['ids']);

        return response()->json(['reordered' => true]);
    }
}
