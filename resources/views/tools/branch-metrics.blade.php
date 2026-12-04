@extends('tools.layout')

@section('title', 'Branch Metrics — Tools')
@section('tool_crumb', 'Branch Metrics')

@section('tool_content')
<div
    x-data="{
        branches: @js($branches),
        metrics: @js($metrics),
        totalsMap: @js($totalsMap),
        latestAuthors: @js($latestAuthors ?? []),
        formDate: '{{ $filterDate ?: now()->format('Y-m-d') }}',
        selectedBranchId: {{ $branches[0]->id ?? 'null' }},
        values: {},
        saving: false,
        init() {
            for (const m of this.metrics) this.values[m.key] = '';
        },
        metricTotal(branchId, metricId) {
            return Number(this.totalsMap[`${branchId}:${metricId}`] || 0);
        },
        columnSum(metricId) {
            return this.branches.reduce((acc, b) => acc + this.metricTotal(b.id, metricId), 0);
        },
        async saveMetrics() {
            const payloadMetrics = this.metrics
                .filter(m => this.values[m.key] !== '' && this.values[m.key] !== null)
                .map(m => ({ key: m.key, value: Number(this.values[m.key]) }));
            if (!payloadMetrics.length || !this.selectedBranchId) {
                this.notify('Select a branch and enter at least one metric value.', 'error');
                return;
            }
            this.saving = true;
            try {
                await this.api('/tools/branch-metrics/import', {
                    method: 'POST',
                    body: JSON.stringify({ branch_id: Number(this.selectedBranchId), date: this.formDate, metrics: payloadMetrics }),
                });
                this.notify('Branch metrics saved. Reloading totals…');
                window.location.href = `{{ route('tools.branch-metrics.index') }}?date=${encodeURIComponent(this.formDate)}`;
            } finally {
                this.saving = false;
            }
        }
    }"
    class="space-y-6"
>
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-xl sm:text-2xl font-semibold tracking-tight text-slate-900">Branch Metrics · مؤشرات أداء الفروع</h1>
            <p class="text-13 text-slate-500 mt-1">Record daily branch KPIs (or push via JSON API) and export date-filtered RTL Excel reports.</p>
        </div>

        <a href="{{ route('tools.branch-metrics.export', array_filter(['date' => $filterDate])) }}"
            class="min-h-[40px] sm:min-h-0 inline-flex items-center px-4 py-2 rounded-lg bg-[#4F46E5] hover:bg-indigo-700 text-white text-xs font-semibold shadow-sm transition">
            Download Excel Report (.xlsx)
        </a>
    </div>

    {{-- Quick Daily Entry Form --}}
    <form @submit.prevent="saveMetrics()" class="bg-white border border-[#E2E8F0] rounded-xl p-5 shadow-card space-y-4">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Branch</label>
                <select x-model="selectedBranchId" class="w-full text-base sm:text-xs border border-[#E2E8F0] rounded-lg px-3 py-2 bg-white">
                    <template x-for="b in branches" :key="b.id"><option :value="b.id" x-text="b.name"></option></template>
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Date</label>
                <input type="date" x-model="formDate" required class="w-full text-base sm:text-xs border border-[#E2E8F0] rounded-lg px-3 py-2">
            </div>
            <button type="submit" :disabled="saving"
                class="min-h-[42px] sm:min-h-0 px-4 py-2 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold transition"
                x-text="saving ? 'Saving…' : 'Save Daily Metrics'"></button>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2.5">
            <template x-for="m in metrics" :key="m.id">
                <div>
                    <label class="block text-[11px] font-medium text-slate-600 mb-1 truncate" x-text="m.name"></label>
                    <input type="number" step="0.01" x-model="values[m.key]" placeholder="0.00"
                        class="w-full text-base sm:text-xs border border-[#E2E8F0] rounded-lg px-2.5 py-2 tabular-nums">
                </div>
            </template>
        </div>
    </form>

    {{-- Date Filter + Summary Matrix --}}
    <div class="bg-white border border-[#E2E8F0] rounded-xl shadow-card overflow-hidden">
        <form method="GET" action="{{ route('tools.branch-metrics.index') }}" class="px-4 py-3 border-b border-[#E2E8F0] bg-[#F8FAFC] flex flex-wrap items-center gap-2">
            <span class="text-xs font-semibold text-slate-700">Filter Date:</span>
            <input type="date" name="date" value="{{ $filterDate }}" class="text-base sm:text-xs border border-[#E2E8F0] rounded-lg px-2.5 py-1.5 bg-white">
            <button type="submit" class="px-3 py-1.5 rounded-lg bg-[#4F46E5] text-white text-xs font-semibold">Apply</button>
            @if ($filterDate)
                <a href="{{ route('tools.branch-metrics.index') }}" class="text-xs text-slate-500 hover:text-slate-900">Show All Dates</a>
            @endif
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-slate-500">
                    <tr>
                        <th class="px-4 py-3 font-semibold">Branch</th>
                        <template x-for="m in metrics" :key="'th-' + m.id">
                            <th class="px-4 py-3 font-semibold text-right whitespace-nowrap" x-text="m.name"></th>
                        </template>
                        <th class="px-4 py-3 font-semibold text-right">Follow-up</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E2E8F0]">
                    <template x-for="b in branches" :key="'row-' + b.id">
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3 whitespace-nowrap">
                                <div class="font-semibold text-slate-900" x-text="b.name"></div>
                                <template x-if="latestAuthors[b.id]">
                                    <div class="mt-0.5 inline-flex items-center gap-1 text-[10.5px] text-slate-500">
                                        <span class="w-3.5 h-3.5 rounded-full bg-indigo-100 text-[#4F46E5] text-[8.5px] font-bold inline-flex items-center justify-center" x-text="initials(latestAuthors[b.id])"></span>
                                        <span x-text="latestAuthors[b.id]"></span>
                                    </div>
                                </template>
                            </td>
                            <template x-for="m in metrics" :key="`cell-${b.id}-${m.id}`">
                                <td class="px-4 py-3 text-right tabular-nums text-slate-700" x-text="formatMoney(metricTotal(b.id, m.id))"></td>
                            </template>
                            <td class="px-4 py-3 text-right">
                                <button type="button" @click="openConvertToTask({ title: `مراجعة مؤشرات أداء ${b.name}`, description: `مراجعة مؤشرات المبيعات للفرع ${b.name} (${formDate}).`, priority: 'normal' })"
                                    class="px-2 py-1 rounded bg-indigo-50 text-[#4F46E5] text-[11px] font-semibold">+ Task</button>
                            </td>
                        </tr>
                    </template>
                </tbody>
                <tfoot x-show="branches.length > 0" class="bg-slate-50 border-t border-[#E2E8F0] font-semibold">
                    <tr>
                        <td class="px-4 py-3 text-slate-900">Total · الإجمالي</td>
                        <template x-for="m in metrics" :key="'tot-' + m.id">
                            <td class="px-4 py-3 text-right tabular-nums text-[#4F46E5]" x-text="formatMoney(columnSum(m.id))"></td>
                        </template>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>
@endsection
