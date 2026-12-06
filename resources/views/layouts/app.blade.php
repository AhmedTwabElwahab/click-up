<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-surface">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('app.name', 'ClickUp Core'))</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="alternate icon" href="{{ asset('favicon.ico') }}">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet" />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="h-full antialiased text-ink-primary bg-surface">
    @hasSection('shell_x_data')
        <div
            x-data="@yield('shell_x_data')"
            @keydown.window.meta.k.prevent="openQuickSearch()"
            @keydown.window.ctrl.k.prevent="openQuickSearch()"
            @keydown.window.escape="if (dependencyWarning) { cancelDependencyWarning(); } else if (deleteConfirmTarget) { deleteConfirmTarget = null; } else if (hierarchyMenuKey) { hierarchyMenuKey = null; } else if (proofingAttachment) { closeProofing(); } else if (showListSettingsModal) { showListSettingsModal = false; } else if (showQuickSearch) { showQuickSearch = false; } else if (showShortcutsModal) { showShortcutsModal = false; } else if (selectedTask) { selectedTask = null; } else if (mobileSidebarOpen) { mobileSidebarOpen = false; }"
            class="h-screen h-[100dvh] flex overflow-hidden bg-surface"
        >
            {{-- Global Toast Notification --}}
            <div x-show="toast" x-cloak x-transition
                class="fixed bottom-4 left-4 right-4 sm:left-auto sm:bottom-5 sm:right-5 z-[90] px-4 py-2.5 rounded-xl shadow-modal text-13 font-medium flex items-center justify-center sm:justify-start gap-2"
                :class="toast?.type === 'error' ? 'bg-priority-urgent text-white' : 'bg-ink-primary text-white'">
                <span x-text="toast?.message"></span>
            </div>

            {{-- Collapsible Sidebar --}}
            <x-ui.shell-sidebar
                :can-manage-members="$user['can_manage_members'] ?? false"
                :can-view-activity="$user['can_view_activity'] ?? false"
            />

            {{-- Main Workspace Column: Persistent Top Header + Canvas --}}
            <div class="flex-1 flex flex-col min-w-0 overflow-hidden bg-surface">
                <x-ui.shell-topbar />

                <main class="flex-1 flex flex-col min-w-0 overflow-hidden">
                    @yield('content')
                </main>
            </div>

            {{-- Quick Search Palette (⌘ K) --}}
            <div x-show="showQuickSearch" x-cloak class="fixed inset-0 z-[80] bg-ink-primary/35 backdrop-blur-sm flex items-start justify-center pt-12 sm:pt-20 p-3 sm:p-4">
                <div @click.outside="showQuickSearch = false"
                    class="bg-white border border-line-strong rounded-2xl shadow-modal w-[95vw] sm:w-full max-w-lg overflow-hidden">
                    <div class="px-4 py-3 border-b border-line flex items-center gap-2.5">
                        <svg class="w-4 h-4 text-ink-faint shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 11a6 6 0 1 1-12 0 6 6 0 0 1 12 0Z" />
                        </svg>
                        <input
                            x-ref="quickSearchInput"
                            type="text"
                            x-model="searchQuery"
                            placeholder="Search tasks in current list…"
                            class="w-full text-base sm:text-13 text-ink-primary placeholder:text-ink-faint outline-none"
                        >
                        <button type="button" @click="showQuickSearch = false" class="text-2xs px-1.5 py-0.5 rounded border border-line text-ink-faint">ESC</button>
                    </div>
                    <div class="max-h-72 overflow-y-auto divide-y divide-line-subtle">
                        <template x-for="task in quickSearchResults()" :key="task.id">
                            <button
                                type="button"
                                @click="showQuickSearch = false; openTaskModal(task.id)"
                                class="w-full px-4 py-2.5 text-left hover:bg-surface-subtle flex items-center justify-between gap-3 transition"
                            >
                                <span class="text-13 font-medium text-ink-primary truncate" x-text="task.title"></span>
                                <span class="text-2xs text-ink-faint shrink-0" x-text="statusMap()[task.status_id]?.name"></span>
                            </button>
                        </template>
                        <div x-show="quickSearchResults().length === 0" class="px-4 py-8 text-center text-xs text-ink-faint">
                            No matching tasks in this list.
                        </div>
                    </div>
                </div>
            </div>

            {{-- Help & Shortcuts Modal --}}
            <div x-show="showShortcutsModal" x-cloak class="fixed inset-0 z-[80] bg-ink-primary/35 flex items-center justify-center p-4">
                <div @click.outside="showShortcutsModal = false"
                    class="bg-white border border-line-strong rounded-2xl shadow-modal w-full max-w-sm p-5 space-y-4">
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-semibold text-ink-primary">Keyboard Shortcuts</h3>
                        <button type="button" @click="showShortcutsModal = false" class="text-ink-faint hover:text-ink-primary">✕</button>
                    </div>
                    <div class="space-y-2 text-13 text-ink-secondary">
                        <div class="flex items-center justify-between">
                            <span>Quick search</span>
                            <kbd class="px-2 py-0.5 rounded bg-surface-muted border border-line text-2xs font-medium">⌘ / Ctrl + K</kbd>
                        </div>
                        <div class="flex items-center justify-between">
                            <span>Close open overlay</span>
                            <kbd class="px-2 py-0.5 rounded bg-surface-muted border border-line text-2xs font-medium">Esc</kbd>
                        </div>
                    </div>
                </div>
            </div>

            @yield('modals')
        </div>
    @else
        @yield('content')
    @endif
</body>
</html>
