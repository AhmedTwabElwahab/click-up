export default function workspaceMembersComponent(config) {
    return {
        workspace: config.workspace,
        currentUser: config.currentUser,
        members: config.initialMembers || [],
        roles: config.roles || ['admin', 'member', 'guest'],
        search: '',
        roleFilter: 'all',

        // Add Member Modal state
        showAddModal: false,
        addForm: { name: '', email: '', role: 'member' },
        addErrors: {},
        submitting: false,

        // Inline Row Actions state
        updatingRoleId: null,
        confirmRemoveId: null,
        removingId: null,
        toast: null,

        csrfToken() {
            return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        },

        notify(message, type = 'success') {
            this.toast = { message, type };
            setTimeout(() => {
                if (this.toast?.message === message) this.toast = null;
            }, 3500);
        },

        roleCounts() {
            const counts = { all: this.members.length, admin: 0, member: 0, guest: 0 };
            for (const m of this.members) {
                if (counts[m.role] !== undefined) counts[m.role] += 1;
            }
            return counts;
        },

        filteredMembers() {
            const q = this.search.trim().toLowerCase();
            return this.members.filter((m) => {
                if (this.roleFilter !== 'all' && m.role !== this.roleFilter) {
                    return false;
                }
                if (!q) return true;
                return (m.name || '').toLowerCase().includes(q)
                    || (m.email || '').toLowerCase().includes(q)
                    || (m.role || '').toLowerCase().includes(q);
            });
        },

        initials(name) {
            const parts = String(name || 'U').trim().split(/\s+/);
            return parts.slice(0, 2).map((p) => p[0]?.toUpperCase() || '').join('') || 'U';
        },

        formatDate(iso) {
            if (!iso) return '—';
            const d = new Date(iso);
            if (Number.isNaN(d.getTime())) return '—';
            return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
        },

        roleBadgeClass(role) {
            return {
                admin: 'bg-indigo-50 text-indigo-700 border-indigo-200',
                member: 'bg-slate-100 text-slate-700 border-slate-200',
                guest: 'bg-amber-50 text-amber-700 border-amber-200',
            }[role] || 'bg-slate-100 text-slate-600 border-slate-200';
        },

        openAddModal() {
            this.addForm = { name: '', email: '', role: 'member' };
            this.addErrors = {};
            this.showAddModal = true;
            this.$nextTick(() => this.$refs.addNameInput?.focus());
        },

        async addMember() {
            this.submitting = true;
            this.addErrors = {};

            try {
                const res = await fetch('/workspace/members', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken(),
                    },
                    body: JSON.stringify(this.addForm),
                });

                const payload = await res.json().catch(() => ({}));

                if (res.status === 422 && payload.errors) {
                    this.addErrors = payload.errors;
                    return;
                }

                if (!res.ok) {
                    this.notify(payload.message || 'Unable to add member.', 'error');
                    return;
                }

                this.members.push(payload.member);
                this.showAddModal = false;
                this.notify(
                    payload.was_created
                        ? `${payload.member.name} created and invited to ${this.workspace.name}.`
                        : `${payload.member.name} added to ${this.workspace.name}.`,
                );
            } catch {
                this.notify('Network error while adding member.', 'error');
            } finally {
                this.submitting = false;
            }
        },

        async changeRole(member, nextRole) {
            if (member.is_owner || member.role === nextRole) return;

            const previousRole = member.role;
            member.role = nextRole;
            this.updatingRoleId = member.id;

            try {
                const res = await fetch(`/workspace/members/${member.id}/role`, {
                    method: 'PATCH',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken(),
                    },
                    body: JSON.stringify({ role: nextRole }),
                });

                const payload = await res.json().catch(() => ({}));
                if (!res.ok) {
                    member.role = previousRole;
                    this.notify(payload.message || 'Failed to update role.', 'error');
                    return;
                }

                member.role = payload.member?.role || nextRole;
                this.notify(`Updated ${member.name}'s role to ${member.role}.`);
            } catch {
                member.role = previousRole;
                this.notify('Network error while updating role.', 'error');
            } finally {
                this.updatingRoleId = null;
            }
        },

        async removeMember(member) {
            if (member.is_owner) return;

            this.removingId = member.id;
            try {
                const res = await fetch(`/workspace/members/${member.id}`, {
                    method: 'DELETE',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken(),
                    },
                });

                const payload = await res.json().catch(() => ({}));
                if (!res.ok) {
                    this.notify(payload.message || 'Failed to remove member.', 'error');
                    return;
                }

                this.members = this.members.filter((m) => m.id !== member.id);
                this.confirmRemoveId = null;
                this.notify(`${member.name} removed from ${this.workspace.name}.`);
            } catch {
                this.notify('Network error while removing member.', 'error');
            } finally {
                this.removingId = null;
            }
        },
    };
}
