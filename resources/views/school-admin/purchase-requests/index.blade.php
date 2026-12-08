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
        init() {
            const autoId = {{ (int) request('view_pr', 0) }};
            if (autoId && this.records[autoId]) {
                this.openReview(autoId);
            }
        },
        openReview(id) {
            this.active = this.records[id] || null;
            this.reviewNotes = '';
            this.reviewOpen = !!this.active;
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },
    }"
    class="space-y-5"
>
    {{-- Tabs --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="inline-flex items-center gap-1 rounded-2xl border border-slate-200 bg-white p-1">
            @foreach([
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
                    placeholder="Search PR #, department, purpose..."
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
                        <th class="px-4 py-3">Department &amp; Purpose</th>
                        <th class="px-4 py-3">Items</th>
                        <th class="px-4 py-3">Requested By</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-5 py-3 text-center">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($requests as $r)
                        @php
                            $stCls = match ($r->status) {
                                'Submitted' => 'bg-blue-50 text-blue-700',
                                'Approved' => 'bg-emerald-50 text-emerald-700',
                                'Canvassed' => 'bg-indigo-50 text-indigo-700',
                                'Minor Revision' => 'bg-amber-50 text-amber-800',
                                'Rejected' => 'bg-rose-50 text-rose-700',
                                default => 'bg-slate-100 text-slate-700',
                            };
                            $firstItem = $r->items->first();
                            $extraItems = max(0, $r->items->count() - 1);
                        @endphp
                        <tr class="transition hover:bg-slate-50/70">
                            <td class="whitespace-nowrap px-5 py-3.5 font-semibold text-slate-900">{{ $r->pr_number }}</td>
                            <td class="whitespace-nowrap px-4 py-3.5">
                                <span class="rounded-md px-2 py-0.5 text-[11px] font-semibold {{ $r->urgency === 'Urgent' ? 'bg-rose-50 text-rose-700' : 'bg-emerald-50 text-emerald-700' }}">
                                    {{ $r->urgency }}
                                </span>
                            </td>
                            <td class="max-w-xs px-4 py-3.5">
                                @if($r->department)
                                    <div class="font-semibold text-slate-800">{{ $r->department }}</div>
                                @endif
                                <div class="truncate text-slate-600">{{ $r->purpose }}</div>
                            </td>
                            <td class="px-4 py-3.5 text-slate-700">
                                @if($firstItem)
                                    <div class="font-medium">{{ $firstItem->quantity }} {{ $firstItem->unit }} {{ $firstItem->item_name }}</div>
                                    @if($extraItems > 0)
                                        <span class="text-[10px] text-slate-500">+{{ $extraItems }} more</span>
                                    @endif
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5 text-slate-600">{{ $r->requester_name }}</td>
                            <td class="whitespace-nowrap px-4 py-3.5">
                                <span class="rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $stCls }}">{{ $r->status }}</span>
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
            @keydown.escape.window="if (reviewOpen) reviewOpen = false"
            @click.self="reviewOpen = false"
            class="fixed inset-0 z-[110] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        >
            <div class="flex max-h-[90vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl" x-show="active">
                <div class="flex shrink-0 items-start justify-between gap-4 border-b border-slate-100 px-6 py-4">
                    <div>
                        <div class="flex items-center gap-2">
                            <h3 class="text-base font-semibold text-slate-900" x-text="active ? active.pr_number : ''"></h3>
                            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-700" x-text="active ? active.status : ''"></span>
                        </div>
                        <p class="mt-0.5 text-xs text-slate-500" x-text="active ? ('Requested by ' + active.requester_name + (active.department ? ' · ' + active.department : '')) : ''"></p>
                    </div>
                    <button type="button" @click="reviewOpen = false" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700">
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>

                <div class="flex-1 space-y-4 overflow-y-auto px-6 py-5 text-xs" x-if="active">
                    <div class="grid grid-cols-2 gap-3">
                        <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3">
                            <div class="text-[10px] font-semibold uppercase text-slate-400">Urgency</div>
                            <div class="mt-0.5 font-semibold text-slate-800" x-text="active.urgency"></div>
                        </div>
                        <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3">
                            <div class="text-[10px] font-semibold uppercase text-slate-400">Date Needed</div>
                            <div class="mt-0.5 font-semibold text-slate-800" x-text="active.date_needed"></div>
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
                                    <th class="px-3 py-2 text-right">Qty</th>
                                    <th class="px-3.5 py-2">Specifications</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <template x-for="(it, idx) in active.items" :key="idx">
                                    <tr>
                                        <td class="px-3.5 py-2 font-medium text-slate-800" x-text="it.item_name"></td>
                                        <td class="px-3 py-2 text-slate-600" x-text="it.unit"></td>
                                        <td class="px-3 py-2 text-right font-semibold text-slate-800" x-text="it.quantity"></td>
                                        <td class="px-3.5 py-2 text-slate-500" x-text="it.specifications || '—'"></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                    <template x-if="active.status === 'Submitted'">
                        <div>
                            <label class="mb-1.5 block text-xs font-medium text-slate-700">Review Notes <span class="text-slate-400">(required if returning or rejecting)</span></label>
                            <textarea
                                x-model="reviewNotes"
                                rows="2"
                                placeholder="Add remarks or instructions for the Purchaser..."
                                class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                            ></textarea>
                        </div>
                    </template>
                </div>

                <div class="flex shrink-0 flex-wrap items-center justify-end gap-2 border-t border-slate-100 bg-slate-50/70 px-6 py-3.5" x-if="active">
                    <button type="button" @click="reviewOpen = false" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Close</button>

                    <template x-if="active.status === 'Submitted'">
                        <div class="flex flex-wrap items-center gap-2">
                            <form :action="baseUrl + '/' + active.pr_id + '/reject'" method="POST" @submit="if (!reviewNotes.trim()) { $event.preventDefault(); alert('Please provide review notes before rejecting.'); }">
                                @csrf
                                <input type="hidden" name="review_notes" :value="reviewNotes">
                                <button type="submit" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-100">Reject</button>
                            </form>
                            <form :action="baseUrl + '/' + active.pr_id + '/return'" method="POST" @submit="if (!reviewNotes.trim()) { $event.preventDefault(); alert('Please provide review notes before returning for revision.'); }">
                                @csrf
                                <input type="hidden" name="review_notes" :value="reviewNotes">
                                <button type="submit" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-2 text-xs font-semibold text-amber-800 hover:bg-amber-100">Return</button>
                            </form>
                            <form :action="baseUrl + '/' + active.pr_id + '/approve'" method="POST">
                                @csrf
                                <input type="hidden" name="review_notes" :value="reviewNotes">
                                <button type="submit" class="rounded-xl bg-[#0025cc] px-5 py-2 text-xs font-semibold text-white hover:bg-[#001da8]">Approve for Canvass</button>
                            </form>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </template>
</div>
@endsection
