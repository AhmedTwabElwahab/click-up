<?php

namespace App\Domains\Automation\Observers;

use App\Domains\Automation\Services\AutomationEngineService;
use App\Domains\Tasks\Models\Task;

class TaskObserver
{
    public function __construct(
        private readonly AutomationEngineService $engine,
    ) {}

    public function created(Task $task): void
    {
        $this->engine->handle($task, 'task_created');
    }

    public function updated(Task $task): void
    {
        if ($task->wasChanged('status_id')) {
            $this->engine->handle($task, 'status_changed', [
                'from_status_id' => (int) $task->getOriginal('status_id'),
                'to_status_id' => (int) $task->status_id,
            ]);
        }
    }
}
