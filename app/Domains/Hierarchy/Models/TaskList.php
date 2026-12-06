<?php

namespace App\Domains\Hierarchy\Models;

use App\Domains\Automation\Models\Automation;
use App\Domains\Tasks\Models\Task;
use App\Shared\Traits\BelongsToWorkspace;
use App\Shared\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TaskList extends Model
{
    use BelongsToWorkspace, LogsActivity;

    protected $fillable = ['workspace_id', 'space_id', 'folder_id', 'name', 'order'];

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    public function statuses(): HasMany
    {
        return $this->hasMany(Status::class)->orderBy('order');
    }

    public function customFields(): HasMany
    {
        return $this->hasMany(CustomField::class)->orderBy('order');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class)->orderBy('order');
    }

    public function automations(): HasMany
    {
        return $this->hasMany(Automation::class, 'task_list_id');
    }
}
