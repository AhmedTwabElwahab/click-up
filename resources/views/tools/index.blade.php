@extends('tools.layout')

@section('title', 'Workspace Tools — '.$workspace['name'])

@section('tool_content')
<div class="space-y-6" x-data="{ seeding: false, stats: @js($stats), async seedDefaults() { this.seeding = true; try { const r = await this.api('/tools/branch-directory/seed-defaults', { method: 'POST' }); this.stats.branches = r.branches.length; this.stats.devices = r.devices.length; this.stats.cashiers = r.cashiers.length; this.notify(`Seeded defaults (${r.branches.length} branches, ${r.devices.length} devices, ${r.cashiers.length} cashiers).`); } finally { this.seeding = false; } } }">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-xl sm:text-2xl font-semibold tracking-tight text-slate-900">Workspace Tools · مركز الأدوات</h1>
            <p class="text-13 text-slate-500 mt-1">
                Unified retail accounting &amp; branch operations utilities — <span class="font-medium text-emerald-700">shared globally across all authenticated team members</span>.
            </p>
        </div>

        <button
            type="button"
            @click="seedDefaults()"
            :disabled="seeding"
            class="w-full sm:w-auto min-h-[42px] sm:min-h-0 px-4 py-2 rounded-lg bg-[#4F46E5] hover:bg-indigo-700 text-white text-xs font-semibold shadow-sm disabled:opacity-50 transition"
            x-text="seeding ? 'Seeding defaults…' : '⚡ Seed Default Branches & Metrics'"
        ></button>
    </div>

    {{-- Live Summary Counters --}}
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
        <div class="bg-white border border-[#E2E8F0] rounded-xl p-4 shadow-card">
            <div class="text-2xs font-medium text-slate-400 uppercase">Branches / Devices</div>
            <div class="text-xl font-semibold text-slate-900 mt-1 tabular-nums" x-text="`${stats.branches} / ${stats.devices}`"></div>
        </div>
        <div class="bg-white border border-[#E2E8F0] rounded-xl p-4 shadow-card">
            <div class="text-2xs font-medium text-slate-400 uppercase">Cashier Inputs</div>
            <div class="text-xl font-semibold text-slate-900 mt-1 tabular-nums" x-text="stats.cashier_inputs"></div>
        </div>
        <div class="bg-white border border-[#E2E8F0] rounded-xl p-4 shadow-card">
            <div class="text-2xs font-medium text-slate-400 uppercase">POS Txns / Audits</div>
            <div class="text-xl font-semibold text-slate-900 mt-1 tabular-nums" x-text="`${stats.transactions} / ${stats.audits}`"></div>
        </div>
        <div class="bg-white border border-[#E2E8F0] rounded-xl p-4 shadow-card">
            <div class="text-2xs font-medium text-slate-400 uppercase">Accounting Entries</div>
            <div class="text-xl font-semibold text-[#4F46E5] mt-1 tabular-nums" x-text="stats.accounting_entries"></div>
        </div>
    </div>

    {{-- Tool Cards Grid --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        @foreach ($toolsNav as $tool)
            @if ($tool['slug'] !== 'hub')
                <a
                    href="{{ route($tool['route']) }}"
                    class="group bg-white border border-[#E2E8F0] hover:border-[#4F46E5] rounded-xl p-5 shadow-card transition flex flex-col justify-between gap-3"
                >
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-sm font-semibold text-slate-900 group-hover:text-[#4F46E5] transition">{{ $tool['label'] }}</span>
                            <span class="text-xs text-slate-400 group-hover:text-[#4F46E5] transition">→</span>
                        </div>
                        <div class="text-xs font-medium text-indigo-600">{{ $tool['ar_label'] }}</div>
                        <p class="text-xs text-slate-500 leading-relaxed">{{ $tool['desc'] }}</p>
                    </div>
                </a>
            @endif
        @endforeach
    </div>
</div>
@endsection
