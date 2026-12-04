<?php

namespace App\Domains\Hierarchy\Models;

use App\Shared\Traits\BelongsToWorkspace;
use App\Shared\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Folder extends Model
{
    use BelongsToWorkspace, LogsActivity;

    protected $fillable = ['workspace_id', 'space_id', 'name', 'order'];

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    public function taskLists(): HasMany
    {
        return $this->hasMany(TaskList::class)->orderBy('order');
    }
}
