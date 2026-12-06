<?php

namespace App\Domains\Tools\Controllers;

use App\Domains\Tools\Actions\BankReconciliationAction;
use App\Domains\Tools\Actions\BankReconciliationParser;
use App\Domains\Tools\Actions\ExportBankCommissionAction;
use App\Domains\Tools\Actions\ExportBankReconciliationAction;
use App\Domains\Tools\Services\ToolsViewContext;
use App\Http\Controllers\Controller;
use App\Shared\Support\ActivityRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BankReconciliationController extends Controller
{
    public function index(Request $request): View
    {
        $context = ToolsViewContext::forRequest($request, 'bank-reconciliation');

        return view('tools.bank-reconciliation', $context);
    }

    public function analyze(
        Request $request,
        BankReconciliationParser $parser,
        BankReconciliationAction $reconciler,
    ): JsonResponse {
        $request->validate([
            'system_file' => ['required', 'file', 'mimes:xlsx,xls', 'max:15360'],
            'bank_file' => ['required', 'file', 'mimes:xlsx,xls', 'max:15360'],
        ]);

        $systemData = $parser->parseSystemLedger($request->file('system_file'));
        if (empty($systemData['is_valid'])) {
            return response()->json([
                'message' => $systemData['error'] ?? 'تعذّر قراءة كشف حساب السيستم (أونكس).',
            ], 422);
        }

        $bankData = $parser->parseBankStatement($request->file('bank_file'));
        if (empty($bankData['is_valid'])) {
            return response()->json([
                'message' => $bankData['error'] ?? 'تعذّر قراءة كشف حساب البنك (مصرف الراجحي).',
            ], 422);
        }

        $result = $reconciler->execute($systemData, $bankData);

        Log::info('Bank reconciliation analysis completed for user.', [
            'user_id' => $request->user()?->id,
            'system_file' => $request->file('system_file')->getClientOriginalName(),
            'bank_file' => $request->file('bank_file')->getClientOriginalName(),
            'net_variance' => $result['proof']['net_variance'],
            'is_reconciled' => $result['proof']['is_reconciled'],
        ]);

        ActivityRecorder::record(
            workspaceId: null,
            subjectType: 'ToolAccountingEntry',
            subjectId: 0,
            subjectTitle: 'تحليل التسوية البنكية (أونكس × مصرف الراجحي)',
            event: 'tool_imported',
            properties: [
                'source' => 'bank_reconciliation',
                'system_rows' => $result['stats']['system_rows_count'],
                'bank_rows' => $result['stats']['bank_rows_count'],
                'matched_groups' => $result['stats']['matched_groups_count'],
                'net_variance' => $result['proof']['net_variance'],
            ],
        );

        return response()->json($result);
    }

    public function exportStatement(
        Request $request,
        ExportBankReconciliationAction $exporter,
    ): StreamedResponse|JsonResponse {
        $data = $request->validate([
            'reconciliation' => ['required', 'array'],
            'reconciliation.proof' => ['required', 'array'],
            'reconciliation.unmatched' => ['required', 'array'],
            'reconciliation.matched' => ['nullable', 'array'],
            'reconciliation.stats' => ['nullable', 'array'],
            'reconciliation.meta' => ['nullable', 'array'],
        ]);

        return $exporter->download($data['reconciliation']);
    }

    public function exportOnyxAdjustments(
        Request $request,
        ExportBankCommissionAction $commissionExporter,
    ): StreamedResponse|JsonResponse {
        $data = $request->validate([
            'items' => ['present', 'array'],
            'items.*.date' => ['required', 'string'],
            'items.*.amount' => ['required', 'numeric', 'gt:0'],
            'items.*.cost_center' => ['nullable', 'string'],
        ]);

        if (empty($data['items'])) {
            return response()->json([
                'message' => 'لا توجد عمولات أو رسوم بنكية غير مسجلة لتصدير قيود تسوية لأونكس.',
            ], 422);
        }

        $filename = 'onyx-reconciliation-adjustments-'.now()->format('Y-m-d').'.xlsx';

        return $commissionExporter->download($data['items'], $filename);
    }
}
