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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DashboardWidgetController extends Controller
{
    public function store(
        Request $request,
        Dashboard $dashboard,
        DashboardAggregationService $aggregator,
    ): JsonResponse {
        $workspace = Workspace::findOrFail((int) session('current_workspace_id'));
        abort_unless($workspace->isMemberOrHigher($request->user()), 403, 'Guests cannot manage dashboard widgets.');

        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(DashboardWidget::TYPES)],
            'grid_span' => ['sometimes', 'integer', Rule::in(DashboardWidget::GRID_SPANS)],
            'config' => ['nullable', 'array'],
            'config.space_id' => ['nullable', 'integer'],
            'config.task_list_id' => ['nullable', 'integer'],
            'config.custom_field_id' => ['nullable', 'integer'],
            'config.date_range' => ['nullable', Rule::in(DashboardAggregationService::DATE_RANGES)],
        ]);

        $cleanConfig = $this->sanitizeAndVerifyConfig($data['config'] ?? []);

        $nextOrder = (int) ($dashboard->widgets()->max('order') ?? -1) + 1;

        $widget = DashboardWidget::create([
            'dashboard_id' => $dashboard->id,
            'title' => trim($data['title']),
            'type' => $data['type'],
            'grid_span' => (int) ($data['grid_span'] ?? 1),
            'config' => $cleanConfig,
            'order' => $nextOrder,
        ]);

        Log::info('Dashboard widget created.', [
            'workspace_id' => $workspace->id,
            'dashboard_id' => $dashboard->id,
            'widget_id' => $widget->id,
            'type' => $widget->type,
        ]);

        return response()->json([
            'widget' => $aggregator->serializeWidgetWithData($widget),
        ], 201);
    }

    public function update(
        Request $request,
        DashboardWidget $widget,
        DashboardAggregationService $aggregator,
    ): JsonResponse {
        $workspace = Workspace::findOrFail((int) session('current_workspace_id'));
        abort_unless($workspace->isMemberOrHigher($request->user()), 403, 'Guests cannot manage dashboard widgets.');

        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:120'],
            'type' => ['sometimes', 'required', Rule::in(DashboardWidget::TYPES)],
            'grid_span' => ['sometimes', 'integer', Rule::in(DashboardWidget::GRID_SPANS)],
            'order' => ['sometimes', 'integer', 'min:0'],
            'config' => ['sometimes', 'nullable', 'array'],
            'config.space_id' => ['nullable', 'integer'],
            'config.task_list_id' => ['nullable', 'integer'],
            'config.custom_field_id' => ['nullable', 'integer'],
            'config.date_range' => ['nullable', Rule::in(DashboardAggregationService::DATE_RANGES)],
        ]);

        $updates = [];
        if (array_key_exists('title', $data)) {
            $updates['title'] = trim($data['title']);
        }
        if (array_key_exists('type', $data)) {
            $updates['type'] = $data['type'];
        }
        if (array_key_exists('grid_span', $data)) {
            $updates['grid_span'] = (int) $data['grid_span'];
        }
        if (array_key_exists('order', $data)) {
            $updates['order'] = (int) $data['order'];
        }
        if (array_key_exists('config', $data)) {
            $updates['config'] = $this->sanitizeAndVerifyConfig($data['config'] ?? []);
        }

        if ($updates !== []) {
            $widget->update($updates);
        }

        Log::info('Dashboard widget updated.', [
            'workspace_id' => $workspace->id,
            'widget_id' => $widget->id,
        ]);

        return response()->json([
            'widget' => $aggregator->serializeWidgetWithData($widget->fresh()),
        ]);
    }

    public function reorder(Request $request, Dashboard $dashboard): JsonResponse
    {
        $workspace = Workspace::findOrFail((int) session('current_workspace_id'));
        abort_unless($workspace->isMemberOrHigher($request->user()), 403, 'Guests cannot reorder dashboard widgets.');

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        DB::transaction(function () use ($dashboard, $data): void {
            foreach (array_values($data['ids']) as $index => $widgetId) {
                DashboardWidget::where('dashboard_id', $dashboard->id)
                    ->where('id', (int) $widgetId)
                    ->update(['order' => $index]);
            }
        });

        Log::info('Dashboard widgets reordered.', [
            'workspace_id' => $workspace->id,
            'dashboard_id' => $dashboard->id,
            'count' => count($data['ids']),
        ]);

        return response()->json(['reordered' => true]);
    }

    public function destroy(Request $request, DashboardWidget $widget): JsonResponse
    {
        $workspace = Workspace::findOrFail((int) session('current_workspace_id'));
        abort_unless($workspace->isMemberOrHigher($request->user()), 403, 'Guests cannot delete dashboard widgets.');

        $widgetId = $widget->id;
        $widget->delete();

        Log::info('Dashboard widget deleted.', [
            'workspace_id' => $workspace->id,
            'widget_id' => $widgetId,
        ]);

        return response()->json(['deleted' => true]);
    }

    /**
     * Validate that every referenced space_id / task_list_id / custom_field_id belongs to the current workspace.
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function sanitizeAndVerifyConfig(array $raw): array
    {
        $clean = [
            'date_range' => in_array($raw['date_range'] ?? 'all', DashboardAggregationService::DATE_RANGES, true)
                ? (string) ($raw['date_range'] ?? 'all')
                : 'all',
        ];

        if (! empty($raw['space_id'])) {
            $spaceId = (int) $raw['space_id'];
            if (! Space::where('id', $spaceId)->exists()) {
                throw ValidationException::withMessages(['config.space_id' => 'Selected space does not belong to this workspace.']);
            }
            $clean['space_id'] = $spaceId;
        }

        if (! empty($raw['task_list_id'])) {
            $listId = (int) $raw['task_list_id'];
            if (! TaskList::where('id', $listId)->exists()) {
                throw ValidationException::withMessages(['config.task_list_id' => 'Selected list does not belong to this workspace.']);
            }
            $clean['task_list_id'] = $listId;
        }

        if (! empty($raw['custom_field_id'])) {
            $fieldId = (int) $raw['custom_field_id'];
            $validField = CustomField::where('id', $fieldId)
                ->whereIn('type', ['number', 'currency'])
                ->exists();
            if (! $validField) {
                throw ValidationException::withMessages(['config.custom_field_id' => 'Selected custom field must be a numeric or currency field in this workspace.']);
            }
            $clean['custom_field_id'] = $fieldId;
        }

        return $clean;
    }
}
