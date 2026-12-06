<?php

namespace App\Domains\Tools\Controllers;

use App\Domains\Tools\Actions\AlRajhiBankStatementParser;
use App\Domains\Tools\Actions\ExportBankCommissionAction;
use App\Domains\Tools\Models\ToolBranch;
use App\Domains\Tools\Models\ToolDevice;
use App\Domains\Tools\Models\ToolTransaction;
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
use Symfony\Component\HttpFoundation\StreamedResponse;

class TransactionImportController extends Controller
{
    public function index(Request $request): View
    {
        $context = ToolsViewContext::forRequest($request, 'transaction-import');
        $filterDate = $request->query('filter_date');

        $transactions = ToolTransaction::with(['branch:id,name,cost_center', 'device:id,device_number', 'creator:id,name'])
            ->when($filterDate, fn ($q) => $q->whereDate('transaction_date', $filterDate))
            ->latest('transaction_date')
            ->latest('id')
            ->limit(150)
            ->get();

        $branches = ToolBranch::orderBy('id')->get(['id', 'name', 'cost_center', 'acc_number']);

        return view('tools.transaction-import', array_merge($context, [
            'initialTransactions' => $transactions,
            'branches' => $branches,
            'devicesCount' => ToolDevice::count(),
            'filterDate' => $filterDate,
        ]));
    }

    public function preview(Request $request, AlRajhiBankStatementParser $parser): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:10240'],
        ]);

        $parsed = $parser->parse($request->file('file'));

        if (! $parsed['is_bank_statement']) {
            return response()->json([
                'message' => 'لم يتم العثور على صف الترويسة (ملاحظات / التفاصيل أو تفاصيل العملية) في كشف حساب مصرف الراجحي.',
            ], 422);
        }

        return response()->json($parsed);
    }

    public function import(
        Request $request,
        SpreadsheetService $spreadsheets,
        AlRajhiBankStatementParser $parser,
    ): JsonResponse {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240'],
        ]);

        $file = $request->file('file');
        $extension = strtolower((string) $file->getClientOriginalExtension());

        // Attempt raw Al Rajhi Bank Statement parsing first for .xls / .xlsx uploads
        if (in_array($extension, ['xlsx', 'xls'], true)) {
            $parsed = $parser->parse($file);

            if ($parsed['is_bank_statement']) {
                return $this->importParsedBankStatement($request, $parsed);
            }
        }

        // Fallback: legacy flat settlement CSV/Excel (device_number, amount, date)
        return $this->importLegacyFlatFile($request, $spreadsheets);
    }

    public function exportCommissions(
        Request $request,
        AlRajhiBankStatementParser $parser,
        ExportBankCommissionAction $exporter,
    ): StreamedResponse|JsonResponse {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:10240'],
        ]);

        $parsed = $parser->parse($request->file('file'));

        if (! $parsed['is_bank_statement']) {
            return response()->json([
                'message' => 'لم يتم العثور على صف الترويسة (ملاحظات / التفاصيل أو تفاصيل العملية) في كشف حساب مصرف الراجحي.',
            ], 422);
        }

        if (empty($parsed['commissions'])) {
            return response()->json([
                'message' => 'لا توجد حركات عمولات أو رسوم بنكية داخل هذا الكشف.',
            ], 422);
        }

        return $exporter->download($parsed['commissions']);
    }

    public function mapDevice(Request $request): JsonResponse
    {
        $data = $request->validate([
            'device_number' => ['required', 'string', 'regex:/^\d{8}$/'],
            'branch_id' => ['required', 'integer', Rule::exists('tool_branches', 'id')],
            'cost_center' => ['nullable', 'string', 'max:50'],
        ]);

        $branch = ToolBranch::findOrFail((int) $data['branch_id']);

        if (array_key_exists('cost_center', $data) && trim((string) $data['cost_center']) !== '') {
            $branch->update(['cost_center' => trim((string) $data['cost_center'])]);
        }

        $device = ToolDevice::updateOrCreate(
            ['device_number' => $data['device_number']],
            ['branch_id' => $branch->id],
        )->load(['branch:id,name,cost_center', 'creator:id,name', 'updater:id,name']);

        Log::info('Mapped 8-digit POS device from bank statement import.', [
            'user_id' => $request->user()?->id,
            'device_id' => $device->id,
            'device_number' => $device->device_number,
            'branch_id' => $branch->id,
            'cost_center' => $branch->cost_center,
        ]);

        return response()->json([
            'device' => $device,
            'branches' => ToolBranch::orderBy('id')->get(['id', 'name', 'cost_center', 'acc_number']),
            'devices_count' => ToolDevice::count(),
        ]);
    }

    public function destroy(ToolTransaction $transaction): JsonResponse
    {
        $transaction->delete();

        return response()->json(['deleted' => true]);
    }

    /**
     * @param  array<string, mixed>  $parsed
     */
    private function importParsedBankStatement(Request $request, array $parsed): JsonResponse
    {
        $created = [];
        $unmatched = [];
        $duplicates = 0;
        $skipped = 0;

        DB::transaction(function () use ($parsed, &$created, &$unmatched, &$duplicates, &$skipped): void {
            foreach ($parsed['deposits'] as $dep) {
                if (! $dep['is_mapped'] || empty($dep['device_id']) || empty($dep['branch_id'])) {
                    $unmatched[$dep['device_number']] = true;
                    $skipped++;

                    continue;
                }

                if (! empty($dep['is_duplicate'])) {
                    $duplicates++;

                    continue;
                }

                $created[] = ToolTransaction::create([
                    'branch_id' => (int) $dep['branch_id'],
                    'device_id' => (int) $dep['device_id'],
                    'amount' => (float) $dep['amount'],
                    'transaction_date' => $dep['date'],
                ])->load(['branch:id,name,cost_center', 'device:id,device_number', 'creator:id,name']);
            }
        });

        $unmatchedList = array_map('strval', array_keys($unmatched));

        Log::info('Al Rajhi bank statement POS deposits imported.', [
            'user_id' => $request->user()?->id,
            'imported_count' => count($created),
            'duplicate_count' => $duplicates,
            'skipped_count' => $skipped,
            'unmatched_devices' => count($unmatchedList),
            'commissions_count' => $parsed['summary']['commissions_count'] ?? 0,
        ]);

        ActivityRecorder::record(
            workspaceId: null,
            subjectType: 'ToolTransaction',
            subjectId: $created[0]->id ?? 0,
            subjectTitle: count($created).' Al Rajhi POS deposits imported',
            event: 'tool_imported',
            properties: [
                'source' => 'alrajhi_bank_statement',
                'imported' => count($created),
                'duplicates' => $duplicates,
                'unmatched' => $unmatchedList,
            ],
        );

        return response()->json([
            'format' => 'alrajhi',
            'imported_count' => count($created),
            'duplicate_count' => $duplicates,
            'skipped_count' => $skipped,
            'unmatched_devices' => $unmatchedList,
            'transactions' => $created,
            'summary' => $parsed['summary'],
        ], 201);
    }

    private function importLegacyFlatFile(Request $request, SpreadsheetService $spreadsheets): JsonResponse
    {
        $rows = $spreadsheets->readRows($request->file('file'));
        $devicesByNumber = ToolDevice::all()->keyBy(fn (ToolDevice $d) => trim((string) $d->device_number));

        $created = [];
        $unmatched = [];
        $skipped = 0;

        DB::transaction(function () use ($rows, $devicesByNumber, $spreadsheets, &$created, &$unmatched, &$skipped): void {
            foreach ($rows as $row) {
                $deviceNumber = trim((string) ($row['device_number'] ?? ''));
                $amount = $row['amount'] ?? null;
                $rawDate = $row['date'] ?? null;

                if ($deviceNumber === '' || ! is_numeric($amount) || empty($rawDate)) {
                    $skipped++;

                    continue;
                }

                $parsedDate = $spreadsheets->parseFlexibleDate($rawDate);
                if (! $parsedDate) {
                    $skipped++;

                    continue;
                }

                $device = $devicesByNumber->get($deviceNumber) ?? $devicesByNumber->get(substr($deviceNumber, 0, 8));
                if (! $device) {
                    $unmatched[$deviceNumber] = true;
                    $skipped++;

                    continue;
                }

                $created[] = ToolTransaction::create([
                    'branch_id' => $device->branch_id,
                    'device_id' => $device->id,
                    'amount' => (float) $amount,
                    'transaction_date' => $parsedDate->format('Y-m-d'),
                ])->load(['branch:id,name,cost_center', 'device:id,device_number', 'creator:id,name']);
            }
        });

        $unmatchedList = array_map('strval', array_keys($unmatched));

        Log::info('Global POS transactions imported.', [
            'user_id' => $request->user()?->id,
            'imported_count' => count($created),
            'skipped_count' => $skipped,
            'unmatched_devices' => count($unmatchedList),
        ]);

        ActivityRecorder::record(
            workspaceId: null,
            subjectType: 'ToolTransaction',
            subjectId: $created[0]->id ?? 0,
            subjectTitle: count($created).' POS transactions imported',
            event: 'tool_imported',
            properties: ['imported' => count($created), 'unmatched' => $unmatchedList],
        );

        return response()->json([
            'format' => 'legacy',
            'imported_count' => count($created),
            'duplicate_count' => 0,
            'skipped_count' => $skipped,
            'unmatched_devices' => $unmatchedList,
            'transactions' => $created,
        ], 201);
    }
}
