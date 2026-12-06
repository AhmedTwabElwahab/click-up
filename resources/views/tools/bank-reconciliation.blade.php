@extends('tools.layout')

@section('title', 'Bank Reconciliation · مذكرة التسوية البنكية — Tools')
@section('tool_crumb', 'Bank Reconciliation')

@section('tool_content')
<div dir="rtl" x-data="bankReconciliationTool()" class="space-y-6">
    {{-- Page Header & Export Actions --}}
    <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-xl sm:text-2xl font-semibold tracking-tight text-slate-900">مذكرة التسوية البنكية · Bank Reconciliation</h1>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-indigo-50 text-[#4F46E5] border border-indigo-200">
                    4-Pass CPA Engine
                </span>
            </div>
            <p class="text-13 text-slate-500 mt-1">
                مطابقة محاسبية آلية بين دفتر أستاذ أونكس (Onyx ERP) وكشف حساب مصرف الراجحي (الشهري <span class="font-mono">.xlsx</span> أو اليومي <span class="font-mono">.xls</span>) مع إثبات التوازن من الجانبين والربط اليدوي وتصدير قيود التسوية.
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
                :disabled="exportingOnyx || (report?.unmatched?.unrecorded_bank_fees?.length || 0) === 0"
                class="w-full sm:w-auto min-h-[40px] sm:min-h-0 px-3.5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold shadow-sm disabled:opacity-50 transition inline-flex items-center justify-center gap-1.5"
            >
                <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                </svg>
                <span x-text="exportingOnyx ? 'جارٍ التوليد…' : `تصدير قيود التسوية لأونكس (${report?.unmatched?.unrecorded_bank_fees?.length || 0}) (.xlsx)`"></span>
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
            {{-- Uploader 1: Al Rajhi Bank Statement --}}
            <div
                @dragover.prevent="bankDragging = true"
                @dragleave.prevent="bankDragging = false"
                @drop.prevent="bankDragging = false; setFile('bank', $event.dataTransfer?.files?.[0])"
                :class="bankDragging ? 'border-[#4F46E5] bg-indigo-50/50' : (bankFile ? 'border-emerald-300 bg-emerald-50/30' : 'border-dashed border-slate-300 bg-[#F8FAFC] hover:border-indigo-300')"
                class="rounded-xl border-2 p-4 sm:p-5 transition flex flex-col justify-between gap-3"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="space-y-1 min-w-0">
                        <div class="flex items-center gap-2">
                            <span class="w-7 h-7 rounded-lg bg-indigo-100 text-[#4F46E5] inline-flex items-center justify-center text-xs font-bold shrink-0">1</span>
                            <h2 class="text-sm font-semibold text-slate-900">كشف حساب البنك (مصرف الراجحي)</h2>
                        </div>
                        <p class="text-xs text-slate-500">يدعم الكشف الشهري (<span class="font-mono">.xlsx</span> — عمودا تفاصيل العملية) والكشف اليومي (<span class="font-mono">.xls</span> — ملاحظات والتفاصيل).</p>
                    </div>
                    <span x-show="report?.meta?.bank_format_label" x-cloak
                        class="px-2 py-0.5 rounded-md bg-indigo-50 text-[#4F46E5] border border-indigo-200 text-[11px] font-medium shrink-0"
                        x-text="report?.meta?.bank_format_label"></span>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                    <input x-ref="bankInput" type="file" accept=".xlsx,.xls" class="hidden" @change="setFile('bank', $event.target.files?.[0])">

                    <div class="min-w-0 flex-1">
                        <template x-if="bankFile">
                            <div class="flex items-center gap-2 text-xs text-emerald-700 font-medium">
                                <span class="truncate" x-text="bankFile.name"></span>
                                <span class="text-slate-400 shrink-0" x-text="`(${formatBytes(bankFile.size)})`"></span>
                            </div>
                        </template>
                        <template x-if="!bankFile">
                            <span class="text-xs text-slate-400">اسحب الملف هنا أو اضغط للاختيار</span>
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

            {{-- Uploader 2: Onyx ERP System Ledger --}}
            <div
                @dragover.prevent="systemDragging = true"
                @dragleave.prevent="systemDragging = false"
                @drop.prevent="systemDragging = false; setFile('system', $event.dataTransfer?.files?.[0])"
                :class="systemDragging ? 'border-[#4F46E5] bg-indigo-50/50' : (systemFile ? 'border-emerald-300 bg-emerald-50/30' : 'border-dashed border-slate-300 bg-[#F8FAFC] hover:border-indigo-300')"
                class="rounded-xl border-2 p-4 sm:p-5 transition flex flex-col justify-between gap-3"
            >
                <div class="space-y-1">
                    <div class="flex items-center gap-2">
                        <span class="w-7 h-7 rounded-lg bg-slate-900 text-white inline-flex items-center justify-center text-xs font-bold shrink-0">2</span>
                        <h2 class="text-sm font-semibold text-slate-900">كشف حساب السيستم — أونكس (Onyx ERP)</h2>
                    </div>
                    <p class="text-xs text-slate-500">كشف الحساب التفصيلي المحتوي على (التاريخ، نوع المستند، رقم المستند، البيان، رقم المرجع، مدين، دائن).</p>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                    <input x-ref="systemInput" type="file" accept=".xlsx,.xls" class="hidden" @change="setFile('system', $event.target.files?.[0])">

                    <div class="min-w-0 flex-1">
                        <template x-if="systemFile">
                            <div class="flex items-center gap-2 text-xs text-emerald-700 font-medium">
                                <span class="truncate" x-text="systemFile.name"></span>
                                <span class="text-slate-400 shrink-0" x-text="`(${formatBytes(systemFile.size)})`"></span>
                            </div>
                        </template>
                        <template x-if="!systemFile">
                            <span class="text-xs text-slate-400">اسحب الملف هنا أو اضغط للاختيار</span>
                        </template>
                    </div>

                    <div class="flex items-center gap-1.5 shrink-0">
                        <button type="button" @click="$refs.systemInput.click()"
                            class="px-3 py-1.5 rounded-lg border border-[#E2E8F0] bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition">
                            <span x-text="systemFile ? 'تغيير الملف' : 'اختيار كشف أونكس'"></span>
                        </button>
                        <button x-show="systemFile" x-cloak type="button" @click="clearFile('system')"
                            class="px-2 py-1.5 rounded-lg text-xs text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition">✕</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pt-1 border-t border-slate-100">
            <div class="text-xs text-slate-500">
                <span class="font-medium text-slate-700">قواعد المحرك:</span>
                مطابقة تامة (نفس اليوم) ➔ فارق تسوية (<span class="font-mono">±3</span> أيام) ➔ مطابقة مجمّعة (<span class="font-mono">Batch ±1</span> يوم) ➔ تصنيف الفروقات المحاسبية الخمسة.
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
                        <p class="text-[11px] text-slate-500">تُحدَّث الأرقام تلقائياً ولحظياً عند إجراء أي مطابقة يدوية في الجدول أدناه.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                        <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 font-medium tabular-nums" x-text="`تامة: ${report.stats.pass1_exact_count}`"></span>
                        <span class="px-2 py-0.5 rounded-md bg-indigo-50 text-[#4F46E5] font-medium tabular-nums" x-text="`±3 أيام: ${report.stats.pass2_tolerance_count}`"></span>
                        <span class="px-2 py-0.5 rounded-md bg-violet-50 text-violet-700 font-medium tabular-nums" x-text="`مجمّعة Batch: ${report.stats.pass3_batch_count}`"></span>
                        <span class="px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 font-medium tabular-nums" x-text="`يدوية: ${manualMatchCount()}`"></span>
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-2 divide-y lg:divide-y-0 lg:divide-x lg:divide-x-reverse divide-[#E2E8F0]">
                    {{-- Side A: Bank Side --}}
                    <div class="p-5 space-y-2.5">
                        <div class="text-xs font-bold uppercase tracking-wide text-[#4F46E5] pb-1 border-b border-indigo-100">
                            الجانب (أ) — تسوية رصيد كشف البنك (Adjusted Bank Balance)
                        </div>
                        <div class="flex items-center justify-between text-13 py-1">
                            <span class="text-slate-600">رصيد البنك الختامي كما في الكشف</span>
                            <span class="font-semibold text-slate-900 tabular-nums" x-text="formatMoney(report.proof.bank_ending_balance)"></span>
                        </div>
                        <button type="button" @click="activeTab = 'deposits_in_transit'" class="w-full flex items-center justify-between text-13 py-1 px-2 -mx-2 rounded-lg hover:bg-emerald-50/70 transition text-right">
                            <span class="text-emerald-700">
                                (+) يُضاف: إيداعات بالطريق
                                <span class="text-[11px] text-slate-400" x-text="`(${report.unmatched.deposits_in_transit.length})`"></span>
                            </span>
                            <span class="font-semibold text-emerald-700 tabular-nums" x-text="`+${formatMoney(report.proof.deposits_in_transit_total)}`"></span>
                        </button>
                        <button type="button" @click="activeTab = 'outstanding_payments'" class="w-full flex items-center justify-between text-13 py-1 px-2 -mx-2 rounded-lg hover:bg-rose-50/70 transition text-right">
                            <span class="text-rose-700">
                                (-) يُخصم: مدفوعات / سندات صرف لم تُصرف بالبنك
                                <span class="text-[11px] text-slate-400" x-text="`(${report.unmatched.outstanding_payments.length})`"></span>
                            </span>
                            <span class="font-semibold text-rose-700 tabular-nums" x-text="`-${formatMoney(report.proof.outstanding_payments_total)}`"></span>
                        </button>
                        <div class="pt-2.5 mt-2 border-t-2 border-indigo-200 flex items-center justify-between text-sm font-bold text-slate-900">
                            <span>= الرصيد البنكي المعدّل (الجانب أ)</span>
                            <span class="text-[#4F46E5] tabular-nums" x-text="`${formatMoney(report.proof.adjusted_bank_balance)} SAR`"></span>
                        </div>
                    </div>

                    {{-- Side B: Book Side (Onyx) --}}
                    <div class="p-5 space-y-2.5">
                        <div class="text-xs font-bold uppercase tracking-wide text-teal-700 pb-1 border-b border-teal-100">
                            الجانب (ب) — تسوية رصيد الدفاتر / أونكس (Adjusted Book Balance)
                        </div>
                        <div class="flex items-center justify-between text-13 py-1">
                            <span class="text-slate-600">رصيد الدفاتر الختامي كما في أونكس</span>
                            <span class="font-semibold text-slate-900 tabular-nums" x-text="formatMoney(report.proof.system_ending_balance)"></span>
                        </div>
                        <button type="button" @click="activeTab = 'unrecorded_bank_credits'" class="w-full flex items-center justify-between text-13 py-1 px-2 -mx-2 rounded-lg hover:bg-emerald-50/70 transition text-right">
                            <span class="text-emerald-700">
                                (+) يُضاف: إيداعات وتحويلات واردة غير مسجلة
                                <span class="text-[11px] text-slate-400" x-text="`(${report.unmatched.unrecorded_bank_credits.length})`"></span>
                            </span>
                            <span class="font-semibold text-emerald-700 tabular-nums" x-text="`+${formatMoney(report.proof.unrecorded_bank_credits_total)}`"></span>
                        </button>
                        <button type="button" @click="activeTab = 'unrecorded_bank_fees'" class="w-full flex items-center justify-between text-13 py-1 px-2 -mx-2 rounded-lg hover:bg-amber-50/70 transition text-right">
                            <span class="text-amber-700">
                                (-) يُخصم: عمولات ورسوم بنكية غير مسجلة بالدفاتر
                                <span class="text-[11px] text-slate-400" x-text="`(${report.unmatched.unrecorded_bank_fees.length})`"></span>
                            </span>
                            <span class="font-semibold text-amber-700 tabular-nums" x-text="`-${formatMoney(report.proof.unrecorded_bank_fees_total)}`"></span>
                        </button>
                        <button type="button" @click="activeTab = 'unrecorded_bank_debits'" class="w-full flex items-center justify-between text-13 py-1 px-2 -mx-2 rounded-lg hover:bg-rose-50/70 transition text-right">
                            <span class="text-rose-700">
                                (-) يُخصم: تحويلات ومصروفات بنكية أخرى غير مسجلة
                                <span class="text-[11px] text-slate-400" x-text="`(${report.unmatched.unrecorded_bank_debits.length})`"></span>
                            </span>
                            <span class="font-semibold text-rose-700 tabular-nums" x-text="`-${formatMoney(report.proof.unrecorded_bank_debits_total)}`"></span>
                        </button>
                        <div class="pt-2.5 mt-2 border-t-2 border-teal-200 flex items-center justify-between text-sm font-bold text-slate-900">
                            <span>= الرصيد الدفتري المعدّل (الجانب ب)</span>
                            <span class="text-teal-700 tabular-nums" x-text="`${formatMoney(report.proof.adjusted_book_balance)} SAR`"></span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Sticky Interactive Manual Pairing Dock --}}
            <div
                x-show="selectedSystemIds.length > 0 || selectedBankIds.length > 0"
                x-cloak
                x-transition
                class="sticky top-16 z-20 bg-slate-900 text-white rounded-xl px-4 py-3 shadow-modal flex flex-col md:flex-row md:items-center md:justify-between gap-3"
            >
                <div class="flex flex-wrap items-center gap-3 text-xs">
                    <span class="font-semibold text-indigo-300">الربط اليدوي التفاعلي:</span>
                    <span class="px-2.5 py-1 rounded-lg bg-slate-800 tabular-nums">
                        السيستم: <strong x-text="selectedSystemIds.length"></strong> (<span x-text="formatMoney(selectedSystemTotal())"></span> SAR)
                    </span>
                    <span class="px-2.5 py-1 rounded-lg bg-slate-800 tabular-nums">
                        البنك: <strong x-text="selectedBankIds.length"></strong> (<span x-text="formatMoney(selectedBankTotal())"></span> SAR)
                    </span>
                    <span
                        class="px-2.5 py-1 rounded-lg font-bold tabular-nums"
                        :class="Math.abs(selectedPairingDiff()) < 0.01 && selectedSystemIds.length > 0 && selectedBankIds.length > 0 ? 'bg-emerald-600 text-white' : 'bg-amber-500/20 text-amber-300'"
                        x-text="`الفرق: ${formatMoney(selectedPairingDiff())} SAR`"
                    ></span>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <button
                        type="button"
                        @click="clearManualSelection()"
                        class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-xs text-slate-300 transition"
                    >
                        إلغاء التحديد
                    </button>
                    <button
                        type="button"
                        @click="confirmManualPair()"
                        :disabled="selectedSystemIds.length === 0 || selectedBankIds.length === 0"
                        class="px-4 py-1.5 rounded-lg bg-[#4F46E5] hover:bg-indigo-500 text-white text-xs font-semibold disabled:opacity-40 transition"
                    >
                        ربط يدوي وإعادة الحساب
                    </button>
                </div>
            </div>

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

                {{-- Search & Date Filters Toolbar --}}
                <div class="px-4 py-3 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center gap-2.5 bg-white">
                    <div class="relative flex-1 min-w-0">
                        <input
                            type="text"
                            x-model="searchQuery"
                            placeholder="بحث بالبيان، رقم المستند، رقم الجهاز (8 أرقام)، النوع، أو المبلغ…"
                            class="w-full text-base sm:text-xs rounded-lg border border-[#E2E8F0] px-3 py-2 outline-none focus:border-[#4F46E5]"
                        >
                    </div>
                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <input type="date" x-model="dateFrom" aria-label="من تاريخ"
                            class="text-base sm:text-xs rounded-lg border border-[#E2E8F0] px-2.5 py-1.5 outline-none focus:border-[#4F46E5]">
                        <span class="text-xs text-slate-400">إلى</span>
                        <input type="date" x-model="dateTo" aria-label="إلى تاريخ"
                            class="text-base sm:text-xs rounded-lg border border-[#E2E8F0] px-2.5 py-1.5 outline-none focus:border-[#4F46E5]">
                        <button x-show="searchQuery || dateFrom || dateTo" x-cloak type="button"
                            @click="searchQuery = ''; dateFrom = ''; dateTo = ''"
                            class="px-2.5 py-1.5 rounded-lg border border-[#E2E8F0] text-xs text-slate-500 hover:bg-slate-50">
                            مسح الفلتر
                        </button>
                    </div>
                </div>

                {{-- TAB 0: Side-by-Side Manual Pairing Workbench --}}
                <div x-show="activeTab === 'manual_workbench'" class="p-4 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-xs text-slate-500">
                            اختر حركة أو أكثر من <strong class="text-slate-800">السيستم</strong> وما يقابلها من <strong class="text-slate-800">البنك</strong> ثم اضغط <span class="text-[#4F46E5] font-semibold">ربط يدوي وإعادة الحساب</span>.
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
                                <span class="text-slate-500 tabular-nums" x-text="`${filteredAllUnmatchedSystem().length} حركة`"></span>
                            </div>
                            <div class="max-h-[420px] overflow-y-auto divide-y divide-slate-100">
                                <template x-for="row in filteredAllUnmatchedSystem()" :key="row.id">
                                    <label class="flex items-start gap-2.5 px-3.5 py-2.5 hover:bg-indigo-50/40 cursor-pointer transition text-xs">
                                        <input type="checkbox" :checked="selectedSystemIds.includes(row.id)" @change="toggleSystemSelection(row.id)" class="mt-0.5 rounded border-slate-300 text-[#4F46E5] focus:ring-[#4F46E5]">
                                        <div class="min-w-0 flex-1 space-y-0.5">
                                            <div class="flex items-center justify-between gap-2">
                                                <span class="font-mono text-[11px] text-slate-500" x-text="row.date"></span>
                                                <span class="font-bold tabular-nums" :class="row.direction === 'inflow' ? 'text-emerald-700' : 'text-rose-700'" x-text="`${row.direction === 'inflow' ? '+' : '-'}${formatMoney(row.amount)}`"></span>
                                            </div>
                                            <div class="font-medium text-slate-800 truncate" x-text="row.description || '—'"></div>
                                            <div class="text-[11px] text-slate-400" x-text="`${row.doc_type || ''} ${row.doc_number || ''}`"></div>
                                        </div>
                                    </label>
                                </template>
                                <div x-show="filteredAllUnmatchedSystem().length === 0" class="px-4 py-8 text-center text-xs text-slate-400">
                                    لا توجد حركات دفترية غير مطابقة ضمن الفلتر الحالي.
                                </div>
                            </div>
                        </div>

                        {{-- Unmatched Bank Column --}}
                        <div class="border border-[#E2E8F0] rounded-xl overflow-hidden">
                            <div class="px-3.5 py-2.5 bg-slate-50 border-b border-[#E2E8F0] flex items-center justify-between text-xs font-semibold text-slate-800">
                                <span>حركات البنك غير المطابقة (الراجحي)</span>
                                <span class="text-slate-500 tabular-nums" x-text="`${filteredAllUnmatchedBank().length} حركة`"></span>
                            </div>
                            <div class="max-h-[420px] overflow-y-auto divide-y divide-slate-100">
                                <template x-for="row in filteredAllUnmatchedBank()" :key="row.id">
                                    <label class="flex items-start gap-2.5 px-3.5 py-2.5 hover:bg-indigo-50/40 cursor-pointer transition text-xs">
                                        <input type="checkbox" :checked="selectedBankIds.includes(row.id)" @change="toggleBankSelection(row.id)" class="mt-0.5 rounded border-slate-300 text-[#4F46E5] focus:ring-[#4F46E5]">
                                        <div class="min-w-0 flex-1 space-y-0.5">
                                            <div class="flex items-center justify-between gap-2">
                                                <span class="font-mono text-[11px] text-slate-500" x-text="row.date"></span>
                                                <span class="font-bold tabular-nums" :class="row.direction === 'inflow' ? 'text-emerald-700' : 'text-rose-700'" x-text="`${row.direction === 'inflow' ? '+' : '-'}${formatMoney(row.amount)}`"></span>
                                            </div>
                                            <div class="font-medium text-slate-800 truncate" x-text="row.type || '—'"></div>
                                            <div class="text-[11px] text-slate-400 truncate" x-text="row.notes || '—'"></div>
                                        </div>
                                    </label>
                                </template>
                                <div x-show="filteredAllUnmatchedBank().length === 0" class="px-4 py-8 text-center text-xs text-slate-400">
                                    لا توجد حركات بنكية غير مطابقة ضمن الفلتر الحالي.
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- TABS 1 & 2: System Unmatched Buckets (Deposits in Transit / Outstanding Payments) --}}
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
                                <tr class="hover:bg-slate-50/80 transition">
                                    <td class="px-3 py-2.5 text-center">
                                        <input type="checkbox" :checked="selectedSystemIds.includes(row.id)" @change="toggleSystemSelection(row.id)" class="rounded border-slate-300 text-[#4F46E5] focus:ring-[#4F46E5]">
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

                {{-- TABS 3, 4 & 5: Bank Unmatched Buckets (Fees / Debits / Credits) --}}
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
                                <tr class="hover:bg-slate-50/80 transition">
                                    <td class="px-3 py-2.5 text-center">
                                        <input type="checkbox" :checked="selectedBankIds.includes(row.id)" @change="toggleBankSelection(row.id)" class="rounded border-slate-300 text-[#4F46E5] focus:ring-[#4F46E5]">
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

                {{-- TAB 6: Matched Audit Log --}}
                <div x-show="activeTab === 'matched'" class="overflow-x-auto">
                    <table class="min-w-full text-xs text-right">
                        <thead class="bg-[#F8FAFC] text-slate-500 border-b border-[#E2E8F0]">
                            <tr>
                                <th class="px-3 py-2.5">المرحلة / النوع</th>
                                <th class="px-3 py-2.5">الاتجاه</th>
                                <th class="px-3 py-2.5">حركة السيستم (أونكس)</th>
                                <th class="px-3 py-2.5">حركة البنك (الراجحي)</th>
                                <th class="px-3 py-2.5 text-center">فارق الأيام</th>
                                <th class="px-3 py-2.5 text-left">المبلغ (SAR)</th>
                                <th class="px-3 py-2.5 text-center">تحكم</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template x-for="grp in filteredMatched()" :key="grp.id">
                                <tr class="hover:bg-slate-50/80 transition align-top">
                                    <td class="px-3 py-2.5 whitespace-nowrap">
                                        <span
                                            class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold"
                                            :class="{
                                                'bg-emerald-50 text-emerald-700': grp.match_type === 'exact_match',
                                                'bg-indigo-50 text-[#4F46E5]': grp.match_type === 'date_tolerance',
                                                'bg-violet-50 text-violet-700': grp.match_type === 'batch_match',
                                                'bg-amber-50 text-amber-800': grp.match_type === 'manual_match',
                                            }"
                                            x-text="grp.match_label"
                                        ></span>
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
                                            x-show="grp.match_type === 'manual_match'"
                                            type="button"
                                            @click="unpairManualMatch(grp.id)"
                                            class="px-2 py-1 rounded-md border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-[11px] font-semibold transition"
                                        >
                                            فك الربط
                                        </button>
                                        <span x-show="grp.match_type !== 'manual_match'" class="text-slate-300">—</span>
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

<script>
window.bankReconciliationTool = function () {
    const SYSTEM_BUCKETS = ['deposits_in_transit', 'outstanding_payments'];
    const BANK_BUCKETS = ['unrecorded_bank_fees', 'unrecorded_bank_debits', 'unrecorded_bank_credits'];

    return {
        bankFile: null,
        systemFile: null,
        bankDragging: false,
        systemDragging: false,

        analyzing: false,
        exportingStatement: false,
        exportingOnyx: false,
        report: null,

        activeTab: 'manual_workbench',
        manualDirection: 'all',
        searchQuery: '',
        dateFrom: '',
        dateTo: '',

        selectedSystemIds: [],
        selectedBankIds: [],
        manualPairSeq: 1,

        formatBytes(bytes) {
            const b = Number(bytes || 0);
            if (b < 1024) return `${b} B`;
            if (b < 1048576) return `${(b / 1024).toFixed(1)} KB`;
            return `${(b / 1048576).toFixed(2)} MB`;
        },

        setFile(kind, file) {
            if (!file) return;
            if (kind === 'bank') {
                this.bankFile = file;
            } else {
                this.systemFile = file;
            }
        },

        clearFile(kind) {
            if (kind === 'bank') {
                this.bankFile = null;
                if (this.$refs.bankInput) this.$refs.bankInput.value = '';
            } else {
                this.systemFile = null;
                if (this.$refs.systemInput) this.$refs.systemInput.value = '';
            }
        },

        resetAll() {
            this.clearFile('bank');
            this.clearFile('system');
            this.report = null;
            this.clearManualSelection();
            this.searchQuery = '';
            this.dateFrom = '';
            this.dateTo = '';
        },

        async runAnalysis() {
            if (!this.bankFile || !this.systemFile || this.analyzing) return;

            const fd = new FormData();
            fd.append('bank_file', this.bankFile);
            fd.append('system_file', this.systemFile);

            this.analyzing = true;
            try {
                const res = await this.api('/tools/bank-reconciliation/analyze', {
                    method: 'POST',
                    body: fd,
                });
                this.report = res;
                this.clearManualSelection();
                this.activeTab = (res.stats?.unmatched_total_count || 0) > 0 ? 'manual_workbench' : 'matched';
                this.notify('تم تحليل ومطابقة كشف البنك والسيستم بنجاح.');
            } finally {
                this.analyzing = false;
            }
        },

        tabsList() {
            const u = this.report?.unmatched || {};
            const unmatchedTotal = SYSTEM_BUCKETS.concat(BANK_BUCKETS).reduce((acc, k) => acc + (u[k]?.length || 0), 0);
            return [
                { key: 'manual_workbench', label: 'الربط اليدوي (جنباً إلى جنب)', count: unmatchedTotal },
                { key: 'deposits_in_transit', label: 'إيداعات بالطريق', count: u.deposits_in_transit?.length || 0 },
                { key: 'outstanding_payments', label: 'مدفوعات لم تُصرف', count: u.outstanding_payments?.length || 0 },
                { key: 'unrecorded_bank_fees', label: 'عمولات ورسوم غير مسجلة', count: u.unrecorded_bank_fees?.length || 0 },
                { key: 'unrecorded_bank_debits', label: 'تحويلات ومصروفات غير مسجلة', count: u.unrecorded_bank_debits?.length || 0 },
                { key: 'unrecorded_bank_credits', label: 'إيداعات بنكية غير مسجلة', count: u.unrecorded_bank_credits?.length || 0 },
                { key: 'matched', label: 'الحركات المطابقة', count: this.report?.matched?.length || 0 },
            ];
        },

        manualMatchCount() {
            return (this.report?.matched || []).filter(g => g.match_type === 'manual_match').length;
        },

        matchesFilters(row) {
            if (this.dateFrom && row.date && row.date < this.dateFrom) return false;
            if (this.dateTo && row.date && row.date > this.dateTo) return false;

            const q = this.searchQuery.trim().toLowerCase();
            if (!q) return true;

            const haystack = [
                row.date,
                row.doc_type,
                row.doc_number,
                row.description,
                row.reference,
                row.type,
                row.notes,
                row.device_number,
                row.branch_name,
                row.cost_center,
                row.amount !== undefined ? Number(row.amount).toFixed(2) : '',
            ].filter(Boolean).join(' ').toLowerCase();

            return haystack.includes(q);
        },

        filteredBucket(key) {
            const list = this.report?.unmatched?.[key] || [];
            return list.filter(r => this.matchesFilters(r));
        },

        filteredAllUnmatchedSystem() {
            const u = this.report?.unmatched || {};
            const rows = [
                ...(u.deposits_in_transit || []),
                ...(u.outstanding_payments || []),
            ];
            return rows.filter(r => {
                if (this.manualDirection !== 'all' && r.direction !== this.manualDirection) return false;
                return this.matchesFilters(r);
            });
        },

        filteredAllUnmatchedBank() {
            const u = this.report?.unmatched || {};
            const rows = [
                ...(u.unrecorded_bank_credits || []),
                ...(u.unrecorded_bank_fees || []),
                ...(u.unrecorded_bank_debits || []),
            ];
            return rows.filter(r => {
                if (this.manualDirection !== 'all' && r.direction !== this.manualDirection) return false;
                return this.matchesFilters(r);
            });
        },

        filteredMatched() {
            const groups = this.report?.matched || [];
            const q = this.searchQuery.trim().toLowerCase();
            return groups.filter(g => {
                if (this.dateFrom && g.date && g.date < this.dateFrom) return false;
                if (this.dateTo && g.date && g.date > this.dateTo) return false;
                if (!q) return true;
                const text = [
                    g.match_label,
                    g.date,
                    Number(g.amount || 0).toFixed(2),
                    ...(g.system_rows || []).map(r => `${r.doc_number} ${r.description}`),
                    ...(g.bank_rows || []).map(r => `${r.type} ${r.notes} ${r.device_number || ''}`),
                ].join(' ').toLowerCase();
                return text.includes(q);
            });
        },

        toggleSystemSelection(id) {
            if (this.selectedSystemIds.includes(id)) {
                this.selectedSystemIds = this.selectedSystemIds.filter(x => x !== id);
            } else {
                this.selectedSystemIds = [...this.selectedSystemIds, id];
            }
        },

        toggleBankSelection(id) {
            if (this.selectedBankIds.includes(id)) {
                this.selectedBankIds = this.selectedBankIds.filter(x => x !== id);
            } else {
                this.selectedBankIds = [...this.selectedBankIds, id];
            }
        },

        clearManualSelection() {
            this.selectedSystemIds = [];
            this.selectedBankIds = [];
        },

        findSelectedRows(buckets, ids) {
            const u = this.report?.unmatched || {};
            const found = [];
            for (const bucket of buckets) {
                for (const row of (u[bucket] || [])) {
                    if (ids.includes(row.id)) {
                        found.push({ bucket, row });
                    }
                }
            }
            return found;
        },

        selectedSystemTotal() {
            const items = this.findSelectedRows(SYSTEM_BUCKETS, this.selectedSystemIds);
            return items.reduce((sum, item) => sum + Number(item.row.amount || 0), 0);
        },

        selectedBankTotal() {
            const items = this.findSelectedRows(BANK_BUCKETS, this.selectedBankIds);
            return items.reduce((sum, item) => sum + Number(item.row.amount || 0), 0);
        },

        selectedPairingDiff() {
            return Math.round((this.selectedSystemTotal() - this.selectedBankTotal()) * 100) / 100;
        },

        confirmManualPair() {
            if (!this.report || this.selectedSystemIds.length === 0 || this.selectedBankIds.length === 0) return;

            const sysItems = this.findSelectedRows(SYSTEM_BUCKETS, this.selectedSystemIds);
            const bankItems = this.findSelectedRows(BANK_BUCKETS, this.selectedBankIds);
            if (!sysItems.length || !bankItems.length) return;

            const sysDirections = new Set(sysItems.map(i => i.row.direction));
            const bankDirections = new Set(bankItems.map(i => i.row.direction));
            if (sysDirections.size > 1 || bankDirections.size > 1 || [...sysDirections][0] !== [...bankDirections][0]) {
                this.notify('يرجى ربط حركات من نفس الاتجاه فقط (إيداع مع إيداع، أو صرف مع صرف).', 'error');
                return;
            }

            const sysTotal = Math.round(sysItems.reduce((s, i) => s + Number(i.row.amount || 0), 0) * 100) / 100;
            const bankTotal = Math.round(bankItems.reduce((s, i) => s + Number(i.row.amount || 0), 0) * 100) / 100;

            // Remove paired items from their unmatched buckets
            const sysIdSet = new Set(this.selectedSystemIds);
            const bankIdSet = new Set(this.selectedBankIds);
            for (const b of SYSTEM_BUCKETS) {
                this.report.unmatched[b] = (this.report.unmatched[b] || []).filter(r => !sysIdSet.has(r.id));
            }
            for (const b of BANK_BUCKETS) {
                this.report.unmatched[b] = (this.report.unmatched[b] || []).filter(r => !bankIdSet.has(r.id));
            }

            const direction = sysItems[0].row.direction;
            const sysRows = sysItems.map(i => ({ ...i.row, _origin_bucket: i.bucket }));
            const bankRows = bankItems.map(i => ({ ...i.row, _origin_bucket: i.bucket }));

            const dateDiff = this.computeMaxDateDiff(sysRows, bankRows);

            this.report.matched = [
                {
                    id: `manual_${this.manualPairSeq++}`,
                    match_type: 'manual_match',
                    match_label: 'مطابقة يدوية (Manual)',
                    direction,
                    date: sysRows[0].date || bankRows[0].date || '',
                    date_diff: dateDiff,
                    amount: sysTotal,
                    bank_amount: bankTotal,
                    system_rows: sysRows,
                    bank_rows: bankRows,
                },
                ...(this.report.matched || []),
            ];

            this.clearManualSelection();
            this.recalculateProof();
            this.notify('تم ربط الحركات يدوياً وإعادة حساب مذكرة التسوية بنجاح.');
        },

        unpairManualMatch(groupId) {
            if (!this.report) return;
            const grp = (this.report.matched || []).find(g => g.id === groupId && g.match_type === 'manual_match');
            if (!grp) return;

            for (const sr of (grp.system_rows || [])) {
                const targetBucket = sr._origin_bucket || (sr.direction === 'inflow' ? 'deposits_in_transit' : 'outstanding_payments');
                this.report.unmatched[targetBucket] = [sr, ...(this.report.unmatched[targetBucket] || [])];
            }
            for (const br of (grp.bank_rows || [])) {
                const targetBucket = br._origin_bucket || (
                    br.direction === 'inflow'
                        ? 'unrecorded_bank_credits'
                        : (br.is_bank_fee_or_commission ? 'unrecorded_bank_fees' : 'unrecorded_bank_debits')
                );
                this.report.unmatched[targetBucket] = [br, ...(this.report.unmatched[targetBucket] || [])];
            }

            this.report.matched = this.report.matched.filter(g => g.id !== groupId);
            this.recalculateProof();
            this.notify('تم فك الربط اليدوي وإرجاع الحركات لتصنيفاتها الأصلية.');
        },

        computeMaxDateDiff(sysRows, bankRows) {
            let maxDiff = 0;
            for (const s of sysRows) {
                for (const b of bankRows) {
                    if (s.date && b.date) {
                        const d1 = Date.parse(`${s.date}T00:00:00Z`);
                        const d2 = Date.parse(`${b.date}T00:00:00Z`);
                        if (!Number.isNaN(d1) && !Number.isNaN(d2)) {
                            maxDiff = Math.max(maxDiff, Math.round(Math.abs(d1 - d2) / 86400000));
                        }
                    }
                }
            }
            return maxDiff;
        },

        recalculateProof() {
            if (!this.report) return;
            const sumBucket = (arr) => {
                const cents = (arr || []).reduce((acc, r) => acc + Math.round(Number(r.amount || 0) * 100), 0);
                return Math.round(cents) / 100;
            };

            const u = this.report.unmatched;
            const p = this.report.proof;

            const dit = sumBucket(u.deposits_in_transit);
            const outPay = sumBucket(u.outstanding_payments);
            const fees = sumBucket(u.unrecorded_bank_fees);
            const debits = sumBucket(u.unrecorded_bank_debits);
            const credits = sumBucket(u.unrecorded_bank_credits);

            const adjBank = Math.round((Number(p.bank_ending_balance) + dit - outPay) * 100) / 100;
            const totalBookDed = Math.round((fees + debits) * 100) / 100;
            const adjBook = Math.round((Number(p.system_ending_balance) + credits - totalBookDed) * 100) / 100;
            const variance = Math.round((adjBank - adjBook) * 100) / 100;

            this.report.proof = {
                ...p,
                deposits_in_transit_total: dit,
                outstanding_payments_total: outPay,
                unrecorded_bank_fees_total: fees,
                unrecorded_bank_debits_total: debits,
                unrecorded_bank_deductions_total: totalBookDed,
                unrecorded_bank_credits_total: credits,
                adjusted_bank_balance: adjBank,
                adjusted_book_balance: adjBook,
                net_variance: variance,
                is_reconciled: Math.abs(variance) < 0.01 && !p.has_opening_mismatch,
            };

            this.report.stats = {
                ...this.report.stats,
                matched_groups_count: (this.report.matched || []).length,
                manual_match_count: this.manualMatchCount(),
                unmatched_total_count: SYSTEM_BUCKETS.concat(BANK_BUCKETS).reduce((acc, k) => acc + (u[k]?.length || 0), 0),
            };
        },

        pushUnmatchedToTask(row, bucketKey) {
            const labels = {
                deposits_in_transit: 'إيداع بالطريق غير مطابق',
                outstanding_payments: 'سند صرف لم يُصرف بالبنك',
                unrecorded_bank_fees: 'عمولة/رسوم بنكية غير مسجلة',
                unrecorded_bank_debits: 'مصروف/تحويل بنكي غير مسجل بالدفاتر',
                unrecorded_bank_credits: 'إيداع بنكي غير مسجل بالدفاتر',
            };
            const label = labels[bucketKey] || 'بند تسوية بنكية';
            const detail = row.description || `${row.type || ''} ${row.notes || ''}`.trim();
            this.openConvertToTask({
                title: `${label} — ${this.formatMoney(row.amount)} SAR (${row.date})`,
                description: `تاريخ الحركة: ${row.date}\nالمبلغ: ${this.formatMoney(row.amount)} SAR\nالتفاصيل: ${detail}` + (row.device_number ? `\nرقم الجهاز: ${row.device_number}` : ''),
                priority: 'high',
                due_date: row.date || '',
            });
        },

        async downloadBinaryPost(url, payload, fallbackFilename, successMessage) {
            const res = await fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': this.csrfToken(),
                    Accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/json',
                },
                body: JSON.stringify(payload),
            });

            if (!res.ok) {
                const err = await res.json().catch(() => ({}));
                this.notify(err.message || 'تعذر تصدير ملف الإكسل.', 'error');
                return;
            }

            const blob = await res.blob();
            const disposition = res.headers.get('content-disposition') || '';
            const match = disposition.match(/filename[^;=\n]*=((['"]).*?\2|[^;\n]*)/);
            const filename = match ? match[1].replace(/['"]/g, '') : fallbackFilename;

            const objectUrl = window.URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = objectUrl;
            link.download = filename;
            document.body.appendChild(link);
            link.click();
            link.remove();
            window.URL.revokeObjectURL(objectUrl);

            this.notify(successMessage);
        },

        async exportStatement() {
            if (!this.report || this.exportingStatement) return;
            this.exportingStatement = true;
            try {
                await this.downloadBinaryPost(
                    '/tools/bank-reconciliation/export-statement',
                    { reconciliation: this.report },
                    `bank-reconciliation-statement-${new Date().toISOString().slice(0, 10)}.xlsx`,
                    'تم تصدير مذكرة التسوية البنكية الكاملة بنجاح.'
                );
            } finally {
                this.exportingStatement = false;
            }
        },

        async exportOnyxAdjustments() {
            const fees = this.report?.unmatched?.unrecorded_bank_fees || [];
            if (!fees.length || this.exportingOnyx) return;
            this.exportingOnyx = true;
            try {
                await this.downloadBinaryPost(
                    '/tools/bank-reconciliation/export-onyx',
                    {
                        items: fees.map(f => ({
                            date: f.date,
                            amount: f.amount,
                            cost_center: f.cost_center || null,
                        })),
                    },
                    `onyx-reconciliation-adjustments-${new Date().toISOString().slice(0, 10)}.xlsx`,
                    'تم تصدير قيود التسوية الجاهزة للاستيراد في أونكس ERP.'
                );
            } finally {
                this.exportingOnyx = false;
            }
        },
    };
};
</script>
@endsection
