<?php

namespace App\Domains\Hierarchy\Models;

use App\Shared\Traits\BelongsToWorkspace;
use App\Shared\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Space extends Model
{
    use BelongsToWorkspace, LogsActivity;

    protected $fillable = ['workspace_id', 'name', 'color', 'icon', 'order'];

    public function scopeWithHierarchyTree(Builder $query): Builder
    {
        $listTasksCount = fn ($listQuery) => $listQuery->withCount([
            'tasks as tasks_count' => fn ($taskQuery) => $taskQuery->whereNull('parent_id'),
        ]);

        return $query->with([
            'folders.taskLists' => $listTasksCount,
            'folderlessLists' => $listTasksCount,
        ])->orderBy('order');
    }

    public function folders(): HasMany
    {
        return $this->hasMany(Folder::class)->orderBy('order');
    }

    public function taskLists(): HasMany
    {
        return $this->hasMany(TaskList::class)->orderBy('order');
    }

    public function folderlessLists(): HasMany
    {
        return $this->hasMany(TaskList::class)->whereNull('folder_id')->orderBy('order');
    }
}
