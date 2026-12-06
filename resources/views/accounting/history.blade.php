@extends('layouts.accounting-layout')

@section('title', 'Transaction History')

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Outfit:wght@500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/purchaser-modern.css') }}">
<style>
    .acc-history-page,
    .acc-history-page * {
        font-family: "Inter", sans-serif;
    }
    .acc-history-page .pur-card .acc-pagination {
        padding: 0.75rem 1.25rem 1rem;
        border-top: 1px solid #f1f5f9;
    }
    .acc-history-page #historyTableBody.is-loading {
        opacity: .45;
        filter: saturate(.6);
        pointer-events: none;
        transition: opacity .18s ease, filter .18s ease;
    }
    .acc-history-page #historyTableBody.acc-animate tr {
        animation: accFadeSwap .35s ease both;
    }
    .acc-history-page #historyTableBody.acc-animate tr:nth-child(1)  { animation-delay: .02s; }
    .acc-history-page #historyTableBody.acc-animate tr:nth-child(2)  { animation-delay: .05s; }
    .acc-history-page #historyTableBody.acc-animate tr:nth-child(3)  { animation-delay: .08s; }
    .acc-history-page #historyTableBody.acc-animate tr:nth-child(4)  { animation-delay: .11s; }
    .acc-history-page #historyTableBody.acc-animate tr:nth-child(5)  { animation-delay: .14s; }
    .acc-history-page #historyTableBody.acc-animate tr:nth-child(6)  { animation-delay: .17s; }
    @media (prefers-reduced-motion: reduce) {
        .acc-history-page #historyTableBody.acc-animate tr { animation: none; }
    }
</style>
@endpush

@section('content')
@include('accounting.partials.flash')

@php
    $historyFilters = [
        'all' => 'All types',
        'atp' => 'ATP',
        'rfc' => 'Request for Check',
        'liq' => 'Liquidation Reports',
    ];
    $period = $period ?? '';
    $dateFrom = $dateFrom ?? '';
    $dateTo = $dateTo ?? '';
    $dateRangeLabel = $dateRangeLabel ?? '';
    $hasDateFilter = $period !== '' || $dateFrom !== '' || $dateTo !== '';
@endphp

<div class="acc-page acc-history-page acc-content-fill space-y-6 fade-in">
    <div class="pur-card">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-5 py-3.5">
            <div class="inline-flex flex-wrap items-center gap-1 rounded-xl border border-slate-200 bg-slate-50/70 p-1" role="tablist">
                @foreach ($historyFilters as $key => $label)
                    <button
                        type="button"
                        data-filter="{{ $key }}"
                        aria-selected="{{ $type === $key ? 'true' : 'false' }}"
                        class="status-filter-tab rounded-lg px-3 py-1.5 text-xs transition {{ $type === $key ? 'bg-white font-semibold text-slate-900 shadow-sm' : 'font-medium text-slate-500 hover:text-slate-900' }}"
                    >
                        {{ $label }}
                    </button>
                @endforeach
            </div>

            <form id="historySearchForm" method="GET" action="/accounting/history" class="flex flex-wrap items-center gap-2">
                <input type="hidden" name="type" value="{{ $type }}">
                <div class="relative inline-flex items-center" id="historyCalWrap">
                    <button
                        type="button"
                        id="historyCalBtn"
                        title="{{ $hasDateFilter && $dateRangeLabel !== '' ? ('Filtered: '.$dateRangeLabel.' — click to change') : 'Filter by date or range' }}"
                        aria-label="Filter by date or range"
                        class="inline-flex h-9 items-center gap-1.5 rounded-xl border px-2.5 text-xs font-medium transition {{ $hasDateFilter ? 'border-blue-300 bg-blue-50 text-blue-700 hover:bg-blue-100' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}"
                    >
                        <i data-lucide="calendar" class="h-4 w-4"></i>
                        @if ($hasDateFilter && $dateRangeLabel !== '')
                            <span class="max-w-[140px] truncate tabular-nums">{{ $dateRangeLabel }}</span>
                        @endif
                    </button>
                    @if ($hasDateFilter)
                        <a
                            href="/accounting/history?{{ http_build_query(array_filter(['type' => $type, 'search' => $search])) }}"
                            title="Clear date filter"
                            aria-label="Clear date filter"
                            class="ml-1 inline-flex h-7 w-7 items-center justify-center rounded-lg border border-slate-200 bg-white text-xs font-bold text-slate-500 transition hover:bg-slate-100 hover:text-slate-800"
                        >×</a>
                    @endif
                    <div
                        id="historyCalPopover"
                        class="hidden absolute right-0 top-[calc(100%+0.4rem)] z-40 w-72 rounded-2xl border border-slate-200 bg-white p-3.5 shadow-xl"
                    >
                        <p class="mb-2 text-xs font-semibold text-slate-900">Filter by date or range</p>
                        <div class="mb-2.5 flex flex-wrap gap-1.5">
                            @foreach (['today' => 'Today', 'week' => 'This week', 'month' => 'This month', 'year' => 'This year'] as $pKey => $pLabel)
                                <a
                                    href="/accounting/history?{{ http_build_query(array_filter(['type' => $type, 'search' => $search, 'period' => $pKey])) }}"
                                    class="rounded-lg border px-2 py-1 text-[11px] font-semibold transition {{ $period === $pKey ? 'border-blue-500 bg-blue-50 text-blue-700' : 'border-slate-200 bg-slate-50 text-slate-600 hover:bg-slate-100' }}"
                                >
                                    {{ $pLabel }}
                                </a>
                            @endforeach
                        </div>
                        <div class="grid grid-cols-2 gap-2 border-t border-slate-100 pt-2.5">
                            <div>
                                <label for="historyDateFrom" class="mb-1 block text-[10px] font-semibold uppercase tracking-wide text-slate-500">From</label>
                                <input
                                    id="historyDateFrom"
                                    type="date"
                                    value="{{ $dateFrom }}"
                                    class="h-8 w-full rounded-lg border border-slate-200 bg-white px-2 text-xs text-slate-800 outline-none focus:border-blue-500"
                                >
                            </div>
                            <div>
                                <label for="historyDateTo" class="mb-1 block text-[10px] font-semibold uppercase tracking-wide text-slate-500">To</label>
                                <input
                                    id="historyDateTo"
                                    type="date"
                                    value="{{ $dateTo }}"
                                    class="h-8 w-full rounded-lg border border-slate-200 bg-white px-2 text-xs text-slate-800 outline-none focus:border-blue-500"
                                >
                            </div>
                        </div>
                        <div class="mt-2.5 flex items-center justify-end gap-1.5">
                            <button
                                type="button"
                                id="historyCalCancel"
                                class="inline-flex h-7 items-center rounded-lg px-2.5 text-xs font-medium text-slate-500 hover:bg-slate-100"
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                id="historyCalApply"
                                class="inline-flex h-7 items-center rounded-lg bg-[#0025cc] px-3 text-xs font-semibold text-white hover:bg-blue-800"
                            >
                                Apply
                            </button>
                        </div>
                    </div>
                </div>

                <div class="relative">
                    <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400"></i>
                    <input
                        id="historySearch"
                        type="search"
                        name="search"
                        value="{{ $search }}"
                        placeholder="Search reference, related document..."
                        class="h-9 w-64 rounded-xl border border-slate-200 bg-white pl-8 pr-3 text-xs text-slate-900 outline-none focus:border-blue-500"
                    >
                </div>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[900px] text-sm">
                <thead class="bg-gray-50/70">
                    <tr class="border-b border-gray-100">
                        <th class="px-5 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">Type</th>
                        <th class="px-5 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">Reference</th>
                        <th class="px-5 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">Related</th>
                        <th class="px-5 py-3 text-right text-xs font-medium uppercase tracking-wide text-gray-500">Amount</th>
                        <th class="px-5 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">Status</th>
                        <th class="px-5 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">Updated</th>
                    </tr>
                </thead>
                <tbody id="historyTableBody" class="divide-y divide-gray-100 bg-white acc-animate">
                    @include('accounting._history-rows', ['records' => $records])
                </tbody>
            </table>
        </div>

        <div id="historyPagination">
            @if ($records->hasPages())
                <div class="acc-pagination">{{ $records->links('pagination.president') }}</div>
            @endif
        </div>
    </div>
</div>

<script>
    (function () {
        const tbody = document.getElementById('historyTableBody');
        const pagination = document.getElementById('historyPagination');
        const searchInput = document.getElementById('historySearch');
        const searchForm = document.getElementById('historySearchForm');
        const filterTabs = document.querySelectorAll('.status-filter-tab');
        let currentType = '{{ $type }}';
        const currentPeriod = '{{ $period }}';
        const currentDateFrom = '{{ $dateFrom }}';
        const currentDateTo = '{{ $dateTo }}';
        let searchTimeout = null;
        let fetching = false;

        const calWrap = document.getElementById('historyCalWrap');
        const calBtn = document.getElementById('historyCalBtn');
        const calPop = document.getElementById('historyCalPopover');
        const calCancel = document.getElementById('historyCalCancel');
        const calApply = document.getElementById('historyCalApply');
        const calFrom = document.getElementById('historyDateFrom');
        const calTo = document.getElementById('historyDateTo');

        if (calBtn && calPop) {
            calBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                calPop.classList.toggle('hidden');
            });
            document.addEventListener('click', function (e) {
                if (calWrap && !calWrap.contains(e.target)) {
                    calPop.classList.add('hidden');
                }
            });
        }
        if (calCancel && calPop) {
            calCancel.addEventListener('click', function () {
                calPop.classList.add('hidden');
            });
        }
        if (calApply) {
            calApply.addEventListener('click', function () {
                const params = new URLSearchParams(window.location.search);
                params.set('type', currentType);
                const s = searchInput ? searchInput.value.trim() : '';
                if (s) params.set('search', s); else params.delete('search');
                params.delete('period');
                params.delete('page');
                const f = (calFrom?.value || '').trim();
                const t = (calTo?.value || '').trim();
                if (f) params.set('date_from', f); else params.delete('date_from');
                if (t) params.set('date_to', t); else params.delete('date_to');
                window.location.href = '/accounting/history?' + params.toString();
            });
        }

        function updateFilterButtons(activeFilter) {
            filterTabs.forEach(tab => {
                const active = tab.getAttribute('data-filter') === activeFilter;
                tab.classList.toggle('bg-white', active);
                tab.classList.toggle('shadow-sm', active);
                tab.classList.toggle('font-semibold', active);
                tab.classList.toggle('text-slate-900', active);
                tab.classList.toggle('font-medium', !active);
                tab.classList.toggle('text-slate-500', !active);
                tab.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            if (searchForm) {
                const hidden = searchForm.querySelector('input[name="type"]');
                if (hidden) hidden.value = activeFilter;
            }
        }

        function buildUrl(page, type, search) {
            const params = new URLSearchParams();
            params.set('type', type);
            if (search) params.set('search', search);
            if (currentPeriod && currentPeriod !== 'custom') params.set('period', currentPeriod);
            if (currentDateFrom) params.set('date_from', currentDateFrom);
            if (currentDateTo) params.set('date_to', currentDateTo);
            if (page && page > 1) params.set('page', page);
            return '/accounting/history?' + params.toString();
        }

        function fetchData(page, type) {
            if (fetching) return;
            fetching = true;
            page = page || 1;
            type = type || currentType;
            const search = searchInput ? searchInput.value.trim() : '';

            if (tbody) tbody.classList.add('is-loading');

            fetch(buildUrl(page, type, search), {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            })
            .then(res => res.json())
            .then(data => {
                if (tbody) {
                    tbody.innerHTML = data.table_html;
                    tbody.classList.remove('is-loading');
                    tbody.classList.remove('acc-animate');
                    void tbody.offsetWidth;
                    tbody.classList.add('acc-animate');
                }
                if (pagination) {
                    pagination.innerHTML = data.pagination_html
                        ? '<div class="acc-pagination">' + data.pagination_html + '</div>'
                        : '';
                    if (typeof window.bindPageCarousels === 'function') window.bindPageCarousels();
                }
                if (window.lucide) lucide.createIcons();
                fetching = false;
            })
            .catch(err => {
                console.error(err);
                if (tbody) tbody.classList.remove('is-loading');
                fetching = false;
            });
        }

        function pushUrl(page, type, search) {
            window.history.replaceState({}, '', buildUrl(page, type, search));
        }

        function applyFilter(newType) {
            if (newType === currentType) return;
            currentType = newType;
            updateFilterButtons(newType);
            fetchData(1, newType);
            pushUrl(1, newType, searchInput ? searchInput.value.trim() : '');
        }

        filterTabs.forEach(tab => {
            tab.addEventListener('click', function (e) {
                e.preventDefault();
                applyFilter(this.getAttribute('data-filter'));
            });
        });

        if (searchForm) {
            searchForm.addEventListener('submit', function (e) {
                e.preventDefault();
                fetchData(1, currentType);
                pushUrl(1, currentType, searchInput ? searchInput.value.trim() : '');
            });
        }

        if (searchInput) {
            searchInput.addEventListener('input', function () {
                clearTimeout(searchTimeout);
                searchTimeout = setTimeout(() => {
                    fetchData(1, currentType);
                    pushUrl(1, currentType, searchInput.value.trim());
                }, 300);
            });
        }

        if (pagination) {
            pagination.addEventListener('click', function (e) {
                const link = e.target.closest('a[href]');
                if (!link || !link.getAttribute('href') || link.getAttribute('href') === '#') return;
                e.preventDefault();
                const url = new URL(link.href, window.location.origin);
                const page = parseInt(url.searchParams.get('page') || '1', 10);
                fetchData(page, currentType);
                pushUrl(page, currentType, searchInput ? searchInput.value.trim() : '');
            });
        }

        window.addEventListener('popstate', function () {
            const params = new URLSearchParams(window.location.search);
            const type = params.get('type') || 'all';
            const search = params.get('search') || '';
            currentType = type;
            if (searchInput) searchInput.value = search;
            updateFilterButtons(type);
            fetchData(1, type);
        });
    })();
</script>
@endsection
