<?php

namespace App\Domains\Collaboration\Controllers;

use App\Domains\Collaboration\Actions\ResolveCommentAction;
use App\Domains\Collaboration\Actions\StoreCommentAction;
use App\Domains\Collaboration\Actions\UpdateCommentAction;
use App\Domains\Collaboration\Models\TaskComment;
use App\Domains\Tasks\Models\Task;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class CommentController extends Controller
{
    public function index(Task $task): JsonResponse
    {
        $comments = $task->comments()
            ->with(['author:id,name,email', 'assignee:id,name,email', 'resolver:id,name', 'attachment:id,file_name,mime_type'])
            ->get();

        return response()->json(['comments' => $comments]);
    }

    public function store(Request $request, Task $task, StoreCommentAction $action): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'assigned_to' => ['nullable', 'integer'],
            'attachment_id' => ['nullable', 'integer'],
            'pin_x' => ['nullable', 'numeric', 'between:0,100'],
            'pin_y' => ['nullable', 'numeric', 'between:0,100'],
            'page_number' => ['nullable', 'integer', 'min:1'],
        ]);

        $comment = $action->execute($task, $request->user(), $data);

        return response()->json(['comment' => $comment], 201);
    }

    public function update(Request $request, TaskComment $comment, UpdateCommentAction $action): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $updated = $action->execute($comment, $request->user(), $data['body']);

        return response()->json(['comment' => $updated]);
    }

    public function resolve(Request $request, TaskComment $comment, ResolveCommentAction $action): JsonResponse
    {
        $data = $request->validate([
            'is_resolved' => ['sometimes', 'boolean'],
        ]);

        $updated = $action->execute(
            $comment,
            $request->user(),
            array_key_exists('is_resolved', $data) ? (bool) $data['is_resolved'] : null,
        );

        return response()->json(['comment' => $updated]);
    }

    public function destroy(TaskComment $comment): JsonResponse
    {
        $commentId = $comment->id;
        $taskId = $comment->task_id;
        $comment->delete();
        Task::where('id', $taskId)->update(['updated_at' => now()]);
        Log::info('Comment deleted.', ['comment_id' => $commentId]);

        return response()->json(['deleted' => true]);
    }
}
