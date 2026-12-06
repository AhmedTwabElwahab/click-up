import {
    activityActionPhrase,
    activityActorName,
    activityDayLabel,
    activityEventLabel,
    activityRelativeTime,
    activityStatusPillClass,
} from '../support/activityFormatter';

export default function workspaceActivityComponent(config) {
    return {
        workspace: config.workspace,
        members: config.members || [],
        events: config.events || [],
        items: config.initialFeed?.data || [],
        meta: config.initialFeed?.meta || { current_page: 1, last_page: 1, total: 0 },
        filters: {
            user_id: '',
            event: '',
            date_from: '',
            date_to: '',
        },
        loading: false,
        loadingMore: false,

        activityActionPhrase,
        activityActorName,
        activityEventLabel,
        activityRelativeTime,
        activityStatusPillClass,

        initials(name) {
            const parts = String(name || 'S').trim().split(/\s+/);
            return parts.slice(0, 2).map((p) => p[0]?.toUpperCase() || '').join('') || 'S';
        },

        groupedByDay() {
            const groups = [];
            const map = new Map();
            for (const item of this.items) {
                const label = activityDayLabel(item.created_at);
                if (!map.has(label)) {
                    const entry = { label, items: [] };
                    map.set(label, entry);
                    groups.push(entry);
                }
                map.get(label).items.push(item);
            }
            return groups;
        },

        hasFilters() {
            return Boolean(this.filters.user_id || this.filters.event || this.filters.date_from || this.filters.date_to);
        },

        async resetFilters() {
            this.filters = { user_id: '', event: '', date_from: '', date_to: '' };
            await this.fetchPage(1, false);
        },

        async applyFilters() {
            await this.fetchPage(1, false);
        },

        async loadMore() {
            if (this.meta.current_page >= this.meta.last_page || this.loadingMore) return;
            await this.fetchPage(this.meta.current_page + 1, true);
        },

        async fetchPage(page = 1, append = false) {
            if (append) {
                this.loadingMore = true;
            } else {
                this.loading = true;
            }

            try {
                const params = new URLSearchParams({ page: String(page) });
                if (this.filters.user_id) params.set('user_id', this.filters.user_id);
                if (this.filters.event) params.set('event', this.filters.event);
                if (this.filters.date_from) params.set('date_from', this.filters.date_from);
                if (this.filters.date_to) params.set('date_to', this.filters.date_to);

                const res = await fetch(`/workspace/activity?${params.toString()}`, {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                });

                if (!res.ok) return;
                const payload = await res.json();
                this.items = append ? [...this.items, ...(payload.data || [])] : (payload.data || []);
                this.meta = payload.meta || this.meta;
            } finally {
                this.loading = false;
                this.loadingMore = false;
            }
        },
    };
}
