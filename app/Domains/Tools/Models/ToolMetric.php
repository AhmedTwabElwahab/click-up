<?php

namespace App\Domains\Tools\Models;

use App\Domains\Tools\Traits\TracksToolAuthor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ToolMetric extends Model
{
    use TracksToolAuthor;

    protected $table = 'tool_metrics';

    protected $fillable = [
        'key',
        'name',
        'category',
        'order',
        'created_by',
        'updated_by',
    ];

    public function branchMetrics(): HasMany
    {
        return $this->hasMany(ToolBranchMetric::class, 'metric_id');
    }
}
