<?php

namespace App\Domains\Hierarchy\Actions;

use App\Domains\Hierarchy\Models\Folder;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\Status;
use App\Domains\Hierarchy\Models\TaskList;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class CreateTaskListAction
{
    public const DEFAULT_STATUSES = [
        ['name' => 'To Do', 'color' => '#64748B', 'type' => 'open', 'order' => 0],
        ['name' => 'In Progress', 'color' => '#3B82F6', 'type' => 'in_progress', 'order' => 1],
        ['name' => 'Complete', 'color' => '#10B981', 'type' => 'closed', 'order' => 2],
    ];

    public function execute(Space $space, string $name, ?int $folderId = null): TaskList
    {
        if ($folderId !== null) {
            $folderBelongs = Folder::where('id', $folderId)
                ->where('space_id', $space->id)
                ->exists();

            if (! $folderBelongs) {
                throw ValidationException::withMessages([
                    'folder_id' => ['Selected folder does not belong to this space.'],
                ]);
            }
        }

        return DB::transaction(function () use ($space, $name, $folderId): TaskList {
            $nextOrder = (int) TaskList::where('space_id', $space->id)
                ->where('folder_id', $folderId)
                ->max('order') + 1;

            $taskList = TaskList::create([
                'workspace_id' => $space->workspace_id,
                'space_id' => $space->id,
                'folder_id' => $folderId,
                'name' => $name,
                'order' => $nextOrder,
            ]);

            foreach (self::DEFAULT_STATUSES as $status) {
                Status::create([
                    'workspace_id' => $space->workspace_id,
                    'task_list_id' => $taskList->id,
                    'name' => $status['name'],
                    'color' => $status['color'],
                    'type' => $status['type'],
                    'order' => $status['order'],
                ]);
            }

            Log::info('TaskList created with default statuses.', [
                'workspace_id' => $space->workspace_id,
                'space_id' => $space->id,
                'folder_id' => $folderId,
                'task_list_id' => $taskList->id,
            ]);

            return $taskList->load('statuses', 'customFields');
        });
    }
}
