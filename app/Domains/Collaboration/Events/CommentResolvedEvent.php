<?php

namespace App\Domains\Collaboration\Events;

use App\Domains\Collaboration\Models\TaskComment;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CommentResolvedEvent
{
    use Dispatchable, SerializesModels;

    public int $taskListId;

    public function __construct(public TaskComment $comment)
    {
        $this->taskListId = (int) $comment->task()->value('task_list_id');
    }
}
