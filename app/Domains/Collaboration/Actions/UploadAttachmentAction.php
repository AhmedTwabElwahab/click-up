<?php

namespace App\Domains\Collaboration\Actions;

use App\Domains\Collaboration\Models\Attachment;
use App\Domains\Tasks\Models\Task;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;

class UploadAttachmentAction
{
    public function execute(Task $task, User $actor, UploadedFile $file): Attachment
    {
        $directory = "workspaces/{$task->workspace_id}/tasks/{$task->id}";
        $storedPath = $file->store($directory, 'local');

        $attachment = Attachment::create([
            'workspace_id' => $task->workspace_id,
            'task_id' => $task->id,
            'user_id' => $actor->id,
            'file_path' => $storedPath,
            'file_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType() ?: ($file->getClientMimeType() ?: 'application/octet-stream'),
            'file_size' => (int) $file->getSize(),
        ]);

        Log::info('Attachment uploaded.', [
            'attachment_id' => $attachment->id,
            'task_id' => $task->id,
            'mime_type' => $attachment->mime_type,
            'file_size' => $attachment->file_size,
        ]);

        return $attachment->load('uploader:id,name,email', 'pinComments.author:id,name', 'pinComments.assignee:id,name');
    }
}
