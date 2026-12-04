@extends('tools.layout')

@section('title', 'Balance Audits — Tools')
@section('tool_crumb', 'Balance Audits')

@section('tool_content')
<div
    x-data="{
        branches: @js($branches),
        audits: @js($initialAudits),
        uploading: false,
        savingManual: false,
        unmatchedUsers: [],
        editingId: null,
        editForm: {},
        manualForm: {
            audit_date: '{{ now()->format('Y-m-d') }}',
            branch_id: {{ $branches[0]->id ?? 'null' }},
            cashier_number: '',
            external_user_id: '',
            balance: ''
        },
        async importBalances(evt) {
            const input = evt.target.querySelector('input[type=file]');
            if (!input?.files?.length) return;
            const fd = new FormData();
            fd.append('file', input.files[0]);
            this.uploading = true;
            try {
                const res = await this.api('/tools/balance-audits/import', { method: 'POST', body: fd });
                this.audits = [...(res.audits || []), ...this.audits];
                this.unmatchedUsers = res.unmatched_users || [];
                input.value = '';
                this.notify(`Imported ${res.imported_count} balance audit(s).`);
            } finally {
                this.uploading = false;
            }
        },
        async addManual() {
            this.savingManual = true;
            try {
                const res = await this.api('/tools/balance-audits', {
                    method: 'POST',
                    body: JSON.stringify({
                        ...this.manualForm,
                        external_user_id: this.manualForm.external_user_id ? Number(this.manualForm.external_user_id) : null,
                    }),
                });
                this.audits.unshift(res.audit);
                this.manualForm.cashier_number = '';
                this.manualForm.balance = '';
                this.notify('Audit balance saved.');
            } finally {
                this.savingManual = false;
            }
        },
        startEdit(a) {
            this.editingId = a.id;
            this.editForm = {
                audit_date: String(a.audit_date || '').slice(0, 10),
                branch_id: a.branch_id,
                cashier_number: a.cashier_number,
                external_user_id: a.external_user_id || '',
                balance: a.balance,
            };
        },
        async saveEdit(id) {
            const res = await this.api(`/tools/balance-audits/${id}`, {
                method: 'PATCH',
                body: JSON.stringify({
                    ...this.editForm,
                    external_user_id: this.editForm.external_user_id ? Number(this.editForm.external_user_id) : null,
                }),
            });
            const idx = this.audits.findIndex(a => a.id === id);
            if (idx >= 0) this.audits.splice(idx, 1, res.audit);
            this.editingId = null;
            this.notify('Audit record updated.');
        },
        async deleteAudit(id) {
            await this.api(`/tools/balance-audits/${id}`, { method: 'DELETE' });
            this.audits = this.audits.filter(a => a.id !== id);
            this.notify('Audit record deleted.');
        }
    }"
    class="space-y-6"
>
    <div>
        <h1 class="text-xl sm:text-2xl font-semibold tracking-tight text-slate-900">Balance Audits · أرصدة وجرد الصناديق</h1>
        <p class="text-13 text-slate-500 mt-1">Import cashier closing balances via Excel (`user_id`, `balance`, `date`) or manage audit rows manually. Mapped cashiers: <strong>{{ $cashierUsersCount }}</strong>.</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        {{-- Excel Import Card --}}
        <form @submit.prevent="importBalances($event)" class="bg-white border border-[#E2E8F0] rounded-xl p-5 shadow-card space-y-4">
            <h2 class="text-sm font-semibold text-slate-900">Import Balances (Excel / CSV)</h2>
            <input type="file" name="file" accept=".xlsx,.xls,.csv" required
                class="w-full text-sm text-slate-600 file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 file:text-[#4F46E5] hover:file:bg-indigo-100">
            <button type="submit" :disabled="uploading"
                class="w-full min-h-[42px] sm:min-h-0 px-4 py-2 rounded-lg bg-[#4F46E5] hover:bg-indigo-700 text-white text-xs font-semibold shadow-sm disabled:opacity-50 transition"
                x-text="uploading ? 'Importing…' : 'Upload & Import Balances'"></button>
        </form>

        {{-- Manual Entry Card --}}
        <form @submit.prevent="addManual()" class="bg-white border border-[#E2E8F0] rounded-xl p-5 shadow-card space-y-3">
            <h2 class="text-sm font-semibold text-slate-900">Add Manual Balance Audit</h2>
            <div class="grid grid-cols-2 gap-2.5">
                <input type="date" x-model="manualForm.audit_date" required class="text-base sm:text-xs border border-[#E2E8F0] rounded-lg px-2.5 py-2">
                <select x-model="manualForm.branch_id" required class="text-base sm:text-xs border border-[#E2E8F0] rounded-lg px-2.5 py-2 bg-white">
                    <template x-for="b in branches" :key="b.id"><option :value="b.id" x-text="b.name"></option></template>
                </select>
                <input type="text" x-model="manualForm.cashier_number" required placeholder="Cashier #" class="text-base sm:text-xs border border-[#E2E8F0] rounded-lg px-2.5 py-2">
                <input type="number" step="0.01" x-model="manualForm.balance" required placeholder="Balance (SAR)" class="text-base sm:text-xs border border-[#E2E8F0] rounded-lg px-2.5 py-2 tabular-nums">
            </div>
            <button type="submit" :disabled="savingManual"
                class="w-full min-h-[42px] sm:min-h-0 px-4 py-2 rounded-lg border border-[#4F46E5] text-[#4F46E5] hover:bg-indigo-50 text-xs font-semibold transition"
                x-text="savingManual ? 'Saving…' : '+ Save Manual Audit'"></button>
        </form>
    </div>

    <div x-show="unmatchedUsers.length > 0" x-cloak class="bg-amber-50 border border-amber-200 rounded-xl p-4 space-y-2">
        <div class="text-xs font-semibold text-amber-900">Unmapped Cashier User IDs</div>
        <div class="flex flex-wrap gap-2">
            <template x-for="uid in unmatchedUsers" :key="uid">
                <span class="inline-flex items-center gap-2 px-2.5 py-1 rounded-lg bg-white border border-amber-200 text-xs">
                    <span class="font-mono font-semibold" x-text="`User #${uid}`"></span>
                    <button type="button" @click="openConvertToTask({ title: `ربط رقم كاشير غير معرّف (${uid})`, description: `ظهر المعرف ${uid} في ملف أرصدة الجرد ولم يُربط بفرع بعد.`, priority: 'high' })"
                        class="text-[#4F46E5] hover:underline font-medium">+ Convert to Task</button>
                </span>
            </template>
        </div>
    </div>

    {{-- Audits List --}}
    <div class="bg-white border border-[#E2E8F0] rounded-xl shadow-card overflow-hidden">
        <div class="hidden md:grid grid-cols-12 gap-3 px-4 py-3 bg-[#F8FAFC] border-b border-[#E2E8F0] text-2xs font-semibold uppercase text-slate-500">
            <div class="col-span-2">Date</div>
            <div class="col-span-3">Branch</div>
            <div class="col-span-2">Cashier / User</div>
            <div class="col-span-2 text-right">Balance</div>
            <div class="col-span-3 text-right">Actions</div>
        </div>
        <div class="divide-y divide-[#E2E8F0]">
            <template x-for="a in audits" :key="a.id">
                <div class="px-4 py-3 text-xs">
                    <template x-if="editingId === a.id">
                        <form @submit.prevent="saveEdit(a.id)" class="grid grid-cols-2 sm:grid-cols-5 gap-2 items-center">
                            <input type="date" x-model="editForm.audit_date" class="text-base sm:text-xs border rounded-lg px-2 py-1.5">
                            <select x-model="editForm.branch_id" class="text-base sm:text-xs border rounded-lg px-2 py-1.5 bg-white">
                                <template x-for="b in branches" :key="b.id"><option :value="b.id" x-text="b.name"></option></template>
                            </select>
                            <input type="text" x-model="editForm.cashier_number" class="text-base sm:text-xs border rounded-lg px-2 py-1.5">
                            <input type="number" step="0.01" x-model="editForm.balance" class="text-base sm:text-xs border rounded-lg px-2 py-1.5">
                            <div class="flex justify-end gap-1.5">
                                <button type="button" @click="editingId = null" class="px-2 py-1 rounded border text-xs">Cancel</button>
                                <button type="submit" class="px-2.5 py-1 rounded bg-[#4F46E5] text-white text-xs font-semibold">Save</button>
                            </div>
                        </form>
                    </template>
                    <template x-if="editingId !== a.id">
                        <div class="flex flex-col md:grid md:grid-cols-12 gap-1.5 md:gap-3 md:items-center">
                            <div class="md:col-span-2">
                                <div class="tabular-nums text-slate-500" x-text="String(a.audit_date || '').slice(0, 10)"></div>
                                <template x-if="a.creator?.name">
                                    <div class="mt-0.5 inline-flex items-center gap-1.5 text-[11px] text-slate-500">
                                        <span class="w-4 h-4 rounded-full bg-indigo-100 text-[#4F46E5] text-[9px] font-bold inline-flex items-center justify-center shrink-0" x-text="initials(a.creator.name)"></span>
                                        <span class="truncate max-w-[120px]" x-text="a.creator.name"></span>
                                        <template x-if="a.updater?.id && a.updater.id !== a.creator.id">
                                            <span class="text-slate-400" x-text="`· edited by ${a.updater.name}`"></span>
                                        </template>
                                    </div>
                                </template>
                            </div>
                            <div class="md:col-span-3 font-semibold text-slate-900" x-text="a.branch?.name || ('#' + a.branch_id)"></div>
                            <div class="md:col-span-2 text-slate-600" x-text="`#${a.cashier_number}${a.external_user_id ? ' (UID ' + a.external_user_id + ')' : ''}`"></div>
                            <div class="md:col-span-2 md:text-right font-semibold tabular-nums text-slate-900" x-text="formatMoney(a.balance)"></div>
                            <div class="md:col-span-3 flex items-center md:justify-end gap-1.5">
                                <button type="button" @click="openConvertToTask({ title: `مراجعة رصيد جرد كاشير ${a.cashier_number} (${a.branch?.name || ''})`, description: `التاريخ: ${String(a.audit_date || '').slice(0, 10)}\nالرصيد المسجل: ${a.balance} SAR`, priority: 'normal' })"
                                    class="px-2 py-1 rounded-md bg-indigo-50 text-[#4F46E5] text-[11px] font-medium">+ Task</button>
                                <button type="button" @click="startEdit(a)" class="px-2 py-1 rounded-md text-slate-600 hover:bg-slate-100 text-[11px] font-medium">Edit</button>
                                <button type="button" @click="deleteAudit(a.id)" class="px-2 py-1 rounded-md text-rose-600 hover:bg-rose-50 text-[11px] font-medium">Delete</button>
                            </div>
                        </div>
                    </template>
                </div>
            </template>
            <div x-show="audits.length === 0" class="p-10 text-center text-13 text-slate-400">No balance audits found.</div>
        </div>
    </div>
</div>
@endsection
