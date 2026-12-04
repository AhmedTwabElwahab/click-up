{{-- VIEW 4: GANTT VIEW (Touch-Pan Scroll + Sticky Compact Task Rail on Mobile / design.pdf Page 4) --}}
<div data-view-gantt x-show="activeListId && activeView === 'gantt'" x-cloak class="flex-1 flex flex-col min-h-0 overflow-auto bg-white px-3 md:px-7 pb-6">
    <div class="rounded-xl border border-line bg-white overflow-hidden shadow-card">
        <div x-show="filteredTasks().length === 0" class="py-16 text-center text-13 text-ink-faint px-4">
            Add tasks with start or due dates to visualize your timeline and dependencies.
        </div>

        <div x-show="filteredTasks().length > 0" class="flex min-h-[260px] overflow-x-auto touch-pan-x relative">
            {{-- Sticky Left Task Name & Due Date Summary Rail (w-32 compact on phones, 270px on md+) --}}
            <div class="sticky left-0 z-10 w-32 sm:w-44 md:w-[270px] shrink-0 border-r border-line bg-white flex flex-col shadow-[2px_0_8px_-4px_rgba(15,23,42,0.12)] md:shadow-none">
                <div class="h-[60px] bg-surface-subtle border-b border-line px-3 md:px-4 flex items-end pb-2.5 justify-between text-2xs font-medium text-ink-faint shrink-0">
                    <span class="truncate">Task name</span>
                    <span class="hidden sm:inline">Due</span>
                </div>

                <div class="divide-y divide-line-subtle">
                    <template x-for="task in filteredTasks()" :key="'gantt-rail-' + task.id">
                        <button
                            type="button"
                            @click="openTaskModal(task.id)"
                            class="w-full h-[44px] px-3 md:px-4 flex items-center justify-between gap-2 text-left transition"
                            :class="isTimerRunningForTask(task.id) ? 'bg-brand-50/45' : 'hover:bg-surface-subtle'"
                        >
                            <span class="flex items-center gap-2 min-w-0">
                                <span
                                    class="w-1.5 h-1.5 rounded-full shrink-0"
                                    :style="`background-color: ${statusDotColor(statusMap()[task.status_id])}`"
                                ></span>
                                <span
                                    class="text-xs truncate"
                                    :class="isTimerRunningForTask(task.id) ? 'font-semibold text-ink-primary' : 'font-medium text-ink-secondary'"
                                    x-text="task.title"
                                ></span>
                            </span>
                            <span class="hidden sm:inline text-2xs text-ink-faint tabular-nums shrink-0" x-text="formatMonthDay(task.due_date)"></span>
                        </button>
                    </template>
                </div>
            </div>

            {{-- Right Interactive Frappe Gantt SVG Timeline --}}
            <div class="flex-1 min-w-[480px] bg-white">
                <div x-ref="ganttContainer"></div>
            </div>
        </div>
    </div>

    {{-- Bottom Dependency Legend & Hint matching Page 4 --}}
    <div class="pt-3.5 flex flex-wrap items-center justify-between gap-3 text-xs">
        <div class="flex items-center gap-4">
            <span class="inline-flex items-center gap-1.5 text-brand-600 font-medium">
                <span>→</span>
                <span>Blocking</span>
            </span>
            <span class="inline-flex items-center gap-1.5 text-ink-muted">
                <span>⇢</span>
                <span>Waiting on</span>
            </span>
            <span class="inline-flex items-center gap-1.5 text-brand-600/80">
                <span class="w-2 h-2 rounded-full bg-brand-500/70"></span>
                <span x-text="'Today, ' + formatMonthDay(new Date().toISOString())"></span>
            </span>
        </div>

        <span class="text-ink-faint">Drag task edges to adjust dates</span>
    </div>
</div>
