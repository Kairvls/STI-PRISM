@extends('layouts.purchaser-layout')

@section('title', 'Petty Cash & Reimbursement')

@section('content')
@php
    $defaultSig = (string) (optional($savedSignatures->first())->preview_url ?? '');
    $requestsJson = $requests->map(function ($r) {
        return [
            'pc_id' => (int) $r->pc_id,
            'pc_form_number' => (string) $r->pc_form_number,
            'request_type' => (string) $r->request_type,
            'status' => (string) $r->status,
            'petty_cash_fund_name' => (string) ($r->petty_cash_fund_name ?? ''),
            'petty_cash_custodian_name' => (string) ($r->petty_cash_custodian_name ?? ''),
            'expense_category' => (string) ($r->expense_category ?? ''),
            'purpose' => (string) ($r->purpose ?? ''),
            'payee_name' => (string) ($r->payee_name ?? ''),
            'expense_date' => $r->expense_date ? \Carbon\Carbon::parse($r->expense_date)->format('Y-m-d') : '',
            'total_amount' => (float) $r->total_amount,
            'released_amount' => $r->released_amount !== null ? (float) $r->released_amount : null,
            'actual_spent' => $r->actual_spent !== null ? (float) $r->actual_spent : null,
            'change_returned' => $r->change_returned !== null ? (float) $r->change_returned : null,
            'or_number' => (string) ($r->or_number ?? ''),
            'change_or_number' => (string) ($r->change_or_number ?? ''),
            'review_notes' => (string) ($r->review_notes ?? ''),
            'release_notes' => (string) ($r->release_notes ?? ''),
            'liquidation_notes' => (string) ($r->liquidation_notes ?? ''),
            'verification_notes' => (string) ($r->verification_notes ?? ''),
            'requester_name' => (string) ($r->requester_name ?? ''),
            'approver_name' => $r->approver_name,
            'releaser_name' => $r->releaser_name,
            'liquidator_name' => $r->liquidator_name,
            'verifier_name' => $r->verifier_name,
            'submitted_at' => $r->submitted_at ? \Carbon\Carbon::parse($r->submitted_at)->format('M d, Y h:i A') : null,
            'approved_at' => $r->approved_at ? \Carbon\Carbon::parse($r->approved_at)->format('M d, Y h:i A') : null,
            'ready_at' => $r->ready_at ? \Carbon\Carbon::parse($r->ready_at)->format('M d, Y h:i A') : null,
            'released_at' => $r->released_at ? \Carbon\Carbon::parse($r->released_at)->format('M d, Y h:i A') : null,
            'liquidated_at' => $r->liquidated_at ? \Carbon\Carbon::parse($r->liquidated_at)->format('M d, Y h:i A') : null,
            'verified_at' => $r->verified_at ? \Carbon\Carbon::parse($r->verified_at)->format('M d, Y h:i A') : null,
            'items' => $r->items->map(fn ($it) => [
                'item_description' => (string) $it->item_description,
                'unit' => (string) $it->unit,
                'quantity' => (float) $it->quantity,
                'unit_cost' => (float) $it->unit_cost,
                'subtotal' => (float) $it->subtotal,
            ])->values()->all(),
            'attachments' => $r->all_attachments->map(fn ($att) => [
                'id' => (int) $att->attachment_id,
                'kind' => (string) $att->attachment_kind,
                'name' => (string) $att->original_name,
                'url' => route('purchaser.pc.attachment', ['id' => $r->pc_id, 'attachmentId' => $att->attachment_id]),
            ])->values()->all(),
        ];
    })->keyBy('pc_id')->all();

    $statusBadge = function (string $status): array {
        return match ($status) {
            'Draft' => ['bg-slate-100 text-slate-700', 'Draft', 'Not submitted'],
            'Submitted' => ['bg-amber-50 text-amber-700', 'Pending', 'Awaiting cash release'],
            'Minor Revision' => ['bg-amber-50 text-amber-800', 'Needs Revision', 'Returned by Petty Cash Officer'],
            'Approved' => ['bg-indigo-50 text-indigo-700', 'Approved', 'For cash release'],
            'Ready for Release' => ['bg-violet-50 text-violet-700', 'Ready for Pickup', 'Claim cash from Petty Cash Officer'],
            'Released' => ['bg-amber-100 text-amber-900', 'Cash Released', 'Buy item & create Receiving Report'],
            'Liquidation Submitted' => ['bg-sky-50 text-sky-700', 'For Verification', 'Under Accounting review'],
            'Liquidation Revision' => ['bg-rose-50 text-rose-700', 'For Revision', 'Returned by Accounting'],
            'Completed' => ['bg-emerald-50 text-emerald-700', 'Liquidated', 'Verified by Accounting'],
            'Rejected' => ['bg-rose-50 text-rose-700', 'Rejected', null],
            default => ['bg-slate-100 text-slate-700', $status, null],
        };
    };

    $statusFilterOptions = [
        'Draft' => 'Draft',
        'Submitted' => 'Pending',
        'Minor Revision' => 'Needs Revision',
        'Approved' => 'Approved',
        'Ready for Release' => 'Ready for Pickup',
        'Released' => 'Cash Released / Reimbursed',
        'Liquidation Submitted' => 'For Verification',
        'Liquidation Revision' => 'For Revision',
        'Completed' => 'Liquidated / Completed',
        'Rejected' => 'Rejected',
    ];
    $pcDateFilter = trim((string) ($dateFilter ?? request('date', '')));
@endphp

<div
    x-data="purchaserPettyCashPage({
        records: @js($requestsJson),
        catalogItems: @js($aveItems ?? []),
        catalogUnits: @js($uoms ?? []),
        aveCategoryId: @js($aveCategoryId ?? null),
        itemQuickStoreUrl: @js(route('purchaser.items.quick-store')),
        unitQuickStoreUrl: @js(route('purchaser.uom.quick-store')),
        csrfToken: @js(csrf_token()),
        limit: {{ (float) $limit }},
        defaultFundName: @js($fundName),
        defaultCustodianName: @js($custodianName),
        defaultPayee: @js(auth()->user()->user_full_name ?? ''),
        defaultDate: @js(now()->format('Y-m-d')),
        defaultSignature: @js($defaultSig),
        storeUrl: @js(route('purchaser.pc.store')),
        updateBaseUrl: @js(url('/purchaser/petty-cash')),
        autoCreate: {{ request()->boolean('create') ? 'true' : 'false' }},
        autoViewId: {{ (int) request('view_pc', 0) }},
    })"
    class="space-y-5"
>
    {{-- Top Tabs & Actions --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="inline-flex items-center gap-1 rounded-2xl border border-slate-200 bg-white p-1">
            <a
                href="{{ route('purchaser.pc.index', ['tab' => 'active']) }}"
                class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-semibold transition {{ ! $archiveView ? 'bg-[#0025cc] text-white' : 'text-slate-600 hover:bg-slate-100' }}"
            >
                <i data-lucide="banknote" class="h-3.5 w-3.5"></i>
                <span>Active</span>
                <span class="rounded-full px-1.5 py-0.5 text-[10px] {{ ! $archiveView ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600' }}">{{ $activeCount }}</span>
            </a>
            <a
                href="{{ route('purchaser.pc.index', ['tab' => 'archive']) }}"
                class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-semibold transition {{ $archiveView ? 'bg-[#0025cc] text-white' : 'text-slate-600 hover:bg-slate-100' }}"
            >
                <i data-lucide="archive" class="h-3.5 w-3.5"></i>
                <span>Archive</span>
                <span class="rounded-full px-1.5 py-0.5 text-[10px] {{ $archiveView ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600' }}">{{ $archiveCount }}</span>
            </a>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            <span class="inline-flex items-center gap-1.5 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800">
                <i data-lucide="shield-check" class="h-3.5 w-3.5 text-amber-600"></i>
                <span>Petty Cash Limit: ≤ ₱{{ number_format((float) $limit, 2) }}</span>
            </span>

            @if($pendingLiquidationCount > 0)
                <a
                    href="{{ route('purchaser.pc.index', ['status' => 'Released']) }}"
                    class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-semibold text-emerald-800 hover:bg-emerald-100"
                >
                    <i data-lucide="receipt-text" class="h-3.5 w-3.5"></i>
                    <span>{{ $pendingLiquidationCount }} Awaiting Liquidation</span>
                </a>
            @endif

            <button
                type="button"
                @click="openCreateModal()"
                class="inline-flex items-center gap-2 rounded-xl bg-[#0025cc] px-4 py-2.5 text-xs font-semibold text-white shadow-sm transition hover:bg-[#001da8]"
            >
                <i data-lucide="plus" class="h-4 w-4"></i>
                <span>New Petty Cash / Reimbursement</span>
            </button>
        </div>
    </div>

    @if(session('success'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-medium text-emerald-800">
            {{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-medium text-rose-800">
            {{ session('error') }}
        </div>
    @endif
    @if($errors->any())
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-800">
            <ul class="list-disc space-y-0.5 pl-4">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Main Card & Filters --}}
    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
            <div class="flex items-center gap-2">
                <h2 class="text-sm font-semibold text-slate-900">Petty Cash Records</h2>
                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-600">{{ $requests->count() }}</span>
            </div>

            <form method="GET" action="{{ route('purchaser.pc.index') }}" class="flex flex-wrap items-center gap-2">
                <input type="hidden" name="tab" value="{{ $archiveView ? 'archive' : 'active' }}">
                <input
                    type="text"
                    name="search"
                    value="{{ $search }}"
                    placeholder="Search PCV #, purpose, payee, OR#..."
                    class="w-56 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:bg-white focus:outline-none"
                >
                <select name="type" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-700 focus:border-[#0025cc] focus:outline-none">
                    <option value="all" {{ $typeFilter === 'all' ? 'selected' : '' }}>All types</option>
                    <option value="advance" {{ $typeFilter === 'advance' ? 'selected' : '' }}>Petty Cash Request</option>
                    <option value="reimbursement" {{ $typeFilter === 'reimbursement' ? 'selected' : '' }}>Reimbursement</option>
                </select>
                <select name="status" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-700 focus:border-[#0025cc] focus:outline-none">
                    <option value="all" {{ $statusFilter === 'all' ? 'selected' : '' }}>All statuses</option>
                    @foreach($statusFilterOptions as $stVal => $stLabel)
                        <option value="{{ $stVal }}" {{ $statusFilter === $stVal ? 'selected' : '' }}>{{ $stLabel }}</option>
                    @endforeach
                </select>
                <div class="relative inline-flex items-center" x-data="{ pcDate: @js($pcDateFilter) }">
                    <button
                        type="button"
                        @click="
                            const input = $refs.pcDateInput;
                            if (!input) return;
                            try {
                                if (typeof input.showPicker === 'function') input.showPicker();
                                else { input.focus(); input.click(); }
                            } catch (e) { input.focus(); }
                        "
                        :class="pcDate !== '' ? 'border-[#0025cc] bg-blue-50 text-[#0025cc]' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50 hover:text-slate-900'"
                        class="inline-flex h-[34px] w-[34px] items-center justify-center rounded-xl border transition"
                        :title="pcDate !== '' ? ('Date: ' + pcDate + ' — click to change') : 'Filter by date'"
                        aria-label="Filter by date"
                    >
                        <i data-lucide="calendar" class="h-4 w-4"></i>
                    </button>
                    <input
                        type="date"
                        name="date"
                        x-ref="pcDateInput"
                        x-model="pcDate"
                        @change="
                            const form = $el.closest('form');
                            if (form && typeof form.requestSubmit === 'function') form.requestSubmit();
                            else if (form) form.submit();
                        "
                        class="sr-only"
                        tabindex="-1"
                    >
                    <button
                        type="button"
                        x-show="pcDate !== ''"
                        x-cloak
                        @click="
                            pcDate = '';
                            if ($refs.pcDateInput) $refs.pcDateInput.value = '';
                            const form = $el.closest('form');
                            if (form && typeof form.requestSubmit === 'function') form.requestSubmit();
                            else if (form) form.submit();
                        "
                        class="absolute -right-1.5 -top-1.5 inline-flex h-4 w-4 items-center justify-center rounded-full bg-slate-700 text-[10px] font-bold leading-none text-white shadow"
                        title="Clear date filter"
                        aria-label="Clear date filter"
                    >
                        ×
                    </button>
                </div>
                <button type="submit" class="inline-flex items-center gap-1.5 rounded-xl bg-[#0025cc] px-3.5 py-2 text-xs font-semibold text-white hover:bg-[#001da8]">
                    <i data-lucide="filter" class="h-3.5 w-3.5"></i>
                    <span>Apply</span>
                </button>
                @if($search !== '' || $typeFilter !== 'all' || $statusFilter !== 'all' || $pcDateFilter !== '')
                    <a
                        href="{{ route('purchaser.pc.index', ['tab' => $archiveView ? 'archive' : 'active']) }}"
                        class="inline-flex items-center rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium text-slate-600 transition hover:bg-slate-50"
                    >
                        Reset
                    </a>
                @endif
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-slate-100 bg-slate-50/70 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <th class="py-3 pl-4 pr-2.5">PCV No.</th>
                        <th class="px-2.5 py-3">Type</th>
                        <th class="px-2.5 py-3">Item</th>
                        <th class="px-2.5 py-3">RR &amp; Liquidation</th>
                        <th class="px-2.5 py-3">Expense Date</th>
                        <th class="px-2.5 py-3">Status</th>
                        <th class="py-3 pl-2.5 pr-4 text-center">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($requests as $r)
                        @php [$badgeCls, $badgeLabel, $badgeSub] = $statusBadge((string) $r->status); @endphp
                        <tr class="transition hover:bg-slate-50/70">
                            <td class="whitespace-nowrap py-3.5 pl-4 pr-2.5">
                                <div class="font-semibold text-slate-900">{{ $r->pc_form_number }}</div>
                            </td>
                            <td class="whitespace-nowrap px-2.5 py-3.5">
                                @if($r->request_type === 'reimbursement')
                                    <span class="inline-flex items-center gap-1 rounded-full bg-purple-50 px-2.5 py-1 text-[11px] font-semibold text-purple-700">Reimbursement</span>
                                @else
                                    <span class="inline-flex items-center gap-1 rounded-full bg-blue-50 px-2.5 py-1 text-[11px] font-semibold text-blue-700">Petty Cash</span>
                                @endif
                            </td>
                            <td class="max-w-[180px] px-2.5 py-3.5">
                                @php
                                    $pcItems = $r->items->values();
                                    $firstItem = $pcItems->first();
                                    $extraItems = $pcItems->slice(1);
                                    $fmtQty = fn ($q) => rtrim(rtrim(number_format((float) $q, 2, '.', ','), '0'), '.');
                                    $extraTipBody = $extraItems
                                        ->map(fn ($it) => '• ' . $it->item_description . ' (' . $fmtQty($it->quantity) . ' ' . $it->unit . ')')
                                        ->implode("\n");
                                @endphp
                                <div class="flex items-center gap-1.5">
                                    <span class="truncate font-medium text-slate-900" title="{{ $firstItem->item_description ?? $r->purpose }}">
                                        {{ $firstItem->item_description ?? '—' }}
                                    </span>
                                    @if($extraItems->isNotEmpty())
                                        <span
                                            tabindex="0"
                                            data-pur-tip-title="More AVE Items (+{{ $extraItems->count() }})"
                                            data-pur-tip="{{ $extraTipBody }}"
                                            data-pur-tip-note="Total {{ $pcItems->count() }} items in this request"
                                            class="inline-flex shrink-0 cursor-default items-center rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-700 transition hover:bg-blue-50 hover:text-[#0025cc]"
                                        >
                                            +{{ $extraItems->count() }}
                                        </span>
                                    @endif
                                </div>
                                <div class="mt-0.5 truncate text-[10px] text-slate-400">
                                    @if($firstItem)
                                        {{ $fmtQty($firstItem->quantity) }} {{ $firstItem->unit }} · Payee: {{ $r->payee_name }}
                                    @else
                                        Payee: {{ $r->payee_name }}
                                    @endif
                                </div>
                            </td>
                            @php
                                $isReimb = strtolower((string) ($r->request_type ?? '')) === 'reimbursement';
                                $rrDone = !empty($r->rr_id) && in_array($r->rr_status, ['Completed', 'Accepted'], true);
                                $rrIncomplete = !empty($r->rr_id) && $r->rr_status === 'Incomplete';
                                $rrActive = !empty($r->rr_id) && !in_array($r->rr_status, ['Returned', 'Rejected', 'Draft'], true);
                                $rrDisplayStatus = ($rrDone && $r->status !== 'Completed') ? 'Verified' : $r->rr_status;
                                if ($r->status === 'Submitted' && $isReimb) {
                                    $badgeSub = 'Awaiting reimbursement';
                                } elseif ($r->status === 'Ready for Release' && $isReimb) {
                                    $badgeSub = 'Claim reimbursement from Petty Cash Officer';
                                } elseif ($r->status === 'Completed' && $isReimb) {
                                    $badgeLabel = 'Completed';
                                    $badgeSub = 'Verified by Accounting';
                                } elseif ($r->status === 'Released') {
                                    if ($rrDone) {
                                        $badgeCls = 'bg-emerald-50 text-emerald-700';
                                        $badgeLabel = 'Completed';
                                        $badgeSub = $isReimb ? 'For Accounting submission' : 'With Petty Cash Officer for Liquidation';
                                    } elseif ($rrIncomplete) {
                                        $badgeCls = 'bg-amber-50 text-amber-800';
                                        $badgeLabel = 'Partial Receive';
                                        $badgeSub = 'Open Back Order';
                                    } elseif ($rrActive) {
                                        $badgeCls = 'bg-sky-50 text-sky-700';
                                        $badgeLabel = 'For Second Count';
                                        $badgeSub = 'With Receiving Officer';
                                    } elseif ($isReimb) {
                                        $badgeLabel = 'Reimbursed';
                                        $badgeSub = 'Record Receiving Report';
                                    }
                                }
                            @endphp
                            <td class="px-2.5 py-3.5">
                                @if(!empty($r->rr_id))
                                    <div class="mb-1 flex flex-wrap items-center gap-1">
                                        <a href="/purchaser/receiving-reports?view_rr={{ (int) $r->rr_id }}" class="inline-flex items-center rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-700 hover:bg-slate-200">
                                            {{ $r->rr_form_number }} · {{ $rrDisplayStatus }}
                                        </a>
                                    </div>
                                @endif
                                @if(!empty($r->liq_id))
                                    <div class="mb-1 flex flex-wrap items-center gap-1">
                                        <a href="/purchaser/liquidation-reports?view_liq={{ (int) $r->liq_id }}" class="inline-flex items-center rounded-md bg-indigo-50 px-2 py-0.5 text-[10px] font-semibold text-indigo-700 hover:bg-indigo-100">
                                            {{ $r->liq_form_number }} · {{ $r->liq_status }}
                                        </a>
                                    </div>
                                @endif
                                @if(empty($r->rr_id) && empty($r->liq_id))
                                    <span class="text-[11px] text-slate-400">{{ $r->status === 'Released' ? 'Needs Receiving Report' : 'Not started' }}</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-2.5 py-3.5 text-slate-700">
                                {{ $r->expense_date ? \Carbon\Carbon::parse($r->expense_date)->format('M d, Y') : '—' }}
                            </td>
                            <td class="max-w-[165px] px-2.5 py-3.5">
                                <span class="inline-flex items-center whitespace-nowrap rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $badgeCls }}">
                                    {{ $badgeLabel }}
                                </span>
                                @if(!empty($badgeSub))
                                    <div class="mt-1 text-[10px] leading-snug text-slate-500">{{ $badgeSub }}</div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap py-3.5 pl-2.5 pr-4">
                                <div class="flex items-center justify-center gap-1.5">
                                    <button
                                        type="button"
                                        @click="openViewModal({{ (int) $r->pc_id }})"
                                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
                                        title="View details"
                                    >
                                        <i data-lucide="eye" class="h-3.5 w-3.5"></i>
                                    </button>

                                    @if(in_array($r->status, ['Draft', 'Minor Revision'], true) && ! $archiveView)
                                        <button
                                            type="button"
                                            @click="openEditModal({{ (int) $r->pc_id }})"
                                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-blue-200 bg-blue-50 text-blue-700 transition hover:bg-blue-100"
                                            title="Edit & Submit"
                                        >
                                            <i data-lucide="pencil" class="h-3.5 w-3.5"></i>
                                        </button>
                                    @endif

                                    @if(in_array($r->status, ['Released', 'Liquidation Revision'], true) && ! $archiveView)
                                        @if(! $rrActive)
                                            <button
                                                type="button"
                                                @click="openCreateRrConfirm({{ (int) $r->pc_id }})"
                                                class="inline-flex items-center gap-1 rounded-lg bg-[#0025cc] px-2.5 py-1.5 text-[11px] font-semibold text-white transition hover:bg-[#001da8]"
                                                title="Create Receiving Report (required before Liquidation)"
                                            >
                                                <i data-lucide="package-check" class="h-3.5 w-3.5"></i>
                                                <span>Create RR</span>
                                            </button>
                                        @elseif(! $rrDone)
                                            <a
                                                href="/purchaser/receiving-reports?view_rr={{ (int) $r->rr_id }}"
                                                class="inline-flex items-center gap-1 rounded-lg border border-amber-200 bg-amber-50 px-2.5 py-1.5 text-[11px] font-semibold text-amber-800 transition hover:bg-amber-100"
                                                title="{{ $rrIncomplete ? 'Open Back Order — view Receiving Report' : 'Awaiting Receiving Officer verification' }}"
                                            >
                                                <i data-lucide="clock" class="h-3.5 w-3.5"></i>
                                                <span>{{ $rrIncomplete ? 'Partial Receive' : 'View RR' }}</span>
                                            </a>
                                        @elseif(!empty($r->liq_id))
                                            <a
                                                href="/purchaser/liquidation-reports?view_liq={{ (int) $r->liq_id }}"
                                                class="inline-flex items-center gap-1 rounded-lg border border-indigo-200 bg-indigo-50 px-2.5 py-1.5 text-[11px] font-semibold text-indigo-700 transition hover:bg-indigo-100"
                                                title="View Liquidation Report"
                                            >
                                                <i data-lucide="file-text" class="h-3.5 w-3.5"></i>
                                                <span>View LIQ</span>
                                            </a>
                                        @endif
                                    @endif

                                    @if(! $archiveView && ($r->status === 'Completed' || ($r->status === 'Released' && $rrDone)))
                                        <form method="POST" action="{{ route('purchaser.pc.archive', $r->pc_id) }}" class="inline">
                                            @csrf
                                            <button
                                                type="submit"
                                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 transition hover:bg-rose-50 hover:text-rose-600"
                                                title="Archive"
                                            >
                                                <i data-lucide="archive" class="h-3.5 w-3.5"></i>
                                            </button>
                                        </form>
                                    @elseif($archiveView)
                                        <form method="POST" action="{{ route('purchaser.pc.restore', $r->pc_id) }}" class="inline">
                                            @csrf
                                            <button
                                                type="submit"
                                                class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-[11px] font-semibold text-slate-700 hover:bg-slate-50"
                                            >
                                                Restore
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-12 text-center">
                                <div class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                                    <i data-lucide="banknote" class="h-5 w-5"></i>
                                </div>
                                <p class="mt-3 text-sm font-semibold text-slate-700">No petty cash records yet</p>
                                <p class="mt-1 text-xs text-slate-400">Create a Petty Cash Request or Reimbursement for purchases ₱{{ number_format((float) $limit, 2) }} and below.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- ===================================================================== --}}
    {{-- CREATE / EDIT PETTY CASH MODAL                                        --}}
    {{-- ===================================================================== --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="formModalOpen"
            x-transition.opacity
            data-no-backdrop-close
            @keydown.escape.window="if (formModalOpen && !discardModalOpen && !removeItemModalOpen && !submitConfirmOpen) attemptCloseFormModal()"
            @click.self="attemptCloseFormModal()"
            class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        >
            <div class="flex max-h-[90vh] w-full max-w-3xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
                {{-- Header --}}
                <div class="flex shrink-0 items-start justify-between gap-4 border-b border-slate-100 px-6 py-4">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="text-base font-semibold text-slate-900" x-text="form.pc_id ? ('Edit ' + form.pc_form_number) : 'New Petty Cash / Reimbursement'"></h3>
                            <span class="inline-flex items-center rounded-full bg-blue-50 px-2.5 py-0.5 text-[11px] font-semibold text-[#0025cc]">
                                Audio Visual Equipment (AVE)
                            </span>
                            <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-medium text-slate-600">
                                Limit ≤ ₱{{ number_format((float) $limit, 2) }}
                            </span>
                        </div>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Scope: AVE equipment only. After release: Receiving Report → Liquidation by Petty Cash Officer → Accounting Verification.
                        </p>
                    </div>
                    <button type="button" @click="attemptCloseFormModal()" class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700">
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>

                <form
                    x-ref="pcRequestForm"
                    :action="form.pc_id ? (updateBaseUrl + '/' + form.pc_id) : storeUrl"
                    method="POST"
                    enctype="multipart/form-data"
                    @input="formDirty = true"
                    @change="formDirty = true"
                    @submit="if (!validatePcItems()) $event.preventDefault();"
                    class="flex min-h-0 flex-1 flex-col"
                >
                    @csrf
                    <template x-if="form.pc_id">
                        <input type="hidden" name="_method" value="PUT">
                    </template>
                    <input type="hidden" name="action" x-model="formSubmitAction">
                    <input type="hidden" name="requester_signature" x-model="form.requester_signature">

                    {{-- Scrollable Body --}}
                    <div class="flex-1 space-y-5 overflow-y-auto px-6 py-5">
                        {{-- Request Type Selector --}}
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <label
                                class="flex cursor-pointer items-start gap-3 rounded-xl border p-3.5 transition"
                                :class="form.request_type === 'advance' ? 'border-[#0025cc] bg-blue-50/40 ring-1 ring-[#0025cc]' : 'border-slate-200 hover:border-slate-300 hover:bg-slate-50/60'"
                            >
                                <input type="radio" name="request_type" value="advance" x-model="form.request_type" class="sr-only">
                                <span
                                    class="mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full border transition"
                                    :class="form.request_type === 'advance' ? 'border-[#0025cc] bg-[#0025cc]' : 'border-slate-300 bg-white'"
                                >
                                    <span class="h-1.5 w-1.5 rounded-full bg-white" x-show="form.request_type === 'advance'"></span>
                                </span>
                                <div class="min-w-0">
                                    <div class="text-xs font-semibold text-slate-900">Petty Cash Request (Advance)</div>
                                    <p class="mt-0.5 text-[11px] leading-relaxed text-slate-500">Request cash upfront for AVE items, buy items &amp; record RR; Petty Cash Officer liquidates with OR.</p>
                                </div>
                            </label>

                            <label
                                class="flex cursor-pointer items-start gap-3 rounded-xl border p-3.5 transition"
                                :class="form.request_type === 'reimbursement' ? 'border-purple-600 bg-purple-50/40 ring-1 ring-purple-600' : 'border-slate-200 hover:border-slate-300 hover:bg-slate-50/60'"
                            >
                                <input type="radio" name="request_type" value="reimbursement" x-model="form.request_type" class="sr-only">
                                <span
                                    class="mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full border transition"
                                    :class="form.request_type === 'reimbursement' ? 'border-purple-600 bg-purple-600' : 'border-slate-300 bg-white'"
                                >
                                    <span class="h-1.5 w-1.5 rounded-full bg-white" x-show="form.request_type === 'reimbursement'"></span>
                                </span>
                                <div class="min-w-0">
                                    <div class="text-xs font-semibold text-slate-900">Reimbursement (Already Paid)</div>
                                    <p class="mt-0.5 text-[11px] leading-relaxed text-slate-500">Already paid out of pocket with OR; Petty Cash Officer releases funds &amp; submits auto-fetched Liquidation.</p>
                                </div>
                            </label>
                        </div>

                        {{-- Hidden Fund & Custodian defaults (configured by Petty Cash Officer) --}}
                        <input type="hidden" name="petty_cash_fund_name" :value="form.petty_cash_fund_name">
                        <input type="hidden" name="petty_cash_custodian_name" :value="form.petty_cash_custodian_name">

                        {{-- Section 1: Request Details --}}
                        <div class="space-y-3.5">
                            <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Request Details</div>

                            <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                                <div>
                                    <label class="mb-1.5 block text-xs font-medium text-slate-700">Date <span class="text-rose-500">*</span></label>
                                    <input
                                        type="date"
                                        name="expense_date"
                                        x-model="form.expense_date"
                                        :min="defaultDate"
                                        required
                                        class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                                    >
                                </div>
                                <div>
                                    <label class="mb-1.5 block text-xs font-medium text-slate-700">Payee / Purchaser <span class="text-rose-500">*</span></label>
                                    <input
                                        type="text"
                                        name="payee_name"
                                        x-model="form.payee_name"
                                        required
                                        class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                                    >
                                </div>
                            </div>

                            <div>
                                <label class="mb-1.5 block text-xs font-medium text-slate-700">Purpose / Justification <span class="text-rose-500">*</span></label>
                                <textarea
                                    name="purpose"
                                    x-model="form.purpose"
                                    rows="2"
                                    required
                                    placeholder="Briefly explain what this petty cash expense is for..."
                                    class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0025cc] focus:outline-none"
                                ></textarea>
                            </div>

                            {{-- Requested Cash Amount (for Advance) --}}
                            <div x-show="form.request_type === 'advance'" x-cloak>
                                <label class="mb-1.5 block text-xs font-medium text-slate-700">Requested Cash Amount <span class="text-rose-500">*</span> <span class="text-[11px] font-normal text-slate-400">(max ₱{{ number_format((float) $limit, 2) }})</span></label>
                                <div
                                    class="relative sm:max-w-xs"
                                    x-data="{
                                        focused: false,
                                        disp: '',
                                        syncFromModel() {
                                            if (this.focused) return;
                                            const n = parseFloat(form.requested_amount);
                                            this.disp = (form.requested_amount !== '' && form.requested_amount !== null && !Number.isNaN(n) && n > 0)
                                                ? n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
                                                : '';
                                        },
                                        onKd(e) { handleCurrencyKeydown(e, this.disp); },
                                        onInp(e) {
                                            const res = handleCurrencyInput(e, 8);
                                            this.disp = res.disp;
                                            form.requested_amount = res.raw;
                                        },
                                        onBlr() {
                                            this.focused = false;
                                            const n = parseFloat(form.requested_amount);
                                            if (!Number.isNaN(n) && n > 0) {
                                                form.requested_amount = n.toFixed(2);
                                                this.disp = n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                                            } else {
                                                form.requested_amount = '';
                                                this.disp = '';
                                            }
                                        }
                                    }"
                                    x-effect="form.requested_amount; syncFromModel()"
                                >
                                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-xs font-semibold text-slate-400">₱</span>
                                    <input type="hidden" name="requested_amount" :value="form.requested_amount">
                                    <input
                                        type="text"
                                        inputmode="decimal"
                                        data-no-max-limit
                                        x-model="disp"
                                        @focus="focused = true"
                                        @keydown="onKd($event)"
                                        @input="onInp($event)"
                                        @blur="onBlr()"
                                        :required="form.request_type === 'advance'"
                                        placeholder="0.00"
                                        :class="formTotal() > limit ? 'border-rose-400 focus:border-rose-500' : 'border-slate-200 focus:border-[#0025cc]'"
                                        class="w-full rounded-lg border bg-white py-2 pl-7 pr-3 text-xs font-semibold text-slate-800 placeholder:font-normal placeholder:text-slate-400 focus:outline-none"
                                    >
                                </div>
                                <p x-show="formTotal() > limit" x-cloak class="mt-1.5 text-[11px] font-medium text-rose-600">
                                    Exceeds the Petty Cash limit of ₱{{ number_format((float) $limit, 2) }}. Please use Purchase Canvass instead.
                                </p>
                            </div>

                            {{-- Official Receipt Number (for Reimbursement) --}}
                            <div x-show="form.request_type === 'reimbursement'" x-cloak>
                                <label class="mb-1.5 block text-xs font-medium text-slate-700">Official Receipt (OR) No. <span class="text-rose-500">*</span></label>
                                <input
                                    type="text"
                                    name="or_number"
                                    data-no-max-limit
                                    x-model="form.or_number"
                                    :required="form.request_type === 'reimbursement' && formSubmitAction === 'submit'"
                                    placeholder="e.g. OR-2026-00142"
                                    class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0025cc] focus:outline-none"
                                >
                            </div>
                        </div>

                        {{-- Section 2: Line Items --}}
                        <div class="space-y-2.5">
                            <div class="flex items-center justify-between">
                                <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Items &amp; Breakdown</span>
                                <button
                                    type="button"
                                    @click="addItem()"
                                    class="inline-flex items-center gap-1 rounded-lg border border-blue-200 bg-blue-50/50 px-2.5 py-1 text-[11px] font-semibold text-[#0025cc] transition hover:bg-blue-50"
                                >
                                    <i data-lucide="plus" class="h-3 w-3"></i> Add Item
                                </button>
                            </div>

                            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                                <div
                                    class="hidden border-b border-slate-100 bg-slate-50/80 px-3.5 py-2 text-[11px] font-medium text-slate-500 sm:grid sm:gap-2.5"
                                    :class="form.request_type === 'reimbursement' ? 'sm:grid-cols-[minmax(0,1fr)_88px_72px_136px_32px]' : 'sm:grid-cols-[minmax(0,1fr)_88px_72px_32px]'"
                                >
                                    <span>AVE Item</span>
                                    <span>Unit</span>
                                    <span>Qty</span>
                                    <span x-show="form.request_type === 'reimbursement'" x-cloak>Unit Cost</span>
                                    <span></span>
                                </div>

                                <div class="divide-y divide-slate-100">
                                    <template x-for="(item, idx) in form.items" :key="idx">
                                        <div
                                            x-show="idx >= itemsPage * itemsPerPage && idx < (itemsPage + 1) * itemsPerPage"
                                            class="grid grid-cols-12 items-center gap-2.5 p-3 sm:px-3.5 sm:py-2.5"
                                            :class="form.request_type === 'reimbursement' ? 'sm:grid-cols-[minmax(0,1fr)_88px_72px_136px_32px]' : 'sm:grid-cols-[minmax(0,1fr)_88px_72px_32px]'"
                                        >
                                            <div class="relative col-span-12 sm:col-span-1">
                                                <label class="mb-1 block text-[11px] font-medium text-slate-500 sm:hidden">AVE Item</label>
                                                <input type="hidden" :name="'items[' + idx + '][item_description]'" :value="item.item_description">
                                                <button
                                                    type="button"
                                                    @click.stop="toggleItemPicker(idx, $el)"
                                                    class="flex w-full items-center justify-between gap-2 rounded-lg border bg-white px-2.5 py-1.5 text-left text-xs transition focus:border-[#0025cc] focus:outline-none"
                                                    :class="openItemPickerIdx === idx ? 'border-[#0025cc] ring-2 ring-[#0025cc]/15' : 'border-slate-200 hover:border-slate-300'"
                                                >
                                                    <span class="truncate" :class="item.item_description ? 'font-medium text-slate-800' : 'text-slate-400'" x-text="item.item_description || 'Select AVE item'"></span>
                                                    <svg class="h-3.5 w-3.5 shrink-0 text-slate-400 transition" :class="openItemPickerIdx === idx && 'rotate-180'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m6 9 6 6 6-6" />
                                                    </svg>
                                                </button>
                                            </div>
                                            <div class="relative col-span-4 sm:col-span-1">
                                                <label class="mb-1 block text-[11px] font-medium text-slate-500 sm:hidden">Unit</label>
                                                <input type="hidden" :name="'items[' + idx + '][unit]'" :value="item.unit">
                                                <button
                                                    type="button"
                                                    @click.stop="toggleUnitPicker(idx, $el)"
                                                    class="flex w-full items-center justify-between gap-1.5 rounded-lg border bg-white px-2.5 py-1.5 text-left text-xs transition focus:border-[#0025cc] focus:outline-none"
                                                    :class="openUnitPickerIdx === idx ? 'border-[#0025cc] ring-2 ring-[#0025cc]/15' : 'border-slate-200 hover:border-slate-300'"
                                                >
                                                    <span class="truncate" :class="item.unit ? 'font-medium text-slate-800' : 'text-slate-400'" x-text="item.unit || 'Unit'"></span>
                                                    <svg class="h-3.5 w-3.5 shrink-0 text-slate-400 transition" :class="openUnitPickerIdx === idx && 'rotate-180'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m6 9 6 6 6-6" />
                                                    </svg>
                                                </button>
                                            </div>
                                            <div class="col-span-3 sm:col-span-1">
                                                <label class="mb-1 block text-[11px] font-medium text-slate-500 sm:hidden">Qty</label>
                                                <input
                                                    type="number"
                                                    step="1"
                                                    min="1"
                                                    :name="'items[' + idx + '][quantity]'"
                                                    x-model="item.quantity"
                                                    required
                                                    placeholder="1"
                                                    class="w-full rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                                                >
                                            </div>
                                            <div class="col-span-4 sm:col-span-1" x-show="form.request_type === 'reimbursement'" x-cloak>
                                                <label class="mb-1 block text-[11px] font-medium text-slate-500 sm:hidden">Unit Cost</label>
                                                <div
                                                    class="relative"
                                                    x-data="{
                                                        focused: false,
                                                        disp: (item.unit_cost !== '' && item.unit_cost !== null && item.unit_cost !== undefined && !Number.isNaN(parseFloat(item.unit_cost)))
                                                            ? parseFloat(item.unit_cost).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
                                                            : '',
                                                        syncFromModel() {
                                                            if (this.focused) return;
                                                            const n = parseFloat(item.unit_cost);
                                                            this.disp = (item.unit_cost !== '' && item.unit_cost !== null && item.unit_cost !== undefined && !Number.isNaN(n) && n > 0)
                                                                ? n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
                                                                : '';
                                                        },
                                                        onKd(e) { handleCurrencyKeydown(e, this.disp); },
                                                        onInp(e) {
                                                            const res = handleCurrencyInput(e, 8);
                                                            this.disp = res.disp;
                                                            item.unit_cost = res.raw;
                                                        },
                                                        onBlr() {
                                                            this.focused = false;
                                                            const n = parseFloat(item.unit_cost);
                                                            if (!Number.isNaN(n) && n > 0) {
                                                                item.unit_cost = n.toFixed(2);
                                                                this.disp = n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                                                            } else {
                                                                item.unit_cost = '';
                                                                this.disp = '';
                                                            }
                                                        }
                                                    }"
                                                    x-effect="item.unit_cost; syncFromModel()"
                                                >
                                                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5 text-xs font-semibold text-slate-400">₱</span>
                                                    <input type="hidden" :name="'items[' + idx + '][unit_cost]'" :value="form.request_type === 'reimbursement' ? item.unit_cost : 0">
                                                    <input
                                                        type="text"
                                                        inputmode="decimal"
                                                        data-no-max-limit
                                                        x-model="disp"
                                                        @focus="focused = true"
                                                        @keydown="onKd($event)"
                                                        @input="onInp($event)"
                                                        @blur="onBlr()"
                                                        :required="form.request_type === 'reimbursement'"
                                                        placeholder="0.00"
                                                        class="w-full rounded-lg border border-slate-200 bg-white py-1.5 pl-6 pr-2.5 text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0025cc] focus:outline-none"
                                                    >
                                                </div>
                                            </div>
                                            <div class="col-span-1 flex justify-end self-end sm:self-center">
                                                <button
                                                    type="button"
                                                    @click="requestRemoveItem(idx)"
                                                    :disabled="form.items.length <= 1"
                                                    class="rounded-lg p-1.5 text-slate-400 transition hover:bg-rose-50 hover:text-rose-600 disabled:cursor-not-allowed disabled:opacity-30"
                                                    title="Remove item"
                                                >
                                                    <i data-lucide="trash-2" class="h-3.5 w-3.5"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </template>
                                </div>

                                {{-- Carousel Pagination Bar (when > 10 items) --}}
                                <div
                                    x-show="form.items.length > itemsPerPage"
                                    x-cloak
                                    class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 bg-slate-50/70 px-3.5 py-2"
                                >
                                    <span class="text-[11px] font-medium text-slate-500" x-text="'Showing ' + (itemsPage * itemsPerPage + 1) + '–' + Math.min((itemsPage + 1) * itemsPerPage, form.items.length) + ' of ' + form.items.length + ' items'"></span>
                                    <div class="flex items-center gap-1.5">
                                        <button
                                            type="button"
                                            @click="prevItemsPage()"
                                            :disabled="itemsPage <= 0"
                                            class="inline-flex h-7 items-center gap-1 rounded-lg border border-slate-200 bg-white px-2 text-[11px] font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                                        >
                                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m15 18-6-6 6-6"/></svg>
                                            <span>Prev</span>
                                        </button>
                                        <div class="flex items-center gap-1 px-1">
                                            <template x-for="p in itemsTotalPages()" :key="p">
                                                <button
                                                    type="button"
                                                    @click="goToItemsPage(p - 1)"
                                                    class="inline-flex h-6 min-w-[24px] items-center justify-center rounded-md px-1.5 text-[11px] font-semibold transition"
                                                    :class="itemsPage === (p - 1) ? 'bg-[#0025cc] text-white' : 'text-slate-500 hover:bg-slate-200/70 hover:text-slate-800'"
                                                    x-text="p"
                                                ></button>
                                            </template>
                                        </div>
                                        <button
                                            type="button"
                                            @click="nextItemsPage()"
                                            :disabled="itemsPage >= itemsTotalPages() - 1"
                                            class="inline-flex h-7 items-center gap-1 rounded-lg border border-slate-200 bg-white px-2 text-[11px] font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                                        >
                                            <span>Next</span>
                                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m9 18 6-6-6-6"/></svg>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <p x-show="formError" x-text="formError" x-cloak class="text-xs font-medium text-rose-600"></p>
                            <p x-show="form.request_type === 'reimbursement' && formTotal() > limit" x-cloak class="text-[11px] font-medium text-rose-600">
                                Total exceeds the Petty Cash limit of ₱{{ number_format((float) $limit, 2) }}. Please use Purchase Canvass instead.
                            </p>
                        </div>

                        {{-- Section 3: Official Receipt Upload (Reimbursement only) --}}
                        <div x-show="form.request_type === 'reimbursement'" x-cloak class="space-y-2">
                            <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Official Receipt <span class="text-rose-500">*</span></div>
                            @include('partials.multi-file-upload', [
                                'name' => 'attachments[]',
                                'title' => 'Official Receipt Upload',
                                'subtitle' => 'Required for Reimbursement · PDF or image, up to 10 files (5 MB max).',
                                'maxFiles' => 10,
                                'maxMb' => 5,
                                'accept' => '.pdf,.jpg,.jpeg,.png,.webp',
                                'class' => 'w-full overflow-hidden rounded-xl border border-slate-200 bg-white',
                            ])
                        </div>

                        {{-- Existing Attachments when Editing --}}
                        <template x-if="form.existingAttachments && form.existingAttachments.length > 0">
                            <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                                <p class="mb-2 text-[11px] font-semibold text-slate-700">Existing Uploaded Files</p>
                                <div class="space-y-1.5">
                                    <template x-for="att in form.existingAttachments" :key="att.id">
                                        <div class="flex items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs">
                                            <a :href="att.url" target="_blank" class="truncate font-medium text-[#0025cc] hover:underline" x-text="att.name"></a>
                                            <label class="inline-flex cursor-pointer items-center gap-1 text-[11px] text-rose-600">
                                                <input type="checkbox" name="delete_attachments[]" :value="att.id" class="rounded border-slate-300 text-rose-600">
                                                <span>Remove</span>
                                            </label>
                                        </div>
                                    </template>
                                </div>

                                {{-- Carousel Pagination Bar (when > 10 items) --}}
                                <div
                                    x-show="form.items.length > itemsPerPage"
                                    x-cloak
                                    class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 bg-slate-50/70 px-3.5 py-2"
                                >
                                    <span class="text-[11px] font-medium text-slate-500" x-text="'Showing ' + (itemsPage * itemsPerPage + 1) + '–' + Math.min((itemsPage + 1) * itemsPerPage, form.items.length) + ' of ' + form.items.length + ' items'"></span>
                                    <div class="flex items-center gap-1.5">
                                        <button
                                            type="button"
                                            @click="prevItemsPage()"
                                            :disabled="itemsPage <= 0"
                                            class="inline-flex h-7 items-center gap-1 rounded-lg border border-slate-200 bg-white px-2 text-[11px] font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                                        >
                                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m15 18-6-6 6-6"/></svg>
                                            <span>Prev</span>
                                        </button>
                                        <div class="flex items-center gap-1 px-1">
                                            <template x-for="p in itemsTotalPages()" :key="p">
                                                <button
                                                    type="button"
                                                    @click="goToItemsPage(p - 1)"
                                                    class="inline-flex h-6 min-w-[24px] items-center justify-center rounded-md px-1.5 text-[11px] font-semibold transition"
                                                    :class="itemsPage === (p - 1) ? 'bg-[#0025cc] text-white' : 'text-slate-500 hover:bg-slate-200/70 hover:text-slate-800'"
                                                    x-text="p"
                                                ></button>
                                            </template>
                                        </div>
                                        <button
                                            type="button"
                                            @click="nextItemsPage()"
                                            :disabled="itemsPage >= itemsTotalPages() - 1"
                                            class="inline-flex h-7 items-center gap-1 rounded-lg border border-slate-200 bg-white px-2 text-[11px] font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                                        >
                                            <span>Next</span>
                                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m9 18 6-6-6-6"/></svg>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>

                    {{-- Pinned Footer --}}
                    <div class="flex shrink-0 flex-wrap items-center justify-between gap-3 border-t border-slate-100 bg-slate-50/70 px-6 py-3.5">
                        <div class="flex items-baseline gap-2">
                            <span class="text-xs text-slate-500">Total</span>
                            <span class="text-base font-bold tabular-nums" :class="formTotal() > limit ? 'text-rose-600' : 'text-slate-900'">
                                ₱<span x-text="formTotal().toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })"></span>
                            </span>
                            <span class="text-[11px] text-slate-400">/ ₱{{ number_format((float) $limit, 2) }}</span>
                        </div>

                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                @click="attemptCloseFormModal()"
                                class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                @click="formSubmitAction = 'draft'"
                                :disabled="formTotal() > limit || formTotal() <= 0"
                                class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                            >
                                Save as Draft
                            </button>
                            <button
                                type="button"
                                @click="openSubmitConfirm()"
                                :disabled="formTotal() > limit || formTotal() <= 0"
                                class="rounded-xl bg-[#0025cc] px-5 py-2 text-xs font-semibold text-white transition hover:bg-[#001da8] disabled:cursor-not-allowed disabled:opacity-40"
                            >
                                Submit to Petty Cash Officer
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </template>

    {{-- ===================================================================== --}}
    {{-- SUBMIT LIQUIDATION MODAL                                              --}}
    {{-- ===================================================================== --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="liqModalOpen && activeRecord"
            x-transition.opacity
            @keydown.escape.window="liqModalOpen = false"
            @click.self="liqModalOpen = false"
            class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        >
            <div class="flex max-h-[92vh] w-full max-w-lg flex-col overflow-hidden rounded-2xl bg-white shadow-2xl" x-show="activeRecord">
                <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                    <div>
                        <h3 class="text-base font-semibold text-slate-900">Submit Petty Cash Liquidation</h3>
                        <p class="mt-0.5 text-xs text-slate-500" x-text="activeRecord ? (activeRecord.pc_form_number + ' · ' + (activeRecord.request_type === 'reimbursement' ? 'Reimbursement' : 'Petty Cash Advance')) : ''"></p>
                    </div>
                    <button type="button" @click="liqModalOpen = false" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100">
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>

                <form
                    :action="activeRecord ? (updateBaseUrl + '/' + activeRecord.pc_id + '/liquidate') : '#'"
                    method="POST"
                    enctype="multipart/form-data"
                    class="flex-1 overflow-y-auto px-6 py-5 space-y-4"
                >
                    @csrf
                    <input type="hidden" name="liquidation_signature" value="{{ $defaultSig }}">

                    <template x-if="activeRecord && activeRecord.verification_notes">
                        <div class="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-800">
                            <p class="font-semibold">Returned by Petty Cash Officer:</p>
                            <p class="mt-0.5" x-text="activeRecord.verification_notes"></p>
                        </div>
                    </template>

                    {{-- Financial Summary Card --}}
                    <div class="grid grid-cols-3 gap-2 rounded-xl border border-slate-200 bg-slate-50 p-3 text-center">
                        <div>
                            <p class="text-[10px] font-semibold uppercase text-slate-500">Funds Released</p>
                            <p class="mt-1 text-sm font-bold text-slate-900">
                                ₱<span x-text="liqReleasedAmount().toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })"></span>
                            </p>
                        </div>
                        <div>
                            <p class="text-[10px] font-semibold uppercase text-slate-500">Actual Spent</p>
                            <p class="mt-1 text-sm font-bold text-[#0025cc]">
                                ₱<span x-text="(Number(liq.actual_spent) || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })"></span>
                            </p>
                        </div>
                        <div>
                            <p class="text-[10px] font-semibold uppercase text-slate-500">Change to Return</p>
                            <p
                                class="mt-1 text-sm font-bold"
                                :class="liqChangeAmount() > 0 ? 'text-amber-700' : 'text-emerald-700'"
                            >
                                ₱<span x-text="liqChangeAmount().toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })"></span>
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-700">Actual Amount Spent (per OR) <span class="text-rose-500">*</span></label>
                            <input
                                type="number"
                                step="0.01"
                                min="0.01"
                                :max="liqReleasedAmount()"
                                name="actual_spent"
                                x-model="liq.actual_spent"
                                required
                                class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-900 focus:border-[#0025cc] focus:outline-none"
                            >
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-700">Official Receipt (OR) No. <span class="text-rose-500">*</span></label>
                            <input
                                type="text"
                                name="or_number"
                                data-no-max-limit
                                x-model="liq.or_number"
                                required
                                placeholder="e.g. OR-2026-00142"
                                class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-900 focus:border-[#0025cc] focus:outline-none"
                            >
                        </div>
                    </div>

                    <div x-show="liqChangeAmount() > 0" x-cloak class="rounded-xl border border-amber-200 bg-amber-50 p-3 space-y-2">
                        <p class="text-xs font-semibold text-amber-900">
                            Unspent Change to Return to Cashier: ₱<span x-text="liqChangeAmount().toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })"></span>
                        </p>
                        <div>
                            <label class="mb-1 block text-[11px] font-medium text-amber-800">Cashier Return Reference / OR No. (optional)</label>
                            <input
                                type="text"
                                name="change_or_number"
                                data-no-max-limit
                                x-model="liq.change_or_number"
                                placeholder="Acknowledgement or Cashier OR #"
                                class="w-full rounded-lg border border-amber-200 bg-white px-3 py-1.5 text-xs text-slate-900 focus:border-amber-500 focus:outline-none"
                            >
                        </div>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700">Liquidation Remarks</label>
                        <textarea
                            name="liquidation_notes"
                            x-model="liq.liquidation_notes"
                            rows="2"
                            placeholder="Optional notes on actual purchase or returned change..."
                            class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                        ></textarea>
                    </div>

                    {{-- Existing OR attachments (e.g. from Reimbursement) --}}
                    <template x-if="activeRecord && activeRecord.attachments && activeRecord.attachments.length > 0">
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                            <p class="mb-1.5 text-[11px] font-semibold text-slate-700">Already Attached Receipts</p>
                            <div class="space-y-1">
                                <template x-for="att in activeRecord.attachments" :key="att.id">
                                    <div class="flex items-center justify-between text-xs">
                                        <a :href="att.url" target="_blank" class="truncate font-medium text-[#0025cc] hover:underline" x-text="att.name"></a>
                                        <span class="text-[10px] uppercase text-slate-400" x-text="att.kind"></span>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>

                    @include('partials.multi-file-upload', [
                        'name' => 'liquidation_attachments[]',
                        'title' => 'Upload Official Receipt (OR)',
                        'subtitle' => 'Required if no OR is attached yet. Images or PDF · Max 5 MB each.',
                        'maxFiles' => 10,
                        'maxMb' => 5,
                        'accept' => '.pdf,.jpg,.jpeg,.png,.webp',
                        'class' => 'w-full overflow-hidden rounded-xl border border-slate-200 bg-white',
                    ])

                    <div class="flex items-center justify-end gap-2.5 border-t border-slate-100 pt-4">
                        <button type="button" @click="liqModalOpen = false" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Cancel</button>
                        <button type="submit" class="rounded-xl bg-emerald-600 px-5 py-2 text-xs font-semibold text-white hover:bg-emerald-700">
                            Submit Liquidation Report
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>

    {{-- ===================================================================== --}}
    {{-- VIEW DETAILS MODAL                                                    --}}
    {{-- ===================================================================== --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="viewModalOpen && activeRecord"
            x-transition.opacity
            @keydown.escape.window="viewModalOpen = false"
            @click.self="viewModalOpen = false"
            class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        >
            <div class="flex max-h-[92vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl" x-show="activeRecord">
                <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                    <div>
                        <h3 class="text-base font-semibold text-slate-900" x-text="activeRecord ? activeRecord.pc_form_number : ''"></h3>
                        <p class="mt-0.5 text-xs text-slate-500" x-text="activeRecord ? ((activeRecord.request_type === 'reimbursement' ? 'Reimbursement' : 'Petty Cash Advance') + ' · ' + activeRecord.status) : ''"></p>
                    </div>
                    <button type="button" @click="viewModalOpen = false" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100">
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>

                <template x-if="activeRecord">
                <div class="flex-1 overflow-y-auto px-6 py-5 space-y-4 text-xs">
                    <template x-if="activeRecord.review_notes">
                        <div class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-amber-900">
                            <p class="font-semibold">Petty Cash Officer Notes:</p>
                            <p class="mt-0.5" x-text="activeRecord.review_notes"></p>
                        </div>
                    </template>

                    <div class="grid grid-cols-2 gap-3 rounded-xl border border-slate-200 bg-slate-50/70 p-3.5 sm:grid-cols-3">
                        <div>
                            <p class="text-[10px] font-semibold uppercase text-slate-400">Type</p>
                            <p class="mt-0.5 font-semibold text-slate-800" x-text="activeRecord.request_type === 'reimbursement' ? 'Reimbursement' : 'Petty Cash Request'"></p>
                        </div>
                        <div>
                            <p class="text-[10px] font-semibold uppercase text-slate-400">Fund / Custodian</p>
                            <p class="mt-0.5 font-semibold text-slate-800" x-text="activeRecord.petty_cash_fund_name"></p>
                            <p class="text-[11px] text-slate-500" x-text="activeRecord.petty_cash_custodian_name || 'Petty Cash Officer'"></p>
                        </div>
                        <div>
                            <p class="text-[10px] font-semibold uppercase text-slate-400">Payee &amp; Date</p>
                            <p class="mt-0.5 font-semibold text-slate-800" x-text="activeRecord.payee_name"></p>
                            <p class="text-[11px] text-slate-500" x-text="activeRecord.expense_date"></p>
                        </div>
                    </div>

                    <div>
                        <p class="text-[11px] font-semibold uppercase text-slate-400">Purpose</p>
                        <p class="mt-1 text-slate-700" x-text="activeRecord.purpose"></p>
                    </div>

                    <div class="overflow-hidden rounded-xl border border-slate-200">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-50 text-[11px] font-semibold text-slate-500">
                                <tr>
                                    <th class="px-3 py-2">Item</th>
                                    <th class="px-3 py-2">Unit</th>
                                    <th class="px-3 py-2 text-right">Qty</th>
                                    <th x-show="activeRecord.request_type === 'reimbursement' || (activeRecord.items || []).some(it => Number(it.unit_cost) > 0)" class="px-3 py-2 text-right">Unit Cost</th>
                                    <th x-show="activeRecord.request_type === 'reimbursement' || (activeRecord.items || []).some(it => Number(it.unit_cost) > 0)" class="px-3 py-2 text-right">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <template x-for="(it, idx) in activeRecord.items" :key="idx">
                                    <tr>
                                        <td class="px-3 py-2 font-medium text-slate-800" x-text="it.item_description"></td>
                                        <td class="px-3 py-2 text-slate-600" x-text="it.unit"></td>
                                        <td class="px-3 py-2 text-right text-slate-700" x-text="it.quantity"></td>
                                        <td x-show="activeRecord.request_type === 'reimbursement' || (activeRecord.items || []).some(i => Number(i.unit_cost) > 0)" class="px-3 py-2 text-right text-slate-700">₱<span x-text="Number(it.unit_cost).toLocaleString('en-PH', {minimumFractionDigits:2, maximumFractionDigits:2})"></span></td>
                                        <td x-show="activeRecord.request_type === 'reimbursement' || (activeRecord.items || []).some(i => Number(i.unit_cost) > 0)" class="px-3 py-2 text-right font-semibold text-slate-900">₱<span x-text="Number(it.subtotal).toLocaleString('en-PH', {minimumFractionDigits:2, maximumFractionDigits:2})"></span></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                    {{-- Financial Reconciliation --}}
                    <div class="grid grid-cols-2 gap-3 rounded-xl border border-slate-200 bg-white p-3.5 sm:grid-cols-4">
                        <div>
                            <p class="text-[10px] font-semibold uppercase text-slate-400">Requested</p>
                            <p class="mt-0.5 font-bold text-slate-900">₱<span x-text="Number(activeRecord.total_amount).toLocaleString('en-PH', {minimumFractionDigits:2})"></span></p>
                        </div>
                        <div>
                            <p class="text-[10px] font-semibold uppercase text-slate-400">Released</p>
                            <p class="mt-0.5 font-bold text-slate-900" x-text="activeRecord.released_amount !== null ? ('₱' + Number(activeRecord.released_amount).toLocaleString('en-PH', {minimumFractionDigits:2})) : '—'"></p>
                        </div>
                        <div>
                            <p class="text-[10px] font-semibold uppercase text-slate-400">Actual Spent</p>
                            <p class="mt-0.5 font-bold text-[#0025cc]" x-text="activeRecord.actual_spent !== null ? ('₱' + Number(activeRecord.actual_spent).toLocaleString('en-PH', {minimumFractionDigits:2})) : '—'"></p>
                        </div>
                        <div>
                            <p class="text-[10px] font-semibold uppercase text-slate-400">Change Returned</p>
                            <p class="mt-0.5 font-bold text-emerald-700" x-text="activeRecord.change_returned !== null ? ('₱' + Number(activeRecord.change_returned).toLocaleString('en-PH', {minimumFractionDigits:2})) : '—'"></p>
                        </div>
                    </div>

                    <template x-if="activeRecord.or_number || activeRecord.change_or_number">
                        <div class="flex flex-wrap gap-4 text-xs text-slate-600">
                            <span x-show="activeRecord.or_number"><strong>OR No.:</strong> <span x-text="activeRecord.or_number"></span></span>
                            <span x-show="activeRecord.change_or_number"><strong>Cashier Return Ref:</strong> <span x-text="activeRecord.change_or_number"></span></span>
                        </div>
                    </template>

                    <template x-if="activeRecord.attachments && activeRecord.attachments.length > 0">
                        <div>
                            <p class="mb-1.5 text-[11px] font-semibold uppercase text-slate-400">Attachments / Official Receipts</p>
                            <div class="flex flex-wrap gap-2">
                                <template x-for="att in activeRecord.attachments" :key="att.id">
                                    <a :href="att.url" target="_blank" class="inline-flex items-center gap-1.5 rounded-lg border border-blue-200 bg-blue-50 px-3 py-1.5 text-xs font-semibold text-[#0025cc] hover:bg-blue-100">
                                        <i data-lucide="paperclip" class="h-3.5 w-3.5"></i>
                                        <span x-text="att.name"></span>
                                    </a>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
                </template>

                <div class="flex justify-end border-t border-slate-100 px-6 py-3.5">
                    <button type="button" @click="viewModalOpen = false" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Close</button>
                </div>
            </div>
        </div>
    </template>

    {{-- Remove Item Confirmation Modal --}}
    {{-- FLOATING AVE ITEM PICKER DROPDOWN --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="openItemPickerIdx !== null && formModalOpen"
            x-transition.opacity.duration.100ms
            @click.outside="openItemPickerIdx = null"
            @keydown.escape.window="if (openItemPickerIdx !== null) openItemPickerIdx = null"
            :style="itemPickerStyle"
            class="fixed z-[220] w-72 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-[0_18px_48px_rgba(15,23,42,0.22)]"
        >
            <div class="border-b border-slate-100 p-2.5">
                <input
                    type="text"
                    x-ref="pcItemSearchInput"
                    x-model="itemSearch"
                    placeholder="Search AVE items..."
                    class="w-full rounded-lg border border-blue-400 bg-white px-2.5 py-1.5 text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0025cc] focus:outline-none focus:ring-2 focus:ring-[#0025cc]/15"
                >
            </div>
            <div class="max-h-48 overflow-y-auto py-1">
                <template x-for="opt in filteredCatalogItems()" :key="opt.id">
                    <button
                        type="button"
                        @click="selectCatalogItem(openItemPickerIdx, opt.name)"
                        class="flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-xs transition hover:bg-slate-50"
                        :class="selectedItemNameForOpenPicker() === opt.name ? 'bg-blue-50/70 font-semibold text-[#0025cc]' : 'text-slate-700'"
                    >
                        <span class="truncate" x-text="opt.name"></span>
                        <span x-show="selectedItemNameForOpenPicker() === opt.name" class="text-[11px] font-bold">✓</span>
                    </button>
                </template>
                <div x-show="filteredCatalogItems().length === 0" class="px-3 py-3 text-center text-[11px] text-slate-400">
                    No matching AVE items found.
                </div>
            </div>
            <div class="border-t border-slate-100 bg-slate-50/80 p-2.5">
                <div class="mb-1.5 text-[10px] font-bold uppercase tracking-wider text-slate-400">Add New AVE Item</div>
                <div class="flex items-center gap-1.5">
                    <input
                        type="text"
                        x-model="newItemName"
                        @input="quickAddError = ''"
                        @keydown.enter.prevent="quickAddItem(openItemPickerIdx)"
                        placeholder="New AVE item name"
                        class="min-w-0 flex-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0025cc] focus:outline-none"
                    >
                    <button
                        type="button"
                        @click="quickAddItem(openItemPickerIdx)"
                        :disabled="quickAddSaving || !newItemName.trim()"
                        class="shrink-0 whitespace-nowrap rounded-lg px-3 py-1.5 text-xs font-semibold text-white transition disabled:cursor-not-allowed disabled:opacity-40"
                        :class="matchingExistingItem() ? 'bg-amber-600 hover:bg-amber-700' : 'bg-[#0025cc] hover:bg-[#001da8]'"
                        x-text="matchingExistingItem() ? 'Use existing' : (quickAddSaving ? '...' : 'Add')"
                    ></button>
                </div>
                <p x-show="matchingExistingItem()" x-cloak class="mt-1.5 text-[11px] font-medium text-amber-700">Already exists — click “Use existing” to select it.</p>
                <p x-show="!matchingExistingItem() && quickAddError" x-text="quickAddError" x-cloak class="mt-1 text-[11px] font-medium text-rose-600"></p>
            </div>
        </div>
    </template>

    {{-- FLOATING UNIT PICKER DROPDOWN --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="openUnitPickerIdx !== null && formModalOpen"
            x-transition.opacity.duration.100ms
            @click.outside="openUnitPickerIdx = null"
            @keydown.escape.window="if (openUnitPickerIdx !== null) openUnitPickerIdx = null"
            :style="unitPickerStyle"
            class="fixed z-[220] w-72 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-[0_18px_48px_rgba(15,23,42,0.22)]"
        >
            <div class="border-b border-slate-100 p-2.5">
                <input
                    type="text"
                    x-ref="pcUnitSearchInput"
                    x-model="unitSearch"
                    placeholder="Search units..."
                    class="w-full rounded-lg border border-blue-400 bg-white px-2.5 py-1.5 text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0025cc] focus:outline-none focus:ring-2 focus:ring-[#0025cc]/15"
                >
            </div>
            <div class="max-h-48 overflow-y-auto py-1">
                <template x-for="uName in filteredCatalogUnits()" :key="uName">
                    <button
                        type="button"
                        @click="selectCatalogUnit(openUnitPickerIdx, uName)"
                        class="flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-xs transition hover:bg-slate-50"
                        :class="selectedUnitNameForOpenPicker() === uName ? 'bg-blue-50/70 font-semibold text-[#0025cc]' : 'text-slate-700'"
                    >
                        <span class="truncate" x-text="uName"></span>
                        <span x-show="selectedUnitNameForOpenPicker() === uName" class="text-[11px] font-bold">✓</span>
                    </button>
                </template>
                <div x-show="filteredCatalogUnits().length === 0" class="px-3 py-3 text-center text-[11px] text-slate-400">
                    No matching units found.
                </div>
            </div>
            <div class="border-t border-slate-100 bg-slate-50/80 p-2.5">
                <div class="mb-1.5 text-[10px] font-bold uppercase tracking-wider text-slate-400">Add New Unit</div>
                <div class="flex items-center gap-1.5">
                    <input
                        type="text"
                        x-model="newUnitName"
                        @input="quickAddUnitError = ''"
                        @keydown.enter.prevent="quickAddUnit(openUnitPickerIdx)"
                        placeholder="New unit name"
                        class="min-w-0 flex-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0025cc] focus:outline-none"
                    >
                    <button
                        type="button"
                        @click="quickAddUnit(openUnitPickerIdx)"
                        :disabled="quickAddUnitSaving || !newUnitName.trim()"
                        class="shrink-0 whitespace-nowrap rounded-lg px-3 py-1.5 text-xs font-semibold text-white transition disabled:cursor-not-allowed disabled:opacity-40"
                        :class="matchingExistingUnit() ? 'bg-amber-600 hover:bg-amber-700' : 'bg-[#0025cc] hover:bg-[#001da8]'"
                        x-text="matchingExistingUnit() ? 'Use existing' : (quickAddUnitSaving ? '...' : 'Add')"
                    ></button>
                </div>
                <p x-show="matchingExistingUnit()" x-cloak class="mt-1.5 text-[11px] font-medium text-amber-700">Already exists — click “Use existing” to select it.</p>
                <p x-show="!matchingExistingUnit() && quickAddUnitError" x-text="quickAddUnitError" x-cloak class="mt-1 text-[11px] font-medium text-rose-600"></p>
            </div>
        </div>
    </template>

    <template x-teleport="body">
        <div
            x-cloak
            x-show="removeItemModalOpen"
            x-transition.opacity
            data-no-backdrop-close
            @keydown.escape.window="if (removeItemModalOpen) cancelRemoveItem()"
            @click.self="cancelRemoveItem()"
            class="fixed inset-0 z-[120] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        >
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
                <h3 class="text-base font-semibold text-slate-900">Remove this item?</h3>
                <p class="mt-1.5 text-xs text-slate-500">
                    <template x-if="pendingRemoveItemLabel()">
                        <span>Are you sure you want to remove "<span class="font-semibold text-slate-700" x-text="pendingRemoveItemLabel()"></span>" from the item breakdown?</span>
                    </template>
                    <template x-if="!pendingRemoveItemLabel()">
                        <span>This item row already has entered details. Are you sure you want to remove it?</span>
                    </template>
                </p>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" @click="cancelRemoveItem()" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50">Cancel</button>
                    <button type="button" @click="confirmRemoveItem()" class="rounded-xl bg-rose-600 px-4 py-2 text-xs font-semibold text-white transition hover:bg-rose-700">Remove Item</button>
                </div>
            </div>
        </div>
    </template>

    {{-- Discard Unsaved Changes Confirmation Modal --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="discardModalOpen"
            x-transition.opacity
            data-no-backdrop-close
            @keydown.escape.window="if (discardModalOpen) discardModalOpen = false"
            @click.self="discardModalOpen = false"
            class="fixed inset-0 z-[120] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        >
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
                <h3 class="text-base font-semibold text-slate-900">Discard unsaved changes?</h3>
                <p class="mt-1.5 text-xs text-slate-500">You have unsaved edits in this Petty Cash form. Closing now will discard them.</p>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" @click="discardModalOpen = false" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50">Keep Editing</button>
                    <button type="button" @click="discardModalOpen = false; formModalOpen = false; formDirty = false;" class="rounded-xl bg-rose-600 px-4 py-2 text-xs font-semibold text-white transition hover:bg-rose-700">Discard</button>
                </div>
            </div>
        </div>
    </template>

    {{-- Submit to Petty Cash Officer Confirmation Modal --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="submitConfirmOpen"
            x-transition.opacity
            data-no-backdrop-close
            @keydown.escape.window="if (submitConfirmOpen) submitConfirmOpen = false"
            @click.self="submitConfirmOpen = false"
            class="fixed inset-0 z-[120] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        >
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
                <h3 class="text-base font-semibold text-slate-900">Submit to Petty Cash Officer?</h3>
                <p class="mt-1.5 text-xs leading-relaxed text-slate-500">
                    Please confirm that all details are accurate. Once submitted, this request will be routed to the Petty Cash Officer for review and fund release.
                </p>
                <div class="mt-4 space-y-1.5 rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-500">Type</span>
                        <span class="font-semibold text-slate-800" x-text="form.request_type === 'reimbursement' ? 'Reimbursement (Already Paid)' : 'Petty Cash Request (Advance)'"></span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-500">AVE Items</span>
                        <span class="font-semibold text-slate-800" x-text="(form.items || []).length + ' item' + ((form.items || []).length === 1 ? '' : 's')"></span>
                    </div>
                    <div class="flex items-center justify-between gap-2 border-t border-slate-200 pt-1.5">
                        <span class="text-slate-500">Total Amount</span>
                        <span class="font-bold tabular-nums text-[#0025cc]" x-text="'₱' + formTotal().toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })"></span>
                    </div>
                </div>
                <div class="mt-5 flex justify-end gap-2">
                    <button
                        type="button"
                        @click="submitConfirmOpen = false"
                        class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        @click="confirmSubmitPc()"
                        class="rounded-xl bg-[#0025cc] px-4 py-2 text-xs font-semibold text-white transition hover:bg-[#001da8]"
                    >
                        Confirm &amp; Submit
                    </button>
                </div>
            </div>
        </div>
    </template>

    {{-- Create Receiving Report Confirmation Modal --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="createRrConfirmOpen && createRrRecord"
            x-transition.opacity
            data-no-backdrop-close
            @keydown.escape.window="if (createRrConfirmOpen) createRrConfirmOpen = false"
            @click.self="createRrConfirmOpen = false"
            class="fixed inset-0 z-[120] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        >
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl" x-show="createRrRecord">
                <h3 class="text-base font-semibold text-slate-900">Create Receiving Report?</h3>
                <p class="mt-1.5 text-xs leading-relaxed text-slate-500">
                    Make sure the AVE items have been purchased and delivered, and your Official Receipt is ready before creating the Receiving Report.
                </p>
                <div class="mt-4 space-y-1.5 rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-500">PCV No.</span>
                        <span class="font-semibold text-slate-800" x-text="createRrRecord ? createRrRecord.pc_form_number : ''"></span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-500">AVE Items</span>
                        <span class="font-semibold text-slate-800" x-text="createRrRecord ? ((createRrRecord.items || []).length + ' item' + ((createRrRecord.items || []).length === 1 ? '' : 's')) : ''"></span>
                    </div>
                    <div class="flex items-center justify-between gap-2 border-t border-slate-200 pt-1.5">
                        <span class="text-slate-500">Released Amount</span>
                        <span class="font-bold tabular-nums text-[#0025cc]" x-text="createRrRecord ? ('₱' + Number(createRrRecord.released_amount ?? createRrRecord.total_amount ?? 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })) : ''"></span>
                    </div>
                </div>
                <div class="mt-5 flex justify-end gap-2">
                    <button
                        type="button"
                        @click="createRrConfirmOpen = false"
                        class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                    >
                        Cancel
                    </button>
                    <a
                        :href="createRrRecord ? ('/purchaser/receiving-reports?selected_pc=' + createRrRecord.pc_id) : '#'"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-[#0025cc] px-4 py-2 text-xs font-semibold text-white transition hover:bg-[#001da8]"
                    >
                        <i data-lucide="package-check" class="h-3.5 w-3.5"></i>
                        <span>Proceed to Create RR</span>
                    </a>
                </div>
            </div>
        </div>
    </template>
</div>

<script>
function purchaserPettyCashPage(cfg) {
    return {
        records: cfg.records || {},
        catalogItems: Array.isArray(cfg.catalogItems) ? cfg.catalogItems : [],
        catalogUnits: Array.isArray(cfg.catalogUnits) ? cfg.catalogUnits : [],
        aveCategoryId: cfg.aveCategoryId || null,
        itemQuickStoreUrl: cfg.itemQuickStoreUrl || '',
        unitQuickStoreUrl: cfg.unitQuickStoreUrl || '',
        csrfToken: cfg.csrfToken || '',
        openItemPickerIdx: null,
        itemPickerStyle: '',
        itemSearch: '',
        newItemName: '',
        quickAddSaving: false,
        quickAddError: '',
        openUnitPickerIdx: null,
        unitPickerStyle: '',
        unitSearch: '',
        newUnitName: '',
        quickAddUnitSaving: false,
        quickAddUnitError: '',
        formError: '',
        limit: Number(cfg.limit || 1000),
        defaultFundName: cfg.defaultFundName || 'Main Petty Cash Fund',
        defaultCustodianName: cfg.defaultCustodianName || '',
        defaultPayee: cfg.defaultPayee || '',
        defaultDate: cfg.defaultDate || '',
        defaultSignature: cfg.defaultSignature || '',
        storeUrl: cfg.storeUrl,
        updateBaseUrl: cfg.updateBaseUrl,

        formModalOpen: false,
        discardModalOpen: false,
        removeItemModalOpen: false,
        submitConfirmOpen: false,
        createRrConfirmOpen: false,
        createRrRecord: null,
        pendingRemoveItemIdx: null,
        itemsPage: 0,
        itemsPerPage: 10,
        formDirty: false,
        formInitialSnapshot: '',
        formSubmitAction: 'submit',
        form: {
            pc_id: null,
            pc_form_number: '',
            request_type: 'advance',
            petty_cash_fund_name: '',
            petty_cash_custodian_name: '',
            expense_category: 'Office Supplies',
            purpose: '',
            payee_name: '',
            expense_date: '',
            or_number: '',
            requester_signature: '',
            items: [{ item_description: '', unit: 'pcs', quantity: 1, unit_cost: '' }],
            existingAttachments: [],
        },

        viewModalOpen: false,
        liqModalOpen: false,
        activeRecord: null,
        liq: {
            actual_spent: '',
            or_number: '',
            change_or_number: '',
            liquidation_notes: '',
        },

        init() {
            if (cfg.autoCreate) {
                this.openCreateModal(true);
            } else if (cfg.autoViewId && this.records[cfg.autoViewId]) {
                this.openViewModal(cfg.autoViewId);
            }
        },

        handleCurrencyKeydown(e, disp) {
            if (e.key === '.' && String(disp || '').includes('.')) {
                e.preventDefault();
                const dotIdx = String(disp).indexOf('.');
                e.target.setSelectionRange(dotIdx + 1, String(disp).length);
            }
        },
        handleCurrencyInput(e, maxIntDigits = 8) {
            const el = e.target;
            const val = String(el.value || '');
            const caret = typeof el.selectionStart === 'number' ? el.selectionStart : val.length;
            const dotPos = val.indexOf('.');
            const editingInt = dotPos === -1 || caret <= dotPos;

            let c = val.replace(/[^0-9.]/g, '');
            const d = c.indexOf('.');
            if (d !== -1) {
                c = c.slice(0, d + 1) + c.slice(d + 1).replace(/\./g, '').slice(0, 2);
            }
            const parts = c.split('.');
            const intRaw = (parts[0] || '').replace(/^0+(?=\d)/, '').slice(0, maxIntDigits);
            const hasDot = parts.length > 1;
            const decRaw = hasDot ? parts[1] : '00';

            if (!intRaw && (!hasDot || decRaw === '' || /^0+$/.test(decRaw))) {
                el.value = '';
                return { disp: '', raw: '' };
            }

            const intPart = intRaw || '0';
            const intFmt = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
            const disp = intFmt + '.' + decRaw;
            const raw = intPart + '.' + (decRaw || '00');

            el.value = disp;

            if (editingInt) {
                const rawBeforeCaret = val.slice(0, caret).replace(/[^0-9]/g, '').length;
                const targetDigits = Math.min(rawBeforeCaret, intPart.length);
                let newCaret = 0;
                let seen = 0;
                while (newCaret < intFmt.length && seen < targetDigits) {
                    if (/\d/.test(intFmt[newCaret])) seen++;
                    newCaret++;
                }
                el.setSelectionRange(newCaret, newCaret);
            } else {
                const decOffset = Math.max(0, caret - dotPos - 1);
                const newCaret = Math.min(disp.length, intFmt.length + 1 + decOffset);
                el.setSelectionRange(newCaret, newCaret);
            }

            return { disp, raw };
        },
        validatePcItems() {
            const emptyItemIdx = (this.form.items || []).findIndex(it => String(it.item_description || '').trim() === '');
            if (emptyItemIdx !== -1) {
                this.itemsPage = Math.floor(emptyItemIdx / this.itemsPerPage);
                this.formError = 'Please select or add an AVE item for row #' + (emptyItemIdx + 1) + '.';
                return false;
            }
            const emptyUnitIdx = (this.form.items || []).findIndex(it => String(it.unit || '').trim() === '');
            if (emptyUnitIdx !== -1) {
                this.itemsPage = Math.floor(emptyUnitIdx / this.itemsPerPage);
                this.formError = 'Please select or add a unit for row #' + (emptyUnitIdx + 1) + '.';
                return false;
            }
            this.formError = '';
            return true;
        },
        itemsTotalPages() {
            return Math.max(1, Math.ceil(((this.form.items || []).length) / this.itemsPerPage));
        },
        goToItemsPage(p) {
            this.openItemPickerIdx = null;
            this.openUnitPickerIdx = null;
            this.itemsPage = Math.max(0, Math.min(p, this.itemsTotalPages() - 1));
        },
        prevItemsPage() {
            this.goToItemsPage(this.itemsPage - 1);
        },
        nextItemsPage() {
            this.goToItemsPage(this.itemsPage + 1);
        },
        openSubmitConfirm() {
            this.formSubmitAction = 'submit';
            this.$nextTick(() => {
                const formEl = this.$refs.pcRequestForm;
                if (formEl && !formEl.reportValidity()) return;
                if (!this.validatePcItems()) return;
                if (this.formTotal() <= 0 || this.formTotal() > this.limit) return;
                this.submitConfirmOpen = true;
            });
        },
        confirmSubmitPc() {
            this.submitConfirmOpen = false;
            this.formSubmitAction = 'submit';
            this.$nextTick(() => {
                const formEl = this.$refs.pcRequestForm;
                if (formEl) formEl.submit();
            });
        },
        toggleItemPicker(idx, triggerEl) {
            this.openUnitPickerIdx = null;
            if (this.openItemPickerIdx === idx) { this.openItemPickerIdx = null; return; }
            this.openItemPickerIdx = idx;
            this.itemSearch = '';
            this.newItemName = '';
            this.quickAddError = '';
            if (triggerEl && typeof triggerEl.getBoundingClientRect === 'function') {
                const rect = triggerEl.getBoundingClientRect();
                const menuH = 310;
                const spaceBelow = window.innerHeight - rect.bottom;
                const openUp = spaceBelow < menuH && rect.top > spaceBelow;
                const top = openUp ? Math.max(12, rect.top - menuH - 6) : Math.min(window.innerHeight - 60, rect.bottom + 6);
                const left = Math.min(Math.max(12, rect.left), Math.max(12, window.innerWidth - 300));
                const width = Math.max(288, Math.round(rect.width));
                this.itemPickerStyle = 'top:' + Math.round(top) + 'px;left:' + Math.round(left) + 'px;width:' + width + 'px;';
            }
            this.$nextTick(() => { if (this.$refs.pcItemSearchInput) this.$refs.pcItemSearchInput.focus(); });
        },
        selectedItemNameForOpenPicker() {
            if (this.openItemPickerIdx === null || !this.form.items[this.openItemPickerIdx]) return '';
            return String(this.form.items[this.openItemPickerIdx].item_description || '');
        },
        filteredCatalogItems() {
            const q = String(this.itemSearch || '').trim().toLowerCase();
            if (!q) return this.catalogItems;
            return this.catalogItems.filter(it => String(it.name || '').toLowerCase().includes(q));
        },
        selectCatalogItem(idx, name) {
            if (!this.form.items[idx]) return;
            this.form.items[idx].item_description = name;
            this.formDirty = true;
            this.formError = '';
            this.openItemPickerIdx = null;
        },
        matchingExistingItem() {
            const norm = String(this.newItemName || '').trim().replace(/\s+/g, ' ').toLowerCase();
            if (!norm) return null;
            return (this.catalogItems || []).find(it => String(it.name || '').trim().replace(/\s+/g, ' ').toLowerCase() === norm) || null;
        },
        async quickAddItem(idx) {
            const existing = this.matchingExistingItem();
            if (existing) {
                this.selectCatalogItem(idx, existing.name);
                this.newItemName = '';
                this.quickAddError = '';
                return;
            }
            const name = String(this.newItemName || '').trim();
            if (!name || this.quickAddSaving || !this.itemQuickStoreUrl) return;
            this.quickAddSaving = true;
            this.quickAddError = '';
            try {
                const payload = { item_name: name };
                if (this.aveCategoryId) payload.item_category_id = this.aveCategoryId;
                const res = await fetch(this.itemQuickStoreUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrfToken },
                    body: JSON.stringify(payload),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) { this.quickAddError = (data && data.message) ? data.message : 'Could not add item.'; return; }
                const label = String(data.label || name);
                const id = String(data.id || ('tmp-' + Date.now()));
                if (!this.catalogItems.some(it => String(it.name || '').toLowerCase() === label.toLowerCase())) {
                    this.catalogItems.push({ id, name: label });
                    this.catalogItems.sort((a, b) => String(a.name).localeCompare(String(b.name)));
                }
                this.selectCatalogItem(idx, label);
                this.newItemName = '';
            } catch (e) {
                this.quickAddError = 'Network error while adding item.';
            } finally {
                this.quickAddSaving = false;
            }
        },
        toggleUnitPicker(idx, triggerEl) {
            this.openItemPickerIdx = null;
            if (this.openUnitPickerIdx === idx) { this.openUnitPickerIdx = null; return; }
            this.openUnitPickerIdx = idx;
            this.unitSearch = '';
            this.newUnitName = '';
            this.quickAddUnitError = '';
            if (triggerEl && typeof triggerEl.getBoundingClientRect === 'function') {
                const rect = triggerEl.getBoundingClientRect();
                const menuH = 310;
                const spaceBelow = window.innerHeight - rect.bottom;
                const openUp = spaceBelow < menuH && rect.top > spaceBelow;
                const top = openUp ? Math.max(12, rect.top - menuH - 6) : Math.min(window.innerHeight - 60, rect.bottom + 6);
                const left = Math.min(Math.max(12, rect.left), Math.max(12, window.innerWidth - 300));
                this.unitPickerStyle = 'top:' + Math.round(top) + 'px;left:' + Math.round(left) + 'px;width:288px;';
            }
            this.$nextTick(() => { if (this.$refs.pcUnitSearchInput) this.$refs.pcUnitSearchInput.focus(); });
        },
        selectedUnitNameForOpenPicker() {
            if (this.openUnitPickerIdx === null || !this.form.items[this.openUnitPickerIdx]) return '';
            return String(this.form.items[this.openUnitPickerIdx].unit || '');
        },
        filteredCatalogUnits() {
            const q = String(this.unitSearch || '').trim().toLowerCase();
            if (!q) return this.catalogUnits;
            return this.catalogUnits.filter(u => String(u || '').toLowerCase().includes(q));
        },
        selectCatalogUnit(idx, name) {
            if (!this.form.items[idx]) return;
            this.form.items[idx].unit = name;
            this.formDirty = true;
            this.formError = '';
            this.openUnitPickerIdx = null;
        },
        matchingExistingUnit() {
            const norm = String(this.newUnitName || '').trim().replace(/\s+/g, ' ').toLowerCase();
            if (!norm) return null;
            return (this.catalogUnits || []).find(u => String(u || '').trim().replace(/\s+/g, ' ').toLowerCase() === norm) || null;
        },
        async quickAddUnit(idx) {
            const existing = this.matchingExistingUnit();
            if (existing) {
                this.selectCatalogUnit(idx, existing);
                this.newUnitName = '';
                this.quickAddUnitError = '';
                return;
            }
            const name = String(this.newUnitName || '').trim();
            if (!name || this.quickAddUnitSaving || !this.unitQuickStoreUrl) return;
            this.quickAddUnitSaving = true;
            this.quickAddUnitError = '';
            try {
                const res = await fetch(this.unitQuickStoreUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrfToken },
                    body: JSON.stringify({ uom_name: name }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) { this.quickAddUnitError = (data && data.message) ? data.message : 'Could not add unit.'; return; }
                const label = String(data.label || name);
                if (!this.catalogUnits.some(u => String(u || '').toLowerCase() === label.toLowerCase())) {
                    this.catalogUnits.push(label);
                    this.catalogUnits.sort((a, b) => String(a).localeCompare(String(b)));
                }
                this.selectCatalogUnit(idx, label);
                this.newUnitName = '';
            } catch (e) {
                this.quickAddUnitError = 'Network error while adding unit.';
            } finally {
                this.quickAddUnitSaving = false;
            }
        },
        openCreateModal(checkPrefill = false) {
            this.form = {
                pc_id: null,
                pc_form_number: '',
                request_type: 'advance',
                petty_cash_fund_name: this.defaultFundName,
                petty_cash_custodian_name: this.defaultCustodianName,
                expense_category: 'Office Supplies',
                purpose: '',
                payee_name: this.defaultPayee,
                expense_date: this.defaultDate,
                or_number: '',
                requested_amount: '',
                requester_signature: this.defaultSignature,
                items: [{ item_description: '', unit: 'pcs', quantity: 1, unit_cost: '' }],
                existingAttachments: [],
            };

            if (checkPrefill) {
                try {
                    const raw = sessionStorage.getItem('prism_pc_prefill');
                    if (raw) {
                        const data = JSON.parse(raw);
                        if (data.purpose) this.form.purpose = data.purpose;
                        if (Array.isArray(data.items) && data.items.length > 0) {
                            this.form.items = data.items;
                        }
                        sessionStorage.removeItem('prism_pc_prefill');
                    }
                } catch (e) {}
            }

            this.formInitialSnapshot = JSON.stringify(this.form);
            this.formDirty = false;
            this.discardModalOpen = false;
            this.removeItemModalOpen = false;
            this.submitConfirmOpen = false;
            this.pendingRemoveItemIdx = null;
            this.itemsPage = 0;
            this.formModalOpen = true;
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },

        openEditModal(id) {
            const rec = this.records[id];
            if (!rec) return;
            this.form = {
                pc_id: rec.pc_id,
                pc_form_number: rec.pc_form_number,
                request_type: rec.request_type,
                petty_cash_fund_name: rec.petty_cash_fund_name || this.defaultFundName,
                petty_cash_custodian_name: rec.petty_cash_custodian_name || this.defaultCustodianName,
                expense_category: rec.expense_category || 'Office Supplies',
                purpose: rec.purpose || '',
                payee_name: rec.payee_name || this.defaultPayee,
                expense_date: rec.expense_date || this.defaultDate,
                or_number: rec.or_number || '',
                requested_amount: rec.total_amount ? Number(rec.total_amount).toFixed(2) : '',
                requester_signature: this.defaultSignature,
                items: (rec.items && rec.items.length > 0)
                    ? rec.items.map(i => ({ ...i }))
                    : [{ item_description: '', unit: 'pcs', quantity: 1, unit_cost: '' }],
                existingAttachments: (rec.attachments || []).filter(a => a.kind === 'request'),
            };
            this.formInitialSnapshot = JSON.stringify(this.form);
            this.formDirty = false;
            this.discardModalOpen = false;
            this.removeItemModalOpen = false;
            this.submitConfirmOpen = false;
            this.pendingRemoveItemIdx = null;
            this.itemsPage = 0;
            this.formModalOpen = true;
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },

        hasPendingChanges() {
            return this.formDirty || (this.formInitialSnapshot !== '' && JSON.stringify(this.form) !== this.formInitialSnapshot);
        },

        attemptCloseFormModal() {
            if (this.hasPendingChanges()) {
                this.discardModalOpen = true;
            } else {
                this.formModalOpen = false;
            }
        },

        itemHasActions(item) {
            if (!item) return false;
            const desc = String(item.item_description || '').trim();
            const unit = String(item.unit || '').trim().toLowerCase();
            const qty = Number(item.quantity);
            const cost = String(item.unit_cost ?? '').trim();
            return desc !== ''
                || (unit !== '' && unit !== 'pcs')
                || (!Number.isNaN(qty) && qty !== 1)
                || (cost !== '' && Number(cost) > 0);
        },

        addItem() {
            this.form.items.push({ item_description: '', unit: 'pcs', quantity: 1, unit_cost: '' });
            this.itemsPage = Math.max(0, this.itemsTotalPages() - 1);
            this.openItemPickerIdx = null;
            this.openUnitPickerIdx = null;
            this.formDirty = true;
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },

        requestRemoveItem(idx) {
            if (this.form.items.length <= 1) return;
            const item = this.form.items[idx];
            if (this.itemHasActions(item)) {
                this.pendingRemoveItemIdx = idx;
                this.removeItemModalOpen = true;
                return;
            }
            this.confirmRemoveItem(idx);
        },

        confirmRemoveItem(idx = null) {
            const targetIdx = idx !== null ? idx : this.pendingRemoveItemIdx;
            if (targetIdx === null || targetIdx === undefined || this.form.items.length <= 1) {
                this.cancelRemoveItem();
                return;
            }
            this.form.items.splice(targetIdx, 1);
            this.itemsPage = Math.min(this.itemsPage, Math.max(0, this.itemsTotalPages() - 1));
            this.formDirty = true;
            this.pendingRemoveItemIdx = null;
            this.removeItemModalOpen = false;
        },

        cancelRemoveItem() {
            this.pendingRemoveItemIdx = null;
            this.removeItemModalOpen = false;
        },

        pendingRemoveItemLabel() {
            if (this.pendingRemoveItemIdx === null) return '';
            const item = this.form.items[this.pendingRemoveItemIdx];
            return item ? String(item.item_description || '').trim() : '';
        },

        formTotal() {
            if (this.form.request_type === 'advance') {
                const amt = parseFloat(this.form.requested_amount);
                return !Number.isNaN(amt) && amt > 0 ? Math.round(amt * 100) / 100 : 0;
            }
            return Math.round(
                (this.form.items || []).reduce((sum, it) => sum + ((Number(it.quantity) || 0) * (Number(it.unit_cost) || 0)), 0) * 100
            ) / 100;
        },

        openViewModal(id) {
            this.activeRecord = this.records[id] || null;
            this.viewModalOpen = !!this.activeRecord;
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },

        openCreateRrConfirm(id) {
            this.createRrRecord = this.records[id] || null;
            if (!this.createRrRecord) return;
            this.createRrConfirmOpen = true;
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },

        openLiquidationModal(id) {
            const rec = this.records[id];
            if (!rec) return;
            this.activeRecord = rec;
            this.liq = {
                actual_spent: rec.actual_spent !== null
                    ? rec.actual_spent
                    : (rec.request_type === 'reimbursement' ? (rec.released_amount ?? rec.total_amount) : ''),
                or_number: rec.or_number || '',
                change_or_number: rec.change_or_number || '',
                liquidation_notes: rec.liquidation_notes || '',
            };
            this.liqModalOpen = true;
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },

        liqReleasedAmount() {
            if (!this.activeRecord) return 0;
            return Number(this.activeRecord.released_amount ?? this.activeRecord.total_amount ?? 0);
        },

        liqChangeAmount() {
            const diff = this.liqReleasedAmount() - (Number(this.liq.actual_spent) || 0);
            return diff > 0 ? Math.round(diff * 100) / 100 : 0;
        },
    };
}
</script>
@endsection
