<?php

namespace App\Domains\Hierarchy\Models;

use App\Shared\Traits\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomField extends Model
{
    use BelongsToWorkspace;

    public const TYPES = ['text', 'number', 'dropdown', 'date', 'currency'];

    protected $fillable = ['workspace_id', 'task_list_id', 'name', 'type', 'options', 'order'];

    protected function casts(): array
    {
        return [
            'options' => 'array',
        ];
    }

    public function taskList(): BelongsTo
    {
        return $this->belongsTo(TaskList::class);
    }
}
