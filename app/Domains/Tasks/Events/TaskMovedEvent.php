<?php

namespace App\Domains\Tasks\Events;

use App\Domains\Tasks\Models\Task;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TaskMovedEvent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Task $task) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("workspace.{$this->task->workspace_id}.list.{$this->task->task_list_id}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'TaskMoved';
    }

    public function broadcastWith(): array
    {
        return [
            'task_id' => $this->task->id,
            'task_list_id' => $this->task->task_list_id,
            'status_id' => $this->task->status_id,
            'order' => $this->task->order,
        ];
    }
}
