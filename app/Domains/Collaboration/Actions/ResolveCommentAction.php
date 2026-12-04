<?php

namespace App\Domains\Collaboration\Actions;

use App\Domains\Collaboration\Events\CommentResolvedEvent;
use App\Domains\Collaboration\Models\TaskComment;
use App\Models\User;
use App\Shared\Support\SafeBroadcast;
use Illuminate\Support\Facades\Log;

class ResolveCommentAction
{
    public function execute(TaskComment $comment, User $actor, ?bool $resolved = null): TaskComment
    {
        $nextState = $resolved ?? ! $comment->is_resolved;

        $comment->update([
            'is_resolved' => $nextState,
            'resolved_by' => $nextState ? $actor->id : null,
            'resolved_at' => $nextState ? now() : null,
        ]);

        $comment->refresh();

        Log::info('Comment resolution updated.', [
            'comment_id' => $comment->id,
            'task_id' => $comment->task_id,
            'is_resolved' => $comment->is_resolved,
            'actor_id' => $actor->id,
        ]);

        SafeBroadcast::dispatch(new CommentResolvedEvent($comment));

        return $comment->load(['author:id,name,email', 'assignee:id,name,email', 'resolver:id,name']);
    }
}
