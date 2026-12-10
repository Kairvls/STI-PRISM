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
        catalogItems: @js($catalogItems ?? []),
        catalogUnits: @js($uoms ?? []),
        itemQuickStoreUrl: @js(route('purchaser.items.quick-store')),
        unitQuickStoreUrl: @js(route('purchaser.uom.quick-store')),
        csrfToken: @js(csrf_token()),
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
                    @foreach([
                        'Draft' => 'Draft',
                        'Submitted' => 'Pending',
                        'Minor Revision' => 'For Revision',
                        'Approved' => 'Approved',
                        'Canvassed' => 'Canvassed',
                        'Petty Cash' => 'Petty Cash',
                        'Rejected' => 'Rejected',
                    ] as $stVal => $stLbl)
                        <option value="{{ $stVal }}" {{ $statusFilter === $stVal ? 'selected' : '' }}>{{ $stLbl }}</option>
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
                        <th class="px-4 py-3">Purpose</th>
                        <th class="px-4 py-3">Items</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Requested</th>
                        <th class="px-5 py-3 text-center">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($requests as $r)
                        @php
                            [$badgeCls, $badgeLabel, $badgeSub] = match ($r->status) {
                                'Draft' => ['bg-slate-100 text-slate-700', 'Draft', null],
                                'Submitted' => ['bg-amber-50 text-amber-700', 'Pending', 'Awaiting School Admin approval'],
                                'Minor Revision' => ['bg-amber-50 text-amber-800', 'For Revision', null],
                                'Approved' => ['bg-emerald-50 text-emerald-700', 'Approved', 'Ready to canvass'],
                                'Canvassed' => ['bg-indigo-50 text-indigo-700', 'Canvassed', null],
                                'Petty Cash' => ['bg-teal-50 text-teal-700', 'Petty Cash', null],
                                'Rejected' => ['bg-rose-50 text-rose-700', 'Rejected', null],
                                default => ['bg-slate-100 text-slate-700', $r->status, null],
                            };
                            $firstItem = $r->items->first();
                            $extraItems = max(0, $r->items->count() - 1);
                        @endphp
                        <tr class="transition hover:bg-slate-50/70">
                            <td class="whitespace-nowrap px-5 py-3.5">
                                <div class="font-semibold text-slate-900">{{ $r->pr_number }}</div>
                                @if($r->canvass_number)
                                    <div class="mt-0.5 text-[10px] font-medium text-indigo-600">{{ $r->canvass_number }}</div>
                                @elseif(!empty($r->petty_cash_number))
                                    <div class="mt-0.5 text-[10px] font-medium text-teal-600">{{ $r->petty_cash_number }}</div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5">
                                <span class="inline-flex items-center rounded-md px-2 py-0.5 text-[11px] font-semibold {{ $r->urgency === 'Urgent' ? 'bg-rose-50 text-rose-700' : 'bg-emerald-50 text-emerald-700' }}">
                                    {{ $r->urgency }}
                                </span>
                            </td>
                            <td class="max-w-xs px-4 py-3.5">
                                <div class="truncate text-slate-700" title="{{ $r->purpose }}">{{ $r->purpose }}</div>
                                @if($r->review_notes && in_array($r->status, ['Minor Revision', 'Rejected'], true))
                                    <div class="mt-0.5 truncate text-[11px] text-rose-600">Note: {{ $r->review_notes }}</div>
                                @endif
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
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5">
                                <span class="inline-flex items-center rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $badgeCls }}">
                                    {{ $badgeLabel }}
                                </span>
                                @if($badgeSub)
                                    <div class="mt-0.5 text-[10px] text-slate-500">{{ $badgeSub }}</div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5 text-slate-500">
                                {{ $r->created_at ? \Carbon\Carbon::parse($r->created_at)->format('M d, Y') : '—' }}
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
            @keydown.escape.window="if (formModalOpen && !discardModalOpen && !removeItemModalOpen && !confirmSubmitModalOpen) attemptCloseForm()"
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
                    x-ref="prForm"
                    :action="form.pr_id ? (updateBaseUrl + '/' + form.pr_id) : storeUrl"
                    method="POST"
                    novalidate
                    @input="dirty = true"
                    @change="dirty = true"
                    @submit="handleFormSubmit($event)"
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
                            <div>
                                <label class="mb-1.5 block text-xs font-medium text-slate-700">Urgency <span class="text-rose-500">*</span></label>
                                <select
                                    name="urgency"
                                    x-model="form.urgency"
                                    required
                                    class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none sm:max-w-xs"
                                >
                                    <option value="Non-Urgent">Non-Urgent</option>
                                    <option value="Urgent">Urgent</option>
                                </select>
                            </div>

                            <div>
                                <label class="mb-1.5 block text-xs font-medium text-slate-700">Purpose / Justification <span class="text-rose-500">*</span></label>
                                <textarea
                                    name="purpose"
                                    x-model="form.purpose"
                                    @input="fieldErrors.purpose = ''; if (!hasAnyFieldError()) formError = '';"
                                    rows="2"
                                    required
                                    placeholder="Explain why these items are needed before canvassing..."
                                    class="w-full rounded-lg border bg-white px-3 py-2 text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0025cc] focus:outline-none"
                                    :class="fieldErrors.purpose ? 'border-rose-400 ring-2 ring-rose-100' : 'border-slate-200'"
                                ></textarea>
                                <p x-show="fieldErrors.purpose" x-text="fieldErrors.purpose" x-cloak class="mt-1 text-[11px] font-medium text-rose-600"></p>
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

                            <div class="rounded-xl border border-slate-200 bg-white">
                                <div class="hidden rounded-t-xl border-b border-slate-100 bg-slate-50/80 px-3.5 py-2 text-[11px] font-medium text-slate-500 sm:grid sm:grid-cols-[minmax(0,1.25fr)_84px_68px_minmax(0,0.85fr)_32px] sm:gap-2.5">
                                    <span>Item <span class="text-rose-500">*</span></span>
                                    <span>Unit <span class="text-rose-500">*</span></span>
                                    <span>Qty <span class="text-rose-500">*</span></span>
                                    <span>Specifications (Optional)</span>
                                    <span></span>
                                </div>

                                <div class="divide-y divide-slate-100">
                                    <template x-for="(item, idx) in form.items" :key="idx">
                                        <div
                                            x-show="idx >= (itemPage - 1) * itemsPerPage && idx < itemPage * itemsPerPage"
                                            class="grid grid-cols-12 items-center gap-2.5 p-3 sm:grid-cols-[minmax(0,1.25fr)_84px_68px_minmax(0,0.85fr)_32px] sm:px-3.5 sm:py-2.5"
                                        >
                                            <div class="relative col-span-12 sm:col-span-1">
                                                <input type="hidden" :name="'items[' + idx + '][item_name]'" :value="item.item_name">
                                                <button
                                                    type="button"
                                                    @click.stop="toggleItemPicker(idx, $el)"
                                                    class="flex w-full items-center justify-between gap-2 rounded-lg border bg-white px-2.5 py-1.5 text-left text-xs transition focus:border-[#0025cc] focus:outline-none"
                                                    :class="openItemPickerIdx === idx ? 'border-[#0025cc] ring-2 ring-[#0025cc]/15' : (itemFieldError(idx, 'item_name') ? 'border-rose-400 ring-2 ring-rose-100' : 'border-slate-200 hover:border-slate-300')"
                                                >
                                                    <span class="truncate" :class="item.item_name ? 'font-medium text-slate-800' : 'text-slate-400'" x-text="item.item_name || 'Select an item'"></span>
                                                    <svg class="h-3.5 w-3.5 shrink-0 text-slate-400 transition" :class="openItemPickerIdx === idx && 'rotate-180'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m6 9 6 6 6-6" />
                                                    </svg>
                                                </button>
                                            </div>
                                            <div class="relative col-span-4 sm:col-span-1">
                                                <input type="hidden" :name="'items[' + idx + '][unit]'" :value="item.unit">
                                                <button
                                                    type="button"
                                                    @click.stop="toggleUnitPicker(idx, $el)"
                                                    class="flex w-full items-center justify-between gap-1.5 rounded-lg border bg-white px-2.5 py-1.5 text-left text-xs transition focus:border-[#0025cc] focus:outline-none"
                                                    :class="openUnitPickerIdx === idx ? 'border-[#0025cc] ring-2 ring-[#0025cc]/15' : (itemFieldError(idx, 'unit') ? 'border-rose-400 ring-2 ring-rose-100' : 'border-slate-200 hover:border-slate-300')"
                                                >
                                                    <span class="truncate" :class="item.unit ? 'font-medium text-slate-800' : 'text-slate-400'" x-text="item.unit || 'Unit'"></span>
                                                    <svg class="h-3.5 w-3.5 shrink-0 text-slate-400 transition" :class="openUnitPickerIdx === idx && 'rotate-180'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m6 9 6 6 6-6" />
                                                    </svg>
                                                </button>
                                            </div>
                                            <div class="col-span-3 sm:col-span-1">
                                                <input
                                                    type="number"
                                                    step="1"
                                                    min="1"
                                                    max="9999"
                                                    :name="'items[' + idx + '][quantity]'"
                                                    x-model="item.quantity"
                                                    @input="let v = String($event.target.value || '').replace(/\D/g, '').slice(0, 4); item.quantity = v; $event.target.value = v; clearItemFieldError(idx, 'quantity');"
                                                    required
                                                    class="w-full rounded-lg border px-2.5 py-1.5 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                                                    :class="itemFieldError(idx, 'quantity') ? 'border-rose-400 ring-2 ring-rose-100' : 'border-slate-200'"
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

                                <div
                                    x-show="form.items.length > itemsPerPage"
                                    x-cloak
                                    class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 bg-slate-50/70 px-3.5 py-2 text-[11px] text-slate-600"
                                >
                                    <span>
                                        Showing items
                                        <span class="font-semibold text-slate-800" x-text="((itemPage - 1) * itemsPerPage) + 1"></span>–<span class="font-semibold text-slate-800" x-text="Math.min(itemPage * itemsPerPage, form.items.length)"></span>
                                        of <span class="font-semibold text-slate-800" x-text="form.items.length"></span>
                                    </span>
                                    <div class="inline-flex items-center gap-1">
                                        <button
                                            type="button"
                                            @click="prevItemPage()"
                                            :disabled="itemPage <= 1"
                                            class="inline-flex h-7 items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                                        >
                                            <span>‹ Prev</span>
                                        </button>
                                        <template x-for="p in totalItemPages()" :key="'pr-item-pg-' + p">
                                            <button
                                                type="button"
                                                @click="goToItemPage(p)"
                                                class="inline-flex h-7 min-w-[28px] items-center justify-center rounded-lg px-2 font-semibold transition"
                                                :class="itemPage === p ? 'bg-[#0025cc] text-white' : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50'"
                                                x-text="p"
                                            ></button>
                                        </template>
                                        <button
                                            type="button"
                                            @click="nextItemPage()"
                                            :disabled="itemPage >= totalItemPages()"
                                            class="inline-flex h-7 items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                                        >
                                            <span>Next ›</span>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <p x-show="formError" x-text="formError" x-cloak class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-medium text-rose-700"></p>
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
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="text-base font-semibold text-slate-900" x-text="activeRecord ? activeRecord.pr_number : ''"></h3>
                            <span
                                class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold"
                                :class="{
                                    'bg-amber-50 text-amber-700': activeRecord && activeRecord.status === 'Submitted',
                                    'bg-emerald-50 text-emerald-700': activeRecord && activeRecord.status === 'Approved',
                                    'bg-indigo-50 text-indigo-700': activeRecord && activeRecord.status === 'Canvassed',
                                    'bg-teal-50 text-teal-700': activeRecord && activeRecord.status === 'Petty Cash',
                                    'bg-amber-50 text-amber-800': activeRecord && activeRecord.status === 'Minor Revision',
                                    'bg-rose-50 text-rose-700': activeRecord && activeRecord.status === 'Rejected',
                                    'bg-slate-100 text-slate-700': !activeRecord || activeRecord.status === 'Draft'
                                }"
                                x-text="activeRecord ? (activeRecord.status === 'Submitted' ? 'Pending' : (activeRecord.status === 'Minor Revision' ? 'For Revision' : activeRecord.status)) : ''"
                            ></span>
                            <span
                                x-show="activeRecord"
                                class="rounded-md px-2 py-0.5 text-[11px] font-semibold"
                                :class="activeRecord && activeRecord.urgency === 'Urgent' ? 'bg-rose-50 text-rose-700' : 'bg-emerald-50 text-emerald-700'"
                                x-text="activeRecord ? activeRecord.urgency : ''"
                            ></span>
                        </div>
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
                                    <tr x-show="idx >= (viewItemPage - 1) * itemsPerPage && idx < viewItemPage * itemsPerPage">
                                        <td class="px-3.5 py-2 font-medium text-slate-800" x-text="it.item_name"></td>
                                        <td class="px-3 py-2 text-slate-600" x-text="it.unit"></td>
                                        <td class="px-3 py-2 text-right font-semibold text-slate-800" x-text="it.quantity"></td>
                                        <td class="px-3.5 py-2 text-slate-500" x-text="it.specifications || '—'"></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                        <div
                            x-show="activeRecord && activeRecord.items && activeRecord.items.length > itemsPerPage"
                            x-cloak
                            class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 bg-slate-50/70 px-3.5 py-2 text-[11px] text-slate-600"
                        >
                            <span>
                                Showing items
                                <span class="font-semibold text-slate-800" x-text="((viewItemPage - 1) * itemsPerPage) + 1"></span>–<span class="font-semibold text-slate-800" x-text="Math.min(viewItemPage * itemsPerPage, activeRecord.items.length)"></span>
                                of <span class="font-semibold text-slate-800" x-text="activeRecord.items.length"></span>
                            </span>
                            <div class="inline-flex items-center gap-1">
                                <button
                                    type="button"
                                    @click="goToViewItemPage(viewItemPage - 1)"
                                    :disabled="viewItemPage <= 1"
                                    class="inline-flex h-7 items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                                >
                                    <span>‹ Prev</span>
                                </button>
                                <template x-for="p in totalViewItemPages()" :key="'pr-view-item-pg-' + p">
                                    <button
                                        type="button"
                                        @click="goToViewItemPage(p)"
                                        class="inline-flex h-7 min-w-[28px] items-center justify-center rounded-lg px-2 font-semibold transition"
                                        :class="viewItemPage === p ? 'bg-[#0025cc] text-white' : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50'"
                                        x-text="p"
                                    ></button>
                                </template>
                                <button
                                    type="button"
                                    @click="goToViewItemPage(viewItemPage + 1)"
                                    :disabled="viewItemPage >= totalViewItemPages()"
                                    class="inline-flex h-7 items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                                >
                                    <span>Next ›</span>
                                </button>
                            </div>
                        </div>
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

    {{-- FLOATING ITEM PICKER DROPDOWN (teleported above modal layer) --}}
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
                    x-ref="prItemSearchInput"
                    x-model="itemSearch"
                    placeholder="Search items..."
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
                    No matching items found.
                </div>
            </div>

            <div class="border-t border-slate-100 bg-slate-50/80 p-2.5">
                <div class="mb-1.5 text-[10px] font-bold uppercase tracking-wider text-slate-400">Add New Item</div>
                <div class="flex items-center gap-1.5">
                    <input
                        type="text"
                        x-model="newItemName"
                        @input="quickAddError = ''"
                        @keydown.enter.prevent="quickAddItem(openItemPickerIdx)"
                        placeholder="New item name"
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

    {{-- FLOATING UNIT PICKER DROPDOWN (teleported above modal layer) --}}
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
                    x-ref="prUnitSearchInput"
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

    {{-- SUBMIT TO SCHOOL ADMIN CONFIRMATION --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="confirmSubmitModalOpen"
            x-transition.opacity
            data-no-backdrop-close
            @keydown.escape.window="if (confirmSubmitModalOpen) confirmSubmitModalOpen = false"
            @click.self="confirmSubmitModalOpen = false"
            class="fixed inset-0 z-[130] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        >
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
                <h3 class="text-base font-semibold text-slate-900">Submit Purchase Request?</h3>
                <p class="mt-1.5 text-xs text-slate-500">
                    This request will be sent to the School Administrator for review and approval before canvassing suppliers.
                </p>
                <div class="mt-4 rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-2.5 text-xs text-slate-600">
                    <div class="flex items-center justify-between">
                        <span>Urgency</span>
                        <span
                            class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-semibold"
                            :class="form.urgency === 'Urgent' ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700'"
                            x-text="form.urgency"
                        ></span>
                    </div>
                    <div class="mt-1.5 flex items-center justify-between">
                        <span>Requested Items</span>
                        <span class="font-semibold text-slate-800" x-text="form.items.length + ' item(s)'"></span>
                    </div>
                </div>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" @click="confirmSubmitModalOpen = false" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Cancel</button>
                    <button type="button" @click="confirmSubmitToSchoolAdmin()" class="rounded-xl bg-[#0025cc] px-4 py-2 text-xs font-semibold text-white hover:bg-[#001da8]">Confirm &amp; Submit</button>
                </div>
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
        catalogItems: Array.isArray(cfg.catalogItems) ? cfg.catalogItems : [],
        catalogUnits: Array.isArray(cfg.catalogUnits) ? cfg.catalogUnits : [],
        itemQuickStoreUrl: cfg.itemQuickStoreUrl || '',
        unitQuickStoreUrl: cfg.unitQuickStoreUrl || '',
        csrfToken: cfg.csrfToken || '',
        storeUrl: cfg.storeUrl,
        updateBaseUrl: cfg.updateBaseUrl,
        formModalOpen: false,
        viewModalOpen: false,
        discardModalOpen: false,
        removeItemModalOpen: false,
        confirmSubmitModalOpen: false,
        pendingRemoveIdx: null,
        fieldErrors: { purpose: '', items: {} },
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
        itemsPerPage: 10,
        itemPage: 1,
        viewItemPage: 1,
        itemsTooltipOpen: false,
        itemsTooltipList: [],
        itemsTooltipStyle: '',
        formError: '',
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
        toggleItemPicker(idx, triggerEl) {
            this.openUnitPickerIdx = null;
            if (this.openItemPickerIdx === idx) {
                this.openItemPickerIdx = null;
                return;
            }
            this.openItemPickerIdx = idx;
            this.itemSearch = '';
            this.newItemName = '';
            this.quickAddError = '';
            if (triggerEl && typeof triggerEl.getBoundingClientRect === 'function') {
                const rect = triggerEl.getBoundingClientRect();
                const menuH = 310;
                const spaceBelow = window.innerHeight - rect.bottom;
                const openUp = spaceBelow < menuH && rect.top > spaceBelow;
                const top = openUp
                    ? Math.max(12, rect.top - menuH - 6)
                    : Math.min(window.innerHeight - 60, rect.bottom + 6);
                const left = Math.min(Math.max(12, rect.left), Math.max(12, window.innerWidth - 300));
                const width = Math.max(288, Math.round(rect.width));
                this.itemPickerStyle = 'top:' + Math.round(top) + 'px;left:' + Math.round(left) + 'px;width:' + width + 'px;';
            }
            this.$nextTick(() => {
                if (this.$refs.prItemSearchInput) this.$refs.prItemSearchInput.focus();
            });
        },
        selectedItemNameForOpenPicker() {
            if (this.openItemPickerIdx === null || !this.form.items[this.openItemPickerIdx]) return '';
            return String(this.form.items[this.openItemPickerIdx].item_name || '');
        },
        filteredCatalogItems() {
            const q = String(this.itemSearch || '').trim().toLowerCase();
            if (!q) return this.catalogItems;
            return this.catalogItems.filter(it => String(it.name || '').toLowerCase().includes(q));
        },
        selectCatalogItem(idx, name) {
            if (!this.form.items[idx]) return;
            this.form.items[idx].item_name = name;
            this.dirty = true;
            this.clearItemFieldError(idx, 'item_name');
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
                const res = await fetch(this.itemQuickStoreUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    body: JSON.stringify({ item_name: name }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    this.quickAddError = (data && data.message) ? data.message : 'Could not add item.';
                    return;
                }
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
            if (this.openUnitPickerIdx === idx) {
                this.openUnitPickerIdx = null;
                return;
            }
            this.openUnitPickerIdx = idx;
            this.unitSearch = '';
            this.newUnitName = '';
            this.quickAddUnitError = '';
            if (triggerEl && typeof triggerEl.getBoundingClientRect === 'function') {
                const rect = triggerEl.getBoundingClientRect();
                const menuH = 310;
                const spaceBelow = window.innerHeight - rect.bottom;
                const openUp = spaceBelow < menuH && rect.top > spaceBelow;
                const top = openUp
                    ? Math.max(12, rect.top - menuH - 6)
                    : Math.min(window.innerHeight - 60, rect.bottom + 6);
                const left = Math.min(Math.max(12, rect.left), Math.max(12, window.innerWidth - 300));
                this.unitPickerStyle = 'top:' + Math.round(top) + 'px;left:' + Math.round(left) + 'px;width:288px;';
            }
            this.$nextTick(() => {
                if (this.$refs.prUnitSearchInput) this.$refs.prUnitSearchInput.focus();
            });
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
            this.dirty = true;
            this.clearItemFieldError(idx, 'unit');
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
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    body: JSON.stringify({ uom_name: name }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    this.quickAddUnitError = (data && data.message) ? data.message : 'Could not add unit.';
                    return;
                }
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
        totalItemPages() {
            return Math.max(1, Math.ceil((this.form.items || []).length / this.itemsPerPage));
        },
        goToItemPage(p) {
            this.openItemPickerIdx = null;
            this.openUnitPickerIdx = null;
            this.itemPage = Math.max(1, Math.min(this.totalItemPages(), Number(p) || 1));
        },
        prevItemPage() {
            this.goToItemPage(this.itemPage - 1);
        },
        nextItemPage() {
            this.goToItemPage(this.itemPage + 1);
        },
        itemFieldError(idx, field) {
            return !!(this.fieldErrors && this.fieldErrors.items && this.fieldErrors.items[idx] && this.fieldErrors.items[idx][field]);
        },
        clearItemFieldError(idx, field) {
            if (this.fieldErrors && this.fieldErrors.items && this.fieldErrors.items[idx]) {
                delete this.fieldErrors.items[idx][field];
                if (Object.keys(this.fieldErrors.items[idx]).length === 0) {
                    delete this.fieldErrors.items[idx];
                }
            }
            if (!this.hasAnyFieldError()) {
                this.formError = '';
            }
        },
        hasAnyFieldError() {
            return !!(this.fieldErrors.purpose || Object.keys(this.fieldErrors.items || {}).length > 0);
        },
        validateForm() {
            const errors = { purpose: '', items: {} };
            let firstMessage = '';
            let firstInvalidItemIdx = null;

            if (String(this.form.purpose || '').trim() === '') {
                errors.purpose = 'Please enter the purpose or justification for this request.';
                firstMessage = firstMessage || 'Please fill in all required fields before proceeding.';
            }

            (this.form.items || []).forEach((it, idx) => {
                const rowErr = {};
                if (String(it.item_name || '').trim() === '') {
                    rowErr.item_name = true;
                    firstMessage = firstMessage || ('Please select or add an item for row #' + (idx + 1) + '.');
                }
                if (String(it.unit || '').trim() === '') {
                    rowErr.unit = true;
                    firstMessage = firstMessage || ('Please select or add a unit for row #' + (idx + 1) + '.');
                }
                const qtyStr = String(it.quantity ?? '').trim();
                const qtyNum = Number(qtyStr);
                if (qtyStr === '' || !Number.isInteger(qtyNum) || qtyNum < 1 || qtyNum > 9999) {
                    rowErr.quantity = true;
                    firstMessage = firstMessage || ('Please enter a valid quantity (1–9999) for row #' + (idx + 1) + '.');
                }
                if (Object.keys(rowErr).length > 0) {
                    errors.items[idx] = rowErr;
                    if (firstInvalidItemIdx === null) firstInvalidItemIdx = idx;
                }
            });

            this.fieldErrors = errors;
            if (firstMessage) {
                if (firstInvalidItemIdx !== null) {
                    this.goToItemPage(Math.floor(firstInvalidItemIdx / this.itemsPerPage) + 1);
                }
                this.formError = firstMessage;
                return false;
            }
            this.formError = '';
            return true;
        },
        handleFormSubmit(event) {
            if (!this.validateForm()) {
                event.preventDefault();
                return false;
            }
            if (this.submitAction === 'submit') {
                event.preventDefault();
                this.confirmSubmitModalOpen = true;
                return false;
            }
            return true;
        },
        confirmSubmitToSchoolAdmin() {
            this.confirmSubmitModalOpen = false;
            this.submitAction = 'submit';
            this.$nextTick(() => {
                if (this.$refs.prForm) {
                    this.$refs.prForm.submit();
                }
            });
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
            this.itemPage = 1;
            this.openItemPickerIdx = null;
            this.openUnitPickerIdx = null;
            this.formError = '';
            this.fieldErrors = { purpose: '', items: {} };
            this.discardModalOpen = false;
            this.removeItemModalOpen = false;
            this.confirmSubmitModalOpen = false;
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
            this.itemPage = 1;
            this.openItemPickerIdx = null;
            this.openUnitPickerIdx = null;
            this.formError = '';
            this.fieldErrors = { purpose: '', items: {} };
            this.discardModalOpen = false;
            this.removeItemModalOpen = false;
            this.confirmSubmitModalOpen = false;
            this.formModalOpen = true;
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },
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
        openViewModal(id) {
            this.activeRecord = this.records[id] || null;
            this.viewItemPage = 1;
            this.viewModalOpen = !!this.activeRecord;
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },
        totalViewItemPages() {
            const len = (this.activeRecord && Array.isArray(this.activeRecord.items)) ? this.activeRecord.items.length : 0;
            return Math.max(1, Math.ceil(len / this.itemsPerPage));
        },
        goToViewItemPage(p) {
            this.viewItemPage = Math.max(1, Math.min(this.totalViewItemPages(), Number(p) || 1));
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
            this.itemPage = this.totalItemPages();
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
                if (this.itemPage > this.totalItemPages()) {
                    this.itemPage = this.totalItemPages();
                }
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
