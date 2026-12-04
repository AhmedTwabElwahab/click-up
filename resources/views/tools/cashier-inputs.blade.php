@extends('tools.layout')

@section('title', 'Cashier Inputs — Tools')
@section('tool_crumb', 'Cashier Inputs')

@section('tool_content')
<div
    x-data="{
        branches: @js($branches),
        inputs: @js($initialInputs),
        mode: 'ledger',
        inputDate: '{{ now()->format('Y-m-d') }}',
        submitting: false,
        editingId: null,
        editForm: {},
        rows: [
            { branch_id: {{ $branches[0]->id ?? 'null' }}, cashier_number: '', cash_value: '', network_value: '', sales_return: 0, bond_number: '' },
            { branch_id: {{ $branches[0]->id ?? 'null' }}, cashier_number: '', cash_value: '', network_value: '', sales_return: 0, bond_number: '' },
            { branch_id: {{ $branches[0]->id ?? 'null' }}, cashier_number: '', cash_value: '', network_value: '', sales_return: 0, bond_number: '' },
        ],
        addRows(count = 3) {
            const defaultBranch = this.rows[this.rows.length - 1]?.branch_id || this.branches[0]?.id || '';
            for (let i = 0; i < count; i++) {
                this.rows.push({ branch_id: defaultBranch, cashier_number: '', cash_value: '', network_value: '', sales_return: 0, bond_number: '' });
            }
        },
        removeRow(idx) {
            if (this.rows.length > 1) this.rows.splice(idx, 1);
        },
        focusNextOnEnter(evt) {
            const fields = Array.from(evt.currentTarget.querySelectorAll('input:not([type=hidden]), select')).filter(el => !el.disabled);
            const i = fields.indexOf(document.activeElement);
            if (i >= 0 && i < fields.length - 1) {
                evt.preventDefault();
                fields[i + 1].focus();
            }
        },
        async submitBulk() {
            const validRows = this.rows.filter(r => String(r.cashier_number || '').trim() !== '' && r.branch_id);
            if (!validRows.length) {
                this.notify('Enter at least one cashier row with a branch and cashier number.', 'error');
                return;
            }
            this.submitting = true;
            try {
                const res = await this.api('/tools/cashier-inputs', {
                    method: 'POST',
                    body: JSON.stringify({ input_date: this.inputDate, rows: validRows }),
                });
                this.inputs = [...res.inputs, ...this.inputs];
                this.rows = [{ branch_id: this.branches[0]?.id || '', cashier_number: '', cash_value: '', network_value: '', sales_return: 0, bond_number: '' }];
                this.mode = 'ledger';
                this.notify(`Saved ${res.created_count} cashier input record(s).`);
            } finally {
                this.submitting = false;
            }
        },
        startEdit(row) {
            this.editingId = row.id;
            this.editForm = {
                input_date: String(row.input_date || '').slice(0, 10),
                branch_id: row.branch_id,
                cashier_number: row.cashier_number,
                cash_value: row.cash_value,
                network_value: row.network_value,
                sales_return: row.sales_return,
                bond_number: row.bond_number || '',
            };
        },
        async saveEdit(id) {
            const res = await this.api(`/tools/cashier-inputs/${id}`, {
                method: 'PATCH',
                body: JSON.stringify(this.editForm),
            });
            const idx = this.inputs.findIndex(r => r.id === id);
            if (idx >= 0) this.inputs.splice(idx, 1, res.input);
            this.editingId = null;
            this.notify('Cashier input updated.');
        },
        async deleteInput(id) {
            await this.api(`/tools/cashier-inputs/${id}`, { method: 'DELETE' });
            this.inputs = this.inputs.filter(r => r.id !== id);
            this.notify('Record deleted.');
        }
    }"
    class="space-y-6"
>
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-xl sm:text-2xl font-semibold tracking-tight text-slate-900">Cashier Inputs · إدخال مبيعات الكاشيرات</h1>
            <p class="text-13 text-slate-500 mt-1">Daily multi-branch cash, POS network, returns, and bond entry with keyboard Enter-to-advance.</p>
        </div>

        <div class="inline-flex items-center bg-white border border-[#E2E8F0] rounded-lg p-1 text-xs font-medium shadow-card">
            <button type="button" @click="mode = 'ledger'" class="px-3 py-1.5 rounded-md transition"
                :class="mode === 'ledger' ? 'bg-[#4F46E5] text-white' : 'text-slate-600 hover:text-slate-900'">Ledger (<span x-text="inputs.length"></span>)</button>
            <button type="button" @click="mode = 'bulk'" class="px-3 py-1.5 rounded-md transition"
                :class="mode === 'bulk' ? 'bg-[#4F46E5] text-white' : 'text-slate-600 hover:text-slate-900'">+ Bulk Entry</button>
        </div>
    </div>

    @if ($branches->isEmpty())
        <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 text-xs text-amber-800 flex flex-wrap items-center justify-between gap-3">
            <span>No branches configured yet. Add or seed branches first.</span>
            <a href="{{ route('tools.branch-directory.index') }}" class="px-3 py-1.5 rounded-lg bg-amber-600 text-white font-semibold">Go to Branch Directory →</a>
        </div>
    @endif

    {{-- Bulk Entry Builder (Replaces Legacy Inline JS DOM Cloning) --}}
    <form x-show="mode === 'bulk'" x-cloak @submit.prevent="submitBulk()" @keydown.enter="focusNextOnEnter($event)"
        class="bg-white border border-[#E2E8F0] rounded-xl p-4 sm:p-6 shadow-card space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-4 border-b border-[#E2E8F0] pb-4">
            <div class="w-full sm:w-56">
                <label class="block text-xs font-semibold text-slate-700 mb-1">Global Entry Date</label>
                <input type="date" x-model="inputDate" required
                    class="w-full text-base sm:text-13 rounded-lg border border-[#E2E8F0] px-3 py-2 outline-none focus:border-[#4F46E5]">
            </div>
            <div class="flex items-center gap-2">
                <button type="button" @click="addRows(3)"
                    class="min-h-[40px] sm:min-h-0 px-3 py-2 rounded-lg border border-[#E2E8F0] bg-slate-50 hover:bg-slate-100 text-xs font-semibold text-slate-700 transition">
                    + Add 3 Rows
                </button>
                <button type="submit" :disabled="submitting"
                    class="min-h-[40px] sm:min-h-0 px-4 py-2 rounded-lg bg-[#4F46E5] hover:bg-indigo-700 text-white text-xs font-semibold shadow-sm disabled:opacity-50 transition"
                    x-text="submitting ? 'Saving…' : 'Save All Rows'">
                </button>
            </div>
        </div>

        <div class="space-y-3">
            <template x-for="(row, idx) in rows" :key="idx">
                <div class="p-3.5 rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-7 gap-2.5 items-end">
                    <div class="col-span-2 sm:col-span-1">
                        <label class="block text-[11px] font-medium text-slate-500 mb-1">Branch</label>
                        <select x-model="row.branch_id" class="w-full text-base sm:text-xs bg-white border border-[#E2E8F0] rounded-lg px-2.5 py-2 outline-none focus:border-[#4F46E5]">
                            <template x-for="b in branches" :key="b.id">
                                <option :value="b.id" x-text="b.name"></option>
                            </template>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-medium text-slate-500 mb-1">Cashier #</label>
                        <input type="text" x-model="row.cashier_number" placeholder="e.g. 16"
                            class="w-full text-base sm:text-xs bg-white border border-[#E2E8F0] rounded-lg px-2.5 py-2 outline-none focus:border-[#4F46E5]">
                    </div>
                    <div>
                        <label class="block text-[11px] font-medium text-slate-500 mb-1">Cash (SAR)</label>
                        <input type="number" step="0.01" min="0" x-model="row.cash_value" placeholder="0.00"
                            class="w-full text-base sm:text-xs bg-white border border-[#E2E8F0] rounded-lg px-2.5 py-2 tabular-nums outline-none focus:border-[#4F46E5]">
                    </div>
                    <div>
                        <label class="block text-[11px] font-medium text-slate-500 mb-1">Network (SAR)</label>
                        <input type="number" step="0.01" min="0" x-model="row.network_value" placeholder="0.00"
                            class="w-full text-base sm:text-xs bg-white border border-[#E2E8F0] rounded-lg px-2.5 py-2 tabular-nums outline-none focus:border-[#4F46E5]">
                    </div>
                    <div>
                        <label class="block text-[11px] font-medium text-slate-500 mb-1">Return</label>
                        <input type="number" step="0.01" min="0" x-model="row.sales_return" placeholder="0.00"
                            class="w-full text-base sm:text-xs bg-white border border-[#E2E8F0] rounded-lg px-2.5 py-2 tabular-nums outline-none focus:border-[#4F46E5]">
                    </div>
                    <div>
                        <label class="block text-[11px] font-medium text-slate-500 mb-1">Bond #</label>
                        <input type="text" x-model="row.bond_number" placeholder="Optional"
                            class="w-full text-base sm:text-xs bg-white border border-[#E2E8F0] rounded-lg px-2.5 py-2 outline-none focus:border-[#4F46E5]">
                    </div>
                    <div class="flex justify-end">
                        <button type="button" @click="removeRow(idx)" class="min-w-[36px] min-h-[36px] rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 text-xs font-semibold">✕</button>
                    </div>
                </div>
            </template>
        </div>
    </form>

    {{-- Ledger View (Filterable + Responsive Cards/Table + Convert to Task) --}}
    <div x-show="mode === 'ledger'" class="space-y-4">
        <form method="GET" action="{{ route('tools.cashier-inputs.index') }}"
            class="bg-white border border-[#E2E8F0] rounded-xl p-3.5 shadow-card flex flex-wrap items-center gap-2.5">
            <input type="date" name="filter_date" value="{{ $filterDate }}"
                class="text-base sm:text-xs bg-white border border-[#E2E8F0] rounded-lg px-3 py-2 outline-none focus:border-[#4F46E5]">
            <button type="submit" class="px-3.5 py-2 rounded-lg bg-[#4F46E5] text-white text-xs font-semibold">Filter Date</button>
            @if ($filterDate)
                <a href="{{ route('tools.cashier-inputs.index') }}" class="text-xs font-medium text-slate-500 hover:text-slate-900">Clear</a>
            @endif
        </form>

        <div class="bg-white border border-[#E2E8F0] rounded-xl shadow-card overflow-hidden">
            <div class="hidden md:grid grid-cols-12 gap-3 px-4 py-3 bg-[#F8FAFC] border-b border-[#E2E8F0] text-2xs font-semibold uppercase text-slate-500">
                <div class="col-span-2">Date / Branch</div>
                <div class="col-span-1">Cashier</div>
                <div class="col-span-2 text-right">Cash</div>
                <div class="col-span-2 text-right">Network</div>
                <div class="col-span-1 text-right">Return</div>
                <div class="col-span-1">Bond</div>
                <div class="col-span-3 text-right">Actions</div>
            </div>

            <div class="divide-y divide-[#E2E8F0]">
                <template x-for="row in inputs" :key="row.id">
                    <div class="px-4 py-3.5 hover:bg-slate-50/70 transition">
                        <template x-if="editingId === row.id">
                            <form @submit.prevent="saveEdit(row.id)" class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 items-end">
                                <input type="date" x-model="editForm.input_date" class="text-base sm:text-xs border border-[#E2E8F0] rounded-lg px-2.5 py-1.5">
                                <select x-model="editForm.branch_id" class="text-base sm:text-xs border border-[#E2E8F0] rounded-lg px-2.5 py-1.5 bg-white">
                                    <template x-for="b in branches" :key="b.id"><option :value="b.id" x-text="b.name"></option></template>
                                </select>
                                <input type="text" x-model="editForm.cashier_number" class="text-base sm:text-xs border border-[#E2E8F0] rounded-lg px-2.5 py-1.5">
                                <input type="number" step="0.01" x-model="editForm.cash_value" class="text-base sm:text-xs border border-[#E2E8F0] rounded-lg px-2.5 py-1.5">
                                <input type="number" step="0.01" x-model="editForm.network_value" class="text-base sm:text-xs border border-[#E2E8F0] rounded-lg px-2.5 py-1.5">
                                <input type="number" step="0.01" x-model="editForm.sales_return" class="text-base sm:text-xs border border-[#E2E8F0] rounded-lg px-2.5 py-1.5">
                                <input type="text" x-model="editForm.bond_number" placeholder="Bond #" class="text-base sm:text-xs border border-[#E2E8F0] rounded-lg px-2.5 py-1.5">
                                <div class="flex items-center justify-end gap-1.5">
                                    <button type="button" @click="editingId = null" class="px-2.5 py-1.5 rounded-lg border text-xs">Cancel</button>
                                    <button type="submit" class="px-3 py-1.5 rounded-lg bg-[#4F46E5] text-white text-xs font-semibold">Save</button>
                                </div>
                            </form>
                        </template>

                        <template x-if="editingId !== row.id">
                            <div class="flex flex-col md:grid md:grid-cols-12 gap-2 md:gap-3 md:items-center text-xs">
                                <div class="md:col-span-2">
                                    <div class="font-semibold text-slate-900" x-text="row.branch?.name || ('#' + row.branch_id)"></div>
                                    <div class="text-2xs text-slate-400 tabular-nums" x-text="String(row.input_date || '').slice(0, 10)"></div>
                                    <template x-if="row.creator?.name">
                                        <div class="mt-1 inline-flex items-center gap-1.5 text-[11px] text-slate-500">
                                            <span class="w-4 h-4 rounded-full bg-indigo-100 text-[#4F46E5] text-[9px] font-bold inline-flex items-center justify-center shrink-0" x-text="initials(row.creator.name)"></span>
                                            <span class="truncate max-w-[130px]" x-text="row.creator.name"></span>
                                            <template x-if="row.updater?.id && row.updater.id !== row.creator.id">
                                                <span class="text-slate-400" x-text="`· edited by ${row.updater.name}`"></span>
                                            </template>
                                        </div>
                                    </template>
                                </div>
                                <div class="md:col-span-1 font-medium text-slate-700" x-text="`#${row.cashier_number}`"></div>
                                <div class="md:col-span-2 md:text-right tabular-nums"><span class="md:hidden text-slate-400">Cash: </span><span class="font-medium text-slate-900" x-text="formatMoney(row.cash_value)"></span></div>
                                <div class="md:col-span-2 md:text-right tabular-nums"><span class="md:hidden text-slate-400">Network: </span><span class="font-medium text-indigo-700" x-text="formatMoney(row.network_value)"></span></div>
                                <div class="md:col-span-1 md:text-right tabular-nums text-slate-500" x-text="formatMoney(row.sales_return)"></div>
                                <div class="md:col-span-1 text-slate-500" x-text="row.bond_number || '—'"></div>
                                <div class="md:col-span-3 flex flex-wrap items-center md:justify-end gap-1.5 pt-1 md:pt-0">
                                    <button type="button" @click="openConvertToTask({ title: `مراجعة إقفال كاشير ${row.cashier_number} (${row.branch?.name || ''})`, description: `التاريخ: ${String(row.input_date || '').slice(0, 10)}\nكاش: ${row.cash_value}\nشبكة: ${row.network_value}\nمرتجع: ${row.sales_return}\nسند: ${row.bond_number || '—'}`, priority: 'normal' })"
                                        class="px-2 py-1 rounded-md bg-indigo-50 text-[#4F46E5] hover:bg-indigo-100 text-[11px] font-medium">+ Task</button>
                                    <button type="button" @click="startEdit(row)" class="px-2 py-1 rounded-md text-slate-600 hover:bg-slate-100 text-[11px] font-medium">Edit</button>
                                    <button type="button" @click="deleteInput(row.id)" class="px-2 py-1 rounded-md text-rose-600 hover:bg-rose-50 text-[11px] font-medium">Delete</button>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>

                <div x-show="inputs.length === 0" class="p-10 text-center text-13 text-slate-400">
                    No cashier inputs recorded yet. Switch to <strong>+ Bulk Entry</strong> to log sales.
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
