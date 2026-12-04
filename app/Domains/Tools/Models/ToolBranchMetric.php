<?php

namespace App\Domains\Tools\Models;

use App\Shared\Traits\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ToolBranchMetric extends Model
{
    use BelongsToWorkspace;

    protected $table = 'tool_branch_metrics';

    protected $fillable = [
        'workspace_id',
        'branch_id',
        'metric_id',
        'metric_date',
        'value',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'metric_date' => 'date:Y-m-d',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(ToolBranch::class, 'branch_id');
    }

    public function metric(): BelongsTo
    {
        return $this->belongsTo(ToolMetric::class, 'metric_id');
    }
}
