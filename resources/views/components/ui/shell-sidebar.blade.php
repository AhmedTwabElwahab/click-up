@props([
    'canManageMembers' => false,
    'canViewActivity' => false,
])

{{-- Mobile Off-Canvas Backdrop Overlay (< lg) --}}
<div
    data-mobile-sidebar-backdrop
    x-show="mobileSidebarOpen"
    x-cloak
    x-transition.opacity.duration.150ms
    @click="mobileSidebarOpen = false"
    class="fixed inset-0 z-40 bg-ink-primary/40 backdrop-blur-[1px] lg:hidden"
></div>

<aside
    data-shell-sidebar
    :class="[
        mobileSidebarOpen ? 'translate-x-0 shadow-modal pointer-events-auto' : '-translate-x-full pointer-events-none lg:pointer-events-auto lg:translate-x-0',
        sidebarOpen ? 'lg:flex' : 'lg:hidden',
    ]"
    class="fixed inset-y-0 left-0 z-50 lg:static lg:z-auto w-[260px] max-w-[85vw] lg:w-sidebar bg-surface-sidebar border-r border-line flex flex-col shrink-0 select-none h-full transition-transform duration-200 ease-out"
>
    {{-- Workspace Switcher Header --}}
    <div class="h-14 lg:h-topbar px-3.5 flex items-center justify-between gap-1 shrink-0 relative" x-data="{ wsMenuOpen: false }">
        <button
            type="button"
            @click="wsMenuOpen = !wsMenuOpen"
            class="flex-1 min-w-0 flex items-center justify-between gap-2 py-1.5 px-1 rounded-lg hover:bg-surface-hover transition"
        >
            <div class="flex items-center gap-2.5 min-w-0">
                <span class="w-7 h-7 rounded-[7px] bg-ink-primary text-white font-semibold text-13 flex items-center justify-center shrink-0">
                    <span x-text="(currentWorkspace?.name || 'a')[0].toLowerCase()"></span>
                </span>
                <span class="text-[14px] font-semibold text-ink-primary truncate" x-text="currentWorkspace?.name"></span>
            </div>
            <svg class="w-3.5 h-3.5 text-ink-faint shrink-0 transition-transform" :class="wsMenuOpen ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="m19 9-7 7-7-7" />
            </svg>
        </button>

        {{-- Mobile Drawer Close Button --}}
        <button
            type="button"
            @click="mobileSidebarOpen = false"
            aria-label="Close navigation drawer"
            class="lg:hidden min-w-[40px] min-h-[40px] rounded-lg inline-flex items-center justify-center text-ink-muted hover:text-ink-primary hover:bg-surface-hover transition shrink-0"
        >
            ✕
        </button>

        {{-- Workspace Popover --}}
        <div
            x-show="wsMenuOpen"
            x-cloak
            @click.outside="wsMenuOpen = false"
            x-transition.opacity.duration.120ms
            class="absolute left-3 right-3 top-12 z-40 bg-white border border-line-strong rounded-xl shadow-modal p-1.5 space-y-0.5"
        >
            <div class="px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wider text-ink-faint">Workspaces</div>
            <template x-for="ws in workspaces" :key="ws.id">
                <button
                    type="button"
                    @click="wsMenuOpen = false; if (ws.id !== currentWorkspace.id) switchWorkspace(ws.id)"
                    class="w-full flex items-center justify-between px-2.5 py-1.5 rounded-lg text-13 transition"
                    :class="ws.id === currentWorkspace.id ? 'bg-brand-50 text-brand-600 font-medium' : 'text-ink-secondary hover:bg-surface-hover'"
                >
                    <span class="truncate" x-text="ws.name"></span>
                    <span x-show="ws.id === currentWorkspace.id" class="text-xs">✓</span>
                </button>
            </template>
            <div class="border-t border-line my-1"></div>
            @if ($canManageMembers)
                <a
                    href="{{ route('workspace.members.index') }}"
                    class="w-full flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-13 text-ink-secondary hover:text-brand-600 hover:bg-brand-50 transition"
                >
                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                    </svg>
                    <span>Members &amp; Roles</span>
                </a>
            @endif
            <button
                type="button"
                @click="wsMenuOpen = false; mobileSidebarOpen = false; showNewWorkspaceModal = true"
                class="w-full flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-13 text-ink-muted hover:text-ink-primary hover:bg-surface-hover transition"
            >
                <span>+</span>
                <span>New workspace</span>
            </button>
        </div>
    </div>

    {{-- Quick Search Bar (⌘ K) --}}
    <div class="px-3 pt-1 pb-3 shrink-0">
        <button
            type="button"
            @click="openQuickSearch()"
            class="w-full h-8 bg-white border border-line-strong rounded-lg px-2.5 flex items-center justify-between text-[12.5px] text-ink-faint hover:border-ink-faint/50 shadow-card transition"
        >
            <span class="flex items-center gap-2 truncate">
                <svg class="w-3.5 h-3.5 text-ink-faint shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 11a6 6 0 1 1-12 0 6 6 0 0 1 12 0Z" />
                </svg>
                <span>Quick search</span>
            </span>
            <kbd class="text-[11px] font-medium text-ink-faint tracking-tight">⌘ K</kbd>
        </button>
    </div>

    {{-- Primary Utility Navigation --}}
    <nav class="px-2.5 space-y-0.5 mb-5 shrink-0" aria-label="Workspace shortcuts">
        <button
            type="button"
            @click="quickFilter = (quickFilter === 'my_tasks' ? 'all' : 'my_tasks'); mobileSidebarOpen = false"
            class="w-full flex items-center justify-between px-2.5 py-2 lg:py-1.5 rounded-lg text-13 font-medium transition"
            :class="quickFilter === 'my_tasks' ? 'bg-brand-50 text-brand-600' : 'text-ink-secondary hover:bg-surface-hover'"
        >
            <span class="flex items-center gap-2.5">
                <svg class="w-4 h-4 shrink-0" :class="quickFilter === 'my_tasks' ? 'text-brand-600' : 'text-ink-muted'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 6.75h12M8.25 12h12m-12 5.25h12M3.75 6.75h.008v.008H3.75V6.75Zm0 5.25h.008v.008H3.75V12Zm0 5.25h.008v.008H3.75v-.008Z" />
                </svg>
                <span>My tasks</span>
            </span>
        </button>

        <button
            type="button"
            @click="quickFilter = (quickFilter === 'assigned_comments' ? 'all' : 'assigned_comments'); mobileSidebarOpen = false"
            class="w-full flex items-center justify-between px-2.5 py-2 lg:py-1.5 rounded-lg text-13 font-medium transition"
            :class="quickFilter === 'assigned_comments' ? 'bg-brand-50 text-brand-600' : 'text-ink-secondary hover:bg-surface-hover'"
        >
            <span class="flex items-center gap-2.5">
                <svg class="w-4 h-4 shrink-0" :class="quickFilter === 'assigned_comments' ? 'text-brand-600' : 'text-ink-muted'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0" />
                </svg>
                <span>Assigned comments</span>
            </span>
            <span
                x-show="totalUnresolvedCommentsCount > 0"
                class="text-xs font-semibold tabular-nums text-brand-600"
                x-text="totalUnresolvedCommentsCount"
            ></span>
        </button>

        <a
            href="{{ route('dashboards.index') }}"
            @click="mobileSidebarOpen = false"
            class="w-full flex items-center justify-between px-2.5 py-2 lg:py-1.5 rounded-lg text-13 font-medium text-ink-secondary hover:text-brand-600 hover:bg-brand-50 transition"
        >
            <span class="flex items-center gap-2.5">
                <svg class="w-4 h-4 shrink-0 text-ink-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z" />
                </svg>
                <span>Dashboards</span>
            </span>
        </a>
    </nav>

    {{-- SPACES Collapsible Hierarchy Tree --}}
    <div class="flex-1 overflow-y-auto shell-scroll px-2.5 pb-4">
        <div class="flex items-center justify-between px-2 mb-1.5">
            <span class="text-[10.5px] font-semibold uppercase tracking-[0.06em] text-ink-faint">Spaces</span>
            <button
                type="button"
                @click="showNewSpaceModal = true"
                title="Create Space"
                class="w-5 h-5 rounded flex items-center justify-center text-ink-muted hover:text-ink-primary hover:bg-surface-hover transition text-sm leading-none"
            >
                +
            </button>
        </div>

        <div class="space-y-1">
            <template x-for="space in spaces" :key="space.id">
                <div class="space-y-0.5">
                    {{-- Space Row --}}
                    <div class="group relative flex items-center justify-between px-1.5 py-1.5 rounded-lg hover:bg-surface-hover transition">
                        <template x-if="isRenaming('space', space.id)">
                            <input
                                type="text"
                                :data-rename-input="`space-${space.id}`"
                                x-model="renamingItem.name"
                                @keydown.enter.prevent="commitRenameHierarchy()"
                                @keydown.escape.prevent="cancelRenameHierarchy()"
                                @blur="commitRenameHierarchy()"
                                class="flex-1 min-w-0 text-13 font-medium bg-white border border-brand-500 rounded-md px-2 py-0.5 text-ink-primary outline-none"
                            >
                        </template>

                        <template x-if="!isRenaming('space', space.id)">
                            <button
                                type="button"
                                @click="toggleSpace(space.id)"
                                class="flex items-center gap-2 min-w-0 flex-1 text-left"
                            >
                                <svg class="w-3 h-3 text-ink-faint shrink-0 transition-transform" :class="expandedSpaces[space.id] ? 'rotate-90' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7" />
                                </svg>
                                <span class="w-2 h-2 rounded-full shrink-0" :style="`background-color: ${space.color || '#5B5CE6'}`"></span>
                                <span class="text-13 font-medium text-ink-primary truncate" x-text="space.name"></span>
                            </button>
                        </template>

                        <div x-show="!isRenaming('space', space.id)" class="flex lg:hidden lg:group-hover:flex items-center gap-0.5 shrink-0">
                            <button type="button" @click="openNewFolderModal(space.id)" title="Add Folder"
                                class="px-1.5 py-0.5 rounded text-[10px] font-medium text-ink-muted hover:text-ink-primary hover:bg-white">+F</button>
                            <button type="button" @click="openNewListModal(space.id, null)" title="Add List"
                                class="px-1.5 py-0.5 rounded text-[10px] font-medium text-ink-muted hover:text-ink-primary hover:bg-white">+L</button>
                            @if ($canManageMembers)
                                <button type="button" @click.stop="hierarchyMenuKey = (hierarchyMenuKey === `space-${space.id}` ? null : `space-${space.id}`)"
                                    title="Space actions"
                                    class="px-1 py-0.5 rounded text-xs text-ink-muted hover:text-ink-primary hover:bg-white">···</button>
                            @endif
                        </div>

                        @if ($canManageMembers)
                            <div
                                x-show="hierarchyMenuKey === `space-${space.id}`"
                                x-cloak
                                @click.outside="hierarchyMenuKey = null"
                                class="absolute right-1 top-8 z-40 w-32 bg-white border border-line-strong rounded-xl shadow-modal p-1 text-xs space-y-0.5"
                            >
                                <button type="button" @click="startRenameHierarchy('space', space.id, space.name)"
                                    class="w-full text-left px-2.5 py-1.5 rounded-lg text-ink-secondary hover:bg-surface-hover">Rename</button>
                                <button type="button" @click="openDeleteHierarchyModal('space', space)"
                                    class="w-full text-left px-2.5 py-1.5 rounded-lg text-priority-urgent hover:bg-rose-50 font-medium">Delete</button>
                            </div>
                        @endif
                    </div>

                    {{-- Expanded Space Children --}}
                    <div x-show="expandedSpaces[space.id]" x-cloak class="space-y-0.5 pl-3">
                        {{-- Folders & Nested TaskLists --}}
                        <template x-for="folder in (space.folders || [])" :key="folder.id">
                            <div class="space-y-0.5">
                                <div class="group relative flex items-center justify-between px-1.5 py-1.5 rounded-lg hover:bg-surface-hover transition">
                                    <template x-if="isRenaming('folder', folder.id)">
                                        <input
                                            type="text"
                                            :data-rename-input="`folder-${folder.id}`"
                                            x-model="renamingItem.name"
                                            @keydown.enter.prevent="commitRenameHierarchy()"
                                            @keydown.escape.prevent="cancelRenameHierarchy()"
                                            @blur="commitRenameHierarchy()"
                                            class="flex-1 min-w-0 text-13 font-medium bg-white border border-brand-500 rounded-md px-2 py-0.5 text-ink-primary outline-none"
                                        >
                                    </template>

                                    <template x-if="!isRenaming('folder', folder.id)">
                                        <button
                                            type="button"
                                            @click="toggleFolder(folder.id)"
                                            class="flex items-center gap-2 min-w-0 flex-1 text-left"
                                        >
                                            <svg class="w-3 h-3 text-ink-faint shrink-0 transition-transform" :class="expandedFolders[folder.id] ? 'rotate-90' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7" />
                                            </svg>
                                            <svg class="w-3.5 h-3.5 text-ink-muted shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12.75V12A2.25 2.25 0 0 1 4.5 9.75h15A2.25 2.25 0 0 1 21.75 12v.75m-8.69-6.44-2.12-2.12a1.5 1.5 0 0 0-1.061-.44H4.5A2.25 2.25 0 0 0 2.25 6v12a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9a2.25 2.25 0 0 0-2.25-2.25h-5.379a1.5 1.5 0 0 1-1.06-.44Z" />
                                            </svg>
                                            <span class="text-13 font-medium text-ink-secondary truncate" x-text="folder.name"></span>
                                        </button>
                                    </template>

                                    <div x-show="!isRenaming('folder', folder.id)" class="flex lg:hidden lg:group-hover:flex items-center gap-0.5 shrink-0">
                                        <button type="button" @click="openNewListModal(space.id, folder.id)" title="Add List to Folder"
                                            class="w-5 h-5 flex items-center justify-center rounded text-xs text-ink-muted hover:text-ink-primary hover:bg-white">+</button>
                                        @if ($canManageMembers)
                                            <button type="button" @click.stop="hierarchyMenuKey = (hierarchyMenuKey === `folder-${folder.id}` ? null : `folder-${folder.id}`)"
                                                title="Folder actions"
                                                class="px-1 py-0.5 rounded text-xs text-ink-muted hover:text-ink-primary hover:bg-white">···</button>
                                        @endif
                                    </div>

                                    @if ($canManageMembers)
                                        <div
                                            x-show="hierarchyMenuKey === `folder-${folder.id}`"
                                            x-cloak
                                            @click.outside="hierarchyMenuKey = null"
                                            class="absolute right-1 top-8 z-40 w-32 bg-white border border-line-strong rounded-xl shadow-modal p-1 text-xs space-y-0.5"
                                        >
                                            <button type="button" @click="startRenameHierarchy('folder', folder.id, folder.name)"
                                                class="w-full text-left px-2.5 py-1.5 rounded-lg text-ink-secondary hover:bg-surface-hover">Rename</button>
                                            <button type="button" @click="openDeleteHierarchyModal('folder', folder)"
                                                class="w-full text-left px-2.5 py-1.5 rounded-lg text-priority-urgent hover:bg-rose-50 font-medium">Delete</button>
                                        </div>
                                    @endif
                                </div>

                                <div x-show="expandedFolders[folder.id]" x-cloak class="space-y-0.5 pl-4">
                                    <template x-for="list in (folder.task_lists || [])" :key="list.id">
                                        <div class="group relative flex items-center">
                                            <template x-if="isRenaming('list', list.id)">
                                                <input
                                                    type="text"
                                                    :data-rename-input="`list-${list.id}`"
                                                    x-model="renamingItem.name"
                                                    @keydown.enter.prevent="commitRenameHierarchy()"
                                                    @keydown.escape.prevent="cancelRenameHierarchy()"
                                                    @blur="commitRenameHierarchy()"
                                                    class="w-full text-13 font-medium bg-white border border-brand-500 rounded-md px-2 py-1 text-ink-primary outline-none"
                                                >
                                            </template>

                                            <template x-if="!isRenaming('list', list.id)">
                                                <button
                                                    type="button"
                                                    @click="selectList(list.id)"
                                                    class="w-full flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg text-13 transition"
                                                    :class="Number(activeListId) === Number(list.id)
                                                        ? 'bg-brand-50 text-brand-600 font-medium'
                                                        : 'text-ink-secondary hover:bg-surface-hover'"
                                                >
                                                    <span class="flex items-center gap-2 min-w-0">
                                                        <svg class="w-3.5 h-3.5 shrink-0" :class="Number(activeListId) === Number(list.id) ? 'text-brand-600' : 'text-ink-faint'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 6.75h12M8.25 12h12m-12 5.25h12M3.75 6.75h.008v.008H3.75V6.75Zm0 5.25h.008v.008H3.75V12Zm0 5.25h.008v.008H3.75v-.008Z" />
                                                        </svg>
                                                        <span class="truncate" x-text="list.name"></span>
                                                    </span>
                                                    <span
                                                        class="text-2xs tabular-nums shrink-0 group-hover:hidden"
                                                        :class="Number(activeListId) === Number(list.id) ? 'text-brand-600 font-medium' : 'text-ink-faint'"
                                                        x-text="list.tasks_count ?? 0"
                                                    ></span>
                                                </button>
                                            </template>

                                            @if ($canManageMembers)
                                                <button
                                                    type="button"
                                                    x-show="!isRenaming('list', list.id)"
                                                    @click.stop="hierarchyMenuKey = (hierarchyMenuKey === `list-${list.id}` ? null : `list-${list.id}`)"
                                                    title="List actions"
                                                    class="flex lg:hidden lg:group-hover:flex absolute right-1.5 px-1.5 py-1 lg:px-1 lg:py-0.5 rounded text-xs text-ink-muted hover:text-ink-primary hover:bg-white"
                                                >···</button>

                                                <div
                                                    x-show="hierarchyMenuKey === `list-${list.id}`"
                                                    x-cloak
                                                    @click.outside="hierarchyMenuKey = null"
                                                    class="absolute right-1 top-8 z-40 w-32 bg-white border border-line-strong rounded-xl shadow-modal p-1 text-xs space-y-0.5"
                                                >
                                                    <button type="button" @click="startRenameHierarchy('list', list.id, list.name)"
                                                        class="w-full text-left px-2.5 py-1.5 rounded-lg text-ink-secondary hover:bg-surface-hover">Rename</button>
                                                    <button type="button" @click="openDeleteHierarchyModal('list', list)"
                                                        class="w-full text-left px-2.5 py-1.5 rounded-lg text-priority-urgent hover:bg-rose-50 font-medium">Delete</button>
                                                </div>
                                            @endif
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>

                        {{-- Folderless Lists --}}
                        <template x-for="list in (space.folderless_lists || [])" :key="list.id">
                            <div class="group relative flex items-center">
                                <template x-if="isRenaming('list', list.id)">
                                    <input
                                        type="text"
                                        :data-rename-input="`list-${list.id}`"
                                        x-model="renamingItem.name"
                                        @keydown.enter.prevent="commitRenameHierarchy()"
                                        @keydown.escape.prevent="cancelRenameHierarchy()"
                                        @blur="commitRenameHierarchy()"
                                        class="w-full ml-3 text-13 font-medium bg-white border border-brand-500 rounded-md px-2 py-1 text-ink-primary outline-none"
                                    >
                                </template>

                                <template x-if="!isRenaming('list', list.id)">
                                    <button
                                        type="button"
                                        @click="selectList(list.id)"
                                        class="w-full flex items-center justify-between gap-2 pl-4 pr-2.5 py-1.5 rounded-lg text-13 transition"
                                        :class="Number(activeListId) === Number(list.id)
                                            ? 'bg-brand-50 text-brand-600 font-medium'
                                            : 'text-ink-secondary hover:bg-surface-hover'"
                                    >
                                        <span class="flex items-center gap-2 min-w-0">
                                            <svg class="w-3.5 h-3.5 shrink-0" :class="Number(activeListId) === Number(list.id) ? 'text-brand-600' : 'text-ink-faint'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 6.75h12M8.25 12h12m-12 5.25h12M3.75 6.75h.008v.008H3.75V6.75Zm0 5.25h.008v.008H3.75V12Zm0 5.25h.008v.008H3.75v-.008Z" />
                                            </svg>
                                            <span class="truncate" x-text="list.name"></span>
                                        </span>
                                        <span
                                            class="text-2xs tabular-nums shrink-0 group-hover:hidden"
                                            :class="Number(activeListId) === Number(list.id) ? 'text-brand-600 font-medium' : 'text-ink-faint'"
                                            x-text="list.tasks_count ?? 0"
                                        ></span>
                                    </button>
                                </template>

                                @if ($canManageMembers)
                                    <button
                                        type="button"
                                        x-show="!isRenaming('list', list.id)"
                                        @click.stop="hierarchyMenuKey = (hierarchyMenuKey === `list-${list.id}` ? null : `list-${list.id}`)"
                                        title="List actions"
                                        class="flex lg:hidden lg:group-hover:flex absolute right-1.5 px-1.5 py-1 lg:px-1 lg:py-0.5 rounded text-xs text-ink-muted hover:text-ink-primary hover:bg-white"
                                    >···</button>

                                    <div
                                        x-show="hierarchyMenuKey === `list-${list.id}`"
                                        x-cloak
                                        @click.outside="hierarchyMenuKey = null"
                                        class="absolute right-1 top-8 z-40 w-32 bg-white border border-line-strong rounded-xl shadow-modal p-1 text-xs space-y-0.5"
                                    >
                                        <button type="button" @click="startRenameHierarchy('list', list.id, list.name)"
                                            class="w-full text-left px-2.5 py-1.5 rounded-lg text-ink-secondary hover:bg-surface-hover">Rename</button>
                                        <button type="button" @click="openDeleteHierarchyModal('list', list)"
                                            class="w-full text-left px-2.5 py-1.5 rounded-lg text-priority-urgent hover:bg-rose-50 font-medium">Delete</button>
                                    </div>
                                @endif
                            </div>
                        </template>
                    </div>
                </div>
            </template>
        </div>

        {{-- Collapsible Tools (الأدوات) Section --}}
        <div data-sidebar-tools-section x-data="{ toolsExpanded: false }" class="mt-5 pt-4 border-t border-line/80">
            <div class="flex items-center justify-between px-2 mb-1">
                <button
                    type="button"
                    @click="toolsExpanded = !toolsExpanded"
                    class="flex items-center gap-1.5 text-[10.5px] font-semibold uppercase tracking-[0.06em] text-ink-faint hover:text-ink-primary transition"
                >
                    <svg class="w-3 h-3 transition-transform" :class="toolsExpanded ? 'rotate-90' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7" />
                    </svg>
                    <span>Tools · الأدوات</span>
                </button>
                <a
                    href="{{ route('tools.index') }}"
                    @click="mobileSidebarOpen = false"
                    class="text-[10px] font-medium text-brand-600 hover:underline"
                >
                    All
                </a>
            </div>

            <div x-show="toolsExpanded" x-cloak class="space-y-0.5">
                @foreach (\App\Domains\Tools\Services\ToolsViewContext::navItems() as $toolItem)
                    @if ($toolItem['slug'] !== 'hub')
                        <a
                            href="{{ route($toolItem['route']) }}"
                            @click="mobileSidebarOpen = false"
                            class="w-full flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg text-13 text-ink-secondary hover:text-brand-600 hover:bg-brand-50 transition"
                        >
                            <span class="truncate">{{ $toolItem['ar_label'] }}</span>
                        </a>
                    @endif
                @endforeach
            </div>
        </div>
    </div>

    {{-- Bottom Workspace Settings, Help & User Role Card --}}
    <div class="px-3 py-3 border-t border-line space-y-1.5 shrink-0" x-data="{ userMenuOpen: false }">
        @if ($canViewActivity)
            <a
                href="{{ route('workspace.activity.index') }}"
                class="w-full flex items-center gap-2 px-1.5 py-1.5 rounded-lg text-13 font-medium text-ink-secondary hover:text-brand-600 hover:bg-brand-50 transition"
            >
                <svg class="w-4 h-4 text-ink-muted shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                </svg>
                <span>Activity</span>
            </a>
        @endif

        @if ($canManageMembers)
            <a
                href="{{ route('workspace.members.index') }}"
                class="w-full flex items-center gap-2 px-1.5 py-1.5 rounded-lg text-13 font-medium text-ink-secondary hover:text-brand-600 hover:bg-brand-50 transition"
            >
                <svg class="w-4 h-4 text-ink-muted shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                </svg>
                <span>Members &amp; Roles</span>
            </a>
        @endif

        <button
            type="button"
            @click="mobileSidebarOpen = false; showShortcutsModal = true"
            class="w-full flex items-center gap-2 px-1.5 py-1 rounded-lg text-13 text-ink-muted hover:text-ink-primary hover:bg-surface-hover transition"
        >
            <svg class="w-4 h-4 text-ink-faint shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9.879 7.519c1.171-1.025 3.071-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.179-.43.326-.67.442-.745.361-1.45.999-1.45 1.827v.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 5.25h.008v.008H12v-.008Z" />
            </svg>
            <span>Help &amp; shortcuts</span>
        </button>

        <div class="relative">
            <button
                type="button"
                @click="userMenuOpen = !userMenuOpen"
                class="w-full bg-white border border-line-strong rounded-xl px-3 py-2 flex items-center justify-between gap-2 shadow-card hover:border-ink-faint/50 transition"
            >
                <span class="text-13 font-medium text-ink-primary truncate" x-text="user.name"></span>
                <span class="flex items-center gap-1.5 shrink-0">
                    <span class="text-2xs text-ink-faint" x-text="user.role || 'Member'"></span>
                    <svg class="w-3.5 h-3.5 text-ink-faint" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m19 9-7 7-7-7" />
                    </svg>
                </span>
            </button>

            <div
                x-show="userMenuOpen"
                x-cloak
                @click.outside="userMenuOpen = false"
                x-transition.opacity.duration.120ms
                class="absolute left-0 right-0 bottom-12 z-40 bg-white border border-line-strong rounded-xl shadow-modal p-1.5"
            >
                <div class="px-2.5 py-1.5 border-b border-line mb-1">
                    <div class="text-xs font-semibold text-ink-primary truncate" x-text="user.name"></div>
                    <div class="text-2xs text-ink-faint truncate" x-text="user.email"></div>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="w-full text-left px-2.5 py-1.5 rounded-lg text-13 text-priority-urgent hover:bg-rose-50 font-medium transition">
                        Sign out
                    </button>
                </form>
            </div>
        </div>
    </div>
</aside>
