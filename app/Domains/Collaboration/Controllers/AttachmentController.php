<?php

namespace App\Domains\Collaboration\Controllers;

use App\Domains\Collaboration\Actions\UploadAttachmentAction;
use App\Domains\Collaboration\Models\Attachment;
use App\Domains\Tasks\Models\Task;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    public function index(Task $task): JsonResponse
    {
        $attachments = $task->attachments()
            ->with([
                'uploader:id,name,email',
                'pinComments.author:id,name',
                'pinComments.assignee:id,name',
            ])
            ->get();

        return response()->json(['attachments' => $attachments]);
    }

    public function store(Request $request, Task $task, UploadAttachmentAction $action): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:20480'],
        ]);

        $attachment = $action->execute($task, $request->user(), $request->file('file'));

        return response()->json(['attachment' => $attachment], 201);
    }

    public function file(Attachment $attachment): StreamedResponse
    {
        abort_unless(Storage::disk('local')->exists($attachment->file_path), 404);

        return Storage::disk('local')->response($attachment->file_path, $attachment->file_name, [
            'Content-Type' => $attachment->mime_type,
            'Content-Disposition' => 'inline; filename="'.addslashes($attachment->file_name).'"',
        ]);
    }

    public function destroy(Attachment $attachment): JsonResponse
    {
        $path = $attachment->file_path;
        $attachmentId = $attachment->id;
        $taskId = $attachment->task_id;
        $attachment->delete();
        Task::where('id', $taskId)->update(['updated_at' => now()]);

        if (Storage::disk('local')->exists($path)) {
            Storage::disk('local')->delete($path);
        }

        Log::info('Attachment deleted.', ['attachment_id' => $attachmentId]);

        return response()->json(['deleted' => true]);
    }
}
