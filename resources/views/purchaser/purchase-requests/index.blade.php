@extends('layouts.purchaser-layout')

@section('page-title', 'Purchase Requests')
@section('page-subtitle', 'Request School Administrator approval on items needed before canvassing suppliers.')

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
            'date_needed' => $r->date_needed ? \Carbon\Carbon::parse($r->date_needed)->format('Y-m-d') : '',
            'requester_name' => (string) ($r->requester_name ?? 'Purchaser'),
            'reviewer_name' => $r->reviewer_name,
            'review_notes' => (string) ($r->review_notes ?? ''),
            'canvass_id' => $r->canvass_id,
            'canvass_number' => $r->canvass_number,
            'canvass_status' => $r->canvass_status,
            'created_at' => $r->created_at ? \Carbon\Carbon::parse($r->created_at)->format('M d, Y h:i A') : '',
            'reviewed_at' => $r->reviewed_at ? \Carbon\Carbon::parse($r->reviewed_at)->format('M d, Y h:i A') : '',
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
    x-data="purchaserPurchaseRequestsPage({
        records: @js($recordsJson),
        storeUrl: @js(route('purchaser.pr.store')),
        updateBaseUrl: @js(url('/purchaser/purchase-requests')),
        autoViewId: {{ (int) request('view_pr', 0) }},
    })"
    class="space-y-5"
>
    {{-- Top Controls --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="inline-flex items-center gap-1 rounded-2xl border border-slate-200 bg-white p-1">
            <a
                href="{{ route('purchaser.pr.index') }}"
                class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-semibold transition {{ ! $archiveView ? 'bg-[#0025cc] text-white' : 'text-slate-600 hover:bg-slate-100' }}"
            >
                <span>Active</span>
                <span class="rounded-full px-1.5 py-0.5 text-[10px] {{ ! $archiveView ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600' }}">{{ $activeCount }}</span>
            </a>
            <a
                href="{{ route('purchaser.pr.index', ['tab' => 'archive']) }}"
                class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-semibold transition {{ $archiveView ? 'bg-[#0025cc] text-white' : 'text-slate-600 hover:bg-slate-100' }}"
            >
                <span>Archive</span>
                <span class="rounded-full px-1.5 py-0.5 text-[10px] {{ $archiveView ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600' }}">{{ $archiveCount }}</span>
            </a>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if($readyToCanvassCount > 0 && ! $archiveView)
                <a
                    href="{{ route('purchaser.pr.index', ['status' => 'Approved']) }}"
                    class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2 text-xs font-semibold text-emerald-800 transition hover:bg-emerald-100"
                >
                    <i data-lucide="scale" class="h-3.5 w-3.5"></i>
                    <span>{{ $readyToCanvassCount }} Ready to Canvass</span>
                </a>
            @endif
            <button
                type="button"
                @click="openCreateModal()"
                class="inline-flex items-center gap-2 rounded-xl bg-[#0025cc] px-4 py-2.5 text-xs font-semibold text-white shadow-sm transition hover:bg-[#001da8]"
            >
                <i data-lucide="plus" class="h-4 w-4"></i>
                <span>New Purchase Request</span>
            </button>
        </div>
    </div>

    @if(session('success'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-medium text-emerald-800">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-medium text-rose-800">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-medium text-rose-800">
            {{ $errors->first() }}
        </div>
    @endif

    {{-- Records Table Card --}}
    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
            <div class="flex items-center gap-2.5">
                <h2 class="text-sm font-semibold text-slate-900">{{ $archiveView ? 'Archived Purchase Requests' : 'Purchase Requests' }}</h2>
                <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-600">{{ $requests->count() }}</span>
            </div>

            <form method="GET" action="{{ route('purchaser.pr.index') }}" class="flex flex-wrap items-center gap-2">
                @if($archiveView)
                    <input type="hidden" name="tab" value="archive">
                @endif
                <div class="relative">
                    <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400"></i>
                    <input
                        type="text"
                        name="search"
                        value="{{ $search }}"
                        placeholder="Search PR #, item, purpose..."
                        class="h-9 w-56 rounded-lg border border-slate-200 bg-slate-50 pl-9 pr-3 text-xs text-slate-700 focus:border-[#0025cc] focus:bg-white focus:outline-none"
                    >
                </div>

                <select name="status" class="h-9 rounded-lg border border-slate-200 bg-slate-50 px-3 text-xs text-slate-700 focus:border-[#0025cc] focus:bg-white focus:outline-none">
                    <option value="">All statuses</option>
                    @foreach(['Draft', 'Submitted', 'Minor Revision', 'Approved', 'Canvassed', 'Rejected'] as $st)
                        <option value="{{ $st }}" {{ $statusFilter === $st ? 'selected' : '' }}>{{ $st }}</option>
                    @endforeach
                </select>

                <select name="urgency" class="h-9 rounded-lg border border-slate-200 bg-slate-50 px-3 text-xs text-slate-700 focus:border-[#0025cc] focus:bg-white focus:outline-none">
                    <option value="">All urgency</option>
                    <option value="Urgent" {{ $urgencyFilter === 'Urgent' ? 'selected' : '' }}>Urgent</option>
                    <option value="Non-Urgent" {{ $urgencyFilter === 'Non-Urgent' ? 'selected' : '' }}>Non-Urgent</option>
                </select>

                <div class="relative shrink-0" x-data="{ prDate: @js($dateFilter) }">
                    <button
                        type="button"
                        @click="const el = $refs.prDateInput; if (el && typeof el.showPicker === 'function') el.showPicker(); else if (el) { el.focus(); el.click(); }"
                        :class="prDate !== '' ? 'border-[#0025cc] bg-blue-50 text-[#0025cc]' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'"
                        class="inline-flex h-9 w-9 items-center justify-center rounded-lg border transition"
                        :title="prDate !== '' ? ('Date ' + prDate) : 'Filter by date'"
                    >
                        <i data-lucide="calendar" class="h-4 w-4"></i>
                    </button>
                    <input
                        type="date"
                        name="date"
                        x-ref="prDateInput"
                        x-model="prDate"
                        @change="$el.closest('form').submit()"
                        class="sr-only"
                    >
                    <button
                        type="button"
                        x-show="prDate !== ''"
                        x-cloak
                        @click="prDate = ''; $refs.prDateInput.value = ''; $el.closest('form').submit();"
                        class="absolute -right-1.5 -top-1.5 inline-flex h-4 w-4 items-center justify-center rounded-full bg-slate-700 text-[10px] font-bold leading-none text-white"
                        title="Clear date"
                    >×</button>
                </div>

                <button type="submit" class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#0025cc] px-3.5 text-xs font-semibold text-white hover:bg-[#001da8]">
                    <i data-lucide="filter" class="h-3.5 w-3.5"></i>
                    <span>Apply</span>
                </button>

                @if($search !== '' || $statusFilter !== '' || $urgencyFilter !== '' || $dateFilter !== '')
                    <a
                        href="{{ $archiveView ? route('purchaser.pr.index', ['tab' => 'archive']) : route('purchaser.pr.index') }}"
                        class="inline-flex h-9 items-center rounded-lg border border-slate-200 px-3 text-xs font-medium text-slate-600 hover:bg-slate-50"
                    >Clear</a>
                @endif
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
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Date</th>
                        <th class="px-5 py-3 text-center">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($requests as $r)
                        @php
                            [$badgeCls, $badgeLabel] = match ($r->status) {
                                'Draft' => ['bg-slate-100 text-slate-700', 'Draft'],
                                'Submitted' => ['bg-blue-50 text-blue-700', 'Awaiting School Admin'],
                                'Minor Revision' => ['bg-amber-50 text-amber-800', 'For Revision'],
                                'Approved' => ['bg-emerald-50 text-emerald-700', 'Approved · Ready to Canvass'],
                                'Canvassed' => ['bg-indigo-50 text-indigo-700', 'Canvassed'],
                                'Rejected' => ['bg-rose-50 text-rose-700', 'Rejected'],
                                default => ['bg-slate-100 text-slate-700', $r->status],
                            };
                            $firstItem = $r->items->first();
                            $extraItems = max(0, $r->items->count() - 1);
                        @endphp
                        <tr class="transition hover:bg-slate-50/70">
                            <td class="whitespace-nowrap px-5 py-3.5">
                                <div class="font-semibold text-slate-900">{{ $r->pr_number }}</div>
                                @if($r->canvass_number)
                                    <div class="mt-0.5 text-[10px] font-medium text-indigo-600">{{ $r->canvass_number }}</div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5">
                                <span class="inline-flex items-center rounded-md px-2 py-0.5 text-[11px] font-semibold {{ $r->urgency === 'Urgent' ? 'bg-rose-50 text-rose-700' : 'bg-emerald-50 text-emerald-700' }}">
                                    {{ $r->urgency }}
                                </span>
                            </td>
                            <td class="max-w-xs px-4 py-3.5">
                                @if($r->department)
                                    <div class="font-semibold text-slate-800">{{ $r->department }}</div>
                                @endif
                                <div class="truncate text-slate-600" title="{{ $r->purpose }}">{{ $r->purpose }}</div>
                                @if($r->review_notes && in_array($r->status, ['Minor Revision', 'Rejected'], true))
                                    <div class="mt-0.5 truncate text-[11px] text-rose-600">Note: {{ $r->review_notes }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 text-slate-700">
                                @if($firstItem)
                                    <div class="font-medium">{{ $firstItem->quantity }} {{ $firstItem->unit }} {{ $firstItem->item_name }}</div>
                                    @if($extraItems > 0)
                                        <span class="mt-0.5 inline-block rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-600">+{{ $extraItems }} more</span>
                                    @endif
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5">
                                <span class="inline-flex items-center rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $badgeCls }}">
                                    {{ $badgeLabel }}
                                </span>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5 text-slate-500">
                                {{ $r->created_at ? \Carbon\Carbon::parse($r->created_at)->format('M d, Y') : '—' }}
                                @if($r->date_needed)
                                    <div class="text-[10px] text-slate-400">Needed: {{ \Carbon\Carbon::parse($r->date_needed)->format('M d, Y') }}</div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5">
                                <div class="flex items-center justify-center gap-1.5">
                                    <button
                                        type="button"
                                        @click="openViewModal({{ (int) $r->pr_id }})"
                                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
                                        title="View details"
                                    >
                                        <i data-lucide="eye" class="h-3.5 w-3.5"></i>
                                    </button>

                                    @if(in_array($r->status, ['Draft', 'Minor Revision'], true) && ! $archiveView)
                                        <button
                                            type="button"
                                            @click="openEditModal({{ (int) $r->pr_id }})"
                                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-blue-200 bg-blue-50 text-blue-700 transition hover:bg-blue-100"
                                            title="Edit & Submit"
                                        >
                                            <i data-lucide="pencil" class="h-3.5 w-3.5"></i>
                                        </button>
                                    @endif

                                    @if($r->status === 'Approved' && ! $archiveView)
                                        <a
                                            href="{{ route('purchaser.canvass.create', ['purchase_request' => $r->pr_id]) }}"
                                            class="inline-flex items-center gap-1 rounded-lg bg-[#0025cc] px-2.5 py-1.5 text-[11px] font-semibold text-white transition hover:bg-[#001da8]"
                                            title="Start Canvassing suppliers for this approved PR"
                                        >
                                            <i data-lucide="scale" class="h-3.5 w-3.5"></i>
                                            <span>Start Canvass</span>
                                        </a>
                                    @elseif($r->status === 'Canvassed' && $r->canvass_id)
                                        <a
                                            href="{{ route('purchaser.canvass.index', ['search' => $r->pr_number]) }}"
                                            class="inline-flex items-center gap-1 rounded-lg border border-indigo-200 bg-indigo-50 px-2.5 py-1.5 text-[11px] font-semibold text-indigo-700 transition hover:bg-indigo-100"
                                        >
                                            <i data-lucide="external-link" class="h-3.5 w-3.5"></i>
                                            <span>View Canvass</span>
                                        </a>
                                    @endif

                                    @if(! $archiveView && in_array($r->status, ['Draft', 'Canvassed', 'Rejected'], true))
                                        <form method="POST" action="{{ route('purchaser.pr.archive', $r->pr_id) }}" class="inline">
                                            @csrf
                                            <button type="submit" class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 transition hover:bg-rose-50 hover:text-rose-600" title="Archive">
                                                <i data-lucide="archive" class="h-3.5 w-3.5"></i>
                                            </button>
                                        </form>
                                    @elseif($archiveView)
                                        <form method="POST" action="{{ route('purchaser.pr.restore', $r->pr_id) }}" class="inline">
                                            @csrf
                                            <button type="submit" class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:bg-emerald-50 hover:text-emerald-700" title="Restore">
                                                <i data-lucide="rotate-ccw" class="h-3.5 w-3.5"></i>
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-12 text-center text-xs text-slate-400">
                                No purchase requests found. Click <strong>New Purchase Request</strong> to request pre-canvass approval from the School Administrator.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- CREATE / EDIT MODAL --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="formModalOpen"
            x-transition.opacity
            data-no-backdrop-close
            @keydown.escape.window="if (formModalOpen && !discardModalOpen && !removeItemModalOpen) attemptCloseForm()"
            @click.self="attemptCloseForm()"
            class="fixed inset-0 z-[110] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        >
            <div class="flex max-h-[90vh] w-full max-w-3xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
                <div class="flex shrink-0 items-start justify-between gap-4 border-b border-slate-100 px-6 py-4">
                    <div>
                        <h3 class="text-base font-semibold text-slate-900" x-text="form.pr_id ? ('Edit ' + form.pr_number) : 'New Purchase Request'"></h3>
                        <p class="mt-0.5 text-xs text-slate-500">Submit items needed for School Administrator approval before canvassing suppliers (no prices required yet).</p>
                    </div>
                    <button type="button" @click="attemptCloseForm()" class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700">
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>

                <form
                    :action="form.pr_id ? (updateBaseUrl + '/' + form.pr_id) : storeUrl"
                    method="POST"
                    @input="dirty = true"
                    @change="dirty = true"
                    class="flex min-h-0 flex-1 flex-col"
                >
                    @csrf
                    <template x-if="form.pr_id">
                        <input type="hidden" name="_method" value="PUT">
                    </template>
                    <input type="hidden" name="action" x-model="submitAction">

                    <div class="flex-1 space-y-5 overflow-y-auto px-6 py-5">
                        <div class="space-y-3.5">
                            <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Request Details</div>
                            <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-3">
                                <div>
                                    <label class="mb-1.5 block text-xs font-medium text-slate-700">Department / Office</label>
                                    <input
                                        type="text"
                                        name="department"
                                        x-model="form.department"
                                        list="prDeptList"
                                        placeholder="e.g. IT / Computer Lab"
                                        class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                                    >
                                    <datalist id="prDeptList">
                                        @foreach($departments as $dept)
                                            <option value="{{ $dept }}"></option>
                                        @endforeach
                                    </datalist>
                                </div>
                                <div>
                                    <label class="mb-1.5 block text-xs font-medium text-slate-700">Urgency <span class="text-rose-500">*</span></label>
                                    <select
                                        name="urgency"
                                        x-model="form.urgency"
                                        required
                                        class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                                    >
                                        <option value="Non-Urgent">Non-Urgent</option>
                                        <option value="Urgent">Urgent</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="mb-1.5 block text-xs font-medium text-slate-700">Date Needed</label>
                                    <input
                                        type="date"
                                        name="date_needed"
                                        x-model="form.date_needed"
                                        min="{{ now()->format('Y-m-d') }}"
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
                                    placeholder="Explain why these items are needed before canvassing..."
                                    class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0025cc] focus:outline-none"
                                ></textarea>
                            </div>
                        </div>

                        {{-- Items --}}
                        <div class="space-y-2.5">
                            <div class="flex items-center justify-between">
                                <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Requested Items</span>
                                <button
                                    type="button"
                                    @click="addItem()"
                                    class="inline-flex items-center gap-1 rounded-lg border border-blue-200 bg-blue-50/50 px-2.5 py-1 text-[11px] font-semibold text-[#0025cc] transition hover:bg-blue-50"
                                >
                                    <i data-lucide="plus" class="h-3 w-3"></i> Add Item
                                </button>
                            </div>

                            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                                <div class="hidden border-b border-slate-100 bg-slate-50/80 px-3.5 py-2 text-[11px] font-medium text-slate-500 sm:grid sm:grid-cols-[minmax(0,1fr)_88px_72px_minmax(0,0.8fr)_32px] sm:gap-2.5">
                                    <span>Item Description</span>
                                    <span>Unit</span>
                                    <span>Qty</span>
                                    <span>Specifications (Optional)</span>
                                    <span></span>
                                </div>

                                <div class="divide-y divide-slate-100">
                                    <template x-for="(item, idx) in form.items" :key="idx">
                                        <div class="grid grid-cols-12 items-center gap-2.5 p-3 sm:grid-cols-[minmax(0,1fr)_88px_72px_minmax(0,0.8fr)_32px] sm:px-3.5 sm:py-2.5">
                                            <div class="col-span-12 sm:col-span-1">
                                                <input
                                                    type="text"
                                                    :name="'items[' + idx + '][item_name]'"
                                                    x-model="item.item_name"
                                                    required
                                                    placeholder="e.g. Desktop Monitor 24-inch"
                                                    class="w-full rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0025cc] focus:outline-none"
                                                >
                                            </div>
                                            <div class="col-span-4 sm:col-span-1">
                                                <input
                                                    type="text"
                                                    :name="'items[' + idx + '][unit]'"
                                                    x-model="item.unit"
                                                    required
                                                    list="prUomList"
                                                    placeholder="pcs"
                                                    class="w-full rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                                                >
                                            </div>
                                            <div class="col-span-3 sm:col-span-1">
                                                <input
                                                    type="number"
                                                    step="1"
                                                    min="1"
                                                    :name="'items[' + idx + '][quantity]'"
                                                    x-model="item.quantity"
                                                    required
                                                    class="w-full rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                                                >
                                            </div>
                                            <div class="col-span-4 sm:col-span-1">
                                                <input
                                                    type="text"
                                                    :name="'items[' + idx + '][specifications]'"
                                                    x-model="item.specifications"
                                                    placeholder="Brand/spec preference"
                                                    class="w-full rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0025cc] focus:outline-none"
                                                >
                                            </div>
                                            <div class="col-span-1 flex justify-end">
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

                            <datalist id="prUomList">
                                @foreach($uoms as $u)
                                    <option value="{{ $u }}"></option>
                                @endforeach
                            </datalist>
                        </div>
                    </div>

                    <div class="flex shrink-0 items-center justify-between gap-3 border-t border-slate-100 bg-slate-50/70 px-6 py-3.5">
                        <span class="text-xs text-slate-500">
                            <span class="font-semibold text-slate-800" x-text="form.items.length"></span> item(s) requested
                        </span>
                        <div class="flex items-center gap-2">
                            <button type="button" @click="attemptCloseForm()" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Cancel</button>
                            <button type="submit" @click="submitAction = 'draft'" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Save Draft</button>
                            <button type="submit" @click="submitAction = 'submit'" class="rounded-xl bg-[#0025cc] px-5 py-2 text-xs font-semibold text-white hover:bg-[#001da8]">Submit to School Admin</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </template>

    {{-- VIEW MODAL --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="viewModalOpen && activeRecord"
            x-transition.opacity
            @keydown.escape.window="if (viewModalOpen) viewModalOpen = false"
            @click.self="viewModalOpen = false"
            class="fixed inset-0 z-[110] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        >
            <div class="flex max-h-[88vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl" x-show="activeRecord">
                <div class="flex shrink-0 items-start justify-between gap-4 border-b border-slate-100 px-6 py-4">
                    <div>
                        <div class="flex items-center gap-2">
                            <h3 class="text-base font-semibold text-slate-900" x-text="activeRecord ? activeRecord.pr_number : ''"></h3>
                            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-700" x-text="activeRecord ? activeRecord.status : ''"></span>
                        </div>
                        <p class="mt-0.5 text-xs text-slate-500" x-text="activeRecord ? ((activeRecord.department ? activeRecord.department + ' · ' : '') + activeRecord.urgency) : ''"></p>
                    </div>
                    <button type="button" @click="viewModalOpen = false" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700">
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>

                <div class="flex-1 space-y-4 overflow-y-auto px-6 py-5 text-xs" x-show="activeRecord">
                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5">
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Purpose / Justification</div>
                        <p class="mt-1 whitespace-pre-wrap text-slate-800" x-text="activeRecord.purpose"></p>
                    </div>

                    <template x-if="activeRecord.review_notes">
                        <div class="rounded-xl border border-amber-200 bg-amber-50 p-3.5">
                            <div class="text-[11px] font-semibold uppercase tracking-wider text-amber-800">School Administrator Notes</div>
                            <p class="mt-1 whitespace-pre-wrap text-amber-900" x-text="activeRecord.review_notes"></p>
                        </div>
                    </template>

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
                                <template x-for="(it, idx) in activeRecord.items" :key="idx">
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
                </div>

                <div class="flex shrink-0 items-center justify-end gap-2 border-t border-slate-100 bg-slate-50/70 px-6 py-3.5">
                    <template x-if="activeRecord && activeRecord.status === 'Approved'">
                        <a
                            :href="'{{ route('purchaser.canvass.create') }}?purchase_request=' + activeRecord.pr_id"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-[#0025cc] px-4 py-2 text-xs font-semibold text-white hover:bg-[#001da8]"
                        >
                            <i data-lucide="scale" class="h-3.5 w-3.5"></i>
                            <span>Start Canvass</span>
                        </a>
                    </template>
                    <button type="button" @click="viewModalOpen = false" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Close</button>
                </div>
            </div>
        </div>
    </template>

    {{-- REMOVE ITEM CONFIRMATION --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="removeItemModalOpen"
            x-transition.opacity
            data-no-backdrop-close
            @keydown.escape.window="if (removeItemModalOpen) cancelRemoveItem()"
            @click.self="cancelRemoveItem()"
            class="fixed inset-0 z-[130] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        >
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
                <h3 class="text-base font-semibold text-slate-900">Remove this item?</h3>
                <p class="mt-1.5 text-xs text-slate-500">
                    <template x-if="pendingRemoveItemLabel()">
                        <span>Are you sure you want to remove "<span class="font-semibold text-slate-700" x-text="pendingRemoveItemLabel()"></span>" from the requested items?</span>
                    </template>
                    <template x-if="!pendingRemoveItemLabel()">
                        <span>This item row already has entered details. Are you sure you want to remove it?</span>
                    </template>
                </p>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" @click="cancelRemoveItem()" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Cancel</button>
                    <button type="button" @click="confirmRemoveItem()" class="rounded-xl bg-rose-600 px-4 py-2 text-xs font-semibold text-white hover:bg-rose-700">Remove Item</button>
                </div>
            </div>
        </div>
    </template>

    {{-- DISCARD CONFIRMATION --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="discardModalOpen"
            x-transition.opacity
            data-no-backdrop-close
            @keydown.escape.window="if (discardModalOpen) discardModalOpen = false"
            @click.self="discardModalOpen = false"
            class="fixed inset-0 z-[130] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        >
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
                <h3 class="text-base font-semibold text-slate-900">Discard unsaved changes?</h3>
                <p class="mt-1.5 text-xs text-slate-500">You have unsaved details in this Purchase Request. Closing now will discard them.</p>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" @click="discardModalOpen = false" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Keep Editing</button>
                    <button type="button" @click="discardModalOpen = false; formModalOpen = false; dirty = false;" class="rounded-xl bg-rose-600 px-4 py-2 text-xs font-semibold text-white hover:bg-rose-700">Discard</button>
                </div>
            </div>
        </div>
    </template>
</div>

<script>
function purchaserPurchaseRequestsPage(cfg) {
    return {
        records: cfg.records || {},
        storeUrl: cfg.storeUrl,
        updateBaseUrl: cfg.updateBaseUrl,
        formModalOpen: false,
        viewModalOpen: false,
        discardModalOpen: false,
        removeItemModalOpen: false,
        pendingRemoveIdx: null,
        dirty: false,
        initialSnapshot: '',
        submitAction: 'submit',
        activeRecord: null,
        form: {
            pr_id: null,
            pr_number: '',
            department: '',
            urgency: 'Non-Urgent',
            date_needed: '',
            purpose: '',
            items: [{ item_name: '', unit: 'pcs', quantity: 1, specifications: '' }],
        },
        init() {
            if (cfg.autoViewId && this.records[cfg.autoViewId]) {
                this.openViewModal(cfg.autoViewId);
            }
        },
        openCreateModal() {
            this.form = {
                pr_id: null,
                pr_number: '',
                department: '',
                urgency: 'Non-Urgent',
                date_needed: '',
                purpose: '',
                items: [{ item_name: '', unit: 'pcs', quantity: 1, specifications: '' }],
            };
            this.initialSnapshot = JSON.stringify(this.form);
            this.dirty = false;
            this.discardModalOpen = false;
            this.removeItemModalOpen = false;
            this.formModalOpen = true;
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },
        openEditModal(id) {
            const rec = this.records[id];
            if (!rec) return;
            this.form = {
                pr_id: rec.pr_id,
                pr_number: rec.pr_number,
                department: rec.department || '',
                urgency: rec.urgency || 'Non-Urgent',
                date_needed: rec.date_needed || '',
                purpose: rec.purpose || '',
                items: (rec.items && rec.items.length > 0)
                    ? rec.items.map(i => ({ ...i }))
                    : [{ item_name: '', unit: 'pcs', quantity: 1, specifications: '' }],
            };
            this.initialSnapshot = JSON.stringify(this.form);
            this.dirty = false;
            this.discardModalOpen = false;
            this.removeItemModalOpen = false;
            this.formModalOpen = true;
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },
        openViewModal(id) {
            this.activeRecord = this.records[id] || null;
            this.viewModalOpen = !!this.activeRecord;
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },
        hasPendingChanges() {
            return this.dirty || (this.initialSnapshot !== '' && JSON.stringify(this.form) !== this.initialSnapshot);
        },
        attemptCloseForm() {
            if (this.hasPendingChanges()) {
                this.discardModalOpen = true;
            } else {
                this.formModalOpen = false;
            }
        },
        addItem() {
            this.form.items.push({ item_name: '', unit: 'pcs', quantity: 1, specifications: '' });
            this.dirty = true;
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },
        requestRemoveItem(idx) {
            if (this.form.items.length <= 1) return;
            const it = this.form.items[idx];
            const hasData = it && (
                String(it.item_name || '').trim() !== ''
                || String(it.specifications || '').trim() !== ''
                || (String(it.unit || '').trim().toLowerCase() !== '' && String(it.unit || '').trim().toLowerCase() !== 'pcs')
                || Number(it.quantity || 1) !== 1
            );
            if (hasData) {
                this.pendingRemoveIdx = idx;
                this.removeItemModalOpen = true;
                return;
            }
            this.confirmRemoveItem(idx);
        },
        confirmRemoveItem(idx = null) {
            const target = idx !== null ? idx : this.pendingRemoveIdx;
            if (target !== null && this.form.items.length > 1) {
                this.form.items.splice(target, 1);
                this.dirty = true;
            }
            this.pendingRemoveIdx = null;
            this.removeItemModalOpen = false;
        },
        cancelRemoveItem() {
            this.pendingRemoveIdx = null;
            this.removeItemModalOpen = false;
        },
        pendingRemoveItemLabel() {
            if (this.pendingRemoveIdx === null) return '';
            const it = this.form.items[this.pendingRemoveIdx];
            return it ? String(it.item_name || '').trim() : '';
        },
    };
}
</script>
@endsection
