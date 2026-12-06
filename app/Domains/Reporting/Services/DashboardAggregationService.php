<?php

namespace App\Domains\Reporting\Services;

use App\Domains\Hierarchy\Models\CustomField;
use App\Domains\Reporting\Models\DashboardWidget;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DashboardAggregationService
{
    public const DATE_RANGES = ['all', '7d', '30d', '90d', 'this_month'];

    /**
     * @return array<string, mixed>
     */
    public function serializeWidgetWithData(DashboardWidget $widget): array
    {
        return [
            'id' => $widget->id,
            'dashboard_id' => $widget->dashboard_id,
            'title' => $widget->title,
            'type' => $widget->type,
            'config' => $widget->config ?? [],
            'grid_span' => (int) ($widget->grid_span ?? 1),
            'order' => (int) ($widget->order ?? 0),
            'data' => $this->computeWidgetData($widget),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function computeWidgetData(DashboardWidget $widget): array
    {
        $workspaceId = (int) $widget->workspace_id;
        $config = is_array($widget->config) ? $widget->config : [];

        $result = match ($widget->type) {
            'tasks_by_status_pie' => $this->tasksByStatusPie($workspaceId, $config),
            'overdue_tasks_bar' => $this->overdueTasksBar($workspaceId, $config),
            'workload_by_assignee_bar' => $this->workloadByAssigneeBar($workspaceId, $config),
            'time_tracked_summary' => $this->timeTrackedSummary($workspaceId, $config),
            'budget_custom_field_sum' => $this->budgetCustomFieldSum($workspaceId, $config),
            default => ['chart_type' => 'empty', 'labels' => [], 'values' => []],
        };

        Log::debug('Dashboard widget aggregated.', [
            'workspace_id' => $workspaceId,
            'widget_id' => $widget->id,
            'type' => $widget->type,
        ]);

        return $result;
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private function tasksByStatusPie(int $workspaceId, array $config): array
    {
        $query = DB::table('tasks')
            ->join('statuses', 'tasks.status_id', '=', 'statuses.id')
            ->join('task_lists', 'tasks.task_list_id', '=', 'task_lists.id')
            ->where('tasks.workspace_id', $workspaceId)
            ->where('statuses.workspace_id', $workspaceId)
            ->where('task_lists.workspace_id', $workspaceId);

        $this->applyTaskScope($query, $config, 'tasks.created_at');

        $rows = $query
            ->select([
                'statuses.name as status_name',
                'statuses.type as status_type',
                DB::raw('MIN(statuses.color) as status_color'),
                DB::raw('COUNT(tasks.id) as task_count'),
            ])
            ->groupBy('statuses.name', 'statuses.type')
            ->orderByDesc('task_count')
            ->get();

        $labels = [];
        $values = [];
        $colors = [];
        $total = 0;

        foreach ($rows as $row) {
            $count = (int) $row->task_count;
            $labels[] = (string) $row->status_name;
            $values[] = $count;
            $colors[] = $this->resolveStatusColor((string) $row->status_type, (string) $row->status_color);
            $total += $count;
        }

        return [
            'chart_type' => 'doughnut',
            'labels' => $labels,
            'values' => $values,
            'colors' => $colors,
            'total' => $total,
        ];
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private function overdueTasksBar(int $workspaceId, array $config): array
    {
        $scopedToSingleList = ! empty($config['task_list_id']);

        $query = DB::table('tasks')
            ->join('statuses', 'tasks.status_id', '=', 'statuses.id')
            ->join('task_lists', 'tasks.task_list_id', '=', 'task_lists.id')
            ->where('tasks.workspace_id', $workspaceId)
            ->where('statuses.workspace_id', $workspaceId)
            ->where('task_lists.workspace_id', $workspaceId)
            ->whereNotNull('tasks.due_date')
            ->where('tasks.due_date', '<', now())
            ->where('statuses.type', '!=', 'closed');

        $this->applyTaskScope($query, $config, 'tasks.due_date');

        if ($scopedToSingleList) {
            $rows = $query
                ->select([
                    DB::raw("COALESCE(tasks.priority, 'none') as bucket_label"),
                    DB::raw('COUNT(tasks.id) as task_count'),
                ])
                ->groupBy('tasks.priority')
                ->orderByDesc('task_count')
                ->get();
        } else {
            $rows = $query
                ->select([
                    'task_lists.name as bucket_label',
                    DB::raw('COUNT(tasks.id) as task_count'),
                ])
                ->groupBy('task_lists.id', 'task_lists.name')
                ->orderByDesc('task_count')
                ->limit(10)
                ->get();
        }

        $labels = [];
        $values = [];
        $colors = [];
        $total = 0;

        foreach ($rows as $row) {
            $count = (int) $row->task_count;
            $label = $scopedToSingleList
                ? ucfirst((string) $row->bucket_label)
                : (string) $row->bucket_label;
            $labels[] = $label;
            $values[] = $count;
            $colors[] = $scopedToSingleList
                ? $this->resolvePriorityColor((string) $row->bucket_label)
                : '#EF4444';
            $total += $count;
        }

        return [
            'chart_type' => 'bar',
            'breakdown' => $scopedToSingleList ? 'priority' : 'list',
            'labels' => $labels,
            'values' => $values,
            'colors' => $colors,
            'total' => $total,
        ];
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private function workloadByAssigneeBar(int $workspaceId, array $config): array
    {
        $query = DB::table('tasks')
            ->join('statuses', 'tasks.status_id', '=', 'statuses.id')
            ->join('task_lists', 'tasks.task_list_id', '=', 'task_lists.id')
            ->join('task_assignees', 'tasks.id', '=', 'task_assignees.task_id')
            ->join('users', 'task_assignees.user_id', '=', 'users.id')
            ->where('tasks.workspace_id', $workspaceId)
            ->where('statuses.workspace_id', $workspaceId)
            ->where('task_lists.workspace_id', $workspaceId);

        $this->applyTaskScope($query, $config, 'tasks.created_at');

        $rows = $query
            ->select([
                'users.id as user_id',
                'users.name as user_name',
                DB::raw("SUM(CASE WHEN statuses.type != 'closed' THEN 1 ELSE 0 END) as active_count"),
                DB::raw("SUM(CASE WHEN statuses.type = 'closed' THEN 1 ELSE 0 END) as closed_count"),
            ])
            ->groupBy('users.id', 'users.name')
            ->orderByDesc('active_count')
            ->orderBy('users.name')
            ->limit(12)
            ->get();

        $labels = [];
        $activeValues = [];
        $closedValues = [];
        $totalActive = 0;

        foreach ($rows as $row) {
            $active = (int) $row->active_count;
            $closed = (int) $row->closed_count;
            $labels[] = (string) $row->user_name;
            $activeValues[] = $active;
            $closedValues[] = $closed;
            $totalActive += $active;
        }

        return [
            'chart_type' => 'stacked_bar',
            'labels' => $labels,
            'active_values' => $activeValues,
            'closed_values' => $closedValues,
            'total_active' => $totalActive,
        ];
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private function timeTrackedSummary(int $workspaceId, array $config): array
    {
        $base = DB::table('time_entries')
            ->join('tasks', 'time_entries.task_id', '=', 'tasks.id')
            ->join('task_lists', 'tasks.task_list_id', '=', 'task_lists.id')
            ->where('time_entries.workspace_id', $workspaceId)
            ->where('tasks.workspace_id', $workspaceId)
            ->where('task_lists.workspace_id', $workspaceId);

        $this->applyTaskScope($base, $config, 'time_entries.started_at');

        $totals = (clone $base)
            ->select([
                DB::raw('COALESCE(SUM(time_entries.duration_seconds), 0) as total_seconds'),
                DB::raw('COALESCE(SUM(CASE WHEN time_entries.is_billable = 1 THEN time_entries.duration_seconds ELSE 0 END), 0) as billable_seconds'),
                DB::raw('COALESCE(SUM(CASE WHEN time_entries.is_billable = 0 THEN time_entries.duration_seconds ELSE 0 END), 0) as non_billable_seconds'),
                DB::raw('COUNT(time_entries.id) as entries_count'),
            ])
            ->first();

        $perMember = (clone $base)
            ->join('users', 'time_entries.user_id', '=', 'users.id')
            ->select([
                'users.name as user_name',
                DB::raw('COALESCE(SUM(time_entries.duration_seconds), 0) as member_seconds'),
            ])
            ->groupBy('users.id', 'users.name')
            ->orderByDesc('member_seconds')
            ->limit(8)
            ->get();

        $labels = [];
        $values = [];
        foreach ($perMember as $row) {
            $labels[] = (string) $row->user_name;
            $values[] = round(((int) $row->member_seconds) / 3600, 2);
        }

        return [
            'chart_type' => 'time_kpi',
            'total_seconds' => (int) ($totals->total_seconds ?? 0),
            'billable_seconds' => (int) ($totals->billable_seconds ?? 0),
            'non_billable_seconds' => (int) ($totals->non_billable_seconds ?? 0),
            'entries_count' => (int) ($totals->entries_count ?? 0),
            'labels' => $labels,
            'values' => $values,
        ];
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private function budgetCustomFieldSum(int $workspaceId, array $config): array
    {
        $fieldId = ! empty($config['custom_field_id']) ? (int) $config['custom_field_id'] : null;
        $fieldMeta = $fieldId
            ? CustomField::withoutGlobalScope('workspace')
                ->where('workspace_id', $workspaceId)
                ->find($fieldId)
            : null;

        $query = DB::table('custom_field_values')
            ->join('custom_fields', 'custom_field_values.custom_field_id', '=', 'custom_fields.id')
            ->join('tasks', 'custom_field_values.task_id', '=', 'tasks.id')
            ->join('task_lists', 'tasks.task_list_id', '=', 'task_lists.id')
            ->join('statuses', 'tasks.status_id', '=', 'statuses.id')
            ->where('custom_field_values.workspace_id', $workspaceId)
            ->where('custom_fields.workspace_id', $workspaceId)
            ->where('tasks.workspace_id', $workspaceId)
            ->whereIn('custom_fields.type', ['number', 'currency'])
            ->whereNotNull('custom_field_values.value')
            ->where('custom_field_values.value', '!=', '');

        if ($fieldId !== null) {
            $query->where('custom_fields.id', $fieldId);
        }

        $this->applyTaskScope($query, $config, 'tasks.created_at');

        $rows = $query->get([
            'custom_field_values.value',
            'statuses.name as status_name',
        ]);

        $totalAmount = 0.0;
        $tasksWithValue = 0;
        $byStatus = [];

        foreach ($rows as $row) {
            $cleaned = preg_replace('/[^0-9.\-]/', '', str_replace(',', '', trim((string) $row->value)));
            if ($cleaned === null || $cleaned === '' || ! is_numeric($cleaned)) {
                continue;
            }

            $numeric = (float) $cleaned;
            $totalAmount += $numeric;
            $tasksWithValue++;
            $bucket = (string) $row->status_name;
            $byStatus[$bucket] = ($byStatus[$bucket] ?? 0.0) + $numeric;
        }

        arsort($byStatus);

        return [
            'chart_type' => 'budget_kpi',
            'field_name' => $fieldMeta?->name ?? 'All Numeric / Currency Fields',
            'field_type' => $fieldMeta?->type ?? 'currency',
            'total_amount' => round($totalAmount, 2),
            'tasks_with_value' => $tasksWithValue,
            'average_amount' => $tasksWithValue > 0 ? round($totalAmount / $tasksWithValue, 2) : 0.0,
            'labels' => array_keys($byStatus),
            'values' => array_map(fn (float $v) => round($v, 2), array_values($byStatus)),
        ];
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function applyTaskScope(Builder $query, array $config, string $dateColumn): void
    {
        if (! empty($config['task_list_id'])) {
            $query->where('tasks.task_list_id', (int) $config['task_list_id']);
        } elseif (! empty($config['space_id'])) {
            $query->where('task_lists.space_id', (int) $config['space_id']);
        }

        $since = $this->resolveDateCutoff((string) ($config['date_range'] ?? 'all'));
        if ($since !== null) {
            $query->where($dateColumn, '>=', $since);
        }
    }

    private function resolveDateCutoff(string $range): ?Carbon
    {
        return match ($range) {
            '7d' => now()->subDays(7)->startOfDay(),
            '30d' => now()->subDays(30)->startOfDay(),
            '90d' => now()->subDays(90)->startOfDay(),
            'this_month' => now()->startOfMonth(),
            default => null,
        };
    }

    private function resolveStatusColor(string $type, string $rawColor): string
    {
        if (preg_match('/^#[0-9A-Fa-f]{6}$/', $rawColor) === 1) {
            return $rawColor;
        }

        return match ($type) {
            'in_progress' => '#4F46E5',
            'closed' => '#10B981',
            default => '#94A3B8',
        };
    }

    private function resolvePriorityColor(string $priority): string
    {
        return match (strtolower($priority)) {
            'urgent' => '#DC2626',
            'high' => '#EA580C',
            'normal' => '#4F46E5',
            'low' => '#64748B',
            default => '#94A3B8',
        };
    }
}
