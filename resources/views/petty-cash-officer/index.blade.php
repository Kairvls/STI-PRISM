@extends('layouts.petty-cash-layout')

@section('title', 'Petty Cash Officer')

@section('content')
@php
    $defaultSig = (string) (optional($savedSignatures->first())->preview_url ?? '');
    $recordsJson = $requests->map(function ($r) {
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
            'expense_date' => $r->expense_date ? \Carbon\Carbon::parse($r->expense_date)->format('M d, Y') : '—',
            'total_amount' => (float) $r->total_amount,
            'released_amount' => $r->released_amount !== null ? (float) $r->released_amount : null,
            'actual_spent' => $r->actual_spent !== null ? (float) $r->actual_spent : null,
            'change_returned' => $r->change_returned !== null ? (float) $r->change_returned : null,
            'or_number' => (string) ($r->or_number ?? ''),
            'change_or_number' => (string) ($r->change_or_number ?? ''),
            'liquidation_notes' => (string) ($r->liquidation_notes ?? ''),
            'release_notes' => (string) ($r->release_notes ?? ''),
            'verification_notes' => (string) ($r->verification_notes ?? ''),
            'requester_name' => (string) ($r->requester_name ?? ''),
            'approver_name' => $r->approver_name,
            'approved_at' => $r->approved_at ? \Carbon\Carbon::parse($r->approved_at)->format('M d, Y h:i A') : '—',
            'released_at' => $r->released_at ? \Carbon\Carbon::parse($r->released_at)->format('M d, Y h:i A') : null,
            'liquidated_at' => $r->liquidated_at ? \Carbon\Carbon::parse($r->liquidated_at)->format('M d, Y h:i A') : null,
            'verified_at' => $r->verified_at ? \Carbon\Carbon::parse($r->verified_at)->format('M d, Y h:i A') : null,
            'rr_id' => $r->rr_id ?? null,
            'rr_form_number' => (string) ($r->rr_form_number ?? ''),
            'rr_status' => (string) ($r->rr_status ?? ''),
            'rr_or_number' => (string) ($r->rr_or_number ?? ''),
            'rr_or_attachment_name' => (string) ($r->rr_or_attachment_name ?? ''),
            'rr_or_attachment_url' => (string) ($r->rr_or_attachment_url ?? ''),
            'liq_id' => $r->liq_id ?? null,
            'liq_form_number' => (string) ($r->liq_form_number ?? ''),
            'liq_status' => (string) ($r->liq_status ?? ''),
            'liq_with_accounting' => (bool) ($r->liq_with_accounting ?? false),
            'items' => $r->items->map(fn ($it) => [
                'item_id' => (int) ($it->item_id ?? 0),
                'item_description' => (string) $it->item_description,
                'unit' => (string) $it->unit,
                'quantity' => (float) $it->quantity,
                'unit_cost' => (float) $it->unit_cost,
                'subtotal' => (float) $it->subtotal,
                'brand' => (string) ($it->brand ?? ''),
                'supplier_name' => (string) ($it->supplier_name ?? ''),
                'serial_number' => (string) ($it->serial_number ?? ''),
            ])->values()->all(),
            'attachments' => collect($r->all_attachments)->map(fn ($att) => [
                'id' => (int) $att->attachment_id,
                'kind' => (string) $att->attachment_kind,
                'name' => (string) $att->original_name,
                'url' => route('petty-cash.attachment', ['id' => $r->pc_id, 'attachmentId' => $att->attachment_id]),
            ])->when(! empty($r->rr_or_attachment_name) && ! empty($r->rr_or_attachment_url), function ($col) use ($r) {
                return $col->push([
                    'id' => 'rr-or-'.(int) $r->rr_id,
                    'kind' => 'rr_or',
                    'name' => $r->rr_or_attachment_name.' (from '.$r->rr_form_number.')',
                    'url' => $r->rr_or_attachment_url,
                ]);
            })->values()->all(),
        ];
    })->keyBy('pc_id')->all();
@endphp

<div
    x-data="pettyCashOfficerPage({
        records: @js($recordsJson),
        baseUrl: @js(url('/petty-cash')),
        defaultSignature: @js($defaultSig),
        currentLimit: {{ (float) $limit }},
        autoViewId: {{ (int) request('view_pc', 0) }},
    })"
    class="space-y-5"
>
    {{-- Header Strip --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="inline-flex flex-wrap items-center gap-1 rounded-2xl border border-slate-200 bg-white p-1">
            @foreach([
                'all' => ['All', $counts['all']],
                'release' => ['Fund Release Queue', $counts['release']],
                'liquidation' => ['For Liquidation', $counts['liquidation']],
                'completed' => ['Liquidated', $counts['completed']],
            ] as $key => [$label, $cnt])
                <a
                    href="{{ route('petty-cash.index', ['tab' => $key]) }}"
                    class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-semibold transition {{ $tab === $key ? 'bg-[#0025cc] text-white' : 'text-slate-600 hover:bg-slate-100' }}"
                >
                    <span>{{ $label }}</span>
                    <span class="rounded-full px-1.5 py-0.5 text-[10px] {{ $tab === $key ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600' }}">{{ $cnt }}</span>
                </a>
            @endforeach
        </div>

        <button
            type="button"
            @click="settingsModalOpen = true; settingsTab = 'settings'; $nextTick(() => window.lucide && window.lucide.createIcons())"
            class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-800 shadow-sm transition hover:bg-slate-50"
        >
            <i data-lucide="sliders-horizontal" class="h-4 w-4 text-[#0025cc]"></i>
            <span>Petty Cash Limit: ₱{{ number_format((float) $limit, 2) }}</span>
        </button>
    </div>

    @if(session('success'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-medium text-emerald-800">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-medium text-rose-800">{{ session('error') }}</div>
    @endif

    {{-- Main Table --}}
    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
            <div>
                <h2 class="text-sm font-semibold text-slate-900">Petty Cash &amp; Reimbursements</h2>
                <p class="mt-0.5 text-[11px] text-slate-500">Fund: {{ $fundName }}{{ $custodianName ? ' · Custodian: '.$custodianName : '' }}</p>
            </div>
            @php
                $officerStatusOptions = [
                    'Submitted' => 'Pending',
                    'Approved' => 'Approved',
                    'Ready for Release' => 'Ready for Release',
                    'Released' => 'Released',
                    'Liquidation Submitted' => 'Accounting Review',
                    'Liquidation Revision' => 'Liquidation Revision',
                    'Minor Revision' => 'For Revision',
                    'Completed' => 'Liquidated',
                    'Rejected' => 'Rejected',
                ];
                $officerDateFilter = trim((string) ($dateFilter ?? request('date', '')));
                $officerTypeFilter = (string) ($typeFilter ?? request('type', 'all'));
                $officerStatusFilter = (string) ($statusFilter ?? request('status', 'all'));
            @endphp
            <form method="GET" action="{{ route('petty-cash.index') }}" class="flex flex-wrap items-center gap-2">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <input
                    type="text"
                    name="search"
                    value="{{ $search }}"
                    placeholder="Search PCV #, payee, OR#..."
                    class="w-52 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs focus:border-[#0025cc] focus:bg-white focus:outline-none"
                >
                <select name="type" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-700 focus:border-[#0025cc] focus:outline-none">
                    <option value="all" {{ $officerTypeFilter === 'all' ? 'selected' : '' }}>All types</option>
                    <option value="advance" {{ $officerTypeFilter === 'advance' ? 'selected' : '' }}>Petty Cash</option>
                    <option value="reimbursement" {{ $officerTypeFilter === 'reimbursement' ? 'selected' : '' }}>Reimbursement</option>
                </select>
                <select name="status" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-700 focus:border-[#0025cc] focus:outline-none">
                    <option value="all" {{ $officerStatusFilter === 'all' ? 'selected' : '' }}>All statuses</option>
                    @foreach($officerStatusOptions as $stVal => $stLabel)
                        <option value="{{ $stVal }}" {{ $officerStatusFilter === $stVal ? 'selected' : '' }}>{{ $stLabel }}</option>
                    @endforeach
                </select>
                <div class="relative inline-flex items-center" x-data="{ officerDate: @js($officerDateFilter) }">
                    <button
                        type="button"
                        @click="
                            const input = $refs.officerDateInput;
                            if (!input) return;
                            try {
                                if (typeof input.showPicker === 'function') input.showPicker();
                                else { input.focus(); input.click(); }
                            } catch (e) { input.focus(); }
                        "
                        :class="officerDate !== '' ? 'border-[#0025cc] bg-blue-50 text-[#0025cc]' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50 hover:text-slate-900'"
                        class="inline-flex h-[34px] w-[34px] items-center justify-center rounded-xl border transition"
                        :title="officerDate !== '' ? ('Date: ' + officerDate + ' — click to change') : 'Filter by date'"
                        aria-label="Filter by date"
                    >
                        <i data-lucide="calendar" class="h-4 w-4"></i>
                    </button>
                    <input
                        type="date"
                        name="date"
                        x-ref="officerDateInput"
                        x-model="officerDate"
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
                        x-show="officerDate !== ''"
                        x-cloak
                        @click="
                            officerDate = '';
                            if ($refs.officerDateInput) $refs.officerDateInput.value = '';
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
                @if($search !== '' || $officerTypeFilter !== 'all' || $officerStatusFilter !== 'all' || $officerDateFilter !== '')
                    <a
                        href="{{ route('petty-cash.index', ['tab' => $tab]) }}"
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
                        <th class="px-2.5 py-3">Post-Release</th>
                        <th class="px-2.5 py-3">Expense Date</th>
                        <th class="px-2.5 py-3">Status</th>
                        <th class="py-3 pl-2.5 pr-4 text-center">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($requests as $r)
                        <tr class="transition hover:bg-slate-50/70">
                            <td class="whitespace-nowrap py-3 pl-4 pr-2.5">
                                <div class="font-semibold text-slate-900">{{ $r->pc_form_number }}</div>
                                <div class="mt-0.5 text-[10px] text-slate-400">{{ $r->submitted_at ? ('Submitted ' . \Carbon\Carbon::parse($r->submitted_at)->format('M d, Y')) : ($r->approved_at ? ('Approved ' . \Carbon\Carbon::parse($r->approved_at)->format('M d, Y')) : '—') }}</div>
                            </td>
                            <td class="whitespace-nowrap px-2.5 py-3">
                                @if($r->request_type === 'reimbursement')
                                    <span class="rounded-full bg-purple-50 px-2 py-0.5 text-[10px] font-semibold text-purple-700">Reimbursement</span>
                                @else
                                    <span class="rounded-full bg-blue-50 px-2 py-0.5 text-[10px] font-semibold text-blue-700">Petty Cash</span>
                                @endif
                            </td>
                            <td class="max-w-[155px] px-2.5 py-3">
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
                            <td class="whitespace-nowrap px-2.5 py-3">
                                @php
                                    $isReimb = strtolower((string) ($r->request_type ?? '')) === 'reimbursement';
                                    $rrAccepted = !empty($r->rr_id) && in_array($r->rr_status, ['Completed', 'Accepted'], true);
                                    $rrIncomplete = !empty($r->rr_id) && $r->rr_status === 'Incomplete';
                                    $rrInReview = !empty($r->rr_id) && in_array($r->rr_status, ['Pending', 'Submitted', 'Resubmitted', 'Under Review', 'In Review'], true);
                                    $rrDisplayStatus = ($rrAccepted && $r->status !== 'Completed') ? 'Verified' : $r->rr_status;
                                @endphp
                                @if(!empty($r->rr_id))
                                    <div class="mb-1">
                                        <span class="inline-flex items-center rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-700">
                                            {{ $r->rr_form_number }} · {{ $rrDisplayStatus }}
                                        </span>
                                    </div>
                                @endif
                                @if(!empty($r->liq_id))
                                    <div>
                                        <span class="inline-flex items-center rounded-md bg-indigo-50 px-1.5 py-0.5 text-[10px] font-semibold text-indigo-700">
                                            {{ $r->liq_form_number }} · {{ $r->liq_status }}
                                        </span>
                                    </div>
                                @endif
                                @if(empty($r->rr_id) && empty($r->liq_id))
                                    <span class="text-[11px] text-slate-400">{{ $r->status === 'Released' ? 'Awaiting RR' : 'Pending' }}</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-2.5 py-3 text-[11px] text-slate-700">
                                {{ $r->expense_date ? \Carbon\Carbon::parse($r->expense_date)->format('M d, Y') : ($r->submitted_at ? \Carbon\Carbon::parse($r->submitted_at)->format('M d, Y') : '—') }}
                            </td>
                            <td class="whitespace-nowrap px-2.5 py-3">
                                @php
                                    [$stCls, $stDot, $stLabel, $stSub, $stSubCls] = match ($r->status) {
                                        'Submitted' => $isReimb
                                            ? ['bg-amber-50 text-amber-700', 'bg-amber-500', 'For Reimbursement', 'Verify OR & reimburse', 'text-slate-500']
                                            : ['bg-amber-50 text-amber-700', 'bg-amber-500', 'For Release', 'Review & release cash', 'text-slate-500'],
                                        'Approved' => $isReimb
                                            ? ['bg-indigo-50 text-indigo-700', 'bg-indigo-500', 'Approved', 'Prepare reimbursement payout', 'text-slate-500']
                                            : ['bg-indigo-50 text-indigo-700', 'bg-indigo-500', 'Approved', 'Prepare & release cash', 'text-slate-500'],
                                        'Ready for Release' => ['bg-violet-50 text-violet-700', 'bg-violet-500', 'Ready for Pickup', $isReimb ? 'Awaiting claimant pickup' : 'Awaiting employee pickup', 'text-violet-700'],
                                        'Released' => $rrAccepted
                                            ? ($isReimb
                                                ? ['bg-blue-50 text-[#0025cc]', 'bg-[#0025cc]', 'For Accounting', 'RR verified · Submit to Accounting', 'text-emerald-700']
                                                : ['bg-blue-50 text-[#0025cc]', 'bg-[#0025cc]', 'For Liquidation', 'RR verified · Ready to liquidate', 'text-emerald-700'])
                                            : ($rrIncomplete
                                                ? ['bg-amber-50 text-amber-800', 'bg-amber-500', 'Partial Receive', 'With Back Order', 'text-amber-700']
                                                : ($rrInReview
                                                    ? ['bg-sky-50 text-sky-700', 'bg-sky-500', 'For Second Count', 'With Receiving Officer', 'text-slate-500']
                                                    : ($isReimb
                                                        ? ['bg-amber-50 text-amber-800', 'bg-amber-500', 'Reimbursed', 'Awaiting Receiving Report', 'text-slate-500']
                                                        : ['bg-amber-50 text-amber-800', 'bg-amber-500', 'Cash Released', 'Awaiting Receiving Report', 'text-slate-500']))),
                                        'Liquidation Submitted' => ['bg-sky-50 text-sky-700', 'bg-sky-500', 'Accounting Review', 'Submitted to Accounting', 'text-slate-500'],
                                        'Liquidation Revision' => ['bg-rose-50 text-rose-700', 'bg-rose-500', 'Liquidation Revision', 'Returned by Accounting · Revise', 'text-rose-600'],
                                        'Minor Revision' => ['bg-amber-50 text-amber-800', 'bg-amber-500', 'For Revision', 'Returned to Purchaser', 'text-slate-500'],
                                        'Rejected' => ['bg-rose-50 text-rose-700', 'bg-rose-500', 'Rejected', 'Request declined', 'text-slate-500'],
                                        'Completed' => ['bg-emerald-50 text-emerald-700', 'bg-emerald-500', $isReimb ? 'Completed' : 'Liquidated', 'Verified by Accounting', 'text-emerald-700'],
                                        default => ['bg-slate-100 text-slate-700', 'bg-slate-400', $r->status, '', 'text-slate-500'],
                                    };
                                @endphp
                                <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $stCls }}">
                                    <span class="h-1.5 w-1.5 rounded-full {{ $stDot }}"></span>
                                    <span>{{ $stLabel }}</span>
                                </span>
                                @if($stSub !== '')
                                    <div class="mt-1 text-[10px] font-medium {{ $stSubCls }}">{{ $stSub }}</div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap py-3 pl-2.5 pr-4">
                                <div class="flex items-center justify-center gap-1.5">
                                    <button
                                        type="button"
                                        @click="openViewModal({{ (int) $r->pc_id }})"
                                        class="inline-flex h-7 w-7 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-50"
                                        title="View details"
                                    >
                                        <i data-lucide="eye" class="h-3.5 w-3.5"></i>
                                    </button>

                                    @if(in_array($r->status, ['Submitted', 'Approved'], true))
                                        <button
                                            type="button"
                                            @click="openReadyModal({{ (int) $r->pc_id }})"
                                            class="rounded-lg border border-violet-200 bg-violet-50 px-2 py-1 text-[11px] font-semibold text-violet-700 hover:bg-violet-100"
                                        >
                                            Ready
                                        </button>
                                    @endif

                                    @if(in_array($r->status, ['Submitted', 'Approved', 'Ready for Release'], true))
                                        <button
                                            type="button"
                                            @click="openReleaseModal({{ (int) $r->pc_id }})"
                                            class="inline-flex items-center gap-1 rounded-lg bg-[#0025cc] px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-[#001da8]"
                                        >
                                            <i data-lucide="banknote" class="h-3.5 w-3.5"></i>
                                            <span>{{ $r->status === 'Ready for Release' ? ($isReimb ? 'Confirm Payout' : 'Confirm Pickup') : ($isReimb ? 'Reimburse' : 'Release') }}</span>
                                        </button>
                                    @endif

                                    @if(in_array($r->status, ['Released', 'Liquidation Revision'], true) && !empty($r->rr_id) && in_array($r->rr_status, ['Completed', 'Accepted'], true))
                                        <button
                                            type="button"
                                            @click="openOfficerLiqModal({{ (int) $r->pc_id }})"
                                            class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-emerald-700"
                                        >
                                            <i data-lucide="file-check-2" class="h-3.5 w-3.5"></i>
                                            <span>{{ $r->status === 'Liquidation Revision' ? 'Revise' : ($isReimb ? 'Submit' : 'Liquidate') }}</span>
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-12 text-center text-xs text-slate-400">No petty cash records in this queue.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- ===================================================================== --}}
    {{-- MARK READY FOR RELEASE CONFIRMATION MODAL                             --}}
    {{-- ===================================================================== --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="readyModalOpen && active"
            x-transition.opacity
            @keydown.escape.window="readyModalOpen = false"
            @click.self="readyModalOpen = false"
            class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        >
            <div class="w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-2xl" x-show="active">
                <div class="border-b border-slate-100 px-6 py-4">
                    <h3 class="text-base font-semibold text-slate-900">Mark Ready for Pickup?</h3>
                    <p class="mt-0.5 text-xs text-slate-500" x-text="active ? (active.pc_form_number + ' · ' + active.payee_name) : ''"></p>
                </div>

                <form :action="active ? (baseUrl + '/' + active.pc_id + '/ready') : '#'" method="POST" class="space-y-4 p-6">
                    @csrf
                    <div class="rounded-xl border border-violet-100 bg-violet-50/70 p-3.5 text-xs text-violet-900">
                        <p class="font-semibold">Requested Amount: ₱<span x-text="active ? Number(active.total_amount).toLocaleString('en-PH', {minimumFractionDigits:2}) : '0.00'"></span></p>
                        <p class="mt-1 text-[11px] text-violet-700">This will notify the Purchaser that the petty cash funds are prepared and ready for pickup.</p>
                    </div>

                    <div class="flex justify-end gap-2 pt-1">
                        <button type="button" @click="readyModalOpen = false" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Cancel</button>
                        <button type="submit" class="rounded-xl bg-violet-600 px-4 py-2 text-xs font-semibold text-white hover:bg-violet-700">Confirm &amp; Mark Ready</button>
                    </div>
                </form>
            </div>
        </div>
    </template>

    {{-- ===================================================================== --}}
    {{-- RELEASE FUNDS CONFIRMATION MODAL                                      --}}
    {{-- ===================================================================== --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="releaseModalOpen && active"
            x-transition.opacity
            @keydown.escape.window="releaseModalOpen = false"
            @click.self="releaseModalOpen = false"
            class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        >
            <div class="w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-2xl" x-show="active">
                <div class="border-b border-slate-100 px-6 py-4">
                    <h3 class="text-base font-semibold text-slate-900" x-text="active && active.status === 'Ready for Release' ? 'Confirm Cash Pickup' : 'Confirm Petty Cash Release'"></h3>
                    <p class="mt-0.5 text-xs text-slate-500" x-text="active ? (active.pc_form_number + ' · ' + active.payee_name) : ''"></p>
                </div>

                <form
                    :action="active ? (baseUrl + '/' + active.pc_id + '/release') : '#'"
                    method="POST"
                    class="p-6 space-y-4"
                    @submit="if (active && active.status !== 'Ready for Release') { validateReleaseAmount(); if (releaseAmountError) { $event.preventDefault(); } }"
                >
                    @csrf
                    <input type="hidden" name="releaser_signature" :value="defaultSignature">

                    <template x-if="active && active.status === 'Ready for Release'">
                        <div class="space-y-3">
                            <input type="hidden" name="released_amount" :value="releaseAmount">
                            <div class="rounded-xl border border-violet-100 bg-violet-50/70 p-3.5 text-xs text-violet-950">
                                <p class="font-semibold">Amount Prepared for Pickup: ₱<span x-text="Number(releaseAmount || 0).toLocaleString('en-PH', {minimumFractionDigits:2, maximumFractionDigits:2})"></span></p>
                                <p class="mt-1 text-[11px] text-violet-800">Confirm that <strong x-text="active.payee_name"></strong> has picked up the cash. Once marked released, the Purchaser will buy the AVE items and record a Receiving Report.</p>
                            </div>
                        </div>
                    </template>

                    <template x-if="active && active.status !== 'Ready for Release'">
                        <div class="space-y-4">
                            <div class="rounded-xl border border-blue-100 bg-blue-50/70 p-3.5 text-xs text-blue-900">
                                <p class="font-semibold">Requested Amount: ₱<span x-text="active ? Number(active.total_amount).toLocaleString('en-PH', {minimumFractionDigits:2}) : '0.00'"></span></p>
                                <p class="mt-1 text-[11px] text-blue-700">After releasing funds, the Purchaser buys the AVE items and records a Receiving Report (verified by Receiving Officer); then you will liquidate and submit to Accounting.</p>
                            </div>

                            <div>
                                <div class="mb-1 flex items-center justify-between gap-2">
                                    <label class="block text-xs font-semibold text-slate-700">Amount to Release <span class="text-rose-500">*</span></label>
                                    <span class="text-[11px] text-slate-400">
                                        Max: ₱<span x-text="releaseMax().toLocaleString('en-PH', {minimumFractionDigits:2, maximumFractionDigits:2})"></span>
                                        (Limit: ₱<span x-text="Number(currentLimit || 0).toLocaleString('en-PH', {minimumFractionDigits:2, maximumFractionDigits:2})"></span>)
                                    </span>
                                </div>
                                <input type="hidden" name="released_amount" :value="releaseAmount">
                                <div class="relative">
                                    <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-xs font-semibold text-slate-400">₱</span>
                                    <input
                                        type="text"
                                        inputmode="decimal"
                                        x-model="releaseAmountDisplay"
                                        @keydown="if ($event.key === '.' && String(releaseAmountDisplay || '').includes('.')) { $event.preventDefault(); const idx = String(releaseAmountDisplay).indexOf('.'); $event.target.setSelectionRange(idx + 1, String(releaseAmountDisplay).length); }"
                                        @input="formatReleaseInput($event.target)"
                                        @blur="finalizeReleaseInput()"
                                        placeholder="0.00"
                                        autocomplete="off"
                                        :class="releaseAmountError ? 'border-rose-400 bg-rose-50/30 focus:border-rose-500' : 'border-slate-200 focus:border-[#0025cc]'"
                                        class="w-full rounded-xl border py-2 pl-7 pr-3 text-xs font-semibold tabular-nums text-slate-900 focus:outline-none"
                                    >
                                </div>
                                <p x-show="releaseAmountError" x-cloak x-text="releaseAmountError" class="mt-1 text-[11px] font-medium text-rose-600"></p>
                            </div>
                        </div>
                    </template>

                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700" x-text="active && active.status === 'Ready for Release' ? 'Pickup / Handover Remarks (optional)' : 'Release Remarks (optional)'"></label>
                        <textarea name="release_notes" rows="2" placeholder="Optional handover note..." class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs focus:border-[#0025cc] focus:outline-none"></textarea>
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="releaseModalOpen = false" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Cancel</button>
                        <button
                            type="submit"
                            :disabled="active && active.status !== 'Ready for Release' && !!releaseAmountError"
                            class="rounded-xl bg-[#0025cc] px-4 py-2 text-xs font-semibold text-white hover:bg-[#001da8] disabled:cursor-not-allowed disabled:opacity-50"
                        >Confirm &amp; Mark Released</button>
                    </div>
                </form>
            </div>
        </div>
    </template>

    {{-- ===================================================================== --}}
    {{-- VERIFY LIQUIDATION MODAL (Rich Completion Card)                       --}}
    {{-- ===================================================================== --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="verifyModalOpen && active"
            x-transition.opacity
            @keydown.escape.window="verifyModalOpen = false"
            @click.self="verifyModalOpen = false"
            class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        >
            <div class="flex max-h-[92vh] w-full max-w-lg flex-col overflow-hidden rounded-2xl bg-white shadow-2xl" x-show="active">
                <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                    <div>
                        <h3 class="text-base font-semibold text-slate-900">Verify Petty Cash Liquidation</h3>
                        <p class="mt-0.5 text-xs text-slate-500" x-text="active ? (active.pc_form_number + ' · ' + active.payee_name) : ''"></p>
                    </div>
                    <button type="button" @click="verifyModalOpen = false" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100">
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>

                <template x-if="active">
                <div class="flex-1 overflow-y-auto p-6 space-y-4 text-xs">
                    {{-- Completion Highlight Card --}}
                    <div class="rounded-2xl border-2 border-emerald-400 bg-emerald-50/70 p-4">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2.5">
                                <span class="flex h-8 w-8 items-center justify-center rounded-full bg-emerald-600 text-white">
                                    <i data-lucide="check" class="h-4 w-4"></i>
                                </span>
                                <div>
                                    <p class="text-[10px] font-bold uppercase tracking-wider text-emerald-700">LIQUIDATION RECONCILIATION</p>
                                    <p class="text-sm font-bold text-emerald-950">Ready to Close &amp; Complete</p>
                                </div>
                            </div>
                            <span class="rounded-full bg-emerald-600 px-2.5 py-1 text-[10px] font-bold text-white">OR Attached</span>
                        </div>

                        <div class="mt-3 grid grid-cols-3 gap-2 rounded-xl bg-white/90 p-3 text-center">
                            <div>
                                <p class="text-[10px] uppercase text-slate-400">Released</p>
                                <p class="font-bold text-slate-900">₱<span x-text="Number(active.released_amount ?? active.total_amount).toLocaleString('en-PH', {minimumFractionDigits:2})"></span></p>
                            </div>
                            <div>
                                <p class="text-[10px] uppercase text-slate-400">Actual Spent</p>
                                <p class="font-bold text-[#0025cc]">₱<span x-text="Number(active.actual_spent ?? 0).toLocaleString('en-PH', {minimumFractionDigits:2})"></span></p>
                            </div>
                            <div>
                                <p class="text-[10px] uppercase text-slate-400">Change Returned</p>
                                <p class="font-bold text-amber-700">₱<span x-text="Number(active.change_returned ?? 0).toLocaleString('en-PH', {minimumFractionDigits:2})"></span></p>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-1 text-xs text-slate-700">
                        <p><strong>Official Receipt No.:</strong> <span x-text="active.or_number || '—'"></span></p>
                        <template x-if="active.change_or_number">
                            <p><strong>Cashier Return Ref / OR No.:</strong> <span x-text="active.change_or_number"></span></p>
                        </template>
                        <template x-if="active.liquidation_notes">
                            <p><strong>Purchaser Remarks:</strong> <span x-text="active.liquidation_notes"></span></p>
                        </template>
                    </div>

                    <template x-if="active.attachments && active.attachments.length > 0">
                        <div>
                            <p class="mb-1.5 text-[11px] font-semibold uppercase text-slate-400">Uploaded Official Receipts</p>
                            <div class="flex flex-wrap gap-2">
                                <template x-for="att in active.attachments" :key="att.id">
                                    <a :href="att.url" target="_blank" class="inline-flex items-center gap-1.5 rounded-lg border border-blue-200 bg-blue-50 px-3 py-1.5 text-xs font-semibold text-[#0025cc] hover:bg-blue-100">
                                        <i data-lucide="paperclip" class="h-3.5 w-3.5"></i>
                                        <span x-text="att.name"></span>
                                    </a>
                                </template>
                            </div>
                        </div>
                    </template>

                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700">Verification Notes (required if returning)</label>
                        <textarea
                            x-model="verifyNotes"
                            rows="2"
                            placeholder="Optional verification remark, or reason if returning to Purchaser..."
                            class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs focus:border-[#0025cc] focus:outline-none"
                        ></textarea>
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-2 pt-2">
                        <span x-show="active.liq_with_accounting" class="mr-auto inline-flex items-center gap-1.5 rounded-lg bg-blue-50 px-2.5 py-1 text-[11px] font-semibold text-[#0025cc]">
                            <i data-lucide="clock" class="h-3.5 w-3.5"></i>
                            With Accounting — available after Accounting finishes the review
                        </span>
                        <form :action="baseUrl + '/' + active.pc_id + '/return-liquidation'" method="POST" @submit="if(active.liq_with_accounting){ $event.preventDefault(); return; } if(!verifyNotes.trim()){ $event.preventDefault(); alert('Please enter a reason before returning this liquidation.'); }">
                            @csrf
                            <input type="hidden" name="verification_notes" :value="verifyNotes">
                            <button type="submit" :disabled="active.liq_with_accounting" :title="active.liq_with_accounting ? 'With Accounting' : ''" class="rounded-xl border border-amber-300 bg-amber-50 px-3.5 py-2 text-xs font-semibold text-amber-800 hover:bg-amber-100 disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:bg-amber-50">Return for Revision</button>
                        </form>
                        <form :action="baseUrl + '/' + active.pc_id + '/verify-liquidation'" method="POST" @submit="if(active.liq_with_accounting){ $event.preventDefault(); }">
                            @csrf
                            <input type="hidden" name="verification_notes" :value="verifyNotes">
                            <input type="hidden" name="verifier_signature" :value="defaultSignature">
                            <button type="submit" :disabled="active.liq_with_accounting" :title="active.liq_with_accounting ? 'With Accounting' : ''" class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:bg-emerald-600">
                                Verify &amp; Mark Completed
                            </button>
                        </form>
                    </div>
                </div>
                </template>
            </div>
        </div>
    </template>

    {{-- ===================================================================== --}}
    {{-- VIEW DETAILS MODAL                                                    --}}
    {{-- ===================================================================== --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="viewModalOpen && active"
            x-transition.opacity
            @keydown.escape.window="viewModalOpen = false"
            @click.self="viewModalOpen = false"
            class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        >
            <div class="flex max-h-[92vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl" x-show="active">
                <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                    <div>
                        <h3 class="text-base font-semibold text-slate-900" x-text="active ? active.pc_form_number : ''"></h3>
                        <p class="mt-0.5 text-xs text-slate-500" x-text="active ? ((active.request_type === 'reimbursement' ? 'Reimbursement' : 'Petty Cash Advance') + ' · ' + active.status) : ''"></p>
                    </div>
                    <button type="button" @click="viewModalOpen = false" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100">
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>

                <template x-if="active">
                <div class="flex-1 overflow-y-auto px-6 py-5 space-y-4 text-xs">
                    <div class="grid grid-cols-2 gap-3 rounded-xl border border-slate-200 bg-slate-50/70 p-3.5 sm:grid-cols-3">
                        <div>
                            <p class="text-[10px] font-semibold uppercase text-slate-400">Payee</p>
                            <p class="mt-0.5 font-semibold text-slate-900" x-text="active.payee_name"></p>
                        </div>
                        <div>
                            <p class="text-[10px] font-semibold uppercase text-slate-400">Requested By</p>
                            <p class="mt-0.5 font-semibold text-slate-900" x-text="active.requester_name || active.payee_name"></p>
                            <p class="text-[11px] text-slate-500" x-text="active.expense_date"></p>
                        </div>
                        <div>
                            <p class="text-[10px] font-semibold uppercase text-slate-400">Amount</p>
                            <p class="mt-0.5 font-bold text-[#0025cc]">₱<span x-text="Number(active.total_amount).toLocaleString('en-PH', {minimumFractionDigits:2})"></span></p>
                        </div>
                    </div>

                    <p class="text-slate-700"><strong>Purpose:</strong> <span x-text="active.purpose"></span></p>

                    <div class="overflow-hidden rounded-xl border border-slate-200">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-50 text-[11px] font-semibold text-slate-500">
                                <tr>
                                    <th class="px-3 py-2">Item</th>
                                    <th class="px-3 py-2">Unit</th>
                                    <th class="px-3 py-2 text-right">Qty</th>
                                    <th x-show="active.request_type === 'reimbursement' || (active.items || []).some(it => Number(it.unit_cost) > 0)" class="px-3 py-2 text-right">Unit Cost</th>
                                    <th x-show="active.request_type === 'reimbursement' || (active.items || []).some(it => Number(it.unit_cost) > 0)" class="px-3 py-2 text-right">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <template x-for="(it, idx) in active.items" :key="idx">
                                    <tr>
                                        <td class="px-3 py-2 font-medium text-slate-800">
                                            <div x-text="it.item_description"></div>
                                            <div x-show="it.brand || it.supplier_name" class="mt-0.5 flex flex-wrap items-center gap-1.5 text-[10px] font-normal text-slate-500">
                                                <span x-show="it.brand" class="rounded bg-slate-100 px-1.5 py-0.5 font-medium text-slate-700" x-text="it.brand"></span>
                                                <span x-show="it.supplier_name" x-text="it.supplier_name"></span>
                                            </div>
                                        </td>
                                        <td class="px-3 py-2 text-slate-600" x-text="it.unit"></td>
                                        <td class="px-3 py-2 text-right" x-text="it.quantity"></td>
                                        <td x-show="active.request_type === 'reimbursement' || (active.items || []).some(i => Number(i.unit_cost) > 0)" class="px-3 py-2 text-right">₱<span x-text="Number(it.unit_cost).toLocaleString('en-PH', {minimumFractionDigits:2})"></span></td>
                                        <td x-show="active.request_type === 'reimbursement' || (active.items || []).some(i => Number(i.unit_cost) > 0)" class="px-3 py-2 text-right font-semibold">₱<span x-text="Number(it.subtotal).toLocaleString('en-PH', {minimumFractionDigits:2})"></span></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                    <template x-if="active.attachments && active.attachments.length > 0">
                        <div>
                            <p class="mb-1.5 text-[11px] font-semibold uppercase text-slate-400">Attachments</p>
                            <div class="flex flex-wrap gap-2">
                                <template x-for="att in active.attachments" :key="att.id">
                                    <a :href="att.url" target="_blank" class="inline-flex items-center gap-1.5 rounded-lg border border-blue-200 bg-blue-50 px-3 py-1.5 text-xs font-semibold text-[#0025cc] hover:bg-blue-100">
                                        <i data-lucide="paperclip" class="h-3.5 w-3.5"></i>
                                        <span x-text="att.name"></span>
                                    </a>
                                </template>
                            </div>
                        </div>
                    </template>
                    <template x-if="active.status === 'Submitted'">
                        <div>
                            <label class="mb-1.5 block text-xs font-medium text-slate-700">Officer Notes <span x-show="officerNotesError" x-cloak class="text-rose-500">*</span> <span class="text-slate-400">(required if returning or rejecting)</span></label>
                            <textarea
                                x-model="officerNotes"
                                @input="officerNotesError = ''"
                                rows="2"
                                placeholder="Add remarks or instructions for the Purchaser..."
                                class="w-full rounded-lg border bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                                :class="officerNotesError ? 'border-rose-400 ring-2 ring-rose-100' : 'border-slate-200'"
                            ></textarea>
                            <p x-show="officerNotesError" x-text="officerNotesError" x-cloak class="mt-1 text-[11px] font-medium text-rose-600"></p>
                        </div>
                    </template>
                </div>
                </template>

                <div class="flex flex-wrap items-center justify-end gap-2 border-t border-slate-100 px-6 py-3.5" x-show="active">
                    <button type="button" @click="viewModalOpen = false" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Close</button>
                    <template x-if="active && active.status === 'Submitted'">
                        <div class="flex flex-wrap items-center gap-2">
                            <form :action="baseUrl + '/' + active.pc_id + '/reject'" method="POST" @submit="if (!officerNotes.trim()) { $event.preventDefault(); officerNotesError = 'Please provide notes before rejecting this request.'; }">
                                @csrf
                                <input type="hidden" name="review_notes" :value="officerNotes">
                                <button type="submit" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-100">Reject</button>
                            </form>
                            <form :action="baseUrl + '/' + active.pc_id + '/return'" method="POST" @submit="if (!officerNotes.trim()) { $event.preventDefault(); officerNotesError = 'Please provide notes before returning this request for revision.'; }">
                                @csrf
                                <input type="hidden" name="review_notes" :value="officerNotes">
                                <button type="submit" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-2 text-xs font-semibold text-amber-800 hover:bg-amber-100">Return</button>
                            </form>
                            <button
                                type="button"
                                @click="viewModalOpen = false; openReleaseModal(active.pc_id)"
                                class="rounded-xl bg-[#0025cc] px-4 py-2 text-xs font-semibold text-white hover:bg-[#001da8]"
                            >
                                Release Funds
                            </button>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </template>

    {{-- ===================================================================== --}}
    {{-- OFFICER LIQUIDATE & SUBMIT TO ACCOUNTING MODAL                        --}}
    {{-- ===================================================================== --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="officerLiqModalOpen && active"
            x-transition.opacity
            data-no-backdrop-close
            @keydown.escape.window="if (officerLiqSigPadOpen) { officerLiqSigPadOpen = false; } else if (officerLiqPreviewOpen) { officerLiqPreviewOpen = false; } else if (officerLiqSubmitConfirmOpen) { officerLiqSubmitConfirmOpen = false; } else if (officerLiqCloseConfirmOpen) { officerLiqCloseConfirmOpen = false; } else if (officerLiqModalOpen) { requestCloseOfficerLiq(); }"
            @click.self="requestCloseOfficerLiq()"
            class="fixed inset-0 z-[110] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        >
            <div class="flex max-h-[90vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl" x-show="active">
                <div class="flex shrink-0 items-start justify-between gap-4 border-b border-slate-100 px-6 py-4">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="text-base font-semibold text-slate-900" x-text="active ? ('Liquidate ' + active.pc_form_number) : ''"></h3>
                            <span
                                class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold"
                                :class="active && active.request_type === 'reimbursement' ? 'bg-purple-50 text-purple-700' : 'bg-blue-50 text-blue-700'"
                                x-text="active && active.request_type === 'reimbursement' ? 'Reimbursement' : 'Petty Cash Advance'"
                            ></span>
                        </div>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Review auto-fetched RR details &amp; Official Receipt, then submit to Accounting.
                        </p>
                    </div>
                    <button type="button" @click="requestCloseOfficerLiq()" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700">
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>

                <form
                    x-ref="officerLiqForm"
                    :action="active ? (baseUrl + '/' + active.pc_id + '/submit-liquidation') : ''"
                    method="POST"
                    enctype="multipart/form-data"
                    @input="if ($event.isTrusted) { officerLiqDirty = true; officerLiqError = ''; }"
                    @change="if ($event.isTrusted) { officerLiqDirty = true; officerLiqError = ''; }"
                    class="flex min-h-0 flex-1 flex-col"
                >
                    @csrf
                    <input type="hidden" name="submitted_by_signature" :value="officerLiqSig">
                    <div class="flex-1 space-y-4 overflow-y-auto px-6 py-4 text-xs" x-show="active">
                        {{-- Receipt-style Summary --}}
                        <div class="rounded-xl border border-slate-200 bg-slate-50/70 px-4 py-3 text-xs">
                            <div class="flex items-center justify-between gap-3 pb-2 border-b border-dashed border-slate-300/80">
                                <span class="text-slate-500">Receiving Report</span>
                                <span class="flex items-center gap-1.5 font-semibold text-slate-900">
                                    <span class="font-mono" x-text="active.rr_form_number || '—'"></span>
                                    <span
                                        x-show="active.rr_status"
                                        class="rounded-full bg-blue-50 px-2 py-0.5 text-[10px] font-semibold text-blue-700"
                                        x-text="active.rr_status === 'Completed' || active.rr_status === 'Accepted' ? 'Verified' : (active.rr_status || '')"
                                    ></span>
                                </span>
                            </div>
                            <div class="space-y-1.5 py-2 border-b border-dashed border-slate-300/80">
                                <div class="flex items-center justify-between gap-3">
                                    <span class="text-slate-500">Released Amount</span>
                                    <span class="font-semibold tabular-nums text-slate-900">₱<span x-text="officerLiqReleased().toLocaleString('en-PH', {minimumFractionDigits:2, maximumFractionDigits:2})"></span></span>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <span class="text-slate-500">Actual Spent</span>
                                    <span class="font-semibold tabular-nums text-[#0025cc]">₱<span x-text="officerLiqSpent().toLocaleString('en-PH', {minimumFractionDigits:2, maximumFractionDigits:2})"></span></span>
                                </div>
                            </div>
                            <div class="flex items-center justify-between gap-3 pt-2">
                                <span class="font-semibold text-slate-700">Change Returned</span>
                                <span class="text-sm font-bold tabular-nums" :class="officerLiqChange() > 0 ? 'text-amber-700' : 'text-emerald-700'">
                                    ₱<span x-text="officerLiqChange().toLocaleString('en-PH', {minimumFractionDigits:2, maximumFractionDigits:2})"></span>
                                </span>
                            </div>
                        </div>

                        {{-- Auto-fetched Liquidation Info + Editable Purpose --}}
                        <div class="rounded-xl border border-slate-200 bg-white p-3.5 space-y-3" x-data>
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Liquidation Info (Auto-fetched)</span>
                                <span class="font-mono text-[11px] font-semibold text-slate-500" x-text="active ? active.pc_form_number : ''"></span>
                            </div>
                            <div class="grid grid-cols-2 gap-x-4 gap-y-2.5 sm:grid-cols-5">
                                <div class="col-span-2 sm:col-span-2">
                                    <div class="text-[10px] font-semibold uppercase text-slate-400">Employee Name</div>
                                    <div class="mt-0.5 text-xs font-semibold text-slate-800 truncate" x-text="officerLiqPreviewData().employee_name || '—'"></div>
                                </div>
                                <div>
                                    <div class="text-[10px] font-semibold uppercase text-slate-400">Date Released</div>
                                    <div class="mt-0.5 text-xs font-medium tabular-nums text-slate-700" x-text="officerLiqPreviewData().date_released_fmt || '—'"></div>
                                </div>
                                <div>
                                    <div class="text-[10px] font-semibold uppercase text-slate-400">Deadline</div>
                                    <div class="mt-0.5 text-xs font-medium tabular-nums text-slate-700" x-text="officerLiqPreviewData().deadline_fmt || '—'"></div>
                                </div>
                                <div>
                                    <div class="text-[10px] font-semibold uppercase text-slate-400">Days Lapsed</div>
                                    <div class="mt-0.5 text-xs font-semibold tabular-nums" :class="officerLiqPreviewData().days_lapsed > 0 ? 'text-rose-600' : 'text-emerald-700'" x-text="officerLiqPreviewData().days_lapsed"></div>
                                </div>
                            </div>
                            <div class="border-t border-slate-100 pt-2.5">
                                <label class="mb-1 block text-xs font-medium text-slate-700">Purpose <span class="font-normal text-slate-400">(editable — appears on LR)</span></label>
                                <input
                                    type="text"
                                    name="liquidation_purpose"
                                    x-model="officerLiqPurpose"
                                    @input="officerLiqDirty = true"
                                    maxlength="500"
                                    placeholder="Purpose of petty cash liquidation"
                                    class="w-full rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                                >
                            </div>
                        </div>

                        <template x-if="Number(officerLiqPreviewData().days_lapsed || 0) > 0">
                            <div class="flex items-start gap-2.5 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-rose-900">
                                <i data-lucide="alert-triangle" class="mt-0.5 h-4 w-4 shrink-0 text-rose-600"></i>
                                <div class="text-[11px] leading-relaxed">
                                    <div class="font-semibold text-rose-800">Overdue Liquidation Notice (Policy Violation)</div>
                                    <p class="mt-0.5 text-rose-700">
                                        This liquidation report is <strong class="tabular-nums" x-text="Number(officerLiqPreviewData().days_lapsed || 0)"></strong> day(s) past the {{ \App\Support\LiquidationDeadline::DAYS }}-day submission deadline. Submitting past the {{ \App\Support\LiquidationDeadline::DAYS }}-day liquidation period is a policy violation and the unliquidated cash advance <strong>may be deducted from your salary</strong>.
                                    </p>
                                </div>
                            </div>
                        </template>

                        <template x-if="active && active.status === 'Liquidation Revision' && active.verification_notes">
                            <div class="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-rose-900">
                                <div class="text-[10px] font-semibold uppercase text-rose-700">Accounting Revision Notes</div>
                                <p class="mt-0.5" x-text="active.verification_notes"></p>
                            </div>
                        </template>

                        {{-- Auto-fetched Bought Items --}}
                        <div>
                            <div class="mb-1.5 flex items-center justify-between">
                                <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Bought AVE Items (Auto-fetched from RR)</span>
                            </div>
                            <div class="overflow-hidden rounded-xl border border-slate-200">
                                <table class="w-full text-left text-xs">
                                    <thead class="bg-slate-50 text-[11px] font-semibold text-slate-500">
                                        <tr>
                                            <th class="px-3 py-2">Item</th>
                                            <th class="px-2.5 py-2">Unit</th>
                                            <th class="px-2.5 py-2 text-center">Qty</th>
                                            <th class="px-3 py-2 text-right">Actual Unit Cost *</th>
                                            <th class="px-3 py-2 text-right">Subtotal</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        <template x-for="(it, idx) in active.items" :key="it.item_id || idx">
                                            <tr>
                                                <td class="px-3 py-2.5 font-medium text-slate-800">
                                                    <div x-text="it.item_description"></div>
                                                    <div x-show="it.brand || it.supplier_name || it.serial_number" class="mt-0.5 text-[10px] font-normal text-slate-500">
                                                        <span x-show="it.brand" class="font-medium text-slate-700" x-text="it.brand"></span>
                                                        <span x-show="it.brand && it.supplier_name"> · </span>
                                                        <span x-show="it.supplier_name" x-text="it.supplier_name"></span>
                                                        <span x-show="(it.brand || it.supplier_name) && it.serial_number"> · </span>
                                                        <span x-show="it.serial_number" class="font-mono text-[#0025cc]" x-text="/^sn[\s\-_:]/i.test(String(it.serial_number || '').trim()) ? it.serial_number : ('SN: ' + it.serial_number)"></span>
                                                    </div>
                                                </td>
                                                <td class="px-2.5 py-2.5 text-slate-600" x-text="it.unit"></td>
                                                <td class="px-2.5 py-2.5 text-center font-semibold text-slate-800" x-text="it.quantity"></td>
                                                <td class="px-3 py-2.5 text-right">
                                                    <div class="relative inline-block w-28">
                                                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2 text-[11px] font-semibold text-slate-400">₱</span>
                                                        <input
                                                            type="number"
                                                            step="0.01"
                                                            min="0.01"
                                                            :name="'item_unit_costs[' + it.item_id + ']'"
                                                            x-model="officerLiqCosts[it.item_id]"
                                                            required
                                                            placeholder="0.00"
                                                            class="w-full rounded-lg border border-slate-200 bg-white py-1 pl-5 pr-2 text-right text-xs font-semibold tabular-nums text-slate-800 focus:border-[#0025cc] focus:outline-none"
                                                        >
                                                    </div>
                                                </td>
                                                <td class="px-3 py-2.5 text-right font-semibold tabular-nums text-slate-800">
                                                    ₱<span x-text="((Number(it.quantity) || 0) * (Number(officerLiqCosts[it.item_id]) || 0)).toLocaleString('en-PH', {minimumFractionDigits:2, maximumFractionDigits:2})"></span>
                                                </td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>
                            <p x-show="officerLiqSpent() > officerLiqReleased()" x-cloak class="mt-1.5 rounded-lg border border-rose-200 bg-rose-50 px-3 py-1.5 text-[11px] font-medium text-rose-700">
                                Actual spent cannot exceed the released amount of ₱<span x-text="officerLiqReleased().toLocaleString('en-PH', {minimumFractionDigits:2, maximumFractionDigits:2})"></span>.
                            </p>
                        </div>

                        {{-- Official Receipt Details --}}
                        <div class="rounded-xl border border-slate-200 bg-slate-50/50 p-3.5 space-y-3">
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <label class="mb-1 block text-xs font-medium text-slate-700">Official Receipt (OR) No. <span class="text-rose-500">*</span></label>
                                    <input
                                        type="text"
                                        name="or_number"
                                        data-no-max-limit
                                        x-model="officerLiqOr"
                                        required
                                        placeholder="e.g. OR-2026-00142"
                                        class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-medium text-slate-800 focus:border-[#0025cc] focus:outline-none"
                                    >
                                </div>
                                <div x-show="officerLiqChange() > 0" x-cloak>
                                    <label class="mb-1 block text-xs font-medium text-slate-700">Cash Returned Under OR# <span class="text-rose-500">*</span></label>
                                    <input
                                        type="text"
                                        name="change_or_number"
                                        data-no-max-limit
                                        x-model="officerLiqChangeOr"
                                        :required="officerLiqChange() > 0"
                                        placeholder="e.g. CASH-RET-001 / OR-2026-0091"
                                        class="w-full rounded-lg border border-amber-300 bg-white px-3 py-2 font-mono text-xs font-medium text-slate-800 focus:border-[#0025cc] focus:outline-none"
                                    >
                                    <p class="mt-1 text-[10px] font-medium text-amber-700">Cashier return receipt / reference no. for the unused cash (not the supplier OR#).</p>
                                </div>
                            </div>

                            {{-- Auto-fetched Official Receipt Attachments --}}
                            <template x-if="active && active.attachments && active.attachments.length > 0">
                                <div class="space-y-1.5">
                                    <div class="text-[10px] font-semibold uppercase tracking-wider text-emerald-700">
                                        Auto-fetched Official Receipt (attached to Liquidation Report)
                                    </div>
                                    <div class="space-y-1.5">
                                        <template x-for="att in active.attachments" :key="att.id">
                                            <a
                                                :href="att.url"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="flex items-center justify-between gap-2 rounded-lg border border-emerald-200 bg-white px-3 py-2 text-xs transition hover:bg-emerald-50/70"
                                            >
                                                <span class="flex min-w-0 items-center gap-2 font-medium text-slate-800">
                                                    <i data-lucide="paperclip" class="h-3.5 w-3.5 shrink-0 text-emerald-600"></i>
                                                    <span class="truncate" x-text="att.name" :title="att.name"></span>
                                                </span>
                                                <span class="shrink-0 text-[11px] font-semibold text-[#0025cc]">View</span>
                                            </a>
                                        </template>
                                    </div>
                                </div>
                            </template>

                            {{-- Upload Additional / Required Official Receipt --}}
                            <template x-if="active && active.attachments && active.attachments.length > 0">
                                <details class="rounded-lg border border-slate-200 bg-white">
                                    <summary class="flex cursor-pointer list-none items-center justify-between px-3 py-2 text-[11px] font-semibold text-slate-600 hover:bg-slate-50">
                                        <span>Add supporting files <span class="font-normal text-slate-400">(optional)</span></span>
                                        <span class="text-[10px] text-[#0025cc]">Upload</span>
                                    </summary>
                                    <div class="border-t border-slate-100 p-2.5">
                                        @include('partials.multi-file-upload', [
                                            'name' => 'receipt_files[]',
                                            'title' => 'Additional Official Receipt / Files',
                                            'subtitle' => 'PDF or image, up to 10 files (5 MB max).',
                                            'maxFiles' => 10,
                                            'maxMb' => 5,
                                            'accept' => '.pdf,.jpg,.jpeg,.png,.webp',
                                            'class' => 'w-full overflow-hidden rounded-lg border border-slate-200 bg-white',
                                        ])
                                    </div>
                                </details>
                            </template>
                            <template x-if="!active || !active.attachments || active.attachments.length === 0">
                                <div class="space-y-1.5">
                                    <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                                        Upload Official Receipt <span class="text-rose-500">*</span>
                                    </div>
                                    @include('partials.multi-file-upload', [
                                        'name' => 'receipt_files[]',
                                        'title' => 'Official Receipt Upload',
                                        'subtitle' => 'PDF or image, up to 10 files (5 MB max).',
                                        'maxFiles' => 10,
                                        'maxMb' => 5,
                                        'accept' => '.pdf,.jpg,.jpeg,.png,.webp',
                                        'class' => 'w-full overflow-hidden rounded-xl border border-slate-200 bg-white',
                                    ])
                                </div>
                            </template>
                        </div>

                        {{-- Submitter Signature Strip --}}
                        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-2.5">
                            <div class="flex items-center gap-2.5">
                                <span class="text-xs font-semibold text-slate-700">Submitted By signature <span class="text-rose-500">*</span></span>
                                <template x-if="officerLiqSig">
                                    <span class="inline-flex items-center gap-2 rounded-lg border border-emerald-200 bg-white px-2.5 py-1">
                                        <img :src="officerLiqSig" alt="Signature" class="h-5 w-auto max-w-[80px] object-contain">
                                        <span class="text-[11px] font-semibold text-emerald-700">✓ Ready</span>
                                    </span>
                                </template>
                                <template x-if="!officerLiqSig">
                                    <span class="inline-flex items-center rounded-full border border-amber-200 bg-amber-50 px-2.5 py-0.5 text-[10px] font-semibold text-amber-700">
                                        Signature required
                                    </span>
                                </template>
                            </div>
                            <button
                                type="button"
                                @click="openOfficerLiqSigPad()"
                                class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-100"
                                x-text="officerLiqSig ? 'Change / Draw signature' : 'Draw / Upload signature'"
                            ></button>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-medium text-slate-700">Liquidation Remarks <span class="text-slate-400">(optional)</span></label>
                            <textarea
                                name="liquidation_notes"
                                x-model="officerLiqNotes"
                                rows="2"
                                placeholder="Any notes for Accounting verification..."
                                class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                            ></textarea>
                        </div>

                        <p x-show="officerLiqError" x-cloak x-text="officerLiqError" class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-medium text-rose-700"></p>
                    </div>

                    <div class="flex shrink-0 flex-wrap items-center justify-between gap-2 border-t border-slate-100 bg-slate-50/70 px-6 py-3.5">
                        <button
                            type="button"
                            @click="officerLiqPreviewOpen = true; $nextTick(() => window.lucide && window.lucide.createIcons())"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-blue-200 bg-blue-50/80 px-3.5 py-2 text-xs font-semibold text-[#0025cc] transition hover:bg-blue-100"
                        >
                            <i data-lucide="file-search" class="h-3.5 w-3.5"></i>
                            <span>Preview Liquidation Report</span>
                        </button>
                        <div class="flex items-center gap-2">
                            <button type="button" @click="requestCloseOfficerLiq()" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Cancel</button>
                            <button
                                type="button"
                                @click="openOfficerLiqSubmitConfirm()"
                                :disabled="officerLiqSpent() <= 0 || officerLiqSpent() > officerLiqReleased()"
                                class="rounded-xl bg-emerald-600 px-5 py-2 text-xs font-semibold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-40"
                            >
                                Submit Liquidation to Accounting
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </template>

    {{-- LIVE OFFICIAL LIQUIDATION REPORT PAPER PREVIEW MODAL --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="officerLiqPreviewOpen && active"
            x-transition.opacity
            @click.self="officerLiqPreviewOpen = false"
            class="fixed inset-0 z-[125] flex items-start justify-center overflow-y-auto bg-slate-900/65 p-4 backdrop-blur-[1px]"
        >
            <div @click.stop class="my-auto flex max-h-[92vh] w-full max-w-5xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
                <div class="flex shrink-0 items-center justify-between gap-3 border-b border-slate-200 px-6 py-4">
                    <div>
                        <h3 class="text-base font-semibold text-slate-900">Liquidation Report Preview</h3>
                        <p class="mt-0.5 text-xs text-slate-500">Live preview generated from your form inputs · Official STI-College Ormoc format</p>
                    </div>
                    <button type="button" @click="officerLiqPreviewOpen = false" class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 text-slate-500 hover:bg-slate-50 hover:text-slate-900" aria-label="Close preview">
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>
                <div class="flex-1 overflow-y-auto bg-slate-100 p-4 md:p-6">
                    @include('partials.liquidation-report-preview-paper', ['model' => 'officerLiqPreviewData()'])
                </div>
                <div class="flex shrink-0 items-center justify-end gap-2 border-t border-slate-200 bg-white px-6 py-3.5">
                    <button type="button" @click="officerLiqPreviewOpen = false" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Back to Form</button>
                    <button
                        type="button"
                        @click="officerLiqPreviewOpen = false; openOfficerLiqSubmitConfirm()"
                        :disabled="officerLiqSpent() <= 0 || officerLiqSpent() > officerLiqReleased()"
                        class="rounded-xl bg-emerald-600 px-5 py-2 text-xs font-semibold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-40"
                    >
                        Submit Liquidation to Accounting
                    </button>
                </div>
            </div>
        </div>
    </template>

    {{-- PETTY CASH OFFICER SIGNATURE PAD MODAL --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="officerLiqSigPadOpen"
            x-transition.opacity
            @click.self="officerLiqSigPadOpen = false"
            class="fixed inset-0 z-[135] flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-[1px]"
        >
            <div @click.stop class="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3.5">
                    <div>
                        <h4 class="text-sm font-semibold text-slate-900">Sign Liquidation Report</h4>
                        <p class="text-[11px] text-slate-500">Draw, upload, or select a saved signature for Submitted By.</p>
                    </div>
                    <button type="button" @click="officerLiqSigPadOpen = false" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700">
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>
                <div class="space-y-3 p-5 text-xs">
                    @if(($savedSignatures ?? collect())->isNotEmpty())
                        <div>
                            <p class="mb-1.5 text-[10px] font-semibold uppercase tracking-wider text-slate-400">Saved Signatures</p>
                            <div class="flex flex-wrap gap-2">
                                @foreach($savedSignatures as $sig)
                                    <button
                                        type="button"
                                        @click="applyOfficerLiqSig(@js($sig->preview_url))"
                                        class="flex items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1.5 transition hover:border-[#0025cc] hover:bg-blue-50"
                                    >
                                        <img src="{{ $sig->preview_url }}" alt="" class="h-6 w-auto max-w-[72px] object-contain">
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif
                    <div>
                        <div class="mb-1 flex items-center justify-between">
                            <span class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Draw Signature</span>
                            <button type="button" @click="clearOfficerLiqSigCanvas()" class="text-[11px] font-medium text-slate-500 hover:text-rose-600">Clear</button>
                        </div>
                        <canvas
                            x-ref="officerLiqSigCanvas"
                            width="380"
                            height="130"
                            class="w-full cursor-crosshair touch-none rounded-xl border border-slate-300 bg-white"
                            @pointerdown="startSigStroke($event)"
                            @pointermove="moveSigStroke($event)"
                            @pointerup="endSigStroke()"
                            @pointerleave="endSigStroke()"
                        ></canvas>
                    </div>
                    <div class="flex items-center justify-between gap-2 pt-1">
                        <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                            <i data-lucide="upload" class="h-3.5 w-3.5"></i>
                            <span>Upload Image</span>
                            <input type="file" accept="image/png,image/jpeg,image/webp" class="hidden" @change="uploadOfficerLiqSig($event)">
                        </label>
                        <div class="flex items-center gap-2">
                            <button type="button" @click="officerLiqSigPadOpen = false" class="rounded-lg border border-slate-200 bg-white px-3.5 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-50">Cancel</button>
                            <button type="button" @click="saveOfficerLiqSigCanvas()" class="rounded-lg bg-[#0025cc] px-4 py-1.5 text-xs font-semibold text-white hover:bg-[#001da8]">Apply Signature</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </template>

    {{-- CLOSE LIQUIDATION CONFIRMATION MODAL --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="officerLiqCloseConfirmOpen"
            x-transition.opacity
            @click.self="officerLiqCloseConfirmOpen = false"
            class="fixed inset-0 z-[130] flex items-center justify-center bg-slate-900/55 p-4 backdrop-blur-[1px]"
        >
            <div @click.stop class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-2xl">
                <div class="flex items-start gap-3">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-amber-200 bg-amber-50 text-amber-700">
                        <i data-lucide="alert-triangle" class="h-5 w-5"></i>
                    </div>
                    <div class="min-w-0 flex-1">
                        <h4 class="text-base font-semibold text-slate-950">Close Liquidation?</h4>
                        <p class="mt-1 text-xs leading-relaxed text-slate-600">You have unsaved edits in this liquidation form. Closing now will discard your changes.</p>
                    </div>
                </div>
                <div class="mt-5 flex items-center justify-end gap-2">
                    <button type="button" @click="officerLiqCloseConfirmOpen = false" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Keep Editing</button>
                    <button type="button" @click="confirmCloseOfficerLiq()" class="rounded-xl bg-rose-600 px-4 py-2 text-xs font-semibold text-white hover:bg-rose-700">Discard &amp; Close</button>
                </div>
            </div>
        </div>
    </template>

    {{-- SUBMIT LIQUIDATION TO ACCOUNTING CONFIRMATION MODAL --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="officerLiqSubmitConfirmOpen && active"
            x-transition.opacity
            @click.self="if (!officerLiqSubmitting) officerLiqSubmitConfirmOpen = false"
            class="fixed inset-0 z-[130] flex items-center justify-center bg-slate-900/55 p-4 backdrop-blur-[1px]"
        >
            <div @click.stop class="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-start gap-3 border-b border-slate-100 px-6 py-4">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-emerald-200 bg-emerald-50 text-emerald-700">
                        <i data-lucide="send" class="h-5 w-5"></i>
                    </div>
                    <div>
                        <h4 class="text-base font-semibold text-slate-950">Submit Liquidation to Accounting?</h4>
                        <p class="mt-0.5 text-xs text-slate-500">This Liquidation Report will be sent to Accounting for verification.</p>
                    </div>
                </div>
                <div class="space-y-2 px-6 py-4 text-xs">
                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5 space-y-2">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-slate-500">Petty Cash Voucher</span>
                            <span class="font-semibold text-slate-900" x-text="active ? active.pc_form_number : ''"></span>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-slate-500">Receiving Report</span>
                            <span class="font-semibold text-slate-900" x-text="active ? (active.rr_form_number || '—') : ''"></span>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-slate-500">Official Receipt No.</span>
                            <span class="font-mono font-semibold text-slate-900" x-text="officerLiqOr || '—'"></span>
                        </div>
                        <div class="flex items-center justify-between gap-3 border-t border-slate-200/80 pt-2">
                            <span class="text-slate-500">Actual Spent</span>
                            <span class="font-bold tabular-nums text-[#0025cc]">₱<span x-text="officerLiqSpent().toLocaleString('en-PH', {minimumFractionDigits:2, maximumFractionDigits:2})"></span></span>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-slate-500">Change Returned</span>
                            <span class="font-bold tabular-nums" :class="officerLiqChange() > 0 ? 'text-amber-700' : 'text-emerald-700'">₱<span x-text="officerLiqChange().toLocaleString('en-PH', {minimumFractionDigits:2, maximumFractionDigits:2})"></span></span>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-slate-500">Submit To</span>
                            <span class="font-semibold text-emerald-700">Accounting (Verification)</span>
                        </div>
                    </div>
                </div>
                <div class="flex items-center justify-end gap-2 border-t border-slate-100 bg-slate-50/70 px-6 py-3.5">
                    <button type="button" @click="officerLiqSubmitConfirmOpen = false" :disabled="officerLiqSubmitting" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-50">Cancel</button>
                    <button type="button" @click="confirmSubmitOfficerLiq()" :disabled="officerLiqSubmitting" class="rounded-xl bg-emerald-600 px-5 py-2 text-xs font-semibold text-white hover:bg-emerald-700 disabled:opacity-60">
                        <span x-text="officerLiqSubmitting ? 'Submitting...' : 'Confirm & Submit'"></span>
                    </button>
                </div>
            </div>
        </div>
    </template>

    {{-- ===================================================================== --}}
    {{-- PETTY CASH SETTINGS & CHANGE HISTORY MODAL                            --}}
    {{-- ===================================================================== --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="settingsModalOpen"
            x-transition.opacity
            @keydown.escape.window="settingsModalOpen = false"
            @click.self="settingsModalOpen = false"
            class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        >
            <div class="flex max-h-[90vh] w-full max-w-lg flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
                <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                    <div>
                        <h3 class="text-base font-semibold text-slate-900">Petty Cash Maintenance</h3>
                        <p class="mt-0.5 text-xs text-slate-500">Configure the Petty Cash ceiling and fund details.</p>
                    </div>
                    <button type="button" @click="settingsModalOpen = false" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100">
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>

                <div class="flex gap-2 border-b border-slate-100 px-6 pt-3">
                    <button
                        type="button"
                        @click="settingsTab = 'settings'"
                        class="border-b-2 pb-2.5 text-xs font-semibold transition"
                        :class="settingsTab === 'settings' ? 'border-[#0025cc] text-[#0025cc]' : 'border-transparent text-slate-500 hover:text-slate-800'"
                    >
                        Settings
                    </button>
                    <button
                        type="button"
                        @click="settingsTab = 'history'"
                        class="border-b-2 pb-2.5 text-xs font-semibold transition"
                        :class="settingsTab === 'history' ? 'border-[#0025cc] text-[#0025cc]' : 'border-transparent text-slate-500 hover:text-slate-800'"
                    >
                        Change History ({{ $settingLogs->count() }})
                    </button>
                </div>

                <div class="flex-1 overflow-y-auto p-6">
                    <form x-show="settingsTab === 'settings'" method="POST" action="{{ route('petty-cash.settings') }}" class="space-y-4">
                        @csrf
                        <div
                            x-data="{
                                raw: @js(number_format((float) $limit, 2, '.', '')),
                                display: @js(number_format((float) $limit, 2, '.', ',')),
                                onInput(e) {
                                    let cleaned = String(e.target.value || '').replace(/[^0-9.]/g, '');
                                    const dotIdx = cleaned.indexOf('.');
                                    if (dotIdx !== -1) {
                                        cleaned = cleaned.slice(0, dotIdx + 1) + cleaned.slice(dotIdx + 1).replace(/\./g, '').slice(0, 2);
                                    }
                                    const parts = cleaned.split('.');
                                    const intRaw = (parts[0] || '').replace(/^0+(?=\d)/, '');
                                    const intFormatted = intRaw ? intRaw.replace(/\B(?=(\d{3})+(?!\d))/g, ',') : '';
                                    this.display = parts.length > 1 ? (intFormatted || '0') + '.' + parts[1] : intFormatted;
                                    this.raw = cleaned === '' ? '' : (parts.length > 1 ? (intRaw || '0') + '.' + parts[1] : (intRaw || '0'));
                                },
                                onBlur() {
                                    const num = parseFloat(this.raw);
                                    if (!Number.isNaN(num) && num >= 1) {
                                        this.raw = num.toFixed(2);
                                        this.display = num.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                                    }
                                }
                            }"
                        >
                            <label class="mb-1 block text-xs font-semibold text-slate-700">Petty Cash Limit (₱) <span class="text-rose-500">*</span></label>
                            <input type="hidden" name="petty_cash_limit" :value="raw">
                            <div class="relative">
                                <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-xs font-semibold text-slate-500">₱</span>
                                <input
                                    type="text"
                                    inputmode="decimal"
                                    data-no-max-limit
                                    x-model="display"
                                    @input="onInput($event)"
                                    @blur="onBlur()"
                                    required
                                    placeholder="1,000.00"
                                    class="w-full rounded-xl border border-slate-200 py-2 pl-7 pr-3 text-xs font-semibold tabular-nums text-slate-900 focus:border-[#0025cc] focus:outline-none"
                                >
                            </div>
                            <p class="mt-1 text-[11px] text-slate-500">Purchases at or below this limit use Petty Cash; purchases above go through Purchase Canvass.</p>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-700">Petty Cash Fund Name <span class="text-rose-500">*</span></label>
                            <input
                                type="text"
                                name="petty_cash_fund_name"
                                data-no-max-limit
                                value="{{ $fundName }}"
                                required
                                class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs text-slate-900 focus:border-[#0025cc] focus:outline-none"
                            >
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-700">Default Custodian Name</label>
                            <input
                                type="text"
                                name="petty_cash_custodian_name"
                                data-no-max-limit
                                value="{{ $custodianName }}"
                                placeholder="e.g. Petty Cash Officer"
                                class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs text-slate-900 focus:border-[#0025cc] focus:outline-none"
                            >
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-700">Reason for Limit Change</label>
                            <textarea
                                name="reason"
                                rows="2"
                                placeholder="Required when modifying the Petty Cash limit..."
                                class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs focus:border-[#0025cc] focus:outline-none"
                            ></textarea>
                        </div>

                        <div class="flex justify-end gap-2 pt-2">
                            <button type="button" @click="settingsModalOpen = false" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Cancel</button>
                            <button type="submit" class="rounded-xl bg-[#0025cc] px-4 py-2 text-xs font-semibold text-white hover:bg-[#001da8]">Save Settings</button>
                        </div>
                    </form>

                    <div x-show="settingsTab === 'history'" x-cloak class="space-y-2.5">
                        @forelse($settingLogs as $log)
                            <div class="rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs">
                                <div class="flex items-center justify-between font-semibold text-slate-900">
                                    <span>₱{{ number_format((float) $log->previous_limit, 2) }} → ₱{{ number_format((float) $log->new_limit, 2) }}</span>
                                    <span class="text-[10px] font-normal text-slate-400">{{ \Carbon\Carbon::parse($log->created_at)->format('M d, Y h:i A') }}</span>
                                </div>
                                <p class="mt-1 text-slate-600">{{ $log->reason }}</p>
                                <p class="mt-1 text-[10px] text-slate-400">Updated by {{ $log->changed_by_name ?? 'System' }}</p>
                            </div>
                        @empty
                            <p class="py-8 text-center text-xs text-slate-400">No threshold changes recorded yet.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </template>
</div>

<script>
function pettyCashOfficerPage(cfg) {
    return {
        records: cfg.records || {},
        baseUrl: cfg.baseUrl,
        defaultSignature: cfg.defaultSignature || '',
        currentLimit: Number(cfg.currentLimit || 1000),
        active: null,
        viewModalOpen: false,
        readyModalOpen: false,
        releaseModalOpen: false,
        verifyModalOpen: false,
        officerLiqModalOpen: false,
        settingsModalOpen: false,
        settingsTab: 'settings',
        releaseAmount: 0,
        releaseAmountDisplay: '',
        releaseAmountError: '',
        verifyNotes: '',
        officerNotes: '',
        officerNotesError: '',
        officerLiqCosts: {},
        officerLiqOr: '',
        officerLiqChangeOr: '',
        officerLiqPurpose: '',
        officerLiqChargeTo: '',
        officerLiqActivityEnd: '',
        officerLiqNotes: '',
        officerLiqSig: '',
        officerLiqSigPadOpen: false,
        officerLiqSigDrawing: false,
        officerLiqSigHasInk: false,
        officerLiqPreviewOpen: false,
        officerLiqDirty: false,
        officerLiqCloseConfirmOpen: false,
        officerLiqSubmitConfirmOpen: false,
        officerLiqSubmitting: false,
        officerLiqError: '',

        init() {
            if (cfg.autoViewId && this.records[cfg.autoViewId]) {
                const rec = this.records[cfg.autoViewId];
                if (rec.status === 'Liquidation Submitted') {
                    this.openVerifyModal(cfg.autoViewId);
                } else {
                    this.openViewModal(cfg.autoViewId);
                }
            }
        },

        openViewModal(id) {
            this.active = this.records[id] || null;
            this.officerNotes = '';
            this.officerNotesError = '';
            this.viewModalOpen = !!this.active;
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },

        openOfficerLiqModal(id) {
            const rec = this.records[id];
            if (!rec) return;
            this.active = rec;
            const costMap = {};
            (rec.items || []).forEach(it => {
                costMap[it.item_id] = Number(it.unit_cost) > 0 ? Number(it.unit_cost).toFixed(2) : '';
            });
            this.officerLiqCosts = costMap;
            this.officerLiqOr = rec.or_number || rec.rr_or_number || '';
            this.officerLiqChangeOr = rec.change_or_number || '';
            this.officerLiqPurpose = (rec.pc_form_number ? (rec.pc_form_number + ' — ') : '') + (rec.purpose || '');
            this.officerLiqChargeTo = '';
            this.officerLiqActivityEnd = '';
            this.officerLiqNotes = rec.liquidation_notes || '';
            this.officerLiqSig = this.defaultSignature || '';
            this.officerLiqSigPadOpen = false;
            this.officerLiqPreviewOpen = false;
            this.officerLiqDirty = false;
            this.officerLiqCloseConfirmOpen = false;
            this.officerLiqSubmitConfirmOpen = false;
            this.officerLiqSubmitting = false;
            this.officerLiqError = '';
            this.officerLiqModalOpen = true;
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },

        openOfficerLiqSigPad() {
            this.officerLiqSigPadOpen = true;
            this.officerLiqSigHasInk = false;
            this.$nextTick(() => {
                this.clearOfficerLiqSigCanvas();
                window.lucide && window.lucide.createIcons();
            });
        },

        clearOfficerLiqSigCanvas() {
            const c = this.$refs.officerLiqSigCanvas;
            if (!c) return;
            const ctx = c.getContext('2d');
            ctx.clearRect(0, 0, c.width, c.height);
            this.officerLiqSigHasInk = false;
        },

        startSigStroke(ev) {
            const c = this.$refs.officerLiqSigCanvas;
            if (!c) return;
            const rect = c.getBoundingClientRect();
            const sx = c.width / rect.width;
            const sy = c.height / rect.height;
            const ctx = c.getContext('2d');
            ctx.strokeStyle = '#0f172a';
            ctx.lineWidth = 2.2;
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            ctx.beginPath();
            ctx.moveTo((ev.clientX - rect.left) * sx, (ev.clientY - rect.top) * sy);
            this.officerLiqSigDrawing = true;
            this.officerLiqSigHasInk = true;
        },

        moveSigStroke(ev) {
            if (!this.officerLiqSigDrawing) return;
            const c = this.$refs.officerLiqSigCanvas;
            if (!c) return;
            const rect = c.getBoundingClientRect();
            const sx = c.width / rect.width;
            const sy = c.height / rect.height;
            const ctx = c.getContext('2d');
            ctx.lineTo((ev.clientX - rect.left) * sx, (ev.clientY - rect.top) * sy);
            ctx.stroke();
        },

        endSigStroke() {
            this.officerLiqSigDrawing = false;
        },

        saveOfficerLiqSigCanvas() {
            const c = this.$refs.officerLiqSigCanvas;
            if (!c || !this.officerLiqSigHasInk) {
                this.officerLiqSigPadOpen = false;
                return;
            }
            this.applyOfficerLiqSig(c.toDataURL('image/png'));
        },

        uploadOfficerLiqSig(ev) {
            const file = ev.target && ev.target.files && ev.target.files[0];
            if (!file) return;
            const reader = new FileReader();
            reader.onload = (e) => {
                if (e.target && typeof e.target.result === 'string') {
                    this.applyOfficerLiqSig(e.target.result);
                }
            };
            reader.readAsDataURL(file);
        },

        applyOfficerLiqSig(dataUrl) {
            this.officerLiqSig = String(dataUrl || '');
            this.officerLiqDirty = true;
            this.officerLiqError = '';
            this.officerLiqSigPadOpen = false;
        },

        officerLiqPreviewData() {
            const rec = this.active || {};
            const released = this.officerLiqReleased();
            const spent = this.officerLiqSpent();
            const balance = this.officerLiqChange();
            const today = new Date();
            const fmtDate = (d) => {
                if (!d) return '';
                const dt = (d instanceof Date) ? d : new Date(String(d).includes('T') ? d : (d + 'T00:00:00'));
                if (isNaN(dt.getTime())) return String(d);
                const mm = String(dt.getMonth() + 1).padStart(2, '0');
                const dd = String(dt.getDate()).padStart(2, '0');
                return mm + '/' + dd + '/' + dt.getFullYear();
            };
            const relBase = rec.released_at ? new Date(rec.released_at) : today;
            const dlBase = this.officerLiqActivityEnd ? new Date(this.officerLiqActivityEnd + 'T00:00:00') : relBase;
            const dl = new Date(dlBase.getTime() + 15 * 86400000);
            const rawItems = rec.items || [];
            const subs = rawItems.map((it) => {
                const qty = Number(it.quantity) || 1;
                const cost = Number(this.officerLiqCosts[it.item_id]) || 0;
                return Math.round(qty * cost * 100) / 100;
            });
            const sumSubs = subs.reduce((a, b) => a + b, 0);
            let allocatedSoFar = 0;
            const items = rawItems.map((it, idx) => {
                const qty = Number(it.quantity) || 1;
                const sub = subs[idx];
                let advShare = 0;
                if (rawItems.length === 1) {
                    advShare = released;
                } else if (idx === rawItems.length - 1) {
                    advShare = Math.round((released - allocatedSoFar) * 100) / 100;
                } else if (sumSubs > 0) {
                    advShare = Math.round((released * (sub / sumSubs)) * 100) / 100;
                } else {
                    advShare = Math.round((released / rawItems.length) * 100) / 100;
                }
                allocatedSoFar = Math.round((allocatedSoFar + advShare) * 100) / 100;
                const variance = Math.round((sub - advShare) * 100) / 100;
                return {
                    particulars: qty + ' ' + (it.unit || 'pcs') + ' ' + (it.item_description || ''),
                    amount: advShare,
                    actual_amount: sub,
                    actual_total: sub,
                    variance: variance,
                    ref_no: this.officerLiqOr || '',
                };
            });
            return {
                employee_name: rec.requester_name || rec.payee_name || '',
                cheque_number: rec.pc_form_number || '',
                purpose: String(this.officerLiqPurpose || '').trim() || ((rec.pc_form_number ? (rec.pc_form_number + ' — ') : '') + (rec.purpose || '')),
                amount_advance: released,
                date_released_fmt: fmtDate(relBase),
                charge_to_account: this.officerLiqChargeTo || '',
                activity_end_fmt: this.officerLiqActivityEnd ? fmtDate(this.officerLiqActivityEnd) : '',
                deadline_fmt: fmtDate(dl),
                date_submitted_fmt: fmtDate(today),
                days_lapsed: Math.max(0, Math.floor((today - dl) / 86400000)),
                other_income: 0,
                items: items,
                total_actual: spent,
                balance: balance,
                cash_returned_or_no: this.officerLiqChangeOr || '',
                submitted_by_name: @js(auth()->user()->user_full_name ?? 'Petty Cash Officer'),
                submitted_signature: this.officerLiqSig || '',
            };
        },

        requestCloseOfficerLiq() {
            if (!this.officerLiqDirty) {
                this.officerLiqModalOpen = false;
                return;
            }
            this.officerLiqCloseConfirmOpen = true;
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },

        confirmCloseOfficerLiq() {
            this.officerLiqCloseConfirmOpen = false;
            this.officerLiqDirty = false;
            this.officerLiqModalOpen = false;
        },

        openOfficerLiqSubmitConfirm() {
            this.officerLiqError = '';
            const spent = this.officerLiqSpent();
            const released = this.officerLiqReleased();
            if (spent <= 0) {
                this.officerLiqError = 'Enter a valid Actual Unit Cost greater than ₱0.00 before submitting.';
                return;
            }
            if (spent > released) {
                this.officerLiqError = 'Actual spent cannot exceed the released amount.';
                return;
            }
            if (!String(this.officerLiqOr || '').trim()) {
                this.officerLiqError = 'Official Receipt (OR) No. is required before submitting.';
                return;
            }
            if (this.officerLiqChange() > 0 && !String(this.officerLiqChangeOr || '').trim()) {
                this.officerLiqError = 'Unused cash is ₱' + this.officerLiqChange().toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '. Enter Change Return OR / Ref No. before submitting.';
                return;
            }
            if (!String(this.officerLiqSig || '').startsWith('data:image/')) {
                this.officerLiqError = 'Please draw, upload, or select your signature before submitting to Accounting.';
                return;
            }
            const hasAutoAtts = Array.isArray(this.active?.attachments) && this.active.attachments.length > 0;
            const fileInp = this.$refs.officerLiqForm ? this.$refs.officerLiqForm.querySelector('input[type=file]') : null;
            const hasUploaded = fileInp && fileInp.files && fileInp.files.length > 0;
            if (!hasAutoAtts && !hasUploaded) {
                this.officerLiqError = 'Please upload at least one Official Receipt attachment.';
                return;
            }
            this.officerLiqSubmitting = false;
            this.officerLiqSubmitConfirmOpen = true;
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },

        confirmSubmitOfficerLiq() {
            if (this.officerLiqSubmitting) return;
            const form = this.$refs.officerLiqForm;
            if (!form) return;
            this.officerLiqSubmitting = true;
            this.officerLiqDirty = false;
            form.submit();
        },

        officerLiqReleased() {
            if (!this.active) return 0;
            return Number(this.active.released_amount ?? this.active.total_amount ?? 0);
        },

        officerLiqSpent() {
            if (!this.active || !Array.isArray(this.active.items)) return 0;
            const sum = this.active.items.reduce((acc, it) => {
                const qty = Number(it.quantity) || 0;
                const cost = Number(this.officerLiqCosts[it.item_id]) || 0;
                return acc + (qty * cost);
            }, 0);
            return Math.round(sum * 100) / 100;
        },

        officerLiqChange() {
            const diff = this.officerLiqReleased() - this.officerLiqSpent();
            return diff > 0 ? Math.round(diff * 100) / 100 : 0;
        },

        openReadyModal(id) {
            this.active = this.records[id] || null;
            if (!this.active) return;
            this.readyModalOpen = true;
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },

        releaseMax() {
            const req = Number(this.active?.total_amount || 0);
            const lim = Number(this.currentLimit || 0);
            return Math.round(Math.min(req, lim) * 100) / 100;
        },

        validateReleaseAmount() {
            const val = Number(this.releaseAmount);
            const req = Math.round(Number(this.active?.total_amount || 0) * 100) / 100;
            const lim = Math.round(Number(this.currentLimit || 0) * 100) / 100;
            const fmt = (n) => Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            if (!Number.isFinite(val) || val <= 0) {
                this.releaseAmountError = 'Enter an amount greater than ₱0.00.';
            } else if (val > lim) {
                this.releaseAmountError = 'Cannot exceed the Petty Cash Limit of ₱' + fmt(lim) + '.';
            } else if (val > req) {
                this.releaseAmountError = 'Cannot exceed the Requested Amount of ₱' + fmt(req) + '.';
            } else {
                this.releaseAmountError = '';
            }
        },

        formatReleaseInput(el) {
            if (!el) return;
            const v = String(el.value || '');
            const caret = typeof el.selectionStart === 'number' ? el.selectionStart : v.length;
            const dotPos = v.indexOf('.');
            const editingInt = dotPos === -1 || caret <= dotPos;

            let c = v.replace(/[^0-9.]/g, '');
            const d = c.indexOf('.');
            if (d !== -1) c = c.slice(0, d + 1) + c.slice(d + 1).replace(/\./g, '').slice(0, 2);
            const parts = c.split('.');
            const intRaw = (parts[0] || '').replace(/^0+(?=\d)/, '').slice(0, 8);
            const hasDot = parts.length > 1;
            const decRaw = hasDot ? parts[1] : '00';

            if (!intRaw && (!hasDot || decRaw === '' || /^0+$/.test(decRaw))) {
                el.value = '';
                this.releaseAmountDisplay = '';
                this.releaseAmount = 0;
                this.validateReleaseAmount();
                return;
            }

            const intPart = intRaw || '0';
            const intFmt = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
            const formatted = intFmt + '.' + decRaw;
            el.value = formatted;
            this.releaseAmountDisplay = formatted;
            this.releaseAmount = parseFloat(intPart + '.' + (decRaw || '00')) || 0;
            this.validateReleaseAmount();

            if (editingInt) {
                const digitsBefore = v.slice(0, caret).replace(/[^0-9]/g, '').length;
                const targetDigits = Math.min(digitsBefore, intPart.length);
                let nc = 0, seen = 0;
                while (nc < intFmt.length && seen < targetDigits) {
                    if (/\d/.test(intFmt[nc])) seen++;
                    nc++;
                }
                el.setSelectionRange(nc, nc);
            } else {
                const decOffset = Math.max(0, caret - dotPos - 1);
                const nc2 = Math.min(formatted.length, intFmt.length + 1 + decOffset);
                el.setSelectionRange(nc2, nc2);
            }
        },

        finalizeReleaseInput() {
            const n = Number(this.releaseAmount);
            if (Number.isFinite(n) && n > 0) {
                this.releaseAmount = Math.round(n * 100) / 100;
                this.releaseAmountDisplay = this.releaseAmount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            } else {
                this.releaseAmount = 0;
                this.releaseAmountDisplay = '';
            }
            this.validateReleaseAmount();
        },

        openReleaseModal(id) {
            this.active = this.records[id] || null;
            if (!this.active) return;
            const initAmt = this.releaseMax();
            this.releaseAmount = initAmt;
            this.releaseAmountDisplay = initAmt > 0 ? initAmt.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '';
            this.releaseAmountError = '';
            this.releaseModalOpen = true;
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },

        openVerifyModal(id) {
            this.active = this.records[id] || null;
            this.verifyNotes = '';
            this.verifyModalOpen = !!this.active;
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },
    };
}
</script>
@endsection
