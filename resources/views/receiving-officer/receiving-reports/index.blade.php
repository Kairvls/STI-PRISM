@extends('layouts.receiving-layout')

@section('content')
<div
    x-data="{
        viewOpen: false,
        selectedRr: null,
        openRrGroups: {},
        toggleRrGroup(key) { this.openRrGroups[key] = !this.openRrGroups[key]; },
        isRrGroupOpen(key) { return !!this.openRrGroups[key]; },
        groupViewOpen: false,
        groupViewPr: '',
        groupViewItems: [],
        groupViewIdx: 0,
        openGroupView(prLabel, items) {
            this.groupViewPr = prLabel || 'Receiving Reports';
            this.groupViewItems = (Array.isArray(items) ? items : []).map((it) => ({
                id: Number(it.id),
                rr: String(it.rr || ''),
                supplier: String(it.supplier || 'Supplier'),
                url: String(it.url || ''),
            })).filter((it) => it.url !== '');
            if (!this.groupViewItems.length) return;
            this.groupViewIdx = 0;
            this.groupViewOpen = true;
            this.$nextTick(() => {
                if (typeof lucide !== 'undefined' && lucide.createIcons) lucide.createIcons();
            });
        },
        selectGroupViewSlide(idx) {
            if (!this.groupViewItems.length) return;
            this.groupViewIdx = Math.max(0, Math.min(this.groupViewItems.length - 1, idx));
        },
        batchScOpen: false,
        batchScPr: '',
        batchScItems: [],
        batchScIdx: 0,
        batchScConfirmOpen: false,
        batchScConfirmStep: 'select',
        batchScSubmitting: false,
        syncBatchScSignatures() {
            const hidden = document.getElementById('scSigImage-batch');
            const src = hidden ? String(hidden.value || '') : '';
            const hasSig = src.indexOf('data:image/') === 0;
            (this.batchScItems || []).forEach((it) => {
                const img = document.getElementById('scSigOverlay-batch-' + it.id);
                if (img) {
                    if (hasSig) {
                        img.src = src;
                        img.style.display = 'block';
                    } else {
                        img.removeAttribute('src');
                        img.style.display = 'none';
                    }
                }
            });
        },
        openBatchSecondCount(prLabel, items) {
            this.batchScPr = prLabel || 'Receiving Reports';
            this.batchScItems = (Array.isArray(items) ? items : []).map((it) => ({
                id: Number(it.id),
                rr: String(it.rr || ''),
                rfc: String(it.rfc || ''),
                supplier: String(it.supplier || 'Supplier'),
                payment: String(it.payment || 'Direct Payment'),
                condition_label: String(it.condition_label || ''),
                condition_warn: !!it.condition_warn,
                selected: true,
            }));
            this.batchScIdx = 0;
            this.batchScConfirmOpen = false;
            this.batchScConfirmStep = 'select';
            this.batchScSubmitting = false;
            this.batchScOpen = true;
            this.$nextTick(() => {
                if (window.receivingSignaturePanel && typeof window.receivingSignaturePanel.bind === 'function') {
                    window.receivingSignaturePanel.bind('batch');
                }
                this.syncBatchScSignatures();
                setTimeout(() => this.syncBatchScSignatures(), 120);
                if (typeof lucide !== 'undefined' && lucide.createIcons) lucide.createIcons();
            });
        },
        selectBatchScSlide(idx) {
            if (!this.batchScItems.length) return;
            this.batchScIdx = Math.max(0, Math.min(this.batchScItems.length - 1, idx));
            this.$nextTick(() => {
                this.syncBatchScSignatures();
                if (typeof lucide !== 'undefined' && lucide.createIcons) lucide.createIcons();
            });
        },
        refreshBatchScConditions() {
            const form = this.$refs.batchScForm;
            if (!form) return;
            (this.batchScItems || []).forEach((it) => {
                const slide = form.querySelector('[data-batch-sc-slide=' + JSON.stringify(String(it.id)) + ']');
                if (!slide) return;
                let missing = 0;
                let damaged = 0;
                slide.querySelectorAll('[data-batch-inspect-row]').forEach((tr) => {
                    const ordAttr = tr.getAttribute('data-ordered');
                    const ord = ordAttr !== null && ordAttr !== '' ? parseInt(ordAttr, 10) : null;
                    const recInput = Array.from(tr.querySelectorAll('input')).find((el) => String(el.getAttribute('name') || '').startsWith('received['));
                    const dmgInput = Array.from(tr.querySelectorAll('input')).find((el) => String(el.getAttribute('name') || '').startsWith('damaged['));
                    const rec = recInput ? Math.max(0, parseInt(recInput.value, 10) || 0) : 0;
                    const dmg = dmgInput ? Math.max(0, Math.min(rec, parseInt(dmgInput.value, 10) || 0)) : 0;
                    if (ord !== null && !isNaN(ord) && rec < ord) missing += (ord - rec);
                    if (dmg > 0) damaged += dmg;
                });
                const parts = [];
                if (missing > 0) parts.push(missing + ' Missing');
                if (damaged > 0) parts.push(damaged + ' Damaged');
                it.condition_label = parts.join(' · ');
                it.condition_warn = parts.length > 0;
            });
        },
        batchScSelected() {
            return (this.batchScItems || []).filter((it) => it.selected);
        },
        batchScSelectAll(val) {
            (this.batchScItems || []).forEach((it) => { it.selected = !!val; });
        },
        openBatchScConfirm() {
            this.syncBatchScSignatures();
            this.refreshBatchScConditions();
            const hidden = document.getElementById('scSigImage-batch');
            const hasSig = hidden && String(hidden.value || '').indexOf('data:image/') === 0;
            if (!hasSig) {
                if (typeof window.showMpToast === 'function') {
                    showMpToast('Please add a signature (draw, upload, or pick a saved one) before confirming.', {
                        title: 'Signature required',
                        type: 'warning',
                        timer: 3600
                    });
                } else {
                    alert('Please add a signature before confirming Second Count.');
                }
                return;
            }
            this.batchScConfirmStep = 'select';
            this.batchScConfirmOpen = true;
            this.$nextTick(() => {
                if (typeof lucide !== 'undefined' && lucide.createIcons) lucide.createIcons();
            });
        },
        submitBatchSecondCount() {
            const form = this.$refs.batchScForm;
            if (!form || !this.batchScSelected().length) return;
            const current = this.batchScItems[this.batchScIdx];
            const activeName = current ? document.getElementById('scName-batch-' + current.id) : null;
            const sharedName = document.getElementById('scName-batch');
            if (sharedName && activeName && String(activeName.value || '').trim()) {
                sharedName.value = String(activeName.value).trim();
            } else if (sharedName && !String(sharedName.value || '').trim()) {
                sharedName.value = @js(auth()->user()->user_full_name ?? 'Receiving Officer');
            }
            const retInput = form.querySelector('[data-ro-return-url]');
            if (retInput) retInput.value = window.location.href;
            this.batchScSubmitting = true;
            form.submit();
        },
        actionMenu: null,
        actionMenuPos: { top: 0, left: 0 },
        reviseOpen: false,
        returnOpen: false,
        remarksRr: null,
        signOpen: false,
        signRr: null,
        signDirty: false,
        closeSignConfirm: false,
        singleScConfirmOpen: false,
        singleScConfirmSubmitting: false,
        singleScConfirmMeta: { id: null, rr: '', supplier: '', payment: '', purchaser: 'Purchaser', needsLiq: false, good: 0, missing: 0, damaged: 0 },
        openSingleScConfirm(id, rrLabel, supplier, payment, purchaser, needsLiq) {
            const hidden = document.getElementById('scSigImage-' + id);
            const hasSig = hidden && String(hidden.value || '').indexOf('data:image/') === 0;
            if (!hasSig) {
                if (typeof window.showMpToast === 'function') {
                    showMpToast('Please add a signature (draw, upload, or pick a saved one) before confirming.', {
                        title: 'Signature required',
                        type: 'warning',
                        timer: 3600
                    });
                } else {
                    alert('Please add a signature before confirming Second Count.');
                }
                return;
            }
            let good = 0, missing = 0, damaged = 0;
            const form = document.querySelector('[data-second-count-form=' + JSON.stringify(String(id)) + ']');
            if (form) {
                form.querySelectorAll('[data-single-inspect-row]').forEach((tr) => {
                    const ordAttr = tr.getAttribute('data-ordered');
                    const recInput = tr.querySelector('input[name^=received]');
                    const dmgInput = tr.querySelector('input[name^=damaged]');
                    const rec = Math.max(0, Number(recInput ? recInput.value : 0) || 0);
                    const dmg = Math.max(0, Math.min(rec, Number(dmgInput ? dmgInput.value : 0) || 0));
                    good += Math.max(0, rec - dmg);
                    damaged += dmg;
                    if (ordAttr !== null && ordAttr !== '') {
                        const ord = Math.max(0, Number(ordAttr) || 0);
                        if (rec < ord) missing += (ord - rec);
                    }
                });
            }
            this.singleScConfirmMeta = {
                id: id,
                rr: rrLabel || ('RR-' + id),
                supplier: supplier || 'Supplier',
                payment: payment || '',
                purchaser: purchaser || 'Purchaser',
                needsLiq: !!needsLiq,
                good: good,
                missing: missing,
                damaged: damaged,
            };
            this.singleScConfirmSubmitting = false;
            this.singleScConfirmOpen = true;
            this.$nextTick(() => {
                if (typeof lucide !== 'undefined' && lucide.createIcons) lucide.createIcons();
            });
        },
        submitSingleScConfirm() {
            const id = this.singleScConfirmMeta && this.singleScConfirmMeta.id;
            if (!id || this.singleScConfirmSubmitting) return;
            const form = document.querySelector('[data-second-count-form=' + JSON.stringify(String(id)) + ']');
            if (!form) return;
            const nameInput = document.getElementById('scName-' + id);
            if (nameInput && !String(nameInput.value || '').trim()) {
                nameInput.value = @js(auth()->user()->user_full_name ?? auth()->user()->user_username ?? 'Receiving Officer');
            }
            const retInput = form.querySelector('[data-ro-return-url]');
            if (retInput) retInput.value = window.location.href;
            this.singleScConfirmSubmitting = true;
            form.submit();
        },
        requestCloseSign() {
            if (!this.signDirty) {
                this.signOpen = false;
                return;
            }
            this.closeSignConfirm = true;
        },
        confirmCloseSign() {
            this.signDirty = false;
            this.closeSignConfirm = false;
            this.signOpen = false;
        },
        cancelCloseSign() {
            this.closeSignConfirm = false;
        },
        openView(id) { this.selectedRr = id; this.viewOpen = true; },
        openRevise(id) {
            this.remarksRr = id;
            this.reviseOpen = true;
            this.returnOpen = false;
            this.signOpen = false;
            this.$nextTick(() => {
                const el = document.getElementById('reviseRemarks');
                if (el) { el.value = ''; el.focus(); }
                if (window.resetRevisionImagePicker) window.resetRevisionImagePicker('rrReviseImages');
                if (typeof lucide !== 'undefined' && lucide.createIcons) lucide.createIcons();
            });
        },
        openReturn(id) {
            this.remarksRr = id;
            this.returnOpen = true;
            this.reviseOpen = false;
            this.signOpen = false;
            this.$nextTick(() => {
                const el = document.getElementById('returnRemarks');
                if (el) { el.value = ''; el.focus(); }
                if (window.resetRevisionImagePicker) window.resetRevisionImagePicker('rrReturnImages');
                if (typeof lucide !== 'undefined' && lucide.createIcons) lucide.createIcons();
            });
        },
        openSign(id) {
            this.signRr = id;
            this.signDirty = false;
            this.signOpen = true;
            this.viewOpen = false;
            this.reviseOpen = false;
            this.returnOpen = false;
            this.$nextTick(() => {
                if (window.receivingSignaturePanel && typeof window.receivingSignaturePanel.bind === 'function') {
                    window.receivingSignaturePanel.bind(id);
                }
                if (typeof lucide !== 'undefined' && lucide.createIcons) lucide.createIcons();
            });
        },
        printRr(id) {
            if (typeof window.receivingBrowserPrintRr === 'function') {
                window.receivingBrowserPrintRr(id);
                return;
            }
            const sheetId = 'rr-print-' + id;
            if (window.purchaserPrintSheet) {
                window.purchaserPrintSheet(sheetId, 'rr-print-active');
                return;
            }
            document.querySelectorAll('.rr-print-sheet').forEach(function (sheet) {
                sheet.classList.remove('rr-print-active');
            });
            const sheet = document.getElementById(sheetId);
            if (sheet) sheet.classList.add('rr-print-active');
            window.print();
        }
    }"
    
>
    <div class="space-y-6">
        @php
            $focusKey = $attentionFocus['key'] ?? null;
            $statusFilters = [
                'all' => 'All',
                'queue' => 'For Second Count',
            ];
            $activeStatus = $focusKey === 'leftover' || (int) request('rr') > 0 ? null : $filter;
        @endphp
        @if(!empty($dateFilter))
            <p class="inline-flex items-center gap-2 rounded-xl border border-blue-100 bg-blue-50/80 px-3.5 py-2 text-xs font-medium text-blue-800">
                Showing reports for {{ \Carbon\Carbon::parse($dateFilter)->format('M d, Y') }}
                <a href="{{ route('receiving.rr.index', ['status' => $filter]) }}" class="font-semibold underline decoration-blue-300 underline-offset-2 hover:text-blue-950">Clear date</a>
            </p>
        @endif

        @include('partials.attention-focus-chip', ['focus' => $attentionFocus ?? null, 'total' => $reports->total()])

        <form method="GET" action="{{ route('receiving.rr.index') }}" data-auto-filter data-list-panel="#roRrTable" class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-[0_1px_2px_rgba(15,23,42,0.04)]">
            <input type="hidden" name="status" value="{{ $filter }}">
            @if($focusKey)
                <input type="hidden" name="focus" value="{{ $focusKey }}">
            @endif
            <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex shrink-0 items-center gap-2.5">
                        <h3 class="text-sm font-semibold text-slate-950">Receiving reports records</h3>
                        <div class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-1.5 text-xs font-semibold text-amber-700">
                            {{ $reports->total() }} total
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center justify-end gap-2">
                        @include('admin.partials.view-mode-switcher', [
                            'switcherId' => 'roRrViewSwitcher',
                            'btnClass' => 'ro-rr-view-btn',
                        ])
                    </div>
                </div>
                <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                    <nav
                        class="flex items-center gap-1 overflow-x-auto whitespace-nowrap [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
                        role="tablist"
                        aria-label="Receiving report status filters"
                    >
                        @foreach ($statusFilters as $key => $label)
                            @php $tabCount = $key === 'queue' ? (int) ($counts['queue'] ?? 0) : null; @endphp
                            <a
                                href="{{ route('receiving.rr.index', array_filter(['status' => $key, 'date' => $dateFilter ?? null, 'search' => request('search') ?: null])) }}"
                                role="tab"
                                aria-selected="{{ $activeStatus === $key ? 'true' : 'false' }}"
                                class="inline-flex shrink-0 items-center gap-1.5 rounded-lg px-3 py-2 text-sm transition {{ $activeStatus === $key ? 'bg-slate-100 font-medium text-slate-950' : 'text-slate-500 hover:bg-slate-100 hover:text-slate-800' }}"
                            >
                                <span>{{ $label }}</span>
                                @if($tabCount !== null && $tabCount > 0)
                                    <span class="inline-flex h-5 min-w-[20px] items-center justify-center rounded-full px-1.5 text-[11px] font-bold tabular-nums" style="background:#eef2ff;color:#4338ca;">{{ $tabCount }}</span>
                                @endif
                            </a>
                        @endforeach
                    </nav>
                    <div class="flex flex-wrap items-center justify-end gap-2">
                        <div class="relative">
                            <button
                                type="button"
                                onclick="const el = document.getElementById('roRrDateInput'); if (el && typeof el.showPicker === 'function') { el.showPicker(); } else if (el) { el.focus(); el.click(); }"
                                class="inline-flex h-10 w-10 items-center justify-center rounded-xl border transition {{ !empty($dateFilter) ? 'border-blue-300 bg-blue-50 text-[#0025cc]' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}"
                                data-tip="{{ !empty($dateFilter) ? 'Filtered: '.\Carbon\Carbon::parse($dateFilter)->format('M d, Y') : 'Filter by date' }}"
                                data-tip-place="above"
                                aria-label="Filter by date"
                            >
                                <i data-lucide="calendar" class="h-4 w-4"></i>
                            </button>
                            <input
                                type="date"
                                id="roRrDateInput"
                                name="date"
                                value="{{ $dateFilter ?? '' }}"
                                onchange="this.form.submit()"
                                class="pointer-events-none absolute left-0 top-0 h-10 w-10 opacity-0"
                                tabindex="-1"
                                aria-hidden="true"
                            >
                        </div>
                        <div class="relative">
                            <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i>
                            <input
                                type="text"
                                name="search"
                                value="{{ request('search') }}"
                                placeholder="Search RR, RFC, or received from"
                                class="h-10 w-64 rounded-xl border border-slate-200 bg-white pl-9 pr-3.5 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-slate-300 focus:ring-2 focus:ring-slate-100"
                            >
                        </div>
                        @if(request()->filled('search') || !empty($dateFilter))
                            <a href="{{ route('receiving.rr.index', array_filter(['status' => $filter, 'focus' => $focusKey])) }}" class="inline-flex h-10 items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 text-sm font-medium text-slate-700 transition hover:bg-slate-50">
                                <i data-lucide="rotate-ccw" class="h-3.5 w-3.5"></i>
                                Reset
                            </a>
                        @endif
                    </div>
                </div>
            </div>

            <div id="roRrTable" data-list-panel-root class="overflow-x-auto">
                <table class="w-full min-w-[960px] text-sm">
                    <thead class="border-b border-slate-100 bg-slate-50/80 text-left text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">RR No.</th>
                            <th class="px-5 py-3.5">Request No.</th>
                            <th class="px-5 py-3.5">RFC</th>
                            <th class="px-5 py-3.5">Received from</th>
                            <th class="px-5 py-3.5">Date</th>
                            <th class="px-5 py-3.5">Status</th>
                            <th class="px-5 py-3.5 text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @php
                            $roRrDisplayGroups = [];
                            $roRrGroupIndex = [];
                            foreach ($reports as $rrItem) {
                                $reqKeyRaw = trim((string) ($rrItem->receiving_report_request_no ?? $rrItem->request_check_request_no ?? ''));
                                $gKey = $reqKeyRaw !== '' ? ('pr-'.strtolower($reqKeyRaw)) : ('rr-'.$rrItem->receiving_report_id);
                                if (!isset($roRrGroupIndex[$gKey])) {
                                    $roRrGroupIndex[$gKey] = count($roRrDisplayGroups);
                                    $roRrDisplayGroups[] = [
                                        'key' => $gKey,
                                        'request_no' => $reqKeyRaw,
                                        'rows' => [],
                                    ];
                                }
                                $roRrDisplayGroups[$roRrGroupIndex[$gKey]]['rows'][] = $rrItem;
                            }
                        @endphp
                        @forelse($roRrDisplayGroups as $roGroup)
                            @php
                                $roGroupRows = collect($roGroup['rows']);
                                $roGroupCount = $roGroupRows->count();
                                $roIsGrouped = $roGroupCount > 1;
                                $roGroupKey = $roGroup['key'];
                            @endphp
                            @if($roIsGrouped)
                                @php
                                    $roGroupUrgent = $roGroupRows->contains(fn ($x) => \App\Support\DocumentUrgency::isUrgent('RR', $x));
                                    $roGroupSuppliers = $roGroupRows->pluck('receiving_report_received_from')->filter()->unique()->values();
                                    $roGroupRfcs = $roGroupRows->pluck('request_check_form_number')->filter()->unique()->values();
                                    $roGroupLatestDate = $roGroupRows->map(fn ($x) => $x->receiving_report_date ?? $x->receiving_report_submitted_at ?? $x->receiving_report_created_at ?? null)->filter()->sortDesc()->first();
                                    $roGrpReviewable = $roGroupRows->filter(fn ($x) => in_array(trim((string) ($x->receiving_report_status ?? '')), ['Pending', 'Submitted', 'Resubmitted', 'Under Review', 'In Review'], true))->count();
                                    $roGrpIncomplete = $roGroupRows->filter(fn ($x) => trim((string) ($x->receiving_report_status ?? '')) === 'Incomplete')->count();
                                    $roGrpCompleted = $roGroupRows->filter(fn ($x) => in_array(trim((string) ($x->receiving_report_status ?? '')), ['Completed', 'Accepted', 'Delivered'], true))->count();
                                    $roGrpReturned = $roGroupRows->filter(fn ($x) => in_array(trim((string) ($x->receiving_report_status ?? '')), ['Returned', 'Minor Revision', 'For revision'], true))->count();
                                    $roGrpBadge = match (true) {
                                        $roGrpReviewable > 0 => [
                                            'pill' => 'For Second Count',
                                            'sub' => $roGrpReviewable.' of '.$roGroupCount.' awaiting Second Count',
                                            'bg' => '#f0f9ff', 'fg' => '#0369a1', 'border' => '#bae6fd', 'dot' => '#0369a1',
                                        ],
                                        $roGrpIncomplete > 0 => [
                                            'pill' => 'Partial Receive',
                                            'sub' => $roGrpIncomplete.' of '.$roGroupCount.' with Back Order',
                                            'bg' => '#fffbeb', 'fg' => '#b45309', 'border' => '#fde68a', 'dot' => '#d97706',
                                        ],
                                        $roGrpCompleted === $roGroupCount => [
                                            'pill' => 'Completed',
                                            'sub' => 'All '.$roGroupCount.' verified',
                                            'bg' => '#ecfdf5', 'fg' => '#047857', 'border' => '#a7f3d0', 'dot' => '#059669',
                                        ],
                                        $roGrpReturned > 0 => [
                                            'pill' => 'Returned',
                                            'sub' => $roGrpReturned.' of '.$roGroupCount.' sent back',
                                            'bg' => '#fff7ed', 'fg' => '#c2410c', 'border' => '#fed7aa', 'dot' => '#ea580c',
                                        ],
                                        default => [
                                            'pill' => 'Pending',
                                            'sub' => $roGroupCount.' RRs',
                                            'bg' => '#f1f5f9', 'fg' => '#475569', 'border' => '#cbd5e1', 'dot' => '#64748b',
                                        ],
                                    };
                                @endphp
                                <tr
                                    @click="toggleRrGroup('{{ $roGroupKey }}')"
                                    class="cursor-pointer bg-slate-50/60 transition hover:bg-slate-100/70"
                                >
                                    <td class="px-5 py-4">
                                        <div class="flex items-center gap-3">
                                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-blue-200 bg-blue-50 text-[#0025cc]">
                                                <i data-lucide="layers" class="h-4 w-4"></i>
                                            </div>
                                            @php
                                                $roGrpReqNorm = \App\Support\RequestExplorer::normalize((string) ($roGroup['request_no'] ?? ''));
                                                $roGrpPrSummary = ($prSummaries ?? [])[$roGrpReqNorm] ?? null;
                                                $roGrpTotalLegs = (int) ($roGrpPrSummary['total_legs'] ?? 0);
                                                $roGrpDoneLegs = (int) ($roGrpPrSummary['completed_legs'] ?? 0);
                                            @endphp
                                            <div>
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <p class="font-semibold text-slate-950">{{ $roGroup['request_no'] }}</p>
                                                    <span class="inline-flex items-center rounded-full border border-blue-200 bg-blue-50 px-2 py-0.5 text-[11px] font-semibold text-[#0025cc]">{{ $roGroupCount }} RRs</span>
                                                    @if($roGrpTotalLegs > 0)
                                                        <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-semibold {{ !empty($roGrpPrSummary['is_complete']) ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-slate-200 bg-white text-slate-700' }}" title="Overall PR completion across all supplier legs">
                                                            PR: {{ $roGrpDoneLegs }}/{{ $roGrpTotalLegs }} done
                                                        </span>
                                                    @endif
                                                    @include('partials.ris-urgency-badge', ['urgent' => $roGroupUrgent, 'size' => 'sm'])
                                                </div>
                                                <p class="mt-0.5 text-[11px] text-slate-400">Click to expand individual RRs</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-5 py-4">
                                        @include('partials.procurement-request-no', ['requestNo' => $roGroup['request_no'], 'inline' => true, 'showLabel' => false])
                                    </td>
                                    <td class="px-5 py-4 text-slate-600">
                                        {{ $roGroupRfcs->count() === 1 ? $roGroupRfcs->first() : ($roGroupRfcs->count().' RFCs') }}
                                    </td>
                                    <td class="px-5 py-4 text-slate-600">
                                        {{ $roGroupSuppliers->count() === 1 ? $roGroupSuppliers->first() : ($roGroupSuppliers->count().' suppliers') }}
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4 text-slate-600">
                                        {{ $roGroupLatestDate ? \Carbon\Carbon::parse($roGroupLatestDate)->format('M d, Y') : '-' }}
                                    </td>
                                    <td class="px-5 py-4">
                                        <div class="inline-flex flex-col items-start">
                                            <span
                                                class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-0.5 text-[11px] font-bold"
                                                style="background:{{ $roGrpBadge['bg'] }};color:{{ $roGrpBadge['fg'] }};border-color:{{ $roGrpBadge['border'] }};"
                                            >
                                                <span class="h-1.5 w-1.5 shrink-0 rounded-full" style="background:{{ $roGrpBadge['dot'] }};"></span>
                                                <span>{{ $roGrpBadge['pill'] }}</span>
                                            </span>
                                            <span class="mt-1 whitespace-nowrap text-[11px] font-medium leading-tight text-slate-500">{{ $roGrpBadge['sub'] }}</span>
                                        </div>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4">
                                        @php
                                            $roGrpReviewableItems = $roGroupRows
                                                ->filter(fn ($x) => in_array(trim((string) ($x->receiving_report_status ?? '')), ['Pending', 'Submitted', 'Resubmitted', 'Under Review'], true))
                                                ->map(function ($x) use ($items) {
                                                    $xLines = collect($items->get($x->receiving_report_id, collect()));
                                                    $mQty = 0;
                                                    $dQty = 0;
                                                    foreach ($xLines as $ln) {
                                                        $ord = $ln->receiving_report_item_ordered_qty ?? null;
                                                        $rec = (int) ($ln->receiving_report_item_quantity ?? 0);
                                                        $dmg = (int) ($ln->receiving_report_item_damaged_qty ?? 0);
                                                        if ($ord !== null && $rec < (int) $ord) {
                                                            $mQty += ((int) $ord - $rec);
                                                        }
                                                        if ($dmg > 0) {
                                                            $dQty += $dmg;
                                                        }
                                                    }
                                                    $cParts = [];
                                                    if ($mQty > 0) $cParts[] = $mQty.' Missing';
                                                    if ($dQty > 0) $cParts[] = $dQty.' Damaged';
                                                    return [
                                                        'id' => (int) $x->receiving_report_id,
                                                        'rr' => (string) ($x->receiving_report_form_number ?: ('RR #'.$x->receiving_report_id)),
                                                        'rfc' => (string) ($x->request_check_form_number ?? ''),
                                                        'supplier' => (string) ($x->receiving_report_received_from ?: 'Supplier'),
                                                        'payment' => (string) (\App\Support\ProcurementPaymentPath::label($x->authority_purchase_payment_path ?? ($x->request_check_funding_type ?? null)) ?: 'Direct Payment'),
                                                        'condition_label' => implode(' · ', $cParts),
                                                        'condition_warn' => $cParts !== [],
                                                    ];
                                                })
                                                ->values()
                                                ->all();
                                            $roGrpRevCount = count($roGrpReviewableItems);
                                        @endphp
                                        <div class="flex items-center justify-end gap-1.5" @click.stop>
                                            @if($roGrpRevCount >= 2)
                                                <button
                                                    type="button"
                                                    @click='openBatchSecondCount(@json($roGroup["request_no"] ?: "Receiving Reports"), @json($roGrpReviewableItems))'
                                                    class="relative inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl transition hover:opacity-85"
                                                    style="background:#eff6ff;color:#0025cc;"
                                                    data-tip="Second Count ({{ $roGrpRevCount }} RRs)"
                                                    data-tip-place="above"
                                                    aria-label="Second Count ({{ $roGrpRevCount }} RRs)"
                                                >
                                                    <i data-lucide="clipboard-check" class="h-4 w-4"></i>
                                                    <span class="absolute -right-1.5 -top-1.5 inline-flex h-4 min-w-[16px] items-center justify-center rounded-full bg-amber-500 px-1 text-[10px] font-bold leading-none text-white ring-2 ring-white">{{ $roGrpRevCount }}</span>
                                                </button>
                                            @endif
                                            @php
                                                $roGrpViewItems = $roGroupRows->map(fn ($x) => [
                                                    'id' => (int) $x->receiving_report_id,
                                                    'rr' => (string) ($x->receiving_report_form_number ?: ('RR #'.$x->receiving_report_id)),
                                                    'supplier' => (string) ($x->receiving_report_received_from ?: 'Supplier'),
                                                    'url' => url('/receiving/reports/'.$x->receiving_report_id.'/print'),
                                                ])->values()->all();
                                            @endphp
                                            <button
                                                type="button"
                                                @click.stop='openGroupView(@json($roGroup["request_no"] ?: "Receiving Reports"), @json($roGrpViewItems))'
                                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
                                                data-tip="View RRs in this group"
                                                data-tip-place="above"
                                                aria-label="View RRs in this group"
                                            >
                                                <i data-lucide="eye" class="h-4 w-4"></i>
                                            </button>
                                            <button
                                                type="button"
                                                @click.stop="toggleRrGroup('{{ $roGroupKey }}')"
                                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-50 hover:text-slate-900"
                                                :aria-expanded="isRrGroupOpen('{{ $roGroupKey }}') ? 'true' : 'false'"
                                                title="Expand RRs"
                                                aria-label="Expand RRs"
                                            >
                                                <i data-lucide="chevron-right" class="h-4 w-4 transition-transform duration-150" :class="isRrGroupOpen('{{ $roGroupKey }}') ? 'rotate-90' : ''"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @endif
                            @foreach($roGroupRows as $rr)
                            @php
                                $reviewable = in_array($rr->receiving_report_status, ['Pending','Submitted','Resubmitted','Under Review'], true);
                                $displayStatus = \App\Support\ProcurementStatus::label($rr->receiving_report_status, 'rr');
                                $requestNo = trim((string) ($rr->receiving_report_request_no ?? $rr->request_check_request_no ?? ''));
                            @endphp
                            <tr
                                @if($roIsGrouped) x-show="isRrGroupOpen('{{ $roGroupKey }}')" x-cloak @endif
                                class="transition {{ $roIsGrouped ? 'bg-slate-50/30 hover:bg-slate-50/80' : 'hover:bg-slate-50/70' }}"
                            >
                                <td class="relative px-5 py-4 {{ $roIsGrouped ? 'pl-14' : '' }}">
                                    @if($roIsGrouped)
                                        <span class="pointer-events-none absolute left-[37px] top-0 w-px bg-slate-200 {{ $loop->last ? 'h-1/2' : 'h-full' }}" aria-hidden="true"></span>
                                        <span class="pointer-events-none absolute left-[37px] top-1/2 h-px w-4 bg-slate-200" aria-hidden="true"></span>
                                    @endif
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="font-semibold text-slate-950">{{ $rr->receiving_report_form_number }}</p>
                                        @include('partials.ris-urgency-badge', [
                                            'urgent' => \App\Support\DocumentUrgency::isUrgent('RR', $rr),
                                            'size' => 'sm',
                                            'title' => 'Inherited from linked RIS',
                                        ])
                                        @include('partials.payment-method-badge', [
                                            'path' => $rr->authority_purchase_payment_path ?? ($rr->request_check_funding_type ?? null),
                                            'size' => 'sm',
                                        ])
                                    </div>
                                </td>
                                <td class="px-5 py-4">
                                    @if($requestNo !== '')
                                        @include('partials.procurement-request-no', ['requestNo' => $requestNo, 'inline' => true, 'showLabel' => false])
                                    @else
                                        <span class="text-slate-400">-</span>
                                    @endif
                                </td>
                                <td class="px-5 py-4 text-slate-600">{{ $rr->request_check_form_number ?? '-' }}</td>
                                <td class="px-5 py-4 text-slate-600">{{ $rr->receiving_report_received_from ?? '-' }}</td>
                                <td class="whitespace-nowrap px-5 py-4 text-slate-600">
                                    @php
                                        $rrDateRaw = $rr->receiving_report_date ?? $rr->receiving_report_submitted_at ?? $rr->receiving_report_created_at ?? null;
                                    @endphp
                                    {{ $rrDateRaw ? \Carbon\Carbon::parse($rrDateRaw)->format('M d, Y') : '-' }}
                                </td>
                                <td class="px-5 py-4">
                                    @php
                                        $roRawStatus = trim((string) ($rr->receiving_report_status ?? ''));
                                        $roBadge = match (true) {
                                            in_array($roRawStatus, ['Pending', 'Submitted', 'Resubmitted', 'Under Review', 'In Review'], true) => [
                                                'pill' => 'For Second Count',
                                                'sub' => 'Awaiting Second Count',
                                                'bg' => '#f0f9ff', 'fg' => '#0369a1', 'border' => '#bae6fd', 'dot' => '#0369a1',
                                            ],
                                            $roRawStatus === 'Incomplete' => [
                                                'pill' => 'Partial Receive',
                                                'sub' => 'Partial · Back Order created',
                                                'bg' => '#fffbeb', 'fg' => '#b45309', 'border' => '#fde68a', 'dot' => '#b45309',
                                            ],
                                            in_array($roRawStatus, ['Completed', 'Accepted', 'Delivered'], true) => [
                                                'pill' => 'Completed',
                                                'sub' => 'Verified by Receiving',
                                                'bg' => '#ecfdf5', 'fg' => '#047857', 'border' => '#a7f3d0', 'dot' => '#047857',
                                            ],
                                            in_array($roRawStatus, ['Returned', 'Minor Revision', 'For revision'], true) => [
                                                'pill' => 'Returned',
                                                'sub' => 'Sent back to Purchaser',
                                                'bg' => '#fff7ed', 'fg' => '#c2410c', 'border' => '#fed7aa', 'dot' => '#ea580c',
                                            ],
                                            default => [
                                                'pill' => \App\Support\ProcurementStatus::label($roRawStatus, 'rr'),
                                                'sub' => '',
                                                'bg' => '#f1f5f9', 'fg' => '#475569', 'border' => '#cbd5e1', 'dot' => '#64748b',
                                            ],
                                        };
                                    @endphp
                                    <div class="inline-flex flex-col items-start">
                                        <span
                                            class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-0.5 text-[11px] font-bold"
                                            style="background:{{ $roBadge['bg'] }};color:{{ $roBadge['fg'] }};border-color:{{ $roBadge['border'] }};"
                                        >
                                            <span class="h-1.5 w-1.5 shrink-0 rounded-full" style="background:{{ $roBadge['dot'] }};"></span>
                                            <span>{{ $roBadge['pill'] }}</span>
                                        </span>
                                        @if($roBadge['sub'] !== '')
                                            <span class="mt-1 whitespace-nowrap text-[11px] font-medium leading-tight text-slate-500">
                                                {{ $roBadge['sub'] }}
                                            </span>
                                        @endif
                                    </div>
                                </td>
                                <td class="whitespace-nowrap px-5 py-4">
                                    <div class="flex flex-nowrap items-center justify-end gap-1.5">
                                        @if($reviewable)
                                            <button
                                                type="button"
                                                @click="openSign({{ $rr->receiving_report_id }})"
                                                class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl transition hover:opacity-85"
                                                style="background:#eff6ff;color:#0025cc;"
                                                data-tip="Second Count"
                                                data-tip-place="above"
                                                aria-label="Second Count"
                                            >
                                                <i data-lucide="clipboard-check" class="h-4 w-4"></i>
                                            </button>
                                        @endif
                                        <button
                                            type="button"
                                            @click="openView({{ $rr->receiving_report_id }}); fetch('{{ route('receiving.rr.start-review', $rr->receiving_report_id) }}', {method:'POST', headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}','Accept':'application/json'}})"
                                            class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-700 transition hover:bg-slate-50"
                                            data-tip="View"
                                            data-tip-place="above"
                                            aria-label="View"
                                        >
                                            <i data-lucide="eye" class="h-4 w-4"></i>
                                        </button>
                                        @include('partials.share-document-button', [
                                            'type' => 'rr',
                                            'id' => $rr->receiving_report_id,
                                            'label' => \App\Support\RequestExplorer::shareUiLabel('rr', $rr->receiving_report_form_number ?? null),
                                        ])
                                        <button
                                            type="button"
                                            @click="printRr({{ $rr->receiving_report_id }})"
                                            class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-50"
                                            data-tip="Print"
                                            data-tip-place="above"
                                            aria-label="Print"
                                        >
                                            <i data-lucide="printer" class="h-4 w-4"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            @endforeach
                        @empty
                            <tr>
                                <td colspan="7" class="px-5 py-16 text-center">
                                    <p class="text-sm font-medium text-slate-700">No receiving reports in this queue</p>
                                    <p class="mt-1 text-xs text-slate-400">Try another filter or clear your search.</p>
                                </td>
                            </tr>
                        @endempty
                    </tbody>
                </table>
            </div>

            <div id="roRrCards" class="hidden space-y-3 px-5 py-5 sm:px-6">
                @forelse($reports as $rr)
                    @php
                        $reviewable = in_array($rr->receiving_report_status, ['Pending','Submitted','Resubmitted','Under Review'], true);
                        $displayStatus = \App\Support\ProcurementStatus::label($rr->receiving_report_status, 'rr');
                        $requestNo = trim((string) ($rr->receiving_report_request_no ?? $rr->request_check_request_no ?? ''));
                        $actionsHtml = '<button type="button" @click="openView('.$rr->receiving_report_id.'); fetch(\''.route('receiving.rr.start-review', $rr->receiving_report_id).'\', {method:\'POST\', headers:{\'X-CSRF-TOKEN\':\''.csrf_token().'\',\'Accept\':\'application/json\'}})" class="inline-flex h-9 items-center rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700">View</button>'
                            .'<button type="button" @click="printRr('.$rr->receiving_report_id.')" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600" title="Print" aria-label="Print"><i data-lucide="printer" class="h-4 w-4"></i></button>';
                        if ($reviewable) {
                            $actionsHtml .= '<button type="button" @click="openSign('.$rr->receiving_report_id.')" class="inline-flex h-9 items-center rounded-lg px-3 text-xs font-semibold text-white" style="background:#0025cc;color:#ffffff;">Second Count</button>';
                        }
                    @endphp
                    @include('receiving-officer.partials.list-info-card', [
                        'title' => $rr->receiving_report_form_number,
                        'urgent' => \App\Support\DocumentUrgency::isUrgent('RR', $rr),
                        'subtitle' => 'Request No.: '.($requestNo !== '' ? $requestNo : '-').' · RFC: '.($rr->request_check_form_number ?? '-'),
                        'status' => $displayStatus,
                        'statusClass' => 'border-slate-200 bg-slate-50 text-slate-700',
                        'fields' => [
                            ['label' => 'From', 'value' => $rr->receiving_report_received_from ?? '-'],
                            ['label' => 'Status', 'value' => $displayStatus],
                        ],
                        'actionsHtml' => $actionsHtml,
                    ])
                @empty
                    <div class="rounded-xl border border-dashed border-slate-200 px-4 py-12 text-center">
                        <p class="text-sm font-medium text-slate-700">No receiving reports in this queue</p>
                        <p class="mt-1 text-xs text-slate-400">Try another filter or clear your search.</p>
                    </div>
                @endempty
            </div>
        </form>

        <template x-teleport="body">
            <div
                x-show="actionMenu !== null"
                x-cloak
                @click.outside="actionMenu = null"
                class="fixed z-[13000] min-w-[168px] -translate-x-full rounded-xl border border-slate-200 bg-white py-1 shadow-lg"
                :style="`top:${actionMenuPos.top}px;left:${actionMenuPos.left}px`"
            >
                <button type="button" @click="openSign(actionMenu); actionMenu = null" class="block w-full px-3 py-2 text-left text-xs font-semibold text-[#0025cc] hover:bg-slate-50">Second Count</button>
            </div>
        </template>

        @if ($reports->hasPages())
            <div class="pt-1">{{ $reports->links() }}</div>
        @endif
    </div>

    @foreach($reports as $rr)
        @php $rrItems = $items->get($rr->receiving_report_id, collect())->values(); @endphp
        <div x-show="viewOpen && selectedRr === {{ $rr->receiving_report_id }}" x-cloak class="fixed inset-0 z-50 overflow-y-auto">
            <div class="fixed inset-0 bg-black/40" @click="viewOpen = false"></div>
            <div class="relative flex min-h-full items-start justify-center p-4 sm:p-6" @click="viewOpen = false">
                <div @click.stop class="relative my-auto w-full max-w-5xl rounded-2xl bg-white shadow-xl">
                    <div class="flex items-center justify-between gap-3 border-b px-6 py-5">
                        <div>
                            @php
                                $roFundLabel = \App\Support\ProcurementPaymentPath::label(
                                    $rr->authority_purchase_payment_path ?? ($rr->request_check_funding_type ?? null)
                                );
                                $roIsCashAdvance = \App\Support\ProcurementPaymentPath::requiresLiquidation(
                                    $rr->authority_purchase_payment_path ?? ($rr->request_check_funding_type ?? null)
                                );
                            @endphp
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="text-xl font-semibold">{{ $rr->receiving_report_form_number }}</h3>
                                @if(filled($rr->receiving_report_request_no ?? null))
                                    @include('partials.procurement-request-no', ['requestNo' => $rr->receiving_report_request_no, 'inline' => true, 'showLabel' => false])
                                @endif
                                @include('partials.ris-urgency-badge', [
                                    'urgent' => \App\Support\DocumentUrgency::isUrgent('RR', $rr),
                                    'title' => 'Inherited from linked RIS',
                                ])
                                @if($roFundLabel && $roFundLabel !== 'Not chosen')
                                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-semibold ring-1 ring-inset {{ $roIsCashAdvance ? 'bg-violet-50 text-violet-800 ring-violet-200' : 'bg-slate-100 text-slate-700 ring-slate-200' }}">{{ $roFundLabel }} RR</span>
                                @endif
                            </div>
                            <p class="text-sm text-gray-500">RFC: {{ $rr->request_check_form_number ?? '-' }}</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="button" @click="printRr({{ $rr->receiving_report_id }})" class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-[#0025cc] text-white hover:bg-blue-800" title="Print" aria-label="Print"><i data-lucide="printer" class="h-4 w-4"></i></button>
                            <button type="button" @click="viewOpen = false" class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-gray-200 bg-gray-50 text-gray-600" title="Close" aria-label="Close">
                                <i data-lucide="x" class="h-4 w-4"></i>
                            </button>
                        </div>
                    </div>
                    @include('partials.document-lineage', [
                        'lineage' => \App\Support\DocumentLineage::forRr((int) $rr->receiving_report_id),
                        'currentType' => 'RR',
                        'statusHint' => \App\Support\DocumentLineage::reviewHint($rr->receiving_report_status ?? null, null, 'rr'),
                    ])
                    <div class="bg-gray-100 p-6">
                        @include('partials.receiving-report-paper', ['editable' => false, 'allowMultiSupplier' => true, 'rr' => $rr, 'rows' => $rrItems, 'printId' => 'rr-print-'.$rr->receiving_report_id])
                    </div>
                </div>
            </div>
        </div>
    @endforeach

    @foreach($reports as $rr)
        @php
            $rrItems = $items->get($rr->receiving_report_id, collect())->values();
            $reviewable = in_array($rr->receiving_report_status, ['Pending','Submitted','Resubmitted','Under Review'], true);
        @endphp
        @if($reviewable)
            <div x-show="signOpen && signRr === {{ $rr->receiving_report_id }}" x-cloak class="fixed inset-0 z-50 overflow-y-auto" @keydown.escape.window="if (signOpen && signRr === {{ $rr->receiving_report_id }}) { closeSignConfirm ? cancelCloseSign() : requestCloseSign(); }">
                <div class="fixed inset-0 bg-black/40" @click="requestCloseSign()"></div>
                <div class="relative flex min-h-full items-start justify-center p-4 sm:p-6" @click="requestCloseSign()">
                    <form
                        method="POST"
                        action="{{ route('receiving.rr.second-count', $rr->receiving_report_id) }}"
                        enctype="multipart/form-data"
                        @click.stop
                        @input="if ($event.isTrusted) signDirty = true"
                        @change="if ($event.isTrusted) signDirty = true"
                        @pointerup="if ($event.isTrusted && $event.target && $event.target.tagName === 'CANVAS') signDirty = true"
                        class="relative my-auto w-full max-w-5xl rounded-2xl bg-white shadow-xl"
                        data-second-count-form="{{ $rr->receiving_report_id }}"
                    >
                        @csrf
                        <input type="hidden" name="return_url" data-ro-return-url value="{{ request()->fullUrl() }}">
                        <input type="hidden" name="signature_image" id="scSigImage-{{ $rr->receiving_report_id }}" value="">

                        @php
                            $scFundPath = \App\Support\ProcurementPaymentPath::normalize(
                                $rr->authority_purchase_payment_path ?? ($rr->request_check_funding_type ?? null)
                            );
                            $scFundLabel = \App\Support\ProcurementPaymentPath::label($scFundPath);
                            $scIsCa = \App\Support\ProcurementPaymentPath::requiresLiquidation($scFundPath);
                            $scOrPath = $rr->receiving_report_or_attachment_path ?? null;
                            $scOrName = $rr->receiving_report_or_attachment_name ?? null;
                            $scRemarks = trim((string) ($rr->receiving_report_remarks ?? ''));
                        @endphp
                        <div class="flex items-start justify-between gap-3 border-b px-6 py-5">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="text-xl font-semibold">Confirm Second Count</h3>
                                    @if(filled($rr->receiving_report_request_no ?? null))
                                        @include('partials.procurement-request-no', ['requestNo' => $rr->receiving_report_request_no, 'inline' => true, 'showLabel' => false])
                                    @endif
                                    @include('partials.ris-urgency-badge', [
                                        'urgent' => \App\Support\DocumentUrgency::isUrgent('RR', $rr),
                                        'size' => 'sm',
                                        'title' => 'Inherited from linked RIS',
                                    ])
                                    @if($scFundLabel && $scFundLabel !== 'Not chosen')
                                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-semibold ring-1 ring-inset {{ $scIsCa ? 'bg-violet-50 text-violet-800 ring-violet-200' : 'bg-blue-50 text-[#0025cc] ring-blue-200' }}">{{ $scFundLabel }} RR</span>
                                    @endif
                                    @if($scOrPath)
                                        <a
                                            href="{{ asset('storage/'.$scOrPath) }}"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="inline-flex items-center gap-1 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700 transition hover:bg-emerald-100"
                                            title="{{ $scOrName ?: 'View Official Receipt' }}"
                                        >
                                            <i data-lucide="file-check-2" class="h-3 w-3"></i>
                                            View OR
                                        </a>
                                    @else
                                        <span class="inline-flex items-center gap-1 rounded-full border border-amber-200 bg-amber-50 px-2.5 py-0.5 text-[11px] font-semibold text-amber-700">
                                            No OR attached
                                        </span>
                                    @endif
                                </div>
                                <p class="mt-1 text-sm text-gray-500">{{ $rr->receiving_report_form_number }} · {{ $rr->receiving_report_received_from ?: 'Supplier' }} · Sign Second Count on the document below</p>
                            </div>
                            <button type="button" @click="requestCloseSign()" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-gray-200 bg-gray-50 text-gray-600 hover:bg-gray-100" title="Close" aria-label="Close">
                                <i data-lucide="x" class="h-4 w-4"></i>
                            </button>
                        </div>

                        @include('partials.document-lineage', [
                            'lineage' => \App\Support\DocumentLineage::forRr((int) $rr->receiving_report_id),
                            'currentType' => 'RR',
                            'statusHint' => \App\Support\DocumentLineage::reviewHint($rr->receiving_report_status ?? null, null, 'rr'),
                        ])

                        <div class="bg-gray-100 p-6">
                            <div class="mx-auto mb-4 w-full max-w-[1095px]">
                                <div
                                    class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm shadow-slate-900/5"
                                    x-data="{
                                        maxPhotos: 3,
                                        photos: [],
                                        limitNotice: '',
                                        syncInput() {
                                            const dt = new DataTransfer();
                                            this.photos.forEach(p => dt.items.add(p.file));
                                            if (this.$refs.photoInput) {
                                                this.$refs.photoInput.files = dt.files;
                                            }
                                        },
                                        addFiles(event) {
                                            const picked = Array.from(event.target.files || []);
                                            this.limitNotice = '';
                                            let skipped = 0;
                                            for (const file of picked) {
                                                if (!file.type || !file.type.startsWith('image/')) continue;
                                                if (this.photos.length >= this.maxPhotos) {
                                                    skipped++;
                                                    continue;
                                                }
                                                this.photos.push({
                                                    id: Date.now() + '-' + Math.random().toString(36).slice(2, 7),
                                                    file,
                                                    name: file.name,
                                                    url: URL.createObjectURL(file),
                                                });
                                            }
                                            if (skipped > 0) {
                                                this.limitNotice = 'Maximum of ' + this.maxPhotos + ' photos allowed.';
                                            }
                                            this.syncInput();
                                            if (event.target) event.target.value = '';
                                        },
                                        removePhoto(index) {
                                            const item = this.photos[index];
                                            if (item && item.url) URL.revokeObjectURL(item.url);
                                            this.photos.splice(index, 1);
                                            this.limitNotice = '';
                                            this.syncInput();
                                        }
                                    }"
                                >
                                    <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700">Product verification photos</label>
                                            <p class="text-xs text-gray-500">Optional. Upload up to 3 photos of the verified products.</p>
                                        </div>
                                        <span class="rounded-full border border-slate-200 bg-slate-50 px-2.5 py-0.5 text-xs font-semibold tabular-nums text-slate-600" x-text="photos.length + ' / ' + maxPhotos"></span>
                                    </div>

                                    {{-- Real form input synced via DataTransfer --}}
                                    <input type="file" name="verification_photos[]" x-ref="photoInput" multiple accept="image/*" class="hidden">

                                    <div class="flex flex-wrap items-center gap-2">
                                        <label
                                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-100"
                                            :class="photos.length >= maxPhotos ? 'pointer-events-none opacity-50' : ''"
                                        >
                                            <i data-lucide="image-plus" class="h-3.5 w-3.5"></i>
                                            <span x-text="photos.length >= maxPhotos ? 'Maximum reached (3)' : 'Choose Photos'"></span>
                                            <input type="file" accept="image/*" multiple class="hidden" :disabled="photos.length >= maxPhotos" @change="addFiles($event)">
                                        </label>
                                        <span x-show="limitNotice" x-text="limitNotice" class="text-xs font-medium text-amber-700" style="display:none;"></span>
                                    </div>

                                    <div x-show="photos.length > 0" class="mt-3 grid grid-cols-1 gap-2.5 sm:grid-cols-3" style="display:none;">
                                        <template x-for="(photo, idx) in photos" :key="photo.id">
                                            <div class="group relative flex items-center gap-2.5 rounded-lg border border-slate-200 bg-slate-50/70 p-2">
                                                <img :src="photo.url" :alt="photo.name" class="h-12 w-12 shrink-0 rounded-md border border-slate-200 object-cover bg-white">
                                                <div class="min-w-0 flex-1">
                                                    <p class="truncate text-xs font-medium text-slate-700" :title="photo.name" x-text="photo.name"></p>
                                                    <p class="text-[11px] text-slate-400" x-text="'Photo ' + (idx + 1)"></p>
                                                </div>
                                                <button
                                                    type="button"
                                                    @click="removePhoto(idx)"
                                                    title="Remove photo"
                                                    aria-label="Remove photo"
                                                    class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-md border border-slate-200 bg-white text-slate-500 transition hover:border-rose-200 hover:bg-rose-50 hover:text-rose-600"
                                                >
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
                                                </button>
                                            </div>
                                        </template>
                                    </div>
                                </div>

                                @php
                                    $inspectLines = $rrItems
                                        ->filter(fn ($line) => empty($line->receiving_report_item_verified) && filled($line->receiving_report_item_article ?? null))
                                        ->values();
                                    $inspectLabels = \App\Support\BackOrders::replacementLabels($inspectLines);
                                    $verifiedCount = $rrItems->filter(fn ($line) => !empty($line->receiving_report_item_verified))->count();
                                @endphp
                                @if($inspectLines->isNotEmpty())
                                    @php
                                        $inspectInitRows = $inspectLines->map(function ($line) {
                                            $ord = $line->receiving_report_item_ordered_qty !== null ? (int) $line->receiving_report_item_ordered_qty : null;
                                            $qty = (int) ($line->receiving_report_item_quantity ?? 0);
                                            $dmg = \App\Support\BackOrders::damagedQty($line);
                                            $lineSerials = trim((string) ($line->receiving_report_item_serial_number ?? '')) !== ''
                                                ? array_values(array_filter(array_map('trim', preg_split('/[\r\n,;]+/', (string) $line->receiving_report_item_serial_number) ?: []), fn ($s) => $s !== ''))
                                                : [];
                                            $dmgUnits = [];
                                            if ($dmg > 0 && preg_match_all('/#(\d+)/', (string) ($line->receiving_report_item_condition_remarks ?? ''), $mDmg)) {
                                                $dmgUnits = collect($mDmg[1])->map(fn ($n) => (int) $n)->filter(fn ($n) => $n >= 1 && $n <= $qty)->unique()->sort()->values()->all();
                                            }
                                            if ($dmg > 0 && count($dmgUnits) !== $dmg) {
                                                $dmgUnits = range(1, min($dmg, max(1, $qty)));
                                            }
                                            return [
                                                'id' => (int) $line->receiving_report_item_id,
                                                'ordered' => $ord,
                                                'delivered' => $qty,
                                                'damaged' => $dmg,
                                                'serials' => $lineSerials,
                                                'damagedUnits' => $dmgUnits,
                                            ];
                                        })->values()->all();
                                    @endphp
                                    <div
                                        class="mt-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm shadow-slate-900/5"
                                        x-data="{
                                            rows: @js($inspectInitRows),
                                            maxOrderedOf(r) {
                                                if (r.ordered === null || r.ordered === '' || typeof r.ordered === 'undefined') return 999999;
                                                return Math.max(0, Math.floor(Number(r.ordered) || 0));
                                            },
                                            clampDelivered(r, el, finalize = false) {
                                                const raw = el ? String(el.value ?? '').trim() : String(r.delivered ?? '').trim();
                                                if (raw === '' && !finalize) {
                                                    r.delivered = 0;
                                                    if (Number(r.damaged) > 0) r.damaged = 0;
                                                    this.syncUnitsFromCount(r);
                                                    return;
                                                }
                                                const maxOrd = this.maxOrderedOf(r);
                                                let val = Math.floor(Number(raw));
                                                if (!Number.isFinite(val) || val < 0) val = 0;
                                                if (val > maxOrd) val = maxOrd;
                                                r.delivered = val;
                                                if (el && el.value !== String(val)) el.value = String(val);
                                                let dmg = Math.floor(Number(r.damaged) || 0);
                                                if (dmg < 0) dmg = 0;
                                                if (dmg > val) r.damaged = val;
                                                this.syncUnitsFromCount(r);
                                            },
                                            clampDamaged(r, el, finalize = false) {
                                                const raw = el ? String(el.value ?? '').trim() : String(r.damaged ?? '').trim();
                                                if (raw === '' && !finalize) {
                                                    r.damaged = 0;
                                                    this.syncUnitsFromCount(r);
                                                    return;
                                                }
                                                const maxDmg = Math.min(this.maxOrderedOf(r), Math.max(0, Math.floor(Number(r.delivered) || 0)));
                                                let val = Math.floor(Number(raw));
                                                if (!Number.isFinite(val) || val < 0) val = 0;
                                                if (val > maxDmg) val = maxDmg;
                                                r.damaged = val;
                                                if (el && el.value !== String(val)) el.value = String(val);
                                                this.syncUnitsFromCount(r);
                                            },
                                            goodOf(r) {
                                                const d = Math.max(0, Number(r.delivered) || 0);
                                                const b = Math.max(0, Math.min(d, Number(r.damaged) || 0));
                                                return Math.max(0, d - b);
                                            },
                                            missingOf(r) {
                                                if (r.ordered === null || r.ordered === '') return 0;
                                                const o = Math.max(0, Number(r.ordered) || 0);
                                                const d = Math.max(0, Number(r.delivered) || 0);
                                                return Math.max(0, o - d);
                                            },
                                            damagedOf(r) {
                                                const d = Math.max(0, Number(r.delivered) || 0);
                                                return Math.max(0, Math.min(d, Number(r.damaged) || 0));
                                            },
                                            isUnitDamaged(r, unitNum) {
                                                return Array.isArray(r.damagedUnits) && r.damagedUnits.includes(unitNum);
                                            },
                                            toggleUnitDamaged(r, unitNum) {
                                                if (!Array.isArray(r.damagedUnits)) r.damagedUnits = [];
                                                const idx = r.damagedUnits.indexOf(unitNum);
                                                if (idx >= 0) r.damagedUnits.splice(idx, 1);
                                                else r.damagedUnits.push(unitNum);
                                                r.damagedUnits.sort((a, b) => a - b);
                                                r.damaged = r.damagedUnits.length;
                                            },
                                            syncUnitsFromCount(r) {
                                                const d = Math.max(0, Number(r.delivered) || 0);
                                                const target = Math.max(0, Math.min(d, Number(r.damaged) || 0));
                                                if (!Array.isArray(r.damagedUnits)) r.damagedUnits = [];
                                                r.damagedUnits = r.damagedUnits.filter((n) => n >= 1 && n <= d).sort((a, b) => a - b);
                                                while (r.damagedUnits.length > target) r.damagedUnits.pop();
                                                for (let u = 1; u <= d && r.damagedUnits.length < target; u++) {
                                                    if (!r.damagedUnits.includes(u)) r.damagedUnits.push(u);
                                                }
                                                r.damagedUnits.sort((a, b) => a - b);
                                            },
                                            unitIndices(r) {
                                                const d = Math.max(0, Math.min(10, Number(r.delivered) || 0));
                                                return Array.from({ length: d }, (_, i) => i + 1);
                                            },
                                            get totalGood() { return this.rows.reduce((s, r) => s + this.goodOf(r), 0); },
                                            get totalMissing() { return this.rows.reduce((s, r) => s + this.missingOf(r), 0); },
                                            get totalDamaged() { return this.rows.reduce((s, r) => s + this.damagedOf(r), 0); },
                                            get totalBackOrder() { return this.totalMissing + this.totalDamaged; }
                                        }"
                                    >
                                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                            <div>
                                                <p class="text-sm font-semibold text-gray-800">Item inspection · second verification</p>
                                                @if($verifiedCount > 0)
                                                    <p class="text-xs text-gray-500">
                                                        {{ $verifiedCount }} row{{ $verifiedCount === 1 ? ' was' : 's were' }} already verified earlier and {{ $verifiedCount === 1 ? 'is' : 'are' }} not shown.
                                                    </p>
                                                @endif
                                            </div>
                                            <div class="inline-flex items-center gap-1.5 text-xs">
                                                <span class="text-slate-500">Result:</span>
                                                <span
                                                    class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-[11px] font-bold"
                                                    :style="totalBackOrder > 0 ? 'background:#fffbeb;color:#b45309;border-color:#fde68a;' : 'background:#ecfdf5;color:#047857;border-color:#a7f3d0;'"
                                                >
                                                    <span class="h-1.5 w-1.5 rounded-full" :style="totalBackOrder > 0 ? 'background:#d97706;' : 'background:#059669;'"></span>
                                                    <span x-text="totalBackOrder > 0 ? 'Partial Receive' : 'Completed'"></span>
                                                </span>
                                            </div>
                                        </div>
                                        <div class="overflow-x-auto">
                                            <table class="w-full text-sm">
                                                <thead>
                                                    <tr class="border-b border-gray-100 text-left text-xs uppercase tracking-wide text-gray-500">
                                                        <th class="py-2 pr-3 font-medium">Article</th>
                                                        <th class="py-2 pr-3 text-center font-medium">Ordered</th>
                                                        <th class="py-2 pr-3 text-center font-medium">Purchaser count</th>
                                                        <th class="w-24 py-2 pr-3 text-center font-medium">
                                                            <span class="block">Delivered</span>
                                                            <span class="block text-[10px] font-normal normal-case text-gray-400">Total arrived</span>
                                                        </th>
                                                        <th class="w-24 py-2 pr-3 text-center font-medium">
                                                            <span class="block">Damaged</span>
                                                            <span class="block text-[10px] font-normal normal-case text-gray-400">Of delivered</span>
                                                        </th>
                                                        <th class="w-24 py-2 pr-3 text-center font-medium">
                                                            <span class="block">Good</span>
                                                            <span class="block text-[10px] font-normal normal-case text-gray-400">To inventory</span>
                                                        </th>
                                                        <th class="py-2 pr-3 text-center font-medium">
                                                            <span class="block">Back Order</span>
                                                            <span class="block text-[10px] font-normal normal-case text-gray-400">Missing + damaged</span>
                                                        </th>
                                                        <th class="py-2 font-medium">Damage remarks</th>
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-gray-100">
                                                    @foreach($inspectLines as $idx => $line)
                                                        @php
                                                            $lineQty = (int) ($line->receiving_report_item_quantity ?? 0);
                                                            $lineOrdered = $line->receiving_report_item_ordered_qty;
                                                            $lineDamaged = \App\Support\BackOrders::damagedQty($line);
                                                            $lineLabel = $inspectLabels[(int) ($line->receiving_report_item_back_order_id ?? 0)] ?? null;
                                                        @endphp
                                                        <tr data-single-inspect-row data-ordered="{{ $lineOrdered !== null ? (int) $lineOrdered : '' }}" class="{{ $lineLabel ? 'bg-sky-50/50' : '' }}">
                                                            <td class="py-2 pr-3 text-gray-800">
                                                                {{ $line->receiving_report_item_article ?: 'Item' }}
                                                                @if($lineLabel)
                                                                    <span class="block text-[11px] font-semibold {{ $lineLabel['new'] ? 'text-violet-700' : 'text-sky-700' }}">{{ $lineLabel['label'] }}{{ filled($line->receiving_report_item_supplier_name ?? null) ? ' · '.$line->receiving_report_item_supplier_name : '' }}</span>
                                                                @endif
                                                            </td>
                                                            <td class="py-2 pr-3 text-center font-medium text-gray-700">{{ $lineOrdered ?? '-' }}</td>
                                                            <td class="py-2 pr-3 text-center text-xs text-gray-500">{{ $lineQty }} delivered{{ $lineDamaged > 0 ? ' · '.$lineDamaged.' damaged' : '' }}</td>
                                                            <td class="py-2 pr-3">
                                                                <input
                                                                    type="number"
                                                                    min="0"
                                                                    @if($lineOrdered !== null) max="{{ (int) $lineOrdered }}" @endif
                                                                    step="1"
                                                                    inputmode="numeric"
                                                                    name="received[{{ $line->receiving_report_item_id }}]"
                                                                    x-model.number="rows[{{ $idx }}].delivered"
                                                                    @keydown="if (['e','E','+','-','.'].includes($event.key)) $event.preventDefault()"
                                                                    @input="clampDelivered(rows[{{ $idx }}], $event.target, false)"
                                                                    @blur="clampDelivered(rows[{{ $idx }}], $event.target, true)"
                                                                    value="{{ $lineQty }}"
                                                                    class="h-9 w-full rounded-lg border border-gray-300 px-2 text-center text-sm"
                                                                >
                                                            </td>
                                                            <td class="py-2 pr-3">
                                                                <input
                                                                    type="number"
                                                                    min="0"
                                                                    :max="Math.min(maxOrderedOf(rows[{{ $idx }}]), Math.max(0, Number(rows[{{ $idx }}].delivered) || 0))"
                                                                    step="1"
                                                                    inputmode="numeric"
                                                                    name="damaged[{{ $line->receiving_report_item_id }}]"
                                                                    x-model.number="rows[{{ $idx }}].damaged"
                                                                    @keydown="if (['e','E','+','-','.'].includes($event.key)) $event.preventDefault()"
                                                                    @input="clampDamaged(rows[{{ $idx }}], $event.target, false)"
                                                                    @blur="clampDamaged(rows[{{ $idx }}], $event.target, true)"
                                                                    value="{{ $lineDamaged }}"
                                                                    class="h-9 w-full rounded-lg border border-gray-300 px-2 text-center text-sm"
                                                                >
                                                                <input type="hidden" name="damaged_units[{{ $line->receiving_report_item_id }}]" :value="(rows[{{ $idx }}].damagedUnits || []).join(',')">
                                                            </td>
                                                            <td class="py-2 pr-3 text-center">
                                                                <span
                                                                    class="inline-flex min-w-[2.25rem] items-center justify-center rounded-full border px-2 py-0.5 text-xs font-bold tabular-nums"
                                                                    :style="goodOf(rows[{{ $idx }}]) > 0 ? 'background:#ecfdf5;color:#047857;border-color:#a7f3d0;' : 'background:#f1f5f9;color:#64748b;border-color:#cbd5e1;'"
                                                                    x-text="goodOf(rows[{{ $idx }}])"
                                                                ></span>
                                                            </td>
                                                            <td class="py-2 pr-3 text-center">
                                                                <div class="inline-flex flex-wrap items-center justify-center gap-1">
                                                                    <template x-if="missingOf(rows[{{ $idx }}]) > 0">
                                                                        <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-semibold" style="background:#fffbeb;color:#b45309;border-color:#fde68a;" x-text="missingOf(rows[{{ $idx }}]) + ' missing'"></span>
                                                                    </template>
                                                                    <template x-if="damagedOf(rows[{{ $idx }}]) > 0">
                                                                        <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-semibold" style="background:#fef2f2;color:#b91c1c;border-color:#fecaca;" x-text="damagedOf(rows[{{ $idx }}]) + ' damaged'"></span>
                                                                    </template>
                                                                    <template x-if="missingOf(rows[{{ $idx }}]) === 0 && damagedOf(rows[{{ $idx }}]) === 0">
                                                                        <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-semibold" style="background:#ecfdf5;color:#047857;border-color:#a7f3d0;">None</span>
                                                                    </template>
                                                                </div>
                                                            </td>
                                                            <td class="py-2">
                                                                <input
                                                                    type="text"
                                                                    maxlength="500"
                                                                    name="damaged_remarks[{{ $line->receiving_report_item_id }}]"
                                                                    value="{{ $line->receiving_report_item_damage_remarks ?? '' }}"
                                                                    placeholder="e.g. cracked casing"
                                                                    class="h-9 w-full rounded-lg border border-gray-300 px-3 text-sm"
                                                                >
                                                            </td>
                                                        </tr>
                                                        <tr x-show="rows[{{ $idx }}].delivered > 0 && rows[{{ $idx }}].delivered <= 10 && (rows[{{ $idx }}].delivered > 1 || (rows[{{ $idx }}].serials && rows[{{ $idx }}].serials.length > 0))" class="bg-slate-50/70">
                                                            <td colspan="8" class="px-3 py-2">
                                                                <div class="flex flex-wrap items-center gap-2 text-xs">
                                                                    <span class="font-semibold text-slate-500">Per-unit condition:</span>
                                                                    <template x-for="uNum in unitIndices(rows[{{ $idx }}])" :key="'u-' + {{ $line->receiving_report_item_id }} + '-' + uNum">
                                                                        <button
                                                                            type="button"
                                                                            @click="toggleUnitDamaged(rows[{{ $idx }}], uNum)"
                                                                            class="inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition"
                                                                            :class="isUnitDamaged(rows[{{ $idx }}], uNum) ? 'border-rose-300 bg-rose-50 text-rose-700 hover:bg-rose-100' : 'border-emerald-200 bg-white text-slate-700 hover:bg-emerald-50'"
                                                                            title="Click to toggle Good / Damaged"
                                                                        >
                                                                            <span class="font-mono text-[11px]" x-text="(rows[{{ $idx }}].serials && rows[{{ $idx }}].serials[uNum - 1]) ? rows[{{ $idx }}].serials[uNum - 1] : ('Unit #' + uNum)"></span>
                                                                            <span
                                                                                class="rounded-full px-1.5 py-0.5 text-[10px] font-bold leading-none"
                                                                                :class="isUnitDamaged(rows[{{ $idx }}], uNum) ? 'bg-rose-200/80 text-rose-800' : 'bg-emerald-100 text-emerald-700'"
                                                                                x-text="isUnitDamaged(rows[{{ $idx }}], uNum) ? 'Damaged' : 'Good'"
                                                                            ></span>
                                                                        </button>
                                                                    </template>
                                                                </div>
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                @endif
                            </div>

                            @include('partials.receiving-report-paper', [
                                'editable' => false,
                                'allowMultiSupplier' => true,
                                'signSecondCount' => true,
                                'hideInlineRemarks' => true,
                                'rr' => $rr,
                                'rows' => $rrItems,
                                'officerName' => auth()->user()->user_full_name ?? 'Receiving Officer',
                                'signSuffix' => (string) $rr->receiving_report_id,
                                'printId' => null,
                                'printClass' => '',
                            ])

                            <div class="mx-auto mt-4 w-full max-w-[1095px] rounded-xl border border-slate-200 bg-white px-4 py-3.5 shadow-sm shadow-slate-900/5">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="text-xs font-semibold text-slate-700">Remarks <span class="font-normal text-slate-400">(from Purchaser)</span></p>
                                </div>
                                @if($scRemarks !== '')
                                    <div class="mt-2 rounded-lg border border-slate-200 bg-slate-50/70 px-3 py-2 text-sm leading-relaxed text-slate-800 whitespace-pre-wrap break-words">{{ $scRemarks }}</div>
                                @else
                                    <div class="mt-2 rounded-lg border border-slate-200 bg-slate-50/60 px-3 py-2 text-sm text-slate-400">No remarks provided.</div>
                                @endif
                            </div>

                            <div id="roSigSlot-{{ $rr->receiving_report_id }}" class="mx-auto mt-4 w-full max-w-[1095px] min-w-0"></div>
                        </div>

                        <div class="flex items-center justify-end gap-2 border-t border-gray-200 bg-white px-6 py-4">
                            <button type="button" @click="requestCloseSign()" class="rounded-lg px-4 py-2.5 text-sm font-medium text-gray-700 transition hover:text-gray-900">Cancel</button>
                            <button
                                type="button"
                                @click="openSingleScConfirm({{ $rr->receiving_report_id }}, @js($rr->receiving_report_form_number ?: 'RR-'.$rr->receiving_report_id), @js($rr->receiving_report_received_from ?: ($rr->supplier_name ?: 'Supplier')), @js($scFundLabel && $scFundLabel !== 'Not chosen' ? $scFundLabel : ''), @js(\App\Support\WorkflowNotifier::recipientName($rr->receiving_report_submitted_by ?? null, 'the Purchaser')), {{ $scIsCa ? 'true' : 'false' }})"
                                class="rounded-lg bg-[#0025cc] px-4 py-2.5 text-sm font-medium text-white transition hover:bg-blue-800"
                            >
                                Confirm Second Count
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    @endforeach

    {{-- SINGLE SECOND COUNT CONFIRMATION MODAL --}}
    <div
        x-show="singleScConfirmOpen"
        x-cloak
        class="fixed inset-0 flex items-center justify-center bg-black/55 p-4"
        style="z-index: 99999;"
        @keydown.escape.window="if (singleScConfirmOpen && !singleScConfirmSubmitting) singleScConfirmOpen = false"
        @click.self="if (!singleScConfirmSubmitting) singleScConfirmOpen = false"
        role="dialog"
        aria-modal="true"
        aria-labelledby="single-sc-confirm-title"
    >
        <div @click.stop class="w-full max-w-lg overflow-hidden rounded-2xl bg-white shadow-2xl">
            <div class="flex items-start justify-between gap-4 border-b border-slate-100 px-6 py-5">
                <div class="flex items-center gap-3.5">
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-blue-200 bg-blue-50 text-[#0025cc]">
                        <i data-lucide="clipboard-check" class="h-5 w-5"></i>
                    </div>
                    <div>
                        <h3 id="single-sc-confirm-title" class="text-base font-bold text-slate-900">Confirm Second Count?</h3>
                        <p class="mt-0.5 text-xs text-slate-500">
                            <span class="font-semibold text-slate-700" x-text="singleScConfirmMeta.rr"></span>
                            <span> · </span>
                            <span x-text="singleScConfirmMeta.supplier"></span>
                        </p>
                    </div>
                </div>
                <button
                    type="button"
                    @click="if (!singleScConfirmSubmitting) singleScConfirmOpen = false"
                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-600"
                    aria-label="Close confirmation"
                >
                    <i data-lucide="x" class="h-4 w-4"></i>
                </button>
            </div>

            <div class="space-y-4 px-6 py-5">
                {{-- Prominent Inspection Result Banner --}}
                <div
                    class="rounded-xl border-2 p-4"
                    :style="(singleScConfirmMeta.missing + singleScConfirmMeta.damaged) > 0
                        ? 'background:#fffbeb;border-color:#f59e0b;'
                        : (singleScConfirmMeta.needsLiq
                            ? 'background:#eff6ff;border-color:#2563eb;'
                            : 'background:#ecfdf5;border-color:#10b981;')"
                >
                    <div class="flex items-center justify-between gap-3">
                        <div class="flex items-center gap-2.5">
                            <span
                                class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-white shadow-sm"
                                :style="(singleScConfirmMeta.missing + singleScConfirmMeta.damaged) > 0
                                    ? 'background:#d97706;'
                                    : (singleScConfirmMeta.needsLiq ? 'background:#2563eb;' : 'background:#059669;')"
                            >
                                <i data-lucide="check" class="h-4 w-4" x-show="(singleScConfirmMeta.missing + singleScConfirmMeta.damaged) === 0 && !singleScConfirmMeta.needsLiq"></i>
                                <i data-lucide="file-text" class="h-4 w-4" x-show="(singleScConfirmMeta.missing + singleScConfirmMeta.damaged) === 0 && singleScConfirmMeta.needsLiq"></i>
                                <i data-lucide="alert-triangle" class="h-4 w-4" x-show="(singleScConfirmMeta.missing + singleScConfirmMeta.damaged) > 0"></i>
                            </span>
                            <div>
                                <p
                                    class="text-[10px] font-bold uppercase tracking-wider"
                                    :style="(singleScConfirmMeta.missing + singleScConfirmMeta.damaged) > 0
                                        ? 'color:#b45309;'
                                        : (singleScConfirmMeta.needsLiq ? 'color:#1d4ed8;' : 'color:#047857;')"
                                >Inspection Result</p>
                                <p
                                    class="text-base font-extrabold leading-tight"
                                    :style="(singleScConfirmMeta.missing + singleScConfirmMeta.damaged) > 0
                                        ? 'color:#92400e;'
                                        : (singleScConfirmMeta.needsLiq ? 'color:#1e3a8a;' : 'color:#065f46;')"
                                    x-text="(singleScConfirmMeta.missing + singleScConfirmMeta.damaged) > 0
                                        ? 'Partial Receive (Back Order)'
                                        : (singleScConfirmMeta.needsLiq ? 'Needs Liquidation Report' : 'Completed')"
                                ></p>
                            </div>
                        </div>
                        <span
                            class="inline-flex items-center rounded-full px-3 py-1 text-xs font-bold text-white shadow-sm"
                            :style="(singleScConfirmMeta.missing + singleScConfirmMeta.damaged) > 0
                                ? 'background:#d97706;'
                                : (singleScConfirmMeta.needsLiq ? 'background:#2563eb;' : 'background:#059669;')"
                            x-text="(singleScConfirmMeta.missing + singleScConfirmMeta.damaged) > 0
                                ? 'Incomplete'
                                : (singleScConfirmMeta.needsLiq ? 'For Liquidation' : 'All Good')"
                        ></span>
                    </div>
                    <div class="mt-3 flex flex-wrap items-center gap-2 text-xs">
                        <span class="inline-flex items-center gap-1 rounded-lg border border-emerald-200 bg-white px-2.5 py-1 font-semibold text-emerald-800">
                            Good to inventory: <span class="tabular-nums font-bold" x-text="singleScConfirmMeta.good"></span>
                        </span>
                        <template x-if="(singleScConfirmMeta.missing + singleScConfirmMeta.damaged) === 0 && singleScConfirmMeta.needsLiq">
                            <span class="inline-flex items-center gap-1 rounded-lg border border-blue-200 bg-white px-2.5 py-1 font-semibold text-blue-800">
                                Cash Advance · Liquidation required next
                            </span>
                        </template>
                        <template x-if="singleScConfirmMeta.missing > 0">
                            <span class="inline-flex items-center gap-1 rounded-lg border border-amber-300 bg-white px-2.5 py-1 font-semibold text-amber-800">
                                Missing: <span class="tabular-nums font-bold" x-text="singleScConfirmMeta.missing"></span>
                            </span>
                        </template>
                        <template x-if="singleScConfirmMeta.damaged > 0">
                            <span class="inline-flex items-center gap-1 rounded-lg border border-rose-300 bg-white px-2.5 py-1 font-semibold text-rose-700">
                                Damaged: <span class="tabular-nums font-bold" x-text="singleScConfirmMeta.damaged"></span>
                            </span>
                        </template>
                    </div>
                </div>

                {{-- Where this RR will be sent next --}}
                <div class="rounded-xl border border-slate-200 bg-slate-50/80 p-3.5 text-xs">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Where it will be sent</p>
                    <ul class="mt-2 space-y-1.5 text-slate-700">
                        <li class="flex items-start gap-2">
                            <i data-lucide="send" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-[#0025cc]"></i>
                            <span>
                                <span class="font-semibold text-slate-900">Purchaser (<span x-text="singleScConfirmMeta.purchaser"></span>):</span>
                                <span
                                    x-text="(singleScConfirmMeta.missing + singleScConfirmMeta.damaged) > 0
                                        ? 'Sent back as Incomplete with open Back Order(s) for replacement delivery.'
                                        : (singleScConfirmMeta.needsLiq
                                            ? 'Second count verified — returned to Purchaser to file a Liquidation Report before this Cash Advance can close.'
                                            : 'Marked Completed and returned to Purchaser records (no Liquidation required).')"
                                ></span>
                            </span>
                        </li>
                        <template x-if="singleScConfirmMeta.good > 0">
                            <li class="flex items-start gap-2">
                                <i data-lucide="package-check" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-emerald-600"></i>
                                <span>
                                    <span class="font-semibold text-slate-900">System Administrator (Inventory):</span>
                                    <span><span class="font-semibold tabular-nums" x-text="singleScConfirmMeta.good"></span> verified good unit(s) queued to Add to Inventory.</span>
                                </span>
                            </li>
                        </template>
                    </ul>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2.5 border-t border-slate-100 bg-slate-50/70 px-6 py-4">
                <button
                    type="button"
                    @click="singleScConfirmOpen = false"
                    :disabled="singleScConfirmSubmitting"
                    class="rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50 disabled:opacity-50"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    @click="submitSingleScConfirm()"
                    :disabled="singleScConfirmSubmitting"
                    class="inline-flex items-center gap-2 rounded-lg bg-[#0025cc] px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-800 disabled:opacity-60"
                >
                    <span x-text="singleScConfirmSubmitting ? 'Confirming...' : 'Yes, Confirm Second Count'"></span>
                </button>
            </div>
        </div>
    </div>

    {{-- GROUP VIEW RRS CAROUSEL MODAL --}}
    <div
        x-show="groupViewOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
        @keydown.escape.window="if (groupViewOpen) groupViewOpen = false"
        @click="groupViewOpen = false"
    >
        <div @click.stop class="flex max-h-[92vh] w-full max-w-5xl flex-col overflow-hidden rounded-xl bg-white shadow-2xl">
            <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-3.5">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 class="truncate text-base font-semibold text-slate-900" x-text="groupViewPr"></h3>
                        <span
                            class="inline-flex items-center rounded-full border border-blue-200 bg-blue-50 px-2.5 py-0.5 text-xs font-bold text-[#0025cc]"
                            x-text="groupViewItems.length + (groupViewItems.length === 1 ? ' RR' : ' RRs')"
                        ></span>
                    </div>
                    <p
                        class="mt-0.5 truncate text-xs text-slate-500"
                        x-text="groupViewItems[groupViewIdx] ? (groupViewItems[groupViewIdx].rr + ' · ' + groupViewItems[groupViewIdx].supplier) : ''"
                    ></p>
                </div>
                <div class="flex shrink-0 items-center gap-2">
                    <button
                        type="button"
                        @click="selectGroupViewSlide(groupViewIdx - 1)"
                        :disabled="groupViewIdx <= 0"
                        class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                        aria-label="Previous RR"
                    >
                        <i data-lucide="chevron-left" class="h-4 w-4"></i>
                    </button>
                    <span
                        class="inline-flex h-9 min-w-[3.75rem] items-center justify-center rounded-lg border border-blue-200 bg-blue-50 px-2.5 text-xs font-bold tabular-nums text-[#0025cc]"
                        x-text="(groupViewIdx + 1) + ' of ' + groupViewItems.length"
                    ></span>
                    <button
                        type="button"
                        @click="selectGroupViewSlide(groupViewIdx + 1)"
                        :disabled="groupViewIdx >= groupViewItems.length - 1"
                        class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                        aria-label="Next RR"
                    >
                        <i data-lucide="chevron-right" class="h-4 w-4"></i>
                    </button>
                    <button
                        type="button"
                        @click="groupViewOpen = false"
                        class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 text-slate-700 transition hover:bg-slate-50"
                        aria-label="Close"
                    >
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>
            </div>
            <div class="relative min-h-0 flex-1 bg-slate-100">
                <template x-if="groupViewOpen && groupViewItems[groupViewIdx]">
                    <iframe
                        :key="groupViewItems[groupViewIdx].id"
                        :src="groupViewItems[groupViewIdx].url"
                        :title="groupViewItems[groupViewIdx].rr"
                        class="h-[72vh] w-full border-0 bg-white"
                    ></iframe>
                </template>
            </div>
            <div class="flex flex-wrap items-center justify-center gap-2 border-t border-slate-200 px-4 py-3">
                <template x-for="(item, idx) in groupViewItems" :key="'gv-' + item.id">
                    <button
                        type="button"
                        @click="selectGroupViewSlide(idx)"
                        class="rounded-full px-3 py-1 text-xs font-semibold transition"
                        :class="groupViewIdx === idx ? 'bg-[#0025cc] text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                        x-text="'RR ' + (idx + 1)"
                    ></button>
                </template>
            </div>
        </div>
    </div>

    {{-- Close confirmation dialog for Confirm Second Count modal --}}
    <div
        x-show="closeSignConfirm"
        x-cloak
        class="fixed inset-0 flex items-center justify-center p-4"
        style="z-index: 99999;"
        role="dialog"
        aria-modal="true"
        aria-labelledby="scCloseConfirmTitle"
    >
        <div class="fixed inset-0 bg-slate-900/50 backdrop-blur-[1px]" @click="cancelCloseSign()"></div>
        <div class="relative w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-2xl" @click.stop>
            <div class="flex items-start gap-3">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border" style="background:#fffbeb;border-color:#fde68a;color:#b45309;">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>
                </div>
                <div class="min-w-0 flex-1">
                    <h4 id="scCloseConfirmTitle" class="text-base font-semibold text-slate-950">Close Second Count?</h4>
                    <p class="mt-1 text-sm text-slate-600">Any unsaved counts, damage remarks, or uploaded verification photos will not be saved.</p>
                </div>
            </div>
            <div class="mt-5 flex items-center justify-end gap-2">
                <button
                    type="button"
                    @click="cancelCloseSign()"
                    class="rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50"
                >
                    Keep editing
                </button>
                <button
                    type="button"
                    @click="confirmCloseSign()"
                    class="rounded-lg px-4 py-2 text-sm font-semibold text-white transition hover:opacity-90"
                    style="background:#dc2626;"
                >
                    Discard &amp; Close
                </button>
            </div>
        </div>
    </div>

    <div id="roSigPanelHome" class="hidden">
        @include('receiving-officer.partials.second-count-signature-panel', [
            'savedSignatures' => $savedSignatures ?? collect(),
        ])
    </div>

    <div
        x-show="reviseOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-sm"
        @keydown.escape.window="reviseOpen = false"
    >
        <div class="absolute inset-0" @click="reviseOpen = false"></div>
        <form
            method="POST"
            :action="'/receiving/reports/' + remarksRr + '/revise'"
            enctype="multipart/form-data"
            @click.stop
            class="relative max-h-[calc(100vh-2rem)] w-full max-w-lg overflow-y-auto rounded-2xl bg-white shadow-2xl"
        >
            @csrf
            <div class="border-b border-slate-100 px-6 py-5">
                <div class="flex items-start gap-3">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-amber-200 bg-amber-50 text-amber-700">
                        <i data-lucide="file-pen-line" class="h-5 w-5"></i>
                    </div>
                    <div class="min-w-0 flex-1">
                        <h3 class="text-lg font-semibold text-slate-900">Request revision</h3>
                        <p class="mt-1 text-sm text-slate-500">
                            Send this Receiving Report back to the Purchaser with clear notes on what must be corrected.
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="reviseOpen = false"
                        class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-slate-50 text-slate-500 hover:bg-slate-100"
                        title="Close"
                        aria-label="Close"
                    >
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>
            </div>

            <div class="space-y-4 px-6 py-5">
                <div>
                    <label for="reviseRemarks" class="mb-1.5 block text-sm font-medium text-slate-700">
                        Revision remarks <span class="text-red-500">*</span>
                    </label>
                    <textarea
                        id="reviseRemarks"
                        name="remarks"
                        required
                        rows="5"
                        maxlength="5000"
                        placeholder="Describe what needs to be fixed before this report can be counted again."
                        class="block w-full rounded-xl border border-slate-300 px-3.5 py-3 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-slate-400 focus:ring-2 focus:ring-slate-100"
                    ></textarea>
                </div>
                @include('admin.partials.revision-image-picker', ['pickerId' => 'rrReviseImages'])
                <div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3">
                    <p class="text-xs leading-relaxed text-slate-600">
                        The Purchaser will see these remarks, update the report, and resubmit it for second count. Inventory is not updated until second count is confirmed.
                    </p>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 border-t border-slate-100 bg-white px-6 py-4">
                <button
                    type="button"
                    @click="reviseOpen = false"
                    class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-medium text-slate-700 transition hover:bg-slate-50"
                >
                    Cancel
                </button>
                <button
                    type="submit"
                    class="rounded-lg bg-[#0025cc] px-4 py-2.5 text-sm font-medium text-white transition hover:bg-blue-800"
                >
                    Return for revision
                </button>
            </div>
        </form>
    </div>

    <div
        x-show="returnOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-sm"
        @keydown.escape.window="returnOpen = false"
    >
        <div class="absolute inset-0" @click="returnOpen = false"></div>
        <form
            method="POST"
            :action="'/receiving/reports/' + remarksRr + '/return'"
            enctype="multipart/form-data"
            @click.stop
            class="relative max-h-[calc(100vh-2rem)] w-full max-w-lg overflow-y-auto rounded-2xl bg-white shadow-2xl"
        >
            @csrf
            <div class="border-b border-slate-100 px-6 py-5">
                <div class="flex items-start gap-3">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-rose-200 bg-rose-50 text-rose-700">
                        <i data-lucide="undo-2" class="h-5 w-5"></i>
                    </div>
                    <div class="min-w-0 flex-1">
                        <h3 class="text-lg font-semibold text-slate-900">Return delivery</h3>
                        <p class="mt-1 text-sm text-slate-500">
                            Mark this delivery as returned when items did not arrive correctly.
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="returnOpen = false"
                        class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-slate-50 text-slate-500 hover:bg-slate-100"
                        title="Close"
                        aria-label="Close"
                    >
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>
            </div>

            <div class="space-y-4 px-6 py-5">
                <div>
                    <label for="returnRemarks" class="mb-1.5 block text-sm font-medium text-slate-700">
                        Return reason <span class="text-red-500">*</span>
                    </label>
                    <textarea
                        id="returnRemarks"
                        name="remarks"
                        required
                        rows="5"
                        maxlength="5000"
                        placeholder="Explain why the delivery is being returned to the Purchaser."
                        class="block w-full rounded-xl border border-slate-300 px-3.5 py-3 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-slate-400 focus:ring-2 focus:ring-slate-100"
                    ></textarea>
                </div>
                @include('admin.partials.revision-image-picker', ['pickerId' => 'rrReturnImages'])
                <div class="rounded-xl border border-rose-100 bg-rose-50/70 px-4 py-3">
                    <p class="text-xs leading-relaxed text-rose-800">
                        Items will not be accepted into inventory. The Purchaser is notified with your reason.
                    </p>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 border-t border-slate-100 bg-white px-6 py-4">
                <button
                    type="button"
                    @click="returnOpen = false"
                    class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-medium text-slate-700 transition hover:bg-slate-50"
                >
                    Cancel
                </button>
                <button
                    type="submit"
                    class="rounded-lg bg-rose-700 px-4 py-2.5 text-sm font-medium text-white transition hover:bg-rose-800"
                >
                    Return to Purchaser
                </button>
            </div>
        </form>
    </div>

    {{-- GROUP SECOND COUNT CAROUSEL MODAL --}}
    <div
        x-show="batchScOpen"
        x-cloak
        class="fixed inset-0 z-50 overflow-y-auto"
        @keydown.escape.window="if (batchScConfirmOpen) { batchScConfirmOpen = false; } else if (batchScOpen) { batchScOpen = false; }"
    >
        <div class="fixed inset-0 bg-black/45" @click="batchScOpen = false"></div>
        <div class="relative flex min-h-full items-start justify-center p-4 sm:p-6" @click="batchScOpen = false">
            <div @click.stop class="relative my-auto w-full max-w-5xl overflow-hidden rounded-2xl bg-white shadow-2xl">
                <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-4">
                    <div class="flex items-center gap-3">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#0025cc] text-white">
                            <i data-lucide="clipboard-check" class="h-5 w-5"></i>
                        </div>
                        <div>
                            <h3 class="text-lg font-semibold text-slate-950">Confirm Second Count</h3>
                            <p class="text-xs text-slate-500" x-text="batchScPr + ' · Review each RR then confirm Second Count'"></p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="batchScOpen = false"
                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-slate-50 text-slate-600 hover:bg-slate-100"
                        aria-label="Close"
                    >
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>

                {{-- Carousel Switcher Bar --}}
                <div class="border-b border-blue-100 bg-blue-50/70 px-6 py-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="inline-flex items-center rounded-full bg-[#0025cc] px-2.5 py-0.5 text-[11px] font-bold text-white" x-text="'RR ' + (batchScIdx + 1) + ' of ' + batchScItems.length"></span>
                            <div class="flex flex-wrap items-center gap-1.5">
                                <template x-for="(item, idx) in batchScItems" :key="'bsc-tab-' + item.id">
                                    <button
                                        type="button"
                                        @click="selectBatchScSlide(idx)"
                                        class="inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1 text-xs font-medium transition"
                                        :class="batchScIdx === idx ? 'border-[#0025cc] bg-white text-[#0025cc] shadow-sm' : 'border-blue-200/80 bg-white/60 text-slate-600 hover:bg-white'"
                                    >
                                        <span class="font-semibold" x-text="(idx + 1) + '.'"></span>
                                        <span class="max-w-[150px] truncate" x-text="item.supplier"></span>
                                        <span x-show="item.condition_warn" class="rounded-full bg-amber-100 px-1.5 py-0.2 text-[10px] font-bold text-amber-700" x-text="item.condition_label"></span>
                                    </button>
                                </template>
                            </div>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <button
                                type="button"
                                @click="selectBatchScSlide(batchScIdx - 1)"
                                :disabled="batchScIdx <= 0"
                                class="inline-flex h-8 items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                            >
                                <i data-lucide="chevron-left" class="h-3.5 w-3.5"></i>
                                Prev
                            </button>
                            <button
                                type="button"
                                @click="selectBatchScSlide(batchScIdx + 1)"
                                :disabled="batchScIdx >= batchScItems.length - 1"
                                class="inline-flex h-8 items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                            >
                                Next
                                <i data-lucide="chevron-right" class="h-3.5 w-3.5"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <form
                    x-ref="batchScForm"
                    method="POST"
                    action="{{ route('receiving.rr.batch-second-count') }}"
                    enctype="multipart/form-data"
                    @click="setTimeout(() => syncBatchScSignatures(), 60)"
                    @change="setTimeout(() => syncBatchScSignatures(), 60)"
                >
                    @csrf
                    <input type="hidden" name="return_url" data-ro-return-url value="{{ request()->fullUrl() }}">
                    <input type="hidden" name="signature_image" id="scSigImage-batch" value="">
                    <input type="hidden" name="second_count_by" id="scName-batch" value="{{ auth()->user()->user_full_name ?? 'Receiving Officer' }}">
                    <img id="scSigOverlay-batch" alt="" class="hidden" style="display:none;">
                    <template x-for="item in batchScSelected()" :key="'bsc-id-' + item.id">
                        <input type="hidden" name="rr_ids[]" :value="item.id">
                    </template>

                    <div class="max-h-[70vh] overflow-y-auto bg-gray-100 p-6">
                        @foreach($reports as $batchRr)
                            @php
                                $batchRrItems = $items->get($batchRr->receiving_report_id, collect())->values();
                                $batchReviewable = in_array($batchRr->receiving_report_status, ['Pending','Submitted','Resubmitted','Under Review'], true);
                            @endphp
                            @if($batchReviewable)
                                <div
                                    data-batch-sc-slide="{{ $batchRr->receiving_report_id }}"
                                    x-show="batchScItems[batchScIdx] && batchScItems[batchScIdx].id === {{ $batchRr->receiving_report_id }}"
                                    x-cloak
                                >
                                    <div class="mx-auto mb-4 w-full max-w-[1095px]">
                                        <div
                                            class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm shadow-slate-900/5"
                                            x-data="{
                                                maxPhotos: 3,
                                                photos: [],
                                                limitNotice: '',
                                                syncInput() {
                                                    const dt = new DataTransfer();
                                                    this.photos.forEach(p => dt.items.add(p.file));
                                                    if (this.$refs.photoInput) this.$refs.photoInput.files = dt.files;
                                                },
                                                addFiles(event) {
                                                    const picked = Array.from(event.target.files || []);
                                                    this.limitNotice = '';
                                                    let skipped = 0;
                                                    for (const file of picked) {
                                                        if (!file.type || !file.type.startsWith('image/')) continue;
                                                        if (this.photos.length >= this.maxPhotos) { skipped++; continue; }
                                                        this.photos.push({ id: Date.now() + '-' + Math.random().toString(36).slice(2, 7), file, name: file.name, url: URL.createObjectURL(file) });
                                                    }
                                                    if (skipped > 0) this.limitNotice = 'Maximum of ' + this.maxPhotos + ' photos allowed.';
                                                    this.syncInput();
                                                    if (event.target) event.target.value = '';
                                                },
                                                removePhoto(index) {
                                                    const item = this.photos[index];
                                                    if (item && item.url) URL.revokeObjectURL(item.url);
                                                    this.photos.splice(index, 1);
                                                    this.limitNotice = '';
                                                    this.syncInput();
                                                }
                                            }"
                                        >
                                            <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                                                <div>
                                                    <label class="block text-sm font-medium text-gray-700">Product verification photos</label>
                                                    <p class="text-xs text-gray-500">Optional. Upload up to 3 photos of the verified products.</p>
                                                </div>
                                                <span class="rounded-full border border-slate-200 bg-slate-50 px-2.5 py-0.5 text-xs font-semibold tabular-nums text-slate-600" x-text="photos.length + ' / ' + maxPhotos"></span>
                                            </div>
                                            <input type="file" name="verification_photos_by_rr[{{ $batchRr->receiving_report_id }}][]" x-ref="photoInput" multiple accept="image/*" class="hidden">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <label
                                                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-100"
                                                    :class="photos.length >= maxPhotos ? 'pointer-events-none opacity-50' : ''"
                                                >
                                                    <i data-lucide="image-plus" class="h-3.5 w-3.5"></i>
                                                    <span x-text="photos.length >= maxPhotos ? 'Maximum reached (3)' : 'Choose Photos'"></span>
                                                    <input type="file" accept="image/*" multiple class="hidden" :disabled="photos.length >= maxPhotos" @change="addFiles($event)">
                                                </label>
                                                <span x-show="limitNotice" x-text="limitNotice" class="text-xs font-medium text-amber-700" style="display:none;"></span>
                                            </div>
                                            <div x-show="photos.length > 0" class="mt-3 grid grid-cols-1 gap-2.5 sm:grid-cols-3" style="display:none;">
                                                <template x-for="(photo, idx) in photos" :key="photo.id">
                                                    <div class="group relative flex items-center gap-2.5 rounded-lg border border-slate-200 bg-slate-50/70 p-2">
                                                        <img :src="photo.url" :alt="photo.name" class="h-12 w-12 shrink-0 rounded-md border border-slate-200 bg-white object-cover">
                                                        <div class="min-w-0 flex-1">
                                                            <p class="truncate text-xs font-medium text-slate-700" :title="photo.name" x-text="photo.name"></p>
                                                            <p class="text-[11px] text-slate-400" x-text="'Photo ' + (idx + 1)"></p>
                                                        </div>
                                                        <button type="button" @click="removePhoto(idx)" title="Remove photo" aria-label="Remove photo" class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-md border border-slate-200 bg-white text-slate-500 transition hover:border-rose-200 hover:bg-rose-50 hover:text-rose-600">
                                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
                                                        </button>
                                                    </div>
                                                </template>
                                            </div>
                                        </div>

                                        @php
                                            $bInspectLines = $batchRrItems
                                                ->filter(fn ($line) => empty($line->receiving_report_item_verified) && filled($line->receiving_report_item_article ?? null))
                                                ->values();
                                            $bInspectLabels = \App\Support\BackOrders::replacementLabels($bInspectLines);
                                            $bVerifiedCount = $batchRrItems->filter(fn ($line) => !empty($line->receiving_report_item_verified))->count();
                                        @endphp
                                        @if($bInspectLines->isNotEmpty())
                                            @php
                                                $bInspectInitRows = $bInspectLines->map(function ($line) {
                                                    $ord = $line->receiving_report_item_ordered_qty !== null ? (int) $line->receiving_report_item_ordered_qty : null;
                                                    $qty = (int) ($line->receiving_report_item_quantity ?? 0);
                                                    $dmg = \App\Support\BackOrders::damagedQty($line);
                                                    $bSerials = trim((string) ($line->receiving_report_item_serial_number ?? '')) !== ''
                                                        ? array_values(array_filter(array_map('trim', preg_split('/[\r\n,;]+/', (string) $line->receiving_report_item_serial_number) ?: []), fn ($s) => $s !== ''))
                                                        : [];
                                                    $bDmgUnits = [];
                                                    if ($dmg > 0 && preg_match_all('/#(\d+)/', (string) ($line->receiving_report_item_condition_remarks ?? ''), $mBDmg)) {
                                                        $bDmgUnits = collect($mBDmg[1])->map(fn ($n) => (int) $n)->filter(fn ($n) => $n >= 1 && $n <= $qty)->unique()->sort()->values()->all();
                                                    }
                                                    if ($dmg > 0 && count($bDmgUnits) !== $dmg) {
                                                        $bDmgUnits = range(1, min($dmg, max(1, $qty)));
                                                    }
                                                    return [
                                                        'id' => (int) $line->receiving_report_item_id,
                                                        'ordered' => $ord,
                                                        'delivered' => $qty,
                                                        'damaged' => $dmg,
                                                        'serials' => $bSerials,
                                                        'damagedUnits' => $bDmgUnits,
                                                    ];
                                                })->values()->all();
                                            @endphp
                                            @php
                                                $bOrPath = $batchRr->receiving_report_or_attachment_path ?? null;
                                                $bOrName = $batchRr->receiving_report_or_attachment_name ?? null;
                                                $bRemarks = trim((string) ($batchRr->receiving_report_remarks ?? ''));
                                            @endphp
                                            <div class="mt-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs">
                                                <div class="flex flex-wrap items-center gap-2">
                                                    @if(filled($batchRr->receiving_report_request_no ?? null))
                                                        @include('partials.procurement-request-no', ['requestNo' => $batchRr->receiving_report_request_no, 'inline' => true, 'showLabel' => false])
                                                    @endif
                                                    <span class="font-semibold text-slate-900">{{ $batchRr->receiving_report_form_number }}</span>
                                                    <span class="text-slate-500">· {{ $batchRr->receiving_report_received_from ?: 'Supplier' }}</span>
                                                </div>
                                                @if($bOrPath)
                                                    <a
                                                        href="{{ asset('storage/'.$bOrPath) }}"
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        class="inline-flex items-center gap-1 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700 transition hover:bg-emerald-100"
                                                        title="{{ $bOrName ?: 'View Official Receipt' }}"
                                                    >
                                                        <i data-lucide="file-check-2" class="h-3 w-3"></i>
                                                        View OR
                                                    </a>
                                                @else
                                                    <span class="inline-flex items-center gap-1 rounded-full border border-amber-200 bg-amber-50 px-2.5 py-0.5 text-[11px] font-semibold text-amber-700">
                                                        No OR attached
                                                    </span>
                                                @endif
                                            </div>
                                            <div
                                                class="mt-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm shadow-slate-900/5"
                                                x-data="{
                                                    rows: @js($bInspectInitRows),
                                                    maxOrderedOf(r) {
                                                        if (r.ordered === null || r.ordered === '' || typeof r.ordered === 'undefined') return 999999;
                                                        return Math.max(0, Math.floor(Number(r.ordered) || 0));
                                                    },
                                                    clampDelivered(r, el, finalize = false) {
                                                        const raw = el ? String(el.value ?? '').trim() : String(r.delivered ?? '').trim();
                                                        if (raw === '' && !finalize) {
                                                            r.delivered = 0;
                                                            if (Number(r.damaged) > 0) r.damaged = 0;
                                                            this.syncUnitsFromCount(r);
                                                            return;
                                                        }
                                                        const maxOrd = this.maxOrderedOf(r);
                                                        let val = Math.floor(Number(raw));
                                                        if (!Number.isFinite(val) || val < 0) val = 0;
                                                        if (val > maxOrd) val = maxOrd;
                                                        r.delivered = val;
                                                        if (el && el.value !== String(val)) el.value = String(val);
                                                        let dmg = Math.floor(Number(r.damaged) || 0);
                                                        if (dmg < 0) dmg = 0;
                                                        if (dmg > val) r.damaged = val;
                                                        this.syncUnitsFromCount(r);
                                                    },
                                                    clampDamaged(r, el, finalize = false) {
                                                        const raw = el ? String(el.value ?? '').trim() : String(r.damaged ?? '').trim();
                                                        if (raw === '' && !finalize) {
                                                            r.damaged = 0;
                                                            this.syncUnitsFromCount(r);
                                                            return;
                                                        }
                                                        const maxDmg = Math.min(this.maxOrderedOf(r), Math.max(0, Math.floor(Number(r.delivered) || 0)));
                                                        let val = Math.floor(Number(raw));
                                                        if (!Number.isFinite(val) || val < 0) val = 0;
                                                        if (val > maxDmg) val = maxDmg;
                                                        r.damaged = val;
                                                        if (el && el.value !== String(val)) el.value = String(val);
                                                        this.syncUnitsFromCount(r);
                                                    },
                                                    goodOf(r) { const d = Math.max(0, Number(r.delivered) || 0); const b = Math.max(0, Math.min(d, Number(r.damaged) || 0)); return Math.max(0, d - b); },
                                                    missingOf(r) { if (r.ordered === null || r.ordered === '') return 0; return Math.max(0, (Math.max(0, Number(r.ordered) || 0)) - (Math.max(0, Number(r.delivered) || 0))); },
                                                    damagedOf(r) { const d = Math.max(0, Number(r.delivered) || 0); return Math.max(0, Math.min(d, Number(r.damaged) || 0)); },
                                                    isUnitDamaged(r, unitNum) { return Array.isArray(r.damagedUnits) && r.damagedUnits.includes(unitNum); },
                                                    toggleUnitDamaged(r, unitNum) {
                                                        if (!Array.isArray(r.damagedUnits)) r.damagedUnits = [];
                                                        const idx = r.damagedUnits.indexOf(unitNum);
                                                        if (idx >= 0) r.damagedUnits.splice(idx, 1);
                                                        else r.damagedUnits.push(unitNum);
                                                        r.damagedUnits.sort((a, b) => a - b);
                                                        r.damaged = r.damagedUnits.length;
                                                    },
                                                    syncUnitsFromCount(r) {
                                                        const d = Math.max(0, Number(r.delivered) || 0);
                                                        const target = Math.max(0, Math.min(d, Number(r.damaged) || 0));
                                                        if (!Array.isArray(r.damagedUnits)) r.damagedUnits = [];
                                                        r.damagedUnits = r.damagedUnits.filter((n) => n >= 1 && n <= d).sort((a, b) => a - b);
                                                        while (r.damagedUnits.length > target) r.damagedUnits.pop();
                                                        for (let u = 1; u <= d && r.damagedUnits.length < target; u++) {
                                                            if (!r.damagedUnits.includes(u)) r.damagedUnits.push(u);
                                                        }
                                                        r.damagedUnits.sort((a, b) => a - b);
                                                    },
                                                    unitIndices(r) { const d = Math.max(0, Math.min(10, Number(r.delivered) || 0)); return Array.from({ length: d }, (_, i) => i + 1); },
                                                    get totalBackOrder() { return this.rows.reduce((s, r) => s + this.missingOf(r) + this.damagedOf(r), 0); }
                                                }"
                                            >
                                                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                                    <div>
                                                        <p class="text-sm font-semibold text-gray-800">Item inspection · second verification</p>
                                                        @if($bVerifiedCount > 0)
                                                            <p class="text-xs text-gray-500">{{ $bVerifiedCount }} row{{ $bVerifiedCount === 1 ? ' was' : 's were' }} already verified earlier and {{ $bVerifiedCount === 1 ? 'is' : 'are' }} not shown.</p>
                                                        @endif
                                                    </div>
                                                    <div class="inline-flex items-center gap-1.5 text-xs">
                                                        <span class="text-slate-500">Result:</span>
                                                        <span
                                                            class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-[11px] font-bold"
                                                            :style="totalBackOrder > 0 ? 'background:#fffbeb;color:#b45309;border-color:#fde68a;' : 'background:#ecfdf5;color:#047857;border-color:#a7f3d0;'"
                                                        >
                                                            <span class="h-1.5 w-1.5 rounded-full" :style="totalBackOrder > 0 ? 'background:#d97706;' : 'background:#059669;'"></span>
                                                            <span x-text="totalBackOrder > 0 ? 'Partial Receive' : 'Completed'"></span>
                                                        </span>
                                                    </div>
                                                </div>
                                                <div class="overflow-x-auto">
                                                    <table class="w-full text-sm">
                                                        <thead>
                                                            <tr class="border-b border-gray-100 text-left text-xs uppercase tracking-wide text-gray-500">
                                                                <th class="py-2 pr-3 font-medium">Article</th>
                                                                <th class="py-2 pr-3 text-center font-medium">Ordered</th>
                                                                <th class="py-2 pr-3 text-center font-medium">Purchaser count</th>
                                                                <th class="w-24 py-2 pr-3 text-center font-medium"><span class="block">Delivered</span><span class="block text-[10px] font-normal normal-case text-gray-400">Total arrived</span></th>
                                                                <th class="w-24 py-2 pr-3 text-center font-medium"><span class="block">Damaged</span><span class="block text-[10px] font-normal normal-case text-gray-400">Of delivered</span></th>
                                                                <th class="w-24 py-2 pr-3 text-center font-medium"><span class="block">Good</span><span class="block text-[10px] font-normal normal-case text-gray-400">To inventory</span></th>
                                                                <th class="py-2 pr-3 text-center font-medium"><span class="block">Back Order</span><span class="block text-[10px] font-normal normal-case text-gray-400">Missing + damaged</span></th>
                                                                <th class="py-2 font-medium">Damage remarks</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody class="divide-y divide-gray-100">
                                                            @foreach($bInspectLines as $bIdx => $bLine)
                                                                @php
                                                                    $bLineQty = (int) ($bLine->receiving_report_item_quantity ?? 0);
                                                                    $bLineOrd = $bLine->receiving_report_item_ordered_qty;
                                                                    $bLineDmg = \App\Support\BackOrders::damagedQty($bLine);
                                                                    $bLineLabel = $bInspectLabels[(int) ($bLine->receiving_report_item_back_order_id ?? 0)] ?? null;
                                                                @endphp
                                                                <tr data-batch-inspect-row data-ordered="{{ $bLineOrd !== null ? (int) $bLineOrd : '' }}" class="{{ $bLineLabel ? 'bg-sky-50/50' : '' }}">
                                                                    <td class="py-2 pr-3 text-gray-800">
                                                                        {{ $bLine->receiving_report_item_article ?: 'Item' }}
                                                                        @if($bLineLabel)
                                                                            <span class="block text-[11px] font-semibold {{ $bLineLabel['new'] ? 'text-violet-700' : 'text-sky-700' }}">{{ $bLineLabel['label'] }}{{ filled($bLine->receiving_report_item_supplier_name ?? null) ? ' · '.$bLine->receiving_report_item_supplier_name : '' }}</span>
                                                                        @endif
                                                                    </td>
                                                                    <td class="py-2 pr-3 text-center font-medium text-gray-700">{{ $bLineOrd ?? '-' }}</td>
                                                                    <td class="py-2 pr-3 text-center text-xs text-gray-500">{{ $bLineQty }} delivered{{ $bLineDmg > 0 ? ' · '.$bLineDmg.' damaged' : '' }}</td>
                                                                    <td class="py-2 pr-3">
                                                                        <input type="number" min="0" @if($bLineOrd !== null) max="{{ (int) $bLineOrd }}" @endif step="1" inputmode="numeric" name="received[{{ $bLine->receiving_report_item_id }}]" x-model.number="rows[{{ $bIdx }}].delivered" @keydown="if (['e','E','+','-','.'].includes($event.key)) $event.preventDefault()" @input="clampDelivered(rows[{{ $bIdx }}], $event.target, false)" @blur="clampDelivered(rows[{{ $bIdx }}], $event.target, true)" value="{{ $bLineQty }}" class="h-9 w-full rounded-lg border border-gray-300 px-2 text-center text-sm">
                                                                    </td>
                                                                    <td class="py-2 pr-3">
                                                                        <input type="number" min="0" :max="Math.min(maxOrderedOf(rows[{{ $bIdx }}]), Math.max(0, Number(rows[{{ $bIdx }}].delivered) || 0))" step="1" inputmode="numeric" name="damaged[{{ $bLine->receiving_report_item_id }}]" x-model.number="rows[{{ $bIdx }}].damaged" @keydown="if (['e','E','+','-','.'].includes($event.key)) $event.preventDefault()" @input="clampDamaged(rows[{{ $bIdx }}], $event.target, false)" @blur="clampDamaged(rows[{{ $bIdx }}], $event.target, true)" value="{{ $bLineDmg }}" class="h-9 w-full rounded-lg border border-gray-300 px-2 text-center text-sm">
                                                                        <input type="hidden" name="damaged_units[{{ $bLine->receiving_report_item_id }}]" :value="(rows[{{ $bIdx }}].damagedUnits || []).join(',')">
                                                                    </td>
                                                                    <td class="py-2 pr-3 text-center">
                                                                        <span class="inline-flex min-w-[2.25rem] items-center justify-center rounded-full border px-2 py-0.5 text-xs font-bold tabular-nums" :style="goodOf(rows[{{ $bIdx }}]) > 0 ? 'background:#ecfdf5;color:#047857;border-color:#a7f3d0;' : 'background:#f1f5f9;color:#64748b;border-color:#cbd5e1;'" x-text="goodOf(rows[{{ $bIdx }}])"></span>
                                                                    </td>
                                                                    <td class="py-2 pr-3 text-center">
                                                                        <div class="inline-flex flex-wrap items-center justify-center gap-1">
                                                                            <template x-if="missingOf(rows[{{ $bIdx }}]) > 0">
                                                                                <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-semibold" style="background:#fffbeb;color:#b45309;border-color:#fde68a;" x-text="missingOf(rows[{{ $bIdx }}]) + ' missing'"></span>
                                                                            </template>
                                                                            <template x-if="damagedOf(rows[{{ $bIdx }}]) > 0">
                                                                                <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-semibold" style="background:#fef2f2;color:#b91c1c;border-color:#fecaca;" x-text="damagedOf(rows[{{ $bIdx }}]) + ' damaged'"></span>
                                                                            </template>
                                                                            <template x-if="missingOf(rows[{{ $bIdx }}]) === 0 && damagedOf(rows[{{ $bIdx }}]) === 0">
                                                                                <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-semibold" style="background:#ecfdf5;color:#047857;border-color:#a7f3d0;">None</span>
                                                                            </template>
                                                                        </div>
                                                                    </td>
                                                                    <td class="py-2">
                                                                        <input type="text" maxlength="500" name="damaged_remarks[{{ $bLine->receiving_report_item_id }}]" value="{{ $bLine->receiving_report_item_damage_remarks ?? '' }}" placeholder="e.g. cracked casing" class="h-9 w-full rounded-lg border border-gray-300 px-3 text-sm">
                                                                    </td>
                                                                </tr>
                                                                <tr x-show="rows[{{ $bIdx }}].delivered > 0 && rows[{{ $bIdx }}].delivered <= 10 && (rows[{{ $bIdx }}].delivered > 1 || (rows[{{ $bIdx }}].serials && rows[{{ $bIdx }}].serials.length > 0))" class="bg-slate-50/70">
                                                                    <td colspan="8" class="px-3 py-2">
                                                                        <div class="flex flex-wrap items-center gap-2 text-xs">
                                                                            <span class="font-semibold text-slate-500">Per-unit condition:</span>
                                                                            <template x-for="uNum in unitIndices(rows[{{ $bIdx }}])" :key="'bu-' + {{ $bLine->receiving_report_item_id }} + '-' + uNum">
                                                                                <button
                                                                                    type="button"
                                                                                    @click="toggleUnitDamaged(rows[{{ $bIdx }}], uNum)"
                                                                                    class="inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition"
                                                                                    :class="isUnitDamaged(rows[{{ $bIdx }}], uNum) ? 'border-rose-300 bg-rose-50 text-rose-700 hover:bg-rose-100' : 'border-emerald-200 bg-white text-slate-700 hover:bg-emerald-50'"
                                                                                    title="Click to toggle Good / Damaged"
                                                                                >
                                                                                    <span class="font-mono text-[11px]" x-text="(rows[{{ $bIdx }}].serials && rows[{{ $bIdx }}].serials[uNum - 1]) ? rows[{{ $bIdx }}].serials[uNum - 1] : ('Unit #' + uNum)"></span>
                                                                                    <span
                                                                                        class="rounded-full px-1.5 py-0.5 text-[10px] font-bold leading-none"
                                                                                        :class="isUnitDamaged(rows[{{ $bIdx }}], uNum) ? 'bg-rose-200/80 text-rose-800' : 'bg-emerald-100 text-emerald-700'"
                                                                                        x-text="isUnitDamaged(rows[{{ $bIdx }}], uNum) ? 'Damaged' : 'Good'"
                                                                                    ></span>
                                                                                </button>
                                                                            </template>
                                                                        </div>
                                                                    </td>
                                                                </tr>
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        @endif
                                    </div>

                                    @include('partials.receiving-report-paper', [
                                        'editable' => false,
                                        'allowMultiSupplier' => true,
                                        'signSecondCount' => true,
                                        'hideInlineRemarks' => true,
                                        'rr' => $batchRr,
                                        'rows' => $batchRrItems,
                                        'officerName' => auth()->user()->user_full_name ?? 'Receiving Officer',
                                        'signSuffix' => 'batch-'.$batchRr->receiving_report_id,
                                        'printId' => null,
                                        'printClass' => '',
                                    ])

                                    <div class="mx-auto mt-4 w-full max-w-[1095px] rounded-xl border border-slate-200 bg-white px-4 py-3.5 shadow-sm shadow-slate-900/5">
                                        <div class="flex items-center justify-between gap-2">
                                            <p class="text-xs font-semibold text-slate-700">Remarks <span class="font-normal text-slate-400">(from Purchaser)</span></p>
                                        </div>
                                        @if($bRemarks !== '')
                                            <div class="mt-2 rounded-lg border border-slate-200 bg-slate-50/70 px-3 py-2 text-sm leading-relaxed text-slate-800 whitespace-pre-wrap break-words">{{ $bRemarks }}</div>
                                        @else
                                            <div class="mt-2 rounded-lg border border-slate-200 bg-slate-50/60 px-3 py-2 text-sm text-slate-400">No remarks provided.</div>
                                        @endif
                                    </div>
                                </div>
                            @endif
                        @endforeach

                        <div id="roSigSlot-batch" class="mx-auto mt-4 w-full max-w-[1095px] min-w-0"></div>
                    </div>

                    <div class="flex items-center justify-end gap-2.5 border-t border-slate-200 bg-white px-6 py-4">
                        <button type="button" @click="batchScOpen = false" class="rounded-lg px-4 py-2 text-sm font-medium text-slate-600 transition hover:text-slate-900">Cancel</button>
                        <button
                            type="button"
                            @click="openBatchScConfirm()"
                            class="rounded-lg bg-[#0025cc] px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-800"
                            x-text="'Confirm Second Count (' + batchScItems.length + ')'"
                        ></button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- GROUP SECOND COUNT 2-STEP SEGMENTED-PILL CONFIRM MODAL --}}
    <div
        x-show="batchScConfirmOpen"
        x-cloak
        class="fixed inset-0 flex items-center justify-center bg-black/55 p-4"
        style="z-index: 99999;"
        @click.self="batchScConfirmOpen = false"
        role="dialog"
        aria-modal="true"
        aria-labelledby="batch-sc-confirm-title"
    >
        <div @click.stop class="w-full max-w-2xl overflow-hidden rounded-2xl bg-white shadow-2xl">
            <div class="flex items-start justify-between gap-4 border-b border-slate-100 px-6 py-5">
                <div class="flex items-center gap-3.5">
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-blue-200 bg-blue-50 text-[#0025cc]">
                        <i data-lucide="clipboard-check" class="h-5 w-5"></i>
                    </div>
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 id="batch-sc-confirm-title" class="text-base font-bold text-slate-900">Confirm Second Count</h3>
                            <span
                                class="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-[11px] font-bold text-emerald-700"
                                x-text="'• ' + batchScSelected().length + ' of ' + batchScItems.length + ' selected'"
                            ></span>
                        </div>
                        <p class="mt-0.5 text-xs text-slate-500" x-text="batchScPr + ' · Choose which RRs to confirm or skip'"></p>
                    </div>
                </div>
                <button
                    type="button"
                    @click="batchScConfirmOpen = false"
                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                    aria-label="Close"
                >
                    <i data-lucide="x" class="h-4 w-4"></i>
                </button>
            </div>

            {{-- STEP 1: Confirm / Skip per RR --}}
            <div x-show="batchScConfirmStep === 'select'" class="px-6 py-5">
                <div class="max-h-[300px] divide-y divide-slate-100 overflow-y-auto rounded-xl border border-slate-200 bg-white">
                    <template x-for="item in batchScItems" :key="'bsc-sel-' + item.id">
                        <div class="flex items-center justify-between gap-4 px-4 py-3.5 transition hover:bg-slate-50/70">
                            <div class="flex min-w-0 items-start gap-3">
                                <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full transition" :class="item.selected ? 'bg-[#0025cc]' : 'bg-slate-300'"></span>
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-sm font-bold text-slate-900" x-text="item.rr"></span>
                                        <span class="inline-flex items-center rounded-full border border-blue-200 bg-blue-50 px-2 py-0.5 text-[11px] font-semibold text-[#0025cc]" x-text="item.payment"></span>
                                        <span x-show="item.condition_warn" class="inline-flex items-center rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-700" x-text="item.condition_label"></span>
                                    </div>
                                    <p class="mt-0.5 truncate text-xs text-slate-500" x-text="[item.supplier, item.rfc].filter(Boolean).join(' · ')"></p>
                                </div>
                            </div>
                            <div class="inline-flex shrink-0 items-center rounded-lg border border-slate-200 bg-slate-50 p-0.5">
                                <button
                                    type="button"
                                    @click="item.selected = true"
                                    class="rounded-md px-3 py-1 text-xs font-semibold transition"
                                    :class="item.selected ? 'bg-white text-[#0025cc] shadow-sm' : 'text-slate-500 hover:text-slate-800'"
                                >
                                    Confirm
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
                            @click="batchScSelectAll(true)"
                            class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 font-semibold text-slate-700 transition hover:bg-slate-50"
                            x-text="'Confirm all (' + batchScItems.length + ')'"
                        ></button>
                        <button
                            type="button"
                            @click="batchScSelectAll(false)"
                            class="px-1.5 py-1 font-medium text-slate-500 transition hover:text-slate-900"
                        >
                            Reset
                        </button>
                    </div>
                    <span
                        class="inline-flex items-center rounded-full border border-blue-200 bg-blue-50 px-3 py-1 text-xs font-bold text-[#0025cc]"
                        x-text="batchScSelected().length + ' to confirm'"
                    ></span>
                </div>
            </div>

            {{-- STEP 2: Flat Confirmation List --}}
            <div x-show="batchScConfirmStep === 'confirm'" x-cloak class="px-6 py-5">
                <p class="mb-3 text-xs font-medium text-slate-600">
                    Second Count will be confirmed for the following <strong class="text-slate-900" x-text="batchScSelected().length"></strong> Receiving Report(s):
                </p>
                <div class="max-h-[260px] divide-y divide-slate-100 overflow-y-auto rounded-xl border border-slate-200 bg-slate-50/50">
                    <template x-for="(item, idx) in batchScSelected()" :key="'bsc-cfm-' + item.id">
                        <div class="flex items-center justify-between gap-3 px-4 py-3 text-xs">
                            <div class="flex min-w-0 items-center gap-2.5">
                                <span class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-blue-100 text-[11px] font-bold text-[#0025cc]" x-text="idx + 1"></span>
                                <div class="min-w-0">
                                    <p class="font-semibold text-slate-900" x-text="item.rr + ' · ' + item.supplier"></p>
                                    <p class="text-[11px] text-slate-500" x-text="[item.rfc, item.payment].filter(Boolean).join(' · ')"></p>
                                </div>
                            </div>
                            <div class="flex shrink-0 items-center gap-1.5">
                                <span x-show="item.condition_warn" class="rounded-full border border-amber-200 bg-amber-50 px-2.5 py-0.5 text-[11px] font-semibold text-amber-700" x-text="item.condition_label"></span>
                                <span class="rounded-full border border-blue-200 bg-blue-50 px-2.5 py-0.5 text-[11px] font-semibold text-[#0025cc]">Confirm</span>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <div class="flex items-center justify-between border-t border-slate-100 bg-slate-50/70 px-6 py-4">
                <div>
                    <button
                        type="button"
                        x-show="batchScConfirmStep === 'confirm'"
                        x-cloak
                        @click="batchScConfirmStep = 'select'"
                        class="px-2 py-2 text-sm font-medium text-slate-600 transition hover:text-slate-950"
                    >
                        Back
                    </button>
                </div>
                <div class="flex items-center gap-2.5">
                    <button
                        type="button"
                        @click="batchScConfirmOpen = false"
                        class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        x-show="batchScConfirmStep === 'select'"
                        :disabled="batchScSelected().length === 0"
                        @click="batchScConfirmStep = 'confirm'"
                        class="rounded-xl bg-[#0025cc] px-5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-800 disabled:cursor-not-allowed disabled:opacity-40"
                        x-text="'Review & Confirm (' + batchScSelected().length + '/' + batchScItems.length + ')'"
                    ></button>
                    <button
                        type="button"
                        x-show="batchScConfirmStep === 'confirm'"
                        x-cloak
                        :disabled="batchScSubmitting || batchScSelected().length === 0"
                        @click="submitBatchSecondCount()"
                        class="rounded-xl bg-[#0025cc] px-5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-800 disabled:cursor-not-allowed disabled:opacity-50"
                        x-text="batchScSubmitting ? 'Confirming...' : ('Confirm Second Count (' + batchScSelected().length + ')')"
                    ></button>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    [x-cloak] { display: none !important; }
    @media print {
        @page { size: A4 portrait; margin: 8mm; }
        .rr-print-active { background: #fff !important; }
    }
</style>

@include('admin.partials.view-mode-script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (typeof window.bindAdminViewMode === 'function') {
        window.bindAdminViewMode({
            tableId: 'roRrTable',
            cardsId: 'roRrCards',
            buttonSelector: '.ro-rr-view-btn',
            storageKey: 'ro_rr_view',
        });
    }
    if (typeof lucide !== 'undefined' && lucide.createIcons) lucide.createIcons();

    document.querySelectorAll('[data-second-count-form]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            var id = form.getAttribute('data-second-count-form');
            var hidden = document.getElementById('scSigImage-' + id);
            var nameInput = document.getElementById('scName-' + id);
            var hasSig = hidden && String(hidden.value || '').indexOf('data:image/') === 0;
            if (!hasSig) {
                event.preventDefault();
                if (typeof window.showMpToast === 'function') {
                    showMpToast('Please add a signature (draw, upload, or pick a saved one) before confirming.', {
                        title: 'Signature required',
                        type: 'warning',
                        timer: 3600
                    });
                } else {
                    alert('Please add a signature before confirming Second Count.');
                }
                return;
            }
            if (nameInput && !String(nameInput.value || '').trim()) {
                nameInput.value = @json(auth()->user()->user_full_name ?? auth()->user()->user_username ?? 'Receiving Officer');
            }
            var retInput = form.querySelector('[data-ro-return-url]');
            if (retInput) retInput.value = window.location.href;
        });
    });
});
</script>
@endsection
