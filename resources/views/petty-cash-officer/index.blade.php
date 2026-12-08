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
                'url' => route('petty-cash.attachment', ['id' => $r->pc_id, 'attachmentId' => $att->attachment_id]),
            ])->values()->all(),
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
                'release' => ['Fund Release Queue', $counts['release']],
                'completed' => ['Completed', $counts['completed']],
                'all' => ['All', $counts['all']],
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
                <h2 class="text-sm font-semibold text-slate-900">Approved Petty Cash &amp; Reimbursements</h2>
                <p class="mt-0.5 text-[11px] text-slate-500">Fund: {{ $fundName }}{{ $custodianName ? ' · Custodian: '.$custodianName : '' }}</p>
            </div>
            <form method="GET" action="{{ route('petty-cash.index') }}" class="flex items-center gap-2">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <input
                    type="text"
                    name="search"
                    value="{{ $search }}"
                    placeholder="Search PCV #, payee, OR#..."
                    class="w-56 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs focus:border-[#0025cc] focus:bg-white focus:outline-none"
                >
                <button type="submit" class="rounded-xl bg-[#0025cc] px-3.5 py-2 text-xs font-semibold text-white hover:bg-[#001da8]">Search</button>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-slate-100 bg-slate-50/70 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <th class="px-5 py-3">PCV No.</th>
                        <th class="px-4 py-3">Type</th>
                        <th class="px-4 py-3">Payee &amp; Purpose</th>
                        <th class="px-4 py-3">Approved / Released</th>
                        <th class="px-4 py-3">Post-Release</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-5 py-3 text-center">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($requests as $r)
                        <tr class="transition hover:bg-slate-50/70">
                            <td class="whitespace-nowrap px-5 py-3.5">
                                <div class="font-semibold text-slate-900">{{ $r->pc_form_number }}</div>
                                <div class="mt-0.5 text-[11px] text-slate-400">Approved {{ $r->approved_at ? \Carbon\Carbon::parse($r->approved_at)->format('M d, Y') : '—' }}</div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5">
                                @if($r->request_type === 'reimbursement')
                                    <span class="rounded-full bg-purple-50 px-2.5 py-1 text-[11px] font-semibold text-purple-700">Reimbursement</span>
                                @else
                                    <span class="rounded-full bg-blue-50 px-2.5 py-1 text-[11px] font-semibold text-blue-700">Petty Cash</span>
                                @endif
                            </td>
                            <td class="max-w-xs px-4 py-3.5">
                                <div class="font-medium text-slate-900">{{ $r->payee_name }} · <span class="text-slate-500">{{ $r->expense_category }}</span></div>
                                <div class="mt-0.5 truncate text-[11px] text-slate-500">{{ $r->purpose }}</div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5 font-semibold text-slate-900">
                                ₱{{ number_format((float) ($r->released_amount ?? $r->total_amount), 2) }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5">
                                @if(!empty($r->rr_id))
                                    <div class="mb-1">
                                        <span class="inline-flex items-center rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-700">
                                            {{ $r->rr_form_number }} · {{ $r->rr_status }}
                                        </span>
                                    </div>
                                @endif
                                @if(!empty($r->liq_id))
                                    <div class="mb-1">
                                        <span class="inline-flex items-center rounded-md bg-indigo-50 px-2 py-0.5 text-[10px] font-semibold text-indigo-700">
                                            {{ $r->liq_form_number }} · {{ $r->liq_status }}
                                        </span>
                                    </div>
                                @endif
                                @if($r->actual_spent !== null)
                                    <div class="font-medium text-slate-800">Spent: ₱{{ number_format((float) $r->actual_spent, 2) }}</div>
                                    @if((float) ($r->change_returned ?? 0) > 0)
                                        <div class="mt-0.5 text-[10px] font-semibold text-amber-700">Change: ₱{{ number_format((float) $r->change_returned, 2) }}</div>
                                    @else
                                        <div class="mt-0.5 text-[10px] text-emerald-600">No change</div>
                                    @endif
                                @elseif(empty($r->rr_id) && empty($r->liq_id))
                                    <span class="text-[11px] text-slate-400">{{ $r->status === 'Released' ? 'Awaiting Receiving Report' : 'Pending' }}</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5">
                                @php
                                    $stCls = match ($r->status) {
                                        'Approved' => 'bg-indigo-50 text-indigo-700',
                                        'Ready for Release' => 'bg-violet-50 text-violet-700',
                                        'Released' => 'bg-amber-50 text-amber-800',
                                        'Liquidation Submitted' => 'bg-sky-50 text-sky-700',
                                        'Liquidation Revision' => 'bg-rose-50 text-rose-700',
                                        'Completed' => 'bg-emerald-50 text-emerald-700',
                                        default => 'bg-slate-100 text-slate-700',
                                    };
                                @endphp
                                <span class="rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $stCls }}">{{ $r->status }}</span>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5">
                                <div class="flex items-center justify-center gap-1.5">
                                    <button
                                        type="button"
                                        @click="openViewModal({{ (int) $r->pc_id }})"
                                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-50"
                                        title="View details"
                                    >
                                        <i data-lucide="eye" class="h-3.5 w-3.5"></i>
                                    </button>

                                    @if($r->status === 'Approved')
                                        <form method="POST" action="{{ route('petty-cash.ready', $r->pc_id) }}" class="inline">
                                            @csrf
                                            <button type="submit" class="rounded-lg border border-violet-200 bg-violet-50 px-2.5 py-1.5 text-[11px] font-semibold text-violet-700 hover:bg-violet-100">
                                                Mark Ready
                                            </button>
                                        </form>
                                    @endif

                                    @if(in_array($r->status, ['Approved', 'Ready for Release'], true))
                                        <button
                                            type="button"
                                            @click="openReleaseModal({{ (int) $r->pc_id }})"
                                            class="inline-flex items-center gap-1 rounded-lg bg-[#0025cc] px-2.5 py-1.5 text-[11px] font-semibold text-white hover:bg-[#001da8]"
                                        >
                                            <i data-lucide="banknote" class="h-3.5 w-3.5"></i>
                                            <span>Release Funds</span>
                                        </button>
                                    @endif

                                    @if($r->status === 'Liquidation Submitted')
                                        <span class="inline-flex items-center gap-1 rounded-lg border border-sky-200 bg-sky-50 px-2.5 py-1.5 text-[11px] font-semibold text-sky-700" title="Reviewed by Accounting in Liquidation Reports">
                                            <i data-lucide="clock" class="h-3.5 w-3.5"></i>
                                            <span>Accounting Review</span>
                                        </span>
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
                    <h3 class="text-base font-semibold text-slate-900">Confirm Petty Cash Release</h3>
                    <p class="mt-0.5 text-xs text-slate-500" x-text="active ? (active.pc_form_number + ' · ' + active.payee_name) : ''"></p>
                </div>

                <form :action="active ? (baseUrl + '/' + active.pc_id + '/release') : '#'" method="POST" class="p-6 space-y-4">
                    @csrf
                    <input type="hidden" name="releaser_signature" :value="defaultSignature">

                    <div class="rounded-xl border border-blue-100 bg-blue-50/70 p-3.5 text-xs text-blue-900">
                        <p class="font-semibold">Approved Amount: ₱<span x-text="active ? Number(active.total_amount).toLocaleString('en-PH', {minimumFractionDigits:2}) : '0.00'"></span></p>
                        <p class="mt-1 text-[11px] text-blue-700">After releasing funds, the Purchaser must submit a Receiving Report (verified by Receiving Officer) and then a Liquidation Report to Accounting to close this voucher.</p>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700">Amount to Release</label>
                        <input
                            type="number"
                            step="0.01"
                            min="0.01"
                            :max="active ? Math.min(active.total_amount, currentLimit) : currentLimit"
                            name="released_amount"
                            x-model="releaseAmount"
                            required
                            class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-900 focus:border-[#0025cc] focus:outline-none"
                        >
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700">Release Remarks (optional)</label>
                        <textarea name="release_notes" rows="2" placeholder="Optional cash release note..." class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs focus:border-[#0025cc] focus:outline-none"></textarea>
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="releaseModalOpen = false" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Cancel</button>
                        <button type="submit" class="rounded-xl bg-[#0025cc] px-4 py-2 text-xs font-semibold text-white hover:bg-[#001da8]">Confirm &amp; Mark Released</button>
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

                <div class="flex-1 overflow-y-auto p-6 space-y-4 text-xs" x-if="active">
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
                        <form :action="baseUrl + '/' + active.pc_id + '/return-liquidation'" method="POST" @submit="if(!verifyNotes.trim()){ $event.preventDefault(); alert('Please enter a reason before returning this liquidation.'); }">
                            @csrf
                            <input type="hidden" name="verification_notes" :value="verifyNotes">
                            <button type="submit" class="rounded-xl border border-amber-300 bg-amber-50 px-3.5 py-2 text-xs font-semibold text-amber-800 hover:bg-amber-100">Return for Revision</button>
                        </form>
                        <form :action="baseUrl + '/' + active.pc_id + '/verify-liquidation'" method="POST">
                            @csrf
                            <input type="hidden" name="verification_notes" :value="verifyNotes">
                            <input type="hidden" name="verifier_signature" :value="defaultSignature">
                            <button type="submit" class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700">
                                Verify &amp; Mark Completed
                            </button>
                        </form>
                    </div>
                </div>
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
                        <p class="mt-0.5 text-xs text-slate-500" x-text="active ? (active.expense_category + ' · ' + active.status) : ''"></p>
                    </div>
                    <button type="button" @click="viewModalOpen = false" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100">
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>

                <div class="flex-1 overflow-y-auto px-6 py-5 space-y-4 text-xs" x-if="active">
                    <div class="grid grid-cols-2 gap-3 rounded-xl border border-slate-200 bg-slate-50/70 p-3.5 sm:grid-cols-3">
                        <div>
                            <p class="text-[10px] font-semibold uppercase text-slate-400">Payee</p>
                            <p class="mt-0.5 font-semibold text-slate-900" x-text="active.payee_name"></p>
                        </div>
                        <div>
                            <p class="text-[10px] font-semibold uppercase text-slate-400">Approved By</p>
                            <p class="mt-0.5 font-semibold text-slate-900" x-text="active.approver_name || 'School Administrator'"></p>
                            <p class="text-[11px] text-slate-500" x-text="active.approved_at"></p>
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
                                    <th class="px-3 py-2 text-right">Unit Cost</th>
                                    <th class="px-3 py-2 text-right">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <template x-for="(it, idx) in active.items" :key="idx">
                                    <tr>
                                        <td class="px-3 py-2 font-medium text-slate-800" x-text="it.item_description"></td>
                                        <td class="px-3 py-2 text-slate-600" x-text="it.unit"></td>
                                        <td class="px-3 py-2 text-right" x-text="it.quantity"></td>
                                        <td class="px-3 py-2 text-right">₱<span x-text="Number(it.unit_cost).toLocaleString('en-PH', {minimumFractionDigits:2})"></span></td>
                                        <td class="px-3 py-2 text-right font-semibold">₱<span x-text="Number(it.subtotal).toLocaleString('en-PH', {minimumFractionDigits:2})"></span></td>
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
                </div>

                <div class="flex justify-end border-t border-slate-100 px-6 py-3.5">
                    <button type="button" @click="viewModalOpen = false" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Close</button>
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
        releaseModalOpen: false,
        verifyModalOpen: false,
        settingsModalOpen: false,
        settingsTab: 'settings',
        releaseAmount: 0,
        verifyNotes: '',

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
            this.viewModalOpen = !!this.active;
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },

        openReleaseModal(id) {
            this.active = this.records[id] || null;
            if (!this.active) return;
            this.releaseAmount = Math.min(Number(this.active.total_amount || 0), this.currentLimit);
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
