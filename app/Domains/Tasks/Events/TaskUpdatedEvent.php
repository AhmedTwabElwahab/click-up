<?php

namespace App\Domains\Tasks\Events;

use App\Domains\Tasks\Models\Task;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TaskUpdatedEvent implements ShouldBroadcastNow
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
        return 'TaskUpdated';
    }

    public function broadcastWith(): array
    {
        return [
            'task_id' => $this->task->id,
            'task_list_id' => $this->task->task_list_id,
            'status_id' => $this->task->status_id,
            'title' => $this->task->title,
            'start_date' => $this->task->start_date?->toIso8601String(),
            'due_date' => $this->task->due_date?->toIso8601String(),
        ];
    }
}
