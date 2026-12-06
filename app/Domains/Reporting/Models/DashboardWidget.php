<?php

namespace App\Domains\Reporting\Models;

use App\Shared\Traits\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DashboardWidget extends Model
{
    use BelongsToWorkspace;

    public const TYPES = [
        'tasks_by_status_pie',
        'overdue_tasks_bar',
        'workload_by_assignee_bar',
        'time_tracked_summary',
        'budget_custom_field_sum',
    ];

    public const GRID_SPANS = [1, 2];

    protected $fillable = [
        'workspace_id',
        'dashboard_id',
        'title',
        'type',
        'config',
        'grid_span',
        'order',
    ];

    protected function casts(): array
    {
        return [
            'config' => 'array',
            'grid_span' => 'integer',
            'order' => 'integer',
        ];
    }

    public function dashboard(): BelongsTo
    {
        return $this->belongsTo(Dashboard::class);
    }
}
