<?php

namespace App\Domains\Collaboration\Actions;

use App\Domains\Collaboration\Events\CommentUpdatedEvent;
use App\Domains\Collaboration\Models\TaskComment;
use App\Models\User;
use App\Shared\Support\SafeBroadcast;
use Illuminate\Support\Facades\Log;

class UpdateCommentAction
{
    public function execute(TaskComment $comment, User $actor, string $body): TaskComment
    {
        abort_unless(
            (int) $comment->user_id === (int) $actor->id,
            403,
            'Only the original author can edit this comment.'
        );

        $comment->update([
            'body' => trim($body),
            'edited_at' => now(),
        ]);

        $comment->refresh();

        Log::info('Comment edited by author.', [
            'comment_id' => $comment->id,
            'task_id' => $comment->task_id,
            'user_id' => $actor->id,
        ]);

        SafeBroadcast::dispatch(new CommentUpdatedEvent($comment));

        return $comment->load([
            'author:id,name,email',
            'assignee:id,name,email',
            'resolver:id,name',
            'attachment:id,file_name,mime_type',
        ]);
    }
}
