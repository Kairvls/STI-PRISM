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
            'Draft' => ['bg-slate-100 text-slate-700', 'Draft'],
            'Submitted' => ['bg-blue-50 text-blue-700', 'Pending School Admin'],
            'Minor Revision' => ['bg-amber-50 text-amber-800', 'Needs Revision'],
            'Approved' => ['bg-indigo-50 text-indigo-700', 'Approved · For Release'],
            'Ready for Release' => ['bg-violet-50 text-violet-700', 'Ready for Pickup'],
            'Released' => ['bg-amber-100 text-amber-900', 'Released · Needs RR / Liquidation'],
            'Liquidation Submitted' => ['bg-sky-50 text-sky-700', 'Liquidation Under Accounting Review'],
            'Liquidation Revision' => ['bg-rose-50 text-rose-700', 'Liquidation Needs Revision'],
            'Completed' => ['bg-emerald-50 text-emerald-700', 'Completed'],
            'Rejected' => ['bg-rose-50 text-rose-700', 'Rejected'],
            default => ['bg-slate-100 text-slate-700', $status],
        };
    };
@endphp

<div
    x-data="purchaserPettyCashPage({
        records: @js($requestsJson),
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
                    <option value="all">All statuses</option>
                    @foreach(['Draft', 'Submitted', 'Minor Revision', 'Approved', 'Ready for Release', 'Released', 'Liquidation Submitted', 'Liquidation Revision', 'Completed', 'Rejected'] as $st)
                        <option value="{{ $st }}" {{ $statusFilter === $st ? 'selected' : '' }}>{{ $st }}</option>
                    @endforeach
                </select>
                <button type="submit" class="inline-flex items-center gap-1.5 rounded-xl bg-[#0025cc] px-3.5 py-2 text-xs font-semibold text-white hover:bg-[#001da8]">
                    <i data-lucide="filter" class="h-3.5 w-3.5"></i>
                    <span>Apply</span>
                </button>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-slate-100 bg-slate-50/70 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <th class="px-5 py-3">PCV No.</th>
                        <th class="px-4 py-3">Type</th>
                        <th class="px-4 py-3">Category &amp; Purpose</th>
                        <th class="px-4 py-3">Amount</th>
                        <th class="px-4 py-3">RR &amp; Liquidation</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-5 py-3 text-center">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($requests as $r)
                        @php [$badgeCls, $badgeLabel] = $statusBadge((string) $r->status); @endphp
                        <tr class="transition hover:bg-slate-50/70">
                            <td class="whitespace-nowrap px-5 py-3.5">
                                <div class="font-semibold text-slate-900">{{ $r->pc_form_number }}</div>
                                <div class="mt-0.5 text-[11px] text-slate-400">{{ $r->expense_date ? \Carbon\Carbon::parse($r->expense_date)->format('M d, Y') : '—' }}</div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5">
                                @if($r->request_type === 'reimbursement')
                                    <span class="inline-flex items-center gap-1 rounded-full bg-purple-50 px-2.5 py-1 text-[11px] font-semibold text-purple-700">Reimbursement</span>
                                @else
                                    <span class="inline-flex items-center gap-1 rounded-full bg-blue-50 px-2.5 py-1 text-[11px] font-semibold text-blue-700">Petty Cash</span>
                                @endif
                            </td>
                            <td class="max-w-xs px-4 py-3.5">
                                <div class="font-medium text-slate-900">{{ $r->expense_category }}</div>
                                <div class="mt-0.5 truncate text-[11px] text-slate-500" title="{{ $r->purpose }}">{{ $r->purpose }}</div>
                                <div class="mt-0.5 text-[10px] text-slate-400">Payee: {{ $r->payee_name }} · {{ $r->items->count() }} item(s)</div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5 font-semibold text-slate-900">
                                ₱{{ number_format((float) $r->total_amount, 2) }}
                                @if($r->released_amount !== null)
                                    <div class="mt-0.5 text-[10px] font-normal text-slate-500">Released: ₱{{ number_format((float) $r->released_amount, 2) }}</div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5">
                                @if(!empty($r->rr_id))
                                    <div class="mb-1 flex flex-wrap items-center gap-1">
                                        <a href="/purchaser/receiving-reports?view_rr={{ (int) $r->rr_id }}" class="inline-flex items-center rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-700 hover:bg-slate-200">
                                            {{ $r->rr_form_number }} · {{ $r->rr_status }}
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
                                @if($r->actual_spent !== null)
                                    <div class="font-medium text-slate-800">Spent: ₱{{ number_format((float) $r->actual_spent, 2) }}</div>
                                    @if((float) ($r->change_returned ?? 0) > 0)
                                        <div class="mt-0.5 text-[10px] font-semibold text-amber-700">Change: ₱{{ number_format((float) $r->change_returned, 2) }}</div>
                                    @else
                                        <div class="mt-0.5 text-[10px] text-emerald-600">No change (exact)</div>
                                    @endif
                                @elseif(empty($r->rr_id) && empty($r->liq_id))
                                    <span class="text-[11px] text-slate-400">{{ $r->status === 'Released' ? 'Needs Receiving Report' : 'Not started' }}</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5">
                                <span class="inline-flex items-center rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $badgeCls }}">
                                    {{ $badgeLabel }}
                                </span>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5">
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
                                        @php
                                            $rrDone = !empty($r->rr_id) && in_array($r->rr_status, ['Completed', 'Accepted'], true);
                                            $rrActive = !empty($r->rr_id) && !in_array($r->rr_status, ['Returned', 'Rejected'], true);
                                        @endphp
                                        @if(! $rrActive)
                                            <a
                                                href="/purchaser/receiving-reports?selected_pc={{ (int) $r->pc_id }}"
                                                class="inline-flex items-center gap-1 rounded-lg bg-[#0025cc] px-2.5 py-1.5 text-[11px] font-semibold text-white transition hover:bg-[#001da8]"
                                                title="Create Receiving Report (required before Liquidation)"
                                            >
                                                <i data-lucide="package-check" class="h-3.5 w-3.5"></i>
                                                <span>Create RR</span>
                                            </a>
                                        @elseif(! $rrDone)
                                            <a
                                                href="/purchaser/receiving-reports?view_rr={{ (int) $r->rr_id }}"
                                                class="inline-flex items-center gap-1 rounded-lg border border-amber-200 bg-amber-50 px-2.5 py-1.5 text-[11px] font-semibold text-amber-800 transition hover:bg-amber-100"
                                                title="Awaiting Receiving Officer verification before Liquidation"
                                            >
                                                <i data-lucide="clock" class="h-3.5 w-3.5"></i>
                                                <span>RR {{ $r->rr_status }}</span>
                                            </a>
                                        @elseif(empty($r->liq_id) || $r->status === 'Liquidation Revision')
                                            <a
                                                href="{{ !empty($r->liq_id) ? '/purchaser/liquidation-reports?view_liq='.(int) $r->liq_id : '/purchaser/liquidation-reports?selected_rr='.(int) $r->rr_id }}"
                                                class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-2.5 py-1.5 text-[11px] font-semibold text-white transition hover:bg-emerald-700"
                                                title="Submit Liquidation Report to Accounting"
                                            >
                                                <i data-lucide="receipt-text" class="h-3.5 w-3.5"></i>
                                                <span>{{ !empty($r->liq_id) ? 'Revise Liquidation' : 'Liquidate' }}</span>
                                            </a>
                                        @else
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

                                    @if(! $archiveView && in_array($r->status, ['Draft', 'Completed', 'Rejected'], true))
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
            @keydown.escape.window="if (formModalOpen && !discardModalOpen && !removeItemModalOpen) attemptCloseFormModal()"
            @click.self="attemptCloseFormModal()"
            class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        >
            <div class="flex max-h-[90vh] w-full max-w-3xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
                {{-- Header --}}
                <div class="flex shrink-0 items-start justify-between gap-4 border-b border-slate-100 px-6 py-4">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="text-base font-semibold text-slate-900" x-text="form.pc_id ? ('Edit ' + form.pc_form_number) : 'New Petty Cash / Reimbursement'"></h3>
                            <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-medium text-slate-600">
                                Limit ≤ ₱{{ number_format((float) $limit, 2) }}
                            </span>
                        </div>
                        <p class="mt-0.5 text-xs text-slate-500">
                            After release: Receiving Report (Receiving Officer) → Liquidation Report (Accounting).
                        </p>
                    </div>
                    <button type="button" @click="attemptCloseFormModal()" class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700">
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>

                <form
                    :action="form.pc_id ? (updateBaseUrl + '/' + form.pc_id) : storeUrl"
                    method="POST"
                    enctype="multipart/form-data"
                    @input="formDirty = true"
                    @change="formDirty = true"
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
                                    <p class="mt-0.5 text-[11px] leading-relaxed text-slate-500">Request cash upfront, buy items, then submit Receiving Report &amp; Liquidation.</p>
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
                                    <p class="mt-0.5 text-[11px] leading-relaxed text-slate-500">Paid out of pocket; after release, submit Receiving Report &amp; Liquidation.</p>
                                </div>
                            </label>
                        </div>

                        {{-- Compact Fund & Custodian Bar (expandable on click) --}}
                        <div x-data="{ editFund: false }" class="rounded-xl border border-slate-200/80 bg-slate-50/70 px-3.5 py-2.5">
                            <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-slate-600">
                                    <span>
                                        <span class="text-slate-400">Fund:</span>
                                        <span class="font-medium text-slate-800" x-text="form.petty_cash_fund_name || 'Not set'"></span>
                                    </span>
                                    <span class="hidden text-slate-300 sm:inline">•</span>
                                    <span>
                                        <span class="text-slate-400">Custodian:</span>
                                        <span class="font-medium text-slate-800" x-text="form.petty_cash_custodian_name || 'Petty Cash Officer'"></span>
                                    </span>
                                </div>
                                <button
                                    type="button"
                                    @click="editFund = !editFund"
                                    class="text-[11px] font-semibold text-[#0025cc] hover:underline"
                                    x-text="editFund ? 'Done' : 'Edit'"
                                ></button>
                            </div>

                            <div x-show="editFund" x-cloak class="mt-3 grid grid-cols-1 gap-3 border-t border-slate-200/80 pt-3 sm:grid-cols-2">
                                <div>
                                    <label class="mb-1 block text-[11px] font-medium text-slate-600">Petty Cash Fund</label>
                                    <input
                                        type="text"
                                        name="petty_cash_fund_name"
                                        data-no-max-limit
                                        x-model="form.petty_cash_fund_name"
                                        class="w-full rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                                    >
                                </div>
                                <div>
                                    <label class="mb-1 block text-[11px] font-medium text-slate-600">Petty Cash Custodian / Officer</label>
                                    <input
                                        type="text"
                                        name="petty_cash_custodian_name"
                                        data-no-max-limit
                                        x-model="form.petty_cash_custodian_name"
                                        placeholder="Petty Cash Officer"
                                        class="w-full rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                                    >
                                </div>
                            </div>
                        </div>

                        {{-- Section 1: Expense Details --}}
                        <div class="space-y-3.5">
                            <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Expense Details</div>

                            <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-3">
                                <div>
                                    <label class="mb-1.5 block text-xs font-medium text-slate-700">Expense Category <span class="text-rose-500">*</span></label>
                                    <select
                                        name="expense_category"
                                        x-model="form.expense_category"
                                        required
                                        class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                                    >
                                        @foreach($categories as $cat)
                                            <option value="{{ $cat }}">{{ $cat }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="mb-1.5 block text-xs font-medium text-slate-700">Date <span class="text-rose-500">*</span></label>
                                    <input
                                        type="date"
                                        name="expense_date"
                                        x-model="form.expense_date"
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
                                <div class="hidden border-b border-slate-100 bg-slate-50/80 px-3.5 py-2 text-[11px] font-medium text-slate-500 sm:grid sm:grid-cols-[minmax(0,1fr)_88px_72px_136px_32px] sm:gap-2.5">
                                    <span>Item Description</span>
                                    <span>Unit</span>
                                    <span>Qty</span>
                                    <span>Unit Cost</span>
                                    <span></span>
                                </div>

                                <div class="divide-y divide-slate-100">
                                    <template x-for="(item, idx) in form.items" :key="idx">
                                        <div class="grid grid-cols-12 items-center gap-2.5 p-3 sm:grid-cols-[minmax(0,1fr)_88px_72px_136px_32px] sm:px-3.5 sm:py-2.5">
                                            <div class="col-span-12 sm:col-span-1">
                                                <label class="mb-1 block text-[11px] font-medium text-slate-500 sm:hidden">Description</label>
                                                <input
                                                    type="text"
                                                    :name="'items[' + idx + '][item_description]'"
                                                    x-model="item.item_description"
                                                    required
                                                    placeholder="e.g. Door knob, bond paper"
                                                    class="w-full rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0025cc] focus:outline-none"
                                                >
                                            </div>
                                            <div class="col-span-4 sm:col-span-1">
                                                <label class="mb-1 block text-[11px] font-medium text-slate-500 sm:hidden">Unit</label>
                                                <input
                                                    type="text"
                                                    :name="'items[' + idx + '][unit]'"
                                                    x-model="item.unit"
                                                    required
                                                    list="pcUomList"
                                                    placeholder="pcs"
                                                    class="w-full rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                                                >
                                            </div>
                                            <div class="col-span-3 sm:col-span-1">
                                                <label class="mb-1 block text-[11px] font-medium text-slate-500 sm:hidden">Qty</label>
                                                <input
                                                    type="number"
                                                    step="0.01"
                                                    min="0.01"
                                                    :name="'items[' + idx + '][quantity]'"
                                                    x-model="item.quantity"
                                                    required
                                                    placeholder="1"
                                                    class="w-full rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                                                >
                                            </div>
                                            <div class="col-span-4 sm:col-span-1">
                                                <label class="mb-1 block text-[11px] font-medium text-slate-500 sm:hidden">Unit Cost</label>
                                                <input
                                                    type="number"
                                                    step="0.01"
                                                    min="0.01"
                                                    :name="'items[' + idx + '][unit_cost]'"
                                                    x-model="item.unit_cost"
                                                    required
                                                    placeholder="0.00"
                                                    class="w-full rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                                                >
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
                            </div>

                            <datalist id="pcUomList">
                                @foreach($uoms as $u)
                                    <option value="{{ $u }}"></option>
                                @endforeach
                            </datalist>

                            <div x-show="formTotal() > limit" x-cloak class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-[11px] font-medium text-rose-700">
                                Total exceeds the Petty Cash limit of ₱{{ number_format((float) $limit, 2) }}. Please use Purchase Canvass instead.
                            </div>
                        </div>

                        {{-- Section 3: Attachments --}}
                        <div class="space-y-2">
                            <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Supporting Documents</div>
                            @include('partials.multi-file-upload', [
                                'name' => 'attachments[]',
                                'title' => 'Official Receipt / Supporting Documents',
                                'subtitle' => 'Required for Reimbursement · Optional for Advance · PDF or image, up to 10 files (5 MB max).',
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
                                Save Draft
                            </button>
                            <button
                                type="submit"
                                @click="formSubmitAction = 'submit'"
                                :disabled="formTotal() > limit || formTotal() <= 0"
                                class="rounded-xl bg-[#0025cc] px-5 py-2 text-xs font-semibold text-white transition hover:bg-[#001da8] disabled:cursor-not-allowed disabled:opacity-40"
                            >
                                Submit to School Admin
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
                        <p class="mt-0.5 text-xs text-slate-500" x-text="activeRecord ? (activeRecord.expense_category + ' · ' + activeRecord.status) : ''"></p>
                    </div>
                    <button type="button" @click="viewModalOpen = false" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100">
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>

                <div class="flex-1 overflow-y-auto px-6 py-5 space-y-4 text-xs" x-if="activeRecord">
                    <template x-if="activeRecord.review_notes">
                        <div class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-amber-900">
                            <p class="font-semibold">School Administrator Notes:</p>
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
                                    <th class="px-3 py-2 text-right">Unit Cost</th>
                                    <th class="px-3 py-2 text-right">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <template x-for="(it, idx) in activeRecord.items" :key="idx">
                                    <tr>
                                        <td class="px-3 py-2 font-medium text-slate-800" x-text="it.item_description"></td>
                                        <td class="px-3 py-2 text-slate-600" x-text="it.unit"></td>
                                        <td class="px-3 py-2 text-right text-slate-700" x-text="it.quantity"></td>
                                        <td class="px-3 py-2 text-right text-slate-700">₱<span x-text="Number(it.unit_cost).toLocaleString('en-PH', {minimumFractionDigits:2, maximumFractionDigits:2})"></span></td>
                                        <td class="px-3 py-2 text-right font-semibold text-slate-900">₱<span x-text="Number(it.subtotal).toLocaleString('en-PH', {minimumFractionDigits:2, maximumFractionDigits:2})"></span></td>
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

                <div class="flex justify-end border-t border-slate-100 px-6 py-3.5">
                    <button type="button" @click="viewModalOpen = false" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Close</button>
                </div>
            </div>
        </div>
    </template>

    {{-- Remove Item Confirmation Modal --}}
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
</div>

<script>
function purchaserPettyCashPage(cfg) {
    return {
        records: cfg.records || {},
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
        pendingRemoveItemIdx: null,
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
            this.pendingRemoveItemIdx = null;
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
            this.pendingRemoveItemIdx = null;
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
            return Math.round(
                (this.form.items || []).reduce((sum, it) => sum + ((Number(it.quantity) || 0) * (Number(it.unit_cost) || 0)), 0) * 100
            ) / 100;
        },

        openViewModal(id) {
            this.activeRecord = this.records[id] || null;
            this.viewModalOpen = !!this.activeRecord;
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
