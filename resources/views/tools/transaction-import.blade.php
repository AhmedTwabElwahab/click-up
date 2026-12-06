@extends('tools.layout')

@section('title', 'Al Rajhi Statement & POS Import — Tools')
@section('tool_crumb', 'Transaction Import')

@section('tool_content')
<div
    x-data="{
        transactions: @js($initialTransactions),
        branches: @js($branches),
        devicesCount: @js($devicesCount),

        selectedFile: null,
        selectedFileName: '',
        selectedFileSize: '',
        isDragging: false,
        isLegacyCsv: false,

        previewing: false,
        importing: false,
        exporting: false,
        preview: null,
        previewTab: 'commissions',
        lastReport: null,

        // Inline Quick Device / Cost Center Mapping Modal
        mapModalOpen: false,
        mappingDevice: false,
        mapForm: {
            device_number: '',
            branch_id: '',
            cost_center: '',
            reason: '',
        },

        formatBytes(bytes) {
            const b = Number(bytes || 0);
            if (b < 1024) return `${b} B`;
            if (b < 1048576) return `${(b / 1024).toFixed(1)} KB`;
            return `${(b / 1048576).toFixed(2)} MB`;
        },

        handleDrop(evt) {
            this.isDragging = false;
            const file = evt.dataTransfer?.files?.[0];
            if (file) this.selectFile(file);
        },

        handleFileChange(evt) {
            const file = evt.target?.files?.[0];
            if (file) this.selectFile(file);
        },

        async selectFile(file) {
            this.selectedFile = file;
            this.selectedFileName = file.name || '';
            this.selectedFileSize = this.formatBytes(file.size);
            this.lastReport = null;

            const ext = (file.name.split('.').pop() || '').toLowerCase();
            this.isLegacyCsv = ext === 'csv' || ext === 'txt';

            if (this.isLegacyCsv) {
                this.preview = null;
                this.notify('CSV selected. Click Import Deposits to process legacy flat settlement file.');
                return;
            }

            await this.runPreview();
        },

        clearFile() {
            this.selectedFile = null;
            this.selectedFileName = '';
            this.selectedFileSize = '';
            this.preview = null;
            this.lastReport = null;
            this.isLegacyCsv = false;
            if (this.$refs.bankFileInput) this.$refs.bankFileInput.value = '';
        },

        async runPreview() {
            if (!this.selectedFile) return;
            const fd = new FormData();
            fd.append('file', this.selectedFile);

            this.previewing = true;
            try {
                const res = await this.api('/tools/transaction-import/preview', { method: 'POST', body: fd });
                this.preview = res;
                this.previewTab = (res.summary?.commissions_count || 0) > 0 ? 'commissions' : 'deposits';
            } catch {
                this.preview = null;
            } finally {
                this.previewing = false;
            }
        },

        readyDepositsCount() {
            if (!this.preview?.deposits) return 0;
            return this.preview.deposits.filter(d => d.is_mapped && !d.is_duplicate).length;
        },

        async importDeposits() {
            if (!this.selectedFile || this.importing) return;
            const fd = new FormData();
            fd.append('file', this.selectedFile);

            this.importing = true;
            try {
                const res = await this.api('/tools/transaction-import', { method: 'POST', body: fd });
                this.lastReport = res;
                if (Array.isArray(res.transactions) && res.transactions.length > 0) {
                    this.transactions = [...res.transactions, ...this.transactions];
                }
                const dupNote = (res.duplicate_count || 0) > 0 ? ` (${res.duplicate_count} duplicate skipped)` : '';
                this.notify(`تم حفظ ${res.imported_count} حركة إيداع بنجاح${dupNote}.`);

                if (!this.isLegacyCsv) {
                    await this.runPreview();
                } else {
                    this.clearFile();
                }
            } finally {
                this.importing = false;
            }
        },

        async downloadOnyxCommissions() {
            if (!this.selectedFile || this.exporting) return;
            const fd = new FormData();
            fd.append('file', this.selectedFile);

            this.exporting = true;
            try {
                const res = await fetch('/tools/transaction-import/export-commissions', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'X-CSRF-TOKEN': this.csrfToken(),
                        Accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/json',
                    },
                    body: fd,
                });

                if (!res.ok) {
                    const errPayload = await res.json().catch(() => ({}));
                    this.notify(errPayload.message || 'تعذر تصدير شيت العمولات.', 'error');
                    return;
                }

                const blob = await res.blob();
                const disposition = res.headers.get('content-disposition') || '';
                const match = disposition.match(/filename[^;=\n]*=((['\x22]).*?\2|[^;\n]*)/);
                const filename = match ? match[1].replace(/['\x22]/g, '') : `onyx-alrajhi-commissions-${new Date().toISOString().slice(0, 10)}.xlsx`;

                const url = window.URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.download = filename;
                document.body.appendChild(link);
                link.click();
                link.remove();
                window.URL.revokeObjectURL(url);

                this.notify('تم تحميل شيت عمولات بنك الراجحي بصيغة Onyx ERP.');
            } finally {
                this.exporting = false;
            }
        },

        openMapDeviceModal(item) {
            const selectedBranchId = item.branch_id ? String(item.branch_id) : (this.branches[0]?.id ? String(this.branches[0].id) : '');
            const branchObj = this.branches.find(b => String(b.id) === selectedBranchId);
            this.mapForm = {
                device_number: item.device_number,
                branch_id: selectedBranchId,
                cost_center: branchObj?.cost_center || '',
                reason: item.reason || 'unregistered',
            };
            this.mapModalOpen = true;
        },

        onMapBranchChange() {
            const branchObj = this.branches.find(b => String(b.id) === String(this.mapForm.branch_id));
            this.mapForm.cost_center = branchObj?.cost_center || '';
        },

        async saveDeviceMapping() {
            if (!this.mapForm.device_number || !this.mapForm.branch_id || this.mappingDevice) return;
            this.mappingDevice = true;
            try {
                const res = await this.api('/tools/transaction-import/map-device', {
                    method: 'POST',
                    body: JSON.stringify({
                        device_number: this.mapForm.device_number,
                        branch_id: Number(this.mapForm.branch_id),
                        cost_center: this.mapForm.cost_center || null,
                    }),
                });
                if (Array.isArray(res.branches)) this.branches = res.branches;
                if (typeof res.devices_count === 'number') this.devicesCount = res.devices_count;
                this.mapModalOpen = false;
                this.notify(`تم ربط الجهاز ${this.mapForm.device_number} بمركز التكلفة ${res.device?.branch?.cost_center || ''}.`);

                if (this.selectedFile && !this.isLegacyCsv) {
                    await this.runPreview();
                }
            } finally {
                this.mappingDevice = false;
            }
        },

        async deleteTx(id) {
            await this.api(`/tools/transaction-import/${id}`, { method: 'DELETE' });
            this.transactions = this.transactions.filter(t => t.id !== id);
            this.notify('Transaction removed.');
        }
    }"
    @keydown.window.escape="mapModalOpen = false"
    class="space-y-6"
>
    {{-- Page Header --}}
    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-semibold tracking-tight text-slate-900">
                Al Rajhi Bank Statement Import · استيراد كشف مصرف الراجحي
            </h1>
            <p class="text-13 text-slate-500 mt-1">
                ارفع ملف كشف حساب مصرف الراجحي الخام (<code class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700">.xls</code> / <code class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700">.xlsx</code>) مباشرة لاستخراج إيداعات نقاط البيع (أول 8 أرقام من رقم الجهاز) وتوليد شيت عمولات أونكس المتوازن.
            </p>
        </div>

        <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg bg-white border border-[#E2E8F0] text-xs text-slate-600 shadow-card shrink-0">
            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
            <span>الأجهزة المسجلة: <strong class="text-slate-900 tabular-nums" x-text="devicesCount"></strong></span>
        </div>
    </div>

    {{-- Drag-and-Drop Raw Bank Statement Upload Zone --}}
    <div
        data-alrajhi-dropzone
        @dragover.prevent="isDragging = true"
        @dragleave.prevent="isDragging = false"
        @drop.prevent="handleDrop($event)"
        :class="isDragging ? 'border-[#4F46E5] bg-indigo-50/50 ring-2 ring-[#4F46E5]/20' : 'border-[#E2E8F0] bg-white'"
        class="border-2 border-dashed rounded-2xl p-6 sm:p-8 shadow-card transition"
    >
        <input
            x-ref="bankFileInput"
            type="file"
            accept=".xlsx,.xls,.csv"
            @change="handleFileChange($event)"
            class="hidden"
        >

        <div class="flex flex-col items-center text-center space-y-3">
            <div class="w-12 h-12 rounded-2xl bg-indigo-50 border border-indigo-100 text-[#4F46E5] flex items-center justify-center">
                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5" />
                </svg>
            </div>

            <div x-show="!selectedFile" class="space-y-1">
                <p class="text-sm font-semibold text-slate-900">اسحب وأفلت كشف حساب بنك الراجحي هنا (.xls / .xlsx)</p>
                <p class="text-xs text-slate-500">سيتم التعرف تلقائياً على صف الترويسة (<span class="font-medium text-slate-700">ملاحظات / التفاصيل</span>) وتصنيف الإيداعات والعمولات قبل الحفظ</p>
            </div>

            <div x-show="selectedFile" x-cloak class="space-y-1.5">
                <div class="inline-flex flex-wrap items-center justify-center gap-2 px-3 py-1 rounded-full bg-indigo-50 border border-indigo-200 text-xs font-semibold text-[#4F46E5]">
                    <span x-text="selectedFileName"></span>
                    <span class="text-indigo-400">·</span>
                    <span class="tabular-nums" x-text="selectedFileSize"></span>
                </div>
                <div x-show="preview?.summary?.header_row_number" class="flex flex-wrap items-center justify-center gap-2 text-[11.5px] text-slate-500">
                    <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 font-semibold" x-text="preview?.summary?.statement_format_label"></span>
                    <span x-show="preview?.summary?.date_from" class="px-2 py-0.5 rounded-md bg-indigo-50 text-[#4F46E5] font-medium tabular-nums" dir="ltr"
                        x-text="preview?.summary?.date_from === preview?.summary?.date_to ? preview?.summary?.date_from : `${preview?.summary?.date_from} → ${preview?.summary?.date_to}`"></span>
                    <span>
                        الصف <strong class="text-slate-700" x-text="preview?.summary?.header_row_number"></strong>
                        · تجاهل <strong class="text-slate-700" x-text="preview?.summary?.ignored_rows_count ?? 0"></strong> صف
                    </span>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-center gap-2 pt-1">
                <button
                    type="button"
                    @click="$refs.bankFileInput.click()"
                    class="px-4 py-2 rounded-lg bg-[#4F46E5] hover:bg-indigo-700 text-white text-xs font-semibold shadow-sm transition"
                    x-text="selectedFile ? 'اختيار ملف آخر' : 'استعراض واختيار ملف الكشف'"
                ></button>

                <button
                    type="button"
                    x-show="selectedFile && isLegacyCsv"
                    x-cloak
                    @click="importDeposits()"
                    :disabled="importing"
                    class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold shadow-sm disabled:opacity-50 transition"
                    x-text="importing ? 'جاري الاستيراد…' : 'استيراد ملف CSV'"
                ></button>

                <button
                    type="button"
                    x-show="selectedFile"
                    x-cloak
                    @click="clearFile()"
                    class="px-3.5 py-2 rounded-lg border border-[#E2E8F0] bg-white hover:bg-slate-50 text-xs font-medium text-slate-600 transition"
                >
                    مسح الملف
                </button>
            </div>

            <div x-show="previewing" x-cloak class="text-xs font-medium text-[#4F46E5] animate-pulse pt-1">
                جاري تحليل كشف حساب مصرف الراجحي ومطابقة الأجهزة ومراكز التكلفة…
            </div>
        </div>
    </div>

    {{-- Interactive Preview & Reconciliation Summary --}}
    <div x-show="preview" x-cloak class="space-y-5">
        {{-- KPI Cards --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4" dir="rtl">
            {{-- 1. Total POS Deposits --}}
            <div class="bg-white border border-[#E2E8F0] rounded-xl p-4 shadow-card space-y-1.5">
                <div class="flex items-center justify-between text-xs text-slate-500">
                    <span class="font-medium">إجمالي إيداعات نقاط البيع</span>
                    <span class="px-2 py-0.5 rounded-full bg-indigo-50 text-[#4F46E5] font-semibold tabular-nums"
                        x-text="`${preview?.summary?.deposits_count ?? 0} حركة`"></span>
                </div>
                <div class="text-xl font-bold text-slate-900 tabular-nums">
                    <span x-text="formatMoney(preview?.summary?.deposits_total)"></span>
                    <span class="text-xs font-medium text-slate-400">SAR</span>
                </div>
                <div class="text-[11px] text-slate-500 flex items-center justify-between pt-1 border-t border-slate-100">
                    <span>جاهز للحفظ: <strong class="text-emerald-700" x-text="readyDepositsCount()"></strong></span>
                    <span x-show="(preview?.summary?.duplicate_deposits_count ?? 0) > 0" class="text-amber-700">
                        مكرر: <strong x-text="preview?.summary?.duplicate_deposits_count"></strong>
                    </span>
                </div>
            </div>

            {{-- 2. Deposits Breakdown (3 exact POS deposit types) --}}
            <div class="bg-white border border-[#E2E8F0] rounded-xl p-4 shadow-card space-y-2">
                <div class="text-xs font-medium text-slate-500">تصنيف إيداعات نقاط البيع</div>
                <div class="space-y-1.5 text-xs">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-600 truncate">نقاط بيع - دائنة التاجر (<strong x-text="preview?.summary?.pos_credit_count ?? 0"></strong>)</span>
                        <span class="font-semibold text-slate-900 tabular-nums" x-text="formatMoney(preview?.summary?.pos_credit_total)"></span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-600 truncate">عمليات التجار (<strong x-text="preview?.summary?.merchant_ops_count ?? 0"></strong>)</span>
                        <span class="font-semibold text-slate-900 tabular-nums" x-text="formatMoney(preview?.summary?.merchant_ops_total)"></span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-600 truncate">Merchant Payment MasterCard (<strong x-text="preview?.summary?.mastercard_payment_count ?? 0"></strong>)</span>
                        <span class="font-semibold text-slate-900 tabular-nums" x-text="formatMoney(preview?.summary?.mastercard_payment_total)"></span>
                    </div>
                </div>
            </div>

            {{-- 3. Bank Commissions & Fees (POS Commissions + 4 Bank Fee Types) --}}
            <div class="bg-white border border-[#E2E8F0] rounded-xl p-4 shadow-card space-y-1.5">
                <div class="flex items-center justify-between text-xs text-slate-500">
                    <span class="font-medium">عمولات ورسوم بنك الراجحي</span>
                    <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 font-semibold tabular-nums"
                        x-text="`${preview?.summary?.commissions_count ?? 0} حركة`"></span>
                </div>
                <div class="text-xl font-bold text-slate-900 tabular-nums">
                    <span x-text="formatMoney(preview?.summary?.commissions_total)"></span>
                    <span class="text-xs font-medium text-slate-400">SAR</span>
                </div>
                <div class="text-[11px] text-slate-500 pt-1 border-t border-slate-100 space-y-1">
                    <div class="flex items-center justify-between gap-2">
                        <span>عمولات POS (<strong class="text-slate-700" x-text="preview?.summary?.pos_commissions_count ?? 0"></strong>)</span>
                        <span class="font-semibold text-slate-700 tabular-nums" x-text="formatMoney(preview?.summary?.pos_commissions_total)"></span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span>رسوم بنكية (<strong class="text-purple-700" x-text="preview?.summary?.bank_fees_count ?? 0"></strong>)</span>
                        <span class="font-semibold text-purple-700 tabular-nums" x-text="formatMoney(preview?.summary?.bank_fees_total)"></span>
                    </div>
                </div>
            </div>

            {{-- 4. Device / Cost Center Mapping Health --}}
            <div class="bg-white border rounded-xl p-4 shadow-card space-y-1.5"
                :class="(preview?.unmapped_devices || []).length > 0 ? 'border-amber-300 bg-amber-50/40' : 'border-emerald-200 bg-emerald-50/30'">
                <div class="text-xs font-medium"
                    :class="(preview?.unmapped_devices || []).length > 0 ? 'text-amber-800' : 'text-emerald-800'">
                    حالة ربط الأجهزة ومراكز التكلفة
                </div>
                <div class="text-xl font-bold tabular-nums"
                    :class="(preview?.unmapped_devices || []).length > 0 ? 'text-amber-900' : 'text-emerald-900'"
                    x-text="(preview?.unmapped_devices || []).length > 0 ? `${preview.unmapped_devices.length} جهاز يحتاج ربط` : 'مكتمل 100%'"></div>
                <div class="text-[11px]"
                    :class="(preview?.unmapped_devices || []).length > 0 ? 'text-amber-700' : 'text-emerald-700'"
                    x-text="(preview?.unmapped_devices || []).length > 0 ? 'يمكنك تعيين مركز التكلفة بالأسفل قبل التصدير' : 'جميع الأجهزة مربوطة بفروع ومراكز تكلفة'"></div>
            </div>
        </div>

        {{-- Unmapped Devices / Missing Cost Center Warning Banner --}}
        <div
            x-show="(preview?.unmapped_devices || []).length > 0"
            x-cloak
            dir="rtl"
            class="bg-amber-50 border border-amber-200 rounded-xl p-4 space-y-3"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2 text-xs font-bold text-amber-900">
                    <span class="w-5 h-5 rounded-full bg-amber-200 text-amber-900 inline-flex items-center justify-center text-[11px]">!</span>
                    <span>أجهزة نقاط بيع (8 أرقام) غير مسجلة أو بدون مركز تكلفة (<span x-text="preview?.unmapped_devices?.length"></span>)</span>
                </div>
                <span class="text-[11px] text-amber-800">اربط الجهاز بفرع ليظهر مركز التكلفة تلقائياً في شيت أونكس وتُحفظ إيداعاته</span>
            </div>

            <div class="flex flex-wrap gap-2">
                <template x-for="item in (preview?.unmapped_devices || [])" :key="item.device_number">
                    <div class="inline-flex flex-wrap items-center gap-2 px-3 py-1.5 rounded-lg bg-white border border-amber-200 text-xs shadow-sm">
                        <span class="font-mono font-bold text-slate-900" dir="ltr" x-text="item.device_number"></span>
                        <span class="px-1.5 py-0.5 rounded text-[10px] font-medium"
                            :class="item.reason === 'missing_cost_center' ? 'bg-orange-100 text-orange-800' : 'bg-rose-100 text-rose-800'"
                            x-text="item.reason === 'missing_cost_center' ? 'بدون مركز تكلفة' : 'غير مسجل'"></span>
                        <span class="text-[11px] text-slate-500"
                            x-text="`إيداعات: ${item.deposits_count} · عمولات: ${item.commissions_count}`"></span>
                        <button
                            type="button"
                            @click="openMapDeviceModal(item)"
                            class="px-2 py-0.5 rounded-md bg-[#4F46E5] hover:bg-indigo-700 text-white text-[11px] font-semibold transition"
                        >
                            تعيين مركز التكلفة
                        </button>
                        <button
                            type="button"
                            @click="openConvertToTask({ title: `تعريف جهاز شبكة غير مسجل: ${item.device_number}`, description: `ظهر رقم الجهاز ${item.device_number} في كشف حساب مصرف الراجحي (${item.deposits_count} إيداع، ${item.commissions_count} عمولة) دون ربط بفرع أو مركز تكلفة.`, priority: 'high' })"
                            class="text-[#4F46E5] hover:underline font-medium text-[11px]"
                        >
                            + Task
                        </button>
                    </div>
                </template>
            </div>
        </div>

        {{-- Bank Fees Breakdown Strip (Grouped by Fee Type) --}}
        <div
            x-show="(preview?.summary?.bank_fees_by_type || []).length > 0"
            x-cloak
            dir="rtl"
            class="bg-white border border-purple-200/80 rounded-xl px-4 py-3 shadow-card flex flex-wrap items-center gap-2"
        >
            <span class="text-xs font-semibold text-purple-900 ml-1">تفصيل الرسوم البنكية (مركز التكلفة 106):</span>
            <template x-for="feeGrp in (preview?.summary?.bank_fees_by_type || [])" :key="feeGrp.type">
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-purple-50 border border-purple-200/70 text-[11px] text-purple-900 tabular-nums">
                    <span class="font-medium" x-text="feeGrp.type"></span>
                    <span class="text-purple-400">·</span>
                    <span class="font-bold" x-text="`${formatMoney(feeGrp.total)} SAR`"></span>
                    <span class="text-purple-600" x-text="`(${feeGrp.count})`"></span>
                </span>
            </template>
        </div>

        {{-- Primary Action Buttons Bar --}}
        <div class="bg-white border border-[#E2E8F0] rounded-xl p-4 shadow-card flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3" dir="rtl">
            <div class="text-xs text-slate-600">
                اختر الإجراء المطلوب بعد مراجعة الملخص:
            </div>
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5">
                <button
                    type="button"
                    @click="importDeposits()"
                    :disabled="importing || readyDepositsCount() === 0"
                    class="min-h-[42px] sm:min-h-0 px-4 py-2.5 rounded-lg bg-[#4F46E5] hover:bg-indigo-700 text-white text-xs font-semibold shadow-sm disabled:opacity-50 transition inline-flex items-center justify-center gap-2"
                >
                    <span x-text="importing ? 'جاري حفظ الإيداعات…' : `حفظ الإيداعات في النظام (${readyDepositsCount()})`"></span>
                </button>

                <button
                    type="button"
                    @click="downloadOnyxCommissions()"
                    :disabled="exporting || (preview?.summary?.commissions_count ?? 0) === 0"
                    class="min-h-[42px] sm:min-h-0 px-4 py-2.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold shadow-sm disabled:opacity-50 transition inline-flex items-center justify-center gap-2"
                >
                    <span x-text="exporting ? 'جاري تجهيز ملف أونكس…' : 'تحميل شيت العمولات والرسوم لأونكس (.xlsx)'"></span>
                </button>
            </div>
        </div>

        {{-- Tabbed Reconciliation Preview Tables --}}
        <div class="bg-white border border-[#E2E8F0] rounded-xl shadow-card overflow-hidden" dir="rtl">
            <div class="px-4 py-3 bg-[#F8FAFC] border-b border-[#E2E8F0] flex flex-wrap items-center justify-between gap-2">
                <div class="inline-flex items-center gap-1 bg-slate-200/70 p-0.5 rounded-lg text-xs font-medium">
                    <button
                        type="button"
                        @click="previewTab = 'commissions'"
                        class="px-3 py-1.5 rounded-md transition"
                        :class="previewTab === 'commissions' ? 'bg-white text-slate-900 shadow-sm font-semibold' : 'text-slate-600 hover:text-slate-900'"
                    >
                        العمولات والرسوم (<span x-text="preview?.summary?.commissions_count ?? 0"></span>)
                    </button>
                    <button
                        type="button"
                        @click="previewTab = 'deposits'"
                        class="px-3 py-1.5 rounded-md transition"
                        :class="previewTab === 'deposits' ? 'bg-white text-slate-900 shadow-sm font-semibold' : 'text-slate-600 hover:text-slate-900'"
                    >
                        إيداعات نقاط البيع (<span x-text="preview?.summary?.deposits_count ?? 0"></span>)
                    </button>
                </div>

                {{-- Grouped Commissions by Date Pills --}}
                <div x-show="previewTab === 'commissions' && (preview?.summary?.commissions_by_date || []).length > 0" class="flex flex-wrap items-center gap-1.5">
                    <template x-for="grp in (preview?.summary?.commissions_by_date || [])" :key="grp.date">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-white border border-[#E2E8F0] text-[11px] text-slate-700 tabular-nums">
                            <span class="font-semibold" dir="ltr" x-text="grp.date"></span>
                            <span class="text-slate-400">·</span>
                            <span class="text-emerald-700 font-semibold" x-text="`${formatMoney(grp.total)} SAR`"></span>
                            <span class="text-slate-400" x-text="`(${grp.count})`"></span>
                        </span>
                    </template>
                </div>
            </div>

            {{-- Commissions Table --}}
            <div x-show="previewTab === 'commissions'" class="overflow-x-auto">
                <table class="w-full text-xs text-right">
                    <thead class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-slate-500">
                        <tr>
                            <th class="px-4 py-2.5 font-semibold">التاريخ</th>
                            <th class="px-4 py-2.5 font-semibold">النوع / التفاصيل</th>
                            <th class="px-4 py-2.5 font-semibold">رقم الجهاز / الفرع</th>
                            <th class="px-4 py-2.5 font-semibold">مركز التكلفة</th>
                            <th class="px-4 py-2.5 font-semibold text-left">المبلغ (SAR)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E2E8F0]">
                        <template x-for="(comm, idx) in (preview?.commissions || [])" :key="'c-' + idx">
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-4 py-2.5 tabular-nums text-slate-600" dir="ltr" x-text="comm.date"></td>
                                <td class="px-4 py-2.5">
                                    <span class="px-2 py-0.5 rounded text-[11px] font-medium"
                                        :class="comm.category === 'bank_fee' ? 'bg-purple-50 text-purple-700' : 'bg-emerald-50 text-emerald-700'"
                                        x-text="comm.category === 'bank_fee' ? (comm.details || 'رسوم بنكية') : 'نقاط بيع - مدين التاجر'"></span>
                                </td>
                                <td class="px-4 py-2.5 text-slate-700">
                                    <template x-if="comm.device_number">
                                        <span>
                                            <span class="font-mono font-semibold text-slate-800" dir="ltr" x-text="comm.device_number"></span>
                                            <span class="text-slate-400 mx-1">·</span>
                                            <span x-text="comm.branch_name || 'غير مربوط'"></span>
                                        </span>
                                    </template>
                                    <template x-if="!comm.device_number">
                                        <span class="text-slate-400">رسوم بنكية عامة</span>
                                    </template>
                                </td>
                                <td class="px-4 py-2.5">
                                    <span x-show="comm.cost_center" class="px-2 py-0.5 rounded bg-indigo-50 text-[#4F46E5] font-semibold tabular-nums" x-text="comm.cost_center"></span>
                                    <button
                                        type="button"
                                        x-show="!comm.cost_center && comm.device_number"
                                        @click="openMapDeviceModal({ device_number: comm.device_number, branch_id: comm.branch_id, reason: comm.is_mapped ? 'missing_cost_center' : 'unregistered' })"
                                        class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 hover:bg-amber-200 font-semibold transition"
                                    >
                                        تعيين الآن
                                    </button>
                                </td>
                                <td class="px-4 py-2.5 text-left font-semibold tabular-nums text-slate-900" x-text="formatMoney(comm.amount)"></td>
                            </tr>
                        </template>
                        <tr x-show="(preview?.commissions || []).length === 0">
                            <td colspan="5" class="px-4 py-8 text-center text-slate-400">لا توجد حركات عمولات أو رسوم بنكية في هذا الملف.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            {{-- Deposits Table --}}
            <div x-show="previewTab === 'deposits'" x-cloak class="overflow-x-auto">
                <table class="w-full text-xs text-right">
                    <thead class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-slate-500">
                        <tr>
                            <th class="px-4 py-2.5 font-semibold">التاريخ</th>
                            <th class="px-4 py-2.5 font-semibold">التصنيف</th>
                            <th class="px-4 py-2.5 font-semibold">رقم الجهاز (8 أرقام)</th>
                            <th class="px-4 py-2.5 font-semibold">الفرع</th>
                            <th class="px-4 py-2.5 font-semibold">الحالة</th>
                            <th class="px-4 py-2.5 font-semibold text-left">المبلغ (SAR)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E2E8F0]">
                        <template x-for="(dep, idx) in (preview?.deposits || [])" :key="'d-' + idx">
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-4 py-2.5 tabular-nums text-slate-600" dir="ltr" x-text="dep.date"></td>
                                <td class="px-4 py-2.5">
                                    <span class="px-2 py-0.5 rounded text-[11px] font-medium"
                                        :class="dep.category === 'pos_credit' ? 'bg-indigo-50 text-[#4F46E5]' : (dep.category === 'mastercard_payment' ? 'bg-amber-50 text-amber-800' : 'bg-sky-50 text-sky-700')"
                                        x-text="dep.category === 'pos_credit' ? 'نقاط بيع - دائنة التاجر' : (dep.category === 'mastercard_payment' ? 'Merchant Payment MasterCard' : 'عمليات التجار')"></span>
                                </td>
                                <td class="px-4 py-2.5 font-mono font-semibold text-slate-800" dir="ltr" x-text="dep.device_number"></td>
                                <td class="px-4 py-2.5 text-slate-700" x-text="dep.branch_name || '— غير مسجل'"></td>
                                <td class="px-4 py-2.5">
                                    <span x-show="!dep.is_mapped" class="px-2 py-0.5 rounded bg-rose-50 text-rose-700 font-medium">غير مسجل</span>
                                    <span x-show="dep.is_mapped && dep.is_duplicate" class="px-2 py-0.5 rounded bg-amber-50 text-amber-700 font-medium">موجود مسبقاً</span>
                                    <span x-show="dep.is_mapped && !dep.is_duplicate" class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 font-medium">جاهز للحفظ</span>
                                </td>
                                <td class="px-4 py-2.5 text-left font-semibold tabular-nums text-slate-900" x-text="formatMoney(dep.amount)"></td>
                            </tr>
                        </template>
                        <tr x-show="(preview?.deposits || []).length === 0">
                            <td colspan="6" class="px-4 py-8 text-center text-slate-400">لا توجد إيداعات نقاط بيع مستخرجة من هذا الملف.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Legacy Unmatched Report Fallback (when uploading flat CSV) --}}
    <div x-show="!preview && lastReport && (lastReport.unmatched_devices || []).length > 0" x-cloak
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

    {{-- Recent Imported Transactions (Global Shared History) --}}
    <div class="bg-white border border-[#E2E8F0] rounded-xl shadow-card overflow-hidden">
        <div class="px-4 py-3 bg-[#F8FAFC] border-b border-[#E2E8F0] flex items-center justify-between">
            <h2 class="text-xs font-semibold uppercase tracking-wider text-slate-600">Recent Imported POS Deposits · سجل الإيداعات المحفوظة</h2>
            <span class="text-xs text-slate-500 tabular-nums" x-text="`${transactions.length} records`"></span>
        </div>
        <div class="hidden md:grid grid-cols-12 gap-3 px-4 py-2.5 bg-white border-b border-[#E2E8F0] text-2xs font-semibold uppercase text-slate-500">
            <div class="col-span-3">Date &amp; Author</div>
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
                    <div class="md:col-span-3 font-semibold text-slate-900">
                        <span x-text="tx.branch?.name || ('#' + tx.branch_id)"></span>
                        <span x-show="tx.branch?.cost_center" class="ml-1.5 text-[10px] px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-medium tabular-nums"
                            x-text="`CC ${tx.branch?.cost_center}`"></span>
                    </div>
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

    {{-- Quick Inline Modal: Assign Branch & Cost Center for Unmapped 8-Digit Device --}}
    <div
        data-map-device-modal
        x-show="mapModalOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/45 backdrop-blur-sm p-4"
    >
        <form
            @submit.prevent="saveDeviceMapping()"
            @click.outside="if (!mappingDevice) mapModalOpen = false"
            dir="rtl"
            class="bg-white border border-[#E2E8F0] rounded-2xl shadow-modal w-[95vw] sm:w-full max-w-md p-5 sm:p-6 space-y-4"
        >
            <div class="flex items-center justify-between border-b border-[#E2E8F0] pb-3">
                <div>
                    <h3 class="text-base font-semibold text-slate-900">ربط جهاز نقطة البيع بمركز التكلفة</h3>
                    <p class="text-xs text-slate-500 mt-0.5">رقم الجهاز (أول 8 أرقام): <span class="font-mono font-bold text-[#4F46E5]" dir="ltr" x-text="mapForm.device_number"></span></p>
                </div>
                <button type="button" @click="mapModalOpen = false" class="text-slate-400 hover:text-slate-700">✕</button>
            </div>

            <div class="space-y-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">الفرع المرتبط بالجهاز</label>
                    <select
                        x-model="mapForm.branch_id"
                        @change="onMapBranchChange()"
                        required
                        class="w-full text-base sm:text-xs rounded-lg border border-slate-300 px-3 py-2 bg-white outline-none focus:border-[#4F46E5]"
                    >
                        <option value="">اختر الفرع…</option>
                        <template x-for="br in branches" :key="br.id">
                            <option :value="String(br.id)" x-text="`${br.name} (مركز تكلفة: ${br.cost_center || 'غير محدد'})`"></option>
                        </template>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">مركز التكلفة (Cost Center)</label>
                    <input
                        type="text"
                        x-model="mapForm.cost_center"
                        required
                        placeholder="مثال: 107"
                        class="w-full text-base sm:text-xs rounded-lg border border-slate-300 px-3 py-2 tabular-nums outline-none focus:border-[#4F46E5]"
                    >
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 pt-2 border-t border-[#E2E8F0]">
                <button type="button" @click="mapModalOpen = false" :disabled="mappingDevice"
                    class="px-3.5 py-2 rounded-lg border border-[#E2E8F0] text-xs font-medium text-slate-600 hover:bg-slate-50">
                    إلغاء
                </button>
                <button type="submit" :disabled="mappingDevice || !mapForm.branch_id"
                    class="px-4 py-2 rounded-lg bg-[#4F46E5] hover:bg-indigo-700 text-white text-xs font-semibold shadow-sm disabled:opacity-50 transition"
                    x-text="mappingDevice ? 'جاري الحفظ…' : 'حفظ الربط وتحديث المعاينة'">
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
