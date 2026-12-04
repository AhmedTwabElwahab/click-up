<?php

namespace App\Domains\Tasks\Events;

use App\Domains\Tasks\Models\Task;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TaskCreatedEvent
{
    use Dispatchable, SerializesModels;

    public function __construct(public Task $task) {}
}
