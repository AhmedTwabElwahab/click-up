export function formatDurationCompact(totalSeconds) {
    const sec = Math.max(0, Math.floor(Number(totalSeconds) || 0));
    const h = Math.floor(sec / 3600);
    const m = Math.floor((sec % 3600) / 60);
    const s = sec % 60;
    return [h, m, s].map((v) => String(v).padStart(2, '0')).join(':');
}

export function activityStatusPillClass(type) {
    return {
        open: 'bg-slate-100 text-slate-700 border-slate-200',
        in_progress: 'bg-indigo-50 text-indigo-700 border-indigo-200',
        closed: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    }[type] || 'bg-slate-100 text-slate-700 border-slate-200';
}

export function activityRelativeTime(iso) {
    if (!iso) return '';
    const diffSec = Math.max(0, Math.floor((Date.now() - new Date(iso).getTime()) / 1000));
    if (diffSec < 60) return 'just now';
    const mins = Math.floor(diffSec / 60);
    if (mins === 1) return '1 min ago';
    if (mins < 60) return `${mins} mins ago`;
    const hrs = Math.floor(mins / 60);
    if (hrs === 1) return '1 hr ago';
    if (hrs < 24) return `${hrs} hrs ago`;
    return new Date(iso).toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
}

export function activityDayLabel(iso) {
    if (!iso) return 'Earlier';
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) return 'Earlier';

    const now = new Date();
    const startOfToday = new Date(now.getFullYear(), now.getMonth(), now.getDate()).getTime();
    const startOfDate = new Date(date.getFullYear(), date.getMonth(), date.getDate()).getTime();
    const diffDays = Math.round((startOfToday - startOfDate) / 86400000);

    if (diffDays === 0) return 'Today';
    if (diffDays === 1) return 'Yesterday';
    return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
}

export function activityActorName(log) {
    return log?.user?.name || log?.properties?.actor_label || 'System Automation';
}

export function activityEventLabel(event) {
    return {
        created: 'Created',
        updated: 'Updated',
        deleted: 'Deleted',
        status_changed: 'Status changed',
        priority_changed: 'Priority changed',
        due_date_changed: 'Due date changed',
        assigned: 'Assigned',
        unassigned: 'Unassigned',
        comment_added: 'Comment added',
        comment_edited: 'Comment edited',
        proofing_pin_added: 'Proofing pin added',
        comment_resolved: 'Comment resolved',
        comment_reopened: 'Comment reopened',
        attachment_added: 'Attachment added',
        timer_started: 'Timer started',
        timer_stopped: 'Timer stopped',
        manual_time_logged: 'Manual time logged',
        time_entry_updated: 'Time entry updated',
        member_added: 'Member added',
        member_role_updated: 'Role updated',
        member_removed: 'Member removed',
        tool_seeded: 'Tools seeded',
        tool_imported: 'Data imported',
        tool_exported: 'Report exported',
        automation_executed: 'Automation executed',
        recurring_task_created: 'Recurring task created',
    }[event] || event;
}

export function activityActionPhrase(log) {
    const props = log.properties || {};
    const subject = (log.subject_type || '').toLowerCase();

    switch (log.event) {
        case 'created':
            return props.parent_id ? 'created subtask' : `created ${subject}`;
        case 'deleted':
            return `deleted ${subject}`;
        case 'status_changed':
            return 'changed status on';
        case 'priority_changed':
            return `changed priority (${props.old || 'none'} → ${props.new || 'none'}) on`;
        case 'due_date_changed':
            return `updated due date (${props.new || 'cleared'}) on`;
        case 'assigned':
            return `assigned ${(props.users || []).join(', ')} to`;
        case 'unassigned':
            return `unassigned ${(props.users || []).join(', ')} from`;
        case 'comment_added':
            return 'commented on';
        case 'comment_edited':
            return 'edited comment on';
        case 'proofing_pin_added':
            return `pinned proofing feedback${props.page_number ? ` (Page ${props.page_number})` : ''} on`;
        case 'comment_resolved':
            return 'resolved assigned comment on';
        case 'comment_reopened':
            return 'reopened assigned comment on';
        case 'attachment_added':
            return 'uploaded attachment';
        case 'timer_started':
            return 'started live timer on';
        case 'timer_stopped':
            return `stopped timer (${formatDurationCompact(props.duration_seconds)}) on`;
        case 'manual_time_logged':
            return `logged ${formatDurationCompact(props.duration_seconds)} manually on`;
        case 'time_entry_updated':
            return `updated time entry (${formatDurationCompact(props.duration_seconds)}) on`;
        case 'member_added':
            return `added workspace member (${props.new || 'member'})`;
        case 'member_role_updated':
            return `changed role (${props.old} → ${props.new}) for`;
        case 'member_removed':
            return 'removed workspace member';
        case 'tool_seeded':
            return 'initialized workspace defaults for';
        case 'tool_imported':
            return 'imported data into';
        case 'tool_exported':
            return 'generated Excel export for';
        case 'automation_executed':
            return `ran rule “${props.automation_name || 'Automation'}” (${props.action_type || 'action'}) on`;
        case 'recurring_task_created':
            return `generated recurring task (${props.frequency || 'scheduled'})`;
        default:
            return `updated ${subject}`;
    }
}
