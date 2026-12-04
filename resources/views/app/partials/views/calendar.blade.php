{{-- VIEW 3: CALENDAR VIEW (Pixel-Accurate Translation of design.pdf Page 3) --}}
<div data-view-calendar x-show="activeListId && activeView === 'calendar'" x-cloak class="flex-1 flex flex-col min-h-0 overflow-auto bg-white px-7 pb-6">
    <div class="rounded-xl border border-line bg-white overflow-hidden shadow-card">
        <div x-ref="calendarContainer"></div>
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
