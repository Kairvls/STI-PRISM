@extends(!empty($isPresidentPortal) ? 'layouts.president-layout' : 'layouts.admin-layout')

@section('page-title', !empty($isPresidentPortal) ? 'Canvass Approvals' : 'Purchase Approvals')
@section('page-subtitle', !empty($isPresidentPortal)
    ? 'Review forwarded supplier quotations above the direct-approval threshold and decide which offers to accept.'
    : 'Compare supplier quotations, finalize offers, or forward above-budget canvasses to the President.')

@section('content')
@include('partials.ris-purchaser-sheet-styles')
@include('partials.ris-signature-overlay-styles')
@php
    $isPresidentPortal = !empty($isPresidentPortal);
    $portalPrefix = $portalPrefix ?? ($isPresidentPortal ? 'president' : \App\Support\AdminPortal::prefix());
    $risBudgetLimit = (float) ($risBudgetLimit ?? \App\Support\RisApprovalBudget::limit());
    $savedSigList = ($savedSignatures ?? collect())->map(function ($s) {
        $rawId = $s->user_signature_id ?? $s->signature_id ?? 0;

        return [
            'id' => is_numeric($rawId) ? (int) $rawId : (string) $rawId,
            'label' => (string) (($s->user_signature_label ?? $s->label ?? '') ?: 'Saved signature'),
            'url' => (string) ($s->preview_url ?? ''),
        ];
    })->values()->all();

    $filterMeta = [
        'all' => ['label' => 'All', 'count' => $counts['all']],
        'pending' => ['label' => 'Pending Review', 'count' => $counts['pending']],
        'approved' => ['label' => 'Approved', 'count' => $counts['approved']],
        'returned' => ['label' => 'Returned', 'count' => $counts['returned']],
        'rejected' => ['label' => 'Rejected', 'count' => $counts['rejected'] ?? 0],
    ];
    $activeTitle = $filterMeta[$filter]['label'] ?? 'All';
    $period = $period ?? '';
    $dateFrom = $dateFrom ?? '';
    $dateTo = $dateTo ?? '';
    $dateRangeLabel = $dateRangeLabel ?? '';
    $summaryReport = $summaryReport ?? [];
    $dateQueryParams = array_filter([
        'period' => $period !== 'custom' ? $period : '',
        'date_from' => $dateFrom,
        'date_to' => $dateTo,
    ]);
    $hasDateFilter = $period !== '' || $dateFrom !== '' || $dateTo !== '';
@endphp

<div class="mx-auto max-w-7xl space-y-4 pb-12">
    {{-- Shared 3-Phase Switcher: Pending review | Reviewed RIS | Awaiting Issued by --}}
    @include('admin.partials.ris-phase-tabs', [
        'phase' => 'accept',
        'pendingAcceptCount' => $pendingAcceptCount ?? $counts['pending'],
        'readyToSignCount' => $readyToSignCount ?? 0,
        'awaitingIssuedCount' => $awaitingIssuedCount ?? 0,
    ])

    {{-- Main Unified Table Card (matches Reviewed RIS) --}}
    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        {{-- Card Header --}}
        <div class="px-5 pt-4 pb-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <div class="flex items-center gap-2.5">
                        <h2 class="text-base font-semibold text-slate-900">Canvass Requests</h2>
                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">
                            {{ $canvasses->total() }} total
                        </span>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    @if (! $isPresidentPortal && $canAct && ! \App\Support\OicSession::isActive())
                        <button
                            type="button"
                            onclick="document.getElementById('canvassBudgetLimitModal')?.classList.remove('hidden'); document.getElementById('canvassBudgetLimitModal')?.classList.add('flex');"
                            class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-blue-200 bg-blue-50/70 px-3 text-xs font-semibold text-[#0025cc] transition hover:bg-blue-100/70"
                            title="Set the maximum canvass total the School Administrator can directly approve"
                        >
                            <i data-lucide="sliders-horizontal" class="h-3.5 w-3.5"></i>
                            <span>
                                Approval Threshold: ₱{{ number_format($risBudgetLimit, 2) }}@if (($risBudgetExcess ?? 0) > 0) (+₱{{ number_format($risBudgetExcess, 2) }})@endif
                            </span>
                        </button>
                    @endif
                    <a
                        href="{{ route($portalPrefix.'.canvass-review.export-pdf', array_filter(array_merge(['filter' => $filter, 'urgency' => $urgency, 'search' => $search], $dateQueryParams))) }}"
                        title="Export the current Canvass Requests table to PDF"
                        class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-gray-200 bg-white px-3 text-xs font-semibold text-gray-700 transition hover:bg-gray-50"
                    >
                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                        </svg>
                        Export PDF
                    </a>
                </div>
            </div>

            {{-- Sub-filters + Full-Width Search & Filter Row --}}
            <div class="mt-4 space-y-3 border-t border-slate-100 pt-3.5">
                <div class="inline-flex flex-wrap items-center gap-1 rounded-xl border border-slate-200 bg-slate-50/70 p-1">
                    @foreach ($filterMeta as $key => $meta)
                        <a
                            href="{{ route($portalPrefix.'.canvass-review.index', array_filter(array_merge(['filter' => $key, 'urgency' => $urgency, 'approval_type' => $approvalType ?? '', 'status_filter' => $statusFilter ?? '', 'search' => $search], $dateQueryParams))) }}"
                            class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition {{ $filter === $key ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}"
                        >
                            <span>{{ $meta['label'] }}</span>
                            <span class="rounded-full px-1.5 py-0.5 text-[10px] font-bold {{ $filter === $key ? 'bg-slate-100 text-slate-800' : 'text-slate-500' }}">{{ $meta['count'] }}</span>
                        </a>
                    @endforeach
                </div>

                <form method="GET" action="{{ route($portalPrefix.'.canvass-review.index') }}" class="flex w-full flex-wrap items-center gap-2">
                    <input type="hidden" name="filter" value="{{ $filter }}">
                    @if ($period !== '' && $period !== 'custom')
                        <input type="hidden" name="period" value="{{ $period }}">
                    @endif
                    @if ($dateFrom !== '')
                        <input type="hidden" name="date_from" value="{{ $dateFrom }}">
                    @endif
                    @if ($dateTo !== '')
                        <input type="hidden" name="date_to" value="{{ $dateTo }}">
                    @endif
                    <div class="relative min-w-[220px] flex-1">
                        <svg class="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35m1.85-5.15a7 7 0 11-14 0 7 7 0 0114 0z"/>
                        </svg>
                        <input
                            type="search"
                            name="search"
                            value="{{ $search }}"
                            placeholder="Search CVS no., Request no., purchaser, or purpose..."
                            class="h-9 w-full rounded-xl border border-slate-200 bg-white py-2 pl-8 pr-3 text-xs text-slate-900 outline-none focus:border-blue-500"
                        >
                    </div>
                    <select
                        name="status_filter"
                        onchange="this.form.submit()"
                        class="h-9 shrink-0 rounded-xl border border-slate-200 bg-white px-3 text-xs font-medium text-slate-700 outline-none focus:border-blue-500"
                    >
                        <option value="">All statuses</option>
                        @if (! $isPresidentPortal)
                            <option value="pending" @selected(($statusFilter ?? '') === 'pending')>Pending</option>
                            <option value="reviewing" @selected(($statusFilter ?? '') === 'reviewing')>Reviewing</option>
                        @endif
                        <option value="forwarded" @selected(($statusFilter ?? '') === 'forwarded')>Forwarded</option>
                        @if (! $isPresidentPortal)
                            <option value="approved_sa" @selected(($statusFilter ?? '') === 'approved_sa')>Approved (School Admin)</option>
                        @endif
                        <option value="approved_president" @selected(($statusFilter ?? '') === 'approved_president')>Approved (President)</option>
                        <option value="returned" @selected(($statusFilter ?? '') === 'returned')>Returned</option>
                        <option value="rejected" @selected(($statusFilter ?? '') === 'rejected')>Rejected</option>
                    </select>
                    <select
                        name="urgency"
                        onchange="this.form.submit()"
                        class="h-9 shrink-0 rounded-xl border border-slate-200 bg-white px-3 text-xs font-medium text-slate-700 outline-none focus:border-blue-500"
                    >
                        <option value="">All urgency</option>
                        <option value="Urgent" @selected($urgency === 'Urgent')>Urgent</option>
                        <option value="Non-Urgent" @selected($urgency === 'Non-Urgent')>Non-Urgent</option>
                    </select>
                    @if (! $isPresidentPortal)
                        <select
                            name="approval_type"
                            onchange="this.form.submit()"
                            class="h-9 shrink-0 rounded-xl border border-slate-200 bg-white px-3 text-xs font-medium text-slate-700 outline-none focus:border-blue-500"
                        >
                            <option value="">All approvals</option>
                            <option value="direct" @selected(($approvalType ?? '') === 'direct')>Approve Directly</option>
                            <option value="president" @selected(($approvalType ?? '') === 'president')>Needs President Approval</option>
                        </select>
                    @endif
                    <div x-data="{ calOpen: false }" class="relative inline-flex shrink-0 items-center" @click.outside="calOpen = false">
                        <button
                            type="button"
                            @click="calOpen = !calOpen"
                            title="{{ $hasDateFilter && $dateRangeLabel !== '' ? ('Filtered: '.$dateRangeLabel.' — click to change') : 'Filter by date or range' }}"
                            aria-label="Filter by date or range"
                            class="inline-flex h-9 items-center gap-1.5 rounded-xl border px-2.5 text-xs font-medium transition {{ $hasDateFilter ? 'border-blue-300 bg-blue-50 text-blue-700 hover:bg-blue-100' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}"
                        >
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                            </svg>
                            @if ($hasDateFilter && $dateRangeLabel !== '')
                                <span class="max-w-[140px] truncate tabular-nums">{{ $dateRangeLabel }}</span>
                            @endif
                        </button>
                        @if ($hasDateFilter)
                            <a
                                href="{{ route($portalPrefix.'.canvass-review.index', array_filter(['filter' => $filter, 'urgency' => $urgency, 'approval_type' => $approvalType ?? '', 'status_filter' => $statusFilter ?? '', 'search' => $search])) }}"
                                title="Clear date filter"
                                aria-label="Clear date filter"
                                class="ml-1 inline-flex h-7 w-7 items-center justify-center rounded-lg border border-slate-200 bg-white text-xs font-bold text-slate-500 transition hover:bg-slate-100 hover:text-slate-800"
                            >×</a>
                        @endif

                        <div
                            x-show="calOpen"
                            x-cloak
                            class="absolute right-0 top-[calc(100%+0.4rem)] z-40 w-72 rounded-2xl border border-slate-200 bg-white p-3.5 shadow-xl"
                        >
                            <p class="mb-2 text-xs font-semibold text-slate-900">Filter by date or range</p>
                            <div class="mb-2.5 flex flex-wrap gap-1.5">
                                @foreach (['today' => 'Today', 'week' => 'This week', 'month' => 'This month', 'year' => 'This year'] as $pKey => $pLabel)
                                    <a
                                        href="{{ route($portalPrefix.'.canvass-review.index', array_filter(['filter' => $filter, 'urgency' => $urgency, 'approval_type' => $approvalType ?? '', 'status_filter' => $statusFilter ?? '', 'search' => $search, 'period' => $pKey])) }}"
                                        class="rounded-lg border px-2 py-1 text-[11px] font-semibold transition {{ $period === $pKey ? 'border-blue-500 bg-blue-50 text-blue-700' : 'border-slate-200 bg-slate-50 text-slate-600 hover:bg-slate-100' }}"
                                    >
                                        {{ $pLabel }}
                                    </a>
                                @endforeach
                            </div>
                            <div class="grid grid-cols-2 gap-2 border-t border-slate-100 pt-2.5">
                                <div>
                                    <label class="mb-1 block text-[10px] font-semibold uppercase tracking-wide text-slate-500">From</label>
                                    <input
                                        type="date"
                                        x-ref="tbFrom"
                                        value="{{ $dateFrom }}"
                                        class="h-8 w-full rounded-lg border border-slate-200 bg-white px-2 text-xs text-slate-800 outline-none focus:border-blue-500"
                                    >
                                </div>
                                <div>
                                    <label class="mb-1 block text-[10px] font-semibold uppercase tracking-wide text-slate-500">To</label>
                                    <input
                                        type="date"
                                        x-ref="tbTo"
                                        value="{{ $dateTo }}"
                                        class="h-8 w-full rounded-lg border border-slate-200 bg-white px-2 text-xs text-slate-800 outline-none focus:border-blue-500"
                                    >
                                </div>
                            </div>
                            <div class="mt-2.5 flex items-center justify-end gap-1.5">
                                <button
                                    type="button"
                                    @click="calOpen = false"
                                    class="inline-flex h-7 items-center rounded-lg px-2.5 text-xs font-medium text-slate-500 hover:bg-slate-100"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="button"
                                    @click="
                                        const params = new URLSearchParams(window.location.search);
                                        params.delete('period');
                                        params.delete('submitted');
                                        const f = ($refs.tbFrom?.value || '').trim();
                                        const t = ($refs.tbTo?.value || '').trim();
                                        if (f) params.set('date_from', f); else params.delete('date_from');
                                        if (t) params.set('date_to', t); else params.delete('date_to');
                                        window.prismVisit('?' + params.toString());
                                    "
                                    class="inline-flex h-7 items-center rounded-lg bg-[#0025cc] px-3 text-xs font-semibold text-white hover:bg-blue-800"
                                >
                                    Apply
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        {{-- Table --}}
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-xs">
                <thead class="bg-slate-50/80 text-left text-[11px] font-bold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="px-5 py-3.5">Canvass No.</th>
                        <th class="px-4 py-3.5">Request No.</th>
                        <th class="px-4 py-3.5">Items &amp; Attachments</th>
                        <th class="px-4 py-3.5">Requested By</th>
                        <th class="px-4 py-3.5">Submitted</th>
                        <th class="px-4 py-3.5">Status</th>
                        <th class="px-5 py-3.5 text-center">Actions</th>
                    </tr>
                </thead>

                @forelse ($canvasses as $row)
                    @php
                        $cid = (int) $row->canvass_id;
                        $ws = $workspaces[$cid] ?? null;
                        $displayNo = \App\Support\CanvassWorkflow::displayNumber($row);
                        $isInitiallyOpen = ($openCanvassId === $cid);
                        $rowUrgency = \App\Support\RisWorkflow::normalizeUrgency($row->canvass_urgency ?? null);
                        $firstItemName = $ws && $ws['items']->isNotEmpty()
                            ? (string) ($ws['items']->first()->canvass_item_name ?: $ws['items']->first()->catalog_item_name)
                            : '—';
                        $extraItemCount = $ws ? max(0, $ws['items']->count() - 1) : 0;
                        $rowAttachments = $ws ? $ws['attachments'] : collect();

                        $isFinalApproved = in_array((string) $row->canvass_status, [
                            \App\Support\CanvassWorkflow::STATUS_APPROVED,
                            \App\Support\CanvassWorkflow::STATUS_APPROVED_SCHOOL_ADMIN,
                            \App\Support\CanvassWorkflow::STATUS_APPROVED_PRESIDENT,
                            \App\Support\CanvassWorkflow::STATUS_CONVERTED,
                        ], true);

                        $activeOicRow = \App\Support\OicSession::active();
                        $wsBoot = [
                            'canvassId' => $cid,
                            'displayNo' => $displayNo,
                            'requestNo' => (string) ($row->canvass_request_no ?? ''),
                            'urgency' => $rowUrgency,
                            'ownerName' => (string) ($row->owner_name ?: 'Purchaser'),
                            'adminName' => (string) (
                                $isFinalApproved && ! empty($row->canvass_reviewed_by_name)
                                    ? $row->canvass_reviewed_by_name
                                    : ($isFinalApproved && ! empty($row->reviewer_name)
                                        ? $row->reviewer_name
                                        : ($activeOicRow
                                            ? \App\Support\OicSession::signerDisplayName($activeOicRow)
                                            : (auth()->user()->user_full_name ?? ($isPresidentPortal ? 'President' : \App\Support\AccountingSigner::SIGNATURE_TITLE))))
                            ),
                            'status' => \App\Support\CanvassWorkflow::resolveDisplayStatus((string) $row->canvass_status, $row->linked_ris_status ?? null),
                            'submittedAt' => $row->canvass_submitted_at ? \Carbon\Carbon::parse($row->canvass_submitted_at)->format('M d, Y h:i A') : '—',
                            'atpDate' => $row->canvass_submitted_at ? \Carbon\Carbon::parse($row->canvass_submitted_at)->format('m/d/Y') : now()->format('m/d/Y'),
                            'reviewedDate' => ($isFinalApproved && $row->canvass_reviewed_at) ? \Carbon\Carbon::parse($row->canvass_reviewed_at)->format('m/d/Y') : now()->format('m/d/Y'),
                            'purpose' => (string) ($row->canvass_purpose ?? ''),
                            'purchaserSignature' => (string) (\App\Support\RisWorkflow::normalizeDrawnSignature($row->canvass_purchaser_signature ?? null) ?? ($row->canvass_purchaser_signature ?? '')),
                            'adminSignature' => (string) (
                                (! $isFinalApproved && ($isPresidentPortal || $activeOicRow))
                                    ? ($savedSigList[0]['url'] ?? '')
                                    : ((\App\Support\RisWorkflow::normalizeDrawnSignature($row->canvass_admin_signature ?? null) ?? ($row->canvass_admin_signature ?: '')) ?: ($savedSigList[0]['url'] ?? ''))
                            ),
                            'linkedRisNumber' => (string) ($row->linked_ris_number ?? ''),
                            'schoolAdminReviewerName' => (string) ($row->canvass_reviewed_by_name ?: ($row->reviewer_name ?: 'School Administrator')),
                            'schoolAdminReviewedAt' => $row->canvass_reviewed_at ? \Carbon\Carbon::parse($row->canvass_reviewed_at)->format('M d, Y h:i A') : '',
                            'schoolAdminReviewNote' => trim((string) ($row->canvass_review_note ?? '')),
                            'isForwardedFromSchoolAdmin' => (string) $row->canvass_status === \App\Support\CanvassWorkflow::STATUS_FORWARDED_PRESIDENT,
                            'canAct' => (bool) $canAct,
                            'isPresidentPortal' => (bool) $isPresidentPortal,
                            'budgetLimit' => (float) $risBudgetLimit,
                            'budgetExcess' => (float) ($risBudgetExcess ?? 0),
                            'estimatedLowestTotal' => (float) ($row->estimated_lowest_total ?? 0),
                            'initiallyOpen' => (bool) $isInitiallyOpen,
                            'startReviewUrl' => $canAct ? route($portalPrefix.'.canvass-review.start-review', $cid) : '',
                            'approveItemBaseUrl' => $canAct ? url($portalPrefix.'/canvass-review/'.$cid.'/items') : '',
                            'bulkApproveUrl' => $canAct ? route($portalPrefix.'.canvass-review.bulk-approve', $cid) : '',
                            'bulkReturnUrl' => $canAct ? route($portalPrefix.'.canvass-review.bulk-return', $cid) : '',
                            'bulkRejectUrl' => $canAct ? route($portalPrefix.'.canvass-review.bulk-reject', $cid) : '',
                            'forwardToPresidentUrl' => ($canAct && ! $isPresidentPortal) ? route($portalPrefix.'.canvass-review.forward-to-president', $cid) : '',
                            'printUrl' => route($portalPrefix.'.canvass-review.print', $cid),
                            'savedSignatures' => $savedSigList,
                            'attachments' => $rowAttachments->map(fn ($a) => [
                                'name' => (string) $a->canvass_attachment_original_name,
                                'sizeKb' => number_format(($a->canvass_attachment_size ?? 0) / 1024, 1),
                                'url' => route($portalPrefix.'.canvass-review.attachments.preview', $a->canvass_attachment_id),
                            ])->values()->all(),
                            'items' => $ws ? $ws['items']->map(fn ($it) => [
                                'id' => (int) $it->canvass_item_id,
                                'name' => (string) ($it->canvass_item_name ?: $it->catalog_item_name),
                                'qty' => max(1, (int) $it->canvass_item_quantity),
                                'uom' => (string) ($it->uom_name ?: 'Pc'),
                                'status' => (string) $it->canvass_item_status,
                                'isSoleSource' => !empty($it->canvass_item_is_sole_source),
                                'soleSourceReason' => trim((string) ($it->canvass_item_sole_source_reason ?? '')),
                                'reviewNote' => (string) ($it->canvass_item_review_note ?? ''),
                                'nonLowestJustification' => trim((string) ($it->canvass_item_non_lowest_justification ?? '')),
                                'offers' => $it->comparison_offers->map(fn ($o) => [
                                    'id' => (int) $o->canvass_offer_id,
                                    'brand' => (string) ($o->brand_name ?: '—'),
                                    'unit' => (string) ($o->display_uom_label ?: ($o->offer_uom_name ?: ($it->uom_name ?: 'Pc'))),
                                    'supplierId' => (int) $o->supplier_id,
                                    'supplier' => (string) $o->supplier_display_name,
                                    'isLowest' => (bool) ($o->is_lowest ?? false),
                                    'paymentMethod' => (string) ($o->supplier_payment_method ?? \App\Support\ProcurementPaymentPath::DIRECT_PAYMENT),
                                    'paymentMethodLabel' => \App\Support\ProcurementPaymentPath::label($o->supplier_payment_method ?? \App\Support\ProcurementPaymentPath::DIRECT_PAYMENT),
                                    'payeeIsPurchaser' => \App\Support\ProcurementPaymentPath::payeeIsPurchaser($o->supplier_payment_method ?? \App\Support\ProcurementPaymentPath::DIRECT_PAYMENT),
                                    'blacklisted' => (bool) ($o->supplier_is_blacklisted ?? false),
                                    'blacklistReason' => trim((string) ($o->supplier_blacklist_reason ?? '')),
                                    'caution' => (string) ($o->supplier_caution_risk ?? ''),
                                    'cautionIssues' => (int) ($o->supplier_caution_issues ?? 0),
                                    'cautionSummary' => trim((string) ($o->supplier_caution_summary ?? '')),
                                    'cautionLabel' => trim((string) ($o->supplier_caution_label ?? '')),
                                    'cautionLast' => trim((string) ($o->supplier_caution_last ?? '')),
                                    'brandAvoid' => (bool) ($o->brand_avoid ?? false),
                                    'brandDefects' => (int) ($o->brand_defect_count ?? 0),
                                    'pack' => (float) ($o->offer_units_per_pack ?? 1),
                                    'unitCost' => (float) ($o->offer_unit_price ?? 0),
                                    'checked' => (bool) $o->is_selected,
                                    'schoolAdminChosen' => (bool) $o->is_selected && in_array((string) $row->canvass_status, [
                                        \App\Support\CanvassWorkflow::STATUS_FORWARDED_PRESIDENT,
                                        \App\Support\CanvassWorkflow::STATUS_APPROVED_PRESIDENT,
                                    ], true),
                                    'approvedQty' => $o->is_selected ? (string) max(1, (int) ($o->approved_offer_units ?? $o->computed_offer_units)) : '',
                                ])->values()->all(),
                            ])->values()->all() : [],
                        ];
                    @endphp

                    <tbody
                        x-data="canvassReviewCard(@js($wsBoot))"
                        x-init="init()"
                        class="divide-y divide-slate-100 bg-white"
                    >
                        <tr class="border-b border-slate-200/70 transition hover:bg-slate-50/70">
                            {{-- 1. CANVASS NO. + URGENCY --}}
                            <td class="px-5 py-4 align-top">
                                <div class="font-bold text-slate-900" x-text="displayNo"></div>
                                <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                                    <span
                                        class="inline-flex items-center rounded-md px-2 py-0.5 text-[10px] font-bold"
                                        style="{{ $rowUrgency === 'Urgent' ? 'background:#dc2626;color:#ffffff;' : 'background:#dcfce7;color:#15803d;' }}"
                                    >
                                        {{ $rowUrgency }}
                                    </span>
                                    <span
                                        x-show="linkedRisNumber"
                                        class="inline-flex items-center rounded-md px-2 py-0.5 text-[10px] font-semibold"
                                        style="background:#ccfbf1;color:#0f766e;"
                                        x-text="linkedRisNumber"
                                    ></span>
                                </div>
                            </td>

                            {{-- 2. REQUEST NO. --}}
                            <td class="px-4 py-4 align-top">
                                @if (! empty($row->canvass_request_no))
                                    <span class="inline-flex rounded-lg border border-blue-200 bg-blue-50/70 px-2.5 py-1 text-[11px] font-semibold text-blue-700">
                                        {{ $row->canvass_request_no }}
                                    </span>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>

                            {{-- 3. ITEMS & ATTACHMENTS --}}
                            <td class="px-4 py-4 align-top">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="font-semibold text-slate-900">{{ $firstItemName }}</span>
                                    @if ($extraItemCount > 0)
                                        @include('partials.closable-more-popover', [
                                            'moreCount' => $extraItemCount,
                                            'heading' => 'Canvass items',
                                            'popoverKey' => 'canvass-review-'.$cid,
                                            'rows' => ($ws ? $ws['items'] : collect())->map(fn ($it) => [
                                                'title' => (string) ($it->canvass_item_name ?: $it->catalog_item_name),
                                                'meta' => 'Qty '.max(1, (int) ($it->canvass_item_quantity ?? 1)).' '.($it->uom_name ?: 'pcs'),
                                            ])->values()->all(),
                                        ])
                                    @endif
                                </div>
                                @if (! empty($row->canvass_purpose))
                                    <p class="mt-0.5 max-w-xs truncate text-[11px] text-slate-500">{{ $row->canvass_purpose }}</p>
                                @endif
                                @if ($rowAttachments->isNotEmpty())
                                    <div class="mt-1.5 flex flex-col gap-0.5">
                                        @foreach ($rowAttachments->take(2) as $att)
                                            <a
                                                href="{{ route($portalPrefix.'.canvass-review.attachments.preview', $att->canvass_attachment_id) }}"
                                                target="_blank"
                                                rel="noopener"
                                                class="max-w-[230px] truncate text-[11px] font-semibold text-blue-700 hover:underline"
                                                title="{{ $att->canvass_attachment_original_name }}"
                                            >
                                                {{ $att->canvass_attachment_original_name }}
                                            </a>
                                        @endforeach
                                        @if ($rowAttachments->count() > 2)
                                            <span class="text-[10px] text-slate-400">+{{ $rowAttachments->count() - 2 }} more file(s)</span>
                                        @endif
                                    </div>
                                @endif
                            </td>

                            {{-- 4. REQUESTED BY --}}
                            <td class="px-4 py-4 align-top">
                                <div class="font-semibold text-slate-900">{{ $row->owner_name ?: 'Purchaser' }}</div>
                            </td>

                            {{-- 5. DATE --}}
                            <td class="whitespace-nowrap px-4 py-4 align-top text-slate-600">
                                @php
                                    $cvsDateVal = $row->canvass_submitted_at ?? $row->canvass_created_at ?? null;
                                @endphp
                                {{ $cvsDateVal ? \Carbon\Carbon::parse($cvsDateVal)->format('M d, Y') : '—' }}
                            </td>

                            {{-- 6. STATUS --}}
                            <td class="px-4 py-4 align-top">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span
                                        class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-0.5 text-[11px] font-bold"
                                        :style="statusBadgeStyle()"
                                    >
                                        <span class="h-1.5 w-1.5 shrink-0 rounded-full" :style="'background:' + statusDotColor() + ';'"></span>
                                        <span x-text="shortStatus()"></span>
                                    </span>
                                    <span
                                        x-cloak
                                        x-show="isWithinExcess()"
                                        class="inline-flex items-center gap-1 whitespace-nowrap rounded-full border px-2 py-0.5 text-[10px] font-bold"
                                        style="background:#fffbeb;border-color:#fde68a;color:#b45309;"
                                    >
                                        Within excess
                                    </span>
                                </div>
                                <div
                                    x-cloak
                                    x-show="isLockedForPresident()"
                                    class="mt-1 whitespace-nowrap text-[11px] font-medium leading-tight text-slate-600"
                                >Needs President Approval</div>
                                <div x-show="!isLockedForPresident() && statusSubtext()" class="mt-1 whitespace-nowrap text-[11px] font-medium leading-tight text-slate-600" x-text="statusSubtext()"></div>
                                <div
                                    x-cloak
                                    x-show="!isPresidentPortal && canAct && isReviewable() && !isLockedForPresident() && !isWithinExcess() && Number(estimatedLowestTotal || 0) > 0"
                                    class="mt-1 whitespace-nowrap text-[11px] font-medium leading-tight"
                                    style="color:#047857;"
                                >Within threshold · Approve Directly</div>
                                <div
                                    x-cloak
                                    x-show="isWithinExcess()"
                                    class="mt-1 text-[11px] font-semibold"
                                    style="color:#b45309;"
                                >Within excess · Direct or Forward</div>
                                <div class="mt-1 text-[11px] text-slate-500">
                                    <span x-text="approvedCount() + ' of ' + items.length + ' approved'"></span>
                                    <span x-show="rejectedCount() > 0" style="color:#dc2626;" x-text="' · ' + rejectedCount() + ' rejected'"></span>
                                </div>
                            </td>

                            {{-- 6. ACTIONS (matches RIS Approvals icon + primary action pattern) --}}
                            <td class="px-5 py-4 text-right align-top">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    <button
                                        type="button"
                                        @click="openWorkspace()"
                                        :data-tip="isLockedForPresident() ? 'View Canvass (Needs President Approval)' : (canAct && isReviewable() ? 'Review & Approve Canvass' : 'View Canvass')"
                                        data-tip-place="above"
                                        :aria-label="isLockedForPresident() ? 'View Canvass (Needs President Approval)' : (canAct && isReviewable() ? 'Review & Approve Canvass' : 'View Canvass')"
                                        class="inline-flex h-8 w-8 items-center justify-center rounded-xl transition hover:opacity-85"
                                        :style="canAct && isReviewable() && !isLockedForPresident()
                                            ? 'background:#eff6ff;color:#0025cc;'
                                            : 'background:#ffffff;border:1px solid #cbd5e1;color:#334155;'"
                                    >
                                        <template x-if="canAct && isReviewable() && !isLockedForPresident()">
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/>
                                            </svg>
                                        </template>
                                        <template x-if="!(canAct && isReviewable() && !isLockedForPresident())">
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                            </svg>
                                        </template>
                                    </button>

                                    <button
                                        type="button"
                                        x-cloak
                                        x-show="canForwardToPresident()"
                                        @click="openForwardPresidentModal()"
                                        :disabled="busy"
                                        :data-tip="isLockedForPresident() ? 'Forward to President (Above threshold)' : (isWithinExcess() ? 'Forward to President (Within excess)' : 'Forward to President (Optional)')"
                                        data-tip-place="above"
                                        aria-label="Forward to President"
                                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg border transition hover:opacity-85 disabled:opacity-45"
                                        style="background:#eef2ff;border-color:#c7d2fe;color:#4338ca;"
                                    >
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 12L3.269 3.126A59.768 59.768 0 0121.485 12 59.77 59.77 0 013.27 20.876L5.999 12zm0 0h7.5"/>
                                        </svg>
                                    </button>

                                    <button
                                        type="button"
                                        x-show="canAct && isReviewable()"
                                        @click="openReasonModal('return', 'all')"
                                        :disabled="busy"
                                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg border transition hover:opacity-85 disabled:opacity-45"
                                        style="background:#fffbeb;border-color:#fcd34d;color:#b45309;"
                                        title="Return for revision"
                                    >
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 15L3 9m0 0l6-6M3 9h12a6 6 0 010 12h-3"/>
                                        </svg>
                                    </button>

                                    {{-- Direct Print button when only 1 action is available (not reviewable) --}}
                                    <div x-show="!(canAct && isReviewable())" class="group relative inline-flex">
                                        <a
                                            :href="printUrl"
                                            target="_blank"
                                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
                                            :aria-label="String(status || '').startsWith('Approved') || status === 'Converted to RIS' ? 'Print RIS, ATP & RFC' : 'Print Canvass'"
                                        >
                                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0110.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096L17.66 18m0 0l.229 2.523a1.125 1.125 0 01-1.12 1.227H7.231c-.662 0-1.18-.568-1.12-1.227L6.34 18m11.318 0h1.091A2.25 2.25 0 0021 15.75V9.456c0-1.081-.768-2.015-1.837-2.175a48.055 48.055 0 00-1.913-.247M6.34 18H5.25A2.25 2.25 0 013 15.75V9.456c0-1.081.768-2.015 1.837-2.175a48.041 48.041 0 011.913-.247m10.5 0a48.536 48.536 0 00-10.5 0m10.5 0V3.375c0-.621-.504-1.125-1.125-1.125h-8.25c-.621 0-1.125.504-1.125 1.125v3.659M18 10.5h.008v.008H18V10.5zm-3 0h.008v.008H15V10.5z"/>
                                            </svg>
                                        </a>
                                        <span
                                            class="pointer-events-none absolute bottom-full right-0 z-30 mb-2 translate-y-1 whitespace-nowrap rounded-lg px-2.5 py-1 text-[11px] font-medium opacity-0 shadow-lg transition-all duration-150 group-hover:translate-y-0 group-hover:opacity-100"
                                            style="background:#0f172a;color:#ffffff;"
                                        >
                                            <span x-text="String(status || '').startsWith('Approved') || status === 'Converted to RIS' ? 'Print RIS, ATP & RFC' : 'Print Canvass'"></span>
                                            <span class="absolute right-3 top-full -mt-1 h-2 w-2 rotate-45" style="background:#0f172a;"></span>
                                        </span>
                                    </div>

                                    {{-- 3-Dots More Actions Menu (Print Canvass + Reject, hidden when locked for President) --}}
                                    <div
                                        x-show="canAct && isReviewable() && !isLockedForPresident()"
                                        class="relative inline-flex"
                                        x-data="{
                                            menuOpen: false,
                                            top: 0,
                                            right: 0,
                                            toggleMenu(el) {
                                                if (this.menuOpen) { this.menuOpen = false; return; }
                                                const r = el.getBoundingClientRect();
                                                this.top = r.bottom + 6;
                                                this.right = Math.max(12, window.innerWidth - r.right);
                                                this.menuOpen = true;
                                            }
                                        }"
                                        @keydown.escape.window="menuOpen = false"
                                        @scroll.window="menuOpen = false"
                                    >
                                        <button
                                            type="button"
                                            @click.stop="toggleMenu($el)"
                                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
                                            title="More actions"
                                            aria-label="More actions"
                                        >
                                            <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 20 20">
                                                <path d="M6 10a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0zm5.5 0a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0zm5.5 0a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0z"/>
                                            </svg>
                                        </button>

                                        <template x-teleport="body">
                                            <div
                                                x-cloak
                                                x-show="menuOpen"
                                                @click.outside="menuOpen = false"
                                                :style="`position:fixed;top:${top}px;right:${right}px;z-index:240;`"
                                                class="w-44 overflow-hidden rounded-xl border border-slate-200 bg-white py-1.5 shadow-xl"
                                            >
                                                <a
                                                    :href="printUrl"
                                                    target="_blank"
                                                    @click="menuOpen = false"
                                                    class="flex w-full items-center gap-2.5 px-3.5 py-2 text-left text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-900"
                                                >
                                                    <svg class="h-3.5 w-3.5 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0110.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096L17.66 18m0 0l.229 2.523a1.125 1.125 0 01-1.12 1.227H7.231c-.662 0-1.18-.568-1.12-1.227L6.34 18m11.318 0h1.091A2.25 2.25 0 0021 15.75V9.456c0-1.081-.768-2.015-1.837-2.175a48.055 48.055 0 00-1.913-.247M6.34 18H5.25A2.25 2.25 0 013 15.75V9.456c0-1.081.768-2.015 1.837-2.175a48.041 48.041 0 011.913-.247m10.5 0a48.536 48.536 0 00-10.5 0m10.5 0V3.375c0-.621-.504-1.125-1.125-1.125h-8.25c-.621 0-1.125.504-1.125 1.125v3.659M18 10.5h.008v.008H18V10.5zm-3 0h.008v.008H15V10.5z"/>
                                                    </svg>
                                                    <span>Print Canvass</span>
                                                </a>
                                                <button
                                                    type="button"
                                                    x-show="canAct && isReviewable() && !isLockedForPresident()"
                                                    :disabled="busy"
                                                    @click="menuOpen = false; openReasonModal('reject', 'all')"
                                                    class="flex w-full items-center gap-2.5 px-3.5 py-2 text-left text-xs font-semibold transition hover:bg-red-50 disabled:opacity-45"
                                                    style="color:#dc2626;"
                                                >
                                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                                    </svg>
                                                    <span>Reject</span>
                                                </button>
                                            </div>
                                        </template>
                                    </div>
                                </div>

                                {{-- TELEPORTED XL WORKSPACE MODAL --}}
                                <template x-teleport="body">
                                    <div
                                        x-cloak
                                        x-show="open"
                                        @keydown.escape.window="if (open && !reasonModal.open && !approveModal.open && !closeConfirmOpen) requestCloseWorkspace()"
                                        class="fixed inset-0 z-[250] flex items-center justify-center bg-slate-900/45 p-4"
                                        @click.self="requestCloseWorkspace()"
                                    >
                                        <div class="flex max-h-[92vh] w-full max-w-5xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                                            {{-- Unified Sticky White Header + Tabs --}}
                                            <div class="border-b border-slate-200 bg-white px-6 pt-5 pb-4">
                                                <div class="flex flex-wrap items-start justify-between gap-3">
                                                    <div>
                                                        <div class="flex flex-wrap items-center gap-2.5">
                                                            <h3 class="text-lg font-bold tracking-tight text-slate-900" x-text="'Request ' + displayNo"></h3>
                                                            <span
                                                                class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-[11px] font-semibold"
                                                                :style="statusBadgeStyle()"
                                                            >
                                                                <span
                                                                    class="h-1.5 w-1.5 rounded-full"
                                                                    :style="'background:' + statusDotColor() + ';'"
                                                                ></span>
                                                                <span x-text="status"></span>
                                                            </span>
                                                            <span
                                                                x-show="isPresidentPortal && (isForwardedFromSchoolAdmin || status === 'Approved - by the President')"
                                                                class="inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-[11px] font-semibold"
                                                                style="background:#ecfdf5;border-color:#a7f3d0;color:#047857;"
                                                            >
                                                                <svg class="h-3 w-3 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                                                <span>Approved by School Admin</span>
                                                            </span>
                                                            <span
                                                                x-show="linkedRisNumber"
                                                                class="rounded-md px-2 py-0.5 text-[11px] font-semibold"
                                                                style="background:#ccfbf1;color:#0f766e;"
                                                                x-text="'RIS ' + linkedRisNumber"
                                                            ></span>
                                                        </div>
                                                        <p class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
                                                            <span>Requested by <span class="font-semibold text-slate-800" x-text="ownerName"></span></span>
                                                            <span>·</span>
                                                            <span>Submitted <span x-text="submittedAt"></span></span>
                                                            <span>·</span>
                                                            <span class="rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-700" x-text="items.length + ' item(s)'"></span>
                                                            <span>·</span>
                                                            <span>Total qty requested: <span class="font-bold text-slate-900" x-text="totalRequestedQty()"></span></span>
                                                        </p>
                                                    </div>

                                                    <div class="flex items-center gap-2">
                                                        <button
                                                            type="button"
                                                            @click="requestCloseWorkspace()"
                                                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-100 hover:text-slate-800"
                                                            title="Close"
                                                        >
                                                            ✕
                                                        </button>
                                                    </div>
                                                </div>

                                                <hr style="border-top:1px solid #e2e8f0;margin:1rem 0;">

                                                {{-- Integrated 3-Tab Switcher (Underlined tabs) --}}
                                                <div class="mt-4 flex flex-wrap items-center gap-6">
                                                    <button
                                                        type="button"
                                                        @click="activeTab = 'review'"
                                                        class="inline-flex items-center gap-2 px-1 pb-1 text-xs font-semibold transition"
                                                        :style="activeTab === 'review'
                                                            ? 'border-bottom:2px solid #2563eb;color:#2563eb;'
                                                            : 'border-bottom:2px solid #cbd5e1;color:#64748b;'"
                                                    >
                                                        <span>Review &amp; Approve</span>
                                                        <span
                                                            class="rounded-full px-2 py-0.5 text-[10px] font-bold"
                                                            :style="activeTab === 'review' ? 'background:#eff6ff;color:#2563eb;' : 'background:#f1f5f9;color:#64748b;'"
                                                            x-text="pendingItems().length + ' pending'"
                                                        ></span>
                                                    </button>
                                                    <button
                                                        type="button"
                                                        @click="activeTab = 'ris'"
                                                        class="inline-flex items-center gap-2 px-1 pb-1 text-xs font-semibold transition"
                                                        :style="activeTab === 'ris'
                                                            ? 'border-bottom:2px solid #2563eb;color:#2563eb;'
                                                            : 'border-bottom:2px solid #cbd5e1;color:#64748b;'"
                                                    >
                                                        <span>Requisition Slip</span>
                                                        <span
                                                            class="rounded-full px-1.5 py-0.5 text-[10px] font-bold"
                                                            :style="activeTab === 'ris' ? 'background:#eff6ff;color:#2563eb;' : 'background:#f1f5f9;color:#64748b;'"
                                                            x-text="items.length"
                                                        ></span>
                                                    </button>
                                                    <button
                                                        type="button"
                                                        @click="activeTab = 'atp'"
                                                        class="inline-flex items-center gap-2 px-1 pb-1 text-xs font-semibold transition"
                                                        :style="activeTab === 'atp'
                                                            ? 'border-bottom:2px solid #2563eb;color:#2563eb;'
                                                            : 'border-bottom:2px solid #cbd5e1;color:#64748b;'"
                                                    >
                                                        <span>Authority to Purchase</span>
                                                        <span
                                                            class="rounded-full px-1.5 py-0.5 text-[10px] font-bold"
                                                            :style="activeTab === 'atp' ? 'background:#eff6ff;color:#2563eb;' : 'background:#f1f5f9;color:#64748b;'"
                                                            x-text="supplierAtpPages().length"
                                                        ></span>
                                                    </button>
                                                    <button
                                                        type="button"
                                                        @click="activeTab = 'rfc'"
                                                        class="inline-flex items-center gap-2 px-1 pb-1 text-xs font-semibold transition"
                                                        :style="activeTab === 'rfc'
                                                            ? 'border-bottom:2px solid #2563eb;color:#2563eb;'
                                                            : 'border-bottom:2px solid #cbd5e1;color:#64748b;'"
                                                    >
                                                        <span>Request for Check</span>
                                                        <span
                                                            class="rounded-full px-1.5 py-0.5 text-[10px] font-bold"
                                                            :style="activeTab === 'rfc' ? 'background:#eff6ff;color:#2563eb;' : 'background:#f1f5f9;color:#64748b;'"
                                                            x-text="supplierAtpPages().length"
                                                        ></span>
                                                    </button>
                                                </div>
                                            </div>

                                            {{-- Scrollable Modal Body --}}
                                            <div class="flex-1 space-y-4 overflow-y-auto p-5" style="background:#f8fafc;">
                                                {{-- Feedback Banner --}}
                                                <div x-show="feedbackMsg" class="rounded-xl border px-4 py-2.5 text-xs font-semibold" :style="feedbackOk ? 'border-color:#bbf7d0;background:#f0fdf4;color:#166534;' : 'border-color:#fecdd3;background:#fff1f2;color:#be123c;'" x-text="feedbackMsg"></div>

                                                {{-- TAB 1: REVIEW & APPROVE --}}
                                                <div x-show="activeTab === 'review'" class="space-y-4">
                                                    {{-- School Admin Endorsement Banner (President Portal) --}}
                                                    <div
                                                        x-show="isPresidentPortal && isForwardedFromSchoolAdmin"
                                                        class="flex flex-wrap items-start justify-between gap-3 rounded-xl border px-4 py-3 text-xs shadow-sm"
                                                        style="background:#ecfdf5;border-color:#a7f3d0;color:#065f46;"
                                                    >
                                                        <div class="flex items-start gap-2.5">
                                                            <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full" style="background:#059669;color:#ffffff;">
                                                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                                            </span>
                                                            <div class="min-w-0">
                                                                <p class="font-bold text-emerald-900">
                                                                    Approved &amp; Endorsed by School Admin
                                                                    <span x-show="schoolAdminReviewerName" class="font-semibold text-emerald-800" x-text="'· ' + schoolAdminReviewerName"></span>
                                                                    <span x-show="schoolAdminReviewedAt" class="font-normal text-emerald-700" x-text="'(' + schoolAdminReviewedAt + ')'"></span>
                                                                </p>
                                                                <p class="mt-0.5 text-[11px] text-emerald-800">
                                                                    The School Admin's chosen supplier option(s) and justification are shown below for your final approval.
                                                                </p>
                                                                <p x-show="schoolAdminReviewNote" class="mt-1 rounded-lg bg-white/80 px-2.5 py-1.5 text-[11px] text-slate-700">
                                                                    <span class="font-semibold text-slate-800">School Admin note:</span>
                                                                    <span x-text="schoolAdminReviewNote"></span>
                                                                </p>
                                                            </div>
                                                        </div>
                                                    </div>

                                                    {{-- Inline Estimated Total Bar (matches Purpose card style) --}}
                                                    <div
                                                        x-show="effectiveBudgetTotal() > 0"
                                                        class="flex flex-wrap items-center justify-between gap-2.5 rounded-xl border border-slate-200 bg-white px-4 py-3 text-xs shadow-sm"
                                                    >
                                                        <div class="flex flex-wrap items-center gap-2">
                                                            <span class="inline-flex items-center gap-1.5 font-bold text-slate-700">
                                                                <svg class="h-3.5 w-3.5 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0zm3 0h.008v.008H18V10.5zm-12 0h.008v.008H6V10.5z"/>
                                                                </svg>
                                                                <span>Estimated Total:</span>
                                                            </span>
                                                            <span
                                                                class="text-sm font-extrabold tracking-tight"
                                                                :style="isLockedForPresident() ? 'color:#3730a3;' : (isWithinExcess() ? 'color:#92400e;' : 'color:#0f172a;')"
                                                                x-text="formatPeso(effectiveBudgetTotal())"
                                                            ></span>
                                                        </div>
                                                        <span
                                                            x-show="!isPresidentPortal && isReviewable()"
                                                            class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11px] font-semibold"
                                                            :style="isLockedForPresident()
                                                                ? 'background:#eef2ff;border-color:#c7d2fe;color:#4338ca;'
                                                                : (isWithinExcess()
                                                                    ? 'background:#fffbeb;border-color:#fde68a;color:#b45309;'
                                                                    : 'background:#ecfdf5;border-color:#a7f3d0;color:#047857;')"
                                                            x-text="isLockedForPresident()
                                                                ? ('Above ' + formatPeso(budgetCeiling()) + ' threshold')
                                                                : (isWithinExcess()
                                                                    ? ('+' + formatPeso(excessOverBase()) + ' within excess')
                                                                    : ('Within ' + formatPeso(budgetCeiling()) + ' threshold'))"
                                                        ></span>
                                                    </div>

                                                    {{-- Item Quotations Section (Direct on #f8fafc canvas — no double-nested card) --}}
                                                    <template x-if="currentItem()">
                                                        <div>
                                                            {{-- Supplier Quotations White Card (Title + Item Switcher Pills + Header + Table + Footer) --}}
                                                            <div class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm">
                                                                {{-- Top Section Title inside Card --}}
                                                                <div class="flex flex-wrap items-center justify-between gap-3 px-6 pt-6 pb-4">
                                                                    <div class="flex items-center gap-2.5">
                                                                        <span class="h-5 w-1 shrink-0 rounded-full" style="background:#2563eb;"></span>
                                                                        <div>
                                                                            <h4 class="text-lg font-bold leading-tight text-slate-900">Supplier Quotations</h4>
                                                                            <!--<p class="mt-0.5 text-[11px] text-slate-500">Review competitive bids, adjust allocation quantities, and finalize order authorization.</p>-->
                                                                        </div>
                                                                    </div>
                                                                    <div
                                                                        class="inline-flex items-center rounded-lg border border-slate-200 p-0.5 text-[11px] font-semibold"
                                                                        style="background:#f8fafc;"
                                                                        role="group"
                                                                        aria-label="Sort supplier quotations"
                                                                    >
                                                                        <button
                                                                            type="button"
                                                                            @click="offerViewMode = 'supplier'"
                                                                            class="rounded-md px-2.5 py-1 transition"
                                                                            :style="offerViewMode === 'supplier'
                                                                                ? 'background:#ffffff;color:#1d4ed8;box-shadow:0 1px 2px rgba(15,23,42,0.08);'
                                                                                : 'background:transparent;color:#64748b;'"
                                                                        >
                                                                            By supplier
                                                                        </button>
                                                                        <button
                                                                            type="button"
                                                                            @click="offerViewMode = 'price'"
                                                                            class="rounded-md px-2.5 py-1 transition"
                                                                            :style="offerViewMode === 'price'
                                                                                ? 'background:#ffffff;color:#1d4ed8;box-shadow:0 1px 2px rgba(15,23,42,0.08);'
                                                                                : 'background:transparent;color:#64748b;'"
                                                                        >
                                                                            Lowest price
                                                                        </button>
                                                                    </div>
                                                                </div>

                                                                {{-- Hybrid Item Switcher: Pills (1-5 items) / Compact Dropdown Navigator (6+ items) --}}
                                                                <div x-show="items.length <= 5" class="flex flex-wrap items-center gap-2.5 px-6 pb-6">
                                                                    <template x-for="(it, idx) in items" :key="'pill-' + it.id">
                                                                        <button
                                                                            type="button"
                                                                            @click="activeItemIdx = idx"
                                                                            class="inline-flex items-center gap-2 rounded-md px-3.5 py-2 text-xs font-semibold transition"
                                                                            :style="activeItemIdx === idx
                                                                                ? 'border:1.5px solid #2563eb;background:#ffffff;color:#2563eb;'
                                                                                : 'border:1px solid #e2e8f0;background:#ffffff;color:#475569;'"
                                                                        >
                                                                            <span
                                                                                class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[11px] font-bold"
                                                                                :style="(it.status === 'Approved' || (isReviewable() && itemAllocationReady(it)))
                                                                                    ? 'background:#16a34a;color:#ffffff;'
                                                                                    : (it.status === 'Rejected'
                                                                                        ? 'background:#dc2626;color:#ffffff;'
                                                                                        : (it.status === 'Returned'
                                                                                            ? 'background:#d97706;color:#ffffff;'
                                                                                            : (activeItemIdx === idx ? 'background:#dbeafe;color:#2563eb;' : 'background:#f1f5f9;color:#475569;')))"
                                                                                x-text="(it.status === 'Approved' || (isReviewable() && itemAllocationReady(it))) ? '✓' : (it.status === 'Rejected' ? '✕' : (it.status === 'Returned' ? '↺' : (idx + 1)))"
                                                                            ></span>
                                                                            <span class="max-w-[180px] truncate" x-text="'Item ' + (idx + 1) + ': ' + it.name"></span>
                                                                            <span
                                                                                class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold"
                                                                                :style="activeItemIdx === idx
                                                                                    ? 'background:#eff6ff;color:#2563eb;'
                                                                                    : 'background:#f1f5f9;color:#475569;'"
                                                                                x-text="it.qty + ' ' + it.uom"
                                                                            ></span>
                                                                        </button>
                                                                    </template>
                                                                </div>

                                                                <div
                                                                    x-show="items.length > 5"
                                                                    x-cloak
                                                                    class="flex flex-wrap items-center gap-2 px-6 pb-5"
                                                                    x-data="{ revNavOpen: false }"
                                                                    @click.outside="revNavOpen = false"
                                                                    @keydown.escape.window="revNavOpen = false"
                                                                >
                                                                    <button
                                                                        type="button"
                                                                        @click="if (activeItemIdx > 0) activeItemIdx--"
                                                                        :disabled="activeItemIdx === 0"
                                                                        title="Previous item"
                                                                        aria-label="Previous item"
                                                                        class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 transition hover:border-blue-400 hover:bg-blue-50 hover:text-blue-700 disabled:cursor-not-allowed disabled:opacity-40"
                                                                    >
                                                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5"/></svg>
                                                                    </button>

                                                                    <div class="relative">
                                                                        <button
                                                                            type="button"
                                                                            @click="revNavOpen = !revNavOpen"
                                                                            class="inline-flex h-9 min-w-[240px] max-w-[360px] items-center justify-between gap-2.5 rounded-xl border bg-white px-3.5 text-xs font-semibold transition"
                                                                            style="border-color:#2563eb;color:#0f172a;"
                                                                        >
                                                                            <span class="flex min-w-0 items-center gap-2">
                                                                                <span
                                                                                    class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[11px] font-bold"
                                                                                    :style="(currentItem().status === 'Approved' || (isReviewable() && itemAllocationReady(currentItem())))
                                                                                        ? 'background:#16a34a;color:#ffffff;'
                                                                                        : (currentItem().status === 'Rejected'
                                                                                            ? 'background:#dc2626;color:#ffffff;'
                                                                                            : (currentItem().status === 'Returned'
                                                                                                ? 'background:#d97706;color:#ffffff;'
                                                                                                : 'background:#dbeafe;color:#2563eb;'))"
                                                                                    x-text="(currentItem().status === 'Approved' || (isReviewable() && itemAllocationReady(currentItem()))) ? '✓' : (currentItem().status === 'Rejected' ? '✕' : (currentItem().status === 'Returned' ? '↺' : (activeItemIdx + 1)))"
                                                                                ></span>
                                                                                <span class="truncate" x-text="'Item ' + (activeItemIdx + 1) + ': ' + currentItem().name"></span>
                                                                            </span>
                                                                            <span class="flex shrink-0 items-center gap-1.5 text-[11px] font-semibold text-slate-500">
                                                                                <span x-text="(activeItemIdx + 1) + ' / ' + items.length"></span>
                                                                                <svg class="h-3.5 w-3.5 text-slate-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
                                                                            </span>
                                                                        </button>

                                                                        <div
                                                                            x-show="revNavOpen"
                                                                            x-cloak
                                                                            class="absolute left-0 z-40 mt-1.5 w-80 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl"
                                                                        >
                                                                            <div class="flex items-center justify-between border-b border-slate-100 bg-slate-50 px-3.5 py-2 text-[11px] font-bold text-slate-600">
                                                                                <span>Jump to item</span>
                                                                                <span x-text="items.length + ' items'"></span>
                                                                            </div>
                                                                            <div class="max-h-64 overflow-y-auto py-1">
                                                                                <template x-for="(it, idx) in items" :key="'nav-opt-' + it.id">
                                                                                    <button
                                                                                        type="button"
                                                                                        @click="activeItemIdx = idx; revNavOpen = false"
                                                                                        class="flex w-full items-center justify-between gap-2 px-3.5 py-2 text-left text-xs transition hover:bg-blue-50"
                                                                                        :style="activeItemIdx === idx ? 'background:#eff6ff;color:#2563eb;font-weight:700;' : 'color:#334155;'"
                                                                                    >
                                                                                        <span class="flex min-w-0 items-center gap-2">
                                                                                            <span
                                                                                                class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[10px] font-bold"
                                                                                                :style="(it.status === 'Approved' || (isReviewable() && itemAllocationReady(it)))
                                                                                                    ? 'background:#16a34a;color:#ffffff;'
                                                                                                    : (it.status === 'Rejected'
                                                                                                        ? 'background:#dc2626;color:#ffffff;'
                                                                                                        : (it.status === 'Returned'
                                                                                                            ? 'background:#d97706;color:#ffffff;'
                                                                                                            : (activeItemIdx === idx ? 'background:#dbeafe;color:#2563eb;' : 'background:#f1f5f9;color:#64748b;')))"
                                                                                                x-text="(it.status === 'Approved' || (isReviewable() && itemAllocationReady(it))) ? '✓' : (it.status === 'Rejected' ? '✕' : (it.status === 'Returned' ? '↺' : (idx + 1)))"
                                                                                            ></span>
                                                                                            <span class="truncate" x-text="'Item ' + (idx + 1) + ': ' + it.name"></span>
                                                                                        </span>
                                                                                        <span class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-semibold" style="background:#f1f5f9;color:#475569;" x-text="it.qty + ' ' + it.uom"></span>
                                                                                    </button>
                                                                                </template>
                                                                            </div>
                                                                        </div>
                                                                    </div>

                                                                    <button
                                                                        type="button"
                                                                        @click="if (activeItemIdx < items.length - 1) activeItemIdx++"
                                                                        :disabled="activeItemIdx >= items.length - 1"
                                                                        title="Next item"
                                                                        aria-label="Next item"
                                                                        class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 transition hover:border-blue-400 hover:bg-blue-50 hover:text-blue-700 disabled:cursor-not-allowed disabled:opacity-40"
                                                                    >
                                                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>
                                                                    </button>
                                                                </div>

                                                                {{-- Item Header Row --}}
                                                                <div class="flex flex-wrap items-center justify-between gap-3 px-6 pt-1 pb-4">
                                                                    <div>
                                                                        <div class="flex flex-wrap items-center gap-2 text-[15px] font-bold text-slate-900">
                                                                            <span x-text="'Item ' + (activeItemIdx + 1) + ': ' + currentItem().name"></span>
                                                                            <span
                                                                                x-show="currentItem().isSoleSource"
                                                                                class="inline-flex items-center rounded-md border px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide"
                                                                                style="background:#fffbeb;border-color:#fde68a;color:#b45309;"
                                                                            >Sole Source</span>
                                                                        </div>
                                                                    </div>
                                                                    <div class="flex flex-wrap items-center gap-3 text-xs">
                                                                        <span class="inline-flex items-center gap-1 text-xs text-slate-500">
                                                                            <span>Total Requested:</span>
                                                                            <span class="font-semibold text-slate-900" x-text="currentItem().qty + ' Qty'"></span>
                                                                        </span>
                                                                        <template x-if="['Approved', 'Rejected', 'Returned'].includes(currentItem().status)">
                                                                            <span
                                                                                class="inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1 text-[11px] font-semibold"
                                                                                :style="currentItem().status === 'Approved'
                                                                                    ? 'background:#ecfdf5;border-color:#a7f3d0;color:#059669;'
                                                                                    : (currentItem().status === 'Rejected'
                                                                                        ? 'background:#fef2f2;border-color:#fecaca;color:#dc2626;'
                                                                                        : 'background:#fff7ed;border-color:#fed7aa;color:#c2410c;')"
                                                                            >
                                                                                <span
                                                                                    class="h-1.5 w-1.5 rounded-full"
                                                                                    :style="currentItem().status === 'Approved' ? 'background:#10b981;' : (currentItem().status === 'Rejected' ? 'background:#dc2626;' : 'background:#ea580c;')"
                                                                                ></span>
                                                                                <span x-text="currentItem().status"></span>
                                                                            </span>
                                                                        </template>
                                                                        <button
                                                                            x-show="canAct && isReviewable() && currentItem().status !== 'Approved' && currentItem().status !== 'Rejected' && currentItem().status !== 'Returned'"
                                                                            type="button"
                                                                            @click="openReasonModal('return', 'single')"
                                                                            :disabled="busy"
                                                                            class="inline-flex h-8 items-center justify-center rounded-lg border px-3 text-xs font-semibold transition disabled:opacity-45"
                                                                            style="background-color:#ffffff;border-color:#fed7aa;color:#c2410c;"
                                                                            onmouseenter="this.style.backgroundColor='#fff7ed';this.style.borderColor='#fdba74';"
                                                                            onmouseleave="this.style.backgroundColor='#ffffff';this.style.borderColor='#fed7aa';"
                                                                        >
                                                                            Return item for revision
                                                                        </button>
                                                                    </div>
                                                                </div>

                                                                {{-- Sole Source Justification Banner --}}
                                                                <template x-if="currentItem().isSoleSource && currentItem().soleSourceReason">
                                                                    <div class="mx-6 mb-4 rounded-xl border px-4 py-2.5 text-xs" style="border-color:#fde68a;background:#fffbeb;color:#92400e;">
                                                                        <span class="font-bold">Sole Source justification:</span>
                                                                        <span x-text="currentItem().soleSourceReason"></span>
                                                                    </div>
                                                                </template>

                                                                {{-- Quotations Table --}}
                                                                <div class="w-full">
                                                                    <table class="w-full border-collapse text-left text-xs">
                                                                        <thead>
                                                                            <tr class="border-y border-slate-200/80 bg-[#f8fafc] text-[11px] font-bold uppercase tracking-wider text-slate-500">
                                                                                <th class="border-r border-slate-200/60 py-3 pl-6 pr-3">Supplier</th>
                                                                                <th class="border-r border-slate-200/60 px-3 py-3">Brand</th>
                                                                                <th class="border-r border-slate-200/60 px-3 py-3">Unit</th>
                                                                                <th class="border-r border-slate-200/60 px-3 py-3 text-center">Approved Qty</th>
                                                                                <th class="border-r border-slate-200/60 px-3 py-3 text-right">Unit Cost</th>
                                                                                <th class="border-r border-slate-200/60 px-3 py-3 text-right">Total Amount</th>
                                                                                <th class="py-3 pl-3 pr-6 text-center">Approve</th>
                                                                            </tr>
                                                                        </thead>
                                                                        <tbody>
                                                                            <template x-for="entry in displayedOffers(currentItem())" :key="offerViewMode + '-' + entry.offer.id">
                                                                                <tr
                                                                                    class="border-b border-slate-200/60 transition hover:bg-slate-50/40"
                                                                                    :class="entry.offer.checked ? 'bg-blue-50/20' : ''"
                                                                                    :style="entry.isGroupStart ? 'border-top:2px solid #cbd5e1;' : ''"
                                                                                >
                                                                                    <template x-if="entry.showSupplierCell">
                                                                                        <td
                                                                                            :rowspan="entry.rowSpan"
                                                                                            class="py-4 pl-6 pr-3 align-middle"
                                                                                            :class="offerViewMode === 'supplier' ? 'border-r border-slate-200 bg-white' : 'border-r border-slate-200/60'"
                                                                                        >
                                                                                            <div class="flex flex-wrap items-center gap-2">
                                                                                                <span
                                                                                                    class="group relative inline-flex items-center"
                                                                                                    :class="(entry.offer.blacklisted || entry.offer.caution) ? 'cursor-help' : ''"
                                                                                                >
                                                                                                    <span
                                                                                                        class="text-[13px] font-bold text-slate-900"
                                                                                                        :class="(!entry.offer.blacklisted && entry.offer.caution) ? 'underline decoration-dotted decoration-amber-400 underline-offset-4' : ''"
                                                                                                        x-text="entry.offer.supplier"
                                                                                                    ></span>
                                                                                                    <span
                                                                                                        x-show="entry.offer.blacklisted || entry.offer.caution"
                                                                                                        class="pointer-events-none absolute left-0 top-full z-40 mt-1.5 w-64 whitespace-normal rounded-xl px-3 py-2 text-left text-[11px] leading-relaxed opacity-0 shadow-xl transition-opacity duration-150 group-hover:opacity-100"
                                                                                                        style="background:#0f172a;color:#f8fafc;"
                                                                                                    >
                                                                                                        <template x-if="entry.offer.blacklisted">
                                                                                                            <span class="block">
                                                                                                                <span class="block font-bold" style="color:#fda4af;">Blacklisted Supplier</span>
                                                                                                                <span class="mt-0.5 block text-slate-200" x-text="entry.offer.blacklistReason || 'This supplier is currently blacklisted.'"></span>
                                                                                                            </span>
                                                                                                        </template>
                                                                                                        <template x-if="entry.offer.caution">
                                                                                                            <span class="block" :class="entry.offer.blacklisted ? 'mt-1.5 border-t border-slate-700 pt-1.5' : ''">
                                                                                                                <span class="block font-bold" style="color:#fcd34d;" x-text="(entry.offer.cautionLabel || 'Delivery Caution') + (entry.offer.cautionIssues > 0 ? (' (' + entry.offer.cautionIssues + ' issue' + (entry.offer.cautionIssues === 1 ? '' : 's') + ')') : '')"></span>
                                                                                                                <span class="mt-0.5 block text-slate-200" x-text="entry.offer.cautionSummary || 'Recorded delivery issues in past 24 months.'"></span>
                                                                                                                <span x-show="entry.offer.cautionLast && entry.offer.cautionLast !== '—'" class="mt-0.5 block text-[10px] text-slate-400" x-text="'Last issue: ' + entry.offer.cautionLast"></span>
                                                                                                            </span>
                                                                                                        </template>
                                                                                                    </span>
                                                                                                </span>
                                                                                                <span
                                                                                                    x-show="offerViewMode === 'price' && isLowestOffer(currentItem(), entry.offer) && !entry.offer.blacklisted"
                                                                                                    class="rounded-md border px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide"
                                                                                                    style="background:#ecfdf5;border-color:#a7f3d0;color:#059669;"
                                                                                                >
                                                                                                    Lowest Price
                                                                                                </span>
                                                                                                <span
                                                                                                    x-show="entry.offer.blacklisted"
                                                                                                    class="rounded px-1.5 py-0.5 text-[9px] font-bold uppercase"
                                                                                                    style="background:#ffe4e6;color:#be123c;"
                                                                                                >
                                                                                                    Blacklisted
                                                                                                </span>
                                                                                                <span
                                                                                                    x-show="isPresidentPortal && entry.offer.schoolAdminChosen"
                                                                                                    class="inline-flex items-center gap-1 rounded-md border px-2 py-0.5 text-[10px] font-bold"
                                                                                                    style="background:#eef2ff;border-color:#c7d2fe;color:#4338ca;"
                                                                                                >
                                                                                                    <svg class="h-3 w-3 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                                                                                    <span>Chosen by School Admin</span>
                                                                                                </span>
                                                                                            </div>
                                                                                        </td>
                                                                                    </template>
                                                                                    <td class="border-r border-slate-200/60 px-3 py-4 align-middle text-[13px] font-medium text-slate-800">
                                                                                        <div class="flex flex-wrap items-center gap-1.5">
                                                                                            <span x-text="entry.offer.brand"></span>
                                                                                            <span
                                                                                                x-show="offerViewMode === 'supplier' && isLowestOffer(currentItem(), entry.offer) && !entry.offer.blacklisted"
                                                                                                class="rounded-md border px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide"
                                                                                                style="background:#ecfdf5;border-color:#a7f3d0;color:#059669;"
                                                                                            >
                                                                                                Lowest Price
                                                                                            </span>
                                                                                            <span
                                                                                                x-show="entry.offer.brandAvoid"
                                                                                                class="group relative inline-flex cursor-help items-center rounded px-1.5 py-0.5 text-[9px] font-bold uppercase"
                                                                                                style="background:#ffe4e6;color:#be123c;"
                                                                                            >
                                                                                                <span>Avoid</span>
                                                                                                <span
                                                                                                    class="pointer-events-none absolute left-0 top-full z-40 mt-1.5 w-max max-w-[220px] whitespace-normal rounded-lg px-2.5 py-1.5 text-left text-[11px] font-medium normal-case tracking-normal opacity-0 shadow-lg transition-opacity duration-150 group-hover:opacity-100"
                                                                                                    style="background:#0f172a;color:#ffffff;"
                                                                                                    x-text="entry.offer.brandDefects > 0 ? ('Brand caution: ' + entry.offer.brandDefects + ' recorded defect' + (entry.offer.brandDefects === 1 ? '' : 's') + '.') : 'Flagged brand with recorded defects.'"
                                                                                                ></span>
                                                                                            </span>
                                                                                        </div>
                                                                                    </td>
                                                                                    <td class="border-r border-slate-200/60 px-3 py-4 align-middle">
                                                                                        <span
                                                                                            class="inline-flex items-center rounded-md border border-slate-200 bg-white px-2.5 py-1 text-xs font-medium text-slate-600"
                                                                                            x-text="entry.offer.unit"
                                                                                        ></span>
                                                                                    </td>
                                                                                    <td class="border-r border-slate-200/60 px-3 py-4 text-center align-middle">
                                                                                        <div class="inline-flex items-center gap-1.5">
                                                                                            <button
                                                                                                type="button"
                                                                                                @click="stepOfferQty(currentItem(), entry.offer, -1)"
                                                                                                :disabled="!canAct || !entry.offer.checked || !isReviewable() || currentItem().status === 'Approved' || currentItem().status === 'Rejected' || (parseInt(entry.offer.approvedQty, 10) || 0) <= 1"
                                                                                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg border transition disabled:cursor-not-allowed"
                                                                                                :style="(!canAct || !entry.offer.checked || !isReviewable() || currentItem().status === 'Approved' || currentItem().status === 'Rejected' || (parseInt(entry.offer.approvedQty, 10) || 0) <= 1)
                                                                                                    ? 'background:#f8fafc;border-color:#e2e8f0;color:#cbd5e1;'
                                                                                                    : 'background:#eff6ff;border-color:#93c5fd;color:#0025cc;'"
                                                                                                aria-label="Decrease quantity"
                                                                                            >
                                                                                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14"/></svg>
                                                                                            </button>
                                                                                            <input
                                                                                                type="number"
                                                                                                min="1"
                                                                                                :max="maxOfferUnits(currentItem(), entry.offer)"
                                                                                                step="1"
                                                                                                x-model="entry.offer.approvedQty"
                                                                                                @input="onQtyInput(currentItem(), entry.offer)"
                                                                                                :disabled="!canAct || !entry.offer.checked || !isReviewable() || currentItem().status === 'Approved' || currentItem().status === 'Rejected'"
                                                                                                placeholder="0"
                                                                                                class="h-8 w-12 rounded-lg border text-center text-xs font-semibold tabular-nums outline-none focus:border-blue-500 [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none"
                                                                                                :style="(!canAct || !entry.offer.checked || !isReviewable() || currentItem().status === 'Approved' || currentItem().status === 'Rejected')
                                                                                                    ? 'background:#ffffff;border-color:#e2e8f0;color:#64748b;cursor:not-allowed;'
                                                                                                    : 'background:#ffffff;border-color:#93c5fd;color:#0f172a;'"
                                                                                            >
                                                                                            <button
                                                                                                type="button"
                                                                                                @click="stepOfferQty(currentItem(), entry.offer, 1)"
                                                                                                :disabled="!canAct || !entry.offer.checked || !isReviewable() || currentItem().status === 'Approved' || currentItem().status === 'Rejected' || (parseInt(entry.offer.approvedQty, 10) || 0) >= maxOfferUnits(currentItem(), entry.offer)"
                                                                                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg border transition disabled:cursor-not-allowed"
                                                                                                :style="(!canAct || !entry.offer.checked || !isReviewable() || currentItem().status === 'Approved' || currentItem().status === 'Rejected' || (parseInt(entry.offer.approvedQty, 10) || 0) >= maxOfferUnits(currentItem(), entry.offer))
                                                                                                    ? 'background:#f8fafc;border-color:#e2e8f0;color:#cbd5e1;'
                                                                                                    : 'background:#eff6ff;border-color:#93c5fd;color:#0025cc;'"
                                                                                                aria-label="Increase quantity"
                                                                                            >
                                                                                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14"/></svg>
                                                                                            </button>
                                                                                        </div>
                                                                                    </td>
                                                                                    <td class="border-r border-slate-200/60 px-3 py-4 text-right align-middle text-[13px] font-semibold tabular-nums text-slate-900" x-text="formatPeso(entry.offer.unitCost)"></td>
                                                                                    <td
                                                                                        class="border-r border-slate-200/60 px-3 py-4 text-right align-middle text-[13px] font-semibold tabular-nums"
                                                                                        :class="offerAmount(entry.offer) > 0 ? 'text-slate-900' : 'text-slate-400'"
                                                                                        x-text="formatPeso(offerAmount(entry.offer))"
                                                                                    ></td>
                                                                                    <td class="py-4 pl-3 pr-6 text-center align-middle">
                                                                                        <input
                                                                                            type="checkbox"
                                                                                            :checked="entry.offer.checked"
                                                                                            @change="onToggleOffer(currentItem(), entry.offer, $event.target.checked)"
                                                                                            :disabled="isOfferCheckboxDisabled(currentItem(), entry.offer)"
                                                                                            :title="(!entry.offer.checked && itemAllocationFull(currentItem())) ? 'Requested quantity already reached. Lower an allocated qty or uncheck an offer to select this row.' : 'Select offer to accept'"
                                                                                            class="h-4 w-4 cursor-pointer rounded border-slate-300 text-blue-600 focus:ring-blue-500 disabled:cursor-not-allowed disabled:opacity-40"
                                                                                        >
                                                                                    </td>
                                                                                </tr>
                                                                            </template>
                                                                        </tbody>
                                                                    </table>
                                                                </div>

                                                                {{-- Allocation Pill + Estimated Total --}}
                                                                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 bg-[#f8fafc] px-6 py-3.5 text-xs">
                                                                    <span
                                                                        class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-medium"
                                                                        :style="allocationBadgeStyle(currentItem())"
                                                                    >
                                                                        <template x-if="itemAllocationReady(currentItem())">
                                                                            <svg
                                                                                class="h-3.5 w-3.5 shrink-0"
                                                                                fill="none"
                                                                                viewBox="0 0 24 24"
                                                                                stroke="currentColor"
                                                                                stroke-width="2.2"
                                                                            >
                                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                                                            </svg>
                                                                        </template>
                                                                        <template x-if="!itemAllocationReady(currentItem())">
                                                                            <span
                                                                                class="h-2 w-2 shrink-0 rounded-full"
                                                                                :style="itemAllocatedUnits(currentItem()) <= 0
                                                                                    ? 'background:#94a3b8;'
                                                                                    : (itemAllocatedUnits(currentItem()) > Number(currentItem().qty || 1) + 0.0001
                                                                                        ? 'background:#ea580c;'
                                                                                        : 'background:#d97706;')"
                                                                            ></span>
                                                                        </template>
                                                                        <span>Allocated:</span>
                                                                        <span class="font-bold" :style="itemAllocatedUnits(currentItem()) <= 0 ? 'color:#0f172a;' : ''" x-text="itemAllocatedUnits(currentItem())"></span>
                                                                        <span x-text="'/ ' + currentItem().qty + ' ' + (currentItem().uom || 'unit')"></span>
                                                                        <span class="ml-0.5" :style="itemAllocatedUnits(currentItem()) <= 0 ? 'color:#94a3b8;' : 'opacity:0.85;'" x-text="allocationStatusNote(currentItem())"></span>
                                                                    </span>
                                                                    <div class="flex items-baseline gap-1.5">
                                                                        <span class="text-xs font-medium text-slate-600">Estimated total:</span>
                                                                        <span class="text-sm font-bold tabular-nums text-slate-900" x-text="formatPeso(itemEstimatedTotal(currentItem()))"></span>
                                                                    </div>
                                                                </div>

                                                                <template x-if="currentItem().reviewNote">
                                                                    <div class="border-t border-red-100 px-6 py-2.5 text-xs" style="background:#fef2f2;color:#991b1b;">
                                                                        <span class="font-semibold">Admin note:</span> <span x-text="currentItem().reviewNote"></span>
                                                                    </div>
                                                                </template>

                                                                <template x-if="!isPresidentPortal && canAct && isReviewable() && currentItem().status !== 'Approved' && currentItem().status !== 'Rejected' && (currentItem().offers || []).some(o => o.checked)">
                                                                    <div class="border-t px-6 py-3.5 text-xs" style="background:#fffbeb;border-color:#fde68a;">
                                                                        <label class="mb-1.5 block text-[11px] font-bold" style="color:#78350f;">
                                                                            Justification for choosing this option <span style="color:#dc2626;">*</span>
                                                                        </label>
                                                                        <textarea
                                                                            x-model="currentItem().nonLowestJustification"
                                                                            rows="2"
                                                                            maxlength="500"
                                                                            placeholder="Explain why you chose this supplier/option instead of the other options…"
                                                                            class="w-full resize-none rounded-lg border bg-white px-3 py-2 text-xs text-slate-800 outline-none focus:border-amber-500"
                                                                            style="border-color:#fcd34d;"
                                                                        ></textarea>
                                                                        <p class="mt-1 text-[11px]" style="color:#92400e;">
                                                                            Required before Direct Approval or Forwarding to President (at least 5 characters).
                                                                        </p>
                                                                    </div>
                                                                </template>

                                                                <template x-if="currentItem().nonLowestJustification && (isPresidentPortal || !canAct || !isReviewable() || currentItem().status === 'Approved' || currentItem().status === 'Rejected')">
                                                                    <div class="border-t px-6 py-2.5 text-xs" style="background:#fffbeb;border-color:#fde68a;color:#78350f;">
                                                                        <span class="font-semibold">School Admin justification:</span> <span x-text="currentItem().nonLowestJustification"></span>
                                                                    </div>
                                                                </template>

                                                                {{-- Pager + Single Primary Approve CTA (inside Supplier Quotations card) --}}
                                                                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 bg-white px-6 py-4">
                                                                    <div class="flex items-center gap-3">
                                                                        <button
                                                                            type="button"
                                                                            @click="if (activeItemIdx > 0) activeItemIdx--"
                                                                            :disabled="activeItemIdx === 0"
                                                                            title="Previous item"
                                                                            aria-label="Previous item"
                                                                            class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-500 transition hover:border-blue-400 hover:bg-blue-50 hover:text-blue-600 disabled:cursor-not-allowed disabled:opacity-45"
                                                                        >
                                                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5"/>
                                                                            </svg>
                                                                        </button>
                                                                        <span class="text-xs font-semibold text-slate-700" x-text="'Item ' + (activeItemIdx + 1) + ' of ' + items.length"></span>
                                                                        <button
                                                                            type="button"
                                                                            @click="if (activeItemIdx < items.length - 1) activeItemIdx++"
                                                                            :disabled="activeItemIdx >= items.length - 1"
                                                                            title="Next item"
                                                                            aria-label="Next item"
                                                                            class="inline-flex h-9 w-9 items-center justify-center rounded-xl text-white transition hover:opacity-90 disabled:cursor-not-allowed"
                                                                            :style="activeItemIdx >= items.length - 1 ? 'background:#e2e8f0;color:#94a3b8;' : 'background:#2563eb;color:#ffffff;'"
                                                                        >
                                                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/>
                                                                            </svg>
                                                                        </button>
                                                                    </div>

                                                                    <div x-show="canAct && isReviewable()" class="flex flex-wrap items-center gap-2.5">
                                                                        <div class="text-right text-xs">
                                                                            <span class="font-semibold text-slate-700" x-text="readyPendingItems().length + ' of ' + pendingItems().length + ' item' + (pendingItems().length === 1 ? '' : 's') + ' ready'"></span>
                                                                            <span
                                                                                x-show="isWithinExcess()"
                                                                                class="ml-1 inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-[11px] font-semibold text-amber-800 ring-1 ring-amber-200/80"
                                                                                x-text="'+' + formatPeso(excessOverBase()) + ' within excess'"
                                                                            ></span>
                                                                            <span
                                                                                x-show="!isLockedForPresident() && readyPendingItems().length > 0 && readyPendingItems().length < pendingItems().length"
                                                                                class="ml-1 font-medium"
                                                                                style="color: #dc2626;"
                                                                                x-text="'(' + (pendingItems().length - readyPendingItems().length) + ' unselected item' + ((pendingItems().length - readyPendingItems().length) === 1 ? '' : 's') + ' will be rejected)'"
                                                                            ></span>
                                                                        </div>
                                                                        <template x-if="canForwardToPresident()">
                                                                            <button
                                                                                type="button"
                                                                                @click="openForwardPresidentModal()"
                                                                                :disabled="busy || readyPendingItems().length === 0"
                                                                                class="inline-flex items-center gap-1.5 rounded-md px-4 py-2.5 text-xs font-bold shadow-sm transition hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-65"
                                                                                :style="isLockedForPresident()
                                                                                    ? 'background-color:#4f46e5;color:#ffffff;'
                                                                                    : 'background-color:#eef2ff;color:#4338ca;border:1px solid #c7d2fe;'"
                                                                            >
                                                                                <span>Forward to President</span>
                                                                            </button>
                                                                        </template>
                                                                        <button
                                                                            x-show="!isLockedForPresident()"
                                                                            type="button"
                                                                            @click="openFinalizeApproveModal()"
                                                                            :disabled="busy || readyPendingItems().length === 0"
                                                                            class="rounded-md px-5 py-2.5 text-xs font-bold text-white shadow-sm transition hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-65"
                                                                            style="background-color: #10b981;"
                                                                            x-text="isPresidentPortal
                                                                                ? (readyPendingItems().length === pendingItems().length && pendingItems().length > 0
                                                                                    ? ('Approve all (' + pendingItems().length + ' of ' + pendingItems().length + ')')
                                                                                    : ('Approve selected (' + readyPendingItems().length + ' of ' + pendingItems().length + ')'))
                                                                                : ('Approve Directly (' + readyPendingItems().length + ' of ' + pendingItems().length + ')')"
                                                                        ></button>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </template>

                                                    {{-- Purpose Strip (from Canvass creation) --}}
                                                    <div class="flex items-start gap-2.5 rounded-xl border border-slate-200 bg-white px-4 py-3 text-xs shadow-sm">
                                                        <span class="inline-flex shrink-0 items-center gap-1.5 font-bold text-slate-700">
                                                            <svg class="h-3.5 w-3.5 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/>
                                                            </svg>
                                                            <span>Purpose:</span>
                                                        </span>
                                                        <p
                                                            class="min-w-0 flex-1 whitespace-pre-line leading-relaxed"
                                                            :class="purpose ? 'text-slate-700' : 'text-slate-400'"
                                                            x-text="purpose || 'No purpose specified'"
                                                        ></p>
                                                    </div>

                                                    {{-- Single-Line Horizontal Attachments Carousel --}}
                                                    <div
                                                        x-data="{
                                                            canLeft: false,
                                                            canRight: false,
                                                            sync() {
                                                                const el = this.$refs.attTrack;
                                                                if (!el) return;
                                                                this.canLeft = el.scrollLeft > 2;
                                                                this.canRight = (el.scrollLeft + el.clientWidth) < (el.scrollWidth - 2);
                                                            },
                                                            slide(dir) {
                                                                const el = this.$refs.attTrack;
                                                                if (!el) return;
                                                                el.scrollBy({ left: dir * 260, behavior: 'smooth' });
                                                            }
                                                        }"
                                                        x-init="$nextTick(() => { sync(); if (typeof ResizeObserver !== 'undefined' && $refs.attTrack) { new ResizeObserver(() => sync()).observe($refs.attTrack); } })"
                                                        x-effect="attachments.length; $nextTick(() => sync())"
                                                        class="flex flex-nowrap items-center gap-2.5 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs shadow-sm"
                                                    >
                                                        <span class="inline-flex shrink-0 items-center gap-1.5 font-bold text-slate-700">
                                                            <svg class="h-3.5 w-3.5 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M18.375 12.739l-7.693 7.693a4.5 4.5 0 01-6.364-6.364l10.94-10.94A3 3 0 1119.5 7.372L8.552 18.32m.009-.01l-.01.01m5.699-9.941l-7.81 7.81a1.5 1.5 0 002.112 2.13"/>
                                                            </svg>
                                                            <span>Attachments:</span>
                                                            <template x-if="attachments.length > 0">
                                                                <span class="rounded-full bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-600" x-text="attachments.length"></span>
                                                            </template>
                                                        </span>
                                                        <template x-if="attachments.length === 0">
                                                            <span class="text-slate-400">No files attached</span>
                                                        </template>
                                                        <div
                                                            x-show="attachments.length > 0"
                                                            x-ref="attTrack"
                                                            @scroll.passive="sync()"
                                                            class="flex min-w-0 flex-1 flex-nowrap items-center gap-2 overflow-x-auto scroll-smooth py-0.5"
                                                            style="scrollbar-width:none;-ms-overflow-style:none;"
                                                        >
                                                            <template x-for="(att, aIdx) in attachments" :key="aIdx">
                                                                <a
                                                                    :href="att.url"
                                                                    target="_blank"
                                                                    rel="noopener"
                                                                    class="inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-lg border px-2.5 py-1 font-medium transition hover:bg-blue-100"
                                                                    style="background:#eff6ff;border-color:#bfdbfe;color:#1d4ed8;"
                                                                    :title="att.name"
                                                                >
                                                                    <svg class="h-3 w-3 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/>
                                                                    </svg>
                                                                    <span class="max-w-[180px] truncate" x-text="att.name"></span>
                                                                    <span class="text-[10px] text-blue-500" x-text="'(' + att.sizeKb + ' KB)'"></span>
                                                                </a>
                                                            </template>
                                                        </div>
                                                        <div x-show="canLeft || canRight" class="inline-flex shrink-0 items-center gap-1 pl-1">
                                                            <button
                                                                type="button"
                                                                @click="slide(-1)"
                                                                :disabled="!canLeft"
                                                                class="inline-flex h-7 w-7 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-35"
                                                                title="Previous attachments"
                                                                aria-label="Previous attachments"
                                                            >
                                                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5"/></svg>
                                                            </button>
                                                            <button
                                                                type="button"
                                                                @click="slide(1)"
                                                                :disabled="!canRight"
                                                                class="inline-flex h-7 w-7 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-35"
                                                                title="More attachments"
                                                                aria-label="More attachments"
                                                            >
                                                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>
                                                            </button>
                                                        </div>
                                                    </div>

                                                    {{-- Compact 1-Row Signer Signature Bar (hidden when School Admin must forward to President) --}}
                                                    <div x-show="!isLockedForPresident()" class="rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-sm">
                                                        <div class="flex flex-wrap items-center justify-between gap-3">
                                                            <div class="flex flex-wrap items-center gap-3">
                                                                <span class="text-xs font-bold text-slate-800" x-text="isPresidentPortal ? 'President signature:' : 'School Admin signature:'"></span>
                                                                <template x-if="adminSignature">
                                                                    <div class="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1">
                                                                        <img :src="adminSignature" alt="Authorization signature" class="h-6 max-w-[90px] object-contain">
                                                                        <span class="rounded px-1.5 py-0.5 text-[11px] font-semibold" style="background:#ecfdf5;color:#059669;" x-text="isReviewable() ? '✓ Ready' : '✓ Signed'"></span>
                                                                    </div>
                                                                </template>
                                                                <template x-if="!adminSignature">
                                                                    <span class="text-xs font-semibold" style="color: #dc2626;" x-text="isReviewable() ? 'Required to approve' : 'Not signed'"></span>
                                                                </template>
                                                                <span
                                                                    x-show="isReviewable()"
                                                                    class="text-[11px] text-slate-500"
                                                                >
                                                                    Applies to RIS, ATP &amp; RFC
                                                                </span>
                                                            </div>

                                                            <div x-show="canAct && isReviewable()" class="flex items-center gap-2">
                                                                <button
                                                                    type="button"
                                                                    @click="toggleSigPanel()"
                                                                    class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                                                                    x-text="sigPanelOpen ? 'Hide signature pad' : (adminSignature ? 'Change / Draw signature' : 'Draw or attach signature')"
                                                                ></button>
                                                            </div>
                                                        </div>

                                                        <div x-show="sigPanelOpen && canAct && isReviewable()" class="mt-3 border-t border-slate-100 pt-3">
                                                            <div x-show="canAct && savedSignatures.length > 0" class="mb-2 flex flex-wrap items-center gap-2">
                                                                <span class="text-[11px] font-semibold text-slate-500">Saved signatures:</span>
                                                                <template x-for="sig in savedSignatures" :key="sig.id">
                                                                    <button
                                                                        type="button"
                                                                        @click="applySavedSig(sig.url)"
                                                                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-medium text-slate-700 hover:border-blue-400 hover:bg-blue-50"
                                                                    >
                                                                        <img :src="sig.url" alt="" class="h-4 max-w-[50px] object-contain">
                                                                        <span x-text="sig.label"></span>
                                                                    </button>
                                                                </template>
                                                            </div>

                                                            <div class="relative overflow-hidden rounded-xl border-2 border-dashed border-slate-300 bg-white">
                                                                <canvas
                                                                    x-ref="adminSigCanvas"
                                                                    width="860"
                                                                    height="130"
                                                                    @pointerdown="if (canAct) startSig($event)"
                                                                    @pointermove="if (canAct) moveSig($event)"
                                                                    @pointerup="endSig()"
                                                                    @pointerleave="endSig()"
                                                                    class="h-28 w-full cursor-crosshair touch-none"
                                                                ></canvas>
                                                                <div x-show="!adminSignature" class="pointer-events-none absolute inset-0 flex items-center justify-center text-xs text-slate-400">
                                                                    Draw your authorization signature here
                                                                </div>
                                                            </div>

                                                            <div x-show="canAct" class="mt-2.5 flex flex-wrap items-center gap-2">
                                                                <button type="button" @click="clearSig()" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                                                    Clear
                                                                </button>
                                                                <label class="inline-flex cursor-pointer items-center rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                                                    <span>Attach signature image</span>
                                                                    <input type="file" accept="image/png,image/jpeg,image/webp" @change="loadSigFile($event)" class="hidden">
                                                                </label>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>

                                                {{-- TAB 2: AUTHORITIES TO PURCHASE PREVIEW --}}
                                                <div x-show="activeTab === 'atp'" class="rounded-xl border border-slate-200 bg-white p-5">
                                                    <div class="border-l-4 border-blue-600 pl-3">
                                                        <h4 class="text-sm font-bold text-slate-900">Authority to Purchase</h4>
                                                        <p class="text-xs text-slate-500">Each supplier has a separate ATP with its selected brands and quantities.</p>
                                                    </div>

                                                    <template x-if="supplierAtpPages().length > 0">
                                                        <div class="mt-4">
                                                            <div class="mb-3 flex items-center justify-between">
                                                                <button
                                                                    type="button"
                                                                    @click="if (activeSupplierIdx > 0) activeSupplierIdx--"
                                                                    :disabled="activeSupplierIdx === 0"
                                                                    title="Previous supplier"
                                                                    aria-label="Previous supplier"
                                                                    class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-500 transition hover:border-blue-400 hover:bg-blue-50 hover:text-blue-600 disabled:cursor-not-allowed disabled:opacity-45"
                                                                >
                                                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5"/>
                                                                    </svg>
                                                                </button>
                                                                <span
                                                                    class="text-xs font-semibold text-slate-700"
                                                                    x-text="'Supplier ' + (activeSupplierIdx + 1) + ' of ' + supplierAtpPages().length + ' · ' + activeSupplierPage().supplierName"
                                                                ></span>
                                                                <button
                                                                    type="button"
                                                                    @click="if (activeSupplierIdx < supplierAtpPages().length - 1) activeSupplierIdx++"
                                                                    :disabled="activeSupplierIdx >= supplierAtpPages().length - 1"
                                                                    title="Next supplier"
                                                                    aria-label="Next supplier"
                                                                    class="inline-flex h-9 w-9 items-center justify-center rounded-xl text-white transition hover:opacity-90 disabled:cursor-not-allowed"
                                                                    :style="activeSupplierIdx >= supplierAtpPages().length - 1 ? 'background:#e2e8f0;color:#94a3b8;' : 'background:#2563eb;color:#ffffff;'"
                                                                >
                                                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/>
                                                                    </svg>
                                                                </button>
                                                            </div>

                                                            <div class="mx-auto w-full rounded-xl border border-slate-200 bg-white px-8 py-8 text-[13px] leading-tight text-black">
                                                                {{-- HEADER --}}
                                                                <div class="relative text-center">
                                                                    <div class="text-lg font-bold">STI COLLEGE ORMOC, INC.</div>
                                                                    <div class="text-xs">Centrum Mall, Aviles Street, Ormoc City</div>
                                                                    <div class="mt-2 text-xl font-bold tracking-wide">AUTHORITY TO PURCHASE</div>

                                                                    <div class="absolute right-0 top-0 text-left text-sm">
                                                                        <div class="flex items-end gap-2" style="color:#dc2626;">
                                                                            <strong class="font-semibold">No.</strong>
                                                                            <span class="inline-block min-w-[9rem] border-b border-red-200 px-1 text-center font-semibold" x-text="activeSupplierPage().atpNumber || ''"></span>
                                                                        </div>
                                                                        <div class="mt-2 flex items-end gap-2">
                                                                            <strong>Date</strong>
                                                                            <span class="inline-block min-w-[7rem] border-b border-black px-1 text-center" x-text="atpDate"></span>
                                                                        </div>
                                                                    </div>
                                                                </div>

                                                                {{-- SUPPLIER --}}
                                                                <div class="mt-10">
                                                                    <strong>To:</strong>
                                                                    <span class="ml-1" x-text="activeSupplierPage().supplierName"></span>
                                                                </div>

                                                                <p class="mt-6">
                                                                    Please deliver to bearer the following items chargeable to our account.
                                                                </p>

                                                                {{-- ITEMS TABLE --}}
                                                                <table class="mt-5 w-full table-fixed border-collapse border border-black text-sm">
                                                                    <colgroup>
                                                                        <col style="width: 10%">
                                                                        <col style="width: 10%">
                                                                        <col style="width: 52%">
                                                                        <col style="width: 14%">
                                                                        <col style="width: 14%">
                                                                    </colgroup>
                                                                    <thead>
                                                                        <tr>
                                                                            <th class="border border-black p-2 text-center font-bold">Quantity</th>
                                                                            <th class="border border-black p-2 text-center font-bold">Unit</th>
                                                                            <th class="border border-black p-2 text-left font-bold">Description</th>
                                                                            <th class="border border-black p-2 text-center font-bold">Unit Price</th>
                                                                            <th class="border border-black p-2 text-center font-bold">Amount</th>
                                                                        </tr>
                                                                    </thead>
                                                                    <tbody>
                                                                        <template x-for="(line, lIdx) in activeSupplierPage().lines" :key="lIdx">
                                                                            <tr>
                                                                                <td class="h-8 border border-black text-center" x-text="line.qty > 0 ? line.qty : ''"></td>
                                                                                <td class="border border-black text-center" x-text="line.unit"></td>
                                                                                <td class="border border-black px-2 text-left" x-text="line.description"></td>
                                                                                <td class="border border-black px-2 text-right tabular-nums" x-text="formatPeso(line.unitCost)"></td>
                                                                                <td class="border border-black px-2 text-right tabular-nums" x-text="line.amount > 0 ? formatPeso(line.amount) : ''"></td>
                                                                            </tr>
                                                                        </template>
                                                                        <tr x-show="activeSupplierPage().lines.length === 0">
                                                                            <td colspan="5" class="h-9 border border-black px-3 text-center text-xs text-slate-400">No offers selected for this supplier yet.</td>
                                                                        </tr>
                                                                        <tr>
                                                                            <td colspan="3" class="h-8 border border-black">&nbsp;</td>
                                                                            <td class="border border-black px-2 text-right font-bold">TOTAL</td>
                                                                            <td class="border border-black px-2 text-right font-bold tabular-nums" x-text="activeSupplierPage().lines.length > 0 ? formatPeso(activeSupplierPage().totalAmount || 0) : ''"></td>
                                                                        </tr>
                                                                    </tbody>
                                                                </table>

                                                                {{-- BOTTOM SIGNATURES --}}
                                                                <div class="mt-10 grid grid-cols-2 items-start gap-10">
                                                                    <div class="w-full max-w-sm">
                                                                        <div class="font-semibold leading-6">RECEIVED BY:</div>
                                                                        <div class="relative mt-6 flex min-h-[1.75rem] w-full items-center justify-center border-b border-black pb-1 text-center">
                                                                            <span class="signature-name-stack relative inline-flex max-w-full items-center justify-center">
                                                                                <img
                                                                                    x-show="purchaserSignature"
                                                                                    :src="purchaserSignature"
                                                                                    alt="Received by"
                                                                                    class="signature-image"
                                                                                >
                                                                                <span class="signature-name relative z-[1] text-xs font-normal text-slate-900" x-text="ownerName"></span>
                                                                            </span>
                                                                        </div>
                                                                        <div class="mt-6 flex items-end gap-2">
                                                                            <span class="shrink-0 whitespace-nowrap pb-1 text-xs">Reference P.O. No.</span>
                                                                            <div class="min-w-0 flex-1 border-b border-black pb-1 text-sm">&nbsp;</div>
                                                                        </div>
                                                                    </div>

                                                                    <div class="w-full max-w-xs justify-self-end text-left">
                                                                        <div class="leading-6">Authorized by</div>
                                                                        <div class="relative mt-6 flex min-h-[1.75rem] w-full items-center justify-center border-b border-black pb-1 text-center">
                                                                            <span
                                                                                x-show="showSignerOnDocuments()"
                                                                                class="signature-name-stack relative inline-flex max-w-full items-center justify-center"
                                                                            >
                                                                                <img
                                                                                    x-show="adminSignature"
                                                                                    :src="adminSignature"
                                                                                    alt="Authorized by"
                                                                                    class="signature-image"
                                                                                >
                                                                                <span class="signature-name relative z-[1] text-xs font-normal text-slate-900" x-text="adminName"></span>
                                                                            </span>
                                                                            <span x-show="!showSignerOnDocuments()">&nbsp;</span>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </template>
                                                </div>

                                                {{-- TAB 3: REQUISITION SLIP PREVIEW --}}
                                                <div x-show="activeTab === 'ris'" class="rounded-xl border border-slate-200 bg-white p-5">
                                                    <div class="border-l-4 border-blue-600 pl-3">
                                                        <h4 class="text-sm font-bold text-slate-900">Requisition Slip</h4>
                                                        <p class="text-xs text-slate-500">The shared request slip includes every requested item and its signatories.</p>
                                                    </div>

                                                    <div class="mt-4 overflow-x-auto">
                                                        <div class="ris-original-form" style="min-height: 0; border: 1px solid #e2e8f0; border-radius: 12px; padding: 28px 32px;">
                                                            <div class="ris-document-header">
                                                                <div class="ris-school-name">STI COLLEGE - ORMOC, INC.</div>
                                                                <div class="ris-document-title">REQUISITION SLIP</div>
                                                                <div class="ris-number-area">
                                                                    <span class="ris-number-label">No.</span>
                                                                    <span class="ris-number-line ris-value-line" x-text="linkedRisNumber || ''"></span>
                                                                </div>
                                                            </div>

                                                            <table class="ris-items-table">
                                                                <thead>
                                                                    <tr>
                                                                        <th rowspan="2" class="ris-item-column">ITEM</th>
                                                                        <th rowspan="2" class="ris-brand-column">BRAND</th>
                                                                        <th rowspan="2" class="ris-unit-column">UNIT</th>
                                                                        <th rowspan="2" class="ris-supplier-column">SUPPLIER</th>
                                                                        <th colspan="2" class="ris-quantity-header">QUANTITY</th>
                                                                        <th rowspan="2" class="ris-unit-cost-column">UNIT COST</th>
                                                                        <th rowspan="2" class="ris-amount-column">AMOUNT</th>
                                                                    </tr>
                                                                    <tr>
                                                                        <th class="ris-requested-column">REQUESTED</th>
                                                                        <th class="ris-issued-column">ISSUED</th>
                                                                    </tr>
                                                                </thead>
                                                                <tbody>
                                                                    <template x-for="(r, rIdx) in risPreviewRows()" :key="rIdx">
                                                                        <tr>
                                                                            <template x-if="!r.sameItem">
                                                                                <td :rowspan="r.itemSpan > 1 ? r.itemSpan : null" x-text="r.itemName"></td>
                                                                            </template>
                                                                            <td class="text-center" x-text="r.brandLabel"></td>
                                                                            <td class="text-center" x-text="r.unit"></td>
                                                                            <template x-if="!r.sameSupplier">
                                                                                <td :rowspan="r.supplierSpan > 1 ? r.supplierSpan : null" x-text="r.supplierDisplay"></td>
                                                                            </template>
                                                                            <template x-if="!r.sameItem">
                                                                                <td :rowspan="r.itemSpan > 1 ? r.itemSpan : null" class="text-center" x-text="r.requestedDisplay"></td>
                                                                            </template>
                                                                            <template x-if="!r.sameItem">
                                                                                <td :rowspan="r.itemSpan > 1 ? r.itemSpan : null" class="text-center" x-text="r.issuedDisplay"></td>
                                                                            </template>
                                                                            <td class="text-right tabular-nums" x-text="r.unitCostDisplay"></td>
                                                                            <td class="text-right tabular-nums" x-text="r.amountDisplay"></td>
                                                                        </tr>
                                                                    </template>
                                                                    <tr x-show="risPreviewRows().length === 0">
                                                                        <td colspan="8" class="text-center text-slate-400">No items to display.</td>
                                                                    </tr>
                                                                </tbody>
                                                                <tfoot>
                                                                    <tr>
                                                                        <td colspan="7" class="ris-total-label">TOTAL AMOUNT</td>
                                                                        <td class="ris-total-value" x-text="risPreviewGrandTotal() > 0 ? formatPeso(risPreviewGrandTotal()) : ' '"></td>
                                                                    </tr>
                                                                </tfoot>
                                                            </table>

                                                            <div class="ris-purpose-area">
                                                                <div class="ris-purpose-lined-wrap">
                                                                    <div class="ris-purpose-label">PURPOSE</div>
                                                                    <div class="ris-purpose-input" x-text="purpose || ' '"></div>
                                                                </div>
                                                            </div>

                                                            <div class="ris-signatures">
                                                                <div class="ris-signature-column">
                                                                    <div class="ris-signature-label">Requested by:</div>
                                                                    <div class="ris-signature-line ris-value-line relative flex items-center justify-center">
                                                                        <span class="signature-name-stack relative inline-flex max-w-full items-center justify-center">
                                                                            <img
                                                                                x-show="purchaserSignature"
                                                                                :src="purchaserSignature"
                                                                                alt="Requested by"
                                                                                class="signature-image"
                                                                            >
                                                                            <span class="signature-name relative z-[1] text-xs font-normal text-slate-900" x-text="ownerName"></span>
                                                                        </span>
                                                                    </div>
                                                                    <div class="ris-date-label">Date:</div>
                                                                    <div class="ris-date-line ris-value-line" x-text="atpDate"></div>
                                                                </div>
                                                                <div class="ris-signature-column">
                                                                    <div class="ris-signature-label">Approved by:</div>
                                                                    <div class="ris-signature-line ris-value-line">
                                                                        <span x-show="showSignerOnDocuments()" class="signature-name-stack">
                                                                            <img x-show="adminSignature" :src="adminSignature" alt="Approved by signature" class="signature-image">
                                                                            <span class="signature-name" x-text="adminName"></span>
                                                                        </span>
                                                                        <span x-show="!showSignerOnDocuments()">&nbsp;</span>
                                                                    </div>
                                                                    <div class="ris-date-label">Date:</div>
                                                                    <div class="ris-date-line ris-value-line" x-text="showSignerOnDocuments() ? reviewedDate : '\u00A0'"></div>
                                                                </div>
                                                                <div class="ris-signature-column">
                                                                    <div class="ris-signature-label">Issued by:</div>
                                                                    <div class="ris-signature-line ris-value-line">
                                                                        <span x-show="showSignerOnDocuments()" class="signature-name-stack">
                                                                            <img x-show="adminSignature" :src="adminSignature" alt="Issued by signature" class="signature-image">
                                                                            <span class="signature-name" x-text="adminName"></span>
                                                                        </span>
                                                                        <span x-show="!showSignerOnDocuments()">&nbsp;</span>
                                                                    </div>
                                                                    <div class="ris-date-label">Date:</div>
                                                                    <div class="ris-date-line ris-value-line" x-text="showSignerOnDocuments() ? reviewedDate : '\u00A0'"></div>
                                                                </div>
                                                                <div class="ris-signature-column">
                                                                    <div class="ris-signature-label">Received by:</div>
                                                                    <div class="ris-signature-line ris-value-line">&nbsp;</div>
                                                                    <div class="ris-date-label">Date:</div>
                                                                    <div class="ris-date-line ris-value-line">&nbsp;</div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>

                                                {{-- TAB 4: REQUEST FOR CHECK (Live Per-Supplier RFC Preview) --}}
                                                <div x-show="activeTab === 'rfc'" class="rounded-xl border border-slate-200 bg-white p-5">
                                                    <div class="border-l-4 border-blue-600 pl-3">
                                                        <h4 class="text-sm font-bold text-slate-900">Request for Check</h4>
                                                        <p class="text-xs text-slate-500">Each supplier has a separate RFC generated with its payment method and sent directly to Accounting upon approval.</p>
                                                    </div>

                                                    <template x-if="supplierAtpPages().length > 0">
                                                        <div class="mt-4">
                                                            <div class="mb-3 flex items-center justify-between">
                                                                <button
                                                                    type="button"
                                                                    @click="if (activeSupplierIdx > 0) activeSupplierIdx--"
                                                                    :disabled="activeSupplierIdx === 0"
                                                                    title="Previous supplier"
                                                                    aria-label="Previous supplier"
                                                                    class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-500 transition hover:border-blue-400 hover:bg-blue-50 hover:text-blue-600 disabled:cursor-not-allowed disabled:opacity-45"
                                                                >
                                                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5"/>
                                                                    </svg>
                                                                </button>
                                                                <span
                                                                    class="text-xs font-semibold text-slate-700"
                                                                    x-text="'Supplier ' + (activeSupplierIdx + 1) + ' of ' + supplierAtpPages().length + ' · ' + activeSupplierPage().supplierName"
                                                                ></span>
                                                                <button
                                                                    type="button"
                                                                    @click="if (activeSupplierIdx < supplierAtpPages().length - 1) activeSupplierIdx++"
                                                                    :disabled="activeSupplierIdx >= supplierAtpPages().length - 1"
                                                                    title="Next supplier"
                                                                    aria-label="Next supplier"
                                                                    class="inline-flex h-9 w-9 items-center justify-center rounded-xl text-white transition hover:opacity-90 disabled:cursor-not-allowed"
                                                                    :style="activeSupplierIdx >= supplierAtpPages().length - 1 ? 'background:#e2e8f0;color:#94a3b8;' : 'background:#2563eb;color:#ffffff;'"
                                                                >
                                                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/>
                                                                    </svg>
                                                                </button>
                                                            </div>

                                                            <div class="mx-auto w-full rounded-xl border border-slate-200 bg-white px-10 py-8 text-slate-900">
                                                                <div class="relative text-center">
                                                                    <span
                                                                        class="absolute left-0 top-0 inline-flex items-center rounded-full border border-blue-200 bg-blue-50 px-2.5 py-0.5 text-[11px] font-semibold text-blue-700"
                                                                        x-text="activeSupplierPage().paymentMethodLabel || 'Direct Payment'"
                                                                    ></span>
                                                                    <div class="text-xl font-extrabold tracking-tight text-slate-950">STI COLLEGE- ORMOC, INC.</div>
                                                                    <div class="mt-0.5 text-base font-bold italic tracking-wide text-slate-900">REQUEST FOR CHECK</div>
                                                                </div>

                                                                <div class="mt-6 flex items-center justify-end gap-2 text-xs">
                                                                    <span class="font-bold text-slate-900">Date:</span>
                                                                    <span
                                                                        class="inline-block min-w-[170px] border-b border-slate-800 pb-0.5 text-left text-sm text-slate-900"
                                                                        x-text="reviewedDate || atpDate"
                                                                    ></span>
                                                                </div>

                                                                <div class="mt-6 space-y-5 text-sm">
                                                                    <div class="flex items-baseline gap-4">
                                                                        <span class="w-20 shrink-0 text-xs font-bold text-slate-900">Payee:</span>
                                                                        <div
                                                                            class="min-w-0 flex-1 border-b border-slate-400 pb-1 text-sm text-slate-900"
                                                                            x-text="activeSupplierPage().payee || activeSupplierPage().supplierName || '—'"
                                                                        ></div>
                                                                    </div>

                                                                    <div class="flex items-baseline gap-4">
                                                                        <span class="w-20 shrink-0 text-xs font-bold text-slate-900">Amount:</span>
                                                                        <div
                                                                            class="min-w-0 flex-1 border-b border-slate-400 pb-1 text-sm tabular-nums text-slate-900"
                                                                            x-text="formatPeso(activeSupplierPage().totalAmount || 0)"
                                                                        ></div>
                                                                    </div>

                                                                    <div class="flex items-baseline gap-4">
                                                                        <span class="w-20 shrink-0 text-xs font-bold text-slate-900">For:</span>
                                                                        <div
                                                                            class="min-w-0 flex-1 border-b border-slate-800 pb-1 text-sm text-slate-900"
                                                                            x-text="purpose || ('Procurement for ' + displayNo)"
                                                                        ></div>
                                                                    </div>

                                                                    <div class="border-b border-slate-800 pt-2"></div>
                                                                </div>

                                                                <div class="mt-9 grid grid-cols-2 gap-12 text-xs">
                                                                    <div>
                                                                        <div class="font-bold text-slate-900">Requested by:</div>
                                                                        <div class="relative mt-7 flex min-h-[1.75rem] max-w-[230px] items-center justify-center border-b border-slate-400 pb-1 text-center">
                                                                            <span class="signature-name-stack relative inline-flex max-w-full items-center justify-center">
                                                                                <img
                                                                                    x-show="purchaserSignature"
                                                                                    :src="purchaserSignature"
                                                                                    alt="Requested by"
                                                                                    class="signature-image"
                                                                                >
                                                                                <span class="signature-name relative z-[1] text-xs text-slate-900" x-text="ownerName"></span>
                                                                            </span>
                                                                        </div>
                                                                    </div>
                                                                    <div class="flex flex-col items-end">
                                                                        <div class="w-full max-w-[230px]">
                                                                            <div class="font-bold text-slate-900">Approved by:</div>
                                                                            <div class="relative mt-7 flex min-h-[1.75rem] w-full items-center justify-center border-b border-slate-400 pb-1 text-center">
                                                                                <span x-show="showSignerOnDocuments()" class="signature-name-stack relative inline-flex max-w-full items-center justify-center">
                                                                                    <img
                                                                                        x-show="adminSignature"
                                                                                        :src="adminSignature"
                                                                                        alt="Approved by"
                                                                                        class="signature-image"
                                                                                    >
                                                                                    <span class="signature-name relative z-[1] text-xs text-slate-900" x-text="adminName"></span>
                                                                                </span>
                                                                                <span x-show="!showSignerOnDocuments()">&nbsp;</span>
                                                                            </div>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </template>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </template>

                                {{-- TELEPORTED REASON / VALIDATION MODAL (Return for Revision / Reject) --}}
                                <template x-teleport="body">
                                    <div
                                        x-cloak
                                        x-show="reasonModal.open"
                                        @keydown.escape.window="if (reasonModal.open && !busy) reasonModal.open = false"
                                        class="fixed inset-0 z-[270] flex items-center justify-center bg-slate-900/45 p-4"
                                        @click.self="if (!busy) reasonModal.open = false"
                                    >
                                        <div class="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                                            <div class="flex items-start gap-3.5 border-b border-slate-100 px-6 py-4">
                                                <div
                                                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full"
                                                    :style="reasonModal.type === 'reject' ? 'background:#fef2f2;color:#dc2626;' : 'background:#fffbeb;color:#d97706;'"
                                                >
                                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"/>
                                                    </svg>
                                                </div>
                                                <div class="min-w-0 flex-1">
                                                    <h3
                                                        class="text-base font-bold"
                                                        :style="reasonModal.type === 'reject' ? 'color:#991b1b;' : 'color:#92400e;'"
                                                        x-text="reasonModal.title"
                                                    ></h3>
                                                    <p class="mt-1 text-xs leading-relaxed text-slate-500" x-text="reasonModal.subtitle"></p>
                                                </div>
                                            </div>
                                            <div class="space-y-3 px-6 py-4">
                                                <template x-if="reasonModal.itemLabel">
                                                    <div class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-xs">
                                                        <span class="truncate font-bold text-slate-900" x-text="reasonModal.itemLabel"></span>
                                                        <span class="shrink-0 font-semibold text-slate-500" x-text="reasonModal.itemQtyLabel"></span>
                                                    </div>
                                                </template>
                                                <template x-if="reasonModal.warning">
                                                    <div class="rounded-xl border px-3.5 py-2.5 text-xs font-medium" style="background:#fffbeb;border-color:#fde68a;color:#92400e;" x-text="reasonModal.warning"></div>
                                                </template>
                                                <div>
                                                    <label class="mb-1.5 block text-xs font-semibold text-slate-700">
                                                        <span x-text="reasonModal.type === 'reject' ? 'Rejection reason' : 'Revision note for Purchaser'"></span>
                                                        <span style="color:#dc2626;">*</span>
                                                    </label>
                                                    <textarea
                                                        x-model="reasonModal.note"
                                                        @input="if (reasonModal.error && String(reasonModal.note || '').trim()) reasonModal.error = ''"
                                                        rows="3"
                                                        maxlength="1000"
                                                        placeholder="Enter clear instructions or reason..."
                                                        class="w-full rounded-xl border bg-white px-3 py-2 text-sm text-slate-900 outline-none focus:border-blue-500"
                                                        :style="reasonModal.error ? 'border-color:#dc2626;' : 'border-color:#cbd5e1;'"
                                                    ></textarea>
                                                    <p x-show="reasonModal.error" x-text="reasonModal.error" class="mt-1 text-xs font-semibold" style="color:#dc2626;"></p>
                                                </div>
                                                <div>
                                                    <div class="mb-1.5 flex items-center justify-between gap-2">
                                                        <label class="text-xs font-semibold text-slate-700">
                                                            Attach images <span class="font-normal text-slate-400">(optional · max 3)</span>
                                                        </label>
                                                        <span class="text-[11px] font-semibold text-slate-500" x-text="(reasonModal.images || []).length + '/3'"></span>
                                                    </div>
                                                    <div class="grid grid-cols-3 gap-2">
                                                        <template x-for="(img, imgIdx) in (reasonModal.images || [])" :key="img.id">
                                                            <div class="group relative overflow-hidden rounded-xl border border-slate-200 bg-slate-50">
                                                                <a :href="img.previewUrl" target="_blank" rel="noopener" class="block h-20 w-full">
                                                                    <img :src="img.previewUrl" :alt="img.name" class="h-full w-full object-cover">
                                                                </a>
                                                                <button
                                                                    type="button"
                                                                    @click="removeReasonImage(imgIdx)"
                                                                    :disabled="busy"
                                                                    title="Remove image"
                                                                    aria-label="Remove image"
                                                                    class="absolute right-1 top-1 inline-flex h-5 w-5 items-center justify-center rounded-full bg-slate-900/75 text-[11px] font-bold text-white transition hover:bg-red-600 disabled:opacity-50"
                                                                >×</button>
                                                                <div class="truncate border-t border-slate-200/80 bg-white px-1.5 py-0.5 text-[10px] text-slate-600" x-text="img.name"></div>
                                                            </div>
                                                        </template>
                                                        <label
                                                            x-show="(reasonModal.images || []).length < 3"
                                                            class="flex h-[98px] cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border border-dashed border-slate-300 bg-slate-50/70 px-2 text-center text-[11px] font-semibold text-slate-600 transition hover:border-blue-400 hover:bg-blue-50/50 hover:text-blue-700"
                                                        >
                                                            <svg class="h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/>
                                                            </svg>
                                                            <span>Add image</span>
                                                            <input
                                                                type="file"
                                                                accept="image/jpeg,image/png,image/webp,image/gif"
                                                                multiple
                                                                class="hidden"
                                                                :disabled="busy"
                                                                @change="addReasonImages($event)"
                                                            >
                                                        </label>
                                                    </div>
                                                    <p class="mt-1 text-[10px] text-slate-400">JPG, PNG, WEBP, or GIF · up to 5 MB each.</p>
                                                </div>
                                                <p x-show="reasonModal.type === 'reject'" class="rounded-lg border px-3 py-2 text-xs" style="background:#fef2f2;border-color:#fecaca;color:#991b1b;">
                                                    Rejected items will not be included in any generated Requisition Slip (RIS) or Authority to Purchase (ATPs).
                                                </p>
                                            </div>
                                            <div class="flex items-center justify-end gap-2 border-t border-slate-100 bg-slate-50 px-6 py-3.5">
                                                <button
                                                    type="button"
                                                    :disabled="busy"
                                                    @click="reasonModal.open = false"
                                                    class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100 disabled:opacity-50"
                                                >
                                                    Cancel
                                                </button>
                                                <button
                                                    type="button"
                                                    :disabled="busy"
                                                    @click="submitReasonModal()"
                                                    class="rounded-lg px-4 py-2 text-xs font-semibold text-white transition hover:opacity-90 disabled:opacity-50"
                                                    :style="reasonModal.type === 'reject' ? 'background:#dc2626;' : 'background:#d97706;'"
                                                    x-text="busy ? 'Processing...' : reasonModal.confirmLabel"
                                                ></button>
                                            </div>
                                        </div>
                                    </div>
                                </template>

                                {{-- TELEPORTED FINALIZE APPROVE CONFIRMATION MODAL --}}
                                <template x-teleport="body">
                                    <div
                                        x-cloak
                                        x-show="approveModal.open"
                                        @keydown.escape.window="if (approveModal.open && !busy) approveModal.open = false"
                                        class="fixed inset-0 z-[270] flex items-center justify-center p-4 backdrop-blur-sm"
                                        style="background:rgba(15,23,42,0.6);"
                                        @click.self="if (!busy) approveModal.open = false"
                                    >
                                        <div class="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                                            {{-- STEP 1: Unreviewed Items Validation Gate --}}
                                            <template x-if="approveModal.step === 'warn'">
                                                <div>
                                                    <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-5 py-4">
                                                        <div class="flex items-start gap-3">
                                                            <div class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-xl" style="background:#fef3c7;color:#d97706;">
                                                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"/></svg>
                                                            </div>
                                                            <div class="min-w-0">
                                                                <h3
                                                                    class="text-base font-bold text-slate-900"
                                                                    x-text="approveModal.unselected.length + (approveModal.unselected.length === 1 ? ' item still needs review' : ' items still need review')"
                                                                ></h3>
                                                                <p
                                                                    class="mt-0.5 text-xs leading-relaxed text-slate-500"
                                                                    x-text="'Selected ' + approveModal.summary.length + ' of ' + (approveModal.summary.length + approveModal.unselected.length) + ' pending ' + ((approveModal.summary.length + approveModal.unselected.length) === 1 ? 'item' : 'items') + '. Review the rest or continue to mark them Rejected.'"
                                                                ></p>
                                                            </div>
                                                        </div>
                                                        <button
                                                            type="button"
                                                            @click="approveModal.open = false"
                                                            aria-label="Close"
                                                            class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-600"
                                                        >
                                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                                        </button>
                                                    </div>
                                                    <div class="max-h-72 space-y-3 overflow-y-auto px-5 py-4">
                                                        <div class="overflow-hidden rounded-xl border border-amber-200 bg-white">
                                                            <div class="border-b border-amber-200 px-3.5 py-2 text-[11px] font-semibold uppercase tracking-wide" style="background:#fffbeb;color:#92400e;">
                                                                Unreviewed items — click to inspect
                                                            </div>
                                                            <div class="divide-y divide-slate-100">
                                                                <template x-for="u in approveModal.unselected" :key="'warn-' + u.itemId">
                                                                    <button
                                                                        type="button"
                                                                        @click="jumpToUnreviewedItem(u.itemIdx)"
                                                                        class="flex w-full items-center justify-between gap-2 px-3.5 py-2.5 text-left text-xs transition hover:bg-slate-50"
                                                                    >
                                                                        <span class="truncate font-semibold text-slate-800" x-text="u.name"></span>
                                                                        <span class="shrink-0 text-[11px] font-semibold" style="color:#b45309;">Review →</span>
                                                                    </button>
                                                                </template>
                                                            </div>
                                                        </div>
                                                        <p class="rounded-lg border px-3 py-2 text-[11px] leading-relaxed" style="background:#fef2f2;border-color:#fecaca;color:#991b1b;">
                                                            Continuing without selecting offers will mark these items <strong>Rejected</strong> and exclude them from the generated RIS &amp; ATP.
                                                        </p>
                                                    </div>
                                                    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 bg-slate-50 px-5 py-3.5">
                                                        <button
                                                            type="button"
                                                            @click="approveModal.step = 'confirm'"
                                                            class="rounded-lg border px-3 py-2 text-xs font-semibold transition hover:opacity-90"
                                                            style="background:#ffffff;border-color:#fecaca;color:#b91c1c;"
                                                        >
                                                            Reject unselected
                                                        </button>
                                                        <div class="flex items-center gap-2">
                                                            <button
                                                                type="button"
                                                                @click="approveModal.open = false"
                                                                class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100"
                                                            >
                                                                Cancel
                                                            </button>
                                                            <button
                                                                type="button"
                                                                @click="jumpToUnreviewedItem(approveModal.unselected[0]?.itemIdx ?? 0)"
                                                                class="rounded-lg px-4 py-2 text-xs font-semibold text-white transition hover:opacity-90"
                                                                style="background:#0025cc;"
                                                                x-text="'Review Item ' + ((approveModal.unselected[0]?.itemIdx ?? 0) + 1) + ' →'"
                                                            ></button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </template>

                                            {{-- STEP 2: Final Accept Confirmation --}}
                                            <template x-if="approveModal.step === 'confirm'">
                                                <div>
                                                    <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-5 py-4">
                                                        <div class="min-w-0">
                                                            <h3 class="text-base font-bold text-slate-900" x-text="approveModal.title"></h3>
                                                            <p class="mt-0.5 text-xs leading-relaxed text-slate-500" x-text="approveModal.subtitle"></p>
                                                        </div>
                                                        <button
                                                            type="button"
                                                            :disabled="busy"
                                                            @click="approveModal.open = false"
                                                            aria-label="Close"
                                                            class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-600 disabled:opacity-40"
                                                        >
                                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                                        </button>
                                                    </div>

                                                    <div class="max-h-80 space-y-3.5 overflow-y-auto px-5 py-4">
                                                        {{-- Unified Summary Card (Items + Total) --}}
                                                        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                                                            <div class="flex items-center justify-between border-b border-slate-200 bg-slate-50 px-4 py-2 text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                                                <span x-text="approveModal.summary.length === 1 ? 'Item to approve' : ('Items to approve (' + approveModal.summary.length + ')')"></span>
                                                                <span>Amount</span>
                                                            </div>
                                                            <div class="divide-y divide-slate-100">
                                                                <template x-for="row in approveModal.summary" :key="row.itemId">
                                                                    <div class="px-4 py-3 text-xs">
                                                                        <div class="flex items-start justify-between gap-3">
                                                                            <div class="min-w-0">
                                                                                <div class="truncate font-semibold text-slate-900" x-text="row.name"></div>
                                                                                <div class="mt-0.5 text-[11px] text-slate-500" x-text="row.detail"></div>
                                                                            </div>
                                                                            <span class="shrink-0 font-semibold tabular-nums text-slate-900" x-text="formatPeso(row.total)"></span>
                                                                        </div>
                                                                        <template x-if="row.needsJustification">
                                                                            <div class="mt-2.5 rounded-lg border p-2.5" style="background:#fffbeb;border-color:#fde68a;">
                                                                                <label class="mb-1 block text-[11px] font-semibold" style="color:#78350f;">
                                                                                    <span x-text="isPresidentPortal ? 'Reason for non-lowest supplier' : 'Justification for chosen option'"></span> <span style="color:#dc2626;">*</span>
                                                                                </label>
                                                                                <input
                                                                                    type="text"
                                                                                    x-model="row.nonLowestJustification"
                                                                                    maxlength="500"
                                                                                    placeholder="Explain why you chose this option instead of the other options"
                                                                                    class="w-full rounded-md border bg-white px-2.5 py-1.5 text-xs text-slate-800 outline-none"
                                                                                    style="border-color:#fcd34d;"
                                                                                >
                                                                            </div>
                                                                        </template>
                                                                    </div>
                                                                </template>
                                                            </div>
                                                            <div class="flex items-center justify-between border-t border-slate-200 bg-slate-50 px-4 py-2.5 text-xs">
                                                                <span class="font-semibold text-slate-600">Total amount</span>
                                                                <span class="text-sm font-bold tabular-nums text-slate-900" x-text="formatPeso(approveModal.grandTotal)"></span>
                                                            </div>
                                                        </div>

                                                        <p
                                                            x-show="approveModal.error"
                                                            x-cloak
                                                            role="alert"
                                                            class="rounded-lg border px-3 py-2 text-xs font-medium"
                                                            style="background:#fef2f2;border-color:#fecaca;color:#b91c1c;"
                                                            x-text="approveModal.error"
                                                        ></p>

                                                        {{-- Quiet Sign-off Strip --}}
                                                        <div class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-xs">
                                                            <div class="flex min-w-0 items-center gap-2.5">
                                                                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full" style="background:#dcfce7;color:#15803d;">
                                                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                                                </span>
                                                                <div class="min-w-0">
                                                                    <div class="truncate font-semibold text-slate-800" x-text="'Signed by ' + adminName"></div>
                                                                    <div class="text-[11px] text-slate-500">Applies to RIS, ATP &amp; RFC</div>
                                                                </div>
                                                            </div>
                                                            <img
                                                                x-show="adminSignature"
                                                                :src="adminSignature"
                                                                alt="Digital signature"
                                                                class="h-9 w-24 shrink-0 rounded-lg border border-slate-200 bg-white px-2 py-1 object-contain"
                                                            >
                                                        </div>

                                                        <template x-if="approveModal.unselected.length > 0">
                                                            <div class="rounded-xl border p-3.5 text-xs" style="background:#fef2f2;border-color:#fecaca;">
                                                                <p class="font-semibold" style="color:#991b1b;" x-text="'Will be marked Rejected (' + approveModal.unselected.length + ')'"></p>
                                                                <ul class="mt-1.5 list-disc space-y-0.5 pl-4" style="color:#dc2626;">
                                                                    <template x-for="u in approveModal.unselected" :key="u.itemId">
                                                                        <li x-text="u.name"></li>
                                                                    </template>
                                                                </ul>
                                                                <div class="mt-2.5">
                                                                    <label class="mb-1 block text-[11px] font-semibold" style="color:#991b1b;">Optional note for rejected items</label>
                                                                    <input
                                                                        type="text"
                                                                        x-model="approveModal.unselectedNote"
                                                                        maxlength="500"
                                                                        placeholder="e.g. Budget deferred to next quarter"
                                                                        class="w-full rounded-lg border border-red-200 bg-white px-2.5 py-1.5 text-xs text-slate-800 outline-none focus:border-red-400"
                                                                    >
                                                                </div>
                                                            </div>
                                                        </template>
                                                    </div>

                                                    <div class="flex items-center justify-between gap-2 border-t border-slate-200 bg-slate-50 px-5 py-3.5">
                                                        <div>
                                                            <button
                                                                x-show="approveModal.unselected.length > 0"
                                                                type="button"
                                                                :disabled="busy"
                                                                @click="approveModal.step = 'warn'"
                                                                class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100 disabled:opacity-50"
                                                            >
                                                                ← Back
                                                            </button>
                                                        </div>
                                                        <div class="flex items-center gap-2">
                                                            <button
                                                                type="button"
                                                                :disabled="busy"
                                                                @click="approveModal.open = false"
                                                                class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100 disabled:opacity-50"
                                                            >
                                                                Cancel
                                                            </button>
                                                            <button
                                                                type="button"
                                                                :disabled="busy"
                                                                @click="confirmBulkApprove()"
                                                                class="rounded-lg px-4 py-2 text-xs font-semibold text-white shadow-sm transition hover:opacity-90 disabled:opacity-50"
                                                                style="background:#059669;"
                                                                x-text="busy ? 'Approving...' : approveModal.confirmLabel"
                                                            ></button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </template>
                                        </div>
                                    </div>
                                </template>

                                {{-- TELEPORTED CONFIRM CLOSE MODAL (when unsaved changes exist) --}}
                                <template x-teleport="body">
                                    <div
                                        x-cloak
                                        x-show="closeConfirmOpen"
                                        @keydown.escape.window="if (closeConfirmOpen) closeConfirmOpen = false"
                                        class="fixed inset-0 z-[275] flex items-center justify-center bg-slate-900/45 p-4"
                                        @click.self="closeConfirmOpen = false"
                                    >
                                        <div class="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                                            <div class="flex items-start gap-3.5 px-6 pt-6 pb-4">
                                                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full" style="background:#fef2f2;color:#dc2626;">
                                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"/>
                                                    </svg>
                                                </div>
                                                <div class="min-w-0 flex-1">
                                                    <h3 class="text-base font-bold text-slate-900">Close review workspace?</h3>
                                                    <p class="mt-1.5 text-sm leading-relaxed text-slate-600">
                                                        You have unsaved offer selections, quantities, or signature changes in this review. Closing now will leave them unsubmitted.
                                                    </p>
                                                </div>
                                            </div>
                                            <div class="flex items-center justify-end gap-2.5 border-t border-slate-100 bg-slate-50 px-6 py-3.5">
                                                <button
                                                    type="button"
                                                     @click="closeConfirmOpen = false"
                                                    class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-100"
                                                >
                                                    Continue reviewing
                                                </button>
                                                <button
                                                    type="button"
                                                    @click="confirmCloseWorkspace()"
                                                    class="rounded-lg px-4 py-2 text-xs font-semibold text-white transition hover:opacity-90"
                                                    style="background:#dc2626;"
                                                >
                                                    Discard & close
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </template>

                                {{-- FORWARD CANVASS TO PRESIDENT MODAL --}}
                                <template x-teleport="body">
                                    <div
                                        x-show="forwardModal.open"
                                        x-cloak
                                        @keydown.escape.window="if (forwardModal.open && !busy) forwardModal.open = false"
                                        @click.self="if (!busy) forwardModal.open = false"
                                        class="fixed inset-0 z-[10050] flex items-center justify-center bg-black/50 p-4"
                                        role="dialog"
                                        aria-modal="true"
                                    >
                                        <div class="w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                                            <div class="border-b border-slate-100 px-6 py-4">
                                                <h3 class="text-base font-bold text-slate-900">Forward Canvass to President</h3>
                                                <p class="mt-1 text-xs leading-relaxed text-slate-500" x-text="isLockedForPresident()
                                                    ? ('This canvass (' + formatPeso(effectiveBudgetTotal()) + ') exceeds the direct-approval threshold (' + formatPeso(budgetCeiling()) + '). Your chosen option(s) and justification will be shown to the President as approved/endorsed by School Admin.')
                                                    : (isWithinExcess()
                                                        ? ('This canvass (' + formatPeso(effectiveBudgetTotal()) + ') is +' + formatPeso(excessOverBase()) + ' above your base limit (' + formatPeso(budgetLimit) + '). Your chosen option(s) and justification will be shown to the President.')
                                                        : ('This canvass (' + formatPeso(effectiveBudgetTotal()) + ') will be escalated to the President with your chosen option(s) and justification.'))
                                                "></p>
                                            </div>
                                            <div class="max-h-96 space-y-3.5 overflow-y-auto px-6 py-4">
                                                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                                                    <div class="flex items-center justify-between border-b border-slate-200 bg-slate-50 px-4 py-2 text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                                        <span x-text="'Chosen option(s) to endorse (' + (forwardModal.summary || []).length + ')'"></span>
                                                        <span>Amount</span>
                                                    </div>
                                                    <div class="divide-y divide-slate-100">
                                                        <template x-for="row in (forwardModal.summary || [])" :key="'fwd-' + row.itemId">
                                                            <div class="px-4 py-3 text-xs">
                                                                <div class="flex items-start justify-between gap-3">
                                                                    <div class="min-w-0">
                                                                        <div class="truncate font-semibold text-slate-900" x-text="row.name"></div>
                                                                        <div class="mt-0.5 text-[11px] text-slate-500" x-text="row.detail"></div>
                                                                    </div>
                                                                    <span class="shrink-0 font-semibold tabular-nums text-slate-900" x-text="formatPeso(row.total)"></span>
                                                                </div>
                                                                <div class="mt-2.5 rounded-lg border p-2.5" style="background:#fffbeb;border-color:#fde68a;">
                                                                    <label class="mb-1 block text-[11px] font-semibold" style="color:#78350f;">
                                                                        Justification for chosen option <span style="color:#dc2626;">*</span>
                                                                    </label>
                                                                    <input
                                                                        type="text"
                                                                        x-model="row.nonLowestJustification"
                                                                        maxlength="500"
                                                                        placeholder="Explain why you chose this option instead of the other options"
                                                                        class="w-full rounded-md border bg-white px-2.5 py-1.5 text-xs text-slate-800 outline-none"
                                                                        style="border-color:#fcd34d;"
                                                                    >
                                                                </div>
                                                            </div>
                                                        </template>
                                                    </div>
                                                </div>
                                                <div>
                                                    <label class="mb-1 block text-xs font-semibold text-slate-700">Remarks for the President <span class="font-normal text-slate-400">(optional)</span></label>
                                                    <textarea
                                                        x-model="forwardModal.remarks"
                                                        rows="2"
                                                        maxlength="1000"
                                                        placeholder="Add any additional context for the President…"
                                                        class="w-full resize-none rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-900 outline-none focus:border-indigo-500 focus:bg-white"
                                                    ></textarea>
                                                </div>
                                                <p x-show="forwardModal.error" x-text="forwardModal.error" class="rounded-lg border px-3 py-2 text-xs font-medium" style="background:#fef2f2;border-color:#fecaca;color:#b91c1c;"></p>
                                            </div>
                                            <div class="flex items-center justify-end gap-2 border-t border-slate-100 bg-slate-50 px-6 py-3.5">
                                                <button
                                                    type="button"
                                                    @click="forwardModal.open = false"
                                                    :disabled="busy"
                                                    class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-100"
                                                >
                                                    Cancel
                                                </button>
                                                <button
                                                    type="button"
                                                    @click="confirmForwardToPresident()"
                                                    :disabled="busy"
                                                    class="rounded-lg px-4 py-2 text-xs font-semibold text-white transition hover:opacity-90 disabled:opacity-60"
                                                    style="background:#4f46e5;"
                                                    x-text="busy ? 'Forwarding…' : 'Forward to President'"
                                                ></button>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </td>
                        </tr>
                    </tbody>
                @empty
                    <tbody>
                        <tr>
                            <td colspan="7" class="px-6 py-12 text-center text-sm text-slate-500">
                                No canvass requests found in this filter.
                            </td>
                        </tr>
                    </tbody>
                @endforelse
            </table>
        </div>

        {{-- Table Footer --}}
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-5 py-3.5 text-xs text-slate-500">
            <div>
                @if ($canvasses->total() > 0)
                    Showing <span class="font-semibold text-slate-800">{{ $canvasses->firstItem() }}</span> to <span class="font-semibold text-slate-800">{{ $canvasses->lastItem() }}</span> of <span class="font-semibold text-slate-800">{{ $canvasses->total() }}</span> records
                @else
                    Showing 0 records
                @endif
            </div>
            @if ($canvasses->hasPages())
                <div>{{ $canvasses->links() }}</div>
            @endif
        </div>
    </div>
</div>

@if (! $isPresidentPortal && $canAct)
    {{-- DIRECT APPROVAL BUDGET LIMIT MODAL --}}
    <div
        id="canvassBudgetLimitModal"
        onclick="if (event.target === this) { this.classList.add('hidden'); this.classList.remove('flex'); }"
        class="fixed inset-0 z-[10050] hidden items-center justify-center bg-black/50 p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="canvassBudgetLimitTitle"
    >
        <div
            class="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl"
            x-data="{
                thresholdTab: 'settings',
                initialLimit: {{ number_format((float) $risBudgetLimit, 2, '.', '') }},
                initialExcess: {{ number_format((float) ($risBudgetExcess ?? 0), 2, '.', '') }},
                limitDisplay: '{{ number_format($risBudgetLimit, 2, '.', ',') }}',
                excessDisplay: '{{ number_format($risBudgetExcess ?? 0, 2, '.', ',') }}',
                reasonText: '',
                reasonError: '',
                confirmMode: '',
                parseNum(v) {
                    const n = parseFloat(String(v || '').replace(/[^0-9.]/g, ''));
                    return isNaN(n) ? 0 : Math.max(0, Math.round(n * 100) / 100);
                },
                fmtLive(v) {
                    let clean = String(v || '').replace(/[^0-9.]/g, '');
                    const parts = clean.split('.');
                    const intPart = parts[0] ? parts[0].replace(/^0+(?=\d)/, '') : '';
                    const withCommas = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
                    if (parts.length > 1) {
                        return withCommas + '.' + parts.slice(1).join('').slice(0, 2);
                    }
                    return withCommas;
                },
                fmtBlur(v) {
                    const n = this.parseNum(v);
                    return n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                },
                peso(n) {
                    return '₱' + Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                },
                get limitNum() { return this.parseNum(this.limitDisplay); },
                get excessNum() { return this.parseNum(this.excessDisplay); },
                get ceilingNum() { return Math.round((this.limitNum + this.excessNum) * 100) / 100; },
                get hasChanges() {
                    return Math.abs(this.limitNum - this.initialLimit) >= 0.005
                        || Math.abs(this.excessNum - this.initialExcess) >= 0.005;
                },
                requestSaveThreshold() {
                    this.reasonError = '';
                    if (!this.hasChanges) {
                        this.confirmMode = 'nochange';
                        return;
                    }
                    if (String(this.reasonText || '').trim().length < 3) {
                        this.reasonError = 'Please enter a reason (at least 3 characters) before saving.';
                        this.$nextTick(() => this.$refs.reasonInput?.focus());
                        return;
                    }
                    this.confirmMode = 'save';
                },
                submitThresholdForm() {
                    this.confirmMode = '';
                    this.$refs.thresholdForm?.submit();
                },
                closeThresholdModal() {
                    this.confirmMode = '';
                    this.reasonError = '';
                    document.getElementById('canvassBudgetLimitModal')?.classList.add('hidden');
                    document.getElementById('canvassBudgetLimitModal')?.classList.remove('flex');
                }
            }"
        >
            <div class="border-b border-slate-100 px-6 pt-4 pb-3">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 id="canvassBudgetLimitTitle" class="text-base font-bold text-slate-900">Direct Approval Threshold</h3>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Configure direct-approval authority and review change history.
                        </p>
                    </div>
                    <button
                        type="button"
                        onclick="document.getElementById('canvassBudgetLimitModal')?.classList.add('hidden'); document.getElementById('canvassBudgetLimitModal')?.classList.remove('flex');"
                        class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                        aria-label="Close"
                    >
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>
                @php $thresholdLogsList = $thresholdLogs ?? collect(); @endphp
                <div class="mt-3 inline-flex items-center gap-1 rounded-xl border border-slate-200 bg-slate-50 p-1 text-xs font-semibold">
                    <button
                        type="button"
                        @click="thresholdTab = 'settings'"
                        class="rounded-lg px-3 py-1 transition"
                        :class="thresholdTab === 'settings' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                    >
                        Settings
                    </button>
                    <button
                        type="button"
                        @click="thresholdTab = 'history'"
                        class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1 transition"
                        :class="thresholdTab === 'history' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                    >
                        <span>Change History</span>
                        <span class="rounded-full bg-slate-200/80 px-1.5 py-0.5 text-[10px] font-bold text-slate-700">{{ $thresholdLogsList->count() }}</span>
                    </button>
                </div>
            </div>
            <form
                x-show="thresholdTab === 'settings'"
                x-ref="thresholdForm"
                method="POST"
                action="{{ route($portalPrefix.'.digital-signatures.sign-ris.budget-limit') }}"
                @submit.prevent="requestSaveThreshold()"
            >
                @csrf
                <input type="hidden" name="direct_approve_limit" :value="limitNum.toFixed(2)">
                <input type="hidden" name="direct_approve_excess_limit" :value="excessNum.toFixed(2)">
                <div class="space-y-3.5 px-6 py-4">
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label for="canvassDirectApproveLimitInput" class="mb-1.5 block text-xs font-semibold text-slate-700">
                                Direct-approval limit <span style="color:#dc2626;">*</span>
                            </label>
                            <div class="relative">
                                <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-sm font-bold text-slate-500">₱</span>
                                <input
                                    id="canvassDirectApproveLimitInput"
                                    type="text"
                                    inputmode="decimal"
                                    required
                                    x-model="limitDisplay"
                                    @input="limitDisplay = fmtLive($event.target.value)"
                                    @blur="limitDisplay = fmtBlur(limitDisplay)"
                                    placeholder="10,000.00"
                                    class="h-10 w-full rounded-xl border border-slate-200 bg-slate-50 pl-7 pr-3 text-sm font-semibold tabular-nums text-slate-900 outline-none focus:border-blue-500 focus:bg-white"
                                >
                            </div>
                        </div>

                        <div>
                            <label for="canvassDirectApproveExcessInput" class="mb-1.5 block text-xs font-semibold text-slate-700">
                                Excess buffer <span class="font-normal text-slate-400">(optional)</span>
                            </label>
                            <div class="relative">
                                <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-sm font-bold text-slate-500">₱</span>
                                <input
                                    id="canvassDirectApproveExcessInput"
                                    type="text"
                                    inputmode="decimal"
                                    x-model="excessDisplay"
                                    @input="excessDisplay = fmtLive($event.target.value)"
                                    @blur="excessDisplay = fmtBlur(excessDisplay)"
                                    placeholder="0.00"
                                    class="h-10 w-full rounded-xl border border-slate-200 bg-slate-50 pl-7 pr-3 text-sm font-semibold tabular-nums text-slate-900 outline-none focus:border-blue-500 focus:bg-white"
                                >
                            </div>
                        </div>
                    </div>

                    <div>
                        <label for="canvassThresholdReasonInput" class="mb-1.5 block text-xs font-semibold text-slate-700">
                            Reason for change <span style="color:#dc2626;">*</span>
                        </label>
                        <input
                            id="canvassThresholdReasonInput"
                            x-ref="reasonInput"
                            name="threshold_reason"
                            type="text"
                            maxlength="500"
                            x-model="reasonText"
                            @input="if (reasonError && String(reasonText || '').trim().length >= 3) reasonError = ''"
                            placeholder="e.g. Updated per school board memo"
                            class="h-10 w-full rounded-xl border bg-slate-50 px-3.5 text-xs text-slate-900 outline-none focus:border-blue-500 focus:bg-white"
                            :style="reasonError ? 'border-color:#dc2626;' : 'border-color:#e2e8f0;'"
                        >
                        <p x-show="reasonError" x-text="reasonError" class="mt-1 text-[11px] font-semibold" style="color:#dc2626;"></p>
                        <p x-show="!reasonError" class="mt-1 text-[11px] text-slate-400">Logged in Change History and sent to the President.</p>
                    </div>

                    <div class="space-y-1.5 rounded-xl border border-slate-200/80 bg-slate-50 px-3.5 py-2.5 text-[11px]">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-emerald-700" x-text="'≤ ' + peso(limitNum)"></span>
                            <span class="text-slate-600">Direct approval only</span>
                        </div>
                        <div x-show="excessNum > 0" class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-amber-700" x-text="peso(limitNum + 0.01) + ' – ' + peso(ceilingNum)"></span>
                            <span class="text-slate-600">Flexible (Direct approve or Forward)</span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-indigo-700" x-text="'> ' + peso(ceilingNum)"></span>
                            <span class="text-slate-600">Must forward to President</span>
                        </div>
                    </div>
                </div>
                <div class="flex items-center justify-end gap-2 border-t border-slate-100 bg-slate-50 px-6 py-3.5">
                    <button
                        type="button"
                        @click="closeThresholdModal()"
                        class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-100"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        @click="requestSaveThreshold()"
                        class="rounded-lg bg-[#0025cc] px-4 py-2 text-xs font-semibold text-white transition hover:bg-blue-800"
                    >
                        Save threshold
                    </button>
                </div>
            </form>

            {{-- Threshold Confirmation / No-Change Sub-Modal --}}
            <div
                x-cloak
                x-show="confirmMode !== ''"
                @click.self="confirmMode = ''"
                class="fixed inset-0 z-[290] flex items-center justify-center bg-slate-900/50 p-4"
            >
                <div class="w-full max-w-sm overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                    <template x-if="confirmMode === 'nochange'">
                        <div>
                            <div class="px-5 pt-5 pb-4">
                                <h4 class="text-sm font-bold text-slate-900">No changes detected</h4>
                                <p class="mt-1.5 text-xs leading-relaxed text-slate-600">
                                    The Direct Approval Threshold is still <span class="font-bold text-slate-900" x-text="peso(initialLimit)"></span>
                                    <span x-show="initialExcess > 0" x-text="' (+ ' + peso(initialExcess) + ' excess)'"></span>.
                                    No update is needed.
                                </p>
                            </div>
                            <div class="flex items-center justify-end gap-2 border-t border-slate-100 bg-slate-50 px-5 py-3">
                                <button
                                    type="button"
                                    @click="confirmMode = ''"
                                    class="rounded-lg border border-slate-300 bg-white px-3.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100"
                                >
                                    Keep editing
                                </button>
                                <button
                                    type="button"
                                    @click="closeThresholdModal()"
                                    class="rounded-lg bg-[#0025cc] px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-blue-800"
                                >
                                    Close
                                </button>
                            </div>
                        </div>
                    </template>
                    <template x-if="confirmMode === 'save'">
                        <div>
                            <div class="px-5 pt-5 pb-4">
                                <h4 class="text-sm font-bold text-slate-900">Confirm threshold update?</h4>
                                <p class="mt-1 text-xs text-slate-500">This change will be logged in Change History and sent to the President.</p>
                                <div class="mt-3 space-y-1.5 rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-xs">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-slate-500">Threshold</span>
                                        <span class="font-bold tabular-nums text-slate-900">
                                            <span x-text="peso(initialLimit)"></span>
                                            <span class="mx-1 text-slate-400">→</span>
                                            <span style="color:#0025cc;" x-text="peso(limitNum)"></span>
                                        </span>
                                    </div>
                                    <div x-show="Math.abs(excessNum - initialExcess) >= 0.005" class="flex items-center justify-between gap-2">
                                        <span class="text-slate-500">Excess buffer</span>
                                        <span class="font-bold tabular-nums text-slate-900">
                                            <span x-text="peso(initialExcess)"></span>
                                            <span class="mx-1 text-slate-400">→</span>
                                            <span style="color:#0025cc;" x-text="peso(excessNum)"></span>
                                        </span>
                                    </div>
                                    <div class="border-t border-slate-200/80 pt-1.5">
                                        <span class="block text-[10px] font-semibold uppercase tracking-wide text-slate-400">Reason</span>
                                        <p class="mt-0.5 text-xs text-slate-700" x-text="reasonText"></p>
                                    </div>
                                </div>
                            </div>
                            <div class="flex items-center justify-end gap-2 border-t border-slate-100 bg-slate-50 px-5 py-3">
                                <button
                                    type="button"
                                    @click="confirmMode = ''"
                                    class="rounded-lg border border-slate-300 bg-white px-3.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100"
                                >
                                    Back
                                </button>
                                <button
                                    type="button"
                                    @click="submitThresholdForm()"
                                    class="rounded-lg bg-[#0025cc] px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-blue-800"
                                >
                                    Confirm &amp; Save
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            {{-- Change History Audit Tab --}}
            <div x-show="thresholdTab === 'history'" x-cloak>
                <div class="max-h-80 overflow-y-auto px-6 py-4">
                    @if ($thresholdLogsList->isEmpty())
                        <div class="rounded-xl border border-dashed border-slate-200 bg-slate-50/70 px-4 py-8 text-center">
                            <p class="text-xs font-semibold text-slate-700">No threshold changes recorded yet</p>
                            <p class="mt-1 text-[11px] text-slate-500">Every future change to the direct-approval threshold will be logged here for audit oversight.</p>
                        </div>
                    @else
                        <div class="space-y-2.5">
                            @foreach ($thresholdLogsList as $tLog)
                                <div class="rounded-xl border border-slate-200 bg-slate-50/60 px-3.5 py-2.5 text-xs">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <span class="font-bold tabular-nums text-slate-900">
                                            ₱{{ number_format((float) $tLog->previous_limit, 2) }}
                                            <span class="mx-1 text-slate-400">→</span>
                                            <span style="color:#0025cc;">₱{{ number_format((float) $tLog->new_limit, 2) }}</span>
                                        </span>
                                        <span class="text-[10px] font-medium text-slate-500">
                                            {{ $tLog->created_at ? \Carbon\Carbon::parse($tLog->created_at)->format('M d, Y h:i A') : '—' }}
                                        </span>
                                    </div>
                                    @if ((float) $tLog->previous_excess !== (float) $tLog->new_excess)
                                        <p class="mt-0.5 text-[11px] tabular-nums text-slate-600">
                                            Excess: ₱{{ number_format((float) $tLog->previous_excess, 2) }} → ₱{{ number_format((float) $tLog->new_excess, 2) }}
                                        </p>
                                    @endif
                                    <p class="mt-1 text-[11px] text-slate-600">
                                        By <span class="font-semibold text-slate-800">{{ $tLog->changed_by_name ?: 'School Administrator' }}</span>
                                    </p>
                                    @if (! empty($tLog->reason))
                                        <p class="mt-1 rounded-lg border border-slate-200/80 bg-white px-2.5 py-1.5 text-[11px] text-slate-700">
                                            {{ $tLog->reason }}
                                        </p>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
                <div class="flex items-center justify-end border-t border-slate-100 bg-slate-50 px-6 py-3.5">
                    <button
                        type="button"
                        onclick="document.getElementById('canvassBudgetLimitModal')?.classList.add('hidden'); document.getElementById('canvassBudgetLimitModal')?.classList.remove('flex');"
                        class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-100"
                    >
                        Close
                    </button>
                </div>
            </div>
        </div>
    </div>
@endif

@push('scripts')
<script>
function canvassReviewCard(boot) {
    return {
        canvassId: boot.canvassId,
        displayNo: boot.displayNo,
        ownerName: boot.ownerName || 'Purchaser',
        adminName: boot.adminName || '',
        status: boot.status,
        submittedAt: boot.submittedAt,
        atpDate: boot.atpDate || '',
        reviewedDate: boot.reviewedDate || boot.atpDate || '',
        purpose: boot.purpose || '',
        purchaserSignature: boot.purchaserSignature || '',
        adminSignature: boot.adminSignature || '',
        linkedRisNumber: boot.linkedRisNumber || '',
        schoolAdminReviewerName: boot.schoolAdminReviewerName || 'School Administrator',
        schoolAdminReviewedAt: boot.schoolAdminReviewedAt || '',
        schoolAdminReviewNote: boot.schoolAdminReviewNote || '',
        isForwardedFromSchoolAdmin: Boolean(boot.isForwardedFromSchoolAdmin),
        canAct: Boolean(boot.canAct),
        isPresidentPortal: Boolean(boot.isPresidentPortal),
        budgetLimit: Number(boot.budgetLimit || 0),
        budgetExcess: Number(boot.budgetExcess || 0),
        estimatedLowestTotal: Number(boot.estimatedLowestTotal || 0),
        open: Boolean(boot.initiallyOpen),
        activeTab: 'review',
        sigPanelOpen: !boot.adminSignature,
        startReviewUrl: boot.startReviewUrl || '',
        approveItemBaseUrl: boot.approveItemBaseUrl || '',
        bulkApproveUrl: boot.bulkApproveUrl || '',
        bulkReturnUrl: boot.bulkReturnUrl || '',
        bulkRejectUrl: boot.bulkRejectUrl || '',
        forwardToPresidentUrl: boot.forwardToPresidentUrl || '',
        printUrl: boot.printUrl || '#',
        savedSignatures: boot.savedSignatures || [],
        attachments: boot.attachments || [],
        items: boot.items || [],
        activeItemIdx: 0,
        activeSupplierIdx: 0,
        offerViewMode: 'supplier',
        busy: false,
        feedbackMsg: '',
        feedbackOk: true,
        drawing: false,
        reasonModal: { open: false, type: 'return', scope: 'all', title: '', subtitle: '', itemLabel: '', itemQtyLabel: '', warning: '', confirmLabel: '', note: '', error: '', images: [] },
        approveModal: { open: false, step: 'confirm', all: false, title: '', subtitle: '', confirmLabel: '', summary: [], unselected: [], unselectedNote: '', error: '', grandTotal: 0, payloadItems: [] },
        forwardModal: { open: false, remarks: '', error: '', summary: [], payloadItems: [] },
        closeConfirmOpen: false,
        initialSnapshot: '',

        currentStateSnapshot() {
            return JSON.stringify({
                sig: this.adminSignature || '',
                items: (this.items || []).map(it => ({
                    id: it.id,
                    status: it.status,
                    offers: (it.offers || []).map(o => ({
                        id: o.id,
                        checked: Boolean(o.checked),
                        qty: String(o.approvedQty ?? ''),
                    })),
                })),
            });
        },

        hasUnsavedChanges() {
            if (!this.isReviewable() || !this.canAct) return false;
            return this.initialSnapshot !== '' && this.currentStateSnapshot() !== this.initialSnapshot;
        },

        requestCloseWorkspace() {
            if (this.hasUnsavedChanges()) {
                this.closeConfirmOpen = true;
                return;
            }
            this.open = false;
        },

        restoreFromSnapshot() {
            if (!this.initialSnapshot) return;
            try {
                const snap = JSON.parse(this.initialSnapshot);
                this.adminSignature = snap.sig || '';
                const byItemId = {};
                (snap.items || []).forEach(si => { byItemId[si.id] = si; });
                (this.items || []).forEach(it => {
                    const si = byItemId[it.id];
                    if (!si) return;
                    it.status = si.status;
                    const byOfferId = {};
                    (si.offers || []).forEach(so => { byOfferId[so.id] = so; });
                    (it.offers || []).forEach(o => {
                        const so = byOfferId[o.id];
                        if (!so) return;
                        o.checked = Boolean(so.checked);
                        o.approvedQty = String(so.qty ?? '');
                    });
                });
                this.activeTab = 'review';
                this.activeItemIdx = 0;
                this.feedbackMsg = '';
            } catch (e) {}
        },

        confirmCloseWorkspace() {
            this.restoreFromSnapshot();
            this.closeConfirmOpen = false;
            this.open = false;
        },

        init() {
            this.initialSnapshot = this.currentStateSnapshot();
            if (this.open) {
                this.ensureReviewStarted();
                this.$nextTick(() => {
                    if (this.sigPanelOpen && this.adminSignature) this.drawSigImage(this.adminSignature);
                });
            }
        },

        openWorkspace() {
            this.initialSnapshot = this.currentStateSnapshot();
            this.open = true;
            this.ensureReviewStarted();
            this.$nextTick(() => {
                if (this.sigPanelOpen && this.adminSignature) this.drawSigImage(this.adminSignature);
            });
        },

        toggleSigPanel() {
            this.sigPanelOpen = !this.sigPanelOpen;
            if (this.sigPanelOpen && this.adminSignature) {
                this.$nextTick(() => this.drawSigImage(this.adminSignature));
            }
        },

        async ensureReviewStarted() {
            if (!this.canAct || this.status !== 'Awaiting for review' || !this.startReviewUrl) return;
            try {
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const res = await fetch(this.startReviewUrl, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (res.ok) {
                    this.status = 'Reviewing - Awaiting for approval';
                }
            } catch (e) {}
        },

        currentItem() {
            return this.items[this.activeItemIdx] || null;
        },

        displayedOffers(item) {
            const offers = (item && Array.isArray(item.offers)) ? item.offers : [];
            if (this.offerViewMode !== 'supplier') {
                return offers.map((offer) => ({
                    offer,
                    showSupplierCell: true,
                    rowSpan: 1,
                    isGroupStart: false,
                }));
            }

            const groups = [];
            const byKey = new Map();
            offers.forEach((offer) => {
                const key = Number(offer.supplierId || 0) > 0
                    ? ('id:' + Number(offer.supplierId))
                    : String(offer.supplier || '').trim().toLowerCase();
                if (!byKey.has(key)) {
                    const group = { offers: [] };
                    byKey.set(key, group);
                    groups.push(group);
                }
                byKey.get(key).offers.push(offer);
            });

            const rows = [];
            groups.forEach((group, groupIdx) => {
                group.offers.forEach((offer, idx) => {
                    rows.push({
                        offer,
                        showSupplierCell: idx === 0,
                        rowSpan: group.offers.length,
                        isGroupStart: idx === 0 && groupIdx > 0,
                    });
                });
            });
            return rows;
        },

        isReviewable() {
            if (this.isPresidentPortal) {
                return this.status === 'Forwarded to President' && !this.linkedRisNumber;
            }
            return this.status === 'Awaiting for review' || this.status === 'Reviewing - Awaiting for approval';
        },

        selectedOffersTotal() {
            let sum = 0;
            (this.items || []).forEach(it => {
                (it.offers || []).forEach(o => {
                    if (o.checked && (parseInt(o.approvedQty, 10) || 0) > 0) {
                        const price = Number(o.unitCost ?? o.unit_price ?? 0);
                        sum += (parseInt(o.approvedQty, 10) || 0) * price;
                    }
                });
            });
            return Math.round(sum * 100) / 100;
        },

        budgetCeiling() {
            return Math.round((Number(this.budgetLimit || 0) + Number(this.budgetExcess || 0)) * 100) / 100;
        },

        effectiveBudgetTotal() {
            return Math.max(Number(this.estimatedLowestTotal || 0), this.selectedOffersTotal());
        },

        exceedsBudget() {
            return this.effectiveBudgetTotal() > (this.budgetCeiling() + 0.0001);
        },

        isWithinExcess() {
            if (this.isPresidentPortal || !this.canAct || !this.isReviewable()) return false;
            const excess = Number(this.budgetExcess || 0);
            if (excess <= 0) return false;
            const total = this.effectiveBudgetTotal();
            const base = Number(this.budgetLimit || 0);
            return total > (base + 0.0001) && total <= (this.budgetCeiling() + 0.0001);
        },

        excessOverBase() {
            return Math.max(0, Math.round((this.effectiveBudgetTotal() - Number(this.budgetLimit || 0)) * 100) / 100);
        },

        isLockedForPresident() {
            return !this.isPresidentPortal && this.canAct && this.isReviewable() && this.exceedsBudget();
        },

        canForwardToPresident() {
            return !this.isPresidentPortal
                && this.canAct
                && this.isReviewable()
                && Boolean(this.forwardToPresidentUrl)
                && (this.isLockedForPresident() || this.isWithinExcess());
        },

        showSignerOnDocuments() {
            const st = String(this.status || '');
            if (!this.isReviewable() && st !== 'Rejected' && st !== 'Returned' && st !== 'Returned for Revision' && st !== 'Forwarded to President') {
                return Boolean(this.adminSignature || this.adminName);
            }
            return this.canAct && this.isReviewable() && !this.isLockedForPresident() && Boolean(this.adminSignature);
        },

        openForwardPresidentModal() {
            const ready = this.readyPendingItems();
            if (ready.length === 0) {
                if (!this.open) {
                    this.openWorkspace();
                }
                this.feedbackOk = false;
                this.feedbackMsg = 'Please select your chosen supplier option(s) and enter a justification before forwarding to the President.';
                return;
            }
            const summary = [];
            const payloadItems = [];
            ready.forEach(it => {
                const checkedOffers = (it.offers || []).filter(o => o.checked && (parseInt(o.approvedQty, 10) || 0) > 0);
                const allocs = checkedOffers.map(o => ({
                    offer_id: o.id,
                    approved_offer_units: parseInt(o.approvedQty, 10) || 1,
                }));
                const total = checkedOffers.reduce((s, o) => s + this.offerAmount(o), 0);
                const supNames = [...new Set(checkedOffers.map(o => o.supplier))];
                summary.push({
                    itemId: it.id,
                    name: it.name,
                    detail: `${this.itemAllocatedUnits(it)} ${it.uom} · ${supNames.join(', ')}`,
                    total,
                    nonLowestJustification: it.nonLowestJustification || '',
                });
                payloadItems.push({ item_id: it.id, allocations: allocs });
            });
            this.forwardModal = {
                open: true,
                remarks: '',
                error: '',
                summary,
                payloadItems,
            };
        },

        async confirmForwardToPresident() {
            if (this.busy || !this.forwardToPresidentUrl) return;
            this.forwardModal.error = '';

            const justificationByItem = {};
            for (const row of (this.forwardModal.summary || [])) {
                const reason = String(row.nonLowestJustification || '').trim();
                if (reason.length < 5) {
                    this.forwardModal.error = `${row.name}: Please enter a justification (at least 5 characters) explaining why you chose this option.`;
                    return;
                }
                justificationByItem[row.itemId] = reason;
            }

            const itemsPayload = (this.forwardModal.payloadItems || []).map(p => ({
                ...p,
                non_lowest_justification: justificationByItem[p.item_id] || '',
            }));

            this.busy = true;
            try {
                const res = await fetch(this.forwardToPresidentUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                    body: JSON.stringify({
                        remarks: (this.forwardModal.remarks || '').trim(),
                        selected_total: this.selectedOffersTotal(),
                        items: itemsPayload,
                    }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.ok) {
                    this.forwardModal.error = data.message || 'Could not forward canvass to the President.';
                    return;
                }
                this.forwardModal.open = false;
                if (data.redirect_url) {
                    window.location.href = data.redirect_url;
                } else {
                    window.location.reload();
                }
            } catch (e) {
                this.forwardModal.error = 'Network error while forwarding to the President.';
            } finally {
                this.busy = false;
            }
        },

        pendingItems() {
            return this.items.filter(it => it.status !== 'Approved' && it.status !== 'Rejected');
        },

        readyPendingItems() {
            return this.pendingItems().filter(it => this.itemAllocationReady(it));
        },

        approvedCount() {
            return this.items.filter(it => it.status === 'Approved').length;
        },

        rejectedCount() {
            return this.items.filter(it => it.status === 'Rejected').length;
        },

        shortStatus() {
            if (this.status === 'Awaiting for review') return 'Pending';
            if (this.status === 'Converted to RIS') return 'Approved';
            if (this.status === 'Forwarded to President') return 'Forwarded';
            const parts = String(this.status || '').split(' - ');
            return parts[0] || this.status;
        },

        statusSubtext() {
            if (this.status === 'Converted to RIS') return 'Converted to RIS';
            if (this.status === 'Forwarded to President') {
                return this.isPresidentPortal ? 'Approved by School Admin · Needs your approval' : 'To President for approval';
            }
            if (this.status === 'Reviewing - Awaiting for approval') {
                return this.isLockedForPresident() ? '' : 'Awaiting for your approval';
            }
            const parts = String(this.status || '').split(' - ');
            return parts.length > 1 ? parts.slice(1).join(' - ') : '';
        },

        statusBadgeStyle() {
            if (this.status === 'Approved' || this.status === 'Approved - by School Administrator' || this.status === 'Approved - by the President' || this.status === 'Converted to RIS') return 'background:#ecfdf5;border-color:#a7f3d0;color:#047857;';
            if (this.status === 'Reviewed - Awaiting for Approval' || this.status === 'Reviewing - Awaiting for approval') return 'background:#eff6ff;border-color:#bfdbfe;color:#1d4ed8;';
            if (this.status === 'Forwarded to President') return 'background:#eef2ff;border-color:#c7d2fe;color:#4338ca;';
            if (this.status === 'Rejected') return 'background:#fef2f2;border-color:#fecaca;color:#dc2626;';
            if (this.status === 'Awaiting for review') return 'background:#fffbeb;border-color:#fde68a;color:#b45309;';
            if (this.status === 'Returned') return 'background:#fff7ed;border-color:#fed7aa;color:#c2410c;';
            return 'background:#f1f5f9;border-color:#cbd5e1;color:#475569;';
        },

        statusDotColor() {
            if (this.status === 'Approved' || this.status === 'Approved - by School Administrator' || this.status === 'Approved - by the President' || this.status === 'Converted to RIS') return '#047857';
            if (this.status === 'Reviewed - Awaiting for Approval' || this.status === 'Reviewing - Awaiting for approval') return '#1d4ed8';
            if (this.status === 'Forwarded to President') return '#4338ca';
            if (this.status === 'Rejected') return '#dc2626';
            if (this.status === 'Awaiting for review') return '#b45309';
            if (this.status === 'Returned') return '#c2410c';
            return '#475569';
        },

        itemAllocationFull(item) {
            if (!item) return false;
            return (this.itemAllocatedUnits(item) + 0.0001) >= Number(item.qty || 1);
        },

        itemHasEmptyCheckedOffer(item) {
            if (!item || !item.offers) return false;
            return item.offers.some(o => o.checked && (parseInt(o.approvedQty, 10) || 0) <= 0);
        },

        itemAllocationReady(item) {
            if (!item) return false;
            const alloc = this.itemAllocatedUnits(item);
            const req = Number(item.qty || 1);
            if (alloc <= 0) return false;
            if (this.itemHasEmptyCheckedOffer(item)) return false;
            const checkedPacks = (item.offers || [])
                .filter(o => o.checked && (parseInt(o.approvedQty, 10) || 0) > 0)
                .map(o => Math.max(0.01, Number(o.pack || 1)));
            const minPack = checkedPacks.length ? Math.min(...checkedPacks) : 1;
            const exceeds = minPack > 1
                ? (alloc - minPack) >= (req - 0.0001)
                : alloc > (req + 0.0001);
            if (exceeds) return false;
            return true;
        },

        totalRequestedQty() {
            return (this.items || []).reduce((sum, it) => sum + Math.max(0, parseInt(it.qty, 10) || 0), 0);
        },

        allocationStatusNote(item) {
            if (!item) return '';
            const alloc = this.itemAllocatedUnits(item);
            const req = Number(item.qty || 1);
            const uom = item.uom || 'unit';
            if (alloc <= 0) {
                return `(Select offer(s) to approve up to ${req} ${uom})`;
            }
            if (this.itemHasEmptyCheckedOffer(item)) {
                return '(Enter qty ≥ 1 for all checked rows)';
            }
            if (alloc + 0.0001 < req) {
                const diff = Math.round((req - alloc) * 100) / 100;
                return `(Partial approval · ${diff} ${uom} below requested)`;
            }
            if (alloc > req + 0.0001) {
                const over = Math.round((alloc - req) * 100) / 100;
                return `(+${over} ${uom} over requested)`;
            }
            return '(Full requested quantity)';
        },

        allocationBadgeText(item) {
            if (!item) return '';
            const alloc = this.itemAllocatedUnits(item);
            const req = Number(item.qty || 1);
            const uom = item.uom || 'unit';
            return `Allocated: ${alloc} / ${req} ${uom} ${this.allocationStatusNote(item)}`;
        },

        isLowestOffer(item, offer) {
            if (!item || !offer || !item.offers || !item.offers.length) return false;
            const validOffers = item.offers.filter(o => !o.blacklisted && Number(o.unitCost || 0) > 0);
            if (!validOffers.length) return false;
            const effCost = o => Number(o.unitCost || 0) / Math.max(0.01, Number(o.pack || 1));
            const minEff = Math.min(...validOffers.map(effCost));
            return Math.abs(effCost(offer) - minEff) < 0.0001;
        },

        stepOfferQty(item, offer, delta) {
            if (!offer.checked) return;
            const cur = parseInt(offer.approvedQty, 10) || 0;
            const maxUnits = this.maxOfferUnits(item, offer);
            const next = Math.min(maxUnits, Math.max(1, cur + delta));
            offer.approvedQty = String(next);
            this.onQtyInput(item, offer);
        },

        allocationBadgeStyle(item) {
            if (!item) return 'background:#ffffff;border-color:#e2e8f0;color:#475569;';
            const alloc = this.itemAllocatedUnits(item);
            const req = Number(item.qty || 1);
            if (alloc <= 0) return 'background:#ffffff;border-color:#e2e8f0;color:#475569;';
            if (this.itemHasEmptyCheckedOffer(item)) return 'background:#fffbeb;border-color:#fcd34d;color:#b45309;';
            if (alloc > req + 0.0001) return 'background:#fff7ed;border-color:#fdba74;color:#c2410c;';
            if (alloc + 0.0001 < req) return 'background:#eff6ff;border-color:#bfdbfe;color:#1d4ed8;';
            return 'background:#f0fdf4;border-color:#bbf7d0;color:#15803d;';
        },

        formatPeso(val) {
            const n = Number(val || 0);
            return '₱' + n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        },

        packLabel(offer, item) {
            const p = Number(offer.pack || 1);
            const pStr = Number.isInteger(p) ? String(p) : p.toFixed(2);
            return `${pStr} ${item.uom} per ${offer.unit}`;
        },

        isOfferCheckboxDisabled(item, offer) {
            if (!this.canAct || !this.isReviewable() || !item) return true;
            if (item.status === 'Approved' || item.status === 'Rejected') return true;
            if (!offer.checked && this.itemAllocationFull(item)) return true;
            return false;
        },

        maxOfferUnits(item, offer) {
            if (!item || !offer) return 1;
            const otherAllocated = item.offers.reduce((sum, o) => {
                if (o.id === offer.id || !o.checked) return sum;
                const q = Math.max(0, parseInt(o.approvedQty, 10) || 0);
                return sum + (q * Number(o.pack || 1));
            }, 0);
            const remaining = Math.max(0, Number(item.qty || 1) - otherAllocated);
            const pack = Math.max(0.01, Number(offer.pack || 1));
            return Math.max(1, Math.ceil(remaining / pack));
        },

        onQtyInput(item, offer) {
            if (!offer.checked) return;
            if (offer.approvedQty === '' || offer.approvedQty === null) return;
            const raw = parseInt(offer.approvedQty, 10);
            if (isNaN(raw)) return;
            const maxUnits = this.maxOfferUnits(item, offer);
            if (raw > maxUnits) {
                offer.approvedQty = String(maxUnits);
            } else if (raw < 1) {
                offer.approvedQty = '1';
            }
            if (this.itemAllocationFull(item)) {
                item.offers.forEach(o => {
                    if (o.id !== offer.id && o.checked && (parseInt(o.approvedQty, 10) || 0) <= 0) {
                        o.checked = false;
                        o.approvedQty = '';
                    }
                });
            }
        },

        onToggleOffer(item, offer, isChecked) {
            if (isChecked && this.itemAllocationFull(item) && !offer.checked) {
                return;
            }
            offer.checked = Boolean(isChecked);
            if (!offer.checked) {
                offer.approvedQty = '';
            } else if ((parseInt(offer.approvedQty, 10) || 0) < 1 && !this.itemAllocationFull(item)) {
                offer.approvedQty = '1';
            }
        },

        offerAmount(offer) {
            if (!offer.checked) return 0;
            const qty = Math.max(0, parseInt(offer.approvedQty, 10) || 0);
            return qty * Number(offer.unitCost || 0);
        },

        itemAllocatedUnits(item) {
            return item.offers.reduce((sum, o) => {
                if (!o.checked) return sum;
                const qty = Math.max(0, parseInt(o.approvedQty, 10) || 0);
                return sum + (qty * Number(o.pack || 1));
            }, 0);
        },

        itemEstimatedTotal(item) {
            return item.offers.reduce((sum, o) => sum + this.offerAmount(o), 0);
        },

        supplierAtpPages() {
            const map = new Map();
            let hasAnySelected = false;
            this.items.forEach(item => {
                if (item.status === 'Rejected') return;
                item.offers.forEach(o => {
                    const supName = String(o.supplier || '').trim();
                    const payMethod = String(o.paymentMethod || 'direct_payment').trim().toLowerCase() || 'direct_payment';
                    const baseKey = Number(o.supplierId || 0) > 0
                        ? ('id:' + Number(o.supplierId))
                        : (supName ? supName.toLowerCase() : ('id:' + o.supplierId));
                    const key = baseKey + '|' + payMethod;
                    if (!map.has(key)) {
                        map.set(key, {
                            supplierKey: key,
                            supplierId: o.supplierId,
                            supplierName: supName || 'Supplier',
                            paymentMethod: payMethod,
                            paymentMethodLabel: o.paymentMethodLabel || 'Direct Payment',
                            payeeIsPurchaser: Boolean(o.payeeIsPurchaser),
                            payee: Boolean(o.payeeIsPurchaser) ? this.ownerName : (supName || 'Supplier'),
                            lines: [],
                            totalAmount: 0,
                        });
                    }
                    if (o.checked) {
                        hasAnySelected = true;
                        const qty = Math.max(0, parseInt(o.approvedQty, 10) || 0);
                        const amt = qty * Number(o.unitCost || 0);
                        const group = map.get(key);
                        const brandText = String(o.brand || '').trim();
                        const descText = brandText && brandText !== '—' ? `${item.name} (${brandText})` : item.name;
                        group.lines.push({
                            qty: qty,
                            unit: o.unit || item.uom || 'pcs',
                            description: descText,
                            itemName: item.name,
                            requested: `${item.qty} ${item.uom}`,
                            brand: o.brand,
                            approvedQtyLabel: qty > 0 ? `${qty} ${o.unit}` : 'Quantity required',
                            unitCost: Number(o.unitCost || 0),
                            amount: amt,
                            statusLabel: item.status === 'Approved' ? 'Approved' : (qty > 0 ? 'Pending approval' : 'Quantity required'),
                        });
                        group.totalAmount += amt;
                    }
                });
            });
            let pages = Array.from(map.values());
            if (hasAnySelected) {
                pages = pages.filter(p => p.lines.length > 0);
            }
            if (this.activeSupplierIdx >= pages.length) {
                this.activeSupplierIdx = Math.max(0, pages.length - 1);
            }
            return pages;
        },

        activeSupplierPage() {
            const pages = this.supplierAtpPages();
            return pages[this.activeSupplierIdx] || { supplierName: '—', lines: [], totalAmount: 0 };
        },

        risPreviewRows() {
            const rawRows = [];
            (this.items || []).forEach(item => {
                if (item.status === 'Rejected') return;
                const itemName = String(item.name || '').trim();
                const nameKey = itemName.toLowerCase();
                const reqQty = Number(item.qty || 0);
                const selectedOffers = (item.offers || []).filter(o => o.checked);
                if (selectedOffers.length === 0) {
                    rawRows.push({
                        itemName,
                        nameKey,
                        brandLabel: '',
                        unit: item.uom || 'pcs',
                        supplierRaw: '',
                        supplierBase: '',
                        supplierKey: '',
                        requestedQty: reqQty,
                        issuedQty: 0,
                        unitCost: null,
                        amount: null,
                    });
                    return;
                }
                const totalIssued = selectedOffers.reduce((sum, o) => {
                    const q = Math.max(0, parseInt(o.approvedQty, 10) || 0);
                    return sum + (q * Number(o.pack || 1));
                }, 0);
                const groupedBySup = new Map();
                selectedOffers.forEach(o => {
                    const supKey = Number(o.supplierId || 0) > 0
                        ? ('id:' + Number(o.supplierId))
                        : String(o.supplier || '').trim().toLowerCase();
                    if (!groupedBySup.has(supKey)) groupedBySup.set(supKey, []);
                    groupedBySup.get(supKey).push(o);
                });
                const orderedOffers = [];
                groupedBySup.forEach(list => list.forEach(o => orderedOffers.push(o)));
                orderedOffers.forEach(o => {
                    const q = Math.max(0, parseInt(o.approvedQty, 10) || 0);
                    const brandBase = String(o.brand || '').trim();
                    const brandLabel = (brandBase && brandBase !== '—')
                        ? (q > 1 ? `${brandBase} ×${q}` : brandBase)
                        : (q > 1 ? `×${q}` : '');
                    const supRaw = String(o.supplier || '').trim();
                    const supKey = Number(o.supplierId || 0) > 0
                        ? ('id:' + Number(o.supplierId))
                        : supRaw.toLowerCase();
                    const unitCost = Number(o.unitCost || 0);
                    const amount = q * unitCost;
                    rawRows.push({
                        itemName,
                        nameKey,
                        brandLabel,
                        unit: o.unit || item.uom || 'pcs',
                        supplierRaw: supRaw,
                        supplierBase: supRaw,
                        supplierKey: supKey,
                        requestedQty: reqQty,
                        issuedQty: totalIssued,
                        unitCost,
                        amount,
                    });
                });
            });

            const fmtNum = (val) => {
                const n = Number(val || 0);
                return Math.abs(n - Math.round(n)) < 0.0001
                    ? String(Math.round(n))
                    : n.toFixed(2).replace(/\.?0+$/, '');
            };

            return rawRows.map((row, idx) => {
                const prev = idx > 0 ? rawRows[idx - 1] : null;
                const sameItem = row.nameKey !== '' && prev && prev.nameKey === row.nameKey;
                const sameSupplier = sameItem && row.supplierKey !== '' && prev && prev.supplierKey === row.supplierKey;

                let itemSpan = 1;
                if (row.nameKey !== '' && !sameItem) {
                    for (let i = idx + 1; i < rawRows.length; i++) {
                        if (rawRows[i].nameKey !== row.nameKey) break;
                        itemSpan++;
                    }
                }

                let supplierSpan = 1;
                if (row.supplierKey !== '' && !sameSupplier) {
                    for (let i = idx + 1; i < rawRows.length; i++) {
                        if (rawRows[i].nameKey !== row.nameKey || rawRows[i].supplierKey !== row.supplierKey) break;
                        supplierSpan++;
                    }
                }

                const supplierDisplay = supplierSpan > 1 && row.supplierBase ? row.supplierBase : row.supplierRaw;

                return {
                    itemName: row.itemName,
                    brandLabel: row.brandLabel,
                    unit: row.unit,
                    supplierDisplay,
                    requestedDisplay: fmtNum(row.requestedQty),
                    issuedDisplay: fmtNum(row.issuedQty),
                    unitCostDisplay: row.unitCost !== null ? this.formatPeso(row.unitCost) : '',
                    amount: row.amount,
                    amountDisplay: row.amount !== null ? this.formatPeso(row.amount) : '',
                    sameItem: Boolean(sameItem),
                    sameSupplier: Boolean(sameSupplier),
                    itemSpan,
                    supplierSpan,
                };
            });
        },

        risPreviewGrandTotal() {
            return (this.risPreviewRows() || []).reduce((sum, r) => sum + (Number(r.amount) || 0), 0);
        },

        // Signature canvas
        sigPos(e) {
            const c = this.$refs.adminSigCanvas;
            const r = c.getBoundingClientRect();
            return { x: (e.clientX - r.left) * (c.width / r.width), y: (e.clientY - r.top) * (c.height / r.height) };
        },
        startSig(e) {
            const c = this.$refs.adminSigCanvas;
            if (!c) return;
            c.setPointerCapture(e.pointerId);
            const ctx = c.getContext('2d');
            const p = this.sigPos(e);
            ctx.lineWidth = 2.2;
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            ctx.strokeStyle = '#0f172a';
            ctx.beginPath();
            ctx.moveTo(p.x, p.y);
            this.drawing = true;
        },
        moveSig(e) {
            if (!this.drawing) return;
            const ctx = this.$refs.adminSigCanvas.getContext('2d');
            const p = this.sigPos(e);
            ctx.lineTo(p.x, p.y);
            ctx.stroke();
        },
        trimCanvasDataUrl(c, pad = 10) {
            if (!c || !c.width || !c.height) return '';
            try {
                const ctx = c.getContext('2d', { willReadFrequently: true });
                const { data } = ctx.getImageData(0, 0, c.width, c.height);
                let minX = c.width, minY = c.height, maxX = -1, maxY = -1;
                for (let y = 0; y < c.height; y++) {
                    for (let x = 0; x < c.width; x++) {
                        if (data[(y * c.width + x) * 4 + 3] > 8) {
                            if (x < minX) minX = x;
                            if (y < minY) minY = y;
                            if (x > maxX) maxX = x;
                            if (y > maxY) maxY = y;
                        }
                    }
                }
                if (maxX < 0) return '';
                minX = Math.max(0, minX - pad);
                minY = Math.max(0, minY - pad);
                maxX = Math.min(c.width - 1, maxX + pad);
                maxY = Math.min(c.height - 1, maxY + pad);
                const out = document.createElement('canvas');
                out.width = maxX - minX + 1;
                out.height = maxY - minY + 1;
                out.getContext('2d').drawImage(c, minX, minY, out.width, out.height, 0, 0, out.width, out.height);
                return out.toDataURL('image/png');
            } catch (e) {
                return c.toDataURL('image/png');
            }
        },
        endSig() {
            if (!this.drawing) return;
            this.drawing = false;
            this.adminSignature = this.trimCanvasDataUrl(this.$refs.adminSigCanvas) || this.$refs.adminSigCanvas.toDataURL('image/png');
        },
        clearSig() {
            const c = this.$refs.adminSigCanvas;
            if (c) c.getContext('2d').clearRect(0, 0, c.width, c.height);
            this.adminSignature = '';
        },
        drawSigImage(url) {
            const c = this.$refs.adminSigCanvas;
            if (!c || !url) return;
            const ctx = c.getContext('2d');
            const img = new Image();
            img.onload = () => {
                ctx.clearRect(0, 0, c.width, c.height);
                const ratio = Math.min((c.width - 20) / img.width, (c.height - 20) / img.height, 1);
                const w = img.width * ratio;
                const h = img.height * ratio;
                ctx.drawImage(img, (c.width - w) / 2, (c.height - h) / 2, w, h);
            };
            img.src = url;
        },
        applySavedSig(url) {
            this.adminSignature = url;
            this.drawSigImage(url);
        },
        async loadSigFile(event) {
            const file = event.target.files?.[0];
            if (!file) return;
            if (window.PrismSignatureImage && typeof window.PrismSignatureImage.fromFile === 'function') {
                try {
                    const cleaned = await window.PrismSignatureImage.fromFile(file);
                    if (cleaned) {
                        this.adminSignature = cleaned;
                        this.drawSigImage(cleaned);
                        return;
                    }
                } catch (e) {
                    // Fallback to raw FileReader + server-side GD normalization if paper check rejects
                }
            }
            const reader = new FileReader();
            reader.onload = () => {
                if (typeof reader.result === 'string') {
                    this.adminSignature = reader.result;
                    this.drawSigImage(reader.result);
                }
            };
            reader.readAsDataURL(file);
        },

        openFinalizeApproveModal() {
            this.feedbackMsg = '';
            if (!this.adminSignature) {
                this.sigPanelOpen = true;
                this.feedbackOk = false;
                this.feedbackMsg = this.isPresidentPortal
                    ? 'Please draw or attach your President signature first.'
                    : 'Please draw or attach your School Admin signature first.';
                return;
            }

            const pending = this.pendingItems();
            const ready = this.readyPendingItems();
            if (!ready.length) {
                this.feedbackOk = false;
                this.feedbackMsg = 'Select at least one supplier offer and enter an approved quantity (>= 1) on at least one item before approving.';
                return;
            }

            for (const it of pending) {
                if (this.itemHasEmptyCheckedOffer(it)) {
                    const idx = this.items.findIndex(x => x.id === it.id);
                    if (idx >= 0) this.activeItemIdx = idx;
                    this.feedbackOk = false;
                    this.feedbackMsg = `Item ${idx + 1} (${it.name}) has a checked supplier offer with 0/empty quantity. Enter an approved quantity (>= 1) or uncheck it before finalizing.`;
                    return;
                }
            }

            const summary = [];
            const unselected = [];
            const payloadItems = [];
            let grandTotal = 0;

            for (const it of pending) {
                const idx = this.items.findIndex(x => x.id === it.id);
                if (this.itemAllocationReady(it)) {
                    const checkedOffers = it.offers.filter(o => o.checked && parseInt(o.approvedQty, 10) > 0);
                    const allocs = checkedOffers.map(o => ({ offer_id: o.id, qty: parseInt(o.approvedQty, 10) }));
                    const total = this.itemEstimatedTotal(it);
                    grandTotal += total;
                    const allocUnits = this.itemAllocatedUnits(it);
                    const qtySummary = allocUnits + 0.0001 < Number(it.qty || 1)
                        ? `${allocUnits} of ${it.qty} ${it.uom} (partial)`
                        : `${allocUnits} ${it.uom}`;
                    const supNames = [...new Set(checkedOffers.map(o => o.supplier))];
                    const needsJustification = !this.isPresidentPortal || (it.offers.length > 1 && checkedOffers.some(o => !o.isLowest));
                    summary.push({
                        itemId: it.id,
                        name: `Item ${idx + 1}: ${it.name}`,
                        detail: `${qtySummary} · ${supNames.join(', ')}`,
                        total,
                        needsJustification,
                        nonLowestJustification: it.nonLowestJustification || '',
                    });
                    payloadItems.push({ item_id: it.id, allocations: allocs });
                } else {
                    unselected.push({
                        itemId: it.id,
                        itemIdx: idx,
                        name: `Item ${idx + 1}: ${it.name} (${it.qty} ${it.uom})`,
                    });
                }
            }

            const allSelected = unselected.length === 0;
            const itemWord = summary.length === 1 ? 'item' : 'items';
            const scopePhrase = allSelected
                ? `${summary.length} ${itemWord}`
                : `${summary.length} of ${pending.length} ${pending.length === 1 ? 'item' : 'items'}`;
            this.approveModal = {
                open: true,
                step: allSelected ? 'confirm' : 'warn',
                all: allSelected,
                title: this.isPresidentPortal ? 'Confirm Presidential Approval' : 'Confirm Direct Approval',
                subtitle: this.isPresidentPortal
                    ? `Approves ${scopePhrase} as President and forwards RIS, ATP & RFC to Accounting.`
                    : `Approves ${scopePhrase} within threshold and forwards RIS, ATP & RFC to Accounting.`,
                confirmLabel: this.isPresidentPortal ? 'Approve' : 'Approve Directly',
                summary,
                unselected,
                unselectedNote: '',
                error: '',
                grandTotal,
                payloadItems,
            };
        },

        jumpToUnreviewedItem(idx) {
            this.approveModal.open = false;
            if (typeof idx === 'number' && idx >= 0 && idx < this.items.length) {
                this.activeItemIdx = idx;
            }
        },

        async confirmBulkApprove() {
            if (this.busy || !this.bulkApproveUrl) return;
            this.approveModal.error = '';

            const justificationByItem = {};
            for (const row of (this.approveModal.summary || [])) {
                if (row.needsJustification) {
                    const reason = String(row.nonLowestJustification || '').trim();
                    if (reason.length < 5) {
                        this.approveModal.error = this.isPresidentPortal
                            ? `${row.name}: Please enter a justification (at least 5 characters) for selecting a non-lowest-priced supplier.`
                            : `${row.name}: Please enter a justification (at least 5 characters) explaining why you chose this option.`;
                        return;
                    }
                    justificationByItem[row.itemId] = reason;
                }
            }

            const itemsPayload = (this.approveModal.payloadItems || []).map(p => ({
                ...p,
                non_lowest_justification: justificationByItem[p.item_id] || '',
            }));

            this.busy = true;
            this.feedbackMsg = '';
            try {
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const res = await fetch(this.bulkApproveUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({
                        admin_signature: this.adminSignature,
                        items: itemsPayload,
                        reject_unselected: true,
                        unselected_note: String(this.approveModal.unselectedNote || '').trim(),
                    }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.ok) {
                    this.approveModal.open = false;
                    this.feedbackOk = false;
                    this.feedbackMsg = data.message || 'Could not approve items.';
                    return;
                }
                const approvedSet = new Set((data.approved_item_ids || []).map(Number));
                const rejectedSet = new Set((data.rejected_item_ids || []).map(Number));
                const rejNote = String(this.approveModal.unselectedNote || '').trim() || 'Not selected during School Administrator approval.';
                this.items.forEach(it => {
                    if (approvedSet.has(Number(it.id))) {
                        it.status = 'Approved';
                        if (justificationByItem[it.id]) {
                            it.nonLowestJustification = justificationByItem[it.id];
                        }
                    }
                    if (rejectedSet.has(Number(it.id))) {
                        it.status = 'Rejected';
                        it.reviewNote = rejNote;
                    }
                });
                if (data.canvass_status) this.status = data.canvass_status;
                if (data.all_approved) {
                    this.status = 'Approved';
                    if (data.ris_number) this.linkedRisNumber = data.ris_number;
                }
                this.approveModal.open = false;
                this.initialSnapshot = this.currentStateSnapshot();
                if (data.redirect_url) {
                    window.location.href = data.redirect_url;
                    return;
                }
                this.feedbackOk = true;
                this.feedbackMsg = data.message || 'Approval finalized.';
            } catch (e) {
                this.approveModal.open = false;
                this.feedbackOk = false;
                this.feedbackMsg = 'Network error while approving items.';
            } finally {
                this.busy = false;
            }
        },

        openReasonModal(type, scope) {
            this.feedbackMsg = '';
            const isReject = type === 'reject';
            if (scope === 'single') {
                const item = this.currentItem();
                if (!item) return;
                const checkedCount = (item.offers || []).filter(o => o.checked).length;
                const alloc = this.itemAllocatedUnits(item);
                const warning = checkedCount > 0
                    ? `This item currently has ${checkedCount} selected offer(s) (${alloc} / ${item.qty} ${item.uom} allocated). ${isReject ? 'Rejecting' : 'Returning'} it will discard those selections.`
                    : '';
                this.clearReasonImages();
                this.reasonModal = {
                    open: true,
                    type,
                    scope: 'single',
                    title: isReject ? `Reject "${item.name}"?` : `Return "${item.name}" for revision?`,
                    subtitle: isReject
                        ? 'Please confirm and provide a reason before rejecting this item.'
                        : 'Returning this item will send the canvass back to the Purchaser with this item flagged for revision.',
                    itemLabel: `Item ${this.activeItemIdx + 1}: ${item.name}`,
                    itemQtyLabel: `Total Requested: ${item.qty} Qty`,
                    warning,
                    confirmLabel: isReject ? 'Confirm Reject Item' : 'Confirm Return Item',
                    note: '',
                    error: '',
                    images: [],
                };
                return;
            }
            this.clearReasonImages();
            this.reasonModal = {
                open: true,
                type,
                scope,
                title: isReject ? `Reject ${this.displayNo}?` : `Return ${this.displayNo} for revision?`,
                subtitle: isReject
                    ? 'All items in this canvass will be rejected and no RIS or ATP will be generated.'
                    : 'This canvass will be returned to the Purchaser so they can edit and resubmit.',
                itemLabel: '',
                itemQtyLabel: '',
                warning: '',
                confirmLabel: isReject ? 'Confirm Reject All' : 'Confirm Return',
                note: '',
                error: '',
                images: [],
            };
        },

        addReasonImages(event) {
            const input = event?.target;
            const files = Array.from(input?.files || []);
            if (input) input.value = '';
            if (!files.length) return;

            const current = Array.isArray(this.reasonModal.images) ? [...this.reasonModal.images] : [];
            const maxImages = 3;
            const maxBytes = 5 * 1024 * 1024;
            let errMsg = '';

            for (const file of files) {
                if (current.length >= maxImages) {
                    errMsg = 'You can attach up to 3 images only.';
                    break;
                }
                if (!String(file.type || '').startsWith('image/')) {
                    errMsg = 'Only image files (JPG, PNG, WEBP, GIF) are allowed.';
                    continue;
                }
                if (file.size > maxBytes) {
                    errMsg = `"${file.name}" exceeds the 5 MB image limit.`;
                    continue;
                }
                current.push({
                    id: `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
                    file,
                    name: file.name,
                    previewUrl: URL.createObjectURL(file),
                });
            }

            this.reasonModal.images = current;
            if (errMsg) this.reasonModal.error = errMsg;
            else if (this.reasonModal.error && String(this.reasonModal.note || '').trim()) this.reasonModal.error = '';
        },

        removeReasonImage(idx) {
            const current = Array.isArray(this.reasonModal.images) ? [...this.reasonModal.images] : [];
            const [removed] = current.splice(idx, 1);
            if (removed?.previewUrl) {
                try { URL.revokeObjectURL(removed.previewUrl); } catch (_) {}
            }
            this.reasonModal.images = current;
        },

        clearReasonImages() {
            const current = Array.isArray(this.reasonModal?.images) ? this.reasonModal.images : [];
            current.forEach(img => {
                if (img?.previewUrl) {
                    try { URL.revokeObjectURL(img.previewUrl); } catch (_) {}
                }
            });
            if (this.reasonModal) this.reasonModal.images = [];
        },

        async submitReasonModal() {
            const note = String(this.reasonModal.note || '').trim();
            if (!note) {
                this.reasonModal.error = 'Please enter a reason before continuing.';
                return;
            }
            this.reasonModal.error = '';
            this.busy = true;
            this.feedbackMsg = '';

            const { type, scope } = this.reasonModal;
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            let url = type === 'reject' ? this.bulkRejectUrl : this.bulkReturnUrl;

            const formData = new FormData();
            formData.append('note', note);

            if (scope === 'single') {
                const item = this.currentItem();
                if (!item) { this.busy = false; return; }
                url = type === 'return'
                    ? `${this.approveItemBaseUrl}/${item.id}/return`
                    : `${this.approveItemBaseUrl}/${item.id}/reject`;
            } else {
                formData.append('all', '1');
            }

            (this.reasonModal.images || []).slice(0, 3).forEach(img => {
                if (img?.file) formData.append('images[]', img.file);
            });

            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: formData,
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.ok) {
                    this.reasonModal.error = data.message || 'Action failed.';
                    return;
                }

                if (scope === 'single') {
                    const item = this.currentItem();
                    if (item) {
                        item.status = type === 'return' ? 'Returned' : 'Rejected';
                        item.reviewNote = note;
                        item.offers.forEach(o => { o.checked = false; o.approvedQty = ''; });
                    }
                    if (data.canvass_status) this.status = data.canvass_status;
                    if (data.all_approved && data.ris_number) this.linkedRisNumber = data.ris_number;
                } else if (type === 'return') {
                    this.items.forEach(it => {
                        it.status = 'Returned';
                        it.reviewNote = note;
                    });
                    this.status = 'Returned';
                } else {
                    this.items.forEach(it => {
                        it.status = 'Rejected';
                        it.reviewNote = note;
                        it.offers.forEach(o => { o.checked = false; o.approvedQty = ''; });
                    });
                    this.status = 'Rejected';
                }

                this.clearReasonImages();
                this.reasonModal.open = false;
                this.initialSnapshot = this.currentStateSnapshot();
                this.feedbackOk = true;
                this.feedbackMsg = data.message || 'Action completed.';
                if (data.redirect_url) {
                    window.location.href = data.redirect_url;
                    return;
                }
            } catch (e) {
                this.reasonModal.error = 'Network error. Please try again.';
            } finally {
                this.busy = false;
            }
        },
    };
}
</script>
@endpush
@endsection
