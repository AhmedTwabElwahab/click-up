@extends('layouts.app')

@section('title', 'Activity Log — '.$workspace['name'])

@section('content')
<div
    x-data="workspaceActivity({
        workspace: @js($workspace),
        members: @js($members),
        events: @js($events),
        initialFeed: @js($initialFeed)
    })"
    class="min-h-screen bg-[#F8FAFC] text-slate-900"
>
    {{-- Top Navigation Header --}}
    <header class="sticky top-0 z-30 h-14 bg-white border-b border-[#E2E8F0] px-4 sm:px-6 flex items-center justify-between gap-2">
        <div class="flex items-center gap-2 sm:gap-3 text-13 min-w-0">
            <a href="{{ route('app.index') }}"
                class="inline-flex items-center gap-1.5 px-2.5 py-2 sm:py-1.5 rounded-lg text-slate-600 hover:text-slate-900 hover:bg-slate-100 font-medium transition shrink-0">
                <span>←</span>
                <span class="hidden sm:inline">Back to Workspace</span>
                <span class="sm:hidden">Back</span>
            </a>
            <span class="hidden sm:inline text-slate-300">/</span>
            <span class="hidden sm:inline font-medium text-slate-500 truncate">{{ $workspace['name'] }}</span>
            <span class="text-slate-300">/</span>
            <span class="font-semibold text-slate-900 truncate">Activity Log</span>
        </div>

        <div class="text-xs text-slate-500 tabular-nums shrink-0">
            <span x-text="`${meta.total} events`"></span>
        </div>
    </header>

    <main class="max-w-4xl mx-auto px-4 sm:px-6 py-6 sm:py-8 space-y-5 sm:space-y-6">
        {{-- Page Title --}}
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-xl sm:text-2xl font-semibold tracking-tight text-slate-900">Workspace Activity</h1>
                <p class="text-13 text-slate-500 mt-1">
                    Chronological audit trail across spaces, tasks, proofing reviews, time entries, and team roles.
                </p>
            </div>
        </div>

        {{-- Filter Bar Card --}}
        <div class="bg-white border border-[#E2E8F0] rounded-xl p-3.5 sm:p-4 shadow-card grid grid-cols-1 sm:flex sm:flex-wrap items-stretch sm:items-center gap-2.5 sm:gap-3">
            <select
                x-model="filters.user_id"
                @change="applyFilters()"
                aria-label="Filter by member"
                class="w-full sm:w-auto text-base sm:text-xs font-medium bg-white border border-[#E2E8F0] rounded-lg px-3 py-2 text-slate-700 outline-none focus:border-[#4F46E5]"
            >
                <option value="">All members</option>
                <template x-for="m in members" :key="m.id">
                    <option :value="m.id" x-text="m.name"></option>
                </template>
            </select>

            <select
                x-model="filters.event"
                @change="applyFilters()"
                aria-label="Filter by event"
                class="w-full sm:w-auto text-base sm:text-xs font-medium bg-white border border-[#E2E8F0] rounded-lg px-3 py-2 text-slate-700 outline-none focus:border-[#4F46E5]"
            >
                <option value="">All event types</option>
                <template x-for="ev in events" :key="ev">
                    <option :value="ev" x-text="activityEventLabel(ev)"></option>
                </template>
            </select>

            <div class="grid grid-cols-[1fr_auto_1fr] sm:flex items-center gap-1.5 text-xs text-slate-500">
                <input
                    type="date"
                    x-model="filters.date_from"
                    @change="applyFilters()"
                    aria-label="From date"
                    class="w-full sm:w-auto bg-white border border-[#E2E8F0] rounded-lg px-2.5 py-2 sm:py-1.5 text-base sm:text-xs text-slate-700 outline-none focus:border-[#4F46E5]"
                >
                <span class="text-center">→</span>
                <input
                    type="date"
                    x-model="filters.date_to"
                    @change="applyFilters()"
                    aria-label="To date"
                    class="w-full sm:w-auto bg-white border border-[#E2E8F0] rounded-lg px-2.5 py-2 sm:py-1.5 text-base sm:text-xs text-slate-700 outline-none focus:border-[#4F46E5]"
                >
            </div>

            <button
                type="button"
                x-show="hasFilters()"
                x-cloak
                @click="resetFilters()"
                class="sm:ml-auto text-left sm:text-right text-xs font-medium text-[#4F46E5] hover:underline py-1"
            >
                Reset filters
            </button>

            <span x-show="loading" x-cloak class="sm:ml-auto text-xs text-[#4F46E5] animate-pulse">Loading…</span>
        </div>

        {{-- Day-Grouped Vertical Timeline --}}
        <div class="space-y-8">
            <template x-for="group in groupedByDay()" :key="group.label">
                <section class="space-y-3">
                    <div class="flex items-center gap-3">
                        <h2 class="text-xs font-semibold uppercase tracking-wider text-slate-500" x-text="group.label"></h2>
                        <div class="flex-1 h-px bg-[#E2E8F0]"></div>
                    </div>

                    <div class="relative pl-6 space-y-3 before:content-[''] before:absolute before:left-[11px] before:top-3 before:bottom-3 before:w-px before:bg-[#E2E8F0]">
                        <template x-for="item in group.items" :key="item.id">
                            <article class="relative bg-white border border-[#E2E8F0] rounded-xl p-4 shadow-card hover:border-slate-300 transition">
                                <span class="absolute -left-[19px] top-5 w-2.5 h-2.5 rounded-full bg-[#4F46E5] ring-4 ring-[#F8FAFC]"></span>

                                <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-2 sm:gap-4">
                                    <div class="flex items-start gap-3 min-w-0">
                                        <span class="w-8 h-8 rounded-full bg-indigo-50 border border-indigo-100 text-[#4F46E5] text-xs font-semibold flex items-center justify-center shrink-0 mt-0.5"
                                            x-text="initials(item.user?.name || 'System')"></span>

                                        <div class="min-w-0 space-y-1.5">
                                            <p class="text-13 text-slate-700 leading-relaxed break-words">
                                                <span class="font-semibold text-slate-900" x-text="item.user?.name || 'System'"></span>
                                                <span class="mx-1 text-slate-500" x-text="activityActionPhrase(item)"></span>
                                                <span class="font-semibold text-slate-900" x-text="item.subject_title"></span>
                                            </p>

                                            {{-- Visual Old -> New Status Pills --}}
                                            <div x-show="item.event === 'status_changed' && item.properties?.old && item.properties?.new"
                                                class="flex flex-wrap items-center gap-2 pt-0.5">
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-md border text-2xs font-medium"
                                                    :class="activityStatusPillClass(item.properties?.old?.type)"
                                                    x-text="item.properties?.old?.name"></span>
                                                <span class="text-xs text-slate-400">→</span>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-md border text-2xs font-medium"
                                                    :class="activityStatusPillClass(item.properties?.new?.type)"
                                                    x-text="item.properties?.new?.name"></span>
                                            </div>

                                            {{-- Comment / Proofing Excerpt --}}
                                            <p x-show="item.properties?.excerpt"
                                                class="text-xs text-slate-500 bg-[#F8FAFC] border border-[#E2E8F0] rounded-lg px-3 py-1.5 italic break-words"
                                                x-text="`“${item.properties.excerpt}”`"></p>
                                        </div>
                                    </div>

                                    <div class="flex sm:block items-center justify-between pl-11 sm:pl-0 sm:text-right shrink-0 sm:space-y-1">
                                        <span class="block text-2xs text-slate-400 tabular-nums"
                                            :title="item.created_at"
                                            x-text="activityRelativeTime(item.created_at)"></span>
                                        <span class="inline-block px-1.5 py-0.5 rounded text-[10px] font-medium bg-slate-100 text-slate-500"
                                            x-text="item.subject_type"></span>
                                    </div>
                                </div>
                            </article>
                        </template>
                    </div>
                </section>
            </template>

            <div x-show="!loading && items.length === 0" class="bg-white border border-[#E2E8F0] rounded-xl p-12 text-center text-13 text-slate-400">
                No activity events recorded for the selected filters yet.
            </div>
        </div>

        {{-- Pagination / Load More --}}
        <div x-show="meta.current_page < meta.last_page" class="flex justify-center pt-2">
            <button
                type="button"
                @click="loadMore()"
                :disabled="loadingMore"
                class="px-4 py-2 rounded-lg bg-white border border-[#E2E8F0] hover:bg-slate-50 text-xs font-medium text-slate-700 shadow-card disabled:opacity-50 transition"
                x-text="loadingMore ? 'Loading more…' : `Load older activity (${meta.total - items.length} remaining)`"
            ></button>
        </div>
    </main>
</div>
@endsection
