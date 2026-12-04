<header
    data-shell-topbar
    class="sticky top-0 z-30 h-14 lg:h-topbar bg-white border-b border-line px-3 sm:px-5 flex items-center justify-between gap-2 lg:gap-4 shrink-0"
>
    {{-- Left: Mobile Hamburger + Compact List Title (< lg) | Desktop Rail Toggle + Breadcrumb (lg+) --}}
    <div class="flex items-center gap-2 lg:gap-2.5 min-w-0 flex-1">
        {{-- Mobile Off-Canvas Drawer Toggle --}}
        <button
            type="button"
            data-mobile-menu-btn
            @click="mobileSidebarOpen = !mobileSidebarOpen"
            aria-label="Open navigation menu"
            class="lg:hidden min-w-[44px] min-h-[44px] -ml-1.5 rounded-lg inline-flex items-center justify-center text-ink-secondary hover:text-ink-primary hover:bg-surface-hover transition shrink-0"
        >
            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
            </svg>
        </button>

        {{-- Desktop Collapsible Sidebar Toggle --}}
        <button
            type="button"
            @click="toggleSidebar()"
            title="Toggle sidebar"
            class="hidden lg:inline-flex p-1.5 rounded-md text-ink-muted hover:text-ink-primary hover:bg-surface-hover transition shrink-0"
        >
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <rect x="3" y="4" width="18" height="16" rx="2" />
                <path stroke-linecap="round" d="M9 4v16" />
            </svg>
        </button>

        {{-- Compact Mobile Current List Title --}}
        <span
            class="lg:hidden text-sm font-semibold text-ink-primary truncate"
            x-text="activeList?.name || currentWorkspace?.name"
        ></span>

        {{-- Desktop Dynamic Space > Folder > List Breadcrumb --}}
        <nav class="hidden lg:flex items-center gap-1.5 text-13 min-w-0" aria-label="Breadcrumb">
            <template x-for="(crumb, idx) in breadcrumbParts()" :key="idx">
                <span class="flex items-center gap-1.5 min-w-0">
                    <svg x-show="idx > 0" class="w-3.5 h-3.5 text-ink-faint shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m9 6 6 6-6 6" />
                    </svg>
                    <span
                        class="truncate"
                        :class="idx === breadcrumbParts().length - 1 ? 'font-medium text-ink-primary' : 'text-ink-muted'"
                        x-text="crumb"
                    ></span>
                </span>
            </template>
            <span x-show="breadcrumbParts().length === 0" class="text-ink-muted" x-text="currentWorkspace?.name"></span>
        </nav>

        <span x-show="loading" x-cloak class="hidden sm:inline text-2xs text-brand-600 font-medium animate-pulse shrink-0">Syncing…</span>
    </div>

    {{-- Right: Compact Live Timer Pill + Mobile Primary "+" Add Task + Overflow Settings --}}
    <div class="flex items-center gap-1.5 sm:gap-2.5 shrink-0">
        <div
            x-show="activeTimer"
            x-cloak
            class="inline-flex items-center gap-1.5 sm:gap-2 bg-brand-50 border border-brand-200 rounded-full pl-2.5 pr-1.5 sm:pl-3 sm:pr-2.5 py-1 text-xs font-medium text-brand-600 shadow-pill"
        >
            <span class="w-1.5 h-1.5 rounded-full bg-brand-600 animate-pulse shrink-0"></span>
            <button
                type="button"
                @click="openTaskModal(activeTimer.task_id)"
                class="hidden sm:inline max-w-[160px] truncate hover:underline font-medium text-brand-700"
                x-text="activeTimer?.task_title"
            ></button>
            <button
                type="button"
                @click="openTaskModal(activeTimer.task_id)"
                class="tabular-nums font-semibold text-brand-600"
                x-text="formatDuration(activeTimerElapsedSeconds())"
            ></button>
            <button
                type="button"
                @click="stopTimer(activeTimer.task_id)"
                title="Stop active timer"
                aria-label="Stop active timer"
                class="w-6 h-6 sm:w-4 sm:h-4 rounded-full sm:rounded flex items-center justify-center hover:bg-brand-100 text-brand-600 transition"
            >
                <span class="w-2.5 h-2.5 sm:w-2 sm:h-2 rounded-[2px] border-[1.5px] border-brand-600"></span>
            </button>
        </div>

        {{-- Primary "+" Quick-Add Button on Mobile (< lg) --}}
        <button
            type="button"
            data-mobile-quick-add-btn
            x-show="activeListId"
            x-cloak
            @click="triggerQuickAdd(statuses[0]?.id)"
            title="Add task"
            aria-label="Add task"
            class="lg:hidden min-w-[40px] min-h-[40px] rounded-lg bg-brand-600 hover:bg-brand-700 text-white inline-flex items-center justify-center text-lg font-medium shadow-sm transition shrink-0"
        >
            +
        </button>

        <button
            type="button"
            x-show="activeListId"
            x-cloak
            @click="showListSettingsModal = true"
            title="List statuses & custom fields"
            aria-label="List settings"
            class="min-w-[36px] min-h-[36px] lg:min-w-0 lg:min-h-0 lg:p-1.5 rounded-md inline-flex items-center justify-center text-ink-muted hover:text-ink-primary hover:bg-surface-hover transition"
        >
            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24">
                <circle cx="5" cy="12" r="1.5" />
                <circle cx="12" cy="12" r="1.5" />
                <circle cx="19" cy="12" r="1.5" />
            </svg>
        </button>
    </div>
</header>
