<?php

namespace App\Domains\Collaboration\Actions;

use App\Domains\Collaboration\Events\CommentAddedEvent;
use App\Domains\Collaboration\Models\Attachment;
use App\Domains\Collaboration\Models\TaskComment;
use App\Domains\Tasks\Models\Task;
use App\Models\User;
use App\Shared\Support\SafeBroadcast;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class StoreCommentAction
{
    public function execute(Task $task, User $actor, array $data): TaskComment
    {
        $assignedTo = $data['assigned_to'] ?? null;
        if ($assignedTo !== null) {
            $isMember = $task->workspace->users()->where('users.id', $assignedTo)->exists();
            if (! $isMember) {
                throw ValidationException::withMessages([
                    'assigned_to' => ['Assigned user must belong to this workspace.'],
                ]);
            }
        }

        $attachmentId = $data['attachment_id'] ?? null;
        if ($attachmentId !== null) {
            $validAttachment = Attachment::where('id', $attachmentId)
                ->where('task_id', $task->id)
                ->exists();

            if (! $validAttachment) {
                throw ValidationException::withMessages([
                    'attachment_id' => ['Attachment must belong to this task.'],
                ]);
            }
        }

        $comment = TaskComment::create([
            'workspace_id' => $task->workspace_id,
            'task_id' => $task->id,
            'user_id' => $actor->id,
            'assigned_to' => $assignedTo,
            'is_resolved' => false,
            'body' => $data['body'],
            'attachment_id' => $attachmentId,
            'pin_x' => $attachmentId ? ($data['pin_x'] ?? null) : null,
            'pin_y' => $attachmentId ? ($data['pin_y'] ?? null) : null,
            'page_number' => $attachmentId ? ($data['page_number'] ?? null) : null,
        ]);

        Log::info('Comment added.', [
            'comment_id' => $comment->id,
            'task_id' => $task->id,
            'assigned_to' => $comment->assigned_to,
            'is_proofing_pin' => $comment->attachment_id !== null,
        ]);

        SafeBroadcast::dispatch(new CommentAddedEvent($comment));

        return $comment->load(['author:id,name,email', 'assignee:id,name,email', 'resolver:id,name', 'attachment:id,file_name,mime_type']);
    }
}
