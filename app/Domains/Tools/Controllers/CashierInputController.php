<?php

namespace App\Domains\Tools\Controllers;

use App\Domains\Tools\Models\ToolBranch;
use App\Domains\Tools\Models\ToolCashierInput;
use App\Domains\Tools\Services\ToolsViewContext;
use App\Http\Controllers\Controller;
use App\Shared\Support\ActivityRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CashierInputController extends Controller
{
    public function index(Request $request): View
    {
        $context = ToolsViewContext::forRequest($request, 'cashier-inputs');
        $filterDate = $request->query('filter_date');

        $branches = ToolBranch::orderBy('id')->get(['id', 'name', 'cost_center', 'acc_number']);

        $inputs = ToolCashierInput::with('branch:id,name')
            ->when($filterDate, fn ($q) => $q->whereDate('input_date', $filterDate))
            ->latest('input_date')
            ->latest('id')
            ->limit(150)
            ->get();

        return view('tools.cashier-inputs', array_merge($context, [
            'branches' => $branches,
            'initialInputs' => $inputs,
            'filterDate' => $filterDate,
        ]));
    }

    public function store(Request $request): JsonResponse
    {
        $workspaceId = (int) session('current_workspace_id');

        $data = $request->validate([
            'input_date' => ['required', 'date'],
            'rows' => ['required', 'array', 'min:1'],
            'rows.*.branch_id' => [
                'required',
                'integer',
                Rule::exists('tool_branches', 'id')->where('workspace_id', $workspaceId),
            ],
            'rows.*.cashier_number' => ['required', 'string', 'max:50'],
            'rows.*.cash_value' => ['nullable', 'numeric', 'min:0'],
            'rows.*.network_value' => ['nullable', 'numeric', 'min:0'],
            'rows.*.sales_return' => ['nullable', 'numeric', 'min:0'],
            'rows.*.bond_number' => ['nullable', 'string', 'max:64'],
        ]);

        $created = DB::transaction(function () use ($data, $workspaceId): array {
            $records = [];
            foreach ($data['rows'] as $row) {
                $cashierNumber = trim((string) $row['cashier_number']);
                if ($cashierNumber === '') {
                    continue;
                }

                $records[] = ToolCashierInput::create([
                    'workspace_id' => $workspaceId,
                    'branch_id' => (int) $row['branch_id'],
                    'cashier_number' => $cashierNumber,
                    'cash_value' => (float) ($row['cash_value'] ?? 0),
                    'network_value' => (float) ($row['network_value'] ?? 0),
                    'sales_return' => (float) ($row['sales_return'] ?? 0),
                    'bond_number' => isset($row['bond_number']) && trim((string) $row['bond_number']) !== '' ? trim((string) $row['bond_number']) : null,
                    'input_date' => $data['input_date'],
                ])->load('branch:id,name');
            }

            return $records;
        });

        Log::info('Bulk cashier inputs saved.', [
            'workspace_id' => $workspaceId,
            'input_date' => $data['input_date'],
            'created_count' => count($created),
        ]);

        ActivityRecorder::record(
            workspaceId: $workspaceId,
            subjectType: 'ToolCashierInput',
            subjectId: $created[0]->id ?? 0,
            subjectTitle: count($created)." cashier inputs ({$data['input_date']})",
            event: 'created',
            properties: ['date' => $data['input_date'], 'count' => count($created)],
        );

        return response()->json([
            'created_count' => count($created),
            'inputs' => $created,
        ], 201);
    }

    public function update(Request $request, ToolCashierInput $cashierInput): JsonResponse
    {
        $workspaceId = (int) session('current_workspace_id');

        $data = $request->validate([
            'input_date' => ['required', 'date'],
            'branch_id' => [
                'required',
                'integer',
                Rule::exists('tool_branches', 'id')->where('workspace_id', $workspaceId),
            ],
            'cashier_number' => ['required', 'string', 'max:50'],
            'cash_value' => ['required', 'numeric', 'min:0'],
            'network_value' => ['required', 'numeric', 'min:0'],
            'sales_return' => ['required', 'numeric', 'min:0'],
            'bond_number' => ['nullable', 'string', 'max:64'],
        ]);

        $cashierInput->update($data);

        ActivityRecorder::record(
            workspaceId: $workspaceId,
            subjectType: 'ToolCashierInput',
            subjectId: $cashierInput->id,
            subjectTitle: "Cashier {$cashierInput->cashier_number} ({$cashierInput->input_date?->format('Y-m-d')})",
            event: 'updated',
        );

        return response()->json([
            'input' => $cashierInput->fresh('branch:id,name'),
        ]);
    }

    public function destroy(ToolCashierInput $cashierInput): JsonResponse
    {
        $workspaceId = (int) $cashierInput->workspace_id;
        $label = "Cashier {$cashierInput->cashier_number}";
        $id = $cashierInput->id;
        $cashierInput->delete();

        ActivityRecorder::record(
            workspaceId: $workspaceId,
            subjectType: 'ToolCashierInput',
            subjectId: $id,
            subjectTitle: $label,
            event: 'deleted',
        );

        return response()->json(['deleted' => true]);
    }
}
