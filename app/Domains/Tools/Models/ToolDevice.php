<?php

namespace App\Domains\Tools\Models;

use App\Domains\Tools\Traits\TracksToolAuthor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ToolDevice extends Model
{
    use TracksToolAuthor;

    protected $table = 'tool_devices';

    protected $fillable = [
        'branch_id',
        'device_number',
        'created_by',
        'updated_by',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(ToolBranch::class, 'branch_id');
    }
}
