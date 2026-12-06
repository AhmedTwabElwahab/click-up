let chartsModulePromise = null;
let sortableModulePromise = null;

function loadChartsModule() {
    chartsModulePromise ??= import('../views/dashboardCharts');
    return chartsModulePromise;
}

function loadSortable() {
    sortableModulePromise ??= import('sortablejs').then((m) => m.default);
    return sortableModulePromise;
}

const WIDGET_TYPES = [
    {
        value: 'tasks_by_status_pie',
        label: 'Tasks by Status',
        badge: 'Doughnut Chart',
        description: 'Distribution of tasks across open, in-progress, and closed statuses.',
    },
    {
        value: 'overdue_tasks_bar',
        label: 'Overdue Tasks',
        badge: 'Bar Chart',
        description: 'Incomplete tasks past their due date grouped by list or priority.',
    },
    {
        value: 'workload_by_assignee_bar',
        label: 'Workload by Assignee',
        badge: 'Stacked Bar',
        description: 'Active vs. completed tasks assigned to each team member.',
    },
    {
        value: 'time_tracked_summary',
        label: 'Time Tracked Summary',
        badge: 'KPI + Chart',
        description: 'Total, billable, and non-billable logged time with per-member hours.',
    },
    {
        value: 'budget_custom_field_sum',
        label: 'Budget & Numeric Sum',
        badge: 'KPI + Chart',
        description: 'Aggregated total & average for any numeric or currency custom field.',
    },
];

export default function dashboardsComponent(config) {
    const chartInstances = new Map();
    let sortableInstance = null;

    return {
        workspace: config.workspace,
        canEdit: Boolean(config.canEdit),
        dashboards: config.dashboards || [],
        activeDashboard: config.activeDashboard || null,
        widgets: config.initialWidgets || [],
        spaces: config.spaces || [],
        lists: config.lists || [],
        numericFields: config.numericFields || [],
        widgetTypes: WIDGET_TYPES,

        loading: false,
        saving: false,
        toast: null,

        // Dashboard Modal
        showDashboardModal: false,
        editingDashboardId: null,
        dashboardFormName: '',

        // Widget Modal (Create & Edit)
        showWidgetModal: false,
        editingWidgetId: null,
        widgetForm: {
            title: '',
            type: 'tasks_by_status_pie',
            grid_span: 1,
            scope_mode: 'workspace',
            space_id: '',
            task_list_id: '',
            custom_field_id: '',
            date_range: 'all',
        },

        async init() {
            await this.$nextTick();
            await this.renderAllCharts();
            await this.initWidgetSortable();
        },

        destroy() {
            this.destroyAllCharts();
            if (sortableInstance) {
                try { sortableInstance.destroy(); } catch {}
                sortableInstance = null;
            }
        },

        csrfToken() {
            return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        },

        notify(message, type = 'success') {
            this.toast = { message, type };
            setTimeout(() => {
                if (this.toast?.message === message) this.toast = null;
            }, 3500);
        },

        async api(url, options = {}) {
            const res = await fetch(url, {
                credentials: 'same-origin',
                ...options,
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': this.csrfToken(),
                    ...(options.headers || {}),
                },
            });

            const payload = await res.json().catch(() => ({}));
            if (!res.ok) {
                const firstErr = payload.errors ? Object.values(payload.errors)[0]?.[0] : null;
                const msg = firstErr || payload.message || `Request failed (${res.status})`;
                this.notify(msg, 'error');
                throw new Error(msg);
            }

            return payload;
        },

        destroyAllCharts() {
            for (const inst of chartInstances.values()) {
                try { inst.destroy(); } catch {}
            }
            chartInstances.clear();
        },

        async renderAllCharts() {
            this.destroyAllCharts();
            if (!this.widgets.length) return;

            const { renderWidgetChart } = await loadChartsModule();
            for (const widget of this.widgets) {
                const canvas = document.querySelector(`[data-widget-canvas="${widget.id}"]`);
                if (!canvas) continue;
                const instance = await renderWidgetChart(canvas, widget);
                if (instance) {
                    chartInstances.set(widget.id, instance);
                }
            }
        },

        async initWidgetSortable() {
            if (!this.canEdit) return;
            if (sortableInstance) {
                try { sortableInstance.destroy(); } catch {}
                sortableInstance = null;
            }

            const gridEl = this.$refs.widgetsGrid;
            if (!gridEl || !this.activeDashboard) return;

            const Sortable = await loadSortable();
            sortableInstance = Sortable.create(gridEl, {
                handle: '.widget-drag-handle',
                animation: 160,
                delay: 140,
                delayOnTouchOnly: true,
                draggable: '[data-widget-card]',
                ghostClass: 'opacity-40',
                onEnd: async () => {
                    const ids = Array.from(gridEl.querySelectorAll('[data-widget-card]'))
                        .map((el) => Number(el.dataset.widgetId))
                        .filter(Boolean);
                    if (!ids.length || !this.activeDashboard) return;

                    const byId = new Map(this.widgets.map((w) => [Number(w.id), w]));
                    this.widgets = ids.map((id, idx) => ({ ...byId.get(id), order: idx })).filter((w) => w.id);

                    await this.persistWidgetOrder(ids);
                    await this.$nextTick();
                    await this.renderAllCharts();
                },
            });
        },

        async persistWidgetOrder(ids) {
            if (!this.activeDashboard || !ids.length) return;
            await this.api(`/dashboards/${this.activeDashboard.id}/widgets/reorder`, {
                method: 'PATCH',
                body: JSON.stringify({ ids }),
            });
        },

        async moveWidget(index, delta) {
            if (!this.canEdit) return;
            const target = index + delta;
            if (target < 0 || target >= this.widgets.length) return;

            const copy = [...this.widgets];
            const [item] = copy.splice(index, 1);
            copy.splice(target, 0, item);
            this.widgets = copy;

            await this.persistWidgetOrder(copy.map((w) => Number(w.id)));
            await this.$nextTick();
            await this.renderAllCharts();
            this.notify('Widget order saved');
        },

        // Dashboard CRUD
        openCreateDashboardModal() {
            this.editingDashboardId = null;
            this.dashboardFormName = '';
            this.showDashboardModal = true;
        },

        openRenameDashboardModal() {
            if (!this.activeDashboard) return;
            this.editingDashboardId = this.activeDashboard.id;
            this.dashboardFormName = this.activeDashboard.name;
            this.showDashboardModal = true;
        },

        async saveDashboard() {
            const name = (this.dashboardFormName || '').trim();
            if (!name || this.saving) return;

            this.saving = true;
            try {
                if (this.editingDashboardId) {
                    const res = await this.api(`/dashboards/${this.editingDashboardId}`, {
                        method: 'PATCH',
                        body: JSON.stringify({ name }),
                    });
                    const updated = res.dashboard;
                    const idx = this.dashboards.findIndex((d) => Number(d.id) === Number(updated.id));
                    if (idx >= 0) this.dashboards[idx] = { ...this.dashboards[idx], ...updated };
                    if (Number(this.activeDashboard?.id) === Number(updated.id)) {
                        this.activeDashboard = { ...this.activeDashboard, ...updated };
                    }
                    this.notify('Dashboard renamed');
                } else {
                    const res = await this.api('/dashboards', {
                        method: 'POST',
                        body: JSON.stringify({ name }),
                    });
                    this.dashboards.push(res.dashboard);
                    this.activeDashboard = res.dashboard;
                    this.widgets = [];
                    this.destroyAllCharts();
                    await this.$nextTick();
                    await this.initWidgetSortable();
                    this.notify('Dashboard created');
                }
                this.showDashboardModal = false;
            } finally {
                this.saving = false;
            }
        },

        async selectDashboard(dashboardId) {
            if (Number(this.activeDashboard?.id) === Number(dashboardId)) return;
            this.loading = true;
            try {
                const res = await this.api(`/dashboards/${dashboardId}`);
                this.activeDashboard = res.dashboard;
                this.widgets = res.widgets || [];
                await this.$nextTick();
                await this.renderAllCharts();
                await this.initWidgetSortable();
            } finally {
                this.loading = false;
            }
        },

        async refreshActiveDashboard() {
            if (!this.activeDashboard) return;
            this.loading = true;
            try {
                const res = await this.api(`/dashboards/${this.activeDashboard.id}`);
                this.activeDashboard = res.dashboard;
                this.widgets = res.widgets || [];
                await this.$nextTick();
                await this.renderAllCharts();
                this.notify('Dashboard refreshed');
            } finally {
                this.loading = false;
            }
        },

        async deleteActiveDashboard() {
            if (!this.activeDashboard || !confirm(`Delete dashboard “${this.activeDashboard.name}” and all its widgets?`)) {
                return;
            }
            const removedId = Number(this.activeDashboard.id);
            await this.api(`/dashboards/${removedId}`, { method: 'DELETE' });
            this.dashboards = this.dashboards.filter((d) => Number(d.id) !== removedId);
            this.destroyAllCharts();

            if (this.dashboards.length > 0) {
                this.activeDashboard = null;
                await this.selectDashboard(this.dashboards[0].id);
            } else {
                this.activeDashboard = null;
                this.widgets = [];
            }
            this.notify('Dashboard deleted');
        },

        // Widget CRUD
        openCreateWidgetModal() {
            if (!this.activeDashboard) {
                this.openCreateDashboardModal();
                return;
            }
            this.editingWidgetId = null;
            this.widgetForm = {
                title: 'Tasks by Status',
                type: 'tasks_by_status_pie',
                grid_span: 1,
                scope_mode: 'workspace',
                space_id: '',
                task_list_id: '',
                custom_field_id: this.numericFields[0]?.id ? String(this.numericFields[0].id) : '',
                date_range: 'all',
            };
            this.showWidgetModal = true;
        },

        openEditWidgetModal(widget) {
            const cfg = widget.config || {};
            let scopeMode = 'workspace';
            if (cfg.task_list_id) scopeMode = 'list';
            else if (cfg.space_id) scopeMode = 'space';

            this.editingWidgetId = widget.id;
            this.widgetForm = {
                title: widget.title || '',
                type: widget.type || 'tasks_by_status_pie',
                grid_span: Number(widget.grid_span || 1),
                scope_mode: scopeMode,
                space_id: cfg.space_id ? String(cfg.space_id) : '',
                task_list_id: cfg.task_list_id ? String(cfg.task_list_id) : '',
                custom_field_id: cfg.custom_field_id ? String(cfg.custom_field_id) : '',
                date_range: cfg.date_range || 'all',
            };
            this.showWidgetModal = true;
        },

        onWidgetTypeSelected(type) {
            const prevDefault = this.widgetTypes.find((t) => t.value === this.widgetForm.type)?.label;
            this.widgetForm.type = type;
            const nextDefault = this.widgetTypes.find((t) => t.value === type)?.label || '';
            if (!this.editingWidgetId && (!this.widgetForm.title.trim() || this.widgetForm.title === prevDefault)) {
                this.widgetForm.title = nextDefault;
            }
        },

        async saveWidget() {
            if (!this.activeDashboard || !this.widgetForm.title.trim() || this.saving) return;

            const config = {
                date_range: this.widgetForm.date_range || 'all',
            };
            if (this.widgetForm.scope_mode === 'space' && this.widgetForm.space_id) {
                config.space_id = Number(this.widgetForm.space_id);
            } else if (this.widgetForm.scope_mode === 'list' && this.widgetForm.task_list_id) {
                config.task_list_id = Number(this.widgetForm.task_list_id);
            }
            if (this.widgetForm.type === 'budget_custom_field_sum' && this.widgetForm.custom_field_id) {
                config.custom_field_id = Number(this.widgetForm.custom_field_id);
            }

            const body = {
                title: this.widgetForm.title.trim(),
                type: this.widgetForm.type,
                grid_span: Number(this.widgetForm.grid_span || 1),
                config,
            };

            this.saving = true;
            try {
                if (this.editingWidgetId) {
                    const res = await this.api(`/dashboard-widgets/${this.editingWidgetId}`, {
                        method: 'PATCH',
                        body: JSON.stringify(body),
                    });
                    const idx = this.widgets.findIndex((w) => Number(w.id) === Number(this.editingWidgetId));
                    if (idx >= 0) this.widgets[idx] = res.widget;
                    this.notify('Widget updated');
                } else {
                    const res = await this.api(`/dashboards/${this.activeDashboard.id}/widgets`, {
                        method: 'POST',
                        body: JSON.stringify(body),
                    });
                    this.widgets.push(res.widget);
                    this.notify('Widget added');
                }

                this.showWidgetModal = false;
                await this.$nextTick();
                await this.renderAllCharts();
                await this.initWidgetSortable();
            } finally {
                this.saving = false;
            }
        },

        async deleteWidget(widgetId) {
            if (!confirm('Remove this widget from the dashboard?')) return;
            await this.api(`/dashboard-widgets/${widgetId}`, { method: 'DELETE' });
            this.widgets = this.widgets.filter((w) => Number(w.id) !== Number(widgetId));
            await this.$nextTick();
            await this.renderAllCharts();
            this.notify('Widget removed');
        },

        // Presentation Helpers
        scopeLabel(widget) {
            const cfg = widget?.config || {};
            const rangeMap = {
                all: 'All time',
                '7d': 'Last 7d',
                '30d': 'Last 30d',
                '90d': 'Last 90d',
                this_month: 'This month',
            };
            const rangeText = rangeMap[cfg.date_range || 'all'] || 'All time';

            if (cfg.task_list_id) {
                const list = this.lists.find((l) => Number(l.id) === Number(cfg.task_list_id));
                return `${list ? list.name : 'List'} · ${rangeText}`;
            }
            if (cfg.space_id) {
                const space = this.spaces.find((s) => Number(s.id) === Number(cfg.space_id));
                return `${space ? space.name : 'Space'} · ${rangeText}`;
            }
            return `Workspace · ${rangeText}`;
        },

        formatDurationHuman(totalSeconds) {
            const sec = Math.max(0, Math.floor(Number(totalSeconds) || 0));
            const h = Math.floor(sec / 3600);
            const m = Math.floor((sec % 3600) / 60);
            if (h > 0 && m > 0) return `${h}h ${m}m`;
            if (h > 0) return `${h}h`;
            if (m > 0) return `${m}m`;
            return `${sec}s`;
        },

        formatNumber(val, isCurrency = false) {
            const num = Number(val || 0);
            return new Intl.NumberFormat('en-US', {
                minimumFractionDigits: isCurrency ? 2 : 0,
                maximumFractionDigits: 2,
            }).format(num);
        },

        hasChartData(widget) {
            return Array.isArray(widget?.data?.labels) && widget.data.labels.length > 0;
        },
    };
}
