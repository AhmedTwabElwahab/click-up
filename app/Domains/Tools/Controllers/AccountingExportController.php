<?php

namespace App\Domains\Tools\Controllers;

use App\Domains\Tools\Actions\GenerateAccountingEntriesAction;
use App\Domains\Tools\Models\ToolAccountingEntry;
use App\Domains\Tools\Services\SpreadsheetService;
use App\Domains\Tools\Services\ToolsViewContext;
use App\Http\Controllers\Controller;
use App\Shared\Support\ActivityRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AccountingExportController extends Controller
{
    public function index(Request $request, GenerateAccountingEntriesAction $action): View
    {
        $workspaceId = (int) session('current_workspace_id');
        $context = ToolsViewContext::forRequest($request, 'accounting-exports');
        $filterDate = $request->query('filter_date');

        $discrepancies = $action->computeAuditDiscrepancies($workspaceId, $filterDate);

        $cachedCounts = [
            'network' => ToolAccountingEntry::where('entry_type', ToolAccountingEntry::TYPE_NETWORK)->count(),
            'cash' => ToolAccountingEntry::where('entry_type', ToolAccountingEntry::TYPE_CASH)->count(),
        ];

        return view('tools.accounting-exports', array_merge($context, [
            'discrepancies' => $discrepancies,
            'cachedCounts' => $cachedCounts,
            'filterDate' => $filterDate,
        ]));
    }

    public function exportNetwork(
        Request $request,
        GenerateAccountingEntriesAction $action,
        SpreadsheetService $spreadsheets,
    ): StreamedResponse {
        $workspaceId = (int) session('current_workspace_id');
        $data = $request->validate([
            'date' => ['required', 'date'],
            'regenerate' => ['sometimes', 'boolean'],
        ]);

        $entries = $action->generateNetworkEntries($workspaceId, $data['date'], (bool) ($data['regenerate'] ?? false));

        return $spreadsheets->downloadAccountingEntries($entries, "network_entries_{$data['date']}.xlsx");
    }

    public function exportCash(
        Request $request,
        GenerateAccountingEntriesAction $action,
        SpreadsheetService $spreadsheets,
    ): StreamedResponse {
        $workspaceId = (int) session('current_workspace_id');
        $data = $request->validate([
            'date' => ['required', 'date'],
            'regenerate' => ['sometimes', 'boolean'],
        ]);

        $entries = $action->generateCashEntries($workspaceId, $data['date'], (bool) ($data['regenerate'] ?? false));

        return $spreadsheets->downloadAccountingEntries($entries, "cash_entries_{$data['date']}.xlsx");
    }

    public function exportAudits(Request $request, SpreadsheetService $spreadsheets): StreamedResponse
    {
        $workspaceId = (int) session('current_workspace_id');
        $data = $request->validate([
            'export_type' => ['required', 'in:single,range,all'],
            'date' => ['nullable', 'date'],
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
        ]);

        $type = $data['export_type'];
        $date = $data['date'] ?? null;
        $from = $data['from_date'] ?? null;
        $to = $data['to_date'] ?? null;

        $filename = match ($type) {
            'single' => 'cashier_audit_'.($date ?? now()->format('Y-m-d')).'.xlsx',
            'range' => 'cashier_audit_'.($from ?? 'start').'_to_'.($to ?? 'end').'.xlsx',
            default => 'cashier_audit_all_dates.xlsx',
        };

        ActivityRecorder::record(
            workspaceId: $workspaceId,
            subjectType: 'ToolAccounting',
            subjectId: 0,
            subjectTitle: "Box Audit Export ({$type})",
            event: 'tool_exported',
            properties: ['export_type' => $type, 'date' => $date, 'from' => $from, 'to' => $to],
        );

        return $spreadsheets->downloadBoxAuditReport($workspaceId, $type, $date, $from, $to, $filename);
    }

    public function reset(Request $request): JsonResponse
    {
        $workspaceId = (int) session('current_workspace_id');
        $data = $request->validate([
            'date' => ['nullable', 'date'],
        ]);

        $deleted = ToolAccountingEntry::where('workspace_id', $workspaceId)
            ->when(! empty($data['date']), fn ($q) => $q->whereDate('due_date', $data['date']))
            ->delete();

        ActivityRecorder::record(
            workspaceId: $workspaceId,
            subjectType: 'ToolAccounting',
            subjectId: 0,
            subjectTitle: 'Cleared generated accounting entries',
            event: 'deleted',
            properties: ['deleted_rows' => $deleted, 'date' => $data['date'] ?? 'all'],
        );

        return response()->json([
            'deleted_count' => $deleted,
        ]);
    }
}
