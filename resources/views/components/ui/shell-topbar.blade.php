<header
    data-shell-topbar
    class="h-topbar bg-white border-b border-line px-5 flex items-center justify-between gap-4 shrink-0"
>
    {{-- Left: Sidebar Toggle + Dynamic Space > Folder > List Breadcrumb --}}
    <div class="flex items-center gap-2.5 min-w-0">
        <button
            type="button"
            @click="toggleSidebar()"
            title="Toggle sidebar"
            class="p-1.5 rounded-md text-ink-muted hover:text-ink-primary hover:bg-surface-hover transition shrink-0"
        >
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <rect x="3" y="4" width="18" height="16" rx="2" />
                <path stroke-linecap="round" d="M9 4v16" />
            </svg>
        </button>

        <nav class="flex items-center gap-1.5 text-13 min-w-0" aria-label="Breadcrumb">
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

        <span x-show="loading" x-cloak class="text-2xs text-brand-600 font-medium animate-pulse shrink-0">Syncing…</span>
    </div>

    {{-- Right: Live Running Timer Pill + Overflow Settings Menu --}}
    <div class="flex items-center gap-2.5 shrink-0">
        <div
            x-show="activeTimer"
            x-cloak
            class="inline-flex items-center gap-2 bg-brand-50 border border-brand-200 rounded-full pl-3 pr-2.5 py-1 text-xs font-medium text-brand-600 shadow-pill"
        >
            <span class="w-1.5 h-1.5 rounded-full bg-brand-600 animate-pulse shrink-0"></span>
            <button
                type="button"
                @click="openTaskModal(activeTimer.task_id)"
                class="max-w-[160px] truncate hover:underline font-medium text-brand-700"
                x-text="activeTimer?.task_title"
            ></button>
            <span class="tabular-nums font-semibold text-brand-600" x-text="formatDuration(activeTimerElapsedSeconds())"></span>
            <button
                type="button"
                @click="stopTimer(activeTimer.task_id)"
                title="Stop active timer"
                class="w-4 h-4 rounded flex items-center justify-center hover:bg-brand-100 text-brand-600 transition"
            >
                <span class="w-2 h-2 rounded-[2px] border-[1.5px] border-brand-600"></span>
            </button>
        </div>

        <button
            type="button"
            x-show="activeListId"
            x-cloak
            @click="showListSettingsModal = true"
            title="List statuses & custom fields"
            class="p-1.5 rounded-md text-ink-muted hover:text-ink-primary hover:bg-surface-hover transition"
        >
            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24">
                <circle cx="5" cy="12" r="1.5" />
                <circle cx="12" cy="12" r="1.5" />
                <circle cx="19" cy="12" r="1.5" />
            </svg>
        </button>
    </div>
</header>
