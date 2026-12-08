<?php

namespace App\Domains\Tools\Controllers;

use App\Domains\Tools\Actions\BankReconciliationAction;
use App\Domains\Tools\Actions\ExportBankCommissionAction;
use App\Domains\Tools\Actions\ExportBankReconciliationAction;
use App\Domains\Tools\Actions\UniversalStatementParser;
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

    public function inspect(Request $request, UniversalStatementParser $parser): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:15360'],
            'side' => ['nullable', 'string', 'in:bank,system'],
        ]);

        $side = (string) $request->input('side', 'bank');

        return response()->json($parser->inspectFile($request->file('file'), $side));
    }

    public function analyze(
        Request $request,
        UniversalStatementParser $parser,
        BankReconciliationAction $reconciler,
    ): JsonResponse {
        $request->validate([
            'system_file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:15360'],
            'bank_file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:15360'],
            'system_mapping' => ['nullable'],
            'bank_mapping' => ['nullable'],
            'system_opening_balance' => ['nullable', 'numeric'],
            'system_ending_balance' => ['nullable', 'numeric'],
            'bank_opening_balance' => ['nullable', 'numeric'],
            'bank_ending_balance' => ['nullable', 'numeric'],
        ]);

        $systemMapping = $this->decodeMapping($request->input('system_mapping'));
        $bankMapping = $this->decodeMapping($request->input('bank_mapping'));

        $sysOpening = $this->parseOptionalFloat($request->input('system_opening_balance'));
        $sysEnding = $this->parseOptionalFloat($request->input('system_ending_balance'));
        $bankOpening = $this->parseOptionalFloat($request->input('bank_opening_balance'));
        $bankEnding = $this->parseOptionalFloat($request->input('bank_ending_balance'));

        $systemData = $parser->parseSystemLedger($request->file('system_file'), $systemMapping, $sysOpening, $sysEnding);
        if (empty($systemData['is_valid'])) {
            return response()->json([
                'message' => $systemData['error'] ?? 'تعذّر قراءة كشف حساب السيستم (ERP).',
            ], 422);
        }

        $bankData = $parser->parseBankStatement($request->file('bank_file'), $bankMapping, $bankOpening, $bankEnding);
        if (empty($bankData['is_valid'])) {
            return response()->json([
                'message' => $bankData['error'] ?? 'تعذّر قراءة كشف حساب البنك.',
            ], 422);
        }

        $result = $reconciler->execute($systemData, $bankData);

        Log::info('Universal bank reconciliation analysis completed.', [
            'user_id' => $request->user()?->id,
            'system_file' => $request->file('system_file')->getClientOriginalName(),
            'bank_file' => $request->file('bank_file')->getClientOriginalName(),
            'bank_format' => $result['meta']['bank_format'],
            'bank_date_swaps_fixed' => $result['meta']['bank_date_swaps_fixed'] ?? 0,
            'system_date_swaps_fixed' => $result['meta']['system_date_swaps_fixed'] ?? 0,
            'net_variance' => $result['proof']['net_variance'],
            'is_reconciled' => $result['proof']['is_reconciled'],
        ]);

        ActivityRecorder::record(
            workspaceId: null,
            subjectType: 'ToolAccountingEntry',
            subjectId: 0,
            subjectTitle: 'تحليل التسوية البنكية الموحّدة (ERP × البنك)',
            event: 'tool_imported',
            properties: [
                'source' => 'bank_reconciliation',
                'bank_format' => $result['meta']['bank_format'],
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

    /**
     * @return array<string, mixed>|null
     */
    private function decodeMapping(mixed $raw): ?array
    {
        if (is_array($raw)) {
            return $raw;
        }
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);

            return is_array($decoded) ? $decoded : null;
        }

        return null;
    }

    private function parseOptionalFloat(mixed $raw): ?float
    {
        if ($raw === null || $raw === '' || ! is_numeric($raw)) {
            return null;
        }

        return (float) $raw;
    }
}
