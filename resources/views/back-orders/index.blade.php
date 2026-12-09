@extends($layout)

@section('title', 'Back Orders')
@section('page-title', 'Back Orders')
@section('page-subtitle', $canManage
    ? 'Missing or damaged RR items — record reason, refund, or replacement.'
    : 'Monitor missing or damaged items on each RR.')

@section('content')
@use('App\Support\BackOrders')
@use('App\Support\ProcurementStatus')
@php
    $statusMeta = [
        BackOrders::STATUS_OPEN => [
            'label' => 'Action Required',
            'sub' => 'Needs Purchaser action',
            'bg' => '#fffbeb', 'color' => '#b45309', 'border' => '#fde68a', 'dot' => '#b45309',
        ],
        BackOrders::STATUS_WAITING_RESTOCK => [
            'label' => 'Waiting Restock',
            'sub' => 'Awaiting supplier delivery',
            'bg' => '#eff6ff', 'color' => '#1d4ed8', 'border' => '#bfdbfe', 'dot' => '#1d4ed8',
        ],
        BackOrders::STATUS_REFUNDED => [
            'label' => 'Refunded',
            'sub' => 'Buy replacement or return cash',
            'bg' => '#f0fdfa', 'color' => '#0f766e', 'border' => '#99f6e4', 'dot' => '#0f766e',
        ],
        BackOrders::STATUS_REFUNDED_CLOSED => [
            'label' => 'Refunded',
            'sub' => 'Returned to cashier · Closed',
            'bg' => '#ecfdf5', 'color' => '#047857', 'border' => '#a7f3d0', 'dot' => '#047857',
        ],
        BackOrders::STATUS_RECEIVING => [
            'label' => 'For Second Count',
            'sub' => 'With Receiving Officer',
            'bg' => '#f0f9ff', 'color' => '#0369a1', 'border' => '#bae6fd', 'dot' => '#0369a1',
        ],
        BackOrders::STATUS_FULFILLED => [
            'label' => 'Completed',
            'sub' => 'Replacement delivered',
            'bg' => '#ecfdf5', 'color' => '#047857', 'border' => '#a7f3d0', 'dot' => '#047857',
        ],
        BackOrders::STATUS_FULFILLED_REPLACEMENT => [
            'label' => 'Completed',
            'sub' => 'New supplier',
            'bg' => '#ecfdf5', 'color' => '#047857', 'border' => '#a7f3d0', 'dot' => '#047857',
        ],
    ];
    $rrStatusPill = function (?string $status): array {
        $label = ProcurementStatus::label($status, 'rr');
        return match ($label) {
            ProcurementStatus::WITH_RECEIVING => [
                'label' => 'For Second Count',
                'bg' => '#f0f9ff', 'color' => '#0369a1', 'border' => '#bae6fd', 'dot' => '#0369a1',
            ],
            ProcurementStatus::INCOMPLETE => [
                'label' => 'Partial Receive',
                'bg' => '#fffbeb', 'color' => '#b45309', 'border' => '#fde68a', 'dot' => '#b45309',
            ],
            ProcurementStatus::COMPLETED => [
                'label' => 'Completed',
                'bg' => '#ecfdf5', 'color' => '#047857', 'border' => '#a7f3d0', 'dot' => '#047857',
            ],
            ProcurementStatus::FOR_REVISION => [
                'label' => 'Returned',
                'bg' => '#fff7ed', 'color' => '#c2410c', 'border' => '#fed7aa', 'dot' => '#c2410c',
            ],
            ProcurementStatus::REJECTED => [
                'label' => 'Rejected',
                'bg' => '#fef2f2', 'color' => '#dc2626', 'border' => '#fecaca', 'dot' => '#dc2626',
            ],
            default => [
                'label' => $label ?: ($status ?? '—'),
                'bg' => '#f1f5f9', 'color' => '#475569', 'border' => '#cbd5e1', 'dot' => '#475569',
            ],
        };
    };
    $paymentPill = function (?string $label): array {
        $text = trim((string) $label);
        $key = strtolower($text);
        if (str_contains($key, 'cash advance')) {
            return ['label' => $text, 'bg' => '#ecfdf5', 'color' => '#047857', 'border' => '#a7f3d0', 'dot' => '#059669'];
        }
        if (str_contains($key, 'installment')) {
            return ['label' => $text, 'bg' => '#f5f3ff', 'color' => '#6d28d9', 'border' => '#ddd6fe', 'dot' => '#7c3aed'];
        }
        if (str_contains($key, 'direct') || str_contains($key, 'check')) {
            return ['label' => $text, 'bg' => '#eff6ff', 'color' => '#1d4ed8', 'border' => '#bfdbfe', 'dot' => '#2563eb'];
        }
        return ['label' => $text ?: '—', 'bg' => '#f1f5f9', 'color' => '#475569', 'border' => '#cbd5e1', 'dot' => '#64748b'];
    };
    $fileAccept = '.'.str_replace(',', ',.', BackOrders::FILE_MIMES);

    $boData = [];
    foreach ($backOrders as $bo) {
        $files = fn (array $list, string $kind) => collect($list)->map(fn ($file, $i) => [
            'url' => route($routePrefix.'.file', ['id' => $bo->back_order_id, 'kind' => $kind, 'index' => $i]),
            'name' => $file['name'] ?? basename($file['path']),
            'image' => BackOrders::isImage($file),
        ])->values();
        $boData[$bo->back_order_id] = [
            'id' => (int) $bo->back_order_id,
            'number' => \App\Support\BackOrderNumber::label($bo),
            'article' => $bo->back_order_article,
            'quantity' => (int) $bo->back_order_quantity,
            'unit' => $bo->back_order_unit,
            'unit_price' => (float) $bo->back_order_unit_price,
            'type' => $bo->back_order_type,
            'type_label' => BackOrders::TYPES[$bo->back_order_type] ?? $bo->back_order_type,
            'supplier' => $bo->back_order_supplier_name,
            'brand' => trim((string) ($bo->source_item_brand ?? '')),
            'supplier_id' => $bo->back_order_supplier_id ? (int) $bo->back_order_supplier_id : null,
            'reason' => $bo->back_order_reason,
            'reason_label' => BackOrders::reasonLabel($bo->back_order_reason),
            'remarks' => $bo->back_order_remarks,
            'expected_delivery_date' => !empty($bo->back_order_expected_delivery_date)
                ? \Carbon\Carbon::parse($bo->back_order_expected_delivery_date)->format('Y-m-d')
                : null,
            'expected_delivery_label' => !empty($bo->back_order_expected_delivery_date)
                ? \Carbon\Carbon::parse($bo->back_order_expected_delivery_date)->format('m/d/Y')
                : null,
            'expected_delivery_overdue' => !empty($bo->back_order_expected_delivery_date)
                && $bo->is_unresolved
                && ! $bo->is_cash_advance
                && \Carbon\Carbon::parse($bo->back_order_expected_delivery_date)->startOfDay()->lt(now()->startOfDay()),
            'status' => $bo->back_order_status,
            'status_label' => BackOrders::statusLabel($bo->back_order_status),
            'is_cash_advance' => $bo->is_cash_advance,
            'payment_label' => $bo->payment_label ?? '',
            'rr' => $bo->root_rr_number ?: ('RR #'.$bo->back_order_root_receiving_report_id),
            'rr_status' => $bo->root_rr_status,
            'refund_amount' => $bo->back_order_refund_amount !== null ? (float) $bo->back_order_refund_amount : null,
            'refund_reference' => $bo->back_order_refund_reference,
            'max_refund' => round((float) $bo->back_order_unit_price * (int) $bo->back_order_quantity, 2),
            'replacement' => $bo->back_order_replacement_item_id ? [
                'quantity' => (int) $bo->back_order_replacement_quantity,
                'unit_price' => (float) $bo->back_order_replacement_unit_price,
                'supplier' => $bo->is_new_supplier ? $bo->back_order_replacement_supplier_name : $bo->back_order_supplier_name,
                'is_new' => $bo->is_new_supplier,
                'reference' => $bo->back_order_replacement_reference,
            ] : null,
            'cash_note' => $bo->back_order_cash_note,
            'files' => $files($bo->files, 'proof'),
            'refund_files' => $files($bo->refund_files, 'refund'),
            'replacement_files' => $files($bo->replacement_files, 'replacement'),
            'update_url' => $canManage ? route($routePrefix.'.update', $bo->back_order_id) : null,
            'refund_url' => $canManage ? route($routePrefix.'.refund', $bo->back_order_id) : null,
            'replace_url' => $canManage ? route($routePrefix.'.replace', $bo->back_order_id) : null,
        ];
    }

    $query = array_filter([
        'status' => $filter,
        'type' => $typeFilter,
        'payment' => $paymentFilter,
        'supplier' => $supplierFilter,
        'rr' => $rootRrId,
        'search' => request('search'),
    ]);
    $filterUrl = fn (array $changes) => route($routePrefix.'.index', array_filter(array_merge($query, $changes)));
@endphp

<script type="application/json" id="bo-data">{!! json_encode($boData) !!}</script>

<script type="application/json" id="bo-brands-data">@json($brands ?? [])</script>

<script type="application/json" id="bo-reasons-data">@json($reasonRecords ?? [])</script>

<div
    data-brand-store-url="{{ \Illuminate\Support\Facades\Route::has('purchaser.brands.quick-store') ? route('purchaser.brands.quick-store') : url('/purchaser/brands/quick-store') }}"
    data-reason-base-url="{{ $canManage && \Illuminate\Support\Facades\Route::has($routePrefix.'.reasons.store') ? route($routePrefix.'.reasons.store') : url('/purchaser/back-orders/reasons') }}"
    x-data="{
        items: JSON.parse(document.getElementById('bo-data').textContent || '{}'),
        selected: null,
        detailOpen: false,
        editOpen: false,
        editTab: 'details',
        editStatus: 'open',
        editReason: '',
        editExpectedDate: '',
        editRemarks: '',
        editInitial: { status: 'open', reason: '', expectedDate: '', remarks: '' },
        discardModalTarget: null,
        reasonsList: JSON.parse(document.getElementById('bo-reasons-data').textContent || '[]'),
        newReasonLabel: '',
        editingReasonId: null,
        editingReasonLabel: '',
        editingReasonOriginal: '',
        discardEditReasonConfirm: false,
        reasonToDelete: null,
        reasonSaving: false,
        reasonError: '',
        reasonNotice: '',
        get activeReasonsList() {
            return this.reasonsList.filter(r => r.is_active || r.reason_key === this.editReason);
        },
        editNewFiles: [],
        editNewFileUrls: [],
        editRemovedFiles: [],
        editFileError: '',
        refundOpen: false,
        refundForm: { amount: '', amountNum: 0, reference: '', remarks: '' },
        refundInitial: { amount: '', reference: '', remarks: '' },
        refundNewFiles: [],
        refundNewFileUrls: [],
        refundFileError: '',
        replaceOpen: false,
        rep: { quantity: 0, damaged: 0, price: 0, priceDisplay: '0.00', supplierId: '', supplierName: '', brand: '', serial: '', reference: '', remarks: '' },
        repInitial: { quantity: 0, damaged: 0, price: 0, supplierId: '', supplierName: '', brand: '' },
        repNewFiles: [],
        repNewFileUrls: [],
        repFileError: '',
        brandsList: JSON.parse(document.getElementById('bo-brands-data').textContent || '[]'),
        brandOpen: false,
        brandQuery: '',
        brandNewName: '',
        brandSaving: false,
        brandError: '',
        get filteredBrands() {
            const q = String(this.brandQuery || '').trim().toLowerCase();
            if (!q) return this.brandsList;
            return this.brandsList.filter(b => String(b).toLowerCase().includes(q));
        },
        get exactBrandMatch() {
            const q = String(this.brandQuery || '').trim().toLowerCase();
            if (!q) return true;
            return this.brandsList.some(b => String(b).toLowerCase() === q);
        },
        fmtMoneyInput(v) {
            let clean = String(v || '').replace(/[^0-9.]/g, '');
            const parts = clean.split('.');
            const intPart = parts[0] ? parts[0].replace(/^0+(?=\d)/, '') : '';
            const withCommas = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
            if (parts.length > 1) return withCommas + '.' + parts.slice(1).join('').slice(0, 2);
            return withCommas;
        },
        parseMoneyInput(v) {
            const n = parseFloat(String(v || '').replace(/[^0-9.]/g, ''));
            return isNaN(n) ? 0 : Math.max(0, Math.round(n * 100) / 100);
        },
        fmtMoneyBlur(n) {
            return Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        },
        async quickAddBrand() {
            if (this.brandSaving) return;
            const name = String(this.brandNewName || this.brandQuery || '').replace(/\s+/g, ' ').trim();
            if (!name) {
                this.brandError = 'Type the new brand name first.';
                return;
            }
            this.brandSaving = true;
            this.brandError = '';
            try {
                const csrf = document.querySelector('meta[name=csrf-token]')?.getAttribute('content') || '';
                const url = this.$root?.dataset?.brandStoreUrl || '/purchaser/brands/quick-store';
                const res = await fetch(url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({ brand_name: name }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    this.brandError = data.message || 'Could not add brand.';
                    return;
                }
                const savedName = (data.brand && data.brand.brand_name) || data.brand_name || name;
                if (!this.brandsList.some(b => String(b).toLowerCase() === String(savedName).toLowerCase())) {
                    this.brandsList.push(savedName);
                    this.brandsList.sort((a, b) => String(a).localeCompare(String(b)));
                }
                this.rep.brand = savedName;
                this.brandQuery = '';
                this.brandNewName = '';
                this.brandOpen = false;
            } catch (_) {
                this.brandError = 'Network error. Please try again.';
            } finally {
                this.brandSaving = false;
            }
        },
        get current() { return this.selected ? this.items[this.selected] : null; },
        money(v) { return '₱' + Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
        openDetail(id) { this.selected = id; this.detailOpen = true; this.refreshIcons(); },
        resetEditAttachments() {
            this.editNewFileUrls.forEach(url => { try { URL.revokeObjectURL(url); } catch (e) {} });
            this.editNewFiles = [];
            this.editNewFileUrls = [];
            this.editRemovedFiles = [];
            this.editFileError = '';
            this.$nextTick(() => this.syncEditAttachmentsInput());
        },
        editKeptExistingCount() {
            if (!this.current || !Array.isArray(this.current.files)) return 0;
            return this.current.files.filter((_, i) => !this.editRemovedFiles.includes(i)).length;
        },
        editTotalFileCount() {
            return this.editKeptExistingCount() + this.editNewFiles.length;
        },
        formatFileSize(bytes) {
            const kb = Number(bytes || 0) / 1024;
            if (kb >= 1024) return (kb / 1024).toFixed(2) + ' MB';
            return kb.toFixed(1) + ' KB';
        },
        syncEditAttachmentsInput() {
            const input = document.getElementById('bo-edit-attachments-input');
            if (!input || typeof DataTransfer === 'undefined') return;
            const dt = new DataTransfer();
            this.editNewFiles.forEach(f => dt.items.add(f));
            input.files = dt.files;
        },
        addEditAttachments(event) {
            this.editFileError = '';
            const incoming = Array.from((event && event.target && event.target.files) || []);
            const maxFiles = {{ BackOrders::FILE_MAX }};
            const maxPerFile = 10 * 1024 * 1024;
            for (const f of incoming) {
                const duplicate = this.editNewFiles.some(
                    existing => existing.name === f.name && existing.size === f.size && existing.lastModified === f.lastModified
                );
                if (duplicate) continue;
                if (this.editTotalFileCount() >= maxFiles) {
                    this.editFileError = 'Maximum of ' + maxFiles + ' attachments allowed.';
                    break;
                }
                if (f.size > maxPerFile) {
                    this.editFileError = '&quot;' + f.name + '&quot; exceeds the 10 MB per-file limit.';
                    continue;
                }
                this.editNewFiles.push(f);
                this.editNewFileUrls.push(URL.createObjectURL(f));
            }
            this.syncEditAttachmentsInput();
            const picker = document.getElementById('bo-edit-attachments-picker');
            if (picker) picker.value = '';
        },
        removeEditNewFile(idx) {
            const url = this.editNewFileUrls[idx];
            if (url) { try { URL.revokeObjectURL(url); } catch (e) {} }
            this.editNewFiles.splice(idx, 1);
            this.editNewFileUrls.splice(idx, 1);
            this.editFileError = '';
            this.syncEditAttachmentsInput();
        },
        removeEditExistingFile(idx) {
            if (!this.editRemovedFiles.includes(idx)) {
                this.editRemovedFiles.push(idx);
            }
            this.editFileError = '';
        },
        async addReason() {
            if (this.reasonSaving) return;
            const label = String(this.newReasonLabel || '').replace(/\s+/g, ' ').trim();
            if (!label) {
                this.reasonError = 'Enter a reason name first.';
                return;
            }
            this.reasonSaving = true;
            this.reasonError = '';
            this.reasonNotice = '';
            try {
                const csrf = document.querySelector('meta[name=csrf-token]')?.getAttribute('content') || '';
                const base = this.$root?.dataset?.reasonBaseUrl || '/purchaser/back-orders/reasons';
                const res = await fetch(base, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({ reason_label: label }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    this.reasonError = data.message || 'Could not add reason.';
                    return;
                }
                if (Array.isArray(data.reasons)) this.reasonsList = data.reasons;
                if (data.reason && data.reason.reason_key && !this.editReason) {
                    this.editReason = data.reason.reason_key;
                }
                this.newReasonLabel = '';
                this.reasonNotice = 'Reason added.';
            } catch (_) {
                this.reasonError = 'Network error. Please try again.';
            } finally {
                this.reasonSaving = false;
            }
        },
        startEditReason(r) {
            this.editingReasonId = r.back_order_reason_id;
            this.editingReasonLabel = r.reason_label;
            this.editingReasonOriginal = String(r.reason_label || '');
            this.discardEditReasonConfirm = false;
            this.reasonError = '';
            this.reasonNotice = '';
        },
        requestCancelEditReason() {
            const currentVal = String(this.editingReasonLabel || '').replace(/\s+/g, ' ').trim();
            const origVal = String(this.editingReasonOriginal || '').replace(/\s+/g, ' ').trim();
            if (currentVal !== origVal) {
                this.discardEditReasonConfirm = true;
                return;
            }
            this.editingReasonId = null;
            this.editingReasonLabel = '';
            this.editingReasonOriginal = '';
            this.reasonError = '';
        },
        confirmDiscardEditReason() {
            this.discardEditReasonConfirm = false;
            this.editingReasonId = null;
            this.editingReasonLabel = '';
            this.editingReasonOriginal = '';
            this.reasonError = '';
        },
        async saveEditReason(r) {
            if (this.reasonSaving) return;
            const label = String(this.editingReasonLabel || '').replace(/\s+/g, ' ').trim();
            if (!label) {
                this.reasonError = 'Reason name cannot be empty.';
                return;
            }
            this.reasonSaving = true;
            this.reasonError = '';
            this.reasonNotice = '';
            try {
                const csrf = document.querySelector('meta[name=csrf-token]')?.getAttribute('content') || '';
                const base = this.$root?.dataset?.reasonBaseUrl || '/purchaser/back-orders/reasons';
                const res = await fetch(base + '/' + r.back_order_reason_id, {
                    method: 'PATCH',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({ reason_label: label }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    this.reasonError = data.message || 'Could not rename reason.';
                    return;
                }
                if (Array.isArray(data.reasons)) this.reasonsList = data.reasons;
                this.editingReasonId = null;
                this.editingReasonLabel = '';
                this.reasonNotice = 'Reason updated.';
            } catch (_) {
                this.reasonError = 'Network error. Please try again.';
            } finally {
                this.reasonSaving = false;
            }
        },
        async toggleReasonActive(r) {
            if (this.reasonSaving || r.is_system) return;
            this.reasonSaving = true;
            this.reasonError = '';
            this.reasonNotice = '';
            try {
                const csrf = document.querySelector('meta[name=csrf-token]')?.getAttribute('content') || '';
                const base = this.$root?.dataset?.reasonBaseUrl || '/purchaser/back-orders/reasons';
                const res = await fetch(base + '/' + r.back_order_reason_id, {
                    method: 'PATCH',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({ is_active: !r.is_active }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    this.reasonError = data.message || 'Could not update reason status.';
                    return;
                }
                if (Array.isArray(data.reasons)) this.reasonsList = data.reasons;
            } catch (_) {
                this.reasonError = 'Network error. Please try again.';
            } finally {
                this.reasonSaving = false;
            }
        },
        requestDeleteReason(r) {
            if (this.reasonSaving || r.is_system) return;
            this.reasonError = '';
            this.reasonNotice = '';
            this.reasonToDelete = r;
        },
        async confirmDeleteReason() {
            const r = this.reasonToDelete;
            if (!r || this.reasonSaving || r.is_system) return;
            this.reasonSaving = true;
            this.reasonError = '';
            this.reasonNotice = '';
            try {
                const csrf = document.querySelector('meta[name=csrf-token]')?.getAttribute('content') || '';
                const base = this.$root?.dataset?.reasonBaseUrl || '/purchaser/back-orders/reasons';
                const res = await fetch(base + '/' + r.back_order_reason_id, {
                    method: 'DELETE',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                });
                const data = await res.json().catch(() => ({}));
                this.reasonToDelete = null;
                if (!res.ok) {
                    this.reasonError = data.message || 'Could not delete reason.';
                    return;
                }
                if (Array.isArray(data.reasons)) this.reasonsList = data.reasons;
                if (this.editReason === r.reason_key) this.editReason = '';
                this.reasonNotice = 'Reason deleted.';
            } catch (_) {
                this.reasonToDelete = null;
                this.reasonError = 'Network error. Please try again.';
            } finally {
                this.reasonSaving = false;
            }
        },
        isEditDirty() {
            if (this.editReason !== this.editInitial.reason) return true;
            if (this.editStatus !== this.editInitial.status) return true;
            if (String(this.editExpectedDate || '') !== String(this.editInitial.expectedDate || '')) return true;
            if (String(this.editRemarks || '') !== String(this.editInitial.remarks || '')) return true;
            if (this.editNewFiles.length > 0 || this.editRemovedFiles.length > 0) return true;
            if (String(this.newReasonLabel || '').trim() !== '') return true;
            if (this.editingReasonId !== null && String(this.editingReasonLabel || '').trim() !== String(this.editingReasonOriginal || '').trim()) return true;
            return false;
        },
        requestCloseEdit() {
            if (this.isEditDirty()) {
                this.discardModalTarget = 'edit';
                return;
            }
            this.editOpen = false;
        },
        isReplaceDirty() {
            if (Number(this.rep.quantity) !== Number(this.repInitial.quantity)) return true;
            if (Number(this.rep.damaged || 0) !== Number(this.repInitial.damaged || 0)) return true;
            if (Number(this.rep.price || 0) !== Number(this.repInitial.price || 0)) return true;
            if (String(this.rep.supplierId || '') !== String(this.repInitial.supplierId || '')) return true;
            if (String(this.rep.supplierName || '') !== String(this.repInitial.supplierName || '')) return true;
            if (String(this.rep.brand || '') !== String(this.repInitial.brand || '')) return true;
            if (String(this.rep.serial || '').trim() !== '') return true;
            if (String(this.rep.reference || '').trim() !== '') return true;
            if (String(this.rep.remarks || '').trim() !== '') return true;
            if (this.repNewFiles.length > 0) return true;
            if (String(this.brandNewName || '').trim() !== '') return true;
            return false;
        },
        requestCloseReplace() {
            if (this.isReplaceDirty()) {
                this.discardModalTarget = 'replace';
                return;
            }
            this.replaceOpen = false;
        },
        confirmDiscardModal() {
            const target = this.discardModalTarget;
            this.discardModalTarget = null;
            if (target === 'edit') {
                this.editOpen = false;
                this.resetEditAttachments();
            } else if (target === 'replace') {
                this.replaceOpen = false;
                this.resetRepFiles();
            } else if (target === 'refund') {
                this.refundOpen = false;
                this.resetRefundFiles();
            }
        },
        resetRefundFiles() {
            this.refundNewFileUrls.forEach(url => { try { URL.revokeObjectURL(url); } catch (e) {} });
            this.refundNewFiles = [];
            this.refundNewFileUrls = [];
            this.refundFileError = '';
            this.$nextTick(() => this.syncRefundFilesInput());
        },
        syncRefundFilesInput() {
            const input = document.getElementById('bo-refund-files-input');
            if (!input || typeof DataTransfer === 'undefined') return;
            const dt = new DataTransfer();
            this.refundNewFiles.forEach(f => dt.items.add(f));
            input.files = dt.files;
        },
        addRefundFiles(event) {
            this.refundFileError = '';
            const incoming = Array.from((event && event.target && event.target.files) || []);
            const maxFiles = {{ BackOrders::FILE_MAX }};
            const maxPerFile = 10 * 1024 * 1024;
            for (const f of incoming) {
                const duplicate = this.refundNewFiles.some(
                    existing => existing.name === f.name && existing.size === f.size && existing.lastModified === f.lastModified
                );
                if (duplicate) continue;
                if (this.refundNewFiles.length >= maxFiles) {
                    this.refundFileError = 'Maximum of ' + maxFiles + ' files allowed.';
                    break;
                }
                if (f.size > maxPerFile) {
                    this.refundFileError = '&quot;' + f.name + '&quot; exceeds the 10 MB per-file limit.';
                    continue;
                }
                this.refundNewFiles.push(f);
                this.refundNewFileUrls.push(URL.createObjectURL(f));
            }
            this.syncRefundFilesInput();
            const picker = document.getElementById('bo-refund-files-picker');
            if (picker) picker.value = '';
        },
        removeRefundFile(idx) {
            const url = this.refundNewFileUrls[idx];
            if (url) { try { URL.revokeObjectURL(url); } catch (e) {} }
            this.refundNewFiles.splice(idx, 1);
            this.refundNewFileUrls.splice(idx, 1);
            this.refundFileError = '';
            this.syncRefundFilesInput();
        },
        clampRefundAmount(event, onBlur = false) {
            const max = Number(this.current?.max_refund || 0);
            let formatted = this.fmtMoneyInput(event?.target?.value ?? this.refundForm.amount);
            let num = this.parseMoneyInput(formatted);
            if (max > 0 && num > max) {
                num = max;
                formatted = onBlur ? this.fmtMoneyBlur(max) : this.fmtMoneyInput(max.toFixed(2));
            } else if (onBlur && formatted !== '') {
                if (num < 0.01) num = 0.01;
                formatted = this.fmtMoneyBlur(num);
            }
            this.refundForm.amountNum = num;
            this.refundForm.amount = formatted;
            if (event && event.target) event.target.value = formatted;
        },
        isRefundDirty() {
            if (String(this.refundForm.amount || '').trim() !== String(this.refundInitial.amount || '').trim()) return true;
            if (String(this.refundForm.reference || '').trim() !== String(this.refundInitial.reference || '').trim()) return true;
            if (String(this.refundForm.remarks || '') !== String(this.refundInitial.remarks || '')) return true;
            if (this.refundNewFiles.length > 0) return true;
            return false;
        },
        requestCloseRefund() {
            if (this.isRefundDirty()) {
                this.discardModalTarget = 'refund';
                return;
            }
            this.refundOpen = false;
        },
        openEdit(id) {
            this.selected = id;
            const bo = this.items[id];
            this.editTab = 'details';
            this.editStatus = bo && bo.status === 'waiting_restock' ? 'waiting_restock' : 'open';
            this.editReason = bo && bo.reason ? String(bo.reason) : '';
            this.editExpectedDate = bo && bo.expected_delivery_date ? String(bo.expected_delivery_date) : '';
            this.editRemarks = bo && bo.remarks ? String(bo.remarks) : '';
            this.editInitial = {
                status: this.editStatus,
                reason: this.editReason,
                expectedDate: this.editExpectedDate,
                remarks: this.editRemarks,
            };
            this.newReasonLabel = '';
            this.editingReasonId = null;
            this.editingReasonLabel = '';
            this.editingReasonOriginal = '';
            this.discardEditReasonConfirm = false;
            this.discardModalTarget = null;
            this.reasonToDelete = null;
            this.reasonError = '';
            this.reasonNotice = '';
            this.resetEditAttachments();
            this.editOpen = true;
            this.refreshIcons();
        },
        openRefund(id) {
            const bo = this.items[id];
            this.selected = id;
            const maxNum = bo && bo.max_refund > 0 ? Number(bo.max_refund) : 0;
            const initAmt = maxNum > 0 ? this.fmtMoneyBlur(maxNum) : '';
            const initRemarks = bo && bo.remarks ? String(bo.remarks) : '';
            this.refundForm = { amount: initAmt, amountNum: maxNum, reference: '', remarks: initRemarks };
            this.refundInitial = { amount: initAmt, reference: '', remarks: initRemarks };
            this.discardModalTarget = null;
            this.resetRefundFiles();
            this.refundOpen = true;
            this.refreshIcons();
        },
        resetRepFiles() {
            this.repNewFileUrls.forEach(url => { try { URL.revokeObjectURL(url); } catch (e) {} });
            this.repNewFiles = [];
            this.repNewFileUrls = [];
            this.repFileError = '';
            this.$nextTick(() => this.syncRepFilesInput());
        },
        syncRepFilesInput() {
            const input = document.getElementById('bo-rep-files-input');
            if (!input || typeof DataTransfer === 'undefined') return;
            const dt = new DataTransfer();
            this.repNewFiles.forEach(f => dt.items.add(f));
            input.files = dt.files;
        },
        addRepFiles(event) {
            this.repFileError = '';
            const incoming = Array.from((event && event.target && event.target.files) || []);
            const maxFiles = {{ BackOrders::FILE_MAX }};
            const maxPerFile = 10 * 1024 * 1024;
            for (const f of incoming) {
                const duplicate = this.repNewFiles.some(
                    existing => existing.name === f.name && existing.size === f.size && existing.lastModified === f.lastModified
                );
                if (duplicate) continue;
                if (this.repNewFiles.length >= maxFiles) {
                    this.repFileError = 'Maximum of ' + maxFiles + ' files allowed.';
                    break;
                }
                if (f.size > maxPerFile) {
                    this.repFileError = '&quot;' + f.name + '&quot; exceeds the 10 MB per-file limit.';
                    continue;
                }
                this.repNewFiles.push(f);
                this.repNewFileUrls.push(URL.createObjectURL(f));
            }
            this.syncRepFilesInput();
            const picker = document.getElementById('bo-rep-files-picker');
            if (picker) picker.value = '';
        },
        removeRepFile(idx) {
            const url = this.repNewFileUrls[idx];
            if (url) { try { URL.revokeObjectURL(url); } catch (e) {} }
            this.repNewFiles.splice(idx, 1);
            this.repNewFileUrls.splice(idx, 1);
            this.repFileError = '';
            this.syncRepFilesInput();
        },
        clampRepQty(event, onBlur = false) {
            const max = Math.max(1, Number(this.current?.quantity || 1));
            const raw = String(event?.target?.value ?? this.rep.quantity ?? '').trim();
            if (raw === '' && !onBlur) return;
            let val = parseInt(raw, 10);
            if (isNaN(val) || val < 1) val = 1;
            if (val > max) val = max;
            this.rep.quantity = val;
            if (event && event.target) event.target.value = String(val);
            if (Number(this.rep.damaged || 0) > val) {
                this.rep.damaged = val;
            }
        },
        clampRepDamaged(event, onBlur = false) {
            const max = Math.max(0, Number(this.rep.quantity || 0));
            const raw = String(event?.target?.value ?? this.rep.damaged ?? '').trim();
            if (raw === '' && !onBlur) return;
            let val = parseInt(raw, 10);
            if (isNaN(val) || val < 0) val = 0;
            if (val > max) val = max;
            this.rep.damaged = val;
            if (event && event.target) event.target.value = String(val);
        },
        openReplace(id) {
            const bo = this.items[id];
            this.selected = id;
            const unitPriceNum = Number(bo.unit_price || 0);
            const initSupplierId = bo.supplier_id ? String(bo.supplier_id) : '';
            const initSupplierName = bo.supplier_id ? '' : (bo.supplier || '');
            const initBrand = bo.brand ? String(bo.brand) : '';
            this.rep = {
                quantity: bo.quantity,
                damaged: 0,
                price: unitPriceNum,
                priceDisplay: this.fmtMoneyBlur(unitPriceNum),
                supplierId: initSupplierId,
                supplierName: initSupplierName,
                brand: initBrand,
                serial: '',
                reference: '',
                remarks: '',
            };
            this.repInitial = {
                quantity: bo.quantity,
                damaged: 0,
                price: unitPriceNum,
                supplierId: initSupplierId,
                supplierName: initSupplierName,
                brand: initBrand,
            };
            this.brandOpen = false;
            this.brandQuery = '';
            this.brandNewName = '';
            this.brandError = '';
            this.discardModalTarget = null;
            this.resetRepFiles();
            this.replaceOpen = true;
            this.refreshIcons();
        },
        cashPreview() {
            const bo = this.current;
            if (!bo || !bo.is_cash_advance) return '';
            const cost = (Number(this.rep.quantity) || 0) * (Number(this.rep.price) || 0);
            let available = 0, source = 'no refund recorded';
            if (bo.refund_amount !== null) { available = bo.refund_amount; source = 'refund of ' + this.money(available); }
            else if (bo.type === 'short') { available = bo.quantity * bo.unit_price; source = 'unspent ' + this.money(available) + ' for the missing items'; }
            const diff = Math.round((available - cost) * 100) / 100;
            if (diff > 0) return 'Cost ' + this.money(cost) + ' vs ' + source + ': ' + this.money(diff) + ' remaining – return to cashier.';
            if (diff < 0) return 'Cost ' + this.money(cost) + ' vs ' + source + ': additional ' + this.money(-diff) + ' needed from cashier.';
            return 'Cost ' + this.money(cost) + ' matches the ' + source + '.';
        },
        closeAll() {
            if (this.discardModalTarget) { this.discardModalTarget = null; return; }
            if (this.discardEditReasonConfirm) { this.discardEditReasonConfirm = false; return; }
            if (this.reasonToDelete) { if (!this.reasonSaving) this.reasonToDelete = null; return; }
            if (this.editOpen) { this.requestCloseEdit(); return; }
            if (this.replaceOpen) { this.requestCloseReplace(); return; }
            if (this.refundOpen) { this.requestCloseRefund(); return; }
            this.detailOpen = false;
        },
        refreshIcons() { this.$nextTick(() => { if (window.lucide && window.lucide.createIcons) window.lucide.createIcons(); }); }
    }"
    @keydown.escape.window="closeAll()"
    class="space-y-6"
>
    @unless($supported)
        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            Back orders are not set up yet. Run the database migrations to enable this page.
        </div>
    @endunless


    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
        @php
            $boSelectClass = 'h-9 min-w-0 rounded-xl border border-slate-200 bg-white px-3 text-xs font-medium text-slate-700 outline-none transition focus:border-blue-500';
            $statusDropdownLabels = [
                'all' => 'All statuses',
                'unresolved' => 'Action Required',
                'waiting_restock' => 'Waiting Restock',
                'refunded' => 'Refunded',
                'receiving' => 'For Second Count',
                'fulfilled' => 'Completed',
            ];
            $hasActiveBoFilter = ($filter && $filter !== 'all') || $typeFilter || $paymentFilter || $supplierFilter || filled(request('search'));
        @endphp
        {{-- Plain CSS so the admin grayscale theme doesn't mute the active-filter highlight. --}}
        <style>
            .bo-filter-active {
                background: #eef2ff !important;
                border-color: rgba(0, 37, 204, 0.55) !important;
                color: #0025cc !important;
                font-weight: 600;
            }
        </style>
        <div class="border-b border-gray-100 px-5 py-4">
            {{-- Header Row: Back Orders + Count (left) · Export PDF (right) --}}
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2.5">
                    <h2 class="text-base font-bold tracking-tight text-slate-900">Back Orders</h2>
                    @php
                        $boTotalCount = method_exists($backOrders, 'total') ? (int) $backOrders->total() : $backOrders->count();
                    @endphp
                    <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold tabular-nums text-slate-600">
                        {{ $boTotalCount }} total
                    </span>
                </div>
                @if(\Illuminate\Support\Facades\Route::has($routePrefix.'.export-pdf'))
                    @include('layouts.partials.export-pdf-button', [
                        'exportUrl' => route($routePrefix.'.export-pdf', array_filter([
                            'status' => $filter !== 'unresolved' ? $filter : null,
                            'search' => request('search') ?: null,
                            'type' => $typeFilter ?: null,
                            'payment' => $paymentFilter ?: null,
                            'supplier' => $supplierFilter ?: null,
                            'rr' => $rootRrId ?: null,
                        ])),
                    ])
                @endif
            </div>

            {{-- Single-Row Filter Bar: Search (left, flex-1) + Dropdowns (right) --}}
            <form method="GET" action="{{ route($routePrefix.'.index') }}" class="mt-3.5 flex w-full flex-wrap items-center gap-2 border-t border-slate-100 pt-3.5">
                @if($rootRrId)
                    <input type="hidden" name="rr" value="{{ $rootRrId }}">
                @endif
                <div class="relative min-w-[200px] flex-1">
                    <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400"></i>
                    <input
                        type="search"
                        name="search"
                        value="{{ request('search') }}"
                        placeholder="Search BO no., article, supplier, or RR no...."
                        class="h-9 w-full rounded-xl border border-slate-200 bg-white pl-8 pr-3 text-xs text-slate-900 outline-none focus:border-blue-500 {{ filled(request('search')) ? 'bo-filter-active' : '' }}"
                    >
                </div>
                <select name="status" aria-label="Status" class="{{ $boSelectClass }} shrink-0 {{ $filter !== 'all' ? 'bo-filter-active' : '' }}" onchange="this.form.submit()">
                    @foreach($filters as $key => $label)
                        <option value="{{ $key }}" @selected($filter === $key)>{{ $statusDropdownLabels[$key] ?? $label }}</option>
                    @endforeach
                </select>
                <select name="type" aria-label="Type" class="{{ $boSelectClass }} shrink-0 {{ $typeFilter ? 'bo-filter-active' : '' }}" onchange="this.form.submit()">
                    <option value="">All types</option>
                    @foreach(BackOrders::TYPES as $value => $label)
                        <option value="{{ $value }}" @selected($typeFilter === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <select name="payment" aria-label="Payment" class="{{ $boSelectClass }} shrink-0 {{ $paymentFilter ? 'bo-filter-active' : '' }}" onchange="this.form.submit()">
                    <option value="">All payments</option>
                    <option value="dp" @selected($paymentFilter === 'dp')>Direct Payment</option>
                    <option value="ci" @selected($paymentFilter === 'ci')>Cash Installment</option>
                    <option value="ca" @selected($paymentFilter === 'ca')>Cash Advance</option>
                </select>
                <select name="supplier" aria-label="Supplier" class="{{ $boSelectClass }} shrink-0 {{ $supplierFilter ? 'bo-filter-active' : '' }}" onchange="this.form.submit()">
                    <option value="">All suppliers</option>
                    <option value="original" @selected($supplierFilter === 'original')>Original supplier</option>
                    <option value="new" @selected($supplierFilter === 'new')>New supplier</option>
                </select>
                @if($hasActiveBoFilter)
                    <a href="{{ route($routePrefix.'.index', array_filter(['status' => 'all', 'rr' => $rootRrId])) }}" class="inline-flex h-9 shrink-0 items-center justify-center rounded-xl px-2.5 text-xs font-semibold text-slate-500 transition hover:bg-slate-100 hover:text-slate-900">Clear</a>
                @endif
            </form>
        </div>

        @if($rootRrId)
            <div class="flex items-center justify-between gap-3 border-b border-gray-100 bg-sky-50/60 px-5 py-2 text-sm text-sky-800">
                <span>Showing back orders from one Receiving Report only.</span>
                <a href="{{ $filterUrl(['rr' => null]) }}" class="font-medium underline">Show all</a>
            </div>
        @endif

        <div class="overflow-x-auto">
            <table class="w-full text-xs">
                <thead class="bg-slate-50/80">
                    <tr class="border-b border-slate-200/80 text-left text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <th class="py-3 pl-4 pr-2.5">Item</th>
                        <th class="px-2.5 py-3">Receiving Report</th>
                        <th class="px-2.5 py-3">Payment</th>
                        <th class="px-2.5 py-3">Supplier</th>
                        <th class="px-2.5 py-3 whitespace-nowrap">Expected</th>
                        <th class="px-2.5 py-3">Status</th>
                        <th class="py-3 pl-2.5 pr-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 bg-white">
                    @forelse($backOrders as $bo)
                        <tr class="align-top transition hover:bg-slate-50/70">
                            <td class="py-3 pl-4 pr-2.5">
                                <p class="max-w-[175px] truncate text-xs font-semibold text-slate-900" title="{{ $bo->back_order_article }}">{{ $bo->back_order_article }}</p>
                                <p class="mt-0.5 flex flex-wrap items-center gap-1 text-[11px]">
                                    <span class="font-semibold {{ $bo->back_order_type === 'damaged' ? 'text-rose-700' : 'text-amber-700' }}">{{ (int) $bo->back_order_quantity }} {{ $bo->back_order_unit ?: 'pcs' }} {{ strtolower(BackOrders::TYPES[$bo->back_order_type] ?? $bo->back_order_type) }}</span>
                                    <span class="text-slate-300">·</span>
                                    <span class="font-semibold tabular-nums text-slate-800">₱{{ number_format((float) $bo->back_order_unit_price, 2) }}</span>
                                </p>
                                <p class="mt-0.5 whitespace-nowrap font-mono text-[10px] text-slate-400">
                                    {{ \App\Support\BackOrderNumber::label($bo) }}
                                    @if($bo->is_replacement_line)
                                        <span class="font-sans">· replacement</span>
                                    @endif
                                </p>
                            </td>
                            <td class="whitespace-nowrap px-2.5 py-3 text-slate-600">
                                @if($canManage)
                                    <a href="{{ \App\Support\ProcurementPortal::route('rr.index', ['view_rr' => $bo->back_order_root_receiving_report_id]) }}" class="font-semibold tabular-nums text-[#0025cc] hover:underline">{{ $bo->root_rr_number ?: 'RR #'.$bo->back_order_root_receiving_report_id }}</a>
                                @else
                                    <p class="font-semibold tabular-nums text-slate-800">{{ $bo->root_rr_number ?: 'RR #'.$bo->back_order_root_receiving_report_id }}</p>
                                @endif
                                @if($bo->authority_purchase_form_number)
                                    <p class="mt-0.5 text-[10px] tabular-nums text-slate-500">{{ $bo->authority_purchase_form_number }}</p>
                                @endif
                                @if($bo->root_rr_status)
                                    @php $rrPill = $rrStatusPill($bo->root_rr_status); @endphp
                                    <p class="mt-1">
                                        <span class="inline-flex items-center gap-1 whitespace-nowrap rounded-full border px-2 py-0.5 text-[10px] font-semibold" style="background:{{ $rrPill['bg'] }};color:{{ $rrPill['color'] }};border-color:{{ $rrPill['border'] }};">
                                            <span class="h-1.5 w-1.5 rounded-full" style="background:{{ $rrPill['dot'] }};"></span>
                                            {{ $rrPill['label'] }}
                                        </span>
                                    </p>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-2.5 py-3">
                                @if(!empty($bo->payment_label))
                                    @php $payPill = $paymentPill($bo->payment_label); @endphp
                                    <span class="inline-flex items-center gap-1 whitespace-nowrap rounded-full border px-2 py-0.5 text-[10px] font-semibold" style="background:{{ $payPill['bg'] }};color:{{ $payPill['color'] }};border-color:{{ $payPill['border'] }};">
                                        <span class="h-1.5 w-1.5 rounded-full" style="background:{{ $payPill['dot'] }};"></span>
                                        {{ $payPill['label'] }}
                                    </span>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="px-2.5 py-3 text-slate-600">
                                <p class="max-w-[125px] truncate font-medium text-slate-800" title="{{ $bo->back_order_supplier_name ?: '—' }}">{{ $bo->back_order_supplier_name ?: '—' }}</p>
                                @if($bo->back_order_replacement_item_id)
                                    <p class="mt-1 inline-flex max-w-[125px] truncate rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $bo->is_new_supplier ? 'bg-violet-50 text-violet-700' : 'bg-sky-50 text-sky-700' }}" title="{{ $bo->is_new_supplier ? 'New supplier: '.$bo->back_order_replacement_supplier_name : 'Same supplier' }}">
                                        {{ $bo->is_new_supplier ? 'New: '.$bo->back_order_replacement_supplier_name : 'Same supplier' }}
                                    </p>
                                    <p class="mt-0.5 whitespace-nowrap text-[10px] tabular-nums text-slate-500">{{ (int) $bo->back_order_replacement_quantity }} × ₱{{ number_format((float) $bo->back_order_replacement_unit_price, 2) }}</p>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-2.5 py-3">
                                @if($bo->is_cash_advance)
                                    <span class="text-slate-400">—</span>
                                @elseif(!empty($bo->back_order_expected_delivery_date))
                                    @php
                                        $expectedDate = \Carbon\Carbon::parse($bo->back_order_expected_delivery_date);
                                        $isOverdue = $bo->is_unresolved && $expectedDate->startOfDay()->lt(now()->startOfDay());
                                    @endphp
                                    <p class="font-semibold tabular-nums {{ $isOverdue ? 'text-rose-700' : 'text-slate-800' }}">{{ $expectedDate->format('M d, Y') }}</p>
                                    @if($isOverdue)
                                        <p class="mt-0.5 text-[11px] font-semibold text-rose-600">Overdue</p>
                                    @endif
                                @else
                                    <span class="{{ $bo->back_order_status === BackOrders::STATUS_WAITING_RESTOCK ? 'font-medium text-amber-700' : 'text-slate-400' }}">
                                        {{ $bo->back_order_status === BackOrders::STATUS_WAITING_RESTOCK ? 'Not set' : '—' }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-2.5 py-3">
                                @php
                                    $st = $statusMeta[$bo->back_order_status] ?? [
                                        'label' => BackOrders::statusLabel($bo->back_order_status),
                                        'sub' => null,
                                        'bg' => '#f8fafc', 'color' => '#475569', 'border' => '#e2e8f0', 'dot' => '#64748b',
                                    ];
                                @endphp
                                <span class="inline-flex items-center gap-1 whitespace-nowrap rounded-full border px-2 py-0.5 text-[10px] font-bold" style="background:{{ $st['bg'] }};color:{{ $st['color'] }};border-color:{{ $st['border'] }};">
                                    <span class="h-1.5 w-1.5 rounded-full" style="background:{{ $st['dot'] }};"></span>
                                    {{ $st['label'] }}
                                </span>
                                @if(!empty($st['sub']))
                                    <p class="mt-1 text-[10px] font-medium leading-snug text-slate-500">{{ $st['sub'] }}</p>
                                @endif
                                @if($bo->back_order_refund_amount !== null)
                                    <p class="mt-0.5 whitespace-nowrap text-[10px] font-medium tabular-nums text-slate-600">Refunded ₱{{ number_format((float) $bo->back_order_refund_amount, 2) }}</p>
                                @endif
                            </td>
                            <td class="whitespace-nowrap py-3 pl-2.5 pr-4 text-right">
                                <div class="inline-flex items-center justify-end gap-1">
                                    <button
                                        type="button"
                                        @click="openDetail({{ $bo->back_order_id }})"
                                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
                                        title="View details"
                                        aria-label="View details"
                                    ><i data-lucide="eye" class="h-3.5 w-3.5"></i></button>
                                    @if($canManage && $bo->is_unresolved)
                                        <button
                                            type="button"
                                            @click="openEdit({{ $bo->back_order_id }})"
                                            @disabled(!$bo->can_replace)
                                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-50 hover:text-slate-900 disabled:cursor-not-allowed disabled:opacity-40"
                                            title="{{ $bo->can_replace ? 'Reason, remarks & attachments' : $bo->replace_blocked_reason }}"
                                            aria-label="Reason, remarks & attachments"
                                        ><i data-lucide="message-square-text" class="h-3.5 w-3.5"></i></button>
                                    @endif
                                    @if($canManage && $bo->can_refund)
                                        <button
                                            type="button"
                                            @click="openRefund({{ $bo->back_order_id }})"
                                            @disabled(!$bo->can_replace)
                                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-700 transition hover:bg-emerald-100 hover:text-emerald-800 disabled:cursor-not-allowed disabled:opacity-40"
                                            title="{{ $bo->can_replace ? ($bo->is_cash_advance ? 'Record supplier refund' : 'Record supplier refund / credit memo') : $bo->replace_blocked_reason }}"
                                            aria-label="Record refund"
                                        ><i data-lucide="banknote" class="h-3.5 w-3.5"></i></button>
                                    @endif
                                    @if($canManage && $bo->back_order_status === BackOrders::STATUS_REFUNDED && \App\Support\ProcurementPaymentPath::allowsMultiSupplier($bo->back_order_payment_path))
                                        <form method="POST" action="{{ route($routePrefix.'.close-refund', $bo->back_order_id) }}" class="inline-flex" data-pur-confirm="Close this back order without buying a replacement? The refunded cash will be returned to the cashier on Liquidation and the RR can auto-complete." data-pur-confirm-title="Close Back Order (Return Cash)" data-pur-confirm-ok="Close & Return Cash">
                                            @csrf
                                            <button
                                                type="submit"
                                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-700 transition hover:bg-emerald-100"
                                                title="Close without replacement & return cash to cashier"
                                                aria-label="Return cash and close"
                                            ><i data-lucide="check-circle-2" class="h-3.5 w-3.5"></i></button>
                                        </form>
                                    @endif
                                    @if($canManage && in_array($bo->back_order_status, BackOrders::REPLACEABLE, true))
                                        <button
                                            type="button"
                                            @click="openReplace({{ $bo->back_order_id }})"
                                            @disabled(!$bo->can_replace)
                                            title="{{ $bo->can_replace ? 'Record replacement delivery' : $bo->replace_blocked_reason }}"
                                            aria-label="Record replacement"
                                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-[#0025cc] text-white transition hover:bg-[#001db3] disabled:cursor-not-allowed disabled:opacity-40"
                                        ><i data-lucide="package-plus" class="h-3.5 w-3.5"></i></button>
                                    @endif
                                    @if($canManage && $bo->can_undo)
                                        <form method="POST" action="{{ route($routePrefix.'.undo-replacement', $bo->back_order_id) }}" class="inline-flex" data-pur-confirm="Remove the replacement row from the RR? The back order will be open again." data-pur-confirm-title="Undo replacement" data-pur-confirm-ok="Undo">
                                            @csrf
                                            <button
                                                type="submit"
                                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
                                                title="Undo replacement entry before second count"
                                                aria-label="Undo replacement"
                                            ><i data-lucide="undo-2" class="h-3.5 w-3.5"></i></button>
                                        </form>
                                    @endif
                                </div>
                                @if($canManage && !$bo->can_replace && $bo->replace_blocked_reason)
                                    <p class="mt-1 text-[10px] text-slate-400">Awaiting Second Count</p>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-14 text-center">
                                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-gray-100 text-gray-400">
                                    <i data-lucide="package-check" class="h-6 w-6"></i>
                                </div>
                                <p class="mt-3 text-sm font-medium text-gray-700">No back orders here</p>
                                <p class="mt-1 text-xs text-gray-500">Back orders appear when an RR is submitted with missing or damaged items, or when Receiving finds them at second count.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if(method_exists($backOrders, 'links') && $backOrders->hasPages())
            <div class="border-t border-gray-100 px-5 py-3">{{ $backOrders->links() }}</div>
        @endif
    </div>

    {{-- Details --}}
    <template x-teleport="body">
        <div x-show="detailOpen && current" x-cloak class="fixed inset-0 z-50 overflow-y-auto">
            <div class="fixed inset-0 bg-black/40" @click="detailOpen = false"></div>
            <div class="relative flex min-h-full items-center justify-center p-4" @click="detailOpen = false">
                <div class="relative w-full max-w-2xl overflow-hidden rounded-2xl bg-white shadow-xl" @click.stop>
                    <template x-if="current">
                        <div>
                            <div class="flex items-start justify-between gap-3 border-b px-6 py-5">
                                <div class="min-w-0 flex-1">
                                    <h3 class="break-words [overflow-wrap:anywhere] text-lg font-semibold text-gray-900" x-text="current.article"></h3>
                                    <p class="break-words text-sm text-gray-500" x-text="current.number + ' · ' + current.type_label + ' · ' + current.rr"></p>
                                </div>
                                <button type="button" @click="detailOpen = false" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-gray-200 bg-gray-50 text-gray-600" aria-label="Close"><i data-lucide="x" class="h-4 w-4"></i></button>
                            </div>
                            <div class="grid grid-cols-2 gap-x-6 gap-y-4 px-6 py-5 text-sm">
                                <div><p class="text-xs text-gray-500">Quantity</p><p class="font-medium text-gray-900" x-text="current.quantity + ' ' + (current.unit || 'pcs') + ' ' + current.type_label.toLowerCase()"></p></div>
                                <div><p class="text-xs text-gray-500">Unit price</p><p class="font-medium text-gray-900" x-text="money(current.unit_price)"></p></div>
                                <div><p class="text-xs text-gray-500">Original supplier</p><p class="font-medium text-gray-900" x-text="current.supplier || '—'"></p></div>
                                <div><p class="text-xs text-gray-500">Payment</p><p class="font-medium text-gray-900" x-text="current.payment_label || '—'"></p></div>
                                <div><p class="text-xs text-gray-500">Status</p><p class="font-medium text-gray-900" x-text="current.status_label"></p></div>
                                <div><p class="text-xs text-gray-500">Reason</p><p class="font-medium text-gray-900" x-text="current.reason_label"></p></div>
                                <div x-show="!current.is_cash_advance">
                                    <p class="text-xs text-gray-500">Expected delivery</p>
                                    <p class="font-medium" :class="current.expected_delivery_overdue ? 'text-rose-700' : 'text-gray-900'" x-text="current.expected_delivery_label || '—'"></p>
                                    <p class="mt-0.5 text-[11px] font-medium text-rose-600" x-show="current.expected_delivery_overdue">Overdue</p>
                                </div>
                                <template x-if="current.replacement">
                                    <div class="col-span-2 rounded-lg border px-4 py-3" :class="current.replacement.is_new ? 'border-violet-100 bg-violet-50/60' : 'border-sky-100 bg-sky-50/60'">
                                        <p class="text-xs font-semibold" :class="current.replacement.is_new ? 'text-violet-700' : 'text-sky-700'" x-text="'Replacement row · ' + (current.replacement.is_new ? 'New supplier' : 'Same supplier')"></p>
                                        <p class="mt-1 text-gray-800" x-text="current.replacement.quantity + ' ' + (current.unit || 'pcs') + ' × ' + money(current.replacement.unit_price) + ' from ' + (current.replacement.supplier || '—') + (current.replacement.reference ? ' · Ref ' + current.replacement.reference : '')"></p>
                                    </div>
                                </template>
                                <div x-show="current.refund_amount !== null"><p class="text-xs text-gray-500">Refund</p><p class="font-medium text-gray-900" x-text="money(current.refund_amount) + (current.refund_reference ? ' · ' + current.refund_reference : '')"></p></div>
                                <div class="col-span-2 min-w-0" x-show="current.cash_note"><p class="text-xs text-gray-500">Cash note</p><p class="break-words [overflow-wrap:anywhere] text-gray-800" x-text="current.cash_note"></p></div>
                                <div class="col-span-2 min-w-0" x-show="current.remarks"><p class="text-xs text-gray-500">Remarks</p><p class="whitespace-pre-line break-words [overflow-wrap:anywhere] text-gray-800" x-text="current.remarks"></p></div>
                                @foreach(['files' => 'Attachments', 'refund_files' => 'Refund proof', 'replacement_files' => 'Replacement receipt'] as $key => $label)
                                    <div class="col-span-2" x-show="current.{{ $key }}.length">
                                        <p class="mb-1.5 text-xs text-gray-500">{{ $label }}</p>
                                        <div class="flex flex-wrap gap-2">
                                            <template x-for="file in current.{{ $key }}" :key="file.url">
                                                <a :href="file.url" target="_blank" rel="noopener" class="block overflow-hidden rounded-lg border border-gray-200" :class="file.image ? 'h-20 w-20' : 'flex h-20 w-32 flex-col items-center justify-center gap-1 bg-gray-50 px-2 text-center'">
                                                    <template x-if="file.image"><img :src="file.url" :alt="file.name" class="h-full w-full object-cover"></template>
                                                    <template x-if="!file.image"><span class="line-clamp-2 break-all text-[11px] text-gray-600" x-text="file.name"></span></template>
                                                </a>
                                            </template>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            <div class="flex justify-end border-t bg-gray-50 px-6 py-4">
                                <button type="button" @click="detailOpen = false" class="rounded-lg px-4 py-2 text-sm font-medium text-gray-600 hover:text-gray-900">Close</button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </template>

    @if($canManage)
        {{-- Reason, remarks, attachments --}}
        <template x-teleport="body">
            <div x-show="editOpen && current" x-cloak class="fixed inset-0 z-50 overflow-y-auto">
                <div class="fixed inset-0 bg-black/40 backdrop-blur-[1px]" @click="requestCloseEdit()"></div>
                <div class="relative flex min-h-full items-center justify-center p-4" @click="requestCloseEdit()">
                    <form method="POST" :action="current ? current.update_url : '#'" enctype="multipart/form-data" class="relative w-full max-w-lg overflow-hidden rounded-2xl bg-white shadow-xl" @click.stop>
                        @csrf
                        <template x-if="current">
                            <div>
                                <div class="flex items-start justify-between gap-3 border-b border-gray-100 px-5 py-4">
                                    <div class="min-w-0">
                                        <h3 class="text-base font-semibold text-gray-900">Reason &amp; attachments</h3>
                                        <p class="mt-0.5 truncate text-xs text-gray-500" x-text="current.quantity + ' ' + (current.unit || 'pcs') + ' ' + current.type_label.toLowerCase() + ' · ' + current.article"></p>
                                    </div>
                                    <button type="button" @click="requestCloseEdit()" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-gray-200 bg-gray-50 text-gray-500 transition hover:bg-gray-100 hover:text-gray-700" aria-label="Close"><i data-lucide="x" class="h-4 w-4"></i></button>
                                </div>
                                <div class="flex items-center gap-1.5 border-b border-gray-100 bg-gray-50/70 px-5 py-2">
                                    <button
                                        type="button"
                                        @click="editTab = 'details'"
                                        class="rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                                        :class="editTab === 'details' ? 'bg-white text-gray-900 shadow-sm ring-1 ring-gray-200' : 'text-gray-500 hover:text-gray-800'"
                                    >Details</button>
                                    <button
                                        type="button"
                                        @click="editTab = 'reasons'; reasonError = ''; reasonNotice = ''"
                                        class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                                        :class="editTab === 'reasons' ? 'bg-white text-[#0025cc] shadow-sm ring-1 ring-gray-200' : 'text-gray-500 hover:text-gray-800'"
                                    >
                                        <span>Manage Reasons</span>
                                        <span class="rounded-full bg-gray-200/80 px-1.5 py-0.2 text-[10px] font-bold text-gray-600" x-text="reasonsList.filter(r => r.is_active).length"></span>
                                    </button>
                                </div>
                                <div x-show="editTab === 'details'" class="space-y-3.5 px-5 py-4">
                                    <div class="grid grid-cols-1 gap-3" :class="!current.is_cash_advance && ['open', 'waiting_restock'].includes(current.status) ? 'sm:grid-cols-2' : ''">
                                        <div>
                                            <div class="mb-1 flex items-baseline justify-between gap-2">
                                                <label class="text-xs font-medium text-gray-700">Reason <span class="text-red-500">*</span></label>
                                                <button type="button" @click="editTab = 'reasons'; reasonError = ''; reasonNotice = ''" class="text-[11px] font-semibold text-[#0025cc] hover:underline">Manage</button>
                                            </div>
                                            <select name="back_order_reason" x-model="editReason" required class="h-9 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-800 focus:border-[#0025cc] focus:outline-none focus:ring-2 focus:ring-[#0025cc]/15">
                                                <option value="">Select a reason</option>
                                                <template x-for="r in activeReasonsList" :key="r.reason_key">
                                                    <option :value="r.reason_key" :selected="editReason === r.reason_key" x-text="r.reason_label + (r.is_active ? '' : ' (Inactive)')"></option>
                                                </template>
                                            </select>
                                        </div>
                                        <div x-show="!current.is_cash_advance && ['open', 'waiting_restock'].includes(current.status)">
                                            <label class="mb-1 block text-xs font-medium text-gray-700">
                                                Expected delivery
                                                <span class="text-red-500" x-show="editStatus === 'waiting_restock'">*</span>
                                            </label>
                                            <input
                                                type="date"
                                                name="back_order_expected_delivery_date"
                                                min="{{ now()->toDateString() }}"
                                                x-model="editExpectedDate"
                                                :disabled="current.is_cash_advance || !['open', 'waiting_restock'].includes(current.status)"
                                                :required="!current.is_cash_advance && editStatus === 'waiting_restock'"
                                                class="h-9 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-800 focus:border-[#0025cc] focus:outline-none focus:ring-2 focus:ring-[#0025cc]/15"
                                            >
                                            @error('back_order_expected_delivery_date')
                                                <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                                            @enderror
                                        </div>
                                    </div>
                                    <div x-show="['open', 'waiting_restock'].includes(current.status)">
                                        <label class="mb-1 block text-xs font-medium text-gray-700">Supplier status</label>
                                        <div class="grid grid-cols-2 gap-2.5">
                                            <label class="flex cursor-pointer items-start gap-2.5 rounded-lg border px-3 py-2.5 transition" :class="editStatus === 'open' ? 'border-[#0025cc] bg-blue-50/40 ring-1 ring-[#0025cc]/20' : 'border-gray-200 bg-white hover:border-gray-300'">
                                                <input type="radio" name="back_order_status" value="open" x-model="editStatus" class="mt-0.5 accent-[#0025cc]">
                                                <span class="min-w-0">
                                                    <span class="block text-xs font-semibold text-gray-900">Action Required</span>
                                                    <span class="block text-[11px] leading-snug text-gray-500">Can be delivered now</span>
                                                </span>
                                            </label>
                                            <label class="flex cursor-pointer items-start gap-2.5 rounded-lg border px-3 py-2.5 transition" :class="editStatus === 'waiting_restock' ? 'border-[#0025cc] bg-blue-50/40 ring-1 ring-[#0025cc]/20' : 'border-gray-200 bg-white hover:border-gray-300'">
                                                <input type="radio" name="back_order_status" value="waiting_restock" x-model="editStatus" class="mt-0.5 accent-[#0025cc]">
                                                <span class="min-w-0">
                                                    <span class="block text-xs font-semibold text-gray-900">Waiting for restock</span>
                                                    <span class="block text-[11px] leading-snug text-gray-500">Supplier out of stock</span>
                                                </span>
                                            </label>
                                        </div>
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-xs font-medium text-gray-700">
                                            Remarks
                                            <span class="text-red-500" x-show="editReason === 'other'">*</span>
                                            <span class="font-normal text-gray-400" x-show="editReason === 'other'">(required for Other)</span>
                                        </label>
                                        <textarea name="back_order_remarks" rows="2" maxlength="{{ \App\Support\InputLimits::NOTES }}" x-model="editRemarks" :required="editReason === 'other'" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-800 placeholder:text-gray-400 focus:border-[#0025cc] focus:outline-none focus:ring-2 focus:ring-[#0025cc]/15" :placeholder="editReason === 'other' ? 'Please explain the reason...' : 'What did the supplier say?'"></textarea>
                                    </div>
                                    <div>
                                        <div class="mb-1 flex items-baseline justify-between gap-2">
                                            <label class="text-xs font-medium text-gray-700">Attachments</label>
                                            <span
                                                class="text-[11px] font-semibold"
                                                :class="editTotalFileCount() > 0 ? 'text-[#0025cc]' : 'font-normal text-gray-400'"
                                                x-text="editTotalFileCount() > 0 ? (editTotalFileCount() + (editTotalFileCount() === 1 ? ' file' : ' files')) : 'Up to {{ BackOrders::FILE_MAX }} files · 10 MB max'"
                                            ></span>
                                        </div>
                                        <input type="file" id="bo-edit-attachments-input" name="attachments[]" multiple class="hidden">
                                        <input type="file" id="bo-edit-attachments-picker" accept="{{ $fileAccept }}" multiple @change="addEditAttachments($event)" class="hidden">
                                        <template x-for="rIdx in editRemovedFiles" :key="'rm-' + rIdx">
                                            <input type="hidden" name="remove_files[]" :value="rIdx">
                                        </template>
                                        <div
                                            class="flex flex-wrap items-center justify-between gap-2.5 rounded-xl border border-slate-300 bg-white px-3 py-2 transition hover:border-slate-400"
                                            :style="editFileError ? 'border-color:#dc2626;' : ''"
                                            @dragover.prevent
                                            @drop.prevent="if ($event.dataTransfer && $event.dataTransfer.files) addEditAttachments({ target: { files: $event.dataTransfer.files } })"
                                        >
                                            <div class="flex min-w-0 items-center gap-2.5">
                                                <button
                                                    type="button"
                                                    @click="document.getElementById('bo-edit-attachments-picker')?.click()"
                                                    class="inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-slate-300 bg-slate-50 px-2.5 py-1 text-xs font-semibold text-slate-700 transition hover:bg-slate-100"
                                                >
                                                    <span x-text="editTotalFileCount() > 0 ? '+ Add More Files' : 'Choose Files'"></span>
                                                </button>
                                                <span
                                                    class="truncate text-xs text-slate-500"
                                                    x-text="editNewFiles.length > 0
                                                        ? (editNewFiles.length + (editNewFiles.length === 1 ? ' new file ready' : ' new files ready') + ' · Click any file to preview')
                                                        : 'Select files or drag &amp; drop'"
                                                ></span>
                                            </div>
                                            <span
                                                x-show="editTotalFileCount() > 0"
                                                x-cloak
                                                class="shrink-0 rounded-full border border-blue-200 bg-blue-50 px-2 py-0.5 text-[11px] font-bold text-[#0025cc]"
                                                x-text="editTotalFileCount() + (editTotalFileCount() === 1 ? ' file' : ' files')"
                                            ></span>
                                        </div>
                                        <p class="mt-1 text-[11px] text-gray-400">Images, PDF, Word, or Excel · Up to {{ BackOrders::FILE_MAX }} files · Max 10 MB each.</p>
                                        <p x-show="editFileError" x-text="editFileError" class="mt-1 text-xs font-semibold text-red-600"></p>
                                        <ul class="mt-2 max-h-36 space-y-1.5 overflow-y-auto" x-show="editTotalFileCount() > 0">
                                            <template x-for="(file, index) in current.files" :key="'saved-' + file.url">
                                                <li x-show="!editRemovedFiles.includes(index)" class="flex items-center justify-between gap-3 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs">
                                                    <a :href="file.url" target="_blank" rel="noopener noreferrer" class="min-w-0 truncate font-semibold text-[#0025cc] hover:underline" title="Open in new tab" x-text="file.name"></a>
                                                    <div class="flex shrink-0 items-center gap-3">
                                                        <span class="text-slate-400">Saved</span>
                                                        <a :href="file.url" target="_blank" rel="noopener noreferrer" class="font-semibold text-[#0025cc] hover:underline">View</a>
                                                        <button type="button" @click="removeEditExistingFile(index)" class="font-semibold text-red-600 hover:underline">Remove</button>
                                                    </div>
                                                </li>
                                            </template>
                                            <template x-for="(file, fIdx) in editNewFiles" :key="'new-' + file.name + '-' + file.size + '-' + fIdx">
                                                <li class="flex items-center justify-between gap-3 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs">
                                                    <a :href="editNewFileUrls[fIdx] || '#'" target="_blank" rel="noopener noreferrer" class="min-w-0 truncate font-semibold text-[#0025cc] hover:underline" title="Open in new tab" x-text="file.name"></a>
                                                    <div class="flex shrink-0 items-center gap-3">
                                                        <span class="text-slate-400" x-text="formatFileSize(file.size)"></span>
                                                        <a :href="editNewFileUrls[fIdx] || '#'" target="_blank" rel="noopener noreferrer" class="font-semibold text-[#0025cc] hover:underline">View</a>
                                                        <button type="button" @click="removeEditNewFile(fIdx)" class="font-semibold text-red-600 hover:underline">Remove</button>
                                                    </div>
                                                </li>
                                            </template>
                                        </ul>
                                    </div>
                                </div>
                                <div x-show="editTab === 'reasons'" class="space-y-3 px-5 py-4">
                                    <div>
                                        <label class="mb-1 block text-xs font-medium text-gray-700">Add new reason</label>
                                        <div class="flex items-center gap-2">
                                            <input
                                                type="text"
                                                maxlength="60"
                                                x-model="newReasonLabel"
                                                @keydown.enter.prevent="addReason()"
                                                placeholder="e.g. Supplier delivery delay"
                                                class="h-9 min-w-0 flex-1 rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-800 placeholder:text-gray-400 focus:border-[#0025cc] focus:outline-none focus:ring-2 focus:ring-[#0025cc]/15"
                                            >
                                            <button
                                                type="button"
                                                @click="addReason()"
                                                :disabled="reasonSaving"
                                                class="h-9 shrink-0 rounded-lg bg-[#0025cc] px-3.5 text-xs font-semibold text-white transition hover:bg-[#001db3] disabled:opacity-50"
                                                x-text="reasonSaving ? 'Saving…' : '+ Add'"
                                            ></button>
                                        </div>
                                        <p x-show="reasonError" x-text="reasonError" class="mt-1.5 text-xs font-medium text-red-600"></p>
                                        <p x-show="reasonNotice" x-text="reasonNotice" class="mt-1.5 text-xs font-medium text-emerald-700"></p>
                                    </div>
                                    <div class="max-h-60 divide-y divide-gray-100 overflow-y-auto rounded-xl border border-gray-200 bg-white">
                                        <template x-for="r in reasonsList" :key="r.back_order_reason_id">
                                            <div class="flex items-center justify-between gap-2 px-3 py-2 text-xs">
                                                <template x-if="editingReasonId === r.back_order_reason_id">
                                                    <div class="flex min-w-0 flex-1 items-center gap-1.5">
                                                        <input
                                                            type="text"
                                                            maxlength="60"
                                                            x-model="editingReasonLabel"
                                                            @keydown.enter.prevent="saveEditReason(r)"
                                                            @keydown.escape.prevent="requestCancelEditReason()"
                                                            class="h-7 min-w-0 flex-1 rounded-md border border-[#0025cc] bg-white px-2 text-xs text-gray-900 outline-none"
                                                        >
                                                        <button type="button" @click="saveEditReason(r)" :disabled="reasonSaving" class="rounded-md bg-[#0025cc] px-2 py-1 text-[11px] font-semibold text-white hover:bg-[#001db3]">Save</button>
                                                        <button type="button" @click="requestCancelEditReason()" class="rounded-md px-2 py-1 text-[11px] font-medium text-gray-500 hover:text-gray-800">Cancel</button>
                                                    </div>
                                                </template>
                                                <template x-if="editingReasonId !== r.back_order_reason_id">
                                                    <div class="flex min-w-0 flex-1 items-center justify-between gap-2">
                                                        <div class="flex min-w-0 items-center gap-2">
                                                            <span class="h-1.5 w-1.5 shrink-0 rounded-full" :class="r.is_active ? 'bg-emerald-500' : 'bg-gray-300'"></span>
                                                            <span class="truncate font-medium" :class="r.is_active ? 'text-gray-800' : 'text-gray-400 line-through'" x-text="r.reason_label"></span>
                                                        </div>
                                                        <div class="flex shrink-0 items-center gap-2.5">
                                                            <template x-if="r.is_system">
                                                                <span class="rounded-full bg-gray-100 px-2 py-0.5 text-[10px] font-semibold text-gray-500">System</span>
                                                            </template>
                                                            <template x-if="!r.is_system">
                                                                <div class="flex items-center gap-2.5">
                                                                    <button type="button" @click="startEditReason(r)" class="font-semibold text-[#0025cc] hover:underline">Rename</button>
                                                                    <button type="button" @click="toggleReasonActive(r)" :disabled="reasonSaving" class="font-medium text-gray-600 hover:text-gray-900 hover:underline" x-text="r.is_active ? 'Hide' : 'Show'"></button>
                                                                    <button type="button" @click="requestDeleteReason(r)" :disabled="reasonSaving" class="font-semibold text-red-600 hover:underline">Delete</button>
                                                                </div>
                                                            </template>
                                                        </div>
                                                    </div>
                                                </template>
                                            </div>
                                        </template>
                                    </div>
                                    <p class="text-[11px] text-gray-400">Changes apply immediately to the Reason dropdown. Reasons already used by back orders can be hidden instead of deleted.</p>
                                </div>
                                <div class="flex justify-end gap-2 border-t border-gray-100 bg-gray-50 px-5 py-3">
                                    <template x-if="editTab === 'reasons'">
                                        <button type="button" @click="editTab = 'details'" class="rounded-lg bg-[#0025cc] px-4 py-1.5 text-sm font-semibold text-white transition hover:bg-[#001db3]">Back to Details</button>
                                    </template>
                                    <template x-if="editTab === 'details'">
                                        <div class="flex items-center gap-2">
                                            <button type="button" @click="requestCloseEdit()" class="rounded-lg px-3.5 py-1.5 text-sm font-medium text-gray-600 transition hover:bg-gray-200/60 hover:text-gray-900">Cancel</button>
                                            <button type="submit" class="rounded-lg bg-[#0025cc] px-4 py-1.5 text-sm font-semibold text-white transition hover:bg-[#001db3]">Save</button>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </form>
                </div>
            </div>
        </template>

        {{-- Confirm delete reason --}}
        <template x-teleport="body">
            <div x-show="reasonToDelete" x-cloak class="fixed inset-0 z-[60] overflow-y-auto" @keydown.escape.window="if (reasonToDelete && !reasonSaving) reasonToDelete = null">
                <div class="fixed inset-0 bg-black/50 backdrop-blur-[1px]" @click="if (!reasonSaving) reasonToDelete = null"></div>
                <div class="relative flex min-h-full items-center justify-center p-4" @click="if (!reasonSaving) reasonToDelete = null">
                    <div class="relative w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-2xl" @click.stop>
                        <div class="px-6 pt-6 pb-5">
                            <div class="flex items-start gap-3.5">
                                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-red-50 text-red-600">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"/></svg>
                                </div>
                                <div class="min-w-0">
                                    <h4 class="text-base font-semibold text-gray-900">Delete reason?</h4>
                                    <p class="mt-1.5 text-sm leading-relaxed text-gray-500">
                                        Are you sure you want to delete <span class="font-semibold text-gray-800" x-text="reasonToDelete ? ('&quot;' + reasonToDelete.reason_label + '&quot;') : ''"></span>? This action cannot be undone.
                                    </p>
                                </div>
                            </div>
                        </div>
                        <div class="flex justify-end gap-2.5 border-t border-gray-100 bg-gray-50 px-6 py-4">
                            <button type="button" @click="reasonToDelete = null" :disabled="reasonSaving" class="rounded-lg px-4 py-2 text-sm font-medium text-gray-600 transition hover:bg-gray-200/60 hover:text-gray-900 disabled:opacity-50">Cancel</button>
                            <button type="button" @click="confirmDeleteReason()" :disabled="reasonSaving" class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-red-700 disabled:opacity-50" x-text="reasonSaving ? 'Deleting…' : 'Delete'"></button>
                        </div>
                    </div>
                </div>
            </div>
        </template>

        {{-- Confirm discard reason rename --}}
        <template x-teleport="body">
            <div x-show="discardEditReasonConfirm" x-cloak class="fixed inset-0 z-[60] overflow-y-auto" @keydown.escape.window="if (discardEditReasonConfirm) discardEditReasonConfirm = false">
                <div class="fixed inset-0 bg-black/50 backdrop-blur-[1px]" @click="discardEditReasonConfirm = false"></div>
                <div class="relative flex min-h-full items-center justify-center p-4" @click="discardEditReasonConfirm = false">
                    <div class="relative w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-2xl" @click.stop>
                        <div class="px-6 pt-6 pb-5">
                            <div class="flex items-start gap-3.5">
                                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-amber-50 text-amber-600">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z"/></svg>
                                </div>
                                <div class="min-w-0">
                                    <h4 class="text-base font-semibold text-gray-900">Discard changes?</h4>
                                    <p class="mt-1.5 text-sm leading-relaxed text-gray-500">
                                        You have unsaved edits to <span class="font-semibold text-gray-800" x-text="'&quot;' + editingReasonOriginal + '&quot;'"></span>. Are you sure you want to discard them?
                                    </p>
                                </div>
                            </div>
                        </div>
                        <div class="flex justify-end gap-2.5 border-t border-gray-100 bg-gray-50 px-6 py-4">
                            <button type="button" @click="discardEditReasonConfirm = false" class="rounded-lg px-4 py-2 text-sm font-medium text-gray-600 transition hover:bg-gray-200/60 hover:text-gray-900">Keep editing</button>
                            <button type="button" @click="confirmDiscardEditReason()" class="rounded-lg bg-amber-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-amber-700">Discard</button>
                        </div>
                    </div>
                </div>
            </div>
        </template>

        {{-- Confirm discard unsaved modal changes --}}
        <template x-teleport="body">
            <div x-show="discardModalTarget" x-cloak class="fixed inset-0 z-[60] overflow-y-auto">
                <div class="fixed inset-0 bg-black/50 backdrop-blur-[1px]" @click="discardModalTarget = null"></div>
                <div class="relative flex min-h-full items-center justify-center p-4" @click="discardModalTarget = null">
                    <div class="relative w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-2xl" @click.stop>
                        <div class="px-6 pt-6 pb-5">
                            <div class="flex items-start gap-3.5">
                                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-amber-50 text-amber-600">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z"/></svg>
                                </div>
                                <div class="min-w-0">
                                    <h4 class="text-base font-semibold text-gray-900">Discard unsaved changes?</h4>
                                    <p class="mt-1.5 text-sm leading-relaxed text-gray-500">
                                        You have unsaved changes in this form. Closing now will discard them.
                                    </p>
                                </div>
                            </div>
                        </div>
                        <div class="flex justify-end gap-2.5 border-t border-gray-100 bg-gray-50 px-6 py-4">
                            <button type="button" @click="discardModalTarget = null" class="rounded-lg px-4 py-2 text-sm font-medium text-gray-600 transition hover:bg-gray-200/60 hover:text-gray-900">Keep editing</button>
                            <button type="button" @click="confirmDiscardModal()" class="rounded-lg bg-amber-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-amber-700">Discard &amp; close</button>
                        </div>
                    </div>
                </div>
            </div>
        </template>

        {{-- Replacement delivery: new row on the same RR --}}
        <template x-teleport="body">
            <div x-show="replaceOpen && current" x-cloak class="fixed inset-0 z-50 overflow-y-auto">
                <div class="fixed inset-0 bg-black/40 backdrop-blur-[1px]" @click="requestCloseReplace()"></div>
                <div class="relative flex min-h-full items-center justify-center p-4" @click="requestCloseReplace()">
                    <form
                        method="POST"
                        :action="current ? current.replace_url : '#'"
                        enctype="multipart/form-data"
                        class="relative w-full max-w-lg rounded-2xl bg-white shadow-xl"
                        @click.stop
                        @submit="if (repNewFiles.length === 0) { $event.preventDefault(); repFileError = 'Please attach at least one receipt or proof file.'; }"
                    >
                        @csrf
                        <template x-if="current">
                            <div>
                                <div class="flex items-start justify-between gap-3 rounded-t-2xl border-b border-gray-100 px-5 py-4">
                                    <div class="min-w-0">
                                        <h3 class="text-base font-semibold text-gray-900">Record replacement delivery</h3>
                                        <p class="mt-0.5 truncate text-xs text-gray-500" x-text="current.quantity + ' ' + (current.unit || 'pcs') + ' ' + current.type_label.toLowerCase() + ' · ' + current.article + ' · ' + current.rr"></p>
                                    </div>
                                    <button type="button" @click="requestCloseReplace()" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-gray-200 bg-gray-50 text-gray-500 transition hover:bg-gray-100 hover:text-gray-700" aria-label="Close"><i data-lucide="x" class="h-4 w-4"></i></button>
                                </div>
                                <div class="space-y-3.5 px-5 py-4">
                                    <div>
                                        <div class="mb-1 flex items-baseline justify-between gap-2">
                                            <label class="text-xs font-medium text-gray-700">Supplier <span class="text-red-500" x-show="current.is_cash_advance">*</span></label>
                                            <span x-show="!current.is_cash_advance" class="text-[11px] text-gray-400">Original supplier &amp; price</span>
                                        </div>
                                        <template x-if="current.is_cash_advance">
                                            <div class="space-y-2">
                                                <select name="supplier_id" x-model="rep.supplierId" class="h-9 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-800 focus:border-[#0025cc] focus:outline-none focus:ring-2 focus:ring-[#0025cc]/15">
                                                    <option value="">Other supplier (type the name)</option>
                                                    @foreach($suppliers as $supplier)
                                                        <option value="{{ $supplier->supplier_id }}">{{ $supplier->supplier_name }}</option>
                                                    @endforeach
                                                </select>
                                                <input x-show="!rep.supplierId" type="text" name="supplier_name" x-model="rep.supplierName" maxlength="255" placeholder="Store / supplier name" class="h-9 w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-800 focus:border-[#0025cc] focus:outline-none focus:ring-2 focus:ring-[#0025cc]/15">
                                                <p class="text-[11px] text-gray-400">Picking a different supplier marks the row as <span class="font-semibold text-violet-700">New supplier</span>.</p>
                                            </div>
                                        </template>
                                        <template x-if="!current.is_cash_advance">
                                            <p class="flex h-9 items-center rounded-lg border border-gray-200 bg-gray-50 px-3 text-sm text-gray-700" x-text="current.supplier || 'Original supplier'"></p>
                                        </template>
                                    </div>

                                    <div class="grid grid-cols-3 gap-2.5">
                                        <div>
                                            <div class="mb-1 flex items-baseline justify-between gap-1">
                                                <label class="text-xs font-medium text-gray-700">Received <span class="text-red-500">*</span></label>
                                                <span class="text-[11px] text-gray-400" x-text="'of ' + current.quantity"></span>
                                            </div>
                                            <input
                                                type="number"
                                                name="quantity"
                                                min="1"
                                                :max="current.quantity"
                                                x-model.number="rep.quantity"
                                                :readonly="Number(current.quantity) <= 1"
                                                @input="clampRepQty($event)"
                                                @blur="clampRepQty($event, true)"
                                                required
                                                :class="Number(current.quantity) <= 1 ? 'bg-gray-50 text-gray-500 cursor-default' : 'bg-white text-gray-800 focus:border-[#0025cc] focus:outline-none focus:ring-2 focus:ring-[#0025cc]/15'"
                                                class="h-9 w-full rounded-lg border border-gray-300 px-3 text-sm tabular-nums"
                                            >
                                        </div>
                                        <div>
                                            <label class="mb-1 block text-xs font-medium text-gray-700">Damaged</label>
                                            <input
                                                type="number"
                                                name="damaged_qty"
                                                min="0"
                                                :max="rep.quantity"
                                                x-model.number="rep.damaged"
                                                @input="clampRepDamaged($event)"
                                                @blur="clampRepDamaged($event, true)"
                                                class="h-9 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm tabular-nums text-gray-800 focus:border-[#0025cc] focus:outline-none focus:ring-2 focus:ring-[#0025cc]/15"
                                            >
                                        </div>
                                        <div>
                                            <label class="mb-1 block text-xs font-medium text-gray-700">Unit price <span class="text-red-500" x-show="current.is_cash_advance">*</span></label>
                                            <input type="hidden" name="unit_price" :value="Number(rep.price || 0).toFixed(2)">
                                            <div class="relative">
                                                <span class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-xs font-semibold text-gray-500">₱</span>
                                                <input
                                                    type="text"
                                                    inputmode="decimal"
                                                    x-model="rep.priceDisplay"
                                                    @input="if (current.is_cash_advance) { rep.priceDisplay = fmtMoneyInput($event.target.value); rep.price = parseMoneyInput(rep.priceDisplay); }"
                                                    @blur="if (current.is_cash_advance) { rep.price = parseMoneyInput(rep.priceDisplay); rep.priceDisplay = fmtMoneyBlur(rep.price); }"
                                                    :readonly="!current.is_cash_advance"
                                                    :class="current.is_cash_advance ? 'bg-white text-gray-900 focus:border-[#0025cc] focus:outline-none focus:ring-2 focus:ring-[#0025cc]/15' : 'bg-gray-50 text-gray-500 cursor-default'"
                                                    class="h-9 w-full rounded-lg border border-gray-300 pl-6 pr-2.5 text-sm font-medium tabular-nums"
                                                >
                                            </div>
                                        </div>
                                    </div>

                                    <p x-show="rep.quantity < current.quantity || rep.damaged > 0" class="rounded-lg border border-amber-100 bg-amber-50 px-3 py-1.5 text-xs text-amber-800">Units still missing or damaged after this delivery stay on back order.</p>

                                    <div x-show="current.is_cash_advance" class="rounded-lg border px-3 py-1.5 text-xs" :class="cashPreview().includes('additional') ? 'border-rose-100 bg-rose-50 text-rose-800' : 'border-sky-100 bg-sky-50 text-sky-800'" x-text="cashPreview()"></div>

                                    <div class="grid grid-cols-2 gap-2.5">
                                        <div class="relative" @click.outside="brandOpen = false">
                                            <label class="mb-1 block text-xs font-medium text-gray-700">Brand</label>
                                            <input type="hidden" name="brand" :value="rep.brand">
                                            <button
                                                type="button"
                                                @click="brandOpen = !brandOpen; brandError = ''; if (brandOpen) $nextTick(() => document.getElementById('bo-brand-search')?.focus())"
                                                class="flex h-9 w-full items-center justify-between gap-2 rounded-lg border border-gray-300 bg-white px-3 text-left text-sm transition hover:border-gray-400 focus:border-[#0025cc] focus:outline-none focus:ring-2 focus:ring-[#0025cc]/15"
                                            >
                                                <span class="truncate" :class="rep.brand ? 'text-gray-900' : 'text-gray-400'" x-text="rep.brand || 'Select or add brand'"></span>
                                                <svg class="h-4 w-4 shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                            </button>
                                            <div x-show="brandOpen" x-cloak class="absolute left-0 right-0 top-[calc(100%+4px)] z-30 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-xl">
                                                <div class="border-b border-gray-100 p-2">
                                                    <input
                                                        id="bo-brand-search"
                                                        type="text"
                                                        x-model="brandQuery"
                                                        @keydown.enter.prevent="if (filteredBrands.length > 0 && exactBrandMatch) { rep.brand = filteredBrands[0]; brandOpen = false; brandQuery = ''; } else if (brandQuery.trim()) { quickAddBrand(); }"
                                                        placeholder="Search brands..."
                                                        class="h-8 w-full rounded-lg border border-gray-200 bg-gray-50 px-2.5 text-xs text-gray-900 outline-none focus:border-[#0025cc] focus:bg-white"
                                                    >
                                                </div>
                                                <div class="max-h-36 overflow-y-auto py-1 text-xs">
                                                    <button
                                                        type="button"
                                                        x-show="rep.brand"
                                                        @click="rep.brand = ''; brandOpen = false"
                                                        class="flex w-full items-center px-3 py-1.5 text-left text-gray-500 hover:bg-gray-50"
                                                    >Clear selection</button>
                                                    <template x-for="b in filteredBrands" :key="b">
                                                        <button
                                                            type="button"
                                                            @click="rep.brand = b; brandOpen = false; brandQuery = ''; brandNewName = ''"
                                                            class="flex w-full items-center justify-between px-3 py-1.5 text-left transition hover:bg-blue-50 hover:text-[#0025cc]"
                                                            :class="rep.brand === b ? 'bg-blue-50/70 font-semibold text-[#0025cc]' : 'text-gray-700'"
                                                        >
                                                            <span class="truncate" x-text="b"></span>
                                                        </button>
                                                    </template>
                                                    <div x-show="filteredBrands.length === 0" class="px-3 py-2 text-center text-gray-400">No matches — add it below.</div>
                                                </div>
                                                <div class="border-t border-gray-100 bg-slate-50 p-2" @click.stop>
                                                    <p class="mb-1 text-[10px] font-semibold uppercase tracking-wide text-gray-400">Add to File Maintenance</p>
                                                    <div class="flex items-center gap-1.5">
                                                        <input
                                                            type="text"
                                                            maxlength="{{ \App\Support\InputLimits::BRAND }}"
                                                            x-model="brandNewName"
                                                            @keydown.enter.prevent.stop="quickAddBrand()"
                                                            @keydown.escape.stop="brandOpen = false"
                                                            :placeholder="String(brandQuery || '').trim() || 'New brand name'"
                                                            class="h-7 min-w-0 flex-1 rounded-md border border-gray-200 bg-white px-2 text-xs text-gray-800 outline-none focus:border-[#0025cc]"
                                                        >
                                                        <button
                                                            type="button"
                                                            @click="quickAddBrand()"
                                                            :disabled="brandSaving"
                                                            class="h-7 shrink-0 rounded-md bg-[#0025cc] px-2.5 text-xs font-semibold text-white transition hover:bg-[#001db3] disabled:opacity-50"
                                                            x-text="brandSaving ? 'Adding…' : '+ Add'"
                                                        ></button>
                                                    </div>
                                                    <p x-show="brandError" x-text="brandError" class="mt-1 text-[11px] font-medium text-rose-600"></p>
                                                </div>
                                            </div>
                                        </div>
                                        <div>
                                            <label class="mb-1 block text-xs font-medium text-gray-700">Serial no.</label>
                                            <input type="text" name="serial_number" x-model="rep.serial" maxlength="{{ \App\Support\InputLimits::SERIAL }}" class="h-9 w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-800 placeholder:text-gray-400 focus:border-[#0025cc] focus:outline-none focus:ring-2 focus:ring-[#0025cc]/15" placeholder="Optional">
                                        </div>
                                    </div>

                                    <div>
                                        <label class="mb-1 block text-xs font-medium text-gray-700">Invoice / receipt no.</label>
                                        <input type="text" name="reference" x-model="rep.reference" maxlength="{{ \App\Support\InputLimits::DOC_REF_NO }}" class="h-9 w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-800 placeholder:text-gray-400 focus:border-[#0025cc] focus:outline-none focus:ring-2 focus:ring-[#0025cc]/15" placeholder="Optional">
                                    </div>

                                    <div>
                                        <label class="mb-1 block text-xs font-medium text-gray-700">Remarks</label>
                                        <textarea name="remarks" rows="2" x-model="rep.remarks" maxlength="{{ \App\Support\InputLimits::NOTES }}" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-800 placeholder:text-gray-400 focus:border-[#0025cc] focus:outline-none focus:ring-2 focus:ring-[#0025cc]/15" placeholder="Optional"></textarea>
                                    </div>

                                    <div>
                                        <div class="mb-1 flex items-baseline justify-between gap-2">
                                            <label class="text-xs font-medium text-gray-700">Receipt / proof <span class="text-red-500">*</span></label>
                                            <span
                                                class="text-[11px] font-semibold"
                                                :class="repNewFiles.length > 0 ? 'text-[#0025cc]' : 'font-normal text-gray-400'"
                                                x-text="repNewFiles.length > 0 ? (repNewFiles.length + (repNewFiles.length === 1 ? ' file' : ' files')) : 'Up to {{ BackOrders::FILE_MAX }} files · 10 MB max'"
                                            ></span>
                                        </div>
                                        <input type="file" id="bo-rep-files-input" name="replacement_files[]" multiple class="hidden">
                                        <input type="file" id="bo-rep-files-picker" accept="{{ $fileAccept }}" multiple @change="addRepFiles($event)" class="hidden">
                                        <div
                                            class="flex flex-wrap items-center justify-between gap-2.5 rounded-xl border border-slate-300 bg-white px-3 py-2 transition hover:border-slate-400"
                                            :style="repFileError ? 'border-color:#dc2626;' : ''"
                                            @dragover.prevent
                                            @drop.prevent="if ($event.dataTransfer && $event.dataTransfer.files) addRepFiles({ target: { files: $event.dataTransfer.files } })"
                                        >
                                            <div class="flex min-w-0 items-center gap-2.5">
                                                <button
                                                    type="button"
                                                    @click="document.getElementById('bo-rep-files-picker')?.click()"
                                                    class="inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-slate-300 bg-slate-50 px-2.5 py-1 text-xs font-semibold text-slate-700 transition hover:bg-slate-100"
                                                >
                                                    <span x-text="repNewFiles.length > 0 ? '+ Add More Files' : 'Choose Files'"></span>
                                                </button>
                                                <span
                                                    class="truncate text-xs text-slate-500"
                                                    x-text="repNewFiles.length > 0
                                                        ? (repNewFiles.length + (repNewFiles.length === 1 ? ' file ready' : ' files ready') + ' · Click any file to preview')
                                                        : 'Select files or drag &amp; drop'"
                                                ></span>
                                            </div>
                                            <span
                                                x-show="repNewFiles.length > 0"
                                                x-cloak
                                                class="shrink-0 rounded-full border border-blue-200 bg-blue-50 px-2 py-0.5 text-[11px] font-bold text-[#0025cc]"
                                                x-text="repNewFiles.length + (repNewFiles.length === 1 ? ' file' : ' files')"
                                            ></span>
                                        </div>
                                        <p class="mt-1 text-[11px] text-gray-400">Images, PDF, Word, or Excel · At least 1 file required · Max 10 MB each.</p>
                                        <p x-show="repFileError" x-text="repFileError" class="mt-1 text-xs font-semibold text-red-600"></p>
                                        <ul class="mt-2 max-h-32 space-y-1.5 overflow-y-auto" x-show="repNewFiles.length > 0">
                                            <template x-for="(file, fIdx) in repNewFiles" :key="'rep-' + file.name + '-' + file.size + '-' + fIdx">
                                                <li class="flex items-center justify-between gap-3 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs">
                                                    <a :href="repNewFileUrls[fIdx] || '#'" target="_blank" rel="noopener noreferrer" class="min-w-0 truncate font-semibold text-[#0025cc] hover:underline" title="Open in new tab" x-text="file.name"></a>
                                                    <div class="flex shrink-0 items-center gap-3">
                                                        <span class="text-slate-400" x-text="formatFileSize(file.size)"></span>
                                                        <a :href="repNewFileUrls[fIdx] || '#'" target="_blank" rel="noopener noreferrer" class="font-semibold text-[#0025cc] hover:underline">View</a>
                                                        <button type="button" @click="removeRepFile(fIdx)" class="font-semibold text-red-600 hover:underline">Remove</button>
                                                    </div>
                                                </li>
                                            </template>
                                        </ul>
                                    </div>
                                </div>
                                <div class="flex justify-end gap-2 rounded-b-2xl border-t border-gray-100 bg-gray-50 px-5 py-3">
                                    <button type="button" @click="requestCloseReplace()" class="rounded-lg px-3.5 py-1.5 text-sm font-medium text-gray-600 transition hover:bg-gray-200/60 hover:text-gray-900">Cancel</button>
                                    <button type="submit" class="rounded-lg bg-[#0025cc] px-4 py-1.5 text-sm font-semibold text-white transition hover:bg-[#001db3]">Add to RR &amp; send for second count</button>
                                </div>
                            </div>
                        </template>
                    </form>
                </div>
            </div>
        </template>

        {{-- Refund (Cash Advance) --}}
        <template x-teleport="body">
            <div x-show="refundOpen && current" x-cloak class="fixed inset-0 z-50 overflow-y-auto">
                <div class="fixed inset-0 bg-black/40 backdrop-blur-[1px]" @click="requestCloseRefund()"></div>
                <div class="relative flex min-h-full items-center justify-center p-4" @click="requestCloseRefund()">
                    <form
                        method="POST"
                        :action="current ? current.refund_url : '#'"
                        enctype="multipart/form-data"
                        class="relative w-full max-w-lg overflow-hidden rounded-2xl bg-white shadow-xl"
                        @click.stop
                        @submit="if (refundNewFiles.length === 0) { $event.preventDefault(); refundFileError = 'Please attach at least one refund proof file.'; }"
                    >
                        @csrf
                        <template x-if="current">
                            <div>
                                <div class="flex items-start justify-between gap-3 border-b border-gray-100 px-5 py-4">
                                    <div class="min-w-0">
                                        <h3 class="text-base font-semibold text-gray-900" x-text="current.is_cash_advance ? 'Record supplier refund' : 'Record supplier refund / credit memo'"></h3>
                                        <p class="mt-0.5 truncate text-xs text-gray-500" x-text="current.quantity + ' ' + (current.unit || 'pcs') + ' · ' + current.article"></p>
                                    </div>
                                    <button type="button" @click="requestCloseRefund()" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-gray-200 bg-gray-50 text-gray-500 transition hover:bg-gray-100 hover:text-gray-700" aria-label="Close"><i data-lucide="x" class="h-4 w-4"></i></button>
                                </div>
                                <div class="space-y-3.5 px-5 py-4">
                                    <p
                                        class="rounded-lg border border-sky-100 bg-sky-50/70 px-3 py-2 text-xs leading-relaxed text-sky-800"
                                        x-text="current.is_cash_advance
                                            ? 'The back order stays open and the RR stays Incomplete until you buy and record the replacement delivery (or close and return the cash).'
                                            : 'Recording this refund or credit memo closes the back order without replacement and notifies Accounting to reconcile or adjust the installment balance.'"
                                    ></p>
                                    <div class="grid grid-cols-2 gap-2.5">
                                        <div>
                                            <div class="mb-1 flex items-baseline justify-between gap-1">
                                                <label class="text-xs font-medium text-gray-700">Refund amount <span class="text-red-500">*</span></label>
                                                <span class="text-[11px] text-gray-400" x-show="current.max_refund > 0" x-text="'Max ' + money(current.max_refund)"></span>
                                            </div>
                                            <input type="hidden" name="back_order_refund_amount" :value="Number(refundForm.amountNum || 0).toFixed(2)">
                                            <div class="relative">
                                                <span class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-xs font-semibold text-gray-500">₱</span>
                                                <input
                                                    type="text"
                                                    data-no-max-limit
                                                    inputmode="decimal"
                                                    x-model="refundForm.amount"
                                                    @input="clampRefundAmount($event, false)"
                                                    @blur="clampRefundAmount($event, true)"
                                                    required
                                                    class="h-9 w-full rounded-lg border border-gray-300 bg-white pl-6 pr-3 text-sm font-medium tabular-nums text-gray-800 focus:border-[#0025cc] focus:outline-none focus:ring-2 focus:ring-[#0025cc]/15"
                                                >
                                            </div>
                                        </div>
                                        <div>
                                            <label class="mb-1 block text-xs font-medium text-gray-700">Receipt / reference no.</label>
                                            <input type="text" name="back_order_refund_reference" data-no-max-limit x-model="refundForm.reference" maxlength="{{ \App\Support\InputLimits::DOC_REF_NO }}" class="h-9 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-800 placeholder:text-gray-400 focus:border-[#0025cc] focus:outline-none focus:ring-2 focus:ring-[#0025cc]/15" placeholder="Optional">
                                        </div>
                                    </div>
                                    <div>
                                        <div class="mb-1 flex items-baseline justify-between gap-2">
                                            <label class="text-xs font-medium text-gray-700">Refund proof <span class="text-red-500">*</span></label>
                                            <span
                                                class="text-[11px] font-semibold"
                                                :class="refundNewFiles.length > 0 ? 'text-[#0025cc]' : 'font-normal text-gray-400'"
                                                x-text="refundNewFiles.length > 0 ? (refundNewFiles.length + (refundNewFiles.length === 1 ? ' file' : ' files')) : 'Up to {{ BackOrders::FILE_MAX }} files · 10 MB max'"
                                            ></span>
                                        </div>
                                        <input type="file" id="bo-refund-files-input" name="refund_files[]" multiple class="hidden">
                                        <input type="file" id="bo-refund-files-picker" accept="{{ $fileAccept }}" multiple @change="addRefundFiles($event)" class="hidden">
                                        <div
                                            class="flex flex-wrap items-center justify-between gap-2.5 rounded-xl border border-slate-300 bg-white px-3 py-2 transition hover:border-slate-400"
                                            :style="refundFileError ? 'border-color:#dc2626;' : ''"
                                            @dragover.prevent
                                            @drop.prevent="if ($event.dataTransfer && $event.dataTransfer.files) addRefundFiles({ target: { files: $event.dataTransfer.files } })"
                                        >
                                            <div class="flex min-w-0 items-center gap-2.5">
                                                <button
                                                    type="button"
                                                    @click="document.getElementById('bo-refund-files-picker')?.click()"
                                                    class="inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-slate-300 bg-slate-50 px-2.5 py-1 text-xs font-semibold text-slate-700 transition hover:bg-slate-100"
                                                >
                                                    <span x-text="refundNewFiles.length > 0 ? '+ Add More Files' : 'Choose Files'"></span>
                                                </button>
                                                <span
                                                    class="truncate text-xs text-slate-500"
                                                    x-text="refundNewFiles.length > 0
                                                        ? (refundNewFiles.length + (refundNewFiles.length === 1 ? ' file ready' : ' files ready') + ' · Click any file to preview')
                                                        : 'Select files or drag &amp; drop'"
                                                ></span>
                                            </div>
                                            <span
                                                x-show="refundNewFiles.length > 0"
                                                x-cloak
                                                class="shrink-0 rounded-full border border-blue-200 bg-blue-50 px-2 py-0.5 text-[11px] font-bold text-[#0025cc]"
                                                x-text="refundNewFiles.length + (refundNewFiles.length === 1 ? ' file' : ' files')"
                                            ></span>
                                        </div>
                                        <p class="mt-1 text-[11px] text-gray-400">Refund receipt or signed acknowledgment (images, PDF, Word, or Excel · max 10 MB each).</p>
                                        <p x-show="refundFileError" x-text="refundFileError" class="mt-1 text-xs font-semibold text-red-600"></p>
                                        <ul class="mt-2 max-h-32 space-y-1.5 overflow-y-auto" x-show="refundNewFiles.length > 0">
                                            <template x-for="(file, fIdx) in refundNewFiles" :key="'ref-' + file.name + '-' + file.size + '-' + fIdx">
                                                <li class="flex items-center justify-between gap-3 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs">
                                                    <a :href="refundNewFileUrls[fIdx] || '#'" target="_blank" rel="noopener noreferrer" class="min-w-0 truncate font-semibold text-[#0025cc] hover:underline" title="Open in new tab" x-text="file.name"></a>
                                                    <div class="flex shrink-0 items-center gap-3">
                                                        <span class="text-slate-400" x-text="formatFileSize(file.size)"></span>
                                                        <a :href="refundNewFileUrls[fIdx] || '#'" target="_blank" rel="noopener noreferrer" class="font-semibold text-[#0025cc] hover:underline">View</a>
                                                        <button type="button" @click="removeRefundFile(fIdx)" class="font-semibold text-red-600 hover:underline">Remove</button>
                                                    </div>
                                                </li>
                                            </template>
                                        </ul>
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-xs font-medium text-gray-700">Remarks</label>
                                        <textarea name="back_order_remarks" rows="2" x-model="refundForm.remarks" maxlength="{{ \App\Support\InputLimits::NOTES }}" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-800 placeholder:text-gray-400 focus:border-[#0025cc] focus:outline-none focus:ring-2 focus:ring-[#0025cc]/15" placeholder="Optional"></textarea>
                                    </div>
                                </div>
                                <div class="flex justify-end gap-2 border-t border-gray-100 bg-gray-50 px-5 py-3">
                                    <button type="button" @click="requestCloseRefund()" class="rounded-lg px-3.5 py-1.5 text-sm font-medium text-gray-600 transition hover:bg-gray-200/60 hover:text-gray-900">Cancel</button>
                                    <button type="submit" class="rounded-lg bg-[#0025cc] px-4 py-1.5 text-sm font-semibold text-white transition hover:bg-[#001db3]">Record refund</button>
                                </div>
                            </div>
                        </template>
                    </form>
                </div>
            </div>
        </template>

    @endif
</div>
@endsection
