import {
    activityActionPhrase,
    activityActorName,
    activityRelativeTime,
    activityStatusPillClass,
} from '../support/activityFormatter';

let sortableModulePromise = null;
let calendarModulePromise = null;
let ganttModulePromise = null;
let proofingModulePromise = null;

function loadSortable() {
    sortableModulePromise ??= import('sortablejs').then((m) => m.default);
    return sortableModulePromise;
}

function loadCalendarModule() {
    calendarModulePromise ??= import('../views/calendarView');
    return calendarModulePromise;
}

function loadGanttModule() {
    ganttModulePromise ??= import('../views/ganttView');
    return ganttModulePromise;
}

function loadProofingModule() {
    proofingModulePromise ??= import('../views/proofingViewer');
    return proofingModulePromise;
}

function computeRelativePin(event, surfaceEl) {
    const rect = surfaceEl.getBoundingClientRect();
    if (!rect.width || !rect.height) return { x: 50, y: 50 };
    const point = event.changedTouches?.[0] || event.touches?.[0] || event;
    const rawX = ((point.clientX - rect.left) / rect.width) * 100;
    const rawY = ((point.clientY - rect.top) / rect.height) * 100;
    return {
        x: Number(Math.min(100, Math.max(0, rawX)).toFixed(2)),
        y: Number(Math.min(100, Math.max(0, rawY)).toFixed(2)),
    };
}

export default function listWorkspaceComponent(config) {
    let calendarInstance = null;
    let ganttInstance = null;
    let sortableInstances = [];
    let pollInterval = null;
    let visibilityChangeHandler = null;
    let timerTickInterval = null;
    let activePdfDoc = null;
    let proofingTouchStart = null;
    let lastTouchPinAt = 0;

    return {
        // Bootstrap & Shell state
        user: config.user,
        currentWorkspace: config.currentWorkspace,
        workspaces: config.workspaces || [],
        spaces: config.initialSpaces || [],
        activeListId: config.initialListId || null,
        totalUnresolvedCommentsCount: Number(config.unresolvedCommentsTotal || 0),
        sidebarOpen: true,
        mobileSidebarOpen: false,
        expandedSpaces: {},
        expandedFolders: {},
        expandedMobileFields: {},
        quickFilter: 'all',
        searchQuery: '',
        showQuickSearch: false,
        showShortcutsModal: false,
        activeView: 'list',
        calendarTitle: '',
        calendarMode: (typeof window !== 'undefined' && window.innerWidth < 768) ? 'listWeek' : 'dayGridMonth',
        mobileWeekOffset: 0,
        ganttMode: 'Week',
        showGanttDependencies: true,
        loading: false,
        toast: null,

        // View Filters & Grouping (Step 2)
        priorityFilter: '',
        assigneeFilter: '',
        groupBy: 'status',
        collapsedGroups: {},
        inlineAddStatusId: null,
        showFilterMenu: false,
        showAssigneeMenu: false,
        showGroupMenu: false,

        // Projection state (Single Source of Truth)
        activeList: null,
        statuses: [],
        customFields: [],
        members: [],
        tasks: [],
        activeTimer: null,
        nowTimestamp: Date.now(),

        // Shared-Hosting Smart Delta-Polling state
        lastSyncAt: null,
        lastStateHash: null,
        isDragging: false,
        syncInFlight: false,

        // UI Modals & Forms
        expandedTasks: {},
        quickTaskTitle: {},
        quickSubtaskTitle: {},
        showSubtaskComposer: {},
        showNewSpaceModal: false,
        newSpace: { name: '', color: '#5B5CE6' },
        showNewFolderModal: false,
        newFolder: { space_id: null, name: '' },
        showNewListModal: false,
        newList: { space_id: null, folder_id: null, name: '' },
        showNewWorkspaceModal: false,
        newWorkspaceName: '',
        showListSettingsModal: false,
        listSettingsTab: 'structure',
        automations: [],
        loadingAutomations: false,
        savingAutomation: false,
        newAutomation: {
            name: '',
            scope: 'list',
            trigger_event: 'status_changed',
            from_status_id: '',
            to_status_id: '',
            condition_priority: '',
            condition_assignee_id: '',
            action_type: 'assign_user',
            action_user_id: '',
            action_status_id: '',
            action_priority: 'high',
            action_comment_body: '',
            action_comment_assigned_to: '',
        },
        newStatus: { name: '', color: '#5B5CE6', type: 'in_progress' },
        newField: { name: '', type: 'text', optionsText: '' },

        // Hierarchy Inline Rename & Delete Confirmation state
        hierarchyMenuKey: null,
        renamingItem: null,
        deleteConfirmTarget: null,
        deletingHierarchy: false,

        // Dependency Warning Modal state (409 Conflict / Blocked status change)
        dependencyWarning: null,
        confirmingDependencyOverride: false,

        // Comment Inline Editing state
        editingCommentId: null,
        editingCommentBody: '',
        savingCommentEdit: false,

        // Task Detail Modal state (Step 3 — Page 5)
        selectedTask: null,
        taskModalTab: 'details',
        taskRightTab: 'comments',
        taskActivities: [],
        loadingTaskActivity: false,
        taskForm: {},
        commentFilter: 'unresolved',
        showManualTimeForm: false,
        showTimeEntriesList: false,
        showSubtaskInlineAdd: false,
        showDependencyForm: false,
        showTaskAssigneeMenu: false,
        showTaskOverflowMenu: false,
        showRecurrencePanel: false,
        savingRecurrence: false,
        recurrenceForm: {
            frequency: 'weekly',
            interval: 1,
            days_of_week: ['mon'],
            day_of_month: 1,
            next_run_date: '',
            is_active: true,
        },
        newSubtaskInput: '',
        newDep: { depends_on_task_id: '', type: 'waiting_on' },
        newComment: { body: '', assigned_to: '' },
        manualTime: { hours: 0, minutes: 30, date: new Date().toISOString().slice(0, 10), description: '', is_billable: false },
        editingTimeEntryId: null,
        editingTimeForm: { hours: 0, minutes: 0, description: '', is_billable: false },
        savingTimeEdit: false,
        confirmDeleteTimeEntryId: null,
        deletingTimeEntryId: null,
        uploadingAttachment: false,

        // Proofing Viewer state (Step 3 — Page 6)
        proofingAttachment: null,
        proofingPage: 1,
        proofingTotalPages: 1,
        proofingZoom: 100,
        proofingFilter: 'unresolved',
        proofingAddPinMode: true,
        proofingLoadingPdf: false,
        pendingPin: null,
        pinComment: { body: '', assigned_to: '' },
        highlightedCommentId: null,

        async init() {
            this.initSidebarExpansion();

            this.$watch('searchQuery', () => this.remountActiveViewNextTick());
            this.$watch('quickFilter', () => this.remountActiveViewNextTick());
            this.$watch('priorityFilter', () => this.remountActiveViewNextTick());
            this.$watch('assigneeFilter', () => this.remountActiveViewNextTick());
            this.$watch('groupBy', () => this.remountActiveViewNextTick());

            timerTickInterval = setInterval(() => {
                this.nowTimestamp = Date.now();
            }, 1000);

            if (this.activeListId) {
                await this.selectList(this.activeListId);
            }

            this.startSmartPolling();

            const params = new URLSearchParams(window.location.search);
            const linkedTaskId = Number(params.get('task'));
            if (linkedTaskId) {
                await this.openTaskModal(linkedTaskId).catch(() => {});
            }
        },

        remountActiveViewNextTick() {
            this.$nextTick(() => this.mountActiveView());
        },

        initSidebarExpansion() {
            if (!this.spaces.length) return;
            for (const space of this.spaces) {
                const hasActiveDirect = (space.folderless_lists || []).some((l) => Number(l.id) === Number(this.activeListId));
                let hasActiveInFolder = false;
                for (const folder of (space.folders || [])) {
                    const match = (folder.task_lists || []).some((l) => Number(l.id) === Number(this.activeListId));
                    if (match) {
                        this.expandedFolders[folder.id] = true;
                        hasActiveInFolder = true;
                    }
                }
                if (hasActiveDirect || hasActiveInFolder || space.id === this.spaces[0].id) {
                    this.expandedSpaces[space.id] = true;
                }
            }
        },

        toggleSidebar() {
            if (typeof window !== 'undefined' && window.innerWidth < 1024) {
                this.mobileSidebarOpen = !this.mobileSidebarOpen;
            } else {
                this.sidebarOpen = !this.sidebarOpen;
            }
        },

        toggleSpace(spaceId) {
            this.expandedSpaces[spaceId] = !this.expandedSpaces[spaceId];
        },

        toggleFolder(folderId) {
            this.expandedFolders[folderId] = !this.expandedFolders[folderId];
        },

        toggleGroupCollapse(groupKey) {
            this.collapsedGroups[groupKey] = !this.collapsedGroups[groupKey];
        },

        breadcrumbParts() {
            if (!this.activeListId) return [];
            for (const space of this.spaces) {
                const direct = (space.folderless_lists || []).find((l) => Number(l.id) === Number(this.activeListId));
                if (direct) return [space.name, direct.name];

                for (const folder of (space.folders || [])) {
                    const nested = (folder.task_lists || []).find((l) => Number(l.id) === Number(this.activeListId));
                    if (nested) return [space.name, folder.name, nested.name];
                }
            }
            return this.activeList ? [this.activeList.name] : [];
        },

        openQuickSearch() {
            this.mobileSidebarOpen = false;
            this.showQuickSearch = true;
            this.$nextTick(() => this.$refs.quickSearchInput?.focus());
        },

        quickSearchResults() {
            const q = this.searchQuery.trim().toLowerCase();
            if (!q) return this.tasks.slice(0, 8);
            return this.tasks.filter((t) => (t.title || '').toLowerCase().includes(q)).slice(0, 12);
        },

        destroy() {
            if (timerTickInterval) clearInterval(timerTickInterval);
            this.stopSmartPolling();
            this.cleanupViews();
        },

        // Helpers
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
            const { silentOn409 = false, ...fetchOptions } = options;
            const isFormData = fetchOptions.body instanceof FormData;
            const headers = {
                Accept: 'application/json',
                'X-CSRF-TOKEN': this.csrfToken(),
                ...(isFormData ? {} : { 'Content-Type': 'application/json' }),
                ...(fetchOptions.headers || {}),
            };

            const res = await fetch(url, {
                credentials: 'same-origin',
                ...fetchOptions,
                headers,
            });

            const payload = await res.json().catch(() => ({}));
            if (!res.ok) {
                const firstErr = payload.errors ? Object.values(payload.errors)[0]?.[0] : null;
                const msg = firstErr || payload.message || `Request failed (${res.status})`;
                if (!(silentOn409 && res.status === 409)) {
                    this.notify(msg, 'error');
                }
                const err = new Error(msg);
                err.status = res.status;
                err.payload = payload;
                throw err;
            }

            return payload;
        },

        statusMap() {
            const map = {};
            for (const s of this.statuses) map[s.id] = s;
            return map;
        },

        hasActiveFilters() {
            return Boolean(this.searchQuery.trim() || this.priorityFilter || this.assigneeFilter || this.quickFilter !== 'all');
        },

        clearFilters() {
            this.searchQuery = '';
            this.priorityFilter = '';
            this.assigneeFilter = '';
            this.quickFilter = 'all';
        },

        filteredTasks() {
            const query = this.searchQuery.trim().toLowerCase();
            return this.tasks.filter((task) => {
                if (query) {
                    const titleMatch = (task.title || '').toLowerCase().includes(query);
                    const subMatch = (task.subtasks || []).some((s) => (s.title || '').toLowerCase().includes(query));
                    if (!titleMatch && !subMatch) return false;
                }

                if (this.quickFilter === 'my_tasks') {
                    const assignedToMe = (task.assignees || []).some((u) => Number(u.id) === Number(this.user.id));
                    if (!assignedToMe) return false;
                }

                if (this.quickFilter === 'assigned_comments') {
                    if ((task.unresolved_comments_count || 0) <= 0) return false;
                }

                if (this.priorityFilter && (task.priority || '') !== this.priorityFilter) {
                    return false;
                }

                if (this.assigneeFilter) {
                    const hasAssignee = (task.assignees || []).some((u) => Number(u.id) === Number(this.assigneeFilter));
                    if (!hasAssignee) return false;
                }

                return true;
            });
        },

        tasksByStatus(statusId) {
            return this.filteredTasks()
                .filter((t) => Number(t.status_id) === Number(statusId))
                .sort((a, b) => (a.order ?? 0) - (b.order ?? 0));
        },

        listGroups() {
            if (this.groupBy === 'priority') {
                const defs = [
                    { key: 'urgent', label: 'Urgent', type: 'urgent', statusId: null, pillClass: 'bg-rose-50 text-priority-urgent', dotColor: '#DC2626' },
                    { key: 'high', label: 'High', type: 'high', statusId: null, pillClass: 'bg-amber-50 text-priority-high', dotColor: '#C2610C' },
                    { key: 'normal', label: 'Normal', type: 'normal', statusId: null, pillClass: 'bg-surface-muted text-priority-normal', dotColor: '#64748B' },
                    { key: 'low', label: 'Low', type: 'low', statusId: null, pillClass: 'bg-surface-muted text-priority-low', dotColor: '#94A3B8' },
                    { key: 'none', label: 'No priority', type: 'none', statusId: null, pillClass: 'bg-surface-muted text-ink-faint', dotColor: '#CBD5E1' },
                ];
                return defs.map((d) => ({
                    ...d,
                    tasks: this.filteredTasks()
                        .filter((t) => (t.priority || 'none') === d.key)
                        .sort((a, b) => (a.order ?? 0) - (b.order ?? 0)),
                }));
            }

            return this.statuses.map((st) => ({
                key: `status-${st.id}`,
                label: st.name,
                type: st.type,
                statusId: st.id,
                pillClass: this.statusPillClass(st.type),
                dotColor: this.statusDotColor(st),
                tasks: this.tasksByStatus(st.id),
            }));
        },

        statusPillClass(type) {
            return {
                open: 'bg-status-todoBg text-status-todoText',
                in_progress: 'bg-status-progressBg text-status-progressText',
                closed: 'bg-status-completeBg text-status-completeText',
            }[type] || 'bg-status-todoBg text-status-todoText';
        },

        statusDotColor(status) {
            if (!status) return '#8B92A5';
            if (status.type === 'in_progress') return '#5B5CE6';
            if (status.type === 'closed') return '#10B981';
            if (status.type === 'open') return '#8B92A5';
            return status.color || '#8B92A5';
        },

        priorityTextClass(priority) {
            return {
                urgent: 'text-priority-urgent font-medium',
                high: 'text-priority-high font-medium',
                normal: 'text-priority-normal',
                low: 'text-priority-low',
            }[priority] || 'text-ink-faint';
        },

        priorityLabel(priority) {
            if (!priority) return '—';
            return priority.charAt(0).toUpperCase() + priority.slice(1);
        },

        priorityBadgeClass(priority) {
            return {
                urgent: 'bg-rose-50 text-priority-urgent border-rose-200',
                high: 'bg-amber-50 text-priority-high border-amber-200',
                normal: 'bg-surface-muted text-priority-normal border-line',
                low: 'bg-surface-subtle text-priority-low border-line',
            }[priority] || 'bg-surface-subtle text-ink-faint border-line';
        },

        customTagClass(value) {
            const v = String(value || '').toLowerCase();
            if (v.includes('design') || v.includes('brand') || v.includes('ui')) {
                return 'bg-tag-designBg text-tag-designText';
            }
            if (v.includes('content') || v.includes('copy') || v.includes('marketing')) {
                return 'bg-tag-contentBg text-tag-contentText';
            }
            return 'bg-tag-engBg text-tag-engText';
        },

        getFieldValue(task, fieldId) {
            const match = (task.custom_field_values || []).find((v) => Number(v.custom_field_id) === Number(fieldId));
            return match ? (match.value ?? '') : '';
        },

        primaryDropdownTag(task) {
            const dropdownField = this.customFields.find((f) => f.type === 'dropdown');
            if (!dropdownField) return null;
            const val = this.getFieldValue(task, dropdownField.id);
            return val || null;
        },

        primaryAssigneeName(task) {
            const assignees = task.assignees || [];
            if (assignees.length === 0) return 'Unassigned';
            if (assignees.length === 1) return assignees[0].name;
            return `${assignees[0].name} +${assignees.length - 1}`;
        },

        subtaskStats(task) {
            const subs = task.subtasks || [];
            const total = subs.length;
            if (total === 0) return { total: 0, completed: 0, percent: 0 };
            const sMap = this.statusMap();
            const completed = subs.filter((s) => sMap[s.status_id]?.type === 'closed').length;
            return {
                total,
                completed,
                percent: Math.round((completed / total) * 100),
            };
        },

        formatDuration(totalSeconds) {
            const sec = Math.max(0, Math.floor(Number(totalSeconds) || 0));
            const h = Math.floor(sec / 3600);
            const m = Math.floor((sec % 3600) / 60);
            const s = sec % 60;
            return [h, m, s].map((v) => String(v).padStart(2, '0')).join(':');
        },

        activeTimerElapsedSeconds() {
            if (!this.activeTimer?.started_at) return 0;
            const started = new Date(this.activeTimer.started_at).getTime();
            return Math.max(0, Math.floor((this.nowTimestamp - started) / 1000));
        },

        isTimerRunningForTask(taskId) {
            return Number(this.activeTimer?.task_id) === Number(taskId);
        },

        taskTotalTrackedDisplay(task) {
            if (!task) return '00:00:00';
            const base = (task.time_entries || []).reduce((acc, e) => acc + (Number(e.duration_seconds) || 0), 0);
            const live = this.isTimerRunningForTask(task.id) ? this.activeTimerElapsedSeconds() : 0;
            return this.formatDuration(base + live);
        },

        formatDateShort(iso) {
            if (!iso) return '—';
            return String(iso).slice(0, 10);
        },

        formatMonthDay(iso) {
            if (!iso) return '—';
            const d = new Date(iso);
            if (Number.isNaN(d.getTime())) return String(iso).slice(0, 10);
            return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', timeZone: 'UTC' });
        },

        syncSidebarListCount(listId, count) {
            for (const space of this.spaces) {
                for (const l of (space.folderless_lists || [])) {
                    if (Number(l.id) === Number(listId)) l.tasks_count = count;
                }
                for (const f of (space.folders || [])) {
                    for (const l of (f.task_lists || [])) {
                        if (Number(l.id) === Number(listId)) l.tasks_count = count;
                    }
                }
            }
        },

        // Projection & Views Lifecycle
        async selectList(listId) {
            this.activeListId = Number(listId);
            this.mobileSidebarOpen = false;
            this.lastSyncAt = null;
            this.lastStateHash = null;
            this.selectedTask = null;
            this.inlineAddStatusId = null;
            this.closeProofing();
            await this.fetchProjection();
        },

        async fetchProjection(silent = false) {
            if (!this.activeListId) return;
            if (!silent) this.loading = true;
            try {
                const data = await this.api(`/lists/${this.activeListId}/projection`);
                this.activeList = data.list;
                this.statuses = data.statuses || [];
                this.customFields = data.custom_fields || [];
                this.members = data.members || [];
                this.tasks = data.tasks || [];
                this.activeTimer = data.active_timer || null;
                this.lastSyncAt = data.server_timestamp || new Date().toISOString();
                this.lastStateHash = data.state_hash || null;
                if (typeof data.workspace_unresolved_comments_count === 'number') {
                    this.totalUnresolvedCommentsCount = data.workspace_unresolved_comments_count;
                }
                this.syncSidebarListCount(this.activeListId, this.tasks.length);
                this.$nextTick(() => this.mountActiveView());
            } finally {
                if (!silent) this.loading = false;
            }
        },

        setView(view) {
            this.activeView = view;
            this.inlineAddStatusId = null;
            this.$nextTick(() => this.mountActiveView());
        },

        cleanupViews() {
            for (const s of sortableInstances) {
                try { s.destroy(); } catch {}
            }
            sortableInstances = [];

            if (calendarInstance) {
                try { calendarInstance.destroy(); } catch {}
                calendarInstance = null;
            }
            ganttInstance = null;
        },

        async mountActiveView() {
            this.cleanupViews();
            if (!this.activeListId) return;

            const requestedView = this.activeView;

            if (requestedView === 'board') {
                await this.initKanbanSortables();
            } else if (requestedView === 'list' && this.groupBy === 'status') {
                await this.initListSortables();
            } else if (requestedView === 'calendar') {
                if (this.calendarMode === 'listWeek') {
                    this.calendarTitle = this.mobileCalendarWeekRangeLabel();
                    return;
                }
                const { mountCalendarView } = await loadCalendarModule();
                if (this.activeView !== 'calendar' || this.calendarMode === 'listWeek') return;
                calendarInstance = mountCalendarView(
                    this.$refs.calendarContainer,
                    this.filteredTasks(),
                    this.statusMap(),
                    {
                        initialView: this.calendarMode,
                        onSelectTask: (taskId) => this.openTaskModal(taskId),
                        onRescheduleTask: (taskId, start, due) => this.updateTaskDates(taskId, start, due),
                        onTitleChange: (title) => { this.calendarTitle = title; },
                    },
                );
            } else if (requestedView === 'gantt') {
                const { mountGanttView } = await loadGanttModule();
                if (this.activeView !== 'gantt') return;
                ganttInstance = mountGanttView(
                    this.$refs.ganttContainer,
                    this.filteredTasks(),
                    this.statusMap(),
                    this.ganttMode,
                    {
                        showDependencies: this.showGanttDependencies,
                        onSelectTask: (taskId) => this.openTaskModal(taskId),
                        onDatesChanged: (taskId, start, due) => this.updateTaskDates(taskId, start, due),
                    },
                );
            }
        },

        calendarPrev() {
            if (this.calendarMode === 'listWeek') {
                this.mobileWeekOffset -= 1;
                this.calendarTitle = this.mobileCalendarWeekRangeLabel();
                return;
            }
            calendarInstance?.prev();
        },

        calendarNext() {
            if (this.calendarMode === 'listWeek') {
                this.mobileWeekOffset += 1;
                this.calendarTitle = this.mobileCalendarWeekRangeLabel();
                return;
            }
            calendarInstance?.next();
        },

        calendarToday() {
            if (this.calendarMode === 'listWeek') {
                this.mobileWeekOffset = 0;
                this.calendarTitle = this.mobileCalendarWeekRangeLabel();
                return;
            }
            calendarInstance?.today();
        },

        setCalendarMode(mode) {
            this.calendarMode = mode;
            if (mode === 'listWeek') {
                this.calendarTitle = this.mobileCalendarWeekRangeLabel();
                if (calendarInstance) {
                    try { calendarInstance.destroy(); } catch {}
                    calendarInstance = null;
                }
                return;
            }
            if (calendarInstance) {
                calendarInstance.changeView(mode);
            } else {
                this.$nextTick(() => this.mountActiveView());
            }
        },

        mobileWeekStartUtc() {
            const now = new Date();
            const utc = new Date(Date.UTC(now.getUTCFullYear(), now.getUTCMonth(), now.getUTCDate()));
            const day = utc.getUTCDay();
            const diffToMonday = day === 0 ? -6 : 1 - day;
            utc.setUTCDate(utc.getUTCDate() + diffToMonday + (this.mobileWeekOffset * 7));
            return utc;
        },

        mobileCalendarWeekRangeLabel() {
            const start = this.mobileWeekStartUtc();
            const end = new Date(start.getTime());
            end.setUTCDate(end.getUTCDate() + 6);
            const fmt = (d) => d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', timeZone: 'UTC' });
            return `${fmt(start)} – ${fmt(end)}`;
        },

        mobileCalendarWeekDays() {
            const start = this.mobileWeekStartUtc();
            const todayIso = new Date().toISOString().slice(0, 10);
            const allTasks = this.filteredTasks();
            const days = [];

            for (let i = 0; i < 7; i += 1) {
                const d = new Date(start.getTime());
                d.setUTCDate(d.getUTCDate() + i);
                const iso = d.toISOString().slice(0, 10);
                const dayTasks = allTasks.filter((t) => {
                    const s = t.start_date ? String(t.start_date).slice(0, 10) : null;
                    const due = t.due_date ? String(t.due_date).slice(0, 10) : null;
                    if (s && due) return iso >= s && iso <= due;
                    return (due || s) === iso;
                });

                days.push({
                    iso,
                    isToday: iso === todayIso,
                    weekday: d.toLocaleDateString('en-US', { weekday: 'short', timeZone: 'UTC' }),
                    label: d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', timeZone: 'UTC' }),
                    tasks: dayTasks,
                });
            }

            return days;
        },

        scheduledTasksCount() {
            return this.filteredTasks().filter((t) => Boolean(t.start_date || t.due_date)).length;
        },

        currentMonthYearLabel() {
            return new Date().toLocaleDateString('en-US', { month: 'long', year: 'numeric', timeZone: 'UTC' });
        },

        toggleGanttDependencies() {
            this.showGanttDependencies = !this.showGanttDependencies;
            this.mountActiveView();
        },

        ganttToday() {
            this.mountActiveView();
        },

        setGanttMode(mode) {
            this.ganttMode = mode;
            if (ganttInstance && typeof ganttInstance.change_view_mode === 'function') {
                ganttInstance.change_view_mode(mode);
            } else {
                this.mountActiveView();
            }
        },

        async initKanbanSortables() {
            const Sortable = await loadSortable();
            if (this.activeView !== 'board') return;
            const containers = document.querySelectorAll('[data-kanban-column]');
            containers.forEach((colEl) => {
                const instance = Sortable.create(colEl, {
                    group: 'kanban-tasks',
                    animation: 150,
                    delay: 150,
                    delayOnTouchOnly: true,
                    touchStartThreshold: 5,
                    ghostClass: 'sortable-ghost',
                    chosenClass: 'sortable-chosen',
                    draggable: '[data-task-card]',
                    onStart: () => {
                        this.isDragging = true;
                    },
                    onEnd: async (evt) => {
                        try {
                            const taskId = Number(evt.item.dataset.taskId);
                            const targetStatusId = Number(evt.to.dataset.statusId);
                            const orderedIds = Array.from(evt.to.querySelectorAll('[data-task-card]'))
                                .map((el) => Number(el.dataset.taskId));
                            const newIndex = orderedIds.indexOf(taskId);

                            await this.moveTask(taskId, targetStatusId, newIndex >= 0 ? newIndex : 0, orderedIds);
                        } finally {
                            this.isDragging = false;
                        }
                    },
                });
                sortableInstances.push(instance);
            });
        },

        async initListSortables() {
            const Sortable = await loadSortable();
            if (this.activeView !== 'list' || this.groupBy !== 'status') return;
            const containers = document.querySelectorAll('[data-list-group]');
            containers.forEach((groupEl) => {
                const instance = Sortable.create(groupEl, {
                    group: 'list-tasks',
                    handle: '.drag-handle',
                    animation: 150,
                    delay: 150,
                    delayOnTouchOnly: true,
                    touchStartThreshold: 5,
                    ghostClass: 'sortable-ghost',
                    draggable: '[data-task-row]',
                    onStart: () => {
                        this.isDragging = true;
                    },
                    onEnd: async (evt) => {
                        try {
                            const taskId = Number(evt.item.dataset.taskId);
                            const targetStatusId = Number(evt.to.dataset.statusId);
                            if (!targetStatusId) return;
                            const orderedIds = Array.from(evt.to.querySelectorAll('[data-task-row]'))
                                .map((el) => Number(el.dataset.taskId));
                            const newIndex = orderedIds.indexOf(taskId);

                            await this.moveTask(taskId, targetStatusId, newIndex >= 0 ? newIndex : 0, orderedIds);
                        } finally {
                            this.isDragging = false;
                        }
                    },
                });
                sortableInstances.push(instance);
            });
        },

        // Shared-Hosting Smart Delta-Polling (7s interval, 204 zero-overhead when idle, Visibility & Drag Guard)
        stopSmartPolling() {
            if (pollInterval) {
                clearInterval(pollInterval);
                pollInterval = null;
            }
            if (visibilityChangeHandler) {
                document.removeEventListener('visibilitychange', visibilityChangeHandler);
                visibilityChangeHandler = null;
            }
        },

        startSmartPolling() {
            this.stopSmartPolling();

            pollInterval = setInterval(() => {
                this.pollListDelta();
            }, 7000);

            visibilityChangeHandler = () => {
                if (!document.hidden) {
                    this.pollListDelta();
                }
            };
            document.addEventListener('visibilitychange', visibilityChangeHandler);
        },

        async pollListDelta() {
            if (document.hidden || this.isDragging || this.syncInFlight || !this.activeListId || !this.lastSyncAt) {
                return;
            }

            const targetListId = Number(this.activeListId);
            this.syncInFlight = true;

            try {
                const qs = new URLSearchParams({ since: this.lastSyncAt });
                if (this.lastStateHash) {
                    qs.set('hash', this.lastStateHash);
                }

                const res = await fetch(`/lists/${targetListId}/sync?${qs.toString()}`, {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                });

                // Ignore stale responses if the user switched lists mid-request
                if (Number(this.activeListId) !== targetListId) return;

                // 204 No Content -> 0 bytes, zero DOM churn
                if (res.status === 204) return;

                if (res.status === 404) {
                    await this.refreshSpaces();
                    await this.ensureActiveListExists();
                    return;
                }

                if (!res.ok) return;

                const delta = await res.json();
                await this.applySyncDelta(delta);
            } catch {
                // Silent resilience on transient network blips
            } finally {
                this.syncInFlight = false;
            }
        },

        async applySyncDelta(delta) {
            if (!delta) return;

            this.lastSyncAt = delta.server_timestamp || this.lastSyncAt;
            this.lastStateHash = delta.state_hash || this.lastStateHash;
            this.activeTimer = delta.active_timer || null;

            if (typeof delta.workspace_unresolved_comments_count === 'number') {
                this.totalUnresolvedCommentsCount = delta.workspace_unresolved_comments_count;
            }

            if (delta.list && this.activeList && delta.list.name !== this.activeList.name) {
                this.activeList = { ...this.activeList, ...delta.list };
                this.refreshSpaces().catch(() => {});
            }

            let structureChanged = false;
            if (Array.isArray(delta.statuses)) {
                const nextSig = JSON.stringify(delta.statuses.map((s) => [s.id, s.name, s.color, s.type, s.order]));
                const curSig = JSON.stringify(this.statuses.map((s) => [s.id, s.name, s.color, s.type, s.order]));
                if (nextSig !== curSig) {
                    this.statuses = delta.statuses;
                    structureChanged = true;
                }
            }

            if (Array.isArray(delta.custom_fields)) {
                const nextSig = JSON.stringify(delta.custom_fields.map((f) => [f.id, f.name, f.type, f.order]));
                const curSig = JSON.stringify(this.customFields.map((f) => [f.id, f.name, f.type, f.order]));
                if (nextSig !== curSig) {
                    this.customFields = delta.custom_fields;
                    structureChanged = true;
                }
            }

            const existingIds = new Set((delta.existing_task_ids || []).map((id) => Number(id)));
            const updatedById = new Map((delta.updated_tasks || []).map((t) => [Number(t.id), t]));
            let tasksChanged = false;

            const mergedTasks = [];
            for (const existing of this.tasks) {
                const id = Number(existing.id);
                if (!existingIds.has(id)) {
                    tasksChanged = true;
                    continue;
                }
                if (updatedById.has(id)) {
                    mergedTasks.push(updatedById.get(id));
                    updatedById.delete(id);
                    tasksChanged = true;
                } else {
                    mergedTasks.push(existing);
                }
            }

            for (const createdTask of updatedById.values()) {
                mergedTasks.push(createdTask);
                tasksChanged = true;
            }

            if (tasksChanged) {
                mergedTasks.sort((a, b) => (a.order ?? 0) - (b.order ?? 0));
                this.tasks = mergedTasks;
                this.syncSidebarListCount(this.activeListId, this.tasks.length);
            }

            // Remount heavy visual views only when data actually changed and user is not mid-drag
            if ((tasksChanged || structureChanged) && !this.isDragging) {
                if (this.activeView === 'calendar' || this.activeView === 'gantt' || structureChanged) {
                    this.$nextTick(() => this.mountActiveView());
                }
            }

            // Non-disruptive sync for currently open Task Detail Modal (never clobbers open inputs or edits)
            if (this.selectedTask?.id) {
                const openId = Number(this.selectedTask.id);
                const parentId = this.selectedTask.parent_id ? Number(this.selectedTask.parent_id) : openId;

                if (!existingIds.has(parentId)) {
                    this.selectedTask = null;
                    this.closeProofing();
                    this.notify('This task was removed.', 'error');
                    return;
                }

                const deltaTouchedOpen = (delta.updated_tasks || []).some((t) => Number(t.id) === parentId);
                if (deltaTouchedOpen) {
                    await this.refreshSelectedTaskNonDisruptive();
                }
            }
        },

        async refreshSelectedTaskNonDisruptive() {
            if (!this.selectedTask?.id) return;
            try {
                const res = await fetch(`/tasks/${this.selectedTask.id}`, {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                });
                if (!res.ok) return;
                const payload = await res.json();
                if (!payload?.task || Number(this.selectedTask?.id) !== Number(payload.task.id)) return;

                const activeTag = document.activeElement?.tagName;
                const userTypingInInput = activeTag === 'INPUT' || activeTag === 'TEXTAREA' || activeTag === 'SELECT';
                const hasActiveInlineEdit = Boolean(this.editingCommentId || this.editingTimeEntryId);

                if (userTypingInInput || hasActiveInlineEdit) {
                    // Only merge live lists & counters; preserve taskForm and active text inputs
                    this.selectedTask = {
                        ...this.selectedTask,
                        comments: payload.task.comments,
                        attachments: payload.task.attachments,
                        time_entries: payload.task.time_entries,
                        subtasks: payload.task.subtasks,
                        dependencies: payload.task.dependencies,
                        assignees: payload.task.assignees,
                        is_blocked: payload.task.is_blocked,
                        blocking_tasks_count: payload.task.blocking_tasks_count,
                        blocking_tasks: payload.task.blocking_tasks,
                        recurrence: payload.task.recurrence ?? null,
                    };
                } else {
                    this.hydrateSelectedTask(payload.task);
                }

                if (this.taskRightTab === 'activity') {
                    await this.loadTaskActivity(this.selectedTask.id);
                }
            } catch {
                // Silent resilience
            }
        },

        findFirstAvailableListId() {
            for (const space of this.spaces) {
                if ((space.folderless_lists || []).length > 0) {
                    return Number(space.folderless_lists[0].id);
                }
                for (const folder of (space.folders || [])) {
                    if ((folder.task_lists || []).length > 0) {
                        return Number(folder.task_lists[0].id);
                    }
                }
            }
            return null;
        },

        listExistsInSpaces(listId) {
            for (const space of this.spaces) {
                if ((space.folderless_lists || []).some((l) => Number(l.id) === Number(listId))) return true;
                for (const folder of (space.folders || [])) {
                    if ((folder.task_lists || []).some((l) => Number(l.id) === Number(listId))) return true;
                }
            }
            return false;
        },

        async ensureActiveListExists() {
            if (this.activeListId && this.listExistsInSpaces(this.activeListId)) {
                // Keep activeList title synced if renamed
                for (const space of this.spaces) {
                    const direct = (space.folderless_lists || []).find((l) => Number(l.id) === Number(this.activeListId));
                    if (direct && this.activeList) this.activeList.name = direct.name;
                    for (const folder of (space.folders || [])) {
                        const nested = (folder.task_lists || []).find((l) => Number(l.id) === Number(this.activeListId));
                        if (nested && this.activeList) this.activeList.name = nested.name;
                    }
                }
                return;
            }

            const fallbackId = this.findFirstAvailableListId();
            if (fallbackId) {
                await this.selectList(fallbackId);
            } else {
                this.activeListId = null;
                this.activeList = null;
                this.tasks = [];
                this.statuses = [];
                this.customFields = [];
                this.selectedTask = null;
                this.lastSyncAt = null;
                this.lastStateHash = null;
            }
        },

        // Hierarchy Inline Rename & Delete Confirmation
        isRenaming(type, id) {
            return this.renamingItem?.type === type && Number(this.renamingItem?.id) === Number(id);
        },

        startRenameHierarchy(type, id, currentName) {
            this.hierarchyMenuKey = null;
            this.renamingItem = {
                type,
                id: Number(id),
                name: currentName || '',
                originalName: currentName || '',
            };
            this.$nextTick(() => {
                const input = document.querySelector(`[data-rename-input="${type}-${id}"]`);
                input?.focus();
                input?.select();
            });
        },

        cancelRenameHierarchy() {
            this.renamingItem = null;
        },

        async commitRenameHierarchy() {
            if (!this.renamingItem) return;
            const { type, id, name, originalName } = this.renamingItem;
            const trimmed = (name || '').trim();
            this.renamingItem = null;

            if (!trimmed || trimmed === originalName) return;

            const endpoint = type === 'space'
                ? `/spaces/${id}`
                : (type === 'folder' ? `/folders/${id}` : `/lists/${id}`);

            await this.api(endpoint, {
                method: 'PATCH',
                body: JSON.stringify({ name: trimmed }),
            });

            await this.refreshSpaces();
            if (type === 'list' && Number(this.activeListId) === Number(id) && this.activeList) {
                this.activeList.name = trimmed;
            }
            this.notify('Renamed successfully');
        },

        openDeleteHierarchyModal(type, item) {
            this.hierarchyMenuKey = null;
            let warning = 'This action cannot be undone.';

            if (type === 'space') {
                const folderCount = (item.folders || []).length;
                const listCount = (item.folderless_lists || []).length
                    + (item.folders || []).reduce((acc, f) => acc + (f.task_lists || []).length, 0);
                warning = `Deleting this space will permanently remove ${folderCount} folder(s), ${listCount} list(s), and all nested tasks, comments, and time entries.`;
            } else if (type === 'folder') {
                const listCount = (item.task_lists || []).length;
                const taskCount = (item.task_lists || []).reduce((acc, l) => acc + Number(l.tasks_count || 0), 0);
                warning = `Deleting this folder will permanently remove ${listCount} nested list(s) and approximately ${taskCount} task(s).`;
            } else if (type === 'list') {
                const taskCount = Number(item.tasks_count || 0);
                warning = `Deleting this list will permanently remove ${taskCount} task(s) along with its statuses, custom fields, comments, and attachments.`;
            }

            this.deleteConfirmTarget = {
                type,
                id: Number(item.id),
                name: item.name,
                warning,
            };
        },

        async confirmDeleteHierarchy() {
            if (!this.deleteConfirmTarget || this.deletingHierarchy) return;
            const { type, id } = this.deleteConfirmTarget;
            this.deletingHierarchy = true;

            try {
                const endpoint = type === 'space'
                    ? `/spaces/${id}`
                    : (type === 'folder' ? `/folders/${id}` : `/lists/${id}`);

                await this.api(endpoint, { method: 'DELETE' });
                this.deleteConfirmTarget = null;
                await this.refreshSpaces();
                await this.ensureActiveListExists();
                this.notify('Deleted successfully');
            } finally {
                this.deletingHierarchy = false;
            }
        },

        // Comment Inline Editing (Strict Author Ownership)
        canEditComment(comment) {
            return Boolean(comment && Number(comment.user_id) === Number(this.user?.id));
        },

        startEditComment(comment) {
            if (!this.canEditComment(comment)) return;
            this.editingCommentId = comment.id;
            this.editingCommentBody = comment.body || '';
        },

        cancelEditComment() {
            this.editingCommentId = null;
            this.editingCommentBody = '';
        },

        async saveEditComment(comment) {
            const trimmed = (this.editingCommentBody || '').trim();
            if (!trimmed || this.savingCommentEdit) return;

            this.savingCommentEdit = true;
            try {
                const res = await this.api(`/comments/${comment.id}`, {
                    method: 'PATCH',
                    body: JSON.stringify({ body: trimmed }),
                });

                if (res.comment && this.selectedTask?.comments) {
                    const idx = this.selectedTask.comments.findIndex((c) => Number(c.id) === Number(comment.id));
                    if (idx >= 0) {
                        this.selectedTask.comments[idx] = res.comment;
                    }
                }
                this.cancelEditComment();
                this.notify('Comment updated');
            } finally {
                this.savingCommentEdit = false;
            }
        },

        // Hierarchy CRUD
        async refreshSpaces() {
            const data = await this.api('/spaces');
            this.spaces = data.spaces || [];
            this.initSidebarExpansion();
        },

        async createWorkspace() {
            if (!this.newWorkspaceName.trim()) return;
            await this.api('/workspaces', {
                method: 'POST',
                body: JSON.stringify({ name: this.newWorkspaceName.trim() }),
            });
            window.location.reload();
        },

        async switchWorkspace(workspaceId) {
            await this.api('/workspaces/switch', {
                method: 'POST',
                body: JSON.stringify({ workspace_id: Number(workspaceId) }),
            });
            window.location.reload();
        },

        async createSpace() {
            if (!this.newSpace.name.trim()) return;
            await this.api('/spaces', {
                method: 'POST',
                body: JSON.stringify(this.newSpace),
            });
            this.newSpace = { name: '', color: '#5B5CE6' };
            this.showNewSpaceModal = false;
            await this.refreshSpaces();
            this.notify('Space created');
        },

        openNewFolderModal(spaceId) {
            this.newFolder = { space_id: spaceId, name: '' };
            this.showNewFolderModal = true;
        },

        async createFolder() {
            if (!this.newFolder.name.trim() || !this.newFolder.space_id) return;
            await this.api(`/spaces/${this.newFolder.space_id}/folders`, {
                method: 'POST',
                body: JSON.stringify({ name: this.newFolder.name.trim() }),
            });
            this.showNewFolderModal = false;
            await this.refreshSpaces();
            this.notify('Folder created');
        },

        openNewListModal(spaceId, folderId = null) {
            this.newList = { space_id: spaceId, folder_id: folderId, name: '' };
            this.showNewListModal = true;
        },

        async createTaskList() {
            if (!this.newList.name.trim() || !this.newList.space_id) return;
            const res = await this.api(`/spaces/${this.newList.space_id}/lists`, {
                method: 'POST',
                body: JSON.stringify({
                    name: this.newList.name.trim(),
                    folder_id: this.newList.folder_id,
                }),
            });
            this.showNewListModal = false;
            await this.refreshSpaces();
            if (res.list?.id) {
                await this.selectList(res.list.id);
            }
            this.notify('List created with default statuses');
        },

        async addStatus() {
            if (!this.newStatus.name.trim() || !this.activeListId) return;
            await this.api(`/lists/${this.activeListId}/statuses`, {
                method: 'POST',
                body: JSON.stringify(this.newStatus),
            });
            this.newStatus = { name: '', color: '#5B5CE6', type: 'in_progress' };
            await this.fetchProjection(true);
            this.notify('Status added');
        },

        async deleteStatus(statusId) {
            await this.api(`/statuses/${statusId}`, { method: 'DELETE' });
            await this.fetchProjection(true);
            this.notify('Status deleted');
        },

        async addCustomField() {
            if (!this.newField.name.trim() || !this.activeListId) return;
            const options = this.newField.type === 'dropdown'
                ? this.newField.optionsText.split(',').map((s) => s.trim()).filter(Boolean)
                : null;

            await this.api(`/lists/${this.activeListId}/custom-fields`, {
                method: 'POST',
                body: JSON.stringify({
                    name: this.newField.name.trim(),
                    type: this.newField.type,
                    options,
                }),
            });
            this.newField = { name: '', type: 'text', optionsText: '' };
            await this.fetchProjection(true);
            this.notify('Custom field created');
        },

        async deleteCustomField(fieldId) {
            await this.api(`/custom-fields/${fieldId}`, { method: 'DELETE' });
            await this.fetchProjection(true);
            this.notify('Custom field deleted');
        },

        // List Settings & Workflow Automations Rule Builder (When -> If -> Then)
        async openListSettings(tab = 'structure') {
            this.listSettingsTab = tab;
            this.showListSettingsModal = true;
            if (tab === 'automations' && this.activeListId) {
                await this.loadListAutomations();
            }
        },

        async loadListAutomations() {
            if (!this.activeListId) return;
            this.loadingAutomations = true;
            try {
                const res = await this.api(`/lists/${this.activeListId}/automations`);
                this.automations = res.automations || [];
            } finally {
                this.loadingAutomations = false;
            }
        },

        async createAutomation() {
            if (!this.activeListId || this.savingAutomation) return;

            const conditions = {};
            if (this.newAutomation.trigger_event === 'status_changed') {
                if (this.newAutomation.from_status_id) conditions.from_status_id = Number(this.newAutomation.from_status_id);
                if (this.newAutomation.to_status_id) conditions.to_status_id = Number(this.newAutomation.to_status_id);
            } else if (this.newAutomation.trigger_event === 'task_created') {
                if (this.newAutomation.condition_priority) conditions.priority = this.newAutomation.condition_priority;
            } else if (this.newAutomation.trigger_event === 'assignee_added') {
                if (this.newAutomation.condition_assignee_id) conditions.assignee_id = Number(this.newAutomation.condition_assignee_id);
            }

            const payload = {};
            if (this.newAutomation.action_type === 'assign_user') {
                if (!this.newAutomation.action_user_id) {
                    this.notify('Select a team member to assign', 'error');
                    return;
                }
                payload.user_id = Number(this.newAutomation.action_user_id);
            } else if (this.newAutomation.action_type === 'change_status') {
                if (!this.newAutomation.action_status_id) {
                    this.notify('Select a target status', 'error');
                    return;
                }
                payload.status_id = Number(this.newAutomation.action_status_id);
            } else if (this.newAutomation.action_type === 'change_priority') {
                payload.priority = this.newAutomation.action_priority || 'high';
            } else if (this.newAutomation.action_type === 'add_comment') {
                const body = (this.newAutomation.action_comment_body || '').trim();
                if (!body) {
                    this.notify('Enter comment text for the automated comment', 'error');
                    return;
                }
                payload.comment_body = body;
                if (this.newAutomation.action_comment_assigned_to) {
                    payload.assigned_to = Number(this.newAutomation.action_comment_assigned_to);
                }
            }

            const autoName = (this.newAutomation.name || '').trim()
                || this.automationSummary({
                    trigger_event: this.newAutomation.trigger_event,
                    trigger_conditions: conditions,
                    action_type: this.newAutomation.action_type,
                    action_payload: payload,
                });

            this.savingAutomation = true;
            try {
                const res = await this.api(`/lists/${this.activeListId}/automations`, {
                    method: 'POST',
                    body: JSON.stringify({
                        name: autoName.slice(0, 140),
                        scope: this.newAutomation.scope || 'list',
                        is_active: true,
                        trigger_event: this.newAutomation.trigger_event,
                        trigger_conditions: conditions,
                        action_type: this.newAutomation.action_type,
                        action_payload: payload,
                    }),
                });
                if (res.automation) {
                    this.automations.unshift(res.automation);
                }
                this.newAutomation = {
                    name: '',
                    scope: 'list',
                    trigger_event: 'status_changed',
                    from_status_id: '',
                    to_status_id: '',
                    condition_priority: '',
                    condition_assignee_id: '',
                    action_type: 'assign_user',
                    action_user_id: '',
                    action_status_id: '',
                    action_priority: 'high',
                    action_comment_body: '',
                    action_comment_assigned_to: '',
                };
                this.notify('Automation rule created');
            } finally {
                this.savingAutomation = false;
            }
        },

        async toggleAutomationActive(rule) {
            const nextState = !rule.is_active;
            const res = await this.api(`/automations/${rule.id}`, {
                method: 'PATCH',
                body: JSON.stringify({ is_active: nextState }),
            });
            if (res.automation) {
                const idx = this.automations.findIndex((a) => Number(a.id) === Number(rule.id));
                if (idx >= 0) this.automations[idx] = res.automation;
            }
            this.notify(nextState ? 'Automation activated' : 'Automation paused');
        },

        async deleteAutomation(ruleId) {
            await this.api(`/automations/${ruleId}`, { method: 'DELETE' });
            this.automations = this.automations.filter((a) => Number(a.id) !== Number(ruleId));
            this.notify('Automation deleted');
        },

        automationSummary(rule) {
            const cond = rule?.trigger_conditions || {};
            const pay = rule?.action_payload || {};
            const sMap = this.statusMap();
            const memberName = (id) => this.members.find((m) => Number(m.id) === Number(id))?.name || `User #${id}`;
            const statusName = (id) => sMap[id]?.name || `Status #${id}`;

            let whenText = 'When event occurs';
            if (rule.trigger_event === 'status_changed') {
                const fromPart = cond.from_status_id ? ` from ${statusName(cond.from_status_id)}` : '';
                const toPart = cond.to_status_id ? ` to ${statusName(cond.to_status_id)}` : '';
                whenText = `When status changes${fromPart}${toPart}`;
            } else if (rule.trigger_event === 'task_created') {
                whenText = cond.priority ? `When ${cond.priority} task is created` : 'When task is created';
            } else if (rule.trigger_event === 'assignee_added') {
                whenText = cond.assignee_id ? `When ${memberName(cond.assignee_id)} is assigned` : 'When assignee is added';
            }

            let thenText = 'run action';
            if (rule.action_type === 'assign_user') {
                thenText = `assign ${memberName(pay.user_id)}`;
            } else if (rule.action_type === 'change_status') {
                thenText = `move to ${statusName(pay.status_id)}`;
            } else if (rule.action_type === 'change_priority') {
                thenText = `set priority to ${this.priorityLabel(pay.priority)}`;
            } else if (rule.action_type === 'add_comment') {
                const snippet = String(pay.comment_body || '').slice(0, 40);
                thenText = `comment “${snippet}${String(pay.comment_body || '').length > 40 ? '…' : ''}”`;
            }

            return `${whenText} ➔ ${thenText}`;
        },

        // Task CRUD & Drag Operations
        triggerQuickAdd(statusId = null) {
            const targetId = statusId || this.statuses[0]?.id;
            if (!targetId) return;
            if (this.activeView !== 'list' && this.activeView !== 'board') {
                this.setView('list');
            }
            this.collapsedGroups[`status-${targetId}`] = false;
            this.inlineAddStatusId = targetId;
            this.$nextTick(() => {
                const input = document.querySelector(`[data-quick-add-input="${targetId}"]`);
                input?.focus();
            });
        },

        async quickCreateTask(statusId) {
            const title = (this.quickTaskTitle[statusId] || '').trim();
            if (!title || !this.activeListId) return;

            await this.api(`/lists/${this.activeListId}/tasks`, {
                method: 'POST',
                body: JSON.stringify({ title, status_id: statusId }),
            });
            this.quickTaskTitle[statusId] = '';
            this.inlineAddStatusId = null;
            await this.fetchProjection(true);
            this.notify('Task added');
        },

        async quickCreateSubtask(parentTaskId) {
            const title = (this.quickSubtaskTitle[parentTaskId] || '').trim();
            if (!title || !this.activeListId) return;

            await this.api(`/lists/${this.activeListId}/tasks`, {
                method: 'POST',
                body: JSON.stringify({ title, parent_id: parentTaskId }),
            });
            this.quickSubtaskTitle[parentTaskId] = '';
            this.expandedTasks[parentTaskId] = true;
            await this.fetchProjection(true);
        },

        async cycleTaskStatus(task) {
            if (!this.statuses.length) return;
            const idx = this.statuses.findIndex((s) => Number(s.id) === Number(task.status_id));
            const nextStatus = this.statuses[(idx + 1) % this.statuses.length];
            if (!nextStatus) return;
            await this.moveTask(task.id, nextStatus.id, 0);
        },

        blockedTooltip(task) {
            const list = task?.blocking_tasks || [];
            if (!list.length) return 'Waiting on incomplete tasks';
            return `Waiting on: ${list.map((b) => b.title).join(', ')}`;
        },

        openDependencyWarning({ taskTitle, targetStatusName, blockingTasks, onConfirm, onCancel }) {
            this.dependencyWarning = {
                taskTitle: taskTitle || '',
                targetStatusName: targetStatusName || '',
                blockingTasks: blockingTasks || [],
                onConfirm,
                onCancel,
            };
        },

        async cancelDependencyWarning() {
            const pending = this.dependencyWarning;
            this.dependencyWarning = null;
            this.confirmingDependencyOverride = false;
            if (typeof pending?.onCancel === 'function') {
                await pending.onCancel();
            }
        },

        async confirmDependencyOverride() {
            const pending = this.dependencyWarning;
            if (!pending || this.confirmingDependencyOverride) return;
            this.confirmingDependencyOverride = true;
            try {
                if (typeof pending.onConfirm === 'function') {
                    await pending.onConfirm();
                }
                this.dependencyWarning = null;
            } finally {
                this.confirmingDependencyOverride = false;
            }
        },

        async inspectBlockingTask(blockingTaskId) {
            await this.cancelDependencyWarning();
            await this.openTaskModal(blockingTaskId);
        },

        async moveTask(taskId, statusId, order, orderedIds = null, forceOverride = false) {
            const localTask = this.tasks.find((t) => Number(t.id) === Number(taskId));
            const originalStatusId = localTask ? Number(localTask.status_id) : null;
            const targetStatus = this.statusMap()[statusId];
            const statusChanged = originalStatusId === null || originalStatusId !== Number(statusId);

            // Fast client-side intercept when moving a blocked task to closed status
            if (!forceOverride && statusChanged && localTask?.is_blocked && targetStatus?.type === 'closed') {
                const knownBlocking = localTask.blocking_tasks || [];
                if (knownBlocking.length > 0) {
                    this.openDependencyWarning({
                        taskTitle: localTask.title,
                        targetStatusName: targetStatus.name,
                        blockingTasks: knownBlocking,
                        onCancel: async () => {
                            await this.fetchProjection(true);
                        },
                        onConfirm: async () => {
                            await this.moveTask(taskId, statusId, order, orderedIds, true);
                        },
                    });
                    return;
                }
            }

            if (localTask) {
                localTask.status_id = statusId;
                localTask.order = order;
            }

            try {
                await this.api(`/tasks/${taskId}/move`, {
                    method: 'PATCH',
                    silentOn409: true,
                    body: JSON.stringify({
                        status_id: statusId,
                        order,
                        ordered_ids: orderedIds,
                        force_override: Boolean(forceOverride),
                    }),
                });
                await this.fetchProjection(true);
            } catch (err) {
                await this.fetchProjection(true);
                if (err?.status === 409 && Array.isArray(err.payload?.blocking_tasks)) {
                    this.openDependencyWarning({
                        taskTitle: localTask?.title || `TASK-${taskId}`,
                        targetStatusName: err.payload.target_status_name || targetStatus?.name || '',
                        blockingTasks: err.payload.blocking_tasks,
                        onCancel: async () => {},
                        onConfirm: async () => {
                            await this.moveTask(taskId, statusId, order, orderedIds, true);
                        },
                    });
                }
            }
        },

        async updateTaskDates(taskId, startDate, dueDate) {
            await this.api(`/tasks/${taskId}`, {
                method: 'PATCH',
                body: JSON.stringify({ start_date: startDate, due_date: dueDate }),
            });
            await this.fetchProjection(true);
            this.notify('Schedule updated');
        },

        // Task Detail Modal
        activityActionPhrase,
        activityActorName,
        activityRelativeTime,
        activityStatusPillClass,

        async openTaskModal(taskId) {
            this.taskModalTab = 'details';
            this.taskRightTab = 'comments';
            this.taskActivities = [];
            this.showManualTimeForm = false;
            this.showTimeEntriesList = false;
            this.showSubtaskInlineAdd = false;
            this.showDependencyForm = false;
            this.showTaskAssigneeMenu = false;
            this.showTaskOverflowMenu = false;
            this.showRecurrencePanel = false;
            this.closeProofing();
            const res = await this.api(`/tasks/${taskId}`);
            this.hydrateSelectedTask(res.task);
            this.commentFilter = this.unresolvedAssignedComments().length > 0 ? 'unresolved' : 'all';
        },

        async switchTaskRightTab(tab) {
            this.taskRightTab = tab;
            if (tab === 'activity' && this.selectedTask?.id) {
                await this.loadTaskActivity(this.selectedTask.id);
            }
        },

        async loadTaskActivity(taskId) {
            this.loadingTaskActivity = true;
            try {
                const res = await this.api(`/tasks/${taskId}/activity`);
                if (Number(this.selectedTask?.id) === Number(taskId)) {
                    this.taskActivities = res.activities || [];
                }
            } finally {
                this.loadingTaskActivity = false;
            }
        },

        copyTaskLink() {
            if (!this.selectedTask) return;
            const url = `${window.location.origin}${window.location.pathname}?task=${this.selectedTask.id}`;
            if (navigator.clipboard?.writeText) {
                navigator.clipboard.writeText(url).catch(() => {});
            }
            this.notify('Task link copied');
        },

        formatFullDate(iso) {
            if (!iso) return 'Set date';
            const d = new Date(iso);
            if (Number.isNaN(d.getTime())) return String(iso).slice(0, 10);
            return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric', timeZone: 'UTC' });
        },

        formatFileSize(bytes) {
            const b = Number(bytes) || 0;
            if (b < 1024) return `${b} B`;
            if (b < 1048576) return `${(b / 1024).toFixed(1)} KB`;
            return `${(b / 1048576).toFixed(1)} MB`;
        },

        relativeTime(iso) {
            if (!iso) return '';
            const diffSec = Math.max(0, Math.floor((Date.now() - new Date(iso).getTime()) / 1000));
            if (diffSec < 60) return 'just now';
            const mins = Math.floor(diffSec / 60);
            if (mins < 60) return `${mins} min ago`;
            const hrs = Math.floor(mins / 60);
            if (hrs < 24) return `${hrs}h ago`;
            return this.formatMonthDay(iso);
        },

        activeTaskTimerDisplay() {
            if (!this.selectedTask) return '00:00:00';
            if (this.isTimerRunningForTask(this.selectedTask.id)) {
                return this.formatDuration(this.activeTimerElapsedSeconds());
            }
            return this.taskTotalTrackedDisplay(this.selectedTask);
        },

        filteredModalComments() {
            const comments = this.selectedTask?.comments || [];
            if (this.commentFilter === 'unresolved') {
                return comments.filter((c) => c.assigned_to && !c.is_resolved);
            }
            if (this.commentFilter === 'resolved') {
                return comments.filter((c) => c.is_resolved);
            }
            return comments;
        },

        pinNumberForComment(comment) {
            if (!comment?.attachment_id || !this.selectedTask?.comments) return null;
            const siblings = this.selectedTask.comments.filter((c) =>
                Number(c.attachment_id) === Number(comment.attachment_id)
                && c.pin_x !== null && c.pin_y !== null,
            );
            const idx = siblings.findIndex((c) => Number(c.id) === Number(comment.id));
            return idx >= 0 ? idx + 1 : null;
        },

        insertMention(target) {
            const name = this.members[0]?.name || 'Team';
            if (target === 'pin') {
                this.pinComment.body = `${this.pinComment.body}${this.pinComment.body ? ' ' : ''}@${name} `;
            } else {
                this.newComment.body = `${this.newComment.body}${this.newComment.body ? ' ' : ''}@${name} `;
            }
        },

        async refreshSelectedTask() {
            if (!this.selectedTask?.id) return;
            const res = await this.api(`/tasks/${this.selectedTask.id}`);
            this.hydrateSelectedTask(res.task);
            if (this.taskRightTab === 'activity') {
                await this.loadTaskActivity(this.selectedTask.id);
            }
        },

        hydrateSelectedTask(task) {
            this.selectedTask = task;
            const cfMap = {};
            for (const f of this.customFields) {
                const match = (task.custom_field_values || []).find((v) => Number(v.custom_field_id) === Number(f.id));
                cfMap[f.id] = match ? (match.value ?? '') : '';
            }
            this.taskForm = {
                title: task.title || '',
                description: task.description || '',
                status_id: task.status_id,
                priority: task.priority || '',
                start_date: task.start_date ? String(task.start_date).slice(0, 10) : '',
                due_date: task.due_date ? String(task.due_date).slice(0, 10) : '',
                assignee_ids: (task.assignees || []).map((u) => Number(u.id)),
                custom_fields: cfMap,
            };
            this.hydrateRecurrenceForm(task.recurrence || null);
        },

        hydrateRecurrenceForm(recurrence) {
            if (!recurrence) {
                this.recurrenceForm = {
                    frequency: 'weekly',
                    interval: 1,
                    days_of_week: ['mon'],
                    day_of_month: new Date().getDate(),
                    next_run_date: '',
                    is_active: true,
                };
                return;
            }
            this.recurrenceForm = {
                frequency: recurrence.frequency || 'weekly',
                interval: Number(recurrence.interval || 1),
                days_of_week: Array.isArray(recurrence.days_of_week) ? [...recurrence.days_of_week] : [],
                day_of_month: Number(recurrence.day_of_month || 1),
                next_run_date: recurrence.next_run_at ? String(recurrence.next_run_at).slice(0, 10) : '',
                is_active: Boolean(recurrence.is_active),
            };
        },

        toggleRecurrenceDay(dayKey) {
            const list = Array.isArray(this.recurrenceForm.days_of_week) ? [...this.recurrenceForm.days_of_week] : [];
            const idx = list.indexOf(dayKey);
            if (idx >= 0) {
                list.splice(idx, 1);
            } else {
                list.push(dayKey);
            }
            this.recurrenceForm.days_of_week = list;
        },

        recurrenceSummaryLabel(rec) {
            if (!rec) return 'Does not repeat';
            const prefix = rec.is_active ? '' : 'Paused · ';
            const interval = Number(rec.interval || 1);
            if (rec.frequency === 'daily') {
                return `${prefix}${interval === 1 ? 'Daily' : `Every ${interval} days`}`;
            }
            if (rec.frequency === 'weekly') {
                const days = (rec.days_of_week || []).map((d) => d.charAt(0).toUpperCase() + d.slice(1)).join(', ');
                const base = interval === 1 ? 'Weekly' : `Every ${interval} wks`;
                return `${prefix}${base}${days ? ` (${days})` : ''}`;
            }
            const dom = rec.day_of_month ? ` day ${rec.day_of_month}` : '';
            return `${prefix}${interval === 1 ? 'Monthly' : `Every ${interval} mos`}${dom}`;
        },

        async saveTaskRecurrence() {
            if (!this.selectedTask || this.selectedTask.parent_id || this.savingRecurrence) return;
            this.savingRecurrence = true;
            try {
                const payload = {
                    frequency: this.recurrenceForm.frequency,
                    interval: Math.max(1, Number(this.recurrenceForm.interval || 1)),
                    days_of_week: this.recurrenceForm.frequency === 'weekly' ? (this.recurrenceForm.days_of_week || []) : null,
                    day_of_month: this.recurrenceForm.frequency === 'monthly' ? Number(this.recurrenceForm.day_of_month || 1) : null,
                    next_run_at: this.recurrenceForm.next_run_date ? `${this.recurrenceForm.next_run_date} 09:00:00` : null,
                    is_active: Boolean(this.recurrenceForm.is_active),
                };

                const res = await this.api(`/tasks/${this.selectedTask.id}/recurrence`, {
                    method: 'PUT',
                    body: JSON.stringify(payload),
                });

                this.selectedTask = { ...this.selectedTask, recurrence: res.recurrence };
                this.hydrateRecurrenceForm(res.recurrence);
                this.notify('Recurring schedule saved');
            } finally {
                this.savingRecurrence = false;
            }
        },

        async removeTaskRecurrence() {
            if (!this.selectedTask || this.savingRecurrence) return;
            this.savingRecurrence = true;
            try {
                await this.api(`/tasks/${this.selectedTask.id}/recurrence`, { method: 'DELETE' });
                this.selectedTask = { ...this.selectedTask, recurrence: null };
                this.hydrateRecurrenceForm(null);
                this.showRecurrencePanel = false;
                this.notify('Recurring schedule removed');
            } finally {
                this.savingRecurrence = false;
            }
        },

        toggleAssignee(userId) {
            const id = Number(userId);
            const idx = this.taskForm.assignee_ids.indexOf(id);
            if (idx >= 0) {
                this.taskForm.assignee_ids.splice(idx, 1);
            } else {
                this.taskForm.assignee_ids.push(id);
            }
        },

        async saveTaskModal(forceOverride = false) {
            if (!this.selectedTask) return;
            const originalStatusId = Number(this.selectedTask.status_id);
            const nextStatusId = Number(this.taskForm.status_id);
            const targetStatus = this.statusMap()[nextStatusId];
            const statusChanged = originalStatusId !== nextStatusId;

            if (!forceOverride && statusChanged && this.selectedTask.is_blocked && targetStatus?.type === 'closed') {
                const knownBlocking = this.selectedTask.blocking_tasks || [];
                if (knownBlocking.length > 0) {
                    this.openDependencyWarning({
                        taskTitle: this.selectedTask.title,
                        targetStatusName: targetStatus.name,
                        blockingTasks: knownBlocking,
                        onCancel: async () => {
                            this.taskForm.status_id = originalStatusId;
                        },
                        onConfirm: async () => {
                            await this.saveTaskModal(true);
                        },
                    });
                    return;
                }
            }

            try {
                await this.api(`/tasks/${this.selectedTask.id}`, {
                    method: 'PATCH',
                    silentOn409: true,
                    body: JSON.stringify({
                        title: this.taskForm.title,
                        description: this.taskForm.description,
                        status_id: nextStatusId,
                        priority: this.taskForm.priority || null,
                        start_date: this.taskForm.start_date || null,
                        due_date: this.taskForm.due_date || null,
                        assignee_ids: this.taskForm.assignee_ids,
                        custom_fields: this.taskForm.custom_fields,
                        force_override: Boolean(forceOverride),
                    }),
                });
                await this.refreshSelectedTask();
                await this.fetchProjection(true);
                this.notify('Task saved');
            } catch (err) {
                if (err?.status === 409 && Array.isArray(err.payload?.blocking_tasks)) {
                    this.openDependencyWarning({
                        taskTitle: this.selectedTask?.title || '',
                        targetStatusName: err.payload.target_status_name || targetStatus?.name || '',
                        blockingTasks: err.payload.blocking_tasks,
                        onCancel: async () => {
                            this.taskForm.status_id = originalStatusId;
                        },
                        onConfirm: async () => {
                            await this.saveTaskModal(true);
                        },
                    });
                }
            }
        },

        async deleteSelectedTask() {
            if (!this.selectedTask || !confirm('Delete this task and its subtasks?')) return;
            await this.api(`/tasks/${this.selectedTask.id}`, { method: 'DELETE' });
            this.selectedTask = null;
            await this.fetchProjection(true);
            this.notify('Task deleted');
        },

        async addModalSubtask() {
            const title = this.newSubtaskInput.trim();
            if (!title || !this.selectedTask || this.selectedTask.parent_id) return;

            await this.api(`/lists/${this.selectedTask.task_list_id}/tasks`, {
                method: 'POST',
                body: JSON.stringify({ title, parent_id: this.selectedTask.id }),
            });
            this.newSubtaskInput = '';
            await this.refreshSelectedTask();
            await this.fetchProjection(true);
        },

        async addDependency() {
            if (!this.selectedTask || !this.newDep.depends_on_task_id) return;
            await this.api(`/tasks/${this.selectedTask.id}/dependencies`, {
                method: 'POST',
                body: JSON.stringify({
                    depends_on_task_id: Number(this.newDep.depends_on_task_id),
                    type: this.newDep.type,
                }),
            });
            this.newDep.depends_on_task_id = '';
            await this.refreshSelectedTask();
            await this.fetchProjection(true);
            this.notify('Dependency linked');
        },

        async removeDependency(dependencyId) {
            if (!this.selectedTask) return;
            await this.api(`/tasks/${this.selectedTask.id}/dependencies/${dependencyId}`, {
                method: 'DELETE',
            });
            await this.refreshSelectedTask();
            await this.fetchProjection(true);
        },

        // Assigned Comments & Resolution
        unresolvedAssignedComments() {
            if (!this.selectedTask?.comments) return [];
            return this.selectedTask.comments.filter((c) => c.assigned_to && !c.is_resolved);
        },

        async submitComment() {
            const body = this.newComment.body.trim();
            if (!body || !this.selectedTask) return;

            await this.api(`/tasks/${this.selectedTask.id}/comments`, {
                method: 'POST',
                body: JSON.stringify({
                    body,
                    assigned_to: this.newComment.assigned_to ? Number(this.newComment.assigned_to) : null,
                }),
            });
            this.newComment = { body: '', assigned_to: '' };
            await this.refreshSelectedTask();
            await this.fetchProjection(true);
        },

        async toggleResolveComment(commentId, nextState = null) {
            const body = nextState === null ? {} : { is_resolved: nextState };
            await this.api(`/comments/${commentId}/resolve`, {
                method: 'PATCH',
                body: JSON.stringify(body),
            });
            await this.refreshSelectedTask();
            await this.fetchProjection(true);
            if (this.proofingAttachment) {
                this.syncProofingAttachmentRef();
            }
        },

        // Attachments & Visual Proofing (Images + PDF.js)
        async uploadAttachment(event) {
            const file = event.target.files?.[0];
            if (!file || !this.selectedTask) return;

            const formData = new FormData();
            formData.append('file', file);

            this.uploadingAttachment = true;
            try {
                await this.api(`/tasks/${this.selectedTask.id}/attachments`, {
                    method: 'POST',
                    body: formData,
                });
                event.target.value = '';
                await this.refreshSelectedTask();
                await this.fetchProjection(true);
                this.notify('Attachment uploaded');
            } finally {
                this.uploadingAttachment = false;
            }
        },

        async deleteAttachment(attachmentId) {
            await this.api(`/attachments/${attachmentId}`, { method: 'DELETE' });
            if (this.proofingAttachment?.id === attachmentId) {
                this.closeProofing();
            }
            await this.refreshSelectedTask();
            await this.fetchProjection(true);
        },

        syncProofingAttachmentRef() {
            if (!this.proofingAttachment || !this.selectedTask?.attachments) return;
            const updated = this.selectedTask.attachments.find((a) => a.id === this.proofingAttachment.id);
            if (updated) this.proofingAttachment = updated;
        },

        async openProofing(attachment, targetPage = 1) {
            this.proofingAttachment = attachment;
            this.proofingPage = targetPage || 1;
            this.proofingTotalPages = 1;
            this.proofingZoom = 100;
            this.proofingAddPinMode = true;
            this.pendingPin = null;
            this.highlightedCommentId = null;
            activePdfDoc = null;

            const unresolvedPins = this.visibleProofingPins().filter((c) => c.assigned_to && !c.is_resolved);
            this.proofingFilter = unresolvedPins.length > 0 ? 'unresolved' : 'all';

            if (attachment.is_pdf) {
                this.proofingLoadingPdf = true;
                try {
                    const { loadPdfDocument, renderPdfPage } = await loadProofingModule();
                    activePdfDoc = await loadPdfDocument(attachment.url);
                    this.proofingTotalPages = activePdfDoc.numPages || 1;
                    this.proofingPage = Math.min(this.proofingPage, this.proofingTotalPages);
                    await this.$nextTick();
                    await renderPdfPage(activePdfDoc, this.proofingPage, this.$refs.pdfCanvas, 1.35 * (this.proofingZoom / 100));
                } catch (err) {
                    this.notify('Failed to render PDF document', 'error');
                    console.error(err);
                } finally {
                    this.proofingLoadingPdf = false;
                }
            }
        },

        async changePdfPage(delta) {
            if (!activePdfDoc) return;
            const next = this.proofingPage + delta;
            if (next < 1 || next > this.proofingTotalPages) return;
            this.proofingPage = next;
            this.pendingPin = null;
            const { renderPdfPage } = await loadProofingModule();
            await renderPdfPage(activePdfDoc, this.proofingPage, this.$refs.pdfCanvas, 1.35 * (this.proofingZoom / 100));
        },

        async changeProofingZoom(delta) {
            const next = Math.min(200, Math.max(50, this.proofingZoom + delta));
            if (next === this.proofingZoom) return;
            this.proofingZoom = next;
            if (this.proofingAttachment?.is_pdf && activePdfDoc) {
                const { renderPdfPage } = await loadProofingModule();
                await renderPdfPage(activePdfDoc, this.proofingPage, this.$refs.pdfCanvas, 1.35 * (this.proofingZoom / 100));
            }
        },

        closeProofing() {
            this.proofingAttachment = null;
            this.pendingPin = null;
            this.highlightedCommentId = null;
            activePdfDoc = null;
        },

        proofingImageBaseWidth() {
            if (typeof window === 'undefined' || window.innerWidth >= 1024) return 720;
            return Math.min(720, Math.max(300, window.innerWidth - 32));
        },

        recordProofingTouchStart(event) {
            if (!event.touches || event.touches.length !== 1) {
                proofingTouchStart = null;
                return;
            }
            proofingTouchStart = {
                x: event.touches[0].clientX,
                y: event.touches[0].clientY,
            };
        },

        handleProofingTouchEnd(event) {
            if (!proofingTouchStart || !this.proofingAddPinMode) {
                proofingTouchStart = null;
                return;
            }
            const touch = event.changedTouches?.[0];
            const dx = touch ? Math.abs(touch.clientX - proofingTouchStart.x) : 99;
            const dy = touch ? Math.abs(touch.clientY - proofingTouchStart.y) : 99;
            proofingTouchStart = null;

            // Ignore pan/scroll drags; drop pin only on clean single-finger tap
            if (dx > 10 || dy > 10) return;

            lastTouchPinAt = Date.now();
            this.placeProofingPin(event);
        },

        handleProofingClick(event) {
            if (Date.now() - lastTouchPinAt < 450) return;
            this.placeProofingPin(event);
        },

        placeProofingPin(event) {
            if (!this.proofingAddPinMode) return;
            const surface = this.$refs.proofingSurface;
            if (!surface || !this.proofingAttachment) return;
            if (event.target?.closest?.('.proofing-pin')) return;

            const coords = computeRelativePin(event, surface);
            this.pendingPin = {
                x: coords.x,
                y: coords.y,
                page_number: this.proofingAttachment.is_pdf ? this.proofingPage : null,
            };
            this.pinComment = { body: '', assigned_to: '' };
            this.$nextTick(() => this.$refs.pinCommentInput?.focus());
        },

        visibleProofingPins() {
            if (!this.proofingAttachment || !this.selectedTask?.comments) return [];
            return this.selectedTask.comments.filter((c) => {
                if (Number(c.attachment_id) !== Number(this.proofingAttachment.id)) return false;
                if (c.pin_x === null || c.pin_y === null) return false;
                if (this.proofingAttachment.is_pdf) {
                    return Number(c.page_number || 1) === Number(this.proofingPage);
                }
                return true;
            });
        },

        filteredProofingPins() {
            const pins = this.visibleProofingPins();
            if (this.proofingFilter === 'unresolved') {
                return pins.filter((c) => !c.is_resolved);
            }
            if (this.proofingFilter === 'resolved') {
                return pins.filter((c) => c.is_resolved);
            }
            return pins;
        },

        unresolvedProofingPinsCount() {
            return this.visibleProofingPins().filter((c) => !c.is_resolved).length;
        },

        async submitPinComment() {
            const body = this.pinComment.body.trim();
            if (!body || !this.pendingPin || !this.proofingAttachment || !this.selectedTask) return;

            await this.api(`/tasks/${this.selectedTask.id}/comments`, {
                method: 'POST',
                body: JSON.stringify({
                    body,
                    assigned_to: this.pinComment.assigned_to ? Number(this.pinComment.assigned_to) : null,
                    attachment_id: this.proofingAttachment.id,
                    pin_x: this.pendingPin.x,
                    pin_y: this.pendingPin.y,
                    page_number: this.pendingPin.page_number,
                }),
            });

            this.pendingPin = null;
            this.pinComment = { body: '', assigned_to: '' };
            await this.refreshSelectedTask();
            await this.fetchProjection(true);
            this.syncProofingAttachmentRef();
            this.notify('Proofing pin added');
        },

        jumpToCommentPin(comment) {
            if (!comment.attachment_id || !this.selectedTask?.attachments) return;
            const attachment = this.selectedTask.attachments.find((a) => Number(a.id) === Number(comment.attachment_id));
            if (!attachment) return;
            this.openProofing(attachment, comment.page_number || 1);
            this.highlightedCommentId = comment.id;
        },

        // Time Tracking (Task-Level Only)
        canModifyTimeEntry(entry) {
            if (!entry || !entry.ended_at) return false;
            return Number(entry.user_id) === Number(this.user?.id) || Boolean(this.user?.can_manage_members);
        },

        formatHoursMinutes(totalSeconds) {
            const sec = Math.max(0, Math.floor(Number(totalSeconds) || 0));
            const h = Math.floor(sec / 3600);
            const m = Math.floor((sec % 3600) / 60);
            if (h > 0 && m > 0) return `${h}h ${m}m`;
            if (h > 0) return `${h}h`;
            if (m > 0) return `${m}m`;
            return `${sec}s`;
        },

        userInitials(name) {
            const parts = String(name || 'U').trim().split(/\s+/);
            return parts.slice(0, 2).map((p) => p[0]?.toUpperCase() || '').join('') || 'U';
        },

        async startTimer(taskId) {
            const res = await this.api(`/tasks/${taskId}/timer/start`, {
                method: 'POST',
                body: JSON.stringify({}),
            });
            const autoStopped = (res.stopped_entries || []).length;
            await this.fetchProjection(true);
            if (this.selectedTask) await this.refreshSelectedTask();
            this.notify(autoStopped > 0 ? 'Previous timer stopped & new timer started' : 'Timer started');
        },

        async stopTimer(taskId) {
            await this.api(`/tasks/${taskId}/timer/stop`, { method: 'POST' });
            await this.fetchProjection(true);
            if (this.selectedTask) await this.refreshSelectedTask();
            this.notify('Timer stopped');
        },

        async addManualTimeEntry() {
            if (!this.selectedTask) return;
            const hours = Math.max(0, Number(this.manualTime.hours || 0));
            const minutes = Math.max(0, Number(this.manualTime.minutes || 0));

            if ((hours * 3600) + (minutes * 60) <= 0) {
                this.notify('Enter hours or minutes greater than 0', 'error');
                return;
            }

            await this.api(`/tasks/${this.selectedTask.id}/time-entries`, {
                method: 'POST',
                body: JSON.stringify({
                    hours,
                    minutes,
                    date: this.manualTime.date || null,
                    description: this.manualTime.description || null,
                    is_billable: Boolean(this.manualTime.is_billable),
                }),
            });

            this.manualTime = {
                hours: 0,
                minutes: 30,
                date: new Date().toISOString().slice(0, 10),
                description: '',
                is_billable: false,
            };
            this.showManualTimeForm = false;
            this.showTimeEntriesList = true;
            await this.refreshSelectedTask();
            await this.fetchProjection(true);
            this.notify('Time logged');
        },

        startEditTimeEntry(entry) {
            if (!this.canModifyTimeEntry(entry)) return;
            this.confirmDeleteTimeEntryId = null;
            const totalMin = Math.max(1, Math.round((Number(entry.duration_seconds) || 0) / 60));
            this.editingTimeEntryId = entry.id;
            this.editingTimeForm = {
                hours: Math.floor(totalMin / 60),
                minutes: totalMin % 60,
                description: entry.description || '',
                is_billable: Boolean(entry.is_billable),
            };
        },

        cancelEditTimeEntry() {
            this.editingTimeEntryId = null;
        },

        async saveEditTimeEntry(entry) {
            const hours = Math.max(0, Number(this.editingTimeForm.hours || 0));
            const minutes = Math.max(0, Number(this.editingTimeForm.minutes || 0));
            if ((hours * 3600) + (minutes * 60) <= 0) {
                this.notify('Duration must be greater than 0', 'error');
                return;
            }

            this.savingTimeEdit = true;
            try {
                await this.api(`/time-entries/${entry.id}`, {
                    method: 'PATCH',
                    body: JSON.stringify({
                        hours,
                        minutes,
                        description: this.editingTimeForm.description || null,
                        is_billable: Boolean(this.editingTimeForm.is_billable),
                    }),
                });
                this.editingTimeEntryId = null;
                await this.refreshSelectedTask();
                await this.fetchProjection(true);
                this.notify('Time entry updated');
            } finally {
                this.savingTimeEdit = false;
            }
        },

        async deleteTimeEntry(entryId) {
            if (this.deletingTimeEntryId === entryId) return;
            this.deletingTimeEntryId = entryId;
            try {
                await this.api(`/time-entries/${entryId}`, { method: 'DELETE' });
                this.confirmDeleteTimeEntryId = null;
                await this.refreshSelectedTask();
                await this.fetchProjection(true);
                this.notify('Time entry removed');
            } finally {
                this.deletingTimeEntryId = null;
            }
        },
    };
}
