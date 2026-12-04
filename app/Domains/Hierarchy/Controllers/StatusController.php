<?php

namespace App\Domains\Hierarchy\Controllers;

use App\Domains\Hierarchy\Models\Status;
use App\Domains\Hierarchy\Models\TaskList;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class StatusController extends Controller
{
    public function store(Request $request, TaskList $list): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'type' => ['required', Rule::in(Status::TYPES)],
        ]);

        $status = Status::create([
            'task_list_id' => $list->id,
            'name' => $data['name'],
            'color' => $data['color'] ?? '#6B7280',
            'type' => $data['type'],
            'order' => (int) $list->statuses()->max('order') + 1,
        ]);

        Log::info('Status created.', ['status_id' => $status->id, 'task_list_id' => $list->id]);

        return response()->json(['status' => $status], 201);
    }

    public function update(Request $request, Status $status): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:60'],
            'color' => ['sometimes', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'type' => ['sometimes', Rule::in(Status::TYPES)],
            'order' => ['sometimes', 'integer', 'min:0'],
        ]);

        $status->update($data);

        return response()->json(['status' => $status]);
    }

    public function destroy(Status $status): JsonResponse
    {
        $fallback = Status::where('task_list_id', $status->task_list_id)
            ->where('id', '!=', $status->id)
            ->orderBy('order')
            ->first();

        if (! $fallback) {
            return response()->json(['message' => 'A list must have at least one status.'], 422);
        }

        DB::transaction(function () use ($status, $fallback): void {
            $status->tasks()->update(['status_id' => $fallback->id]);
            $status->delete();
        });

        Log::info('Status deleted and tasks reassigned.', [
            'deleted_status_id' => $status->id,
            'fallback_status_id' => $fallback->id,
        ]);

        return response()->json(['deleted' => true, 'fallback_status_id' => $fallback->id]);
    }
}
