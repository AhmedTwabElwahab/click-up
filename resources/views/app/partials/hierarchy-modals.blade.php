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

{{-- List Settings Modal: Statuses & Custom Fields (List-Level Only) --}}
<div x-show="showListSettingsModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-3 sm:p-4">
    <div @click.outside="showListSettingsModal = false"
        class="bg-white rounded-2xl shadow-2xl w-[95vw] sm:w-full max-w-2xl max-h-[88dvh] overflow-y-auto p-5 sm:p-6 space-y-6">
        <div class="flex items-center justify-between border-b border-slate-200 pb-3">
            <h3 class="text-base font-bold text-slate-900" x-text="'List Configuration: ' + (activeList?.name || '')"></h3>
            <button @click="showListSettingsModal = false" class="text-slate-400 hover:text-slate-700 font-bold">✕</button>
        </div>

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
                        <button @click="deleteStatus(st.id)" class="text-rose-500 hover:underline font-semibold">Delete</button>
                    </div>
                </template>
            </div>
            <form @submit.prevent="addStatus()" class="flex flex-wrap gap-2">
                <input type="text" x-model="newStatus.name" required placeholder="Status name"
                    class="flex-1 text-xs rounded-lg border border-slate-300 px-3 py-1.5">
                <input type="color" x-model="newStatus.color" class="w-9 h-8 rounded border border-slate-300">
                <select x-model="newStatus.type" class="text-xs rounded-lg border border-slate-300 px-2 py-1.5">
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
                        <button @click="deleteCustomField(field.id)" class="text-rose-500 hover:underline font-semibold">Delete</button>
                    </div>
                </template>
            </div>
            <form @submit.prevent="addCustomField()" class="space-y-2">
                <div class="flex flex-wrap gap-2">
                    <input type="text" x-model="newField.name" required placeholder="Field name (e.g. Budget)"
                        class="flex-1 text-xs rounded-lg border border-slate-300 px-3 py-1.5">
                    <select x-model="newField.type" class="text-xs rounded-lg border border-slate-300 px-2.5 py-1.5">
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
                    class="w-full text-xs rounded-lg border border-slate-300 px-3 py-1.5">
            </form>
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
