<?php

namespace App\Domains\Tools\Controllers;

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
use Illuminate\View\View;

class TransactionImportController extends Controller
{
    public function index(Request $request): View
    {
        $context = ToolsViewContext::forRequest($request, 'transaction-import');
        $filterDate = $request->query('filter_date');

        $transactions = ToolTransaction::with(['branch:id,name', 'device:id,device_number'])
            ->when($filterDate, fn ($q) => $q->whereDate('transaction_date', $filterDate))
            ->latest('transaction_date')
            ->latest('id')
            ->limit(150)
            ->get();

        return view('tools.transaction-import', array_merge($context, [
            'initialTransactions' => $transactions,
            'devicesCount' => ToolDevice::count(),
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
        $devicesByNumber = ToolDevice::all()->keyBy(fn (ToolDevice $d) => trim((string) $d->device_number));

        $created = [];
        $unmatched = [];
        $skipped = 0;

        DB::transaction(function () use ($rows, $devicesByNumber, $spreadsheets, $workspaceId, &$created, &$unmatched, &$skipped): void {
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

                $device = $devicesByNumber->get($deviceNumber);
                if (! $device) {
                    $unmatched[$deviceNumber] = true;
                    $skipped++;

                    continue;
                }

                $created[] = ToolTransaction::create([
                    'workspace_id' => $workspaceId,
                    'branch_id' => $device->branch_id,
                    'device_id' => $device->id,
                    'amount' => (float) $amount,
                    'transaction_date' => $parsedDate->format('Y-m-d'),
                ])->load(['branch:id,name', 'device:id,device_number']);
            }
        });

        $unmatchedList = array_map('strval', array_keys($unmatched));

        Log::info('POS transactions imported.', [
            'workspace_id' => $workspaceId,
            'imported_count' => count($created),
            'skipped_count' => $skipped,
            'unmatched_devices' => count($unmatchedList),
        ]);

        ActivityRecorder::record(
            workspaceId: $workspaceId,
            subjectType: 'ToolTransaction',
            subjectId: $created[0]->id ?? 0,
            subjectTitle: count($created).' POS transactions imported',
            event: 'tool_imported',
            properties: ['imported' => count($created), 'unmatched' => $unmatchedList],
        );

        return response()->json([
            'imported_count' => count($created),
            'skipped_count' => $skipped,
            'unmatched_devices' => $unmatchedList,
            'transactions' => $created,
        ], 201);
    }

    public function destroy(ToolTransaction $transaction): JsonResponse
    {
        $transaction->delete();

        return response()->json(['deleted' => true]);
    }
}
