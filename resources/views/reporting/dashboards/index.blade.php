@extends('layouts.app')

@section('title', 'Custom Dashboards — '.$workspace['name'])

@section('content')
<div
    x-data="dashboardsComponent({
        workspace: @js($workspace),
        canEdit: @js($canEdit),
        dashboards: @js($dashboards),
        activeDashboard: @js($activeDashboard),
        initialWidgets: @js($initialWidgets),
        spaces: @js($spaces),
        lists: @js($lists),
        numericFields: @js($numericFields)
    })"
    @keydown.window.escape="showWidgetModal = false; showDashboardModal = false"
    class="min-h-screen bg-[#F8FAFC] text-slate-900"
>
    {{-- Toast Notification --}}
    <div x-show="toast" x-cloak x-transition
        class="fixed bottom-4 left-4 right-4 sm:left-auto sm:bottom-5 sm:right-5 z-[90] px-4 py-2.5 rounded-xl shadow-modal text-13 font-medium flex items-center justify-center sm:justify-start gap-2"
        :class="toast?.type === 'error' ? 'bg-priority-urgent text-white' : 'bg-ink-primary text-white'">
        <span x-text="toast?.message"></span>
    </div>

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
            <span class="font-semibold text-slate-900 truncate">Custom Dashboards</span>
        </div>

        <div class="flex items-center gap-2 shrink-0">
            <button
                type="button"
                x-show="activeDashboard"
                @click="refreshActiveDashboard()"
                :disabled="loading"
                class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border border-[#E2E8F0] bg-white hover:bg-slate-50 text-xs font-medium text-slate-700 shadow-card disabled:opacity-50 transition"
            >
                <span x-text="loading ? 'Refreshing…' : '↻ Refresh'"></span>
            </button>

            <button
                type="button"
                x-show="canEdit && activeDashboard"
                @click="openCreateWidgetModal()"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#4F46E5] hover:bg-indigo-700 text-white text-xs font-semibold shadow-card transition"
            >
                <span>+ Add Widget</span>
            </button>
        </div>
    </header>

    <main class="max-w-7xl mx-auto px-4 sm:px-6 py-6 sm:py-8 space-y-6">
        {{-- Page Title + Dashboard Switcher Tabs --}}
        <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
            <div>
                <h1 class="text-xl sm:text-2xl font-semibold tracking-tight text-slate-900">Custom Dashboards</h1>
                <p class="text-13 text-slate-500 mt-1">
                    Live workspace reporting across task status, overdue risk, team workload, tracked hours, and custom budget fields.
                </p>
            </div>

            <div x-show="canEdit" class="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    @click="openCreateDashboardModal()"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg border border-[#E2E8F0] bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 shadow-card transition"
                >
                    <span>+ New Dashboard</span>
                </button>
            </div>
        </div>

        {{-- Dashboard Tabs Bar --}}
        <div x-show="dashboards.length > 0" class="bg-white border border-[#E2E8F0] rounded-xl p-2 flex flex-wrap items-center justify-between gap-2 shadow-card">
            <div class="flex items-center gap-1.5 overflow-x-auto no-scrollbar">
                <template x-for="dash in dashboards" :key="dash.id">
                    <button
                        type="button"
                        @click="selectDashboard(dash.id)"
                        class="px-3.5 py-1.5 rounded-lg text-xs font-medium whitespace-nowrap transition"
                        :class="Number(activeDashboard?.id) === Number(dash.id)
                            ? 'bg-indigo-50 text-[#4F46E5] font-semibold'
                            : 'text-slate-600 hover:bg-slate-100'"
                        x-text="dash.name"
                    ></button>
                </template>
            </div>

            <div x-show="canEdit && activeDashboard" class="flex items-center gap-1.5 shrink-0 pl-2 border-l border-[#E2E8F0]">
                <button
                    type="button"
                    @click="openRenameDashboardModal()"
                    class="px-2.5 py-1 rounded-md text-xs font-medium text-slate-500 hover:text-slate-900 hover:bg-slate-100 transition"
                >
                    Rename
                </button>
                <button
                    type="button"
                    @click="deleteActiveDashboard()"
                    class="px-2.5 py-1 rounded-md text-xs font-medium text-rose-600 hover:bg-rose-50 transition"
                >
                    Delete
                </button>
            </div>
        </div>

        {{-- Empty State: No Dashboards Yet --}}
        <div x-show="dashboards.length === 0" class="bg-white border border-[#E2E8F0] rounded-2xl p-10 sm:p-14 text-center space-y-4 shadow-card">
            <div class="w-12 h-12 rounded-2xl bg-indigo-50 border border-indigo-100 text-[#4F46E5] mx-auto flex items-center justify-center">
                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z" />
                </svg>
            </div>
            <div class="space-y-1 max-w-md mx-auto">
                <h2 class="text-base font-semibold text-slate-900">Build your first Executive Dashboard</h2>
                <p class="text-13 text-slate-500">
                    Combine task status charts, overdue monitors, team workload, time tracking summaries, and custom currency field totals in one workspace view.
                </p>
            </div>
            <button
                type="button"
                x-show="canEdit"
                @click="openCreateDashboardModal()"
                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-[#4F46E5] hover:bg-indigo-700 text-white text-xs font-semibold shadow-card transition"
            >
                <span>+ Create Dashboard</span>
            </button>
        </div>

        {{-- Empty State: Dashboard has 0 Widgets --}}
        <div x-show="activeDashboard && widgets.length === 0" x-cloak class="bg-white border border-dashed border-slate-300 rounded-2xl p-10 text-center space-y-3">
            <p class="text-sm font-medium text-slate-700">This dashboard has no widgets yet.</p>
            <p class="text-xs text-slate-500">Add interactive Chart.js visualizations and KPI cards scoped to your workspace, a space, or a specific list.</p>
            <button
                type="button"
                x-show="canEdit"
                @click="openCreateWidgetModal()"
                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-[#4F46E5] hover:bg-indigo-700 text-white text-xs font-semibold shadow-card transition"
            >
                <span>+ Add Widget</span>
            </button>
        </div>

        {{-- Responsive Dashboard Widgets Grid (1-col mobile, 2-col desktop with span-2 wide cards) --}}
        <div
            x-ref="widgetsGrid"
            data-dashboard-widgets-grid
            x-show="activeDashboard && widgets.length > 0"
            x-cloak
            class="grid grid-cols-1 lg:grid-cols-2 gap-4 sm:gap-5"
        >
            <template x-for="(widget, idx) in widgets" :key="widget.id">
                <article
                    data-widget-card
                    :data-widget-id="widget.id"
                    :class="Number(widget.grid_span) === 2 ? 'lg:col-span-2' : ''"
                    class="bg-white border border-[#E2E8F0] rounded-xl p-4 sm:p-5 shadow-card flex flex-col gap-4 transition hover:border-slate-300"
                >
                    {{-- Widget Header --}}
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-start gap-2.5 min-w-0">
                            <span
                                x-show="canEdit"
                                class="widget-drag-handle cursor-grab active:cursor-grabbing text-slate-300 hover:text-slate-500 mt-0.5 select-none"
                                title="Drag to reorder"
                            >⋮⋮</span>
                            <div class="min-w-0">
                                <h3 class="text-sm font-semibold text-slate-900 truncate" x-text="widget.title"></h3>
                                <p class="text-[11px] text-slate-500 mt-0.5" x-text="scopeLabel(widget)"></p>
                            </div>
                        </div>

                        <div class="flex items-center gap-1 shrink-0">
                            <span
                                x-show="widget.type === 'tasks_by_status_pie'"
                                class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 text-[11px] font-semibold tabular-nums mr-1"
                                x-text="`${widget.data?.total ?? 0} tasks`"
                            ></span>
                            <span
                                x-show="widget.type === 'overdue_tasks_bar'"
                                class="px-2 py-0.5 rounded-md bg-rose-50 text-rose-700 border border-rose-200 text-[11px] font-semibold tabular-nums mr-1"
                                x-text="`${widget.data?.total ?? 0} overdue`"
                            ></span>
                            <span
                                x-show="widget.type === 'workload_by_assignee_bar'"
                                class="px-2 py-0.5 rounded-md bg-indigo-50 text-[#4F46E5] text-[11px] font-semibold tabular-nums mr-1"
                                x-text="`${widget.data?.total_active ?? 0} active`"
                            ></span>

                            <template x-if="canEdit">
                                <div class="flex items-center gap-0.5">
                                    <button type="button" @click="moveWidget(idx, -1)" :disabled="idx === 0" title="Move earlier"
                                        class="w-7 h-7 rounded-md text-xs text-slate-400 hover:text-slate-800 hover:bg-slate-100 disabled:opacity-30 transition">↑</button>
                                    <button type="button" @click="moveWidget(idx, 1)" :disabled="idx === widgets.length - 1" title="Move later"
                                        class="w-7 h-7 rounded-md text-xs text-slate-400 hover:text-slate-800 hover:bg-slate-100 disabled:opacity-30 transition">↓</button>
                                    <button type="button" @click="openEditWidgetModal(widget)" title="Edit widget"
                                        class="px-2 py-1 rounded-md text-[11px] font-medium text-slate-500 hover:text-[#4F46E5] hover:bg-indigo-50 transition">Edit</button>
                                    <button type="button" @click="deleteWidget(widget.id)" title="Delete widget"
                                        class="px-1.5 py-1 rounded-md text-xs font-semibold text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition">×</button>
                                </div>
                            </template>
                        </div>
                    </div>

                    {{-- KPI Strip for Time Tracked Summary --}}
                    <div x-show="widget.type === 'time_tracked_summary'" class="grid grid-cols-3 gap-2.5">
                        <div class="rounded-lg bg-[#F8FAFC] border border-[#E2E8F0] p-3">
                            <div class="text-[10.5px] font-medium text-slate-500 uppercase tracking-wide">Total</div>
                            <div class="text-base sm:text-lg font-bold text-slate-900 tabular-nums mt-0.5"
                                x-text="formatDurationHuman(widget.data?.total_seconds)"></div>
                        </div>
                        <div class="rounded-lg bg-emerald-50/70 border border-emerald-200/70 p-3">
                            <div class="text-[10.5px] font-medium text-emerald-700 uppercase tracking-wide">Billable</div>
                            <div class="text-base sm:text-lg font-bold text-emerald-900 tabular-nums mt-0.5"
                                x-text="formatDurationHuman(widget.data?.billable_seconds)"></div>
                        </div>
                        <div class="rounded-lg bg-slate-50 border border-[#E2E8F0] p-3">
                            <div class="text-[10.5px] font-medium text-slate-500 uppercase tracking-wide">Non-Billable</div>
                            <div class="text-base sm:text-lg font-bold text-slate-700 tabular-nums mt-0.5"
                                x-text="formatDurationHuman(widget.data?.non_billable_seconds)"></div>
                        </div>
                    </div>

                    {{-- KPI Strip for Budget / Numeric Custom Field Sum --}}
                    <div x-show="widget.type === 'budget_custom_field_sum'" class="grid grid-cols-3 gap-2.5">
                        <div class="rounded-lg bg-indigo-50/70 border border-indigo-200/70 p-3 col-span-2 sm:col-span-1">
                            <div class="text-[10.5px] font-medium text-[#4F46E5] uppercase tracking-wide truncate"
                                x-text="widget.data?.field_name || 'Total'"></div>
                            <div class="text-base sm:text-lg font-bold text-slate-900 tabular-nums mt-0.5"
                                x-text="formatNumber(widget.data?.total_amount, widget.data?.field_type === 'currency')"></div>
                        </div>
                        <div class="rounded-lg bg-[#F8FAFC] border border-[#E2E8F0] p-3">
                            <div class="text-[10.5px] font-medium text-slate-500 uppercase tracking-wide">Entries</div>
                            <div class="text-base sm:text-lg font-bold text-slate-900 tabular-nums mt-0.5"
                                x-text="widget.data?.tasks_with_value ?? 0"></div>
                        </div>
                        <div class="rounded-lg bg-[#F8FAFC] border border-[#E2E8F0] p-3 col-span-3 sm:col-span-1">
                            <div class="text-[10.5px] font-medium text-slate-500 uppercase tracking-wide">Average</div>
                            <div class="text-base sm:text-lg font-bold text-slate-700 tabular-nums mt-0.5"
                                x-text="formatNumber(widget.data?.average_amount, widget.data?.field_type === 'currency')"></div>
                        </div>
                    </div>

                    {{-- Interactive Chart.js Canvas --}}
                    <div
                        class="relative w-full"
                        :class="(widget.type === 'time_tracked_summary' || widget.type === 'budget_custom_field_sum') ? 'h-48' : 'h-64'"
                    >
                        <canvas
                            x-show="hasChartData(widget)"
                            :data-widget-canvas="widget.id"
                            class="w-full h-full"
                        ></canvas>
                        <div
                            x-show="!hasChartData(widget)"
                            class="h-full rounded-lg bg-[#F8FAFC] border border-dashed border-[#E2E8F0] flex items-center justify-center text-xs text-slate-400"
                        >
                            No data matches this widget’s current scope yet.
                        </div>
                    </div>
                </article>
            </template>
        </div>
    </main>

    {{-- Create / Rename Dashboard Modal --}}
    <div x-show="showDashboardModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/45 backdrop-blur-sm p-4">
        <form @submit.prevent="saveDashboard()" @click.outside="showDashboardModal = false"
            class="bg-white border border-[#E2E8F0] rounded-2xl shadow-modal w-[95vw] sm:w-full max-w-sm p-5 sm:p-6 space-y-4">
            <div class="flex items-center justify-between">
                <h3 class="text-base font-semibold text-slate-900" x-text="editingDashboardId ? 'Rename Dashboard' : 'New Dashboard'"></h3>
                <button type="button" @click="showDashboardModal = false" class="text-slate-400 hover:text-slate-700">✕</button>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1.5">Dashboard name</label>
                <input
                    type="text"
                    x-model="dashboardFormName"
                    required
                    placeholder="e.g. Executive Pulse"
                    class="w-full text-base sm:text-sm rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-[#4F46E5]"
                >
            </div>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" @click="showDashboardModal = false"
                    class="px-3.5 py-2 rounded-lg border border-[#E2E8F0] text-xs font-medium text-slate-600 hover:bg-slate-50">Cancel</button>
                <button type="submit" :disabled="saving"
                    class="px-4 py-2 rounded-lg bg-[#4F46E5] hover:bg-indigo-700 text-white text-xs font-semibold disabled:opacity-50"
                    x-text="saving ? 'Saving…' : (editingDashboardId ? 'Save' : 'Create Dashboard')"></button>
            </div>
        </form>
    </div>

    {{-- Add / Edit Widget Modal --}}
    <div x-show="showWidgetModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/45 backdrop-blur-sm p-3 sm:p-4">
        <form @submit.prevent="saveWidget()" @click.outside="showWidgetModal = false"
            class="bg-white border border-[#E2E8F0] rounded-2xl shadow-modal w-[95vw] sm:w-full max-w-xl max-h-[90dvh] overflow-y-auto p-5 sm:p-6 space-y-5">
            <div class="flex items-center justify-between border-b border-[#E2E8F0] pb-3">
                <h3 class="text-base font-semibold text-slate-900" x-text="editingWidgetId ? 'Edit Widget' : 'Add Dashboard Widget'"></h3>
                <button type="button" @click="showWidgetModal = false" class="text-slate-400 hover:text-slate-700">✕</button>
            </div>

            {{-- Widget Type Selector Cards --}}
            <div class="space-y-2">
                <label class="block text-xs font-semibold uppercase tracking-wider text-slate-500">1. Choose Widget Type</label>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <template x-for="wt in widgetTypes" :key="wt.value">
                        <button
                            type="button"
                            @click="onWidgetTypeSelected(wt.value)"
                            class="text-left p-3 rounded-xl border transition"
                            :class="widgetForm.type === wt.value
                                ? 'border-[#4F46E5] bg-indigo-50/60 ring-1 ring-[#4F46E5]'
                                : 'border-[#E2E8F0] hover:border-slate-300 bg-white'"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-semibold text-slate-900" x-text="wt.label"></span>
                                <span class="text-[10px] px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-medium" x-text="wt.badge"></span>
                            </div>
                            <p class="text-[11px] text-slate-500 mt-1 leading-snug" x-text="wt.description"></p>
                        </button>
                    </template>
                </div>
            </div>

            {{-- Title & Layout Width --}}
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div class="sm:col-span-2">
                    <label class="block text-xs font-medium text-slate-600 mb-1">Widget Title</label>
                    <input
                        type="text"
                        x-model="widgetForm.title"
                        required
                        placeholder="e.g. Sprint Status Overview"
                        class="w-full text-base sm:text-xs rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-[#4F46E5]"
                    >
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Card Width</label>
                    <select x-model.number="widgetForm.grid_span"
                        class="w-full text-base sm:text-xs rounded-lg border border-slate-300 px-2.5 py-2 bg-white outline-none focus:border-[#4F46E5]">
                        <option :value="1">Half width (1 col)</option>
                        <option :value="2">Full width (2 cols)</option>
                    </select>
                </div>
            </div>

            {{-- Scope & Date Range --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Data Scope</label>
                    <select x-model="widgetForm.scope_mode"
                        class="w-full text-base sm:text-xs rounded-lg border border-slate-300 px-2.5 py-2 bg-white outline-none focus:border-[#4F46E5]">
                        <option value="workspace">Entire Workspace</option>
                        <option value="space">Specific Space</option>
                        <option value="list">Specific List</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Date Range</label>
                    <select x-model="widgetForm.date_range"
                        class="w-full text-base sm:text-xs rounded-lg border border-slate-300 px-2.5 py-2 bg-white outline-none focus:border-[#4F46E5]">
                        <option value="all">All time</option>
                        <option value="7d">Last 7 days</option>
                        <option value="30d">Last 30 days</option>
                        <option value="90d">Last 90 days</option>
                        <option value="this_month">This month</option>
                    </select>
                </div>

                <div x-show="widgetForm.scope_mode === 'space'" class="sm:col-span-2">
                    <label class="block text-xs font-medium text-slate-600 mb-1">Select Space</label>
                    <select x-model="widgetForm.space_id"
                        class="w-full text-base sm:text-xs rounded-lg border border-slate-300 px-2.5 py-2 bg-white outline-none focus:border-[#4F46E5]">
                        <option value="">Choose space…</option>
                        <template x-for="sp in spaces" :key="sp.id">
                            <option :value="String(sp.id)" x-text="sp.name"></option>
                        </template>
                    </select>
                </div>

                <div x-show="widgetForm.scope_mode === 'list'" class="sm:col-span-2">
                    <label class="block text-xs font-medium text-slate-600 mb-1">Select Task List</label>
                    <select x-model="widgetForm.task_list_id"
                        class="w-full text-base sm:text-xs rounded-lg border border-slate-300 px-2.5 py-2 bg-white outline-none focus:border-[#4F46E5]">
                        <option value="">Choose list…</option>
                        <template x-for="lst in lists" :key="lst.id">
                            <option :value="String(lst.id)" x-text="lst.name"></option>
                        </template>
                    </select>
                </div>

                <div x-show="widgetForm.type === 'budget_custom_field_sum'" class="sm:col-span-2">
                    <label class="block text-xs font-medium text-slate-600 mb-1">Numeric / Currency Custom Field</label>
                    <select x-model="widgetForm.custom_field_id"
                        class="w-full text-base sm:text-xs rounded-lg border border-slate-300 px-2.5 py-2 bg-white outline-none focus:border-[#4F46E5]">
                        <option value="">All numeric &amp; currency fields in scope</option>
                        <template x-for="cf in numericFields" :key="cf.id">
                            <option :value="String(cf.id)" x-text="`${cf.name} (${cf.type})${cf.list_name ? ' — ' + cf.list_name : ''}`"></option>
                        </template>
                    </select>
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t border-[#E2E8F0]">
                <button type="button" @click="showWidgetModal = false"
                    class="px-3.5 py-2 rounded-lg border border-[#E2E8F0] text-xs font-medium text-slate-600 hover:bg-slate-50">Cancel</button>
                <button type="submit" :disabled="saving"
                    class="px-4 py-2 rounded-lg bg-[#4F46E5] hover:bg-indigo-700 text-white text-xs font-semibold disabled:opacity-50"
                    x-text="saving ? 'Saving…' : (editingWidgetId ? 'Save Changes' : 'Add Widget')"></button>
            </div>
        </form>
    </div>
</div>
@endsection
