{{-- VIEW 3: CALENDAR VIEW (Mobile listWeek Agenda + Desktop FullCalendar design.pdf Page 3) --}}
<div data-view-calendar x-show="activeListId && activeView === 'calendar'" x-cloak class="flex-1 flex flex-col min-h-0 overflow-auto bg-white px-3 md:px-7 pb-6">
    <div class="rounded-xl border border-line bg-white overflow-hidden shadow-card">
        {{-- Mobile / Agenda Weekly List Mode (listWeek) --}}
        <div data-mobile-calendar-agenda x-show="calendarMode === 'listWeek'" class="divide-y divide-line">
            <template x-for="day in mobileCalendarWeekDays()" :key="day.iso">
                <div class="p-3.5 space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span
                                class="text-xs font-semibold uppercase tracking-wide"
                                :class="day.isToday ? 'text-brand-600' : 'text-ink-muted'"
                                x-text="day.weekday"
                            ></span>
                            <span
                                class="text-xs font-medium px-2 py-0.5 rounded-full tabular-nums"
                                :class="day.isToday ? 'bg-brand-600 text-white' : 'bg-surface-muted text-ink-secondary'"
                                x-text="day.label"
                            ></span>
                        </div>
                        <span class="text-2xs text-ink-faint tabular-nums" x-text="day.tasks.length > 0 ? `${day.tasks.length} ${day.tasks.length === 1 ? 'task' : 'tasks'}` : 'Open'"></span>
                    </div>

                    <div x-show="day.tasks.length > 0" class="space-y-1.5">
                        <template x-for="task in day.tasks" :key="`cal-${day.iso}-${task.id}`">
                            <button
                                type="button"
                                @click="openTaskModal(task.id)"
                                class="w-full min-h-[44px] px-3 py-2 rounded-lg border border-line bg-surface-subtle/60 hover:bg-surface-hover flex items-center justify-between gap-2.5 text-left transition"
                            >
                                <span class="flex items-center gap-2 min-w-0">
                                    <span class="w-2 h-2 rounded-full shrink-0" :style="`background-color: ${statusDotColor(statusMap()[task.status_id])}`"></span>
                                    <span class="text-13 font-medium text-ink-primary truncate" x-text="task.title"></span>
                                </span>
                                <span class="text-2xs text-ink-faint shrink-0 truncate max-w-[90px]" x-text="primaryAssigneeName(task)"></span>
                            </button>
                        </template>
                    </div>
                </div>
            </template>
        </div>

        {{-- FullCalendar Month / Week Grid --}}
        <div x-show="calendarMode !== 'listWeek'" class="overflow-x-auto">
            <div x-ref="calendarContainer"></div>
        </div>
    </div>

    {{-- Bottom Status Legend & Timezone Meta matching Page 3 --}}
    <div class="pt-3.5 flex flex-wrap items-center justify-between gap-3 text-xs text-ink-faint">
        <div class="flex items-center gap-4">
            <span class="inline-flex items-center gap-1.5 text-ink-muted">
                <span class="w-2 h-2 rounded-full bg-status-todoDot"></span>
                <span>To Do</span>
            </span>
            <span class="inline-flex items-center gap-1.5 text-brand-600">
                <span class="w-2 h-2 rounded-full bg-brand-600"></span>
                <span>In Progress</span>
            </span>
            <span class="inline-flex items-center gap-1.5 text-status-completeText">
                <span class="w-2 h-2 rounded-full bg-status-completeDot"></span>
                <span>Complete</span>
            </span>
        </div>

        <div class="tabular-nums text-ink-faint">
            <span x-text="scheduledTasksCount() === filteredTasks().length && filteredTasks().length > 0 ? 'All tasks scheduled' : `${scheduledTasksCount()} of ${filteredTasks().length} tasks scheduled`"></span>
            <span class="mx-1.5">·</span>
            <span>Workspace time zone: UTC</span>
        </div>
    </div>
</div>
