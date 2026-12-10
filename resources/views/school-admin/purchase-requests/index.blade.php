@extends('layouts.admin-layout')

@section('title', 'Purchase Request Approvals')

@section('content')
@php
    $recordsJson = $requests->map(function ($r) {
        return [
            'pr_id' => (int) $r->pr_id,
            'pr_number' => (string) $r->pr_number,
            'status' => (string) $r->status,
            'department' => (string) ($r->department ?? ''),
            'purpose' => (string) ($r->purpose ?? ''),
            'urgency' => (string) ($r->urgency ?? 'Non-Urgent'),
            'date_needed' => $r->date_needed ? \Carbon\Carbon::parse($r->date_needed)->format('M d, Y') : '—',
            'requester_name' => (string) ($r->requester_name ?? 'Purchaser'),
            'reviewer_name' => $r->reviewer_name,
            'review_notes' => (string) ($r->review_notes ?? ''),
            'canvass_number' => $r->canvass_number,
            'submitted_at' => $r->submitted_at ? \Carbon\Carbon::parse($r->submitted_at)->format('M d, Y h:i A') : '',
            'items' => collect($r->items ?? [])->map(fn ($it) => [
                'pr_item_id' => (int) $it->pr_item_id,
                'item_name' => (string) $it->item_name,
                'unit' => (string) $it->unit,
                'quantity' => (int) $it->quantity,
                'specifications' => (string) ($it->specifications ?? ''),
            ])->values()->all(),
        ];
    })->keyBy('pr_id')->all();
@endphp

<div
    x-data="{
        records: @js($recordsJson),
        baseUrl: @js(url('/school-admin/purchase-requests')),
        active: null,
        reviewOpen: false,
        reviewNotes: '',
        adjustedQuantities: {},
        qtyError: '',
        notesError: '',
        confirmAction: null,
        reviewItemsPerPage: 10,
        reviewItemPage: 1,
        itemsTooltipOpen: false,
        itemsTooltipList: [],
        itemsTooltipStyle: '',
        showItemsTooltip(prId, el) {
            const rec = this.records[prId];
            if (!rec || !Array.isArray(rec.items) || rec.items.length <= 1) return;
            this.itemsTooltipList = rec.items.slice(1);
            if (el && typeof el.getBoundingClientRect === 'function') {
                const rect = el.getBoundingClientRect();
                const tipW = 240;
                const estH = Math.min(260, 44 + Math.min(10, this.itemsTooltipList.length) * 22);
                const openUp = (window.innerHeight - rect.bottom) < estH && rect.top > estH;
                const top = openUp ? Math.max(12, rect.top - estH - 6) : (rect.bottom + 6);
                const left = Math.min(Math.max(12, rect.left), Math.max(12, window.innerWidth - tipW - 12));
                this.itemsTooltipStyle = 'top:' + Math.round(top) + 'px;left:' + Math.round(left) + 'px;';
            }
            this.itemsTooltipOpen = true;
        },
        hideItemsTooltip() {
            this.itemsTooltipOpen = false;
        },
        init() {
            const autoId = {{ (int) request('view_pr', 0) }};
            if (autoId && this.records[autoId]) {
                this.openReview(autoId);
            }
        },
        openReview(id) {
            this.active = this.records[id] || null;
            this.reviewNotes = '';
            this.qtyError = '';
            this.notesError = '';
            this.confirmAction = null;
            this.reviewItemPage = 1;
            const map = {};
            if (this.active && Array.isArray(this.active.items)) {
                this.active.items.forEach(it => {
                    map[it.pr_item_id] = String(it.quantity);
                });
            }
            this.adjustedQuantities = map;
            this.reviewOpen = !!this.active;
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },
        totalReviewItemPages() {
            const len = (this.active && Array.isArray(this.active.items)) ? this.active.items.length : 0;
            return Math.max(1, Math.ceil(len / this.reviewItemsPerPage));
        },
        goToReviewItemPage(p) {
            this.reviewItemPage = Math.max(1, Math.min(this.totalReviewItemPages(), Number(p) || 1));
        },
        prevReviewItemPage() {
            this.goToReviewItemPage(this.reviewItemPage - 1);
        },
        nextReviewItemPage() {
            this.goToReviewItemPage(this.reviewItemPage + 1);
        },
        adjustedItemsSummary() {
            if (!this.active || !Array.isArray(this.active.items)) return [];
            return this.active.items
                .filter(it => Number(this.adjustedQuantities[it.pr_item_id]) !== Number(it.quantity))
                .map(it => it.item_name + ' (' + it.quantity + ' → ' + this.adjustedQuantities[it.pr_item_id] + ')');
        },
        validateAdjustedQuantities() {
            if (!this.active || !Array.isArray(this.active.items)) return true;
            for (let i = 0; i < this.active.items.length; i++) {
                const it = this.active.items[i];
                const raw = String(this.adjustedQuantities[it.pr_item_id] ?? '').trim();
                const num = Number(raw);
                if (raw === '' || !Number.isInteger(num) || num < 1 || num > 9999) {
                    this.goToReviewItemPage(Math.floor(i / this.reviewItemsPerPage) + 1);
                    this.qtyError = 'Please enter a valid quantity (1–9999) for ' + it.item_name + '.';
                    return false;
                }
            }
            this.qtyError = '';
            return true;
        },
        requestDecision(action) {
            this.qtyError = '';
            this.notesError = '';
            if (action === 'approve') {
                if (!this.validateAdjustedQuantities()) return;
                if (this.adjustedItemsSummary().length > 0 && !String(this.reviewNotes || '').trim()) {
                    this.notesError = 'Please provide review notes explaining the quantity adjustment before approving.';
                    return;
                }
            } else {
                if (!String(this.reviewNotes || '').trim()) {
                    this.notesError = action === 'reject'
                        ? 'Please provide review notes before rejecting this request.'
                        : 'Please provide review notes before returning this request for revision.';
                    return;
                }
            }
            this.confirmAction = action;
        },
        executeDecision() {
            const action = this.confirmAction;
            if (!action) return;
            this.confirmAction = null;
            const refMap = {
                approve: this.$refs.approvePrForm,
                return: this.$refs.returnPrForm,
                reject: this.$refs.rejectPrForm,
            };
            const form = refMap[action];
            if (form) form.submit();
        },
    }"
    class="space-y-5"
>
    {{-- Tabs --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="inline-flex items-center gap-1 rounded-2xl border border-slate-200 bg-white p-1">
            @foreach([
                'all' => ['All', $counts['all']],
                'pending' => ['Pending Approval', $counts['pending']],
                'approved' => ['Approved', $counts['approved']],
                'returned' => ['Returned / Rejected', $counts['returned']],
            ] as $key => [$label, $cnt])
                <a
                    href="{{ route('school-admin.pr.index', ['tab' => $key]) }}"
                    class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-semibold transition {{ $tab === $key ? 'bg-[#0025cc] text-white' : 'text-slate-600 hover:bg-slate-100' }}"
                >
                    <span>{{ $label }}</span>
                    <span class="rounded-full px-1.5 py-0.5 text-[10px] {{ $tab === $key ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600' }}">{{ $cnt }}</span>
                </a>
            @endforeach
        </div>
    </div>

    @if(session('success'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-medium text-emerald-800">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-medium text-rose-800">{{ session('error') }}</div>
    @endif

    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
            <div>
                <h2 class="text-sm font-semibold text-slate-900">Purchase Requests (Pre-Canvass Approval)</h2>
                <p class="mt-0.5 text-[11px] text-slate-500">Approve items needed before the Purchaser proceeds to Canvass suppliers.</p>
            </div>
            <form method="GET" action="{{ route('school-admin.pr.index') }}" class="flex items-center gap-2">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <input
                    type="text"
                    name="search"
                    value="{{ $search }}"
                    placeholder="Search PR #, item, purpose..."
                    class="w-60 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs focus:border-[#0025cc] focus:bg-white focus:outline-none"
                >
                <button type="submit" class="rounded-xl bg-[#0025cc] px-3.5 py-2 text-xs font-semibold text-white hover:bg-[#001da8]">Search</button>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-slate-100 bg-slate-50/70 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <th class="px-5 py-3">PR No.</th>
                        <th class="px-4 py-3">Urgency</th>
                        <th class="px-4 py-3">Purpose</th>
                        <th class="px-4 py-3">Items</th>
                        <th class="px-4 py-3">Requested By</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-5 py-3 text-center">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($requests as $r)
                        @php
                            [$stCls, $stLabel, $stSub] = match ($r->status) {
                                'Submitted' => ['bg-amber-50 text-amber-700', 'Pending', 'Needs your approval'],
                                'Approved' => ['bg-emerald-50 text-emerald-700', 'Approved', null],
                                'Canvassed' => ['bg-indigo-50 text-indigo-700', 'Canvassed', null],
                                'Petty Cash' => ['bg-teal-50 text-teal-700', 'Petty Cash', null],
                                'Minor Revision' => ['bg-amber-50 text-amber-800', 'For Revision', null],
                                'Rejected' => ['bg-rose-50 text-rose-700', 'Rejected', null],
                                default => ['bg-slate-100 text-slate-700', $r->status, null],
                            };
                            $firstItem = $r->items->first();
                            $extraItems = max(0, $r->items->count() - 1);
                        @endphp
                        <tr class="transition hover:bg-slate-50/70">
                            <td class="whitespace-nowrap px-5 py-3.5">
                                <div class="font-semibold text-slate-900">{{ $r->pr_number }}</div>
                                @if(!empty($r->canvass_number))
                                    <div class="mt-0.5 text-[10px] font-medium text-indigo-600">{{ $r->canvass_number }}</div>
                                @elseif(!empty($r->petty_cash_number))
                                    <div class="mt-0.5 text-[10px] font-medium text-teal-600">{{ $r->petty_cash_number }}</div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5">
                                <span class="rounded-md px-2 py-0.5 text-[11px] font-semibold {{ $r->urgency === 'Urgent' ? 'bg-rose-50 text-rose-700' : 'bg-emerald-50 text-emerald-700' }}">
                                    {{ $r->urgency }}
                                </span>
                            </td>
                            <td class="max-w-xs px-4 py-3.5">
                                <div class="truncate text-slate-700">{{ $r->purpose }}</div>
                            </td>
                            <td class="px-4 py-3.5 text-slate-700">
                                @if($firstItem)
                                    <div class="font-medium">{{ $firstItem->quantity }} {{ $firstItem->unit }} {{ $firstItem->item_name }}</div>
                                    @if($extraItems > 0)
                                        <span
                                            @mouseenter="showItemsTooltip({{ (int) $r->pr_id }}, $el)"
                                            @mouseleave="hideItemsTooltip()"
                                            class="mt-0.5 inline-block cursor-default rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-600 transition hover:bg-blue-50 hover:text-[#0025cc]"
                                        >+{{ $extraItems }} more</span>
                                    @endif
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5 text-slate-600">{{ $r->requester_name }}</td>
                            <td class="whitespace-nowrap px-4 py-3.5">
                                <span class="inline-flex items-center rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $stCls }}">{{ $stLabel }}</span>
                                @if($stSub)
                                    <div class="mt-0.5 text-[10px] text-slate-500">{{ $stSub }}</div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-center">
                                <button
                                    type="button"
                                    @click="openReview({{ (int) $r->pr_id }})"
                                    class="inline-flex items-center gap-1 rounded-lg px-3 py-1.5 text-[11px] font-semibold transition {{ $r->status === 'Submitted' ? 'bg-[#0025cc] text-white hover:bg-[#001da8]' : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50' }}"
                                >
                                    <span>{{ $r->status === 'Submitted' ? 'Review' : 'View' }}</span>
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-12 text-center text-xs text-slate-400">No purchase requests in this queue.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- REVIEW MODAL --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="reviewOpen && active"
            x-transition.opacity
            @keydown.escape.window="if (reviewOpen && !confirmAction) reviewOpen = false"
            @click.self="if (!confirmAction) reviewOpen = false"
            class="fixed inset-0 z-[110] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        >
            <div class="flex max-h-[90vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl" x-show="active">
                <div class="flex shrink-0 items-start justify-between gap-4 border-b border-slate-100 px-6 py-4">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="text-base font-semibold text-slate-900" x-text="active ? active.pr_number : ''"></h3>
                            <span
                                class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold"
                                :class="{
                                    'bg-amber-50 text-amber-700': active && active.status === 'Submitted',
                                    'bg-emerald-50 text-emerald-700': active && active.status === 'Approved',
                                    'bg-indigo-50 text-indigo-700': active && active.status === 'Canvassed',
                                    'bg-teal-50 text-teal-700': active && active.status === 'Petty Cash',
                                    'bg-amber-50 text-amber-800': active && active.status === 'Minor Revision',
                                    'bg-rose-50 text-rose-700': active && active.status === 'Rejected',
                                    'bg-slate-100 text-slate-700': !active || active.status === 'Draft'
                                }"
                                x-text="active ? (active.status === 'Submitted' ? 'Pending' : (active.status === 'Minor Revision' ? 'For Revision' : active.status)) : ''"
                            ></span>
                        </div>
                        <p class="mt-0.5 text-xs text-slate-500" x-text="active ? ('Requested by ' + active.requester_name) : ''"></p>
                    </div>
                    <button type="button" @click="reviewOpen = false" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700">
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>

                <template x-if="active">
                <div class="flex-1 space-y-4 overflow-y-auto px-6 py-5 text-xs">
                    <div class="grid grid-cols-2 gap-3">
                        <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3">
                            <div class="text-[10px] font-semibold uppercase text-slate-400">Urgency</div>
                            <div class="mt-0.5 font-semibold text-slate-800" x-text="active.urgency"></div>
                        </div>
                        <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3">
                            <div class="text-[10px] font-semibold uppercase text-slate-400">Submitted</div>
                            <div class="mt-0.5 font-semibold text-slate-800" x-text="active.submitted_at || '—'"></div>
                        </div>
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5">
                        <div class="text-[10px] font-semibold uppercase text-slate-400">Purpose / Justification</div>
                        <p class="mt-1 whitespace-pre-wrap text-slate-800" x-text="active.purpose"></p>
                    </div>

                    <div class="overflow-hidden rounded-xl border border-slate-200">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-50 text-[11px] font-semibold text-slate-500">
                                <tr>
                                    <th class="px-3.5 py-2">Item</th>
                                    <th class="px-3 py-2">Unit</th>
                                    <th class="px-3 py-2 text-center">Qty</th>
                                    <th class="px-3.5 py-2">Specifications</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <template x-for="(it, idx) in active.items" :key="it.pr_item_id || idx">
                                    <tr x-show="idx >= (reviewItemPage - 1) * reviewItemsPerPage && idx < reviewItemPage * reviewItemsPerPage">
                                        <td class="px-3.5 py-2 font-medium text-slate-800" x-text="it.item_name"></td>
                                        <td class="px-3 py-2 text-slate-600" x-text="it.unit"></td>
                                        <td class="px-3 py-2 text-center font-semibold text-slate-800">
                                            <template x-if="active.status === 'Submitted'">
                                                <div class="inline-flex flex-col items-center">
                                                    <input
                                                        type="number"
                                                        step="1"
                                                        min="1"
                                                        max="9999"
                                                        x-model="adjustedQuantities[it.pr_item_id]"
                                                        @input="let v = String($event.target.value || '').replace(/\D/g, '').slice(0, 4); adjustedQuantities[it.pr_item_id] = v; $event.target.value = v; qtyError = '';"
                                                        class="w-20 rounded-lg border px-2 py-1 text-center text-xs font-semibold text-slate-800 focus:border-[#0025cc] focus:outline-none"
                                                        :class="Number(adjustedQuantities[it.pr_item_id]) !== Number(it.quantity) ? 'border-amber-400 bg-amber-50/60 text-amber-900' : 'border-slate-200 bg-white'"
                                                    >
                                                    <span
                                                        x-show="Number(adjustedQuantities[it.pr_item_id]) !== Number(it.quantity)"
                                                        x-cloak
                                                        class="mt-0.5 text-[10px] font-medium text-amber-700"
                                                        x-text="'original: ' + it.quantity"
                                                    ></span>
                                                </div>
                                            </template>
                                            <template x-if="active.status !== 'Submitted'">
                                                <span x-text="it.quantity"></span>
                                            </template>
                                        </td>
                                        <td class="px-3.5 py-2 text-slate-500" x-text="it.specifications || '—'"></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                        <div
                            x-show="active && active.items && active.items.length > reviewItemsPerPage"
                            x-cloak
                            class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 bg-slate-50/70 px-3.5 py-2 text-[11px] text-slate-600"
                        >
                            <span>
                                Showing items
                                <span class="font-semibold text-slate-800" x-text="((reviewItemPage - 1) * reviewItemsPerPage) + 1"></span>–<span class="font-semibold text-slate-800" x-text="Math.min(reviewItemPage * reviewItemsPerPage, active.items.length)"></span>
                                of <span class="font-semibold text-slate-800" x-text="active.items.length"></span>
                            </span>
                            <div class="inline-flex items-center gap-1">
                                <button
                                    type="button"
                                    @click="prevReviewItemPage()"
                                    :disabled="reviewItemPage <= 1"
                                    class="inline-flex h-7 items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                                >
                                    <span>‹ Prev</span>
                                </button>
                                <template x-for="p in totalReviewItemPages()" :key="'sa-pr-item-pg-' + p">
                                    <button
                                        type="button"
                                        @click="goToReviewItemPage(p)"
                                        class="inline-flex h-7 min-w-[28px] items-center justify-center rounded-lg px-2 font-semibold transition"
                                        :class="reviewItemPage === p ? 'bg-[#0025cc] text-white' : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50'"
                                        x-text="p"
                                    ></button>
                                </template>
                                <button
                                    type="button"
                                    @click="nextReviewItemPage()"
                                    :disabled="reviewItemPage >= totalReviewItemPages()"
                                    class="inline-flex h-7 items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                                >
                                    <span>Next ›</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <p x-show="qtyError" x-text="qtyError" x-cloak class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-medium text-rose-700"></p>

                    <template x-if="active.status !== 'Submitted' && active.review_notes">
                        <div class="rounded-xl border border-amber-200 bg-amber-50 p-3.5">
                            <div class="text-[10px] font-semibold uppercase text-amber-800">Review Notes</div>
                            <p class="mt-1 whitespace-pre-wrap text-amber-900" x-text="active.review_notes"></p>
                        </div>
                    </template>

                    <template x-if="active.status === 'Submitted'">
                        <div>
                            <label class="mb-1.5 block text-xs font-medium text-slate-700">Review Notes <span x-show="adjustedItemsSummary().length > 0 || notesError" x-cloak class="text-rose-500">*</span> <span class="text-slate-400">(required if adjusting qty, returning, or rejecting)</span></label>
                            <textarea
                                x-model="reviewNotes"
                                @input="notesError = ''"
                                rows="2"
                                placeholder="Add remarks or instructions for the Purchaser..."
                                class="w-full rounded-lg border bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                                :class="notesError ? 'border-rose-400 ring-2 ring-rose-100' : 'border-slate-200'"
                            ></textarea>
                            <p x-show="notesError" x-text="notesError" x-cloak class="mt-1 text-[11px] font-medium text-rose-600"></p>
                        </div>
                    </template>
                </div>
                </template>

                <template x-if="active">
                <div class="flex shrink-0 flex-wrap items-center justify-end gap-2 border-t border-slate-100 bg-slate-50/70 px-6 py-3.5">
                    <button type="button" @click="reviewOpen = false" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Close</button>

                    <template x-if="active.status === 'Submitted'">
                        <div class="flex flex-wrap items-center gap-2">
                            <form x-ref="rejectPrForm" :action="baseUrl + '/' + active.pr_id + '/reject'" method="POST">
                                @csrf
                                <input type="hidden" name="review_notes" :value="reviewNotes">
                                <button type="button" @click="requestDecision('reject')" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-100">Reject</button>
                            </form>
                            <form x-ref="returnPrForm" :action="baseUrl + '/' + active.pr_id + '/return'" method="POST">
                                @csrf
                                <input type="hidden" name="review_notes" :value="reviewNotes">
                                <button type="button" @click="requestDecision('return')" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-2 text-xs font-semibold text-amber-800 hover:bg-amber-100">Return</button>
                            </form>
                            <form x-ref="approvePrForm" :action="baseUrl + '/' + active.pr_id + '/approve'" method="POST">
                                @csrf
                                <input type="hidden" name="review_notes" :value="reviewNotes">
                                <template x-for="it in active.items" :key="'aq-' + it.pr_item_id">
                                    <input type="hidden" :name="'item_quantities[' + it.pr_item_id + ']'" :value="adjustedQuantities[it.pr_item_id]">
                                </template>
                                <button type="button" @click="requestDecision('approve')" class="rounded-xl bg-[#0025cc] px-5 py-2 text-xs font-semibold text-white hover:bg-[#001da8]">Approve for Canvass</button>
                            </form>
                        </div>
                    </template>
                </div>
                </template>
            </div>
        </div>
    </template>

    {{-- FLOATING EXTRA ITEMS TOOLTIP --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="itemsTooltipOpen && itemsTooltipList.length > 0"
            x-transition.opacity.duration.100ms
            :style="itemsTooltipStyle"
            class="pointer-events-none fixed z-[230] w-60 rounded-xl border border-slate-200 bg-slate-900 px-3 py-2.5 text-[11px] text-white shadow-xl"
        >
            <div class="mb-1.5 text-[10px] font-semibold uppercase tracking-wider text-slate-400">Other Requested Items</div>
            <ul class="space-y-1">
                <template x-for="(it, tIdx) in itemsTooltipList.slice(0, 10)" :key="tIdx">
                    <li class="flex items-start justify-between gap-2">
                        <span class="truncate font-medium text-slate-100" x-text="it.item_name"></span>
                        <span class="shrink-0 text-slate-300" x-text="it.quantity + ' ' + it.unit"></span>
                    </li>
                </template>
            </ul>
            <div x-show="itemsTooltipList.length > 10" class="mt-1.5 border-t border-slate-700 pt-1 text-[10px] text-slate-400" x-text="'+' + (itemsTooltipList.length - 10) + ' more items'"></div>
        </div>
    </template>

    {{-- DECISION CONFIRMATION MODAL --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="confirmAction && active"
            x-transition.opacity
            data-no-backdrop-close
            @keydown.escape.window="if (confirmAction) confirmAction = null"
            @click.self="confirmAction = null"
            class="fixed inset-0 z-[130] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        >
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl" x-show="active">
                <h3
                    class="text-base font-semibold text-slate-900"
                    x-text="confirmAction === 'approve'
                        ? 'Approve Purchase Request?'
                        : (confirmAction === 'return' ? 'Return for Revision?' : 'Reject Purchase Request?')"
                ></h3>
                <p
                    class="mt-1.5 text-xs text-slate-500"
                    x-text="confirmAction === 'approve'
                        ? ('Approve ' + (active ? active.pr_number : '') + ' so the Purchaser can proceed to canvassing suppliers?')
                        : (confirmAction === 'return'
                            ? ('Return ' + (active ? active.pr_number : '') + ' to the Purchaser for revision with your review notes?')
                            : ('Permanently reject ' + (active ? active.pr_number : '') + '? The Purchaser will not be able to edit or resubmit it.'))"
                ></p>

                <template x-if="confirmAction === 'approve' && adjustedItemsSummary().length > 0">
                    <div class="mt-3.5 rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-900">
                        <div class="text-[10px] font-semibold uppercase tracking-wider text-amber-800">Quantity Adjustments</div>
                        <p class="mt-1 font-medium" x-text="adjustedItemsSummary().join(', ')"></p>
                    </div>
                </template>

                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" @click="confirmAction = null" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Cancel</button>
                    <button
                        type="button"
                        @click="executeDecision()"
                        class="rounded-xl px-4 py-2 text-xs font-semibold text-white transition"
                        :class="confirmAction === 'approve'
                            ? 'bg-[#0025cc] hover:bg-[#001da8]'
                            : (confirmAction === 'return' ? 'bg-amber-600 hover:bg-amber-700' : 'bg-rose-600 hover:bg-rose-700')"
                        x-text="confirmAction === 'approve'
                            ? 'Confirm & Approve'
                            : (confirmAction === 'return' ? 'Confirm Return' : 'Confirm Reject')"
                    ></button>
                </div>
            </div>
        </div>
    </template>
</div>
@endsection
