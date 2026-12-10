@extends($procurementLayout ?? 'layouts.purchaser-layout')

@section('page-title', 'Receiving Reports')
@section('page-subtitle', 'After check pickup. OR is for Cash Advance only.')

@section('content')

<script type="application/json" id="rr-rfc-prefill">{!! json_encode($rfcPrefill ?? []) !!}</script>
<script type="application/json" id="rr-db-serials">{!! json_encode($existingSerialsMap ?? []) !!}</script>
<script>
    try {
        window.__rrDbSerials = JSON.parse(document.getElementById('rr-db-serials')?.textContent || '{}');
    } catch (e) {
        window.__rrDbSerials = {};
    }
</script>

<div
    x-data="{
        createOpen: {{ ($errors->any() && old('receiving_report_funding_key')) || !empty($selectedFundingKey) || !empty($selectedRfcId) ? 'true' : 'false' }},
        viewOpen: {{ !empty($viewRrId) ? 'true' : 'false' }},
        editOpen: false,
        emptyOpen: false,
        modalFullscreen: false,
        selectedRr: {{ !empty($viewRrId) ? (int) $viewRrId : 'null' }},
        selectedFundingKey: @js((string) old('receiving_report_funding_key', $selectedFundingKey ?? '')),
        batchRrQueue: @js($batchRrQueue ?? []),
        batchDrafts: {},
        batchOrFiles: {},
        batchItemPhotos: {},
        snapshotCurrentBatchDraft() {
            const key = String(this.selectedFundingKey || '');
            const form = this.$refs.createForm;
            if (!key || !form) return;
            const val = (name) => {
                const el = Array.from(form.querySelectorAll('input,select,textarea')).find((n) => n.getAttribute('name') === name);
                return el ? String(el.value ?? '') : '';
            };
            const items = [];
            form.querySelectorAll('[data-rr-row]').forEach((row) => {
                const rowInputs = Array.from(row.querySelectorAll('input,select,textarea'));
                const rVal = (suffix) => {
                    const el = rowInputs.find((n) => String(n.getAttribute('name') || '').endsWith('[' + suffix + ']'));
                    return el ? String(el.value ?? '') : '';
                };
                items.push({
                    ordered_qty: rVal('ordered_qty'),
                    quantity: rVal('quantity'),
                    damaged_qty: rVal('damaged_qty'),
                    unit: rVal('unit'),
                    article: rVal('article'),
                    brand: rVal('brand'),
                    serial_number: rVal('serial_number'),
                    unit_price: rVal('unit_price'),
                    condition: rVal('condition'),
                    condition_remarks: rVal('condition_remarks'),
                    supplier_id: rVal('supplier_id'),
                    supplier_name: rVal('supplier_name'),
                });
            });
            const orInput = Array.from(form.querySelectorAll('input[type=file]')).find((el) => el.name === 'or_attachments[]' || el.name === 'or_attachment');
            if (orInput) {
                this.batchOrFiles[key] = (orInput.files && orInput.files[0]) ? orInput.files[0] : null;
            }
            this.batchItemPhotos[key] = window.rrSnapshotItemPhotos ? window.rrSnapshotItemPhotos(form) : [];
            this.batchDrafts[key] = {
                receiving_report_date: val('receiving_report_date'),
                receiving_report_delivery_date: val('receiving_report_delivery_date'),
                receiving_report_received_from: val('receiving_report_received_from'),
                receiving_report_supplier_address_override: val('receiving_report_supplier_address_override'),
                receiving_report_invoice_no: val('receiving_report_invoice_no'),
                receiving_report_dr_no: val('receiving_report_dr_no'),
                receiving_report_remarks: val('receiving_report_remarks'),
                receiving_report_or_number: val('receiving_report_or_number'),
                receiving_report_or_amount: val('receiving_report_or_amount'),
                items,
            };
        },
        restoreBatchDraft(fundingKey) {
            const key = String(fundingKey || '');
            const draft = this.batchDrafts[key] || null;
            const form = this.$refs.createForm;
            if (!form) return;
            const formInputs = Array.from(form.querySelectorAll('input,select,textarea'));
            const setField = (name, value) => {
                const el = formInputs.find((n) => n.getAttribute('name') === name);
                if (el) el.value = value;
            };
            // Always clear per-RR fields first so nothing from the previous RR leaks into a fresh RR.
            setField('receiving_report_invoice_no', draft ? (draft.receiving_report_invoice_no ?? '') : '');
            setField('receiving_report_dr_no', draft ? (draft.receiving_report_dr_no ?? '') : '');
            setField('receiving_report_remarks', draft ? (draft.receiving_report_remarks ?? '') : '');
            setField('receiving_report_or_number', draft ? (draft.receiving_report_or_number ?? '') : '');
            setField('receiving_report_or_amount', draft ? (draft.receiving_report_or_amount ?? '') : '');
            if (draft) {
                [
                    'receiving_report_date',
                    'receiving_report_delivery_date',
                    'receiving_report_received_from',
                    'receiving_report_supplier_address_override',
                ].forEach((name) => {
                    if (draft[name] !== undefined && draft[name] !== '') setField(name, draft[name]);
                });
                const rows = Array.from(form.querySelectorAll('[data-rr-row]'));
                (draft.items || []).forEach((it, idx) => {
                    const row = rows[idx];
                    if (!row) return;
                    const rowInputs = Array.from(row.querySelectorAll('input,select,textarea'));
                    ['quantity', 'damaged_qty', 'brand', 'serial_number', 'unit_price', 'condition', 'condition_remarks'].forEach((field) => {
                        const el = rowInputs.find((n) => String(n.getAttribute('name') || '').endsWith('[' + field + ']'));
                        if (el && it[field] !== undefined) el.value = it[field];
                    });
                });
            }
            window.dispatchEvent(new CustomEvent('rr-or-sync', {
                detail: {
                    file: this.batchOrFiles[key] || null,
                    orNo: draft ? (draft.receiving_report_or_number ?? '') : '',
                    orAmt: draft ? (draft.receiving_report_or_amount ?? '') : '',
                },
            }));
            this.syncExternalBatchSerials(key);
            if (typeof window.rrRefreshConditions === 'function') window.rrRefreshConditions(form);
            if (typeof window.rrSyncItemPhotos === 'function') window.rrSyncItemPhotos(form);
            if (typeof window.rrApplyItemPhotos === 'function') {
                window.rrApplyItemPhotos(form, this.batchItemPhotos[key] || []);
            }
        },
        syncExternalBatchSerials(activeKey) {
            const ext = {};
            const current = String(activeKey || this.selectedFundingKey || '');
            Object.keys(this.batchDrafts || {}).forEach((k) => {
                if (String(k) === current) return;
                const d = this.batchDrafts[k];
                if (!d || !Array.isArray(d.items)) return;
                const qItem = (this.batchRrQueue || []).find((q) => String(q.funding_key) === String(k));
                const owner = String((d.receiving_report_received_from || (qItem && qItem.supplier_name) || 'another RR')).trim();
                d.items.forEach((it) => {
                    String(it.serial_number || '')
                        .split(/[\r\n,;]+/)
                        .map((s) => s.trim())
                        .filter(Boolean)
                        .forEach((sn) => {
                            const norm = sn.toUpperCase();
                            if (!ext[norm]) ext[norm] = owner;
                        });
                });
            });
            window.__rrExternalSerials = ext;
        },
        batchDraftCondition(fundingKey) {
            const draft = this.batchDrafts[String(fundingKey || '')];
            if (!draft || !Array.isArray(draft.items)) return { label: 'Good', warn: false };
            let missing = 0;
            let damaged = 0;
            draft.items.forEach((it) => {
                const art = String(it.article || '').trim();
                const ord = String(it.ordered_qty ?? '').trim() !== '' ? parseInt(it.ordered_qty, 10) : null;
                const rec = String(it.quantity ?? '').trim() !== '' ? parseInt(it.quantity, 10) : 0;
                const dmg = String(it.damaged_qty ?? '').trim() !== '' ? parseInt(it.damaged_qty, 10) : 0;
                if (!art && ord === null) return;
                if (ord !== null && !isNaN(ord) && !isNaN(rec) && rec < ord) missing += (ord - rec);
                if (!isNaN(dmg) && dmg > 0) damaged += dmg;
            });
            const parts = [];
            if (missing > 0) parts.push(missing + ' Missing');
            if (damaged > 0) parts.push(damaged + ' Damaged');
            return { label: parts.join(' · '), warn: parts.length > 0 };
        },
        batchRrIndex() {
            const idx = this.batchRrQueue.findIndex((item) => String(item.funding_key) === String(this.selectedFundingKey || ''));
            return idx >= 0 ? idx : 0;
        },
        selectBatchRr(index) {
            if (!this.batchRrQueue.length) return;
            const safe = Math.max(0, Math.min(this.batchRrQueue.length - 1, index));
            const target = this.batchRrQueue[safe];
            if (!target) return;
            if (String(target.funding_key) === String(this.selectedFundingKey || '')) return;
            this.snapshotCurrentBatchDraft();
            this.selectedFundingKey = String(target.funding_key);
            const sel = this.$refs.createForm && this.$refs.createForm.querySelector('select[name=receiving_report_funding_key]');
            if (sel) sel.value = this.selectedFundingKey;
            this.applyRfcPrefill(this.selectedFundingKey);
            this.$nextTick(() => {
                this.restoreBatchDraft(this.selectedFundingKey);
                if (this.rrBatchInlineChecked) this.showCurrentRrInlineErrors();
            });
        },
        prevBatchRr() {
            if (this.batchRrIndex() > 0) this.selectBatchRr(this.batchRrIndex() - 1);
        },
        nextBatchRr() {
            if (this.batchRrIndex() < this.batchRrQueue.length - 1) this.selectBatchRr(this.batchRrIndex() + 1);
        },
        openRrGroups: {},
        toggleRrGroup(key) { this.openRrGroups[key] = !this.openRrGroups[key]; },
        isRrGroupOpen(key) { return !!this.openRrGroups[key]; },
        batchSubmitOpen: false,
        batchSubmitStep: 'select',
        batchSubmitPr: '',
        batchSubmitItems: [],
        batchSubmitting: false,
        openBatchSubmitModal(prLabel, items) {
            this.batchSubmitPr = prLabel || 'Receiving Reports';
            this.batchSubmitItems = (Array.isArray(items) ? items : []).map((it) => ({
                id: Number(it.id),
                rr: String(it.rr || ''),
                rfc: String(it.rfc || ''),
                supplier: String(it.supplier || 'Supplier'),
                payment: String(it.payment || 'Direct Payment'),
                selected: true,
            }));
            this.batchSubmitStep = 'select';
            this.batchSubmitting = false;
            this.batchSubmitOpen = true;
            this.$nextTick(() => {
                if (window.lucide && window.lucide.createIcons) window.lucide.createIcons();
            });
        },
        batchSubmitSelected() {
            return (this.batchSubmitItems || []).filter((it) => it.selected);
        },
        batchSubmitSelectAll(val) {
            (this.batchSubmitItems || []).forEach((it) => { it.selected = !!val; });
        },
        rfcPrefill: JSON.parse(document.getElementById('rr-rfc-prefill').textContent || '{}'),
        cashAdvancePath: 'cash_advance',

        isCashAdvance(fundingKey) {
            const data = this.rfcPrefill[String(fundingKey || '')];
            return !!(data && data.payment_path === this.cashAdvancePath);
        },

        referencesFor(fundingKey) {
            const data = this.rfcPrefill[String(fundingKey || '')];
            return (data && Array.isArray(data.references)) ? data.references : [];
        },

        requestNoFor(fundingKey) {
            const data = this.rfcPrefill[String(fundingKey || '')];
            return (data && data.request_no) ? String(data.request_no) : '';
        },

        requestUrlFor(fundingKey) {
            const data = this.rfcPrefill[String(fundingKey || '')];
            return (data && data.request_url) ? String(data.request_url) : '';
        },

        fundingLabel(fundingKey) {
            const data = this.rfcPrefill[String(fundingKey || '')];
            if (!data) return '';
            if (data.is_petty_cash) return (data.payment_label || 'Petty Cash') + ' RR';
            if (data.payment_path === this.cashAdvancePath) return 'Cash Advance RR';
            if (data.payment_path === 'cash_installment') return 'Cash Installment RR';
            if (data.payment_path === 'direct_payment' || data.payment_path === 'request_for_check') return 'Direct Payment RR';
            return data.payment_label ? (data.payment_label + ' RR') : 'Receiving Report';
        },

        init() {
            this.$watch('viewOpen', (open) => {
                if (!open && window.purDialog) window.purDialog.clearDeepLink(['view_rr', 'edit_rr']);
            });
            this.$watch('editOpen', (open) => {
                if (!open && window.purDialog) window.purDialog.clearDeepLink(['view_rr', 'edit_rr']);
            });
            if (this.selectedFundingKey) {
                this.$nextTick(() => this.applyRfcPrefill(this.selectedFundingKey));
            }
        },
        openView(id) { this.selectedRr = id; this.viewOpen = true; this.editOpen = false; this.modalFullscreen = false; },
        openEdit(id) {
            this.selectedRr = id;
            this.editOpen = true;
            this.viewOpen = false;
            this.modalFullscreen = false;
            this.bindDocSig('rr-' + id, 'Received by signature');
        },
        openCreate() {
            this.createOpen = true;
            this.modalFullscreen = false;
            this.bindDocSig('rr-create', 'Received by signature');
        },
        bindDocSig(key, title) {
            this.$nextTick(() => {
                if (window.purchaserDocumentSignature) {
                    window.purchaserDocumentSignature.bind({
                        key: key,
                        hiddenId: 'purSigImage-' + key,
                        nameId: 'purSigName-' + key,
                        previewId: 'purSigOverlay-' + key,
                        slotId: 'purSigSlot-' + key,
                        title: title || 'Purchaser signature',
                        hint: 'Pick a saved signature, draw one, or upload. It overlays your printed name on the form above.'
                    });
                }
                if (window.lucide && window.lucide.createIcons) window.lucide.createIcons();
            });
        },
        closeAll() { this.createOpen = false; this.viewOpen = false; this.editOpen = false; this.emptyOpen = false; this.modalFullscreen = false; this.selectedRr = null; },
        guardClose(kind) {
            const form = kind === 'create'
                ? this.$refs.createForm
                : document.querySelector('[data-pur-edit-form=rr][data-open=1]');
            const finish = () => {
                if (kind === 'create') this.createOpen = false;
                else this.editOpen = false;
                this.modalFullscreen = false;
            };
            if (window.purGuardFormClose) { window.purGuardFormClose(form, finish); return; }
            finish();
        },

        existingDocRefs: @js($existingDocRefs ?? []),
        rrSubmitConfirmOpen: false,
        rrSubmitConfirmForm: null,
        rrSubmitConfirmSummary: { title: 'Submit for Second Count?', receivedFrom: '—', itemCount: '—', destination: 'Receiving Officer (Second Count)', okLabel: 'Confirm & Submit', warnings: [] },
        batchCreateSubmitOpen: false,
        batchCreateSubmitStep: 'select',
        batchCreateSubmitItems: [],
        batchCreateSubmitSubmitting: false,
        rrBatchInlineChecked: false,

        collectRrInlineErrors(form) {
            const fromVal = (form.querySelector('[name=receiving_report_received_from]')?.value || '').trim();
            const invVal = (form.querySelector('[name=receiving_report_invoice_no]')?.value || '').trim();
            const drVal = (form.querySelector('[name=receiving_report_dr_no]')?.value || '').trim();
            const orNoInput = form.querySelector('[name=receiving_report_or_number]');
            const orAmtInput = form.querySelector('[name=receiving_report_or_amount]');
            const orVal = (orNoInput && !orNoInput.disabled ? (orNoInput.value || '') : '').trim();
            const orAmtVal = (orAmtInput && !orAmtInput.disabled ? (orAmtInput.value || '') : '').trim();
            const orNeedsMoney = !!(orNoInput && !orNoInput.disabled);
            const errors = {};
            if (!fromVal) {
                errors.received_from = 'Please select or enter the supplier (Received from).';
            }
            if (!invVal && !drVal) {
                errors.doc_ref = 'Please enter at least a Refer Invoice No. or a D.R. No.';
            }
            if (orNeedsMoney && !orVal) {
                errors.or_number = 'Official Receipt (OR) number is required before submitting.';
            }
            if (orNeedsMoney && !orAmtVal) {
                errors.or_amount = 'OR amount (actual spend) is required before submitting.';
            }
            const orCard = form.querySelector('.rr-or-card');
            if (orCard && orCard.getAttribute('data-rr-or-attached') !== '1') {
                errors.or_file = 'Please upload a photo or PDF of the Official Receipt before submitting.';
            }

            const normRef = (v) => String(v || '').trim().toUpperCase().replace(/[\s\-_\/]+/g, '');
            const normSup = (v) => String(v || '').trim().toLowerCase().replace(/\s+/g, ' ');
            const editIdMatch = String(form.getAttribute('action') || '').match(/receiving-reports\/(\d+)/);
            const currentEditId = editIdMatch ? Number(editIdMatch[1]) : 0;
            const supKey = normSup(fromVal);
            const warnings = [];
            if (supKey && Array.isArray(this.existingDocRefs)) {
                if (orVal) {
                    const orKey = normRef(orVal);
                    const dupOr = this.existingDocRefs.find((r) => Number(r.id) !== currentEditId && normSup(r.supplier) === supKey && r.or_no && normRef(r.or_no) === orKey);
                    if (dupOr) {
                        errors.or_number = 'Official Receipt No. \u201C' + orVal + '\u201D for ' + fromVal + ' is already recorded in ' + dupOr.rr_no + '. Each Official Receipt can only be claimed once.';
                    }
                }
                if (invVal) {
                    const invKey = normRef(invVal);
                    const dupInv = this.existingDocRefs.find((r) => Number(r.id) !== currentEditId && normSup(r.supplier) === supKey && r.invoice_no && normRef(r.invoice_no) === invKey);
                    if (dupInv) {
                        warnings.push('Invoice No. \u201C' + invVal + '\u201D for ' + fromVal + ' already exists in ' + dupInv.rr_no + '. Confirm if this is a split or partial delivery.');
                    }
                }
                if (drVal) {
                    const drKey = normRef(drVal);
                    const dupDr = this.existingDocRefs.find((r) => Number(r.id) !== currentEditId && normSup(r.supplier) === supKey && r.dr_no && normRef(r.dr_no) === drKey);
                    if (dupDr) {
                        warnings.push('D.R. No. \u201C' + drVal + '\u201D for ' + fromVal + ' already exists in ' + dupDr.rr_no + '. Confirm if this is a split or partial delivery.');
                    }
                }
            }
            return { errors, warnings, receivedFrom: fromVal };
        },

        mergeBatchReasonsIntoInline(errors, reasons) {
            const list = Array.isArray(reasons) ? reasons : [];
            const say = (key, msg) => { if (!errors[key]) errors[key] = msg; };
            if (list.includes('Missing OR')) say('or_file', 'Please upload a photo or PDF of the Official Receipt before submitting.');
            if (list.includes('Missing supplier')) say('received_from', 'Please select or enter the supplier (Received from).');
            if (list.includes('Missing Invoice or D.R. No.')) say('doc_ref', 'Please enter at least a Refer Invoice No. or a D.R. No.');
            if (list.includes('Missing OR No.')) say('or_number', 'Official Receipt (OR) number is required before submitting.');
            if (list.includes('Missing OR Amount')) say('or_amount', 'OR amount (actual spend) is required before submitting.');
            const itemBits = [];
            if (list.includes('Missing items')) itemBits.push('Add at least one item.');
            if (list.includes('Missing unit')) itemBits.push('Enter a unit for each item.');
            if (list.includes('Invalid qty')) itemBits.push('Check the received and damaged quantities.');
            if (list.includes('Duplicate SN')) itemBits.push('Each unit needs a unique serial number.');
            if (itemBits.length) say('items', itemBits.join(' '));
        },

        showCurrentRrInlineErrors() {
            const form = this.$refs.createForm;
            if (!form) return false;
            const collected = this.collectRrInlineErrors(form);
            const currentKey = String(this.selectedFundingKey || '');
            const item = (this.batchRrQueue || []).find((q) => String(q.funding_key) === currentKey) || { funding_key: currentKey };
            this.mergeBatchReasonsIntoInline(collected.errors, this.batchItemMissingReasons(item));
            if (Object.keys(collected.errors).length > 0) {
                if (window.rrShowInlineErrors) window.rrShowInlineErrors(form, collected.errors);
                return true;
            }
            if (window.rrIsOverBudget && window.rrIsOverBudget(form)) {
                const budgetBanner = form.querySelector('[data-rr-budget-error-banner]');
                if (budgetBanner) budgetBanner.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return true;
            }
            if (window.rrClearInlineErrors) window.rrClearInlineErrors(form);
            return false;
        },

        batchItemMissingReasons(item) {
            const fKey = String(item.funding_key || '');
            const draft = this.batchDrafts[fKey] || null;
            const prefill = this.rfcPrefill[fKey] || null;
            const isCa = this.isCashAdvance(fKey);
            const reasons = [];

            if (!this.batchOrFiles[fKey]) {
                reasons.push('Missing OR');
            }

            const receivedFrom = String((draft && draft.receiving_report_received_from) || (prefill && prefill.received_from) || item.supplier_name || '').trim();
            if (!receivedFrom) {
                reasons.push('Missing supplier');
            }

            const invoiceNo = String((draft && draft.receiving_report_invoice_no) || '').trim();
            const drNo = String((draft && draft.receiving_report_dr_no) || '').trim();
            if (!invoiceNo && !drNo) {
                reasons.push('Missing Invoice or D.R. No.');
            }

            if (isCa) {
                const orNo = String((draft && draft.receiving_report_or_number) || '').trim();
                const orAmtRaw = String((draft && draft.receiving_report_or_amount) || '').replace(/,/g, '').trim();
                if (!orNo) reasons.push('Missing OR No.');
                if (!orAmtRaw || !(Number(orAmtRaw) > 0)) reasons.push('Missing OR Amount');
            }

            const rows = (draft && Array.isArray(draft.items) && draft.items.length)
                ? draft.items
                : ((prefill && Array.isArray(prefill.items)) ? prefill.items : []);
            const activeRows = rows.filter((r) => String(r.article || '').trim() !== '');
            if (!activeRows.length) {
                reasons.push('Missing items');
            } else {
                let missingUnit = false;
                let invalidQty = false;
                let dupeSn = false;
                const seenSn = {};
                const existingMap = window.rrExistingSerials || {};
                for (let i = 0; i < activeRows.length; i++) {
                    const r = activeRows[i];
                    if (String(r.unit || '').trim() === '') missingUnit = true;
                    const rec = Number(r.quantity);
                    const dmg = Number(r.damaged_qty || 0);
                    const ord = (r.ordered_qty !== '' && r.ordered_qty !== null && r.ordered_qty !== undefined) ? Number(r.ordered_qty) : null;
                    if (!Number.isFinite(rec) || rec < 0 || !Number.isFinite(dmg) || dmg < 0 || dmg > rec || (ord !== null && Number.isFinite(ord) && rec > ord)) {
                        invalidQty = true;
                    }
                    const sns = String(r.serial_number || '')
                        .split(/[\r\n,;]+/)
                        .map((s) => s.trim())
                        .filter(Boolean);
                    for (let j = 0; j < sns.length; j++) {
                        const norm = sns[j].toUpperCase();
                        if (seenSn[norm] || existingMap[norm]) {
                            dupeSn = true;
                            break;
                        }
                        seenSn[norm] = true;
                    }
                }
                if (missingUnit) reasons.push('Missing unit');
                if (invalidQty) reasons.push('Invalid qty');
                if (dupeSn) reasons.push('Duplicate SN');
            }

            return reasons;
        },
        batchCreateSubmitSelected() {
            return (this.batchCreateSubmitItems || []).filter((it) => it.selected && it.can_submit);
        },
        batchCreateSubmitReadyCount() {
            return (this.batchCreateSubmitItems || []).filter((it) => it.can_submit).length;
        },
        batchCreateSubmitSelectAll(val) {
            (this.batchCreateSubmitItems || []).forEach((it) => {
                it.selected = val ? !!it.can_submit : false;
            });
        },
        confirmBatchCreateSubmit() {
            if (this.batchCreateSubmitSubmitting) return;
            const selected = this.batchCreateSubmitSelected();
            if (!selected.length) return;
            const form = this.$refs.createForm;
            if (!form) return;

            this.snapshotCurrentBatchDraft();

            // Check for duplicate serial numbers across all selected RRs in the batch
            const seenBatchSerials = {};
            let crossDupeMsg = '';
            for (let sIdx = 0; sIdx < selected.length; sIdx++) {
                const it = selected[sIdx];
                const fKey = String(it.funding_key || '');
                const d = this.batchDrafts[fKey];
                const owner = String((d && d.receiving_report_received_from) || it.supplier_name || it.rfc_number || 'RR');
                if (!d || !Array.isArray(d.items)) continue;
                for (let rIdx = 0; rIdx < d.items.length; rIdx++) {
                    const sns = String(d.items[rIdx].serial_number || '')
                        .split(/[\r\n,;]+/)
                        .map((s) => s.trim())
                        .filter(Boolean);
                    for (let j = 0; j < sns.length; j++) {
                        const norm = sns[j].toUpperCase();
                        if (seenBatchSerials[norm]) {
                            crossDupeMsg = 'Duplicate serial number ' + sns[j] + ' found on ' + seenBatchSerials[norm] + ' and ' + owner + '. Each unit must have a unique serial number.';
                            break;
                        }
                        seenBatchSerials[norm] = owner;
                    }
                    if (crossDupeMsg) break;
                }
                if (crossDupeMsg) break;
            }
            if (crossDupeMsg) {
                if (typeof paayoSwal === 'function') {
                    paayoSwal({ tone: 'warning', title: 'Duplicate serial number', text: crossDupeMsg });
                } else {
                    alert(crossDupeMsg);
                }
                return;
            }

            // Verify every selected RR has its own Official Receipt attached
            const missingOr = selected.filter((it) => !this.batchOrFiles[String(it.funding_key || '')]);
            if (missingOr.length > 0) {
                const names = missingOr.map((it) => it.supplier_name || it.rfc_number).join(', ');
                if (typeof paayoSwal === 'function') {
                    paayoSwal({
                        tone: 'warning',
                        title: 'Official Receipt required per RR',
                        text: 'Attach a separate Official Receipt file for: ' + names + '.',
                    });
                } else {
                    alert('Attach a separate Official Receipt file for: ' + names + '.');
                }
                return;
            }

            this.batchCreateSubmitSubmitting = true;
            this.$nextTick(() => {
                // If user skipped the currently displayed RR, switch to the first selected RR first.
                const currentKey = String(this.selectedFundingKey || '');
                const currentSelected = selected.some((it) => String(it.funding_key) === currentKey);
                if (!currentSelected) {
                    const firstIdx = this.batchRrQueue.findIndex((q) => String(q.funding_key) === String(selected[0].funding_key));
                    if (firstIdx >= 0) {
                        this.selectedFundingKey = String(selected[0].funding_key);
                        const sel = form.querySelector('select[name=receiving_report_funding_key]');
                        if (sel) sel.value = this.selectedFundingKey;
                        this.applyRfcPrefill(this.selectedFundingKey);
                        this.restoreBatchDraft(this.selectedFundingKey);
                    }
                }

                // Attach per-RR OR files for all other selected RRs in the batch
                const activeKey = String(this.selectedFundingKey || '');
                const filesHost = form.querySelector('#batchOrFilesHost');
                if (filesHost) {
                    filesHost.innerHTML = '';
                    selected.forEach((it) => {
                        const fKey = String(it.funding_key || '');
                        if (!fKey || fKey === activeKey) return;
                        const file = this.batchOrFiles[fKey];
                        if (file && typeof DataTransfer !== 'undefined') {
                            const inp = document.createElement('input');
                            inp.type = 'file';
                            inp.name = 'batch_or_attachments[' + fKey + ']';
                            inp.className = 'hidden';
                            const dt = new DataTransfer();
                            dt.items.add(file);
                            inp.files = dt.files;
                            filesHost.appendChild(inp);
                        }
                        const packs = this.batchItemPhotos[fKey] || [];
                        packs.forEach((pack, idx) => {
                            if (!pack || typeof DataTransfer === 'undefined') return;
                            const addPhoto = (photoFile, name) => {
                                if (!photoFile) return;
                                const photoInput = document.createElement('input');
                                photoInput.type = 'file';
                                photoInput.name = name;
                                photoInput.className = 'hidden';
                                const photoDt = new DataTransfer();
                                photoDt.items.add(photoFile);
                                photoInput.files = photoDt.files;
                                filesHost.appendChild(photoInput);
                            };
                            addPhoto(pack.bulk, 'batch_item_photos[' + fKey + '][' + idx + '][photo]');
                            Object.keys(pack.units || {}).forEach((unitIndex) => {
                                addPhoto(pack.units[unitIndex], 'batch_item_photos[' + fKey + '][' + idx + '][unit_photos][' + unitIndex + ']');
                            });
                        });
                    });
                }

                const saveInput = form.querySelector('input[name=save_action]');
                if (saveInput) saveInput.value = 'submit';
                const selInput = form.querySelector('input[name=batch_selected_rfcs]');
                if (selInput) selInput.value = selected.map((it) => it.rfc_id).join(',');
                const draftsInput = form.querySelector('input[name=batch_drafts_json]');
                if (draftsInput) draftsInput.value = JSON.stringify(this.batchDrafts || {});
                if (window.purchaserDocumentSignature && typeof window.purchaserDocumentSignature.flush === 'function') {
                    window.purchaserDocumentSignature.flush();
                }
                if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
                    this.batchCreateSubmitSubmitting = false;
                    if (typeof form.reportValidity === 'function') form.reportValidity();
                    return;
                }
                if (typeof form.requestSubmit === 'function') form.requestSubmit();
                else form.submit();
            });
        },

        openRrSubmitConfirm(btn, isResubmit = false) {
            const form = btn ? btn.form : this.$refs.createForm;
            if (!form) return;

            if (!isResubmit && form === this.$refs.createForm && this.batchRrQueue.length > 1) {
                this.snapshotCurrentBatchDraft();
                this.rrBatchInlineChecked = true;
                if (this.showCurrentRrInlineErrors()) return;
                const currentKey = String(this.selectedFundingKey || '');
                this.batchCreateSubmitItems = this.batchRrQueue.map((item) => {
                    const fKey = String(item.funding_key || '');
                    const cond = this.batchDraftCondition(fKey);
                    const reasons = this.batchItemMissingReasons(item);
                    const canSubmit = reasons.length === 0;
                    return {
                        rfc_id: Number(item.rfc_id),
                        funding_key: fKey,
                        rfc_number: String(item.rfc_number || ''),
                        atp_number: String(item.atp_number || ''),
                        request_no: String(item.request_no || ''),
                        payment_label: String(item.payment_label || 'Direct Payment'),
                        supplier_name: String(item.supplier_name || 'Supplier'),
                        condition_label: cond.label,
                        condition_warn: cond.warn,
                        has_or: !!this.batchOrFiles[fKey],
                        missing_reasons: reasons,
                        can_submit: canSubmit,
                        is_current: fKey === currentKey,
                        selected: canSubmit,
                    };
                });
                this.batchCreateSubmitStep = 'select';
                this.batchCreateSubmitSubmitting = false;
                this.batchCreateSubmitOpen = true;
                this.$nextTick(() => {
                    if (window.lucide && window.lucide.createIcons) window.lucide.createIcons();
                });
                return;
            }

            if (window.rrClearInlineErrors) window.rrClearInlineErrors(form);

            const collected = this.collectRrInlineErrors(form);
            const inlineErrors = collected.errors;
            const dupWarnings = collected.warnings;
            const fromVal = collected.receivedFrom;

            const overBudget = window.rrIsOverBudget && window.rrIsOverBudget(form);
            if (Object.keys(inlineErrors).length > 0) {
                if (window.rrShowInlineErrors) window.rrShowInlineErrors(form, inlineErrors);
                return;
            }
            if (overBudget) {
                const budgetBanner = form.querySelector('[data-rr-budget-error-banner]');
                if (budgetBanner) budgetBanner.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return;
            }

            const articles = Array.from(form.querySelectorAll('input[name], textarea[name]'))
                .filter(el => String(el.getAttribute('name') || '').endsWith('[article]'))
                .map(el => String(el.value || '').trim())
                .filter(Boolean);
            this.rrSubmitConfirmForm = form;
            this.rrSubmitConfirmSummary = {
                title: isResubmit ? 'Resubmit for Second Count?' : 'Submit for Second Count?',
                receivedFrom: fromVal || '—',
                itemCount: articles.length ? (articles.length + (articles.length === 1 ? ' item' : ' items')) : '—',
                destination: 'Receiving Officer (Second Count)',
                okLabel: isResubmit ? 'Confirm & Resubmit' : 'Confirm & Submit',
                warnings: dupWarnings,
            };
            this.rrSubmitConfirmOpen = true;
        },

        confirmRrSubmit() {
            const form = this.rrSubmitConfirmForm;
            this.rrSubmitConfirmOpen = false;
            if (!form) return;
            const saveInput = form.querySelector('input[name=save_action]');
            if (saveInput) saveInput.value = 'submit';
            if (window.purchaserDocumentSignature && typeof window.purchaserDocumentSignature.flush === 'function') {
                window.purchaserDocumentSignature.flush();
            }
            if (typeof form.requestSubmit === 'function') form.requestSubmit();
            else form.submit();
        },

        applyRfcPrefill(fundingKey) {
            this.selectedFundingKey = String(fundingKey || '');
            const data = this.rfcPrefill[String(fundingKey)];
            const form = this.$refs.createForm;
            if (!form) return;

            if (!data) {
                window.dispatchEvent(new CustomEvent('rr-check-amount', { detail: { amount: null } }));
                window.dispatchEvent(new CustomEvent('rr-or-prefill', { detail: { attachments: [], orNumber: '', orAmount: null, locked: false } }));
                const from = form.querySelector('[name=receiving_report_received_from]');
                const address = form.querySelector('[name=receiving_report_supplier_address_override]');
                const checkAmt = form.querySelector('[name=receiving_report_check_amount]');
                const invoice = form.querySelector('[name=receiving_report_invoice_no]');
                const dr = form.querySelector('[name=receiving_report_dr_no]');
                const remarks = form.querySelector('[name=receiving_report_remarks]');
                if (from) from.value = '';
                if (address) address.value = '';
                if (invoice) invoice.value = '';
                if (dr) dr.value = '';
                if (remarks) remarks.value = '';
                if (checkAmt) {
                    checkAmt.value = '';
                    checkAmt.dispatchEvent(new Event('input', { bubbles: true }));
                }
                const rowsRoot = form.querySelector('[data-doc-rows]');
                if (rowsRoot && window.docRows) {
                    window.docRows.fit(rowsRoot, 1);
                }
                form.querySelectorAll('[data-rr-missing-row]').forEach((el) => el.remove());
                form.querySelectorAll('[data-rr-row]').forEach((row) => {
                    row._rrBrandVals = null;
                    row._rrUnitVals = null;
                    row._rrDamagedMap = {};
                    row.dataset.rrSerialMode = '';
                    row.setAttribute('data-rr-standalone', '1');
                    row.querySelectorAll('input, textarea, select').forEach((el) => {
                        const nm = String(el.getAttribute('name') || '');
                        if (nm.endsWith('[condition]')) {
                            el.value = 'ok';
                        } else if (el.type !== 'hidden' || nm.endsWith('[serial_number]') || nm.endsWith('[ordered_qty]') || nm.endsWith('[unit]') || nm.endsWith('[condition_remarks]')) {
                            el.value = '';
                        }
                    });
                    const ordEl = row.querySelector('[data-rr-ordered-input]');
                    if (ordEl && window.rrUnlockOrderedCell) window.rrUnlockOrderedCell(ordEl);
                    const unitEl = Array.from(row.querySelectorAll('input')).find((el) => String(el.getAttribute('name') || '').endsWith('[unit]'));
                    if (unitEl) {
                        unitEl.dispatchEvent(new Event('input', { bubbles: true }));
                        if (window.rrUnlockUnitCell) window.rrUnlockUnitCell(unitEl);
                    }
                });
                if (window.rrSetHeaderSupplierLocked) window.rrSetHeaderSupplierLocked(form, false);
                if (window.rrSetSupplierEditable) window.rrSetSupplierEditable(form, false);
                if (window.rrApplyProcurementFieldLocks) window.rrApplyProcurementFieldLocks(form, 'standalone');
                if (window.rrRefreshConditions) window.rrRefreshConditions(form);
                if (window.rrSyncItemPhotos) window.rrSyncItemPhotos(form);
                return;
            }

            if (data.check_amount != null) {
                window.dispatchEvent(new CustomEvent('rr-check-amount', { detail: { amount: Number(data.check_amount) } }));
            }
            const from = form.querySelector('[name=receiving_report_received_from]');
            const address = form.querySelector('[name=receiving_report_supplier_address_override]');
            const checkAmt = form.querySelector('[name=receiving_report_check_amount]');
            const orNo = form.querySelector('[name=receiving_report_or_number]');
            if (from) from.value = data.received_from || '';
            if (address) {
                let resolvedAddr = String(data.address || '').trim();
                if (!resolvedAddr && data.received_from) {
                    const supSel = form.querySelector('[data-rr-supplier-select]');
                    const targetName = String(data.received_from).trim().toLowerCase();
                    if (supSel) {
                        const match = Array.from(supSel.options).find((o) => {
                            const n = String((o.dataset && o.dataset.name) || o.textContent || '').trim().toLowerCase();
                            return n !== '' && n === targetName;
                        });
                        if (match && match.dataset && match.dataset.address) {
                            resolvedAddr = String(match.dataset.address).trim();
                        }
                    }
                }
                address.value = resolvedAddr;
            }
            if (orNo) {
                orNo.value = data.or_number || '';
            }
            window.dispatchEvent(new CustomEvent('rr-or-prefill', {
                detail: {
                    attachments: Array.isArray(data.or_attachments)
                        ? data.or_attachments
                        : (data.or_attachment ? [data.or_attachment] : []),
                    orNumber: data.or_number || '',
                    orAmount: data.or_amount != null ? Number(data.or_amount) : null,
                    locked: data.petty_cash_type === 'reimbursement',
                }
            }));
            if (checkAmt && data.check_amount != null) {
                checkAmt.value = data.check_amount;
                checkAmt.dispatchEvent(new Event('input', { bubbles: true }));
            }
            const rows = data.items || [];
            const rowsRoot = form.querySelector('[data-doc-rows]');
            const rowTotal = (rowsRoot && window.docRows)
                ? window.docRows.fit(rowsRoot, Math.max(1, rows.length)).length
                : Math.max(1, rows.length);
            for (let i = 0; i < rowTotal; i++) {
                const item = rows[i] || {};
                const qty = form.querySelector('[name=\'items[' + i + '][quantity]\']');
                const ordered = form.querySelector('[name=\'items[' + i + '][ordered_qty]\']');
                const damaged = form.querySelector('[name=\'items[' + i + '][damaged_qty]\']');
                const serialNumber = form.querySelector('[name=\'items[' + i + '][serial_number]\']');
                const brand = form.querySelector('[name=\'items[' + i + '][brand]\']');
                const unit = form.querySelector('[name=\'items[' + i + '][unit]\']');
                const article = form.querySelector('[name=\'items[' + i + '][article]\']');
                const unitPrice = form.querySelector('[name=\'items[' + i + '][unit_price]\']');
                const supplier = form.querySelector('[data-rr-supplier-select][name=\'items[' + i + '][supplier_id]\']')
                    || form.querySelector('[name=\'items[' + i + '][supplier_id]\']');
                const supplierHidden = form.querySelector('[data-rr-supplier-hidden][name=\'items[' + i + '][supplier_id]\']');
                const supplierNameInput = form.querySelector('[name=\'items[' + i + '][supplier_name]\']');
                if (qty) qty.value = item.quantity ?? '';
                if (ordered) {
                    const hasOrdered = item.ordered_qty != null && item.ordered_qty !== '';
                    ordered.value = hasOrdered ? item.ordered_qty : '';
                    if (hasOrdered && window.rrLockOrderedCell) {
                        window.rrLockOrderedCell(ordered);
                    } else if (!hasOrdered && window.rrUnlockOrderedCell) {
                        window.rrUnlockOrderedCell(ordered);
                    }
                }
                if (damaged) damaged.value = '';
                if (serialNumber) serialNumber.value = item.serial_number ?? '';
                if (brand) brand.value = item.brand ?? '';
                if (unit) {
                    const hasUnit = item.unit != null && String(item.unit).trim() !== '';
                    unit.value = hasUnit ? item.unit : '';
                    unit.dispatchEvent(new Event('input', { bubbles: true }));
                    if (hasUnit && window.rrLockUnitCell) {
                        window.rrLockUnitCell(unit);
                    } else if (!hasUnit && window.rrUnlockUnitCell) {
                        window.rrUnlockUnitCell(unit);
                    }
                }
                if (article) article.value = item.article ?? '';
                const equipment = form.querySelector('[name=\'items[' + i + '][equipment_id]\']');
                if (equipment) equipment.value = item.equipment_id ? String(item.equipment_id) : '';
                if (unitPrice) {
                    const rawP = String(item.unit_price ?? '').replace(/,/g, '').trim();
                    const numP = rawP !== '' ? Number(rawP) : NaN;
                    unitPrice.value = Number.isFinite(numP)
                        ? numP.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
                        : '';
                }
                if (supplier) supplier.value = item.supplier_id ? String(item.supplier_id) : '';
                if (supplierHidden) supplierHidden.value = item.supplier_id ? String(item.supplier_id) : '';
                if (supplierNameInput) supplierNameInput.value = item.supplier_name || '';
            }
            const isCa = this.isCashAdvance(this.selectedFundingKey);
            if (window.rrSetHeaderSupplierLocked) {
                window.rrSetHeaderSupplierLocked(form, !isCa);
            }
            if (window.rrSetSupplierEditable) {
                window.rrSetSupplierEditable(form, isCa);
            }
            if (window.rrSyncReceivedFromSuppliers && isCa) {
                window.rrSyncReceivedFromSuppliers(form);
            }
            if (window.rrApplyProcurementFieldLocks) {
                window.rrApplyProcurementFieldLocks(form, isCa ? 'cash_advance' : 'direct');
            }
            if (window.rrSyncOrFromItems && isCa) {
                window.rrSyncOrFromItems(form);
            }
            if (window.rrRefreshConditions) window.rrRefreshConditions(form);
        },

        printRr(id) {
            const sheetId = 'rr-print-' + id;
            if (window.purchaserPrintSheet) {
                window.purchaserPrintSheet(sheetId, 'rr-print-active');
                return;
            }
            const sheet = document.getElementById(sheetId);
            if (sheet) {
                document.querySelectorAll('.rr-print-sheet').forEach(function (el) {
                    el.classList.remove('rr-print-active');
                });
                sheet.classList.add('rr-print-active');
            }
            window.print();
        }
    }"
    x-init="
        if (@js((int) ($editRrId ?? 0)) > 0) {
            $nextTick(() => openEdit(@js((int) ($editRrId ?? 0))));
        }
        if (createOpen) {
            $nextTick(() => {
                bindDocSig('rr-create', 'Received by signature');
                if (@js((string) ($selectedFundingKey ?? ''))) applyRfcPrefill(@js((string) ($selectedFundingKey ?? '')));
            });
        }
    "
    @keydown.escape.window="if (document.getElementById('purConfirmOverlay')) return; if (createOpen) { guardClose('create'); } else if (editOpen) { guardClose('edit'); } else { closeAll(); }"
    class="space-y-6"
>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <nav class="pur-tabs !mb-0" aria-label="RR list view">
            <a
                href="{{ route(($pp ?? 'purchaser').'.rr.index') }}"
                class="pur-tab {{ !$archiveView ? 'is-active' : '' }}"
            >
                <i data-lucide="file-stack" class="h-3.5 w-3.5"></i>
                Active
            </a>
            <a
                href="{{ route(($pp ?? 'purchaser').'.rr.index', ['view' => 'archive']) }}"
                class="pur-tab {{ $archiveView ? 'is-active' : '' }}"
            >
                <i data-lucide="archive" class="h-3.5 w-3.5"></i>
                Archive
            </a>
        </nav>

        <div class="flex flex-wrap items-center gap-2">
            @include('layouts.partials.export-pdf-button', [
                'exportUrl' => route(($pp ?? 'purchaser').'.rr.export-pdf', array_filter([
                    'view' => !empty($archiveView) ? 'archive' : null,
                    'search' => request('search') ?: null,
                    'status' => request('status') ?: null,
                ])),
            ])
            @unless($archiveView)
                <button
                    type="button"
                    @click="emptyOpen = true; $nextTick(() => window.lucide && window.lucide.createIcons())"
                    class="inline-flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-4 py-2.5 text-[13px] font-medium text-gray-700 transition hover:bg-gray-50"
                >
                    <i data-lucide="printer" class="h-4 w-4"></i>
                    Print blank RR
                </button>
                <button
                    type="button"
                    @click="openCreate()"
                    class="inline-flex items-center gap-2 rounded-lg bg-[#0025cc] px-4 py-2.5 text-[13px] font-semibold text-white shadow-sm transition hover:bg-blue-800"
                >
                    <i data-lucide="plus" class="h-4 w-4"></i>
                    Create RR
                </button>
            @endunless
        </div>
    </div>


    @php
        $rrHasFilters = request()->filled('search')
            || request()->filled('status')
            || request()->filled('date')
            || request()->filled('completeness');
        $rrClearUrl = $archiveView
            ? route(($pp ?? 'purchaser').'.rr.index', ['view' => 'archive'])
            : route(($pp ?? 'purchaser').'.rr.index');
    @endphp

    <div class="pur-card">
        @if(!empty($attentionFocus))
            <div class="px-5 pt-5">
                @include('partials.attention-focus-chip', ['focus' => $attentionFocus, 'total' => $reports->total()])
            </div>
        @endif
        <div class="border-b border-gray-100 px-5 py-5">
            <div class="flex flex-col gap-4">
                <div>
                    <div class="flex items-center gap-3">
                        <h2 class="text-base font-semibold text-gray-950">
                            {{ $archiveView ? 'Archived RR' : 'RR Records' }}
                        </h2>
                        <span class="rounded-full bg-gray-100 px-2.5 py-1 text-[11px] font-semibold text-gray-500">
                            {{ $reports->total() }}
                        </span>
                    </div>
                </div>

                <form data-auto-filter
                    method="GET"
                    action="{{ route(($pp ?? 'purchaser').'.rr.index') }}"
                    role="search"
                    aria-label="Filter receiving reports"
                    class="flex flex-wrap items-center gap-2"
                >
                    @if(!empty($attentionFocus))
                        <input type="hidden" name="focus" value="{{ request('focus') }}">
                    @endif
                    @if($archiveView)
                        <input type="hidden" name="view" value="archive">
                    @endif
                    <div class="relative min-w-[12rem] flex-1">
                        <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m21 21-4.35-4.35m1.35-5.65a7 7 0 1 1-14 0 7 7 0 0 1 14 0Z" />
                        </svg>
                        <input
                            id="rr-search"
                            type="text"
                            name="search"
                            value="{{ request('search') }}"
                            placeholder="Search RR, RFC, supplier, invoice"
                            aria-label="Search receiving reports"
                            class="box-border h-9 w-full rounded-lg border border-gray-200 bg-gray-50 pl-10 pr-4 text-sm leading-none text-gray-700 outline-none transition focus:border-gray-300 focus:bg-white"
                        >
                    </div>

                    <select id="rr-payment" name="payment" aria-label="Filter by payment method" class="box-border h-9 shrink-0 rounded-lg border border-gray-200 bg-gray-50 px-3 text-sm leading-none text-gray-600 outline-none transition focus:border-gray-300 focus:bg-white">
                        <option value="">All payments</option>
                        <option value="direct_payment" @selected(request('payment') === 'direct_payment')>Direct Payment</option>
                        <option value="cash_installment" @selected(request('payment') === 'cash_installment')>Cash Installment</option>
                        <option value="cash_advance" @selected(request('payment') === 'cash_advance')>Cash Advance</option>
                    </select>

                    <select id="rr-status" name="status" aria-label="Filter by status" class="box-border h-9 shrink-0 rounded-lg border border-gray-200 bg-gray-50 px-3 text-sm leading-none text-gray-600 outline-none transition focus:border-gray-300 focus:bg-white">
                        <option value="">All statuses</option>
                        @foreach(['Draft','Submitted','Minor Revision','Incomplete','Completed','Returned'] as $status)
                            <option value="{{ $status }}" {{ request('status') === $status ? 'selected' : '' }}>{{ \App\Support\ProcurementStatus::label($status, 'rr') }}</option>
                        @endforeach
                    </select>

                    <select id="rr-completeness" name="completeness" aria-label="Filter by delivery completeness" class="box-border h-9 shrink-0 rounded-lg border border-gray-200 bg-gray-50 px-3 text-sm leading-none text-gray-600 outline-none transition focus:border-gray-300 focus:bg-white">
                        <option value="">Complete &amp; partial</option>
                        <option value="complete" @selected(($completeness ?? null) === 'complete')>Complete only</option>
                        <option value="incomplete" @selected(($completeness ?? null) === 'incomplete')>Partial receive only</option>
                    </select>

                    <input id="rr-date" type="date" name="date" value="{{ request('date') }}" aria-label="Filter by date" class="box-border h-9 shrink-0 rounded-lg border border-gray-200 bg-gray-50 px-3 text-sm leading-none text-gray-600 outline-none transition focus:border-gray-300 focus:bg-white">

                    <button
                        type="submit"
                        class="box-border inline-flex h-9 shrink-0 items-center justify-center gap-2 rounded-lg bg-[#0025cc] px-4 text-[13px] font-semibold leading-none text-white transition hover:bg-blue-800"
                    >
                        <i data-lucide="filter" class="h-4 w-4 shrink-0"></i>
                        Apply
                    </button>

                    @if($rrHasFilters)
                        <a
                            href="{{ $rrClearUrl }}"
                            class="box-border inline-flex h-9 shrink-0 items-center justify-center rounded-lg border border-gray-200 px-4 text-sm font-medium leading-none text-gray-600 transition hover:bg-gray-50"
                        >
                            Clear
                        </a>
                    @endif
                </form>
            </div>
        </div>

        <div id="purchaser-rr-list-panel" class="relative">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[1000px] text-sm">
                <thead class="bg-gray-50/70">
                    <tr class="border-b border-gray-100">
                        <th class="px-5 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">RR No.</th>
                        <th class="px-5 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">Request No.</th>
                        <th class="px-5 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">RFC</th>
                        <th class="px-5 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">Received from</th>
                        <th class="px-5 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">RR Date</th>
                        <th class="px-5 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">Status</th>
                        <th class="px-5 py-3 text-center text-xs font-medium uppercase tracking-wide text-gray-500">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 bg-white">
                    @php
                        $purRrDisplayGroups = [];
                        $purRrGroupIndex = [];
                        foreach ($reports as $rrItem) {
                            $reqKeyRaw = trim((string) ($rrItem->receiving_report_request_no ?? ($rrItem->request_check_request_no ?? '')));
                            $gKey = $reqKeyRaw !== '' ? ('pr-'.strtolower($reqKeyRaw)) : ('rr-'.$rrItem->receiving_report_id);
                            if (!isset($purRrGroupIndex[$gKey])) {
                                $purRrGroupIndex[$gKey] = count($purRrDisplayGroups);
                                $purRrDisplayGroups[] = [
                                    'key' => $gKey,
                                    'request_no' => $reqKeyRaw,
                                    'rows' => [],
                                ];
                            }
                            $purRrDisplayGroups[$purRrGroupIndex[$gKey]]['rows'][] = $rrItem;
                        }
                    @endphp
                    @forelse($purRrDisplayGroups as $rrGroup)
                        @php
                            $rrGroupRows = collect($rrGroup['rows']);
                            $rrGroupCount = $rrGroupRows->count();
                            $rrIsGrouped = $rrGroupCount > 1;
                            $rrGroupKey = $rrGroup['key'];
                        @endphp
                        @if($rrIsGrouped)
                            @php
                                $rrGroupUrgent = $rrGroupRows->contains(fn ($x) => \App\Support\DocumentUrgency::isUrgent('RR', $x));
                                $rrGroupSuppliers = $rrGroupRows->pluck('receiving_report_received_from')->filter()->unique()->values();
                                $rrGroupRfcs = $rrGroupRows->pluck('request_check_form_number')->filter()->unique()->values();
                                $rrGroupLatestDate = $rrGroupRows->pluck('receiving_report_date')->filter()->sortDesc()->first();
                                $rrGrpCompleted = $rrGroupRows->filter(fn ($x) => in_array(trim((string) ($x->receiving_report_status ?? '')), ['Completed', 'Accepted', 'Delivered'], true))->count();
                                $rrGrpIncomplete = $rrGroupRows->filter(fn ($x) => trim((string) ($x->receiving_report_status ?? '')) === 'Incomplete')->count();
                                $rrGrpReturned = $rrGroupRows->filter(fn ($x) => in_array(trim((string) ($x->receiving_report_status ?? '')), ['Minor Revision', 'Returned', 'For revision'], true))->count();
                                $rrGrpPending = $rrGroupRows->filter(fn ($x) => in_array(trim((string) ($x->receiving_report_status ?? '')), ['Pending', 'Submitted', 'Resubmitted', 'Under Review', 'In Review'], true))->count();
                                $rrGrpDraft = $rrGroupRows->filter(fn ($x) => trim((string) ($x->receiving_report_status ?? '')) === 'Draft')->count();
                                $rrGrpBadge = match (true) {
                                    $rrGrpCompleted === $rrGroupCount => [
                                        'pill' => 'Completed',
                                        'sub' => 'All '.$rrGroupCount.' verified',
                                        'bg' => '#ecfdf5', 'fg' => '#047857', 'border' => '#a7f3d0', 'dot' => '#059669',
                                    ],
                                    $rrGrpIncomplete > 0 => [
                                        'pill' => 'Partial Receive',
                                        'sub' => $rrGrpIncomplete.' of '.$rrGroupCount.' with Back Order',
                                        'bg' => '#fffbeb', 'fg' => '#b45309', 'border' => '#fde68a', 'dot' => '#d97706',
                                    ],
                                    $rrGrpReturned > 0 => [
                                        'pill' => 'Returned',
                                        'sub' => $rrGrpReturned.' of '.$rrGroupCount.' for revision',
                                        'bg' => '#fff7ed', 'fg' => '#c2410c', 'border' => '#fed7aa', 'dot' => '#ea580c',
                                    ],
                                    $rrGrpPending > 0 => [
                                        'pill' => 'Pending',
                                        'sub' => $rrGrpPending.' of '.$rrGroupCount.' for Second Count',
                                        'bg' => '#f0f9ff', 'fg' => '#0369a1', 'border' => '#bae6fd', 'dot' => '#0284c7',
                                    ],
                                    default => [
                                        'pill' => 'In Preparation',
                                        'sub' => ($rrGrpDraft > 0 ? $rrGrpDraft : $rrGroupCount).' of '.$rrGroupCount.' draft',
                                        'bg' => '#f1f5f9', 'fg' => '#475569', 'border' => '#cbd5e1', 'dot' => '#64748b',
                                    ],
                                };
                            @endphp
                            <tr
                                @click="toggleRrGroup('{{ $rrGroupKey }}')"
                                class="cursor-pointer bg-slate-50/60 transition hover:bg-slate-100/70"
                            >
                                <td class="px-5 py-4">
                                    <div class="flex items-center gap-3">
                                        <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-blue-200 bg-blue-50 text-[#0025cc]">
                                            <i data-lucide="layers" class="h-4 w-4"></i>
                                        </div>
                                        @php
                                            $rrGrpReqNorm = \App\Support\RequestExplorer::normalize((string) ($rrGroup['request_no'] ?? ''));
                                            $rrGrpPrSummary = ($prSummaries ?? [])[$rrGrpReqNorm] ?? null;
                                            $rrGrpTotalLegs = (int) ($rrGrpPrSummary['total_legs'] ?? 0);
                                            $rrGrpDoneLegs = (int) ($rrGrpPrSummary['completed_legs'] ?? 0);
                                            $rrGrpReadyRfcs = is_array($rrGrpPrSummary['ready_for_rr_rfc_ids'] ?? null)
                                                ? $rrGrpPrSummary['ready_for_rr_rfc_ids']
                                                : [];
                                        @endphp
                                        <div>
                                            <div class="flex flex-wrap items-center gap-2">
                                                <p class="font-semibold text-gray-900">{{ $rrGroup['request_no'] }}</p>
                                                <span class="inline-flex items-center rounded-full border border-blue-200 bg-blue-50 px-2 py-0.5 text-[11px] font-semibold text-[#0025cc]">{{ $rrGroupCount }} RRs</span>
                                                @if($rrGrpTotalLegs > 0)
                                                    <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-semibold {{ !empty($rrGrpPrSummary['is_complete']) ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-slate-200 bg-white text-slate-700' }}" title="Overall PR completion across all supplier legs">
                                                        PR: {{ $rrGrpDoneLegs }}/{{ $rrGrpTotalLegs }} done
                                                    </span>
                                                @endif
                                                @include('partials.ris-urgency-badge', ['urgent' => $rrGroupUrgent, 'size' => 'sm'])
                                            </div>
                                            <p class="mt-0.5 text-[11px] text-gray-400">
                                                Click to expand individual RRs
                                                @if(!$archiveView && count($rrGrpReadyRfcs) > 0)
                                                    · <a href="{{ route(($pp ?? 'purchaser').'.rr.index', ['batch_rfcs' => implode(',', $rrGrpReadyRfcs)]) }}" @click.stop class="font-semibold text-[#0025cc] hover:underline">Create {{ count($rrGrpReadyRfcs) }} remaining {{ count($rrGrpReadyRfcs) === 1 ? 'RR' : 'RRs' }}</a>
                                                @endif
                                            </p>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-5 py-4">
                                    @include('partials.procurement-request-no', ['requestNo' => $rrGroup['request_no'], 'inline' => true, 'showLabel' => false])
                                </td>
                                <td class="px-5 py-4 text-gray-600">
                                    {{ $rrGroupRfcs->count() === 1 ? $rrGroupRfcs->first() : ($rrGroupRfcs->count().' RFCs') }}
                                </td>
                                <td class="px-5 py-4 text-gray-600">
                                    {{ $rrGroupSuppliers->count() === 1 ? $rrGroupSuppliers->first() : ($rrGroupSuppliers->count().' suppliers') }}
                                </td>
                                <td class="whitespace-nowrap px-5 py-4 text-gray-600">
                                    {{ $rrGroupLatestDate ? \Carbon\Carbon::parse($rrGroupLatestDate)->format('M d, Y') : '—' }}
                                </td>
                                <td class="px-5 py-4">
                                    <div class="inline-flex flex-col items-start">
                                        <span
                                            class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-0.5 text-[11px] font-bold"
                                            style="background:{{ $rrGrpBadge['bg'] }};color:{{ $rrGrpBadge['fg'] }};border-color:{{ $rrGrpBadge['border'] }};"
                                        >
                                            <span class="h-1.5 w-1.5 shrink-0 rounded-full" style="background:{{ $rrGrpBadge['dot'] }};"></span>
                                            <span>{{ $rrGrpBadge['pill'] }}</span>
                                        </span>
                                        <span class="mt-1 whitespace-nowrap text-[11px] font-medium leading-tight text-slate-500">{{ $rrGrpBadge['sub'] }}</span>
                                    </div>
                                </td>
                                <td class="px-5 py-4">
                                    @php
                                        $rrGrpSubmittable = !$archiveView
                                            ? $rrGroupRows->filter(fn ($x) => in_array(trim((string) ($x->receiving_report_status ?? '')), ['Draft', 'Minor Revision'], true))
                                                ->map(fn ($x) => [
                                                    'id' => (int) $x->receiving_report_id,
                                                    'rr' => (string) ($x->receiving_report_form_number ?: ('RR #'.$x->receiving_report_id)),
                                                    'rfc' => (string) ($x->request_check_form_number ?? ''),
                                                    'supplier' => (string) ($x->receiving_report_received_from ?: 'Supplier'),
                                                    'payment' => (string) ($x->funding_type_label ?: \App\Support\ProcurementPaymentPath::label($x->authority_purchase_payment_path ?? ($x->request_check_funding_type ?? null)) ?: 'Direct Payment'),
                                                ])
                                                ->values()
                                                ->all()
                                            : [];
                                        $rrGrpSubmittableCount = count($rrGrpSubmittable);
                                    @endphp
                                    <div class="flex items-center justify-center gap-1.5" @click.stop>
                                        @if($rrGrpSubmittableCount >= 2)
                                            <button
                                                type="button"
                                                @click='openBatchSubmitModal(@json($rrGroup["request_no"] ?: "Receiving Reports"), @json($rrGrpSubmittable))'
                                                class="relative inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg shadow-sm transition"
                                                style="background:#059669;color:#ffffff;"
                                                onmouseenter="this.style.background='#047857'"
                                                onmouseleave="this.style.background='#059669'"
                                                title="Submit RRs for Second Count ({{ $rrGrpSubmittableCount }} ready)"
                                                aria-label="Submit RRs for Second Count ({{ $rrGrpSubmittableCount }} ready)"
                                            >
                                                <i data-lucide="send" class="h-4 w-4"></i>
                                                <span class="absolute -right-1.5 -top-1.5 inline-flex h-4 min-w-[16px] items-center justify-center rounded-full bg-amber-500 px-1 text-[10px] font-bold leading-none text-white ring-2 ring-white">{{ $rrGrpSubmittableCount }}</span>
                                            </button>
                                        @endif
                                        <button
                                            type="button"
                                            @click.stop="toggleRrGroup('{{ $rrGroupKey }}')"
                                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-gray-200 bg-white text-gray-500 transition hover:bg-gray-50 hover:text-gray-900"
                                            :aria-expanded="isRrGroupOpen('{{ $rrGroupKey }}') ? 'true' : 'false'"
                                            title="Expand RRs"
                                            aria-label="Expand RRs"
                                        >
                                            <i data-lucide="chevron-right" class="h-4 w-4 transition-transform duration-150" :class="isRrGroupOpen('{{ $rrGroupKey }}') ? 'rotate-90' : ''"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @endif
                        @foreach($rrGroupRows as $rr)
                        @php
                            $editable = in_array($rr->receiving_report_status, ['Draft','Minor Revision'], true) && !$archiveView;
                            $rrFundLabel = $rr->funding_type_label ?? \App\Support\ProcurementPaymentPath::label(
                                $rr->authority_purchase_payment_path ?? ($rr->request_check_funding_type ?? null)
                            );
                            $rrIsCashAdvance = !empty($rr->requires_liquidation)
                                || \App\Support\ProcurementPaymentPath::requiresLiquidation(
                                    $rr->authority_purchase_payment_path ?? ($rr->request_check_funding_type ?? null)
                                );
                        @endphp
                        <tr
                            @if($rrIsGrouped) x-show="isRrGroupOpen('{{ $rrGroupKey }}')" x-cloak @endif
                            class="transition {{ $rrIsGrouped ? 'bg-slate-50/30 hover:bg-slate-50/80' : 'hover:bg-gray-50/70' }}"
                        >
                            <td class="relative px-5 py-4 {{ $rrIsGrouped ? 'pl-14' : '' }}">
                                @if($rrIsGrouped)
                                    <span class="pointer-events-none absolute left-[37px] top-0 w-px bg-slate-200 {{ $loop->last ? 'h-1/2' : 'h-full' }}" aria-hidden="true"></span>
                                    <span class="pointer-events-none absolute left-[37px] top-1/2 h-px w-4 bg-slate-200" aria-hidden="true"></span>
                                @endif
                                <div class="flex items-center gap-3">
                                    @unless($rrIsGrouped)
                                        <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-gray-200 bg-gray-50 text-gray-500">
                                            <i data-lucide="package-check" class="h-4 w-4"></i>
                                        </div>
                                    @endunless
                                    <div>
                                        <div class="flex flex-wrap items-center gap-2">
                                            <p class="font-semibold text-gray-900">{{ $rr->receiving_report_form_number ?: '—' }}</p>
                                            @include('partials.ris-urgency-badge', [
                                                'urgent' => \App\Support\DocumentUrgency::isUrgent('RR', $rr),
                                                'size' => 'sm',
                                                'title' => 'Inherited from linked RIS',
                                            ])
                                            @if(!empty($rr->receiving_report_petty_cash_id))
                                                @php
                                                    $pcIsReimb = strtolower((string) ($rr->petty_cash_type ?? '')) === 'reimbursement';
                                                @endphp
                                                <span class="inline-flex items-center rounded-md border px-2 py-0.5 text-[11px] font-semibold {{ $pcIsReimb ? 'border-amber-200 bg-amber-50 text-amber-700' : 'border-blue-200 bg-blue-50 text-[#0025cc]' }}">
                                                    {{ $pcIsReimb ? 'Reimbursement' : 'Petty Cash' }}
                                                </span>
                                            @else
                                                @include('partials.payment-method-badge', [
                                                    'path' => $rr->authority_purchase_payment_path ?? ($rr->request_check_funding_type ?? null),
                                                    'size' => 'sm',
                                                ])
                                            @endif
                                        </div>
                                        @if(($rr->open_back_orders ?? 0) > 0 || ($rr->replacement_rows ?? 0) > 0)
                                            <p class="mt-0.5 text-xs text-gray-400">
                                                @if(($rr->open_back_orders ?? 0) > 0)
                                                    <span class="rounded bg-amber-50 px-1.5 py-0.5 font-medium text-amber-700">{{ $rr->receiving_report_status === 'Incomplete' ? '' : 'Partial Receive · ' }}{{ $rr->open_back_orders }} back order{{ $rr->open_back_orders === 1 ? '' : 's' }}</span>
                                                @endif
                                                @if(($rr->replacement_rows ?? 0) > 0)
                                                    <span class="ml-1 rounded bg-sky-50 px-1.5 py-0.5 font-medium text-sky-700">{{ $rr->replacement_rows }} replacement row{{ $rr->replacement_rows === 1 ? '' : 's' }}</span>
                                                @endif
                                            </p>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-4">
                                @php
                                    $rrDisplayReqNo = filled($rr->receiving_report_request_no ?? null)
                                        ? $rr->receiving_report_request_no
                                        : ($rr->petty_cash_form_number ?? null);
                                @endphp
                                @include('partials.procurement-request-no', ['requestNo' => $rrDisplayReqNo, 'inline' => true, 'showLabel' => false])
                                @if(blank($rrDisplayReqNo))
                                    <span class="text-xs text-gray-400">—</span>
                                @endif
                            </td>
                            <td class="px-5 py-4 text-gray-600">
                                @if(filled($rr->request_check_form_number ?? null))
                                    {{ $rr->request_check_form_number }}
                                @elseif(!empty($rr->receiving_report_petty_cash_id))
                                    <span class="text-xs text-gray-400">Petty Cash Voucher</span>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-5 py-4 text-gray-600">{{ $rr->receiving_report_received_from ?: '—' }}</td>
                            <td class="whitespace-nowrap px-5 py-4 text-gray-600">{{ $rr->receiving_report_date ? \Carbon\Carbon::parse($rr->receiving_report_date)->format('M d, Y') : '—' }}</td>
                            <td class="px-5 py-4">
                                @php
                                    $rrRawStatus = trim((string) ($rr->receiving_report_status ?? ''));
                                    $rrRowItems = collect(($items ?? collect())->get($rr->receiving_report_id, collect()));
                                    $rrOrderedTotal = 0;
                                    $rrGoodReceivedTotal = 0;
                                    if ($rrRawStatus === 'Incomplete') {
                                        foreach ($rrRowItems as $ri) {
                                            $isRepl = !empty($ri->receiving_report_item_back_order_id);
                                            if (!$isRepl) {
                                                $rrOrderedTotal += (int) ($ri->receiving_report_item_ordered_qty ?? $ri->receiving_report_item_quantity ?? 0);
                                            }
                                            $rawQty = (int) ($ri->receiving_report_item_quantity ?? 0);
                                            $dmgQty = (int) ($ri->receiving_report_item_damaged_qty ?? 0);
                                            $isVerified = !property_exists($ri, 'receiving_report_item_verified') || !empty($ri->receiving_report_item_verified);
                                            if ($isVerified) {
                                                $rrGoodReceivedTotal += max(0, $rawQty - $dmgQty);
                                            }
                                        }
                                    }
                                    $rrBackOrderQty = max(0, $rrOrderedTotal - min($rrGoodReceivedTotal, $rrOrderedTotal));
                                    $rrIsPettyCash = ! empty($rr->receiving_report_petty_cash_id);
                                    $rrPcLiquidated = $rrIsPettyCash && in_array((string) ($rr->petty_cash_status ?? ''), ['Liquidated', 'Completed', 'Approved'], true);
                                    $rrIsPurchaserCa = ! $rrIsPettyCash && $rrIsCashAdvance;
                                    $rrBadge = match (true) {
                                        $rrRawStatus === 'Draft' => [
                                            'pill' => 'In Preparation',
                                            'sub' => 'Draft',
                                            'bg' => '#f1f5f9', 'fg' => '#475569', 'border' => '#cbd5e1', 'dot' => '#64748b',
                                        ],
                                        in_array($rrRawStatus, ['Pending', 'Submitted', 'Resubmitted', 'Under Review', 'In Review'], true) => [
                                            'pill' => 'For Second Count',
                                            'sub' => 'With Receiving Officer',
                                            'bg' => '#f0f9ff', 'fg' => '#0369a1', 'border' => '#bae6fd', 'dot' => '#0369a1',
                                        ],
                                        $rrRawStatus === 'Incomplete' => [
                                            'pill' => 'Partial Receive',
                                            'sub' => $rrOrderedTotal > 0 ? ('Back Order '.$rrBackOrderQty.' of '.$rrOrderedTotal.' '.\Illuminate\Support\Str::plural('item', $rrOrderedTotal)) : 'With Back Order',
                                            'bg' => '#fffbeb', 'fg' => '#b45309', 'border' => '#fde68a', 'dot' => '#b45309',
                                        ],
                                        in_array($rrRawStatus, ['Completed', 'Accepted', 'Delivered'], true) && $rrIsPettyCash && ! $rrPcLiquidated => [
                                            'pill' => 'Completed',
                                            'sub' => 'With Petty Cash Officer for Liquidation',
                                            'bg' => '#ecfdf5', 'fg' => '#047857', 'border' => '#a7f3d0', 'dot' => '#059669',
                                        ],
                                        in_array($rrRawStatus, ['Completed', 'Accepted', 'Delivered'], true) && $rrIsPettyCash => [
                                            'pill' => 'Completed',
                                            'sub' => 'Liquidated & Verified',
                                            'bg' => '#ecfdf5', 'fg' => '#047857', 'border' => '#a7f3d0', 'dot' => '#059669',
                                        ],
                                        in_array($rrRawStatus, ['Completed', 'Accepted', 'Delivered'], true) && $rrIsPurchaserCa && empty($rr->has_liq) => [
                                            'pill' => 'Needs Liquidation',
                                            'sub' => 'Verified · Create Liquidation Report',
                                            'bg' => '#fffbeb', 'fg' => '#b45309', 'border' => '#fde68a', 'dot' => '#b45309',
                                        ],
                                        in_array($rrRawStatus, ['Completed', 'Accepted', 'Delivered'], true) && $rrIsPurchaserCa && ($rr->liq_status ?? null) !== 'Approved' => [
                                            'pill' => 'For Verification',
                                            'sub' => in_array($rr->liq_status ?? '', ['Draft', 'Minor Revision'], true) ? 'Liquidation in progress' : 'With Accounting',
                                            'bg' => '#eff6ff', 'fg' => '#1d4ed8', 'border' => '#bfdbfe', 'dot' => '#1d4ed8',
                                        ],
                                        in_array($rrRawStatus, ['Completed', 'Accepted', 'Delivered'], true) && $rrIsPurchaserCa => [
                                            'pill' => 'Completed',
                                            'sub' => 'Liquidated & Verified',
                                            'bg' => '#ecfdf5', 'fg' => '#047857', 'border' => '#a7f3d0', 'dot' => '#059669',
                                        ],
                                        in_array($rrRawStatus, ['Completed', 'Accepted', 'Delivered'], true) => [
                                            'pill' => 'Completed',
                                            'sub' => 'Verified · No liquidation required',
                                            'bg' => '#ecfdf5', 'fg' => '#047857', 'border' => '#a7f3d0', 'dot' => '#059669',
                                        ],
                                        in_array($rrRawStatus, ['Minor Revision', 'Returned', 'For revision'], true) => [
                                            'pill' => 'Returned',
                                            'sub' => 'For revision',
                                            'bg' => '#fff7ed', 'fg' => '#c2410c', 'border' => '#fed7aa', 'dot' => '#ea580c',
                                        ],
                                        default => [
                                            'pill' => \App\Support\ProcurementStatus::label($rrRawStatus, 'rr'),
                                            'sub' => '',
                                            'bg' => '#fef2f2', 'fg' => '#b91c1c', 'border' => '#fecaca', 'dot' => '#dc2626',
                                        ],
                                    };
                                @endphp
                                <div class="inline-flex flex-col items-start">
                                    <span
                                        class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-0.5 text-[11px] font-bold"
                                        style="background:{{ $rrBadge['bg'] }};color:{{ $rrBadge['fg'] }};border-color:{{ $rrBadge['border'] }};"
                                    >
                                        <span class="h-1.5 w-1.5 shrink-0 rounded-full" style="background:{{ $rrBadge['dot'] }};"></span>
                                        <span>{{ $rrBadge['pill'] }}</span>
                                    </span>
                                    @if($rrBadge['sub'] !== '')
                                        <span class="mt-1 whitespace-nowrap text-[11px] font-medium leading-tight text-slate-500">
                                            {{ $rrBadge['sub'] }}
                                        </span>
                                    @endif
                                    @if(in_array($rrRawStatus, ['Completed', 'Accepted', 'Delivered'], true))
                                        @php
                                            $rrStockInfo = \App\Support\ProcurementPrTracker::stockingStatusByRrIds([(int) $rr->receiving_report_id])[(int) $rr->receiving_report_id] ?? null;
                                            $rrStockLabel = $rrStockInfo['label'] ?? 'Pending Stocking';
                                            $rrStockDone = !empty($rrStockInfo['fully_stocked']);
                                        @endphp
                                        @if($rrStockDone)
                                            <span class="mt-1 inline-flex items-center gap-1 rounded-md bg-emerald-50 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-700 ring-1 ring-emerald-200">
                                                Inventory Recorded
                                            </span>
                                        @elseif(\App\Support\RoleAccess::isAdmin(auth()->user()))
                                            <a href="{{ url('/admin/equipment/all') }}"
                                               class="mt-1 inline-flex items-center gap-1 rounded-md bg-amber-50 px-1.5 py-0.5 text-[10px] font-semibold text-amber-700 ring-1 ring-amber-200 transition hover:bg-amber-100"
                                               title="Go to Equipment Inventory to stock verified items from this RR">
                                                {{ $rrStockLabel }} →
                                            </a>
                                        @else
                                            <span class="mt-1 inline-flex items-center gap-1 rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-600 ring-1 ring-slate-200">
                                                {{ $rrStockLabel }}
                                            </span>
                                        @endif
                                    @endif
                                </div>
                            </td>
                            <td class="px-5 py-4">
                                @php
                                    $rrNeedsLiq = !$archiveView
                                        && $rr->receiving_report_status === 'Completed'
                                        && empty($rr->receiving_report_petty_cash_id)
                                        && !empty($rr->requires_liquidation)
                                        && empty($rr->has_liq);
                                    $rrHasOpenBo = !$archiveView && ($rr->open_back_orders ?? 0) > 0;
                                @endphp
                                <div class="flex flex-wrap items-center justify-end gap-1.5">
                                    @if($rrNeedsLiq)
                                        <button
                                            type="button"
                                            @click="openView({{ $rr->receiving_report_id }})"
                                            class="relative inline-flex h-9 w-9 items-center justify-center rounded-lg bg-[#0025cc] text-white transition hover:bg-[#001db3]"
                                            title="Create Liquidation"
                                            aria-label="Create Liquidation"
                                        >
                                            <i data-lucide="file-plus-2" class="h-4 w-4"></i>
                                            <span class="pointer-events-none absolute -right-1 -top-1 flex h-2.5 w-2.5">
                                                <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-amber-400 opacity-75"></span>
                                                <span class="relative inline-flex h-2.5 w-2.5 rounded-full bg-amber-500 ring-2 ring-white"></span>
                                            </span>
                                        </button>
                                    @elseif($rrHasOpenBo)
                                        <button
                                            type="button"
                                            @click="openView({{ $rr->receiving_report_id }})"
                                            class="relative inline-flex h-9 w-9 items-center justify-center rounded-lg border border-amber-200 bg-amber-50 text-amber-700 transition hover:bg-amber-100"
                                            title="Back orders ({{ $rr->open_back_orders }} open)"
                                            aria-label="Back orders"
                                        >
                                            <i data-lucide="package-x" class="h-4 w-4"></i>
                                            <span class="pointer-events-none absolute -right-1 -top-1 flex h-2.5 w-2.5">
                                                <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-amber-400 opacity-75"></span>
                                                <span class="relative inline-flex h-2.5 w-2.5 rounded-full bg-amber-500 ring-2 ring-white"></span>
                                            </span>
                                        </button>
                                    @else
                                        <button type="button" @click="openView({{ $rr->receiving_report_id }})" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-gray-200 bg-white text-gray-600 transition hover:border-gray-300 hover:bg-gray-50 hover:text-gray-900" title="View" aria-label="View"><i data-lucide="eye" class="h-4 w-4"></i></button>
                                    @endif
                                    <button
                                        type="button"
                                        data-share-doc-type="rr"
                                        data-share-doc-id="{{ (int) $rr->receiving_report_id }}"
                                        data-share-doc-label="{{ \App\Support\RequestExplorer::shareUiLabel('rr', $rr->receiving_report_form_number ?? null) }}"
                                        class="js-share-document inline-flex h-9 w-9 items-center justify-center rounded-lg border border-gray-200 bg-white text-gray-600 transition hover:border-gray-300 hover:bg-gray-50 hover:text-gray-900"
                                        title="Share to Messages"
                                        aria-label="Share to Messages"
                                    >
                                        <i data-lucide="share-2" class="h-4 w-4"></i>
                                    </button>
                                    <button type="button" @click="printRr({{ $rr->receiving_report_id }})" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-gray-200 bg-white text-gray-600 transition hover:border-gray-300 hover:bg-gray-50 hover:text-gray-900" title="Print" aria-label="Print"><i data-lucide="printer" class="h-4 w-4"></i></button>
                                    @if($editable)
                                        <button type="button" @click="openEdit({{ $rr->receiving_report_id }})" class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-[#0025cc] text-white transition hover:bg-[#001db3]" title="Edit" aria-label="Edit"><i data-lucide="pencil" class="h-4 w-4"></i></button>
                                        @php
                                            $rrSubmitLabel = $rr->receiving_report_status === 'Minor Revision'
                                                ? 'Resubmit for Second Count'
                                                : 'Submit for Second Count';
                                        @endphp
                                        <form
                                            method="POST"
                                            action="{{ route(($pp ?? 'purchaser').'.rr.submit', $rr->receiving_report_id) }}"
                                            data-pur-confirm="{{ $rr->receiving_report_status === 'Minor Revision' ? 'Resubmit this Receiving Report for review?' : 'Submit this Receiving Report for review?' }}"
                                            data-pur-confirm-title="{{ $rr->receiving_report_status === 'Minor Revision' ? 'Resubmit RR' : 'Submit RR' }}"
                                            data-pur-confirm-ok="{{ $rr->receiving_report_status === 'Minor Revision' ? 'Resubmit' : 'Submit' }}"
                                            data-pur-confirm-reviewer-role="Receiving Officer"
                                            class="inline-flex"
                                        >
                                            @csrf
                                            <button
                                                type="submit"
                                                class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg shadow-sm transition"
                                                style="background:#059669;color:#ffffff;"
                                                onmouseenter="this.style.background='#047857'"
                                                onmouseleave="this.style.background='#059669'"
                                                title="{{ $rrSubmitLabel }}"
                                                aria-label="{{ $rrSubmitLabel }}"
                                            >
                                                <i data-lucide="send" class="h-4 w-4"></i>
                                            </button>
                                        </form>
                                    @endif
                                    @if(!$archiveView && $rr->receiving_report_status === 'Completed' && !empty($rr->requires_liquidation))
                                        @if($rr->has_liq)
                                            <span class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-700" title="Liquidation Created" aria-label="Liquidation Created"><i data-lucide="circle-check" class="h-4 w-4"></i></span>
                                        @endif
                                    @elseif(!$archiveView && $rr->receiving_report_status === 'Completed' && empty($rr->requires_liquidation))
                                        <span class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-700" title="Workflow complete" aria-label="Workflow complete"><i data-lucide="circle-check" class="h-4 w-4"></i></span>
                                    @endif
                                    @php
                                        // Hide archive while liquidation still needs to be created.
                                        $canArchiveRr = in_array($rr->receiving_report_status, ['Completed', 'Returned'], true)
                                            && ! $rrNeedsLiq
                                            && (
                                                $rr->receiving_report_status === 'Returned'
                                                || empty($rr->requires_liquidation)
                                                || ! empty($rr->has_liq)
                                            );
                                    @endphp
                                    @if($archiveView)
                                        <form method="POST" action="{{ route(($pp ?? 'purchaser').'.rr.restore', $rr->receiving_report_id) }}">
                                            @csrf
                                            <button type="submit" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-[#0025cc] transition hover:bg-slate-50" title="Restore" aria-label="Restore"><i data-lucide="archive-restore" class="h-4 w-4"></i></button>
                                        </form>
                                    @elseif($canArchiveRr)
                                        <form
                                            method="POST"
                                            action="{{ route(($pp ?? 'purchaser').'.rr.archive', $rr->receiving_report_id) }}"
                                            data-pur-confirm="Archive this Receiving Report?"
                                            data-pur-confirm-title="Archive RR"
                                            data-pur-confirm-ok="Archive"
                                            data-pur-confirm-kind="archive"
                                        >
                                            @csrf
                                            <button type="submit" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-[#007a3f] transition hover:bg-slate-50" title="Archive" aria-label="Archive"><i data-lucide="archive" class="h-4 w-4"></i></button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-16 text-center">
                                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-xl border border-gray-200 bg-gray-50 text-gray-400">
                                    <i data-lucide="package-check" class="h-5 w-5"></i>
                                </div>
                                <p class="mt-4 font-medium text-gray-700">No receiving reports found</p>
                                <p class="mt-1 text-sm text-gray-400">Create an RR or adjust the current filters.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="border-t border-gray-100 px-5 py-4">
            {{ $reports->links() }}
        </div>
        </div>
    </div>

    {{-- CREATE RR MODAL (outer scroll, same shell as ATP/RIS) --}}
    <template x-teleport="body">
    <div
        x-show="createOpen"
        x-cloak
        x-transition.opacity
        class="fixed inset-0 z-[1000] flex items-start justify-center overflow-y-auto bg-black/50"
        :class="modalFullscreen ? 'p-0' : 'p-3 sm:p-4 md:p-6'"
        x-effect="window.purDialog && window.purDialog.sync(createOpen, $el)"
        @keydown.tab="window.purDialog && window.purDialog.trap($event, $el)"
        role="dialog"
        aria-modal="true"
        aria-labelledby="rr-create-title"
    >
        <div
            x-on:click.self="guardClose('create')"
            class="flex min-h-full w-full justify-center"
        >
            @php $rrCreateEmpty = $eligibleRfcs->isEmpty(); @endphp
            <div
                @click.stop
                class="w-full bg-white transition-[max-width,border-radius,margin] duration-200"
                :class="modalFullscreen ? 'pur-modal-is-fullscreen my-0 min-h-[100dvh] max-w-none rounded-none shadow-none' : 'my-auto {{ $rrCreateEmpty ? 'max-w-md' : 'max-w-5xl' }} rounded-xl shadow-2xl'"
            >
                <div class="flex items-start justify-between gap-4 border-b border-gray-100 px-5 py-4 md:px-6">
                    <div class="flex items-center gap-3">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#0025cc] text-white">
                            <i data-lucide="package-check" class="h-5 w-5"></i>
                        </div>
                        <div>
                            <h3 id="rr-create-title" class="text-lg font-semibold tracking-tight text-slate-900">Create Receiving Report</h3>
                        </div>
                    </div>
                    <div class="flex shrink-0 items-center gap-1">
                        @unless($rrCreateEmpty)
                            @include('purchaser.partials.modal-fullscreen-button')
                        @endunless
                        <button type="button" @click="guardClose('create')" class="inline-flex h-9 w-9 items-center justify-center rounded-xl text-gray-400 transition hover:bg-gray-100 hover:text-gray-700" aria-label="Close">
                            <i data-lucide="x" class="h-4 w-4"></i>
                        </button>
                    </div>
                </div>
                @if($rrCreateEmpty)
                    <div class="px-5 py-5 text-sm leading-relaxed text-gray-600 md:px-6">
                        No approved Request for Check with released funds is available. Create RR only after Accounting releases the check. Use <strong>Print Empty RR</strong> for a blank paper form.
                    </div>
                @else
                    <form
                        method="POST"
                        action="{{ route(($pp ?? 'purchaser').'.rr.store') }}"
                        enctype="multipart/form-data"
                        x-ref="createForm"
                        x-on:submit="if (window.purchaserDocumentSignature && typeof window.purchaserDocumentSignature.flush === 'function') { window.purchaserDocumentSignature.flush(); }"
                    >
                        @csrf
                        <input type="hidden" name="save_action" value="draft">
                        <input type="hidden" name="batch_rfcs" :value="batchRrQueue.map((x) => x.rfc_id).join(',')">
                        <input type="hidden" name="batch_selected_rfcs" value="">
                        <input type="hidden" name="batch_drafts_json" value="">
                        <div id="batchOrFilesHost" class="hidden"></div>
                        <div x-show="batchRrQueue.length > 1" x-cloak class="border-b border-blue-100 bg-blue-50/70 px-5 py-3 md:px-6">
                            <div class="mx-auto flex w-full max-w-[1095px] flex-wrap items-center justify-between gap-2">
                                <div class="flex min-w-0 flex-1 flex-wrap items-center gap-2">
                                    <span class="inline-flex shrink-0 items-center rounded-full bg-[#0025cc] px-2.5 py-0.5 text-[11px] font-bold text-white" x-text="'RR ' + (batchRrIndex() + 1) + ' of ' + batchRrQueue.length"></span>
                                    <template x-if="batchRrQueue.length <= 3">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <template x-for="(item, idx) in batchRrQueue" :key="item.funding_key">
                                                <button
                                                    type="button"
                                                    @click="selectBatchRr(idx)"
                                                    class="inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1 text-xs font-medium transition"
                                                    :class="batchRrIndex() === idx ? 'border-[#0025cc] bg-white text-[#0025cc] shadow-sm' : 'border-blue-200/80 bg-white/60 text-slate-600 hover:bg-white'"
                                                >
                                                    <span class="font-semibold" x-text="(idx + 1) + '.'"></span>
                                                    <span class="max-w-[160px] truncate" x-text="item.supplier_name"></span>
                                                </button>
                                            </template>
                                        </div>
                                    </template>
                                    <template x-if="batchRrQueue.length >= 4">
                                        <select
                                            aria-label="Switch queued Receiving Report"
                                            :value="batchRrIndex()"
                                            @change="selectBatchRr(Number($event.target.value))"
                                            class="h-8 min-w-[220px] max-w-[380px] flex-1 rounded-lg border border-blue-200 bg-white px-2.5 text-xs font-semibold text-slate-800 shadow-sm outline-none focus:border-[#0025cc]"
                                        >
                                            <template x-for="(item, idx) in batchRrQueue" :key="'opt-' + item.funding_key">
                                                <option
                                                    :value="idx"
                                                    :selected="batchRrIndex() === idx"
                                                    x-text="(idx + 1) + '. ' + item.supplier_name + (item.rfc_number ? (' · ' + item.rfc_number) : '')"
                                                ></option>
                                            </template>
                                        </select>
                                    </template>
                                </div>
                                <div class="flex shrink-0 items-center gap-1.5">
                                    <button
                                        type="button"
                                        @click="prevBatchRr()"
                                        :disabled="batchRrIndex() <= 0"
                                        class="inline-flex h-8 items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                                    >
                                        <i data-lucide="chevron-left" class="h-3.5 w-3.5"></i>
                                        Prev
                                    </button>
                                    <button
                                        type="button"
                                        @click="nextBatchRr()"
                                        :disabled="batchRrIndex() >= batchRrQueue.length - 1"
                                        class="inline-flex h-8 items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                                    >
                                        Next
                                        <i data-lucide="chevron-right" class="h-3.5 w-3.5"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div class="bg-slate-100 p-3 md:p-5">
                            <div class="mx-auto mb-4 w-full max-w-[1095px]">
                                @php $createFundingKey = (string) old('receiving_report_funding_key', $selectedFundingKey ?? ''); @endphp
                                <div x-show="batchRrQueue.length <= 1">
                                    <label class="text-xs font-medium text-gray-500">Approved funding request · ATP <span class="text-red-500">*</span> <span class="font-normal text-gray-400">(required to create)</span></label>
                                    <select name="receiving_report_funding_key" required x-on:change="applyRfcPrefill($event.target.value)" class="mt-1 h-10 w-full rounded-lg border px-3 text-sm">
                                        <option value="">Select funding request and ATP</option>
                                        @foreach($eligibleRfcs as $rfc)
                                            @php
                                                $rfcFundLabel = \App\Support\ProcurementPaymentPath::label(
                                                    $rfc->authority_purchase_payment_path
                                                        ?? ($rfc->request_check_funding_type ?? null)
                                                );
                                            @endphp
                                            <option value="{{ $rfc->funding_key }}" {{ $createFundingKey === $rfc->funding_key ? 'selected' : '' }}>
                                                {{ $rfc->request_check_form_number }} @if($rfc->authority_purchase_form_number)· {{ $rfc->authority_purchase_form_number }}@endif
                                                @if($rfcFundLabel && $rfcFundLabel !== 'Not chosen') · {{ $rfcFundLabel }}@endif
                                                @if(!empty($rfc->is_multi_atp)) (one RR per ATP) @endif
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div
                                    x-show="batchRrQueue.length > 1"
                                    x-cloak
                                    class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white px-3.5 py-2.5 text-xs"
                                >
                                    <div class="flex flex-wrap items-center gap-2">
                                        <template x-if="requestNoFor(selectedFundingKey)">
                                            <a
                                                :href="requestUrlFor(selectedFundingKey) || '#'"
                                                target="_blank"
                                                rel="noopener"
                                                class="inline-flex items-center rounded-md border border-indigo-200 bg-indigo-50 px-2 py-0.5 text-[11px] font-bold tabular-nums text-indigo-800 transition hover:bg-indigo-100 hover:underline"
                                                title="Open full PR Completion Tracker"
                                                x-text="requestNoFor(selectedFundingKey)"
                                            ></a>
                                        </template>
                                        <span class="font-medium text-slate-500">Funding request · ATP:</span>
                                        <span
                                            class="font-semibold text-slate-900"
                                            x-text="[batchRrQueue[batchRrIndex()]?.rfc_number, batchRrQueue[batchRrIndex()]?.atp_number].filter(Boolean).join(' · ')"
                                        ></span>
                                    </div>
                                    <span
                                        x-show="batchRrQueue[batchRrIndex()]?.payment_label"
                                        class="inline-flex items-center rounded-full border border-blue-200 bg-blue-50 px-2.5 py-0.5 text-[11px] font-semibold text-[#0025cc]"
                                        x-text="batchRrQueue[batchRrIndex()]?.payment_label"
                                    ></span>
                                </div>
                                <div class="mt-3" x-show="referencesFor(selectedFundingKey).length || requestNoFor(selectedFundingKey)" x-cloak>
                                    <p class="text-xs font-medium text-slate-700">Approved reference</p>
                                    <div class="mt-2 flex flex-wrap items-center gap-2">
                                        <template x-if="batchRrQueue.length <= 1 && requestNoFor(selectedFundingKey)">
                                            <a
                                                :href="requestUrlFor(selectedFundingKey) || '#'"
                                                target="_blank"
                                                rel="noopener"
                                                class="inline-flex items-center rounded-lg border border-indigo-200 bg-indigo-50 px-2.5 py-1 text-[11px] font-bold tabular-nums text-indigo-800 hover:bg-indigo-100 hover:underline"
                                                title="Open full PR Completion Tracker"
                                                x-text="requestNoFor(selectedFundingKey)"
                                            ></a>
                                        </template>
                                        <template x-for="ref in referencesFor(selectedFundingKey)" :key="ref.url">
                                            <a :href="ref.url" target="_blank" rel="noopener" class="inline-flex items-center rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold tabular-nums text-[#0025cc] hover:bg-slate-50" x-text="ref.label"></a>
                                        </template>
                                    </div>
                                </div>
                                <p class="mt-1.5 text-xs text-slate-500" x-show="selectedFundingKey && isCashAdvance(selectedFundingKey)" x-cloak x-text="(rfcPrefill[selectedFundingKey] && rfcPrefill[selectedFundingKey].is_petty_cash) ? 'Petty Cash RR — select each item’s supplier below (Received from auto-fills); Official Receipt (OR) details are required and auto-sync to Petty Cash Officer liquidation.' : 'Cash Advance RR — Official Receipt (OR) details are required.'"></p>
                            </div>
                            @include('partials.receiving-report-paper', [
                                'editable' => true,
                                'rr' => null,
                                'rows' => collect(),
                                'allowMultiSupplier' => true,
                                'suppliers' => $suppliers ?? collect(),
                                'signKey' => 'rr-create',
                                'suggestedRrFormNumber' => $suggestedRrFormNumber ?? \App\Support\RrFormNumber::next(),
                                'showOrCard' => true,
                                'orCardAlpine' => 'isCashAdvance(selectedFundingKey)',
                                'fundingBadgeAlpine' => '!!selectedFundingKey',
                            ])
                            <div class="mx-auto mt-4 w-full max-w-[1095px] rounded-xl border border-slate-200 bg-white px-5 py-4 shadow-sm">
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">
                                    Remarks <span class="font-normal text-slate-400">(optional)</span>
                                </label>
                                <textarea
                                    name="receiving_report_remarks"
                                    rows="2"
                                    maxlength="{{ \App\Support\InputLimits::NOTES }}"
                                    placeholder="e.g. Missing units to be delivered next week, unit #2 screen cracked on arrival"
                                    class="w-full resize-y rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-slate-400"
                                >{{ old('receiving_report_remarks', '') }}</textarea>
                            </div>
                            <div id="purSigSlot-rr-create" class="mx-auto mt-4 w-full max-w-[1095px]"></div>
                        </div>
                        <div class="flex flex-wrap items-center justify-end gap-3 border-t border-gray-100 bg-gray-50 px-5 py-4 md:px-6">
                            <!--<p class="mr-auto max-w-sm text-[11px] text-slate-500">
                                Submit sends this Receiving Report to the Receiving Officer next.
                            </p>-->
                            <button type="button" @click="guardClose('create')" class="rounded-lg px-3 py-2 text-sm font-medium text-gray-600 transition hover:text-gray-950">
                                Cancel
                            </button>
                            <button
                                type="submit"
                                onclick="this.form.querySelector('input[name=save_action]').value='draft'"
                                class="rounded-lg border border-gray-300 bg-white px-5 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100"
                            >
                                {{ \App\Support\ProcurementDraftLabel::SAVE }}
                            </button>
                            <button
                                type="button"
                                @click="openRrSubmitConfirm($el, false)"
                                class="rounded-lg bg-[#0025cc] px-5 py-2 text-sm font-medium text-white hover:bg-blue-800"
                            >
                                Submit for Second Count
                            </button>
                        </div>
                    </form>
                @endif
            </div>
        </div>
    </div>
    </template>

    {{-- SUBMIT FOR SECOND COUNT CONFIRMATION MODAL --}}
    <template x-teleport="body">
        <div
            x-show="rrSubmitConfirmOpen"
            x-cloak
            @keydown.escape.window="if (rrSubmitConfirmOpen) rrSubmitConfirmOpen = false"
            class="fixed inset-0 flex items-center justify-center bg-black/50 p-4"
            style="z-index: 99999;"
            @click.self="rrSubmitConfirmOpen = false"
        >
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl" @click.stop>
                <h3 class="text-base font-bold text-slate-900" x-text="rrSubmitConfirmSummary.title"></h3>
                <p class="mt-2 text-sm text-slate-600">
                    This Receiving Report will be sent to the <strong class="text-slate-900" x-text="rrSubmitConfirmSummary.destination"></strong> for verification.
                </p>
                <div class="mt-4 space-y-1.5 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs">
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-slate-500">Received From</span>
                        <span class="truncate font-semibold text-slate-900" x-text="rrSubmitConfirmSummary.receivedFrom"></span>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-slate-500">Items</span>
                        <span class="font-semibold text-slate-900" x-text="rrSubmitConfirmSummary.itemCount"></span>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-slate-500">Submit To</span>
                        <span class="font-semibold text-[#0025cc]" x-text="rrSubmitConfirmSummary.destination"></span>
                    </div>
                </div>
                <template x-if="rrSubmitConfirmSummary.warnings && rrSubmitConfirmSummary.warnings.length > 0">
                    <div class="mt-3 space-y-1.5 rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-900">
                        <p class="font-semibold text-amber-800">Possible duplicate reference detected:</p>
                        <template x-for="(w, wIdx) in rrSubmitConfirmSummary.warnings" :key="wIdx">
                            <p class="leading-relaxed" x-text="w"></p>
                        </template>
                    </div>
                </template>
                <div class="mt-5 flex items-center justify-end gap-2">
                    <button
                        type="button"
                        @click="rrSubmitConfirmOpen = false"
                        class="rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        @click="confirmRrSubmit()"
                        class="rounded-lg bg-[#0025cc] px-4 py-2 text-sm font-semibold text-white hover:bg-[#001db3]"
                        x-text="rrSubmitConfirmSummary.okLabel"
                    ></button>
                </div>
            </div>
        </div>
    </template>

    @foreach($reports as $rr)
        @php
            $rrItems = $items->get($rr->receiving_report_id, collect())->values();
            $canEdit = in_array($rr->receiving_report_status, ['Draft','Minor Revision'], true) && !$archiveView;
        @endphp
        <template x-teleport="body">
        <div
            x-show="viewOpen && selectedRr === {{ $rr->receiving_report_id }}"
            x-cloak
            x-transition.opacity
            class="fixed inset-0 z-[1000] flex items-start justify-center overflow-y-auto bg-black/50"
            :class="modalFullscreen ? 'p-0' : 'p-3 sm:p-4 md:p-6'"
            x-effect="window.purDialog && window.purDialog.sync(viewOpen && selectedRr === {{ $rr->receiving_report_id }}, $el)"
            @keydown.tab="window.purDialog && window.purDialog.trap($event, $el)"
            role="dialog"
            aria-modal="true"
            aria-labelledby="rr-view-title-{{ $rr->receiving_report_id }}"
        >
            <div
                x-on:click.self="viewOpen = false; modalFullscreen = false"
                class="flex min-h-full w-full justify-center"
            >
                <div
                    @click.stop
                    class="w-full bg-white transition-[max-width,border-radius,margin] duration-200"
                    :class="modalFullscreen ? 'pur-modal-is-fullscreen my-0 min-h-[100dvh] max-w-none rounded-none shadow-none' : 'my-auto max-w-5xl rounded-xl shadow-2xl'"
                >
                    <div class="flex items-start justify-between gap-4 border-b border-gray-100 px-5 py-4 md:px-6">
                        <div>
                            <div class="flex items-center gap-3">
                                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#0025cc] text-white">
                                    <i data-lucide="package-check" class="h-5 w-5"></i>
                                </div>
                                <div>
                                    @php
                                        $viewFundLabel = $rr->funding_type_label ?? \App\Support\ProcurementPaymentPath::label(
                                            $rr->authority_purchase_payment_path ?? ($rr->request_check_funding_type ?? null)
                                        );
                                        $viewIsCashAdvance = !empty($rr->requires_liquidation)
                                            || \App\Support\ProcurementPaymentPath::requiresLiquidation(
                                                $rr->authority_purchase_payment_path ?? ($rr->request_check_funding_type ?? null)
                                            );
                                    @endphp
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h3 id="rr-view-title-{{ $rr->receiving_report_id }}" class="text-lg font-semibold tracking-tight text-slate-900">{{ $rr->receiving_report_form_number }}</h3>
                                        @include('partials.ris-urgency-badge', [
                                            'urgent' => \App\Support\DocumentUrgency::isUrgent('RR', $rr),
                                            'title' => 'Inherited from linked RIS',
                                        ])
                                        @if($viewFundLabel && $viewFundLabel !== 'Not chosen')
                                            @php
                                                $viewFundPath = \App\Support\ProcurementPaymentPath::normalize($rr->authority_purchase_payment_path ?? ($rr->request_check_funding_type ?? null));
                                                $viewFundStyle = match ($viewFundPath) {
                                                    \App\Support\ProcurementPaymentPath::CASH_ADVANCE => 'background:#f5f3ff;color:#6d28d9;border-color:#ddd6fe;',
                                                    \App\Support\ProcurementPaymentPath::CASH_INSTALLMENT => 'background:#fffbeb;color:#b45309;border-color:#fde68a;',
                                                    default => 'background:#eff6ff;color:#1d4ed8;border-color:#bfdbfe;',
                                                };
                                            @endphp
                                            <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11px] font-semibold" style="{{ $viewFundStyle }}">{{ $viewFundLabel }} RR</span>
                                        @endif
                                        @if(filled($rr->receiving_report_request_no ?? null))
                                            @include('partials.procurement-request-no', ['requestNo' => $rr->receiving_report_request_no, 'inline' => true, 'showLabel' => false])
                                        @endif
                                    </div>
                                    <p class="mt-0.5 text-sm text-gray-500">
                                        @if(!empty($rr->receiving_report_petty_cash_id))
                                            Petty Cash: {{ $rr->petty_cash_form_number ?? ('PCV #'.$rr->receiving_report_petty_cash_id) }}
                                        @else
                                            RFC: {{ $rr->request_check_form_number ?? '—' }}
                                        @endif
                                    </p>
                                </div>
                            </div>
                            @if($rr->receiving_report_revision_notes)
                                <p class="mt-2 text-sm text-amber-700">Revision: {{ $rr->receiving_report_revision_notes }}</p>
                                @include('partials.ris-revision-images', [
                                    'revision' => \App\Support\DocumentRevisionNotes::latest('RR', $rr->receiving_report_id),
                                    'routeName' => ($pp ?? 'purchaser').'.document-revision-image',
                                    'size' => 'sm',
                                ])
                            @endif
                            @if($rr->receiving_report_return_reason)
                                <p class="mt-2 text-sm text-red-700">Returned: {{ $rr->receiving_report_return_reason }}</p>
                                @include('partials.ris-revision-images', [
                                    'revision' => \App\Support\DocumentRevisionNotes::latest('RR', $rr->receiving_report_id, \App\Support\DocumentRevisionNotes::KIND_RETURN),
                                    'routeName' => ($pp ?? 'purchaser').'.document-revision-image',
                                    'size' => 'sm',
                                ])
                            @endif
                        </div>
                        <div class="flex shrink-0 items-center gap-1.5">
                            <button
                                type="button"
                                @click="printRr({{ $rr->receiving_report_id }})"
                                class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 text-slate-700 transition hover:border-slate-300 hover:bg-gray-50"
                                data-tooltip="Print RR"
                                aria-label="Print RR"
                            >
                                <i data-lucide="printer" class="h-3.5 w-3.5"></i>
                            </button>
                            <a
                                href="{{ route(($pp ?? 'purchaser').'.rr.export-xlsx', $rr->receiving_report_id) }}"
                                class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-emerald-200 transition hover:border-emerald-300 hover:bg-emerald-50"
                                data-tooltip="Export to Excel"
                                aria-label="Export to Excel"
                            >
                                <svg class="h-4 w-4" viewBox="0 0 32 32" aria-hidden="true" focusable="false">
                                    <path fill="#185C37" d="M18.5 3H8.8C7.25 3 6 4.25 6 5.8v20.4C6 27.75 7.25 29 8.8 29h14.4c1.55 0 2.8-1.25 2.8-2.8V10.5L18.5 3z"/>
                                    <path fill="#21A366" d="M18.5 3v6.2c0 1.21.99 2.2 2.2 2.2H29L18.5 3z"/>
                                    <path fill="#107C41" d="M14.2 9H4.9C3.85 9 3 9.85 3 10.9v12.2C3 24.15 3.85 25 4.9 25h9.3c1.05 0 1.9-.85 1.9-1.9V10.9C16.1 9.85 15.25 9 14.2 9z"/>
                                    <path fill="#FFF" d="M7.35 21.35 9.9 16.75l-2.4-4.5h1.85l1.5 3.15c.14.3.24.53.31.72h.04c.08-.22.19-.47.33-.76l1.55-3.11h1.7l-2.48 4.52 2.55 4.68h-1.82l-1.7-3.45c-.09-.18-.16-.35-.21-.52h-.04c-.05.18-.12.36-.22.55l-1.74 3.42H7.35z"/>
                                </svg>
                            </a>
                            <a
                                href="{{ route(($pp ?? 'purchaser').'.rr.export-docx', $rr->receiving_report_id) }}"
                                class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-blue-200 transition hover:border-blue-300 hover:bg-blue-50"
                                data-tooltip="Export to Word file"
                                aria-label="Export to Word file"
                            >
                                <svg class="h-4 w-4" viewBox="0 0 32 32" aria-hidden="true" focusable="false">
                                    <path fill="#185ABD" d="M18.5 3H8.8C7.25 3 6 4.25 6 5.8v20.4C6 27.75 7.25 29 8.8 29h14.4c1.55 0 2.8-1.25 2.8-2.8V10.5L18.5 3z"/>
                                    <path fill="#4CA1FF" d="M18.5 3v6.2c0 1.21.99 2.2 2.2 2.2H29L18.5 3z"/>
                                    <path fill="#2B7CD3" d="M14.2 9H4.9C3.85 9 3 9.85 3 10.9v12.2C3 24.15 3.85 25 4.9 25h9.3c1.05 0 1.9-.85 1.9-1.9V10.9C16.1 9.85 15.25 9 14.2 9z"/>
                                    <path fill="#FFF" d="m6.55 21.2 1.45-6.55h1.55l.9 4.35c.08.4.14.74.18 1.02h.04c.05-.28.12-.62.22-1.02l1.05-4.35h1.45l1.1 4.35c.09.37.16.71.21 1.02h.04c.04-.28.11-.64.21-1.05l.95-4.32h1.48L15.4 21.2h-1.55l-1.05-4.2c-.08-.33-.14-.64-.18-.95h-.04c-.04.32-.11.64-.2.98l-1.1 4.17H9.7l-1.05-4.2c-.08-.33-.14-.64-.18-.95h-.03c-.04.3-.11.62-.2.95l-1.08 4.2H6.55z"/>
                                </svg>
                            </a>
                            @include('purchaser.partials.modal-fullscreen-button')
                            <button type="button" @click="viewOpen = false; modalFullscreen = false" class="inline-flex h-9 w-9 items-center justify-center rounded-xl text-gray-400 transition hover:bg-gray-100 hover:text-gray-700" aria-label="Close">
                                <i data-lucide="x" class="h-4 w-4"></i>
                            </button>
                        </div>
                    </div>
                    @php
                        $rrLineage = \App\Support\DocumentLineage::forRr((int) $rr->receiving_report_id);
                        $rrHint = \App\Support\DocumentLineage::reviewHint($rr->receiving_report_status ?? null, null, 'rr');
                    @endphp
                    @include('partials.document-lineage', [
                        'lineage' => $rrLineage,
                        'currentType' => 'RR',
                        'statusHint' => $rrHint,
                    ])
                    <div class="bg-slate-100 p-3 md:p-5">
                        @include('partials.receiving-report-paper', ['editable' => false, 'allowMultiSupplier' => true, 'rr' => $rr, 'rows' => $rrItems, 'printId' => 'rr-print-'.$rr->receiving_report_id])
                    </div>
                    <div class="flex flex-wrap items-center justify-end gap-3 border-t border-gray-200 bg-gray-50 px-6 py-4">
                        <button
                            type="button"
                            @click="viewOpen = false"
                            class="px-2 py-2 text-sm font-medium text-gray-500 transition hover:text-gray-950"
                        >
                            Close
                        </button>
                        @if(!$archiveView && ($rr->open_back_orders ?? 0) > 0)
                            @php
                                $allAwaitingSecondCount = ($rr->receiving_back_orders ?? 0) >= ($rr->open_back_orders ?? 0);
                            @endphp
                            @if($allAwaitingSecondCount)
                                <a
                                    href="{{ route(($pp ?? 'purchaser').'.bo.index', ['rr' => $rr->receiving_report_id]) }}"
                                    class="inline-flex h-10 items-center gap-2 rounded-lg border border-sky-200 bg-sky-50 px-4 text-sm font-semibold text-sky-800 transition hover:bg-sky-100"
                                    title="Replacement submitted — waiting for Receiving Officer to confirm second count"
                                >
                                    <i data-lucide="clock" class="h-4 w-4"></i>
                                    {{ $rr->open_back_orders }} back order{{ $rr->open_back_orders === 1 ? '' : 's' }} awaiting second count
                                </a>
                            @else
                                <a
                                    href="{{ route(($pp ?? 'purchaser').'.bo.index', ['rr' => $rr->receiving_report_id]) }}"
                                    data-pur-confirm="Open Back Orders for {{ $rr->receiving_report_form_number ?: 'this Receiving Report' }} to record a reason, refund, or replacement?"
                                    data-pur-confirm-title="Open Back Orders"
                                    data-pur-confirm-ok="Open Back Orders"
                                    class="inline-flex h-10 items-center gap-2 rounded-lg border border-amber-200 bg-amber-50 px-4 text-sm font-semibold text-amber-800 transition hover:bg-amber-100"
                                >
                                    <i data-lucide="package-x" class="h-4 w-4"></i>
                                    {{ $rr->open_back_orders }} back order{{ $rr->open_back_orders === 1 ? '' : 's' }} to complete this RR
                                </a>
                            @endif
                        @elseif(!$archiveView && $rr->receiving_report_status === 'Completed' && !empty($rr->requires_liquidation))
                            @if(!$rr->has_liq)
                                <a
                                    href="{{ route(($pp ?? 'purchaser').'.liq.index', ['selected_rr' => $rr->receiving_report_id]) }}"
                                    data-pur-confirm="Proceed to create a Liquidation Report for {{ $rr->receiving_report_form_number ?: 'this Receiving Report' }}?"
                                    data-pur-confirm-title="Create Liquidation Report"
                                    data-pur-confirm-ok="Create Liquidation"
                                    class="inline-flex h-10 items-center rounded-lg bg-[#0025cc] px-5 text-sm font-semibold text-white transition hover:bg-blue-800"
                                >Create Liquidation</a>
                            @else
                                <span class="inline-flex h-10 items-center rounded-lg border border-emerald-200 bg-emerald-50 px-4 text-sm font-medium text-emerald-700">Liquidation Created</span>
                            @endif
                        @elseif(!$archiveView && $rr->receiving_report_status === 'Completed' && empty($rr->requires_liquidation))
                            <span class="inline-flex h-10 items-center rounded-lg border border-emerald-200 bg-emerald-50 px-4 text-sm font-medium text-emerald-700">Workflow complete</span>
                        @endif
                    </div>
                </div>
            </div>
        </div>
        </template>
        @if($canEdit)
            <template x-teleport="body">
            <div
                x-show="editOpen && selectedRr === {{ $rr->receiving_report_id }}"
                x-cloak
                x-transition.opacity
                class="fixed inset-0 z-[1000] flex items-start justify-center overflow-y-auto bg-black/50"
                :class="modalFullscreen ? 'p-0' : 'p-3 sm:p-4 md:p-6'"
                x-effect="window.purDialog && window.purDialog.sync(editOpen && selectedRr === {{ $rr->receiving_report_id }}, $el)"
                @keydown.tab="window.purDialog && window.purDialog.trap($event, $el)"
                role="dialog"
                aria-modal="true"
                aria-labelledby="rr-edit-title-{{ $rr->receiving_report_id }}"
            >
                <div
                    x-on:click.self="guardClose('edit')"
                    class="flex min-h-full w-full justify-center"
                >
                    <div
                        @click.stop
                        class="w-full bg-white transition-[max-width,border-radius,margin] duration-200"
                        :class="modalFullscreen ? 'pur-modal-is-fullscreen my-0 min-h-[100dvh] max-w-none rounded-none shadow-none' : 'my-auto max-w-5xl rounded-xl shadow-2xl'"
                    >
                        <div class="flex items-start justify-between gap-4 border-b border-gray-100 px-5 py-4 md:px-6">
                            <div class="flex items-center gap-3">
                                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#0025cc] text-white">
                                    <i data-lucide="file-pen-line" class="h-5 w-5"></i>
                                </div>
                                <div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h3 id="rr-edit-title-{{ $rr->receiving_report_id }}" class="text-lg font-semibold tracking-tight text-slate-900">Edit {{ $rr->receiving_report_form_number }}</h3>
                                        @if(filled($rr->receiving_report_request_no ?? null))
                                            @include('partials.procurement-request-no', ['requestNo' => $rr->receiving_report_request_no, 'inline' => true, 'showLabel' => false])
                                        @endif
                                        @php
                                            $editFundLabel = $rr->funding_type_label ?? \App\Support\ProcurementPaymentPath::label(
                                                $rr->authority_purchase_payment_path ?? ($rr->request_check_funding_type ?? null)
                                            );
                                            $editIsCashAdvance = !empty($rr->requires_liquidation)
                                                || \App\Support\ProcurementPaymentPath::requiresLiquidation(
                                                    $rr->authority_purchase_payment_path ?? ($rr->request_check_funding_type ?? null)
                                                );
                                        @endphp
                                        @if($editFundLabel && $editFundLabel !== 'Not chosen')
                                            @php
                                                $editFundPath = \App\Support\ProcurementPaymentPath::normalize($rr->authority_purchase_payment_path ?? ($rr->request_check_funding_type ?? null));
                                                $editFundStyle = match ($editFundPath) {
                                                    \App\Support\ProcurementPaymentPath::CASH_ADVANCE => 'background:#f5f3ff;color:#6d28d9;border-color:#ddd6fe;',
                                                    \App\Support\ProcurementPaymentPath::CASH_INSTALLMENT => 'background:#fffbeb;color:#b45309;border-color:#fde68a;',
                                                    default => 'background:#eff6ff;color:#1d4ed8;border-color:#bfdbfe;',
                                                };
                                            @endphp
                                            <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11px] font-semibold" style="{{ $editFundStyle }}">{{ $editFundLabel }} RR</span>
                                        @endif
                                    </div>
                                    @if($editIsCashAdvance)
                                        <p class="mt-0.5 text-xs text-slate-500">Cash Advance — Official Receipt section is required.</p>
                                    @endif
                                </div>
                            </div>
                            <div class="flex shrink-0 items-center gap-1">
                                @include('purchaser.partials.modal-fullscreen-button')
                                <button type="button" @click="guardClose('edit')" class="inline-flex h-9 w-9 items-center justify-center rounded-xl text-gray-400 transition hover:bg-gray-100 hover:text-gray-700" aria-label="Close">
                                    <i data-lucide="x" class="h-4 w-4"></i>
                                </button>
                            </div>
                        </div>
                        @include('partials.document-lineage', [
                            'lineage' => $rrLineage,
                            'currentType' => 'RR',
                            'statusHint' => $rrHint,
                        ])
                        <form
                            method="POST"
                            action="{{ route(($pp ?? 'purchaser').'.rr.update', $rr->receiving_report_id) }}"
                            enctype="multipart/form-data"
                            data-pur-edit-form="rr"
                            x-bind:data-open="editOpen && selectedRr === {{ $rr->receiving_report_id }} ? '1' : '0'"
                            x-on:submit="if (window.purchaserDocumentSignature && typeof window.purchaserDocumentSignature.flush === 'function') { window.purchaserDocumentSignature.flush(); }"
                        >
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="save_action" value="draft">
                            <input type="hidden" name="receiving_report_request_check_id" value="{{ $rr->receiving_report_request_check_id }}">
                            <div class="bg-slate-100 p-3 md:p-5">
                                @include('partials.receiving-report-paper', ['editable' => true, 'rr' => $rr, 'rows' => $rrItems, 'allowMultiSupplier' => true, 'suppliers' => $suppliers ?? collect(), 'signKey' => 'rr-'.$rr->receiving_report_id])
                                <div class="mx-auto mt-4 w-full max-w-[1095px] rounded-xl border border-slate-200 bg-white px-5 py-4 shadow-sm">
                                    <label class="mb-1.5 block text-xs font-semibold text-slate-700">
                                        Remarks <span class="font-normal text-slate-400">(optional)</span>
                                    </label>
                                    <textarea
                                        name="receiving_report_remarks"
                                        rows="2"
                                        maxlength="{{ \App\Support\InputLimits::NOTES }}"
                                        placeholder="e.g. Missing units to be delivered next week, unit #2 screen cracked on arrival"
                                        class="w-full resize-y rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-slate-400"
                                    >{{ old('receiving_report_remarks', $rr->receiving_report_remarks ?? '') }}</textarea>
                                </div>
                                <div id="purSigSlot-rr-{{ $rr->receiving_report_id }}" class="mx-auto mt-4 w-full max-w-[1095px]"></div>
                            </div>
                            <div class="flex flex-wrap items-center justify-end gap-3 border-t border-gray-200 bg-gray-50 px-6 py-4">
                                <!--<p class="mr-auto max-w-md text-xs text-gray-500">
                                    Submit sends this Receiving Report to the Receiving Officer next.
                                </p>-->
                                <button
                                    type="button"
                                    @click="guardClose('edit')"
                                    class="rounded-lg px-3 py-2 text-sm font-medium text-gray-700 hover:text-gray-950"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    onclick="this.form.querySelector('input[name=save_action]').value='draft'"
                                    class="rounded-lg border border-gray-300 bg-white px-5 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100"
                                >
                                    Save changes
                                </button>
                                <button
                                    type="button"
                                    @click="openRrSubmitConfirm($el, {{ $rr->receiving_report_status === 'Minor Revision' ? 'true' : 'false' }})"
                                    class="rounded-lg bg-[#0025cc] px-5 py-2 text-sm font-medium text-white hover:bg-blue-800"
                                >
                                    {{ $rr->receiving_report_status === 'Minor Revision' ? 'Resubmit for Second Count' : 'Submit for Second Count' }}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            </template>
        @endif
    @endforeach

    {{-- PRINT EMPTY RR MODAL --}}
    <template x-teleport="body">
    <div
        x-cloak
        x-show="emptyOpen"
        x-transition.opacity
        class="fixed inset-0 z-[1000] flex items-start justify-center overflow-y-auto bg-black/50"
        :class="modalFullscreen ? 'p-0' : 'p-3 sm:p-4 md:p-6'"
        x-effect="window.purDialog && window.purDialog.sync(emptyOpen, $el)"
        @keydown.tab="window.purDialog && window.purDialog.trap($event, $el)"
        role="dialog"
        aria-modal="true"
        aria-labelledby="rr-empty-title"
    >
        <div
            x-on:click.self="emptyOpen = false; modalFullscreen = false"
            class="flex min-h-full w-full justify-center"
        >
            <div
                class="w-full bg-white transition-[max-width,border-radius,margin] duration-200"
                :class="modalFullscreen ? 'pur-modal-is-fullscreen my-0 min-h-[100dvh] max-w-none rounded-none shadow-none' : 'my-auto max-w-5xl rounded-xl shadow-2xl'"
            >
                <div class="print-hidden flex items-center justify-between border-b border-gray-200 px-6 py-5">
                    <div class="flex items-center gap-3">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#0025cc] text-white">
                            <i data-lucide="printer" class="h-5 w-5"></i>
                        </div>
                        <div>
                            <h3 id="rr-empty-title" class="text-lg font-semibold text-gray-950">Print Empty RR</h3>
                            <p class="mt-0.5 text-xs text-gray-500">Blank paper only. System RRs must link a funds-released RFC.</p>
                        </div>
                    </div>
                    <div class="flex shrink-0 items-center gap-1">
                        @include('purchaser.partials.modal-fullscreen-button')
                        <button
                            type="button"
                            x-on:click="emptyOpen = false; modalFullscreen = false"
                            class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-gray-500 transition hover:bg-gray-50 hover:text-gray-900"
                            aria-label="Close"
                        >
                            <i data-lucide="x" class="h-4 w-4"></i>
                        </button>
                    </div>
                </div>

                <div class="bg-slate-100 p-3 md:p-5">
                    @include('partials.receiving-report-paper', [
                        'editable' => false,
                        'rr' => null,
                        'rows' => collect(),
                        'printId' => 'rr-print-blank',
                        'showOrCard' => false,
                        'showItemPhotos' => false,
                    ])
                </div>

                <div class="print-hidden flex items-center justify-end gap-2 border-t border-gray-200 bg-gray-50 px-6 py-4">
                    <button
                        type="button"
                        x-on:click="emptyOpen = false"
                        class="px-2 py-2 text-sm font-medium text-gray-600 transition hover:text-gray-950"
                    >
                        Close
                    </button>
                    <a
                        href="{{ route(($pp ?? 'purchaser').'.rr.export-blank-xlsx') }}"
                        data-tooltip="Export to Excel"
                        aria-label="Export to Excel"
                        class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-emerald-200 transition hover:border-emerald-300"
                    >
                        <svg class="h-4 w-4" viewBox="0 0 32 32" aria-hidden="true" focusable="false">
                            <path fill="#185C37" d="M18.5 3H8.8C7.25 3 6 4.25 6 5.8v20.4C6 27.75 7.25 29 8.8 29h14.4c1.55 0 2.8-1.25 2.8-2.8V10.5L18.5 3z"/>
                            <path fill="#21A366" d="M18.5 3v6.2c0 1.21.99 2.2 2.2 2.2H29L18.5 3z"/>
                            <path fill="#107C41" d="M14.2 9H4.9C3.85 9 3 9.85 3 10.9v12.2C3 24.15 3.85 25 4.9 25h9.3c1.05 0 1.9-.85 1.9-1.9V10.9C16.1 9.85 15.25 9 14.2 9z"/>
                            <path fill="#FFF" d="M7.35 21.35 9.9 16.75l-2.4-4.5h1.85l1.5 3.15c.14.3.24.53.31.72h.04c.08-.22.19-.47.33-.76l1.55-3.11h1.7l-2.48 4.52 2.55 4.68h-1.82l-1.7-3.45c-.09-.18-.16-.35-.21-.52h-.04c-.05.18-.12.36-.22.55l-1.74 3.42H7.35z"/>
                        </svg>
                    </a>
                    <a
                        href="{{ route(($pp ?? 'purchaser').'.rr.export-blank-docx') }}"
                        data-tooltip="Export to Word file"
                        aria-label="Export to Word file"
                        class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-blue-200 transition hover:border-blue-300"
                    >
                        <svg class="h-4 w-4" viewBox="0 0 32 32" aria-hidden="true" focusable="false">
                            <path fill="#185ABD" d="M18.5 3H8.8C7.25 3 6 4.25 6 5.8v20.4C6 27.75 7.25 29 8.8 29h14.4c1.55 0 2.8-1.25 2.8-2.8V10.5L18.5 3z"/>
                            <path fill="#4CA1FF" d="M18.5 3v6.2c0 1.21.99 2.2 2.2 2.2H29L18.5 3z"/>
                            <path fill="#2B7CD3" d="M14.2 9H4.9C3.85 9 3 9.85 3 10.9v12.2C3 24.15 3.85 25 4.9 25h9.3c1.05 0 1.9-.85 1.9-1.9V10.9C16.1 9.85 15.25 9 14.2 9z"/>
                            <path fill="#FFF" d="m6.55 21.2 1.45-6.55h1.55l.9 4.35c.08.4.14.74.18 1.02h.04c.05-.28.12-.62.22-1.02l1.05-4.35h1.45l1.1 4.35c.09.37.16.71.21 1.02h.04c.04-.28.11-.64.21-1.05l.95-4.32h1.48L15.4 21.2h-1.55l-1.05-4.2c-.08-.33-.14-.64-.18-.95h-.04c-.04.32-.11.64-.2.98l-1.1 4.17H9.7l-1.05-4.2c-.08-.33-.14-.64-.18-.95h-.03c-.04.3-.11.62-.2.95l-1.08 4.2H6.55z"/>
                        </svg>
                    </a>
                    <button
                        type="button"
                        @click="printRr('blank')"
                        class="flex items-center justify-center gap-2 rounded-lg bg-[#0025cc] px-4 py-2 text-[13px] font-medium text-white hover:bg-blue-800"
                    >
                        <i data-lucide="printer" class="h-4 w-4"></i>
                        Print blank RR
                    </button>
                </div>
            </div>
        </div>
    </div>
    </template>

    {{-- BATCH SUBMIT FOR SECOND COUNT MODAL (2-step segmented pill) --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="batchSubmitOpen"
            x-transition.opacity
            @keydown.escape.window="if (batchSubmitOpen) batchSubmitOpen = false"
            @click.self="batchSubmitOpen = false"
            class="fixed inset-0 z-[1050] flex items-center justify-center bg-black/50 p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="batch-rr-submit-title"
        >
            <div @click.stop class="w-full max-w-2xl overflow-hidden rounded-2xl bg-white shadow-2xl">
                <div class="flex items-start justify-between gap-4 border-b border-slate-100 px-6 py-5">
                    <div class="flex items-center gap-3.5">
                        <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-emerald-200 bg-emerald-50 text-emerald-700">
                            <i data-lucide="send" class="h-5 w-5"></i>
                        </div>
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 id="batch-rr-submit-title" class="text-base font-bold text-slate-900">Submit for Second Count</h3>
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-[11px] font-bold text-emerald-700"
                                    x-text="'• ' + batchSubmitSelected().length + ' of ' + batchSubmitItems.length + ' selected'"
                                ></span>
                            </div>
                            <p class="mt-0.5 text-xs text-slate-500" x-text="batchSubmitPr + ' · Choose individual RRs or submit all'"></p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="batchSubmitOpen = false"
                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                        aria-label="Close"
                    >
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>

                <form
                    method="POST"
                    action="{{ route(($pp ?? 'purchaser').'.rr.batch-submit') }}"
                    @submit="batchSubmitting = true"
                >
                    @csrf
                    <template x-for="item in batchSubmitSelected()" :key="'sub-rr-' + item.id">
                        <input type="hidden" name="rr_ids[]" :value="item.id">
                    </template>

                    {{-- STEP 1: Submit / Skip per RR --}}
                    <div x-show="batchSubmitStep === 'select'" class="px-6 py-5">
                        <div class="max-h-[300px] divide-y divide-slate-100 overflow-y-auto rounded-xl border border-slate-200 bg-white">
                            <template x-for="item in batchSubmitItems" :key="item.id">
                                <div class="flex items-center justify-between gap-4 px-4 py-3.5 transition hover:bg-slate-50/70">
                                    <div class="flex min-w-0 items-start gap-3">
                                        <span
                                            class="mt-1.5 h-2 w-2 shrink-0 rounded-full transition"
                                            :class="item.selected ? 'bg-emerald-600' : 'bg-slate-300'"
                                        ></span>
                                        <div class="min-w-0">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="text-sm font-bold text-slate-900" x-text="item.rr"></span>
                                                <span class="inline-flex items-center rounded-full border border-blue-200 bg-blue-50 px-2 py-0.5 text-[11px] font-semibold text-[#0025cc]" x-text="item.payment"></span>
                                            </div>
                                            <p class="mt-0.5 truncate text-xs text-slate-500" x-text="[item.supplier, item.rfc].filter(Boolean).join(' · ')"></p>
                                        </div>
                                    </div>
                                    <div class="inline-flex shrink-0 items-center rounded-lg border border-slate-200 bg-slate-50 p-0.5">
                                        <button
                                            type="button"
                                            @click="item.selected = true"
                                            class="rounded-md px-3 py-1 text-xs font-semibold transition"
                                            :class="item.selected ? 'bg-white text-emerald-700 shadow-sm' : 'text-slate-500 hover:text-slate-800'"
                                        >
                                            Submit
                                        </button>
                                        <button
                                            type="button"
                                            @click="item.selected = false"
                                            class="rounded-md px-3 py-1 text-xs font-semibold transition"
                                            :class="!item.selected ? 'bg-white text-slate-700 shadow-sm' : 'text-slate-500 hover:text-slate-800'"
                                        >
                                            Skip
                                        </button>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                            <div class="flex items-center gap-2.5 text-xs">
                                <span class="text-slate-500">Quick action:</span>
                                <button
                                    type="button"
                                    @click="batchSubmitSelectAll(true)"
                                    class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 font-semibold text-slate-700 transition hover:bg-slate-50"
                                    x-text="'Submit all (' + batchSubmitItems.length + ')'"
                                ></button>
                                <button
                                    type="button"
                                    @click="batchSubmitSelectAll(false)"
                                    class="px-1.5 py-1 font-medium text-slate-500 transition hover:text-slate-900"
                                >
                                    Reset
                                </button>
                            </div>
                            <span
                                class="inline-flex items-center rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1 text-xs font-bold text-emerald-700"
                                x-text="batchSubmitSelected().length + ' to submit'"
                            ></span>
                        </div>
                    </div>

                    {{-- STEP 2: Flat Confirmation List --}}
                    <div x-show="batchSubmitStep === 'confirm'" x-cloak class="px-6 py-5">
                        <p class="mb-3 text-xs font-medium text-slate-600">
                            The following <strong class="text-slate-900" x-text="batchSubmitSelected().length"></strong> Receiving Report(s) will be sent to the <strong class="text-slate-900">Receiving Officer (Second Count)</strong>:
                        </p>
                        <div class="max-h-[260px] divide-y divide-slate-100 overflow-y-auto rounded-xl border border-slate-200 bg-slate-50/50">
                            <template x-for="(item, idx) in batchSubmitSelected()" :key="'cfm-' + item.id">
                                <div class="flex items-center justify-between gap-3 px-4 py-3 text-xs">
                                    <div class="flex min-w-0 items-center gap-2.5">
                                        <span class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-[11px] font-bold text-emerald-700" x-text="idx + 1"></span>
                                        <div class="min-w-0">
                                            <p class="font-semibold text-slate-900" x-text="item.rr + ' · ' + item.supplier"></p>
                                            <p class="text-[11px] text-slate-500" x-text="[item.rfc, item.payment].filter(Boolean).join(' · ')"></p>
                                        </div>
                                    </div>
                                    <div class="flex shrink-0 items-center gap-1.5">
                                        <span
                                            x-show="item.condition_label"
                                            class="rounded-full border px-2.5 py-0.5 text-[11px] font-semibold"
                                            :class="item.condition_warn ? 'border-amber-200 bg-amber-50 text-amber-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700'"
                                            x-text="item.condition_label"
                                        ></span>
                                        <span class="rounded-full border border-blue-200 bg-blue-50 px-2.5 py-0.5 text-[11px] font-semibold text-[#0025cc]">Submit</span>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>

                    <div class="flex items-center justify-between border-t border-slate-100 bg-slate-50/70 px-6 py-4">
                        <div>
                            <button
                                type="button"
                                x-show="batchSubmitStep === 'confirm'"
                                x-cloak
                                @click="batchSubmitStep = 'select'"
                                class="px-2 py-2 text-sm font-medium text-slate-600 transition hover:text-slate-950"
                            >
                                Back
                            </button>
                        </div>
                        <div class="flex items-center gap-2.5">
                            <button
                                type="button"
                                @click="batchSubmitOpen = false"
                                class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50"
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                x-show="batchSubmitStep === 'select'"
                                :disabled="batchSubmitSelected().length === 0"
                                @click="batchSubmitStep = 'confirm'"
                                class="rounded-xl bg-[#0025cc] px-5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-800 disabled:cursor-not-allowed disabled:opacity-40"
                                x-text="'Review & Confirm (' + batchSubmitSelected().length + '/' + batchSubmitItems.length + ')'"
                            ></button>
                            <button
                                type="submit"
                                x-show="batchSubmitStep === 'confirm'"
                                x-cloak
                                :disabled="batchSubmitting || batchSubmitSelected().length === 0"
                                class="rounded-xl bg-[#0025cc] px-5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-800 disabled:cursor-not-allowed disabled:opacity-50"
                                x-text="batchSubmitting ? 'Submitting...' : ('Confirm & Submit (' + batchSubmitSelected().length + ')')"
                            ></button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </template>

    {{-- BATCH CREATE -> SUBMIT FOR SECOND COUNT PICKER MODAL (2-step segmented pill) --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="batchCreateSubmitOpen"
            x-transition.opacity
            @keydown.escape.window="if (batchCreateSubmitOpen && !batchCreateSubmitSubmitting) batchCreateSubmitOpen = false"
            @click.self="if (!batchCreateSubmitSubmitting) batchCreateSubmitOpen = false"
            class="fixed inset-0 z-[1080] flex items-center justify-center bg-black/55 p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="batch-create-submit-title"
        >
            <div @click.stop class="w-full max-w-2xl overflow-hidden rounded-2xl bg-white shadow-2xl">
                <div class="flex items-start justify-between gap-4 border-b border-slate-100 px-6 py-5">
                    <div class="flex items-center gap-3.5">
                        <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-blue-200 bg-blue-50 text-[#0025cc]">
                            <i data-lucide="send" class="h-5 w-5"></i>
                        </div>
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 id="batch-create-submit-title" class="text-base font-bold text-slate-900">Submit for Second Count</h3>
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-[11px] font-bold text-emerald-700"
                                    x-text="'• ' + batchCreateSubmitSelected().length + ' of ' + batchCreateSubmitItems.length + ' selected'"
                                ></span>
                            </div>
                            <p class="mt-0.5 text-xs text-slate-500" x-text="(batchCreateSubmitItems[0]?.request_no ? (batchCreateSubmitItems[0].request_no + ' · ') : '') + 'Choose which RRs to select'"></p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="if (!batchCreateSubmitSubmitting) batchCreateSubmitOpen = false"
                        :disabled="batchCreateSubmitSubmitting"
                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 disabled:cursor-not-allowed disabled:opacity-40"
                        aria-label="Close"
                    >
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>

                {{-- STEP 1: Select / Unselect per RR --}}
                <div x-show="batchCreateSubmitStep === 'select'" class="px-6 py-5">
                    <div class="max-h-[300px] divide-y divide-slate-100 overflow-y-auto rounded-xl border border-slate-200 bg-white">
                        <template x-for="item in batchCreateSubmitItems" :key="'bcs-' + item.rfc_id">
                            <div class="flex items-center justify-between gap-4 px-4 py-3.5 transition hover:bg-slate-50/70">
                                <div class="flex min-w-0 items-start gap-3">
                                    <span
                                        class="mt-1.5 h-2 w-2 shrink-0 rounded-full transition"
                                        :class="item.selected ? 'bg-[#0025cc]' : 'bg-slate-300'"
                                    ></span>
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="text-sm font-bold text-slate-900" x-text="item.rfc_number"></span>
                                            <span class="inline-flex items-center rounded-full border border-blue-200 bg-blue-50 px-2 py-0.5 text-[11px] font-semibold text-[#0025cc]" x-text="item.payment_label"></span>
                                            <span
                                                x-show="item.can_submit"
                                                class="inline-flex items-center rounded-full border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700"
                                            >OR attached</span>
                                            <template x-for="reason in (item.missing_reasons || [])" :key="item.rfc_id + '-' + reason">
                                                <span
                                                    class="inline-flex items-center rounded-full border border-rose-200 bg-rose-50 px-2 py-0.5 text-[11px] font-semibold text-rose-700"
                                                    x-text="reason"
                                                ></span>
                                            </template>
                                            <span
                                                x-show="item.condition_warn"
                                                class="inline-flex items-center rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-700"
                                                x-text="item.condition_label"
                                            ></span>
                                        </div>
                                        <p class="mt-0.5 truncate text-xs text-slate-500" x-text="[item.supplier_name, item.atp_number].filter(Boolean).join(' · ')"></p>
                                    </div>
                                </div>
                                <div class="inline-flex shrink-0 items-center rounded-lg border border-slate-200 bg-slate-50 p-0.5">
                                    <button
                                        type="button"
                                        :disabled="!item.can_submit"
                                        :title="!item.can_submit ? ('Complete required fields first: ' + (item.missing_reasons || []).join(', ')) : 'Select this RR'"
                                        @click="if (item.can_submit) item.selected = true"
                                        class="rounded-md px-3 py-1 text-xs font-semibold transition disabled:cursor-not-allowed disabled:opacity-40"
                                        :class="item.selected && item.can_submit ? 'bg-white text-[#0025cc] shadow-sm' : 'text-slate-500 hover:text-slate-800'"
                                    >
                                        Select
                                    </button>
                                    <button
                                        type="button"
                                        @click="item.selected = false"
                                        class="rounded-md px-3 py-1 text-xs font-semibold transition"
                                        :class="(!item.selected || !item.can_submit) ? 'bg-white text-slate-700 shadow-sm' : 'text-slate-500 hover:text-slate-800'"
                                    >
                                        Unselect
                                    </button>
                                </div>
                            </div>
                        </template>
                    </div>

                    <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                        <div class="flex items-center gap-2.5 text-xs">
                            <span class="text-slate-500">Quick action:</span>
                            <button
                                type="button"
                                :disabled="batchCreateSubmitReadyCount() === 0"
                                @click="batchCreateSubmitSelectAll(true)"
                                class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                                x-text="'Select all ready (' + batchCreateSubmitReadyCount() + ')'"
                            ></button>
                            <button
                                type="button"
                                @click="batchCreateSubmitSelectAll(false)"
                                class="px-1.5 py-1 font-medium text-slate-500 transition hover:text-slate-900"
                            >
                                Unselect all
                            </button>
                        </div>
                        <span
                            class="inline-flex items-center rounded-full border border-blue-200 bg-blue-50 px-3 py-1 text-xs font-bold text-[#0025cc]"
                            x-text="batchCreateSubmitSelected().length + ' selected'"
                        ></span>
                    </div>
                </div>

                {{-- STEP 2: Flat Confirmation List --}}
                <div x-show="batchCreateSubmitStep === 'confirm'" x-cloak class="px-6 py-5">
                    <p class="mb-3 text-xs font-medium text-slate-600">
                        The following <strong class="text-slate-900" x-text="batchCreateSubmitSelected().length"></strong> Receiving Report(s) will be sent to the <strong class="text-slate-900">Receiving Officer (Second Count)</strong>:
                    </p>
                    <div class="max-h-[260px] divide-y divide-slate-100 overflow-y-auto rounded-xl border border-slate-200 bg-slate-50/50">
                        <template x-for="(item, idx) in batchCreateSubmitSelected()" :key="'bcs-cfm-' + item.rfc_id">
                            <div class="flex items-center justify-between gap-3 px-4 py-3 text-xs">
                                <div class="flex min-w-0 items-center gap-2.5">
                                    <span class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-blue-100 text-[11px] font-bold text-[#0025cc]" x-text="idx + 1"></span>
                                    <div class="min-w-0">
                                        <p class="font-semibold text-slate-900" x-text="item.rfc_number + ' · ' + item.supplier_name"></p>
                                        <p class="text-[11px] text-slate-500" x-text="[item.atp_number, item.payment_label].filter(Boolean).join(' · ')"></p>
                                    </div>
                                </div>
                                <div class="flex shrink-0 items-center gap-1.5">
                                    <span
                                        x-show="item.condition_warn"
                                        class="rounded-full border border-amber-200 bg-amber-50 px-2.5 py-0.5 text-[11px] font-semibold text-amber-700"
                                        x-text="item.condition_label"
                                    ></span>
                                    <span class="rounded-full border border-blue-200 bg-blue-50 px-2.5 py-0.5 text-[11px] font-semibold text-[#0025cc]">Selected</span>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                <div class="flex items-center justify-between border-t border-slate-100 bg-slate-50/70 px-6 py-4">
                    <div>
                        <button
                            type="button"
                            x-show="batchCreateSubmitStep === 'confirm'"
                            x-cloak
                            :disabled="batchCreateSubmitSubmitting"
                            @click="if (!batchCreateSubmitSubmitting) batchCreateSubmitStep = 'select'"
                            class="px-2 py-2 text-sm font-medium text-slate-600 transition hover:text-slate-950 disabled:cursor-not-allowed disabled:opacity-40"
                        >
                            Back
                        </button>
                    </div>
                    <div class="flex items-center gap-2.5">
                        <button
                            type="button"
                            :disabled="batchCreateSubmitSubmitting"
                            @click="if (!batchCreateSubmitSubmitting) batchCreateSubmitOpen = false"
                            class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            x-show="batchCreateSubmitStep === 'select'"
                            :disabled="batchCreateSubmitSelected().length === 0"
                            @click="batchCreateSubmitStep = 'confirm'"
                            class="rounded-xl bg-[#0025cc] px-5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-800 disabled:cursor-not-allowed disabled:opacity-40"
                            x-text="'Review (' + batchCreateSubmitSelected().length + '/' + batchCreateSubmitItems.length + ')'"
                        ></button>
                        <button
                            type="button"
                            x-show="batchCreateSubmitStep === 'confirm'"
                            x-cloak
                            :disabled="batchCreateSubmitSubmitting || batchCreateSubmitSelected().length === 0"
                            @click="confirmBatchCreateSubmit()"
                            class="rounded-xl bg-[#0025cc] px-5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-800 disabled:cursor-wait disabled:opacity-90"
                            x-text="batchCreateSubmitSubmitting ? 'Submitting...' : ('Submit (' + batchCreateSubmitSelected().length + ')')"
                        ></button>
                    </div>
                </div>
            </div>
        </div>
    </template>

    <div id="purDocSignatureDock" class="hidden" aria-hidden="true">
        @include('purchaser.partials.document-signature-panel', ['savedSignatures' => $savedSignatures ?? collect()])
    </div>
</div>

<style>
    [x-cloak] { display: none !important; }
    @media print {
        @page { size: A4 portrait; margin: 8mm; }
        .rr-print-active { background: #fff !important; }
    }
</style>
@include('partials.ris-revision-image-viewer')
@endsection
