<?php

namespace App\Domains\Tools\Models;

use App\Shared\Traits\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ToolDevice extends Model
{
    use BelongsToWorkspace;

    protected $table = 'tool_devices';

    protected $fillable = [
        'workspace_id',
        'branch_id',
        'device_number',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(ToolBranch::class, 'branch_id');
    }
}
