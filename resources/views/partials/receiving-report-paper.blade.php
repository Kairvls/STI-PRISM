@php
    $editable = $editable ?? false;
    $allowMultiSupplier = $allowMultiSupplier ?? false;
    $suppliers = $suppliers ?? collect();
    $signSecondCount = $signSecondCount ?? false;
    $showItemPhotos = $showItemPhotos ?? true;
    $hideInlineRemarks = $hideInlineRemarks ?? false;
    $rr = $rr ?? null;
    $paymentPath = $paymentPath
        ?? ($rr->authority_purchase_payment_path ?? null)
        ?? ($rr->request_check_funding_type ?? null);
    $paymentPath = \App\Support\ProcurementPaymentPath::normalize(is_string($paymentPath) ? $paymentPath : null);
    $isCashAdvanceRr = \App\Support\ProcurementPaymentPath::requiresLiquidation($paymentPath);
    $fundingTypeLabel = $fundingTypeLabel
        ?? ($paymentPath ? \App\Support\ProcurementPaymentPath::label($paymentPath) : null);
    $showOrCardExplicit = $showOrCard ?? null;
    $orAttachmentName = $rr?->receiving_report_or_attachment_name ?? null;
    $orAttachmentPath = $rr?->receiving_report_or_attachment_path ?? null;
    $showOrCard = $showOrCardExplicit !== null
        ? (bool) $showOrCardExplicit
        : true;
    $orCardAlpine = $orCardAlpine ?? null;
    $fundingBadgeAlpine = $fundingBadgeAlpine ?? null;
    $rows = $rows ?? collect();
    $todayDate = now()->format('Y-m-d');
    $dateValue = old(
        'receiving_report_date',
        filled($rr?->receiving_report_date) ? $rr->receiving_report_date : ($editable ? $todayDate : '')
    );
    $fromValue = old('receiving_report_received_from', $rr?->receiving_report_received_from ?? '');
    $addressValue = old('receiving_report_supplier_address_override', $rr?->receiving_report_supplier_address_override ?? '');
    $invoiceValue = old('receiving_report_invoice_no', $rr?->receiving_report_invoice_no ?? '');
    $orNumberValue = old('receiving_report_or_number', $rr?->receiving_report_or_number ?? '');
    $orAmountValue = old('receiving_report_or_amount', $rr?->receiving_report_or_amount ?? '');
    $checkAmountValue = old('receiving_report_check_amount', $rr?->receiving_report_check_amount ?? '');
    $changeAmountValue = old('receiving_report_change_amount', $rr?->receiving_report_change_amount ?? '');
    $orAttachmentName = $rr?->receiving_report_or_attachment_name ?? null;
    $orAttachmentPath = $rr?->receiving_report_or_attachment_path ?? null;
    $drValue = old('receiving_report_dr_no', $rr?->receiving_report_dr_no ?? '');
    $rrRemarksValue = old('receiving_report_remarks', $rr?->receiving_report_remarks ?? '');
    $deliveryValue = old(
        'receiving_report_delivery_date',
        filled($rr?->receiving_report_delivery_date) ? $rr->receiving_report_delivery_date : ($editable ? $todayDate : '')
    );
    $legacyReceivedSig = (string) ($rr?->receiving_report_received_by_signature ?? '');
    $storedReceivedName = trim((string) ($rr?->receiving_report_received_by_name ?? ''));
    if ($storedReceivedName === '' && !\App\Support\RisWorkflow::isDrawnSignature($legacyReceivedSig)) {
        $storedReceivedName = trim($legacyReceivedSig);
    }
    $receivedByNameDefault = $storedReceivedName;
    if ($editable && $receivedByNameDefault === '') {
        $receivedByNameDefault = (string) (auth()->user()->user_full_name ?? '');
    }
    $receivedByName = old('receiving_report_received_by_name', $receivedByNameDefault);
    $receivedBySignature = old(
        'receiving_report_received_by_signature',
        \App\Support\RisWorkflow::isDrawnSignature($legacyReceivedSig) ? $legacyReceivedSig : ''
    );
    $receivedBy = $receivedByName;
    $signKey = $signKey ?? ($rr?->receiving_report_id ? 'rr-'.$rr->receiving_report_id : 'rr-create');
    $secondCount = $rr?->receiving_report_second_count_signature ?? $rr?->receiving_report_second_count_by ?? '';
    $officerName = $officerName ?? (auth()->user()->user_full_name ?? 'Receiving Officer');
    $signSuffix = $signSuffix ?? (string) ($rr?->receiving_report_id ?? 'sc');
    $suggestedRrFormNumber = $suggestedRrFormNumber ?? \App\Support\RrFormNumber::next();
    if (old('receiving_report_form_number') !== null) {
        $formNo = (string) old('receiving_report_form_number');
    } elseif ($rr) {
        $existingNo = trim((string) ($rr->receiving_report_form_number ?? ''));
        $formNo = \App\Support\RrFormNumber::isValid($existingNo) ? $existingNo : '';
    } else {
        $formNo = '';
    }
    $oldItems = $editable && is_array(old('items')) ? array_values(old('items')) : [];
    $isBlankPrint = !$editable && !$rr && count($rows) === 0;
    $rrDefaultRows = $isBlankPrint ? 9 : 1;
    $rrMaxRows = 50;
    $rrRowCount = $isBlankPrint ? 9 : max(1, count($rows));
    if ($editable) {
        $rrRowCount = min($rrMaxRows, $oldItems !== [] ? count($oldItems) : max(1, count($rows)));
    }
    $verifiedItemIds = collect($rows)
        ->filter(fn ($row) => is_object($row) && !empty($row->receiving_report_item_verified))
        ->map(fn ($row) => (int) $row->receiving_report_item_id)
        ->all();
    $replacementLabels = \App\Support\BackOrders::replacementLabels($rows);
    $uomNames = $editable
        ? collect($uomNames ?? once(fn () => \Illuminate\Support\Facades\Schema::hasTable('uom_table')
            ? \Illuminate\Support\Facades\DB::table('uom_table')
                ->orderByRaw('LOWER(uom_name) ASC')
                ->orderBy('uom_name')
                ->pluck('uom_name')
                ->map(fn ($name) => (string) $name)
                ->all()
            : []))->values()
        : collect();
    $rrQtyAttrs = 'min="0" max="9999" maxlength="4" step="1" inputmode="numeric"'
        .' onkeydown="if ([\'e\', \'E\', \'+\', \'-\', \'.\'].includes(event.key)) event.preventDefault();"'
        .' oninput="var d = this.value.replace(/\D/g, \'\'); if (d.length > 4) this.value = d.slice(0, 4);"';
@endphp

<div
    @if(!empty($printId)) id="{{ $printId }}" @endif
    @if($editable && !empty($rr?->receiving_report_id)) data-rr-edit-id="{{ (int) $rr->receiving_report_id }}" @endif
    class="rr-print-sheet mx-auto w-full max-w-[1095px] bg-white px-10 pb-[36px] pt-[42px] text-[13px] text-black shadow {{ $printClass ?? '' }}"
    style="min-height: 0; height: auto;"
>
    <div class="relative">
        <div class="absolute left-0 top-0 flex items-end gap-1 text-sm font-semibold text-red-700">
            <span>№</span>
            @if($editable)
                <input
                    type="text"
                    name="receiving_report_form_number"
                    value="{{ $formNo }}"
                    maxlength="19"
                    pattern="RR-\d{6,8}-\d{7}"
                    title="Assigned on submit (RR-YYYYMMDD-0000001)"
                    placeholder="{{ $suggestedRrFormNumber }}"
                    class="w-44 border-0 bg-transparent px-0 font-semibold text-red-700 outline-none"
                >
            @else
                <span>{{ $formNo ?: '______' }}</span>
            @endif
        </div>
        <div class="text-center">
            <div class="text-lg font-bold">STI-College - ORMOC, INC.</div>
            <div class="text-sm">Ormoc City</div>
            <div class="mt-2 text-xl font-bold underline">RECEIVING REPORT</div>
            @if($fundingBadgeAlpine)
                <div
                    class="print-hidden mt-2"
                    x-show="{{ $fundingBadgeAlpine }}"
                    x-cloak
                >
                    <span
                        class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11px] font-semibold"
                        :style="(function (k) {
                            const d = rfcPrefill[String(k || '')];
                            const p = d ? d.payment_path : '';
                            if (p === 'cash_advance') return 'background:#f5f3ff;color:#6d28d9;border-color:#ddd6fe;';
                            if (p === 'cash_installment') return 'background:#fffbeb;color:#b45309;border-color:#fde68a;';
                            return 'background:#eff6ff;color:#1d4ed8;border-color:#bfdbfe;';
                        })(selectedFundingKey)"
                        x-text="fundingLabel(selectedFundingKey)"
                    ></span>
                </div>
            @elseif(filled($fundingTypeLabel) && $fundingTypeLabel !== 'Not chosen')
                @php
                    $rrPaperBadgeStyle = match ($paymentPath) {
                        \App\Support\ProcurementPaymentPath::CASH_ADVANCE => 'background:#f5f3ff;color:#6d28d9;border-color:#ddd6fe;',
                        \App\Support\ProcurementPaymentPath::CASH_INSTALLMENT => 'background:#fffbeb;color:#b45309;border-color:#fde68a;',
                        default => 'background:#eff6ff;color:#1d4ed8;border-color:#bfdbfe;',
                    };
                @endphp
                <div class="print-hidden mt-2">
                    <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11px] font-semibold" style="{{ $rrPaperBadgeStyle }}">
                        {{ $fundingTypeLabel }} RR
                    </span>
                </div>
            @endif
        </div>
        <div class="absolute right-0 top-0 flex items-end gap-1 text-sm">
            <span>Date: @if($editable)<span class="text-red-500">*</span>@endif</span>
            @if($editable)
                <input type="date" name="receiving_report_date" value="{{ $dateValue }}" min="{{ now()->format('Y-m-d') }}" class="h-7 w-36 border-0 border-b border-black bg-transparent px-1 outline-none">
            @else
                <span class="inline-block min-w-[8rem] border-b border-black px-1">{{ $dateValue ? \Carbon\Carbon::parse($dateValue)->format('m/d/Y') : '' }}</span>
            @endif
        </div>
    </div>

    <div class="mt-10 grid grid-cols-2 gap-8">
        @php
            $rrHeaderSupplierLocked = $editable
                && !($isCashAdvanceRr ?? false)
                && !empty($rr?->receiving_report_request_check_id);
        @endphp
        <div class="space-y-3">
            <div class="flex items-end gap-2">
                <span class="shrink-0">Received from: @if($editable)<span class="text-red-500">*</span>@endif</span>
                @if($editable)
                    <input
                        type="text"
                        name="receiving_report_received_from"
                        value="{{ $fromValue }}"
                        maxlength="{{ \App\Support\InputLimits::NAME }}"
                        @if($rrHeaderSupplierLocked) readonly title="Locked to the approved ATP/RFC supplier (editable for Cash Advance only)" @endif
                        class="h-7 flex-1 border-0 border-b border-black bg-transparent outline-none {{ $rrHeaderSupplierLocked ? 'cursor-default text-slate-700' : '' }}"
                    >
                @else
                    <span class="h-7 min-w-0 flex-1 overflow-hidden whitespace-nowrap border-b border-black leading-7">{{ $fromValue }}</span>
                @endif
            </div>
            <div class="flex items-start gap-2">
                <span class="shrink-0 leading-[1.75rem]">Address:</span>
                <div class="min-w-0 flex-1">
                    @if($editable)
                        <textarea
                            name="receiving_report_supplier_address_override"
                            rows="2"
                            maxlength="100"
                            @if($rrHeaderSupplierLocked && trim((string) $addressValue) !== '') readonly title="Locked to the approved ATP/RFC supplier address (editable for Cash Advance only)" @endif
                            class="rr-address-textarea w-full resize-none border-0 bg-transparent px-0 text-[13px] outline-none {{ ($rrHeaderSupplierLocked && trim((string) $addressValue) !== '') ? 'cursor-default text-slate-700' : '' }}"
                        >{{ $addressValue }}</textarea>
                    @else
                        <div class="rr-address-textarea w-full whitespace-pre-wrap break-words">{{ $addressValue }}</div>
                    @endif
                </div>
            </div>
        </div>
        <div class="space-y-3">
            <div class="flex items-end gap-2">
                <span class="shrink-0">Refer Invoice No.:@if($editable) <span class="text-red-500">*</span>@endif</span>
                @if($editable)
                    <input type="text" name="receiving_report_invoice_no" value="{{ $invoiceValue }}" maxlength="{{ \App\Support\InputLimits::DOC_REF_NO }}" pattern="[A-Za-z0-9\/\-]*" title="Letters, numbers, - and / only · max {{ \App\Support\InputLimits::DOC_REF_NO }}" oninput="this.value = this.value.replace(/[^A-Za-z0-9\/\-]/g, '').slice(0, {{ \App\Support\InputLimits::DOC_REF_NO }});" class="h-7 flex-1 border-0 border-b border-black bg-transparent outline-none" autocomplete="off">
                @else
                    <span class="flex-1 border-b border-black">{{ $invoiceValue }}</span>
                @endif
            </div>
            <div class="flex items-end gap-2">
                <span class="shrink-0">D.R. No.:@if($editable) <span class="text-red-500">*</span>@endif</span>
                @if($editable)
                    <input type="text" name="receiving_report_dr_no" value="{{ $drValue }}" maxlength="{{ \App\Support\InputLimits::DOC_REF_NO }}" pattern="[A-Za-z0-9\/\-]*" title="Letters, numbers, - and / only · max {{ \App\Support\InputLimits::DOC_REF_NO }}" oninput="this.value = this.value.replace(/[^A-Za-z0-9\/\-]/g, '').slice(0, {{ \App\Support\InputLimits::DOC_REF_NO }});" class="h-7 flex-1 border-0 border-b border-black bg-transparent outline-none" autocomplete="off">
                @else
                    <span class="flex-1 border-b border-black">{{ $drValue }}</span>
                @endif
            </div>
            <div class="flex items-end gap-2">
                <span class="shrink-0">Date:</span>
                @if($editable)
                    <input type="date" name="receiving_report_delivery_date" value="{{ $deliveryValue }}" min="{{ now()->format('Y-m-d') }}" class="h-7 flex-1 border-0 border-b border-black bg-transparent outline-none">
                @else
                    <span class="flex-1 border-b border-black">{{ $deliveryValue ? \Carbon\Carbon::parse($deliveryValue)->format('m/d/Y') : '' }}</span>
                @endif
            </div>
        </div>
    </div>

    {{-- Official Receipt — detailed Check vs OR for Cash Advance; compact optional attachment strip for Direct Payment / Cash Installment --}}
    @if($showOrCard)
    <div
        @if($orCardAlpine)
            x-show="!!selectedFundingKey"
            x-cloak
        @endif
    >
    <div
        @if($orCardAlpine)
            class="rr-or-card print-hidden mt-5 text-[12px] rounded-lg border border-slate-200 bg-slate-50/80 transition"
        @else
            class="rr-or-card print-hidden mt-5 text-[12px] rounded-lg border border-slate-200 bg-slate-50/80 transition"
        @endif
        @if($editable)
            :data-rr-or-attached="orFileName ? '1' : '0'"
            x-data="{
                orOpen: true,
                orNo: @js((string) $orNumberValue),
                checkAmt: {{ $checkAmountValue !== '' && $checkAmountValue !== null ? (float) $checkAmountValue : 'null' }},
                orAmt: {{ $orAmountValue !== '' && $orAmountValue !== null ? (float) $orAmountValue : 'null' }},
                orFileName: @js($orAttachmentName ?: ''),
                orPreviewUrl: @js($orAttachmentPath ? asset('storage/'.$orAttachmentPath) : ''),
                orIsImage: @js($orAttachmentPath ? (bool) preg_match('/\.(jpe?g|png|webp|gif)$/i', (string) ($orAttachmentName ?: $orAttachmentPath)) : false),
                orObjectUrl: '',
                orLightboxOpen: false,
                orCleared: false,
                detectIsImage(file, name) {
                    if (file && file.type && file.type.startsWith('image/')) return true;
                    return /\.(jpe?g|png|webp|gif|bmp)$/i.test(String(name || ''));
                },
                revokeOrObjectUrl() {
                    if (this.orObjectUrl) {
                        try { URL.revokeObjectURL(this.orObjectUrl); } catch (e) {}
                        this.orObjectUrl = '';
                    }
                },
                applyOrFile(f) {
                    this.revokeOrObjectUrl();
                    if (f) {
                        this.orFileName = f.name || 'Official Receipt';
                        this.orIsImage = this.detectIsImage(f, this.orFileName);
                        this.orObjectUrl = URL.createObjectURL(f);
                        this.orPreviewUrl = this.orObjectUrl;
                        this.orCleared = false;
                        if (this.$refs.orAttachment && typeof DataTransfer !== 'undefined') {
                            try {
                                const dt = new DataTransfer();
                                dt.items.add(f);
                                this.$refs.orAttachment.files = dt.files;
                            } catch (e) {}
                        }
                    } else {
                        this.orFileName = '';
                        this.orPreviewUrl = '';
                        this.orIsImage = false;
                        this.orLightboxOpen = false;
                        if (this.$refs.orAttachment) this.$refs.orAttachment.value = '';
                    }
                    this.$nextTick(() => window.lucide && window.lucide.createIcons());
                },
                clearOrFile() {
                    this.revokeOrObjectUrl();
                    this.orFileName = '';
                    this.orPreviewUrl = '';
                    this.orIsImage = false;
                    this.orLightboxOpen = false;
                    this.orCleared = true;
                    if (this.$refs.orAttachment) this.$refs.orAttachment.value = '';
                    this.$nextTick(() => window.lucide && window.lucide.createIcons());
                },
                onOrPick(e) {
                    const f = e.target.files && e.target.files[0];
                    this.applyOrFile(f || null);
                },
                openOrPreview() {
                    if (!this.orPreviewUrl) return;
                    if (this.orIsImage) {
                        this.orLightboxOpen = true;
                    } else {
                        window.open(this.orPreviewUrl, '_blank', 'noopener,noreferrer');
                    }
                },
                limitMoney(raw) {
                    let v = String(raw ?? '').replace(/,/g, '').replace(/[^\d.]/g, '');
                    const parts = v.split('.');
                    parts[0] = (parts[0] || '').slice(0, 8);
                    if (parts.length > 1) {
                        v = parts[0] + '.' + parts.slice(1).join('').slice(0, 2);
                    } else {
                        v = parts[0];
                    }
                    if (v === '' || v === '.') return null;
                    const n = Number(v);
                    if (Number.isNaN(n)) return null;
                    return Math.min(n, 99999999.99);
                },
                setCheck(e) { this.checkAmt = this.limitMoney(e.target.value); },
                setOr(e) { this.orAmt = this.limitMoney(e.target.value); },
                changeAmt() {
                    if (this.checkAmt === null || this.checkAmt === '' || this.orAmt === null || this.orAmt === '') return null;
                    const c = Number(this.checkAmt);
                    const o = Number(this.orAmt);
                    if (Number.isNaN(c) || Number.isNaN(o)) return null;
                    return Math.max(0, Math.round((c - o) * 100) / 100);
                },
                isOverFunds() {
                    if (this.checkAmt === null || this.checkAmt === '' || this.orAmt === null || this.orAmt === '') return false;
                    const c = Number(this.checkAmt);
                    const o = Number(this.orAmt);
                    if (Number.isNaN(c) || Number.isNaN(o)) return false;
                    return o > c;
                },
                overFundsAmt() {
                    if (!this.isOverFunds()) return 0;
                    return Math.round((Number(this.orAmt) - Number(this.checkAmt)) * 100) / 100;
                },
                fmt(n) {
                    if (n === null || n === '' || Number.isNaN(Number(n))) return '—';
                    return '₱' + Number(n).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                }
            }"
            x-init="
                window.addEventListener('rr-check-amount', (e) => { checkAmt = limitMoney(e.detail?.amount) });
                window.addEventListener('rr-or-sync', (e) => {
                    if (!$el.closest('[x-ref=createForm]') && !$el.closest('form')?.querySelector('#batchOrFilesHost')) return;
                    applyOrFile(e.detail?.file || null);
                    orNo = String(e.detail?.orNo ?? '');
                    orAmt = limitMoney(e.detail?.orAmt ?? null);
                });
            "
        @else
            x-data="{ orOpen: {{ ($orAttachmentPath || $isCashAdvanceRr) ? 'true' : 'false' }} }"
        @endif
    >
        {{-- Collapsible Cash Advance header --}}
        @if($orCardAlpine || $isCashAdvanceRr)
        <button
            type="button"
            @if($orCardAlpine)
                x-show="{{ $orCardAlpine }}"
                x-cloak
            @endif
            @click="orOpen = !orOpen"
            :aria-expanded="orOpen.toString()"
            class="flex w-full items-center justify-between gap-2 px-3 py-2.5 text-left transition hover:bg-slate-100/70"
        >
            <div class="flex min-w-0 flex-wrap items-center gap-2">
                <svg
                    class="h-4 w-4 shrink-0 text-slate-500 transition-transform duration-150"
                    :class="orOpen ? 'rotate-90' : ''"
                    viewBox="0 0 20 20"
                    fill="currentColor"
                    aria-hidden="true"
                >
                    <path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 0 1 .02-1.06L11.168 10 7.23 6.29a.75.75 0 1 1 1.04-1.08l4.5 4.25a.75.75 0 0 1 0 1.08l-4.5 4.25a.75.75 0 0 1-1.06-.02Z" clip-rule="evenodd"/>
                </svg>
                <span class="text-[11px] font-semibold uppercase tracking-wide text-slate-700">Official Receipt · Check vs OR</span>
                @if($editable)
                    <span class="text-[11px] text-slate-500" x-show="!orOpen" x-cloak>
                        <span x-text="orNo ? ('OR #' + orNo) : 'Required to submit'"></span>
                        <template x-if="orAmt !== null && orAmt !== ''">
                            <span x-text="' · ' + fmt(orAmt)"></span>
                        </template>
                        <template x-if="changeAmt() !== null">
                            <span class="font-medium text-amber-800" x-text="' · Change ' + fmt(changeAmt())"></span>
                        </template>
                    </span>
                @else
                    <span class="text-[11px] text-slate-500" x-show="!orOpen">
                        {{ $orNumberValue !== '' ? 'OR #'.$orNumberValue : 'No OR #' }}
                        @if($orAmountValue !== '' && $orAmountValue !== null)
                            · ₱{{ number_format((float) $orAmountValue, 2) }}
                        @endif
                        @if($changeAmountValue !== '' && $changeAmountValue !== null)
                            · Change ₱{{ number_format((float) $changeAmountValue, 2) }}
                        @endif
                    </span>
                @endif
            </div>
            <span
                class="shrink-0 rounded-md border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-700"
                x-text="orOpen ? 'Hide' : 'Show details'"
            ></span>
        </button>

        {{-- Detailed Cash Advance money fields --}}
        <div
            class="border-t border-slate-200/80 px-3 pb-3 pt-3"
            @if($orCardAlpine)
                x-show="({{ $orCardAlpine }}) && orOpen"
                x-cloak
            @else
                x-show="orOpen"
                x-cloak
            @endif
        >
            <div class="mb-3 grid items-start gap-3 sm:grid-cols-3">
                <div class="min-w-0 self-start">
                    <label class="block text-[10px] font-medium uppercase tracking-wide text-slate-500">OR number @if($editable)<span class="text-red-500">*</span>@endif</label>
                    @if($editable)
                        <input
                            type="text"
                            name="receiving_report_or_number"
                            value="{{ $orNumberValue }}"
                            x-on:input="orNo = $event.target.value"
                            maxlength="{{ \App\Support\InputLimits::DOC_REF_NO }}"
                            pattern="[A-Za-z0-9\/\-]*"
                            title="Letters, numbers, - and / only · max {{ \App\Support\InputLimits::DOC_REF_NO }}"
                            oninput="this.value = this.value.replace(/[^A-Za-z0-9\/\-]/g, '').slice(0, {{ \App\Support\InputLimits::DOC_REF_NO }});"
                            class="mt-1 h-8 w-full rounded border border-slate-300 bg-white px-2 text-sm"
                            placeholder="Official Receipt number"
                            autocomplete="off"
                            @if($orCardAlpine) :disabled="!({{ $orCardAlpine }})" @endif
                        >
                    @else
                        <p class="mt-1 text-sm font-semibold text-slate-900">{{ $orNumberValue !== '' ? $orNumberValue : '—' }}</p>
                    @endif
                </div>
            </div>
            <div class="grid items-start gap-3 sm:grid-cols-3">
                <div class="min-w-0 self-start">
                    <label class="block text-[10px] font-medium uppercase tracking-wide text-slate-500">Check / funds amount</label>
                    @if($editable)
                        <input type="hidden" name="receiving_report_check_amount" :value="checkAmt ?? ''" @if($orCardAlpine) :disabled="!({{ $orCardAlpine }})" @endif>
                        <p class="mt-1 flex h-8 shrink-0 items-center rounded border border-slate-200 bg-slate-100 px-2 text-sm font-semibold tabular-nums text-slate-800" x-text="fmt(checkAmt)"></p>
                        <p class="mt-0.5 text-[10px] text-slate-400">From released check — not editable</p>
                    @else
                        <p class="mt-1 text-sm font-semibold tabular-nums text-slate-900">
                            {{ $checkAmountValue !== '' && $checkAmountValue !== null ? '₱'.number_format((float) $checkAmountValue, 2) : '—' }}
                        </p>
                    @endif
                </div>
                <div class="min-w-0 self-start">
                    <label class="block text-[10px] font-medium uppercase tracking-wide text-slate-500">OR amount (actual spend) @if($editable)<span class="text-red-500">*</span>@endif</label>
                    @if($editable)
                        <input
                            type="text"
                            inputmode="decimal"
                            data-money
                            name="receiving_report_or_amount"
                            value="{{ $orAmountValue !== '' && $orAmountValue !== null ? number_format((float) $orAmountValue, 2) : '' }}"
                            x-on:input="setOr($event)"
                            :style="isOverFunds() ? 'border-color:#dc2626;background:#fef2f2;color:#b91c1c;box-shadow:0 0 0 1px #dc2626;' : ''"
                            class="mt-1 h-8 w-full shrink-0 rounded border border-slate-300 bg-white px-2 text-sm tabular-nums transition"
                            placeholder="0.00"
                            autocomplete="off"
                            @if($orCardAlpine) :disabled="!({{ $orCardAlpine }})" @endif
                        >
                        <p
                            x-show="isOverFunds()"
                            x-cloak
                            class="mt-1 text-[11px] font-medium"
                            style="color:#dc2626;"
                            x-text="'Exceeds funds amount by ' + fmt(overFundsAmt())"
                        ></p>
                    @else
                        <p class="mt-1 text-sm font-semibold tabular-nums text-slate-900">
                            {{ $orAmountValue !== '' && $orAmountValue !== null ? '₱'.number_format((float) $orAmountValue, 2) : '—' }}
                        </p>
                    @endif
                </div>
                <div class="min-w-0 self-start">
                    <label class="block text-[10px] font-medium uppercase tracking-wide text-slate-500">Change (return to cashier)</label>
                    @if($editable)
                        <input type="hidden" name="receiving_report_change_amount" :value="changeAmt() ?? ''" @if($orCardAlpine) :disabled="!({{ $orCardAlpine }})" @endif>
                        <p class="mt-1 flex h-8 shrink-0 items-center text-sm font-semibold tabular-nums text-amber-800" x-text="fmt(changeAmt())"></p>
                    @else
                        <p class="mt-1 text-sm font-semibold tabular-nums text-amber-800">
                            {{ $changeAmountValue !== '' && $changeAmountValue !== null ? '₱'.number_format((float) $changeAmountValue, 2) : '—' }}
                        </p>
                    @endif
                </div>
            </div>
        </div>
        @endif

        {{-- Shared OR file attachment (detailed card for Cash Advance, compact strip for Direct Payment / Cash Installment) --}}
        <div
            @if($orCardAlpine)
                x-show="!({{ $orCardAlpine }}) || orOpen"
                :class="({{ $orCardAlpine }}) ? 'mx-3 mb-3 overflow-hidden rounded-xl border border-slate-200 bg-white' : ''"
            @elseif($isCashAdvanceRr)
                x-show="orOpen"
                x-cloak
                class="mx-3 mb-3 overflow-hidden rounded-xl border border-slate-200 bg-white"
            @endif
        >
            {{-- Header --}}
            @if($orCardAlpine)
                <div x-show="{{ $orCardAlpine }}" x-cloak class="flex items-center justify-between gap-3 px-3.5 py-2.5">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-slate-950">
                            OR photo / attachment
                            @if($editable)<span class="text-red-500">*</span>@endif
                        </p>
                        <p class="truncate text-[11px] text-slate-500">Required to submit · 1 file · PDF, JPG, PNG, DOC, XLSX · max 10MB</p>
                    </div>
                </div>
                <div x-show="!({{ $orCardAlpine }})" x-cloak class="flex flex-wrap items-center justify-between gap-2 px-3 py-2.5">
                    <div class="flex min-w-0 items-center gap-2">
                        <i data-lucide="receipt" class="h-4 w-4 shrink-0 text-slate-500"></i>
                        <span class="text-[11px] font-semibold uppercase tracking-wide text-slate-700">Official Receipt @if($editable)<span class="text-red-500">*</span>@endif</span>
                        <span class="text-[11px] text-slate-500">Required to submit · 1 file · PDF, JPG, PNG, DOC, XLSX · max 10MB</span>
                    </div>
                    @if($editable)
                        <div class="flex items-center gap-2">
                            <template x-if="orFileName">
                                <div class="flex items-center gap-2 rounded-md border border-slate-200 bg-white px-2.5 py-1 text-xs">
                                    <button
                                        type="button"
                                        x-on:click="openOrPreview()"
                                        class="inline-flex max-w-[220px] items-center gap-1.5 truncate font-semibold text-[#0025cc] hover:underline"
                                        :title="orIsImage ? 'Click to preview image' : 'Click to open file in new tab'"
                                    >
                                        <span class="truncate" x-text="orFileName"></span>
                                    </button>
                                    <button type="button" class="text-[11px] font-medium text-slate-400 transition hover:text-rose-600" x-on:click="clearOrFile()">Remove</button>
                                </div>
                            </template>
                            <button
                                type="button"
                                x-show="!orFileName"
                                x-on:click="$refs.orAttachment && $refs.orAttachment.click()"
                                class="rounded-md border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-700 transition hover:bg-slate-100"
                            >Attach OR</button>
                        </div>
                    @endif
                </div>
            @elseif($isCashAdvanceRr)
                <div class="flex items-center justify-between gap-3 px-3.5 py-2.5">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-slate-950">
                            OR photo / attachment
                            @if($editable)<span class="text-red-500">*</span>@endif
                        </p>
                        <p class="truncate text-[11px] text-slate-500">Required to submit · 1 file · PDF, JPG, PNG · max 10MB</p>
                    </div>
                </div>
            @else
                <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-2.5">
                    <div class="flex min-w-0 items-center gap-2">
                        <i data-lucide="receipt" class="h-4 w-4 shrink-0 text-slate-500"></i>
                        <span class="text-[11px] font-semibold uppercase tracking-wide text-slate-700">Official Receipt @if($editable)<span class="text-red-500">*</span>@endif</span>
                        @if($editable)
                            <span class="text-[11px] text-slate-500">Required to submit · 1 file · PDF, JPG, PNG, DOC, XLSX · max 10MB</span>
                        @endif
                    </div>
                    @if($editable)
                        <div class="flex items-center gap-2">
                            <template x-if="orFileName">
                                <div class="flex items-center gap-2 rounded-md border border-slate-200 bg-white px-2.5 py-1 text-xs">
                                    <button
                                        type="button"
                                        x-on:click="openOrPreview()"
                                        class="inline-flex max-w-[220px] items-center gap-1.5 truncate font-semibold text-[#0025cc] hover:underline"
                                        :title="orIsImage ? 'Click to preview image' : 'Click to open file in new tab'"
                                    >
                                        <span class="truncate" x-text="orFileName"></span>
                                    </button>
                                    <button type="button" class="text-[11px] font-medium text-slate-400 transition hover:text-rose-600" x-on:click="clearOrFile()">Remove</button>
                                </div>
                            </template>
                            <button
                                type="button"
                                x-show="!orFileName"
                                x-on:click="$refs.orAttachment && $refs.orAttachment.click()"
                                class="rounded-md border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-700 transition hover:bg-slate-100"
                            >Attach OR</button>
                        </div>
                    @elseif($orAttachmentPath)
                        <a
                            href="{{ asset('storage/'.$orAttachmentPath) }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-1.5 rounded-md border border-slate-200 bg-white px-2.5 py-1 text-xs font-semibold text-[#0025cc] transition hover:bg-slate-100"
                        >
                            <i data-lucide="file-image" class="h-3.5 w-3.5"></i>
                            <span class="max-w-[240px] truncate">{{ $orAttachmentName ?: basename((string) $orAttachmentPath) }}</span>
                            <span class="text-[11px] text-slate-400">· View OR</span>
                        </a>
                    @else
                        <span class="text-[11px] text-slate-400">No OR attached</span>
                    @endif
                </div>
            @endif

            {{-- Single shared file input + Cash Advance dropzone body --}}
            @if($editable)
                <template x-if="orCleared && !orFileName">
                    <input type="hidden" name="clear_or_attachment" value="1">
                </template>
                <input
                    type="file"
                    name="or_attachment"
                    accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx,image/*"
                    class="sr-only"
                    x-ref="orAttachment"
                    x-on:change="onOrPick($event)"
                >
                <template x-teleport="body">
                    <div
                        x-show="orLightboxOpen"
                        x-cloak
                        x-transition.opacity
                        @keydown.escape.window="if (orLightboxOpen) orLightboxOpen = false"
                        @click.self="orLightboxOpen = false"
                        class="fixed inset-0 z-[1200] flex items-center justify-center bg-black/80 p-4"
                        role="dialog"
                        aria-modal="true"
                        aria-label="Official Receipt Preview"
                    >
                        <div @click.stop class="relative flex max-h-[90vh] max-w-4xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
                            <div class="flex items-center justify-between gap-4 border-b border-slate-200 px-4 py-3">
                                <p class="truncate text-sm font-semibold text-slate-900" x-text="orFileName || 'Official Receipt'"></p>
                                <div class="flex shrink-0 items-center gap-2">
                                    <a
                                        :href="orPreviewUrl"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-semibold text-[#0025cc] transition hover:bg-slate-50"
                                    >Open in new tab</a>
                                    <button
                                        type="button"
                                        @click="orLightboxOpen = false"
                                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-100 hover:text-slate-900"
                                        aria-label="Close preview"
                                    >✕</button>
                                </div>
                            </div>
                            <div class="flex items-center justify-center overflow-auto bg-slate-950/90 p-4">
                                <img :src="orPreviewUrl" :alt="orFileName || 'Official Receipt'" class="max-h-[75vh] max-w-full rounded-lg object-contain">
                            </div>
                        </div>
                    </div>
                </template>
                @if($orCardAlpine || $isCashAdvanceRr)
                <div
                    class="space-y-1.5 border-t border-slate-100 px-3.5 py-2.5"
                    @if($orCardAlpine) x-show="{{ $orCardAlpine }}" x-cloak @endif
                >
                    <div
                        class="flex items-center gap-2 rounded-lg bg-slate-50 px-1.5 py-1.5"
                        x-show="orFileName"
                        x-cloak
                    >
                        <div class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md bg-white text-slate-500 ring-1 ring-slate-200/80">
                            <i data-lucide="file-image" class="h-3.5 w-3.5"></i>
                        </div>
                        <button
                            type="button"
                            x-on:click="openOrPreview()"
                            class="min-w-0 flex-1 truncate text-left text-xs font-semibold text-[#0025cc] hover:underline"
                            :title="orIsImage ? 'Click to preview image' : 'Click to open file in new tab'"
                            x-text="orFileName"
                        ></button>
                        <button
                            type="button"
                            class="shrink-0 text-[11px] font-medium text-slate-400 transition hover:text-slate-800"
                            x-on:click="clearOrFile()"
                        >Remove</button>
                    </div>
                    <button
                        type="button"
                        x-show="!orFileName"
                        x-cloak
                        x-on:click="$refs.orAttachment && $refs.orAttachment.click()"
                        class="group flex w-full cursor-pointer items-center gap-2.5 rounded-lg border border-dashed border-slate-300 bg-slate-50/70 px-2.5 py-2.5 text-left transition hover:border-slate-400 hover:bg-slate-50"
                    >
                        <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full border border-dashed border-slate-300 bg-white text-slate-500 transition group-hover:border-slate-400 group-hover:text-slate-800">
                            <i data-lucide="upload" class="h-3.5 w-3.5"></i>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs font-medium text-slate-800">Upload Official Receipt</p>
                            <p class="truncate text-[10px] text-slate-500">One file only</p>
                        </div>
                    </button>
                </div>
                @endif
            @elseif($isCashAdvanceRr && $orAttachmentPath && $orAttachmentName)
                <div class="border-t border-slate-100 px-3.5 py-2.5">
                    <a
                        href="{{ asset('storage/'.$orAttachmentPath) }}"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="flex items-center gap-2 rounded-lg bg-slate-50 px-1.5 py-1.5 text-xs font-medium text-[#0025cc] transition hover:bg-slate-100"
                    >
                        <div class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md bg-white text-slate-500 ring-1 ring-slate-200/80">
                            <i data-lucide="file-image" class="h-3.5 w-3.5"></i>
                        </div>
                        <span class="min-w-0 truncate">{{ $orAttachmentName }}</span>
                    </a>
                </div>
            @elseif($isCashAdvanceRr)
                <p class="border-t border-slate-100 px-3.5 py-2.5 text-sm text-slate-400">No OR attachment</p>
            @endif
        </div>
    </div>
    </div>
    @endif

    {{-- Per-item equipment photos (aligned with items table row indices, collapsed by default; native details/summary works with or without Alpine) --}}
    @if($showItemPhotos)
    <style>
        details[data-rr-item-photos] > summary::-webkit-details-marker,
        details[data-rr-unit-photos] > summary::-webkit-details-marker { display: none; }
        details[data-rr-item-photos] > summary,
        details[data-rr-unit-photos] > summary { list-style: none; }
        details[data-rr-item-photos][open] > summary [data-rr-chevron],
        details[data-rr-unit-photos][open] > summary [data-rr-chevron] { transform: rotate(90deg); }
        details[data-rr-item-photos] > summary [data-rr-label-open] { display: none; }
        details[data-rr-item-photos][open] > summary [data-rr-label-closed] { display: none; }
        details[data-rr-item-photos][open] > summary [data-rr-label-open] { display: inline; }
    </style>
    <details
        data-rr-item-photos
        class="mt-5 rounded-lg border border-slate-200 bg-slate-50/80 text-[12px] print:hidden"
    >
        <summary class="flex cursor-pointer list-none items-center justify-between gap-2 px-3 py-2.5 text-left transition hover:bg-slate-100/70">
            <div class="flex min-w-0 items-center gap-2">
                <svg
                    data-rr-chevron
                    class="h-4 w-4 shrink-0 text-slate-500 transition-transform duration-150"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24"
                    aria-hidden="true"
                >
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                </svg>
                <span class="text-[11px] font-semibold uppercase tracking-wide text-slate-700">Item photos</span>
                <span class="text-[10px] font-medium text-slate-400">Optional · 1 file per slot · JPG, PNG, WEBP · max 5MB</span>
            </div>
            <span class="shrink-0 rounded-md border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-600">
                <span data-rr-label-closed>{{ $editable ? 'Attach photos' : 'View photos' }}</span>
                <span data-rr-label-open>Hide</span>
            </span>
        </summary>
        <div class="border-t border-slate-200 px-3 pb-3 pt-2.5">
            <p class="mb-2 text-[10px] leading-snug text-slate-400">Optional. Each slot accepts one photo only — remove to replace. Slots follow the items table below.</p>
            <div data-rr-photo-list class="space-y-2">
                @for($i = 0; $i < $rrRowCount; $i++)
                    @include('partials.receiving-report-item-photo-slot', ['i' => $i, 'row' => $oldItems[$i] ?? $rows[$i] ?? null, 'editable' => $editable])
                @endfor
            </div>
            @if($editable)
                <template data-rr-photo-template>
                    @include('partials.receiving-report-item-photo-slot', ['i' => '__INDEX__', 'row' => null, 'editable' => true])
                </template>
                <p data-rr-photo-empty class="hidden text-sm text-slate-400">Add an article in the items table to attach a photo.</p>
            @endif
            <p data-rr-photo-none class="hidden text-sm text-slate-400">No item photos</p>
        </div>
    </details>
    @endif

    <p class="mt-6">Received the following items:</p>

    @if($editable)
    <div data-doc-rows data-doc-rows-name="items" data-doc-rows-min="1" data-doc-rows-max="{{ $rrMaxRows }}" data-doc-rows-default="{{ $rrDefaultRows }}" class="mt-2">
    @endif
    <table class="{{ $editable ? '' : 'mt-2' }} w-full table-fixed border-collapse border border-black text-center">
        <thead>
            <tr>
                <th colspan="3" class="border border-black bg-slate-50/80 py-1 text-[10px] font-bold tracking-wide text-slate-900">QUANTITY</th>
                <th rowspan="2" class="w-[66px] border border-black py-1 text-[10px] font-semibold">UNIT @if($editable)<span class="text-red-500">*</span>@endif</th>
                <th rowspan="2" class="w-[18%] border border-black py-1 text-[10px] font-semibold">ITEM @if($editable)<span class="text-red-500">*</span>@endif</th>
                <th rowspan="2" class="w-[12%] border border-black py-1 text-[10px] font-semibold">BRAND</th>
                @if($allowMultiSupplier)
                    <th rowspan="2" data-rr-supplier-col class="w-[12%] border border-black py-1 text-[10px] font-semibold {{ $isCashAdvanceRr ? '' : 'hidden' }}">SUPPLIER</th>
                @endif
                <th rowspan="2" class="w-[92px] border border-black py-1 text-[10px] font-semibold">UNIT COST</th>
                <th rowspan="2" class="w-[15%] border border-black py-1 text-[10px] font-semibold" title="Per-unit serial numbers (max 20 characters each)">SERIAL NO.</th>
                <th rowspan="2" class="w-[108px] border border-black py-1 text-[10px] font-semibold">CONDITION</th>
            </tr>
            <tr>
                <th class="w-[64px] border border-black bg-slate-50 py-1 text-[9.5px] font-bold tracking-tight text-slate-700" title="Ordered quantity (from purchase authority)">ORDERED</th>
                <th class="w-[68px] border border-black bg-blue-50/70 py-1 text-[9.5px] font-bold tracking-tight text-[#0025cc]" title="Received quantity">RECEIVED @if($editable)<span class="text-red-500">*</span>@endif</th>
                <th class="w-[64px] border border-black bg-rose-50/60 py-1 text-[9.5px] font-bold tracking-tight text-rose-700" title="Damaged units received">DAMAGED</th>
            </tr>
        </thead>
        <tbody @if($editable) data-doc-rows-body @endif>
            @for($i = 0; $i < $rrRowCount; $i++)
                @include('partials.receiving-report-item-row', ['i' => $i, 'row' => $oldItems[$i] ?? $rows[$i] ?? null])
            @endfor
        </tbody>
    </table>
    @if($editable)
        <div
            data-rr-qty-error-banner
            class="mt-2 hidden rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-left text-[11px] font-medium text-rose-700"
            role="alert"
        ></div>
        <div
            data-rr-serial-dupe-banner
            class="mt-2 hidden rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-left text-[11px] font-medium text-rose-700"
            role="alert"
        ></div>
        <div
            data-rr-backorder-banner
            class="mt-2 hidden rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-left text-[11px] font-medium text-amber-800"
            role="status"
        ></div>
        <template data-doc-rows-template>
            @include('partials.receiving-report-item-row', ['i' => '__INDEX__', 'row' => null])
        </template>
        <div data-rr-rows-editor-wrap @if(! empty($rr->request_check_id ?? null) || ! empty($rr->authority_purchase_id ?? null)) class="hidden" @endif>
            @include('partials.doc-rows-editor', ['count' => $rrRowCount, 'max' => $rrMaxRows, 'min' => 1])
        </div>
    </div>
    @else
        @php
            $roBoNotices = [];
            foreach ($rows as $roRow) {
                $roArt = trim((string) (is_array($roRow) ? ($roRow['article'] ?? '') : ($roRow->receiving_report_item_article ?? '')));
                $roOrd = is_array($roRow) ? ($roRow['ordered_qty'] ?? null) : ($roRow->receiving_report_item_ordered_qty ?? null);
                $roRec = (int) (is_array($roRow) ? ($roRow['quantity'] ?? 0) : ($roRow->receiving_report_item_quantity ?? 0));
                $roDmg = (int) (is_array($roRow) ? ($roRow['damaged_qty'] ?? 0) : ($roRow->receiving_report_item_damaged_qty ?? 0));
                $roMiss = ($roOrd !== null && $roOrd !== '') ? max(0, (int) $roOrd - $roRec) : 0;
                $roLabel = $roArt !== '' ? $roArt : 'Item';
                if ($roMiss > 0) {
                    $roBoNotices[] = $roMiss.' Missing ('.$roLabel.')';
                }
                if ($roDmg > 0) {
                    $roBoNotices[] = $roDmg.' Damaged ('.$roLabel.')';
                }
            }
        @endphp
        @php
            $rrStatusStr = (string) ($rr?->receiving_report_status ?? '');
            $rrOpenBoCount = isset($rr?->open_back_orders)
                ? (int) $rr->open_back_orders
                : (($rr?->receiving_report_id && \App\Support\BackOrders::supported())
                    ? (int) (\App\Support\BackOrders::unresolvedCounts([(int) $rr->receiving_report_id])[(int) $rr->receiving_report_id] ?? 0)
                    : (in_array($rrStatusStr, ['Completed', 'Accepted', 'Delivered'], true) ? 0 : 1));
            $rrBoResolved = in_array($rrStatusStr, ['Completed', 'Accepted', 'Delivered'], true) && $rrOpenBoCount === 0;
        @endphp
        @if($roBoNotices !== [])
            @if($rrBoResolved)
                <div class="mt-2 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-left text-[11px] font-medium text-emerald-800">
                    Back Order resolved: {{ implode(' · ', $roBoNotices) }} — fulfilled by replacement delivery.
                </div>
            @else
                <div class="mt-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-left text-[11px] font-medium text-amber-800">
                    Back Order notice: {{ implode(' · ', $roBoNotices) }} — missing and damaged units are tracked as Back Orders.
                </div>
            @endif
        @endif
    @endif

    {{-- Delivery Remarks (read-only display on View / Print; hidden when rendered outside paper) --}}
    @if(!$editable && !$hideInlineRemarks && filled($rrRemarksValue))
        <div class="mt-5 rounded-xl border border-slate-200 bg-slate-50/70 px-4 py-3 text-left">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Remarks</p>
            <p class="mt-1 whitespace-pre-wrap break-words text-xs leading-relaxed text-slate-800">{{ $rrRemarksValue }}</p>
        </div>
    @endif

    <div class="mt-12 grid grid-cols-2 gap-16">
        <div class="text-left">
            <div class="font-semibold">Second Count: @if($signSecondCount)<span class="text-red-500">*</span>@endif</div>
            @if($signSecondCount)
                <div class="relative mt-6 w-56">
                    <span class="signature-name-stack w-full">
                        <img
                            id="scSigOverlay-{{ $signSuffix }}"
                            alt=""
                            class="signature-image pointer-events-none absolute left-1/2 top-1/2 z-[10] max-h-[38px] w-auto max-w-[92%] -translate-x-1/2 -translate-y-1/2 object-contain object-center"
                            style="display:none;"
                        >
                        <input
                            type="text"
                            name="second_count_by"
                            id="scName-{{ $signSuffix }}"
                            value="{{ old('second_count_by', $officerName) }}"
                            required
                            maxlength="255"
                            autocomplete="off"
                            class="relative z-[1] block w-full min-h-[1.5rem] border-0 border-b border-black bg-transparent pb-1 text-center text-sm font-medium outline-none"
                            title="Receiving Officer name for Second Count"
                        >
                    </span>
                </div>
            @else
                {{-- Center name + signature on the underline (same as ATP / RFC). --}}
                <div class="relative mt-6 flex w-56 min-h-[1.75rem] items-center justify-center border-b border-black pb-1 text-center">
                    @include('partials.drawn-signature', [
                        'value' => $secondCount,
                        'printedName' => \App\Support\RisWorkflow::isDrawnSignature((string) $secondCount)
                            ? trim((string) ($rr->receiving_report_second_count_by ?? $officerName ?? ''))
                            : '',
                    ])
                </div>
            @endif
        </div>
        <div class="flex justify-end">
            <div class="w-56 text-left">
                <div class="font-semibold">Received by: @if($editable)<span class="text-red-500">*</span>@endif</div>
                @if($editable)
                    <div class="relative mt-6 w-full">
                        <span class="signature-name-stack w-full">
                            <img
                                id="purSigOverlay-{{ $signKey }}"
                                alt=""
                                class="signature-image pointer-events-none absolute left-1/2 top-1/2 z-[10] max-h-[38px] w-auto max-w-[92%] -translate-x-1/2 -translate-y-1/2 object-contain object-center"
                                style="display:none;"
                            >
                            <input
                                type="text"
                                name="receiving_report_received_by_name"
                                id="purSigName-{{ $signKey }}"
                                value="{{ $receivedByName }}"
                                maxlength="255"
                                autocomplete="off"
                                class="relative z-[1] block w-full min-h-[1.5rem] border-0 border-b border-black bg-transparent pb-1 text-center text-sm outline-none"
                            >
                        </span>
                        <input
                            type="hidden"
                            name="receiving_report_received_by_signature"
                            id="purSigImage-{{ $signKey }}"
                            value="{{ \App\Support\RisWorkflow::isDrawnSignature((string) $receivedBySignature) ? $receivedBySignature : '' }}"
                        >
                    </div>
                @else
                    <div class="relative mt-6 flex w-full min-h-[1.75rem] items-center justify-center border-b border-black pb-1 text-center">
                        @include('partials.drawn-signature', [
                            'value' => $receivedBySignature ?: $legacyReceivedSig,
                            'printedName' => $receivedByName,
                            'empty' => $receivedByName,
                        ])
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

<style>
    .rr-print-sheet {
        min-height: 0 !important;
        height: auto !important;
    }

    .rr-print-sheet .signature-name-stack {
        margin-left: auto;
        margin-right: auto;
    }

    .rr-address-textarea {
        line-height: 1.75rem;
        height: 3.5rem;
        overflow: hidden;
        background-image: repeating-linear-gradient(
            to bottom,
            transparent 0,
            transparent calc(1.75rem - 1px),
            #000 calc(1.75rem - 1px),
            #000 1.75rem
        );
        background-size: 100% 1.75rem;
        background-repeat: repeat-y;
        background-position: left top;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    .rr-print-sheet input.rr-cell-invalid {
        background-color: #fef2f2;
        box-shadow: inset 0 0 0 1px #f87171;
    }

    .rr-print-sheet tbody tr[data-rr-row] > td:not([data-rr-serial-cell]):not([data-rr-condition-cell]):not([data-rr-per-unit-active="1"]) {
        vertical-align: middle;
    }

    @media print {
        .rr-print-sheet {
            min-height: 0 !important;
            height: auto !important;
            box-shadow: none !important;
        }

        .rr-print-sheet .signature-name-stack {
            margin-left: auto !important;
            margin-right: auto !important;
        }

        .rr-print-sheet .rr-or-card,
        .rr-print-sheet .print-hidden {
            display: none !important;
        }
    }
</style>

@pushOnce('scripts')
<script>
(function () {
    var pendingPhotoRemoveIndex = null;

    function num(row, field) {
        var input = row.querySelector('input[name$="[' + field + ']"]');
        if (!input || String(input.value).trim() === '') return null;
        var value = parseInt(String(input.value).replace(/,/g, ''), 10);
        return isNaN(value) ? null : Math.max(0, value);
    }

    function refreshRow(row) {
        var hidden = row.querySelector('[data-rr-condition-input]');
        var stack = row.querySelector('[data-rr-condition-stack]');
        if (!hidden || !stack) return;

        var original = hidden.getAttribute('data-rr-condition-original') || 'ok';
        var ordered = num(row, 'ordered_qty');
        var received = num(row, 'quantity');
        var damaged = num(row, 'damaged_qty') || 0;
        var article = row.querySelector('[name$="[article]"]');
        var hasData = received !== null || (article && article.value.trim() !== '');

        var missing = 0;
        var isMissing;
        if (ordered !== null && received !== null) {
            missing = Math.max(0, ordered - received);
            isMissing = missing > 0;
        } else {
            isMissing = original === 'short';
        }

        var parts = [];
        if (original === 'bad_order' && damaged === 0) parts.push('Bad Order');
        if (isMissing) parts.push(missing > 0 ? missing + ' Missing' : 'Missing');
        if (damaged > 0) parts.push(damaged + ' Damaged');

        hidden.value = isMissing ? 'short' : (original === 'bad_order' ? 'bad_order' : 'ok');

        var problem = null;
        var problemField = null;
        var rowHasData = hasData || ordered !== null || damaged > 0;
        if (rowHasData) {
            if (ordered !== null && received !== null && received > ordered) {
                problem = 'Over ordered by ' + (received - ordered);
                problemField = 'quantity';
            } else if (received !== null && damaged > received) {
                problem = 'Damaged > received';
                problemField = 'damaged_qty';
            }
        }

        ['ordered_qty', 'quantity', 'damaged_qty', 'article'].forEach(function (field) {
            var input = row.querySelector('input[name$="[' + field + ']"]');
            if (input) input.classList.toggle('rr-cell-invalid', field === problemField);
        });

        var dmgInput = row.querySelector('input[name$="[damaged_qty]"]');
        if (dmgInput) {
            dmgInput.classList.toggle('text-red-700', damaged > 0);
            dmgInput.classList.toggle('font-semibold', damaged > 0);
            dmgInput.classList.toggle('text-slate-900', damaged === 0);
        }

        var goodQty = received !== null ? Math.max(0, received - damaged) : 0;

        syncSerialSlots(row, false);
        autoGrowRowTextareas(row);

        // Initialize or reconcile per-unit damaged map
        if (!row._rrDamagedMap) {
            row._rrDamagedMap = {};
            var initRemarks = String(row.querySelector('[data-rr-condition-remarks]')?.value || '');
            var rm;
            var rx = /#(\d+)/g;
            while ((rm = rx.exec(initRemarks)) !== null) {
                var pIdx = parseInt(rm[1], 10) - 1;
                if (pIdx >= 0) row._rrDamagedMap[pIdx] = true;
            }
        }
        var unitCount = received !== null && received > 0 ? Math.min(received, 100) : 0;
        Object.keys(row._rrDamagedMap).forEach(function (k) {
            if (Number(k) >= unitCount) delete row._rrDamagedMap[k];
        });
        if (damaged === 0) {
            row._rrDamagedMap = {};
        } else if (unitCount > 0 && damaged >= unitCount) {
            for (var ai = 0; ai < unitCount; ai++) row._rrDamagedMap[ai] = true;
        }

        var dmgTags = getDamagedSerialTags(row, unitCount);
        var remarksHidden = row.querySelector('[data-rr-condition-remarks]');
        if (remarksHidden) {
            if (damaged > 0 && dmgTags.length > 0) {
                remarksHidden.value = 'Damaged: ' + dmgTags.join(', ');
            } else if (damaged === 0 && /^Damaged:\s*/i.test(String(remarksHidden.value || ''))) {
                remarksHidden.value = '';
            }
        }

        var showPerUnitCond = !problem && unitCount > 1 && (unitCount <= 10 || row.dataset.rrSerialMode === 'expanded');
        var serialCell = row.querySelector('[data-rr-serial-cell]');
        var condCell = row.querySelector('[data-rr-condition-cell]');
        if (serialCell) {
            serialCell.classList.toggle('align-top', showPerUnitCond);
            serialCell.classList.toggle('align-middle', !showPerUnitCond);
        }
        if (condCell) {
            condCell.classList.toggle('align-top', showPerUnitCond);
            condCell.classList.toggle('align-middle', !showPerUnitCond);
        }

        if (stack) {
            stack.innerHTML = '';
            if (problem) {
                var artLabelEl = row.querySelector('[name$="[article]"]');
                var artLabel = (artLabelEl && String(artLabelEl.value || '').trim()) || 'Item';
                var detailedProblem = problem;
                if (problemField === 'quantity' && ordered !== null && received !== null && received > ordered) {
                    detailedProblem = artLabel + ': Received (' + received + ') cannot exceed Ordered (' + ordered + ')';
                } else if (problemField === 'damaged_qty' && received !== null && damaged > received) {
                    detailedProblem = artLabel + ': Damaged (' + damaged + ') cannot exceed Received (' + received + ')';
                } else {
                    detailedProblem = artLabel + ': ' + problem;
                }
                row.dataset.rrQtyError = detailedProblem;
                stack.className = 'flex flex-col items-center justify-center px-1.5 py-1';
                stack.innerHTML = '<span class="inline-block rounded border border-rose-200 bg-rose-50 px-2 py-0.5 text-[10px] font-semibold leading-tight text-rose-700" title="' + detailedProblem.replace(/"/g, '&quot;') + '">Invalid</span>';
            } else {
                row.dataset.rrQtyError = '';
                if (!hasData || received === null) {
                stack.className = 'flex flex-col items-center justify-center px-1.5 py-1';
                stack.innerHTML = '<span class="inline-block rounded bg-slate-100 px-1.5 py-0.5 text-[10px] leading-tight text-slate-500">—</span>';
            } else if (showPerUnitCond) {
                stack.className = 'w-full text-left';
                var list = document.createElement('div');
                list.className = 'divide-y divide-black/25';
                for (var u = 0; u < unitCount; u++) {
                    (function (uIdx) {
                        var isDmg = !!row._rrDamagedMap[uIdx];
                        var sub = document.createElement('div');
                        sub.className = 'flex h-[36px] items-center justify-center px-1.5 ' + (isDmg ? 'bg-rose-50/50' : '');

                        var btn = document.createElement('button');
                        btn.type = 'button';
                        btn.title = isDmg
                            ? 'Damaged — click to mark Good'
                            : 'Good — click to mark Damaged';
                        btn.className = 'cursor-pointer rounded-full border px-2.5 py-0.5 text-[10px] font-semibold leading-none transition ' +
                            (isDmg
                                ? 'border-rose-300 bg-rose-100 text-rose-700 hover:bg-rose-200'
                                : 'border-emerald-200 bg-emerald-50 text-emerald-700 hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700');
                        btn.textContent = isDmg ? 'Damaged' : 'Good';
                        btn.addEventListener('click', function () {
                            if (row._rrDamagedMap[uIdx]) {
                                delete row._rrDamagedMap[uIdx];
                            } else {
                                row._rrDamagedMap[uIdx] = true;
                            }
                            var nextDmg = Object.keys(row._rrDamagedMap).length;
                            var dmgInputEl = row.querySelector('input[name$="[damaged_qty]"]');
                            if (dmgInputEl) {
                                dmgInputEl.value = nextDmg > 0 ? String(nextDmg) : '';
                            }
                            refreshRow(row);
                        });

                        sub.appendChild(btn);
                        list.appendChild(sub);
                    })(u);
                }
                stack.appendChild(list);

                var taggedCount = Object.keys(row._rrDamagedMap).length;
                if (damaged > taggedCount) {
                    var hint = document.createElement('div');
                    hint.className = 'border-t border-black/20 bg-amber-50/60 px-1.5 py-0.5 text-center text-[9px] font-semibold leading-tight text-amber-700';
                    hint.textContent = 'Click ' + (damaged - taggedCount) + ' unit' + (damaged - taggedCount === 1 ? '' : 's') + ' to mark Damaged';
                    stack.appendChild(hint);
                }
            } else {
                stack.className = 'flex flex-col items-center justify-center gap-1 px-1.5 py-1';
                var isSingleUnit = (ordered !== null && ordered === 1) || (ordered === null && received !== null && received <= 1);
                var html = '';
                if (parts.length === 0) {
                    html = '<span class="inline-block rounded bg-emerald-50 px-1.5 py-0.5 text-[10px] font-semibold leading-tight text-emerald-700">Good</span>';
                } else {
                    if (goodQty > 0) {
                        html += '<span class="inline-block rounded bg-emerald-50 px-1.5 py-0.5 text-[10px] font-semibold leading-tight text-emerald-700">' + (isSingleUnit && goodQty === 1 ? 'Good' : (goodQty + ' Good')) + '</span>';
                    }
                    if (damaged > 0) {
                        html += '<span class="inline-block rounded bg-rose-50 px-1.5 py-0.5 text-[10px] font-semibold leading-tight text-rose-700">' + (isSingleUnit && damaged === 1 ? 'Damaged' : (damaged + ' Damaged')) + '</span>';
                    } else if (original === 'bad_order') {
                        html += '<span class="inline-block rounded bg-rose-50 px-1.5 py-0.5 text-[10px] font-semibold leading-tight text-rose-700">Bad Order</span>';
                    }
                    if (isMissing) {
                        html += '<span class="inline-block rounded bg-amber-50 px-1.5 py-0.5 text-[10px] font-semibold leading-tight text-amber-700">' + (isSingleUnit && missing === 1 ? 'Missing' : (missing > 0 ? missing + ' Missing' : 'Missing')) + '</span>';
                    }
                }
                stack.innerHTML = html;
                }
            }
        }

        // Full-width Missing sub-row directly under this item row when per-unit rows are shown
        syncMissingBannerRow(row, showPerUnitCond && isMissing && !problem, missing, ordered, received);
        syncStandaloneBrandUnitSlots(row, showPerUnitCond ? unitCount : 0);
        var sheetRoot = paperRoot(row);
        validateDuplicateSerials(sheetRoot);
        syncQtyErrorBanner(sheetRoot);
        syncBackOrderNoticeBanner(sheetRoot);
    }

    function syncQtyErrorBanner(sheet) {
        if (!sheet) return;
        var banner = sheet.querySelector('[data-rr-qty-error-banner]');
        if (!banner) return;
        var errs = [];
        sheet.querySelectorAll('tr[data-rr-row]').forEach(function (r) {
            var msg = String(r.dataset.rrQtyError || '').trim();
            if (msg !== '') errs.push(msg);
        });
        if (errs.length > 0) {
            banner.textContent = errs.join(' · ') + '. Fix the highlighted quantity before submitting.';
            banner.classList.remove('hidden');
        } else {
            banner.textContent = '';
            banner.classList.add('hidden');
        }
    }

    function syncBackOrderNoticeBanner(sheet) {
        if (!sheet) return;
        var banner = sheet.querySelector('[data-rr-backorder-banner]');
        if (!banner) return;
        var notices = [];
        sheet.querySelectorAll('tr[data-rr-row]').forEach(function (r) {
            var ord = num(r, 'ordered_qty');
            var rec = num(r, 'quantity');
            var dmg = num(r, 'damaged_qty') || 0;
            var artEl = r.querySelector('[name$="[article]"]');
            var art = artEl ? String(artEl.value || '').trim() : '';
            if (!art && ord === null && rec === null) return;
            var label = art || 'Item';
            var overOrd = ord !== null && rec !== null && rec > ord;
            var overDmg = rec !== null && dmg > rec;
            if (overOrd || overDmg) return;
            var miss = (ord !== null && rec !== null && rec < ord) ? (ord - rec) : 0;
            if (miss > 0) notices.push(miss + ' Missing (' + label + ')');
            if (dmg > 0) notices.push(dmg + ' Damaged (' + label + ')');
        });
        if (notices.length > 0) {
            banner.textContent = 'Back Order notice: ' + notices.join(' · ') + ' — missing and damaged units will be logged as Back Orders.';
            banner.classList.remove('hidden');
        } else {
            banner.textContent = '';
            banner.classList.add('hidden');
        }
    }

    function isRowStandalone(row) {
        if (!row) return false;
        var form = row.closest('form');
        var rfcInput = form && form.querySelector('input[name="receiving_report_request_check_id"]');
        var rfcVal = rfcInput ? String(rfcInput.value || '').trim() : '';
        if (rfcVal !== '' && rfcVal !== '0') return false;
        var orderedInput = row.querySelector('[data-rr-ordered-input]');
        if (orderedInput && orderedInput.type === 'hidden' && String(orderedInput.value || '').trim() !== '') {
            return false;
        }
        return row.getAttribute('data-rr-standalone') === '1';
    }

    function computeMergeGroups(values) {
        var groups = [];
        for (var i = 0; i < values.length; i++) {
            var val = String(values[i] || '').trim();
            var key = val.toLowerCase();
            if (groups.length > 0 && key !== '' && groups[groups.length - 1].key === key) {
                groups[groups.length - 1].indices.push(i);
            } else {
                groups.push({ key: key, value: val, indices: [i] });
            }
        }
        return groups;
    }

    function syncStandaloneBrandUnitSlots(row, unitCount) {
        var standalone = unitCount > 1 && isRowStandalone(row);
        var brandCell = row.querySelector('[data-rr-brand-cell]');
        var brandSingle = row.querySelector('[data-rr-brand-single]');
        var brandSlots = row.querySelector('[data-rr-brand-slots]');
        var unitCell = row.querySelector('[data-rr-unit-cell]');
        var unitPicker = row.querySelector('[data-rr-unit-picker]');
        var unitSlots = row.querySelector('[data-rr-unit-slots]');

        if (!brandCell || !brandSingle || !brandSlots || !unitCell || !unitPicker || !unitSlots) return;

        if (!standalone) {
            brandCell.removeAttribute('data-rr-per-unit-active');
            brandCell.classList.remove('p-0', 'align-top');
            brandCell.classList.add('px-1', 'py-0.5');
            brandSingle.classList.remove('hidden');
            brandSlots.classList.add('hidden');
            brandSlots.innerHTML = '';

            unitCell.removeAttribute('data-rr-per-unit-active');
            unitCell.classList.remove('p-0', 'align-top');
            if (!row.querySelector('[data-rr-unit-display]:not(.hidden)')) {
                unitPicker.classList.remove('hidden');
            }
            unitSlots.classList.add('hidden');
            unitSlots.innerHTML = '';
            return;
        }

        // Preserve arrays across qty changes
        if (!Array.isArray(row._rrBrandVals)) {
            var initBrand = String(brandSingle.value || '').trim();
            row._rrBrandVals = Array.from({ length: unitCount }, function () { return initBrand; });
        } else {
            while (row._rrBrandVals.length < unitCount) row._rrBrandVals.push('');
            row._rrBrandVals.length = unitCount;
        }

        var unitHiddenInput = unitPicker.querySelector('input[name$="[unit]"]');
        var uomList = [];
        unitPicker.querySelectorAll('[data-uom-option]').forEach(function (el) {
            var v = String(el.getAttribute('data-uom-option') || el.textContent || '').trim();
            if (v && uomList.indexOf(v) === -1) uomList.push(v);
        });
        if (uomList.length === 0) {
            uomList = ['unit', 'pc', 'pcs', 'set', 'box', 'pack', 'lot'];
        }
        if (!Array.isArray(row._rrUnitVals)) {
            var initUnit = unitHiddenInput ? String(unitHiddenInput.value || '').trim() : '';
            row._rrUnitVals = Array.from({ length: unitCount }, function () { return initUnit; });
        } else {
            while (row._rrUnitVals.length < unitCount) row._rrUnitVals.push('');
            row._rrUnitVals.length = unitCount;
        }

        renderMergedBrandSlots(row, brandCell, brandSingle, brandSlots);
        renderMergedUnitSlots(row, unitCell, unitPicker, unitSlots, unitHiddenInput, uomList);
    }

    function syncBrandSingleFromArray(row, brandSingle) {
        var uniq = [];
        (row._rrBrandVals || []).forEach(function (v) {
            var t = String(v || '').trim();
            if (t !== '' && uniq.indexOf(t) === -1) uniq.push(t);
        });
        brandSingle.value = uniq.join(', ');
    }

    function renderMergedBrandSlots(row, brandCell, brandSingle, brandSlots, unmergeKey) {
        brandCell.setAttribute('data-rr-per-unit-active', '1');
        brandCell.classList.remove('px-1', 'py-0.5');
        brandCell.classList.add('p-0', 'align-top');
        brandSingle.classList.add('hidden');
        brandSlots.classList.remove('hidden');

        var groups = computeMergeGroups(row._rrBrandVals);
        brandSlots.innerHTML = '';
        var wrap = document.createElement('div');
        wrap.className = 'divide-y divide-black/25';

        groups.forEach(function (g) {
            var shouldMerge = g.indices.length > 1 && g.key !== '' && g.key !== unmergeKey;
            if (shouldMerge) {
                var merged = document.createElement('button');
                merged.type = 'button';
                merged.style.minHeight = (g.indices.length * 36) + 'px';
                merged.className = 'flex w-full cursor-pointer items-center justify-center px-1.5 text-center text-[11px] font-medium text-slate-900 transition hover:bg-slate-50';
                merged.title = 'Merged (' + g.indices.length + ' units) — click to edit individually';
                merged.textContent = g.value;
                merged.addEventListener('click', function () {
                    renderMergedBrandSlots(row, brandCell, brandSingle, brandSlots, g.key);
                    var firstInp = brandSlots.querySelector('[data-rr-brand-slot-input="' + g.indices[0] + '"]');
                    if (firstInp) firstInp.focus();
                });
                wrap.appendChild(merged);
            } else {
                g.indices.forEach(function (idx) {
                    var sub = document.createElement('div');
                    sub.className = 'flex h-[36px] items-center justify-center px-1';
                    var inp = document.createElement('input');
                    inp.type = 'text';
                    inp.maxLength = 60;
                    inp.value = row._rrBrandVals[idx] || '';
                    inp.placeholder = 'Brand';
                    inp.setAttribute('data-rr-brand-slot-input', String(idx));
                    inp.className = 'h-7 w-full border-0 bg-transparent text-center text-[11px] text-slate-900 outline-none placeholder:text-slate-300';
                    inp.addEventListener('input', function () {
                        row._rrBrandVals[idx] = inp.value;
                        syncBrandSingleFromArray(row, brandSingle);
                        clearTimeout(row._rrBrandMergeTimer);
                        var curKey = inp.value.trim().toLowerCase();
                        var prevKey = idx > 0 ? String(row._rrBrandVals[idx - 1] || '').trim().toLowerCase() : '';
                        var nextKey = idx + 1 < row._rrBrandVals.length ? String(row._rrBrandVals[idx + 1] || '').trim().toLowerCase() : '';
                        if (curKey !== '' && (curKey === prevKey || curKey === nextKey)) {
                            row._rrBrandMergeTimer = setTimeout(function () {
                                row._rrBrandVals[idx] = inp.value.trim();
                                syncBrandSingleFromArray(row, brandSingle);
                                renderMergedBrandSlots(row, brandCell, brandSingle, brandSlots);
                            }, 450);
                        }
                    });
                    inp.addEventListener('keydown', function (ev) {
                        if (ev.key === 'Enter') {
                            ev.preventDefault();
                            clearTimeout(row._rrBrandMergeTimer);
                            row._rrBrandVals[idx] = inp.value.trim();
                            syncBrandSingleFromArray(row, brandSingle);
                            renderMergedBrandSlots(row, brandCell, brandSingle, brandSlots);
                            var nextInp = brandSlots.querySelector('[data-rr-brand-slot-input="' + (idx + 1) + '"]');
                            if (nextInp) nextInp.focus();
                        }
                    });
                    inp.addEventListener('blur', function () {
                        clearTimeout(row._rrBrandMergeTimer);
                        row._rrBrandVals[idx] = inp.value.trim();
                        syncBrandSingleFromArray(row, brandSingle);
                        setTimeout(function () {
                            var active = document.activeElement;
                            var activeSlotIdx = active && active.hasAttribute && active.hasAttribute('data-rr-brand-slot-input')
                                ? active.getAttribute('data-rr-brand-slot-input')
                                : null;
                            renderMergedBrandSlots(row, brandCell, brandSingle, brandSlots);
                            if (activeSlotIdx !== null) {
                                var refocus = brandSlots.querySelector('[data-rr-brand-slot-input="' + activeSlotIdx + '"]');
                                if (refocus) refocus.focus();
                            }
                        }, 30);
                    });
                    sub.appendChild(inp);
                    wrap.appendChild(sub);
                });
            }
        });

        brandSlots.appendChild(wrap);
    }

    function syncUnitSingleFromArray(row, unitHiddenInput) {
        if (!unitHiddenInput) return;
        var first = (row._rrUnitVals || []).find(function (v) { return String(v || '').trim() !== ''; }) || '';
        unitHiddenInput.value = first;
    }

    function renderMergedUnitSlots(row, unitCell, unitPicker, unitSlots, unitHiddenInput, uomList, unmergeKey) {
        unitCell.setAttribute('data-rr-per-unit-active', '1');
        unitCell.classList.add('p-0', 'align-top');
        unitPicker.classList.add('hidden');
        unitSlots.classList.remove('hidden');

        var groups = computeMergeGroups(row._rrUnitVals);
        unitSlots.innerHTML = '';
        var wrap = document.createElement('div');
        wrap.className = 'divide-y divide-black/25';

        groups.forEach(function (g) {
            var shouldMerge = g.indices.length > 1 && g.key !== '' && g.key !== unmergeKey;
            if (shouldMerge) {
                var merged = document.createElement('button');
                merged.type = 'button';
                merged.style.minHeight = (g.indices.length * 36) + 'px';
                merged.className = 'flex w-full cursor-pointer items-center justify-center px-1 text-center text-[11px] font-medium text-slate-900 transition hover:bg-slate-50';
                merged.title = 'Merged (' + g.indices.length + ' units) — click to edit individually';
                merged.textContent = g.value;
                merged.addEventListener('click', function () {
                    renderMergedUnitSlots(row, unitCell, unitPicker, unitSlots, unitHiddenInput, uomList, g.key);
                    var firstSel = unitSlots.querySelector('[data-rr-unit-slot-input="' + g.indices[0] + '"]');
                    if (firstSel) firstSel.focus();
                });
                wrap.appendChild(merged);
            } else {
                g.indices.forEach(function (idx) {
                    var sub = document.createElement('div');
                    sub.className = 'flex h-[36px] items-center justify-center px-0.5';
                    var sel = document.createElement('select');
                    sel.setAttribute('data-rr-unit-slot-input', String(idx));
                    sel.className = 'h-7 w-full border-0 bg-transparent text-center text-[11px] text-slate-800 outline-none';
                    var ph = document.createElement('option');
                    ph.value = '';
                    ph.textContent = 'Unit';
                    sel.appendChild(ph);
                    uomList.forEach(function (u) {
                        var opt = document.createElement('option');
                        opt.value = u;
                        opt.textContent = u;
                        if (String(row._rrUnitVals[idx] || '').toLowerCase() === u.toLowerCase()) {
                            opt.selected = true;
                        }
                        sel.appendChild(opt);
                    });
                    sel.addEventListener('change', function () {
                        row._rrUnitVals[idx] = sel.value;
                        syncUnitSingleFromArray(row, unitHiddenInput);
                        renderMergedUnitSlots(row, unitCell, unitPicker, unitSlots, unitHiddenInput, uomList);
                    });
                    sub.appendChild(sel);
                    wrap.appendChild(sub);
                });
            }
        });

        unitSlots.appendChild(wrap);
    }

    function validateDuplicateSerials(sheet) {
        if (!sheet) return [];
        var inputs = Array.prototype.slice.call(sheet.querySelectorAll('[data-rr-serial-slot-input]'));
        var counts = {};
        inputs.forEach(function (inp) {
            var key = String(inp.value || '').trim().toUpperCase();
            if (key !== '') counts[key] = (counts[key] || 0) + 1;
        });
        var isCreateSheet = !!(sheet.closest && sheet.closest('form') && sheet.closest('form').querySelector('#batchOrFilesHost'));
        var externalMap = (isCreateSheet && window.__rrExternalSerials && typeof window.__rrExternalSerials === 'object')
            ? window.__rrExternalSerials
            : {};
        var dbMap = (window.__rrDbSerials && typeof window.__rrDbSerials === 'object')
            ? window.__rrDbSerials
            : {};
        var sheetEditId = String(sheet.getAttribute('data-rr-edit-id') || '');
        var dupes = [];
        var dupeMessages = [];
        inputs.forEach(function (inp) {
            var key = String(inp.value || '').trim().toUpperCase();
            var extOwner = key !== '' ? (externalMap[key] || '') : '';
            var dbEntry = key !== '' ? (dbMap[key] || null) : null;
            var dbOwner = '';
            if (dbEntry && dbEntry.label) {
                var sameRr = sheetEditId !== '' && dbEntry.rr_id && String(dbEntry.rr_id) === sheetEditId;
                if (!sameRr) dbOwner = String(dbEntry.label);
            }
            var isDupe = key !== '' && (counts[key] > 1 || extOwner !== '' || dbOwner !== '');
            var wrap = inp.parentElement;
            var td = inp.closest ? inp.closest('td[data-rr-serial-cell]') : null;
            inp.classList.toggle('text-rose-700', isDupe);
            inp.classList.toggle('font-semibold', isDupe);
            if (wrap && wrap.hasAttribute('data-rr-serial-subrow')) {
                wrap.classList.toggle('bg-rose-50', isDupe);
                wrap.classList.toggle('ring-1', isDupe);
                wrap.classList.toggle('ring-inset', isDupe);
                wrap.classList.toggle('ring-rose-400', isDupe);
            } else if (td) {
                td.classList.toggle('bg-rose-50', isDupe);
                td.classList.toggle('ring-1', isDupe);
                td.classList.toggle('ring-inset', isDupe);
                td.classList.toggle('ring-rose-400', isDupe);
            } else {
                inp.classList.toggle('bg-rose-50', isDupe);
            }
            var rawVal = String(inp.value || '').trim();
            var reason = extOwner !== ''
                ? ('already entered on ' + extOwner)
                : (dbOwner !== ''
                    ? ('already exists on ' + dbOwner)
                    : (counts[key] > 1 ? 'entered more than once in this RR' : ''));
            inp.title = isDupe ? ('Duplicate serial number — ' + reason) : '';
            if (isDupe && dupes.indexOf(rawVal) === -1) {
                dupes.push(rawVal);
                dupeMessages.push(rawVal + ' (' + reason + ')');
            }
        });
        var banner = sheet.querySelector('[data-rr-serial-dupe-banner]');
        if (banner) {
            if (dupeMessages.length > 0) {
                banner.textContent = 'Duplicate serial ' + (dupeMessages.length === 1 ? 'number: ' : 'numbers: ') + dupeMessages.join(' · ') + '. Each unit must have a unique serial number.';
                banner.classList.remove('hidden');
            } else {
                banner.textContent = '';
                banner.classList.add('hidden');
            }
        }
        return dupes;
    }

    function syncMissingBannerRow(row, show, missing, ordered, received) {
        var next = row.nextElementSibling;
        var existing = next && next.hasAttribute('data-rr-missing-row') ? next : null;
        if (!show) {
            if (existing) existing.remove();
            return;
        }
        var visibleCols = Array.prototype.filter.call(row.children, function (td) {
            return !td.classList.contains('hidden');
        }).length || 9;
        if (!existing) {
            existing = document.createElement('tr');
            existing.setAttribute('data-rr-missing-row', '');
            existing.className = 'bg-amber-50/70';
            var td = document.createElement('td');
            td.className = 'border border-black px-3 py-1 text-right text-[11px] font-semibold text-amber-800';
            existing.appendChild(td);
            row.parentNode.insertBefore(existing, row.nextSibling);
        }
        var cell = existing.firstElementChild;
        cell.colSpan = visibleCols;
        cell.textContent = (missing > 0 ? missing + ' Missing ' + (missing === 1 ? 'unit' : 'units') : 'Missing units')
            + (ordered !== null && received !== null ? ' (Ordered ' + ordered + ', Received ' + received + ')' : '')
            + ' · → Back Order';
    }

    function getDamagedSerialTags(row, unitCount) {
        var container = row.querySelector('[data-rr-serial-slots]');
        var map = row._rrDamagedMap || {};
        var tags = [];
        for (var i = 0; i < unitCount; i++) {
            if (!map[i]) continue;
            var inp = container ? container.querySelector('[data-rr-serial-slot-input="' + i + '"]') : null;
            var sn = inp ? String(inp.value || '').trim() : '';
            tags.push(sn ? ('#' + (i + 1) + ' (' + sn + ')') : ('#' + (i + 1)));
        }
        return tags;
    }

    function autoGrowOneTextarea(ta) {
        if (!ta) return;
        ta.style.height = 'auto';
        var minH = ta.hasAttribute('data-rr-serial-slot-input') ? 18 : 28;
        ta.style.height = Math.max(minH, ta.scrollHeight) + 'px';
    }

    function autoGrowRowTextareas(row) {
        if (!row) return;
        row.querySelectorAll('textarea[data-rr-autogrow]').forEach(autoGrowOneTextarea);
    }

    function parseSerialList(raw) {
        return String(raw || '')
            .split(/[\r\n,;]+/)
            .map(function (s) { return s.trim(); })
            .filter(Boolean);
    }

    function writeSerialHidden(row) {
        var hidden = row.querySelector('[data-rr-serial-hidden]');
        var container = row.querySelector('[data-rr-serial-slots]');
        if (!hidden || !container) return;
        var inputs = container.querySelectorAll('[data-rr-serial-slot-input]');
        if (!inputs.length) return;
        var vals = [];
        inputs.forEach(function (inp) {
            var v = String(inp.value || '').trim();
            if (v !== '') vals.push(v);
        });
        var joined = vals.join(', ');
        hidden.value = joined;
        container.dataset.lastSyncedVal = joined;
    }

    function syncSerialSlots(row, force) {
        var hidden = row.querySelector('[data-rr-serial-hidden]');
        var container = row.querySelector('[data-rr-serial-slots]');
        if (!hidden || !container) return;

        var rec = num(row, 'quantity');
        var ord = num(row, 'ordered_qty');
        var effectiveRec = rec !== null && rec > 0 ? rec : 1;
        if (ord !== null && ord > 0 && effectiveRec > ord) {
            effectiveRec = ord;
        }
        var qty = Math.min(Math.max(1, effectiveRec), 100);

        var mode = row.dataset.rrSerialMode || '';
        if (qty <= 1 && mode !== '') {
            mode = '';
            row.dataset.rrSerialMode = '';
        }

        var externalChanged = container.dataset.lastSyncedVal !== undefined
            && container.dataset.lastSyncedVal !== String(hidden.value || '');
        var renderKey = qty + ':' + mode;
        if (!force && !externalChanged && container.dataset.renderedKey === renderKey) {
            return;
        }

        var serials = parseSerialList(hidden.value);
        container.innerHTML = '';
        container.dataset.renderedKey = renderKey;
        container.dataset.lastSyncedVal = String(hidden.value || '');

        // Single unit
        if (qty <= 1) {
            var single = document.createElement('textarea');
            single.rows = 1;
            single.maxLength = 20;
            single.value = String(hidden.value || '').slice(0, 20);
            single.placeholder = 'SN-001';
            single.setAttribute('data-rr-serial-slot-input', '0');
            single.setAttribute('data-rr-autogrow', '');
            single.className = 'block w-full resize-none overflow-hidden break-words [overflow-wrap:anywhere] border-0 bg-transparent px-1.5 py-0 text-center font-mono text-[12px] leading-[1.35] outline-none';
            single.addEventListener('keydown', function (ev) {
                if (ev.key === 'Enter') ev.preventDefault();
            });
            single.addEventListener('input', function () {
                var clean = single.value.replace(/[\r\n]+/g, '').slice(0, 20);
                if (single.value !== clean) single.value = clean;
                hidden.value = clean.trim();
                container.dataset.lastSyncedVal = hidden.value;
                autoGrowOneTextarea(single);
                validateDuplicateSerials(paperRoot(row));
            });
            container.appendChild(single);
            autoGrowRowTextareas(row);
            return;
        }

        // Bulk / no serials OR collapsed large batch (> 10)
        var shouldCollapse = mode === 'bulk' || (qty > 10 && mode !== 'expanded');
        if (shouldCollapse) {
            var wrap = document.createElement('div');
            wrap.className = 'flex flex-col items-start gap-1 px-1.5 py-1.5 text-left';
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'inline-flex items-center gap-1 rounded border border-slate-200 bg-slate-50 px-2 py-0.5 text-[10px] font-semibold text-slate-700 transition hover:bg-slate-100';
            if (serials.length > 0) {
                btn.textContent = serials.length + ' / ' + qty + ' serials · Edit';
            } else {
                btn.textContent = mode === 'bulk'
                    ? 'No serials · Add (' + qty + ')'
                    : 'Enter per-unit serials (' + qty + ')';
            }
            btn.addEventListener('click', function () {
                row.dataset.rrSerialMode = 'expanded';
                syncSerialSlots(row, true);
                var first = container.querySelector('[data-rr-serial-slot-input]');
                if (first) first.focus();
            });
            wrap.appendChild(btn);
            container.appendChild(wrap);
            return;
        }

        // Expanded per-unit sub-rows
        var list = document.createElement('div');
        list.className = 'divide-y divide-black/25';

        for (var idx = 0; idx < qty; idx++) {
            (function (slotIndex) {
                var sub = document.createElement('div');
                sub.setAttribute('data-rr-serial-subrow', String(slotIndex));
                sub.className = 'flex min-h-[36px] items-center justify-center px-1.5 py-1';

                var inp = document.createElement('textarea');
                inp.rows = 1;
                inp.maxLength = 20;
                inp.value = (serials[slotIndex] || '').slice(0, 20);
                inp.placeholder = 'Serial no.';
                inp.setAttribute('data-rr-serial-slot-input', String(slotIndex));
                inp.setAttribute('data-rr-autogrow', '');
                inp.className = 'block w-full resize-none overflow-hidden break-words [overflow-wrap:anywhere] border-0 bg-transparent py-0 text-center font-mono text-[12px] leading-[1.35] outline-none placeholder:font-sans placeholder:text-slate-300';

                inp.addEventListener('input', function () {
                    var clean = inp.value.replace(/[\r\n]+/g, '').slice(0, 20);
                    if (inp.value !== clean) inp.value = clean;
                    writeSerialHidden(row);
                    autoGrowOneTextarea(inp);
                    validateDuplicateSerials(paperRoot(row));
                });

                inp.addEventListener('keydown', function (ev) {
                    if (ev.key === 'Enter') {
                        ev.preventDefault();
                        var next = container.querySelector('[data-rr-serial-slot-input="' + (slotIndex + 1) + '"]');
                        if (next) next.focus();
                    }
                });

                inp.addEventListener('paste', function (ev) {
                    var text = (ev.clipboardData || window.clipboardData)?.getData('text') || '';
                    if (/[\r\n,;]+/.test(text)) {
                        ev.preventDefault();
                        var pasted = parseSerialList(text);
                        var allInputs = container.querySelectorAll('[data-rr-serial-slot-input]');
                        pasted.forEach(function (val, offset) {
                            var target = allInputs[slotIndex + offset];
                            if (target) target.value = val.slice(0, 20);
                        });
                        writeSerialHidden(row);
                        autoGrowRowTextareas(row);
                        validateDuplicateSerials(paperRoot(row));
                    }
                });

                sub.appendChild(inp);
                list.appendChild(sub);
            })(idx);
        }

        container.appendChild(list);

        if (qty > 10) {
            var foot = document.createElement('div');
            foot.className = 'flex items-center justify-center border-t border-black/20 bg-slate-50/70 px-1.5 py-0.5 text-[9px] text-slate-500 print:hidden';
            var toggleBtn = document.createElement('button');
            toggleBtn.type = 'button';
            toggleBtn.className = 'font-medium text-slate-500 transition hover:text-slate-800 hover:underline';
            toggleBtn.textContent = 'Collapse';
            toggleBtn.addEventListener('click', function () {
                row.dataset.rrSerialMode = '';
                syncSerialSlots(row, true);
            });
            foot.appendChild(toggleBtn);
            container.appendChild(foot);
        }
        autoGrowRowTextareas(row);
        validateDuplicateSerials(paperRoot(row));
    }

    function paperRoot(el) {
        return el && el.closest ? el.closest('.rr-print-sheet') : null;
    }

    function photoSlots(list) {
        return Array.prototype.filter.call(list.children, function (el) {
            return el.hasAttribute && el.hasAttribute('data-rr-photo-slot');
        });
    }

    function rowLabel(row, index) {
        var articleInput = row.querySelector('[name$="[article]"]');
        var article = articleInput ? String(articleInput.value || '').trim() : '';
        if (!article) {
            var articleCell = row.querySelector('[data-rr-article-cell]') || row.querySelector('td.text-left');
            if (articleCell) {
                var text = (articleCell.childNodes[0] && articleCell.childNodes[0].textContent)
                    ? String(articleCell.childNodes[0].textContent).trim()
                    : String(articleCell.textContent || '').trim().split('\n')[0].trim();
                article = text;
            }
        }
        var ordered = num(row, 'ordered_qty');
        var received = num(row, 'quantity');
        if (ordered === null) {
            var orderedDisplay = row.querySelector('[data-rr-ordered-display]');
            if (orderedDisplay) {
                var oText = String(orderedDisplay.textContent || '').trim();
                if (oText && oText !== '—') ordered = parseInt(oText, 10);
                if (isNaN(ordered)) ordered = null;
            }
        }
        var parts = [article || ('Item ' + (index + 1))];
        if (ordered !== null) parts.push('ordered ' + ordered);
        if (received !== null) parts.push('received ' + received);
        return { article: article, label: parts.join(' · ') };
    }

    function slotHasExistingPhoto(slot) {
        if (slot.querySelector('img[src*="storage/"]')) {
            return true;
        }
        var files = slot.querySelectorAll('input[type="file"]');
        for (var i = 0; i < files.length; i++) {
            if (files[i].files && files[i].files.length > 0) {
                return true;
            }
        }
        return false;
    }

    function unitSlots(list) {
        return Array.prototype.filter.call(list.children, function (el) {
            return el.hasAttribute && el.hasAttribute('data-rr-unit-slot');
        });
    }

    function renumberPhotoSlot(slot, index) {
        slot.setAttribute('data-rr-photo-index', String(index));
        slot.querySelectorAll('[name]').forEach(function (el) {
            var name = el.getAttribute('name');
            if (!name) return;
            if (/^items\[(?:\d+|__INDEX__)\]/.test(name)) {
                el.setAttribute('name', name.replace(/^items\[(?:\d+|__INDEX__)\]/, 'items[' + index + ']'));
            }
        });
    }

    function syncUnitSlotsForLine(slot, received) {
        var section = slot.querySelector('[data-rr-unit-photos]');
        if (!section) return;
        var list = section.querySelector('[data-rr-unit-list]');
        var template = section.querySelector('template[data-rr-unit-template]');
        var empty = section.querySelector('[data-rr-unit-empty]');
        var countLabel = section.querySelector('[data-rr-unit-count-label]');
        if (!list) return;

        var n = Math.max(0, Math.min(50, received == null ? 0 : received));
        var lineIndex = slot.getAttribute('data-rr-photo-index') || '0';
        var units = unitSlots(list);

        while (template && units.length < n) {
            var next = units.length;
            var html = template.innerHTML
                .replace(/__UNIT_LABEL__/g, String(next + 1))
                .replace(/__UNIT__/g, String(next));
            var wrap = document.createElement('div');
            wrap.innerHTML = html.trim();
            var clone = wrap.firstElementChild;
            if (!clone) break;
            list.appendChild(clone);
            if (window.Alpine && typeof window.Alpine.initTree === 'function') {
                window.Alpine.initTree(clone);
            }
            units.push(clone);
        }

        while (units.length > n) {
            var last = units.pop();
            if (last) last.remove();
        }

        units.forEach(function (unitEl, u) {
            unitEl.setAttribute('data-rr-unit-index', String(u));
            unitEl.classList.remove('hidden');
            unitEl.removeAttribute('hidden');
            var titleEl = unitEl.querySelector('[data-rr-unit-title]');
            if (!titleEl) {
                titleEl = unitEl.querySelector('p');
            }
            if (titleEl) titleEl.textContent = 'Unit ' + (u + 1);
            unitEl.querySelectorAll('[name]').forEach(function (el) {
                var name = el.getAttribute('name');
                if (!name) return;
                name = name.replace(/^items\[(?:\d+|__INDEX__)\]/, 'items[' + lineIndex + ']');
                if (/\[unit_photos\]\[(?:\d+|__UNIT__)\]/.test(name)) {
                    name = name.replace(/\[unit_photos\]\[(?:\d+|__UNIT__)\]/, '[unit_photos][' + u + ']');
                }
                if (/\[clear_unit_photos\]\[(?:\d+|__UNIT__)\]/.test(name)) {
                    name = name.replace(/\[clear_unit_photos\]\[(?:\d+|__UNIT__)\]/, '[clear_unit_photos][' + u + ']');
                    el.value = String(u);
                }
                el.setAttribute('name', name);
            });
        });

        section.classList.toggle('hidden', n <= 0);
        if (n > 0) section.removeAttribute('hidden');
        else section.setAttribute('hidden', '');
        if (countLabel) {
            countLabel.textContent = n > 0
                ? (n + ' slot' + (n === 1 ? '' : 's') + ' from received qty')
                : '';
        }
        if (empty) empty.classList.toggle('hidden', n > 0);
    }

    function updatePhotoSlotVisibility(slot, article, keepVisible) {
        var show = keepVisible || !!(article && article.trim());
        slot.classList.toggle('hidden', !show);
        if (show) slot.removeAttribute('hidden');
        else slot.setAttribute('hidden', '');
    }

    function syncPhotoEmptyState(photosRoot, visibleCount) {
        if (!photosRoot) return;
        var empty = photosRoot.querySelector('[data-rr-photo-empty]');
        var none = photosRoot.querySelector('[data-rr-photo-none]');
        var editable = !!photosRoot.querySelector('template[data-rr-photo-template]');
        if (empty) empty.classList.toggle('hidden', !editable || visibleCount > 0);
        if (none) none.classList.toggle('hidden', editable || visibleCount > 0);
    }

    function syncItemPhotoSlots(paper, removedIndex) {
        if (!paper) return;
        var photosRoot = paper.querySelector('[data-rr-item-photos]');
        if (!photosRoot) return;
        var list = photosRoot.querySelector('[data-rr-photo-list]');
        var template = photosRoot.querySelector('template[data-rr-photo-template]');
        var rowsRoot = paper.querySelector('[data-doc-rows]');
        var tableRows = rowsRoot && window.docRows
            ? window.docRows.rows(rowsRoot)
            : Array.prototype.slice.call(paper.querySelectorAll('[data-rr-row]'));
        var slots = photoSlots(list);

        if (typeof removedIndex === 'number' && removedIndex >= 0 && slots[removedIndex]) {
            slots[removedIndex].remove();
            slots = photoSlots(list);
        }

        while (template && slots.length < tableRows.length) {
            var clone = template.content.firstElementChild.cloneNode(true);
            list.appendChild(clone);
            if (window.Alpine && typeof window.Alpine.initTree === 'function') {
                window.Alpine.initTree(clone);
            }
            slots.push(clone);
        }
        while (slots.length > tableRows.length) {
            var last = slots.pop();
            if (last) last.remove();
        }

        var visibleCount = 0;
        slots.forEach(function (slot, index) {
            renumberPhotoSlot(slot, index);
            var row = tableRows[index];
            var info = row ? rowLabel(row, index) : { article: '', label: 'Item ' + (index + 1) };
            var labelEl = slot.querySelector('[data-rr-photo-label]');
            if (labelEl) labelEl.textContent = info.label;
            var keep = slotHasExistingPhoto(slot);
            updatePhotoSlotVisibility(slot, info.article, keep);
            var received = row ? num(row, 'quantity') : null;
            syncUnitSlotsForLine(slot, received);
            if (!slot.classList.contains('hidden')) visibleCount += 1;
        });

        syncPhotoEmptyState(photosRoot, visibleCount);
        if (window.lucide && window.lucide.createIcons) {
            window.lucide.createIcons();
        }
    }

    var ORDERED_INPUT_CLASS = 'h-7 w-full border-0 bg-transparent text-center outline-none text-[11px]';

    function orderedCellFrom(el) {
        return el && el.closest ? el.closest('[data-rr-ordered-cell], td') : null;
    }

    window.rrLockOrderedCell = function (orderedInput) {
        if (!orderedInput) return;
        var td = orderedCellFrom(orderedInput);
        if (!td) return;
        var val = String(orderedInput.value ?? '').trim();
        if (val === '') {
            window.rrUnlockOrderedCell(orderedInput);
            return;
        }
        if (orderedInput.type === 'hidden') {
            var display = td.querySelector('[data-rr-ordered-display]');
            if (display) display.textContent = val;
            else {
                var span = document.createElement('span');
                span.setAttribute('data-rr-ordered-display', '');
                span.className = 'block text-center text-[11px] text-slate-700';
                span.textContent = val;
                td.appendChild(span);
            }
            td.classList.add('bg-slate-50/80');
            td.title = 'Ordered qty is locked from the purchase authority';
            return;
        }
        var name = orderedInput.getAttribute('name');
        var hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = name;
        hidden.value = val;
        hidden.setAttribute('data-rr-ordered-input', '');
        orderedInput.replaceWith(hidden);
        var existing = td.querySelector('[data-rr-ordered-display]');
        if (existing) {
            existing.textContent = val;
        } else {
            var label = document.createElement('span');
            label.setAttribute('data-rr-ordered-display', '');
            label.className = 'block text-center text-[11px] text-slate-700';
            label.textContent = val;
            td.appendChild(label);
        }
        td.classList.add('bg-slate-50/80');
        td.title = 'Ordered qty is locked from the purchase authority';
    };

    window.rrUnlockOrderedCell = function (orderedInput) {
        if (!orderedInput) return;
        var td = orderedCellFrom(orderedInput);
        if (!td) return;
        var name = orderedInput.getAttribute('name');
        if (orderedInput.type !== 'hidden') {
            orderedInput.value = '';
            td.classList.remove('bg-slate-50/80');
            td.removeAttribute('title');
            var displayOnly = td.querySelector('[data-rr-ordered-display]');
            if (displayOnly) displayOnly.remove();
            return;
        }
        var number = document.createElement('input');
        number.type = 'number';
        number.name = name;
        number.value = '';
        number.setAttribute('data-rr-ordered-input', '');
        number.setAttribute('min', '0');
        number.setAttribute('max', '9999999');
        number.setAttribute('step', '1');
        number.setAttribute('inputmode', 'numeric');
        number.className = ORDERED_INPUT_CLASS;
        number.onkeydown = function (event) {
            if (['e', 'E', '+', '-', '.'].includes(event.key)) event.preventDefault();
        };
        number.oninput = function () {
            if (this.value.length > 7) this.value = this.value.replace(/\D/g, '').slice(0, 7);
        };
        orderedInput.replaceWith(number);
        var display = td.querySelector('[data-rr-ordered-display]');
        if (display) display.remove();
        td.classList.remove('bg-slate-50/80');
        td.removeAttribute('title');
    };

    window.rrLockUnitCell = function (unitInput) {
        if (!unitInput) return;
        var td = unitInput.closest ? unitInput.closest('[data-rr-unit-cell], td') : null;
        if (!td) return;
        var val = String(unitInput.value ?? '').trim();
        if (val === '') {
            window.rrUnlockUnitCell(unitInput);
            return;
        }
        var picker = td.querySelector('[data-rr-unit-picker]');
        var display = td.querySelector('[data-rr-unit-display]');
        if (picker) picker.classList.add('hidden');
        if (display) {
            display.textContent = val;
            display.classList.remove('hidden');
            display.classList.add('block');
        }
        td.classList.add('bg-slate-50/80');
        td.title = 'Unit is locked from the purchase authority';
    };

    window.rrUnlockUnitCell = function (unitInput) {
        if (!unitInput) return;
        var td = unitInput.closest ? unitInput.closest('[data-rr-unit-cell], td') : null;
        if (!td) return;
        var picker = td.querySelector('[data-rr-unit-picker]');
        var display = td.querySelector('[data-rr-unit-display]');
        if (picker) picker.classList.remove('hidden');
        if (display) {
            display.classList.add('hidden');
            display.classList.remove('block');
        }
        td.classList.remove('bg-slate-50/80');
        td.removeAttribute('title');
    };

    window.rrSetHeaderSupplierLocked = function (root, locked) {
        var scope = root || document;
        var isLocked = !!locked;
        var from = scope.querySelector('[name="receiving_report_received_from"]');
        if (from) {
            from.readOnly = isLocked;
            from.classList.toggle('cursor-default', isLocked);
            from.classList.toggle('text-slate-700', isLocked);
            if (isLocked) {
                from.title = 'Locked to the approved ATP/RFC supplier (editable for Cash Advance only)';
            } else {
                from.removeAttribute('title');
            }
        }
        var addr = scope.querySelector('[name="receiving_report_supplier_address_override"]');
        if (addr) {
            var lockAddr = isLocked && String(addr.value || '').trim() !== '';
            addr.readOnly = lockAddr;
            addr.classList.toggle('cursor-default', lockAddr);
            addr.classList.toggle('text-slate-700', lockAddr);
            if (lockAddr) {
                addr.title = 'Locked to the approved ATP/RFC supplier address (editable for Cash Advance only)';
            } else {
                addr.removeAttribute('title');
            }
        }
    };

    window.rrApplyProcurementFieldLocks = function (root, mode) {
        var scope = root || document;
        var isDirect = mode === 'direct';
        var isCa = mode === 'cash_advance';
        var isLinked = isDirect || isCa;

        scope.querySelectorAll('[data-rr-rows-editor-wrap]').forEach(function (el) {
            el.classList.toggle('hidden', isLinked);
        });

        scope.querySelectorAll('[data-rr-row]').forEach(function (row) {
            var unitInput = Array.from(row.querySelectorAll('input')).find(function (el) {
                return String(el.getAttribute('name') || '').endsWith('[unit]');
            });
            if (unitInput) {
                var hasUnit = String(unitInput.value || '').trim() !== '';
                if (isDirect && hasUnit && window.rrLockUnitCell) {
                    window.rrLockUnitCell(unitInput);
                } else if (window.rrUnlockUnitCell) {
                    window.rrUnlockUnitCell(unitInput);
                }
            }

            var articleEl = row.querySelector('[name$="[article]"]');
            var articleTd = row.querySelector('[data-rr-article-cell]');
            if (articleEl) {
                var lockArticle = isLinked && String(articleEl.value || '').trim() !== '';
                articleEl.readOnly = lockArticle;
                articleEl.classList.toggle('cursor-default', lockArticle);
                articleEl.classList.toggle('text-slate-700', lockArticle);
                if (articleTd) {
                    articleTd.classList.toggle('bg-slate-50/80', lockArticle);
                    if (lockArticle) articleTd.title = 'Item is locked from the purchase authority';
                    else articleTd.removeAttribute('title');
                }
            }

            var brandEl = row.querySelector('[name$="[brand]"]');
            var brandTd = row.querySelector('[data-rr-brand-cell]');
            if (brandEl) {
                var lockBrand = isDirect;
                brandEl.readOnly = lockBrand;
                brandEl.classList.toggle('cursor-default', lockBrand);
                brandEl.classList.toggle('text-slate-700', lockBrand);
                if (brandTd) {
                    brandTd.classList.toggle('bg-slate-50/80', lockBrand);
                    if (lockBrand) brandTd.title = 'Brand is locked from the purchase authority (editable for Cash Advance only)';
                    else brandTd.removeAttribute('title');
                }
            }

            var priceEl = row.querySelector('[name$="[unit_price]"]');
            var priceTd = row.querySelector('[data-rr-unit-price-cell]') || (priceEl ? priceEl.closest('td') : null);
            if (priceEl) {
                var lockPrice = isDirect;
                priceEl.readOnly = lockPrice;
                priceEl.classList.toggle('cursor-default', lockPrice);
                priceEl.classList.toggle('text-slate-700', lockPrice);
                if (priceTd) {
                    priceTd.classList.toggle('bg-slate-50/80', lockPrice);
                    if (lockPrice) priceTd.title = 'Unit cost is locked from the purchase authority (editable for Cash Advance only)';
                    else priceTd.removeAttribute('title');
                }
            }
        });
    };

    window.rrSetSupplierEditable = function (root, editable) {
        var scope = root || document;
        var canEdit = !!editable;
        var sheets = [];
        if (scope.classList && scope.classList.contains('rr-print-sheet')) {
            sheets.push(scope);
        } else if (scope.querySelectorAll) {
            scope.querySelectorAll('.rr-print-sheet').forEach(function (s) { sheets.push(s); });
        }
        sheets.forEach(function (s) { s.dataset.rrSupplierVisible = canEdit ? '1' : '0'; });

        scope.querySelectorAll('[data-rr-supplier-col]').forEach(function (el) {
            el.classList.toggle('hidden', !canEdit);
        });

        scope.querySelectorAll('[data-rr-supplier-cell]').forEach(function (td) {
            var sel = td.querySelector('[data-rr-supplier-select]');
            var hidden = td.querySelector('[data-rr-supplier-hidden]');
            var display = td.querySelector('[data-rr-supplier-display]');
            var nameInput = td.querySelector('[name$="[supplier_name]"]');
            var selectedOpt = sel && sel.selectedIndex >= 0 ? sel.options[sel.selectedIndex] : null;
            var label = (selectedOpt && selectedOpt.dataset && selectedOpt.dataset.name)
                ? selectedOpt.dataset.name
                : (nameInput ? String(nameInput.value || '').trim() : '');
            if (hidden && sel) hidden.value = sel.value || '';
            if (nameInput && label) nameInput.value = label;
            if (display) display.textContent = label || '—';

            if (canEdit) {
                if (sel) { sel.disabled = false; sel.classList.remove('hidden'); }
                if (hidden) hidden.disabled = true;
                if (display) { display.classList.add('hidden'); display.classList.remove('block'); }
                td.classList.remove('bg-slate-50/80');
                td.removeAttribute('title');
            } else {
                if (sel) { sel.disabled = true; sel.classList.add('hidden'); }
                if (hidden) hidden.disabled = false;
                if (display) { display.classList.remove('hidden'); display.classList.add('block'); }
                td.classList.add('bg-slate-50/80');
                td.title = 'Supplier is locked (editable for Cash Advance only)';
            }
        });
    };

    window.rrRefreshConditions = function (root) {
        var scope = root || document;
        scope.querySelectorAll('[data-rr-row]').forEach(refreshRow);
        if (root && root.querySelectorAll) {
            root.querySelectorAll('.rr-print-sheet').forEach(function (sheet) {
                syncItemPhotoSlots(sheet);
            });
            if (root.classList && root.classList.contains('rr-print-sheet')) {
                syncItemPhotoSlots(root);
            } else {
                var sheet = paperRoot(root);
                if (sheet) syncItemPhotoSlots(sheet);
            }
        } else {
            document.querySelectorAll('.rr-print-sheet').forEach(function (sheet) {
                syncItemPhotoSlots(sheet);
            });
        }
    };

    window.rrSyncItemPhotos = function (root) {
        if (!root) {
            document.querySelectorAll('.rr-print-sheet').forEach(function (sheet) {
                syncItemPhotoSlots(sheet);
            });
            return;
        }
        var sheet = root.classList && root.classList.contains('rr-print-sheet') ? root : paperRoot(root);
        if (sheet) syncItemPhotoSlots(sheet);
    };

    function normalizeBlankReceived(row) {
        if (!row) return;
        var qtyInput = row.querySelector('input[name$="[quantity]"]');
        if (!qtyInput || String(qtyInput.value).trim() !== '') return;
        var ordered = num(row, 'ordered_qty');
        var article = row.querySelector('[name$="[article]"]');
        var hasItem = ordered !== null || (article && article.value.trim() !== '');
        if (!hasItem) return;
        qtyInput.value = '0';
        refreshRow(row);
        syncItemPhotoSlots(paperRoot(row));
    }

    var photoSyncTimer = null;
    document.addEventListener('input', function (event) {
        var target = event.target;
        var row = target && target.closest && target.closest('[data-rr-row]');
        if (!row) return;

        // Fast path: serial / brand / unit slot inputs handle their own lightweight sync
        if (
            target.hasAttribute('data-rr-serial-slot-input')
            || target.hasAttribute('data-rr-brand-slot-input')
            || target.hasAttribute('data-rr-unit-slot-input')
        ) {
            return;
        }

        // Fast path: single textareas (Item / Brand) — resize only this textarea & debounce photo labels
        if (target.matches && target.matches('textarea[data-rr-autogrow]')) {
            autoGrowOneTextarea(target);
            var sheet = paperRoot(row);
            if (sheet) {
                clearTimeout(photoSyncTimer);
                photoSyncTimer = setTimeout(function () { syncItemPhotoSlots(sheet); }, 180);
            }
            return;
        }

        // Quantity / numeric fields trigger full row condition & slot sync
        refreshRow(row);
        var sheet2 = paperRoot(row);
        if (sheet2) {
            clearTimeout(photoSyncTimer);
            photoSyncTimer = setTimeout(function () { syncItemPhotoSlots(sheet2); }, 180);
        }
    });

    document.addEventListener('focusout', function (event) {
        var target = event.target;
        if (!target || !target.matches || !target.matches('input[name$="[quantity]"]')) return;
        normalizeBlankReceived(target.closest('[data-rr-row]'));
    });

    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form || !form.querySelectorAll) return;
        form.querySelectorAll('[data-rr-row]').forEach(normalizeBlankReceived);
        var sheet = form.querySelector('.rr-print-sheet');
        var dupes = validateDuplicateSerials(sheet);
        if (dupes.length > 0) {
            event.preventDefault();
            event.stopImmediatePropagation();
            var msg = 'Duplicate serial number' + (dupes.length > 1 ? 's' : '') + ' found: ' + dupes.join(', ') + '. Each unit must have a unique serial number.';
            if (typeof paayoSwal === 'function') {
                paayoSwal({ tone: 'warning', title: 'Duplicate serial number', text: msg });
            } else {
                alert(msg);
            }
        }
    }, true);

    document.addEventListener('click', function (event) {
        var hit = event.target.closest && event.target.closest('[data-doc-row-remove]');
        if (!hit) return;
        var root = hit.closest('[data-doc-rows]');
        var row = hit.closest('[data-doc-row]');
        if (!root || !row || !paperRoot(root)) return;
        if (row.nextElementSibling && row.nextElementSibling.hasAttribute('data-rr-missing-row')) {
            row.nextElementSibling.remove();
        }
        pendingPhotoRemoveIndex = window.docRows ? window.docRows.rows(root).indexOf(row) : -1;
    }, true);

    document.addEventListener('doc-rows:change', function (event) {
        var root = event.target;
        if (!root || !root.closest) return;
        var sheet = paperRoot(root);
        if (!sheet) return;
        syncItemPhotoSlots(sheet, pendingPhotoRemoveIndex);
        pendingPhotoRemoveIndex = null;
        root.querySelectorAll('[data-rr-row]').forEach(refreshRow);
        if (typeof sheet.dataset.rrSupplierVisible !== 'undefined' && window.rrSetSupplierEditable) {
            window.rrSetSupplierEditable(sheet, sheet.dataset.rrSupplierVisible === '1');
        }
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { window.rrRefreshConditions(); });
    } else {
        window.rrRefreshConditions();
    }
})();
</script>
@endPushOnce
