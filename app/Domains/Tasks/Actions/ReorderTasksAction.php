<?php

namespace App\Domains\Tasks\Actions;

use App\Domains\Hierarchy\Models\TaskList;
use App\Domains\Tasks\Events\TaskMovedEvent;
use App\Domains\Tasks\Models\Task;
use App\Shared\Support\SafeBroadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ReorderTasksAction
{
    /**
     * @param  array<int, int>  $orderedIds
     */
    public function execute(TaskList $list, array $orderedIds, ?int $statusId = null): void
    {
        $firstTask = null;

        DB::transaction(function () use ($list, $orderedIds, $statusId, &$firstTask): void {
            foreach (array_values($orderedIds) as $index => $taskId) {
                $payload = ['order' => $index];
                if ($statusId !== null) {
                    $payload['status_id'] = $statusId;
                }

                Task::where('id', (int) $taskId)
                    ->where('task_list_id', $list->id)
                    ->update($payload);
            }

            $firstTask = Task::where('task_list_id', $list->id)
                ->whereIn('id', $orderedIds)
                ->first();
        });

        Log::info('Tasks reordered.', [
            'task_list_id' => $list->id,
            'count' => count($orderedIds),
            'status_id' => $statusId,
        ]);

        if ($firstTask) {
            SafeBroadcast::dispatch(new TaskMovedEvent($firstTask));
        }
    }
}
