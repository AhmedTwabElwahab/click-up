@extends('tools.layout')

@section('title', 'Accounting Exports — Tools')
@section('tool_crumb', 'Accounting Exports')

@section('tool_content')
<div
    x-data="{
        discrepancies: @js($discrepancies),
        cached: @js($cachedCounts),
        resetting: false,
        async resetEntries() {
            this.resetting = true;
            try {
                const res = await this.api('/tools/accounting-exports/reset', { method: 'POST', body: JSON.stringify({}) });
                this.cached = { network: 0, cash: 0 };
                this.notify(`Cleared ${res.deleted_count} cached accounting entries for this workspace.`);
            } finally {
                this.resetting = false;
            }
        }
    }"
    class="space-y-6"
>
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-xl sm:text-2xl font-semibold tracking-tight text-slate-900">Accounting Exports · القيود والتقارير المحاسبية</h1>
            <p class="text-13 text-slate-500 mt-1">Generate ERP-ready 22-column RTL Excel entries, multi-sheet box audits with live Excel formulas, and turn discrepancies into tasks.</p>
        </div>

        <button type="button" @click="resetEntries()" :disabled="resetting"
            class="min-h-[40px] sm:min-h-0 px-3.5 py-2 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-semibold transition">
            <span x-text="resetting ? 'Resetting…' : `Reset Cached Entries (${cached.network + cached.cash})`"></span>
        </button>
    </div>

    {{-- 3 ERP Excel Export Cards --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        {{-- 1. Network Settlement Entry (22-col ERP) --}}
        <form method="POST" action="{{ route('tools.accounting-exports.network') }}"
            class="bg-white border border-[#E2E8F0] rounded-xl p-5 shadow-card flex flex-col justify-between space-y-4">
            @csrf
            <div class="space-y-2">
                <span class="inline-flex px-2 py-0.5 rounded bg-indigo-50 text-[#4F46E5] text-[10px] font-semibold uppercase">22-Col ERP · RTL</span>
                <h2 class="text-sm font-semibold text-slate-900">Network Sales Entry · قيد مبيعات الشبكة</h2>
                <p class="text-xs text-slate-500">Debits `1112010002`, credits branch accounts, and posts balancing diff on `3221010004`.</p>
                <div class="pt-2 space-y-2">
                    <input type="date" name="date" value="{{ now()->format('Y-m-d') }}" required
                        class="w-full text-base sm:text-xs border border-[#E2E8F0] rounded-lg px-3 py-2 outline-none focus:border-[#4F46E5]">
                    <label class="inline-flex items-center gap-2 text-xs text-slate-600 cursor-pointer">
                        <input type="checkbox" name="regenerate" value="1" class="rounded border-slate-300 text-[#4F46E5]">
                        <span>Regenerate fresh entries for this date</span>
                    </label>
                </div>
            </div>
            <button type="submit" class="w-full min-h-[42px] sm:min-h-0 px-4 py-2 rounded-lg bg-[#4F46E5] hover:bg-indigo-700 text-white text-xs font-semibold shadow-sm transition">
                Download Network Excel (.xlsx)
            </button>
        </form>

        {{-- 2. Intermediate Cash Box Entry (22-col ERP) --}}
        <form method="POST" action="{{ route('tools.accounting-exports.cash') }}"
            class="bg-white border border-[#E2E8F0] rounded-xl p-5 shadow-card flex flex-col justify-between space-y-4">
            @csrf
            <div class="space-y-2">
                <span class="inline-flex px-2 py-0.5 rounded bg-amber-50 text-amber-700 text-[10px] font-semibold uppercase">22-Col ERP · RTL</span>
                <h2 class="text-sm font-semibold text-slate-900">Cash Box Entry · قيد مبيعات النقد</h2>
                <p class="text-xs text-slate-500">Posts intermediate box `1111010008` (`CC 101`) &amp; cashier cash values with bond descriptions.</p>
                <div class="pt-2 space-y-2">
                    <input type="date" name="date" value="{{ now()->format('Y-m-d') }}" required
                        class="w-full text-base sm:text-xs border border-[#E2E8F0] rounded-lg px-3 py-2 outline-none focus:border-[#4F46E5]">
                    <label class="inline-flex items-center gap-2 text-xs text-slate-600 cursor-pointer">
                        <input type="checkbox" name="regenerate" value="1" class="rounded border-slate-300 text-[#4F46E5]">
                        <span>Regenerate fresh entries for this date</span>
                    </label>
                </div>
            </div>
            <button type="submit" class="w-full min-h-[42px] sm:min-h-0 px-4 py-2 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold shadow-sm transition">
                Download Cash Excel (.xlsx)
            </button>
        </form>

        {{-- 3. Box Audits Reconciliation Report (Multi-Sheet / Range Single-Sheet) --}}
        <form method="POST" action="{{ route('tools.accounting-exports.audits') }}"
            class="bg-white border border-[#E2E8F0] rounded-xl p-5 shadow-card flex flex-col justify-between space-y-4">
            @csrf
            <div class="space-y-2">
                <span class="inline-flex px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px] font-semibold uppercase">Live Diff Formula</span>
                <h2 class="text-sm font-semibold text-slate-900">Box Audits · تقرير جرد الصناديق</h2>
                <p class="text-xs text-slate-500">Exports per-branch sheets or a combined styled range sheet with `=Balance-(Cash+Network+Return)`.</p>
                <div class="pt-2 space-y-2">
                    <input type="date" name="date" value="{{ now()->format('Y-m-d') }}"
                        class="w-full text-base sm:text-xs border border-[#E2E8F0] rounded-lg px-3 py-2 outline-none focus:border-[#4F46E5]">
                    <div class="grid grid-cols-2 gap-2">
                        <input type="date" name="from_date" aria-label="From date" class="w-full text-base sm:text-xs border border-[#E2E8F0] rounded-lg px-2 py-1.5">
                        <input type="date" name="to_date" aria-label="To date" class="w-full text-base sm:text-xs border border-[#E2E8F0] rounded-lg px-2 py-1.5">
                    </div>
                </div>
            </div>
            <div class="grid grid-cols-3 gap-1.5">
                <button type="submit" name="export_type" value="single" class="px-2 py-2 rounded-lg bg-[#4F46E5] text-white text-[11px] font-semibold hover:bg-indigo-700">By Date</button>
                <button type="submit" name="export_type" value="range" class="px-2 py-2 rounded-lg border border-[#4F46E5] text-[#4F46E5] text-[11px] font-semibold hover:bg-indigo-50">Range</button>
                <button type="submit" name="export_type" value="all" class="px-2 py-2 rounded-lg border border-[#E2E8F0] text-slate-700 text-[11px] font-semibold hover:bg-slate-50">All</button>
            </div>
        </form>
    </div>

    {{-- Live Box Discrepancy Preview + Convert to Task --}}
    <div class="bg-white border border-[#E2E8F0] rounded-xl shadow-card overflow-hidden">
        <div class="px-5 py-4 border-b border-[#E2E8F0] flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-semibold text-slate-900">Live Reconciliation &amp; Discrepancies · فروقات الجرد</h2>
                <p class="text-xs text-slate-500">Formula: Balance − (Cash + Network + Return). Convert any shortage/overage directly into a follow-up task.</p>
            </div>
        </div>

        <div class="divide-y divide-[#E2E8F0]">
            <template x-for="(d, idx) in discrepancies" :key="idx">
                <div class="px-5 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 text-xs">
                    <div class="space-y-0.5">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="font-semibold text-slate-900" x-text="d.branch_name"></span>
                            <span class="text-slate-400">·</span>
                            <span class="font-medium text-slate-700" x-text="`Cashier #${d.cashier_number}`"></span>
                            <span class="text-2xs text-slate-400 tabular-nums" x-text="d.date"></span>
                        </div>
                        <div class="text-2xs text-slate-500 tabular-nums"
                            x-text="`Balance: ${formatMoney(d.balance)} | Cash: ${formatMoney(d.cash)} | Net: ${formatMoney(d.network)} | Ret: ${formatMoney(d.sales_return)}`"></div>
                    </div>

                    <div class="flex items-center gap-3 shrink-0">
                        <span class="px-2.5 py-1 rounded-lg font-semibold tabular-nums"
                            :class="Math.abs(d.diff) > 0.009 ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200'"
                            x-text="`Diff: ${d.diff > 0 ? '+' : ''}${formatMoney(d.diff)}`"></span>

                        <button type="button"
                            @click="openConvertToTask({
                                title: `تسوية فارق صندوق كاشير ${d.cashier_number} — ${d.branch_name} (${d.diff > 0 ? '+' : ''}${formatMoney(d.diff)} SAR)`,
                                description: `تاريخ الجرد: ${d.date}\nالرصيد الفعلي: ${formatMoney(d.balance)}\nكاش: ${formatMoney(d.cash)}\nشبكة: ${formatMoney(d.network)}\nمرتجع: ${formatMoney(d.sales_return)}\nالفارق: ${formatMoney(d.diff)} SAR`,
                                priority: Math.abs(d.diff) >= 100 ? 'urgent' : 'high'
                            })"
                            class="px-2.5 py-1.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-[#4F46E5] font-semibold transition">
                            + Convert to Task
                        </button>
                    </div>
                </div>
            </template>

            <div x-show="discrepancies.length === 0" class="p-10 text-center text-13 text-slate-400">
                Enter Cashier Inputs and Balance Audits to inspect live discrepancies here.
            </div>
        </div>
    </div>
</div>
@endsection
