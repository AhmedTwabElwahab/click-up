<?php

namespace App\Domains\Tools\Controllers;

use App\Domains\Tools\Models\ToolBranch;
use App\Domains\Tools\Models\ToolCashierAudit;
use App\Domains\Tools\Models\ToolCashierUser;
use App\Domains\Tools\Services\SpreadsheetService;
use App\Domains\Tools\Services\ToolsViewContext;
use App\Http\Controllers\Controller;
use App\Shared\Support\ActivityRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BalanceAuditController extends Controller
{
    public function index(Request $request): View
    {
        $context = ToolsViewContext::forRequest($request, 'balance-audits');
        $filterDate = $request->query('filter_date');

        $branches = ToolBranch::orderBy('id')->get(['id', 'name']);
        $audits = ToolCashierAudit::with('branch:id,name')
            ->when($filterDate, fn ($q) => $q->whereDate('audit_date', $filterDate))
            ->latest('audit_date')
            ->latest('id')
            ->limit(150)
            ->get();

        return view('tools.balance-audits', array_merge($context, [
            'branches' => $branches,
            'initialAudits' => $audits,
            'cashierUsersCount' => ToolCashierUser::count(),
            'filterDate' => $filterDate,
        ]));
    }

    public function import(Request $request, SpreadsheetService $spreadsheets): JsonResponse
    {
        $workspaceId = (int) session('current_workspace_id');

        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:5120'],
        ]);

        $rows = $spreadsheets->readRows($request->file('file'));
        $cashiersByUserId = ToolCashierUser::all()->keyBy(fn (ToolCashierUser $u) => (string) $u->external_user_id);

        $created = [];
        $unmatched = [];
        $skipped = 0;

        DB::transaction(function () use ($rows, $cashiersByUserId, $spreadsheets, $workspaceId, &$created, &$unmatched, &$skipped): void {
            foreach ($rows as $row) {
                $extUserId = trim((string) ($row['user_id'] ?? ''));
                $balance = $row['balance'] ?? null;
                $rawDate = $row['date'] ?? null;

                if ($extUserId === '' || ! is_numeric($balance) || empty($rawDate)) {
                    $skipped++;

                    continue;
                }

                $parsedDate = $spreadsheets->parseFlexibleDate($rawDate);
                if (! $parsedDate) {
                    $skipped++;

                    continue;
                }

                $cashierUser = $cashiersByUserId->get($extUserId);
                if (! $cashierUser) {
                    $unmatched[$extUserId] = true;
                    $skipped++;

                    continue;
                }

                $created[] = ToolCashierAudit::create([
                    'workspace_id' => $workspaceId,
                    'branch_id' => $cashierUser->branch_id,
                    'external_user_id' => (int) $extUserId,
                    'cashier_number' => $cashierUser->cashier_number,
                    'balance' => (float) $balance,
                    'audit_date' => $parsedDate->format('Y-m-d'),
                ])->load('branch:id,name');
            }
        });

        $unmatchedList = array_map('strval', array_keys($unmatched));

        Log::info('Cashier balance audits imported.', [
            'workspace_id' => $workspaceId,
            'imported_count' => count($created),
            'unmatched_users' => count($unmatchedList),
        ]);

        ActivityRecorder::record(
            workspaceId: $workspaceId,
            subjectType: 'ToolCashierAudit',
            subjectId: $created[0]->id ?? 0,
            subjectTitle: count($created).' cashier balance audits imported',
            event: 'tool_imported',
            properties: ['imported' => count($created), 'unmatched_users' => $unmatchedList],
        );

        return response()->json([
            'imported_count' => count($created),
            'skipped_count' => $skipped,
            'unmatched_users' => $unmatchedList,
            'audits' => $created,
        ], 201);
    }

    public function store(Request $request): JsonResponse
    {
        $workspaceId = (int) session('current_workspace_id');

        $data = $request->validate([
            'audit_date' => ['required', 'date'],
            'branch_id' => [
                'required',
                'integer',
                Rule::exists('tool_branches', 'id')->where('workspace_id', $workspaceId),
            ],
            'cashier_number' => ['required', 'string', 'max:50'],
            'external_user_id' => ['nullable', 'integer', 'min:1'],
            'balance' => ['required', 'numeric'],
        ]);

        $audit = ToolCashierAudit::create(array_merge($data, [
            'workspace_id' => $workspaceId,
        ]))->load('branch:id,name');

        return response()->json(['audit' => $audit], 201);
    }

    public function update(Request $request, ToolCashierAudit $cashierAudit): JsonResponse
    {
        $workspaceId = (int) session('current_workspace_id');

        $data = $request->validate([
            'audit_date' => ['required', 'date'],
            'branch_id' => [
                'required',
                'integer',
                Rule::exists('tool_branches', 'id')->where('workspace_id', $workspaceId),
            ],
            'cashier_number' => ['required', 'string', 'max:50'],
            'external_user_id' => ['nullable', 'integer', 'min:1'],
            'balance' => ['required', 'numeric'],
        ]);

        $cashierAudit->update($data);

        return response()->json(['audit' => $cashierAudit->fresh('branch:id,name')]);
    }

    public function destroy(ToolCashierAudit $cashierAudit): JsonResponse
    {
        $cashierAudit->delete();

        return response()->json(['deleted' => true]);
    }
}
