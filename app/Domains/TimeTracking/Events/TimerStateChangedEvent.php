<?php

namespace App\Domains\TimeTracking\Events;

use App\Domains\TimeTracking\Models\TimeEntry;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TimerStateChangedEvent
{
    use Dispatchable, SerializesModels;

    public int $taskListId;

    public function __construct(public TimeEntry $timeEntry, public string $action)
    {
        $this->taskListId = (int) $timeEntry->task()->value('task_list_id');
    }
}
