@extends('tools.layout')

@section('title', 'Branch Directory — Tools')
@section('tool_crumb', 'Branch Directory')

@section('tool_content')
<div
    x-data="{
        tab: 'branches',
        branches: @js($initialBranches),
        devices: @js($initialDevices),
        cashiers: @js($initialCashiers),
        seeding: false,
        branchForm: { name: '', cost_center: '', acc_number: '' },
        deviceForm: { branch_id: {{ $initialBranches[0]->id ?? 'null' }}, device_number: '' },
        cashierForm: { branch_id: {{ $initialBranches[0]->id ?? 'null' }}, external_user_id: '', cashier_number: '' },
        async seedDefaults() {
            this.seeding = true;
            try {
                const res = await this.api('/tools/branch-directory/seed-defaults', { method: 'POST' });
                this.branches = res.branches;
                this.devices = res.devices;
                this.cashiers = res.cashiers;
                if (this.branches.length && !this.deviceForm.branch_id) {
                    this.deviceForm.branch_id = this.branches[0].id;
                    this.cashierForm.branch_id = this.branches[0].id;
                }
                this.notify('Default branches, devices, cashiers & metrics seeded.');
            } finally {
                this.seeding = false;
            }
        },
        async addBranch() {
            const res = await this.api('/tools/branch-directory/branches', { method: 'POST', body: JSON.stringify(this.branchForm) });
            this.branches.push(res.branch);
            this.branchForm = { name: '', cost_center: '', acc_number: '' };
            if (!this.deviceForm.branch_id) { this.deviceForm.branch_id = res.branch.id; this.cashierForm.branch_id = res.branch.id; }
            this.notify('Branch added.');
        },
        async deleteBranch(id) {
            await this.api(`/tools/branch-directory/branches/${id}`, { method: 'DELETE' });
            this.branches = this.branches.filter(b => b.id !== id);
            this.devices = this.devices.filter(d => d.branch_id !== id);
            this.cashiers = this.cashiers.filter(c => c.branch_id !== id);
            this.notify('Branch removed.');
        },
        async addDevice() {
            const res = await this.api('/tools/branch-directory/devices', { method: 'POST', body: JSON.stringify(this.deviceForm) });
            this.devices.unshift(res.device);
            this.deviceForm.device_number = '';
            this.notify('POS device registered.');
        },
        async deleteDevice(id) {
            await this.api(`/tools/branch-directory/devices/${id}`, { method: 'DELETE' });
            this.devices = this.devices.filter(d => d.id !== id);
            this.notify('POS device deleted.');
        },
        async addCashier() {
            const res = await this.api('/tools/branch-directory/cashiers', { method: 'POST', body: JSON.stringify(this.cashierForm) });
            this.cashiers.unshift(res.cashier);
            this.cashierForm.external_user_id = '';
            this.cashierForm.cashier_number = '';
            this.notify('Cashier mapping added.');
        },
        async deleteCashier(id) {
            await this.api(`/tools/branch-directory/cashiers/${id}`, { method: 'DELETE' });
            this.cashiers = this.cashiers.filter(c => c.id !== id);
            this.notify('Cashier mapping deleted.');
        }
    }"
    class="space-y-6"
>
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-xl sm:text-2xl font-semibold tracking-tight text-slate-900">Branch Directory · الفروع والأجهزة والكاشيرات</h1>
            <p class="text-13 text-slate-500 mt-1">Manage globally shared branches, POS terminal IDs, and cashier user mappings.</p>
        </div>
        <button type="button" @click="seedDefaults()" :disabled="seeding"
            class="min-h-[40px] sm:min-h-0 px-4 py-2 rounded-lg bg-[#4F46E5] hover:bg-indigo-700 text-white text-xs font-semibold shadow-sm disabled:opacity-50 transition"
            x-text="seeding ? 'Seeding…' : '⚡ Seed Default Directory'">
        </button>
    </div>

    {{-- Tab Bar --}}
    <div class="inline-flex items-center bg-white border border-[#E2E8F0] rounded-lg p-1 text-xs font-medium shadow-card overflow-x-auto no-scrollbar max-w-full">
        <button type="button" @click="tab = 'branches'" class="px-3 py-1.5 rounded-md shrink-0" :class="tab === 'branches' ? 'bg-[#4F46E5] text-white' : 'text-slate-600'">Branches (<span x-text="branches.length"></span>)</button>
        <button type="button" @click="tab = 'devices'" class="px-3 py-1.5 rounded-md shrink-0" :class="tab === 'devices' ? 'bg-[#4F46E5] text-white' : 'text-slate-600'">POS Devices (<span x-text="devices.length"></span>)</button>
        <button type="button" @click="tab = 'cashiers'" class="px-3 py-1.5 rounded-md shrink-0" :class="tab === 'cashiers' ? 'bg-[#4F46E5] text-white' : 'text-slate-600'">Cashiers (<span x-text="cashiers.length"></span>)</button>
    </div>

    {{-- TAB 1: Branches --}}
    <div x-show="tab === 'branches'" class="space-y-4">
        <form @submit.prevent="addBranch()" class="bg-white border border-[#E2E8F0] rounded-xl p-4 shadow-card grid grid-cols-1 sm:grid-cols-4 gap-2.5">
            <input type="text" x-model="branchForm.name" required placeholder="Branch Name (e.g. توفير 6)" class="text-base sm:text-xs border border-[#E2E8F0] rounded-lg px-3 py-2">
            <input type="text" x-model="branchForm.cost_center" required placeholder="Cost Center (e.g. 105)" class="text-base sm:text-xs border border-[#E2E8F0] rounded-lg px-3 py-2">
            <input type="text" x-model="branchForm.acc_number" required placeholder="Account # (e.g. 1111010015)" class="text-base sm:text-xs border border-[#E2E8F0] rounded-lg px-3 py-2">
            <button type="submit" class="min-h-[40px] sm:min-h-0 px-4 py-2 rounded-lg bg-[#4F46E5] text-white text-xs font-semibold">+ Add Branch</button>
        </form>
        <div class="bg-white border border-[#E2E8F0] rounded-xl shadow-card divide-y divide-[#E2E8F0]">
            <template x-for="b in branches" :key="b.id">
                <div class="px-4 py-3 flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-semibold text-slate-900" x-text="b.name"></span>
                        <span class="text-slate-400 font-mono" x-text="`CC ${b.cost_center} · Acc ${b.acc_number}`"></span>
                        <template x-if="b.creator?.name">
                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full bg-slate-100 text-[10.5px] text-slate-600">
                                <span class="w-3.5 h-3.5 rounded-full bg-indigo-100 text-[#4F46E5] text-[8.5px] font-bold inline-flex items-center justify-center" x-text="initials(b.creator.name)"></span>
                                <span x-text="b.creator.name"></span>
                            </span>
                        </template>
                    </div>
                    <button type="button" @click="deleteBranch(b.id)" class="text-rose-600 hover:underline font-medium">Delete</button>
                </div>
            </template>
            <div x-show="branches.length === 0" class="p-8 text-center text-xs text-slate-400">No branches yet. Click "Seed Default Directory" or add manually.</div>
        </div>
    </div>

    {{-- TAB 2: POS Devices --}}
    <div x-show="tab === 'devices'" x-cloak class="space-y-4">
        <form @submit.prevent="addDevice()" class="bg-white border border-[#E2E8F0] rounded-xl p-4 shadow-card grid grid-cols-1 sm:grid-cols-3 gap-2.5">
            <select x-model="deviceForm.branch_id" required class="text-base sm:text-xs border border-[#E2E8F0] rounded-lg px-3 py-2 bg-white">
                <template x-for="b in branches" :key="b.id"><option :value="b.id" x-text="b.name"></option></template>
            </select>
            <input type="text" x-model="deviceForm.device_number" required placeholder="Device Number (e.g. 81096203)" class="text-base sm:text-xs border border-[#E2E8F0] rounded-lg px-3 py-2 font-mono">
            <button type="submit" class="min-h-[40px] sm:min-h-0 px-4 py-2 rounded-lg bg-[#4F46E5] text-white text-xs font-semibold">+ Register Device</button>
        </form>
        <div class="bg-white border border-[#E2E8F0] rounded-xl shadow-card divide-y divide-[#E2E8F0]">
            <template x-for="d in devices" :key="d.id">
                <div class="px-4 py-3 flex items-center justify-between gap-2 text-xs">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-mono font-semibold text-slate-900" x-text="d.device_number"></span>
                        <span class="text-slate-500" x-text="d.branch?.name || ('#' + d.branch_id)"></span>
                        <template x-if="d.creator?.name">
                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full bg-slate-100 text-[10.5px] text-slate-600">
                                <span class="w-3.5 h-3.5 rounded-full bg-indigo-100 text-[#4F46E5] text-[8.5px] font-bold inline-flex items-center justify-center" x-text="initials(d.creator.name)"></span>
                                <span x-text="d.creator.name"></span>
                            </span>
                        </template>
                    </div>
                    <button type="button" @click="deleteDevice(d.id)" class="text-rose-600 hover:underline font-medium">Delete</button>
                </div>
            </template>
            <div x-show="devices.length === 0" class="p-8 text-center text-xs text-slate-400">No POS devices registered yet.</div>
        </div>
    </div>

    {{-- TAB 3: Cashier Users --}}
    <div x-show="tab === 'cashiers'" x-cloak class="space-y-4">
        <form @submit.prevent="addCashier()" class="bg-white border border-[#E2E8F0] rounded-xl p-4 shadow-card grid grid-cols-1 sm:grid-cols-4 gap-2.5">
            <select x-model="cashierForm.branch_id" required class="text-base sm:text-xs border border-[#E2E8F0] rounded-lg px-3 py-2 bg-white">
                <template x-for="b in branches" :key="b.id"><option :value="b.id" x-text="b.name"></option></template>
            </select>
            <input type="number" x-model="cashierForm.external_user_id" required placeholder="External User ID (e.g. 203)" class="text-base sm:text-xs border border-[#E2E8F0] rounded-lg px-3 py-2">
            <input type="text" x-model="cashierForm.cashier_number" required placeholder="Cashier # (e.g. 16)" class="text-base sm:text-xs border border-[#E2E8F0] rounded-lg px-3 py-2">
            <button type="submit" class="min-h-[40px] sm:min-h-0 px-4 py-2 rounded-lg bg-[#4F46E5] text-white text-xs font-semibold">+ Add Cashier</button>
        </form>
        <div class="bg-white border border-[#E2E8F0] rounded-xl shadow-card divide-y divide-[#E2E8F0]">
            <template x-for="c in cashiers" :key="c.id">
                <div class="px-4 py-3 flex items-center justify-between gap-2 text-xs">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-semibold text-slate-900" x-text="`Cashier #${c.cashier_number}`"></span>
                        <span class="text-slate-500" x-text="`UID ${c.external_user_id} · ${c.branch?.name || ('#' + c.branch_id)}`"></span>
                        <template x-if="c.creator?.name">
                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full bg-slate-100 text-[10.5px] text-slate-600">
                                <span class="w-3.5 h-3.5 rounded-full bg-indigo-100 text-[#4F46E5] text-[8.5px] font-bold inline-flex items-center justify-center" x-text="initials(c.creator.name)"></span>
                                <span x-text="c.creator.name"></span>
                            </span>
                        </template>
                    </div>
                    <button type="button" @click="deleteCashier(c.id)" class="text-rose-600 hover:underline font-medium">Delete</button>
                </div>
            </template>
            <div x-show="cashiers.length === 0" class="p-8 text-center text-xs text-slate-400">No cashier mappings configured yet.</div>
        </div>
    </div>
</div>
@endsection
