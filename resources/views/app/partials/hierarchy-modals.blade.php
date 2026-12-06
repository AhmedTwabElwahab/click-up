{{-- Create Workspace Modal --}}
<div x-show="showNewWorkspaceModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-3 sm:p-4">
    <form @submit.prevent="createWorkspace()" @click.outside="showNewWorkspaceModal = false"
        class="bg-white rounded-2xl shadow-xl w-[95vw] sm:w-full max-w-sm p-5 sm:p-6 space-y-4">
        <h3 class="text-base font-bold text-slate-900">New Workspace</h3>
        <input type="text" x-model="newWorkspaceName" required placeholder="Workspace name"
            class="w-full text-base sm:text-sm rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-indigo-500">
        <div class="flex justify-end gap-2">
            <button type="button" @click="showNewWorkspaceModal = false" class="px-3 py-1.5 text-xs font-semibold text-slate-600">Cancel</button>
            <button type="submit" class="px-4 py-1.5 rounded-lg bg-indigo-600 text-white text-xs font-semibold">Create</button>
        </div>
    </form>
</div>

{{-- Create Space Modal --}}
<div x-show="showNewSpaceModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-3 sm:p-4">
    <form @submit.prevent="createSpace()" @click.outside="showNewSpaceModal = false"
        class="bg-white rounded-2xl shadow-xl w-[95vw] sm:w-full max-w-sm p-5 sm:p-6 space-y-4">
        <h3 class="text-base font-bold text-slate-900">New Space</h3>
        <div class="space-y-3">
            <input type="text" x-model="newSpace.name" required placeholder="Space name (e.g. Engineering)"
                class="w-full text-base sm:text-sm rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-indigo-500">
            <div class="flex items-center gap-3">
                <label class="text-xs font-semibold text-slate-600">Color</label>
                <input type="color" x-model="newSpace.color" class="w-9 h-9 rounded cursor-pointer border-0">
            </div>
        </div>
        <div class="flex justify-end gap-2">
            <button type="button" @click="showNewSpaceModal = false" class="px-3 py-1.5 text-xs font-semibold text-slate-600">Cancel</button>
            <button type="submit" class="px-4 py-1.5 rounded-lg bg-indigo-600 text-white text-xs font-semibold">Create Space</button>
        </div>
    </form>
</div>

{{-- Create Folder Modal --}}
<div x-show="showNewFolderModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-3 sm:p-4">
    <form @submit.prevent="createFolder()" @click.outside="showNewFolderModal = false"
        class="bg-white rounded-2xl shadow-xl w-[95vw] sm:w-full max-w-sm p-5 sm:p-6 space-y-4">
        <h3 class="text-base font-bold text-slate-900">New Folder</h3>
        <input type="text" x-model="newFolder.name" required placeholder="Folder name"
            class="w-full text-base sm:text-sm rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-indigo-500">
        <div class="flex justify-end gap-2">
            <button type="button" @click="showNewFolderModal = false" class="px-3 py-1.5 text-xs font-semibold text-slate-600">Cancel</button>
            <button type="submit" class="px-4 py-1.5 rounded-lg bg-indigo-600 text-white text-xs font-semibold">Create Folder</button>
        </div>
    </form>
</div>

{{-- Create TaskList Modal --}}
<div x-show="showNewListModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-3 sm:p-4">
    <form @submit.prevent="createTaskList()" @click.outside="showNewListModal = false"
        class="bg-white rounded-2xl shadow-xl w-[95vw] sm:w-full max-w-sm p-5 sm:p-6 space-y-4">
        <h3 class="text-base font-bold text-slate-900">New List</h3>
        <input type="text" x-model="newList.name" required placeholder="List name (e.g. Q1 Roadmap)"
            class="w-full text-base sm:text-sm rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-indigo-500">
        <div class="flex justify-end gap-2">
            <button type="button" @click="showNewListModal = false" class="px-3 py-1.5 text-xs font-semibold text-slate-600">Cancel</button>
            <button type="submit" class="px-4 py-1.5 rounded-lg bg-indigo-600 text-white text-xs font-semibold">Create List</button>
        </div>
    </form>
</div>

{{-- List Settings Modal: Statuses, Custom Fields & Workflow Automations (When -> Then) --}}
<div x-show="showListSettingsModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-3 sm:p-4">
    <div @click.outside="showListSettingsModal = false"
        class="bg-white rounded-2xl shadow-2xl w-[95vw] sm:w-full max-w-2xl max-h-[88dvh] overflow-y-auto p-5 sm:p-6 space-y-5">
        <div class="flex items-center justify-between border-b border-slate-200 pb-3 gap-3">
            <div class="min-w-0">
                <h3 class="text-base font-bold text-slate-900 truncate" x-text="'List Configuration: ' + (activeList?.name || '')"></h3>
                <div class="mt-2 inline-flex items-center gap-1 bg-slate-100 p-0.5 rounded-lg text-xs font-medium">
                    <button
                        type="button"
                        @click="listSettingsTab = 'structure'"
                        class="px-3 py-1 rounded-md transition"
                        :class="listSettingsTab === 'structure' ? 'bg-white text-slate-900 shadow-card' : 'text-slate-500 hover:text-slate-900'"
                    >
                        Statuses &amp; Fields
                    </button>
                    <button
                        type="button"
                        @click="openListSettings('automations')"
                        class="px-3 py-1 rounded-md inline-flex items-center gap-1.5 transition"
                        :class="listSettingsTab === 'automations' ? 'bg-white text-[#4F46E5] shadow-card font-semibold' : 'text-slate-500 hover:text-slate-900'"
                    >
                        <span>⚡ Automations</span>
                        <span x-show="automations.length > 0" class="px-1.5 py-0.2 rounded-full bg-indigo-50 text-[#4F46E5] text-[10px] font-semibold tabular-nums"
                            x-text="automations.length"></span>
                    </button>
                </div>
            </div>
            <button type="button" @click="showListSettingsModal = false" class="text-slate-400 hover:text-slate-700 font-bold self-start">✕</button>
        </div>

        {{-- TAB 1: Statuses & Custom Fields --}}
        <div x-show="listSettingsTab === 'structure'" class="space-y-6">
            {{-- Statuses --}}
            <div class="space-y-3">
                <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500">Statuses (List-Level)</h4>
                <div class="space-y-1.5">
                    <template x-for="st in statuses" :key="st.id">
                        <div class="flex items-center justify-between px-3 py-2 rounded-lg border border-slate-200 text-xs">
                            <div class="flex items-center gap-2">
                                <span class="w-3 h-3 rounded-full" :style="`background-color: ${st.color}`"></span>
                                <span class="font-semibold text-slate-800" x-text="st.name"></span>
                                <span class="text-[10px] px-1.5 py-0.5 rounded bg-slate-100 text-slate-500" x-text="st.type"></span>
                            </div>
                            <button type="button" @click="deleteStatus(st.id)" class="text-rose-500 hover:underline font-semibold">Delete</button>
                        </div>
                    </template>
                </div>
                <form @submit.prevent="addStatus()" class="flex flex-wrap gap-2">
                    <input type="text" x-model="newStatus.name" required placeholder="Status name"
                        class="flex-1 text-base sm:text-xs rounded-lg border border-slate-300 px-3 py-1.5">
                    <input type="color" x-model="newStatus.color" class="w-9 h-8 rounded border border-slate-300">
                    <select x-model="newStatus.type" class="text-base sm:text-xs rounded-lg border border-slate-300 px-2 py-1.5">
                        <option value="open">Open</option>
                        <option value="in_progress">In Progress</option>
                        <option value="closed">Closed</option>
                    </select>
                    <button type="submit" class="px-3 py-1.5 rounded-lg bg-indigo-600 text-white text-xs font-semibold">Add Status</button>
                </form>
            </div>

            {{-- Custom Fields --}}
            <div class="space-y-3 pt-4 border-t border-slate-200">
                <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500">Custom Fields (List-Level)</h4>
                <div class="space-y-1.5">
                    <template x-for="field in customFields" :key="field.id">
                        <div class="flex items-center justify-between px-3 py-2 rounded-lg border border-slate-200 text-xs">
                            <div>
                                <span class="font-semibold text-slate-800" x-text="field.name"></span>
                                <span class="ml-2 text-[10px] px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 uppercase" x-text="field.type"></span>
                                <span x-show="field.options?.length" class="ml-2 text-slate-400" x-text="field.options.join(', ')"></span>
                            </div>
                            <button type="button" @click="deleteCustomField(field.id)" class="text-rose-500 hover:underline font-semibold">Delete</button>
                        </div>
                    </template>
                </div>
                <form @submit.prevent="addCustomField()" class="space-y-2">
                    <div class="flex flex-wrap gap-2">
                        <input type="text" x-model="newField.name" required placeholder="Field name (e.g. Budget)"
                            class="flex-1 text-base sm:text-xs rounded-lg border border-slate-300 px-3 py-1.5">
                        <select x-model="newField.type" class="text-base sm:text-xs rounded-lg border border-slate-300 px-2.5 py-1.5">
                            <option value="text">Text</option>
                            <option value="number">Number</option>
                            <option value="dropdown">Dropdown</option>
                            <option value="date">Date</option>
                            <option value="currency">Currency</option>
                        </select>
                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-indigo-600 text-white text-xs font-semibold">Add Field</button>
                    </div>
                    <input x-show="newField.type === 'dropdown'" type="text" x-model="newField.optionsText"
                        placeholder="Comma-separated options: High, Medium, Low"
                        class="w-full text-base sm:text-xs rounded-lg border border-slate-300 px-3 py-1.5">
                </form>
            </div>
        </div>

        {{-- TAB 2: Visual Workflow Automations Builder (When -> If -> Then) --}}
        <div x-show="listSettingsTab === 'automations'" x-cloak data-automation-builder class="space-y-5">
            <form @submit.prevent="createAutomation()" class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-4 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h4 class="text-xs font-bold uppercase tracking-wider text-slate-600">Create Rule: When ➔ If ➔ Then</h4>
                    <select x-model="newAutomation.scope" class="text-xs rounded-lg border border-[#E2E8F0] bg-white px-2.5 py-1 text-slate-700 outline-none">
                        <option value="list">This List Only</option>
                        <option value="workspace">Entire Workspace</option>
                    </select>
                </div>

                <div>
                    <input
                        type="text"
                        x-model="newAutomation.name"
                        placeholder="Rule name (e.g. Assign QA when moved to In Progress)"
                        class="w-full text-base sm:text-xs rounded-lg border border-[#E2E8F0] bg-white px-3 py-2 text-slate-900 outline-none focus:border-[#4F46E5]"
                    >
                </div>

                {{-- Step 1: WHEN (Trigger) --}}
                <div class="rounded-xl border border-[#E2E8F0] bg-white p-3 space-y-2">
                    <div class="flex items-center gap-2">
                        <span class="px-2 py-0.5 rounded bg-indigo-50 text-[#4F46E5] text-[10px] font-bold uppercase">When</span>
                        <span class="text-xs font-semibold text-slate-700">Trigger event occurs</span>
                    </div>
                    <select x-model="newAutomation.trigger_event"
                        class="w-full text-base sm:text-xs rounded-lg border border-slate-300 px-2.5 py-2 bg-white outline-none focus:border-[#4F46E5]">
                        <option value="status_changed">Task status changes</option>
                        <option value="task_created">New task is created</option>
                        <option value="assignee_added">Assignee is added to task</option>
                    </select>
                </div>

                {{-- Step 2: IF (Condition) --}}
                <div class="rounded-xl border border-[#E2E8F0] bg-white p-3 space-y-2">
                    <div class="flex items-center gap-2">
                        <span class="px-2 py-0.5 rounded bg-amber-50 text-amber-700 text-[10px] font-bold uppercase">If</span>
                        <span class="text-xs font-semibold text-slate-700">Condition matches (optional)</span>
                    </div>

                    <div x-show="newAutomation.trigger_event === 'status_changed'" class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <div>
                            <label class="block text-[10.5px] text-slate-500 mb-1">From status</label>
                            <select x-model="newAutomation.from_status_id"
                                class="w-full text-base sm:text-xs rounded-lg border border-slate-300 px-2.5 py-1.5 bg-white">
                                <option value="">Any status</option>
                                <template x-for="st in statuses" :key="'from-' + st.id">
                                    <option :value="String(st.id)" x-text="st.name"></option>
                                </template>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[10.5px] text-slate-500 mb-1">To status</label>
                            <select x-model="newAutomation.to_status_id"
                                class="w-full text-base sm:text-xs rounded-lg border border-slate-300 px-2.5 py-1.5 bg-white">
                                <option value="">Any status</option>
                                <template x-for="st in statuses" :key="'to-' + st.id">
                                    <option :value="String(st.id)" x-text="st.name"></option>
                                </template>
                            </select>
                        </div>
                    </div>

                    <div x-show="newAutomation.trigger_event === 'task_created'">
                        <label class="block text-[10.5px] text-slate-500 mb-1">Task priority is</label>
                        <select x-model="newAutomation.condition_priority"
                            class="w-full text-base sm:text-xs rounded-lg border border-slate-300 px-2.5 py-1.5 bg-white">
                            <option value="">Any priority</option>
                            <option value="urgent">Urgent</option>
                            <option value="high">High</option>
                            <option value="normal">Normal</option>
                            <option value="low">Low</option>
                        </select>
                    </div>

                    <div x-show="newAutomation.trigger_event === 'assignee_added'">
                        <label class="block text-[10.5px] text-slate-500 mb-1">Added member is</label>
                        <select x-model="newAutomation.condition_assignee_id"
                            class="w-full text-base sm:text-xs rounded-lg border border-slate-300 px-2.5 py-1.5 bg-white">
                            <option value="">Any member</option>
                            <template x-for="m in members" :key="'cond-m-' + m.id">
                                <option :value="String(m.id)" x-text="m.name"></option>
                            </template>
                        </select>
                    </div>
                </div>

                {{-- Step 3: THEN (Action) --}}
                <div class="rounded-xl border border-[#E2E8F0] bg-white p-3 space-y-2.5">
                    <div class="flex items-center gap-2">
                        <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px] font-bold uppercase">Then</span>
                        <span class="text-xs font-semibold text-slate-700">Execute action automatically</span>
                    </div>

                    <select x-model="newAutomation.action_type"
                        class="w-full text-base sm:text-xs rounded-lg border border-slate-300 px-2.5 py-2 bg-white outline-none focus:border-[#4F46E5]">
                        <option value="assign_user">Assign a team member</option>
                        <option value="change_status">Change task status</option>
                        <option value="change_priority">Change task priority</option>
                        <option value="add_comment">Post an automated comment</option>
                    </select>

                    <div x-show="newAutomation.action_type === 'assign_user'">
                        <select x-model="newAutomation.action_user_id"
                            class="w-full text-base sm:text-xs rounded-lg border border-slate-300 px-2.5 py-1.5 bg-white">
                            <option value="">Select workspace member…</option>
                            <template x-for="m in members" :key="'act-m-' + m.id">
                                <option :value="String(m.id)" x-text="m.name"></option>
                            </template>
                        </select>
                    </div>

                    <div x-show="newAutomation.action_type === 'change_status'">
                        <select x-model="newAutomation.action_status_id"
                            class="w-full text-base sm:text-xs rounded-lg border border-slate-300 px-2.5 py-1.5 bg-white">
                            <option value="">Select target status…</option>
                            <template x-for="st in statuses" :key="'act-st-' + st.id">
                                <option :value="String(st.id)" x-text="st.name"></option>
                            </template>
                        </select>
                    </div>

                    <div x-show="newAutomation.action_type === 'change_priority'">
                        <select x-model="newAutomation.action_priority"
                            class="w-full text-base sm:text-xs rounded-lg border border-slate-300 px-2.5 py-1.5 bg-white">
                            <option value="urgent">Urgent</option>
                            <option value="high">High</option>
                            <option value="normal">Normal</option>
                            <option value="low">Low</option>
                        </select>
                    </div>

                    <div x-show="newAutomation.action_type === 'add_comment'" class="space-y-2">
                        <textarea
                            x-model="newAutomation.action_comment_body"
                            rows="2"
                            placeholder="e.g. Ready for QA review"
                            class="w-full text-base sm:text-xs rounded-lg border border-slate-300 px-2.5 py-1.5 bg-white outline-none focus:border-[#4F46E5]"
                        ></textarea>
                        <select x-model="newAutomation.action_comment_assigned_to"
                            class="w-full text-base sm:text-xs rounded-lg border border-slate-300 px-2.5 py-1.5 bg-white">
                            <option value="">Optional: assign comment to member…</option>
                            <template x-for="m in members" :key="'act-cm-' + m.id">
                                <option :value="String(m.id)" x-text="m.name"></option>
                            </template>
                        </select>
                    </div>
                </div>

                <div class="flex justify-end">
                    <button
                        type="submit"
                        :disabled="savingAutomation"
                        class="px-4 py-2 rounded-lg bg-[#4F46E5] hover:bg-indigo-700 text-white text-xs font-semibold shadow-card disabled:opacity-50 transition"
                        x-text="savingAutomation ? 'Saving…' : 'Create Automation Rule'"
                    ></button>
                </div>
            </form>

            {{-- Existing Automation Rules List with Active/Pause Toggle Switch --}}
            <div class="space-y-2">
                <div class="flex items-center justify-between">
                    <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500">Active &amp; Paused Rules</h4>
                    <span x-show="loadingAutomations" class="text-xs text-[#4F46E5] animate-pulse">Loading…</span>
                </div>

                <div x-show="!loadingAutomations && automations.length === 0"
                    class="rounded-xl border border-dashed border-slate-300 p-6 text-center text-xs text-slate-400">
                    No automations configured for this list yet.
                </div>

                <div class="space-y-2">
                    <template x-for="rule in automations" :key="rule.id">
                        <div class="rounded-xl border border-[#E2E8F0] bg-white p-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="min-w-0 space-y-1">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="text-xs font-semibold text-slate-900 truncate" x-text="rule.name"></span>
                                    <span class="text-[10px] px-1.5 py-0.5 rounded font-medium"
                                        :class="rule.task_list_id ? 'bg-slate-100 text-slate-600' : 'bg-indigo-50 text-[#4F46E5]'"
                                        x-text="rule.task_list_id ? 'List' : 'Workspace'"></span>
                                    <span class="text-[10px] px-1.5 py-0.5 rounded font-medium"
                                        :class="rule.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'"
                                        x-text="rule.is_active ? 'Active' : 'Paused'"></span>
                                </div>
                                <p class="text-[11.5px] text-slate-500" x-text="automationSummary(rule)"></p>
                            </div>

                            <div class="flex items-center gap-2.5 shrink-0">
                                {{-- Active / Pause Toggle Switch --}}
                                <button
                                    type="button"
                                    role="switch"
                                    :aria-checked="rule.is_active"
                                    @click="toggleAutomationActive(rule)"
                                    class="relative inline-flex h-5 w-9 items-center rounded-full transition"
                                    :class="rule.is_active ? 'bg-[#4F46E5]' : 'bg-slate-300'"
                                    :title="rule.is_active ? 'Pause automation' : 'Activate automation'"
                                >
                                    <span
                                        class="inline-block h-3.5 w-3.5 transform rounded-full bg-white shadow transition"
                                        :class="rule.is_active ? 'translate-x-4' : 'translate-x-1'"
                                    ></span>
                                </button>

                                <button
                                    type="button"
                                    @click="deleteAutomation(rule.id)"
                                    class="text-xs font-semibold text-rose-500 hover:underline"
                                >Delete</button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Safe Cascade Delete Confirmation Modal (Space / Folder / List) --}}
<div
    data-delete-hierarchy-modal
    x-show="deleteConfirmTarget"
    x-cloak
    x-transition.opacity.duration.150ms
    class="fixed inset-0 z-[75] flex items-center justify-center bg-ink-primary/45 backdrop-blur-sm p-4"
>
    <div @click.outside="if (!deletingHierarchy) deleteConfirmTarget = null"
        class="bg-white border border-line-strong rounded-2xl shadow-modal w-[95vw] sm:w-full max-w-md overflow-hidden">
        <div class="p-6 space-y-3">
            <div class="flex items-center gap-3">
                <span class="w-9 h-9 rounded-xl bg-rose-50 border border-rose-200 text-priority-urgent flex items-center justify-center font-bold shrink-0">!</span>
                <div class="min-w-0">
                    <h3 class="text-base font-semibold text-ink-primary truncate"
                        x-text="`Delete ${deleteConfirmTarget?.type || 'item'} “${deleteConfirmTarget?.name || ''}”?`"></h3>
                    <p class="text-xs text-ink-faint">Permanent cascade deletion</p>
                </div>
            </div>

            <p class="text-13 text-ink-secondary leading-relaxed bg-rose-50/60 border border-rose-100 rounded-xl p-3.5"
                x-text="deleteConfirmTarget?.warning"></p>
        </div>

        <div class="px-6 py-3.5 bg-surface-subtle border-t border-line flex items-center justify-end gap-2">
            <button type="button" @click="deleteConfirmTarget = null" :disabled="deletingHierarchy"
                class="px-3.5 py-2 rounded-lg border border-line-strong bg-white text-xs font-medium text-ink-secondary hover:bg-surface-hover">
                Cancel
            </button>
            <button type="button" @click="confirmDeleteHierarchy()" :disabled="deletingHierarchy"
                class="px-4 py-2 rounded-lg bg-priority-urgent hover:bg-rose-700 text-white text-xs font-semibold shadow-card disabled:opacity-50 transition"
                x-text="deletingHierarchy ? 'Deleting…' : 'Delete permanently'">
            </button>
        </div>
    </div>
</div>
