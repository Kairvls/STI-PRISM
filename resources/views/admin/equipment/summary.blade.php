@extends('layouts.admin-layout')

@section('title', 'Inventory Summary')
@section('page-title', 'Inventory Summary')
@section('page-subtitle', 'Equipment added to inventory across Today, This Week, This Month, This Year, or any custom date range.')

@section('content')
@php
    $period = $period ?? '';
    $dateFrom = $dateFrom ?? '';
    $dateTo = $dateTo ?? '';
    $dateRangeLabel = $dateRangeLabel ?? '';
    $sourceFilter = $sourceFilter ?? 'all';
    $search = $search ?? '';
    $hasDateFilter = $period !== '' || $dateFrom !== '' || $dateTo !== '';
    $dateQueryParams = array_filter([
        'period' => $period !== 'custom' ? $period : '',
        'date_from' => $dateFrom,
        'date_to' => $dateTo,
    ]);
    $sourceTabs = [
        'all' => 'All',
        'procurement' => 'Procurement',
        'other' => 'Direct / Other',
    ];
@endphp

<div class="mx-auto max-w-7xl space-y-5 pb-12">
    {{-- Top Bar: Header + Calendar Icon Filter Range + Export PDF --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-base font-semibold text-slate-900">Equipment Added Summary</h2>
            @if ($hasDateFilter && $dateRangeLabel !== '')
                <span class="inline-flex items-center gap-1.5 rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-semibold text-blue-700 ring-1 ring-blue-200/70">
                    <span>{{ $dateRangeLabel }}</span>
                    <a
                        href="{{ route('admin.equipment.summary', array_filter(['source' => $sourceFilter !== 'all' ? $sourceFilter : '', 'search' => $search])) }}"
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
            {{-- Calendar Icon Filter Range Popover --}}
            <div x-data="{ open: false }" class="relative" @click.outside="open = false">
                <button
                    type="button"
                    @click="open = !open"
                    title="Filter by date or date range"
                    aria-label="Filter by date or date range"
                    class="inline-flex h-9 items-center gap-2 rounded-xl border px-3 text-xs font-semibold transition {{ $hasDateFilter ? 'border-blue-300 bg-blue-50 text-blue-700 hover:bg-blue-100' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50' }}"
                >
                    <i data-lucide="calendar" class="h-4 w-4"></i>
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
                                href="{{ route('admin.equipment.summary', array_filter(['period' => $pKey, 'source' => $sourceFilter !== 'all' ? $sourceFilter : '', 'search' => $search])) }}"
                                class="rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition {{ $period === $pKey ? 'border-blue-500 bg-blue-50 text-blue-700' : 'border-slate-200 bg-slate-50 text-slate-600 hover:bg-slate-100' }}"
                            >
                                {{ $pLabel }}
                            </a>
                        @endforeach
                    </div>

                    <form method="GET" action="{{ route('admin.equipment.summary') }}" class="space-y-2.5 border-t border-slate-100 pt-3">
                        @if ($sourceFilter !== 'all')
                            <input type="hidden" name="source" value="{{ $sourceFilter }}">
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
                                    href="{{ route('admin.equipment.summary', array_filter(['source' => $sourceFilter !== 'all' ? $sourceFilter : '', 'search' => $search])) }}"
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
                href="{{ route('admin.equipment.summary.export-pdf', array_filter(array_merge(['source' => $sourceFilter !== 'all' ? $sourceFilter : '', 'search' => $search], $dateQueryParams))) }}"
                class="inline-flex h-9 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
            >
                <i data-lucide="file-down" class="h-3.5 w-3.5"></i>
                <span>Export PDF</span>
            </a>
        </div>
    </div>

    {{-- 4 Period Cards: Today | This Week | This Month | This Year --}}
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @foreach (['today', 'week', 'month', 'year'] as $pKey)
            @php
                $card = $summaryReport[$pKey] ?? ['label' => ucfirst($pKey), 'sub' => '', 'units' => 0, 'records' => 0, 'procurement' => 0, 'other' => 0, 'value' => 0];
                $isActive = $period === $pKey;
                $cardHref = $isActive
                    ? route('admin.equipment.summary', array_filter(['source' => $sourceFilter !== 'all' ? $sourceFilter : '', 'search' => $search]))
                    : route('admin.equipment.summary', array_filter(['period' => $pKey, 'source' => $sourceFilter !== 'all' ? $sourceFilter : '', 'search' => $search]));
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
                    <span class="text-3xl font-bold tracking-tight tabular-nums text-slate-900">{{ $card['units'] }}</span>
                    <span class="text-xs text-slate-500">{{ $card['units'] === 1 ? 'unit added' : 'units added' }}</span>
                </div>
                <div class="mt-3 flex flex-wrap items-center gap-1.5 text-[11px]">
                    <span class="inline-flex items-center rounded-md bg-blue-50 px-2 py-0.5 font-semibold text-blue-700">
                        {{ $card['procurement'] }} Procurement
                    </span>
                    <span class="inline-flex items-center rounded-md bg-slate-100 px-2 py-0.5 font-semibold text-slate-600">
                        {{ $card['other'] }} Other
                    </span>
                </div>
                @if (($card['value'] ?? 0) > 0)
                    <p class="mt-2 text-[11px] font-medium text-slate-500 tabular-nums">
                        Value: <span class="font-semibold text-slate-800">₱{{ number_format($card['value'], 2) }}</span>
                    </p>
                @endif
            </a>
        @endforeach
    </div>

    {{-- Custom Date Range Highlight Strip --}}
    @if ($period === 'custom' && isset($summaryReport['custom']))
        @php $customCard = $summaryReport['custom']; @endphp
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-blue-200 bg-blue-50/50 px-5 py-3.5 text-sm">
            <div class="flex flex-wrap items-center gap-2">
                <span class="font-semibold text-blue-800">Selected Range ({{ $customCard['sub'] }}):</span>
                <span class="text-base font-bold tabular-nums text-slate-900">{{ $customCard['units'] }} {{ $customCard['units'] === 1 ? 'unit' : 'units' }}</span>
            </div>
            <div class="flex flex-wrap items-center gap-2 text-xs">
                <span class="rounded-lg bg-blue-50 px-2.5 py-1 font-semibold text-blue-700 ring-1 ring-blue-200/70">{{ $customCard['procurement'] }} Procurement</span>
                <span class="rounded-lg bg-white px-2.5 py-1 font-semibold text-slate-700 ring-1 ring-slate-200">{{ $customCard['other'] }} Direct / Other</span>
                @if (($customCard['value'] ?? 0) > 0)
                    <span class="rounded-lg bg-white px-2.5 py-1 font-semibold tabular-nums text-slate-800 ring-1 ring-slate-200">Value ₱{{ number_format($customCard['value'], 2) }}</span>
                @endif
            </div>
        </div>
    @endif

    {{-- Equipment Added Table --}}
    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-3.5">
            <div class="inline-flex flex-wrap items-center gap-1 rounded-xl border border-slate-200 bg-slate-50/70 p-1">
                @foreach ($sourceTabs as $sKey => $sLabel)
                    <a
                        href="{{ route('admin.equipment.summary', array_filter(array_merge(['source' => $sKey !== 'all' ? $sKey : '', 'search' => $search], $dateQueryParams))) }}"
                        class="rounded-lg px-3 py-1.5 text-xs font-semibold transition {{ $sourceFilter === $sKey ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}"
                    >
                        {{ $sLabel }}
                    </a>
                @endforeach
            </div>

            <form method="GET" action="{{ route('admin.equipment.summary') }}" class="flex items-center gap-2">
                @if ($sourceFilter !== 'all')
                    <input type="hidden" name="source" value="{{ $sourceFilter }}">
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
                    <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400"></i>
                    <input
                        type="search"
                        name="search"
                        value="{{ $search }}"
                        placeholder="Search name, tag, room, category..."
                        class="h-9 w-64 rounded-xl border border-slate-200 bg-white pl-8 pr-3 text-xs text-slate-900 outline-none focus:border-blue-500"
                    >
                </div>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-xs">
                <thead class="bg-slate-50/80 text-left text-[11px] font-bold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Equipment</th>
                        <th class="px-4 py-3">Category</th>
                        <th class="px-4 py-3">Source</th>
                        <th class="px-4 py-3">Location</th>
                        <th class="px-4 py-3">Qty</th>
                        <th class="px-4 py-3 text-right">Total Cost</th>
                        <th class="px-4 py-3">Date Added</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse ($records as $row)
                        @php
                            $qty = max(1, (int) ($row->equipment_quantity ?? 1));
                            $cost = (float) ($row->equipment_purchase_cost ?? 0);
                            $isProc = ((int) ($row->equipment_receiving_report_item_id ?? 0) > 0)
                                || strtolower(trim((string) ($row->equipment_acquisition_source ?? ''))) === 'procurement';
                            $sourceLabel = $isProc ? 'Procurement' : (trim((string) ($row->equipment_acquisition_source ?? '')) ?: 'Direct / Existing');
                        @endphp
                        <tr class="transition hover:bg-slate-50/70">
                            <td class="px-5 py-3.5">
                                <p class="font-semibold text-slate-900">{{ $row->equipment_name ?: 'Equipment' }}</p>
                                <p class="mt-0.5 text-[11px] text-slate-400">
                                    {{ collect([$row->equipment_asset_tag, $row->equipment_brand_name])->filter()->implode(' · ') ?: '—' }}
                                </p>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5 text-slate-600">
                                {{ $row->category_name ?: '—' }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5">
                                <span class="inline-flex items-center rounded-md px-2 py-0.5 text-[11px] font-semibold {{ $isProc ? 'bg-blue-50 text-blue-700 ring-1 ring-blue-200/70' : 'bg-slate-100 text-slate-600' }}">
                                    {{ $sourceLabel }}
                                </span>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5 text-slate-600">
                                {{ $row->room_name ?: '—' }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5 font-semibold tabular-nums text-slate-800">
                                {{ $qty }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5 text-right font-semibold tabular-nums {{ $cost > 0 ? 'text-slate-900' : 'text-slate-400' }}">
                                {{ $cost > 0 ? ('₱'.number_format($cost * $qty, 2)) : '—' }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5 tabular-nums text-slate-600">
                                {{ $row->added_at_resolved ? \Carbon\Carbon::parse($row->added_at_resolved)->format('M j, Y') : '—' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-12 text-center text-sm text-slate-400">
                                No equipment added for this period.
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
