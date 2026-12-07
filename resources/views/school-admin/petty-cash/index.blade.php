@extends('layouts.admin-layout')

@section('title', 'Petty Cash Approvals')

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
            'review_notes' => (string) ($r->review_notes ?? ''),
            'requester_name' => (string) ($r->requester_name ?? ''),
            'submitted_at' => $r->submitted_at ? \Carbon\Carbon::parse($r->submitted_at)->format('M d, Y h:i A') : '—',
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
                'url' => route('school-admin.pc.attachment', ['id' => $r->pc_id, 'attachmentId' => $att->attachment_id]),
            ])->values()->all(),
        ];
    })->keyBy('pc_id')->all();
@endphp

<div
    x-data="schoolAdminPettyCashPage({
        records: @js($recordsJson),
        baseUrl: @js(url('/school-admin/petty-cash')),
        defaultSignature: @js($defaultSig),
        autoViewId: {{ (int) request('view_pc', 0) }},
    })"
    class="space-y-5"
>
    {{-- Tabs & Threshold Info --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="inline-flex items-center gap-1 rounded-2xl border border-slate-200 bg-white p-1">
            @foreach([
                'pending' => ['Pending Approval', $counts['pending']],
                'approved' => ['Approved & In Progress', $counts['approved']],
                'returned' => ['Returned / Rejected', $counts['returned']],
            ] as $key => [$label, $cnt])
                <a
                    href="{{ route('school-admin.pc.index', ['tab' => $key]) }}"
                    class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-semibold transition {{ $tab === $key ? 'bg-[#0025cc] text-white' : 'text-slate-600 hover:bg-slate-100' }}"
                >
                    <span>{{ $label }}</span>
                    <span class="rounded-full px-1.5 py-0.5 text-[10px] {{ $tab === $key ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600' }}">{{ $cnt }}</span>
                </a>
            @endforeach
        </div>

        <span class="inline-flex items-center gap-1.5 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800">
            <i data-lucide="banknote" class="h-3.5 w-3.5 text-amber-600"></i>
            <span>Petty Cash Limit: ≤ ₱{{ number_format((float) $limit, 2) }}</span>
        </span>
    </div>

    @if(session('success'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-medium text-emerald-800">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-medium text-rose-800">{{ session('error') }}</div>
    @endif

    {{-- Table Card --}}
    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
            <h2 class="text-sm font-semibold text-slate-900">Petty Cash &amp; Reimbursement Requests</h2>
            <form method="GET" action="{{ route('school-admin.pc.index') }}" class="flex items-center gap-2">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <input
                    type="text"
                    name="search"
                    value="{{ $search }}"
                    placeholder="Search PCV #, purpose, payee..."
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
                        <th class="px-4 py-3">Requested By &amp; Purpose</th>
                        <th class="px-4 py-3">Amount</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-5 py-3 text-center">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($requests as $r)
                        <tr class="transition hover:bg-slate-50/70">
                            <td class="whitespace-nowrap px-5 py-3.5">
                                <div class="font-semibold text-slate-900">{{ $r->pc_form_number }}</div>
                                <div class="mt-0.5 text-[11px] text-slate-400">{{ $r->expense_date ? \Carbon\Carbon::parse($r->expense_date)->format('M d, Y') : '—' }}</div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5">
                                @if($r->request_type === 'reimbursement')
                                    <span class="rounded-full bg-purple-50 px-2.5 py-1 text-[11px] font-semibold text-purple-700">Reimbursement</span>
                                @else
                                    <span class="rounded-full bg-blue-50 px-2.5 py-1 text-[11px] font-semibold text-blue-700">Petty Cash</span>
                                @endif
                            </td>
                            <td class="max-w-sm px-4 py-3.5">
                                <div class="font-medium text-slate-900">{{ $r->requester_name }} · <span class="text-slate-500">{{ $r->expense_category }}</span></div>
                                <div class="mt-0.5 truncate text-[11px] text-slate-500">{{ $r->purpose }}</div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5 font-semibold text-slate-900">
                                ₱{{ number_format((float) $r->total_amount, 2) }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5">
                                <span class="rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $r->status === 'Submitted' ? 'bg-amber-50 text-amber-800' : ($r->status === 'Completed' ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-700') }}">
                                    {{ $r->status }}
                                </span>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5">
                                <div class="flex items-center justify-center gap-1.5">
                                    <button
                                        type="button"
                                        @click="openReviewModal({{ (int) $r->pc_id }})"
                                        class="inline-flex items-center gap-1 rounded-lg px-3 py-1.5 text-[11px] font-semibold transition {{ $r->status === 'Submitted' ? 'bg-[#0025cc] text-white hover:bg-[#001da8]' : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50' }}"
                                    >
                                        <i data-lucide="{{ $r->status === 'Submitted' ? 'check-square' : 'eye' }}" class="h-3.5 w-3.5"></i>
                                        <span>{{ $r->status === 'Submitted' ? 'Review' : 'View' }}</span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center text-xs text-slate-400">No petty cash requests in this tab.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Review & Approve Modal --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="modalOpen && active"
            x-transition.opacity
            @keydown.escape.window="modalOpen = false"
            @click.self="modalOpen = false"
            class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        >
            <div class="flex max-h-[92vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl" x-show="active">
                <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                    <div>
                        <h3 class="text-base font-semibold text-slate-900" x-text="active ? active.pc_form_number : ''"></h3>
                        <p class="mt-0.5 text-xs text-slate-500" x-text="active ? ((active.request_type === 'reimbursement' ? 'Petty Cash Reimbursement' : 'Petty Cash Request') + ' · ' + active.expense_category) : ''"></p>
                    </div>
                    <button type="button" @click="modalOpen = false" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100">
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>

                <div class="flex-1 overflow-y-auto px-6 py-5 space-y-4 text-xs" x-if="active">
                    <div class="grid grid-cols-2 gap-3 rounded-xl border border-slate-200 bg-slate-50/70 p-3.5 sm:grid-cols-3">
                        <div>
                            <p class="text-[10px] font-semibold uppercase text-slate-400">Requested By</p>
                            <p class="mt-0.5 font-semibold text-slate-900" x-text="active.requester_name"></p>
                            <p class="text-[11px] text-slate-500" x-text="active.submitted_at"></p>
                        </div>
                        <div>
                            <p class="text-[10px] font-semibold uppercase text-slate-400">Fund &amp; Custodian</p>
                            <p class="mt-0.5 font-semibold text-slate-900" x-text="active.petty_cash_fund_name"></p>
                            <p class="text-[11px] text-slate-500" x-text="active.petty_cash_custodian_name || 'Petty Cash Officer'"></p>
                        </div>
                        <div>
                            <p class="text-[10px] font-semibold uppercase text-slate-400">Total Amount</p>
                            <p class="mt-0.5 text-base font-bold text-[#0025cc]">₱<span x-text="Number(active.total_amount).toLocaleString('en-PH', {minimumFractionDigits:2})"></span></p>
                        </div>
                    </div>

                    <div>
                        <p class="text-[11px] font-semibold uppercase text-slate-400">Purpose</p>
                        <p class="mt-1 text-slate-700" x-text="active.purpose"></p>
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

                    <template x-if="active.or_number">
                        <p class="text-xs text-slate-700"><strong>Official Receipt No.:</strong> <span x-text="active.or_number"></span></p>
                    </template>

                    <template x-if="active.attachments && active.attachments.length > 0">
                        <div>
                            <p class="mb-1.5 text-[11px] font-semibold uppercase text-slate-400">Attached Receipts / Supporting Files</p>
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

                    {{-- Approval / Return / Reject Action Area --}}
                    <template x-if="active.status === 'Submitted'">
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-3">
                            <label class="block text-xs font-semibold text-slate-700">Review Notes (required if returning or rejecting)</label>
                            <textarea
                                x-model="reviewNotes"
                                rows="2"
                                placeholder="Optional remarks for approval, or required reason for return/rejection..."
                                class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs focus:border-[#0025cc] focus:outline-none"
                            ></textarea>

                            <div class="flex flex-wrap items-center justify-end gap-2 pt-1">
                                <form :action="baseUrl + '/' + active.pc_id + '/reject'" method="POST" @submit="if(!reviewNotes.trim()){ $event.preventDefault(); alert('Please enter a reason before rejecting.'); }">
                                    @csrf
                                    <input type="hidden" name="review_notes" :value="reviewNotes">
                                    <button type="submit" class="rounded-xl border border-rose-200 bg-white px-3.5 py-2 text-xs font-semibold text-rose-600 hover:bg-rose-50">Reject</button>
                                </form>
                                <form :action="baseUrl + '/' + active.pc_id + '/return'" method="POST" @submit="if(!reviewNotes.trim()){ $event.preventDefault(); alert('Please enter revision notes before returning.'); }">
                                    @csrf
                                    <input type="hidden" name="review_notes" :value="reviewNotes">
                                    <button type="submit" class="rounded-xl border border-amber-300 bg-amber-50 px-3.5 py-2 text-xs font-semibold text-amber-800 hover:bg-amber-100">Return for Revision</button>
                                </form>
                                <form :action="baseUrl + '/' + active.pc_id + '/approve'" method="POST">
                                    @csrf
                                    <input type="hidden" name="review_notes" :value="reviewNotes">
                                    <input type="hidden" name="approver_signature" :value="defaultSignature">
                                    <button type="submit" class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700">
                                        Approve &amp; Send to Petty Cash Officer
                                    </button>
                                </form>
                            </div>
                        </div>
                    </template>
                </div>

                <div class="flex justify-end border-t border-slate-100 px-6 py-3.5">
                    <button type="button" @click="modalOpen = false" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Close</button>
                </div>
            </div>
        </div>
    </template>
</div>

<script>
function schoolAdminPettyCashPage(cfg) {
    return {
        records: cfg.records || {},
        baseUrl: cfg.baseUrl,
        defaultSignature: cfg.defaultSignature || '',
        modalOpen: false,
        active: null,
        reviewNotes: '',
        init() {
            if (cfg.autoViewId && this.records[cfg.autoViewId]) {
                this.openReviewModal(cfg.autoViewId);
            }
        },
        openReviewModal(id) {
            this.active = this.records[id] || null;
            this.reviewNotes = '';
            this.modalOpen = !!this.active;
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },
    };
}
</script>
@endsection
