<?php

namespace App\Domains\Tasks\Exceptions;

use App\Domains\Hierarchy\Models\Status;
use App\Domains\Tasks\Models\Task;
use Illuminate\Http\JsonResponse;
use RuntimeException;

class BlockedTaskTransitionException extends RuntimeException
{
    /**
     * @param  array<int, array{id: int, title: string, status_name: string}>  $blockingTasks
     */
    public function __construct(
        public readonly Task $task,
        public readonly Status $targetStatus,
        public readonly array $blockingTasks,
    ) {
        parent::__construct('This task is waiting on incomplete blocking tasks.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code' => 'task_blocked_by_dependencies',
            'task_id' => $this->task->id,
            'target_status_id' => $this->targetStatus->id,
            'target_status_name' => $this->targetStatus->name,
            'target_status_type' => $this->targetStatus->type,
            'blocking_tasks' => $this->blockingTasks,
        ], 409);
    }
}
