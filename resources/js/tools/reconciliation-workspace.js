/**
 * Shared Reconciliation Productivity Workspace (Bank & Vendor Reconciliation).
 * Implements:
 * 1. Smart Subset-Sum Suggester (Many-to-One Finder: top 60 candidates within ±30d, 2..5 items)
 * 2. One-Click Smart Filters (Same Amount, ±1 SAR Tolerance, Same Week ±7d, Reset + live counters)
 * 3. Manual Match Audit Notes & Instant Undo / Unmatch on ALL matched groups (Auto & Manual)
 */

const BANK_LEFT_BUCKETS = ['deposits_in_transit', 'outstanding_payments'];
const BANK_RIGHT_BUCKETS = ['unrecorded_bank_fees', 'unrecorded_bank_debits', 'unrecorded_bank_credits'];

const VENDOR_LEFT_BUCKETS = ['payments_in_transit', 'system_returns_not_credited', 'system_invoices_missing_in_vendor'];
const VENDOR_RIGHT_BUCKETS = ['unrecorded_vendor_invoices', 'vendor_credit_notes_missing'];

export function toCents(amount) {
    return Math.round(Math.abs(Number(amount || 0)) * 100);
}

export function toEpochDay(ymd) {
    if (!ymd || typeof ymd !== 'string') return null;
    const ms = Date.parse(`${ymd.slice(0, 10)}T00:00:00Z`);
    if (Number.isNaN(ms)) return null;
    return Math.floor(ms / 86400000);
}

/**
 * Fast client-side bounded Subset-Sum Suggester (Many-to-One Finder).
 * Scans up to the top 60 same-direction candidates within ±30 days for combinations of 2..5 items
 * whose sum equals target (abs(sum - target) < 0.01).
 */
export function findSmartSubsetMatch(anchorRow, oppositeRows, options = {}) {
    if (!anchorRow || !Array.isArray(oppositeRows) || oppositeRows.length < 2) {
        return null;
    }

    const maxCandidates = options.maxCandidates ?? 60;
    const maxDays = options.maxDays ?? 30;
    const minItems = options.minItems ?? 2;
    const maxItems = options.maxItems ?? 5;
    const maxNodes = options.maxNodes ?? 12000;

    const targetCents = toCents(anchorRow.amount);
    if (targetCents <= 0) return null;

    const anchorDay = toEpochDay(anchorRow.date);
    const anchorDir = anchorRow.direction;

    const eligible = [];
    for (const row of oppositeRows) {
        if (!row || (anchorDir && row.direction && row.direction !== anchorDir)) {
            continue;
        }
        const cents = toCents(row.amount);
        if (cents <= 0 || cents >= targetCents) {
            continue;
        }
        const rowDay = toEpochDay(row.date);
        const dayDiff = (anchorDay !== null && rowDay !== null) ? Math.abs(rowDay - anchorDay) : 0;
        if (dayDiff > maxDays) {
            continue;
        }
        eligible.push({ row, cents, dayDiff });
    }

    if (eligible.length < minItems) {
        return null;
    }

    // Cap to top 60 candidates prioritizing closest date proximity then largest contribution
    eligible.sort((a, b) => (a.dayDiff - b.dayDiff) || (b.cents - a.cents));
    const pool = eligible.slice(0, maxCandidates);

    // Re-sort descending by cents for tight upper-bound pruning
    pool.sort((a, b) => (b.cents - a.cents) || (a.dayDiff - b.dayDiff));

    const n = pool.length;
    const suffixSum = new Array(n + 1).fill(0);
    for (let i = n - 1; i >= 0; i--) {
        suffixSum[i] = suffixSum[i + 1] + pool[i].cents;
    }

    if (suffixSum[0] < targetCents) {
        return null;
    }

    const chosen = [];
    let visited = 0;

    function dfs(pos, remaining) {
        if (remaining === 0) {
            return chosen.length >= minItems;
        }
        if (pos >= n || remaining < 0 || chosen.length >= maxItems) {
            return false;
        }
        if (suffixSum[pos] < remaining) {
            return false;
        }
        // Tight upper-bound: since pool is descending, remaining slots cannot exceed slots * pool[pos].cents
        const slotsLeft = maxItems - chosen.length;
        if (slotsLeft * pool[pos].cents < remaining) {
            return false;
        }
        if (++visited > maxNodes) {
            return false;
        }

        const item = pool[pos];
        if (item.cents <= remaining) {
            chosen.push(item.row);
            if (dfs(pos + 1, remaining - item.cents)) {
                return true;
            }
            chosen.pop();
        }

        return dfs(pos + 1, remaining);
    }

    if (!dfs(0, targetCents)) {
        return null;
    }

    return {
        rows: chosen,
        ids: chosen.map(r => r.id),
        count: chosen.length,
        total: Math.round(targetCents) / 100,
    };
}

/**
 * Evaluate a One-Click Smart Filter on an opposite-table row relative to an active anchor row.
 */
export function passesQuickFilter(row, anchorRow, quickFilter) {
    if (!quickFilter || !anchorRow || !row) {
        return true;
    }

    const rowAmt = Number(row.amount || 0);
    const anchorAmt = Number(anchorRow.amount || 0);

    if (quickFilter === 'same_amount') {
        return Math.abs(rowAmt - anchorAmt) < 0.01;
    }
    if (quickFilter === 'tolerance_1') {
        return Math.abs(rowAmt - anchorAmt) <= 1.00001;
    }
    if (quickFilter === 'same_week') {
        const d1 = toEpochDay(row.date);
        const d2 = toEpochDay(anchorRow.date);
        if (d1 === null || d2 === null) return false;
        return Math.abs(d1 - d2) <= 7;
    }

    return true;
}

/**
 * Reusable Alpine.js component factory shared by BOTH `bank-reconciliation` and `vendor-reconciliation`.
 */
export default function reconciliationWorkspace(config = {}) {
    const mode = config.mode === 'vendor' ? 'vendor' : 'bank';
    const isVendor = mode === 'vendor';

    const leftBuckets = isVendor ? VENDOR_LEFT_BUCKETS : BANK_LEFT_BUCKETS;
    const rightBuckets = isVendor ? VENDOR_RIGHT_BUCKETS : BANK_RIGHT_BUCKETS;
    const rightRowsKey = isVendor ? 'vendor_rows' : 'bank_rows';
    const rightAmountKey = isVendor ? 'vendor_amount' : 'bank_amount';
    const defaultOnyx = config.defaultOnyxConfig || {};

    return {
        mode,
        isVendor,

        // Shared file upload states (Left = System/Onyx, Right = Bank or Vendor)
        systemFile: null,
        bankFile: null,
        vendorFile: null,
        systemDragging: false,
        bankDragging: false,
        vendorDragging: false,

        // Inspection, adaptive column mapping, balance overrides, and Onyx export accounts
        vendorName: '',
        inspectingSystem: false,
        inspectingBank: false,
        inspectingVendor: false,
        systemInspect: null,
        bankInspect: null,
        vendorInspect: null,
        showColumnMapper: false,
        systemMapping: { header_row_index: 0, amount_mode: 'split', date: '', reference: '', description: '', notes: '', debit: '', credit: '', amount: '', balance: '' },
        bankMapping: { header_row_index: 0, amount_mode: 'split', date: '', reference: '', description: '', notes: '', debit: '', credit: '', amount: '', balance: '' },
        vendorMapping: { header_row_index: 0, amount_mode: 'split', date: '', reference: '', description: '', notes: '', debit: '', credit: '', amount: '', balance: '' },
        bankOpeningOverride: '',
        bankEndingOverride: '',
        systemOpeningOverride: '',
        systemEndingOverride: '',
        vendorPolarity: 'auto',
        showOnyxSettings: false,
        onyxConfig: {
            vendor_account: defaultOnyx.vendor_account || '2111010001',
            vendor_analytical: '',
            purchases_account: defaultOnyx.purchases_account || '4111010001',
            returns_account: defaultOnyx.returns_account || '4112010001',
            cost_center: defaultOnyx.cost_center || '106',
        },

        // Execution & Report state
        analyzing: false,
        exportingStatement: false,
        exportingOnyx: false,
        report: null,

        // Navigation & Filter state
        activeTab: isVendor ? 'unrecorded_vendor_invoices' : 'manual_workbench',
        manualDirection: 'all',
        searchQuery: '',
        dateFrom: '',
        dateTo: '',
        quickFilter: null, // null | 'same_amount' | 'tolerance_1' | 'same_week'

        // Manual Pairing, Anchor, Audit Note & Smart Subset-Sum Suggestion state
        selectedLeftIds: [],
        selectedRightIds: [],
        lastActiveSide: null, // 'left' | 'right'
        lastActiveRowId: null,
        manualAuditNote: '',
        smartSuggestion: null,
        manualPairSeq: 1,

        formatBytes(bytes) {
            const b = Number(bytes || 0);
            if (b < 1024) return `${b} B`;
            if (b < 1048576) return `${(b / 1024).toFixed(1)} KB`;
            return `${(b / 1048576).toFixed(2)} MB`;
        },

        // ── File Handlers (Bank + Vendor) ──
        setFile(kind, file) {
            if (!file) return;
            if (kind === 'bank') this.bankFile = file;
            else if (kind === 'vendor') this.vendorFile = file;
            else this.systemFile = file;
        },

        async handleFileSelect(side, file) {
            if (!file) return;
            this.setFile(side, file);

            if (side === 'system') this.inspectingSystem = true;
            else if (side === 'bank') this.inspectingBank = true;
            else this.inspectingVendor = true;

            const fd = new FormData();
            fd.append('file', file);
            fd.append('side', side);

            const inspectUrl = this.isVendor
                ? '/tools/vendor-reconciliation/inspect'
                : '/tools/bank-reconciliation/inspect';

            try {
                const res = await this.api(inspectUrl, { method: 'POST', body: fd });
                const normalized = {
                    header_row_index: res.header_row_index ?? 0,
                    amount_mode: res.amount_mode || 'split',
                    date: res.mapping?.date ?? '',
                    reference: res.mapping?.reference ?? '',
                    description: res.mapping?.description ?? '',
                    notes: res.mapping?.notes ?? '',
                    debit: res.mapping?.debit ?? '',
                    credit: res.mapping?.credit ?? '',
                    amount: res.mapping?.amount ?? '',
                    balance: res.mapping?.balance ?? '',
                };

                if (side === 'system') {
                    this.systemInspect = res;
                    this.systemMapping = normalized;
                    if (!this.isVendor) {
                        this.systemOpeningOverride = res.opening_balance !== undefined ? String(res.opening_balance) : '';
                        this.systemEndingOverride = res.ending_balance !== undefined ? String(res.ending_balance) : '';
                        if (!res.is_detected) this.showColumnMapper = true;
                    }
                } else if (side === 'bank') {
                    this.bankInspect = res;
                    this.bankMapping = normalized;
                    this.bankOpeningOverride = res.opening_balance !== undefined ? String(res.opening_balance) : '';
                    this.bankEndingOverride = res.ending_balance !== undefined ? String(res.ending_balance) : '';
                    if (!res.is_detected) this.showColumnMapper = true;
                } else {
                    this.vendorInspect = res;
                    this.vendorMapping = normalized;
                    this.vendorPolarity = 'auto';
                }
            } finally {
                if (side === 'system') this.inspectingSystem = false;
                else if (side === 'bank') this.inspectingBank = false;
                else this.inspectingVendor = false;
            }
        },

        columnLetter(inspectObj, idx) {
            if (idx === '' || idx === null || idx === undefined || !inspectObj?.columns) return '—';
            const found = inspectObj.columns.find(c => String(c.index) === String(idx));
            return found ? found.letter : '—';
        },

        clearFile(kind) {
            if (kind === 'bank') {
                this.bankFile = null;
                this.bankInspect = null;
                this.bankOpeningOverride = '';
                this.bankEndingOverride = '';
                if (this.$refs.bankInput) this.$refs.bankInput.value = '';
            } else if (kind === 'vendor') {
                this.vendorFile = null;
                this.vendorInspect = null;
                if (this.$refs.vendorInput) this.$refs.vendorInput.value = '';
            } else {
                this.systemFile = null;
                this.systemInspect = null;
                this.systemOpeningOverride = '';
                this.systemEndingOverride = '';
                if (this.$refs.systemInput) this.$refs.systemInput.value = '';
            }
        },

        resetAll() {
            this.clearFile('system');
            if (this.isVendor) this.clearFile('vendor');
            else this.clearFile('bank');
            this.report = null;
            this.clearManualSelection();
            this.resetQuickFilters();
        },

        async runAnalysis() {
            const rightFile = this.isVendor ? this.vendorFile : this.bankFile;
            if (!this.systemFile || !rightFile || this.analyzing) return;

            const fd = new FormData();
            fd.append('system_file', this.systemFile);

            let endpoint = '/tools/bank-reconciliation/analyze';
            if (this.isVendor) {
                endpoint = '/tools/vendor-reconciliation/analyze';
                fd.append('vendor_file', this.vendorFile);
                if (this.vendorName.trim()) fd.append('vendor_name', this.vendorName.trim());
                if (this.systemInspect) fd.append('system_mapping', JSON.stringify(this.systemMapping));
                if (this.vendorInspect) fd.append('vendor_mapping', JSON.stringify(this.vendorMapping));
                fd.append('vendor_polarity', this.vendorPolarity);
            } else {
                fd.append('bank_file', this.bankFile);
                if (this.bankInspect) fd.append('bank_mapping', JSON.stringify(this.bankMapping));
                if (this.systemInspect) fd.append('system_mapping', JSON.stringify(this.systemMapping));
                if (this.bankOpeningOverride !== '') fd.append('bank_opening_balance', this.bankOpeningOverride);
                if (this.bankEndingOverride !== '') fd.append('bank_ending_balance', this.bankEndingOverride);
                if (this.systemOpeningOverride !== '') fd.append('system_opening_balance', this.systemOpeningOverride);
                if (this.systemEndingOverride !== '') fd.append('system_ending_balance', this.systemEndingOverride);
            }

            this.analyzing = true;
            try {
                const res = await this.api(endpoint, { method: 'POST', body: fd });
                this.report = res;
                this.clearManualSelection();
                this.quickFilter = null;

                if (this.isVendor) {
                    if ((res.stats?.unmatched_total_count || 0) > 0) this.activeTab = 'manual_workbench';
                    else this.activeTab = 'matched';
                    this.notify('تمت مطابقة كشف المورد بنجاح.');
                } else {
                    this.activeTab = (res.stats?.unmatched_total_count || 0) > 0 ? 'manual_workbench' : 'matched';
                    this.notify('تم تحليل ومطابقة كشف البنك والسيستم بنجاح.');
                }
            } finally {
                this.analyzing = false;
            }
        },

        // ── Tabs & Counters ──
        tabsList() {
            const u = this.report?.unmatched || {};
            const leftCount = leftBuckets.reduce((s, k) => s + (u[k]?.length || 0), 0);
            const rightCount = rightBuckets.reduce((s, k) => s + (u[k]?.length || 0), 0);

            if (this.isVendor) {
                const invCount = (u.unrecorded_vendor_invoices?.length || 0) + (u.system_invoices_missing_in_vendor?.length || 0);
                const retCount = (u.system_returns_not_credited?.length || 0) + (u.vendor_credit_notes_missing?.length || 0);
                return [
                    { key: 'manual_workbench', label: 'الربط اليدوي (جنباً إلى جنب)', count: leftCount + rightCount },
                    { key: 'unrecorded_vendor_invoices', label: 'فواتير غير مسجلة لدينا', count: invCount },
                    { key: 'payments_in_transit', label: 'سدادات لم يقيدها المورد', count: u.payments_in_transit?.length || 0 },
                    { key: 'price_discrepancies', label: 'فروقات أسعار الفواتير', count: u.price_discrepancies?.length || 0 },
                    { key: 'returns_credit_notes', label: 'مرتجعات وإشعارات دائنة', count: retCount },
                    { key: 'matched', label: 'العمليات المطابقة', count: this.report?.matched?.length || 0 },
                ];
            }

            return [
                { key: 'manual_workbench', label: 'الربط اليدوي (جنباً إلى جنب)', count: leftCount + rightCount },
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

        onyxAdjustmentsCount() {
            const u = this.report?.unmatched || {};
            if (this.isVendor) {
                return (u.unrecorded_vendor_invoices?.length || 0)
                    + (u.vendor_credit_notes_missing?.length || 0)
                    + (u.price_discrepancies?.length || 0);
            }
            return u.unrecorded_bank_fees?.length || 0;
        },

        // ── Raw Unmatched Pool Accessors ──
        rawLeftUnmatched() {
            const u = this.report?.unmatched || {};
            return leftBuckets.flatMap(b => u[b] || []);
        },

        rawRightUnmatched() {
            const u = this.report?.unmatched || {};
            return rightBuckets.flatMap(b => u[b] || []);
        },

        findRowById(side, id) {
            const pool = side === 'left' ? this.rawLeftUnmatched() : this.rawRightUnmatched();
            return pool.find(r => r.id === id) || null;
        },

        // ── Active Anchor Row & One-Click Smart Filters ──
        activeAnchor() {
            if (this.lastActiveSide && this.lastActiveRowId) {
                const selectedList = this.lastActiveSide === 'left' ? this.selectedLeftIds : this.selectedRightIds;
                if (selectedList.includes(this.lastActiveRowId)) {
                    const row = this.findRowById(this.lastActiveSide, this.lastActiveRowId);
                    if (row) return { side: this.lastActiveSide, row };
                }
            }
            if (this.selectedLeftIds.length > 0) {
                const row = this.findRowById('left', this.selectedLeftIds[this.selectedLeftIds.length - 1]);
                if (row) return { side: 'left', row };
            }
            if (this.selectedRightIds.length > 0) {
                const row = this.findRowById('right', this.selectedRightIds[this.selectedRightIds.length - 1]);
                if (row) return { side: 'right', row };
            }
            return null;
        },

        toggleQuickFilter(filterKey) {
            if (this.quickFilter === filterKey) {
                this.quickFilter = null;
                return;
            }
            if (!this.activeAnchor()) {
                this.notify('حدّد حركة واحدة على الأقل من أحد الجدولين أولاً لتطبيق الفلتر السريع على الجدول المقابل.', 'error');
                return;
            }
            this.quickFilter = filterKey;
        },

        resetQuickFilters() {
            this.quickFilter = null;
            this.searchQuery = '';
            this.dateFrom = '';
            this.dateTo = '';
            this.manualDirection = 'all';
        },

        hasAnyActiveFilter() {
            return Boolean(this.quickFilter || this.searchQuery.trim() || this.dateFrom || this.dateTo || this.manualDirection !== 'all');
        },

        matchesBaseFilters(row) {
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
                row.invoice_ref,
                row.type,
                row.notes,
                row.device_number,
                row.branch_name,
                row.cost_center,
                row.amount !== undefined ? Number(row.amount).toFixed(2) : '',
            ].filter(Boolean).join(' ').toLowerCase();

            return haystack.includes(q);
        },

        shouldApplyQuickFilterTo(side) {
            if (!this.quickFilter) return false;
            const anchor = this.activeAnchor();
            return Boolean(anchor && anchor.side !== side);
        },

        filteredLeftUnmatched() {
            const anchor = this.activeAnchor();
            const applyQuick = this.shouldApplyQuickFilterTo('left');
            return this.rawLeftUnmatched().filter(r => {
                if (this.manualDirection !== 'all' && r.direction !== this.manualDirection) return false;
                if (!this.matchesBaseFilters(r)) return false;
                if (applyQuick && !passesQuickFilter(r, anchor.row, this.quickFilter)) return false;
                return true;
            });
        },

        filteredRightUnmatched() {
            const anchor = this.activeAnchor();
            const applyQuick = this.shouldApplyQuickFilterTo('right');
            return this.rawRightUnmatched().filter(r => {
                if (this.manualDirection !== 'all' && r.direction !== this.manualDirection) return false;
                if (!this.matchesBaseFilters(r)) return false;
                if (applyQuick && !passesQuickFilter(r, anchor.row, this.quickFilter)) return false;
                return true;
            });
        },

        filteredBucket(bucketKey) {
            const list = this.report?.unmatched?.[bucketKey] || [];
            const side = leftBuckets.includes(bucketKey) ? 'left' : 'right';
            const anchor = this.activeAnchor();
            const applyQuick = this.shouldApplyQuickFilterTo(side);
            return list.filter(r => {
                if (!this.matchesBaseFilters(r)) return false;
                if (applyQuick && !passesQuickFilter(r, anchor.row, this.quickFilter)) return false;
                return true;
            });
        },

        filteredDiscrepancies() {
            const q = this.searchQuery.trim().toLowerCase();
            return (this.report?.unmatched?.price_discrepancies || []).filter(d => {
                if (this.dateFrom && d.date && d.date < this.dateFrom) return false;
                if (this.dateTo && d.date && d.date > this.dateTo) return false;
                if (!q) return true;
                return `${d.invoice_ref} ${d.description} ${d.system_amount} ${d.vendor_amount} ${d.variance}`.toLowerCase().includes(q);
            });
        },

        filteredMatched() {
            const groups = this.report?.matched || [];
            const q = this.searchQuery.trim().toLowerCase();
            return groups.filter(g => {
                if (this.dateFrom && g.date && g.date < this.dateFrom) return false;
                if (this.dateTo && g.date && g.date > this.dateTo) return false;
                if (!q) return true;
                const rightList = g[rightRowsKey] || [];
                const text = [
                    g.match_label,
                    g.match_type === 'manual_match' ? 'يدوي manual' : 'آلي auto',
                    g.audit_note || '',
                    g.date,
                    Number(g.amount || 0).toFixed(2),
                    ...(g.system_rows || []).map(r => `${r.reference || ''} ${r.doc_number || ''} ${r.description || ''}`),
                    ...rightList.map(r => `${r.type || ''} ${r.notes || ''} ${r.reference || ''} ${r.description || ''} ${r.device_number || ''}`),
                ].join(' ').toLowerCase();
                return text.includes(q);
            });
        },

        // ── Selection & Smart Subset-Sum Suggester ──
        toggleSelection(side, id) {
            const isLeft = side === 'left';
            const list = isLeft ? this.selectedLeftIds : this.selectedRightIds;
            let next;
            if (list.includes(id)) {
                next = list.filter(x => x !== id);
            } else {
                next = [...list, id];
                this.lastActiveSide = side;
                this.lastActiveRowId = id;
            }

            if (isLeft) this.selectedLeftIds = next;
            else this.selectedRightIds = next;

            if (!this.activeAnchor()) {
                this.quickFilter = null;
            }
            this.recomputeSmartSuggestion();
        },

        clearManualSelection() {
            this.selectedLeftIds = [];
            this.selectedRightIds = [];
            this.lastActiveSide = null;
            this.lastActiveRowId = null;
            this.manualAuditNote = '';
            this.smartSuggestion = null;
            this.quickFilter = null;
        },

        recomputeSmartSuggestion() {
            if (!this.report) {
                this.smartSuggestion = null;
                return;
            }

            // Trigger ONLY when exactly 1 unmatched row is selected on one side and 0 on the opposite side
            if (this.selectedLeftIds.length === 1 && this.selectedRightIds.length === 0) {
                const anchor = this.findRowById('left', this.selectedLeftIds[0]);
                const match = findSmartSubsetMatch(anchor, this.rawRightUnmatched());
                this.smartSuggestion = match ? { ...match, anchorSide: 'left', targetSide: 'right', anchorRow: anchor } : null;
                return;
            }

            if (this.selectedRightIds.length === 1 && this.selectedLeftIds.length === 0) {
                const anchor = this.findRowById('right', this.selectedRightIds[0]);
                const match = findSmartSubsetMatch(anchor, this.rawLeftUnmatched());
                this.smartSuggestion = match ? { ...match, anchorSide: 'right', targetSide: 'left', anchorRow: anchor } : null;
                return;
            }

            this.smartSuggestion = null;
        },

        isSuggestedRow(side, id) {
            return Boolean(this.smartSuggestion && this.smartSuggestion.targetSide === side && this.smartSuggestion.ids.includes(id));
        },

        acceptSuggestedMatch() {
            if (!this.smartSuggestion) return;
            const suggestion = this.smartSuggestion;

            if (suggestion.targetSide === 'right') {
                this.selectedRightIds = [...suggestion.ids];
            } else {
                this.selectedLeftIds = [...suggestion.ids];
            }

            if (!this.manualAuditNote.trim()) {
                this.manualAuditNote = `ربط مجمّع مقترح تلقائياً (${suggestion.count} حركات)`;
            }

            this.confirmManualPair({ isSuggestedBatch: true });
        },

        findSelectedEntries(buckets, ids) {
            const u = this.report?.unmatched || {};
            const out = [];
            for (const b of buckets) {
                for (const row of (u[b] || [])) {
                    if (ids.includes(row.id)) out.push({ bucket: b, row });
                }
            }
            return out;
        },

        selectedLeftTotal() {
            return this.findSelectedEntries(leftBuckets, this.selectedLeftIds)
                .reduce((sum, i) => sum + Number(i.row.amount || 0), 0);
        },

        selectedRightTotal() {
            return this.findSelectedEntries(rightBuckets, this.selectedRightIds)
                .reduce((sum, i) => sum + Number(i.row.amount || 0), 0);
        },

        selectedPairingDiff() {
            return Math.round((this.selectedLeftTotal() - this.selectedRightTotal()) * 100) / 100;
        },

        // ── Confirm Manual Match (with Audit Note) & Universal Instant Undo (Auto + Manual!) ──
        confirmManualPair(opts = {}) {
            if (!this.report || !this.selectedLeftIds.length || !this.selectedRightIds.length) return;

            const leftItems = this.findSelectedEntries(leftBuckets, this.selectedLeftIds);
            const rightItems = this.findSelectedEntries(rightBuckets, this.selectedRightIds);
            if (!leftItems.length || !rightItems.length) return;

            const leftDirs = new Set(leftItems.map(i => i.row.direction));
            const rightDirs = new Set(rightItems.map(i => i.row.direction));
            if (leftDirs.size > 1 || rightDirs.size > 1 || [...leftDirs][0] !== [...rightDirs][0]) {
                this.notify(
                    this.isVendor
                        ? 'يرجى ربط عمليات من نفس الاتجاه المحاسبي فقط (فواتير مع فواتير، أو سدادات/إشعارات مع سدادات/إشعارات).'
                        : 'يرجى ربط حركات من نفس الاتجاه فقط (إيداع مع إيداع، أو صرف مع صرف).',
                    'error'
                );
                return;
            }

            const leftTotal = Math.round(leftItems.reduce((s, i) => s + Number(i.row.amount || 0), 0) * 100) / 100;
            const rightTotal = Math.round(rightItems.reduce((s, i) => s + Number(i.row.amount || 0), 0) * 100) / 100;

            const leftSet = new Set(this.selectedLeftIds);
            const rightSet = new Set(this.selectedRightIds);
            for (const b of leftBuckets) this.report.unmatched[b] = (this.report.unmatched[b] || []).filter(r => !leftSet.has(r.id));
            for (const b of rightBuckets) this.report.unmatched[b] = (this.report.unmatched[b] || []).filter(r => !rightSet.has(r.id));

            const sysRows = leftItems.map(i => ({ ...i.row, _origin_bucket: i.bucket }));
            const oppRows = rightItems.map(i => ({ ...i.row, _origin_bucket: i.bucket }));
            const isBatch = opts.isSuggestedBatch || sysRows.length > 1 || oppRows.length > 1;
            const auditNote = this.manualAuditNote.trim();

            const newGroup = {
                id: `manual_${this.manualPairSeq++}`,
                match_type: 'manual_match',
                match_label: isBatch ? 'ربط يدوي مجمّع (Manual Batch)' : 'مطابقة يدوية (Manual)',
                direction: leftItems[0].row.direction,
                date: sysRows[0].date || oppRows[0].date || '',
                date_diff: this.calcMaxDateDiff(sysRows, oppRows),
                amount: leftTotal,
                [rightAmountKey]: rightTotal,
                audit_note: auditNote,
                system_rows: sysRows,
                [rightRowsKey]: oppRows,
            };

            this.report.matched = [newGroup, ...(this.report.matched || [])];
            this.clearManualSelection();
            this.recalculateProof();
            this.notify(isBatch ? 'تم تنفيذ الربط المجمّع وإعادة حساب التسوية بنجاح.' : 'تم الربط اليدوي وإعادة حساب التسوية بنجاح.');
        },

        /**
         * Universal Instant Undo / Unmatch — works on BOTH Auto-Matched and Manual-Matched groups!
         */
        unmatchGroup(groupId) {
            if (!this.report) return;
            const grp = (this.report.matched || []).find(g => g.id === groupId);
            if (!grp) return;

            for (const sr of (grp.system_rows || [])) {
                const targetBucket = this.resolveOriginBucket('left', sr);
                this.report.unmatched[targetBucket] = [sr, ...(this.report.unmatched[targetBucket] || [])];
            }

            for (const rr of (grp[rightRowsKey] || [])) {
                const targetBucket = this.resolveOriginBucket('right', rr);
                this.report.unmatched[targetBucket] = [rr, ...(this.report.unmatched[targetBucket] || [])];
            }

            // Adjust pass stat counters cleanly if undoing an auto match
            const stats = this.report.stats || {};
            if (this.isVendor) {
                if (grp.match_type === 'exact_ref_amount' && stats.pass1_ref_exact_count > 0) stats.pass1_ref_exact_count--;
                else if (grp.match_type === 'amount_date_proximity' && stats.pass2_date_proximity_count > 0) stats.pass2_date_proximity_count--;
                else if (grp.match_type === 'batch_match' && stats.pass3_batch_count > 0) stats.pass3_batch_count--;
            } else {
                if (grp.match_type === 'exact_match' && stats.pass1_exact_count > 0) stats.pass1_exact_count--;
                else if (grp.match_type === 'date_tolerance' && stats.pass2_tolerance_count > 0) stats.pass2_tolerance_count--;
                else if (grp.match_type === 'batch_match' && stats.pass3_batch_count > 0) stats.pass3_batch_count--;
            }

            this.report.matched = this.report.matched.filter(g => g.id !== groupId);
            this.recomputeSmartSuggestion();
            this.recalculateProof();
            this.notify('تم فك الربط وإرجاع الحركات لتصنيفاتها الأصلية مع تحديث الأرصدة.');
        },

        resolveOriginBucket(side, row) {
            if (row._origin_bucket) {
                return row._origin_bucket;
            }
            if (this.isVendor) {
                if (side === 'left') {
                    if (row.direction === 'charge') return 'system_invoices_missing_in_vendor';
                    return row.sub_type === 'return_or_credit_note' ? 'system_returns_not_credited' : 'payments_in_transit';
                }
                return row.direction === 'charge' ? 'unrecorded_vendor_invoices' : 'vendor_credit_notes_missing';
            }

            if (side === 'left') {
                return row.direction === 'inflow' ? 'deposits_in_transit' : 'outstanding_payments';
            }
            if (row.direction === 'inflow') return 'unrecorded_bank_credits';
            return row.is_bank_fee_or_commission ? 'unrecorded_bank_fees' : 'unrecorded_bank_debits';
        },

        calcMaxDateDiff(aRows, bRows) {
            let maxD = 0;
            for (const a of aRows) {
                for (const b of bRows) {
                    const d1 = toEpochDay(a.date);
                    const d2 = toEpochDay(b.date);
                    if (d1 !== null && d2 !== null) {
                        maxD = Math.max(maxD, Math.abs(d1 - d2));
                    }
                }
            }
            return maxD;
        },

        recalculateProof() {
            if (!this.report) return;
            const sumField = (arr, field = 'amount') => {
                const cents = (arr || []).reduce((acc, r) => acc + Math.round(Number(r[field] || 0) * 100), 0);
                return Math.round(cents) / 100;
            };

            const u = this.report.unmatched;
            const p = this.report.proof;

            if (this.isVendor) {
                const unrecInv = sumField(u.unrecorded_vendor_invoices);
                const payTransit = sumField(u.payments_in_transit);
                const sysRet = sumField(u.system_returns_not_credited);
                const vndCn = sumField(u.vendor_credit_notes_missing);
                const discNet = sumField(u.price_discrepancies, 'variance');
                const sysInvMiss = sumField(u.system_invoices_missing_in_vendor);

                const adjSys = Math.round((Number(p.system_ending_balance) + unrecInv - vndCn + discNet) * 100) / 100;
                const adjVnd = Math.round((Number(p.vendor_ending_balance) - payTransit - sysRet + sysInvMiss) * 100) / 100;
                const variance = Math.round((adjSys - adjVnd) * 100) / 100;

                this.report.proof = {
                    ...p,
                    unrecorded_vendor_invoices_total: unrecInv,
                    payments_in_transit_total: payTransit,
                    system_returns_not_credited_total: sysRet,
                    vendor_credit_notes_missing_total: vndCn,
                    price_discrepancies_net_total: discNet,
                    system_invoices_missing_in_vendor_total: sysInvMiss,
                    adjusted_system_balance: adjSys,
                    adjusted_vendor_balance: adjVnd,
                    net_variance: variance,
                    is_reconciled: Math.abs(variance) < 0.01 && !p.has_opening_mismatch,
                };

                this.report.stats = {
                    ...this.report.stats,
                    matched_groups_count: (this.report.matched || []).length,
                    manual_match_count: this.manualMatchCount(),
                    unmatched_total_count: leftBuckets.concat(rightBuckets).reduce((s, k) => s + (u[k]?.length || 0), 0)
                        + (u.price_discrepancies?.length || 0),
                };
                return;
            }

            const dit = sumField(u.deposits_in_transit);
            const outPay = sumField(u.outstanding_payments);
            const fees = sumField(u.unrecorded_bank_fees);
            const debits = sumField(u.unrecorded_bank_debits);
            const credits = sumField(u.unrecorded_bank_credits);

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
                unmatched_total_count: leftBuckets.concat(rightBuckets).reduce((s, k) => s + (u[k]?.length || 0), 0),
            };
        },

        // ── Convert to Workspace Task Helpers ──
        pushUnmatchedToTask(row, labelOrKey) {
            if (this.isVendor) {
                const vName = this.report?.meta?.vendor_name || 'المورد';
                this.openConvertToTask({
                    title: `${labelOrKey} (${vName}) — ${this.formatMoney(row.amount)} SAR`,
                    description: `المورد: ${vName}\nالتاريخ: ${row.date}\nالمرجع: ${row.reference || row.doc_number || '—'}\nالمبلغ: ${this.formatMoney(row.amount)} SAR\nالبيان: ${row.description || '—'}`,
                    priority: 'high',
                    due_date: row.date || '',
                });
                return;
            }

            const labels = {
                deposits_in_transit: 'إيداع بالطريق غير مطابق',
                outstanding_payments: 'سند صرف لم يُصرف بالبنك',
                unrecorded_bank_fees: 'عمولة/رسوم بنكية غير مسجلة',
                unrecorded_bank_debits: 'مصروف/تحويل بنكي غير مسجل بالدفاتر',
                unrecorded_bank_credits: 'إيداع بنكي غير مسجل بالدفاتر',
            };
            const label = labels[labelOrKey] || 'بند تسوية بنكية';
            const detail = row.description || `${row.type || ''} ${row.notes || ''}`.trim();
            this.openConvertToTask({
                title: `${label} — ${this.formatMoney(row.amount)} SAR (${row.date})`,
                description: `تاريخ الحركة: ${row.date}\nالمبلغ: ${this.formatMoney(row.amount)} SAR\nالتفاصيل: ${detail}` + (row.device_number ? `\nرقم الجهاز: ${row.device_number}` : ''),
                priority: 'high',
                due_date: row.date || '',
            });
        },

        pushDiscrepancyToTask(d) {
            const vName = this.report?.meta?.vendor_name || 'المورد';
            this.openConvertToTask({
                title: `فرق سعر/ضريبة فاتورة ${d.invoice_ref} (${vName}) — ${this.formatMoney(d.variance)} SAR`,
                description: `المورد: ${vName}\nرقم الفاتورة الموحّد: ${d.invoice_ref}\nمبلغ دفاترنا: ${this.formatMoney(d.system_amount)} SAR\nمبلغ المورد: ${this.formatMoney(d.vendor_amount)} SAR\nالفرق: ${this.formatMoney(d.variance)} SAR`,
                priority: 'high',
                due_date: d.date || '',
            });
        },

        // ── One-Click Excel Downloads ──
        async downloadBinary(url, body, fallbackName, okMsg) {
            const res = await fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': this.csrfToken(),
                    Accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/json',
                },
                body: JSON.stringify(body),
            });

            if (!res.ok) {
                const err = await res.json().catch(() => ({}));
                this.notify(err.message || 'تعذر تصدير ملف الإكسل.', 'error');
                return;
            }

            const blob = await res.blob();
            const disp = res.headers.get('content-disposition') || '';
            const m = disp.match(/filename[^;=\n]*=((['"]).*?\2|[^;\n]*)/);
            const filename = m ? m[1].replace(/['"]/g, '') : fallbackName;

            const objectUrl = window.URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = objectUrl;
            link.download = filename;
            document.body.appendChild(link);
            link.click();
            link.remove();
            window.URL.revokeObjectURL(objectUrl);

            this.notify(okMsg);
        },

        async exportStatement() {
            if (!this.report || this.exportingStatement) return;
            this.exportingStatement = true;
            try {
                const url = this.isVendor
                    ? '/tools/vendor-reconciliation/export-statement'
                    : '/tools/bank-reconciliation/export-statement';
                const fallback = this.isVendor
                    ? `vendor-reconciliation-${new Date().toISOString().slice(0, 10)}.xlsx`
                    : `bank-reconciliation-statement-${new Date().toISOString().slice(0, 10)}.xlsx`;
                const okMsg = this.isVendor
                    ? 'تم تصدير مذكرة مطابقة المورد بنجاح (شاملة نوع المطابقة وملاحظات التسوية).'
                    : 'تم تصدير مذكرة التسوية البنكية بنجاح (شاملة نوع المطابقة وملاحظات التسوية).';
                await this.downloadBinary(url, { reconciliation: this.report }, fallback, okMsg);
            } finally {
                this.exportingStatement = false;
            }
        },

        async exportOnyxAdjustments() {
            if (!this.report || this.exportingOnyx || this.onyxAdjustmentsCount() === 0) return;
            this.exportingOnyx = true;
            try {
                if (this.isVendor) {
                    await this.downloadBinary(
                        '/tools/vendor-reconciliation/export-onyx',
                        {
                            vendor_name: this.report.meta?.vendor_name || this.vendorName || 'المورد',
                            vendor_account: this.onyxConfig.vendor_account,
                            vendor_analytical: this.onyxConfig.vendor_analytical,
                            purchases_account: this.onyxConfig.purchases_account,
                            returns_account: this.onyxConfig.returns_account,
                            cost_center: this.onyxConfig.cost_center,
                            unrecorded_vendor_invoices: this.report.unmatched.unrecorded_vendor_invoices || [],
                            vendor_credit_notes_missing: this.report.unmatched.vendor_credit_notes_missing || [],
                            price_discrepancies: this.report.unmatched.price_discrepancies || [],
                        },
                        `onyx-vendor-adjustments-${new Date().toISOString().slice(0, 10)}.xlsx`,
                        'تم تصدير قيود التسوية لأونكس ERP (22 عموداً متوازناً).'
                    );
                } else {
                    const fees = this.report.unmatched.unrecorded_bank_fees || [];
                    await this.downloadBinary(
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
                }
            } finally {
                this.exportingOnyx = false;
            }
        },
    };
}
