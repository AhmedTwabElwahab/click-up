import Gantt from 'frappe-gantt';

function formatYmd(date) {
    const d = date instanceof Date ? date : new Date(date);
    if (Number.isNaN(d.getTime())) return null;
    return d.toISOString().slice(0, 10);
}

function addDaysYmd(ymd, days) {
    const d = new Date(`${ymd}T00:00:00Z`);
    d.setUTCDate(d.getUTCDate() + days);
    return d.toISOString().slice(0, 10);
}

export function mountGanttView(containerEl, tasks, statusMap, viewMode, {
    showDependencies = true,
    onSelectTask,
    onDatesChanged,
}) {
    if (!containerEl) return null;
    containerEl.innerHTML = '';

    const today = formatYmd(new Date());
    const validIds = new Set(tasks.map((t) => String(t.id)));

    const ganttTasks = tasks.map((task) => {
        const start = formatYmd(task.start_date) || formatYmd(task.due_date) || today;
        let end = formatYmd(task.due_date) || addDaysYmd(start, 2);
        if (end < start) {
            end = addDaysYmd(start, 1);
        }

        const status = statusMap[task.status_id];
        const statusType = status?.type || 'open';
        const progress = statusType === 'closed' ? 100 : statusType === 'in_progress' ? 50 : 0;

        const depIds = showDependencies
            ? (task.dependencies || [])
                .filter((d) => d.type === 'waiting_on' && validIds.has(String(d.depends_on_task_id)))
                .map((d) => `task-${d.depends_on_task_id}`)
            : [];

        return {
            id: `task-${task.id}`,
            name: task.title,
            start,
            end,
            progress,
            dependencies: depIds.join(', '),
            custom_class: `gantt-status-${statusType}`,
            _taskId: task.id,
        };
    });

    if (ganttTasks.length === 0) {
        return null;
    }

    const svgEl = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    containerEl.appendChild(svgEl);

    return new Gantt(svgEl, ganttTasks, {
        view_mode: viewMode || 'Week',
        date_format: 'YYYY-MM-DD',
        header_height: 50,
        bar_height: 24,
        padding: 20,
        bar_corner_radius: 5,
        on_click(ganttTask) {
            if (ganttTask._taskId && onSelectTask) {
                onSelectTask(ganttTask._taskId);
            }
        },
        on_date_change(ganttTask, start, end) {
            if (ganttTask._taskId && onDatesChanged) {
                onDatesChanged(ganttTask._taskId, formatYmd(start), formatYmd(end));
            }
        },
        custom_popup_html(ganttTask) {
            return `
                <div class="p-2.5 text-xs bg-proofing-bar text-white rounded-lg shadow-modal min-w-[180px] border border-proofing-border">
                    <div class="font-semibold mb-1">${ganttTask.name.replace(/</g, '&lt;')}</div>
                    <div class="text-slate-300 tabular-nums">${ganttTask.start} → ${ganttTask.end}</div>
                </div>
            `;
        },
    });
}
