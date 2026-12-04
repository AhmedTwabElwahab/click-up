import { Calendar } from '@fullcalendar/core';
import dayGridPlugin from '@fullcalendar/daygrid';
import interactionPlugin from '@fullcalendar/interaction';

function toIsoDate(date) {
    if (!date) return null;
    const d = new Date(date);
    if (Number.isNaN(d.getTime())) return null;
    return d.toISOString().slice(0, 10);
}

function addDays(isoDate, days) {
    const d = new Date(`${isoDate}T00:00:00Z`);
    d.setUTCDate(d.getUTCDate() + days);
    return d.toISOString().slice(0, 10);
}

function eventPalette(statusType) {
    if (statusType === 'closed') {
        return {
            bg: '#E8F8F0',
            text: '#059669',
            accent: '#10B981',
            className: 'fc-status-closed',
        };
    }
    if (statusType === 'in_progress') {
        return {
            bg: '#EEF0FF',
            text: '#4F46E5',
            accent: '#5B5CE6',
            className: 'fc-status-in-progress',
        };
    }
    return {
        bg: '#F1F2F6',
        text: '#4B5565',
        accent: '#8B92A5',
        className: 'fc-status-open',
    };
}

export function mountCalendarView(containerEl, tasks, statusMap, {
    initialView = 'dayGridMonth',
    onSelectTask,
    onRescheduleTask,
    onTitleChange,
}) {
    if (!containerEl) return null;

    const events = [];
    for (const task of tasks) {
        const start = toIsoDate(task.start_date) || toIsoDate(task.due_date);
        if (!start) continue;

        const due = toIsoDate(task.due_date) || start;
        const status = statusMap[task.status_id];
        const palette = eventPalette(status?.type);

        events.push({
            id: String(task.id),
            title: task.title,
            start,
            end: addDays(due, 1),
            allDay: true,
            backgroundColor: palette.bg,
            borderColor: palette.accent,
            textColor: palette.text,
            classNames: [palette.className],
            extendedProps: { taskId: task.id, accentColor: palette.accent },
        });
    }

    const isCompactViewport = typeof window !== 'undefined' && window.innerWidth < 768;

    const calendar = new Calendar(containerEl, {
        plugins: [dayGridPlugin, interactionPlugin],
        initialView,
        firstDay: 1,
        height: 'auto',
        editable: true,
        eventResizableFromStart: true,
        dayMaxEvents: isCompactViewport ? 2 : false,
        headerToolbar: false,
        dayHeaderFormat: { weekday: isCompactViewport ? 'narrow' : 'short' },
        events,
        datesSet(info) {
            if (onTitleChange) {
                onTitleChange(info.view.title);
            }
        },
        eventDidMount(info) {
            const accent = info.event.extendedProps.accentColor;
            if (accent && info.el) {
                info.el.style.borderLeft = `2.5px solid ${accent}`;
            }
        },
        eventClick(info) {
            const taskId = Number(info.event.extendedProps.taskId);
            if (taskId && onSelectTask) {
                onSelectTask(taskId);
            }
        },
        async eventDrop(info) {
            const taskId = Number(info.event.extendedProps.taskId);
            const newStart = toIsoDate(info.event.start);
            const exclusiveEnd = info.event.end ? toIsoDate(info.event.end) : null;
            const newDue = exclusiveEnd ? addDays(exclusiveEnd, -1) : newStart;

            try {
                await onRescheduleTask(taskId, newStart, newDue);
            } catch {
                info.revert();
            }
        },
        async eventResize(info) {
            const taskId = Number(info.event.extendedProps.taskId);
            const newStart = toIsoDate(info.event.start);
            const exclusiveEnd = info.event.end ? toIsoDate(info.event.end) : null;
            const newDue = exclusiveEnd ? addDays(exclusiveEnd, -1) : newStart;

            try {
                await onRescheduleTask(taskId, newStart, newDue);
            } catch {
                info.revert();
            }
        },
    });

    calendar.render();
    if (onTitleChange) {
        onTitleChange(calendar.view.title);
    }

    return calendar;
}
