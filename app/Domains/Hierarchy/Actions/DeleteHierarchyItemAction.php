<?php

namespace App\Domains\Hierarchy\Actions;

use App\Domains\Collaboration\Models\Attachment;
use App\Domains\Hierarchy\Events\HierarchyUpdatedEvent;
use App\Domains\Hierarchy\Models\CustomField;
use App\Domains\Hierarchy\Models\Folder;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\Status;
use App\Domains\Hierarchy\Models\TaskList;
use App\Domains\Tasks\Models\Task;
use App\Shared\Support\SafeBroadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class DeleteHierarchyItemAction
{
    public function deleteList(TaskList $list): int
    {
        $workspaceId = (int) $list->workspace_id;
        $listId = (int) $list->id;
        $listName = $list->name;
        $filePaths = [];

        $deletedTasks = DB::transaction(function () use ($list, &$filePaths): int {
            $count = $this->purgeLists([$list->id], $filePaths);
            $list->delete();

            return $count;
        });

        $this->cleanupAttachmentFiles($filePaths);

        Log::info('TaskList cascade-deleted.', [
            'workspace_id' => $workspaceId,
            'task_list_id' => $listId,
            'deleted_tasks' => $deletedTasks,
        ]);

        SafeBroadcast::dispatch(new HierarchyUpdatedEvent($workspaceId, 'list', $listId, 'deleted', $listName));

        return $deletedTasks;
    }

    public function deleteFolder(Folder $folder): int
    {
        $workspaceId = (int) $folder->workspace_id;
        $folderId = (int) $folder->id;
        $folderName = $folder->name;
        $filePaths = [];

        $deletedTasks = DB::transaction(function () use ($folder, &$filePaths): int {
            $listIds = TaskList::where('folder_id', $folder->id)->pluck('id')->all();
            $count = $this->purgeLists($listIds, $filePaths);
            if ($listIds !== []) {
                TaskList::whereIn('id', $listIds)->delete();
            }
            $folder->delete();

            return $count;
        });

        $this->cleanupAttachmentFiles($filePaths);

        Log::info('Folder cascade-deleted.', [
            'workspace_id' => $workspaceId,
            'folder_id' => $folderId,
            'deleted_tasks' => $deletedTasks,
        ]);

        SafeBroadcast::dispatch(new HierarchyUpdatedEvent($workspaceId, 'folder', $folderId, 'deleted', $folderName));

        return $deletedTasks;
    }

    public function deleteSpace(Space $space): int
    {
        $workspaceId = (int) $space->workspace_id;
        $spaceId = (int) $space->id;
        $spaceName = $space->name;
        $filePaths = [];

        $deletedTasks = DB::transaction(function () use ($space, &$filePaths): int {
            $listIds = TaskList::where('space_id', $space->id)->pluck('id')->all();
            $count = $this->purgeLists($listIds, $filePaths);

            if ($listIds !== []) {
                TaskList::whereIn('id', $listIds)->delete();
            }
            Folder::where('space_id', $space->id)->delete();
            $space->delete();

            return $count;
        });

        $this->cleanupAttachmentFiles($filePaths);

        Log::info('Space cascade-deleted.', [
            'workspace_id' => $workspaceId,
            'space_id' => $spaceId,
            'deleted_tasks' => $deletedTasks,
        ]);

        SafeBroadcast::dispatch(new HierarchyUpdatedEvent($workspaceId, 'space', $spaceId, 'deleted', $spaceName));

        return $deletedTasks;
    }

    /**
     * Deletes tasks (subtasks first to respect self-FK), attachments, statuses, and custom fields
     * in strict dependency order so tasks.status_id restrictOnDelete never fails.
     *
     * @param  array<int, int>  $listIds
     * @param  array<int, string>  $filePaths
     */
    private function purgeLists(array $listIds, array &$filePaths): int
    {
        if ($listIds === []) {
            return 0;
        }

        $taskIds = Task::whereIn('task_list_id', $listIds)->pluck('id')->all();

        if ($taskIds !== []) {
            $filePaths = array_merge(
                $filePaths,
                Attachment::whereIn('task_id', $taskIds)->pluck('file_path')->all()
            );

            Task::whereIn('task_list_id', $listIds)->whereNotNull('parent_id')->delete();
            Task::whereIn('task_list_id', $listIds)->whereNull('parent_id')->delete();
        }

        Status::whereIn('task_list_id', $listIds)->delete();
        CustomField::whereIn('task_list_id', $listIds)->delete();

        return count($taskIds);
    }

    /**
     * @param  array<int, string>  $filePaths
     */
    private function cleanupAttachmentFiles(array $filePaths): void
    {
        foreach ($filePaths as $path) {
            if ($path && Storage::disk('local')->exists($path)) {
                Storage::disk('local')->delete($path);
            }
        }
    }
}
