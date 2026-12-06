{{-- Shared One-Click Smart Filters Toolbar --}}
<div class="px-4 py-2.5 bg-[#F8FAFC] border-b border-[#E2E8F0] flex flex-col md:flex-row md:items-center md:justify-between gap-2.5">
    <div class="flex flex-wrap items-center gap-1.5">
        <span class="text-[11px] font-semibold text-slate-500 ml-1">فلاتر سريعة للجدول المقابل:</span>

        <button
            type="button"
            @click="toggleQuickFilter('same_amount')"
            :class="quickFilter === 'same_amount'
                ? 'bg-[#4F46E5] text-white border-[#4F46E5] shadow-sm'
                : 'bg-white text-slate-700 border-[#E2E8F0] hover:border-indigo-300 hover:text-[#4F46E5]'"
            class="px-2.5 py-1.5 rounded-lg border text-[11px] font-semibold transition"
        >
            نفس المبلغ (Same Amount)
        </button>

        <button
            type="button"
            @click="toggleQuickFilter('tolerance_1')"
            :class="quickFilter === 'tolerance_1'
                ? 'bg-[#4F46E5] text-white border-[#4F46E5] shadow-sm'
                : 'bg-white text-slate-700 border-[#E2E8F0] hover:border-indigo-300 hover:text-[#4F46E5]'"
            class="px-2.5 py-1.5 rounded-lg border text-[11px] font-semibold transition"
        >
            تقريب ±1 ريال (Tolerance ±1 SAR)
        </button>

        <button
            type="button"
            @click="toggleQuickFilter('same_week')"
            :class="quickFilter === 'same_week'
                ? 'bg-[#4F46E5] text-white border-[#4F46E5] shadow-sm'
                : 'bg-white text-slate-700 border-[#E2E8F0] hover:border-indigo-300 hover:text-[#4F46E5]'"
            class="px-2.5 py-1.5 rounded-lg border text-[11px] font-semibold transition"
        >
            نفس الأسبوع (±7 أيام)
        </button>

        <button
            type="button"
            @click="resetQuickFilters()"
            :disabled="!hasAnyActiveFilter()"
            class="px-2.5 py-1.5 rounded-lg border border-[#E2E8F0] bg-white hover:bg-slate-100 text-slate-600 text-[11px] font-medium disabled:opacity-40 transition"
        >
            إعادة ضبط الفلاتر (Reset)
        </button>
    </div>

    <div class="flex flex-wrap items-center gap-2 text-[11px] text-slate-500 tabular-nums shrink-0">
        <span
            x-show="activeAnchor() && quickFilter"
            x-cloak
            class="px-2 py-0.5 rounded-md bg-indigo-50 text-[#4F46E5] font-semibold"
            x-text="`المرجع: ${formatMoney(activeAnchor()?.row?.amount || 0)} SAR (${activeAnchor()?.row?.date || '—'})`"
        ></span>
        <span
            class="px-2 py-0.5 rounded-md bg-white border border-[#E2E8F0] text-slate-600 font-medium"
            x-text="`عرض ${filteredLeftUnmatched().length + filteredRightUnmatched().length} من ${rawLeftUnmatched().length + rawRightUnmatched().length} حركة غير مطابقة`"
        ></span>
    </div>
</div>
