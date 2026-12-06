{{-- TASK DETAIL MODAL (Mobile Full-Screen Bottom-Sheet < lg / Split-Screen Desktop design.pdf Page 5) --}}
<div
    data-task-modal
    x-show="selectedTask"
    x-cloak
    x-transition.opacity.duration.150ms
    class="fixed inset-0 z-50 flex items-end lg:items-center justify-center bg-ink-primary/40 backdrop-blur-sm p-0 lg:p-4"
>
    <div
        @click.outside="if (!proofingAttachment && !dependencyWarning) selectedTask = null"
        class="bg-white rounded-t-2xl lg:rounded-2xl shadow-modal w-full h-[96dvh] lg:h-auto lg:max-w-[980px] lg:max-h-[90vh] flex flex-col overflow-hidden border-t lg:border border-line-strong"
    >
        {{-- Sticky Modal Top Utility Bar: List / TASK-ID | Copy link · Save · Overflow · Close --}}
        <div class="sticky top-0 z-20 px-4 lg:px-6 py-2.5 lg:py-3 border-b border-line flex items-center justify-between gap-2 lg:gap-4 shrink-0 bg-white">
            <div class="flex items-center gap-1.5 sm:gap-2 text-xs text-ink-faint min-w-0">
                <span class="truncate text-ink-muted max-w-[110px] sm:max-w-none" x-text="activeList?.name || 'List'"></span>
                <span>/</span>
                <span class="font-medium text-ink-faint tabular-nums shrink-0" x-text="`TASK-${selectedTask?.id || ''}`"></span>
                <span x-show="selectedTask?.parent_id" class="px-1.5 py-0.5 rounded bg-brand-50 text-brand-600 text-[10px] font-semibold shrink-0">
                    Subtask
                </span>
            </div>

            <div class="flex items-center gap-1.5 sm:gap-2 shrink-0">
                <button
                    type="button"
                    @click="copyTaskLink()"
                    class="hidden sm:inline-flex px-2.5 py-1 rounded-md text-xs font-medium text-ink-muted hover:text-ink-primary hover:bg-surface-hover transition"
                >
                    Copy link
                </button>

                <x-ui.button variant="secondary" size="xs" @click="saveTaskModal()">
                    Save
                </x-ui.button>

                {{-- Overflow Menu (Copy Link on Mobile / Dependencies / Delete) --}}
                <div class="relative">
                    <button
                        type="button"
                        @click="showTaskOverflowMenu = !showTaskOverflowMenu"
                        class="min-w-[36px] min-h-[36px] lg:min-w-0 lg:min-h-0 lg:w-7 lg:h-7 rounded-md inline-flex items-center justify-center text-ink-muted hover:text-ink-primary hover:bg-surface-hover transition"
                        title="More actions"
                    >···</button>

                    <div x-show="showTaskOverflowMenu" x-cloak @click.outside="showTaskOverflowMenu = false"
                        class="absolute right-0 top-10 lg:top-9 z-40 w-48 bg-white border border-line-strong rounded-xl shadow-modal p-1.5 space-y-0.5 text-xs">
                        <button type="button" @click="copyTaskLink(); showTaskOverflowMenu = false"
                            class="sm:hidden w-full text-left px-2.5 py-2 rounded-lg text-ink-secondary hover:bg-surface-hover">
                            Copy task link
                        </button>
                        <button type="button" x-show="selectedTask && !selectedTask.parent_id"
                            @click="taskModalTab = 'subtasks'; showDependencyForm = !showDependencyForm; showTaskOverflowMenu = false"
                            class="w-full text-left px-2.5 py-2 lg:py-1.5 rounded-lg text-ink-secondary hover:bg-surface-hover">
                            Manage dependencies
                        </button>
                        <button type="button" @click="showTaskOverflowMenu = false; deleteSelectedTask()"
                            class="w-full text-left px-2.5 py-2 lg:py-1.5 rounded-lg text-priority-urgent hover:bg-rose-50 font-medium">
                            Delete task
                        </button>
                    </div>
                </div>

                <button
                    type="button"
                    @click="selectedTask = null"
                    class="min-w-[36px] min-h-[36px] lg:min-w-0 lg:min-h-0 lg:w-7 lg:h-7 rounded-md inline-flex items-center justify-center text-ink-muted hover:text-ink-primary hover:bg-surface-hover transition text-sm"
                    title="Close"
                >✕</button>
            </div>
        </div>

        {{-- Mobile Sheet Tab Switcher (< lg): Details | Subtasks | Comments | Time --}}
        <div
            data-task-mobile-tabs
            class="lg:hidden px-3 border-b border-line bg-surface-subtle/70 flex items-center gap-1 overflow-x-auto no-scrollbar shrink-0"
            role="tablist"
        >
            <button
                type="button"
                @click="taskModalTab = 'details'"
                class="min-h-[42px] px-3 text-xs font-medium border-b-2 -mb-px shrink-0 transition"
                :class="taskModalTab === 'details' ? 'text-brand-600 border-brand-600' : 'text-ink-muted border-transparent'"
            >
                Details
            </button>
            <button
                type="button"
                x-show="selectedTask && !selectedTask.parent_id"
                @click="taskModalTab = 'subtasks'"
                class="min-h-[42px] px-3 text-xs font-medium border-b-2 -mb-px shrink-0 inline-flex items-center gap-1.5 transition"
                :class="taskModalTab === 'subtasks' ? 'text-brand-600 border-brand-600' : 'text-ink-muted border-transparent'"
            >
                <span>Subtasks</span>
                <span x-show="subtaskStats(selectedTask).total > 0" class="text-[10px] px-1.5 py-0.5 rounded-full bg-surface-muted text-ink-secondary tabular-nums"
                    x-text="subtaskStats(selectedTask).total"></span>
            </button>
            <button
                type="button"
                @click="taskModalTab = 'comments'"
                class="min-h-[42px] px-3 text-xs font-medium border-b-2 -mb-px shrink-0 inline-flex items-center gap-1.5 transition"
                :class="taskModalTab === 'comments' ? 'text-brand-600 border-brand-600' : 'text-ink-muted border-transparent'"
            >
                <span>Comments</span>
                <span x-show="(selectedTask?.comments || []).length > 0" class="text-[10px] px-1.5 py-0.5 rounded-full tabular-nums"
                    :class="unresolvedAssignedComments().length > 0 ? 'bg-brand-50 text-brand-600 font-semibold' : 'bg-surface-muted text-ink-secondary'"
                    x-text="(selectedTask?.comments || []).length"></span>
            </button>
            <button
                type="button"
                @click="taskModalTab = 'time'"
                class="min-h-[42px] px-3 text-xs font-medium border-b-2 -mb-px shrink-0 inline-flex items-center gap-1.5 transition"
                :class="taskModalTab === 'time' ? 'text-brand-600 border-brand-600' : 'text-ink-muted border-transparent'"
            >
                <span>Time</span>
                <span x-show="isTimerRunningForTask(selectedTask?.id)" class="w-1.5 h-1.5 rounded-full bg-brand-600 animate-pulse"></span>
            </button>
        </div>

        {{-- Two-Column Desktop / Tabbed Mobile Sheet Body --}}
        <div class="flex-1 min-h-0 overflow-hidden grid grid-cols-1 lg:grid-cols-12 lg:divide-x divide-line">
            {{-- LEFT PANEL: Task Details, Metadata, Time Tracking, Description, Subtasks, Attachments --}}
            <div
                :class="taskModalTab === 'comments' ? 'hidden lg:block' : 'block'"
                class="lg:col-span-7 p-4 sm:p-6 space-y-6 overflow-y-auto shell-scroll bg-white"
            >
                {{-- Title + Status/Priority/Unresolved Strip (Visible on Details mobile tab + Desktop) --}}
                <div :class="taskModalTab === 'details' ? 'space-y-3' : 'hidden lg:block lg:space-y-3'">
                    <input
                        type="text"
                        x-model="taskForm.title"
                        @blur="saveTaskModal()"
                        class="w-full text-xl sm:text-[22px] font-semibold tracking-tight text-ink-primary bg-transparent border-b border-transparent focus:border-brand-500 outline-none pb-0.5"
                    >

                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="flex items-center gap-3">
                            {{-- Status Pill Dropdown --}}
                            <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-medium"
                                :class="statusPillClass(statusMap()[taskForm.status_id]?.type)">
                                <span class="w-1.5 h-1.5 rounded-full"
                                    :style="`background-color: ${statusDotColor(statusMap()[taskForm.status_id])}`"></span>
                                <select
                                    x-model="taskForm.status_id"
                                    @change="saveTaskModal()"
                                    aria-label="Task status"
                                    class="bg-transparent outline-none cursor-pointer font-medium pr-1 text-base sm:text-xs"
                                >
                                    <template x-for="st in statuses" :key="st.id">
                                        <option :value="st.id" x-text="st.name" class="text-ink-primary bg-white"></option>
                                    </template>
                                </select>
                            </div>

                            {{-- Priority Inline Selector --}}
                            <select
                                x-model="taskForm.priority"
                                @change="saveTaskModal()"
                                aria-label="Task priority"
                                class="text-base sm:text-xs bg-transparent outline-none cursor-pointer"
                                :class="priorityTextClass(taskForm.priority)"
                            >
                                <option value="" class="text-ink-muted">No priority</option>
                                <option value="urgent" class="text-priority-urgent">Urgent priority</option>
                                <option value="high" class="text-priority-high">High priority</option>
                                <option value="normal" class="text-priority-normal">Normal priority</option>
                                <option value="low" class="text-priority-low">Low priority</option>
                            </select>

                            {{-- Blocked Indicator Pill inside Task Modal --}}
                            <button
                                type="button"
                                x-show="selectedTask?.is_blocked"
                                x-cloak
                                @click="taskModalTab = 'subtasks'; showDependencyForm = true"
                                :title="blockedTooltip(selectedTask)"
                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md border border-amber-200 bg-amber-50 text-amber-700 hover:bg-amber-100 text-xs font-medium transition"
                            >
                                <svg class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" />
                                </svg>
                                <span x-text="`Waiting on ${selectedTask?.blocking_tasks_count || 1} ${(selectedTask?.blocking_tasks_count || 1) === 1 ? 'task' : 'tasks'}`"></span>
                            </button>
                        </div>

                        <button
                            type="button"
                            x-show="unresolvedAssignedComments().length > 0"
                            @click="taskModalTab = 'comments'; taskRightTab = 'comments'; commentFilter = 'unresolved'"
                            class="text-xs font-medium text-brand-600 hover:underline tabular-nums"
                            x-text="`${unresolvedAssignedComments().length} unresolved ${unresolvedAssignedComments().length === 1 ? 'comment' : 'comments'}`"
                        ></button>
                    </div>
                </div>

                {{-- 2x2 Key-Value Metadata Grid matching Page 5 --}}
                <div
                    :class="taskModalTab === 'details' ? 'grid' : 'hidden lg:grid'"
                    class="grid-cols-1 sm:grid-cols-2 gap-x-8 gap-y-3 py-3.5 border-y border-line-subtle text-13"
                >
                    {{-- Assignee Picker --}}
                    <div class="flex items-center justify-between gap-3 relative">
                        <span class="text-ink-faint shrink-0">Assignee</span>
                        <button
                            type="button"
                            @click="showTaskAssigneeMenu = !showTaskAssigneeMenu"
                            class="font-medium text-ink-primary hover:text-brand-600 truncate transition text-right"
                            x-text="(selectedTask?.assignees || []).length ? selectedTask.assignees.map(u => u.name).join(', ') : 'Unassigned'"
                        ></button>

                        <div x-show="showTaskAssigneeMenu" x-cloak @click.outside="showTaskAssigneeMenu = false"
                            class="absolute right-0 top-7 z-30 w-52 bg-white border border-line-strong rounded-xl shadow-modal p-2 space-y-1">
                            <template x-for="member in members" :key="member.id">
                                <label class="flex items-center gap-2 px-2 py-1.5 rounded-lg hover:bg-surface-hover cursor-pointer text-xs text-ink-secondary">
                                    <input
                                        type="checkbox"
                                        :checked="(taskForm.assignee_ids || []).includes(Number(member.id))"
                                        @change="toggleAssignee(member.id); saveTaskModal()"
                                        class="rounded border-line-strong text-brand-600"
                                    >
                                    <span class="truncate" x-text="member.name"></span>
                                </label>
                            </template>
                        </div>
                    </div>

                    {{-- Due Date (+ Start Date) --}}
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-ink-faint shrink-0">Due date</span>
                        <div class="flex items-center gap-2">
                            <input
                                type="date"
                                x-model="taskForm.due_date"
                                @change="saveTaskModal()"
                                aria-label="Due date"
                                class="text-13 font-medium text-ink-primary bg-transparent border border-transparent hover:border-line rounded px-1.5 py-0.5 outline-none focus:border-brand-500 text-right tabular-nums"
                            >
                        </div>
                    </div>

                    {{-- Start Date (for Calendar / Gantt scheduling) --}}
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-ink-faint shrink-0">Start date</span>
                        <input
                            type="date"
                            x-model="taskForm.start_date"
                            @change="saveTaskModal()"
                            aria-label="Start date"
                            class="text-13 font-medium text-ink-secondary bg-transparent border border-transparent hover:border-line rounded px-1.5 py-0.5 outline-none focus:border-brand-500 text-right tabular-nums"
                        >
                    </div>

                    {{-- Repeat / Recurring Schedule Trigger (Top-level tasks only) --}}
                    <div x-show="selectedTask && !selectedTask.parent_id" class="flex items-center justify-between gap-3">
                        <span class="text-ink-faint shrink-0">Repeat</span>
                        <button
                            type="button"
                            @click="showRecurrencePanel = !showRecurrencePanel"
                            class="inline-flex items-center gap-1.5 text-13 font-medium truncate transition text-right"
                            :class="selectedTask?.recurrence?.is_active ? 'text-[#4F46E5] hover:underline' : 'text-ink-muted hover:text-ink-primary'"
                        >
                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" />
                            </svg>
                            <span class="truncate" x-text="recurrenceSummaryLabel(selectedTask?.recurrence)"></span>
                        </button>
                    </div>

                    {{-- Dynamic List Custom Fields (Type, Effort, Currency, etc.) --}}
                    <template x-for="field in customFields" :key="'modal-cf-' + field.id">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-ink-faint truncate" x-text="field.name"></span>
                            <template x-if="field.type === 'dropdown'">
                                <select
                                    x-model="taskForm.custom_fields[field.id]"
                                    @change="saveTaskModal()"
                                    class="text-13 font-medium text-ink-primary bg-transparent outline-none cursor-pointer text-right"
                                >
                                    <option value="">—</option>
                                    <template x-for="opt in (field.options || [])" :key="opt">
                                        <option :value="opt" x-text="opt"></option>
                                    </template>
                                </select>
                            </template>
                            <template x-if="field.type !== 'dropdown'">
                                <input
                                    :type="field.type === 'date' ? 'date' : (field.type === 'number' || field.type === 'currency' ? 'number' : 'text')"
                                    step="any"
                                    x-model="taskForm.custom_fields[field.id]"
                                    @blur="saveTaskModal()"
                                    placeholder="—"
                                    class="w-28 text-13 font-medium text-ink-primary bg-transparent border border-transparent hover:border-line focus:border-brand-500 rounded px-1.5 py-0.5 outline-none text-right tabular-nums"
                                >
                            </template>
                        </div>
                    </template>
                </div>

                {{-- Repeat / Recurring Task Schedule Configurator (Top-level tasks) --}}
                <div
                    data-recurrence-picker
                    x-show="selectedTask && !selectedTask.parent_id && showRecurrencePanel"
                    x-cloak
                    :class="taskModalTab === 'details' ? 'block' : 'hidden lg:block'"
                    class="rounded-xl border border-indigo-200/80 bg-[#F8FAFC] p-4 space-y-3.5"
                >
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span class="text-[10.5px] font-semibold uppercase tracking-[0.06em] text-[#4F46E5]">Repeat / Recurring</span>
                            <span x-show="selectedTask?.recurrence?.next_run_at"
                                class="text-[11px] px-2 py-0.5 rounded-md bg-white border border-[#E2E8F0] text-slate-600 tabular-nums"
                                x-text="`Next run: ${formatFullDate(selectedTask?.recurrence?.next_run_at)}`"></span>
                        </div>
                        <button type="button" @click="showRecurrencePanel = false" class="text-xs text-slate-400 hover:text-slate-700">✕</button>
                    </div>

                    {{-- Frequency Selector Pills --}}
                    <div class="flex flex-wrap items-center gap-1.5">
                        <template x-for="freq in [{k:'daily',l:'Daily'},{k:'weekly',l:'Weekly'},{k:'monthly',l:'Monthly'}]" :key="freq.k">
                            <button
                                type="button"
                                @click="recurrenceForm.frequency = freq.k"
                                class="px-3 py-1.5 rounded-lg text-xs font-medium border transition"
                                :class="recurrenceForm.frequency === freq.k
                                    ? 'bg-[#4F46E5] border-[#4F46E5] text-white'
                                    : 'bg-white border-[#E2E8F0] text-slate-600 hover:bg-slate-50'"
                                x-text="freq.l"
                            ></button>
                        </template>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[10.5px] font-medium text-slate-500 mb-1">Repeat every</label>
                            <div class="flex items-center gap-2">
                                <input
                                    type="number"
                                    min="1"
                                    max="365"
                                    x-model.number="recurrenceForm.interval"
                                    class="w-20 text-base sm:text-xs bg-white border border-slate-300 rounded-lg px-2.5 py-1.5 tabular-nums outline-none focus:border-[#4F46E5]"
                                >
                                <span class="text-xs text-slate-600"
                                    x-text="recurrenceForm.frequency === 'daily' ? 'day(s)' : (recurrenceForm.frequency === 'weekly' ? 'week(s)' : 'month(s)')"></span>
                            </div>
                        </div>

                        <div>
                            <label class="block text-[10.5px] font-medium text-slate-500 mb-1">Next scheduled run date</label>
                            <input
                                type="date"
                                x-model="recurrenceForm.next_run_date"
                                class="w-full text-base sm:text-xs bg-white border border-slate-300 rounded-lg px-2.5 py-1.5 tabular-nums outline-none focus:border-[#4F46E5]"
                            >
                        </div>
                    </div>

                    {{-- Weekly Weekday Pills --}}
                    <div x-show="recurrenceForm.frequency === 'weekly'" class="space-y-1.5">
                        <label class="block text-[10.5px] font-medium text-slate-500">Repeat on weekdays</label>
                        <div class="flex flex-wrap gap-1.5">
                            <template x-for="day in [{k:'mon',l:'Mon'},{k:'tue',l:'Tue'},{k:'wed',l:'Wed'},{k:'thu',l:'Thu'},{k:'fri',l:'Fri'},{k:'sat',l:'Sat'},{k:'sun',l:'Sun'}]" :key="day.k">
                                <button
                                    type="button"
                                    @click="toggleRecurrenceDay(day.k)"
                                    class="px-2.5 py-1 rounded-lg text-xs font-medium border transition"
                                    :class="(recurrenceForm.days_of_week || []).includes(day.k)
                                        ? 'bg-indigo-50 border-[#4F46E5] text-[#4F46E5] font-semibold'
                                        : 'bg-white border-[#E2E8F0] text-slate-600 hover:bg-slate-50'"
                                    x-text="day.l"
                                ></button>
                            </template>
                        </div>
                    </div>

                    {{-- Monthly Day of Month --}}
                    <div x-show="recurrenceForm.frequency === 'monthly'" class="space-y-1">
                        <label class="block text-[10.5px] font-medium text-slate-500">Day of month (1–31)</label>
                        <input
                            type="number"
                            min="1"
                            max="31"
                            x-model.number="recurrenceForm.day_of_month"
                            class="w-24 text-base sm:text-xs bg-white border border-slate-300 rounded-lg px-2.5 py-1.5 tabular-nums outline-none focus:border-[#4F46E5]"
                        >
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-[#E2E8F0]">
                        <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 cursor-pointer select-none">
                            <input type="checkbox" x-model="recurrenceForm.is_active" class="rounded border-slate-300 text-[#4F46E5]">
                            <span>Schedule active</span>
                        </label>

                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                x-show="selectedTask?.recurrence"
                                @click="removeTaskRecurrence()"
                                :disabled="savingRecurrence"
                                class="px-2.5 py-1.5 rounded-lg text-xs font-medium text-rose-600 hover:bg-rose-50 transition"
                            >
                                Remove repeat
                            </button>
                            <button
                                type="button"
                                @click="saveTaskRecurrence()"
                                :disabled="savingRecurrence"
                                class="px-3.5 py-1.5 rounded-lg bg-[#4F46E5] hover:bg-indigo-700 text-white text-xs font-semibold shadow-card disabled:opacity-50 transition"
                                x-text="savingRecurrence ? 'Saving…' : 'Save schedule'"
                            ></button>
                        </div>
                    </div>
                </div>

                {{-- TIME TRACKING Card (Task-Level Only — Mobile Time Tab + Desktop Left Column) --}}
                <div
                    :class="taskModalTab === 'time' ? 'block' : 'hidden lg:block'"
                    class="rounded-xl border border-line bg-surface-subtle/60 p-4 space-y-3"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[10.5px] font-semibold uppercase tracking-[0.06em] text-ink-faint">TIME TRACKING</span>
                        <span
                            x-show="isTimerRunningForTask(selectedTask?.id)"
                            class="inline-flex items-center gap-1.5 text-xs font-medium text-brand-600"
                        >
                            <span class="w-1.5 h-1.5 rounded-full bg-brand-600 animate-pulse"></span>
                            <span>Running for you</span>
                        </span>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="text-[28px] font-semibold tabular-nums tracking-tight text-ink-primary leading-none"
                            x-text="activeTaskTimerDisplay()"></div>

                        <div class="flex items-center gap-2">
                            <x-ui.button
                                variant="primary"
                                size="sm"
                                @click="isTimerRunningForTask(selectedTask?.id) ? stopTimer(selectedTask.id) : startTimer(selectedTask.id)"
                            >
                                <span x-show="isTimerRunningForTask(selectedTask?.id)" class="w-2 h-2 rounded-[2px] bg-white inline-block"></span>
                                <span x-show="!isTimerRunningForTask(selectedTask?.id)">▶</span>
                                <span x-text="isTimerRunningForTask(selectedTask?.id) ? 'Stop timer' : 'Start timer'"></span>
                            </x-ui.button>

                            <x-ui.button
                                variant="secondary"
                                size="sm"
                                @click="showManualTimeForm = !showManualTimeForm"
                            >
                                + Add Manual Time
                            </x-ui.button>
                        </div>
                    </div>

                    {{-- Collapsible + Add Manual Time Form --}}
                    <form
                        x-show="showManualTimeForm"
                        x-cloak
                        @submit.prevent="addManualTimeEntry()"
                        class="pt-3 border-t border-line space-y-2.5"
                    >
                        <div class="grid grid-cols-12 gap-2">
                            <div class="col-span-6 sm:col-span-2">
                                <label class="block text-[10px] font-medium text-ink-faint mb-1">Hours</label>
                                <input type="number" min="0" max="240" x-model.number="manualTime.hours" placeholder="0"
                                    class="w-full text-base sm:text-xs bg-white border border-line-strong rounded-lg px-2.5 py-1.5 tabular-nums outline-none focus:border-brand-500">
                            </div>
                            <div class="col-span-6 sm:col-span-2">
                                <label class="block text-[10px] font-medium text-ink-faint mb-1">Minutes</label>
                                <input type="number" min="0" max="59" x-model.number="manualTime.minutes" placeholder="30"
                                    class="w-full text-base sm:text-xs bg-white border border-line-strong rounded-lg px-2.5 py-1.5 tabular-nums outline-none focus:border-brand-500">
                            </div>
                            <div class="col-span-12 sm:col-span-3">
                                <label class="block text-[10px] font-medium text-ink-faint mb-1">Date</label>
                                <input type="date" x-model="manualTime.date"
                                    class="w-full text-base sm:text-xs bg-white border border-line-strong rounded-lg px-2 py-1.5 tabular-nums outline-none focus:border-brand-500">
                            </div>
                            <div class="col-span-12 sm:col-span-5">
                                <label class="block text-[10px] font-medium text-ink-faint mb-1">Description</label>
                                <input type="text" x-model="manualTime.description" placeholder="What did you work on?"
                                    class="w-full text-base sm:text-xs bg-white border border-line-strong rounded-lg px-2.5 py-1.5 outline-none focus:border-brand-500">
                            </div>
                        </div>

                        <div class="flex items-center justify-between gap-2">
                            <label class="inline-flex items-center gap-1.5 text-xs text-ink-secondary cursor-pointer select-none">
                                <input type="checkbox" x-model="manualTime.is_billable" class="rounded border-line-strong text-brand-600">
                                <span>Billable</span>
                                <span class="px-1.5 py-0.5 rounded bg-status-completeBg text-status-completeText text-[10px] font-semibold">$</span>
                            </label>
                            <div class="flex items-center gap-1.5">
                                <x-ui.button type="button" variant="ghost" size="xs" @click="showManualTimeForm = false">Cancel</x-ui.button>
                                <x-ui.button type="submit" variant="primary" size="xs">Log time</x-ui.button>
                            </div>
                        </div>
                    </form>

                    {{-- Total Tracked + Entries Toggle --}}
                    <div class="pt-2 border-t border-line flex items-center justify-between text-xs">
                        <div class="text-ink-muted tabular-nums">
                            <span>Total tracked</span>
                            <span class="font-semibold text-ink-primary ml-1.5" x-text="taskTotalTrackedDisplay(selectedTask)"></span>
                        </div>
                        <button
                            type="button"
                            @click="showTimeEntriesList = !showTimeEntriesList"
                            class="text-ink-muted hover:text-ink-primary font-medium transition"
                            x-text="`View ${(selectedTask?.time_entries || []).length} entries ${showTimeEntriesList ? '▴' : '▾'}`"
                        ></button>
                    </div>

                    {{-- Logged Time Entries List (Avatar, Duration, Billable, Inline Edit & Confirm Delete) --}}
                    <div x-show="(selectedTask?.time_entries || []).length > 0" class="space-y-2">
                        <template x-for="entry in (showTimeEntriesList ? (selectedTask?.time_entries || []) : (selectedTask?.time_entries || []).slice(0, 3))" :key="entry.id">
                            <div class="rounded-lg border border-line bg-white px-3 py-2 shadow-card">
                                {{-- Inline Edit Row --}}
                                <template x-if="editingTimeEntryId === entry.id">
                                    <form @submit.prevent="saveEditTimeEntry(entry)" class="space-y-2">
                                        <div class="grid grid-cols-12 gap-2 items-center">
                                            <input type="number" min="0" max="240" x-model.number="editingTimeForm.hours" placeholder="Hrs"
                                                class="col-span-3 sm:col-span-2 text-base sm:text-xs bg-surface-subtle border border-brand-500 rounded-md px-2 py-1 tabular-nums outline-none">
                                            <input type="number" min="0" max="59" x-model.number="editingTimeForm.minutes" placeholder="Min"
                                                class="col-span-3 sm:col-span-2 text-base sm:text-xs bg-surface-subtle border border-brand-500 rounded-md px-2 py-1 tabular-nums outline-none">
                                            <input type="text" x-model="editingTimeForm.description" placeholder="Work note…"
                                                class="col-span-6 sm:col-span-8 text-base sm:text-xs bg-surface-subtle border border-brand-500 rounded-md px-2.5 py-1 outline-none">
                                        </div>
                                        <div class="flex items-center justify-between gap-2">
                                            <label class="inline-flex items-center gap-1.5 text-2xs text-ink-secondary cursor-pointer">
                                                <input type="checkbox" x-model="editingTimeForm.is_billable" class="rounded border-line-strong text-brand-600">
                                                <span>Billable $</span>
                                            </label>
                                            <div class="flex items-center gap-1.5">
                                                <x-ui.button type="button" variant="secondary" size="xs" @click="cancelEditTimeEntry()">Cancel</x-ui.button>
                                                <x-ui.button type="submit" variant="primary" size="xs" x-bind:disabled="savingTimeEdit">
                                                    <span x-text="savingTimeEdit ? 'Saving…' : 'Save'"></span>
                                                </x-ui.button>
                                            </div>
                                        </div>
                                    </form>
                                </template>

                                {{-- Display Row --}}
                                <template x-if="editingTimeEntryId !== entry.id">
                                    <div class="group flex items-center justify-between gap-2 text-xs">
                                        <div class="flex items-center gap-2.5 min-w-0">
                                            <span class="w-6 h-6 rounded-full bg-brand-50 text-brand-600 border border-brand-200 text-[10px] font-semibold flex items-center justify-center shrink-0"
                                                x-text="userInitials(entry.user?.name || 'M')"></span>
                                            <div class="min-w-0">
                                                <div class="flex items-center gap-1.5 flex-wrap">
                                                    <span class="font-medium text-ink-primary truncate" x-text="entry.user?.name || 'Member'"></span>
                                                    <span class="text-ink-faint">·</span>
                                                    <span class="text-2xs text-ink-faint tabular-nums" x-text="formatMonthDay(entry.started_at)"></span>
                                                    <span x-show="entry.is_billable"
                                                        class="text-[10px] px-1.5 py-0.5 rounded bg-status-completeBg text-status-completeText font-semibold">$</span>
                                                </div>
                                                <div x-show="entry.description" class="text-2xs text-ink-muted truncate" x-text="entry.description"></div>
                                            </div>
                                        </div>

                                        <div class="flex items-center gap-2 shrink-0 tabular-nums">
                                            <span
                                                class="font-semibold"
                                                :class="entry.ended_at ? 'text-ink-primary' : 'text-brand-600 animate-pulse'"
                                                x-text="entry.ended_at ? formatHoursMinutes(entry.duration_seconds) : 'LIVE'"
                                            ></span>

                                            <template x-if="canModifyTimeEntry(entry) && confirmDeleteTimeEntryId !== entry.id">
                                                <div class="flex items-center gap-1 opacity-100 lg:opacity-0 lg:group-hover:opacity-100 transition">
                                                    <button
                                                        type="button"
                                                        data-time-entry-edit-btn
                                                        @click="startEditTimeEntry(entry)"
                                                        class="px-1.5 py-0.5 rounded text-2xs font-medium text-ink-muted hover:text-brand-600 hover:bg-brand-50 transition"
                                                    >Edit</button>
                                                    <button
                                                        type="button"
                                                        @click="confirmDeleteTimeEntryId = entry.id"
                                                        class="px-1.5 py-0.5 rounded text-2xs font-medium text-ink-muted hover:text-priority-urgent hover:bg-rose-50 transition"
                                                    >Delete</button>
                                                </div>
                                            </template>

                                            <template x-if="confirmDeleteTimeEntryId === entry.id">
                                                <div class="flex items-center gap-1">
                                                    <button
                                                        type="button"
                                                        @click="deleteTimeEntry(entry.id)"
                                                        :disabled="deletingTimeEntryId === entry.id"
                                                        class="px-2 py-0.5 rounded bg-priority-urgent text-white text-[10px] font-semibold hover:bg-rose-700 disabled:opacity-50"
                                                        x-text="deletingTimeEntryId === entry.id ? '…' : 'Confirm Delete?'"
                                                    ></button>
                                                    <button
                                                        type="button"
                                                        @click="confirmDeleteTimeEntryId = null"
                                                        class="px-1.5 py-0.5 rounded border border-line-strong text-[10px] text-ink-muted hover:bg-surface-hover"
                                                    >Cancel</button>
                                                </div>
                                            </template>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>

                {{-- Description (Details mobile tab + Desktop) --}}
                <div :class="taskModalTab === 'details' ? 'space-y-1.5' : 'hidden lg:block lg:space-y-1.5'">
                    <h4 class="text-13 font-semibold text-ink-primary">Description</h4>
                    <textarea
                        x-model="taskForm.description"
                        @blur="saveTaskModal()"
                        rows="3"
                        placeholder="Add context, requirements, or handoff notes…"
                        class="w-full text-base sm:text-13.5 text-ink-secondary leading-relaxed bg-transparent border border-transparent hover:border-line focus:border-brand-500 focus:bg-white rounded-lg p-2 -mx-2 outline-none resize-none transition"
                    ></textarea>
                </div>

                {{-- Subtasks (Strictly 1-Level — Mobile Subtasks Tab + Desktop) --}}
                <div
                    x-show="selectedTask && !selectedTask.parent_id"
                    :class="taskModalTab === 'subtasks' ? 'space-y-2' : 'hidden lg:block lg:space-y-2'"
                >
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2.5">
                            <h4 class="text-13 font-semibold text-ink-primary">Subtasks</h4>
                            <span
                                class="text-xs text-ink-faint tabular-nums"
                                x-text="`${subtaskStats(selectedTask).completed} of ${subtaskStats(selectedTask).total} complete`"
                            ></span>
                        </div>
                        <button
                            type="button"
                            @click="showSubtaskInlineAdd = !showSubtaskInlineAdd"
                            class="text-xs font-medium text-ink-muted hover:text-brand-600 transition"
                        >
                            + Add subtask
                        </button>
                    </div>

                    <div class="divide-y divide-line-subtle border-y border-line-subtle" x-show="(selectedTask?.subtasks || []).length > 0">
                        <template x-for="sub in (selectedTask?.subtasks || [])" :key="sub.id">
                            <div class="py-2.5 flex items-center justify-between gap-3 hover:bg-surface-subtle/60 px-1 rounded transition">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <button type="button" @click="cycleTaskStatus(sub); refreshSelectedTask()" class="shrink-0">
                                        <x-ui.status-icon type-expr="statusMap()[sub.status_id]?.type" />
                                    </button>
                                    <button
                                        type="button"
                                        @click="openTaskModal(sub.id)"
                                        class="text-13 truncate text-left transition"
                                        :class="statusMap()[sub.status_id]?.type === 'closed' ? 'text-ink-muted' : 'text-ink-primary font-medium hover:text-brand-600'"
                                        x-text="sub.title"
                                    ></button>
                                </div>
                                <span class="text-xs text-ink-faint shrink-0" x-text="primaryAssigneeName(sub)"></span>
                            </div>
                        </template>
                    </div>

                    <form x-show="showSubtaskInlineAdd" x-cloak @submit.prevent="addModalSubtask()" class="flex items-center gap-2 pt-1">
                        <input
                            type="text"
                            x-model="newSubtaskInput"
                            placeholder="New subtask title…"
                            class="flex-1 text-base sm:text-13 bg-white border border-line-strong rounded-lg px-3 py-1.5 outline-none focus:border-brand-500"
                        >
                        <x-ui.button type="submit" variant="primary" size="sm">Add</x-ui.button>
                    </form>
                </div>

                {{-- Compact Dependencies Manager (for Gantt View arrows) --}}
                <div
                    x-show="selectedTask && !selectedTask.parent_id && (showDependencyForm || (selectedTask?.dependencies || []).length > 0)"
                    x-cloak
                    :class="taskModalTab === 'subtasks' ? 'space-y-2' : 'hidden lg:block lg:space-y-2'"
                >
                    <div class="flex items-center justify-between">
                        <h4 class="text-13 font-semibold text-ink-primary">Dependencies</h4>
                        <button type="button" @click="showDependencyForm = !showDependencyForm"
                            class="text-xs font-medium text-ink-muted hover:text-brand-600">
                            + Link task
                        </button>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <template x-for="dep in (selectedTask?.dependencies || [])" :key="dep.id">
                            <span
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border text-xs"
                                :class="dep.type === 'waiting_on' && (dep.depends_on_task?.status?.type || 'open') !== 'closed'
                                    ? 'bg-amber-50 text-amber-800 border-amber-200'
                                    : 'bg-brand-50 text-brand-600 border-brand-200'"
                            >
                                <span class="font-semibold" x-text="dep.type === 'blocking' ? '→ Blocking' : '⇢ Waiting on'"></span>
                                <button type="button" @click="openTaskModal(dep.depends_on_task_id)" class="hover:underline font-medium"
                                    x-text="dep.depends_on_task?.title || ('TASK-' + dep.depends_on_task_id)"></button>
                                <span x-show="dep.depends_on_task?.status?.name"
                                    class="px-1.5 py-0.2 rounded bg-white/80 text-[10px] font-medium"
                                    x-text="dep.depends_on_task?.status?.name"></span>
                                <button type="button" @click="removeDependency(dep.id)" class="text-ink-faint hover:text-priority-urgent font-bold ml-0.5">×</button>
                            </span>
                        </template>
                    </div>

                    <form x-show="showDependencyForm" x-cloak @submit.prevent="addDependency()" class="flex flex-wrap gap-2">
                        <select x-model="newDep.type" class="text-xs rounded-lg border border-line-strong px-2.5 py-1.5 bg-white">
                            <option value="waiting_on">Waiting on</option>
                            <option value="blocking">Blocking</option>
                        </select>
                        <select x-model="newDep.depends_on_task_id" class="flex-1 text-xs rounded-lg border border-line-strong px-2.5 py-1.5 bg-white">
                            <option value="">Choose task…</option>
                            <template x-for="t in tasks.filter(x => x.id !== selectedTask?.id)" :key="t.id">
                                <option :value="t.id" x-text="t.title"></option>
                            </template>
                        </select>
                        <x-ui.button type="submit" variant="secondary" size="sm">Link</x-ui.button>
                    </form>
                </div>

                {{-- Attachments & Visual Proofing Cards (Details mobile tab + Desktop) --}}
                <div :class="taskModalTab === 'details' ? 'space-y-2.5' : 'hidden lg:block lg:space-y-2.5'">
                    <div class="flex items-center justify-between">
                        <h4 class="text-13 font-semibold text-ink-primary">Attachments &amp; proofing</h4>
                        <label class="cursor-pointer text-xs font-medium text-ink-muted hover:text-brand-600 transition">
                            <span x-text="uploadingAttachment ? 'Uploading…' : '+ Attach file'"></span>
                            <input x-ref="modalFileInput" type="file" @change="uploadAttachment($event)" class="hidden">
                        </label>
                    </div>

                    <div class="space-y-2">
                        <template x-for="att in (selectedTask?.attachments || [])" :key="att.id">
                            <div class="rounded-xl border border-line bg-white px-3.5 py-2.5 flex items-center justify-between gap-3 shadow-card">
                                <div class="flex items-center gap-3 min-w-0">
                                    <span class="w-9 h-9 rounded-lg bg-brand-50 text-brand-600 text-[10px] font-bold flex items-center justify-center shrink-0"
                                        x-text="att.is_pdf ? 'PDF' : (att.is_image ? 'IMG' : 'FILE')"></span>
                                    <div class="min-w-0">
                                        <div class="text-13 font-medium text-ink-primary truncate" x-text="att.file_name"></div>
                                        <div class="text-2xs text-ink-faint tabular-nums"
                                            x-text="`${formatFileSize(att.file_size)} · ${(att.pin_comments || []).length} pinned ${(att.pin_comments || []).length === 1 ? 'comment' : 'comments'}`"></div>
                                    </div>
                                </div>

                                <div class="flex items-center gap-2 shrink-0">
                                    <x-ui.button
                                        x-show="att.is_image || att.is_pdf"
                                        variant="secondary"
                                        size="sm"
                                        @click="openProofing(att, 1)"
                                    >
                                        <span>Open proofing</span>
                                        <span>↗</span>
                                    </x-ui.button>

                                    <a x-show="!att.is_image && !att.is_pdf" :href="att.url" target="_blank"
                                        class="px-2.5 py-1.5 rounded-lg border border-line-strong text-xs font-medium text-ink-secondary hover:bg-surface-subtle">
                                        Download
                                    </a>

                                    <button type="button" @click="deleteAttachment(att.id)"
                                        class="text-ink-faint hover:text-priority-urgent px-1 text-sm font-bold" title="Delete attachment">×</button>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

            {{-- RIGHT PANEL: Assigned Comments & Task Activity Timeline (Mobile Comments Tab + Desktop) --}}
            <div
                :class="taskModalTab === 'comments' ? 'flex' : 'hidden lg:flex'"
                class="lg:col-span-5 bg-surface-subtle/60 flex-col min-h-0 overflow-hidden"
            >
                {{-- Header Tabs + Unresolved Filter Dropdown --}}
                <div class="px-5 pt-4 pb-3 flex items-center justify-between gap-2 shrink-0 border-b border-line-subtle">
                    <div class="inline-flex items-center gap-1 bg-surface-muted p-0.5 rounded-lg text-xs font-medium">
                        <button
                            type="button"
                            @click="switchTaskRightTab('comments')"
                            class="px-2.5 py-1 rounded-md transition"
                            :class="taskRightTab === 'comments' ? 'bg-white text-ink-primary shadow-card' : 'text-ink-muted hover:text-ink-primary'"
                        >
                            <span>Assigned comments</span>
                        </button>
                        <button
                            type="button"
                            data-task-activity-tab
                            @click="switchTaskRightTab('activity')"
                            class="px-2.5 py-1 rounded-md transition"
                            :class="taskRightTab === 'activity' ? 'bg-white text-ink-primary shadow-card' : 'text-ink-muted hover:text-ink-primary'"
                        >
                            <span>Activity</span>
                        </button>
                    </div>

                    <select
                        x-show="taskRightTab === 'comments'"
                        x-model="commentFilter"
                        aria-label="Filter comments"
                        class="bg-white border border-line-strong rounded-lg px-2.5 py-1 text-xs font-medium text-ink-secondary shadow-card outline-none"
                    >
                        <option value="unresolved" x-text="`Unresolved ${unresolvedAssignedComments().length}`"></option>
                        <option value="all" x-text="`All ${(selectedTask?.comments || []).length}`"></option>
                        <option value="resolved">Resolved</option>
                    </select>
                </div>

                {{-- TAB 1: Assigned Comments --}}
                <div x-show="taskRightTab === 'comments'" class="flex-1 flex flex-col min-h-0 overflow-hidden">
                {{-- Soft Indigo Attention Banner --}}
                <div
                    x-show="unresolvedAssignedComments().length > 0"
                    class="mx-5 mt-3 mb-3 px-3.5 py-2 rounded-lg bg-brand-50 text-brand-600 text-xs font-medium shrink-0"
                    x-text="`${unresolvedAssignedComments().length} ${unresolvedAssignedComments().length === 1 ? 'comment needs' : 'comments need'} attention`"
                ></div>

                {{-- Comments Cards List --}}
                <div class="flex-1 overflow-y-auto shell-scroll px-5 pb-4 pt-2 space-y-3">
                    <template x-for="comment in filteredModalComments()" :key="comment.id">
                        <div class="bg-white border border-line rounded-xl p-4 shadow-card space-y-2.5">
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex items-center gap-1.5 min-w-0">
                                    <span class="text-13 font-semibold text-ink-primary truncate" x-text="comment.author?.name || 'Member'"></span>
                                    <span class="text-2xs text-ink-faint shrink-0" x-text="relativeTime(comment.created_at)"></span>
                                    <span x-show="comment.edited_at" class="text-[10px] text-ink-faint italic shrink-0">(edited)</span>
                                </div>

                                <button
                                    type="button"
                                    data-comment-edit-btn
                                    x-show="canEditComment(comment) && editingCommentId !== comment.id"
                                    @click="startEditComment(comment)"
                                    class="text-2xs font-medium text-ink-faint hover:text-brand-600 transition shrink-0"
                                >
                                    Edit
                                </button>
                            </div>

                            <template x-if="editingCommentId === comment.id">
                                <div class="space-y-2">
                                    <textarea
                                        x-model="editingCommentBody"
                                        @keydown.escape.prevent="cancelEditComment()"
                                        rows="3"
                                        class="w-full text-13 text-ink-primary bg-surface-subtle border border-brand-500 rounded-lg p-2.5 outline-none resize-none"
                                    ></textarea>
                                    <div class="flex items-center justify-end gap-1.5">
                                        <x-ui.button type="button" variant="secondary" size="xs" @click="cancelEditComment()">Cancel</x-ui.button>
                                        <x-ui.button type="button" variant="primary" size="xs" @click="saveEditComment(comment)" x-bind:disabled="savingCommentEdit">
                                            <span x-text="savingCommentEdit ? 'Saving…' : 'Save'"></span>
                                        </x-ui.button>
                                    </div>
                                </div>
                            </template>

                            <p x-show="editingCommentId !== comment.id" class="text-13 text-ink-secondary leading-relaxed whitespace-pre-wrap" x-text="comment.body"></p>

                            {{-- Proofing Pin Reference Link --}}
                            <div x-show="comment.attachment_id">
                                <button
                                    type="button"
                                    @click="jumpToCommentPin(comment)"
                                    class="inline-flex items-center gap-1.5 text-2xs font-medium text-brand-600 hover:underline"
                                >
                                    <span class="w-1.5 h-1.5 rounded-full bg-brand-600"></span>
                                    <span x-text="`${pinNumberForComment(comment) || ''} ${comment.attachment?.file_name || 'Attachment'}${comment.page_number ? ' · Page ' + comment.page_number : ''}`.trim()"></span>
                                </button>
                            </div>

                            {{-- Footer: Assignee + Resolve Button --}}
                            <div class="flex items-center justify-between gap-2 pt-1">
                                <span x-show="comment.assignee" class="text-xs text-ink-faint truncate"
                                    x-text="`→ ${comment.assignee?.name || ''}`"></span>
                                <span x-show="!comment.assignee" class="text-2xs text-ink-faint">General comment</span>

                                <button
                                    type="button"
                                    x-show="comment.assigned_to"
                                    @click="toggleResolveComment(comment.id)"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border text-xs font-medium transition"
                                    :class="comment.is_resolved
                                        ? 'border-status-completeBg bg-status-completeBg text-status-completeText hover:opacity-85'
                                        : 'border-line-strong bg-white text-ink-secondary hover:bg-surface-subtle'"
                                >
                                    <span x-show="!comment.is_resolved" class="w-3 h-3 rounded-full border border-ink-faint inline-block"></span>
                                    <span x-show="comment.is_resolved">✓</span>
                                    <span x-text="comment.is_resolved ? 'Resolved' : 'Resolve'"></span>
                                </button>
                            </div>
                        </div>
                    </template>

                    <div x-show="filteredModalComments().length === 0" class="py-10 text-center text-xs text-ink-faint">
                        <span x-text="commentFilter === 'unresolved' ? 'All assigned comments are resolved.' : 'No comments yet.'"></span>
                    </div>
                </div>

                {{-- Bottom Composer matching Page 5 --}}
                <form @submit.prevent="submitComment()" class="p-4 border-t border-line bg-white shrink-0">
                    <div class="border border-line-strong rounded-xl p-3 space-y-2.5 focus-within:border-brand-500 transition">
                        <textarea
                            x-model="newComment.body"
                            rows="2"
                            placeholder="Write a comment…"
                            class="w-full text-base sm:text-13 text-ink-primary placeholder:text-ink-faint outline-none resize-none bg-transparent"
                        ></textarea>

                        <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                            <div class="flex items-center gap-3 text-xs text-ink-faint">
                                <button type="button" @click="insertMention('comment')" class="hover:text-ink-primary transition">@ Mention</button>
                                <button type="button" @click="$refs.modalFileInput?.click()" class="hover:text-ink-primary transition">+ Attach</button>
                            </div>

                            <div class="flex items-center gap-2">
                                <select
                                    x-model="newComment.assigned_to"
                                    aria-label="Assign comment"
                                    class="bg-white border border-line-strong rounded-lg px-2.5 py-1.5 text-xs font-medium text-ink-secondary outline-none"
                                >
                                    <option value="">Assign ▾</option>
                                    <template x-for="m in members" :key="m.id">
                                        <option :value="m.id" x-text="m.name"></option>
                                    </template>
                                </select>

                                <x-ui.button type="submit" variant="primary" size="sm">
                                    Send
                                </x-ui.button>
                            </div>
                        </div>
                    </div>
                </form>
                </div>

                {{-- TAB 2: Compact Task Activity Timeline --}}
                <div x-show="taskRightTab === 'activity'" x-cloak class="flex-1 overflow-y-auto shell-scroll px-5 py-4 space-y-3">
                    <div x-show="loadingTaskActivity" class="py-10 text-center text-xs text-brand-600 animate-pulse">
                        Loading task activity…
                    </div>

                    <div x-show="!loadingTaskActivity && taskActivities.length > 0"
                        class="relative pl-5 space-y-3 before:content-[''] before:absolute before:left-[7px] before:top-2 before:bottom-2 before:w-px before:bg-line-strong">
                        <template x-for="log in taskActivities" :key="log.id">
                            <div class="relative bg-white border border-line rounded-xl p-3 shadow-card space-y-1.5">
                                <span class="absolute -left-[16px] top-4 w-2 h-2 rounded-full bg-brand-600 ring-4 ring-surface-subtle"></span>

                                <div class="flex items-center justify-between gap-2 text-2xs">
                                    <span class="font-semibold text-ink-primary truncate" x-text="activityActorName(log)"></span>
                                    <span class="text-ink-faint tabular-nums shrink-0" x-text="activityRelativeTime(log.created_at)"></span>
                                </div>

                                <p class="text-xs text-ink-secondary leading-relaxed">
                                    <span x-text="activityActionPhrase(log)"></span>
                                    <span class="font-medium text-ink-primary ml-1" x-text="log.subject_title"></span>
                                </p>

                                <div x-show="log.event === 'status_changed' && log.properties?.old && log.properties?.new"
                                    class="flex items-center gap-1.5 pt-0.5">
                                    <span class="px-1.5 py-0.5 rounded border text-[10px] font-medium"
                                        :class="activityStatusPillClass(log.properties?.old?.type)"
                                        x-text="log.properties?.old?.name"></span>
                                    <span class="text-2xs text-ink-faint">→</span>
                                    <span class="px-1.5 py-0.5 rounded border text-[10px] font-medium"
                                        :class="activityStatusPillClass(log.properties?.new?.type)"
                                        x-text="log.properties?.new?.name"></span>
                                </div>

                                <p x-show="log.properties?.excerpt"
                                    class="text-2xs text-ink-muted italic truncate"
                                    x-text="`“${log.properties.excerpt}”`"></p>
                            </div>
                        </template>
                    </div>

                    <div x-show="!loadingTaskActivity && taskActivities.length === 0" class="py-10 text-center text-xs text-ink-faint">
                        No activity logged for this task yet.
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
