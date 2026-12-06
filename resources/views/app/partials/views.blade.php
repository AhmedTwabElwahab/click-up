{{-- Empty State when Workspace has no Lists --}}
<div x-show="!activeListId" class="flex-1 flex items-center justify-center text-ink-muted text-13 bg-white">
    Create or choose a List from the sidebar to begin managing tasks.
</div>

{{-- Active List Header, Underline View Tabs, and Filter Toolbar (design.pdf Pages 1–4) --}}
<div x-show="activeListId" x-cloak class="flex-1 flex flex-col min-h-0 overflow-hidden bg-white">
    {{-- Page Title Row --}}
    <div class="px-4 lg:px-7 pt-3 lg:pt-6 pb-2 lg:pb-3 flex flex-wrap items-center lg:items-start justify-between gap-2 lg:gap-4 shrink-0">
        <div class="min-w-0">
            <h1 class="hidden lg:block text-page-title text-ink-primary truncate" x-text="activeList?.name || 'Tasks'"></h1>
            <p class="hidden sm:block text-13 text-ink-muted lg:mt-0.5">
                Focused execution across List, Board, Calendar, and Gantt views.
            </p>
        </div>

        <div class="flex items-center gap-3.5 shrink-0 ml-auto">
            <span class="text-xs lg:text-13 text-ink-muted tabular-nums" x-text="`${filteredTasks().length} ${filteredTasks().length === 1 ? 'task' : 'tasks'}`"></span>
            <div class="hidden lg:inline-flex">
                <x-ui.button variant="primary" size="md" @click="triggerQuickAdd(statuses[0]?.id)">
                    <span>+</span>
                    <span>Add task</span>
                </x-ui.button>
            </div>
        </div>
    </div>

    {{-- Horizontal Scrollable Underline View Switcher Tabs: List | Board | Calendar | Gantt --}}
    <div class="px-4 lg:px-7 border-b border-line flex items-center gap-5 lg:gap-6 shrink-0 overflow-x-auto no-scrollbar" role="tablist">
        <button
            type="button"
            role="tab"
            @click="setView('list')"
            class="min-h-[40px] lg:min-h-0 pb-2.5 pt-1 text-13 font-medium inline-flex items-center gap-2 border-b-2 -mb-px shrink-0 whitespace-nowrap transition"
            :class="activeView === 'list' ? 'text-brand-600 border-brand-600' : 'text-ink-muted border-transparent hover:text-ink-primary'"
        >
            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 6.75h12M8.25 12h12m-12 5.25h12M3.75 6.75h.008v.008H3.75V6.75Zm0 5.25h.008v.008H3.75V12Zm0 5.25h.008v.008H3.75v-.008Z" />
            </svg>
            <span>List</span>
        </button>

        <button
            type="button"
            role="tab"
            @click="setView('board')"
            class="min-h-[40px] lg:min-h-0 pb-2.5 pt-1 text-13 font-medium inline-flex items-center gap-2 border-b-2 -mb-px shrink-0 whitespace-nowrap transition"
            :class="activeView === 'board' ? 'text-brand-600 border-brand-600' : 'text-ink-muted border-transparent hover:text-ink-primary'"
        >
            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <rect x="4" y="5" width="6" height="14" rx="1.5" />
                <rect x="14" y="5" width="6" height="9" rx="1.5" />
            </svg>
            <span>Board</span>
        </button>

        <button
            type="button"
            role="tab"
            @click="setView('calendar')"
            class="min-h-[40px] lg:min-h-0 pb-2.5 pt-1 text-13 font-medium inline-flex items-center gap-2 border-b-2 -mb-px shrink-0 whitespace-nowrap transition"
            :class="activeView === 'calendar' ? 'text-brand-600 border-brand-600' : 'text-ink-muted border-transparent hover:text-ink-primary'"
        >
            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />
            </svg>
            <span>Calendar</span>
        </button>

        <button
            type="button"
            role="tab"
            @click="setView('gantt')"
            class="min-h-[40px] lg:min-h-0 pb-2.5 pt-1 text-13 font-medium inline-flex items-center gap-2 border-b-2 -mb-px shrink-0 whitespace-nowrap transition"
            :class="activeView === 'gantt' ? 'text-brand-600 border-brand-600' : 'text-ink-muted border-transparent hover:text-ink-primary'"
        >
            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h9m-9 5.25h13.5m-9 5.25h12" />
            </svg>
            <span>Gantt</span>
        </button>
    </div>

    {{-- Filter & Controls Bar (List / Board shared toolbar) --}}
    <div class="px-4 lg:px-7 py-2.5 lg:py-3 flex flex-wrap items-center justify-between gap-2 lg:gap-3 shrink-0 bg-white">
        <div class="flex flex-wrap items-center gap-2">
            {{-- Filter by Priority Popover --}}
            <div class="relative">
                <x-ui.button variant="secondary" size="sm" @click="showFilterMenu = !showFilterMenu; showAssigneeMenu = false; showGroupMenu = false">
                    <svg class="w-3.5 h-3.5 text-ink-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M6.75 12h10.5m-7.5 5.25h4.5" />
                    </svg>
                    <span x-text="priorityFilter ? `Filter: ${priorityLabel(priorityFilter)}` : 'Filter'"></span>
                </x-ui.button>

                <div x-show="showFilterMenu" x-cloak @click.outside="showFilterMenu = false"
                    class="absolute left-0 top-10 z-30 w-44 bg-white border border-line-strong rounded-xl shadow-modal p-1.5 space-y-0.5 text-xs">
                    <button type="button" @click="priorityFilter = ''; showFilterMenu = false"
                        class="w-full text-left px-2.5 py-1.5 rounded-lg hover:bg-surface-hover"
                        :class="!priorityFilter ? 'bg-brand-50 text-brand-600 font-medium' : 'text-ink-secondary'">All priorities</button>
                    <template x-for="p in ['urgent', 'high', 'normal', 'low']" :key="p">
                        <button type="button" @click="priorityFilter = p; showFilterMenu = false"
                            class="w-full text-left px-2.5 py-1.5 rounded-lg hover:bg-surface-hover"
                            :class="priorityFilter === p ? 'bg-brand-50 text-brand-600 font-medium' : 'text-ink-secondary'"
                            x-text="priorityLabel(p)"></button>
                    </template>
                </div>
            </div>

            {{-- Assignee Filter Popover --}}
            <div class="relative">
                <x-ui.button variant="secondary" size="sm" @click="showAssigneeMenu = !showAssigneeMenu; showFilterMenu = false; showGroupMenu = false">
                    <span x-text="assigneeFilter ? (members.find(m => Number(m.id) === Number(assigneeFilter))?.name || 'Assignee') : 'Assignee'"></span>
                </x-ui.button>

                <div x-show="showAssigneeMenu" x-cloak @click.outside="showAssigneeMenu = false"
                    class="absolute left-0 top-10 z-30 w-48 bg-white border border-line-strong rounded-xl shadow-modal p-1.5 space-y-0.5 text-xs">
                    <button type="button" @click="assigneeFilter = ''; showAssigneeMenu = false"
                        class="w-full text-left px-2.5 py-1.5 rounded-lg hover:bg-surface-hover"
                        :class="!assigneeFilter ? 'bg-brand-50 text-brand-600 font-medium' : 'text-ink-secondary'">All assignees</button>
                    <template x-for="member in members" :key="member.id">
                        <button type="button" @click="assigneeFilter = member.id; showAssigneeMenu = false"
                            class="w-full text-left px-2.5 py-1.5 rounded-lg hover:bg-surface-hover truncate"
                            :class="Number(assigneeFilter) === Number(member.id) ? 'bg-brand-50 text-brand-600 font-medium' : 'text-ink-secondary'"
                            x-text="member.name"></button>
                    </template>
                </div>
            </div>

            {{-- Group By Pill (List & Board) --}}
            <div x-show="activeView === 'list' || activeView === 'board'" class="relative">
                <x-ui.button variant="secondary" size="sm" @click="showGroupMenu = !showGroupMenu; showFilterMenu = false; showAssigneeMenu = false">
                    <span x-text="groupBy === 'priority' ? 'Group: Priority' : 'Group: Status'"></span>
                </x-ui.button>

                <div x-show="showGroupMenu" x-cloak @click.outside="showGroupMenu = false"
                    class="absolute left-0 top-10 z-30 w-40 bg-white border border-line-strong rounded-xl shadow-modal p-1.5 space-y-0.5 text-xs">
                    <button type="button" @click="groupBy = 'status'; showGroupMenu = false"
                        class="w-full text-left px-2.5 py-1.5 rounded-lg hover:bg-surface-hover"
                        :class="groupBy === 'status' ? 'bg-brand-50 text-brand-600 font-medium' : 'text-ink-secondary'">Group: Status</button>
                    <button type="button" @click="groupBy = 'priority'; showGroupMenu = false"
                        x-show="activeView === 'list'"
                        class="w-full text-left px-2.5 py-1.5 rounded-lg hover:bg-surface-hover"
                        :class="groupBy === 'priority' ? 'bg-brand-50 text-brand-600 font-medium' : 'text-ink-secondary'">Group: Priority</button>
                </div>
            </div>

            {{-- Gantt Dependencies Toggle Pill (Page 4) --}}
            <button
                type="button"
                x-show="activeView === 'gantt'"
                x-cloak
                @click="toggleGanttDependencies()"
                class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg text-xs font-medium border shadow-card transition"
                :class="showGanttDependencies ? 'bg-white border-brand-200 text-brand-600' : 'bg-white border-line-strong text-ink-muted hover:text-ink-primary'"
            >
                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />
                </svg>
                <span>Dependencies</span>
            </button>

            {{-- Active Quick-Filter Indicator + Clear --}}
            <button
                type="button"
                x-show="hasActiveFilters()"
                x-cloak
                @click="clearFilters()"
                class="text-xs font-medium text-brand-600 hover:text-brand-700 px-2 py-1 rounded-md bg-brand-50 transition"
            >
                Clear filters ×
            </button>
        </div>

        {{-- Right Controls: List & Board Search + Fields --}}
        <div class="flex items-center gap-2 sm:gap-3 w-full sm:w-auto" x-show="activeView === 'list' || activeView === 'board'">
            <div class="flex-1 sm:flex-none flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border border-line sm:border-transparent focus-within:border-line-strong focus-within:bg-surface-subtle transition">
                <svg class="w-3.5 h-3.5 text-ink-faint shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 11a6 6 0 1 1-12 0 6 6 0 0 1 12 0Z" />
                </svg>
                <input
                    type="text"
                    x-model="searchQuery"
                    placeholder="Search tasks"
                    aria-label="Search tasks"
                    class="w-full sm:w-36 sm:focus:w-48 transition-all text-base sm:text-xs bg-transparent text-ink-primary placeholder:text-ink-faint outline-none"
                >
            </div>

            <x-ui.button variant="secondary" size="sm" @click="openListSettings('automations')">
                <svg class="w-3.5 h-3.5 text-brand-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m3.75 13.5 10.5-11.25L12 10.5h8.25L9.75 21.75 12 13.5H3.75Z" />
                </svg>
                <span>Automations</span>
            </x-ui.button>

            <x-ui.button variant="secondary" size="sm" @click="openListSettings('structure')">
                + Fields
            </x-ui.button>
        </div>

        {{-- Right Controls: Calendar Navigation (Page 3) --}}
        <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto justify-between sm:justify-end" x-show="activeView === 'calendar'" x-cloak>
            <span class="text-sm font-semibold text-ink-primary mr-1 truncate" x-text="calendarTitle || currentMonthYearLabel()"></span>
            <div class="flex items-center gap-1.5">
                <x-ui.button variant="secondary" size="sm" @click="calendarToday()">Today</x-ui.button>
                <div class="inline-flex items-center bg-white border border-line-strong rounded-lg shadow-card overflow-hidden">
                    <button type="button" @click="calendarPrev()" title="Previous"
                        class="px-3 sm:px-2.5 py-1.5 text-xs text-ink-secondary hover:bg-surface-subtle transition">‹</button>
                    <button type="button" @click="calendarNext()" title="Next"
                        class="px-3 sm:px-2.5 py-1.5 text-xs text-ink-secondary hover:bg-surface-subtle border-l border-line transition">›</button>
                </div>
                <select
                    :value="calendarMode"
                    @change="setCalendarMode($event.target.value)"
                    aria-label="Calendar view mode"
                    class="bg-white border border-line-strong rounded-lg px-2.5 py-1.5 text-base sm:text-xs font-medium text-ink-secondary shadow-card outline-none"
                >
                    <option value="listWeek">Agenda</option>
                    <option value="dayGridMonth">Month</option>
                    <option value="dayGridWeek">Week</option>
                </select>
            </div>
        </div>

        {{-- Right Controls: Gantt Navigation (Page 4) --}}
        <div class="flex items-center gap-2 ml-auto sm:ml-0" x-show="activeView === 'gantt'" x-cloak>
            <span class="hidden sm:inline text-xs font-medium text-ink-muted mr-1" x-text="currentMonthYearLabel()"></span>
            <x-ui.button variant="secondary" size="sm" @click="ganttToday()">Today</x-ui.button>
            <select
                :value="ganttMode"
                @change="setGanttMode($event.target.value)"
                aria-label="Gantt zoom scale"
                class="bg-white border border-line-strong rounded-lg px-2.5 py-1.5 text-base sm:text-xs font-medium text-ink-secondary shadow-card outline-none"
            >
                <option value="Day">Day</option>
                <option value="Week">Week</option>
                <option value="Month">Month</option>
            </select>
        </div>
    </div>

    {{-- All 4 Synchronized Views from Single Projection --}}
    @include('app.partials.views.list')
    @include('app.partials.views.board')
    @include('app.partials.views.calendar')
    @include('app.partials.views.gantt')
</div>
