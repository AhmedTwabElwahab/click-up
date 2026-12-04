<?php

namespace App\Domains\Tools\Actions;

use App\Domains\Tools\Models\ToolAccountingEntry;
use App\Domains\Tools\Models\ToolBranch;
use App\Domains\Tools\Models\ToolCashierAudit;
use App\Domains\Tools\Models\ToolCashierInput;
use App\Domains\Tools\Models\ToolTransaction;
use App\Shared\Support\ActivityRecorder;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GenerateAccountingEntriesAction
{
    /**
     * Generate (or fetch cached) network settlement accounting entries for a date.
     *
     * @return Collection<int, ToolAccountingEntry>
     */
    public function generateNetworkEntries(int $workspaceId, string $date, bool $regenerate = false): Collection
    {
        $existing = ToolAccountingEntry::where('workspace_id', $workspaceId)
            ->where('entry_type', ToolAccountingEntry::TYPE_NETWORK)
            ->whereDate('due_date', $date)
            ->orderBy('id')
            ->get();

        if ($existing->isNotEmpty() && ! $regenerate) {
            return $existing;
        }

        return DB::transaction(function () use ($workspaceId, $date): Collection {
            ToolAccountingEntry::where('workspace_id', $workspaceId)
                ->where('entry_type', ToolAccountingEntry::TYPE_NETWORK)
                ->whereDate('due_date', $date)
                ->delete();

            $branches = ToolBranch::where('workspace_id', $workspaceId)
                ->with([
                    'transactions' => fn ($q) => $q->whereDate('transaction_date', $date),
                    'cashierInputs' => fn ($q) => $q->whereDate('input_date', $date),
                ])
                ->orderBy('id')
                ->get();

            $formattedDate = Carbon::parse($date)->format('j/m/Y');
            $created = collect();

            foreach ($branches as $branch) {
                $count = 0;
                $sumDebit = 0.0;
                $sumCredit = 0.0;

                foreach ($branch->transactions as $tx) {
                    $count++;
                    $sumDebit += (float) $tx->amount;
                    $created->push(ToolAccountingEntry::create([
                        'workspace_id' => $workspaceId,
                        'entry_type' => ToolAccountingEntry::TYPE_NETWORK,
                        'account_number' => '1112010002',
                        'analytical_account' => '2',
                        'description' => "اقفال صناديق الكاشيرات مبيعات الشبكة بتاريخ {$formattedDate}",
                        'debit_local' => $tx->amount,
                        'credit_local' => 0,
                        'currency' => 'SAR',
                        'cost_center' => $branch->cost_center,
                        'due_date' => $date,
                    ]));
                }

                foreach ($branch->cashierInputs as $input) {
                    $count++;
                    $sumCredit += (float) $input->network_value;
                    $created->push(ToolAccountingEntry::create([
                        'workspace_id' => $workspaceId,
                        'entry_type' => ToolAccountingEntry::TYPE_NETWORK,
                        'account_number' => $branch->acc_number,
                        'analytical_account' => $input->cashier_number,
                        'description' => "اقفال صناديق الكاشيرات مبيعات الشبكة بتاريخ {$formattedDate}",
                        'debit_local' => 0,
                        'credit_local' => $input->network_value,
                        'currency' => 'SAR',
                        'cost_center' => $branch->cost_center,
                        'due_date' => $date,
                    ]));
                }

                if ($count > 0) {
                    $diff = round($sumDebit - $sumCredit, 2);
                    $created->push(ToolAccountingEntry::create([
                        'workspace_id' => $workspaceId,
                        'entry_type' => ToolAccountingEntry::TYPE_NETWORK,
                        'account_number' => '3221010004',
                        'analytical_account' => '',
                        'description' => "اقفال صناديق الكاشيرات مبيعات الشبكة بتاريخ {$formattedDate}",
                        'debit_local' => $diff < 0 ? abs($diff) : 0,
                        'credit_local' => $diff > 0 ? $diff : 0,
                        'currency' => 'SAR',
                        'cost_center' => $branch->cost_center,
                        'due_date' => $date,
                    ]));
                }
            }

            Log::info('Generated network accounting entries.', [
                'workspace_id' => $workspaceId,
                'date' => $date,
                'entries_count' => $created->count(),
            ]);

            ActivityRecorder::record(
                workspaceId: $workspaceId,
                subjectType: 'ToolAccounting',
                subjectId: 0,
                subjectTitle: "قيد مبيعات الشبكة ({$date})",
                event: 'tool_exported',
                properties: ['entry_type' => 'network', 'date' => $date, 'count' => $created->count()],
            );

            return $created;
        });
    }

    /**
     * Generate (or fetch cached) intermediate cash-box accounting entries for a date.
     *
     * @return Collection<int, ToolAccountingEntry>
     */
    public function generateCashEntries(int $workspaceId, string $date, bool $regenerate = false): Collection
    {
        $existing = ToolAccountingEntry::where('workspace_id', $workspaceId)
            ->where('entry_type', ToolAccountingEntry::TYPE_CASH)
            ->whereDate('due_date', $date)
            ->orderBy('id')
            ->get();

        if ($existing->isNotEmpty() && ! $regenerate) {
            return $existing;
        }

        return DB::transaction(function () use ($workspaceId, $date): Collection {
            ToolAccountingEntry::where('workspace_id', $workspaceId)
                ->where('entry_type', ToolAccountingEntry::TYPE_CASH)
                ->whereDate('due_date', $date)
                ->delete();

            $branches = ToolBranch::where('workspace_id', $workspaceId)
                ->with([
                    'cashierInputs' => fn ($q) => $q->whereDate('input_date', $date),
                ])
                ->orderBy('id')
                ->get();

            $formattedDate = Carbon::parse($date)->format('j/m/Y');
            $created = collect();

            $created->push(ToolAccountingEntry::create([
                'workspace_id' => $workspaceId,
                'entry_type' => ToolAccountingEntry::TYPE_CASH,
                'account_number' => '1111010008',
                'analytical_account' => '',
                'description' => "إضافة مبيعات صناديق الكاشيرات الي الصندوق الوسيط بتاريخ {$formattedDate}",
                'debit_local' => 0,
                'credit_local' => 0,
                'currency' => 'SAR',
                'cost_center' => '101',
                'due_date' => $date,
            ]));

            foreach ($branches as $branch) {
                foreach ($branch->cashierInputs as $input) {
                    $description = "إضافة مبيعات صناديق الكاشيرات الي الصندوق الوسيط بتاريخ {$formattedDate}";
                    if (! empty($input->bond_number) && $input->bond_number !== '0' && (float) $input->bond_number != 0.0) {
                        $bondNumber = (int) floatval($input->bond_number);
                        $description = "ترحيل مبيعات صناديق الكاشيرات إلى الصندوق الوسيط عن يوم {$formattedDate} برقم السند {$bondNumber}";
                    }

                    $created->push(ToolAccountingEntry::create([
                        'workspace_id' => $workspaceId,
                        'entry_type' => ToolAccountingEntry::TYPE_CASH,
                        'account_number' => $branch->acc_number,
                        'analytical_account' => $input->cashier_number,
                        'description' => $description,
                        'debit_local' => 0,
                        'credit_local' => $input->cash_value,
                        'currency' => 'SAR',
                        'cost_center' => $branch->cost_center,
                        'due_date' => $date,
                    ]));
                }
            }

            Log::info('Generated cash accounting entries.', [
                'workspace_id' => $workspaceId,
                'date' => $date,
                'entries_count' => $created->count(),
            ]);

            ActivityRecorder::record(
                workspaceId: $workspaceId,
                subjectType: 'ToolAccounting',
                subjectId: 0,
                subjectTitle: "قيد مبيعات النقد ({$date})",
                event: 'tool_exported',
                properties: ['entry_type' => 'cash', 'date' => $date, 'count' => $created->count()],
            );

            return $created;
        });
    }

    /**
     * Compute live cashier box discrepancies: balance - (cash + network + sales_return).
     *
     * @return array<int, array<string, mixed>>
     */
    public function computeAuditDiscrepancies(int $workspaceId, ?string $date = null): array
    {
        $branches = ToolBranch::where('workspace_id', $workspaceId)->get()->keyBy('id');

        $inputs = ToolCashierInput::where('workspace_id', $workspaceId)
            ->when($date, fn ($q) => $q->whereDate('input_date', $date))
            ->select(
                'branch_id',
                'cashier_number',
                'input_date',
                DB::raw('SUM(cash_value) as cash_total'),
                DB::raw('SUM(network_value) as network_total'),
                DB::raw('SUM(sales_return) as return_total'),
            )
            ->groupBy('branch_id', 'cashier_number', 'input_date')
            ->get()
            ->keyBy(fn ($r) => "{$r->branch_id}|{$r->cashier_number}|".Carbon::parse($r->input_date)->format('Y-m-d'));

        $audits = ToolCashierAudit::where('workspace_id', $workspaceId)
            ->when($date, fn ($q) => $q->whereDate('audit_date', $date))
            ->select(
                'branch_id',
                'cashier_number',
                'audit_date',
                DB::raw('SUM(balance) as balance_total'),
            )
            ->groupBy('branch_id', 'cashier_number', 'audit_date')
            ->get()
            ->keyBy(fn ($r) => "{$r->branch_id}|{$r->cashier_number}|".Carbon::parse($r->audit_date)->format('Y-m-d'));

        $keys = $inputs->keys()->merge($audits->keys())->unique()->sortDesc()->take(50);
        $rows = [];

        foreach ($keys as $key) {
            [$branchId, $cashierNumber, $ymd] = explode('|', $key);
            $in = $inputs[$key] ?? null;
            $au = $audits[$key] ?? null;

            $balance = round((float) ($au->balance_total ?? 0), 2);
            $cash = round((float) ($in->cash_total ?? 0), 2);
            $network = round((float) ($in->network_total ?? 0), 2);
            $returned = round((float) ($in->return_total ?? 0), 2);
            $diff = round($balance - ($cash + $network + $returned), 2);

            $rows[] = [
                'branch_id' => (int) $branchId,
                'branch_name' => $branches[(int) $branchId]->name ?? "فرع #{$branchId}",
                'cashier_number' => $cashierNumber,
                'date' => $ymd,
                'balance' => $balance,
                'cash' => $cash,
                'network' => $network,
                'sales_return' => $returned,
                'diff' => $diff,
            ];
        }

        return $rows;
    }
}
