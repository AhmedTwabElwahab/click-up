@extends('layouts.app')

@section('content')
<div
    x-data="toolsShell({ taskLists: @js($taskLists) })"
    @keydown.window.escape="convertModalOpen = false; mobileToolsNavOpen = false"
    class="min-h-screen bg-[#F8FAFC] text-slate-900 flex flex-col"
>
    {{-- Global Toast --}}
    <div x-show="toast" x-cloak x-transition
        class="fixed bottom-4 left-4 right-4 sm:left-auto sm:bottom-5 sm:right-5 z-[90] px-4 py-2.5 rounded-xl shadow-modal text-13 font-medium flex items-center justify-center sm:justify-start"
        :class="toast?.type === 'error' ? 'bg-rose-600 text-white' : 'bg-slate-900 text-white'">
        <span x-text="toast?.message"></span>
    </div>

    {{-- Sticky Responsive Header (Hidden on Print) --}}
    <header class="sticky top-0 z-30 h-14 bg-white border-b border-[#E2E8F0] px-3 sm:px-6 flex items-center justify-between gap-2 print:hidden">
        <div class="flex items-center gap-2 sm:gap-3 text-13 min-w-0">
            <button
                type="button"
                @click="mobileToolsNavOpen = !mobileToolsNavOpen"
                aria-label="Open tools navigation"
                class="lg:hidden min-w-[40px] min-h-[40px] -ml-1 rounded-lg inline-flex items-center justify-center text-slate-600 hover:bg-slate-100 shrink-0"
            >
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
                </svg>
            </button>

            <a href="{{ route('app.index') }}"
                class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg text-slate-600 hover:text-slate-900 hover:bg-slate-100 font-medium transition shrink-0">
                <span>←</span>
                <span class="hidden sm:inline">Workspace</span>
            </a>

            <span class="text-slate-300">/</span>
            <a href="{{ route('tools.index') }}" class="font-medium text-slate-500 hover:text-[#4F46E5] transition shrink-0">Tools</a>
            @hasSection('tool_crumb')
                <span class="text-slate-300">/</span>
                <span class="font-semibold text-slate-900 truncate">@yield('tool_crumb')</span>
            @endif
        </div>

        <div class="flex items-center gap-2 text-xs text-slate-500 shrink-0">
            <span class="hidden md:inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[11px] font-medium">
                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                Shared Globally
            </span>
            <span class="hidden sm:inline font-medium text-slate-700">{{ $currentUser['name'] }}</span>
        </div>
    </header>

    {{-- Mobile Tools Drawer Backdrop --}}
    <div
        x-show="mobileToolsNavOpen"
        x-cloak
        x-transition.opacity.duration.150ms
        @click="mobileToolsNavOpen = false"
        class="fixed inset-0 z-40 bg-slate-900/40 lg:hidden print:hidden"
    ></div>

    <div class="flex-1 flex min-h-0">
        {{-- Responsive Left Tools Rail (Off-Canvas on < lg, Static Rail on lg+) --}}
        <aside
            :class="mobileToolsNavOpen ? 'translate-x-0 shadow-modal' : '-translate-x-full lg:translate-x-0'"
            class="fixed inset-y-0 left-0 z-50 lg:static lg:z-auto w-[250px] max-w-[85vw] bg-white border-r border-[#E2E8F0] p-3 flex flex-col gap-1 transition-transform duration-200 ease-out shrink-0 print:hidden"
        >
            <div class="flex items-center justify-between px-2 py-2 lg:py-1 mb-1">
                <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Workspace Tools · الأدوات</span>
                <button type="button" @click="mobileToolsNavOpen = false" class="lg:hidden min-w-[36px] min-h-[36px] rounded-lg inline-flex items-center justify-center text-slate-500">✕</button>
            </div>

            @foreach ($toolsNav as $item)
                <a
                    href="{{ route($item['route']) }}"
                    @click="mobileToolsNavOpen = false"
                    class="flex flex-col px-3 py-2 rounded-lg text-13 transition {{ $activeTool === $item['slug'] ? 'bg-indigo-50 text-[#4F46E5] font-semibold' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}"
                >
                    <span class="truncate">{{ $item['label'] }}</span>
                    <span class="text-[11px] {{ $activeTool === $item['slug'] ? 'text-indigo-500' : 'text-slate-400' }} truncate">{{ $item['ar_label'] }}</span>
                </a>
            @endforeach
        </aside>

        {{-- Main Tool Canvas --}}
        <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 max-w-6xl mx-auto w-full">
            @yield('tool_content')
        </main>
    </div>

    {{-- Reusable "Convert to Task" Modal -> POST /lists/{list}/tasks --}}
    <div
        data-convert-to-task-modal
        x-show="convertModalOpen"
        x-cloak
        x-transition.opacity.duration.150ms
        class="fixed inset-0 z-[80] bg-slate-900/45 backdrop-blur-sm flex items-center justify-center p-3 sm:p-4 print:hidden"
    >
        <form
            @submit.prevent="submitConvertToTask()"
            @click.outside="if (!convertingTask) convertModalOpen = false"
            class="bg-white border border-[#E2E8F0] rounded-2xl shadow-modal w-[95vw] max-w-md overflow-hidden"
        >
            <div class="px-5 py-4 border-b border-[#E2E8F0] flex items-center justify-between gap-2">
                <div>
                    <h3 class="text-base font-semibold text-slate-900">Convert to Workspace Task</h3>
                    <p class="text-xs text-slate-500">Push this action item straight into any Task List.</p>
                </div>
                <button type="button" @click="convertModalOpen = false" class="min-w-[36px] min-h-[36px] rounded-lg inline-flex items-center justify-center text-slate-400 hover:text-slate-700">✕</button>
            </div>

            <div class="p-5 space-y-3.5">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Target Task List</label>
                    <select
                        x-model="convertForm.list_id"
                        required
                        class="w-full text-base sm:text-13 rounded-lg border border-[#E2E8F0] px-3 py-2 bg-white outline-none focus:border-[#4F46E5]"
                    >
                        <option value="">Choose a list…</option>
                        <template x-for="tl in taskLists" :key="tl.id">
                            <option :value="tl.id" x-text="`${tl.space_name} / ${tl.name}`"></option>
                        </template>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Task Title</label>
                    <input
                        type="text"
                        x-model="convertForm.title"
                        required
                        class="w-full text-base sm:text-13 rounded-lg border border-[#E2E8F0] px-3 py-2 outline-none focus:border-[#4F46E5]"
                    >
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Description / Context</label>
                    <textarea
                        x-model="convertForm.description"
                        rows="3"
                        class="w-full text-base sm:text-13 rounded-lg border border-[#E2E8F0] px-3 py-2 outline-none focus:border-[#4F46E5] resize-none"
                    ></textarea>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Priority</label>
                        <select
                            x-model="convertForm.priority"
                            class="w-full text-base sm:text-13 rounded-lg border border-[#E2E8F0] px-3 py-2 bg-white outline-none focus:border-[#4F46E5]"
                        >
                            <option value="urgent">Urgent</option>
                            <option value="high">High</option>
                            <option value="normal">Normal</option>
                            <option value="low">Low</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Due Date</label>
                        <input
                            type="date"
                            x-model="convertForm.due_date"
                            class="w-full text-base sm:text-13 rounded-lg border border-[#E2E8F0] px-3 py-2 outline-none focus:border-[#4F46E5]"
                        >
                    </div>
                </div>
            </div>

            <div class="px-5 py-3.5 bg-[#F8FAFC] border-t border-[#E2E8F0] flex items-center justify-end gap-2">
                <button type="button" @click="convertModalOpen = false" :disabled="convertingTask"
                    class="min-h-[40px] sm:min-h-0 px-3.5 py-2 rounded-lg border border-[#E2E8F0] bg-white text-xs font-medium text-slate-600 hover:bg-slate-50">
                    Cancel
                </button>
                <button type="submit" :disabled="convertingTask || !taskLists.length"
                    class="min-h-[40px] sm:min-h-0 px-4 py-2 rounded-lg bg-[#4F46E5] hover:bg-indigo-700 text-white text-xs font-semibold shadow-sm disabled:opacity-50 transition"
                    x-text="convertingTask ? 'Creating…' : 'Create Task'">
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
