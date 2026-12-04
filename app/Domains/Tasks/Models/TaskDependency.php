<?php

namespace App\Domains\Tasks\Models;

use App\Shared\Traits\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskDependency extends Model
{
    use BelongsToWorkspace;

    public const TYPES = ['blocking', 'waiting_on'];

    protected $fillable = ['workspace_id', 'task_id', 'depends_on_task_id', 'type'];

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'task_id');
    }

    public function dependsOnTask(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'depends_on_task_id');
    }
}
