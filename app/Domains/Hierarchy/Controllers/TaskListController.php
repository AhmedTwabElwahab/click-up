<?php

namespace App\Domains\Hierarchy\Controllers;

use App\Domains\Hierarchy\Actions\CreateTaskListAction;
use App\Domains\Hierarchy\Actions\DeleteHierarchyItemAction;
use App\Domains\Hierarchy\Actions\ReorderHierarchyAction;
use App\Domains\Hierarchy\Events\HierarchyUpdatedEvent;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\TaskList;
use App\Domains\Hierarchy\Models\Workspace;
use App\Http\Controllers\Controller;
use App\Shared\Support\SafeBroadcast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class TaskListController extends Controller
{
    public function store(Request $request, Space $space, CreateTaskListAction $action): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'folder_id' => ['nullable', 'integer'],
        ]);

        $list = $action->execute($space, $data['name'], $data['folder_id'] ?? null);

        return response()->json(['list' => $list], 201);
    }

    public function update(Request $request, TaskList $list): JsonResponse
    {
        Gate::authorize('manageHierarchy', Workspace::findOrFail($list->workspace_id));

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'folder_id' => ['nullable', 'integer'],
        ]);

        if (array_key_exists('folder_id', $data) && $data['folder_id'] !== null) {
            $validFolder = $list->space->folders()->where('id', $data['folder_id'])->exists();
            abort_unless($validFolder, 422, 'Folder does not belong to the list space.');
        }

        $list->update($data);

        Log::info('TaskList updated.', ['task_list_id' => $list->id, 'workspace_id' => $list->workspace_id]);
        SafeBroadcast::dispatch(new HierarchyUpdatedEvent((int) $list->workspace_id, 'list', (int) $list->id, 'updated', $list->name));

        return response()->json(['list' => $list]);
    }

    public function destroy(TaskList $list, DeleteHierarchyItemAction $action): JsonResponse
    {
        Gate::authorize('manageHierarchy', Workspace::findOrFail($list->workspace_id));

        $deletedTasks = $action->deleteList($list);

        return response()->json(['deleted' => true, 'deleted_tasks' => $deletedTasks]);
    }

    public function reorder(Request $request, ReorderHierarchyAction $action): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $action->execute('task_list', $data['ids']);

        return response()->json(['reordered' => true]);
    }
}
