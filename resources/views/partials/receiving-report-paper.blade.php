@php
    $editable = $editable ?? false;
    $secondCountEditable = (bool) ($secondCountEditable ?? false);
    $secondCountRowAttr = $secondCountRowAttr ?? 'data-single-inspect-row';
    $allowMultiSupplier = $allowMultiSupplier ?? false;
    $suppliers = $suppliers ?? collect();
    $rrBrandNames = $editable
        ? (\Illuminate\Support\Facades\Schema::hasTable('brands_table')
            ? \Illuminate\Support\Facades\DB::table('brands_table')
                ->where('brand_status', 'Active')
                ->orderByRaw('LOWER(brand_name) ASC')
                ->pluck('brand_name')
                ->map(fn ($b) => trim((string) $b))
                ->filter()
                ->values()
                ->all()
            : [])
        : [];
    $signSecondCount = $signSecondCount ?? false;
    $showItemPhotos = $showItemPhotos ?? true;
    $hideInlineRemarks = $hideInlineRemarks ?? false;
    $rr = $rr ?? null;
    $isPettyCashRr = ! empty($rr?->receiving_report_petty_cash_id);
    $isReimbursementRr = $isPettyCashRr && strtolower((string) ($rr->petty_cash_type ?? '')) === 'reimbursement';
    $paymentPath = $paymentPath
        ?? ($rr->authority_purchase_payment_path ?? null)
        ?? ($rr->request_check_funding_type ?? null);
    $paymentPath = \App\Support\ProcurementPaymentPath::normalize(is_string($paymentPath) ? $paymentPath : null);
    if ($isPettyCashRr && ! $paymentPath) {
        $paymentPath = \App\Support\ProcurementPaymentPath::CASH_ADVANCE;
    }
    $isCashAdvanceRr = $isPettyCashRr || \App\Support\ProcurementPaymentPath::requiresLiquidation($paymentPath);
    $fundingTypeLabel = $fundingTypeLabel
        ?? ($isPettyCashRr
            ? \App\Support\PettyCashWorkflowSync::labelForType($rr->petty_cash_type ?? null)
            : ($paymentPath ? \App\Support\ProcurementPaymentPath::label($paymentPath) : null));
    $showOrCardExplicit = $showOrCard ?? null;
    $orAttachmentName = $rr?->receiving_report_or_attachment_name ?? null;
    $orAttachmentPath = $rr?->receiving_report_or_attachment_path ?? null;
    $orAttachmentList = [];
    $rawOrAttsJson = $rr?->receiving_report_or_attachments ?? null;
    if (is_string($rawOrAttsJson) && trim($rawOrAttsJson) !== '') {
        $decodedOrAtts = json_decode($rawOrAttsJson, true);
        if (is_array($decodedOrAtts)) {
            foreach ($decodedOrAtts as $idx => $item) {
                if (is_array($item) && filled($item['path'] ?? null)) {
                    $p = (string) $item['path'];
                    $n = (string) ($item['name'] ?? basename($p));
                    $m = (string) ($item['mime'] ?? '');
                    $orAttachmentList[] = [
                        'key' => 'saved-'.$idx.'-'.md5($p),
                        'path' => $p,
                        'name' => $n,
                        'url' => asset('storage/'.$p),
                        'isImage' => str_starts_with($m, 'image/') || (bool) preg_match('/\.(jpe?g|png|webp|gif|bmp)$/i', $n ?: $p),
                        'locked' => (bool) ($item['locked'] ?? $isReimbursementRr),
                        'pcId' => '',
                    ];
                }
            }
        }
    }
    if ($orAttachmentList === [] && filled($orAttachmentPath)) {
        $p = (string) $orAttachmentPath;
        $n = (string) ($orAttachmentName ?: basename($p));
        $orAttachmentList[] = [
            'key' => 'saved-0-'.md5($p),
            'path' => $p,
            'name' => $n,
            'url' => asset('storage/'.$p),
            'isImage' => (bool) preg_match('/\.(jpe?g|png|webp|gif|bmp)$/i', $n ?: $p),
            'locked' => (bool) $isReimbursementRr,
            'pcId' => '',
        ];
    }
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
    $orAttachmentList = [];
    $rawOrAttsJson = $rr?->receiving_report_or_attachments ?? null;
    if (is_string($rawOrAttsJson) && trim($rawOrAttsJson) !== '') {
        $decodedOrAtts = json_decode($rawOrAttsJson, true);
        if (is_array($decodedOrAtts)) {
            foreach ($decodedOrAtts as $idx => $item) {
                if (is_array($item) && filled($item['path'] ?? null)) {
                    $p = (string) $item['path'];
                    $n = (string) ($item['name'] ?? basename($p));
                    $m = (string) ($item['mime'] ?? '');
                    $orAttachmentList[] = [
                        'key' => 'saved-'.$idx.'-'.md5($p),
                        'path' => $p,
                        'name' => $n,
                        'url' => asset('storage/'.$p),
                        'isImage' => str_starts_with($m, 'image/') || (bool) preg_match('/\.(jpe?g|png|webp|gif|bmp)$/i', $n ?: $p),
                        'locked' => (bool) ($item['locked'] ?? $isReimbursementRr),
                        'pcId' => '',
                    ];
                }
            }
        }
    }
    if ($orAttachmentList === [] && filled($orAttachmentPath)) {
        $p = (string) $orAttachmentPath;
        $n = (string) ($orAttachmentName ?: basename($p));
        $orAttachmentList[] = [
            'key' => 'saved-0-'.md5($p),
            'path' => $p,
            'name' => $n,
            'url' => asset('storage/'.$p),
            'isImage' => (bool) preg_match('/\.(jpe?g|png|webp|gif|bmp)$/i', $n ?: $p),
            'locked' => (bool) $isReimbursementRr,
            'pcId' => '',
        ];
    }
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
    @if($secondCountEditable) data-sc-sheet="{{ (int) ($rr?->receiving_report_id ?? 0) }}" @endif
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
                    <div class="relative flex flex-1 items-end border-b border-black">
                        <input
                            type="text"
                            name="receiving_report_received_from"
                            value="{{ $fromValue }}"
                            maxlength="{{ \App\Support\InputLimits::NAME }}"
                            @if($rrHeaderSupplierLocked) readonly title="Locked to the approved ATP/RFC supplier (editable for Cash Advance / Petty Cash only)" @endif
                            onclick="if (!this.readOnly) { window.rrOpenHeaderSupplierPicker && window.rrOpenHeaderSupplierPicker(this); }"
                            class="h-7 min-w-0 flex-1 border-0 bg-transparent outline-none {{ $rrHeaderSupplierLocked ? 'cursor-default text-slate-700' : '' }}"
                        >
                        <button
                            type="button"
                            data-rr-header-supplier-btn
                            onclick="window.rrOpenHeaderSupplierPicker && window.rrOpenHeaderSupplierPicker(this)"
                            title="Select or add supplier"
                            class="{{ $rrHeaderSupplierLocked ? 'hidden' : 'inline-flex' }} h-7 w-6 shrink-0 items-center justify-center text-slate-400 transition hover:text-[#0025cc]"
                        >
                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m6 9 6 6 6-6"/></svg>
                        </button>
                    </div>
                @else
                    <span class="h-7 min-w-0 flex-1 overflow-hidden whitespace-nowrap border-b border-black leading-7">{{ $fromValue }}</span>
                @endif
            </div>
            @if($editable)
                <p data-rr-err="received_from" class="!mt-1 hidden text-[11px] font-medium text-rose-600"></p>
            @endif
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
                <span class="shrink-0">Refer Invoice No.:</span>
                @if($editable)
                    <input type="text" name="receiving_report_invoice_no" value="{{ $invoiceValue }}" placeholder="e.g. SI-2026-00142" maxlength="{{ \App\Support\InputLimits::DOC_REF_NO }}" pattern="[A-Za-z0-9\/\-]*" title="Letters, numbers, - and / only · max {{ \App\Support\InputLimits::DOC_REF_NO }}" oninput="this.value = this.value.replace(/[^A-Za-z0-9\/\-]/g, '').slice(0, {{ \App\Support\InputLimits::DOC_REF_NO }});" class="h-7 flex-1 border-0 border-b border-black bg-transparent outline-none placeholder:text-xs placeholder:text-slate-400" autocomplete="off">
                @elseif($secondCountEditable && trim((string) $invoiceValue) === '' && !empty($rr?->receiving_report_id))
                    <input type="text" name="sc_invoice_no[{{ (int) $rr->receiving_report_id }}]" value="" placeholder="e.g. SI-2026-00142" maxlength="{{ \App\Support\InputLimits::DOC_REF_NO }}" pattern="[A-Za-z0-9\/\-]*" title="Letters, numbers, - and / only · max {{ \App\Support\InputLimits::DOC_REF_NO }}" oninput="this.value = this.value.replace(/[^A-Za-z0-9\/\-]/g, '').slice(0, {{ \App\Support\InputLimits::DOC_REF_NO }});" class="h-7 flex-1 border-0 border-b border-black bg-transparent outline-none placeholder:text-xs placeholder:text-slate-400" autocomplete="off">
                @else
                    <span class="flex-1 border-b border-black">{{ $invoiceValue }}</span>
                @endif
            </div>
            <div class="flex items-end gap-2">
                <span class="shrink-0">D.R. No.:</span>
                @if($editable)
                    <input type="text" name="receiving_report_dr_no" value="{{ $drValue }}" placeholder="e.g. DR-2026-00089" maxlength="{{ \App\Support\InputLimits::DOC_REF_NO }}" pattern="[A-Za-z0-9\/\-]*" title="Letters, numbers, - and / only · max {{ \App\Support\InputLimits::DOC_REF_NO }}" oninput="this.value = this.value.replace(/[^A-Za-z0-9\/\-]/g, '').slice(0, {{ \App\Support\InputLimits::DOC_REF_NO }});" class="h-7 flex-1 border-0 border-b border-black bg-transparent outline-none placeholder:text-xs placeholder:text-slate-400" autocomplete="off">
                @elseif($secondCountEditable && trim((string) $drValue) === '' && !empty($rr?->receiving_report_id))
                    <input type="text" name="sc_dr_no[{{ (int) $rr->receiving_report_id }}]" value="" placeholder="e.g. DR-2026-00089" maxlength="{{ \App\Support\InputLimits::DOC_REF_NO }}" pattern="[A-Za-z0-9\/\-]*" title="Letters, numbers, - and / only · max {{ \App\Support\InputLimits::DOC_REF_NO }}" oninput="this.value = this.value.replace(/[^A-Za-z0-9\/\-]/g, '').slice(0, {{ \App\Support\InputLimits::DOC_REF_NO }});" class="h-7 flex-1 border-0 border-b border-black bg-transparent outline-none placeholder:text-xs placeholder:text-slate-400" autocomplete="off">
                @else
                    <span class="flex-1 border-b border-black">{{ $drValue }}</span>
                @endif
            </div>
            @if($editable)
                <p class="!mt-1 text-[10px] text-slate-400">Enter Refer Invoice No., D.R. No., or both. <span class="text-rose-600">*</span></p>
                <p data-rr-err="doc_ref" class="!mt-0.5 hidden text-[11px] font-medium text-rose-600"></p>
            @endif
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
            :data-rr-or-attached="orFiles.length > 0 ? '1' : '0'"
            x-data="{
                orOpen: true,
                orNo: @js((string) $orNumberValue),
                checkAmt: {{ $checkAmountValue !== '' && $checkAmountValue !== null ? (float) $checkAmountValue : 'null' }},
                orAmt: {{ $orAmountValue !== '' && $orAmountValue !== null ? (float) $orAmountValue : 'null' }},
                orFiles: @js($orAttachmentList),
                orMaxFiles: 10,
                orPreviewName: '',
                orPreviewUrl: '',
                orLightboxOpen: false,
                pcOrLocked: @js($isReimbursementRr),
                pcOrNoLocked: @js($isReimbursementRr && filled($orNumberValue)),
                pcOrAmtLocked: @js($isReimbursementRr && $orAmountValue !== '' && $orAmountValue !== null),
                detectIsImage(file, name, mime) {
                    if (file && file.type && file.type.startsWith('image/')) return true;
                    if (mime && String(mime).startsWith('image/')) return true;
                    return /\.(jpe?g|png|webp|gif|bmp)$/i.test(String(name || ''));
                },
                syncFileInput() {
                    if (!this.$refs.orAttachment) return;
                    if (typeof DataTransfer !== 'undefined') {
                        try {
                            const dt = new DataTransfer();
                            this.orFiles.forEach((item) => {
                                if (item && item.file) dt.items.add(item.file);
                            });
                            this.$refs.orAttachment.files = dt.files;
                            return;
                        } catch (e) {}
                    }
                    if (!this.orFiles.some((item) => item && item.file)) {
                        this.$refs.orAttachment.value = '';
                    }
                },
                addOrFiles(fileList) {
                    if (!fileList || !fileList.length) return;
                    const incoming = Array.from(fileList);
                    for (const f of incoming) {
                        if (!f) continue;
                        if (this.orFiles.length >= this.orMaxFiles) break;
                        const objUrl = URL.createObjectURL(f);
                        this.orFiles.push({
                            key: 'new-' + Date.now() + '-' + Math.random().toString(36).slice(2, 8),
                            path: '',
                            name: f.name || 'Official Receipt',
                            url: objUrl,
                            isImage: this.detectIsImage(f, f.name, f.type),
                            locked: false,
                            pcId: '',
                            file: f,
                            objectUrl: objUrl,
                        });
                    }
                    this.syncFileInput();
                    this.$nextTick(() => window.lucide && window.lucide.createIcons());
                },
                removeOrFile(idx) {
                    const item = this.orFiles[idx];
                    if (!item || (this.pcOrLocked && item.locked)) return;
                    if (item.objectUrl) {
                        try { URL.revokeObjectURL(item.objectUrl); } catch (e) {}
                    }
                    this.orFiles.splice(idx, 1);
                    this.syncFileInput();
                    this.$nextTick(() => window.lucide && window.lucide.createIcons());
                },
                applyOrFile(f) {
                    this.orFiles.forEach((item) => {
                        if (item && item.objectUrl) {
                            try { URL.revokeObjectURL(item.objectUrl); } catch (e) {}
                        }
                    });
                    this.orFiles = [];
                    if (f) {
                        this.addOrFiles([f]);
                    } else {
                        this.syncFileInput();
                    }
                },
                applyPrefilledOrList(list) {
                    // Remove any previously prefilled reimbursement files
                    this.orFiles = this.orFiles.filter((item) => !item.pcId);
                    if (Array.isArray(list) && list.length) {
                        const existingKeys = new Set(this.orFiles.map((item) => item.key));
                        const toPrepend = [];
                        for (const att of list) {
                            if (!att || !att.url || !att.name) continue;
                            const key = 'pc-' + String(att.id || att.url);
                            if (existingKeys.has(key)) continue;
                            toPrepend.push({
                                key,
                                path: '',
                                name: String(att.name),
                                url: String(att.url),
                                isImage: this.detectIsImage(null, att.name, att.mime),
                                locked: Boolean(att.locked !== false),
                                pcId: att.id ? String(att.id) : 'pc',
                                file: null,
                                objectUrl: '',
                            });
                        }
                        this.orFiles = [...toPrepend, ...this.orFiles].slice(0, this.orMaxFiles);
                    }
                    this.syncFileInput();
                    this.$nextTick(() => window.lucide && window.lucide.createIcons());
                },
                onOrPick(e) {
                    const files = e.target.files;
                    if (files && files.length) {
                        this.addOrFiles(files);
                    }
                },
                openOrPreview(item) {
                    if (!item || !item.url) return;
                    if (item.isImage) {
                        this.orPreviewName = item.name || 'Official Receipt';
                        this.orPreviewUrl = item.url;
                        this.orLightboxOpen = true;
                    } else {
                        window.open(item.url, '_blank', 'noopener,noreferrer');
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
                window.addEventListener('rr-or-auto-amount', (e) => {
                    if (e.detail && e.detail.sheet && !$el.closest('.rr-print-sheet')?.isSameNode(e.detail.sheet)) return;
                    orAmt = limitMoney(e.detail?.amount ?? null);
                });
                window.addEventListener('rr-or-sync', (e) => {
                    if (!$el.closest('[x-ref=createForm]') && !$el.closest('form')?.querySelector('#batchOrFilesHost')) return;
                    applyOrFile(e.detail?.file || null);
                    orNo = String(e.detail?.orNo ?? '');
                    orAmt = limitMoney(e.detail?.orAmt ?? null);
                });
                window.addEventListener('rr-or-prefill', (e) => {
                    if (!$el.closest('[x-ref=createForm]')) return;
                    pcOrLocked = Boolean(e.detail?.locked);
                    if (e.detail && Object.prototype.hasOwnProperty.call(e.detail, 'orNumber')) {
                        orNo = String(e.detail.orNumber || '');
                        pcOrNoLocked = pcOrLocked && Boolean(orNo.trim());
                    } else {
                        pcOrNoLocked = false;
                    }
                    if (e.detail && Object.prototype.hasOwnProperty.call(e.detail, 'orAmount')) {
                        const nextAmt = limitMoney(e.detail.orAmount);
                        orAmt = nextAmt;
                        pcOrAmtLocked = pcOrLocked && nextAmt !== null;
                        const amtInput = $el.querySelector('input[name=receiving_report_or_amount]');
                        if (amtInput) {
                            amtInput.value = nextAmt !== null
                                ? Number(nextAmt).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })
                                : '';
                        }
                    } else {
                        pcOrAmtLocked = false;
                    }
                    const incomingList = Array.isArray(e.detail?.attachments)
                        ? e.detail.attachments
                        : (e.detail?.attachment ? [e.detail.attachment] : []);
                    applyPrefilledOrList(incomingList);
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
                            x-on:input="if (!pcOrNoLocked) orNo = $event.target.value"
                            :readonly="pcOrNoLocked"
                            :class="pcOrNoLocked ? 'border-slate-200 bg-slate-100 text-slate-700 cursor-not-allowed' : 'border-slate-300 bg-white'"
                            maxlength="{{ \App\Support\InputLimits::DOC_REF_NO }}"
                            pattern="[A-Za-z0-9\/\-]*"
                            title="Letters, numbers, - and / only · max {{ \App\Support\InputLimits::DOC_REF_NO }}"
                            oninput="if (!this.readOnly) this.value = this.value.replace(/[^A-Za-z0-9\/\-]/g, '').slice(0, {{ \App\Support\InputLimits::DOC_REF_NO }});"
                            class="mt-1 h-8 w-full rounded border px-2 text-sm"
                            placeholder="Official Receipt number"
                            autocomplete="off"
                            @if($orCardAlpine) :disabled="!({{ $orCardAlpine }})" @endif
                        >
                        <p x-show="pcOrNoLocked" x-cloak class="mt-0.5 text-[10px] text-slate-400">Verified from Reimbursement — not editable</p>
                        <p data-rr-err="or_number" class="mt-1 hidden text-[11px] font-medium text-rose-600"></p>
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
                            x-on:input="if (!pcOrAmtLocked) setOr($event)"
                            :readonly="pcOrAmtLocked"
                            :class="pcOrAmtLocked ? 'border-slate-200 bg-slate-100 text-slate-700 cursor-not-allowed' : 'border-slate-300 bg-white'"
                            :style="isOverFunds() ? 'border-color:#dc2626;background:#fef2f2;color:#b91c1c;box-shadow:0 0 0 1px #dc2626;' : ''"
                            class="mt-1 h-8 w-full shrink-0 rounded border px-2 text-sm tabular-nums transition"
                            placeholder="0.00"
                            autocomplete="off"
                            @if($orCardAlpine) :disabled="!({{ $orCardAlpine }})" @endif
                        >
                        <p x-show="pcOrAmtLocked" x-cloak class="mt-0.5 text-[10px] text-slate-400">Verified from Reimbursement — not editable</p>
                        <p
                            x-show="isOverFunds()"
                            x-cloak
                            class="mt-1 text-[11px] font-medium"
                            style="color:#dc2626;"
                            x-text="'Exceeds funds amount by ' + fmt(overFundsAmt())"
                        ></p>
                        <p data-rr-err="or_amount" class="mt-1 hidden text-[11px] font-medium text-rose-600"></p>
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
                        <p class="truncate text-[11px] text-slate-500">Required to submit · PDF, JPG, PNG, DOC, XLSX · max 10MB</p>
                        <p data-rr-err="or_file" class="mt-1 hidden text-[11px] font-medium text-rose-600"></p>
                    </div>
                </div>
                <div x-show="!({{ $orCardAlpine }})" x-cloak class="flex flex-wrap items-center justify-between gap-2 px-3 py-2.5">
                    <div class="flex min-w-0 items-center gap-2">
                        <i data-lucide="receipt" class="h-4 w-4 shrink-0 text-slate-500"></i>
                        <span class="text-[11px] font-semibold uppercase tracking-wide text-slate-700">Official Receipt @if($editable)<span class="text-red-500">*</span>@endif</span>
                        <span class="text-[11px] text-slate-500">Required to submit · PDF, JPG, PNG, DOC, XLSX · max 10MB</span>
                    </div>
                    @if($editable)
                        <div class="flex flex-wrap items-center gap-1.5">
                            <template x-for="(item, idx) in orFiles" :key="item.key">
                                <div class="flex items-center gap-2 rounded-md border border-slate-200 bg-white px-2.5 py-1 text-xs">
                                    <button
                                        type="button"
                                        x-on:click="openOrPreview(item)"
                                        class="inline-flex max-w-[200px] items-center gap-1.5 truncate font-semibold text-[#0025cc] hover:underline"
                                        :title="item.isImage ? 'Click to preview image' : 'Click to open file in new tab'"
                                    >
                                        <span class="truncate" x-text="item.name"></span>
                                    </button>
                                    <button type="button" x-show="!(pcOrLocked && item.locked)" class="rounded-md px-1.5 py-0.5 text-[11px] font-medium text-slate-400 transition hover:bg-rose-50 hover:text-rose-600 focus-visible:bg-rose-50 focus-visible:text-rose-600 focus-visible:outline-none active:bg-rose-100 active:text-rose-700" x-on:click="removeOrFile(idx)">Remove</button>
                                </div>
                            </template>
                            <button
                                type="button"
                                x-show="orFiles.length < orMaxFiles"
                                x-on:click="$refs.orAttachment && $refs.orAttachment.click()"
                                class="rounded-md border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-700 transition hover:bg-slate-100"
                                x-text="orFiles.length ? '+ Add file' : 'Attach OR'"
                            ></button>
                        </div>
                        <p data-rr-err="or_file" class="mt-1 hidden w-full text-[11px] font-medium text-rose-600"></p>
                    @endif
                </div>
            @elseif($isCashAdvanceRr)
                <div class="flex items-center justify-between gap-3 px-3.5 py-2.5">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-slate-950">
                            OR photo / attachment
                            @if($editable)<span class="text-red-500">*</span>@endif
                        </p>
                        <p class="truncate text-[11px] text-slate-500">Required to submit · PDF, JPG, PNG, DOC, XLSX · max 10MB</p>
                    </div>
                </div>
            @else
                <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-2.5">
                    <div class="flex min-w-0 items-center gap-2">
                        <i data-lucide="receipt" class="h-4 w-4 shrink-0 text-slate-500"></i>
                        <span class="text-[11px] font-semibold uppercase tracking-wide text-slate-700">Official Receipt @if($editable)<span class="text-red-500">*</span>@endif</span>
                        @if($editable)
                            <span class="text-[11px] text-slate-500">Required to submit · PDF, JPG, PNG, DOC, XLSX · max 10MB</span>
                        @endif
                    </div>
                    @if($editable)
                        <div class="flex flex-wrap items-center gap-1.5">
                            <template x-for="(item, idx) in orFiles" :key="item.key">
                                <div class="flex items-center gap-2 rounded-md border border-slate-200 bg-white px-2.5 py-1 text-xs">
                                    <button
                                        type="button"
                                        x-on:click="openOrPreview(item)"
                                        class="inline-flex max-w-[200px] items-center gap-1.5 truncate font-semibold text-[#0025cc] hover:underline"
                                        :title="item.isImage ? 'Click to preview image' : 'Click to open file in new tab'"
                                    >
                                        <span class="truncate" x-text="item.name"></span>
                                    </button>
                                    <button type="button" x-show="!(pcOrLocked && item.locked)" class="rounded-md px-1.5 py-0.5 text-[11px] font-medium text-slate-400 transition hover:bg-rose-50 hover:text-rose-600 focus-visible:bg-rose-50 focus-visible:text-rose-600 focus-visible:outline-none active:bg-rose-100 active:text-rose-700" x-on:click="removeOrFile(idx)">Remove</button>
                                </div>
                            </template>
                            <button
                                type="button"
                                x-show="orFiles.length < orMaxFiles"
                                x-on:click="$refs.orAttachment && $refs.orAttachment.click()"
                                class="rounded-md border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-700 transition hover:bg-slate-100"
                                x-text="orFiles.length ? '+ Add file' : 'Attach OR'"
                            ></button>
                        </div>
                        <p data-rr-err="or_file" class="mt-1 hidden w-full text-[11px] font-medium text-rose-600"></p>
                    @elseif(count($orAttachmentList) > 0)
                        <div class="flex flex-wrap items-center gap-1.5">
                            @foreach($orAttachmentList as $roAtt)
                                <a
                                    href="{{ $roAtt['url'] }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    title="Review Official Receipt"
                                    onclick="if (window.reviewRrFile) { event.preventDefault(); event.stopPropagation(); window.reviewRrFile(@js($roAtt['url']), @js($roAtt['name'])); }"
                                    class="inline-flex items-center gap-1.5 rounded-md border border-slate-200 bg-white px-2.5 py-1 text-xs font-semibold text-[#0025cc] transition hover:bg-slate-100"
                                >
                                    <i data-lucide="file-image" class="h-3.5 w-3.5"></i>
                                    <span class="max-w-[220px] truncate">{{ $roAtt['name'] }}</span>
                                    <span class="text-[11px] text-slate-400">· View OR</span>
                                </a>
                            @endforeach
                        </div>
                    @else
                        <span class="text-[11px] text-slate-400">No OR attached</span>
                    @endif
                </div>
            @endif

            {{-- Multi-file input + Cash Advance dropzone body --}}
            @if($editable)
                <input type="hidden" name="kept_or_attachments_present" value="1">
                <template x-for="item in orFiles.filter(f => f && f.path)" :key="'kept-' + item.key">
                    <input type="hidden" name="kept_or_attachments[]" :value="item.path">
                </template>
                <template x-for="item in orFiles.filter(f => f && f.pcId && f.pcId !== 'pc')" :key="'pc-' + item.key">
                    <input type="hidden" name="pc_or_attachment_ids[]" :value="item.pcId">
                </template>
                <input
                    type="file"
                    name="or_attachments[]"
                    multiple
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
                                <p class="truncate text-sm font-semibold text-slate-900" x-text="orPreviewName || 'Official Receipt'"></p>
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
                                <img :src="orPreviewUrl" :alt="orPreviewName || 'Official Receipt'" class="max-h-[75vh] max-w-full rounded-lg object-contain">
                            </div>
                        </div>
                    </div>
                </template>
                @if($orCardAlpine || $isCashAdvanceRr)
                <div
                    class="space-y-1.5 border-t border-slate-100 px-3.5 py-2.5"
                    @if($orCardAlpine) x-show="{{ $orCardAlpine }}" x-cloak @endif
                >
                    <template x-for="(item, idx) in orFiles" :key="item.key">
                        <div class="flex items-center gap-2 rounded-lg bg-slate-50 px-1.5 py-1.5">
                            <div class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md bg-white text-slate-500 ring-1 ring-slate-200/80">
                                <i data-lucide="file-image" class="h-3.5 w-3.5"></i>
                            </div>
                            <button
                                type="button"
                                x-on:click="openOrPreview(item)"
                                class="min-w-0 flex-1 truncate text-left text-xs font-semibold text-[#0025cc] hover:underline"
                                :title="item.isImage ? 'Click to preview image' : 'Click to open file in new tab'"
                                x-text="item.name"
                            ></button>
                            <span
                                x-show="item.locked"
                                x-cloak
                                class="shrink-0 rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-700 ring-1 ring-emerald-200/80"
                            >Verified from Reimbursement</span>
                            <button
                                type="button"
                                x-show="!(pcOrLocked && item.locked)"
                                class="shrink-0 rounded-md px-1.5 py-0.5 text-[11px] font-medium text-slate-400 transition hover:bg-rose-50 hover:text-rose-600 focus-visible:bg-rose-50 focus-visible:text-rose-600 focus-visible:outline-none active:bg-rose-100 active:text-rose-700"
                                x-on:click="removeOrFile(idx)"
                            >Remove</button>
                        </div>
                    </template>
                    <button
                        type="button"
                        x-show="orFiles.length < orMaxFiles"
                        x-cloak
                        x-on:click="$refs.orAttachment && $refs.orAttachment.click()"
                        class="group flex w-full cursor-pointer items-center gap-2.5 rounded-lg border border-dashed border-slate-300 bg-slate-50/70 px-2.5 py-2.5 text-left transition hover:border-slate-400 hover:bg-slate-50"
                    >
                        <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full border border-dashed border-slate-300 bg-white text-slate-500 transition group-hover:border-slate-400 group-hover:text-slate-800">
                            <i data-lucide="upload" class="h-3.5 w-3.5"></i>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs font-medium text-slate-800" x-text="orFiles.length ? 'Add another Official Receipt / supporting file' : 'Upload Official Receipt'"></p>
                            <p class="truncate text-[10px] text-slate-500">PDF, JPG, PNG, DOC, XLSX</p>
                        </div>
                    </button>
                </div>
                @endif
            @elseif($isCashAdvanceRr && count($orAttachmentList) > 0)
                <div class="space-y-1.5 border-t border-slate-100 px-3.5 py-2.5">
                    @foreach($orAttachmentList as $roAtt)
                        <a
                            href="{{ $roAtt['url'] }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            title="Review Official Receipt"
                            onclick="if (window.reviewRrFile) { event.preventDefault(); event.stopPropagation(); window.reviewRrFile(@js($roAtt['url']), @js($roAtt['name'])); }"
                            class="flex items-center gap-2 rounded-lg bg-slate-50 px-1.5 py-1.5 text-xs font-medium text-[#0025cc] transition hover:bg-slate-100"
                        >
                            <div class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md bg-white text-slate-500 ring-1 ring-slate-200/80">
                                <i data-lucide="file-image" class="h-3.5 w-3.5"></i>
                            </div>
                            <span class="min-w-0 truncate">{{ $roAtt['name'] }}</span>
                        </a>
                    @endforeach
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
        <p data-rr-err="items" class="mt-1 hidden text-[11px] font-medium text-rose-600"></p>
    @endif

    @if($editable)
    <div data-doc-rows data-doc-rows-name="items" data-doc-rows-min="1" data-doc-rows-max="{{ $rrMaxRows }}" data-doc-rows-default="{{ $rrDefaultRows }}" class="mt-2">
    @endif
    <table class="{{ $editable ? '' : 'mt-2' }} w-full table-fixed border-collapse border border-black text-center">
        <thead>
            <tr>
                <th colspan="4" class="border border-black bg-slate-50/80 py-1 text-[10px] font-bold tracking-wide text-slate-900">QUANTITY</th>
                <th rowspan="2" class="w-[58px] border border-black py-1 text-[10px] font-semibold">UNIT @if($editable)<span class="text-red-500">*</span>@endif</th>
                <th rowspan="2" class="w-[16%] border border-black py-1 text-[10px] font-semibold">ITEM @if($editable)<span class="text-red-500">*</span>@endif</th>
                <th rowspan="2" class="w-[11%] border border-black py-1 text-[10px] font-semibold">BRAND</th>
                @if($allowMultiSupplier)
                    <th rowspan="2" data-rr-supplier-col class="w-[11%] border border-black py-1 text-[10px] font-semibold {{ $isCashAdvanceRr ? '' : 'hidden' }}">SUPPLIER</th>
                @endif
                <th rowspan="2" class="w-[84px] border border-black py-1 text-[10px] font-semibold">UNIT COST</th>
                <th rowspan="2" class="w-[14%] border border-black py-1 text-[10px] font-semibold" title="Per-unit serial numbers (max 20 characters each)">SERIAL NO.</th>
                <th rowspan="2" class="w-[104px] border border-black py-1 text-[10px] font-semibold">CONDITION</th>
            </tr>
            <tr>
                <th class="w-[46px] border border-black bg-slate-50 py-1 text-[9.5px] font-bold tracking-tight text-slate-700" title="Ordered quantity (from purchase authority)">ORD.</th>
                <th class="w-[50px] border border-black bg-blue-50/70 py-1 text-[9.5px] font-bold tracking-tight text-[#0025cc]" title="Received quantity">REC. @if($editable)<span class="text-red-500">*</span>@endif</th>
                <th class="w-[46px] border border-black bg-rose-50/60 py-1 text-[9.5px] font-bold tracking-tight text-rose-700" title="Damaged units received">DMG.</th>
                <th class="w-[54px] border border-black bg-amber-50/70 py-1 text-[9px] font-bold tracking-tight text-amber-800" title="Remaining units still lacking against ordered quantity">LACKING</th>
            </tr>
        </thead>
        @php
            $rrRowSpans = [];
            if (! $editable && ! $secondCountEditable && $rrRowCount > 0) {
                $normMeta = [];
                for ($ri = 0; $ri < $rrRowCount; $ri++) {
                    $rObj = $oldItems[$ri] ?? $rows[$ri] ?? null;
                    $rArt = trim((string) (is_array($rObj) ? ($rObj['article'] ?? '') : ($rObj->receiving_report_item_article ?? '')));
                    $rBr = trim((string) (is_array($rObj) ? ($rObj['brand'] ?? '') : ($rObj->receiving_report_item_brand ?? '')));
                    $rUnit = trim((string) (is_array($rObj) ? ($rObj['unit'] ?? '') : ($rObj->receiving_report_item_unit ?? '')));
                    $rSup = trim((string) (is_array($rObj) ? ($rObj['supplier_name'] ?? '') : ($rObj->receiving_report_item_supplier_name ?? '')));
                    $rOrd = is_array($rObj) ? ($rObj['ordered_qty'] ?? null) : ($rObj->receiving_report_item_ordered_qty ?? null);
                    $rRec = is_array($rObj) ? ($rObj['quantity'] ?? null) : ($rObj->receiving_report_item_quantity ?? null);
                    $rDmg = (int) (is_array($rObj) ? ($rObj['damaged_qty'] ?? 0) : ($rObj->receiving_report_item_damaged_qty ?? 0));
                    $rBoId = is_array($rObj) ? ($rObj['back_order_id'] ?? null) : ($rObj->receiving_report_item_back_order_id ?? null);

                    $baseArt = $rArt;
                    if ($rArt !== '' && $rBr !== '') {
                        $stripped = preg_replace('/\s*\(\s*'.preg_quote($rBr, '/').'\s*\)\s*$/iu', '', $rArt);
                        if (is_string($stripped) && trim($stripped) !== '') {
                            $baseArt = trim($stripped);
                        }
                    }

                    $normMeta[$ri] = [
                        'art_raw' => $rArt,
                        'art_base' => $baseArt,
                        'item_key' => mb_strtolower($baseArt),
                        'unit_key' => mb_strtolower($rUnit),
                        'brand_key' => mb_strtolower($rBr),
                        'sup_key' => mb_strtolower($rSup),
                        'ord' => ($rOrd !== '' && $rOrd !== null) ? (int) $rOrd : null,
                        'rec' => ($rRec !== '' && $rRec !== null) ? (int) $rRec : null,
                        'dmg' => $rDmg,
                        'is_back_order' => ($rBoId !== '' && $rBoId !== null && (int) $rBoId > 0),
                    ];
                }

                for ($ri = 0; $ri < $rrRowCount; $ri++) {
                    $cur = $normMeta[$ri];
                    $prev = $ri > 0 ? $normMeta[$ri - 1] : null;

                    $sameItem = $prev !== null && $cur['item_key'] !== '' && $cur['item_key'] === $prev['item_key'];
                    $sameUnit = $sameItem && $cur['unit_key'] !== '' && $cur['unit_key'] === $prev['unit_key'];
                    $sameBrand = $sameItem && $cur['brand_key'] !== '' && $cur['brand_key'] === $prev['brand_key'];
                    $sameSup = $sameItem && $cur['sup_key'] !== '' && $cur['sup_key'] === $prev['sup_key'];

                    $itemSpan = 1;
                    $ordSum = (! $cur['is_back_order'] && $cur['ord'] !== null) ? $cur['ord'] : 0;
                    $hasNonBoOrd = ! $cur['is_back_order'] && $cur['ord'] !== null;
                    $fallbackBoOrd = ($cur['is_back_order'] && $cur['ord'] !== null) ? $cur['ord'] : null;
                    $recSum = $cur['rec'] ?? 0;
                    $hasRec = $cur['rec'] !== null;
                    $dmgSum = $cur['dmg'];
                    if (! $sameItem && $cur['item_key'] !== '') {
                        for ($rj = $ri + 1; $rj < $rrRowCount; $rj++) {
                            if ($normMeta[$rj]['item_key'] !== $cur['item_key']) {
                                break;
                            }
                            $itemSpan++;
                            if (! $normMeta[$rj]['is_back_order'] && $normMeta[$rj]['ord'] !== null) {
                                $ordSum += $normMeta[$rj]['ord'];
                                $hasNonBoOrd = true;
                            } elseif ($fallbackBoOrd === null && $normMeta[$rj]['ord'] !== null) {
                                $fallbackBoOrd = $normMeta[$rj]['ord'];
                            }
                            if ($normMeta[$rj]['rec'] !== null) {
                                $recSum += $normMeta[$rj]['rec'];
                                $hasRec = true;
                            }
                            $dmgSum += $normMeta[$rj]['dmg'];
                        }
                    }

                    $hasOrd = $hasNonBoOrd || $fallbackBoOrd !== null;
                    if (! $hasNonBoOrd && $fallbackBoOrd !== null) {
                        $ordSum = $fallbackBoOrd;
                    }
                    $goodSum = max(0, $recSum - $dmgSum);
                    $lackingSum = $hasOrd ? max(0, $ordSum - $goodSum) : null;

                    $unitSpan = 1;
                    if (! $sameUnit && $cur['item_key'] !== '' && $cur['unit_key'] !== '') {
                        for ($rj = $ri + 1; $rj < $rrRowCount; $rj++) {
                            if ($normMeta[$rj]['item_key'] !== $cur['item_key'] || $normMeta[$rj]['unit_key'] !== $cur['unit_key']) {
                                break;
                            }
                            $unitSpan++;
                        }
                    }

                    $brandSpan = 1;
                    if (! $sameBrand && $cur['item_key'] !== '' && $cur['brand_key'] !== '') {
                        for ($rj = $ri + 1; $rj < $rrRowCount; $rj++) {
                            if ($normMeta[$rj]['item_key'] !== $cur['item_key'] || $normMeta[$rj]['brand_key'] !== $cur['brand_key']) {
                                break;
                            }
                            $brandSpan++;
                        }
                    }

                    $supSpan = 1;
                    if (! $sameSup && $cur['item_key'] !== '' && $cur['sup_key'] !== '') {
                        for ($rj = $ri + 1; $rj < $rrRowCount; $rj++) {
                            if ($normMeta[$rj]['item_key'] !== $cur['item_key'] || $normMeta[$rj]['sup_key'] !== $cur['sup_key']) {
                                break;
                            }
                            $supSpan++;
                        }
                    }

                    $rrRowSpans[$ri] = [
                        'skip_item' => $sameItem,
                        'item_span' => $itemSpan,
                        'item_display' => $itemSpan > 1 ? $cur['art_base'] : $cur['art_raw'],
                        'has_ord' => $hasOrd,
                        'ord_sum' => $ordSum,
                        'has_rec' => $hasRec,
                        'rec_sum' => $recSum,
                        'dmg_sum' => $dmgSum,
                        'lacking_sum' => $lackingSum,
                        'skip_unit' => $sameUnit,
                        'unit_span' => $unitSpan,
                        'skip_brand' => $sameBrand,
                        'brand_span' => $brandSpan,
                        'skip_supplier' => $sameSup,
                        'supplier_span' => $supSpan,
                    ];
                }
            }
        @endphp
        <tbody @if($editable) data-doc-rows-body @endif>
            @for($i = 0; $i < $rrRowCount; $i++)
                @include('partials.receiving-report-item-row', [
                    'i' => $i,
                    'row' => $oldItems[$i] ?? $rows[$i] ?? null,
                    'spanMeta' => $rrRowSpans[$i] ?? null,
                ])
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
            data-rr-budget-error-banner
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
    @elseif($secondCountEditable)
        <div
            data-sc-serial-dupe-banner
            class="mt-2 hidden rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-left text-[11px] font-medium text-rose-700"
            role="alert"
        ></div>
        <div
            data-sc-bo-notice-banner
            class="mt-2 hidden rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-left text-[11px] font-medium text-amber-800"
            role="status"
        ></div>
    @else
        @php
            $roBoNotices = [];
            if ($rrRowSpans !== []) {
                foreach ($rrRowSpans as $spanEntry) {
                    if (! empty($spanEntry['skip_item'])) {
                        continue;
                    }
                    $roLabel = trim((string) ($spanEntry['item_display'] ?? '')) !== ''
                        ? trim((string) $spanEntry['item_display'])
                        : 'Item';
                    $roGrpMiss = ! empty($spanEntry['has_ord'])
                        ? max(0, (int) $spanEntry['ord_sum'] - (int) $spanEntry['rec_sum'])
                        : 0;
                    $roGrpDmg = (int) ($spanEntry['dmg_sum'] ?? 0);
                    if ($roGrpMiss > 0) {
                        $roBoNotices[] = $roGrpMiss.' Missing ('.$roLabel.')';
                    }
                    if ($roGrpDmg > 0) {
                        $roBoNotices[] = $roGrpDmg.' Damaged ('.$roLabel.')';
                    }
                }
            } else {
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
    window.reviewRrItemPhoto = function (src, name) {
        if (!src) return;
        if (typeof window.openRisRevisionImage === 'function') {
            var trigger = document.createElement('a');
            trigger.setAttribute('href', src);
            trigger.setAttribute('data-name', name || 'Item photo');
            window.openRisRevisionImage(trigger);
            return;
        }
        window.open(src, '_blank', 'noopener,noreferrer');
    };

    window.reviewRrFile = function (src, name) {
        if (!src) return;
        if (typeof window.openRisRevisionImage === 'function') {
            var trigger = document.createElement('a');
            trigger.setAttribute('href', src);
            trigger.setAttribute('data-name', name || 'Official Receipt');
            window.openRisRevisionImage(trigger);
            return;
        }
        window.open(src, '_blank', 'noopener,noreferrer');
    };

    window.rrBindItemPhoto = function (state, file, input) {
        if (!state) return;
        if (state.previewUrl && String(state.previewUrl).indexOf('blob:') === 0) {
            try { URL.revokeObjectURL(state.previewUrl); } catch (e) {}
        }
        state.previewUrl = '';
        state.fileName = '';
        state.clear = false;
        if (input) input.value = '';
        if (!file) return;
        state.fileName = file.name || 'Photo';
        try { state.previewUrl = URL.createObjectURL(file); } catch (e) {}
        if (input && typeof DataTransfer !== 'undefined') {
            try {
                var transfer = new DataTransfer();
                transfer.items.add(file);
                input.files = transfer.files;
            } catch (e) {}
        }
    };

    window.rrSnapshotItemPhotos = function (form) {
        var photos = [];
        if (!form) return photos;
        form.querySelectorAll('[data-rr-photo-slot]').forEach(function (slot) {
            var idx = Number(slot.getAttribute('data-rr-photo-index'));
            if (!isFinite(idx) || idx < 0) return;
            var bulkInput = slot.querySelector('[data-rr-bulk-photo] input[type="file"]');
            var units = {};
            slot.querySelectorAll('[data-rr-unit-slot]').forEach(function (unit) {
                var unitIndex = Number(unit.getAttribute('data-rr-unit-index'));
                var input = unit.querySelector('input[type="file"]');
                if (isFinite(unitIndex) && unitIndex >= 0 && input && input.files && input.files[0]) {
                    units[unitIndex] = input.files[0];
                }
            });
            photos[idx] = {
                bulk: bulkInput && bulkInput.files && bulkInput.files[0] ? bulkInput.files[0] : null,
                units: units,
            };
        });
        return photos;
    };

    window.rrApplyItemPhotos = function (form, photos) {
        if (!form || !window.Alpine || typeof window.Alpine.$data !== 'function') return;
        var saved = Array.isArray(photos) ? photos : [];
        form.querySelectorAll('[data-rr-photo-slot]').forEach(function (slot) {
            var idx = Number(slot.getAttribute('data-rr-photo-index'));
            var pack = saved[idx] || null;
            var bulkEl = slot.querySelector('[data-rr-bulk-photo] [data-rr-photo-state]');
            if (bulkEl) {
                try {
                    window.rrBindItemPhoto(
                        window.Alpine.$data(bulkEl),
                        pack && pack.bulk ? pack.bulk : null,
                        bulkEl.querySelector('input[type="file"]')
                    );
                } catch (e) {}
            }
            slot.querySelectorAll('[data-rr-unit-slot]').forEach(function (unit) {
                var unitIndex = Number(unit.getAttribute('data-rr-unit-index'));
                var el = unit.querySelector('[data-rr-photo-state]');
                if (!el) return;
                var file = pack && pack.units && pack.units[unitIndex] ? pack.units[unitIndex] : null;
                try {
                    window.rrBindItemPhoto(window.Alpine.$data(el), file, el.querySelector('input[type="file"]'));
                } catch (e) {}
            });
        });
    };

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

        var lackingDisplay = row.querySelector('[data-rr-lacking-display]');
        if (lackingDisplay) {
            if (ordered !== null) {
                var lackingVal = Math.max(0, ordered - goodQty);
                lackingDisplay.textContent = String(lackingVal);
                lackingDisplay.classList.toggle('font-bold', lackingVal > 0);
                lackingDisplay.classList.toggle('text-amber-700', lackingVal > 0);
                lackingDisplay.classList.toggle('font-semibold', lackingVal === 0);
                lackingDisplay.classList.toggle('text-slate-700', lackingVal === 0);
            } else {
                lackingDisplay.textContent = '—';
                lackingDisplay.classList.remove('font-bold', 'text-amber-700');
                lackingDisplay.classList.add('font-semibold', 'text-slate-400');
            }
        }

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
            } else if (unitCount === 1) {
                var isSingleDmg = damaged >= 1 || !!row._rrDamagedMap[0];
                stack.className = 'flex flex-col items-center justify-center gap-1 px-1.5 py-1 ' + (isSingleDmg ? 'bg-rose-50/50' : '');
                var sBtn = document.createElement('button');
                sBtn.type = 'button';
                sBtn.title = isSingleDmg
                    ? 'Damaged — click to mark Good'
                    : 'Good — click to mark Damaged';
                sBtn.className = 'cursor-pointer rounded-full border px-2.5 py-0.5 text-[10px] font-semibold leading-none transition ' +
                    (isSingleDmg
                        ? 'border-rose-300 bg-rose-100 text-rose-700 hover:bg-rose-200'
                        : 'border-emerald-200 bg-emerald-50 text-emerald-700 hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700');
                sBtn.textContent = isSingleDmg ? 'Damaged' : 'Good';
                sBtn.addEventListener('click', function () {
                    var nextDmg = isSingleDmg ? 0 : 1;
                    if (nextDmg > 0) {
                        row._rrDamagedMap[0] = true;
                    } else {
                        delete row._rrDamagedMap[0];
                    }
                    var dmgInputEl = row.querySelector('input[name$="[damaged_qty]"]');
                    if (dmgInputEl) {
                        dmgInputEl.value = nextDmg > 0 ? '1' : '';
                    }
                    refreshRow(row);
                });
                stack.appendChild(sBtn);
                if (isMissing) {
                    var missSpan = document.createElement('span');
                    missSpan.className = 'inline-block rounded bg-amber-50 px-1.5 py-0.5 text-[10px] font-semibold leading-tight text-amber-700';
                    missSpan.textContent = missing > 0 ? (missing + ' Missing') : 'Missing';
                    stack.appendChild(missSpan);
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
        syncMissingBannerRow(row, false, missing, ordered, received);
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
        var priceCell = row.querySelector('[data-rr-unit-price-cell]');
        var priceSingle = row.querySelector('[data-rr-price-single]');
        var priceSlots = row.querySelector('[data-rr-price-slots]');

        if (!brandCell || !brandSingle || !brandSlots || !unitCell || !unitPicker || !unitSlots) return;

        if (!standalone) {
            brandCell.removeAttribute('data-rr-per-unit-active');
            brandCell.classList.remove('p-0', 'align-top');
            brandCell.classList.add('px-1', 'py-0.5');
            var brandBtn = brandCell.querySelector('[data-rr-brand-btn]');
            var brandDisp = brandCell.querySelector('[data-rr-brand-display]');
            if (brandBtn && (!brandDisp || brandDisp.classList.contains('hidden'))) {
                brandBtn.classList.remove('hidden');
                brandBtn.classList.add('flex');
            }
            brandSlots.classList.add('hidden');
            brandSlots.innerHTML = '';

            unitCell.removeAttribute('data-rr-per-unit-active');
            unitCell.classList.remove('p-0', 'align-top');
            if (!row.querySelector('[data-rr-unit-display]:not(.hidden)')) {
                unitPicker.classList.remove('hidden');
            }
            unitSlots.classList.add('hidden');
            unitSlots.innerHTML = '';

            if (priceCell && priceSingle && priceSlots) {
                var priceSingleWrap = priceCell.querySelector('[data-rr-price-single-wrap]') || priceSingle;
                priceCell.removeAttribute('data-rr-per-unit-active');
                priceCell.classList.remove('p-0', 'align-top');
                priceCell.classList.add('px-1');
                priceSingleWrap.classList.remove('hidden');
                priceSlots.classList.add('hidden');
                priceSlots.innerHTML = '';
            }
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

        if (priceSingle) {
            if (!Array.isArray(row._rrPriceVals)) {
                var initPrice = String(priceSingle.value || '').trim();
                row._rrPriceVals = Array.from({ length: unitCount }, function () { return initPrice; });
            } else {
                while (row._rrPriceVals.length < unitCount) row._rrPriceVals.push('');
                row._rrPriceVals.length = unitCount;
            }
        }

        var unitHiddenInput = unitPicker.querySelector('input[name$="[unit]"]');
        var uomList = Array.isArray(window.__rrUomCatalog) && window.__rrUomCatalog.length
            ? window.__rrUomCatalog.slice()
            : @js(collect($uomNames ?? [])->values()->all());
        unitPicker.querySelectorAll('[data-uom-option]').forEach(function (el) {
            var v = String(el.getAttribute('data-uom-option') || el.textContent || '').trim();
            if (v && uomList.indexOf(v) === -1) uomList.push(v);
        });
        if (uomList.length === 0) {
            uomList = ['pcs', 'unit', 'set', 'box', 'pack', 'lot'];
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
        if (priceCell && priceSingle && priceSlots) {
            renderStandalonePriceSlots(row, priceCell, priceSingle, priceSlots);
        }
    }

    function syncPriceSingleFromArray(row, priceSingle) {
        if (!priceSingle) return;
        var vals = (row._rrPriceVals || [])
            .map(function (v) { return parseFloat(String(v || '').replace(/,/g, '')); })
            .filter(function (n) { return !Number.isNaN(n) && n > 0; });
        if (vals.length === 0) {
            priceSingle.value = '';
        } else {
            var sum = vals.reduce(function (a, b) { return a + b; }, 0);
            var avg = sum / Math.max(1, (row._rrPriceVals || []).length);
            priceSingle.value = avg.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }
    }

    function renderStandalonePriceSlots(row, priceCell, priceSingle, priceSlots) {
        var priceSingleWrap = priceCell.querySelector('[data-rr-price-single-wrap]') || priceSingle;
        priceCell.setAttribute('data-rr-per-unit-active', '1');
        priceCell.classList.remove('px-1');
        priceCell.classList.add('p-0', 'align-top');
        priceSingleWrap.classList.add('hidden');
        priceSlots.classList.remove('hidden');

        // Preserve focus & avoid wiping inputs if the slot count hasn't changed
        var existingInputs = priceSlots.querySelectorAll('[data-rr-price-slot-input]');
        if (existingInputs.length === (row._rrPriceVals || []).length && existingInputs.length > 0) {
            return;
        }

        priceSlots.innerHTML = '';

        var wrap = document.createElement('div');
        wrap.className = 'divide-y divide-black/25';
        (row._rrPriceVals || []).forEach(function (val, idx) {
            var sub = document.createElement('div');
            sub.className = 'relative flex h-[36px] items-center px-1.5';
            var peso = document.createElement('span');
            peso.className = 'pointer-events-none mr-1 text-[10px] font-semibold text-slate-400';
            peso.textContent = '₱';
            var inp = document.createElement('input');
            inp.type = 'text';
            inp.inputMode = 'decimal';
            inp.setAttribute('data-rr-price-slot-input', String(idx));
            inp.value = val || '';
            inp.placeholder = '0.00';
            inp.className = 'h-7 min-w-0 flex-1 border-0 bg-transparent text-right text-[11px] tabular-nums text-slate-900 outline-none placeholder:text-slate-300';
            inp.addEventListener('keydown', function (ev) {
                if (ev.key === '.' && String(inp.value || '').indexOf('.') !== -1) {
                    ev.preventDefault();
                    var dIdx = String(inp.value).indexOf('.');
                    inp.setSelectionRange(dIdx + 1, String(inp.value).length);
                }
            });
            inp.addEventListener('input', function (ev) {
                ev.stopPropagation();
                var v = String(inp.value || '');
                var caret = typeof inp.selectionStart === 'number' ? inp.selectionStart : v.length;
                var dotPos = v.indexOf('.');
                var editingInt = dotPos === -1 || caret <= dotPos;

                var c = v.replace(/[^0-9.]/g, '');
                var d = c.indexOf('.');
                if (d !== -1) c = c.slice(0, d + 1) + c.slice(d + 1).replace(/\./g, '').slice(0, 2);
                var parts = c.split('.');
                var intRaw = (parts[0] || '').replace(/^0+(?=\d)/, '').slice(0, 8);
                var hasDot = parts.length > 1;
                var decRaw = hasDot ? parts[1] : '00';

                if (!intRaw && (!hasDot || decRaw === '' || /^0+$/.test(decRaw))) {
                    inp.value = '';
                    row._rrPriceVals[idx] = '';
                    syncPriceSingleFromArray(row, priceSingle);
                    return;
                }

                var intPart = intRaw || '0';
                var intFmt = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
                var formatted = intFmt + '.' + decRaw;
                inp.value = formatted;
                row._rrPriceVals[idx] = formatted;
                syncPriceSingleFromArray(row, priceSingle);

                if (editingInt) {
                    var digitsBefore = v.slice(0, caret).replace(/[^0-9]/g, '').length;
                    var targetDigits = Math.min(digitsBefore, intPart.length);
                    var nc = 0, seen = 0;
                    while (nc < intFmt.length && seen < targetDigits) {
                        if (/\d/.test(intFmt[nc])) seen++;
                        nc++;
                    }
                    inp.setSelectionRange(nc, nc);
                } else {
                    var decOffset = Math.max(0, caret - dotPos - 1);
                    var nc2 = Math.min(formatted.length, intFmt.length + 1 + decOffset);
                    inp.setSelectionRange(nc2, nc2);
                }
            });
            inp.addEventListener('change', function (ev) {
                ev.stopPropagation();
            });
            inp.addEventListener('blur', function () {
                var n = parseFloat(String(inp.value || '').replace(/,/g, ''));
                if (!Number.isNaN(n) && n > 0) {
                    inp.value = n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                    row._rrPriceVals[idx] = inp.value;
                } else {
                    inp.value = '';
                    row._rrPriceVals[idx] = '';
                }
                syncPriceSingleFromArray(row, priceSingle);
            });
            sub.appendChild(peso);
            sub.appendChild(inp);
            wrap.appendChild(sub);
        });
        priceSlots.appendChild(wrap);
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
        var brandBtn = brandCell.querySelector('[data-rr-brand-btn]');
        if (brandBtn) { brandBtn.classList.add('hidden'); brandBtn.classList.remove('flex'); }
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
                });
                wrap.appendChild(merged);
            } else {
                g.indices.forEach(function (idx) {
                    var val = row._rrBrandVals[idx] || '';
                    var sub = document.createElement('div');
                    sub.className = 'flex h-[36px] items-center justify-center px-1';
                    var btn = document.createElement('button');
                    btn.type = 'button';
                    btn.setAttribute('data-rr-brand-slot-input', String(idx));
                    btn.className = 'flex h-7 w-full items-center justify-between gap-1 bg-transparent px-1 text-center text-[11px] leading-tight outline-none hover:bg-slate-50';
                    var lbl = document.createElement('span');
                    lbl.className = 'min-w-0 flex-1 truncate ' + (String(val || '').trim() ? 'font-medium text-slate-800' : 'text-slate-400');
                    lbl.textContent = String(val || '').trim() || 'Select brand';
                    var chev = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                    chev.setAttribute('class', 'h-3 w-3 shrink-0 text-slate-400');
                    chev.setAttribute('fill', 'none');
                    chev.setAttribute('stroke', 'currentColor');
                    chev.setAttribute('viewBox', '0 0 24 24');
                    var path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
                    path.setAttribute('stroke-linecap', 'round');
                    path.setAttribute('stroke-linejoin', 'round');
                    path.setAttribute('stroke-width', '2');
                    path.setAttribute('d', 'm6 9 6 6 6-6');
                    chev.appendChild(path);
                    btn.appendChild(lbl);
                    btn.appendChild(chev);
                    btn.addEventListener('click', function () {
                        if (window.rrOpenBrandPickerForSlot) {
                            window.rrOpenBrandPickerForSlot(btn, row._rrBrandVals[idx] || '', function (picked) {
                                row._rrBrandVals[idx] = picked;
                                syncBrandSingleFromArray(row, brandSingle);
                                renderMergedBrandSlots(row, brandCell, brandSingle, brandSlots);
                            });
                        }
                    });
                    sub.appendChild(btn);
                    wrap.appendChild(sub);
                });
            }
        });

        brandSlots.appendChild(wrap);
        syncBrandSingleFromArray(row, brandSingle);
    }

    function syncUnitSingleFromArray(row, unitHiddenInput) {
        if (!unitHiddenInput) return;
        var first = (row._rrUnitVals || []).find(function (v) { return String(v || '').trim() !== ''; }) || '';
        unitHiddenInput.value = first;
        unitHiddenInput.dispatchEvent(new Event('input', { bubbles: true }));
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
                });
                wrap.appendChild(merged);
            } else {
                g.indices.forEach(function (idx) {
                    var val = row._rrUnitVals[idx] || '';
                    var sub = document.createElement('div');
                    sub.className = 'flex h-[36px] items-center justify-center px-1';
                    var btn = document.createElement('button');
                    btn.type = 'button';
                    btn.setAttribute('data-rr-unit-slot-input', String(idx));
                    btn.className = 'flex h-7 w-full items-center justify-between gap-0.5 bg-transparent px-1 text-center text-[11px] leading-tight outline-none hover:bg-slate-50';
                    var lbl = document.createElement('span');
                    lbl.className = 'min-w-0 flex-1 truncate ' + (String(val || '').trim() ? 'font-medium text-slate-800' : 'text-slate-400');
                    lbl.textContent = String(val || '').trim() || 'Unit';
                    var chev = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                    chev.setAttribute('class', 'h-3 w-3 shrink-0 text-slate-400');
                    chev.setAttribute('fill', 'none');
                    chev.setAttribute('stroke', 'currentColor');
                    chev.setAttribute('viewBox', '0 0 24 24');
                    var path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
                    path.setAttribute('stroke-linecap', 'round');
                    path.setAttribute('stroke-linejoin', 'round');
                    path.setAttribute('stroke-width', '2');
                    path.setAttribute('d', 'm6 9 6 6 6-6');
                    chev.appendChild(path);
                    btn.appendChild(lbl);
                    btn.appendChild(chev);
                    btn.addEventListener('click', function () {
                        if (window.rrOpenUnitPickerForSlot) {
                            window.rrOpenUnitPickerForSlot(btn, row._rrUnitVals[idx] || '', function (picked) {
                                row._rrUnitVals[idx] = picked;
                                syncUnitSingleFromArray(row, unitHiddenInput);
                                renderMergedUnitSlots(row, unitCell, unitPicker, unitSlots, unitHiddenInput, uomList);
                            });
                        }
                    });
                    sub.appendChild(btn);
                    wrap.appendChild(sub);
                });
            }
        });

        unitSlots.appendChild(wrap);
        syncUnitSingleFromArray(row, unitHiddenInput);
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
            single.className = 'block w-full resize-none overflow-hidden break-words [overflow-wrap:anywhere] border-0 bg-transparent px-1.5 py-0 text-center font-mono text-[12px] leading-[1.35] outline-none placeholder:font-sans placeholder:text-slate-300';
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
                inp.placeholder = 'SN-001';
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
        var lbl = td.querySelector('[data-rr-unit-btn-label]');
        var val = String(unitInput.value ?? '').trim();
        if (lbl) {
            lbl.textContent = val || 'Unit';
            lbl.classList.toggle('font-medium', !!val);
            lbl.classList.toggle('text-slate-800', !!val);
            lbl.classList.toggle('text-slate-400', !val);
        }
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
        scope.querySelectorAll('[data-rr-header-supplier-btn]').forEach(function (btn) {
            btn.classList.toggle('hidden', isLocked);
            btn.classList.toggle('inline-flex', !isLocked);
        });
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
                var brandVal = String(brandEl.value || '').trim();
                var brandBtn = brandTd ? brandTd.querySelector('[data-rr-brand-btn]') : null;
                var brandBtnLabel = brandTd ? brandTd.querySelector('[data-rr-brand-btn-label]') : null;
                var brandDisp = brandTd ? brandTd.querySelector('[data-rr-brand-display]') : null;
                if (brandBtnLabel) {
                    brandBtnLabel.textContent = brandVal || 'Select brand';
                    brandBtnLabel.classList.toggle('font-medium', !!brandVal);
                    brandBtnLabel.classList.toggle('text-slate-800', !!brandVal);
                    brandBtnLabel.classList.toggle('text-slate-400', !brandVal);
                }
                if (brandDisp) {
                    brandDisp.textContent = brandVal || '—';
                }
                if (lockBrand) {
                    if (brandBtn) { brandBtn.classList.add('hidden'); brandBtn.classList.remove('flex'); }
                    if (brandDisp) { brandDisp.classList.remove('hidden'); brandDisp.classList.add('block'); }
                } else {
                    if (brandBtn) { brandBtn.classList.remove('hidden'); brandBtn.classList.add('flex'); }
                    if (brandDisp) { brandDisp.classList.add('hidden'); brandDisp.classList.remove('block'); }
                }
                if (brandTd) {
                    brandTd.classList.toggle('bg-slate-50/80', lockBrand);
                    if (lockBrand) brandTd.title = 'Brand is locked from the purchase authority (editable for Cash Advance / Petty Cash only)';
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
            var btn = td.querySelector('[data-rr-supplier-btn]');
            var btnLabel = td.querySelector('[data-rr-supplier-btn-label]');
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
            if (btnLabel) {
                btnLabel.textContent = label || 'Select supplier';
                btnLabel.classList.toggle('font-medium', !!label);
                btnLabel.classList.toggle('text-slate-800', !!label);
                btnLabel.classList.toggle('text-slate-400', !label);
            }

            if (canEdit) {
                if (sel) { sel.disabled = false; }
                if (btn) { btn.classList.remove('hidden'); btn.classList.add('flex'); }
                if (hidden) hidden.disabled = true;
                if (display) { display.classList.add('hidden'); display.classList.remove('block'); }
                td.classList.remove('bg-slate-50/80');
                td.removeAttribute('title');
            } else {
                if (sel) { sel.disabled = true; }
                if (btn) { btn.classList.add('hidden'); btn.classList.remove('flex'); }
                if (hidden) hidden.disabled = false;
                if (display) { display.classList.remove('hidden'); display.classList.add('block'); }
                td.classList.add('bg-slate-50/80');
                td.title = 'Supplier is locked (editable for Cash Advance / Petty Cash only)';
            }
        });
    };

    window.rrSyncReceivedFromSuppliers = function (root) {
        var sheet = (root && root.classList && root.classList.contains('rr-print-sheet')) ? root : paperRoot(root);
        if (!sheet || sheet.dataset.rrSupplierVisible !== '1') return;
        var names = [];
        var addrs = [];
        sheet.querySelectorAll('[data-rr-supplier-cell]').forEach(function (td) {
            var sel = td.querySelector('[data-rr-supplier-select]');
            if (!sel || !sel.value) return;
            var opt = sel.options[sel.selectedIndex];
            var nm = String((opt && opt.dataset && opt.dataset.name) || (opt && opt.textContent) || '').trim();
            var ad = String((opt && opt.dataset && opt.dataset.address) || '').trim();
            if (nm && names.indexOf(nm) === -1) {
                names.push(nm);
                addrs.push(ad);
            }
        });
        var from = sheet.querySelector('[name="receiving_report_received_from"]');
        var addr = sheet.querySelector('[name="receiving_report_supplier_address_override"]');
        if (from && names.length > 0) {
            from.value = names.join(', ');
            from.dispatchEvent(new Event('input', { bubbles: true }));
        }
        if (addr && names.length > 0) {
            if (names.length === 1) {
                if (addrs[0]) addr.value = addrs[0];
            } else {
                addr.value = 'Multiple suppliers';
            }
        }
    };

    window.rrOnSupplierSelectChange = function (sel) {
        if (!sel) return;
        var opt = sel.selectedIndex >= 0 ? sel.options[sel.selectedIndex] : null;
        var label = String((opt && opt.dataset && opt.dataset.name) || '').trim();
        var cell = sel.closest('[data-rr-supplier-cell]');
        if (cell) {
            var n = cell.querySelector('[name$="[supplier_name]"]');
            if (n) n.value = label;
            var h = cell.querySelector('[data-rr-supplier-hidden]');
            if (h) h.value = sel.value || '';
            var d = cell.querySelector('[data-rr-supplier-display]');
            if (d) d.textContent = label || '—';
            var bl = cell.querySelector('[data-rr-supplier-btn-label]');
            if (bl) {
                bl.textContent = label || 'Select supplier';
                bl.classList.toggle('font-medium', !!label);
                bl.classList.toggle('text-slate-800', !!label);
                bl.classList.toggle('text-slate-400', !label);
            }
        }
        window.rrSyncReceivedFromSuppliers(sel);
    };

    (function initRrSupplierPicker() {
        if (window.__rrSupplierPickerInit) return;
        window.__rrSupplierPickerInit = true;
        var activeBtn = null;
        var activeSel = null;
        var activeHeaderSheet = null;
        var menu = null;
        var quickStoreUrl = @js(route('purchaser.suppliers.quick-store'));
        var csrfToken = @js(csrf_token());

        function closeMenu() {
            if (menu) menu.classList.add('hidden');
            activeBtn = null;
            activeSel = null;
            activeHeaderSheet = null;
        }

        function applySupplierToAllRows(sheet, supplierId, supplierName, supplierAddr) {
            if (!sheet) return;
            sheet.querySelectorAll('[data-rr-supplier-select]').forEach(function (s) {
                s.value = supplierId;
                var cell = s.closest('[data-rr-supplier-cell]');
                if (cell) {
                    var n = cell.querySelector('[name$="[supplier_name]"]');
                    if (n) n.value = supplierName;
                    var h = cell.querySelector('[data-rr-supplier-hidden]');
                    if (h) h.value = supplierId;
                    var d = cell.querySelector('[data-rr-supplier-display]');
                    if (d) d.textContent = supplierName || '—';
                    var bl = cell.querySelector('[data-rr-supplier-btn-label]');
                    if (bl) {
                        bl.textContent = supplierName || 'Select supplier';
                        bl.classList.toggle('font-medium', !!supplierName);
                        bl.classList.toggle('text-slate-800', !!supplierName);
                        bl.classList.toggle('text-slate-400', !supplierName);
                    }
                }
            });
            var from = sheet.querySelector('[name="receiving_report_received_from"]');
            if (from) {
                from.value = supplierName;
                from.dispatchEvent(new Event('input', { bubbles: true }));
            }
            var addr = sheet.querySelector('[name="receiving_report_supplier_address_override"]');
            if (addr) {
                addr.value = supplierAddr || '';
                addr.dispatchEvent(new Event('input', { bubbles: true }));
            }
        }

        function syncHeaderAddressFromSupplierName(sheet) {
            if (!sheet) return;
            var from = sheet.querySelector('[name="receiving_report_received_from"]');
            var addr = sheet.querySelector('[name="receiving_report_supplier_address_override"]');
            var sel = sheet.querySelector('[data-rr-supplier-select]');
            if (!from || !addr || !sel) return;
            var name = String(from.value || '').trim().toLowerCase();
            if (!name || String(addr.value || '').trim() !== '') return;
            var match = Array.from(sel.options).find(function (o) {
                var n = String((o.dataset && o.dataset.name) || o.textContent || '').trim().toLowerCase();
                return n !== '' && n === name;
            });
            if (match && match.dataset && String(match.dataset.address || '').trim() !== '') {
                addr.value = String(match.dataset.address).trim();
                addr.dispatchEvent(new Event('input', { bubbles: true }));
            }
        }
        window.rrSyncSupplierAddressFromName = syncHeaderAddressFromSupplierName;
        document.querySelectorAll('.rr-print-sheet').forEach(syncHeaderAddressFromSupplierName);

        function selectSupplierOption(id, name, address) {
            if (activeHeaderSheet) {
                applySupplierToAllRows(activeHeaderSheet, id, name, address);
                return;
            }
            if (!activeSel) return;
            activeSel.value = id;
            window.rrOnSupplierSelectChange(activeSel);
        }

        function readOptions(sel) {
            var list = [];
            if (!sel) return list;
            Array.from(sel.options).forEach(function (o) {
                if (!o.value) return;
                list.push({
                    id: String(o.value),
                    name: String((o.dataset && o.dataset.name) || o.textContent || '').trim(),
                    address: String((o.dataset && o.dataset.address) || '').trim(),
                });
            });
            return list;
        }

        function ensureMenu() {
            if (menu) return menu;
            menu = document.createElement('div');
            menu.id = 'rrSupplierPickerMenu';
            menu.className = 'fixed z-[12000] hidden w-72 overflow-hidden rounded-xl border border-slate-200 bg-white text-left shadow-[0_18px_48px_rgba(15,23,42,0.24)]';
            menu.innerHTML =
                '<div class="border-b border-slate-100 p-2.5">' +
                    '<input type="text" data-rr-sp-search placeholder="Search suppliers..." class="w-full rounded-lg border border-blue-400 bg-white px-2.5 py-1.5 text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0025cc] focus:outline-none">' +
                '</div>' +
                '<div data-rr-sp-list class="max-h-48 overflow-y-auto py-1"></div>' +
                '<div class="border-t border-slate-100 bg-slate-50/80 p-2.5 space-y-1.5">' +
                    '<div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Add New Supplier</div>' +
                    '<input type="text" data-rr-sp-new-name placeholder="Supplier / store name *" class="w-full rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0025cc] focus:outline-none">' +
                    '<input type="text" data-rr-sp-new-contact placeholder="Contact person *" class="w-full rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0025cc] focus:outline-none">' +
                    '<div class="grid grid-cols-2 gap-1.5">' +
                        '<input type="email" data-rr-sp-new-email placeholder="Email address *" class="min-w-0 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0025cc] focus:outline-none">' +
                        '<input type="text" data-rr-sp-new-phone placeholder="Mobile # (09...) *" class="min-w-0 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0025cc] focus:outline-none">' +
                    '</div>' +
                    '<div class="flex items-center gap-1.5">' +
                        '<input type="text" data-rr-sp-new-addr placeholder="Address (optional)" class="min-w-0 flex-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0025cc] focus:outline-none">' +
                        '<button type="button" data-rr-sp-add-btn class="shrink-0 whitespace-nowrap rounded-lg bg-[#0025cc] px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-[#001da8] disabled:cursor-not-allowed disabled:opacity-40">Add</button>' +
                    '</div>' +
                    '<p data-rr-sp-dupe class="hidden text-[11px] font-medium text-amber-700">Already exists — click “Use existing” to select it.</p>' +
                    '<p data-rr-sp-err class="hidden text-[11px] font-medium text-rose-600"></p>' +
                '</div>';
            document.body.appendChild(menu);

            var searchInp = menu.querySelector('[data-rr-sp-search]');
            var listEl = menu.querySelector('[data-rr-sp-list]');
            var newNameInp = menu.querySelector('[data-rr-sp-new-name]');
            var newContactInp = menu.querySelector('[data-rr-sp-new-contact]');
            var newEmailInp = menu.querySelector('[data-rr-sp-new-email]');
            var newPhoneInp = menu.querySelector('[data-rr-sp-new-phone]');
            var newAddrInp = menu.querySelector('[data-rr-sp-new-addr]');
            var addBtn = menu.querySelector('[data-rr-sp-add-btn]');
            var dupeEl = menu.querySelector('[data-rr-sp-dupe]');
            var errEl = menu.querySelector('[data-rr-sp-err]');

            function findDupe(rawName) {
                var norm = String(rawName || '').trim().replace(/\s+/g, ' ').toLowerCase();
                if (!norm || !activeSel) return null;
                return readOptions(activeSel).find(function (o) {
                    return o.name.replace(/\s+/g, ' ').toLowerCase() === norm;
                }) || null;
            }

            function syncAddBtn() {
                var nm = String(newNameInp.value || '').trim();
                var dupe = findDupe(nm);
                addBtn.disabled = !nm;
                if (dupe) {
                    addBtn.textContent = 'Use existing';
                    addBtn.className = 'shrink-0 whitespace-nowrap rounded-lg bg-amber-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-amber-700';
                    dupeEl.classList.remove('hidden');
                } else {
                    addBtn.textContent = 'Add';
                    addBtn.className = 'shrink-0 whitespace-nowrap rounded-lg bg-[#0025cc] px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-[#001da8] disabled:cursor-not-allowed disabled:opacity-40';
                    dupeEl.classList.add('hidden');
                }
            }

            function renderList() {
                if (!activeSel) return;
                var q = String(searchInp.value || '').trim().toLowerCase();
                var curVal = String(activeSel.value || '');
                var opts = readOptions(activeSel).filter(function (o) {
                    return !q || o.name.toLowerCase().indexOf(q) !== -1;
                });
                listEl.innerHTML = '';
                if (!opts.length) {
                    var empty = document.createElement('div');
                    empty.className = 'px-3 py-3 text-center text-[11px] text-slate-400';
                    empty.textContent = 'No matching suppliers found.';
                    listEl.appendChild(empty);
                    return;
                }
                opts.forEach(function (o) {
                    var b = document.createElement('button');
                    b.type = 'button';
                    var selected = curVal === o.id;
                    b.className = 'flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-xs transition hover:bg-slate-50 ' + (selected ? 'bg-blue-50/70 font-semibold text-[#0025cc]' : 'text-slate-700');
                    var sp = document.createElement('span');
                    sp.className = 'min-w-0 flex-1 break-words';
                    sp.textContent = o.name;
                    b.appendChild(sp);
                    if (selected) {
                        var ck = document.createElement('span');
                        ck.className = 'shrink-0 text-[11px] font-bold';
                        ck.textContent = '✓';
                        b.appendChild(ck);
                    }
                    b.addEventListener('click', function () {
                        selectSupplierOption(o.id, o.name, o.address);
                        closeMenu();
                    });
                    listEl.appendChild(b);
                });
            }

            searchInp.addEventListener('input', renderList);
            newNameInp.addEventListener('input', function () {
                errEl.classList.add('hidden');
                syncAddBtn();
            });
            newNameInp.addEventListener('keydown', function (ev) {
                if (ev.key === 'Enter') { ev.preventDefault(); addBtn.click(); }
            });
            newAddrInp.addEventListener('keydown', function (ev) {
                if (ev.key === 'Enter') { ev.preventDefault(); addBtn.click(); }
            });

            addBtn.addEventListener('click', async function () {
                if (!activeSel) return;
                var nm = String(newNameInp.value || '').trim();
                if (!nm) return;
                var dupe = findDupe(nm);
                if (dupe) {
                    selectSupplierOption(dupe.id, dupe.name, dupe.address);
                    closeMenu();
                    return;
                }
                addBtn.disabled = true;
                addBtn.textContent = '...';
                errEl.classList.add('hidden');
                try {
                    var res = await fetch(quickStoreUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        body: JSON.stringify({
                            supplier_store_type: 'Physical Store',
                            company_name: nm,
                            contact_person: String(newContactInp.value || '').trim(),
                            email_address: String(newEmailInp.value || '').trim(),
                            contact_number: String(newPhoneInp.value || '').trim(),
                            company_address: String(newAddrInp.value || '').trim() || null,
                        }),
                    });
                    var data = await res.json().catch(function () { return {}; });
                    if (!res.ok) {
                        var firstErr = (data && data.errors) ? Object.values(data.errors).flat()[0] : null;
                        errEl.textContent = firstErr || (data && data.message) || 'Could not add supplier.';
                        errEl.classList.remove('hidden');
                        syncAddBtn();
                        return;
                    }
                    var newId = String(data.id || '');
                    var newLabel = String(data.name || nm);
                    var newAddr = String(data.address || newAddrInp.value || '').trim();
                    document.querySelectorAll('[data-rr-supplier-select]').forEach(function (s) {
                        if (!Array.from(s.options).some(function (opt) { return String(opt.value) === newId; })) {
                            var opt = document.createElement('option');
                            opt.value = newId;
                            opt.textContent = newLabel;
                            opt.dataset.name = newLabel;
                            opt.dataset.address = newAddr;
                            s.appendChild(opt);
                        }
                    });
                    selectSupplierOption(newId, newLabel, newAddr);
                    closeMenu();
                } catch (e) {
                    errEl.textContent = 'Network error while adding supplier.';
                    errEl.classList.remove('hidden');
                    syncAddBtn();
                }
            });

            document.addEventListener('click', function (ev) {
                if (!menu || menu.classList.contains('hidden')) return;
                if (menu.contains(ev.target)) return;
                if (activeBtn && activeBtn.contains(ev.target)) return;
                closeMenu();
            });
            document.addEventListener('keydown', function (ev) {
                if (ev.key === 'Escape' && menu && !menu.classList.contains('hidden')) closeMenu();
            });

            menu._rrRender = function () {
                searchInp.value = '';
                newNameInp.value = '';
                newAddrInp.value = '';
                errEl.classList.add('hidden');
                dupeEl.classList.add('hidden');
                renderList();
                syncAddBtn();
                setTimeout(function () { searchInp.focus(); }, 10);
            };
            return menu;
        }

        window.rrOpenSupplierPicker = function (btn) {
            if (!btn) return;
            var cell = btn.closest('[data-rr-supplier-cell]');
            var sel = cell ? cell.querySelector('[data-rr-supplier-select]') : null;
            if (!sel || sel.disabled) return;
            var m = ensureMenu();
            if (activeBtn === btn && !m.classList.contains('hidden')) {
                closeMenu();
                return;
            }
            activeBtn = btn;
            activeSel = sel;
            activeHeaderSheet = null;
            var rect = btn.getBoundingClientRect();
            var menuH = 340;
            var spaceBelow = window.innerHeight - rect.bottom;
            var openUp = spaceBelow < menuH && rect.top > spaceBelow;
            var top = openUp ? Math.max(12, rect.top - menuH - 6) : Math.min(window.innerHeight - 60, rect.bottom + 6);
            var left = Math.min(Math.max(12, rect.left), Math.max(12, window.innerWidth - 300));
            m.style.top = Math.round(top) + 'px';
            m.style.left = Math.round(left) + 'px';
            m.classList.remove('hidden');
            m._rrRender();
        };

        window.rrOpenHeaderSupplierPicker = function (triggerEl) {
            if (!triggerEl) return;
            var sheet = triggerEl.closest('.rr-print-sheet');
            if (!sheet) return;
            var fromInp = sheet.querySelector('[name="receiving_report_received_from"]');
            if (fromInp && fromInp.readOnly) return;
            var firstSel = sheet.querySelector('[data-rr-supplier-select]');
            if (!firstSel) return;
            var m = ensureMenu();
            if (activeBtn === triggerEl && !m.classList.contains('hidden')) {
                closeMenu();
                return;
            }
            activeBtn = triggerEl;
            activeSel = firstSel;
            activeHeaderSheet = sheet;
            var rect = triggerEl.getBoundingClientRect();
            var menuH = 340;
            var spaceBelow = window.innerHeight - rect.bottom;
            var openUp = spaceBelow < menuH && rect.top > spaceBelow;
            var top = openUp ? Math.max(12, rect.top - menuH - 6) : Math.min(window.innerHeight - 60, rect.bottom + 6);
            var left = Math.min(Math.max(12, rect.left), Math.max(12, window.innerWidth - 300));
            m.style.top = Math.round(top) + 'px';
            m.style.left = Math.round(left) + 'px';
            m.classList.remove('hidden');
            m._rrRender();
        };
    })();

    (function initRrBrandPicker() {
        if (window.__rrBrandPickerInit) return;
        window.__rrBrandPickerInit = true;
        window.__rrBrandCatalog = Array.isArray(window.__rrBrandCatalog) && window.__rrBrandCatalog.length
            ? window.__rrBrandCatalog
            : @js($rrBrandNames);
        var activeBtn = null;
        var activeInp = null;
        var activeSlotCallback = null;
        var activeSlotValue = '';
        var menu = null;
        var quickStoreUrl = @js(route('purchaser.brands.quick-store'));
        var csrfToken = @js(csrf_token());

        function closeMenu() {
            if (menu) menu.classList.add('hidden');
            activeBtn = null;
            activeInp = null;
            activeSlotCallback = null;
            activeSlotValue = '';
        }

        function applyPickedBrand(value) {
            if (typeof activeSlotCallback === 'function') {
                activeSlotCallback(String(value || '').trim());
                return;
            }
            if (activeBtn) setBrandOnCell(activeBtn.closest('[data-rr-brand-cell]'), value);
        }

        function setBrandOnCell(cell, value) {
            if (!cell) return;
            var val = String(value || '').trim();
            var inp = cell.querySelector('[data-rr-brand-single]');
            if (inp) {
                inp.value = val;
                inp.dispatchEvent(new Event('input', { bubbles: true }));
            }
            var lbl = cell.querySelector('[data-rr-brand-btn-label]');
            if (lbl) {
                lbl.textContent = val || 'Select brand';
                lbl.classList.toggle('font-medium', !!val);
                lbl.classList.toggle('text-slate-800', !!val);
                lbl.classList.toggle('text-slate-400', !val);
            }
            var disp = cell.querySelector('[data-rr-brand-display]');
            if (disp) disp.textContent = val || '—';
        }

        function ensureMenu() {
            if (menu) return menu;
            menu = document.createElement('div');
            menu.id = 'rrBrandPickerMenu';
            menu.className = 'fixed z-[12000] hidden w-64 overflow-hidden rounded-xl border border-slate-200 bg-white text-left shadow-[0_18px_48px_rgba(15,23,42,0.24)]';
            menu.innerHTML =
                '<div class="border-b border-slate-100 p-2.5">' +
                    '<input type="text" data-rr-br-search placeholder="Search brands..." class="w-full rounded-lg border border-blue-400 bg-white px-2.5 py-1.5 text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0025cc] focus:outline-none">' +
                '</div>' +
                '<div data-rr-br-list class="max-h-48 overflow-y-auto py-1"></div>' +
                '<div class="border-t border-slate-100 bg-slate-50/80 p-2.5 space-y-1.5">' +
                    '<div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Add New Brand</div>' +
                    '<div class="flex items-center gap-1.5">' +
                        '<input type="text" data-rr-br-new placeholder="New brand name" class="min-w-0 flex-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0025cc] focus:outline-none">' +
                        '<button type="button" data-rr-br-add-btn class="shrink-0 whitespace-nowrap rounded-lg bg-[#0025cc] px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-[#001da8] disabled:cursor-not-allowed disabled:opacity-40">Add</button>' +
                    '</div>' +
                    '<p data-rr-br-dupe class="hidden text-[11px] font-medium text-amber-700">Already exists — click “Use existing” to select it.</p>' +
                    '<p data-rr-br-err class="hidden text-[11px] font-medium text-rose-600"></p>' +
                '</div>';
            document.body.appendChild(menu);

            var searchInp = menu.querySelector('[data-rr-br-search]');
            var listEl = menu.querySelector('[data-rr-br-list]');
            var newInp = menu.querySelector('[data-rr-br-new]');
            var addBtn = menu.querySelector('[data-rr-br-add-btn]');
            var dupeEl = menu.querySelector('[data-rr-br-dupe]');
            var errEl = menu.querySelector('[data-rr-br-err]');

            function findDupe(rawName) {
                var norm = String(rawName || '').trim().replace(/\s+/g, ' ').toLowerCase();
                if (!norm) return null;
                return (window.__rrBrandCatalog || []).find(function (b) {
                    return String(b || '').trim().replace(/\s+/g, ' ').toLowerCase() === norm;
                }) || null;
            }

            function syncAddBtn() {
                var nm = String(newInp.value || '').trim();
                var dupe = findDupe(nm);
                addBtn.disabled = !nm;
                if (dupe) {
                    addBtn.textContent = 'Use existing';
                    addBtn.className = 'shrink-0 whitespace-nowrap rounded-lg bg-amber-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-amber-700';
                    dupeEl.classList.remove('hidden');
                } else {
                    addBtn.textContent = 'Add';
                    addBtn.className = 'shrink-0 whitespace-nowrap rounded-lg bg-[#0025cc] px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-[#001da8] disabled:cursor-not-allowed disabled:opacity-40';
                    dupeEl.classList.add('hidden');
                }
            }

            function renderList() {
                var q = String(searchInp.value || '').trim().toLowerCase();
                var curVal = typeof activeSlotCallback === 'function'
                    ? String(activeSlotValue || '').trim()
                    : (activeInp ? String(activeInp.value || '').trim() : '');
                var opts = (window.__rrBrandCatalog || []).filter(function (b) {
                    return !q || String(b || '').toLowerCase().indexOf(q) !== -1;
                });
                listEl.innerHTML = '';
                if (curVal !== '' && !q) {
                    var clr = document.createElement('button');
                    clr.type = 'button';
                    clr.className = 'flex w-full items-center justify-between px-3 py-1.5 text-left text-[11px] font-medium text-slate-400 transition hover:bg-slate-50 hover:text-slate-600';
                    clr.textContent = 'Clear brand';
                    clr.addEventListener('click', function () {
                        applyPickedBrand('');
                        closeMenu();
                    });
                    listEl.appendChild(clr);
                }
                if (!opts.length) {
                    var empty = document.createElement('div');
                    empty.className = 'px-3 py-3 text-center text-[11px] text-slate-400';
                    empty.textContent = 'No matching brands found.';
                    listEl.appendChild(empty);
                    return;
                }
                opts.forEach(function (bName) {
                    var b = document.createElement('button');
                    b.type = 'button';
                    var selected = curVal.toLowerCase() === String(bName).toLowerCase();
                    b.className = 'flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-xs transition hover:bg-slate-50 ' + (selected ? 'bg-blue-50/70 font-semibold text-[#0025cc]' : 'text-slate-700');
                    var sp = document.createElement('span');
                    sp.className = 'min-w-0 flex-1 break-words';
                    sp.textContent = bName;
                    b.appendChild(sp);
                    if (selected) {
                        var ck = document.createElement('span');
                        ck.className = 'shrink-0 text-[11px] font-bold';
                        ck.textContent = '✓';
                        b.appendChild(ck);
                    }
                    b.addEventListener('click', function () {
                        applyPickedBrand(bName);
                        closeMenu();
                    });
                    listEl.appendChild(b);
                });
            }

            searchInp.addEventListener('input', renderList);
            newInp.addEventListener('input', function () {
                errEl.classList.add('hidden');
                syncAddBtn();
            });
            newInp.addEventListener('keydown', function (ev) {
                if (ev.key === 'Enter') { ev.preventDefault(); addBtn.click(); }
            });

            addBtn.addEventListener('click', async function () {
                if (!activeBtn) return;
                var nm = String(newInp.value || '').trim();
                if (!nm) return;
                var dupe = findDupe(nm);
                if (dupe) {
                    applyPickedBrand(dupe);
                    closeMenu();
                    return;
                }
                addBtn.disabled = true;
                addBtn.textContent = '...';
                errEl.classList.add('hidden');
                try {
                    var res = await fetch(quickStoreUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        body: JSON.stringify({ brand_name: nm }),
                    });
                    var data = await res.json().catch(function () { return {}; });
                    if (!res.ok) {
                        var firstErr = (data && data.errors) ? Object.values(data.errors).flat()[0] : null;
                        errEl.textContent = firstErr || (data && data.message) || 'Could not add brand.';
                        errEl.classList.remove('hidden');
                        syncAddBtn();
                        return;
                    }
                    var label = String(data.label || nm).trim();
                    if (!(window.__rrBrandCatalog || []).some(function (b) { return String(b).toLowerCase() === label.toLowerCase(); })) {
                        window.__rrBrandCatalog.push(label);
                        window.__rrBrandCatalog.sort(function (a, b) { return String(a).localeCompare(String(b)); });
                    }
                    applyPickedBrand(label);
                    closeMenu();
                } catch (e) {
                    errEl.textContent = 'Network error while adding brand.';
                    errEl.classList.remove('hidden');
                    syncAddBtn();
                }
            });

            document.addEventListener('click', function (ev) {
                if (!menu || menu.classList.contains('hidden')) return;
                if (menu.contains(ev.target)) return;
                if (activeBtn && activeBtn.contains(ev.target)) return;
                closeMenu();
            });
            document.addEventListener('keydown', function (ev) {
                if (ev.key === 'Escape' && menu && !menu.classList.contains('hidden')) closeMenu();
            });

            menu._rrRender = function () {
                searchInp.value = '';
                newInp.value = '';
                errEl.classList.add('hidden');
                dupeEl.classList.add('hidden');
                renderList();
                syncAddBtn();
                setTimeout(function () { searchInp.focus(); }, 10);
            };
            return menu;
        }

        window.rrOpenBrandPicker = function (btn) {
            if (!btn) return;
            var cell = btn.closest('[data-rr-brand-cell]');
            var inp = cell ? cell.querySelector('[data-rr-brand-single]') : null;
            if (!inp) return;
            var m = ensureMenu();
            if (activeBtn === btn && !m.classList.contains('hidden')) {
                closeMenu();
                return;
            }
            activeBtn = btn;
            activeInp = inp;
            activeSlotCallback = null;
            activeSlotValue = '';
            var rect = btn.getBoundingClientRect();
            var menuH = 310;
            var spaceBelow = window.innerHeight - rect.bottom;
            var openUp = spaceBelow < menuH && rect.top > spaceBelow;
            var top = openUp ? Math.max(12, rect.top - menuH - 6) : Math.min(window.innerHeight - 60, rect.bottom + 6);
            var left = Math.min(Math.max(12, rect.left), Math.max(12, window.innerWidth - 270));
            m.style.top = Math.round(top) + 'px';
            m.style.left = Math.round(left) + 'px';
            m.classList.remove('hidden');
            m._rrRender();
        };

        window.rrOpenBrandPickerForSlot = function (btn, currentValue, onPick) {
            if (!btn) return;
            var m = ensureMenu();
            if (activeBtn === btn && !m.classList.contains('hidden')) {
                closeMenu();
                return;
            }
            activeBtn = btn;
            activeInp = null;
            activeSlotValue = String(currentValue || '');
            activeSlotCallback = onPick;
            var rect = btn.getBoundingClientRect();
            var menuH = 310;
            var spaceBelow = window.innerHeight - rect.bottom;
            var openUp = spaceBelow < menuH && rect.top > spaceBelow;
            var top = openUp ? Math.max(12, rect.top - menuH - 6) : Math.min(window.innerHeight - 60, rect.bottom + 6);
            var left = Math.min(Math.max(12, rect.left), Math.max(12, window.innerWidth - 270));
            m.style.top = Math.round(top) + 'px';
            m.style.left = Math.round(left) + 'px';
            m.classList.remove('hidden');
            m._rrRender();
        };
    })();

    (function initRrUnitPicker() {
        if (window.__rrUnitPickerInit) return;
        window.__rrUnitPickerInit = true;
        var initialUnits = @js(collect($uomNames ?? [])->values()->all());
        window.__rrUomCatalog = Array.isArray(window.__rrUomCatalog) && window.__rrUomCatalog.length
            ? window.__rrUomCatalog
            : (initialUnits.length ? initialUnits : ['pcs', 'unit', 'set', 'box', 'pack', 'lot']);
        var activeBtn = null;
        var activeInp = null;
        var activeSlotCallback = null;
        var activeSlotValue = '';
        var menu = null;
        var quickStoreUrl = @js(\Illuminate\Support\Facades\Route::has(($pp ?? \App\Support\ProcurementPortal::prefix()).'.uom.quick-store')
            ? route(($pp ?? \App\Support\ProcurementPortal::prefix()).'.uom.quick-store')
            : route('purchaser.uom.quick-store'));
        var csrfToken = @js(csrf_token());

        function closeMenu() {
            if (menu) menu.classList.add('hidden');
            activeBtn = null;
            activeInp = null;
            activeSlotCallback = null;
            activeSlotValue = '';
        }

        function syncUnitCellLabel(cell, value) {
            if (!cell) return;
            var val = String(value || '').trim();
            var lbl = cell.querySelector('[data-rr-unit-btn-label]');
            if (lbl) {
                lbl.textContent = val || 'Unit';
                lbl.classList.toggle('font-medium', !!val);
                lbl.classList.toggle('text-slate-800', !!val);
                lbl.classList.toggle('text-slate-400', !val);
            }
            var disp = cell.querySelector('[data-rr-unit-display]');
            if (disp) disp.textContent = val || '—';
        }

        function setUnitOnCell(cell, value) {
            if (!cell) return;
            var val = String(value || '').trim();
            var inp = cell.querySelector('[data-rr-unit-single]');
            if (inp) {
                inp.value = val;
                inp.dispatchEvent(new Event('input', { bubbles: true }));
            }
            syncUnitCellLabel(cell, val);
        }

        function applyPickedUnit(value) {
            if (typeof activeSlotCallback === 'function') {
                activeSlotCallback(String(value || '').trim());
                return;
            }
            if (activeBtn) setUnitOnCell(activeBtn.closest('[data-rr-unit-cell]'), value);
        }

        document.addEventListener('input', function (ev) {
            var target = ev.target;
            if (!target || !target.hasAttribute || !target.hasAttribute('data-rr-unit-single')) return;
            syncUnitCellLabel(target.closest('[data-rr-unit-cell]'), target.value);
        }, true);

        window.addEventListener('prism-uom-added', function (ev) {
            var name = String((ev && ev.detail && ev.detail.name) || '').trim();
            if (!name) return;
            if (!(window.__rrUomCatalog || []).some(function (u) { return String(u).toLowerCase() === name.toLowerCase(); })) {
                window.__rrUomCatalog.push(name);
                window.__rrUomCatalog.sort(function (a, b) { return String(a).localeCompare(String(b), undefined, { sensitivity: 'base' }); });
            }
        });

        function ensureMenu() {
            if (menu) return menu;
            menu = document.createElement('div');
            menu.id = 'rrUnitPickerMenu';
            menu.className = 'fixed z-[12000] hidden w-64 overflow-hidden rounded-xl border border-slate-200 bg-white text-left shadow-[0_18px_48px_rgba(15,23,42,0.24)]';
            menu.innerHTML =
                '<div class="border-b border-slate-100 p-2.5">' +
                    '<input type="text" data-rr-uom-search placeholder="Search units..." class="w-full rounded-lg border border-blue-400 bg-white px-2.5 py-1.5 text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0025cc] focus:outline-none">' +
                '</div>' +
                '<div data-rr-uom-list class="max-h-48 overflow-y-auto py-1"></div>' +
                '<div class="border-t border-slate-100 bg-slate-50/80 p-2.5 space-y-1.5">' +
                    '<div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Add New Unit</div>' +
                    '<div class="flex items-center gap-1.5">' +
                        '<input type="text" data-rr-uom-new placeholder="New unit name" maxlength="50" class="min-w-0 flex-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0025cc] focus:outline-none">' +
                        '<button type="button" data-rr-uom-add-btn class="shrink-0 whitespace-nowrap rounded-lg bg-[#0025cc] px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-[#001da8] disabled:cursor-not-allowed disabled:opacity-40">Add</button>' +
                    '</div>' +
                    '<p data-rr-uom-dupe class="hidden text-[11px] font-medium text-amber-700">Already exists — click “Use existing” to select it.</p>' +
                    '<p data-rr-uom-err class="hidden text-[11px] font-medium text-rose-600"></p>' +
                '</div>';
            document.body.appendChild(menu);

            var searchInp = menu.querySelector('[data-rr-uom-search]');
            var listEl = menu.querySelector('[data-rr-uom-list]');
            var newInp = menu.querySelector('[data-rr-uom-new]');
            var addBtn = menu.querySelector('[data-rr-uom-add-btn]');
            var dupeEl = menu.querySelector('[data-rr-uom-dupe]');
            var errEl = menu.querySelector('[data-rr-uom-err]');

            function findDupe(rawName) {
                var norm = String(rawName || '').trim().replace(/\s+/g, ' ').toLowerCase();
                if (!norm) return null;
                return (window.__rrUomCatalog || []).find(function (u) {
                    return String(u || '').trim().replace(/\s+/g, ' ').toLowerCase() === norm;
                }) || null;
            }

            function syncAddBtn() {
                var nm = String(newInp.value || '').trim();
                var dupe = findDupe(nm);
                addBtn.disabled = !nm;
                if (dupe) {
                    addBtn.textContent = 'Use existing';
                    addBtn.className = 'shrink-0 whitespace-nowrap rounded-lg bg-amber-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-amber-700';
                    dupeEl.classList.remove('hidden');
                } else {
                    addBtn.textContent = 'Add';
                    addBtn.className = 'shrink-0 whitespace-nowrap rounded-lg bg-[#0025cc] px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-[#001da8] disabled:cursor-not-allowed disabled:opacity-40';
                    dupeEl.classList.add('hidden');
                }
            }

            function renderList() {
                var q = String(searchInp.value || '').trim().toLowerCase();
                var curVal = typeof activeSlotCallback === 'function'
                    ? String(activeSlotValue || '').trim()
                    : (activeInp ? String(activeInp.value || '').trim() : '');
                var opts = (window.__rrUomCatalog || []).filter(function (u) {
                    return !q || String(u || '').toLowerCase().indexOf(q) !== -1;
                });
                listEl.innerHTML = '';
                if (curVal !== '' && !q) {
                    var clr = document.createElement('button');
                    clr.type = 'button';
                    clr.className = 'flex w-full items-center justify-between px-3 py-1.5 text-left text-[11px] font-medium text-slate-400 transition hover:bg-slate-50 hover:text-slate-600';
                    clr.textContent = 'Clear unit';
                    clr.addEventListener('click', function () {
                        applyPickedUnit('');
                        closeMenu();
                    });
                    listEl.appendChild(clr);
                }
                if (!opts.length) {
                    var empty = document.createElement('div');
                    empty.className = 'px-3 py-3 text-center text-[11px] text-slate-400';
                    empty.textContent = 'No matching units found.';
                    listEl.appendChild(empty);
                    return;
                }
                opts.forEach(function (uName) {
                    var b = document.createElement('button');
                    b.type = 'button';
                    var selected = curVal.toLowerCase() === String(uName).toLowerCase();
                    b.className = 'flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-xs transition hover:bg-slate-50 ' + (selected ? 'bg-blue-50/70 font-semibold text-[#0025cc]' : 'text-slate-700');
                    var sp = document.createElement('span');
                    sp.className = 'min-w-0 flex-1 break-words';
                    sp.textContent = uName;
                    b.appendChild(sp);
                    if (selected) {
                        var ck = document.createElement('span');
                        ck.className = 'shrink-0 text-[11px] font-bold';
                        ck.textContent = '✓';
                        b.appendChild(ck);
                    }
                    b.addEventListener('click', function () {
                        applyPickedUnit(uName);
                        closeMenu();
                    });
                    listEl.appendChild(b);
                });
            }

            searchInp.addEventListener('input', renderList);
            newInp.addEventListener('input', function () {
                errEl.classList.add('hidden');
                syncAddBtn();
            });
            newInp.addEventListener('keydown', function (ev) {
                if (ev.key === 'Enter') { ev.preventDefault(); addBtn.click(); }
            });

            addBtn.addEventListener('click', async function () {
                if (!activeBtn) return;
                var nm = String(newInp.value || '').trim();
                if (!nm) return;
                var dupe = findDupe(nm);
                if (dupe) {
                    applyPickedUnit(dupe);
                    closeMenu();
                    return;
                }
                addBtn.disabled = true;
                addBtn.textContent = '...';
                errEl.classList.add('hidden');
                try {
                    var res = await fetch(quickStoreUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        body: JSON.stringify({ uom_name: nm }),
                    });
                    var data = await res.json().catch(function () { return {}; });
                    if (!res.ok) {
                        var firstErr = (data && data.errors) ? Object.values(data.errors).flat()[0] : null;
                        errEl.textContent = firstErr || (data && data.message) || 'Could not add unit.';
                        errEl.classList.remove('hidden');
                        syncAddBtn();
                        return;
                    }
                    var label = String(data.label || nm).trim();
                    if (!(window.__rrUomCatalog || []).some(function (u) { return String(u).toLowerCase() === label.toLowerCase(); })) {
                        window.__rrUomCatalog.push(label);
                        window.__rrUomCatalog.sort(function (a, b) { return String(a).localeCompare(String(b), undefined, { sensitivity: 'base' }); });
                    }
                    window.dispatchEvent(new CustomEvent('prism-uom-added', { detail: { name: label } }));
                    applyPickedUnit(label);
                    closeMenu();
                } catch (e) {
                    errEl.textContent = 'Network error while adding unit.';
                    errEl.classList.remove('hidden');
                    syncAddBtn();
                }
            });

            document.addEventListener('click', function (ev) {
                if (!menu || menu.classList.contains('hidden')) return;
                if (menu.contains(ev.target)) return;
                if (activeBtn && activeBtn.contains(ev.target)) return;
                closeMenu();
            });
            document.addEventListener('keydown', function (ev) {
                if (ev.key === 'Escape' && menu && !menu.classList.contains('hidden')) closeMenu();
            });

            menu._rrRender = function () {
                searchInp.value = '';
                newInp.value = '';
                errEl.classList.add('hidden');
                dupeEl.classList.add('hidden');
                renderList();
                syncAddBtn();
                setTimeout(function () { searchInp.focus(); }, 10);
            };
            return menu;
        }

        window.rrOpenUnitPicker = function (btn) {
            if (!btn) return;
            var cell = btn.closest('[data-rr-unit-cell]');
            var inp = cell ? cell.querySelector('[data-rr-unit-single]') : null;
            if (!inp) return;
            var m = ensureMenu();
            if (activeBtn === btn && !m.classList.contains('hidden')) {
                closeMenu();
                return;
            }
            activeBtn = btn;
            activeInp = inp;
            activeSlotCallback = null;
            activeSlotValue = '';
            var rect = btn.getBoundingClientRect();
            var menuH = 310;
            var spaceBelow = window.innerHeight - rect.bottom;
            var openUp = spaceBelow < menuH && rect.top > spaceBelow;
            var top = openUp ? Math.max(12, rect.top - menuH - 6) : Math.min(window.innerHeight - 60, rect.bottom + 6);
            var left = Math.min(Math.max(12, rect.left), Math.max(12, window.innerWidth - 270));
            m.style.top = Math.round(top) + 'px';
            m.style.left = Math.round(left) + 'px';
            m.classList.remove('hidden');
            m._rrRender();
        };

        window.rrOpenUnitPickerForSlot = function (btn, currentValue, onPick) {
            if (!btn) return;
            var m = ensureMenu();
            if (activeBtn === btn && !m.classList.contains('hidden')) {
                closeMenu();
                return;
            }
            activeBtn = btn;
            activeInp = null;
            activeSlotValue = String(currentValue || '');
            activeSlotCallback = onPick;
            var rect = btn.getBoundingClientRect();
            var menuH = 310;
            var spaceBelow = window.innerHeight - rect.bottom;
            var openUp = spaceBelow < menuH && rect.top > spaceBelow;
            var top = openUp ? Math.max(12, rect.top - menuH - 6) : Math.min(window.innerHeight - 60, rect.bottom + 6);
            var left = Math.min(Math.max(12, rect.left), Math.max(12, window.innerWidth - 270));
            m.style.top = Math.round(top) + 'px';
            m.style.left = Math.round(left) + 'px';
            m.classList.remove('hidden');
            m._rrRender();
        };
    })();

    window.rrSyncOrFromItems = function (root, sourceName) {
        var sheet = (root && root.classList && root.classList.contains('rr-print-sheet')) ? root : paperRoot(root);
        if (!sheet || sheet.dataset.rrSupplierVisible !== '1') return;

        var total = 0;
        var hasAnyPrice = false;
        var activeRows = [];
        sheet.querySelectorAll('[data-rr-row]').forEach(function (row) {
            var qEl = row.querySelector('[name$="[quantity]"]');
            var pEl = row.querySelector('[name$="[unit_price]"]');
            var q = qEl ? parseFloat(String(qEl.value || '').replace(/,/g, '')) : 0;
            var p = pEl ? parseFloat(String(pEl.value || '').replace(/,/g, '')) : 0;
            if (!Number.isNaN(p) && p > 0) hasAnyPrice = true;
            if (!Number.isNaN(q) && q > 0 && pEl) {
                activeRows.push({ row: row, q: q, pEl: pEl });
            }
            if (!Number.isNaN(q) && q > 0 && !Number.isNaN(p) && p > 0) {
                total += q * p;
            }
        });
        total = Math.round(total * 100) / 100;

        var orInp = sheet.querySelector('[name="receiving_report_or_amount"]');
        var checkInp = sheet.querySelector('[name="receiving_report_check_amount"]');
        var checkVal = checkInp ? parseFloat(String(checkInp.value || '').replace(/,/g, '')) : NaN;
        var hasCheck = !Number.isNaN(checkVal) && checkVal > 0;

        // If user edited a row's unit cost or received quantity, auto-sync OR Amount (Actual Spend) & Change.
        if (
            sourceName
            && (sourceName.endsWith('[unit_price]') || sourceName.endsWith('[quantity]'))
            && orInp
            && !orInp.readOnly
            && !orInp.disabled
            && total > 0
            && (!hasCheck || total <= checkVal + 0.009)
        ) {
            var curOr = parseFloat(String(orInp.value || '').replace(/,/g, ''));
            if (Number.isNaN(curOr) || Math.abs(curOr - total) > 0.009) {
                orInp.value = total.toFixed(2);
                orInp.dispatchEvent(new Event('input', { bubbles: true }));
            }
        }

        var orVal = orInp ? parseFloat(String(orInp.value || '').replace(/,/g, '')) : NaN;
        var hasOr = !Number.isNaN(orVal) && orVal > 0;

        var masterCap = hasOr ? orVal : (hasCheck ? checkVal : NaN);
        var capLabel = hasOr ? 'OR Amount' : 'released funds';
        var over = !Number.isNaN(masterCap) && masterCap > 0 && hasAnyPrice && total > masterCap + 0.009;
        sheet.dataset.rrOverBudget = over ? '1' : '0';

        var banner = sheet.querySelector('[data-rr-budget-error-banner]');
        if (banner) {
            if (over) {
                var fmtPeso = function (v) { return '₱' + Number(v).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
                banner.innerHTML = '';
                var msgSpan = document.createElement('span');
                msgSpan.textContent = 'Items total (' + fmtPeso(total) + ') exceeds the ' + capLabel + ' of ' + fmtPeso(masterCap) + '. Please adjust the unit cost(s).';
                banner.appendChild(msgSpan);

                if (activeRows.length === 1 && activeRows[0].q > 0 && !activeRows[0].pEl.readOnly && !activeRows[0].pEl.disabled) {
                    var suggested = Math.round((masterCap / activeRows[0].q) * 100) / 100;
                    if (suggested > 0) {
                        var fixBtn = document.createElement('button');
                        fixBtn.type = 'button';
                        fixBtn.className = 'ml-2 inline-flex items-center rounded-md bg-rose-700 px-2.5 py-0.5 text-[11px] font-semibold text-white transition hover:bg-rose-800';
                        fixBtn.textContent = 'Set unit cost to ' + fmtPeso(suggested);
                        fixBtn.addEventListener('click', function () {
                            activeRows[0].pEl.value = suggested.toFixed(2);
                            activeRows[0].pEl.dispatchEvent(new Event('input', { bubbles: true }));
                            activeRows[0].pEl.dispatchEvent(new Event('blur', { bubbles: true }));
                            window.rrSyncOrFromItems(sheet);
                        });
                        banner.appendChild(fixBtn);
                    }
                }
                banner.classList.remove('hidden');
            } else {
                banner.textContent = '';
                banner.classList.add('hidden');
            }
        }
        sheet.querySelectorAll('[data-rr-unit-price-cell]').forEach(function (td) {
            td.classList.toggle('bg-rose-50', over);
        });
    };

    window.rrIsOverBudget = function (root) {
        var sheet = (root && root.classList && root.classList.contains('rr-print-sheet')) ? root : (root && root.querySelector ? root.querySelector('.rr-print-sheet') : null);
        if (!sheet) return false;
        window.rrSyncOrFromItems(sheet);
        return sheet.dataset.rrOverBudget === '1';
    };

    window.rrClearInlineErrors = function (root) {
        var scope = root || document;
        scope.querySelectorAll('[data-rr-err]').forEach(function (el) {
            el.textContent = '';
            el.classList.add('hidden');
        });
        var orCard = scope.querySelector('.rr-or-card');
        if (orCard) orCard.classList.remove('ring-2', 'ring-rose-400');
    };

    window.rrShowInlineErrors = function (root, errors) {
        var scope = root || document;
        window.rrClearInlineErrors(scope);
        var firstEl = null;
        Object.keys(errors || {}).forEach(function (key) {
            var msg = errors[key];
            if (!msg) return;
            var nodes = scope.querySelectorAll('[data-rr-err="' + key + '"]');
            var el = null;
            var hostVisible = function (node) {
                var parent = node.parentElement;
                while (parent && parent !== document.documentElement) {
                    var style = window.getComputedStyle(parent);
                    if (style.display === 'none' || style.visibility === 'hidden') return false;
                    parent = parent.parentElement;
                }
                return true;
            };
            nodes.forEach(function (node) {
                if (!el && hostVisible(node)) el = node;
            });
            if (!el && nodes.length) el = nodes[0];
            if (el) {
                el.textContent = msg;
                el.classList.remove('hidden');
                if (!firstEl) firstEl = el;
            }
            if (key === 'or_file' || key === 'or_number' || key === 'or_amount') {
                var orCard = scope.querySelector('.rr-or-card');
                if (orCard) {
                    orCard.classList.add('ring-2', 'ring-rose-400');
                    if (orCard._x_dataStack && orCard._x_dataStack[0]) {
                        orCard._x_dataStack[0].orOpen = true;
                    }
                }
            }
        });
        if (firstEl) {
            firstEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        return !!firstEl;
    };

    if (!window.__rrOrAutoSyncBound) {
        window.__rrOrAutoSyncBound = true;
        var onBudgetFieldChange = function (ev) {
            var t = ev.target;
            if (!t || !t.name) return;
            if (t.name.endsWith('[unit_price]') || t.name.endsWith('[quantity]') || t.name === 'receiving_report_or_amount') {
                window.rrSyncOrFromItems(t, t.name);
            }
            var sheet = paperRoot(t);
            if (!sheet) return;
            var errMap = {
                receiving_report_received_from: 'received_from',
                receiving_report_invoice_no: 'doc_ref',
                receiving_report_dr_no: 'doc_ref',
                receiving_report_or_number: 'or_number',
                receiving_report_or_amount: 'or_amount',
                or_attachment: 'or_file',
                'or_attachments[]': 'or_file',
            };
            var k = errMap[t.name];
            if (!k && /\[(article|unit|quantity|damaged_qty|serial_number)\]$/.test(t.name)) k = 'items';
            if (k) {
                sheet.querySelectorAll('[data-rr-err="' + k + '"]').forEach(function (eEl) {
                    eEl.textContent = '';
                    eEl.classList.add('hidden');
                });
                if (k === 'or_file' || k === 'or_number' || k === 'or_amount') {
                    var oc = sheet.querySelector('.rr-or-card');
                    if (oc) oc.classList.remove('ring-2', 'ring-rose-400');
                }
            }
        };
        document.addEventListener('input', onBudgetFieldChange);
        document.addEventListener('change', onBudgetFieldChange);
    }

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
@if($secondCountEditable)
@pushOnce('scripts')
<script>
(function () {
    if (window.__rrSecondCountEditorInit) return;
    window.__rrSecondCountEditorInit = true;

    function parseSerials(raw) {
        return String(raw || '')
            .split(/[\r\n,;]+/)
            .map(function (s) { return s.trim(); })
            .filter(function (s) { return s !== ''; });
    }

    function parseDamagedUnits(raw, rec) {
        var out = [];
        String(raw || '').split(/[\s,;]+/).forEach(function (part) {
            var n = parseInt(part, 10);
            if (!isNaN(n) && n >= 1 && n <= rec && out.indexOf(n) === -1) out.push(n);
        });
        out.sort(function (a, b) { return a - b; });
        return out;
    }

    function autoGrow(ta) {
        if (!ta) return;
        ta.style.height = 'auto';
        ta.style.height = Math.max(18, ta.scrollHeight) + 'px';
    }

    function validateSheetSerials(sheet) {
        if (!sheet) return [];
        var inputs = Array.prototype.slice.call(sheet.querySelectorAll('[data-sc-serial-input]'));
        var counts = {};
        inputs.forEach(function (inp) {
            var k = String(inp.value || '').trim().toUpperCase();
            if (k !== '') counts[k] = (counts[k] || 0) + 1;
        });
        var dbMap = (window.__rrDbSerials && typeof window.__rrDbSerials === 'object') ? window.__rrDbSerials : {};
        var sheetRrId = String(sheet.getAttribute('data-sc-sheet') || '');
        var dupes = [];
        var messages = [];
        inputs.forEach(function (inp) {
            var raw = String(inp.value || '').trim();
            var k = raw.toUpperCase();
            var dbEntry = k !== '' ? (dbMap[k] || null) : null;
            var dbOwner = '';
            if (dbEntry && dbEntry.label && (!dbEntry.rr_id || String(dbEntry.rr_id) !== sheetRrId)) {
                dbOwner = String(dbEntry.label);
            }
            var isDupe = k !== '' && (counts[k] > 1 || dbOwner !== '');
            var wrap = inp.parentElement;
            inp.classList.toggle('text-rose-700', isDupe);
            inp.classList.toggle('font-semibold', isDupe);
            if (wrap && wrap.hasAttribute('data-sc-serial-subrow')) {
                wrap.classList.toggle('bg-rose-50', isDupe);
                wrap.classList.toggle('ring-1', isDupe);
                wrap.classList.toggle('ring-inset', isDupe);
                wrap.classList.toggle('ring-rose-400', isDupe);
            }
            if (isDupe && dupes.indexOf(raw) === -1) {
                dupes.push(raw);
                messages.push(raw + (dbOwner ? ' (already exists on ' + dbOwner + ')' : ' (entered more than once)'));
            }
        });
        var banner = sheet.querySelector('[data-sc-serial-dupe-banner]');
        if (banner) {
            if (messages.length > 0) {
                banner.textContent = 'Duplicate serial ' + (messages.length === 1 ? 'number: ' : 'numbers: ') + messages.join(' · ') + '. Each unit must have a unique serial number.';
                banner.classList.remove('hidden');
            } else {
                banner.textContent = '';
                banner.classList.add('hidden');
            }
        }
        return dupes;
    }

    window.rrScHasDuplicateSerials = function (root) {
        var sheets = root ? root.querySelectorAll('[data-sc-sheet]') : document.querySelectorAll('[data-sc-sheet]');
        var all = [];
        sheets.forEach(function (s) {
            validateSheetSerials(s).forEach(function (d) {
                if (all.indexOf(d) === -1) all.push(d);
            });
        });
        return all;
    };

    function updateSheetSummary(sheet) {
        if (!sheet) return;
        var totalGood = 0, totalMissing = 0, totalDamaged = 0;
        var boNotices = [];
        sheet.querySelectorAll('tr[data-sc-row]').forEach(function (row) {
            var ordAttr = row.getAttribute('data-ordered');
            var ord = (ordAttr !== null && ordAttr !== '') ? Math.max(0, parseInt(ordAttr, 10) || 0) : null;
            var recEl = row.querySelector('[data-sc-rec-input]');
            var dmgEl = row.querySelector('[data-sc-dmg-input]');
            var rec = recEl ? Math.max(0, parseInt(recEl.value, 10) || 0) : 0;
            var dmg = dmgEl ? Math.max(0, Math.min(rec, parseInt(dmgEl.value, 10) || 0)) : 0;
            var good = Math.max(0, rec - dmg);
            var miss = ord !== null ? Math.max(0, ord - rec) : 0;
            var scLackingEl = row.querySelector('[data-sc-lacking-display]');
            if (scLackingEl) {
                if (ord !== null) {
                    var scLack = Math.max(0, ord - good);
                    scLackingEl.textContent = String(scLack);
                    scLackingEl.classList.toggle('font-bold', scLack > 0);
                    scLackingEl.classList.toggle('text-amber-700', scLack > 0);
                    scLackingEl.classList.toggle('font-semibold', scLack === 0);
                    scLackingEl.classList.toggle('text-slate-700', scLack === 0);
                } else {
                    scLackingEl.textContent = '—';
                    scLackingEl.classList.remove('font-bold', 'text-amber-700');
                    scLackingEl.classList.add('font-semibold', 'text-slate-400');
                }
            }
            totalGood += good;
            totalDamaged += dmg;
            totalMissing += miss;
            var art = row.getAttribute('data-sc-article') || 'Item';
            if (miss > 0) boNotices.push(miss + ' Missing (' + art + ')');
            if (dmg > 0) boNotices.push(dmg + ' Damaged (' + art + ')');
        });
        var boBanner = sheet.querySelector('[data-sc-bo-notice-banner]');
        if (boBanner) {
            if (boNotices.length > 0) {
                boBanner.textContent = 'Back Order notice: ' + boNotices.join(' · ') + ' — missing and damaged units will be logged as Back Orders.';
                boBanner.classList.remove('hidden');
            } else {
                boBanner.textContent = '';
                boBanner.classList.add('hidden');
            }
        }
        var totalBo = totalMissing + totalDamaged;
        var rrId = sheet.getAttribute('data-sc-sheet') || '';
        var scope = sheet.closest('[data-batch-sc-slide]') || sheet.closest('form') || document;
        var summaryEl = scope.querySelector('[data-sc-summary="' + rrId + '"]');
        if (summaryEl) {
            var resBadge = summaryEl.querySelector('[data-sc-summary-result]');
            var resDot = summaryEl.querySelector('[data-sc-summary-dot]');
            var resText = summaryEl.querySelector('[data-sc-summary-text]');
            var goodEl = summaryEl.querySelector('[data-sc-summary-good]');
            var boEl = summaryEl.querySelector('[data-sc-summary-bo]');
            var okLabel = summaryEl.getAttribute('data-sc-ok-label') || 'Completed';
            var okTone = summaryEl.getAttribute('data-sc-ok-tone') || 'green';
            if (resBadge) {
                resBadge.setAttribute('style', totalBo > 0
                    ? 'background:#fffbeb;color:#b45309;border-color:#fde68a;'
                    : (okTone === 'blue'
                        ? 'background:#eff6ff;color:#1d4ed8;border-color:#bfdbfe;'
                        : 'background:#ecfdf5;color:#047857;border-color:#a7f3d0;'));
            }
            if (resDot) {
                resDot.setAttribute('style', totalBo > 0 ? 'background:#d97706;' : (okTone === 'blue' ? 'background:#2563eb;' : 'background:#059669;'));
            }
            if (resText) resText.textContent = totalBo > 0 ? 'Partial Receive' : okLabel;
            if (goodEl) goodEl.textContent = String(totalGood);
            if (boEl) {
                if (totalBo === 0) {
                    boEl.textContent = 'None';
                    boEl.className = 'font-semibold text-emerald-700';
                } else {
                    var parts = [];
                    if (totalMissing > 0) parts.push(totalMissing + ' missing');
                    if (totalDamaged > 0) parts.push(totalDamaged + ' damaged');
                    boEl.textContent = parts.join(' · ');
                    boEl.className = 'font-semibold text-amber-700';
                }
            }
        }
    }

    function syncSerialHiddenFromSlots(row) {
        var hidden = row.querySelector('[data-sc-serial-hidden]');
        var slots = row.querySelector('[data-sc-serial-slots]');
        if (!hidden || !slots) return;
        var vals = [];
        slots.querySelectorAll('[data-sc-serial-input]').forEach(function (inp) {
            var v = String(inp.value || '').replace(/[\r\n]+/g, '').trim().slice(0, 20);
            if (v !== '') vals.push(v);
        });
        hidden.value = vals.join('\n');
    }

    function renderScRow(row, forceSerials) {
        var sheet = row.closest('[data-sc-sheet]');
        var itemId = row.getAttribute('data-sc-item-id');
        var ordAttr = row.getAttribute('data-ordered');
        var maxOrd = (ordAttr !== null && ordAttr !== '') ? Math.max(0, parseInt(ordAttr, 10) || 0) : 999999;
        var purchaserRec = parseInt(row.getAttribute('data-purchaser-rec') || '0', 10) || 0;
        var recEl = row.querySelector('[data-sc-rec-input]');
        var dmgEl = row.querySelector('[data-sc-dmg-input]');
        var hintEl = row.querySelector('[data-sc-purchaser-hint]');
        var serialHidden = row.querySelector('[data-sc-serial-hidden]');
        var serialSlots = row.querySelector('[data-sc-serial-slots]');
        var dmgUnitsHidden = row.querySelector('[data-sc-damaged-units-hidden]');
        var condSlots = row.querySelector('[data-sc-condition-slots]');
        if (!recEl || !dmgEl || !serialSlots || !condSlots) return;

        var rec = parseInt(recEl.value, 10);
        if (isNaN(rec) || rec < 0) rec = 0;
        if (rec > maxOrd) rec = maxOrd;
        if (String(recEl.value) !== '' && Number(recEl.value) !== rec) recEl.value = String(rec);
        dmgEl.max = String(rec);

        var dmg = parseInt(dmgEl.value, 10);
        if (isNaN(dmg) || dmg < 0) dmg = 0;
        if (dmg > rec) dmg = rec;
        if (String(dmgEl.value) !== '' && Number(dmgEl.value) !== dmg) dmgEl.value = String(dmg);
        dmgEl.classList.toggle('font-bold', dmg > 0);
        dmgEl.classList.toggle('text-red-700', dmg > 0);
        dmgEl.classList.toggle('font-semibold', dmg === 0);
        dmgEl.classList.toggle('text-slate-900', dmg === 0);

        if (hintEl) {
            hintEl.classList.toggle('hidden', rec === purchaserRec);
        }

        // Sync damagedUnits array to match dmg count
        if (!Array.isArray(row._scDmgUnits)) {
            row._scDmgUnits = parseDamagedUnits(dmgUnitsHidden ? dmgUnitsHidden.value : '', rec);
        }
        row._scDmgUnits = row._scDmgUnits.filter(function (n) { return n >= 1 && n <= rec; }).sort(function (a, b) { return a - b; });
        while (row._scDmgUnits.length > dmg) row._scDmgUnits.pop();
        for (var u = 1; u <= rec && row._scDmgUnits.length < dmg; u++) {
            if (row._scDmgUnits.indexOf(u) === -1) row._scDmgUnits.push(u);
        }
        row._scDmgUnits.sort(function (a, b) { return a - b; });
        if (dmgUnitsHidden) dmgUnitsHidden.value = row._scDmgUnits.join(',');

        // Show/hide Damage remarks row
        var remRow = sheet ? sheet.querySelector('tr[data-sc-damage-remarks-row="' + itemId + '"]') : null;
        if (remRow) {
            remRow.classList.toggle('hidden', dmg <= 0);
        }

        // Render Serial slots (skip rebuild if qty & mode unchanged to preserve cursor focus)
        var expanded = row.dataset.scSerialExpanded === '1';
        var renderKey = rec + ':' + (expanded ? '1' : '0');
        if (forceSerials || serialSlots.dataset.scRenderKey !== renderKey) {
            var curSerials = parseSerials(serialHidden ? serialHidden.value : '');
            serialSlots.innerHTML = '';
            serialSlots.dataset.scRenderKey = renderKey;
            var serialCell = serialSlots.closest('td');
            if (serialCell) {
                serialCell.classList.toggle('align-top', rec > 1 && (rec <= 10 || expanded));
                serialCell.classList.toggle('align-middle', !(rec > 1 && (rec <= 10 || expanded)));
            }
            if (rec === 0) {
                var dash = document.createElement('span');
                dash.className = 'block py-1 text-center text-[11px] text-slate-400';
                dash.textContent = '—';
                serialSlots.appendChild(dash);
            } else if (rec === 1) {
                var sWrap = document.createElement('div');
                sWrap.setAttribute('data-sc-serial-subrow', '0');
                sWrap.className = 'flex min-h-[32px] items-center justify-center px-1.5 py-0.5';
                var single = document.createElement('textarea');
                single.rows = 1;
                single.maxLength = 20;
                single.value = (curSerials[0] || '').slice(0, 20);
                single.placeholder = 'SN-001';
                single.setAttribute('data-sc-serial-input', '0');
                single.className = 'block w-full resize-none overflow-hidden break-words [overflow-wrap:anywhere] border-0 bg-transparent py-0 text-center font-mono text-[12px] leading-[1.35] outline-none placeholder:font-sans placeholder:text-slate-300';
                single.addEventListener('keydown', function (ev) { if (ev.key === 'Enter') ev.preventDefault(); });
                single.addEventListener('input', function () {
                    var clean = single.value.replace(/[\r\n]+/g, '').slice(0, 20);
                    if (single.value !== clean) single.value = clean;
                    syncSerialHiddenFromSlots(row);
                    autoGrow(single);
                    validateSheetSerials(sheet);
                });
                sWrap.appendChild(single);
                serialSlots.appendChild(sWrap);
                autoGrow(single);
            } else if (rec > 10 && !expanded) {
                var cWrap = document.createElement('div');
                cWrap.className = 'flex items-center justify-center px-1.5 py-1.5';
                var cBtn = document.createElement('button');
                cBtn.type = 'button';
                cBtn.className = 'inline-flex items-center gap-1 rounded border border-slate-200 bg-slate-50 px-2 py-0.5 text-[10px] font-semibold text-slate-700 hover:bg-slate-100';
                cBtn.textContent = curSerials.length > 0 ? (curSerials.length + ' / ' + rec + ' serials · Edit') : ('Edit serials (' + rec + ')');
                cBtn.addEventListener('click', function () {
                    row.dataset.scSerialExpanded = '1';
                    renderScRow(row, true);
                });
                cWrap.appendChild(cBtn);
                serialSlots.appendChild(cWrap);
            } else {
                var list = document.createElement('div');
                list.className = 'divide-y divide-black/25';
                for (var idx = 0; idx < rec; idx++) {
                    (function (slotIdx) {
                        var sub = document.createElement('div');
                        sub.setAttribute('data-sc-serial-subrow', String(slotIdx));
                        sub.className = 'flex min-h-[36px] items-center justify-center px-1.5 py-1';
                        var inp = document.createElement('textarea');
                        inp.rows = 1;
                        inp.maxLength = 20;
                        inp.value = (curSerials[slotIdx] || '').slice(0, 20);
                        inp.placeholder = 'SN-001';
                        inp.setAttribute('data-sc-serial-input', String(slotIdx));
                        inp.className = 'block w-full resize-none overflow-hidden break-words [overflow-wrap:anywhere] border-0 bg-transparent py-0 text-center font-mono text-[12px] leading-[1.35] outline-none placeholder:font-sans placeholder:text-slate-300';
                        inp.addEventListener('keydown', function (ev) {
                            if (ev.key === 'Enter') {
                                ev.preventDefault();
                                var nextInp = serialSlots.querySelector('[data-sc-serial-input="' + (slotIdx + 1) + '"]');
                                if (nextInp) nextInp.focus();
                            }
                        });
                        inp.addEventListener('input', function () {
                            var clean = inp.value.replace(/[\r\n]+/g, '').slice(0, 20);
                            if (inp.value !== clean) inp.value = clean;
                            syncSerialHiddenFromSlots(row);
                            autoGrow(inp);
                            validateSheetSerials(sheet);
                        });
                        sub.appendChild(inp);
                        list.appendChild(sub);
                        autoGrow(inp);
                    })(idx);
                }
                serialSlots.appendChild(list);
            }
        }

        // Render Condition slots
        condSlots.innerHTML = '';
        var condCell = condSlots.closest('td');
        var showPerUnit = rec > 1 && (rec <= 10 || expanded);
        if (condCell) {
            condCell.classList.toggle('align-top', showPerUnit);
            condCell.classList.toggle('align-middle', !showPerUnit);
        }
        var miss = (ordAttr !== null && ordAttr !== '') ? Math.max(0, maxOrd - rec) : 0;
        if (rec === 0) {
            condSlots.className = 'flex flex-col items-center justify-center gap-1 px-1.5 py-1';
            var sp0 = document.createElement('span');
            sp0.className = 'inline-block rounded bg-amber-50 px-1.5 py-0.5 text-[10px] font-semibold leading-tight text-amber-700';
            sp0.textContent = miss > 0 ? (miss + ' Missing') : 'None';
            condSlots.appendChild(sp0);
        } else if (rec === 1) {
            var isDmg1 = row._scDmgUnits.indexOf(1) !== -1;
            condSlots.className = 'flex flex-col items-center justify-center gap-1 px-1.5 py-1 ' + (isDmg1 ? 'bg-rose-50/50' : '');
            var b1 = document.createElement('button');
            b1.type = 'button';
            b1.title = isDmg1 ? 'Damaged — click to mark Good' : 'Good — click to mark Damaged';
            b1.className = 'cursor-pointer rounded-full border px-2.5 py-0.5 text-[10px] font-semibold leading-none transition ' +
                (isDmg1
                    ? 'border-rose-300 bg-rose-100 text-rose-700 hover:bg-rose-200'
                    : 'border-emerald-200 bg-emerald-50 text-emerald-700 hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700');
            b1.textContent = isDmg1 ? 'Damaged' : 'Good';
            b1.addEventListener('click', function () {
                if (isDmg1) {
                    row._scDmgUnits = [];
                    dmgEl.value = '0';
                } else {
                    row._scDmgUnits = [1];
                    dmgEl.value = '1';
                }
                renderScRow(row, false);
                window.dispatchEvent(new CustomEvent('rr-sc-dirty'));
            });
            condSlots.appendChild(b1);
            if (miss > 0) {
                var m1 = document.createElement('span');
                m1.className = 'inline-block rounded bg-amber-50 px-1.5 py-0.5 text-[10px] font-semibold leading-tight text-amber-700';
                m1.textContent = miss + ' Missing';
                condSlots.appendChild(m1);
            }
        } else if (showPerUnit) {
            condSlots.className = 'w-full text-left';
            var cList = document.createElement('div');
            cList.className = 'divide-y divide-black/25';
            for (var uIdx = 1; uIdx <= rec; uIdx++) {
                (function (uNum) {
                    var isDmg = row._scDmgUnits.indexOf(uNum) !== -1;
                    var sub = document.createElement('div');
                    sub.className = 'flex h-[36px] items-center justify-center px-1.5 ' + (isDmg ? 'bg-rose-50/50' : '');
                    var btn = document.createElement('button');
                    btn.type = 'button';
                    btn.title = isDmg ? 'Damaged — click to mark Good' : 'Good — click to mark Damaged';
                    btn.className = 'cursor-pointer rounded-full border px-2.5 py-0.5 text-[10px] font-semibold leading-none transition ' +
                        (isDmg
                            ? 'border-rose-300 bg-rose-100 text-rose-700 hover:bg-rose-200'
                            : 'border-emerald-200 bg-emerald-50 text-emerald-700 hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700');
                    btn.textContent = isDmg ? 'Damaged' : 'Good';
                    btn.addEventListener('click', function () {
                        var pos = row._scDmgUnits.indexOf(uNum);
                        if (pos >= 0) row._scDmgUnits.splice(pos, 1);
                        else row._scDmgUnits.push(uNum);
                        row._scDmgUnits.sort(function (a, b) { return a - b; });
                        dmgEl.value = String(row._scDmgUnits.length);
                        renderScRow(row, false);
                        window.dispatchEvent(new CustomEvent('rr-sc-dirty'));
                    });
                    sub.appendChild(btn);
                    cList.appendChild(sub);
                })(uIdx);
            }
            condSlots.appendChild(cList);
        } else {
            condSlots.className = 'flex flex-col items-center justify-center gap-1 px-1.5 py-1';
            var goodQ = Math.max(0, rec - dmg);
            if (goodQ > 0) {
                var gs = document.createElement('span');
                gs.className = 'inline-block rounded bg-emerald-50 px-1.5 py-0.5 text-[10px] font-semibold leading-tight text-emerald-700';
                gs.textContent = goodQ + ' Good';
                condSlots.appendChild(gs);
            }
            if (dmg > 0) {
                var ds = document.createElement('span');
                ds.className = 'inline-block rounded bg-rose-50 px-1.5 py-0.5 text-[10px] font-semibold leading-tight text-rose-700';
                ds.textContent = dmg + ' Damaged';
                condSlots.appendChild(ds);
            }
            if (miss > 0) {
                var ms = document.createElement('span');
                ms.className = 'inline-block rounded bg-amber-50 px-1.5 py-0.5 text-[10px] font-semibold leading-tight text-amber-700';
                ms.textContent = miss + ' Missing';
                condSlots.appendChild(ms);
            }
        }

        validateSheetSerials(sheet);
        updateSheetSummary(sheet);
    }

    function initAllSheets() {
        document.querySelectorAll('[data-sc-sheet]').forEach(function (sheet) {
            sheet.querySelectorAll('tr[data-sc-row]').forEach(function (row) {
                if (!row.dataset.scBound) {
                    row.dataset.scBound = '1';
                    var recEl = row.querySelector('[data-sc-rec-input]');
                    var dmgEl = row.querySelector('[data-sc-dmg-input]');
                    [recEl, dmgEl].forEach(function (inp) {
                        if (!inp) return;
                        inp.addEventListener('keydown', function (ev) {
                            if (['e', 'E', '+', '-', '.'].indexOf(ev.key) !== -1) ev.preventDefault();
                        });
                        inp.addEventListener('input', function () { renderScRow(row, false); });
                        inp.addEventListener('blur', function () {
                            if (String(inp.value).trim() === '') inp.value = '0';
                            renderScRow(row, false);
                        });
                    });
                }
                renderScRow(row, true);
            });
            updateSheetSummary(sheet);
        });
    }

    window.rrScInit = initAllSheets;
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAllSheets);
    } else {
        initAllSheets();
    }

    (function initScBrandPicker() {
        var catalog = @js(\Illuminate\Support\Facades\Schema::hasTable('brands_table')
            ? \Illuminate\Support\Facades\DB::table('brands_table')
                ->where('brand_status', 'Active')
                ->orderByRaw('LOWER(brand_name) ASC')
                ->pluck('brand_name')
                ->map(fn ($b) => trim((string) $b))
                ->filter()
                ->values()
                ->all()
            : []);
        var menu = null;
        var activeBtn = null;
        var activeInp = null;

        function closeMenu() {
            if (menu) menu.classList.add('hidden');
            activeBtn = null;
            activeInp = null;
        }

        function setBrand(val) {
            if (!activeBtn || !activeInp) return;
            var clean = String(val || '').trim();
            if (activeInp.value !== clean) {
                window.dispatchEvent(new CustomEvent('rr-sc-dirty'));
            }
            activeInp.value = clean;
            var lbl = activeBtn.querySelector('[data-sc-brand-label]');
            if (lbl) {
                lbl.textContent = clean || 'Select brand';
                lbl.classList.toggle('font-medium', !!clean);
                lbl.classList.toggle('text-slate-800', !!clean);
                lbl.classList.toggle('text-slate-400', !clean);
            }
        }

        function ensureMenu() {
            if (menu) return menu;
            menu = document.createElement('div');
            menu.id = 'rrScBrandPickerMenu';
            menu.className = 'fixed z-[12000] hidden w-60 overflow-hidden rounded-xl border border-slate-200 bg-white text-left shadow-[0_18px_48px_rgba(15,23,42,0.24)]';
            menu.innerHTML =
                '<div class="border-b border-slate-100 p-2.5">' +
                    '<input type="text" data-sc-br-search placeholder="Search brands..." class="w-full rounded-lg border border-blue-400 bg-white px-2.5 py-1.5 text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0025cc] focus:outline-none">' +
                '</div>' +
                '<div data-sc-br-list class="max-h-52 overflow-y-auto py-1"></div>';
            document.body.appendChild(menu);

            var searchInp = menu.querySelector('[data-sc-br-search]');
            var listEl = menu.querySelector('[data-sc-br-list]');

            function renderList() {
                var q = String(searchInp.value || '').trim().toLowerCase();
                var curVal = activeInp ? String(activeInp.value || '').trim() : '';
                var opts = catalog.filter(function (b) {
                    return !q || String(b || '').toLowerCase().indexOf(q) !== -1;
                });
                listEl.innerHTML = '';
                if (curVal !== '' && !q) {
                    var clr = document.createElement('button');
                    clr.type = 'button';
                    clr.className = 'flex w-full items-center justify-between px-3 py-1.5 text-left text-[11px] font-medium text-slate-400 transition hover:bg-slate-50 hover:text-slate-600';
                    clr.textContent = 'Clear brand';
                    clr.addEventListener('click', function () { setBrand(''); closeMenu(); });
                    listEl.appendChild(clr);
                }
                if (!opts.length) {
                    var empty = document.createElement('div');
                    empty.className = 'px-3 py-3 text-center text-[11px] text-slate-400';
                    empty.textContent = 'No matching brands found.';
                    listEl.appendChild(empty);
                    return;
                }
                opts.forEach(function (bName) {
                    var b = document.createElement('button');
                    b.type = 'button';
                    var selected = curVal.toLowerCase() === String(bName).toLowerCase();
                    b.className = 'flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-xs transition hover:bg-slate-50 ' + (selected ? 'bg-blue-50/70 font-semibold text-[#0025cc]' : 'text-slate-700');
                    var sp = document.createElement('span');
                    sp.className = 'min-w-0 flex-1 break-words';
                    sp.textContent = bName;
                    b.appendChild(sp);
                    if (selected) {
                        var ck = document.createElement('span');
                        ck.className = 'shrink-0 text-[11px] font-bold';
                        ck.textContent = '✓';
                        b.appendChild(ck);
                    }
                    b.addEventListener('click', function () { setBrand(bName); closeMenu(); });
                    listEl.appendChild(b);
                });
            }

            searchInp.addEventListener('input', renderList);
            document.addEventListener('click', function (ev) {
                if (!menu || menu.classList.contains('hidden')) return;
                if (menu.contains(ev.target)) return;
                if (activeBtn && activeBtn.contains(ev.target)) return;
                closeMenu();
            });
            document.addEventListener('keydown', function (ev) {
                if (ev.key === 'Escape' && menu && !menu.classList.contains('hidden')) closeMenu();
            });
            menu._scRender = function () {
                searchInp.value = '';
                renderList();
                setTimeout(function () { searchInp.focus(); }, 10);
            };
            return menu;
        }

        window.rrScOpenBrandPicker = function (btn) {
            if (!btn) return;
            var cell = btn.closest('td');
            var inp = cell ? cell.querySelector('[data-sc-brand-input]') : null;
            if (!inp) return;
            var m = ensureMenu();
            if (activeBtn === btn && !m.classList.contains('hidden')) {
                closeMenu();
                return;
            }
            activeBtn = btn;
            activeInp = inp;
            var rect = btn.getBoundingClientRect();
            var menuH = 260;
            var spaceBelow = window.innerHeight - rect.bottom;
            var openUp = spaceBelow < menuH && rect.top > spaceBelow;
            var top = openUp ? Math.max(12, rect.top - menuH - 6) : Math.min(window.innerHeight - 60, rect.bottom + 6);
            var left = Math.min(Math.max(12, rect.left), Math.max(12, window.innerWidth - 256));
            m.style.top = Math.round(top) + 'px';
            m.style.left = Math.round(left) + 'px';
            m.classList.remove('hidden');
            m._scRender();
        };
    })();
})();
</script>
@endPushOnce
@endif
