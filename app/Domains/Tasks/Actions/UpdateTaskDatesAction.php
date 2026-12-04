<?php

namespace App\Domains\Tasks\Actions;

use App\Domains\Tasks\Events\TaskUpdatedEvent;
use App\Domains\Tasks\Models\Task;
use App\Shared\Support\SafeBroadcast;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class UpdateTaskDatesAction
{
    public function execute(Task $task, ?string $startDate, ?string $dueDate, bool $hasStart, bool $hasDue): Task
    {
        $nextStart = $hasStart ? ($startDate ? Carbon::parse($startDate) : null) : $task->start_date;
        $nextDue = $hasDue ? ($dueDate ? Carbon::parse($dueDate) : null) : $task->due_date;

        if ($nextStart && $nextDue && $nextDue->lt($nextStart)) {
            throw ValidationException::withMessages([
                'due_date' => ['Due date cannot be earlier than start date.'],
            ]);
        }

        $task->update([
            'start_date' => $nextStart,
            'due_date' => $nextDue,
        ]);

        Log::info('Task dates updated.', [
            'task_id' => $task->id,
            'start_date' => $task->start_date?->toIso8601String(),
            'due_date' => $task->due_date?->toIso8601String(),
        ]);

        SafeBroadcast::dispatch(new TaskUpdatedEvent($task));

        return $task->refresh();
    }
}
