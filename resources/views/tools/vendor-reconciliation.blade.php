@extends('tools.layout')

@section('title', 'Vendor Reconciliation · مطابقة كشوف الموردين — Tools')
@section('tool_crumb', 'Vendor Reconciliation')

@section('tool_content')
<div dir="rtl" x-data="reconciliationWorkspace({ mode: 'vendor', defaultOnyxConfig: @js($defaultOnyxConfig) })" class="space-y-6">
    {{-- Page Header & One-Click Exports --}}
    <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-xl sm:text-2xl font-semibold tracking-tight text-slate-900">مطابقة كشوف الموردين · Vendor Reconciliation</h1>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-indigo-50 text-[#4F46E5] border border-indigo-200">
                    Adaptive 4-Pass CPA Engine
                </span>
            </div>
            <p class="text-13 text-slate-500 mt-1">
                مطابقة ذكية بين كشف حساب المورد في أونكس (Onyx ERP) وأي كشف حساب خارجي مرسل من المورد (<span class="font-mono">.xlsx / .xls / .csv</span>) مع اقتراح التركيبات الذكي، الفلاتر السريعة، وتوثيق الربط اليدوي.
            </p>
        </div>

        <div x-show="report" x-cloak class="flex flex-wrap items-center gap-2 shrink-0">
            <button
                type="button"
                @click="exportStatement()"
                :disabled="exportingStatement"
                class="w-full sm:w-auto min-h-[40px] sm:min-h-0 px-3.5 py-2 rounded-lg bg-[#4F46E5] hover:bg-indigo-700 text-white text-xs font-semibold shadow-sm disabled:opacity-50 transition inline-flex items-center justify-center gap-1.5"
            >
                <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                </svg>
                <span x-text="exportingStatement ? 'جارٍ التصدير…' : 'تصدير مذكرة مطابقة المورد (.xlsx)'"></span>
            </button>

            <button
                type="button"
                @click="exportOnyxAdjustments()"
                :disabled="exportingOnyx || onyxAdjustmentsCount() === 0"
                class="w-full sm:w-auto min-h-[40px] sm:min-h-0 px-3.5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold shadow-sm disabled:opacity-50 transition inline-flex items-center justify-center gap-1.5"
            >
                <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                </svg>
                <span x-text="exportingOnyx ? 'جارٍ التوليد…' : `تصدير قيود التسوية لأونكس (${onyxAdjustmentsCount()}) (.xlsx)`"></span>
            </button>

            <button
                type="button"
                @click="showOnyxSettings = !showOnyxSettings"
                class="w-full sm:w-auto min-h-[40px] sm:min-h-0 px-3 py-2 rounded-lg border border-[#E2E8F0] bg-white hover:bg-slate-50 text-slate-600 text-xs font-medium transition"
            >
                إعدادات قيد أونكس
            </button>

            <button
                type="button"
                @click="resetAll()"
                class="w-full sm:w-auto min-h-[40px] sm:min-h-0 px-3 py-2 rounded-lg border border-[#E2E8F0] bg-white hover:bg-slate-50 text-slate-600 text-xs font-medium transition"
            >
                ملفات جديدة
            </button>
        </div>
    </div>

    {{-- Optional Collapsible Onyx Adjustment Accounts Bar --}}
    <div x-show="report && showOnyxSettings" x-cloak x-transition class="bg-white border border-indigo-200 rounded-xl p-4 shadow-card">
        <div class="flex items-center justify-between mb-3">
            <h3 class="text-xs font-bold text-slate-800">حسابات قيد التسوية لأونكس (22 عموداً)</h3>
            <button type="button" @click="showOnyxSettings = false" class="text-xs text-slate-400 hover:text-slate-700">✕</button>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 text-xs">
            <div>
                <label class="block text-[11px] font-medium text-slate-500 mb-1">حساب المورد (دائن)</label>
                <input type="text" x-model="onyxConfig.vendor_account" class="w-full text-base sm:text-xs rounded-lg border border-[#E2E8F0] px-2.5 py-1.5 font-mono outline-none focus:border-[#4F46E5]">
            </div>
            <div>
                <label class="block text-[11px] font-medium text-slate-500 mb-1">الحساب التحليلي للمورد</label>
                <input type="text" x-model="onyxConfig.vendor_analytical" placeholder="اختياري" class="w-full text-base sm:text-xs rounded-lg border border-[#E2E8F0] px-2.5 py-1.5 font-mono outline-none focus:border-[#4F46E5]">
            </div>
            <div>
                <label class="block text-[11px] font-medium text-slate-500 mb-1">حساب المشتريات / الفروقات</label>
                <input type="text" x-model="onyxConfig.purchases_account" class="w-full text-base sm:text-xs rounded-lg border border-[#E2E8F0] px-2.5 py-1.5 font-mono outline-none focus:border-[#4F46E5]">
            </div>
            <div>
                <label class="block text-[11px] font-medium text-slate-500 mb-1">حساب المرتجعات / الخصومات</label>
                <input type="text" x-model="onyxConfig.returns_account" class="w-full text-base sm:text-xs rounded-lg border border-[#E2E8F0] px-2.5 py-1.5 font-mono outline-none focus:border-[#4F46E5]">
            </div>
            <div>
                <label class="block text-[11px] font-medium text-slate-500 mb-1">مركز التكلفة</label>
                <input type="text" x-model="onyxConfig.cost_center" class="w-full text-base sm:text-xs rounded-lg border border-[#E2E8F0] px-2.5 py-1.5 font-mono outline-none focus:border-[#4F46E5]">
            </div>
        </div>
    </div>

    {{-- Dual Dropzone Uploader + Adaptive 1-Row Column Mapper --}}
    <div class="bg-white border border-[#E2E8F0] rounded-2xl p-4 sm:p-6 shadow-card space-y-4">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3 items-end">
            <div class="md:col-span-2">
                <label class="block text-xs font-semibold text-slate-700 mb-1">اسم المورد (يظهر في عنوان المذكرة وقيود أونكس)</label>
                <input
                    type="text"
                    x-model="vendorName"
                    placeholder="مثال: شركة الصافي للأغذية / الجميح للتعبئة…"
                    class="w-full text-base sm:text-13 rounded-lg border border-[#E2E8F0] px-3 py-2 outline-none focus:border-[#4F46E5]"
                >
            </div>
            <div class="text-xs text-slate-500 bg-[#F8FAFC] border border-[#E2E8F0] rounded-lg px-3 py-2">
                <span class="font-semibold text-slate-700">قاعدة الانعكاس المحاسبي:</span>
                في دفاترنا المورد <span class="text-[#4F46E5] font-semibold">دائن</span> (فواتير دائن / سداد مدين) وبكشفه نحن <span class="text-teal-700 font-semibold">مدين</span>، مع كشف تلقائي للكشوف المعكوسة.
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            {{-- Uploader 1: Onyx ERP System Ledger --}}
            <div
                @dragover.prevent="systemDragging = true"
                @dragleave.prevent="systemDragging = false"
                @drop.prevent="systemDragging = false; handleFileSelect('system', $event.dataTransfer?.files?.[0])"
                :class="systemDragging ? 'border-[#4F46E5] bg-indigo-50/50' : (systemFile ? 'border-emerald-300 bg-emerald-50/20' : 'border-dashed border-slate-300 bg-[#F8FAFC] hover:border-indigo-300')"
                class="rounded-xl border-2 p-4 transition space-y-3"
            >
                <div class="flex items-start justify-between gap-2">
                    <div class="space-y-0.5">
                        <div class="flex items-center gap-2">
                            <span class="w-6 h-6 rounded-md bg-slate-900 text-white inline-flex items-center justify-center text-xs font-bold shrink-0">1</span>
                            <h2 class="text-sm font-semibold text-slate-900">كشف حساب المورد من السيستم (أونكس)</h2>
                        </div>
                        <p class="text-[11px] text-slate-500">تصدير كشف حساب المورد القياسي (<span class="font-mono">.xlsx / .xls / .csv</span>).</p>
                    </div>
                    <span x-show="inspectingSystem" x-cloak class="text-[11px] text-[#4F46E5] font-medium">جارٍ الفحص…</span>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2">
                    <input x-ref="systemInput" type="file" accept=".xlsx,.xls,.csv" class="hidden" @change="handleFileSelect('system', $event.target.files?.[0])">
                    <div class="min-w-0 flex-1">
                        <template x-if="systemFile">
                            <div class="flex items-center gap-1.5 text-xs text-emerald-700 font-medium">
                                <span class="truncate" x-text="systemFile.name"></span>
                                <span class="text-slate-400 shrink-0" x-text="`(${formatBytes(systemFile.size)})`"></span>
                            </div>
                        </template>
                        <template x-if="!systemFile">
                            <span class="text-xs text-slate-400">اسحب ملف أونكس هنا أو اضغط للاختيار</span>
                        </template>
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0">
                        <button type="button" @click="$refs.systemInput.click()"
                            class="px-3 py-1.5 rounded-lg border border-[#E2E8F0] bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition">
                            <span x-text="systemFile ? 'تغيير' : 'اختيار كشف أونكس'"></span>
                        </button>
                        <button x-show="systemFile" x-cloak type="button" @click="clearFile('system')"
                            class="px-2 py-1.5 rounded-lg text-xs text-slate-400 hover:text-rose-600">✕</button>
                    </div>
                </div>

                {{-- 1-Row Auto-Detected System Column Mapper --}}
                <template x-if="systemInspect">
                    <div class="pt-2.5 border-t border-slate-200/80 space-y-2">
                        <div class="flex items-center justify-between text-[11px]">
                            <span class="font-semibold text-slate-600" x-text="`تعيين الأعمدة التلقائي (صف العناوين #${Number(systemMapping.header_row_index) + 1})`"></span>
                            <span class="text-emerald-600 font-medium" x-show="systemInspect.is_detected">✓ تم الكشف</span>
                        </div>
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 text-[11px]">
                            <div>
                                <label class="block text-slate-400 mb-0.5">التاريخ</label>
                                <select x-model="systemMapping.date" class="w-full rounded-md border border-[#E2E8F0] bg-white px-2 py-1 text-[11px]">
                                    <option value="">—</option>
                                    <template x-for="col in systemInspect.columns" :key="col.index">
                                        <option :value="col.index" x-text="`${col.letter}: ${col.label}`"></option>
                                    </template>
                                </select>
                            </div>
                            <div>
                                <label class="block text-slate-400 mb-0.5">المرجع / الفاتورة</label>
                                <select x-model="systemMapping.reference" class="w-full rounded-md border border-[#E2E8F0] bg-white px-2 py-1 text-[11px]">
                                    <option value="">—</option>
                                    <template x-for="col in systemInspect.columns" :key="col.index">
                                        <option :value="col.index" x-text="`${col.letter}: ${col.label}`"></option>
                                    </template>
                                </select>
                            </div>
                            <div>
                                <label class="block text-slate-400 mb-0.5">البيان</label>
                                <select x-model="systemMapping.description" class="w-full rounded-md border border-[#E2E8F0] bg-white px-2 py-1 text-[11px]">
                                    <option value="">—</option>
                                    <template x-for="col in systemInspect.columns" :key="col.index">
                                        <option :value="col.index" x-text="`${col.letter}: ${col.label}`"></option>
                                    </template>
                                </select>
                            </div>
                            <div>
                                <label class="block text-slate-400 mb-0.5">مدين (سدادات -)</label>
                                <select x-model="systemMapping.debit" class="w-full rounded-md border border-[#E2E8F0] bg-white px-2 py-1 text-[11px]">
                                    <option value="">—</option>
                                    <template x-for="col in systemInspect.columns" :key="col.index">
                                        <option :value="col.index" x-text="`${col.letter}: ${col.label}`"></option>
                                    </template>
                                </select>
                            </div>
                            <div>
                                <label class="block text-slate-400 mb-0.5">دائن (فواتير +)</label>
                                <select x-model="systemMapping.credit" class="w-full rounded-md border border-[#E2E8F0] bg-white px-2 py-1 text-[11px]">
                                    <option value="">—</option>
                                    <template x-for="col in systemInspect.columns" :key="col.index">
                                        <option :value="col.index" x-text="`${col.letter}: ${col.label}`"></option>
                                    </template>
                                </select>
                            </div>
                            <div>
                                <label class="block text-slate-400 mb-0.5">الرصيد</label>
                                <select x-model="systemMapping.balance" class="w-full rounded-md border border-[#E2E8F0] bg-white px-2 py-1 text-[11px]">
                                    <option value="">—</option>
                                    <template x-for="col in systemInspect.columns" :key="col.index">
                                        <option :value="col.index" x-text="`${col.letter}: ${col.label}`"></option>
                                    </template>
                                </select>
                            </div>
                        </div>
                    </div>
                </template>
            </div>

            {{-- Uploader 2: External Vendor Statement --}}
            <div
                @dragover.prevent="vendorDragging = true"
                @dragleave.prevent="vendorDragging = false"
                @drop.prevent="vendorDragging = false; handleFileSelect('vendor', $event.dataTransfer?.files?.[0])"
                :class="vendorDragging ? 'border-[#4F46E5] bg-indigo-50/50' : (vendorFile ? 'border-emerald-300 bg-emerald-50/20' : 'border-dashed border-slate-300 bg-[#F8FAFC] hover:border-indigo-300')"
                class="rounded-xl border-2 p-4 transition space-y-3"
            >
                <div class="flex items-start justify-between gap-2">
                    <div class="space-y-0.5">
                        <div class="flex items-center gap-2">
                            <span class="w-6 h-6 rounded-md bg-[#4F46E5] text-white inline-flex items-center justify-center text-xs font-bold shrink-0">2</span>
                            <h2 class="text-sm font-semibold text-slate-900">كشف حساب المورد الخارجي (أي تنسيق)</h2>
                        </div>
                        <p class="text-[11px] text-slate-500">يدعم العربي والإنجليزي، عمودين (مدين/دائن) أو عمود مبلغ واحد بإشارة.</p>
                    </div>
                    <span x-show="inspectingVendor" x-cloak class="text-[11px] text-[#4F46E5] font-medium">جارٍ الفحص…</span>
                    <span x-show="vendorInspect?.polarity_auto_inverted" x-cloak
                        class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-bold shrink-0">
                        ⚡ كشف معكوس تلقائياً
                    </span>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2">
                    <input x-ref="vendorInput" type="file" accept=".xlsx,.xls,.csv" class="hidden" @change="handleFileSelect('vendor', $event.target.files?.[0])">
                    <div class="min-w-0 flex-1">
                        <template x-if="vendorFile">
                            <div class="flex items-center gap-1.5 text-xs text-emerald-700 font-medium">
                                <span class="truncate" x-text="vendorFile.name"></span>
                                <span class="text-slate-400 shrink-0" x-text="`(${formatBytes(vendorFile.size)})`"></span>
                            </div>
                        </template>
                        <template x-if="!vendorFile">
                            <span class="text-xs text-slate-400">اسحب كشف المورد هنا أو اضغط للاختيار</span>
                        </template>
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0">
                        <button type="button" @click="$refs.vendorInput.click()"
                            class="px-3 py-1.5 rounded-lg border border-[#E2E8F0] bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition">
                            <span x-text="vendorFile ? 'تغيير' : 'اختيار كشف المورد'"></span>
                        </button>
                        <button x-show="vendorFile" x-cloak type="button" @click="clearFile('vendor')"
                            class="px-2 py-1.5 rounded-lg text-xs text-slate-400 hover:text-rose-600">✕</button>
                    </div>
                </div>

                {{-- 1-Row Adaptive External Vendor Column Mapper + Polarity Switch --}}
                <template x-if="vendorInspect">
                    <div class="pt-2.5 border-t border-slate-200/80 space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2 text-[11px]">
                            <span class="font-semibold text-slate-600" x-text="`تعيين الأعمدة التلقائي (صف العناوين #${Number(vendorMapping.header_row_index) + 1})`"></span>
                            <div class="flex items-center gap-1.5">
                                <select x-model="vendorMapping.amount_mode" class="rounded-md border border-[#E2E8F0] bg-white px-2 py-0.5 text-[11px]">
                                    <option value="split">عمودان (مدين / دائن)</option>
                                    <option value="single">عمود مبلغ واحد (+/-)</option>
                                </select>
                                <select x-model="vendorPolarity" class="rounded-md border border-[#E2E8F0] bg-white px-2 py-0.5 text-[11px]">
                                    <option value="auto">القطبية: تلقائي</option>
                                    <option value="standard_asset">قياسي (مدين=فاتورة)</option>
                                    <option value="inverted_liability">معكوس (دائن=فاتورة)</option>
                                </select>
                            </div>
                        </div>
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 text-[11px]">
                            <div>
                                <label class="block text-slate-400 mb-0.5">التاريخ (Date)</label>
                                <select x-model="vendorMapping.date" class="w-full rounded-md border border-[#E2E8F0] bg-white px-2 py-1 text-[11px]">
                                    <option value="">—</option>
                                    <template x-for="col in vendorInspect.columns" :key="col.index">
                                        <option :value="col.index" x-text="`${col.letter}: ${col.label}`"></option>
                                    </template>
                                </select>
                            </div>
                            <div>
                                <label class="block text-slate-400 mb-0.5">الفاتورة / المرجع (Ref)</label>
                                <select x-model="vendorMapping.reference" class="w-full rounded-md border border-[#E2E8F0] bg-white px-2 py-1 text-[11px]">
                                    <option value="">—</option>
                                    <template x-for="col in vendorInspect.columns" :key="col.index">
                                        <option :value="col.index" x-text="`${col.letter}: ${col.label}`"></option>
                                    </template>
                                </select>
                            </div>
                            <div>
                                <label class="block text-slate-400 mb-0.5">البيان (Description)</label>
                                <select x-model="vendorMapping.description" class="w-full rounded-md border border-[#E2E8F0] bg-white px-2 py-1 text-[11px]">
                                    <option value="">—</option>
                                    <template x-for="col in vendorInspect.columns" :key="col.index">
                                        <option :value="col.index" x-text="`${col.letter}: ${col.label}`"></option>
                                    </template>
                                </select>
                            </div>
                            <template x-if="vendorMapping.amount_mode === 'split'">
                                <div>
                                    <label class="block text-slate-400 mb-0.5">مدين (Debit / Dr)</label>
                                    <select x-model="vendorMapping.debit" class="w-full rounded-md border border-[#E2E8F0] bg-white px-2 py-1 text-[11px]">
                                        <option value="">—</option>
                                        <template x-for="col in vendorInspect.columns" :key="col.index">
                                            <option :value="col.index" x-text="`${col.letter}: ${col.label}`"></option>
                                        </template>
                                    </select>
                                </div>
                            </template>
                            <template x-if="vendorMapping.amount_mode === 'split'">
                                <div>
                                    <label class="block text-slate-400 mb-0.5">دائن (Credit / Cr)</label>
                                    <select x-model="vendorMapping.credit" class="w-full rounded-md border border-[#E2E8F0] bg-white px-2 py-1 text-[11px]">
                                        <option value="">—</option>
                                        <template x-for="col in vendorInspect.columns" :key="col.index">
                                            <option :value="col.index" x-text="`${col.letter}: ${col.label}`"></option>
                                        </template>
                                    </select>
                                </div>
                            </template>
                            <template x-if="vendorMapping.amount_mode === 'single'">
                                <div class="col-span-2">
                                    <label class="block text-slate-400 mb-0.5">عمود المبلغ الموحّد (Amount +/-)</label>
                                    <select x-model="vendorMapping.amount" class="w-full rounded-md border border-[#E2E8F0] bg-white px-2 py-1 text-[11px]">
                                        <option value="">—</option>
                                        <template x-for="col in vendorInspect.columns" :key="col.index">
                                            <option :value="col.index" x-text="`${col.letter}: ${col.label}`"></option>
                                        </template>
                                    </select>
                                </div>
                            </template>
                            <div>
                                <label class="block text-slate-400 mb-0.5">الرصيد (Balance)</label>
                                <select x-model="vendorMapping.balance" class="w-full rounded-md border border-[#E2E8F0] bg-white px-2 py-1 text-[11px]">
                                    <option value="">—</option>
                                    <template x-for="col in vendorInspect.columns" :key="col.index">
                                        <option :value="col.index" x-text="`${col.letter}: ${col.label}`"></option>
                                    </template>
                                </select>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pt-2 border-t border-slate-100">
            <div class="text-xs text-slate-500">
                <span class="font-semibold text-slate-700">مراحل المحرك:</span>
                تطابق المرجع والمبلغ ➔ تقارب التاريخ (<span class="font-mono">±7</span> أيام) ➔ تسويات مجمّعة (<span class="font-mono">Split/Batch</span>) ➔ فرز الفواتير المفقودة والسدادات وفروقات الأسعار.
            </div>
            <button
                type="button"
                @click="runAnalysis()"
                :disabled="analyzing || !systemFile || !vendorFile"
                class="w-full sm:w-auto min-h-[42px] sm:min-h-0 px-5 py-2.5 rounded-xl bg-[#4F46E5] hover:bg-indigo-700 text-white text-xs font-semibold shadow-sm disabled:opacity-45 transition inline-flex items-center justify-center gap-2 shrink-0"
            >
                <svg x-show="analyzing" x-cloak class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4Z"></path>
                </svg>
                <span x-text="analyzing ? 'جارٍ مطابقة كشفي المورد…' : 'تشغيل المطابقة وإعداد المذكرة'"></span>
            </button>
        </div>
    </div>

    {{-- Analysis Results Workspace --}}
    <template x-if="report">
        <div class="space-y-6">
            {{-- Opening Balance Verification Alert --}}
            <div
                :class="report.proof.has_opening_mismatch ? 'bg-amber-50 border-amber-300 text-amber-900' : 'bg-emerald-50 border-emerald-200 text-emerald-900'"
                class="border rounded-xl px-4 py-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 text-xs"
            >
                <div class="flex flex-wrap items-center gap-2 font-semibold">
                    <span x-text="report.proof.has_opening_mismatch ? '⚠ فرق بالرصيد الافتتاحي (فترة سابقة):' : '✓ الرصيد الافتتاحي متطابق:'"></span>
                    <span x-show="report.proof.has_opening_mismatch" class="font-mono font-bold px-2 py-0.5 rounded bg-amber-200/70" x-text="`${formatMoney(report.proof.opening_balance_diff)} SAR`"></span>
                    <span x-show="!report.proof.has_opening_mismatch">الرصيد الافتتاحي متساوٍ تماماً بين دفاترنا وكشف المورد.</span>
                </div>
                <div class="flex flex-wrap items-center gap-3 text-[11px] tabular-nums">
                    <span>افتتاحي دفاترنا: <strong x-text="formatMoney(report.proof.system_opening_balance)"></strong></span>
                    <span>افتتاحي المورد: <strong x-text="formatMoney(report.proof.vendor_opening_balance)"></strong></span>
                </div>
            </div>

            {{-- Executive KPI Cards --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                <div class="bg-white border border-[#E2E8F0] rounded-xl p-4 shadow-card">
                    <div class="text-xs font-medium text-slate-500">رصيدنا بالدفاتر (أونكس)</div>
                    <div class="text-xl font-bold text-slate-900 mt-1.5 tabular-nums" x-text="`${formatMoney(report.proof.system_ending_balance)} SAR`"></div>
                    <div class="text-[11px] text-slate-400 mt-1 tabular-nums" x-text="`${report.stats.system_rows_count} حركة دفترية`"></div>
                </div>

                <div class="bg-white border border-[#E2E8F0] rounded-xl p-4 shadow-card">
                    <div class="text-xs font-medium text-slate-500">رصيد كشف المورد</div>
                    <div class="text-xl font-bold text-slate-900 mt-1.5 tabular-nums" x-text="`${formatMoney(report.proof.vendor_ending_balance)} SAR`"></div>
                    <div class="text-[11px] text-slate-400 mt-1 tabular-nums" x-text="`${report.stats.vendor_rows_count} حركة بكشف المورد`"></div>
                </div>

                <div class="bg-white border border-amber-200 bg-amber-50/20 rounded-xl p-4 shadow-card">
                    <div class="text-xs font-medium text-amber-800">إجمالي الفروقات (المورد − دفاترنا)</div>
                    <div class="text-xl font-bold text-amber-800 mt-1.5 tabular-nums" x-text="`${formatMoney(report.proof.raw_balance_diff)} SAR`"></div>
                    <div class="text-[11px] text-slate-500 mt-1 tabular-nums" x-text="`${report.stats.unmatched_total_count} بند فرق مُصنّف`"></div>
                </div>

                <div
                    :class="Math.abs(report.proof.net_variance) < 0.01 ? 'bg-emerald-50/60 border-emerald-300' : 'bg-rose-50/70 border-rose-300'"
                    class="border rounded-xl p-4 shadow-card"
                >
                    <div class="text-xs font-medium" :class="Math.abs(report.proof.net_variance) < 0.01 ? 'text-emerald-700' : 'text-rose-700'">
                        الرصيد المطابق المعدّل
                    </div>
                    <div
                        class="text-xl font-bold mt-1.5 tabular-nums"
                        :class="Math.abs(report.proof.net_variance) < 0.01 ? 'text-emerald-700' : 'text-rose-700'"
                        x-text="`${formatMoney(report.proof.adjusted_system_balance)} SAR`"
                    ></div>
                    <div
                        class="text-[11px] font-semibold mt-1 tabular-nums"
                        :class="Math.abs(report.proof.net_variance) < 0.01 ? 'text-emerald-600' : 'text-rose-600'"
                        x-text="Math.abs(report.proof.net_variance) < 0.01 ? 'الفرق المتبقي: 0.00 SAR (متوازن 100%)' : `الفرق المتبقي: ${formatMoney(report.proof.net_variance)} SAR`"
                    ></div>
                </div>
            </div>

            {{-- Formal Two-Sided Vendor Reconciliation Proof --}}
            <div class="bg-white border border-[#E2E8F0] rounded-2xl shadow-card overflow-hidden">
                <div class="px-5 py-3.5 bg-[#F8FAFC] border-b border-[#E2E8F0] flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900" x-text="`مذكرة مطابقة رصيد المورد — ${report.meta.vendor_name}`"></h2>
                        <p class="text-[11px] text-slate-500">إثبات رياضي ثنائي الجانب يُحدَّث لحظياً مع كل ربط يدوي أو فك ربط.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                        <span class="px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 font-medium tabular-nums" x-text="`مرجع+مبلغ: ${report.stats.pass1_ref_exact_count}`"></span>
                        <span class="px-2 py-0.5 rounded-md bg-indigo-50 text-[#4F46E5] font-medium tabular-nums" x-text="`±7 أيام: ${report.stats.pass2_date_proximity_count}`"></span>
                        <span class="px-2 py-0.5 rounded-md bg-violet-50 text-violet-700 font-medium tabular-nums" x-text="`تسويات مجمّعة: ${report.stats.pass3_batch_count}`"></span>
                        <span class="px-2 py-0.5 rounded-md bg-amber-50 text-amber-800 font-medium tabular-nums" x-text="`ربط يدوي: ${manualMatchCount()}`"></span>
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-2 divide-y lg:divide-y-0 lg:divide-x lg:divide-x-reverse divide-[#E2E8F0]">
                    <div class="p-5 space-y-2">
                        <div class="text-xs font-bold text-[#4F46E5] pb-1 border-b border-indigo-100">
                            الجانب (أ) — رصيد المورد حسب دفاترنا (أونكس ERP)
                        </div>
                        <div class="flex items-center justify-between text-13 py-1">
                            <span class="text-slate-600">رصيد المورد الختامي بدفاترنا</span>
                            <span class="font-semibold text-slate-900 tabular-nums" x-text="formatMoney(report.proof.system_ending_balance)"></span>
                        </div>
                        <button type="button" @click="activeTab = 'unrecorded_vendor_invoices'" class="w-full flex items-center justify-between text-13 py-1 px-2 -mx-2 rounded-lg hover:bg-emerald-50/70 transition text-right">
                            <span class="text-emerald-700">(+) فواتير عند المورد غير مسجلة لدينا <span class="text-[11px] text-slate-400" x-text="`(${report.unmatched.unrecorded_vendor_invoices.length})`"></span></span>
                            <span class="font-semibold text-emerald-700 tabular-nums" x-text="`+${formatMoney(report.proof.unrecorded_vendor_invoices_total)}`"></span>
                        </button>
                        <button type="button" @click="activeTab = 'returns_credit_notes'" class="w-full flex items-center justify-between text-13 py-1 px-2 -mx-2 rounded-lg hover:bg-rose-50/70 transition text-right">
                            <span class="text-rose-700">(-) إشعارات دائنة / خصومات بكشف المورد لم تُسجل لدينا <span class="text-[11px] text-slate-400" x-text="`(${report.unmatched.vendor_credit_notes_missing.length})`"></span></span>
                            <span class="font-semibold text-rose-700 tabular-nums" x-text="`-${formatMoney(report.proof.vendor_credit_notes_missing_total)}`"></span>
                        </button>
                        <button type="button" @click="activeTab = 'price_discrepancies'" class="w-full flex items-center justify-between text-13 py-1 px-2 -mx-2 rounded-lg hover:bg-amber-50/70 transition text-right">
                            <span class="text-amber-700">(+/-) فروقات أسعار أو ضريبة الفواتير <span class="text-[11px] text-slate-400" x-text="`(${report.unmatched.price_discrepancies.length})`"></span></span>
                            <span class="font-semibold text-amber-700 tabular-nums" x-text="`${report.proof.price_discrepancies_net_total >= 0 ? '+' : ''}${formatMoney(report.proof.price_discrepancies_net_total)}`"></span>
                        </button>
                        <div class="pt-2.5 mt-2 border-t-2 border-indigo-200 flex items-center justify-between text-sm font-bold text-slate-900">
                            <span>= الرصيد الدفتري المعدّل (الجانب أ)</span>
                            <span class="text-[#4F46E5] tabular-nums" x-text="`${formatMoney(report.proof.adjusted_system_balance)} SAR`"></span>
                        </div>
                    </div>

                    <div class="p-5 space-y-2">
                        <div class="text-xs font-bold text-teal-700 pb-1 border-b border-teal-100">
                            الجانب (ب) — الرصيد حسب كشف حساب المورد
                        </div>
                        <div class="flex items-center justify-between text-13 py-1">
                            <span class="text-slate-600">الرصيد الختامي بكشف حساب المورد</span>
                            <span class="font-semibold text-slate-900 tabular-nums" x-text="formatMoney(report.proof.vendor_ending_balance)"></span>
                        </div>
                        <button type="button" @click="activeTab = 'payments_in_transit'" class="w-full flex items-center justify-between text-13 py-1 px-2 -mx-2 rounded-lg hover:bg-rose-50/70 transition text-right">
                            <span class="text-rose-700">(-) سدادات / حوالات صادرة لم يقيدها المورد بعد <span class="text-[11px] text-slate-400" x-text="`(${report.unmatched.payments_in_transit.length})`"></span></span>
                            <span class="font-semibold text-rose-700 tabular-nums" x-text="`-${formatMoney(report.proof.payments_in_transit_total)}`"></span>
                        </button>
                        <button type="button" @click="activeTab = 'returns_credit_notes'" class="w-full flex items-center justify-between text-13 py-1 px-2 -mx-2 rounded-lg hover:bg-rose-50/70 transition text-right">
                            <span class="text-rose-700">(-) مرتجعات / إشعارات مسجلة لدينا ولم يخصمها المورد <span class="text-[11px] text-slate-400" x-text="`(${report.unmatched.system_returns_not_credited.length})`"></span></span>
                            <span class="font-semibold text-rose-700 tabular-nums" x-text="`-${formatMoney(report.proof.system_returns_not_credited_total)}`"></span>
                        </button>
                        <button
                            x-show="(report.unmatched.system_invoices_missing_in_vendor || []).length > 0"
                            type="button"
                            @click="activeTab = 'unrecorded_vendor_invoices'"
                            class="w-full flex items-center justify-between text-13 py-1 px-2 -mx-2 rounded-lg hover:bg-emerald-50/70 transition text-right"
                        >
                            <span class="text-emerald-700">(+) فواتير مسجلة لدينا ولم ترد بكشف المورد <span class="text-[11px] text-slate-400" x-text="`(${report.unmatched.system_invoices_missing_in_vendor.length})`"></span></span>
                            <span class="font-semibold text-emerald-700 tabular-nums" x-text="`+${formatMoney(report.proof.system_invoices_missing_in_vendor_total)}`"></span>
                        </button>
                        <div class="pt-2.5 mt-2 border-t-2 border-teal-200 flex items-center justify-between text-sm font-bold text-slate-900">
                            <span>= رصيد المورد المعدّل (الجانب ب)</span>
                            <span class="text-teal-700 tabular-nums" x-text="`${formatMoney(report.proof.adjusted_vendor_balance)} SAR`"></span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Shared Smart Subset-Sum Suggester Banner & Sticky Manual Pairing + Audit Note Dock --}}
            @include('tools.partials.reconciliation-pairing-dock', ['leftLabel' => 'دفاترنا (أونكس)', 'rightLabel' => 'كشف المورد'])

            {{-- Filterable Tabs & Workspace Tables --}}
            <div class="bg-white border border-[#E2E8F0] rounded-2xl shadow-card overflow-hidden">
                {{-- Tabs Bar --}}
                <div class="px-4 pt-3 border-b border-[#E2E8F0] bg-[#F8FAFC] flex items-center gap-1.5 overflow-x-auto">
                    <template x-for="tab in tabsList()" :key="tab.key">
                        <button
                            type="button"
                            @click="activeTab = tab.key"
                            :class="activeTab === tab.key
                                ? 'bg-white text-[#4F46E5] border-[#E2E8F0] border-b-white font-semibold'
                                : 'text-slate-600 border-transparent hover:text-slate-900 hover:bg-white/60'"
                            class="px-3 py-2 rounded-t-lg border border-b-0 text-xs whitespace-nowrap transition flex items-center gap-1.5 -mb-px"
                        >
                            <span x-text="tab.label"></span>
                            <span
                                class="px-1.5 py-0.5 rounded-full text-[10px] font-bold tabular-nums"
                                :class="activeTab === tab.key ? 'bg-indigo-50 text-[#4F46E5]' : 'bg-slate-200/80 text-slate-600'"
                                x-text="tab.count"
                            ></span>
                        </button>
                    </template>
                </div>

                {{-- Shared One-Click Smart Filters Toolbar --}}
                @include('tools.partials.reconciliation-quick-filters')

                {{-- Search & Date Filter Bar --}}
                <div class="px-4 py-3 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center gap-2.5 bg-white">
                    <input
                        type="text"
                        x-model="searchQuery"
                        placeholder="بحث برقم الفاتورة، المرجع، البيان، ملاحظة التسوية، أو المبلغ…"
                        class="flex-1 text-base sm:text-xs rounded-lg border border-[#E2E8F0] px-3 py-2 outline-none focus:border-[#4F46E5]"
                    >
                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <input type="date" x-model="dateFrom" aria-label="من تاريخ" class="text-base sm:text-xs rounded-lg border border-[#E2E8F0] px-2.5 py-1.5 outline-none focus:border-[#4F46E5]">
                        <span class="text-xs text-slate-400">إلى</span>
                        <input type="date" x-model="dateTo" aria-label="إلى تاريخ" class="text-base sm:text-xs rounded-lg border border-[#E2E8F0] px-2.5 py-1.5 outline-none focus:border-[#4F46E5]">
                    </div>
                </div>

                {{-- TAB 0: Side-by-Side Manual Pairing Workbench --}}
                <div x-show="activeTab === 'manual_workbench'" class="p-4 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-xs text-slate-500">
                            حدّد حركة من أحد الجدولين لتفعيل <strong class="text-[#4F46E5]">اقتراح التركيبات الذكي</strong> و<strong class="text-slate-700">الفلاتر السريعة</strong> على الجدول المقابل فوراً.
                        </p>
                        <div class="inline-flex rounded-lg border border-[#E2E8F0] p-0.5 bg-[#F8FAFC] text-xs">
                            <button type="button" @click="manualDirection = 'all'" :class="manualDirection === 'all' ? 'bg-white text-[#4F46E5] font-semibold shadow-sm' : 'text-slate-600'" class="px-2.5 py-1 rounded-md">الكل</button>
                            <button type="button" @click="manualDirection = 'charge'" :class="manualDirection === 'charge' ? 'bg-white text-emerald-700 font-semibold shadow-sm' : 'text-slate-600'" class="px-2.5 py-1 rounded-md">فواتير (+)</button>
                            <button type="button" @click="manualDirection = 'settlement'" :class="manualDirection === 'settlement' ? 'bg-white text-rose-700 font-semibold shadow-sm' : 'text-slate-600'" class="px-2.5 py-1 rounded-md">سدادات وإشعارات (-)</button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                        <div class="border border-[#E2E8F0] rounded-xl overflow-hidden">
                            <div class="px-3.5 py-2.5 bg-slate-50 border-b border-[#E2E8F0] flex items-center justify-between text-xs font-semibold text-slate-800">
                                <span>حركات دفاترنا غير المطابقة (أونكس)</span>
                                <span class="text-slate-500 tabular-nums" x-text="`عرض ${filteredLeftUnmatched().length} من ${rawLeftUnmatched().length}`"></span>
                            </div>
                            <div class="max-h-[420px] overflow-y-auto divide-y divide-slate-100">
                                <template x-for="row in filteredLeftUnmatched()" :key="row.id">
                                    <label
                                        :class="isSuggestedRow('left', row.id) ? 'bg-emerald-50/70 ring-2 ring-inset ring-emerald-400/80 animate-pulse' : (selectedLeftIds.includes(row.id) ? 'bg-indigo-50/70' : 'hover:bg-indigo-50/30')"
                                        class="flex items-start gap-2.5 px-3.5 py-2.5 cursor-pointer transition text-xs"
                                    >
                                        <input type="checkbox" :checked="selectedLeftIds.includes(row.id)" @change="toggleSelection('left', row.id)" class="mt-0.5 rounded border-slate-300 text-[#4F46E5]">
                                        <div class="min-w-0 flex-1 space-y-0.5">
                                            <div class="flex items-center justify-between gap-2">
                                                <div class="flex items-center gap-1.5">
                                                    <span class="font-mono text-[11px] text-slate-500" x-text="`${row.date} · ${row.reference || row.doc_number || ''}`"></span>
                                                    <span x-show="isSuggestedRow('left', row.id)" class="px-1.5 py-0.5 rounded bg-emerald-600 text-white text-[10px] font-bold">✨ مقترح</span>
                                                </div>
                                                <span class="font-bold tabular-nums" :class="row.direction === 'charge' ? 'text-emerald-700' : 'text-rose-700'" x-text="`${row.direction === 'charge' ? '+' : '-'}${formatMoney(row.amount)}`"></span>
                                            </div>
                                            <div class="font-medium text-slate-800 truncate" x-text="row.description || '—'"></div>
                                        </div>
                                    </label>
                                </template>
                                <div x-show="filteredLeftUnmatched().length === 0" class="px-4 py-8 text-center text-xs text-slate-400">لا توجد حركات دفترية غير مطابقة ضمن الفلتر الحالي.</div>
                            </div>
                        </div>

                        <div class="border border-[#E2E8F0] rounded-xl overflow-hidden">
                            <div class="px-3.5 py-2.5 bg-slate-50 border-b border-[#E2E8F0] flex items-center justify-between text-xs font-semibold text-slate-800">
                                <span>حركات كشف المورد غير المطابقة</span>
                                <span class="text-slate-500 tabular-nums" x-text="`عرض ${filteredRightUnmatched().length} من ${rawRightUnmatched().length}`"></span>
                            </div>
                            <div class="max-h-[420px] overflow-y-auto divide-y divide-slate-100">
                                <template x-for="row in filteredRightUnmatched()" :key="row.id">
                                    <label
                                        :class="isSuggestedRow('right', row.id) ? 'bg-emerald-50/70 ring-2 ring-inset ring-emerald-400/80 animate-pulse' : (selectedRightIds.includes(row.id) ? 'bg-indigo-50/70' : 'hover:bg-indigo-50/30')"
                                        class="flex items-start gap-2.5 px-3.5 py-2.5 cursor-pointer transition text-xs"
                                    >
                                        <input type="checkbox" :checked="selectedRightIds.includes(row.id)" @change="toggleSelection('right', row.id)" class="mt-0.5 rounded border-slate-300 text-[#4F46E5]">
                                        <div class="min-w-0 flex-1 space-y-0.5">
                                            <div class="flex items-center justify-between gap-2">
                                                <div class="flex items-center gap-1.5">
                                                    <span class="font-mono text-[11px] text-slate-500" x-text="`${row.date} · ${row.reference || row.invoice_ref || ''}`"></span>
                                                    <span x-show="isSuggestedRow('right', row.id)" class="px-1.5 py-0.5 rounded bg-emerald-600 text-white text-[10px] font-bold">✨ مقترح</span>
                                                </div>
                                                <span class="font-bold tabular-nums" :class="row.direction === 'charge' ? 'text-emerald-700' : 'text-rose-700'" x-text="`${row.direction === 'charge' ? '+' : '-'}${formatMoney(row.amount)}`"></span>
                                            </div>
                                            <div class="font-medium text-slate-800 truncate" x-text="row.description || '—'"></div>
                                        </div>
                                    </label>
                                </template>
                                <div x-show="filteredRightUnmatched().length === 0" class="px-4 py-8 text-center text-xs text-slate-400">لا توجد حركات غير مطابقة بكشف المورد ضمن الفلتر الحالي.</div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- TAB 1: Unrecorded Vendor Invoices (+ System-only Invoices) --}}
                <div x-show="activeTab === 'unrecorded_vendor_invoices'" class="overflow-x-auto">
                    <table class="min-w-full text-xs text-right">
                        <thead class="bg-[#F8FAFC] text-slate-500 border-b border-[#E2E8F0]">
                            <tr>
                                <th class="px-3 py-2.5 w-9 text-center">ربط</th>
                                <th class="px-3 py-2.5">التصنيف</th>
                                <th class="px-3 py-2.5">التاريخ</th>
                                <th class="px-3 py-2.5">المرجع / الفاتورة</th>
                                <th class="px-3 py-2.5">البيان</th>
                                <th class="px-3 py-2.5 text-left">المبلغ (SAR)</th>
                                <th class="px-3 py-2.5 text-center">إجراء</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template x-for="row in filteredBucket('unrecorded_vendor_invoices')" :key="row.id">
                                <tr :class="isSuggestedRow('right', row.id) ? 'bg-emerald-50/70 ring-1 ring-inset ring-emerald-400' : 'hover:bg-slate-50/80'" class="transition">
                                    <td class="px-3 py-2.5 text-center">
                                        <input type="checkbox" :checked="selectedRightIds.includes(row.id)" @change="toggleSelection('right', row.id)" class="rounded border-slate-300 text-[#4F46E5]">
                                    </td>
                                    <td class="px-3 py-2.5 whitespace-nowrap">
                                        <span class="px-2 py-0.5 rounded-full bg-indigo-50 text-[#4F46E5] text-[10px] font-semibold">فاتورة مورد غير مسجلة</span>
                                    </td>
                                    <td class="px-3 py-2.5 font-mono text-slate-600 whitespace-nowrap" x-text="row.date"></td>
                                    <td class="px-3 py-2.5 font-mono text-slate-700 whitespace-nowrap" x-text="row.reference || row.invoice_ref || '—'"></td>
                                    <td class="px-3 py-2.5 text-slate-800 max-w-md" x-text="row.description || '—'"></td>
                                    <td class="px-3 py-2.5 text-left font-bold text-emerald-700 tabular-nums whitespace-nowrap" x-text="formatMoney(row.amount)"></td>
                                    <td class="px-3 py-2.5 text-center">
                                        <button type="button" @click="pushUnmatchedToTask(row, 'فاتورة مورد غير مسجلة بدفاترنا')"
                                            class="px-2 py-1 rounded-md border border-[#E2E8F0] hover:border-[#4F46E5] hover:text-[#4F46E5] text-[11px] font-medium text-slate-600">+ مهمة</button>
                                    </td>
                                </tr>
                            </template>
                            <template x-for="row in filteredBucket('system_invoices_missing_in_vendor')" :key="row.id">
                                <tr :class="isSuggestedRow('left', row.id) ? 'bg-emerald-50/70 ring-1 ring-inset ring-emerald-400' : 'hover:bg-slate-50/80 bg-slate-50/40'" class="transition">
                                    <td class="px-3 py-2.5 text-center">
                                        <input type="checkbox" :checked="selectedLeftIds.includes(row.id)" @change="toggleSelection('left', row.id)" class="rounded border-slate-300 text-[#4F46E5]">
                                    </td>
                                    <td class="px-3 py-2.5 whitespace-nowrap">
                                        <span class="px-2 py-0.5 rounded-full bg-slate-200 text-slate-700 text-[10px] font-semibold">فاتورة بدفاترنا لم ترد بكشف المورد</span>
                                    </td>
                                    <td class="px-3 py-2.5 font-mono text-slate-600 whitespace-nowrap" x-text="row.date"></td>
                                    <td class="px-3 py-2.5 font-mono text-slate-700 whitespace-nowrap" x-text="row.reference || row.doc_number || '—'"></td>
                                    <td class="px-3 py-2.5 text-slate-800 max-w-md" x-text="row.description || '—'"></td>
                                    <td class="px-3 py-2.5 text-left font-bold text-slate-800 tabular-nums whitespace-nowrap" x-text="formatMoney(row.amount)"></td>
                                    <td class="px-3 py-2.5 text-center">
                                        <button type="button" @click="pushUnmatchedToTask(row, 'فاتورة بدفاترنا غير موجودة بكشف المورد')"
                                            class="px-2 py-1 rounded-md border border-[#E2E8F0] hover:border-[#4F46E5] hover:text-[#4F46E5] text-[11px] font-medium text-slate-600">+ مهمة</button>
                                    </td>
                                </tr>
                            </template>
                            <tr x-show="filteredBucket('unrecorded_vendor_invoices').length === 0 && filteredBucket('system_invoices_missing_in_vendor').length === 0">
                                <td colspan="7" class="px-4 py-10 text-center text-slate-400">لا توجد فواتير غير مسجلة ضمن الفلتر الحالي.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                {{-- TAB 2: Payments in Transit --}}
                <div x-show="activeTab === 'payments_in_transit'" class="overflow-x-auto">
                    <table class="min-w-full text-xs text-right">
                        <thead class="bg-[#F8FAFC] text-slate-500 border-b border-[#E2E8F0]">
                            <tr>
                                <th class="px-3 py-2.5 w-9 text-center">ربط</th>
                                <th class="px-3 py-2.5">التاريخ</th>
                                <th class="px-3 py-2.5">نوع المستند</th>
                                <th class="px-3 py-2.5">رقم المستند / المرجع</th>
                                <th class="px-3 py-2.5">البيان</th>
                                <th class="px-3 py-2.5 text-left">مبلغ السداد (SAR)</th>
                                <th class="px-3 py-2.5 text-center">إجراء</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template x-for="row in filteredBucket('payments_in_transit')" :key="row.id">
                                <tr :class="isSuggestedRow('left', row.id) ? 'bg-emerald-50/70 ring-1 ring-inset ring-emerald-400' : 'hover:bg-slate-50/80'" class="transition">
                                    <td class="px-3 py-2.5 text-center">
                                        <input type="checkbox" :checked="selectedLeftIds.includes(row.id)" @change="toggleSelection('left', row.id)" class="rounded border-slate-300 text-[#4F46E5]">
                                    </td>
                                    <td class="px-3 py-2.5 font-mono text-slate-600 whitespace-nowrap" x-text="row.date"></td>
                                    <td class="px-3 py-2.5 text-slate-700 whitespace-nowrap" x-text="row.doc_type || 'سند صرف'"></td>
                                    <td class="px-3 py-2.5 font-mono text-slate-700 whitespace-nowrap" x-text="row.reference || row.doc_number || '—'"></td>
                                    <td class="px-3 py-2.5 text-slate-800 max-w-md" x-text="row.description || '—'"></td>
                                    <td class="px-3 py-2.5 text-left font-bold text-rose-700 tabular-nums whitespace-nowrap" x-text="formatMoney(row.amount)"></td>
                                    <td class="px-3 py-2.5 text-center">
                                        <button type="button" @click="pushUnmatchedToTask(row, 'سداد لم يقيده المورد')"
                                            class="px-2 py-1 rounded-md border border-[#E2E8F0] hover:border-[#4F46E5] hover:text-[#4F46E5] text-[11px] font-medium text-slate-600">+ مهمة</button>
                                    </td>
                                </tr>
                            </template>
                            <tr x-show="filteredBucket('payments_in_transit').length === 0">
                                <td colspan="7" class="px-4 py-10 text-center text-slate-400">لا توجد سدادات بالطريق غير مطابقة.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                {{-- TAB 3: Invoice Price / VAT Discrepancies --}}
                <div x-show="activeTab === 'price_discrepancies'" class="overflow-x-auto">
                    <table class="min-w-full text-xs text-right">
                        <thead class="bg-[#F8FAFC] text-slate-500 border-b border-[#E2E8F0]">
                            <tr>
                                <th class="px-3 py-2.5">رقم الفاتورة الموحّد</th>
                                <th class="px-3 py-2.5">تاريخ دفاترنا</th>
                                <th class="px-3 py-2.5">تاريخ المورد</th>
                                <th class="px-3 py-2.5">البيان</th>
                                <th class="px-3 py-2.5 text-left">مبلغ دفاترنا</th>
                                <th class="px-3 py-2.5 text-left">مبلغ المورد</th>
                                <th class="px-3 py-2.5 text-left">الفرق (المورد − دفاترنا)</th>
                                <th class="px-3 py-2.5 text-center">إجراء</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template x-for="d in filteredDiscrepancies()" :key="d.id">
                                <tr class="hover:bg-amber-50/40 transition">
                                    <td class="px-3 py-2.5 font-mono font-bold text-[#4F46E5] whitespace-nowrap" x-text="d.invoice_ref"></td>
                                    <td class="px-3 py-2.5 font-mono text-slate-600 whitespace-nowrap" x-text="d.system_date || d.date"></td>
                                    <td class="px-3 py-2.5 font-mono text-slate-600 whitespace-nowrap" x-text="d.vendor_date || d.date"></td>
                                    <td class="px-3 py-2.5 text-slate-800 max-w-md" x-text="d.description || '—'"></td>
                                    <td class="px-3 py-2.5 text-left font-semibold text-slate-800 tabular-nums" x-text="formatMoney(d.system_amount)"></td>
                                    <td class="px-3 py-2.5 text-left font-semibold text-slate-800 tabular-nums" x-text="formatMoney(d.vendor_amount)"></td>
                                    <td class="px-3 py-2.5 text-left font-bold tabular-nums whitespace-nowrap"
                                        :class="d.variance >= 0 ? 'text-amber-700' : 'text-emerald-700'"
                                        x-text="`${d.variance >= 0 ? '+' : ''}${formatMoney(d.variance)}`"></td>
                                    <td class="px-3 py-2.5 text-center">
                                        <button type="button" @click="pushDiscrepancyToTask(d)"
                                            class="px-2 py-1 rounded-md border border-[#E2E8F0] hover:border-[#4F46E5] hover:text-[#4F46E5] text-[11px] font-medium text-slate-600">+ مهمة</button>
                                    </td>
                                </tr>
                            </template>
                            <tr x-show="filteredDiscrepancies().length === 0">
                                <td colspan="8" class="px-4 py-10 text-center text-slate-400">لا توجد فروقات أسعار أو ضريبة على الفواتير المتطابقة بالمرجع.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                {{-- TAB 4: Returns & Credit Notes --}}
                <div x-show="activeTab === 'returns_credit_notes'" class="overflow-x-auto">
                    <table class="min-w-full text-xs text-right">
                        <thead class="bg-[#F8FAFC] text-slate-500 border-b border-[#E2E8F0]">
                            <tr>
                                <th class="px-3 py-2.5 w-9 text-center">ربط</th>
                                <th class="px-3 py-2.5">التصنيف</th>
                                <th class="px-3 py-2.5">التاريخ</th>
                                <th class="px-3 py-2.5">المرجع / المستند</th>
                                <th class="px-3 py-2.5">البيان</th>
                                <th class="px-3 py-2.5 text-left">المبلغ (SAR)</th>
                                <th class="px-3 py-2.5 text-center">إجراء</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template x-for="row in filteredBucket('system_returns_not_credited')" :key="row.id">
                                <tr :class="isSuggestedRow('left', row.id) ? 'bg-emerald-50/70 ring-1 ring-inset ring-emerald-400' : 'hover:bg-slate-50/80'" class="transition">
                                    <td class="px-3 py-2.5 text-center">
                                        <input type="checkbox" :checked="selectedLeftIds.includes(row.id)" @change="toggleSelection('left', row.id)" class="rounded border-slate-300 text-[#4F46E5]">
                                    </td>
                                    <td class="px-3 py-2.5 whitespace-nowrap">
                                        <span class="px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 text-[10px] font-semibold">مرتجع بدفاترنا لم يخصمه المورد</span>
                                    </td>
                                    <td class="px-3 py-2.5 font-mono text-slate-600 whitespace-nowrap" x-text="row.date"></td>
                                    <td class="px-3 py-2.5 font-mono text-slate-700 whitespace-nowrap" x-text="row.reference || row.doc_number || '—'"></td>
                                    <td class="px-3 py-2.5 text-slate-800 max-w-md" x-text="row.description || '—'"></td>
                                    <td class="px-3 py-2.5 text-left font-bold text-rose-700 tabular-nums whitespace-nowrap" x-text="formatMoney(row.amount)"></td>
                                    <td class="px-3 py-2.5 text-center">
                                        <button type="button" @click="pushUnmatchedToTask(row, 'مرتجع مشتريات لم يخصمه المورد')"
                                            class="px-2 py-1 rounded-md border border-[#E2E8F0] hover:border-[#4F46E5] hover:text-[#4F46E5] text-[11px] font-medium text-slate-600">+ مهمة</button>
                                    </td>
                                </tr>
                            </template>
                            <template x-for="row in filteredBucket('vendor_credit_notes_missing')" :key="row.id">
                                <tr :class="isSuggestedRow('right', row.id) ? 'bg-emerald-50/70 ring-1 ring-inset ring-emerald-400' : 'hover:bg-slate-50/80'" class="transition">
                                    <td class="px-3 py-2.5 text-center">
                                        <input type="checkbox" :checked="selectedRightIds.includes(row.id)" @change="toggleSelection('right', row.id)" class="rounded border-slate-300 text-[#4F46E5]">
                                    </td>
                                    <td class="px-3 py-2.5 whitespace-nowrap">
                                        <span class="px-2 py-0.5 rounded-full bg-teal-50 text-teal-700 text-[10px] font-semibold">إشعار دائن / خصم من المورد غير مسجل لدينا</span>
                                    </td>
                                    <td class="px-3 py-2.5 font-mono text-slate-600 whitespace-nowrap" x-text="row.date"></td>
                                    <td class="px-3 py-2.5 font-mono text-slate-700 whitespace-nowrap" x-text="row.reference || row.invoice_ref || '—'"></td>
                                    <td class="px-3 py-2.5 text-slate-800 max-w-md" x-text="row.description || '—'"></td>
                                    <td class="px-3 py-2.5 text-left font-bold text-teal-700 tabular-nums whitespace-nowrap" x-text="formatMoney(row.amount)"></td>
                                    <td class="px-3 py-2.5 text-center">
                                        <button type="button" @click="pushUnmatchedToTask(row, 'إشعار دائن / خصم مورد غير مسجل بدفاترنا')"
                                            class="px-2 py-1 rounded-md border border-[#E2E8F0] hover:border-[#4F46E5] hover:text-[#4F46E5] text-[11px] font-medium text-slate-600">+ مهمة</button>
                                    </td>
                                </tr>
                            </template>
                            <tr x-show="filteredBucket('system_returns_not_credited').length === 0 && filteredBucket('vendor_credit_notes_missing').length === 0">
                                <td colspan="7" class="px-4 py-10 text-center text-slate-400">لا توجد مرتجعات أو إشعارات دائنة معلقة.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                {{-- TAB 6: Matched Audit Log (Auto & Manual Badges + Audit Notes + Instant Undo on EVERY Row!) --}}
                <div x-show="activeTab === 'matched'" class="overflow-x-auto">
                    <table class="min-w-full text-xs text-right">
                        <thead class="bg-[#F8FAFC] text-slate-500 border-b border-[#E2E8F0]">
                            <tr>
                                <th class="px-3 py-2.5">النوع / الملاحظة</th>
                                <th class="px-3 py-2.5">النوع</th>
                                <th class="px-3 py-2.5">حركة دفاترنا (أونكس)</th>
                                <th class="px-3 py-2.5">حركة كشف المورد</th>
                                <th class="px-3 py-2.5 text-center">فارق الأيام</th>
                                <th class="px-3 py-2.5 text-left">المبلغ (SAR)</th>
                                <th class="px-3 py-2.5 text-center">فك الربط</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template x-for="grp in filteredMatched()" :key="grp.id">
                                <tr class="hover:bg-slate-50/80 transition align-top">
                                    <td class="px-3 py-2.5 space-y-1">
                                        <div class="flex flex-wrap items-center gap-1">
                                            <span
                                                class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold"
                                                :class="grp.match_type === 'manual_match' ? 'bg-amber-100 text-amber-800 border border-amber-300' : 'bg-emerald-50 text-emerald-700 border border-emerald-200'"
                                                x-text="grp.match_type === 'manual_match' ? 'ربط يدوي (Manual)' : 'آلي (Auto)'"
                                            ></span>
                                            <span class="text-[10px] text-slate-500 font-medium" x-text="grp.match_label"></span>
                                        </div>
                                        <div
                                            x-show="grp.audit_note"
                                            x-cloak
                                            class="text-[11px] text-[#4F46E5] bg-indigo-50/80 border border-indigo-100 rounded-md px-2 py-1 max-w-xs"
                                            x-text="`ملاحظة: ${grp.audit_note}`"
                                        ></div>
                                    </td>
                                    <td class="px-3 py-2.5 whitespace-nowrap font-semibold"
                                        :class="grp.direction === 'charge' ? 'text-emerald-700' : 'text-rose-700'"
                                        x-text="grp.direction === 'charge' ? 'فاتورة (+)' : 'سداد/إشعار (-)'"></td>
                                    <td class="px-3 py-2.5 space-y-1">
                                        <template x-for="sr in grp.system_rows" :key="sr.id">
                                            <div>
                                                <span class="font-mono text-[11px] text-slate-500" x-text="sr.date"></span>
                                                <span class="text-slate-800 font-medium" x-text="sr.description || sr.reference || sr.doc_number"></span>
                                                <span x-show="grp.system_rows.length > 1" class="font-mono text-[10px] text-indigo-600" x-text="`(${formatMoney(sr.amount)})`"></span>
                                            </div>
                                        </template>
                                    </td>
                                    <td class="px-3 py-2.5 space-y-1">
                                        <template x-for="vr in grp.vendor_rows" :key="vr.id">
                                            <div>
                                                <span class="font-mono text-[11px] text-slate-500" x-text="vr.date"></span>
                                                <span class="text-slate-700 font-medium" x-text="vr.description || vr.reference"></span>
                                                <span x-show="grp.vendor_rows.length > 1" class="font-mono text-[10px] text-indigo-600" x-text="`(${formatMoney(vr.amount)})`"></span>
                                            </div>
                                        </template>
                                    </td>
                                    <td class="px-3 py-2.5 text-center font-mono text-slate-500" x-text="grp.date_diff"></td>
                                    <td class="px-3 py-2.5 text-left font-bold text-slate-900 tabular-nums whitespace-nowrap" x-text="formatMoney(grp.amount)"></td>
                                    <td class="px-3 py-2.5 text-center whitespace-nowrap">
                                        <button
                                            type="button"
                                            @click="unmatchGroup(grp.id)"
                                            class="px-2.5 py-1 rounded-md border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-[11px] font-semibold transition"
                                        >
                                            فك الربط (Undo)
                                        </button>
                                    </td>
                                </tr>
                            </template>
                            <tr x-show="filteredMatched().length === 0">
                                <td colspan="7" class="px-4 py-10 text-center text-slate-400">لا توجد عمليات مطابقة ضمن الفلتر الحالي.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </template>
</div>
@endsection
