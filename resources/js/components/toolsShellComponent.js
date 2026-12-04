export default function toolsShellComponent(config = {}) {
    return {
        taskLists: config.taskLists || [],
        mobileToolsNavOpen: false,
        toast: null,

        // Shared "Convert to Task" Modal state (pushes items to POST /lists/{list}/tasks)
        convertModalOpen: false,
        convertingTask: false,
        convertForm: {
            list_id: config.taskLists?.[0]?.id || '',
            title: '',
            description: '',
            priority: 'high',
            due_date: '',
        },

        csrfToken() {
            return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        },

        notify(message, type = 'success') {
            this.toast = { message, type };
            setTimeout(() => {
                if (this.toast?.message === message) this.toast = null;
            }, 3800);
        },

        async api(url, options = {}) {
            const isFormData = options.body instanceof FormData;
            const headers = {
                Accept: 'application/json',
                'X-CSRF-TOKEN': this.csrfToken(),
                ...(isFormData ? {} : { 'Content-Type': 'application/json' }),
                ...(options.headers || {}),
            };

            const res = await fetch(url, {
                credentials: 'same-origin',
                ...options,
                headers,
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

        openConvertToTask({ title = '', description = '', priority = 'high', due_date = '' } = {}) {
            this.convertForm = {
                list_id: this.convertForm.list_id || this.taskLists?.[0]?.id || '',
                title: String(title || '').slice(0, 240),
                description: String(description || ''),
                priority: priority || 'high',
                due_date: due_date || '',
            };
            this.convertModalOpen = true;
        },

        async submitConvertToTask() {
            if (!this.convertForm.list_id) {
                this.notify('Please select a target Task List first.', 'error');
                return;
            }
            if (!this.convertForm.title.trim()) {
                this.notify('Task title is required.', 'error');
                return;
            }

            this.convertingTask = true;
            try {
                await this.api(`/lists/${this.convertForm.list_id}/tasks`, {
                    method: 'POST',
                    body: JSON.stringify({
                        title: this.convertForm.title.trim(),
                        description: this.convertForm.description.trim() || null,
                        priority: this.convertForm.priority || null,
                        due_date: this.convertForm.due_date || null,
                    }),
                });
                this.convertModalOpen = false;
                this.notify('Task created in your workspace list.');
            } finally {
                this.convertingTask = false;
            }
        },

        formatMoney(val) {
            const n = Number(val || 0);
            return n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        },

        initials(name) {
            const parts = String(name || '').trim().split(/\s+/).filter(Boolean);
            if (!parts.length) return '?';
            return parts.slice(0, 2).map(p => p[0]).join('').toUpperCase();
        },
    };
}
