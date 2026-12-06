<?php

namespace App\Domains\Tools\Controllers;

use App\Domains\Tools\Actions\ExportVendorReconciliationAction;
use App\Domains\Tools\Actions\VendorLedgerNormalizer;
use App\Domains\Tools\Actions\VendorReconciliationAction;
use App\Domains\Tools\Services\ToolsViewContext;
use App\Http\Controllers\Controller;
use App\Shared\Support\ActivityRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VendorReconciliationController extends Controller
{
    public function index(Request $request): View
    {
        $context = ToolsViewContext::forRequest($request, 'vendor-reconciliation');

        return view('tools.vendor-reconciliation', array_merge($context, [
            'defaultOnyxConfig' => config('tools.vendor_reconciliation', [
                'vendor_account' => '2111010001',
                'purchases_account' => '4111010001',
                'returns_account' => '4112010001',
                'cost_center' => '106',
                'currency' => 'SAR',
            ]),
        ]));
    }

    public function inspect(Request $request, VendorLedgerNormalizer $normalizer): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:15360'],
            'side' => ['nullable', 'string', 'in:system,vendor'],
        ]);

        $side = (string) $request->input('side', 'vendor');
        $inspection = $normalizer->inspectFile($request->file('file'), $side);

        return response()->json($inspection);
    }

    public function analyze(
        Request $request,
        VendorLedgerNormalizer $normalizer,
        VendorReconciliationAction $reconciler,
    ): JsonResponse {
        $request->validate([
            'system_file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:15360'],
            'vendor_file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:15360'],
            'vendor_name' => ['nullable', 'string', 'max:120'],
            'system_mapping' => ['nullable'],
            'vendor_mapping' => ['nullable'],
            'vendor_polarity' => ['nullable', 'string', 'in:auto,standard_asset,inverted_liability'],
        ]);

        $systemMapping = $this->decodeMapping($request->input('system_mapping'));
        $vendorMapping = $this->decodeMapping($request->input('vendor_mapping'));
        $polarityRaw = (string) $request->input('vendor_polarity', 'auto');
        $polarityOverride = $polarityRaw === 'auto' ? null : $polarityRaw;

        $systemData = $normalizer->parseSystemLedger($request->file('system_file'), $systemMapping);
        if (empty($systemData['is_valid'])) {
            return response()->json([
                'message' => $systemData['error'] ?? 'تعذر تحليل كشف حساب المورد من السيستم (أونكس).',
            ], 422);
        }

        $vendorData = $normalizer->parseVendorStatement($request->file('vendor_file'), $vendorMapping, $polarityOverride);
        if (empty($vendorData['is_valid'])) {
            return response()->json([
                'message' => $vendorData['error'] ?? 'تعذر تحليل كشف حساب المورد الخارجي.',
            ], 422);
        }

        $vendorName = trim((string) $request->input('vendor_name', ''));
        $result = $reconciler->execute($systemData, $vendorData, $vendorName !== '' ? $vendorName : null);

        Log::info('Vendor reconciliation analysis completed.', [
            'user_id' => $request->user()?->id,
            'vendor_name' => $result['meta']['vendor_name'],
            'system_file' => $request->file('system_file')->getClientOriginalName(),
            'vendor_file' => $request->file('vendor_file')->getClientOriginalName(),
            'net_variance' => $result['proof']['net_variance'],
            'is_reconciled' => $result['proof']['is_reconciled'],
        ]);

        ActivityRecorder::record(
            workspaceId: null,
            subjectType: 'ToolAccountingEntry',
            subjectId: 0,
            subjectTitle: 'مطابقة كشف حساب المورد — '.$result['meta']['vendor_name'],
            event: 'tool_imported',
            properties: [
                'source' => 'vendor_reconciliation',
                'vendor_name' => $result['meta']['vendor_name'],
                'system_rows' => $result['stats']['system_rows_count'],
                'vendor_rows' => $result['stats']['vendor_rows_count'],
                'matched_groups' => $result['stats']['matched_groups_count'],
                'net_variance' => $result['proof']['net_variance'],
            ],
        );

        return response()->json($result);
    }

    public function exportStatement(
        Request $request,
        ExportVendorReconciliationAction $exporter,
    ): StreamedResponse|JsonResponse {
        $data = $request->validate([
            'reconciliation' => ['required', 'array'],
            'reconciliation.proof' => ['required', 'array'],
            'reconciliation.unmatched' => ['required', 'array'],
            'reconciliation.matched' => ['nullable', 'array'],
            'reconciliation.stats' => ['nullable', 'array'],
            'reconciliation.meta' => ['nullable', 'array'],
        ]);

        return $exporter->downloadStatement($data['reconciliation']);
    }

    public function exportOnyxAdjustments(
        Request $request,
        ExportVendorReconciliationAction $exporter,
    ): StreamedResponse|JsonResponse {
        $data = $request->validate([
            'vendor_name' => ['nullable', 'string', 'max:120'],
            'vendor_account' => ['nullable', 'string', 'max:40'],
            'vendor_analytical' => ['nullable', 'string', 'max:40'],
            'purchases_account' => ['nullable', 'string', 'max:40'],
            'returns_account' => ['nullable', 'string', 'max:40'],
            'cost_center' => ['nullable', 'string', 'max:40'],
            'unrecorded_vendor_invoices' => ['nullable', 'array'],
            'vendor_credit_notes_missing' => ['nullable', 'array'],
            'price_discrepancies' => ['nullable', 'array'],
        ]);

        $totalItems = count($data['unrecorded_vendor_invoices'] ?? [])
            + count($data['vendor_credit_notes_missing'] ?? [])
            + count($data['price_discrepancies'] ?? []);

        if ($totalItems === 0) {
            return response()->json([
                'message' => 'لا توجد فواتير غير مسجلة أو إشعارات دائنة أو فروقات أسعار لتصدير قيود تسوية لأونكس.',
            ], 422);
        }

        return $exporter->downloadOnyxAdjustments($data);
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
}
