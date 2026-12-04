<?php

namespace App\Domains\Tasks\Models;

use App\Domains\Hierarchy\Models\CustomField;
use App\Shared\Traits\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomFieldValue extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['workspace_id', 'task_id', 'custom_field_id', 'value'];

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function customField(): BelongsTo
    {
        return $this->belongsTo(CustomField::class);
    }
}
