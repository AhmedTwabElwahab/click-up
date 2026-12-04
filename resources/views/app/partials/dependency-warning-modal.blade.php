{{-- DEPENDENCY GUARD WARNING MODAL (409 Conflict / Blocked Status Change) --}}
<div
    data-dependency-warning-modal
    x-show="dependencyWarning"
    x-cloak
    x-transition.opacity.duration.150ms
    class="fixed inset-0 z-[75] flex items-center justify-center bg-ink-primary/45 backdrop-blur-sm p-3 sm:p-4"
>
    <div
        @click.outside="if (!confirmingDependencyOverride) cancelDependencyWarning()"
        class="bg-white border border-line-strong rounded-2xl shadow-modal w-[95vw] sm:w-full max-w-md overflow-hidden"
    >
        <div class="p-5 sm:p-6 space-y-4">
            <div class="flex items-start gap-3">
                <span class="w-9 h-9 rounded-xl bg-amber-50 border border-amber-200 text-amber-600 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" />
                    </svg>
                </span>
                <div class="min-w-0 flex-1">
                    <h3 class="text-base font-semibold text-ink-primary">تنبيه الاعتماديات · Blocked Task</h3>
                    <p class="text-xs text-ink-muted mt-0.5 truncate" x-text="dependencyWarning?.taskTitle || ''"></p>
                </div>
            </div>

            <div class="rounded-xl bg-amber-50/70 border border-amber-200/80 p-3.5 space-y-2.5" dir="rtl">
                <p class="text-13 font-medium text-amber-950">هذه المهمة تنتظر اكتمال المهام التالية أولاً:</p>

                <ul class="space-y-1.5 max-h-48 overflow-y-auto">
                    <template x-for="bt in (dependencyWarning?.blockingTasks || [])" :key="bt.id">
                        <li>
                            <button
                                type="button"
                                @click="inspectBlockingTask(bt.id)"
                                class="w-full flex items-center justify-between gap-2 px-3 py-2 rounded-lg bg-white border border-amber-200/80 hover:border-brand-500 text-right transition"
                            >
                                <span class="text-xs font-semibold text-ink-primary truncate" x-text="bt.title"></span>
                                <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 text-[10.5px] font-medium shrink-0"
                                    x-text="bt.status_name || 'Open'"></span>
                            </button>
                        </li>
                    </template>
                </ul>
            </div>
        </div>

        <div class="px-5 sm:px-6 py-3.5 bg-surface-subtle border-t border-line flex flex-wrap items-center justify-end gap-2">
            <button
                type="button"
                @click="cancelDependencyWarning()"
                :disabled="confirmingDependencyOverride"
                class="min-h-[40px] sm:min-h-0 px-3.5 py-2 rounded-lg border border-line-strong bg-white text-xs font-medium text-ink-secondary hover:bg-surface-hover disabled:opacity-50 transition"
            >
                إلغاء (Cancel)
            </button>
            <button
                type="button"
                @click="confirmDependencyOverride()"
                :disabled="confirmingDependencyOverride"
                class="min-h-[40px] sm:min-h-0 px-4 py-2 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-xs font-semibold shadow-card disabled:opacity-50 transition"
            >
                <span x-show="!confirmingDependencyOverride">تأكيد الإغلاق رغم ذلك (Complete Anyway)</span>
                <span x-show="confirmingDependencyOverride" x-cloak>جاري التحديث…</span>
            </button>
        </div>
    </div>
</div>
