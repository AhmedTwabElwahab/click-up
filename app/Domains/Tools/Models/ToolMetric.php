<?php

namespace App\Domains\Tools\Models;

use App\Shared\Traits\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ToolMetric extends Model
{
    use BelongsToWorkspace;

    protected $table = 'tool_metrics';

    protected $fillable = [
        'workspace_id',
        'key',
        'name',
        'category',
        'order',
    ];

    public function branchMetrics(): HasMany
    {
        return $this->hasMany(ToolBranchMetric::class, 'metric_id');
    }
}
