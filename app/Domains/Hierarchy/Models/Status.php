<?php

namespace App\Domains\Hierarchy\Models;

use App\Domains\Tasks\Models\Task;
use App\Shared\Traits\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Status extends Model
{
    use BelongsToWorkspace;

    public const TYPES = ['open', 'in_progress', 'closed'];

    protected $fillable = ['workspace_id', 'task_list_id', 'name', 'color', 'type', 'order'];

    public function taskList(): BelongsTo
    {
        return $this->belongsTo(TaskList::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }
}
