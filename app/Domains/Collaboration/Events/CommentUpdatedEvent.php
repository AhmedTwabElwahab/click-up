<?php

namespace App\Domains\Collaboration\Events;

use App\Domains\Collaboration\Models\TaskComment;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CommentUpdatedEvent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public int $taskListId;

    public function __construct(public TaskComment $comment)
    {
        $this->taskListId = (int) $comment->task()->value('task_list_id');
    }

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("workspace.{$this->comment->workspace_id}.list.{$this->taskListId}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'CommentUpdated';
    }

    public function broadcastWith(): array
    {
        return [
            'comment_id' => $this->comment->id,
            'task_id' => $this->comment->task_id,
            'body' => $this->comment->body,
            'edited_at' => $this->comment->edited_at?->toIso8601String(),
        ];
    }
}
