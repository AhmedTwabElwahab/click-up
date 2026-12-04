<?php

namespace App\Domains\TimeTracking\Events;

use App\Domains\TimeTracking\Models\TimeEntry;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TimerStateChangedEvent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public int $taskListId;

    public function __construct(public TimeEntry $timeEntry, public string $action)
    {
        $this->taskListId = (int) $timeEntry->task()->value('task_list_id');
    }

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("workspace.{$this->timeEntry->workspace_id}.list.{$this->taskListId}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'TimerToggled';
    }

    public function broadcastWith(): array
    {
        return [
            'time_entry_id' => $this->timeEntry->id,
            'task_id' => $this->timeEntry->task_id,
            'user_id' => $this->timeEntry->user_id,
            'action' => $this->action,
            'started_at' => $this->timeEntry->started_at?->toIso8601String(),
            'ended_at' => $this->timeEntry->ended_at?->toIso8601String(),
            'duration_seconds' => $this->timeEntry->duration_seconds,
        ];
    }
}
