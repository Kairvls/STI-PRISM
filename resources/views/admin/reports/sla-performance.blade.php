@extends('layouts.admin-layout')

@section('title', 'SLA Performance')
@section('page-title', 'SLA Performance')
@section('page-subtitle', 'Track maintenance personnel SLA compliance and configure target response and resolution timeframes.')

@section('content')
@php
    $period = $period ?? '';
    $dateFrom = $dateFrom ?? '';
    $dateTo = $dateTo ?? '';
    $dateRangeLabel = $dateRangeLabel ?? '';
    $ratingFilter = $ratingFilter ?? 'all';
    $search = $search ?? '';
    $hasDateFilter = $period !== '' || $dateFrom !== '' || $dateTo !== '';
    $dateQueryParams = array_filter([
        'period' => $period !== 'custom' ? $period : '',
        'date_from' => $dateFrom,
        'date_to' => $dateTo,
    ]);
    $ratingTabs = [
        'all' => 'All',
        'Excellent' => 'Excellent',
        'Good' => 'Good',
        'Needs Attention' => 'Needs Attention',
        'Poor' => 'Poor',
    ];
@endphp

<div class="mx-auto max-w-7xl space-y-5 pb-12">
    {{-- Top Bar: Header + Calendar Range + SLA Settings + Export PDF --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-base font-semibold text-slate-900">Maintenance SLA Scorecard</h2>
            @if ($hasDateFilter && $dateRangeLabel !== '')
                <span class="inline-flex items-center gap-1.5 rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-semibold text-blue-700 ring-1 ring-blue-200/70">
                    <span>{{ $dateRangeLabel }}</span>
                    <a
                        href="{{ route('admin.reports.sla-performance', array_filter(['rating' => $ratingFilter !== 'all' ? $ratingFilter : '', 'search' => $search])) }}"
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
            {{-- Period Dropdown Filter --}}
            <form method="GET" action="{{ route('admin.reports.sla-performance') }}" class="inline-flex items-center">
                @if ($ratingFilter !== 'all')
                    <input type="hidden" name="rating" value="{{ $ratingFilter }}">
                @endif
                @if ($search !== '')
                    <input type="hidden" name="search" value="{{ $search }}">
                @endif
                <select
                    name="period"
                    onchange="this.form.submit()"
                    aria-label="Filter by period"
                    class="h-9 rounded-xl border border-slate-200 bg-white px-3 pr-8 text-xs font-semibold text-slate-700 outline-none transition hover:bg-slate-50 focus:border-blue-500"
                >
                    <option value="" @selected($period === '' || $period === 'custom')>All time</option>
                    <option value="today" @selected($period === 'today')>Today</option>
                    <option value="week" @selected($period === 'week')>This week</option>
                    <option value="month" @selected($period === 'month')>This month</option>
                    <option value="year" @selected($period === 'year')>This year</option>
                </select>
            </form>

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
                                href="{{ route('admin.reports.sla-performance', array_filter(['period' => $pKey, 'rating' => $ratingFilter !== 'all' ? $ratingFilter : '', 'search' => $search])) }}"
                                class="rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition {{ $period === $pKey ? 'border-blue-500 bg-blue-50 text-blue-700' : 'border-slate-200 bg-slate-50 text-slate-600 hover:bg-slate-100' }}"
                            >
                                {{ $pLabel }}
                            </a>
                        @endforeach
                    </div>

                    <form method="GET" action="{{ route('admin.reports.sla-performance') }}" class="space-y-2.5 border-t border-slate-100 pt-3">
                        @if ($ratingFilter !== 'all')
                            <input type="hidden" name="rating" value="{{ $ratingFilter }}">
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
                                    href="{{ route('admin.reports.sla-performance', array_filter(['rating' => $ratingFilter !== 'all' ? $ratingFilter : '', 'search' => $search])) }}"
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

            {{-- SLA Settings Trigger (System Admin only) --}}
            <button
                type="button"
                onclick="const m = document.getElementById('reportSlaModal'); if (m) { m.classList.remove('hidden'); m.classList.add('flex'); if (window.lucide) window.lucide.createIcons(); }"
                class="inline-flex h-9 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 hover:text-slate-950"
            >
                <i data-lucide="clock" class="h-3.5 w-3.5 text-slate-500"></i>
                <span>SLA settings</span>
            </button>

            <a
                href="{{ route('admin.reports.sla-performance.export-pdf', array_filter(array_merge(['rating' => $ratingFilter !== 'all' ? $ratingFilter : '', 'search' => $search], $dateQueryParams))) }}"
                class="inline-flex h-9 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
            >
                <i data-lucide="file-down" class="h-3.5 w-3.5"></i>
                <span>Export PDF</span>
            </a>
        </div>
    </div>

    {{-- Current SLA Target Policy Strip --}}
    <div class="flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-slate-200 bg-slate-50/70 px-4 py-2.5 text-xs">
        <span class="font-semibold text-slate-700">Active SLA Targets:</span>
        <div class="flex flex-wrap items-center gap-3">
            @foreach (\App\Support\ReportSeverity::levels() as $pLevel)
                @php
                    $r = $slaRules[$pLevel] ?? ['response_hours' => 24, 'resolution_hours' => 72];
                    $pill = \App\Support\ReportSeverity::meta($pLevel)['pill'] ?? 'bg-slate-100 text-slate-700';
                @endphp
                <span class="inline-flex items-center gap-1.5 text-[11px] text-slate-600">
                    <span class="rounded px-1.5 py-0.5 font-semibold {{ $pill }}">{{ $pLevel }}</span>
                    <span class="tabular-nums">{{ \App\Support\ReportSla::formatHours($r['response_hours']) }} / {{ \App\Support\ReportSla::formatHours($r['resolution_hours']) }}</span>
                </span>
            @endforeach
        </div>
    </div>

    {{-- Custom Date Range Highlight Strip --}}
    @if ($period === 'custom' && isset($summaryReport['custom']))
        @php $customCard = $summaryReport['custom']; @endphp
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-blue-200 bg-blue-50/50 px-5 py-3.5 text-sm">
            <div class="flex flex-wrap items-center gap-2">
                <span class="font-semibold text-blue-800">Selected Range ({{ $customCard['sub'] }}):</span>
                <span class="text-base font-bold tabular-nums text-slate-900">
                    {{ $customCard['compliance_pct'] !== null ? ($customCard['compliance_pct'].'% SLA compliance') : 'No evaluated tickets' }}
                </span>
            </div>
            <div class="flex flex-wrap items-center gap-2 text-xs">
                <span class="rounded-lg bg-emerald-50 px-2.5 py-1 font-semibold text-emerald-700 ring-1 ring-emerald-200/70">{{ $customCard['met'] }} Met</span>
                <span class="rounded-lg bg-rose-50 px-2.5 py-1 font-semibold text-rose-700 ring-1 ring-rose-200/70">{{ $customCard['missed'] }} Missed / Overdue</span>
                <span class="rounded-lg bg-white px-2.5 py-1 font-semibold text-slate-700 ring-1 ring-slate-200">{{ $customCard['on_track'] }} On track</span>
            </div>
        </div>
    @endif

    {{-- Maintenance Personnel Scorecard Table --}}
    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-3.5">
            <div class="inline-flex flex-wrap items-center gap-1 rounded-xl border border-slate-200 bg-slate-50/70 p-1">
                @foreach ($ratingTabs as $rKey => $rLabel)
                    <a
                        href="{{ route('admin.reports.sla-performance', array_filter(array_merge(['rating' => $rKey !== 'all' ? $rKey : '', 'search' => $search], $dateQueryParams))) }}"
                        class="rounded-lg px-3 py-1.5 text-xs font-semibold transition {{ $ratingFilter === $rKey ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}"
                    >
                        {{ $rLabel }}
                    </a>
                @endforeach
            </div>

            <form method="GET" action="{{ route('admin.reports.sla-performance') }}" class="flex items-center gap-2">
                @if ($ratingFilter !== 'all')
                    <input type="hidden" name="rating" value="{{ $ratingFilter }}">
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
                        placeholder="Search personnel..."
                        class="h-9 w-56 rounded-xl border border-slate-200 bg-white pl-8 pr-3 text-xs text-slate-900 outline-none focus:border-blue-500"
                    >
                </div>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-xs">
                <thead class="bg-slate-50/80 text-left text-[11px] font-bold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Maintenance Personnel</th>
                        <th class="px-4 py-3 text-center">Handled</th>
                        <th class="px-4 py-3 text-center">Met SLA</th>
                        <th class="px-4 py-3 text-center">Missed / Overdue</th>
                        <th class="px-4 py-3 text-center">On Track</th>
                        <th class="px-4 py-3">Compliance</th>
                        <th class="px-4 py-3">Avg. Resolution</th>
                        <th class="px-4 py-3">Rating</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse ($scorecard as $p)
                        @php
                            $barColor = $p['compliance_pct'] === null
                                ? 'bg-slate-200'
                                : ($p['compliance_pct'] >= 90
                                    ? 'bg-emerald-500'
                                    : ($p['compliance_pct'] >= 75
                                        ? 'bg-blue-500'
                                        : ($p['compliance_pct'] >= 50 ? 'bg-amber-500' : 'bg-rose-500')));
                        @endphp
                        <tr class="transition hover:bg-slate-50/70">
                            <td class="px-5 py-3.5">
                                <p class="font-semibold text-slate-900">{{ $p['name'] }}</p>
                                <p class="mt-0.5 text-[11px] text-slate-400">{{ $p['role'] }}</p>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5 text-center font-semibold tabular-nums text-slate-800">
                                {{ $p['total'] }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5 text-center font-semibold tabular-nums text-emerald-700">
                                {{ $p['met'] }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5 text-center font-semibold tabular-nums {{ $p['missed'] > 0 ? 'text-rose-700' : 'text-slate-400' }}">
                                {{ $p['missed'] }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5 text-center font-medium tabular-nums text-slate-600">
                                {{ $p['in_progress'] }}
                            </td>
                            <td class="px-4 py-3.5">
                                <div class="flex items-center gap-2.5">
                                    <div class="h-1.5 w-20 overflow-hidden rounded-full bg-slate-100">
                                        <div class="h-full rounded-full {{ $barColor }}" style="width: {{ $p['compliance_pct'] ?? 0 }}%"></div>
                                    </div>
                                    <span class="font-semibold tabular-nums text-slate-800">
                                        {{ $p['compliance_pct'] !== null ? ($p['compliance_pct'].'%') : '—' }}
                                    </span>
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5 tabular-nums text-slate-600">
                                {{ $p['avg_resolution_label'] }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5">
                                <span class="inline-flex items-center rounded-md px-2 py-0.5 text-[11px] font-semibold {{ $p['rating_class'] }}">
                                    {{ $p['rating'] }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-6 py-12 text-center text-sm text-slate-400">
                                No maintenance personnel SLA records found for this filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- System Admin SLA Settings Modal --}}
<div
    id="reportSlaModal"
    onclick="if (event.target === this) { this.classList.add('hidden'); this.classList.remove('flex'); }"
    class="fixed inset-0 z-[100] hidden items-center justify-center bg-black/50 p-4"
    role="dialog"
    aria-modal="true"
    aria-labelledby="reportSlaModalTitle"
>
    <div class="w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
        <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-6 py-4">
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Equipment Reports</p>
                <h3 id="reportSlaModalTitle" class="mt-0.5 text-base font-semibold text-slate-950">Service Level Agreement (SLA)</h3>
                <p class="mt-0.5 text-xs text-slate-500">Set target response and resolution timeframes (in hours) per priority.</p>
            </div>
            <button
                type="button"
                onclick="const m = document.getElementById('reportSlaModal'); if (m) { m.classList.add('hidden'); m.classList.remove('flex'); }"
                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                aria-label="Close"
            >
                <i data-lucide="x" class="h-4 w-4"></i>
            </button>
        </div>

        <form method="POST" action="{{ route('admin.settings.report-sla.update') }}">
            @csrf
            <div class="px-6 py-4">
                <div class="grid grid-cols-[minmax(0,1fr)_7.5rem_7.5rem] items-center gap-3 border-b border-slate-100 pb-2 text-[11px] font-semibold uppercase tracking-wide text-slate-400">
                    <span>Priority</span>
                    <span class="text-right">Response (hrs)</span>
                    <span class="text-right">Resolution (hrs)</span>
                </div>
                <div class="divide-y divide-slate-100">
                    @foreach (\App\Support\ReportSeverity::levels() as $pLevel)
                        @php
                            $pRule = $slaRules[$pLevel] ?? ['response_hours' => 24, 'resolution_hours' => 72];
                            $pPill = \App\Support\ReportSeverity::meta($pLevel)['pill'] ?? 'bg-slate-100 text-slate-700';
                        @endphp
                        <div class="grid grid-cols-[minmax(0,1fr)_7.5rem_7.5rem] items-center gap-3 py-3">
                            <div>
                                <span class="inline-flex items-center rounded-md px-2.5 py-1 text-xs font-semibold {{ $pPill }}">
                                    {{ $pLevel }}
                                </span>
                            </div>
                            <div>
                                <input
                                    type="number"
                                    min="1"
                                    max="720"
                                    required
                                    name="sla[{{ $pLevel }}][response_hours]"
                                    value="{{ $pRule['response_hours'] }}"
                                    class="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-right text-sm font-medium tabular-nums text-slate-900 outline-none transition focus:border-slate-400 focus:ring-2 focus:ring-slate-100"
                                >
                            </div>
                            <div>
                                <input
                                    type="number"
                                    min="1"
                                    max="2160"
                                    required
                                    name="sla[{{ $pLevel }}][resolution_hours]"
                                    value="{{ $pRule['resolution_hours'] }}"
                                    class="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-right text-sm font-medium tabular-nums text-slate-900 outline-none transition focus:border-slate-400 focus:ring-2 focus:ring-slate-100"
                                >
                            </div>
                        </div>
                    @endforeach
                </div>
                <p class="mt-2 text-[11px] text-slate-400">Tip: 24 hrs = 1 day, 72 hrs = 3 days, 168 hrs = 7 days. Resolution must be greater than or equal to response.</p>
            </div>

            <div class="flex items-center justify-end gap-2 border-t border-slate-100 bg-slate-50/50 px-6 py-3.5">
                <button
                    type="button"
                    onclick="const m = document.getElementById('reportSlaModal'); if (m) { m.classList.add('hidden'); m.classList.remove('flex'); }"
                    class="inline-flex h-9 items-center rounded-lg border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                >
                    Cancel
                </button>
                <button
                    type="submit"
                    class="inline-flex h-9 items-center rounded-lg bg-[#0025cc] px-4 text-xs font-semibold text-white shadow-sm transition hover:bg-blue-800"
                >
                    Save SLA
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
