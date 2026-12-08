@extends('tools.layout')

@section('title', 'Bank Reconciliation · مذكرة التسوية البنكية — Tools')
@section('tool_crumb', 'Bank Reconciliation')

@section('tool_content')
<div dir="rtl" x-data="reconciliationWorkspace({ mode: 'bank' })" class="space-y-6">
    {{-- Page Header & Export Actions --}}
    <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-xl sm:text-2xl font-semibold tracking-tight text-slate-900">مذكرة التسوية البنكية · Bank Reconciliation</h1>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-indigo-50 text-[#4F46E5] border border-indigo-200">
                    Universal Multi-Bank · 4-Pass CPA Engine
                </span>
            </div>
            <p class="text-13 text-slate-500 mt-1">
                محرك تسوية بنكية موحّد يدعم <strong>أي بنك سعودي أو دولي</strong> (الراجحي، الرياض، الأهلي SNB، الإنماء، البلاد، ساب…) مقابل <strong>أي نظام ERP</strong> (أونكس، قيود، دفترة، SAP…) بصيغ <span class="font-mono">.xlsx / .xls / .csv</span> مع تصحيح تلقائي لتواريخ إكسل المعكوسة واقتراح التركيبات الذكي.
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
                <span x-text="exportingStatement ? 'جارٍ التصدير…' : 'تصدير مذكرة التسوية البنكية (.xlsx)'"></span>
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
                @click="resetAll()"
                class="w-full sm:w-auto min-h-[40px] sm:min-h-0 px-3 py-2 rounded-lg border border-[#E2E8F0] bg-white hover:bg-slate-50 text-slate-600 text-xs font-medium transition"
            >
                ملفات جديدة
            </button>
        </div>
    </div>

    {{-- Dual File Uploaders Card --}}
    <div class="bg-white border border-[#E2E8F0] rounded-2xl p-4 sm:p-6 shadow-card space-y-4">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            {{-- Uploader 1: Any Bank Statement --}}
            <div
                @dragover.prevent="bankDragging = true"
                @dragleave.prevent="bankDragging = false"
                @drop.prevent="bankDragging = false; handleFileSelect('bank', $event.dataTransfer?.files?.[0])"
                :class="bankDragging ? 'border-[#4F46E5] bg-indigo-50/50' : (bankFile ? 'border-emerald-300 bg-emerald-50/30' : 'border-dashed border-slate-300 bg-[#F8FAFC] hover:border-indigo-300')"
                class="rounded-xl border-2 p-4 sm:p-5 transition flex flex-col justify-between gap-3"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="space-y-1 min-w-0">
                        <div class="flex items-center gap-2">
                            <span class="w-7 h-7 rounded-lg bg-indigo-100 text-[#4F46E5] inline-flex items-center justify-center text-xs font-bold shrink-0">1</span>
                            <h2 class="text-sm font-semibold text-slate-900">كشف حساب البنك (أي بنك · <span class="font-mono">.xlsx / .xls / .csv</span>)</h2>
                        </div>
                        <p class="text-xs text-slate-500">يدعم الراجحي، الرياض، الأهلي SNB، الإنماء، البلاد، ساب — عمودين (مدين/دائن) أو عمود مبلغ واحد (+/-).</p>
                    </div>
                    <span x-show="inspectingBank" x-cloak class="text-[11px] text-[#4F46E5] font-medium shrink-0">جارٍ الفحص…</span>
                    <span x-show="!inspectingBank && (report?.meta?.bank_format_label || bankInspect?.statement_format_label)" x-cloak
                        class="px-2 py-0.5 rounded-md bg-indigo-50 text-[#4F46E5] border border-indigo-200 text-[11px] font-medium shrink-0"
                        x-text="report?.meta?.bank_format_label || bankInspect?.statement_format_label"></span>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                    <input x-ref="bankInput" type="file" accept=".xlsx,.xls,.csv" class="hidden" @change="handleFileSelect('bank', $event.target.files?.[0])">

                    <div class="min-w-0 flex-1">
                        <template x-if="bankFile">
                            <div class="flex items-center gap-2 text-xs text-emerald-700 font-medium">
                                <span class="truncate" x-text="bankFile.name"></span>
                                <span class="text-slate-400 shrink-0" x-text="`(${formatBytes(bankFile.size)})`"></span>
                            </div>
                        </template>
                        <template x-if="!bankFile">
                            <span class="text-xs text-slate-400">اسحب كشف البنك هنا أو اضغط للاختيار</span>
                        </template>
                    </div>

                    <div class="flex items-center gap-1.5 shrink-0">
                        <button type="button" @click="$refs.bankInput.click()"
                            class="px-3 py-1.5 rounded-lg border border-[#E2E8F0] bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition">
                            <span x-text="bankFile ? 'تغيير الملف' : 'اختيار كشف البنك'"></span>
                        </button>
                        <button x-show="bankFile" x-cloak type="button" @click="clearFile('bank')"
                            class="px-2 py-1.5 rounded-lg text-xs text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition">✕</button>
                    </div>
                </div>
            </div>

            {{-- Uploader 2: Any ERP System Ledger --}}
            <div
                @dragover.prevent="systemDragging = true"
                @dragleave.prevent="systemDragging = false"
                @drop.prevent="systemDragging = false; handleFileSelect('system', $event.dataTransfer?.files?.[0])"
                :class="systemDragging ? 'border-[#4F46E5] bg-indigo-50/50' : (systemFile ? 'border-emerald-300 bg-emerald-50/30' : 'border-dashed border-slate-300 bg-[#F8FAFC] hover:border-indigo-300')"
                class="rounded-xl border-2 p-4 sm:p-5 transition flex flex-col justify-between gap-3"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="space-y-1">
                        <div class="flex items-center gap-2">
                            <span class="w-7 h-7 rounded-lg bg-slate-900 text-white inline-flex items-center justify-center text-xs font-bold shrink-0">2</span>
                            <h2 class="text-sm font-semibold text-slate-900">كشف حساب السيستم — ERP (<span class="font-mono">.xlsx / .xls / .csv</span>)</h2>
                        </div>
                        <p class="text-xs text-slate-500">يدعم أونكس ERP، قيود، دفترة، SAP وأي دفتر أستاذ يحتوي على التاريخ ومدين/دائن.</p>
                    </div>
                    <span x-show="inspectingSystem" x-cloak class="text-[11px] text-[#4F46E5] font-medium shrink-0">جارٍ الفحص…</span>
                    <span x-show="!inspectingSystem && (report?.meta?.system_format_label || systemInspect?.statement_format_label)" x-cloak
                        class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 border border-slate-200 text-[11px] font-medium shrink-0"
                        x-text="report?.meta?.system_format_label || systemInspect?.statement_format_label"></span>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                    <input x-ref="systemInput" type="file" accept=".xlsx,.xls,.csv" class="hidden" @change="handleFileSelect('system', $event.target.files?.[0])">

                    <div class="min-w-0 flex-1">
                        <template x-if="systemFile">
                            <div class="flex items-center gap-2 text-xs text-emerald-700 font-medium">
                                <span class="truncate" x-text="systemFile.name"></span>
                                <span class="text-slate-400 shrink-0" x-text="`(${formatBytes(systemFile.size)})`"></span>
                            </div>
                        </template>
                        <template x-if="!systemFile">
                            <span class="text-xs text-slate-400">اسحب كشف السيستم هنا أو اضغط للاختيار</span>
                        </template>
                    </div>

                    <div class="flex items-center gap-1.5 shrink-0">
                        <button type="button" @click="$refs.systemInput.click()"
                            class="px-3 py-1.5 rounded-lg border border-[#E2E8F0] bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition">
                            <span x-text="systemFile ? 'تغيير الملف' : 'اختيار كشف السيستم'"></span>
                        </button>
                        <button x-show="systemFile" x-cloak type="button" @click="clearFile('system')"
                            class="px-2 py-1.5 rounded-lg text-xs text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition">✕</button>
                    </div>
                </div>
            </div>
        </div>

        {{-- Collapsible Auto-Detected Column Mapping & Editable Opening/Closing Balance Bar --}}
        <div x-show="bankInspect || systemInspect" x-cloak class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] overflow-hidden">
            <div class="px-4 py-2.5 flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <span class="font-semibold text-slate-800">إعدادات أعمدة الملفين (Auto-Detected Column Mapping)</span>
                    <span x-show="bankInspect" class="px-2 py-0.5 rounded bg-white border border-[#E2E8F0] text-[11px] text-slate-600 font-mono"
                        x-text="`البنك: Date ${columnLetter(bankInspect, bankMapping.date)} · ${bankMapping.amount_mode === 'single' ? 'Amt ' + columnLetter(bankInspect, bankMapping.amount) : 'Dr ' + columnLetter(bankInspect, bankMapping.debit) + ' / Cr ' + columnLetter(bankInspect, bankMapping.credit)} · Desc ${columnLetter(bankInspect, bankMapping.description)}`"></span>
                    <span x-show="systemInspect" class="px-2 py-0.5 rounded bg-white border border-[#E2E8F0] text-[11px] text-slate-600 font-mono"
                        x-text="`السيستم: Date ${columnLetter(systemInspect, systemMapping.date)} · Dr ${columnLetter(systemInspect, systemMapping.debit)} / Cr ${columnLetter(systemInspect, systemMapping.credit)} · Desc ${columnLetter(systemInspect, systemMapping.description)}`"></span>
                    <span x-show="(bankInspect?.date_swaps_fixed || 0) + (systemInspect?.date_swaps_fixed || 0) > 0"
                        class="px-2 py-0.5 rounded-full bg-indigo-100 text-[#4F46E5] text-[11px] font-semibold"
                        x-text="`✓ تصحيح ${(bankInspect?.date_swaps_fixed || 0) + (systemInspect?.date_swaps_fixed || 0)} تاريخ إكسل معكوس`"></span>
                </div>
                <button
                    type="button"
                    @click="showColumnMapper = !showColumnMapper"
                    class="px-2.5 py-1 rounded-lg border border-[#E2E8F0] bg-white hover:border-[#4F46E5] hover:text-[#4F46E5] text-[11px] font-semibold text-slate-700 transition"
                    x-text="showColumnMapper ? 'إخفاء تعديل الأعمدة ▲' : 'تعديل الأعمدة والأرصدة ▼'"
                ></button>
            </div>

            <div x-show="showColumnMapper" x-cloak x-transition class="p-4 border-t border-[#E2E8F0] bg-white grid grid-cols-1 lg:grid-cols-2 gap-4 text-[11px]">
                {{-- Bank Statement Mapping --}}
                <div x-show="bankInspect" class="space-y-2.5 border border-slate-100 rounded-xl p-3 bg-[#F8FAFC]/60">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-bold text-[#4F46E5]" x-text="`أعمدة كشف البنك (صف الترويسة #${Number(bankMapping.header_row_index) + 1})`"></span>
                        <select x-model="bankMapping.amount_mode" class="rounded-md border border-[#E2E8F0] bg-white px-2 py-0.5 text-[11px]">
                            <option value="split">عمودان (مدين / دائن)</option>
                            <option value="single">عمود مبلغ واحد (+/-)</option>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                        <div>
                            <label class="block text-slate-500 mb-0.5">التاريخ (Date)</label>
                            <select x-model="bankMapping.date" class="w-full rounded-md border border-[#E2E8F0] bg-white px-2 py-1">
                                <option value="">—</option>
                                <template x-for="col in (bankInspect?.columns || [])" :key="col.index">
                                    <option :value="col.index" x-text="`${col.letter}: ${col.label}`"></option>
                                </template>
                            </select>
                        </div>
                        <template x-if="bankMapping.amount_mode === 'split'">
                            <div>
                                <label class="block text-slate-500 mb-0.5">مدين / سحب (Debit)</label>
                                <select x-model="bankMapping.debit" class="w-full rounded-md border border-[#E2E8F0] bg-white px-2 py-1">
                                    <option value="">—</option>
                                    <template x-for="col in (bankInspect?.columns || [])" :key="col.index">
                                        <option :value="col.index" x-text="`${col.letter}: ${col.label}`"></option>
                                    </template>
                                </select>
                            </div>
                        </template>
                        <template x-if="bankMapping.amount_mode === 'split'">
                            <div>
                                <label class="block text-slate-500 mb-0.5">دائن / إيداع (Credit)</label>
                                <select x-model="bankMapping.credit" class="w-full rounded-md border border-[#E2E8F0] bg-white px-2 py-1">
                                    <option value="">—</option>
                                    <template x-for="col in (bankInspect?.columns || [])" :key="col.index">
                                        <option :value="col.index" x-text="`${col.letter}: ${col.label}`"></option>
                                    </template>
                                </select>
                            </div>
                        </template>
                        <template x-if="bankMapping.amount_mode === 'single'">
                            <div class="col-span-2">
                                <label class="block text-slate-500 mb-0.5">عمود المبلغ الموحّد (Amount +/-)</label>
                                <select x-model="bankMapping.amount" class="w-full rounded-md border border-[#E2E8F0] bg-white px-2 py-1">
                                    <option value="">—</option>
                                    <template x-for="col in (bankInspect?.columns || [])" :key="col.index">
                                        <option :value="col.index" x-text="`${col.letter}: ${col.label}`"></option>
                                    </template>
                                </select>
                            </div>
                        </template>
                        <div>
                            <label class="block text-slate-500 mb-0.5">الوصف / التفاصيل</label>
                            <select x-model="bankMapping.description" class="w-full rounded-md border border-[#E2E8F0] bg-white px-2 py-1">
                                <option value="">—</option>
                                <template x-for="col in (bankInspect?.columns || [])" :key="col.index">
                                    <option :value="col.index" x-text="`${col.letter}: ${col.label}`"></option>
                                </template>
                            </select>
                        </div>
                        <div>
                            <label class="block text-slate-500 mb-0.5">ملاحظات إضافية</label>
                            <select x-model="bankMapping.notes" class="w-full rounded-md border border-[#E2E8F0] bg-white px-2 py-1">
                                <option value="">—</option>
                                <template x-for="col in (bankInspect?.columns || [])" :key="col.index">
                                    <option :value="col.index" x-text="`${col.letter}: ${col.label}`"></option>
                                </template>
                            </select>
                        </div>
                        <div>
                            <label class="block text-slate-500 mb-0.5">الرصيد (Balance)</label>
                            <select x-model="bankMapping.balance" class="w-full rounded-md border border-[#E2E8F0] bg-white px-2 py-1">
                                <option value="">—</option>
                                <template x-for="col in (bankInspect?.columns || [])" :key="col.index">
                                    <option :value="col.index" x-text="`${col.letter}: ${col.label}`"></option>
                                </template>
                            </select>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2 pt-1 border-t border-slate-200/70">
                        <div>
                            <label class="block text-slate-500 mb-0.5">الرصيد الافتتاحي للبنك (Opening)</label>
                            <input type="number" step="0.01" x-model="bankOpeningOverride" class="w-full rounded-md border border-[#E2E8F0] bg-white px-2 py-1 font-mono text-xs">
                        </div>
                        <div>
                            <label class="block text-slate-500 mb-0.5">الرصيد الختامي للبنك (Closing)</label>
                            <input type="number" step="0.01" x-model="bankEndingOverride" class="w-full rounded-md border border-[#E2E8F0] bg-white px-2 py-1 font-mono text-xs">
                        </div>
                    </div>
                </div>

                {{-- System / ERP Ledger Mapping --}}
                <div x-show="systemInspect" class="space-y-2.5 border border-slate-100 rounded-xl p-3 bg-[#F8FAFC]/60">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-bold text-slate-800" x-text="`أعمدة كشف السيستم ERP (صف الترويسة #${Number(systemMapping.header_row_index) + 1})`"></span>
                        <select x-model="systemMapping.amount_mode" class="rounded-md border border-[#E2E8F0] bg-white px-2 py-0.5 text-[11px]">
                            <option value="split">عمودان (مدين / دائن)</option>
                            <option value="single">عمود مبلغ واحد (+/-)</option>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                        <div>
                            <label class="block text-slate-500 mb-0.5">التاريخ (Date)</label>
                            <select x-model="systemMapping.date" class="w-full rounded-md border border-[#E2E8F0] bg-white px-2 py-1">
                                <option value="">—</option>
                                <template x-for="col in (systemInspect?.columns || [])" :key="col.index">
                                    <option :value="col.index" x-text="`${col.letter}: ${col.label}`"></option>
                                </template>
                            </select>
                        </div>
                        <div>
                            <label class="block text-slate-500 mb-0.5">مدين (إيداع +)</label>
                            <select x-model="systemMapping.debit" class="w-full rounded-md border border-[#E2E8F0] bg-white px-2 py-1">
                                <option value="">—</option>
                                <template x-for="col in (systemInspect?.columns || [])" :key="col.index">
                                    <option :value="col.index" x-text="`${col.letter}: ${col.label}`"></option>
                                </template>
                            </select>
                        </div>
                        <div>
                            <label class="block text-slate-500 mb-0.5">دائن (صرف -)</label>
                            <select x-model="systemMapping.credit" class="w-full rounded-md border border-[#E2E8F0] bg-white px-2 py-1">
                                <option value="">—</option>
                                <template x-for="col in (systemInspect?.columns || [])" :key="col.index">
                                    <option :value="col.index" x-text="`${col.letter}: ${col.label}`"></option>
                                </template>
                            </select>
                        </div>
                        <div>
                            <label class="block text-slate-500 mb-0.5">البيان (Description)</label>
                            <select x-model="systemMapping.description" class="w-full rounded-md border border-[#E2E8F0] bg-white px-2 py-1">
                                <option value="">—</option>
                                <template x-for="col in (systemInspect?.columns || [])" :key="col.index">
                                    <option :value="col.index" x-text="`${col.letter}: ${col.label}`"></option>
                                </template>
                            </select>
                        </div>
                        <div>
                            <label class="block text-slate-500 mb-0.5">المرجع (Reference)</label>
                            <select x-model="systemMapping.reference" class="w-full rounded-md border border-[#E2E8F0] bg-white px-2 py-1">
                                <option value="">—</option>
                                <template x-for="col in (systemInspect?.columns || [])" :key="col.index">
                                    <option :value="col.index" x-text="`${col.letter}: ${col.label}`"></option>
                                </template>
                            </select>
                        </div>
                        <div>
                            <label class="block text-slate-500 mb-0.5">الرصيد (Balance)</label>
                            <select x-model="systemMapping.balance" class="w-full rounded-md border border-[#E2E8F0] bg-white px-2 py-1">
                                <option value="">—</option>
                                <template x-for="col in (systemInspect?.columns || [])" :key="col.index">
                                    <option :value="col.index" x-text="`${col.letter}: ${col.label}`"></option>
                                </template>
                            </select>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2 pt-1 border-t border-slate-200/70">
                        <div>
                            <label class="block text-slate-500 mb-0.5">الرصيد الافتتاحي للسيستم (Opening)</label>
                            <input type="number" step="0.01" x-model="systemOpeningOverride" class="w-full rounded-md border border-[#E2E8F0] bg-white px-2 py-1 font-mono text-xs">
                        </div>
                        <div>
                            <label class="block text-slate-500 mb-0.5">الرصيد الختامي للسيستم (Closing)</label>
                            <input type="number" step="0.01" x-model="systemEndingOverride" class="w-full rounded-md border border-[#E2E8F0] bg-white px-2 py-1 font-mono text-xs">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pt-1 border-t border-slate-100">
            <div class="text-xs text-slate-500">
                <span class="font-medium text-slate-700">قواعد المحرك:</span>
                مطابقة تامة بالأجهزة والمراجع (نفس اليوم) ➔ فارق تسوية (<span class="font-mono">±4</span> أيام) ➔ مطابقة مجمّعة (<span class="font-mono">Batch ±1</span> يوم) ➔ تصنيف الفروقات المحاسبية الخمسة.
            </div>
            <button
                type="button"
                @click="runAnalysis()"
                :disabled="analyzing || !bankFile || !systemFile"
                class="w-full sm:w-auto min-h-[42px] sm:min-h-0 px-5 py-2.5 rounded-xl bg-[#4F46E5] hover:bg-indigo-700 text-white text-xs font-semibold shadow-sm disabled:opacity-45 transition inline-flex items-center justify-center gap-2 shrink-0"
            >
                <svg x-show="analyzing" x-cloak class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4Z"></path>
                </svg>
                <span x-text="analyzing ? 'جارٍ تحليل ومطابقة الكشفين…' : 'بدء التحليل وإعداد مذكرة التسوية'"></span>
            </button>
        </div>
    </div>

    {{-- Analysis Results Workspace --}}
    <template x-if="report">
        <div class="space-y-6">
            {{-- Opening Balance Check Banner --}}
            <div
                :class="report.proof.has_opening_mismatch ? 'bg-amber-50 border-amber-300 text-amber-900' : 'bg-emerald-50 border-emerald-200 text-emerald-900'"
                class="border rounded-xl px-4 py-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 text-xs"
            >
                <div class="flex items-center gap-2 font-semibold">
                    <span x-text="report.proof.has_opening_mismatch ? '⚠ تنبيه فحص الرصيد الافتتاحي:' : '✓ فحص الرصيد الافتتاحي متطابق:'"></span>
                    <span x-show="report.proof.has_opening_mismatch">يوجد فرق بالرصيد الافتتاحي من فترة سابقة بقيمة</span>
                    <span x-show="report.proof.has_opening_mismatch" class="font-mono font-bold px-2 py-0.5 rounded bg-amber-200/70" x-text="`${formatMoney(report.proof.opening_balance_diff)} SAR`"></span>
                    <span x-show="!report.proof.has_opening_mismatch">الرصيد الافتتاحي متساوٍ تماماً بين البنك والدفاتر.</span>
                </div>
                <div class="flex flex-wrap items-center gap-3 text-[11px] opacity-90 tabular-nums">
                    <span>افتتاحي البنك: <strong x-text="formatMoney(report.proof.bank_opening_balance)"></strong></span>
                    <span>افتتاحي أونكس: <strong x-text="formatMoney(report.proof.system_opening_balance)"></strong></span>
                </div>
            </div>

            {{-- Executive KPI Strip --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                <div class="bg-white border border-[#E2E8F0] rounded-xl p-4 shadow-card">
                    <div class="text-xs font-medium text-slate-500">رصيد البنك الختامي</div>
                    <div class="text-xl font-bold text-slate-900 mt-1.5 tabular-nums" x-text="`${formatMoney(report.proof.bank_ending_balance)} SAR`"></div>
                    <div class="text-[11px] text-slate-400 mt-1 tabular-nums" x-text="`${report.stats.bank_rows_count} حركة بنكية`"></div>
                </div>

                <div class="bg-white border border-[#E2E8F0] rounded-xl p-4 shadow-card">
                    <div class="text-xs font-medium text-slate-500">رصيد الدفاتر الختامي (أونكس)</div>
                    <div class="text-xl font-bold text-slate-900 mt-1.5 tabular-nums" x-text="`${formatMoney(report.proof.system_ending_balance)} SAR`"></div>
                    <div class="text-[11px] text-slate-400 mt-1 tabular-nums" x-text="`${report.stats.system_rows_count} حركة دفترية`"></div>
                </div>

                <div class="bg-white border border-indigo-200 rounded-xl p-4 shadow-card bg-indigo-50/20">
                    <div class="text-xs font-medium text-[#4F46E5]">الرصيد المعدّل المطابق</div>
                    <div class="text-xl font-bold text-[#4F46E5] mt-1.5 tabular-nums" x-text="`${formatMoney(report.proof.adjusted_bank_balance)} SAR`"></div>
                    <div class="text-[11px] text-slate-500 mt-1 tabular-nums" x-text="`الدفاتر المعدّل: ${formatMoney(report.proof.adjusted_book_balance)} SAR`"></div>
                </div>

                <div
                    :class="Math.abs(report.proof.net_variance) < 0.01 ? 'bg-emerald-50/60 border-emerald-300' : 'bg-rose-50/70 border-rose-300'"
                    class="border rounded-xl p-4 shadow-card"
                >
                    <div class="text-xs font-medium" :class="Math.abs(report.proof.net_variance) < 0.01 ? 'text-emerald-700' : 'text-rose-700'">
                        صافي الفرق (الفرق غير المفسر)
                    </div>
                    <div
                        class="text-xl font-bold mt-1.5 tabular-nums"
                        :class="Math.abs(report.proof.net_variance) < 0.01 ? 'text-emerald-700' : 'text-rose-700'"
                        x-text="`${formatMoney(report.proof.net_variance)} SAR`"
                    ></div>
                    <div
                        class="text-[11px] font-semibold mt-1"
                        :class="Math.abs(report.proof.net_variance) < 0.01 ? 'text-emerald-600' : 'text-rose-600'"
                        x-text="Math.abs(report.proof.net_variance) < 0.01 ? 'متوازن 100% — الجانبان متطابقان' : 'يوجد فرق يحتاج مراجعة'"
                    ></div>
                </div>
            </div>

            {{-- Formal Two-Sided Bank Reconciliation Statement (Side A vs Side B) --}}
            <div class="bg-white border border-[#E2E8F0] rounded-2xl shadow-card overflow-hidden">
                <div class="px-5 py-3.5 bg-[#F8FAFC] border-b border-[#E2E8F0] flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900">مذكرة التسوية البنكية الرسمية (إثبات التوازن من الجانبين)</h2>
                        <p class="text-[11px] text-slate-500">تُحدَّث الأرقام تلقائياً ولحظياً عند أي ربط يدوي أو فك ربط.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                        <span x-show="(report.meta?.bank_date_swaps_fixed || 0) + (report.meta?.system_date_swaps_fixed || 0) > 0"
                            class="px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 font-semibold tabular-nums"
                            x-text="`تواريخ مصححة: ${(report.meta?.bank_date_swaps_fixed || 0) + (report.meta?.system_date_swaps_fixed || 0)}`"></span>
                        <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 font-medium tabular-nums" x-text="`تامة: ${report.stats.pass1_exact_count}`"></span>
                        <span class="px-2 py-0.5 rounded-md bg-indigo-50 text-[#4F46E5] font-medium tabular-nums" x-text="`±4 أيام: ${report.stats.pass2_tolerance_count}`"></span>
                        <span class="px-2 py-0.5 rounded-md bg-violet-50 text-violet-700 font-medium tabular-nums" x-text="`مجمّعة Batch: ${report.stats.pass3_batch_count}`"></span>
                        <span class="px-2 py-0.5 rounded-md bg-amber-50 text-amber-800 font-medium tabular-nums" x-text="`يدوية: ${manualMatchCount()}`"></span>
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-2 divide-y lg:divide-y-0 lg:divide-x lg:divide-x-reverse divide-[#E2E8F0]">
                    <div class="p-5 space-y-2.5">
                        <div class="text-xs font-bold uppercase tracking-wide text-[#4F46E5] pb-1 border-b border-indigo-100">
                            الجانب (أ) — تسوية رصيد كشف البنك (Adjusted Bank Balance)
                        </div>
                        <div class="flex items-center justify-between text-13 py-1">
                            <span class="text-slate-600">رصيد البنك الختامي كما في الكشف</span>
                            <span class="font-semibold text-slate-900 tabular-nums" x-text="formatMoney(report.proof.bank_ending_balance)"></span>
                        </div>
                        <button type="button" @click="activeTab = 'deposits_in_transit'" class="w-full flex items-center justify-between text-13 py-1 px-2 -mx-2 rounded-lg hover:bg-emerald-50/70 transition text-right">
                            <span class="text-emerald-700">(+) يُضاف: إيداعات بالطريق <span class="text-[11px] text-slate-400" x-text="`(${report.unmatched.deposits_in_transit.length})`"></span></span>
                            <span class="font-semibold text-emerald-700 tabular-nums" x-text="`+${formatMoney(report.proof.deposits_in_transit_total)}`"></span>
                        </button>
                        <button type="button" @click="activeTab = 'outstanding_payments'" class="w-full flex items-center justify-between text-13 py-1 px-2 -mx-2 rounded-lg hover:bg-rose-50/70 transition text-right">
                            <span class="text-rose-700">(-) يُخصم: مدفوعات / سندات صرف لم تُصرف بالبنك <span class="text-[11px] text-slate-400" x-text="`(${report.unmatched.outstanding_payments.length})`"></span></span>
                            <span class="font-semibold text-rose-700 tabular-nums" x-text="`-${formatMoney(report.proof.outstanding_payments_total)}`"></span>
                        </button>
                        <div class="pt-2.5 mt-2 border-t-2 border-indigo-200 flex items-center justify-between text-sm font-bold text-slate-900">
                            <span>= الرصيد البنكي المعدّل (الجانب أ)</span>
                            <span class="text-[#4F46E5] tabular-nums" x-text="`${formatMoney(report.proof.adjusted_bank_balance)} SAR`"></span>
                        </div>
                    </div>

                    <div class="p-5 space-y-2.5">
                        <div class="text-xs font-bold uppercase tracking-wide text-teal-700 pb-1 border-b border-teal-100">
                            الجانب (ب) — تسوية رصيد الدفاتر / أونكس (Adjusted Book Balance)
                        </div>
                        <div class="flex items-center justify-between text-13 py-1">
                            <span class="text-slate-600">رصيد الدفاتر الختامي كما في أونكس</span>
                            <span class="font-semibold text-slate-900 tabular-nums" x-text="formatMoney(report.proof.system_ending_balance)"></span>
                        </div>
                        <button type="button" @click="activeTab = 'unrecorded_bank_credits'" class="w-full flex items-center justify-between text-13 py-1 px-2 -mx-2 rounded-lg hover:bg-emerald-50/70 transition text-right">
                            <span class="text-emerald-700">(+) يُضاف: إيداعات وتحويلات واردة غير مسجلة <span class="text-[11px] text-slate-400" x-text="`(${report.unmatched.unrecorded_bank_credits.length})`"></span></span>
                            <span class="font-semibold text-emerald-700 tabular-nums" x-text="`+${formatMoney(report.proof.unrecorded_bank_credits_total)}`"></span>
                        </button>
                        <button type="button" @click="activeTab = 'unrecorded_bank_fees'" class="w-full flex items-center justify-between text-13 py-1 px-2 -mx-2 rounded-lg hover:bg-amber-50/70 transition text-right">
                            <span class="text-amber-700">(-) يُخصم: عمولات ورسوم بنكية غير مسجلة بالدفاتر <span class="text-[11px] text-slate-400" x-text="`(${report.unmatched.unrecorded_bank_fees.length})`"></span></span>
                            <span class="font-semibold text-amber-700 tabular-nums" x-text="`-${formatMoney(report.proof.unrecorded_bank_fees_total)}`"></span>
                        </button>
                        <button type="button" @click="activeTab = 'unrecorded_bank_debits'" class="w-full flex items-center justify-between text-13 py-1 px-2 -mx-2 rounded-lg hover:bg-rose-50/70 transition text-right">
                            <span class="text-rose-700">(-) يُخصم: تحويلات ومصروفات بنكية أخرى غير مسجلة <span class="text-[11px] text-slate-400" x-text="`(${report.unmatched.unrecorded_bank_debits.length})`"></span></span>
                            <span class="font-semibold text-rose-700 tabular-nums" x-text="`-${formatMoney(report.proof.unrecorded_bank_debits_total)}`"></span>
                        </button>
                        <div class="pt-2.5 mt-2 border-t-2 border-teal-200 flex items-center justify-between text-sm font-bold text-slate-900">
                            <span>= الرصيد الدفتري المعدّل (الجانب ب)</span>
                            <span class="text-teal-700 tabular-nums" x-text="`${formatMoney(report.proof.adjusted_book_balance)} SAR`"></span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Shared Smart Subset-Sum Suggester Banner & Sticky Manual Pairing + Audit Note Dock --}}
            @include('tools.partials.reconciliation-pairing-dock', ['leftLabel' => 'السيستم (أونكس)', 'rightLabel' => 'البنك (الراجحي)'])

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

                {{-- Search & Date Filters Toolbar --}}
                <div class="px-4 py-3 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center gap-2.5 bg-white">
                    <div class="relative flex-1 min-w-0">
                        <input
                            type="text"
                            x-model="searchQuery"
                            placeholder="بحث بالبيان، رقم المستند، رقم الجهاز (8 أرقام)، ملاحظة التسوية، أو المبلغ…"
                            class="w-full text-base sm:text-xs rounded-lg border border-[#E2E8F0] px-3 py-2 outline-none focus:border-[#4F46E5]"
                        >
                    </div>
                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <input type="date" x-model="dateFrom" aria-label="من تاريخ"
                            class="text-base sm:text-xs rounded-lg border border-[#E2E8F0] px-2.5 py-1.5 outline-none focus:border-[#4F46E5]">
                        <span class="text-xs text-slate-400">إلى</span>
                        <input type="date" x-model="dateTo" aria-label="إلى تاريخ"
                            class="text-base sm:text-xs rounded-lg border border-[#E2E8F0] px-2.5 py-1.5 outline-none focus:border-[#4F46E5]">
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
                            <button type="button" @click="manualDirection = 'inflow'" :class="manualDirection === 'inflow' ? 'bg-white text-emerald-700 font-semibold shadow-sm' : 'text-slate-600'" class="px-2.5 py-1 rounded-md">إيداعات (+)</button>
                            <button type="button" @click="manualDirection = 'outflow'" :class="manualDirection === 'outflow' ? 'bg-white text-rose-700 font-semibold shadow-sm' : 'text-slate-600'" class="px-2.5 py-1 rounded-md">مصروفات (-)</button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                        {{-- Unmatched System Column --}}
                        <div class="border border-[#E2E8F0] rounded-xl overflow-hidden">
                            <div class="px-3.5 py-2.5 bg-slate-50 border-b border-[#E2E8F0] flex items-center justify-between text-xs font-semibold text-slate-800">
                                <span>حركات السيستم غير المطابقة (أونكس)</span>
                                <span class="text-slate-500 tabular-nums" x-text="`عرض ${filteredLeftUnmatched().length} من ${rawLeftUnmatched().length}`"></span>
                            </div>
                            <div class="max-h-[420px] overflow-y-auto divide-y divide-slate-100">
                                <template x-for="row in filteredLeftUnmatched()" :key="row.id">
                                    <label
                                        :class="isSuggestedRow('left', row.id) ? 'bg-emerald-50/70 ring-2 ring-inset ring-emerald-400/80 animate-pulse' : (selectedLeftIds.includes(row.id) ? 'bg-indigo-50/70' : 'hover:bg-indigo-50/30')"
                                        class="flex items-start gap-2.5 px-3.5 py-2.5 cursor-pointer transition text-xs"
                                    >
                                        <input type="checkbox" :checked="selectedLeftIds.includes(row.id)" @change="toggleSelection('left', row.id)" class="mt-0.5 rounded border-slate-300 text-[#4F46E5] focus:ring-[#4F46E5]">
                                        <div class="min-w-0 flex-1 space-y-0.5">
                                            <div class="flex items-center justify-between gap-2">
                                                <div class="flex items-center gap-1.5">
                                                    <span class="font-mono text-[11px] text-slate-500" x-text="row.date"></span>
                                                    <span x-show="isSuggestedRow('left', row.id)" class="px-1.5 py-0.5 rounded bg-emerald-600 text-white text-[10px] font-bold">✨ مقترح</span>
                                                </div>
                                                <span class="font-bold tabular-nums" :class="row.direction === 'inflow' ? 'text-emerald-700' : 'text-rose-700'" x-text="`${row.direction === 'inflow' ? '+' : '-'}${formatMoney(row.amount)}`"></span>
                                            </div>
                                            <div class="font-medium text-slate-800 truncate" x-text="row.description || '—'"></div>
                                            <div class="text-[11px] text-slate-400" x-text="`${row.doc_type || ''} ${row.doc_number || ''}`"></div>
                                        </div>
                                    </label>
                                </template>
                                <div x-show="filteredLeftUnmatched().length === 0" class="px-4 py-8 text-center text-xs text-slate-400">
                                    لا توجد حركات دفترية غير مطابقة ضمن الفلتر الحالي.
                                </div>
                            </div>
                        </div>

                        {{-- Unmatched Bank Column --}}
                        <div class="border border-[#E2E8F0] rounded-xl overflow-hidden">
                            <div class="px-3.5 py-2.5 bg-slate-50 border-b border-[#E2E8F0] flex items-center justify-between text-xs font-semibold text-slate-800">
                                <span>حركات البنك غير المطابقة (الراجحي)</span>
                                <span class="text-slate-500 tabular-nums" x-text="`عرض ${filteredRightUnmatched().length} من ${rawRightUnmatched().length}`"></span>
                            </div>
                            <div class="max-h-[420px] overflow-y-auto divide-y divide-slate-100">
                                <template x-for="row in filteredRightUnmatched()" :key="row.id">
                                    <label
                                        :class="isSuggestedRow('right', row.id) ? 'bg-emerald-50/70 ring-2 ring-inset ring-emerald-400/80 animate-pulse' : (selectedRightIds.includes(row.id) ? 'bg-indigo-50/70' : 'hover:bg-indigo-50/30')"
                                        class="flex items-start gap-2.5 px-3.5 py-2.5 cursor-pointer transition text-xs"
                                    >
                                        <input type="checkbox" :checked="selectedRightIds.includes(row.id)" @change="toggleSelection('right', row.id)" class="mt-0.5 rounded border-slate-300 text-[#4F46E5] focus:ring-[#4F46E5]">
                                        <div class="min-w-0 flex-1 space-y-0.5">
                                            <div class="flex items-center justify-between gap-2">
                                                <div class="flex items-center gap-1.5">
                                                    <span class="font-mono text-[11px] text-slate-500" x-text="row.date"></span>
                                                    <span x-show="isSuggestedRow('right', row.id)" class="px-1.5 py-0.5 rounded bg-emerald-600 text-white text-[10px] font-bold">✨ مقترح</span>
                                                </div>
                                                <span class="font-bold tabular-nums" :class="row.direction === 'inflow' ? 'text-emerald-700' : 'text-rose-700'" x-text="`${row.direction === 'inflow' ? '+' : '-'}${formatMoney(row.amount)}`"></span>
                                            </div>
                                            <div class="font-medium text-slate-800 truncate" x-text="row.type || '—'"></div>
                                            <div class="text-[11px] text-slate-400 truncate" x-text="row.notes || '—'"></div>
                                        </div>
                                    </label>
                                </template>
                                <div x-show="filteredRightUnmatched().length === 0" class="px-4 py-8 text-center text-xs text-slate-400">
                                    لا توجد حركات بنكية غير مطابقة ضمن الفلتر الحالي.
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- TABS 1 & 2: System Unmatched Buckets --}}
                <div x-show="activeTab === 'deposits_in_transit' || activeTab === 'outstanding_payments'" class="overflow-x-auto">
                    <table class="min-w-full text-xs text-right">
                        <thead class="bg-[#F8FAFC] text-slate-500 border-b border-[#E2E8F0]">
                            <tr>
                                <th class="px-3 py-2.5 w-9 text-center">ربط</th>
                                <th class="px-3 py-2.5">التاريخ</th>
                                <th class="px-3 py-2.5">نوع المستند</th>
                                <th class="px-3 py-2.5">رقم المستند</th>
                                <th class="px-3 py-2.5">البيان</th>
                                <th class="px-3 py-2.5">المرجع</th>
                                <th class="px-3 py-2.5 text-left">المبلغ (SAR)</th>
                                <th class="px-3 py-2.5 text-center">إجراء</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template x-for="row in filteredBucket(activeTab)" :key="row.id">
                                <tr :class="isSuggestedRow('left', row.id) ? 'bg-emerald-50/70 ring-1 ring-inset ring-emerald-400' : 'hover:bg-slate-50/80'" class="transition">
                                    <td class="px-3 py-2.5 text-center">
                                        <input type="checkbox" :checked="selectedLeftIds.includes(row.id)" @change="toggleSelection('left', row.id)" class="rounded border-slate-300 text-[#4F46E5]">
                                    </td>
                                    <td class="px-3 py-2.5 font-mono text-slate-600 whitespace-nowrap" x-text="row.date"></td>
                                    <td class="px-3 py-2.5 text-slate-700 whitespace-nowrap" x-text="row.doc_type || '—'"></td>
                                    <td class="px-3 py-2.5 font-mono text-slate-600 whitespace-nowrap" x-text="row.doc_number || '—'"></td>
                                    <td class="px-3 py-2.5 text-slate-800 max-w-md" x-text="row.description || '—'"></td>
                                    <td class="px-3 py-2.5 font-mono text-slate-500" x-text="row.reference || '—'"></td>
                                    <td class="px-3 py-2.5 text-left font-bold tabular-nums whitespace-nowrap"
                                        :class="activeTab === 'deposits_in_transit' ? 'text-emerald-700' : 'text-rose-700'"
                                        x-text="formatMoney(row.amount)"></td>
                                    <td class="px-3 py-2.5 text-center whitespace-nowrap">
                                        <button type="button" @click="pushUnmatchedToTask(row, activeTab)"
                                            class="px-2 py-1 rounded-md border border-[#E2E8F0] hover:border-[#4F46E5] hover:text-[#4F46E5] text-[11px] font-medium text-slate-600 transition">
                                            + مهمة
                                        </button>
                                    </td>
                                </tr>
                            </template>
                            <tr x-show="filteredBucket(activeTab).length === 0">
                                <td colspan="8" class="px-4 py-10 text-center text-slate-400">لا توجد حركات غير مطابقة في هذا التصنيف.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                {{-- TABS 3, 4 & 5: Bank Unmatched Buckets --}}
                <div x-show="activeTab === 'unrecorded_bank_fees' || activeTab === 'unrecorded_bank_debits' || activeTab === 'unrecorded_bank_credits'" class="overflow-x-auto">
                    <table class="min-w-full text-xs text-right">
                        <thead class="bg-[#F8FAFC] text-slate-500 border-b border-[#E2E8F0]">
                            <tr>
                                <th class="px-3 py-2.5 w-9 text-center">ربط</th>
                                <th class="px-3 py-2.5">التاريخ</th>
                                <th class="px-3 py-2.5">نوع العملية</th>
                                <th class="px-3 py-2.5">التفاصيل / الملاحظات</th>
                                <th class="px-3 py-2.5">رقم الجهاز</th>
                                <th class="px-3 py-2.5">مركز التكلفة</th>
                                <th class="px-3 py-2.5 text-left">المبلغ (SAR)</th>
                                <th class="px-3 py-2.5 text-center">إجراء</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template x-for="row in filteredBucket(activeTab)" :key="row.id">
                                <tr :class="isSuggestedRow('right', row.id) ? 'bg-emerald-50/70 ring-1 ring-inset ring-emerald-400' : 'hover:bg-slate-50/80'" class="transition">
                                    <td class="px-3 py-2.5 text-center">
                                        <input type="checkbox" :checked="selectedRightIds.includes(row.id)" @change="toggleSelection('right', row.id)" class="rounded border-slate-300 text-[#4F46E5]">
                                    </td>
                                    <td class="px-3 py-2.5 font-mono text-slate-600 whitespace-nowrap" x-text="row.date"></td>
                                    <td class="px-3 py-2.5 font-medium text-slate-800 whitespace-nowrap" x-text="row.type || '—'"></td>
                                    <td class="px-3 py-2.5 text-slate-600 max-w-md" x-text="row.notes || '—'"></td>
                                    <td class="px-3 py-2.5 font-mono text-slate-600 whitespace-nowrap" x-text="row.device_number || '—'"></td>
                                    <td class="px-3 py-2.5 whitespace-nowrap">
                                        <span x-show="row.cost_center" class="px-2 py-0.5 rounded-md bg-indigo-50 text-[#4F46E5] font-mono font-semibold text-[11px]" x-text="row.cost_center"></span>
                                        <span x-show="!row.cost_center" class="text-slate-400">—</span>
                                    </td>
                                    <td class="px-3 py-2.5 text-left font-bold tabular-nums whitespace-nowrap"
                                        :class="activeTab === 'unrecorded_bank_credits' ? 'text-emerald-700' : (activeTab === 'unrecorded_bank_fees' ? 'text-amber-700' : 'text-rose-700')"
                                        x-text="formatMoney(row.amount)"></td>
                                    <td class="px-3 py-2.5 text-center whitespace-nowrap">
                                        <button type="button" @click="pushUnmatchedToTask(row, activeTab)"
                                            class="px-2 py-1 rounded-md border border-[#E2E8F0] hover:border-[#4F46E5] hover:text-[#4F46E5] text-[11px] font-medium text-slate-600 transition">
                                            + مهمة
                                        </button>
                                    </td>
                                </tr>
                            </template>
                            <tr x-show="filteredBucket(activeTab).length === 0">
                                <td colspan="8" class="px-4 py-10 text-center text-slate-400">لا توجد حركات غير مطابقة في هذا التصنيف.</td>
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
                                <th class="px-3 py-2.5">الاتجاه</th>
                                <th class="px-3 py-2.5">حركة السيستم (أونكس)</th>
                                <th class="px-3 py-2.5">حركة البنك (الراجحي)</th>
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
                                    <td class="px-3 py-2.5 whitespace-nowrap">
                                        <span class="font-semibold" :class="grp.direction === 'inflow' ? 'text-emerald-700' : 'text-rose-700'"
                                            x-text="grp.direction === 'inflow' ? 'إيداع (+)' : 'صرف (-)'"></span>
                                    </td>
                                    <td class="px-3 py-2.5 space-y-1">
                                        <template x-for="sr in grp.system_rows" :key="sr.id">
                                            <div>
                                                <span class="font-mono text-[11px] text-slate-500" x-text="sr.date"></span>
                                                <span class="text-slate-800 font-medium" x-text="sr.description || sr.doc_number"></span>
                                            </div>
                                        </template>
                                    </td>
                                    <td class="px-3 py-2.5 space-y-1">
                                        <template x-for="br in grp.bank_rows" :key="br.id">
                                            <div>
                                                <span class="font-mono text-[11px] text-slate-500" x-text="br.date"></span>
                                                <span class="text-slate-700 font-medium" x-text="br.type"></span>
                                                <span class="text-slate-400" x-text="br.notes ? `— ${br.notes}` : ''"></span>
                                                <span x-show="grp.bank_rows.length > 1" class="font-mono text-[10px] text-indigo-600" x-text="`(${formatMoney(br.amount)})`"></span>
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
                                <td colspan="7" class="px-4 py-10 text-center text-slate-400">لا توجد حركات مطابقة ضمن الفلتر الحالي.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </template>
</div>
@endsection
