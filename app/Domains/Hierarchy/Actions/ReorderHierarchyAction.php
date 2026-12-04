<?php

namespace App\Domains\Hierarchy\Actions;

use App\Domains\Hierarchy\Models\Folder;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\TaskList;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class ReorderHierarchyAction
{
    /**
     * @param  'space'|'folder'|'task_list'  $entityType
     * @param  array<int, int>  $orderedIds
     */
    public function execute(string $entityType, array $orderedIds): void
    {
        $modelClass = match ($entityType) {
            'space' => Space::class,
            'folder' => Folder::class,
            'task_list' => TaskList::class,
            default => throw new InvalidArgumentException("Unsupported hierarchy entity type: {$entityType}"),
        };

        DB::transaction(function () use ($modelClass, $orderedIds): void {
            foreach (array_values($orderedIds) as $index => $id) {
                $modelClass::where('id', (int) $id)->update(['order' => $index]);
            }
        });

        Log::info('Hierarchy reordered.', [
            'entity_type' => $entityType,
            'count' => count($orderedIds),
            'workspace_id' => session('current_workspace_id'),
        ]);
    }
}
