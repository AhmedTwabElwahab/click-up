{{-- VIEW 1: LIST VIEW (Pixel-Accurate Translation of design.pdf Page 1) --}}
<div data-view-list x-show="activeListId && activeView === 'list'" x-cloak class="flex-1 overflow-auto bg-white">
    <div class="min-w-[820px]">
        {{-- Sticky Table Column Header --}}
        <div class="sticky top-0 z-10 bg-surface-subtle border-y border-line px-7 py-2.5 flex items-center gap-4 text-2xs font-medium text-ink-faint">
            <div class="flex-1 min-w-[260px]">Task name</div>
            <div class="w-32 shrink-0">Assignee</div>
            <div class="w-20 shrink-0">Due date</div>
            <div class="w-20 shrink-0">Priority</div>
            <template x-for="field in customFields" :key="'hdr-' + field.id">
                <div class="w-28 shrink-0 truncate" x-text="field.type === 'dropdown' ? field.name + ' ▾' : field.name"></div>
            </template>
            <div class="w-20 shrink-0">Comments</div>
            <div class="w-16 shrink-0 text-right">Timer</div>
        </div>

        {{-- Status / Priority Groups --}}
        <template x-for="group in listGroups()" :key="group.key">
            <div>
                {{-- Group Header Row --}}
                <div class="px-7 py-2.5 border-b border-line-subtle bg-white flex items-center justify-between">
                    <div class="flex items-center gap-2.5">
                        <button
                            type="button"
                            @click="toggleGroupCollapse(group.key)"
                            class="w-5 h-5 rounded flex items-center justify-center text-ink-faint hover:text-ink-primary hover:bg-surface-hover transition"
                        >
                            <svg class="w-3.5 h-3.5 transition-transform" :class="collapsedGroups[group.key] ? '-rotate-90' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m19 9-7 7-7-7" />
                            </svg>
                        </button>

                        <span class="px-2.5 py-0.5 rounded-md text-xs font-medium" :class="group.pillClass" x-text="group.label"></span>
                        <span class="text-xs text-ink-faint tabular-nums" x-text="group.tasks.length"></span>

                        <button
                            type="button"
                            x-show="group.statusId"
                            @click="triggerQuickAdd(group.statusId)"
                            title="Add task to this group"
                            class="w-5 h-5 rounded flex items-center justify-center text-ink-faint hover:text-ink-primary hover:bg-surface-hover transition text-sm leading-none"
                        >
                            +
                        </button>
                    </div>
                </div>

                {{-- Group Task Rows (SortableJS drag-and-drop when grouped by status) --}}
                <div
                    x-show="!collapsedGroups[group.key]"
                    :data-list-group="group.statusId || ''"
                    :data-status-id="group.statusId || ''"
                    class="divide-y divide-line-subtle min-h-[4px]"
                >
                    <template x-for="task in group.tasks" :key="task.id">
                        <div :data-task-row="task.id" :data-task-id="task.id" class="bg-white">
                            {{-- Top-Level Task Row --}}
                            <div class="group px-7 py-2.5 flex items-center gap-4 hover:bg-surface-subtle/80 transition">
                                {{-- Task Name + Status Circle + Subtask Ratio --}}
                                <div class="flex-1 min-w-[260px] flex items-center gap-2.5 pr-2">
                                    <span
                                        x-show="groupBy === 'status'"
                                        class="drag-handle cursor-grab opacity-0 group-hover:opacity-100 text-ink-faint hover:text-ink-secondary text-xs select-none -ml-4 w-3 shrink-0 transition"
                                        title="Drag to reorder or change status"
                                    >⋮⋮</span>

                                    <button
                                        type="button"
                                        @click.stop="cycleTaskStatus(task)"
                                        title="Cycle status"
                                        class="hover:scale-110 transition shrink-0"
                                    >
                                        <x-ui.status-icon type-expr="statusMap()[task.status_id]?.type" />
                                    </button>

                                    <button
                                        type="button"
                                        @click="openTaskModal(task.id)"
                                        class="text-13.5 font-medium text-ink-primary hover:text-brand-600 truncate text-left transition"
                                        x-text="task.title"
                                    ></button>

                                    {{-- Subtask Progress Toggle (e.g. 2/4) --}}
                                    <button
                                        type="button"
                                        x-show="subtaskStats(task).total > 0"
                                        @click.stop="expandedTasks[task.id] = !expandedTasks[task.id]"
                                        class="text-xs text-ink-faint hover:text-brand-600 tabular-nums shrink-0 px-1.5 py-0.5 rounded hover:bg-brand-50 transition"
                                        :title="expandedTasks[task.id] ? 'Collapse subtasks' : 'Expand subtasks'"
                                        x-text="`${subtaskStats(task).completed}/${subtaskStats(task).total}`"
                                    ></button>

                                    {{-- Subtle quick-expand subtask trigger on hover when 0 subtasks --}}
                                    <button
                                        type="button"
                                        x-show="subtaskStats(task).total === 0"
                                        @click.stop="expandedTasks[task.id] = !expandedTasks[task.id]"
                                        class="opacity-0 group-hover:opacity-100 text-2xs text-ink-faint hover:text-brand-600 px-1.5 py-0.5 rounded hover:bg-surface-hover transition shrink-0"
                                    >
                                        + sub
                                    </button>
                                </div>

                                {{-- Assignee --}}
                                <div class="w-32 shrink-0 text-13 text-ink-secondary truncate" x-text="primaryAssigneeName(task)"></div>

                                {{-- Due Date (e.g. Dec 10) --}}
                                <div class="w-20 shrink-0 text-13 text-ink-muted tabular-nums" x-text="formatMonthDay(task.due_date)"></div>

                                {{-- Priority (semantic text) --}}
                                <div class="w-20 shrink-0 text-xs" :class="priorityTextClass(task.priority)" x-text="priorityLabel(task.priority)"></div>

                                {{-- Dynamic Custom Fields (Type, Effort, etc.) --}}
                                <template x-for="field in customFields" :key="`cf-${task.id}-${field.id}`">
                                    <div class="w-28 shrink-0 truncate">
                                        <template x-if="field.type === 'dropdown' && getFieldValue(task, field.id)">
                                            <span
                                                class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-medium"
                                                :class="customTagClass(getFieldValue(task, field.id))"
                                                x-text="getFieldValue(task, field.id)"
                                            ></span>
                                        </template>
                                        <template x-if="field.type !== 'dropdown' || !getFieldValue(task, field.id)">
                                            <span
                                                class="text-13 text-ink-secondary tabular-nums"
                                                x-text="getFieldValue(task, field.id) ? (field.type === 'currency' ? '$' + getFieldValue(task, field.id) : getFieldValue(task, field.id)) : '—'"
                                            ></span>
                                        </template>
                                    </div>
                                </template>

                                {{-- Comments Count --}}
                                <div class="w-20 shrink-0 flex items-center gap-1.5 text-xs">
                                    <template x-if="(task.comments_count || 0) > 0">
                                        <button
                                            type="button"
                                            @click="openTaskModal(task.id)"
                                            class="inline-flex items-center gap-1 tabular-nums transition"
                                            :class="(task.unresolved_comments_count || 0) > 0 ? 'text-brand-600 font-medium' : 'text-ink-muted hover:text-ink-primary'"
                                            :title="(task.unresolved_comments_count || 0) > 0 ? `${task.unresolved_comments_count} unresolved assigned comments` : `${task.comments_count} comments`"
                                        >
                                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M8.625 12a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0H8.25m4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0H12m4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0h-.375M21 12c0 4.556-4.03 8.25-9 8.25a9.764 9.764 0 0 1-2.555-.337A5.972 5.972 0 0 1 5.41 20.97a5.969 5.969 0 0 1-.474-.065 4.48 4.48 0 0 0 .978-2.025c.09-.457-.133-.901-.467-1.226C3.93 16.178 3 14.189 3 12c0-4.556 4.03-8.25 9-8.25s9 3.694 9 8.25Z" />
                                            </svg>
                                            <span x-text="task.comments_count"></span>
                                        </button>
                                    </template>
                                    <template x-if="!(task.comments_count || 0)">
                                        <span class="text-ink-faint">—</span>
                                    </template>
                                </div>

                                {{-- Timer Quick Play / Stop --}}
                                <div class="w-16 shrink-0 flex items-center justify-end">
                                    <button
                                        type="button"
                                        @click.stop="isTimerRunningForTask(task.id) ? stopTimer(task.id) : startTimer(task.id)"
                                        :title="isTimerRunningForTask(task.id) ? 'Stop timer' : 'Start live timer'"
                                        class="w-7 h-7 rounded-md inline-flex items-center justify-center transition"
                                        :class="isTimerRunningForTask(task.id) ? 'bg-brand-50 text-brand-600' : 'text-ink-faint hover:text-brand-600 hover:bg-surface-hover'"
                                    >
                                        <span x-show="isTimerRunningForTask(task.id)" class="w-2.5 h-2.5 rounded-[2px] border-[1.75px] border-brand-600"></span>
                                        <svg x-show="!isTimerRunningForTask(task.id)" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5.25 5.653c0-.856.917-1.398 1.667-.986l11.54 6.347a1.125 1.125 0 0 1 0 1.972l-11.54 6.347a1.125 1.125 0 0 1-1.667-.986V5.653Z" />
                                        </svg>
                                    </button>
                                </div>
                            </div>

                            {{-- Expandable 1-Level Subtasks --}}
                            <div x-show="expandedTasks[task.id]" x-cloak class="bg-surface-subtle/40 border-t border-line-subtle divide-y divide-line-subtle">
                                <template x-for="sub in (task.subtasks || [])" :key="sub.id">
                                    <div class="px-7 py-2 flex items-center gap-4 hover:bg-surface-subtle transition">
                                        <div class="flex-1 min-w-[260px] flex items-center gap-2 pl-6 pr-2">
                                            <span class="text-ink-faint text-xs select-none shrink-0">↳</span>
                                            <button
                                                type="button"
                                                @click.stop="cycleTaskStatus(sub)"
                                                title="Cycle subtask status"
                                                class="hover:scale-110 transition shrink-0"
                                            >
                                                <x-ui.status-icon type-expr="statusMap()[sub.status_id]?.type" />
                                            </button>
                                            <button
                                                type="button"
                                                @click="openTaskModal(sub.id)"
                                                class="text-13 text-ink-secondary hover:text-brand-600 truncate text-left transition"
                                                x-text="sub.title"
                                            ></button>
                                        </div>

                                        <div class="w-32 shrink-0 text-13 text-ink-muted truncate" x-text="primaryAssigneeName(sub)"></div>
                                        <div class="w-20 shrink-0 text-13 text-ink-muted tabular-nums" x-text="formatMonthDay(sub.due_date)"></div>
                                        <div class="w-20 shrink-0 text-xs" :class="priorityTextClass(sub.priority)" x-text="priorityLabel(sub.priority)"></div>

                                        <template x-for="field in customFields" :key="`subcf-${sub.id}-${field.id}`">
                                            <div class="w-28 shrink-0 truncate">
                                                <template x-if="field.type === 'dropdown' && getFieldValue(sub, field.id)">
                                                    <span
                                                        class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-medium"
                                                        :class="customTagClass(getFieldValue(sub, field.id))"
                                                        x-text="getFieldValue(sub, field.id)"
                                                    ></span>
                                                </template>
                                                <template x-if="field.type !== 'dropdown' || !getFieldValue(sub, field.id)">
                                                    <span
                                                        class="text-13 text-ink-muted tabular-nums"
                                                        x-text="getFieldValue(sub, field.id) || '—'"
                                                    ></span>
                                                </template>
                                            </div>
                                        </template>

                                        <div class="w-20 shrink-0 text-xs text-ink-muted tabular-nums">
                                            <span x-show="(sub.comments_count || 0) > 0" class="inline-flex items-center gap-1">
                                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8.625 12a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0H8.25m4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0H12m4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0h-.375M21 12c0 4.556-4.03 8.25-9 8.25a9.764 9.764 0 0 1-2.555-.337A5.972 5.972 0 0 1 5.41 20.97a5.969 5.969 0 0 1-.474-.065 4.48 4.48 0 0 0 .978-2.025c.09-.457-.133-.901-.467-1.226C3.93 16.178 3 14.189 3 12c0-4.556 4.03-8.25 9-8.25s9 3.694 9 8.25Z" />
                                                </svg>
                                                <span x-text="sub.comments_count"></span>
                                            </span>
                                            <span x-show="!(sub.comments_count || 0)" class="text-ink-faint">—</span>
                                        </div>

                                        <div class="w-16 shrink-0 flex items-center justify-end">
                                            <button
                                                type="button"
                                                @click.stop="isTimerRunningForTask(sub.id) ? stopTimer(sub.id) : startTimer(sub.id)"
                                                class="w-7 h-7 rounded-md inline-flex items-center justify-center transition"
                                                :class="isTimerRunningForTask(sub.id) ? 'bg-brand-50 text-brand-600' : 'text-ink-faint hover:text-brand-600 hover:bg-surface-hover'"
                                            >
                                                <span x-show="isTimerRunningForTask(sub.id)" class="w-2.5 h-2.5 rounded-[2px] border-[1.75px] border-brand-600"></span>
                                                <svg x-show="!isTimerRunningForTask(sub.id)" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5.25 5.653c0-.856.917-1.398 1.667-.986l11.54 6.347a1.125 1.125 0 0 1 0 1.972l-11.54 6.347a1.125 1.125 0 0 1-1.667-.986V5.653Z" />
                                                </svg>
                                            </button>
                                        </div>
                                    </div>
                                </template>

                                {{-- Inline 1-Level Subtask Composer --}}
                                <form @submit.prevent="quickCreateSubtask(task.id)" class="px-7 py-2 flex items-center gap-2 pl-[54px]">
                                    <input
                                        type="text"
                                        x-model="quickSubtaskTitle[task.id]"
                                        placeholder="+ Add subtask…"
                                        class="flex-1 max-w-md text-xs bg-white border border-line-strong rounded-md px-2.5 py-1.5 text-ink-primary placeholder:text-ink-faint focus:border-brand-500 outline-none"
                                    >
                                    <x-ui.button type="submit" variant="secondary" size="xs">Add</x-ui.button>
                                </form>
                            </div>
                        </div>
                    </template>
                </div>

                {{-- Inline Quick-Add Row inside this Status Group --}}
                <form
                    x-show="group.statusId && Number(inlineAddStatusId) === Number(group.statusId)"
                    x-cloak
                    @submit.prevent="quickCreateTask(group.statusId)"
                    class="px-7 py-2.5 bg-brand-50/40 border-b border-line flex items-center gap-2.5"
                >
                    <input
                        type="text"
                        :data-quick-add-input="group.statusId"
                        x-model="quickTaskTitle[group.statusId]"
                        @keydown.escape="inlineAddStatusId = null"
                        :placeholder="`Task title in ${group.label}…`"
                        class="flex-1 max-w-lg text-13 bg-white border border-brand-200 rounded-lg px-3 py-1.5 text-ink-primary placeholder:text-ink-faint focus:border-brand-600 focus:ring-2 focus:ring-brand-500/20 outline-none"
                    >
                    <x-ui.button type="submit" variant="primary" size="sm">Create</x-ui.button>
                    <x-ui.button type="button" variant="ghost" size="sm" @click="inlineAddStatusId = null">Cancel</x-ui.button>
                </form>
            </div>
        </template>

        {{-- Bottom + Add task trigger matching Page 1 --}}
        <div class="px-7 py-3">
            <button
                type="button"
                @click="triggerQuickAdd(statuses[0]?.id)"
                class="inline-flex items-center gap-1.5 text-13 text-ink-muted hover:text-ink-primary font-medium transition"
            >
                <span>+</span>
                <span>Add task</span>
            </button>
        </div>
    </div>
</div>
