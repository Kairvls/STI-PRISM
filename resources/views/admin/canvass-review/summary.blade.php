@extends('layouts.admin-layout')

@section('page-title', 'Approval Summary')
@section('page-subtitle', 'Track canvass requests and approvals across Today, This Week, This Month, This Year, or any custom date range.')

@section('content')
@php
    $portalPrefix = \App\Support\AdminPortal::prefix();
    $period = $period ?? '';
    $dateFrom = $dateFrom ?? '';
    $dateTo = $dateTo ?? '';
    $dateRangeLabel = $dateRangeLabel ?? '';
    $statusFilter = $statusFilter ?? 'all';
    $search = $search ?? '';
    $hasDateFilter = $period !== '' || $dateFrom !== '' || $dateTo !== '';
    $dateQueryParams = array_filter([
        'period' => $period !== 'custom' ? $period : '',
        'date_from' => $dateFrom,
        'date_to' => $dateTo,
    ]);
    $statusTabs = [
        'all' => 'All',
        'approved' => 'Approved',
        'pending' => 'Pending',
        'returned' => 'Returned',
        'rejected' => 'Rejected',
    ];
@endphp

<div class="mx-auto max-w-6xl space-y-5 pb-12">
    {{-- Top Bar: Period Summary Header + Calendar Range Icon + Export PDF --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-base font-semibold text-slate-900">Canvass &amp; Approval Summary</h2>
            @if ($hasDateFilter && $dateRangeLabel !== '')
                <span class="inline-flex items-center gap-1.5 rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-semibold text-blue-700 ring-1 ring-blue-200/70">
                    <span>{{ $dateRangeLabel }}</span>
                    <a
                        href="{{ route($portalPrefix.'.approval-summary.index', array_filter(['status' => $statusFilter !== 'all' ? $statusFilter : '', 'search' => $search])) }}"
                        class="text-blue-500 hover:text-blue-800"
                        title="Clear date filter"
                        aria-label="Clear date filter"
                    >×</a>
                </span>
            @else
                <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-500">All time</span>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2">
            {{-- Calendar Filter Icon + Range Popover --}}
            <div x-data="{ open: false }" class="relative" @click.outside="open = false">
                <button
                    type="button"
                    @click="open = !open"
                    title="Filter by date or date range"
                    aria-label="Filter by date or date range"
                    class="inline-flex h-9 items-center gap-2 rounded-xl border px-3 text-xs font-semibold transition {{ $hasDateFilter ? 'border-blue-300 bg-blue-50 text-blue-700 hover:bg-blue-100' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50' }}"
                >
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                    </svg>
                    <span>{{ $period === 'custom' && $dateRangeLabel !== '' ? $dateRangeLabel : 'Date range' }}</span>
                </button>

                <div
                    x-show="open"
                    x-cloak
                    class="absolute right-0 top-[calc(100%+0.45rem)] z-40 w-80 rounded-2xl border border-slate-200 bg-white p-4 shadow-xl"
                >
                    <div class="mb-3 flex items-center justify-between">
                        <p class="text-xs font-semibold text-slate-900">Select period or date range</p>
                        <button type="button" @click="open = false" class="text-slate-400 hover:text-slate-600" aria-label="Close">×</button>
                    </div>

                    <div class="mb-3 flex flex-wrap gap-1.5">
                        @foreach (['today' => 'Today', 'week' => 'This week', 'month' => 'This month', 'year' => 'This year'] as $pKey => $pLabel)
                            <a
                                href="{{ route($portalPrefix.'.approval-summary.index', array_filter(['period' => $pKey, 'status' => $statusFilter !== 'all' ? $statusFilter : '', 'search' => $search])) }}"
                                class="rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition {{ $period === $pKey ? 'border-blue-500 bg-blue-50 text-blue-700' : 'border-slate-200 bg-slate-50 text-slate-600 hover:bg-slate-100' }}"
                            >
                                {{ $pLabel }}
                            </a>
                        @endforeach
                    </div>

                    <form method="GET" action="{{ route($portalPrefix.'.approval-summary.index') }}" class="space-y-2.5 border-t border-slate-100 pt-3">
                        @if ($statusFilter !== 'all')
                            <input type="hidden" name="status" value="{{ $statusFilter }}">
                        @endif
                        @if ($search !== '')
                            <input type="hidden" name="search" value="{{ $search }}">
                        @endif
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="mb-1 block text-[10px] font-semibold uppercase tracking-wide text-slate-500">From</label>
                                <input
                                    type="date"
                                    name="date_from"
                                    value="{{ $dateFrom }}"
                                    class="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-xs text-slate-800 outline-none focus:border-blue-500"
                                >
                            </div>
                            <div>
                                <label class="mb-1 block text-[10px] font-semibold uppercase tracking-wide text-slate-500">To</label>
                                <input
                                    type="date"
                                    name="date_to"
                                    value="{{ $dateTo }}"
                                    class="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-xs text-slate-800 outline-none focus:border-blue-500"
                                >
                            </div>
                        </div>
                        <p class="text-[11px] text-slate-400">Leave "To" blank to filter a single exact date.</p>
                        <div class="flex items-center justify-end gap-2 pt-1">
                            @if ($hasDateFilter)
                                <a
                                    href="{{ route($portalPrefix.'.approval-summary.index', array_filter(['status' => $statusFilter !== 'all' ? $statusFilter : '', 'search' => $search])) }}"
                                    class="inline-flex h-8 items-center rounded-lg px-2.5 text-xs font-semibold text-slate-500 hover:bg-slate-100 hover:text-slate-800"
                                >
                                    Clear
                                </a>
                            @endif
                            <button
                                type="submit"
                                class="inline-flex h-8 items-center rounded-lg bg-[#0025cc] px-3 text-xs font-semibold text-white transition hover:bg-blue-800"
                            >
                                Apply range
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <a
                href="{{ route($portalPrefix.'.approval-summary.export-pdf', array_filter(array_merge(['status' => $statusFilter !== 'all' ? $statusFilter : '', 'search' => $search], $dateQueryParams))) }}"
                class="inline-flex h-9 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
            >
                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                </svg>
                Export PDF
            </a>
        </div>
    </div>

    {{-- 4 Period Summary Cards: Today | This Week | This Month | This Year --}}
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @foreach (['today', 'week', 'month', 'year'] as $pKey)
            @php
                $card = $summaryReport[$pKey] ?? ['label' => ucfirst($pKey), 'sub' => '', 'submitted' => 0, 'approved' => 0, 'pending' => 0, 'returned_rejected' => 0];
                $isActive = $period === $pKey;
                $cardHref = $isActive
                    ? route($portalPrefix.'.approval-summary.index', array_filter(['status' => $statusFilter !== 'all' ? $statusFilter : '', 'search' => $search]))
                    : route($portalPrefix.'.approval-summary.index', array_filter(['period' => $pKey, 'status' => $statusFilter !== 'all' ? $statusFilter : '', 'search' => $search]));
            @endphp
            <a
                href="{{ $cardHref }}"
                class="group rounded-2xl border p-4 shadow-sm transition {{ $isActive ? 'border-blue-400 bg-blue-50/40 ring-1 ring-blue-200' : 'border-slate-200 bg-white hover:border-slate-300' }}"
            >
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold {{ $isActive ? 'text-blue-700' : 'text-slate-700' }}">{{ $card['label'] }}</span>
                    <span class="truncate text-[11px] font-medium text-slate-400">{{ $card['sub'] }}</span>
                </div>
                <div class="mt-3 flex items-baseline gap-1.5">
                    <span class="text-3xl font-bold tracking-tight tabular-nums text-slate-900">{{ $card['submitted'] }}</span>
                    <span class="text-xs text-slate-500">{{ $card['submitted'] === 1 ? 'canvass' : 'canvasses' }}</span>
                </div>
                <div class="mt-3 flex flex-wrap items-center gap-1.5 text-[11px]">
                    <span class="inline-flex items-center rounded-md bg-emerald-50 px-2 py-0.5 font-semibold text-emerald-700">
                        {{ $card['approved'] }} approved
                    </span>
                    <span class="inline-flex items-center rounded-md bg-amber-50 px-2 py-0.5 font-semibold text-amber-700">
                        {{ $card['pending'] }} pending
                    </span>
                    @if (($card['returned_rejected'] ?? 0) > 0)
                        <span class="inline-flex items-center rounded-md bg-rose-50 px-2 py-0.5 font-semibold text-rose-700">
                            {{ $card['returned_rejected'] }} ret/rej
                        </span>
                    @endif
                </div>
            </a>
        @endforeach
    </div>

    {{-- Custom Date Range Highlight Strip (when custom range is applied) --}}
    @if ($period === 'custom' && isset($summaryReport['custom']))
        @php $customCard = $summaryReport['custom']; @endphp
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-blue-200 bg-blue-50/50 px-5 py-3.5 text-sm">
            <div class="flex flex-wrap items-center gap-2">
                <span class="font-semibold text-blue-800">Selected Range ({{ $customCard['sub'] }}):</span>
                <span class="text-base font-bold tabular-nums text-slate-900">{{ $customCard['submitted'] }} {{ $customCard['submitted'] === 1 ? 'canvass' : 'canvasses' }}</span>
            </div>
            <div class="flex flex-wrap items-center gap-2 text-xs">
                <span class="rounded-lg bg-emerald-50 px-2.5 py-1 font-semibold text-emerald-700 ring-1 ring-emerald-200/70">{{ $customCard['approved'] }} approved</span>
                <span class="rounded-lg bg-amber-50 px-2.5 py-1 font-semibold text-amber-700 ring-1 ring-amber-200/70">{{ $customCard['pending'] }} pending</span>
                <span class="rounded-lg bg-rose-50 px-2.5 py-1 font-semibold text-rose-700 ring-1 ring-rose-200/70">{{ $customCard['returned_rejected'] }} returned / rejected</span>
            </div>
        </div>
    @endif

    {{-- Detailed Canvass & Approval Activity Table --}}
    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-3.5">
            <div class="inline-flex flex-wrap items-center gap-1 rounded-xl border border-slate-200 bg-slate-50/70 p-1">
                @foreach ($statusTabs as $sKey => $sLabel)
                    <a
                        href="{{ route($portalPrefix.'.approval-summary.index', array_filter(array_merge(['status' => $sKey !== 'all' ? $sKey : '', 'search' => $search], $dateQueryParams))) }}"
                        class="rounded-lg px-3 py-1.5 text-xs font-semibold transition {{ $statusFilter === $sKey ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}"
                    >
                        {{ $sLabel }}
                    </a>
                @endforeach
            </div>

            <form method="GET" action="{{ route($portalPrefix.'.approval-summary.index') }}" class="flex items-center gap-2">
                @if ($statusFilter !== 'all')
                    <input type="hidden" name="status" value="{{ $statusFilter }}">
                @endif
                @if ($period !== '' && $period !== 'custom')
                    <input type="hidden" name="period" value="{{ $period }}">
                @endif
                @if ($dateFrom !== '')
                    <input type="hidden" name="date_from" value="{{ $dateFrom }}">
                @endif
                @if ($dateTo !== '')
                    <input type="hidden" name="date_to" value="{{ $dateTo }}">
                @endif
                <div class="relative">
                    <svg class="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35m1.85-5.15a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                    <input
                        type="search"
                        name="search"
                        value="{{ $search }}"
                        placeholder="Search CVS no., request no., purpose..."
                        class="h-9 w-64 rounded-xl border border-slate-200 bg-white pl-8 pr-3 text-xs text-slate-900 outline-none focus:border-blue-500"
                    >
                </div>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-xs">
                <thead class="bg-slate-50/80 text-left text-[11px] font-bold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Canvass No.</th>
                        <th class="px-4 py-3">Request No.</th>
                        <th class="px-4 py-3">Purpose</th>
                        <th class="px-4 py-3">Requested By</th>
                        <th class="px-4 py-3">Submitted</th>
                        <th class="px-4 py-3">Reviewed</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse ($records as $row)
                        @php
                            $displayStatus = \App\Support\CanvassWorkflow::resolveDisplayStatus((string) $row->canvass_status, $row->linked_ris_status ?? null);
                            $isApproved = in_array($row->canvass_status, \App\Support\CanvassWorkflow::completedReviewStatuses(), true);
                            $isPending = in_array($row->canvass_status, \App\Support\CanvassWorkflow::pendingReviewStatuses(), true);
                            $badgeClass = $isApproved
                                ? 'bg-emerald-50 text-emerald-700'
                                : ($isPending
                                    ? 'bg-sky-50 text-sky-700'
                                    : ($row->canvass_status === \App\Support\CanvassWorkflow::STATUS_RETURNED
                                        ? 'bg-amber-50 text-amber-800'
                                        : 'bg-rose-50 text-rose-700'));
                        @endphp
                        <tr class="transition hover:bg-slate-50/70">
                            <td class="whitespace-nowrap px-5 py-3.5 font-semibold text-slate-900">
                                {{ \App\Support\CanvassWorkflow::displayNumber($row) }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5">
                                @if ($row->canvass_request_no)
                                    <span class="rounded-md bg-blue-50 px-2 py-0.5 font-mono text-[11px] font-semibold text-blue-700">{{ $row->canvass_request_no }}</span>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="max-w-[220px] truncate px-4 py-3.5 text-slate-700" title="{{ $row->canvass_purpose }}">
                                {{ $row->canvass_purpose ?: '—' }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5 text-slate-700">
                                {{ $row->owner_name ?: '—' }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5 text-slate-600 tabular-nums">
                                {{ $row->canvass_submitted_at ? \Carbon\Carbon::parse($row->canvass_submitted_at)->format('M j, Y') : '—' }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5 text-slate-600 tabular-nums">
                                {{ $row->canvass_reviewed_at ? \Carbon\Carbon::parse($row->canvass_reviewed_at)->format('M j, Y') : '—' }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5">
                                <span class="inline-flex items-center rounded-md px-2 py-0.5 text-[11px] font-semibold {{ $badgeClass }}">
                                    {{ $displayStatus }}
                                </span>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5 text-right">
                                <a
                                    href="{{ route($portalPrefix.'.canvass-review.index', ['filter' => 'all', 'open' => $row->canvass_id]) }}"
                                    class="inline-flex h-7 items-center rounded-lg border border-slate-200 bg-white px-2.5 text-[11px] font-semibold text-slate-700 transition hover:bg-slate-50 hover:text-slate-950"
                                >
                                    View
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-6 py-12 text-center text-sm text-slate-400">
                                No canvass requests found for this period.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($records->hasPages())
            <div class="border-t border-slate-100 px-5 py-3">
                {{ $records->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
