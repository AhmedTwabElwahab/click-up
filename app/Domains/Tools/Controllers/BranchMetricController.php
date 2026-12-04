<?php

namespace App\Domains\Tools\Controllers;

use App\Domains\Tools\Models\ToolBranch;
use App\Domains\Tools\Models\ToolBranchMetric;
use App\Domains\Tools\Models\ToolMetric;
use App\Domains\Tools\Services\SpreadsheetService;
use App\Domains\Tools\Services\ToolsViewContext;
use App\Http\Controllers\Controller;
use App\Shared\Support\ActivityRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BranchMetricController extends Controller
{
    public function index(Request $request): View
    {
        $context = ToolsViewContext::forRequest($request, 'branch-metrics');
        $filterDate = $request->query('date');

        $branches = ToolBranch::orderBy('id')->get(['id', 'name']);
        $metrics = ToolMetric::orderBy('order')->orderBy('id')->get(['id', 'key', 'name', 'category', 'order']);

        $totals = ToolBranchMetric::when($filterDate, fn ($q) => $q->whereDate('metric_date', $filterDate))
            ->select('branch_id', 'metric_id', DB::raw('SUM(value) as total'))
            ->groupBy('branch_id', 'metric_id')
            ->get()
            ->mapWithKeys(fn ($r) => ["{$r->branch_id}:{$r->metric_id}" => round((float) $r->total, 2)])
            ->all();

        return view('tools.branch-metrics', array_merge($context, [
            'branches' => $branches,
            'metrics' => $metrics,
            'totalsMap' => $totals,
            'filterDate' => $filterDate,
        ]));
    }

    public function import(Request $request): JsonResponse
    {
        $workspaceId = (int) session('current_workspace_id');

        $validated = $request->validate([
            'branch_id' => ['required', 'integer', Rule::exists('tool_branches', 'id')->where('workspace_id', $workspaceId)],
            'date' => ['required', 'date'],
            'metrics' => ['required', 'array', 'min:1'],
            'metrics.*.key' => ['required', 'string', Rule::exists('tool_metrics', 'key')->where('workspace_id', $workspaceId)],
            'metrics.*.value' => ['required', 'numeric'],
        ]);

        $metricsByKey = ToolMetric::where('workspace_id', $workspaceId)->get()->keyBy('key');

        DB::transaction(function () use ($validated, $metricsByKey, $workspaceId): void {
            foreach ($validated['metrics'] as $item) {
                $metric = $metricsByKey->get($item['key']);
                if (! $metric) {
                    continue;
                }

                ToolBranchMetric::withoutGlobalScope('workspace')->updateOrCreate(
                    [
                        'workspace_id' => $workspaceId,
                        'branch_id' => (int) $validated['branch_id'],
                        'metric_id' => $metric->id,
                        'metric_date' => $validated['date'],
                    ],
                    [
                        'value' => (float) $item['value'],
                    ],
                );
            }
        });

        ActivityRecorder::record(
            workspaceId: $workspaceId,
            subjectType: 'ToolBranchMetric',
            subjectId: (int) $validated['branch_id'],
            subjectTitle: "Branch KPIs ({$validated['date']})",
            event: 'tool_imported',
            properties: ['date' => $validated['date'], 'count' => count($validated['metrics'])],
        );

        return response()->json([
            'status' => true,
            'message' => 'Metrics saved successfully.',
            'branch_id' => (int) $validated['branch_id'],
            'date' => $validated['date'],
        ]);
    }

    public function export(Request $request, SpreadsheetService $spreadsheets): StreamedResponse
    {
        $workspaceId = (int) session('current_workspace_id');
        $date = $request->query('date') ?: null;
        $filename = $date ? "branch_metrics_{$date}.xlsx" : 'branch_metrics_all.xlsx';

        return $spreadsheets->downloadBranchMetricsReport($workspaceId, $date, $filename);
    }
}
