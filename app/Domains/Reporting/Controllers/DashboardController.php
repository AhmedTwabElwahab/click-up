<?php

namespace App\Domains\Reporting\Controllers;

use App\Domains\Hierarchy\Models\CustomField;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\TaskList;
use App\Domains\Hierarchy\Models\Workspace;
use App\Domains\Reporting\Models\Dashboard;
use App\Domains\Reporting\Models\DashboardWidget;
use App\Domains\Reporting\Services\DashboardAggregationService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, DashboardAggregationService $aggregator): View|JsonResponse
    {
        $workspace = Workspace::findOrFail((int) session('current_workspace_id'));
        $user = $request->user();
        $canEdit = $workspace->isMemberOrHigher($user);

        $dashboards = Dashboard::withCount('widgets')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $requestedId = (int) $request->query('dashboard', 0);
        $activeDashboard = $requestedId > 0
            ? $dashboards->firstWhere('id', $requestedId)
            : $dashboards->first();

        $activeWidgets = [];
        if ($activeDashboard) {
            $activeDashboard->load('widgets');
            $activeWidgets = $activeDashboard->widgets
                ->map(fn (DashboardWidget $w): array => $aggregator->serializeWidgetWithData($w))
                ->values()
                ->all();
        }

        if ($request->expectsJson()) {
            return response()->json([
                'dashboards' => $dashboards->map(fn (Dashboard $d) => $this->serializeDashboard($d))->values()->all(),
                'active_dashboard' => $activeDashboard ? $this->serializeDashboard($activeDashboard) : null,
                'widgets' => $activeWidgets,
            ]);
        }

        $spaces = Space::orderBy('order')->get(['id', 'name', 'color']);
        $lists = TaskList::orderBy('space_id')->orderBy('order')->get(['id', 'space_id', 'name']);
        $numericFields = CustomField::whereIn('type', ['number', 'currency'])
            ->with('taskList:id,name')
            ->orderBy('name')
            ->get(['id', 'task_list_id', 'name', 'type'])
            ->map(fn (CustomField $f): array => [
                'id' => $f->id,
                'name' => $f->name,
                'type' => $f->type,
                'task_list_id' => $f->task_list_id,
                'list_name' => $f->taskList?->name,
            ])
            ->values()
            ->all();

        Log::debug('Custom dashboards page rendered.', [
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'dashboards_count' => $dashboards->count(),
        ]);

        return view('reporting.dashboards.index', [
            'workspace' => $workspace->only(['id', 'name', 'slug']),
            'canEdit' => $canEdit,
            'dashboards' => $dashboards->map(fn (Dashboard $d) => $this->serializeDashboard($d))->values()->all(),
            'activeDashboard' => $activeDashboard ? $this->serializeDashboard($activeDashboard) : null,
            'initialWidgets' => $activeWidgets,
            'spaces' => $spaces,
            'lists' => $lists,
            'numericFields' => $numericFields,
        ]);
    }

    public function show(Dashboard $dashboard, DashboardAggregationService $aggregator): JsonResponse
    {
        $dashboard->load('widgets');

        $widgets = $dashboard->widgets
            ->map(fn (DashboardWidget $w): array => $aggregator->serializeWidgetWithData($w))
            ->values()
            ->all();

        return response()->json([
            'dashboard' => $this->serializeDashboard($dashboard),
            'widgets' => $widgets,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $workspace = Workspace::findOrFail((int) session('current_workspace_id'));
        abort_unless($workspace->isMemberOrHigher($request->user()), 403, 'Guests cannot manage dashboards.');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
        ]);

        $dashboard = Dashboard::create([
            'name' => trim($data['name']),
            'created_by' => $request->user()->id,
        ]);

        Log::info('Dashboard created.', [
            'workspace_id' => $workspace->id,
            'dashboard_id' => $dashboard->id,
            'user_id' => $request->user()->id,
        ]);

        return response()->json([
            'dashboard' => $this->serializeDashboard($dashboard),
            'widgets' => [],
        ], 201);
    }

    public function update(Request $request, Dashboard $dashboard): JsonResponse
    {
        $workspace = Workspace::findOrFail((int) session('current_workspace_id'));
        abort_unless($workspace->isMemberOrHigher($request->user()), 403, 'Guests cannot manage dashboards.');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
        ]);

        $dashboard->update(['name' => trim($data['name'])]);

        Log::info('Dashboard renamed.', [
            'workspace_id' => $workspace->id,
            'dashboard_id' => $dashboard->id,
            'user_id' => $request->user()->id,
        ]);

        return response()->json([
            'dashboard' => $this->serializeDashboard($dashboard),
        ]);
    }

    public function destroy(Request $request, Dashboard $dashboard): JsonResponse
    {
        $workspace = Workspace::findOrFail((int) session('current_workspace_id'));
        abort_unless($workspace->isMemberOrHigher($request->user()), 403, 'Guests cannot manage dashboards.');

        $dashboardId = $dashboard->id;
        $dashboard->delete();

        Log::info('Dashboard deleted.', [
            'workspace_id' => $workspace->id,
            'dashboard_id' => $dashboardId,
            'user_id' => $request->user()->id,
        ]);

        return response()->json(['deleted' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeDashboard(Dashboard $dashboard): array
    {
        return [
            'id' => $dashboard->id,
            'name' => $dashboard->name,
            'widgets_count' => $dashboard->widgets_count ?? $dashboard->widgets()->count(),
            'created_at' => $dashboard->created_at?->toIso8601String(),
        ];
    }
}
