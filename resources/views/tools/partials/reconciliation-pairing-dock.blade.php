{{-- Shared Smart Subset-Sum Suggestion Banner & Sticky Manual Pairing + Audit Note Dock --}}
<div class="space-y-2.5 sticky top-16 z-20">
    {{-- 1. Smart Subset-Sum Suggester Floating Banner --}}
    <div
        x-show="smartSuggestion"
        x-cloak
        x-transition
        class="bg-gradient-to-l from-indigo-600 to-emerald-600 text-white rounded-xl px-4 py-3 shadow-modal border border-indigo-400/40 flex flex-col md:flex-row md:items-center md:justify-between gap-3"
    >
        <div class="flex items-start sm:items-center gap-2.5 text-xs">
            <span class="w-2.5 h-2.5 mt-1 sm:mt-0 rounded-full bg-emerald-300 animate-pulse shrink-0"></span>
            <div>
                <span class="font-bold">اقتراح ذكي:</span>
                <span>تم العثور على</span>
                <strong class="px-1.5 py-0.5 rounded bg-white/20 font-mono tabular-nums" x-text="smartSuggestion?.count || 0"></strong>
                <span>حركات مجموعها يطابق المبلغ المحدد</span>
                <strong class="px-1.5 py-0.5 rounded bg-white/20 font-mono tabular-nums" x-text="`(${formatMoney(smartSuggestion?.total || 0)} SAR)`"></strong>
            </div>
        </div>
        <div class="flex items-center gap-2 shrink-0">
            <button
                type="button"
                @click="acceptSuggestedMatch()"
                class="w-full sm:w-auto min-h-[38px] sm:min-h-0 px-4 py-1.5 rounded-lg bg-white text-indigo-700 hover:bg-indigo-50 text-xs font-bold shadow-sm transition"
            >
                ✨ قبول الربط المقترح (Accept Suggested Match)
            </button>
        </div>
    </div>

    {{-- 2. Sticky Manual Pairing & Audit Note Dock --}}
    <div
        x-show="selectedLeftIds.length > 0 || selectedRightIds.length > 0"
        x-cloak
        x-transition
        class="bg-slate-900 text-white rounded-xl px-4 py-3 shadow-modal space-y-2.5"
    >
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-2.5">
            <div class="flex flex-wrap items-center gap-2 text-xs">
                <span class="font-semibold text-indigo-300">الربط اليدوي:</span>
                <span class="px-2.5 py-1 rounded-lg bg-slate-800 tabular-nums">
                    {{ $leftLabel }}: <strong x-text="selectedLeftIds.length"></strong> (<span x-text="formatMoney(selectedLeftTotal())"></span> SAR)
                </span>
                <span class="px-2.5 py-1 rounded-lg bg-slate-800 tabular-nums">
                    {{ $rightLabel }}: <strong x-text="selectedRightIds.length"></strong> (<span x-text="formatMoney(selectedRightTotal())"></span> SAR)
                </span>
                <span
                    class="px-2.5 py-1 rounded-lg font-bold tabular-nums"
                    :class="Math.abs(selectedPairingDiff()) < 0.01 && selectedLeftIds.length > 0 && selectedRightIds.length > 0 ? 'bg-emerald-600 text-white' : 'bg-amber-500/20 text-amber-300'"
                    x-text="`الفرق: ${formatMoney(selectedPairingDiff())} SAR`"
                ></span>
            </div>

            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 flex-1 lg:max-w-xl">
                <input
                    type="text"
                    x-model="manualAuditNote"
                    placeholder="ملاحظة الربط / السبب (اختياري) — مثال: سداد مجمع حسب إيميل المورد"
                    class="flex-1 min-w-0 text-base sm:text-xs rounded-lg bg-slate-800 border border-slate-700 text-white placeholder:text-slate-400 px-3 py-1.5 outline-none focus:border-indigo-400"
                >
                <div class="flex items-center gap-1.5 shrink-0">
                    <button
                        type="button"
                        @click="clearManualSelection()"
                        class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-xs text-slate-300 transition"
                    >
                        إلغاء
                    </button>
                    <button
                        type="button"
                        @click="confirmManualPair()"
                        :disabled="selectedLeftIds.length === 0 || selectedRightIds.length === 0"
                        class="px-4 py-1.5 rounded-lg bg-[#4F46E5] hover:bg-indigo-500 text-white text-xs font-semibold disabled:opacity-40 transition whitespace-nowrap"
                    >
                        ربط المحدد (Match Selected)
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
