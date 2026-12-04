{{-- VIEW 2: KANBAN BOARD VIEW (Snap-Swipe Mobile / Multi-Column Desktop design.pdf Page 2) --}}
<div data-view-board x-show="activeListId && activeView === 'board'" x-cloak class="flex-1 overflow-x-auto overflow-y-auto snap-x snap-mandatory md:snap-none no-scrollbar bg-white px-4 md:px-7 pb-8 pt-2">
    <div class="flex gap-3.5 md:gap-5 items-start min-h-[calc(100vh-250px)] w-max md:w-auto">
        <template x-for="status in statuses" :key="status.id">
            <section class="w-[85vw] sm:w-80 md:w-[310px] shrink-0 snap-center md:snap-align-none bg-surface-subtle rounded-xl border border-line/80 p-3 flex flex-col">
                {{-- Column Header --}}
                <div class="px-1 pb-3 flex items-center justify-between">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0" :style="`background-color: ${statusDotColor(status)}`"></span>
                        <h3 class="text-13 font-semibold text-ink-primary truncate" x-text="status.name"></h3>
                        <span class="text-xs text-ink-faint tabular-nums" x-text="tasksByStatus(status.id).length"></span>
                    </div>
                    <div class="flex items-center gap-0.5 text-ink-faint">
                        <button
                            type="button"
                            @click="triggerQuickAdd(status.id)"
                            title="Add task to column"
                            class="w-6 h-6 rounded hover:bg-surface-hover hover:text-ink-primary flex items-center justify-center text-sm transition"
                        >+</button>
                        <button
                            type="button"
                            @click="showListSettingsModal = true"
                            title="Manage statuses"
                            class="w-6 h-6 rounded hover:bg-surface-hover hover:text-ink-primary flex items-center justify-center text-xs transition"
                        >···</button>
                    </div>
                </div>

                {{-- Draggable Cards Container (SortableJS -> PATCH /tasks/{task}/move) --}}
                <div
                    :data-kanban-column="status.id"
                    :data-status-id="status.id"
                    class="space-y-3 min-h-[64px]"
                >
                    <template x-for="task in tasksByStatus(status.id)" :key="task.id">
                        <article
                            :data-task-card="task.id"
                            :data-task-id="task.id"
                            @click="openTaskModal(task.id)"
                            class="bg-white rounded-card p-3.5 shadow-card border transition cursor-pointer space-y-2.5"
                            :class="isTimerRunningForTask(task.id)
                                ? 'border-brand-500/80 ring-1 ring-brand-200'
                                : 'border-line hover:border-line-strong'"
                        >
                            {{-- Top Row: Tag Pill + Blocked Badge + Priority Label --}}
                            <div class="flex items-center justify-between gap-2 min-h-[20px]">
                                <div class="flex flex-wrap items-center gap-1.5 min-w-0">
                                    <span
                                        x-show="primaryDropdownTag(task)"
                                        class="inline-flex items-center px-2 py-0.5 rounded-md text-2xs font-medium"
                                        :class="customTagClass(primaryDropdownTag(task))"
                                        x-text="primaryDropdownTag(task)"
                                    ></span>
                                    <span
                                        x-show="task.is_blocked"
                                        x-cloak
                                        :title="blockedTooltip(task)"
                                        class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md border border-amber-200 bg-amber-50 text-amber-700 text-[10.5px] font-medium"
                                    >
                                        <svg class="w-3 h-3 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" />
                                        </svg>
                                        <span x-text="`Waiting on ${task.blocking_tasks_count || 1} ${(task.blocking_tasks_count || 1) === 1 ? 'task' : 'tasks'}`"></span>
                                    </span>
                                </div>
                                <span
                                    x-show="task.priority"
                                    class="text-2xs shrink-0"
                                    :class="priorityTextClass(task.priority)"
                                    x-text="priorityLabel(task.priority)"
                                ></span>
                            </div>

                            {{-- Title + Inline Timer Button --}}
                            <div class="flex items-start justify-between gap-2">
                                <h4 class="text-13.5 font-semibold text-ink-primary leading-snug" x-text="task.title"></h4>
                                <button
                                    type="button"
                                    @click.stop="isTimerRunningForTask(task.id) ? stopTimer(task.id) : startTimer(task.id)"
                                    :title="isTimerRunningForTask(task.id) ? 'Stop timer' : 'Start timer'"
                                    class="min-w-[40px] min-h-[40px] md:min-w-0 md:min-h-0 md:w-6 md:h-6 rounded-lg md:rounded-md inline-flex items-center justify-center shrink-0 transition"
                                    :class="isTimerRunningForTask(task.id) ? 'bg-brand-50 text-brand-600' : 'text-ink-faint hover:text-brand-600 hover:bg-surface-hover'"
                                >
                                    <span x-show="isTimerRunningForTask(task.id)" class="w-2.5 h-2.5 rounded-[2px] border-[1.75px] border-brand-600"></span>
                                    <svg x-show="!isTimerRunningForTask(task.id)" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5.25 5.653c0-.856.917-1.398 1.667-.986l11.54 6.347a1.125 1.125 0 0 1 0 1.972l-11.54 6.347a1.125 1.125 0 0 1-1.667-.986V5.653Z" />
                                    </svg>
                                </button>
                            </div>

                            {{-- Bottom Meta Row: Assignee | Due Date, Subtask Ratio, Comments --}}
                            <div class="flex items-center justify-between gap-2 pt-1 text-2xs text-ink-faint">
                                <span class="truncate text-ink-muted" x-text="primaryAssigneeName(task)"></span>

                                <div class="flex items-center gap-2.5 shrink-0 tabular-nums">
                                    <span x-show="task.due_date" x-text="formatMonthDay(task.due_date)"></span>

                                    <span x-show="subtaskStats(task).total > 0" class="inline-flex items-center gap-0.5">
                                        <span>↳</span>
                                        <span x-text="`${subtaskStats(task).completed}/${subtaskStats(task).total}`"></span>
                                    </span>

                                    <span
                                        x-show="(task.comments_count || 0) > 0"
                                        class="inline-flex items-center gap-0.5"
                                        :class="(task.unresolved_comments_count || 0) > 0 ? 'text-brand-600 font-medium' : ''"
                                    >
                                        <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M8.625 12a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0H8.25m4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0H12m4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0h-.375M21 12c0 4.556-4.03 8.25-9 8.25a9.764 9.764 0 0 1-2.555-.337A5.972 5.972 0 0 1 5.41 20.97a5.969 5.969 0 0 1-.474-.065 4.48 4.48 0 0 0 .978-2.025c.09-.457-.133-.901-.467-1.226C3.93 16.178 3 14.189 3 12c0-4.556 4.03-8.25 9-8.25s9 3.694 9 8.25Z" />
                                        </svg>
                                        <span x-text="task.comments_count"></span>
                                    </span>
                                </div>
                            </div>

                            {{-- Subtask Progress Track (shown on active timer card or cards with partial progress) --}}
                            <div
                                x-show="isTimerRunningForTask(task.id) && subtaskStats(task).total > 0"
                                class="h-0.5 w-full bg-line-subtle rounded-full overflow-hidden"
                            >
                                <div
                                    class="h-full bg-brand-600 rounded-full transition-all duration-300"
                                    :style="`width: ${subtaskStats(task).percent}%`"
                                ></div>
                            </div>
                        </article>
                    </template>
                </div>

                {{-- Column Inline Quick-Add Form / Button --}}
                <div class="pt-3">
                    <form
                        x-show="Number(inlineAddStatusId) === Number(status.id)"
                        x-cloak
                        @submit.prevent="quickCreateTask(status.id)"
                        class="space-y-2"
                    >
                        <input
                            type="text"
                            :data-quick-add-input="status.id"
                            x-model="quickTaskTitle[status.id]"
                            @keydown.escape="inlineAddStatusId = null"
                            placeholder="Task title…"
                            class="w-full text-base md:text-xs bg-white border border-brand-200 rounded-lg px-3 py-2 text-ink-primary placeholder:text-ink-faint focus:border-brand-600 outline-none shadow-card"
                        >
                        <div class="flex items-center gap-1.5">
                            <x-ui.button type="submit" variant="primary" size="xs">Add</x-ui.button>
                            <x-ui.button type="button" variant="ghost" size="xs" @click="inlineAddStatusId = null">Cancel</x-ui.button>
                        </div>
                    </form>

                    <button
                        type="button"
                        x-show="Number(inlineAddStatusId) !== Number(status.id)"
                        @click="triggerQuickAdd(status.id)"
                        class="w-full text-left px-1 py-1 text-xs font-medium text-ink-muted hover:text-ink-primary transition flex items-center gap-1.5"
                    >
                        <span>+</span>
                        <span>Add task</span>
                    </button>
                </div>
            </section>
        </template>
    </div>
</div>
