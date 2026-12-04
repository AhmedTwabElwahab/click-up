@extends('tools.layout')

@section('title', 'Transaction Import — Tools')
@section('tool_crumb', 'Transaction Import')

@section('tool_content')
<div
    x-data="{
        transactions: @js($initialTransactions),
        uploading: false,
        lastReport: null,
        async uploadFile(evt) {
            const input = evt.target.querySelector('input[type=file]');
            if (!input?.files?.length) return;
            const fd = new FormData();
            fd.append('file', input.files[0]);
            this.uploading = true;
            try {
                const res = await this.api('/tools/transaction-import', { method: 'POST', body: fd });
                this.lastReport = res;
                this.transactions = [...(res.transactions || []), ...this.transactions];
                input.value = '';
                this.notify(`Imported ${res.imported_count} transaction(s).`);
            } finally {
                this.uploading = false;
            }
        },
        async deleteTx(id) {
            await this.api(`/tools/transaction-import/${id}`, { method: 'DELETE' });
            this.transactions = this.transactions.filter(t => t.id !== id);
            this.notify('Transaction removed.');
        }
    }"
    class="space-y-6"
>
    <div>
        <h1 class="text-xl sm:text-2xl font-semibold tracking-tight text-slate-900">POS Transaction Import · استيراد حركات الشبكة</h1>
        <p class="text-13 text-slate-500 mt-1">Upload Excel (`.xlsx`, `.xls`) or `.csv` POS settlements with columns <code class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700">device_number</code>, <code class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700">amount</code>, <code class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700">date</code>. Registered devices: <strong>{{ $devicesCount }}</strong>.</p>
    </div>

    {{-- Upload Card --}}
    <form @submit.prevent="uploadFile($event)" class="bg-white border border-[#E2E8F0] rounded-xl p-5 shadow-card flex flex-col sm:flex-row items-stretch sm:items-end gap-4">
        <div class="flex-1">
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Excel / CSV Settlement File</label>
            <input type="file" name="file" accept=".xlsx,.xls,.csv" required
                class="w-full text-sm text-slate-600 file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 file:text-[#4F46E5] hover:file:bg-indigo-100">
        </div>
        <button type="submit" :disabled="uploading"
            class="min-h-[42px] sm:min-h-0 px-5 py-2.5 rounded-lg bg-[#4F46E5] hover:bg-indigo-700 text-white text-xs font-semibold shadow-sm disabled:opacity-50 transition"
            x-text="uploading ? 'Importing…' : 'Import Transactions'">
        </button>
    </form>

    {{-- Unmatched Devices Warning + One-Click Convert to Task --}}
    <div x-show="lastReport && (lastReport.unmatched_devices || []).length > 0" x-cloak
        class="bg-amber-50 border border-amber-200 rounded-xl p-4 space-y-2.5">
        <div class="text-xs font-semibold text-amber-900">Unmatched Device Numbers Detected (<span x-text="lastReport?.unmatched_devices?.length"></span>)</div>
        <div class="flex flex-wrap gap-2">
            <template x-for="dev in (lastReport?.unmatched_devices || [])" :key="dev">
                <span class="inline-flex items-center gap-2 px-2.5 py-1 rounded-lg bg-white border border-amber-200 text-xs">
                    <span class="font-mono font-semibold text-slate-800" x-text="dev"></span>
                    <button type="button" @click="openConvertToTask({ title: `تعريف جهاز شبكة غير مسجل: ${dev}`, description: `ظهر رقم الجهاز ${dev} في ملف حركات الشبكة دون ربط بفرع في دليل الأجهزة.`, priority: 'high' })"
                        class="text-[#4F46E5] hover:underline font-medium">+ Convert to Task</button>
                </span>
            </template>
        </div>
    </div>

    {{-- Recent Imported Transactions --}}
    <div class="bg-white border border-[#E2E8F0] rounded-xl shadow-card overflow-hidden">
        <div class="hidden md:grid grid-cols-12 gap-3 px-4 py-3 bg-[#F8FAFC] border-b border-[#E2E8F0] text-2xs font-semibold uppercase text-slate-500">
            <div class="col-span-3">Date</div>
            <div class="col-span-3">Branch</div>
            <div class="col-span-3">Device #</div>
            <div class="col-span-2 text-right">Amount</div>
            <div class="col-span-1 text-right">Action</div>
        </div>
        <div class="divide-y divide-[#E2E8F0]">
            <template x-for="tx in transactions" :key="tx.id">
                <div class="flex flex-col md:grid md:grid-cols-12 gap-1.5 md:gap-3 px-4 py-3 text-xs md:items-center">
                    <div class="md:col-span-3">
                        <div class="tabular-nums text-slate-500" x-text="String(tx.transaction_date || '').slice(0, 10)"></div>
                        <template x-if="tx.creator?.name">
                            <div class="mt-0.5 inline-flex items-center gap-1.5 text-[11px] text-slate-500">
                                <span class="w-4 h-4 rounded-full bg-indigo-100 text-[#4F46E5] text-[9px] font-bold inline-flex items-center justify-center shrink-0" x-text="initials(tx.creator.name)"></span>
                                <span class="truncate max-w-[130px]" x-text="tx.creator.name"></span>
                            </div>
                        </template>
                    </div>
                    <div class="md:col-span-3 font-semibold text-slate-900" x-text="tx.branch?.name || ('#' + tx.branch_id)"></div>
                    <div class="md:col-span-3 font-mono text-slate-600" x-text="tx.device?.device_number || tx.device_id"></div>
                    <div class="md:col-span-2 md:text-right font-semibold tabular-nums text-slate-900" x-text="formatMoney(tx.amount)"></div>
                    <div class="md:col-span-1 md:text-right">
                        <button type="button" @click="deleteTx(tx.id)" class="text-rose-600 hover:underline font-medium">Delete</button>
                    </div>
                </div>
            </template>
            <div x-show="transactions.length === 0" class="p-10 text-center text-13 text-slate-400">
                No POS transactions imported yet.
            </div>
        </div>
    </div>
</div>
@endsection
