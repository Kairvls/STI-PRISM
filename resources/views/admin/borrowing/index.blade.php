@extends ("layouts.maintenance-layout")

@php
    use Carbon\Carbon;
@endphp

@section ("content")

@php
    $activeView = in_array($activeView ?? 'records', ['borrowers', 'available', 'urgent'], true) && empty($showArchived)
        ? $activeView
        : 'records';
    $borrowFeeRates = \App\Support\BorrowingFees::rates();
    $canEditBorrowFees = \App\Support\RoleAccess::isAdmin();
    $overdueCount = (int) ($overdueBorrowings ?? 0);
    $borrowersTotalCount = (int) ($borrowerDirectoryStats['total'] ?? 0);
    $availableTotalCount = (int) ($availableEquipmentCount ?? 0);
    $urgentWatchedTotal = (int) ($urgentWatchedCount ?? 0);
    $isOverdueOnly = request('status') === 'Overdue' || !empty($attentionFocus);

    $hasActiveSearch = request()->filled('search');
    $hasActiveStatus = request()->filled('status');
    $hasActiveBorrower = filled($borrowerFilter ?? request('borrower'));
    $hasActiveSource = request()->filled('source');
    $hasDateFilter = filled($dateFrom ?? request('date_from')) || filled($dateTo ?? request('date_to'));
    $secondaryFilterCount = ($hasActiveBorrower ? 1 : 0)
        + ($hasActiveSource ? 1 : 0)
        + ($hasDateFilter ? 1 : 0);
    $hasAnyRecordFilter = $hasActiveSearch || $hasActiveStatus || $secondaryFilterCount > 0;
@endphp

<div class="space-y-4">
    {{-- COMPACT PAGE HEADER (matching Equipment Inventory) --}}
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex min-w-0 items-center gap-2">
            <h1 class="truncate text-lg font-semibold tracking-tight text-slate-900">
                @if (!empty($showArchived))
                    Archived Borrowing
                @elseif ($activeView === 'borrowers')
                    Borrowers List
                @elseif ($activeView === 'available')
                    Available to Borrow
                @elseif ($activeView === 'urgent')
                    Urgent &amp; Watched
                @else
                    Borrowing
                @endif
            </h1>
            <span class="inline-flex shrink-0 items-center rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600">
                @if ($activeView === 'borrowers')
                    {{ number_format($borrowersTotalCount) }} {{ \Illuminate\Support\Str::plural('borrower', $borrowersTotalCount) }}
                @elseif ($activeView === 'available')
                    {{ number_format($availableTotalCount) }} {{ \Illuminate\Support\Str::plural('item', $availableTotalCount) }}
                @elseif ($activeView === 'urgent')
                    {{ number_format($urgentWatchedTotal) }} active
                @else
                    {{ number_format($borrowings->total()) }} {{ \Illuminate\Support\Str::plural('record', $borrowings->total()) }}
                @endif
            </span>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            {{-- ... Actions dropdown (matching Equipment Inventory) --}}
            <div class="relative">
                <button
                    type="button"
                    id="borrowingToolsMenuBtn"
                    onclick="toggleBrwMenu(this, 'borrowingToolsMenu', event)"
                    aria-haspopup="menu"
                    aria-expanded="false"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 hover:text-slate-900"
                >
                    <i data-lucide="more-horizontal" class="h-4 w-4 text-slate-500"></i>
                    <span>Actions</span>
                    @if ($overdueCount > 0 && empty($showArchived))
                        <span class="inline-flex min-w-[1.15rem] items-center justify-center rounded-full bg-amber-500 px-1.5 py-0.5 text-[10px] font-bold leading-none text-white">{{ $overdueCount }}</span>
                    @endif
                    <i data-lucide="chevron-down" class="h-3.5 w-3.5 text-slate-400"></i>
                </button>

                <div
                    id="borrowingToolsMenu"
                    data-brw-menu
                    role="menu"
                    class="fixed z-[90] hidden w-60 rounded-xl border border-slate-200 bg-white p-1.5 shadow-xl shadow-slate-950/10"
                >
                    @if ($overdueCount > 0)
                        @if ($isOverdueOnly && $activeView === 'records' && empty($showArchived))
                            <a
                                href="{{ route('admin.borrowing.index') }}"
                                role="menuitem"
                                class="flex w-full items-center gap-2 rounded-lg px-2.5 py-1.5 text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-950"
                            >
                                <i data-lucide="list" class="h-3.5 w-3.5 text-slate-400"></i>
                                <span>Show all records</span>
                            </a>
                        @else
                            <a
                                href="{{ route('admin.borrowing.index', ['status' => 'Overdue']) }}"
                                role="menuitem"
                                class="flex w-full items-center justify-between gap-2 rounded-lg px-2.5 py-1.5 text-xs font-medium text-amber-800 transition hover:bg-amber-50"
                            >
                                <span class="inline-flex items-center gap-2">
                                    <i data-lucide="alert-triangle" class="h-3.5 w-3.5 text-amber-600"></i>
                                    <span>Show overdue only</span>
                                </span>
                                <span class="inline-flex min-w-[1.2rem] items-center justify-center rounded-full bg-amber-500 px-1.5 py-0.5 text-[10px] font-bold text-white">{{ $overdueCount }}</span>
                            </a>
                        @endif
                        <div class="my-1 border-t border-slate-100"></div>
                    @endif

                    @if (!empty($showArchived))
                        <a
                            href="{{ route('admin.borrowing.index') }}"
                            role="menuitem"
                            class="flex w-full items-center gap-2 rounded-lg px-2.5 py-1.5 text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-950"
                        >
                            <i data-lucide="clipboard-list" class="h-3.5 w-3.5 text-slate-400"></i>
                            <span>Show active records</span>
                        </a>
                    @else
                        <a
                            href="{{ route('admin.borrowing.index', ['archived' => 1]) }}"
                            role="menuitem"
                            class="flex w-full items-center gap-2 rounded-lg px-2.5 py-1.5 text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-950"
                        >
                            <i data-lucide="archive" class="h-3.5 w-3.5 text-slate-400"></i>
                            <span>Show archived</span>
                        </a>
                    @endif

                    @if ($activeView === 'borrowers')
                        <button
                            type="button"
                            role="menuitem"
                            onclick="closeBrwMenus(); openBorrowModal()"
                            class="flex w-full items-center gap-2 rounded-lg px-2.5 py-1.5 text-left text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-950"
                        >
                            <i data-lucide="plus" class="h-3.5 w-3.5 text-slate-400"></i>
                            <span>Borrow for event/use</span>
                        </button>
                    @else
                        <button
                            type="button"
                            role="menuitem"
                            onclick="closeBrwMenus(); openRegisterBorrowerModal()"
                            class="flex w-full items-center gap-2 rounded-lg px-2.5 py-1.5 text-left text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-950"
                        >
                            <i data-lucide="user-plus" class="h-3.5 w-3.5 text-slate-400"></i>
                            <span>Register borrower</span>
                        </button>
                    @endif

                    @if ($canEditBorrowFees)
                        <div class="my-1 border-t border-slate-100"></div>
                        <button
                            type="button"
                            role="menuitem"
                            onclick="closeBrwMenus(); openBorrowFeesModal()"
                            class="flex w-full items-center justify-between gap-2 rounded-lg px-2.5 py-1.5 text-left text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-950"
                        >
                            <span class="inline-flex items-center gap-2">
                                <i data-lucide="banknote" class="h-3.5 w-3.5 text-slate-400"></i>
                                <span>Fee settings</span>
                            </span>
                            <span class="text-[11px] font-semibold text-slate-500">₱{{ number_format($borrowFeeRates['late_fee_per_day'], 0) }}/day</span>
                        </button>
                    @endif
                </div>
            </div>

            {{-- Primary CTA --}}
            @if ($activeView === 'borrowers')
                <button
                    type="button"
                    onclick="openRegisterBorrowerModal()"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#0025cc] px-3.5 text-xs font-semibold text-white shadow-sm transition hover:bg-blue-800"
                >
                    <i data-lucide="user-plus" class="h-4 w-4"></i>
                    <span>Register borrower</span>
                </button>
            @else
                <button
                    type="button"
                    onclick="openBorrowModal()"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#0025cc] px-3.5 text-xs font-semibold text-white shadow-sm transition hover:bg-blue-800"
                >
                    <i data-lucide="plus" class="h-4 w-4"></i>
                    <span>Borrow for event/use</span>
                </button>
            @endif
        </div>
    </div>

    {{-- SEGMENTED VIEW TABS (Borrowing records | Borrowers list | Available to borrow | Urgent & Watched) --}}
    <div id="borrowing-tables" class="flex flex-wrap items-center justify-between gap-2 scroll-mt-24">
        <div class="inline-flex rounded-xl bg-slate-100 p-1" role="tablist" aria-label="Borrowing view">
            <a
                href="{{ route('admin.borrowing.index') }}"
                role="tab"
                aria-selected="{{ ($activeView === 'records' && empty($showArchived)) ? 'true' : 'false' }}"
                class="inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-medium transition {{ ($activeView === 'records' && empty($showArchived)) ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-800' }}"
            >
                <i data-lucide="clipboard-list" class="h-4 w-4"></i>
                <span>Borrowing records</span>
                <span class="rounded-full px-1.5 text-[11px] font-semibold {{ ($activeView === 'records' && empty($showArchived)) ? 'bg-slate-100 text-slate-600' : 'bg-white text-slate-500' }}">{{ number_format($totalBorrowingRecords ?? $borrowings->total()) }}</span>
            </a>

            <a
                href="{{ route('admin.borrowing.index', ['view' => 'borrowers']) }}"
                role="tab"
                aria-selected="{{ $activeView === 'borrowers' ? 'true' : 'false' }}"
                class="inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-medium transition {{ $activeView === 'borrowers' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-800' }}"
            >
                <i data-lucide="users" class="h-4 w-4"></i>
                <span>Borrowers list</span>
                <span class="rounded-full px-1.5 text-[11px] font-semibold {{ $activeView === 'borrowers' ? 'bg-slate-100 text-slate-600' : 'bg-white text-slate-500' }}">{{ number_format($borrowersTotalCount) }}</span>
            </a>

            <a
                href="{{ route('admin.borrowing.index', ['view' => 'available']) }}"
                role="tab"
                aria-selected="{{ $activeView === 'available' ? 'true' : 'false' }}"
                class="inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-medium transition {{ $activeView === 'available' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-800' }}"
            >
                <i data-lucide="package-check" class="h-4 w-4"></i>
                <span>Available to borrow</span>
                <span class="rounded-full px-1.5 text-[11px] font-semibold {{ $activeView === 'available' ? 'bg-slate-100 text-slate-600' : 'bg-white text-slate-500' }}">{{ number_format($availableTotalCount) }}</span>
            </a>

            <a
                href="{{ route('admin.borrowing.index', ['view' => 'urgent']) }}"
                role="tab"
                aria-selected="{{ $activeView === 'urgent' ? 'true' : 'false' }}"
                class="inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-medium transition {{ $activeView === 'urgent' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-800' }}"
            >
                <i data-lucide="shield-alert" class="h-4 w-4 {{ $urgentWatchedTotal > 0 ? 'text-amber-600' : '' }}"></i>
                <span>Urgent &amp; Watched</span>
                <span class="rounded-full px-1.5 text-[11px] font-semibold {{ $urgentWatchedTotal > 0 ? 'bg-amber-500 text-white' : ($activeView === 'urgent' ? 'bg-slate-100 text-slate-600' : 'bg-white text-slate-500') }}">{{ number_format($urgentWatchedTotal) }}</span>
            </a>

            @if (!empty($showArchived))
                <span
                    role="tab"
                    aria-selected="true"
                    class="inline-flex items-center gap-2 rounded-lg bg-white px-4 py-2 text-sm font-medium text-slate-900 shadow-sm"
                >
                    <i data-lucide="archive" class="h-4 w-4"></i>
                    <span>Archived</span>
                    <span class="rounded-full bg-slate-100 px-1.5 text-[11px] font-semibold text-slate-600">{{ number_format($borrowings->total()) }}</span>
                </span>
            @endif
        </div>
    </div>

    @if ($activeView === 'borrowers')
        @include('admin.borrowing.partials.borrowers-tab')
    @elseif ($activeView === 'available')
        @include('admin.borrowing.partials.available-tab')
    @elseif ($activeView === 'urgent')
        @include('admin.borrowing.partials.urgent-watched-tab')
    @else
        @include('partials.attention-focus-chip', ['focus' => $attentionFocus ?? null, 'total' => $borrowings->total()])

        @if (session('next_in_queue_borrow'))
            @php $nextQ = session('next_in_queue_borrow'); @endphp
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-emerald-200 bg-emerald-50/90 px-4 py-3 text-sm text-emerald-950 shadow-xs">
                <div class="flex items-start gap-2.5">
                    <span class="mt-0.5 inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-emerald-600 text-white">
                        <i data-lucide="list-ordered" class="h-4 w-4"></i>
                    </span>
                    <div>
                        <p class="font-semibold text-emerald-950">
                            Next in Queue Ready — {{ $nextQ['borrower_name'] ?? 'Borrower' }} ({{ $nextQ['slip_no'] ?? '' }})
                        </p>
                        <p class="mt-0.5 text-xs text-emerald-800">
                            {{ $nextQ['equipment_name'] ?? 'Equipment' }} ({{ (int) ($nextQ['qty'] ?? 1) }} unit{{ (int) ($nextQ['qty'] ?? 1) === 1 ? '' : 's' }}) · Scheduled {{ $nextQ['claim_window'] ?? '—' }}
                            @if((int) ($nextQ['total_queued'] ?? 1) > 1)
                                · {{ (int) $nextQ['total_queued'] - 1 }} more in queue
                            @endif
                        </p>
                    </div>
                </div>
                <a
                    href="{{ route('admin.borrowing.index', ['search' => $nextQ['slip_no'] ?? '']) }}"
                    class="inline-flex h-8 items-center gap-1.5 rounded-lg bg-emerald-700 px-3 text-xs font-semibold text-white transition hover:bg-emerald-800"
                >
                    <span>Review Queue #1</span>
                    <i data-lucide="arrow-right" class="h-3.5 w-3.5"></i>
                </a>
            </div>
        @endif

        {{-- BORROWING RECORDS TABLE (matching Equipment Inventory compact table style) --}}
        <section class="rounded-2xl border border-slate-200 bg-white">
            {{-- CONSOLIDATED FILTER BAR + COLLAPSIBLE SECONDARY PANEL --}}
            <div class="rounded-t-2xl border-b border-slate-200 bg-white px-4 py-2.5">
                <form
                    id="borrowingFilterForm"
                    method="GET"
                    action="{{ route('admin.borrowing.index') }}"
                    class="space-y-2"
                >
                    @if (!empty($showArchived))
                        <input type="hidden" name="archived" value="1">
                    @endif

                    <div class="flex flex-wrap items-center gap-2 lg:flex-nowrap">
                        {{-- Search --}}
                        <div class="relative min-w-[200px] flex-1">
                            <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400"></i>
                            <input
                                type="search"
                                name="search"
                                value="{{ request('search') }}"
                                placeholder="Search slip no., event, equipment, or borrower…"
                                class="h-9 w-full rounded-lg border border-slate-200 bg-slate-50/70 pl-9 pr-3 text-xs text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-slate-400 focus:bg-white focus:ring-2 focus:ring-slate-100"
                            >
                        </div>

                        {{-- Primary Filter: Status (auto-submits) --}}
                        <div class="relative w-full sm:w-44 lg:shrink-0">
                            <i data-lucide="list-filter" class="pointer-events-none absolute left-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400"></i>
                            <select
                                name="status"
                                aria-label="Filter by status"
                                onchange="this.form.submit()"
                                class="h-9 w-full appearance-none rounded-lg border border-slate-200 bg-white pl-8 pr-8 text-xs font-medium text-slate-700 outline-none transition focus:border-slate-400 focus:ring-2 focus:ring-slate-100"
                            >
                                <option value="">All Status</option>
                                <option value="Pending" @selected(request('status') === 'Pending')>Pending</option>
                                <option value="Ready for Pickup" @selected(request('status') === 'Ready for Pickup')>Ready for Pickup</option>
                                <option value="Borrowed" @selected(request('status') === 'Borrowed')>Borrowed</option>
                                <option value="Returned" @selected(request('status') === 'Returned')>Returned</option>
                                <option value="Overdue" @selected($isOverdueOnly)>Overdue</option>
                                <option value="Denied" @selected(request('status') === 'Denied')>Denied</option>
                                <option value="Cancelled" @selected(request('status') === 'Cancelled')>Cancelled</option>
                            </select>
                            <i data-lucide="chevron-down" class="pointer-events-none absolute right-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400"></i>
                        </div>

                        {{-- Secondary Filters Toggle --}}
                        <button
                            type="button"
                            id="brwSecondaryFiltersBtn"
                            onclick="toggleBrwSecondaryFilters()"
                            aria-expanded="false"
                            aria-controls="brwSecondaryFiltersPanel"
                            class="inline-flex h-9 shrink-0 items-center gap-1.5 rounded-lg border px-3 text-xs font-semibold transition {{ $secondaryFilterCount > 0 ? 'border-blue-200 bg-blue-50/70 text-[#0025cc] hover:bg-blue-50' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50' }}"
                        >
                            <i data-lucide="sliders-horizontal" class="h-3.5 w-3.5"></i>
                            <span>Filters</span>
                            @if ($secondaryFilterCount > 0)
                                <span class="inline-flex h-4 min-w-[1rem] items-center justify-center rounded-full bg-[#0025cc] px-1 text-[10px] font-bold leading-none text-white">{{ $secondaryFilterCount }}</span>
                            @endif
                        </button>

                        @if ($hasAnyRecordFilter)
                            <a
                                href="{{ !empty($showArchived) ? route('admin.borrowing.index', ['archived' => 1]) : route('admin.borrowing.index') }}"
                                class="inline-flex h-9 shrink-0 items-center gap-1 rounded-lg border border-slate-200 bg-white px-3 text-xs font-medium text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
                            >
                                <i data-lucide="x" class="h-3.5 w-3.5"></i>
                                <span>Clear</span>
                            </a>
                        @endif
                    </div>

                    {{-- Collapsible Secondary Filters Panel --}}
                    <div
                        id="brwSecondaryFiltersPanel"
                        class="hidden rounded-lg border border-slate-200 bg-slate-50/80 p-3"
                    >
                        <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-4">
                            <div>
                                <label for="brwFilterBorrower" class="mb-1 block text-[10px] font-semibold uppercase tracking-wide text-slate-500">Borrower</label>
                                <div class="relative">
                                    <select
                                        id="brwFilterBorrower"
                                        name="borrower"
                                        data-searchable="1"
                                        data-search-placeholder="Search borrower…"
                                        class="h-9 w-full appearance-none rounded-lg border border-slate-200 bg-white pl-2.5 pr-8 text-xs text-slate-700 outline-none transition focus:border-slate-400 focus:ring-2 focus:ring-slate-100"
                                    >
                                        <option value="">All borrowers</option>
                                        @foreach (($borrowers ?? collect()) as $borrowerName)
                                            <option value="{{ $borrowerName }}" @selected(($borrowerFilter ?? request('borrower')) === $borrowerName)>
                                                {{ $borrowerName }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <i data-lucide="chevron-down" class="pointer-events-none absolute right-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400"></i>
                                </div>
                            </div>

                            @if (\Illuminate\Support\Facades\Schema::hasColumn('borrowing_records_table', 'borrowing_source'))
                                <div>
                                    <label for="brwFilterSource" class="mb-1 block text-[10px] font-semibold uppercase tracking-wide text-slate-500">Source</label>
                                    <div class="relative">
                                        <select
                                            id="brwFilterSource"
                                            name="source"
                                            class="h-9 w-full appearance-none rounded-lg border border-slate-200 bg-white pl-2.5 pr-8 text-xs text-slate-700 outline-none transition focus:border-slate-400 focus:ring-2 focus:ring-slate-100"
                                        >
                                            <option value="">All sources</option>
                                            <option value="online" @selected(request('source') === 'online')>Online requests</option>
                                            <option value="admin" @selected(request('source') === 'admin')>Desk / admin</option>
                                        </select>
                                        <i data-lucide="chevron-down" class="pointer-events-none absolute right-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400"></i>
                                    </div>
                                </div>
                            @endif

                            <div>
                                <label for="brwFilterDateFrom" class="mb-1 block text-[10px] font-semibold uppercase tracking-wide text-slate-500">Borrow date from</label>
                                <input
                                    id="brwFilterDateFrom"
                                    type="date"
                                    name="date_from"
                                    value="{{ $dateFrom ?? request('date_from', '') }}"
                                    class="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-xs text-slate-700 outline-none focus:border-slate-400 focus:ring-2 focus:ring-slate-100"
                                >
                            </div>

                            <div>
                                <label for="brwFilterDateTo" class="mb-1 block text-[10px] font-semibold uppercase tracking-wide text-slate-500">Borrow date to</label>
                                <input
                                    id="brwFilterDateTo"
                                    type="date"
                                    name="date_to"
                                    value="{{ $dateTo ?? request('date_to', '') }}"
                                    class="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-xs text-slate-700 outline-none focus:border-slate-400 focus:ring-2 focus:ring-slate-100"
                                >
                            </div>
                        </div>

                        <div class="mt-3 flex items-center justify-end gap-2 border-t border-slate-200/70 pt-2.5">
                            <a
                                href="{{ !empty($showArchived) ? route('admin.borrowing.index', ['archived' => 1]) : route('admin.borrowing.index') }}"
                                class="inline-flex h-8 items-center rounded-lg px-3 text-xs font-semibold text-slate-600 transition hover:bg-slate-200/60"
                            >
                                Reset
                            </a>
                            <button
                                type="submit"
                                class="inline-flex h-8 items-center gap-1.5 rounded-lg bg-[#0025cc] px-3.5 text-xs font-semibold text-white transition hover:bg-blue-800"
                            >
                                <i data-lucide="filter" class="h-3.5 w-3.5"></i>
                                Apply filters
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            {{-- TABLE --}}
            <div class="overflow-x-auto lg:overflow-visible">
                <table class="w-full text-left">
                    <thead class="border-b border-slate-200 bg-slate-50/70">
                        <tr class="text-[11px] font-semibold uppercase tracking-[0.06em] text-slate-500">
                            <th class="px-4 py-2.5">Equipment</th>
                            <th class="px-3.5 py-2.5">Borrower</th>
                            <th class="px-3.5 py-2.5">Schedule</th>
                            <th class="px-3.5 py-2.5">Fines</th>
                            <th class="px-3.5 py-2.5">Status</th>
                            <th class="w-[108px] px-3.5 py-2.5 text-left">Actions</th>
                        </tr>
                    </thead>



                    {{-- ================================================= --}}
                    {{-- TABLE BODY --}}
                    {{-- ================================================= --}}

                    <tbody class="divide-y divide-slate-100">

                        @php
                            $renderedBorrowSlips = [];
                            $availByPool = [];
                            foreach (($borrowableEquipmentJson ?? collect()) as $catItem) {
                                $pKey = mb_strtolower(trim((string) ($catItem['name'] ?? ''))).'|'.((int) ($catItem['roomId'] ?? 0));
                                $availByPool[$pKey] = ($availByPool[$pKey] ?? 0) + max(0, (int) ($catItem['available'] ?? 0));
                            }
                        @endphp

                        @forelse ($borrowings as $record)

                            @php
                                $slipItems = collect($record->slip_items ?? [$record])->values();
                                $slipNo = trim((string) ($record->borrowing_transaction_no ?? ''));
                                $collapseSlip = $slipNo !== ''
                                    && $slipItems->count() > 1
                                    && empty($slipFilter)
                                    && ! request()->filled('record');
                                $isMultiSlip = $slipNo !== '' && $slipItems->count() > 1;

                                // One visual row per multi-item slip (siblings on this page are skipped).
                                if ($collapseSlip && isset($renderedBorrowSlips[$slipNo])) {
                                    continue;
                                }
                                if ($collapseSlip) {
                                    $renderedBorrowSlips[$slipNo] = true;
                                    // Prefer the earliest line on the slip as the primary display row.
                                    $record = $slipItems->first() ?? $record;
                                } elseif (! $collapseSlip && $isMultiSlip) {
                                    // Expanded slip/record view: tooltip still lists siblings, primary is this row.
                                    $slipItems = collect([$record])->concat(
                                        $slipItems->reject(fn ($item) => (int) $item->borrowing_record_id === (int) $record->borrowing_record_id)
                                    )->values();
                                }

                                $statuses = $slipItems->pluck('borrowing_status')->filter()->values();
                                if ($statuses->contains('Pending')) {
                                    $borrowingStatus = 'Pending';
                                } elseif ($statuses->contains('Overdue')) {
                                    $borrowingStatus = 'Overdue';
                                } elseif ($statuses->contains('Borrowed')) {
                                    $borrowingStatus = 'Borrowed';
                                } elseif ($statuses->contains('Ready for Pickup')) {
                                    $borrowingStatus = 'Ready for Pickup';
                                } elseif ($statuses->contains('Denied')) {
                                    $borrowingStatus = 'Denied';
                                } elseif ($statuses->contains('Cancelled')) {
                                    $borrowingStatus = 'Cancelled';
                                } elseif ($statuses->contains('Returned')) {
                                    $borrowingStatus = 'Returned';
                                } else {
                                    $borrowingStatus = $record->borrowing_status ?? 'Unknown';
                                }

                                $statusClass = match ($borrowingStatus) {
                                    "Pending" => "bg-amber-50 text-amber-800",
                                    "Ready for Pickup" => "bg-indigo-50 text-indigo-700",
                                    "Borrowed" => "bg-sky-50 text-sky-700",
                                    "Returned" => "bg-emerald-50 text-emerald-700",
                                    "Overdue" => "bg-rose-50 text-rose-700",
                                    "Denied" => "bg-slate-200 text-slate-700",
                                    "Cancelled" => "bg-slate-100 text-slate-600",
                                    default => "bg-slate-100 text-slate-600",
                                };

                                $openSlipItem = $slipItems->first(fn ($item) => in_array($item->borrowing_status, ['Borrowed', 'Overdue'], true));
                                $allReturned = $slipItems->every(fn ($item) => ($item->borrowing_status ?? '') === 'Returned');
                                $allPending = $slipItems->isNotEmpty()
                                    && $slipItems->every(fn ($item) => ($item->borrowing_status ?? '') === 'Pending');
                                $allReadyForPickup = $slipItems->isNotEmpty()
                                    && $slipItems->every(fn ($item) => ($item->borrowing_status ?? '') === 'Ready for Pickup');
                                $canDecidePending = $allPending
                                    && $slipNo !== ''
                                    && ($record->borrowing_source ?? $slipItems->first()->borrowing_source ?? '') === 'online';
                                $canReleaseReady = $allReadyForPickup && $slipNo !== '';
                                $anyReturnedDate = $slipItems
                                    ->map(fn ($item) => $item->borrowing_actual_return_date ?? null)
                                    ->filter()
                                    ->sort()
                                    ->last();
                            @endphp



                            <tr
                                class="group transition-colors
                                    hover:bg-slate-50/70"
                            >

                                {{-- ===================================== --}}
                                {{-- EQUIPMENT (slip under name) --}}
                                {{-- ===================================== --}}

                                <td class="px-4 py-3">
                                    @include('admin.borrowing.partials.slip-equipment-popover', [
                                        'items' => $slipItems,
                                    ])
                                </td>



                                {{-- ===================================== --}}
                                {{-- BORROWER --}}
                                {{-- ===================================== --}}

                                <td class="px-3.5 py-3">
                                    @php
                                        $borrowerName = trim((string) ($record->borrowing_borrower_name ?? ''));
                                        $borrowerCaution = ($borrowerCautions ?? [])[$borrowerName] ?? null;
                                        $borrowerOverdue = (int) ($borrowerCaution['overdue'] ?? 0);
                                        $borrowerOpen = (int) ($borrowerCaution['open'] ?? 0);
                                        $borrowerDept = trim((string) ($record->borrowing_borrower_department ?? ''));
                                        $isOnlineBorrow = ($record->borrowing_source ?? 'admin') === 'online'
                                            || $slipItems->contains(fn ($item) => ($item->borrowing_source ?? '') === 'online');
                                    @endphp

                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span
                                                class="max-w-[155px] truncate text-[13px] font-medium text-slate-700"
                                                title="{{ $borrowerName !== '' ? $borrowerName : '' }}"
                                            >
                                                {{ $borrowerName !== '' ? $borrowerName : '—' }}
                                            </span>
                                            @if ($isOnlineBorrow)
                                                <span
                                                    class="inline-flex shrink-0 items-center rounded-md bg-indigo-50 px-1.5 py-0.5 text-[10px] font-semibold text-indigo-700 ring-1 ring-indigo-100"
                                                    title="Submitted online from the landing page"
                                                    data-pur-tip-title="Online borrow"
                                                    data-pur-tip="Teacher submitted this borrow online. Confirm physical release with Property."
                                                    data-pur-tip-accent="#4338ca"
                                                >
                                                    Online
                                                </span>
                                            @endif
                                            @if ($borrowerOverdue > 0)
                                                <span
                                                    class="inline-flex shrink-0 items-center gap-0.5 rounded-md bg-rose-50 px-1.5 py-0.5 text-[10px] font-semibold text-rose-700 ring-1 ring-rose-100"
                                                    title="{{ $borrowerOverdue }} overdue · {{ $borrowerOpen }} still out. Do not lend more until returns are cleared."
                                                    data-pur-tip-title="Borrower caution"
                                                    data-pur-tip="{{ $borrowerOverdue }} overdue {{ \Illuminate\Support\Str::plural('item', $borrowerOverdue) }} · {{ $borrowerOpen }} still out. Clear returns before lending more."
                                                    data-pur-tip-accent="#be123c"
                                                >
                                                    <i data-lucide="alert-triangle" class="h-3 w-3"></i>
                                                    Caution
                                                </span>
                                            @endif
                                            @php
                                                $rowBlockEntry = ($activeBlockLookup['by_name'][mb_strtolower(trim((string) ($record->borrowing_borrower_name ?? '')))] ?? null);
                                                $rowIsWatched = !empty($record->borrowing_is_watched) || $slipItems->contains(fn ($s) => !empty($s->borrowing_is_watched));
                                            @endphp
                                            @if ($rowBlockEntry)
                                                <span
                                                    class="inline-flex items-center gap-1 rounded-md bg-rose-600 px-1.5 py-0.5 text-[10px] font-semibold text-white"
                                                    title="Restricted: {{ $rowBlockEntry->block_reason }}"
                                                >
                                                    <i data-lucide="ban" class="h-2.5 w-2.5"></i>
                                                    Restricted
                                                </span>
                                            @endif
                                            @if ($rowIsWatched)
                                                <span
                                                    class="inline-flex items-center gap-1 rounded-md bg-amber-100 px-1.5 py-0.5 text-[10px] font-semibold text-amber-900 ring-1 ring-amber-300/80"
                                                    title="Borrowed under an approved urgent override pass — watch closely for on-time return."
                                                >
                                                    <i data-lucide="eye" class="h-2.5 w-2.5"></i>
                                                    Watched
                                                </span>
                                            @endif
                                        </div>
                                        @if ($borrowerDept !== '')
                                            <p class="mt-0.5 max-w-[170px] truncate text-[11px] text-slate-400" title="{{ $borrowerDept }}">{{ $borrowerDept }}</p>
                                        @endif
                                    </div>

                                </td>



                                {{-- ===================================== --}}
                                {{-- SCHEDULE (Borrow → Expected Return) --}}
                                {{-- ===================================== --}}

                                <td class="px-3.5 py-3">
                                    @php
                                        $borrowDt = $record->borrowing_date ? Carbon::parse($record->borrowing_date) : null;
                                        $expectedDt = $record->borrowing_expected_return_date ? Carbon::parse($record->borrowing_expected_return_date) : null;
                                        $hasBorrowTime = $borrowDt && $borrowDt->format('H:i') !== '00:00';
                                        $hasExpectedTime = $expectedDt && $expectedDt->format('H:i') !== '00:00';
                                    @endphp

                                    @if ($borrowDt && $expectedDt)
                                        @php
                                            $sameYear = $borrowDt->year === $expectedDt->year;
                                            $rangeLabel = $sameYear
                                                ? $borrowDt->format('M d') . ' → ' . $expectedDt->format('M d, Y')
                                                : $borrowDt->format('M d, Y') . ' → ' . $expectedDt->format('M d, Y');
                                        @endphp
                                        <p class="whitespace-nowrap text-[13px] font-medium text-slate-700">{{ $rangeLabel }}</p>
                                        @if ($hasBorrowTime || $hasExpectedTime)
                                            <p class="mt-0.5 whitespace-nowrap text-[11px] text-slate-400">
                                                {{ $borrowDt->format('g:i A') }} → {{ $expectedDt->format('g:i A') }}
                                            </p>
                                        @endif
                                    @elseif ($borrowDt)
                                        <p class="whitespace-nowrap text-[13px] font-medium text-slate-700">{{ $borrowDt->format('M d, Y') }}</p>
                                        <p class="mt-0.5 whitespace-nowrap text-[11px] text-slate-400">
                                            {{ $hasBorrowTime ? $borrowDt->format('g:i A') : 'No due date' }}
                                        </p>
                                    @else
                                        <span class="text-[13px] text-slate-400">—</span>
                                    @endif
                                </td>



                                {{-- ===================================== --}}
                                {{-- FINES --}}
                                {{-- ===================================== --}}

                                <td class="whitespace-nowrap px-3.5 py-3">
                                    @php
                                        $lateFeeRate = (float) ($borrowFeeRates['late_fee_per_day'] ?? 0);
                                        $recordedFineCol = 0.0;
                                        $accruedFineCol = 0.0;
                                        $hasOverdueOpenCol = false;
                                        $hasUnpaidFineCol = false;
                                        $hasPaidFineCol = false;
                                        $hasWaivedFineCol = false;

                                        foreach ($slipItems as $fItem) {
                                            $fStatus = (string) ($fItem->borrowing_status ?? '');
                                            if ($fStatus === 'Returned') {
                                                $lineFine = round((float) ($fItem->borrowing_late_fee ?? 0) + (float) ($fItem->borrowing_damage_fee ?? 0), 2);
                                                if ($lineFine > 0) {
                                                    $recordedFineCol = round($recordedFineCol + $lineFine, 2);
                                                    $fFeeSt = strtolower(trim((string) ($fItem->borrowing_fee_status ?? '')));
                                                    if ($fFeeSt === 'paid') {
                                                        $hasPaidFineCol = true;
                                                    } elseif ($fFeeSt === 'waived') {
                                                        $hasWaivedFineCol = true;
                                                    } else {
                                                        $hasUnpaidFineCol = true;
                                                    }
                                                }
                                            } elseif (in_array($fStatus, ['Borrowed', 'Overdue'], true) && ! empty($fItem->borrowing_expected_return_date)) {
                                                $fDue = Carbon::parse($fItem->borrowing_expected_return_date)->startOfDay();
                                                if ($fDue->lt(today())) {
                                                    $hasOverdueOpenCol = true;
                                                    $fLateDays = (int) $fDue->diffInDays(today());
                                                    $accruedFineCol = round($accruedFineCol + ($fLateDays * $lateFeeRate), 2);
                                                }
                                            }
                                        }

                                        $fineColAmount = round($recordedFineCol + $accruedFineCol, 2);
                                        $fineColAmountClass = 'text-slate-400';
                                        $fineColNote = null;
                                        $fineColNoteClass = 'text-slate-400';

                                        if ($accruedFineCol > 0 && $recordedFineCol > 0) {
                                            $fineColAmountClass = 'font-semibold text-rose-700';
                                            $fineColNote = 'Accrued + Recorded';
                                            $fineColNoteClass = 'text-rose-600';
                                        } elseif ($accruedFineCol > 0) {
                                            $fineColAmountClass = 'font-semibold text-rose-700';
                                            $fineColNote = 'Accrued · ₱'.number_format($lateFeeRate, 2).'/day';
                                            $fineColNoteClass = 'text-rose-600';
                                        } elseif ($recordedFineCol > 0) {
                                            if ($hasUnpaidFineCol) {
                                                $fineColAmountClass = 'font-semibold text-rose-700';
                                                $fineColNote = 'Unpaid';
                                                $fineColNoteClass = 'font-semibold text-rose-700';
                                            } elseif ($hasPaidFineCol) {
                                                $fineColAmountClass = 'font-semibold text-slate-800';
                                                $fineColNote = 'Paid';
                                                $fineColNoteClass = 'font-medium text-emerald-700';
                                            } elseif ($hasWaivedFineCol) {
                                                $fineColAmountClass = 'font-semibold text-slate-500';
                                                $fineColNote = 'Waived';
                                                $fineColNoteClass = 'font-medium text-slate-500';
                                            }
                                        } elseif ($hasOverdueOpenCol && $lateFeeRate <= 0) {
                                            $fineColNote = 'No rate set';
                                        }
                                    @endphp

                                    <p class="text-[13px] tabular-nums {{ $fineColAmountClass }}">₱{{ number_format($fineColAmount, 2) }}</p>
                                    @if ($fineColNote)
                                        <p class="mt-0.5 text-[11px] {{ $fineColNoteClass }}">{{ $fineColNote }}</p>
                                    @endif
                                </td>



                                {{-- ===================================== --}}
                                {{-- STATUS & RETURN SUMMARY --}}
                                {{-- ===================================== --}}

                                <td class="px-3.5 py-3">
                                    @php
                                        $condCounts = [
                                            'Good' => 0,
                                            'Damaged' => 0,
                                            'Missing' => 0,
                                        ];
                                        $damagedTags = [];
                                        $missingTags = [];
                                        $totalSlipFine = 0.0;
                                        $returnedDestRoom = null;
                                        foreach ($slipItems as $sItem) {
                                            if (($sItem->borrowing_status ?? '') === 'Returned') {
                                                $c = (string) ($sItem->borrowing_return_condition ?? 'Good');
                                                $q = max(1, (int) ($sItem->borrowing_quantity ?? 1));
                                                $tagLabel = trim((string) ($sItem->equipment_asset_tag ?? '')) ?: trim((string) ($sItem->equipment_name ?? 'Unit'));
                                                if (isset($condCounts[$c])) {
                                                    $condCounts[$c] += $q;
                                                } else {
                                                    $condCounts['Good'] += $q;
                                                }
                                                if ($c === 'Damaged') {
                                                    $damagedTags[] = $tagLabel;
                                                } elseif ($c === 'Missing') {
                                                    $missingTags[] = $tagLabel;
                                                }
                                                $totalSlipFine += (float) ($sItem->borrowing_damage_fee ?? 0) + (float) ($sItem->borrowing_late_fee ?? 0);
                                                if (! $returnedDestRoom && filled($sItem->returned_to_room_name ?? null)) {
                                                    $returnedDestRoom = (string) $sItem->returned_to_room_name;
                                                }
                                            }
                                        }
                                        $damagedTags = array_values(array_unique($damagedTags));
                                        $missingTags = array_values(array_unique($missingTags));
                                        $daysLate = ($borrowingStatus === 'Overdue' && $record->borrowing_expected_return_date)
                                            ? (int) Carbon::parse($record->borrowing_expected_return_date)->startOfDay()->diffInDays(today())
                                            : null;
                                    @endphp

                                    <div class="space-y-1">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="inline-flex items-center rounded-md px-2 py-0.5 text-[11px] font-semibold {{ $statusClass }}">
                                                {{ $borrowingStatus }}
                                            </span>
                                            @if ($borrowingStatus === 'Pending')
                                                @php
                                                    $qLookupKey = $slipNo !== '' ? $slipNo : ('#'.(int) $record->borrowing_record_id);
                                                    $qMeta = ($pendingQueueMeta ?? [])[$qLookupKey] ?? null;
                                                @endphp
                                                @if ($qMeta)
                                                    <span class="inline-flex items-center rounded-md px-1.5 py-0.5 text-[10px] font-semibold {{ (int) ($qMeta['position'] ?? 1) === 1 ? 'bg-indigo-50 text-indigo-700 ring-1 ring-indigo-200/80' : 'bg-slate-100 text-slate-600 ring-1 ring-slate-200' }}">
                                                        Queue #{{ (int) ($qMeta['position'] ?? 1) }}{{ (int) ($qMeta['position'] ?? 1) === 1 ? ' · Next up' : '' }}
                                                    </span>
                                                    @if (! empty($qMeta['waiting_for_return']))
                                                        <span class="inline-flex items-center rounded-md bg-amber-50 px-1.5 py-0.5 text-[10px] font-medium text-amber-800 ring-1 ring-amber-200/80">
                                                            Waiting for return{{ ! empty($qMeta['expected_return_label']) ? (' · Due '.$qMeta['expected_return_label']) : '' }}
                                                        </span>
                                                    @endif
                                                @endif
                                            @endif
                                            @if ($daysLate !== null && $daysLate > 0)
                                                <span class="whitespace-nowrap text-[11px] font-semibold text-rose-600">
                                                    {{ $daysLate }}d late
                                                </span>
                                            @endif
                                        </div>

                                        @if ($allReturned && $anyReturnedDate)
                                            @php $actualDt = Carbon::parse($anyReturnedDate); @endphp
                                            <div class="flex flex-wrap items-center gap-1">
                                                <span class="whitespace-nowrap text-[11px] text-slate-500">{{ $actualDt->format("M d, Y") }}</span>
                                                @if ($condCounts['Good'] > 0)
                                                    <span class="inline-flex rounded-md bg-emerald-50 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-700 ring-1 ring-emerald-200/70">
                                                        Good{{ $condCounts['Good'] > 1 ? ' ×'.$condCounts['Good'] : '' }}
                                                    </span>
                                                @endif
                                                @if ($condCounts['Damaged'] > 0)
                                                    <span
                                                        class="inline-flex rounded-md bg-amber-50 px-1.5 py-0.5 text-[10px] font-semibold text-amber-800 ring-1 ring-amber-200/70"
                                                        title="Damaged: {{ implode(', ', $damagedTags) }}"
                                                    >
                                                        Damaged{{ $condCounts['Damaged'] > 1 ? ' ×'.$condCounts['Damaged'] : '' }}
                                                    </span>
                                                @endif
                                                @if ($condCounts['Missing'] > 0)
                                                    <span
                                                        class="inline-flex rounded-md bg-rose-50 px-1.5 py-0.5 text-[10px] font-semibold text-rose-700 ring-1 ring-rose-200/70"
                                                        title="Missing: {{ implode(', ', $missingTags) }}"
                                                    >
                                                        Missing{{ $condCounts['Missing'] > 1 ? ' ×'.$condCounts['Missing'] : '' }}
                                                    </span>
                                                @endif
                                                @if ($totalSlipFine > 0)
                                                    @php
                                                        $feeLines = $slipItems->filter(fn ($i) => ((float) ($i->borrowing_late_fee ?? 0) + (float) ($i->borrowing_damage_fee ?? 0)) > 0);
                                                        $unpaidFeeRow = $feeLines->first(fn ($i) => empty($i->borrowing_fee_status) || $i->borrowing_fee_status === 'Unpaid');
                                                        $paidFeeRow = $feeLines->first(fn ($i) => ($i->borrowing_fee_status ?? '') === 'Paid');
                                                        $waivedFeeRow = $feeLines->first(fn ($i) => ($i->borrowing_fee_status ?? '') === 'Waived');
                                                        $feeRow = $unpaidFeeRow ?: ($paidFeeRow ?: ($waivedFeeRow ?: $record));
                                                        $feeStatus = $unpaidFeeRow ? 'Unpaid' : (string) ($feeRow->borrowing_fee_status ?? 'Unpaid');
                                                        $feeOrNo = trim((string) ($feeRow->borrowing_fee_or_number ?? ''));
                                                    @endphp
                                                    @if ($feeStatus === 'Paid')
                                                        <span class="inline-flex items-center gap-1 rounded-md bg-emerald-50 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-emerald-700 ring-1 ring-emerald-200/80" title="Settled under OR# {{ $feeOrNo }}">
                                                            Paid · {{ $feeOrNo !== '' ? 'OR# '.$feeOrNo : '₱'.number_format($totalSlipFine, 2) }}
                                                        </span>
                                                    @elseif ($feeStatus === 'Waived')
                                                        <span class="inline-flex rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-600 ring-1 ring-slate-200">
                                                            Fee Waived
                                                        </span>
                                                    @else
                                                        <button
                                                            type="button"
                                                            onclick="openSettleFeeModal({{ (int) $record->borrowing_record_id }}, @js($slipNo ?: ('#'.$record->borrowing_record_id)), @js($borrowerName), {{ json_encode(round((float) $totalSlipFine, 2)) }})"
                                                            class="inline-flex items-center gap-1 rounded-md bg-rose-50 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-rose-700 ring-1 ring-rose-200/80 transition hover:bg-rose-100 cursor-pointer"
                                                            title="Click to record Cashier OR# payment or waive fine"
                                                        >
                                                            Fine ₱{{ number_format($totalSlipFine, 2) }} · Unpaid
                                                        </button>
                                                    @endif
                                                @endif
                                            </div>
                                            @if ($isMultiSlip && ($damagedTags !== [] || $missingTags !== []))
                                                <div class="space-y-0.5 pt-0.5">
                                                    @if ($damagedTags !== [])
                                                        <p class="max-w-[230px] truncate font-mono text-[10px] font-medium text-amber-800" title="Damaged: {{ implode(', ', $damagedTags) }}">
                                                            Damaged: {{ implode(', ', $damagedTags) }}
                                                        </p>
                                                    @endif
                                                    @if ($missingTags !== [])
                                                        <p class="max-w-[230px] truncate font-mono text-[10px] font-medium text-rose-700" title="Missing: {{ implode(', ', $missingTags) }}">
                                                            Missing: {{ implode(', ', $missingTags) }}
                                                        </p>
                                                    @endif
                                                </div>
                                            @endif
                                            @if ($returnedDestRoom)
                                                <p class="max-w-[175px] truncate text-[11px] text-slate-400" title="Returned to {{ $returnedDestRoom }}">→ {{ $returnedDestRoom }}</p>
                                            @endif
                                        @elseif ($isMultiSlip && ! $allReturned && $anyReturnedDate)
                                            <div class="flex flex-wrap items-center gap-1">
                                                <span class="whitespace-nowrap text-[11px] font-medium text-amber-700">Partial return</span>
                                                @if ($condCounts['Good'] > 0)
                                                    <span class="inline-flex rounded-md bg-emerald-50 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-700 ring-1 ring-emerald-200/70">Good ×{{ $condCounts['Good'] }}</span>
                                                @endif
                                                @if ($condCounts['Damaged'] > 0)
                                                    <span class="inline-flex rounded-md bg-amber-50 px-1.5 py-0.5 text-[10px] font-semibold text-amber-800 ring-1 ring-amber-200/70" title="Damaged: {{ implode(', ', $damagedTags) }}">Damaged ×{{ $condCounts['Damaged'] }}</span>
                                                @endif
                                                @if ($condCounts['Missing'] > 0)
                                                    <span class="inline-flex rounded-md bg-rose-50 px-1.5 py-0.5 text-[10px] font-semibold text-rose-700 ring-1 ring-rose-200/70" title="Missing: {{ implode(', ', $missingTags) }}">Missing ×{{ $condCounts['Missing'] }}</span>
                                                @endif
                                                @if ($totalSlipFine > 0)
                                                    @php
                                                        $feeLinesP = $slipItems->filter(fn ($i) => ((float) ($i->borrowing_late_fee ?? 0) + (float) ($i->borrowing_damage_fee ?? 0)) > 0);
                                                        $unpaidFeeRowP = $feeLinesP->first(fn ($i) => empty($i->borrowing_fee_status) || $i->borrowing_fee_status === 'Unpaid');
                                                        $paidFeeRowP = $feeLinesP->first(fn ($i) => ($i->borrowing_fee_status ?? '') === 'Paid');
                                                        $waivedFeeRowP = $feeLinesP->first(fn ($i) => ($i->borrowing_fee_status ?? '') === 'Waived');
                                                        $feeRowP = $unpaidFeeRowP ?: ($paidFeeRowP ?: ($waivedFeeRowP ?: $record));
                                                        $feeStatusP = $unpaidFeeRowP ? 'Unpaid' : (string) ($feeRowP->borrowing_fee_status ?? 'Unpaid');
                                                        $feeOrNoP = trim((string) ($feeRowP->borrowing_fee_or_number ?? ''));
                                                    @endphp
                                                    @if ($feeStatusP === 'Paid')
                                                        <span class="inline-flex rounded-md bg-emerald-50 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-emerald-700 ring-1 ring-emerald-200/80">Paid · {{ $feeOrNoP !== '' ? 'OR# '.$feeOrNoP : '₱'.number_format($totalSlipFine, 2) }}</span>
                                                    @elseif ($feeStatusP === 'Waived')
                                                        <span class="inline-flex rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-600 ring-1 ring-slate-200">Fee Waived</span>
                                                    @else
                                                        <button
                                                            type="button"
                                                            onclick="openSettleFeeModal({{ (int) $record->borrowing_record_id }}, @js($slipNo ?: ('#'.$record->borrowing_record_id)), @js($borrowerName), {{ json_encode(round((float) $totalSlipFine, 2)) }})"
                                                            class="inline-flex rounded-md bg-rose-50 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-rose-700 ring-1 ring-rose-200/80 hover:bg-rose-100 cursor-pointer"
                                                        >Fine ₱{{ number_format($totalSlipFine, 2) }} · Unpaid</button>
                                                    @endif
                                                @endif
                                            </div>
                                            @if ($damagedTags !== [] || $missingTags !== [])
                                                <div class="space-y-0.5 pt-0.5">
                                                    @if ($damagedTags !== [])
                                                        <p class="max-w-[230px] truncate font-mono text-[10px] font-medium text-amber-800" title="Damaged: {{ implode(', ', $damagedTags) }}">
                                                            Damaged: {{ implode(', ', $damagedTags) }}
                                                        </p>
                                                    @endif
                                                    @if ($missingTags !== [])
                                                        <p class="max-w-[230px] truncate font-mono text-[10px] font-medium text-rose-700" title="Missing: {{ implode(', ', $missingTags) }}">
                                                            Missing: {{ implode(', ', $missingTags) }}
                                                        </p>
                                                    @endif
                                                </div>
                                            @endif
                                        @endif
                                    </div>

                                </td>



                                {{-- ===================================== --}}
                                {{-- ACTIONS --}}
                                {{-- ===================================== --}}

                                @php
                                    $actionRecord = $openSlipItem ?: $record;
                                    $isArchivedRecord = !empty($actionRecord->borrowing_is_archived);
                                    $canReturn = $openSlipItem && ! $isArchivedRecord;
                                    $canArchive = $allReturned && ! $isArchivedRecord;
                                    $canUnarchive = $isArchivedRecord;
                                    $slipQuantity = (int) $slipItems->sum(fn ($item) => max(1, (int) ($item->borrowing_quantity ?? 1)));
                                    $slipNames = $slipItems
                                        ->map(fn ($item) => trim((string) ($item->equipment_name ?? '')))
                                        ->filter()
                                        ->unique()
                                        ->values();
                                    $slipEquipment = $slipNames->count() === 1
                                        ? $slipNames->first()
                                        : ($slipNames->count() > 1
                                            ? $slipNames->take(3)->implode(', ').($slipNames->count() > 3 ? ' +'.($slipNames->count() - 3) : '')
                                            : $actionRecord->equipment_name);
                                    $slipAssetTag = $slipItems->count() === 1
                                        ? ($actionRecord->equipment_asset_tag ?? null)
                                        : null;
                                    $openReturnItems = $slipItems
                                        ->filter(fn ($item) => in_array($item->borrowing_status ?? '', ['Borrowed', 'Overdue'], true))
                                        ->values();
                                    $slipUniqueness = ($openReturnItems->isNotEmpty() ? $openReturnItems : $slipItems)
                                        ->flatMap(function ($item) {
                                            $qty = max(1, (int) ($item->borrowing_quantity ?? 1));

                                            return \App\Support\EquipmentIdentity::borrowedUnitLabels($item, $qty);
                                        })
                                        ->values()
                                        ->all();
                                    $openReturnUnits = ($openReturnItems->isNotEmpty() ? $openReturnItems : $slipItems)
                                        ->flatMap(function ($item) {
                                            $qty = max(1, (int) ($item->borrowing_quantity ?? 1));
                                            $labels = \App\Support\EquipmentIdentity::borrowedUnitLabels($item, $qty);
                                            if (empty($labels)) {
                                                $fallback = trim((string) ($item->equipment_asset_tag ?? ''));
                                                $labels = array_fill(0, $qty, $fallback !== '' ? $fallback : 'Unit');
                                            }
                                            $isProcurement = ((int) ($item->equipment_receiving_report_item_id ?? 0) > 0)
                                                || strtolower(trim((string) ($item->equipment_acquisition_source ?? ''))) === 'procurement';
                                            $unitCost = $isProcurement
                                                ? (float) ($item->resolved_unit_cost ?? $item->equipment_purchase_cost ?? 0)
                                                : 0.0;
                                            $eqName = trim((string) ($item->equipment_name ?? 'Equipment'));
                                            $recId = (int) $item->borrowing_record_id;
                                            $eqId = (int) $item->borrowing_equipment_id;
                                            $fromRoomId = (int) ($item->borrowing_from_room_id ?? 0);
                                            $fromRoomName = trim((string) ($item->borrowed_from_room_name ?? ''));
                                            $out = [];
                                            foreach (array_values($labels) as $uIdx => $lbl) {
                                                $out[] = [
                                                    'key' => $recId.':'.$uIdx,
                                                    'record_id' => $recId,
                                                    'equipment_id' => $eqId,
                                                    'name' => $eqName,
                                                    'label' => $lbl,
                                                    'is_procurement' => $isProcurement,
                                                    'unit_cost' => $unitCost,
                                                    'from_room_id' => $fromRoomId,
                                                    'from_room' => $fromRoomName,
                                                ];
                                            }

                                            return $out;
                                        })
                                        ->values()
                                        ->all();
                                    $openReturnQuantity = (int) $openReturnItems->sum(fn ($item) => max(1, (int) ($item->borrowing_quantity ?? 1)));
                                    $slipLateFeeTotal = round((float) $slipItems->sum(fn ($item) => (float) ($item->borrowing_late_fee ?? 0)), 2);
                                    $slipDamageFineTotal = round((float) $slipItems->filter(fn ($item) => ($item->borrowing_return_condition ?? '') === 'Damaged')->sum(fn ($item) => (float) ($item->borrowing_damage_fee ?? 0)), 2);
                                    $slipMissingFineTotal = round((float) $slipItems->filter(fn ($item) => ($item->borrowing_return_condition ?? '') === 'Missing')->sum(fn ($item) => (float) ($item->borrowing_damage_fee ?? 0)), 2);
                                    $slipLateDays = (int) $slipItems->max(fn ($item) => (int) ($item->borrowing_late_days ?? 0));
                                    $slipFineItems = $slipItems->map(fn ($item) => [
                                        'name' => trim((string) ($item->equipment_name ?? 'Equipment')),
                                        'tag' => trim((string) ($item->equipment_asset_tag ?? '')),
                                        'qty' => max(1, (int) ($item->borrowing_quantity ?? 1)),
                                        'condition' => (string) ($item->borrowing_return_condition ?? $item->borrowing_status ?? 'Good'),
                                        'fine' => round((float) ($item->borrowing_damage_fee ?? 0), 2),
                                    ])->values()->all();
                                    $viewPayload = [
                                        'id' => $actionRecord->borrowing_record_id,
                                        'slipNo' => $actionRecord->borrowing_transaction_no ?? null,
                                        'source' => $actionRecord->borrowing_source ?? 'admin',
                                        'eventName' => $actionRecord->borrowing_event_name ?? null,
                                        'eventType' => $actionRecord->borrowing_event_type ?? null,
                                        'eventLocation' => $actionRecord->borrowing_event_location ?? null,
                                        'equipmentId' => $actionRecord->borrowing_equipment_id,
                                        'equipment' => $slipEquipment,
                                        'assetTag' => $slipAssetTag,
                                        'uniqueness' => $slipUniqueness,
                                        'tracking' => $slipItems->count() > 1 ? 'Bulk' : $actionRecord->equipment_tracking_mode,
                                        'borrower' => $actionRecord->borrowing_borrower_name,
                                        'department' => $actionRecord->borrowing_borrower_department,
                                        'quantity' => $openReturnQuantity > 0
                                            ? $openReturnQuantity
                                            : ($slipQuantity > 0 ? $slipQuantity : $actionRecord->borrowing_quantity),
                                        'returnQuantity' => $openReturnQuantity > 0 ? $openReturnQuantity : ($slipQuantity > 0 ? $slipQuantity : $actionRecord->borrowing_quantity),
                                        'borrowDate' => $actionRecord->borrowing_date,
                                        'expectedReturn' => $actionRecord->borrowing_expected_return_date,
                                        'actualReturn' => $actionRecord->borrowing_actual_return_date,
                                        'purpose' => $actionRecord->borrowing_purpose,
                                        'destination' => $actionRecord->borrowing_destination_location,
                                        'remarks' => $actionRecord->borrowing_remarks,
                                        'status' => $borrowingStatus,
                                        'rejectionReason' => $actionRecord->borrowing_rejection_reason ?? null,
                                        'conditionOut' => $actionRecord->borrowing_equipment_condition,
                                        'fromRoom' => $actionRecord->borrowed_from_room_name,
                                        'returnedTo' => $actionRecord->returned_to_room_name,
                                        'returnCondition' => $actionRecord->borrowing_return_condition,
                                        'returnRemarks' => $actionRecord->borrowing_return_remarks,
                                        'returnedBy' => $actionRecord->returned_by_name,
                                        'decidedBy' => $actionRecord->decided_by_name ?? null,
                                        'decidedAt' => $actionRecord->borrowing_decided_at ?? null,
                                        'releasedBy' => $actionRecord->released_by_name ?? null,
                                        'releasedAt' => $actionRecord->borrowing_released_at ?? null,
                                        'slipItemCount' => $slipItems->count(),
                                        'lateDays' => $slipLateDays,
                                        'lateFee' => $slipLateFeeTotal,
                                        'damageFee' => $slipDamageFineTotal,
                                        'missingFine' => $slipMissingFineTotal,
                                        'fineItems' => $slipFineItems,
                                        'slipItems' => $slipItems->map(fn ($item) => [
                                            'id' => (int) ($item->borrowing_record_id ?? 0),
                                            'equipmentId' => (int) ($item->borrowing_equipment_id ?? 0),
                                            'equipment' => trim((string) ($item->equipment_name ?? 'Equipment')) ?: 'Equipment',
                                            'assetTag' => trim((string) ($item->equipment_asset_tag ?? '')),
                                            'serialNumber' => trim((string) ($item->equipment_serial_number ?? '')),
                                            'tracking' => (string) ($item->equipment_tracking_mode ?? 'Individual'),
                                            'quantity' => max(1, (int) ($item->borrowing_quantity ?? 1)),
                                            'status' => (string) ($item->borrowing_status ?? $borrowingStatus),
                                            'rejectionReason' => $item->borrowing_rejection_reason ?? null,
                                            'borrowDate' => $item->borrowing_date ?? null,
                                            'expectedReturn' => $item->borrowing_expected_return_date ?? null,
                                            'actualReturn' => $item->borrowing_actual_return_date ?? null,
                                            'decidedBy' => $item->decided_by_name ?? null,
                                            'decidedAt' => $item->borrowing_decided_at ?? null,
                                            'releasedBy' => $item->released_by_name ?? null,
                                            'releasedAt' => $item->borrowing_released_at ?? null,
                                            'conditionOut' => $item->borrowing_equipment_condition ?? null,
                                            'returnCondition' => $item->borrowing_return_condition ?? null,
                                            'fromRoom' => $item->borrowed_from_room_name ?? null,
                                            'returnedTo' => $item->returned_to_room_name ?? null,
                                            'returnedBy' => $item->returned_by_name ?? null,
                                            'purpose' => $item->borrowing_purpose ?? null,
                                            'returnRemarks' => $item->borrowing_return_remarks ?? null,
                                        ])->values()->all(),
                                    ];
                                @endphp

                                @php
                                    $rowMenuId = 'brwRowMenu_' . (int) $actionRecord->borrowing_record_id . '_' . $loop->index;
                                    $rowHasExtraActions = $canDecidePending || $canReturn || $canArchive || $canUnarchive;
                                @endphp

                                <td class="px-3.5 py-3 text-left">
                                    <div class="inline-flex items-center gap-1.5">
                                        <button
                                            type="button"
                                            onclick="viewBorrowing(@js($viewPayload))"
                                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-50 hover:text-slate-950"
                                            data-tooltip="View details"
                                            aria-label="View details"
                                            title="View details"
                                        >
                                            <i data-lucide="eye" class="h-4 w-4"></i>
                                        </button>

                                        @if ($canDecidePending)
                                            <form
                                                method="POST"
                                                action="{{ route('admin.borrowing.accept') }}"
                                                class="inline"
                                                data-pur-confirm="Approve this online borrow request? Equipment will be reserved as Ready for Pickup until handed over."
                                                data-pur-confirm-title="Approve online borrow?"
                                                data-pur-confirm-ok="Approve"
                                            >
                                                @csrf
                                                <input type="hidden" name="slip" value="{{ $slipNo }}">
                                                <button
                                                    type="submit"
                                                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-700 transition hover:bg-emerald-100"
                                                    data-tooltip="Approve (Ready for Pickup)"
                                                    aria-label="Approve request"
                                                    title="Approve (Ready for Pickup)"
                                                >
                                                    <i data-lucide="check" class="h-4 w-4"></i>
                                                </button>
                                            </form>
                                            <form
                                                method="POST"
                                                action="{{ route('admin.borrowing.deny') }}"
                                                class="inline"
                                                onsubmit="return submitDenyOnlineBorrow(event, @js($slipNo));"
                                            >
                                                @csrf
                                                <input type="hidden" name="slip" value="{{ $slipNo }}">
                                                <input type="hidden" name="reason" value="">
                                                <button
                                                    type="submit"
                                                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-rose-200 bg-rose-50 text-rose-700 transition hover:bg-rose-100"
                                                    data-tooltip="Reject request"
                                                    aria-label="Reject request"
                                                    title="Reject request"
                                                >
                                                    <i data-lucide="x" class="h-4 w-4"></i>
                                                </button>
                                            </form>
                                        @endif

                                        @if ($canReleaseReady && ! $isArchivedRecord)
                                            @php
                                                $releaseModalLines = $slipItems
                                                    ->where('borrowing_status', 'Ready for Pickup')
                                                    ->groupBy(fn ($it) => mb_strtolower(trim((string) ($it->equipment_name ?? 'Equipment'))).'|'.((int) ($it->borrowing_from_room_id ?? 0)))
                                                    ->map(function ($group, $poolKey) use ($availByPool) {
                                                        $first = $group->first();
                                                        $reqQty = (int) $group->sum(fn ($x) => max(1, (int) ($x->borrowing_quantity ?? 1)));
                                                        return [
                                                            'line_id' => (int) ($first->borrowing_record_id ?? 0),
                                                            'equipment_name' => trim((string) ($first->equipment_name ?? 'Equipment')) ?: 'Equipment',
                                                            'room_id' => (int) ($first->borrowing_from_room_id ?? 0),
                                                            'room_name' => trim((string) ($first->borrowed_from_room_name ?? '')),
                                                            'requested_qty' => $reqQty,
                                                            'available_units' => (int) ($availByPool[$poolKey] ?? 0) + $reqQty,
                                                        ];
                                                    })
                                                    ->values()
                                                    ->all();
                                                $releaseModalPayload = [
                                                    'slipNo' => $slipNo,
                                                    'borrower' => trim((string) ($record->borrowing_borrower_name ?? 'Borrower')),
                                                    'lines' => $releaseModalLines,
                                                ];
                                            @endphp
                                            <button
                                                type="button"
                                                onclick="openQrReleaseModal(@js($releaseModalPayload))"
                                                class="inline-flex h-8 items-center gap-1 rounded-lg border border-indigo-200 bg-indigo-50 px-2.5 text-xs font-semibold text-indigo-700 transition hover:bg-indigo-100"
                                                data-tooltip="Release equipment (QR scan or full release)"
                                                aria-label="Release equipment"
                                                title="Release equipment (QR scan or full release)"
                                            >
                                                <i data-lucide="qr-code" class="h-3.5 w-3.5"></i>
                                                <span>Release</span>
                                            </button>
                                            <form
                                                method="POST"
                                                action="{{ route('admin.borrowing.cancel-pickup') }}"
                                                class="inline"
                                                data-pur-confirm="Cancel this Ready for Pickup reservation? The reserved equipment will immediately become available again."
                                                data-pur-confirm-title="Cancel pickup reservation?"
                                                data-pur-confirm-ok="Cancel pickup"
                                                data-pur-confirm-danger="1"
                                            >
                                                @csrf
                                                <input type="hidden" name="slip" value="{{ $slipNo }}">
                                                <button
                                                    type="submit"
                                                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-rose-200 bg-rose-50 text-rose-700 transition hover:bg-rose-100"
                                                    data-tooltip="Cancel pickup (no-show)"
                                                    aria-label="Cancel pickup"
                                                    title="Cancel pickup (no-show)"
                                                >
                                                    <i data-lucide="x" class="h-4 w-4"></i>
                                                </button>
                                            </form>
                                        @endif

                                        @if ($canReturn)
                                            <button
                                                type="button"
                                                onclick="openReturnModal({
                                                    id: {{ (int) $actionRecord->borrowing_record_id }},
                                                    slipNo: @js($actionRecord->borrowing_transaction_no ?? ''),
                                                    borrower: @js($actionRecord->borrowing_borrower_name ?? ''),
                                                    department: @js($actionRecord->borrowing_borrower_department ?? ''),
                                                    equipment: @js($slipEquipment),
                                                    assetTag: @js($slipAssetTag),
                                                    uniqueness: @js($slipUniqueness),
                                                    units: @js($openReturnUnits),
                                                    tracking: @js($slipItems->count() > 1 ? 'Multi-item' : $actionRecord->equipment_tracking_mode),
                                                    quantity: {{ $openReturnQuantity > 0 ? $openReturnQuantity : ($slipQuantity > 0 ? $slipQuantity : (int) ($actionRecord->borrowing_quantity ?? 1)) }},
                                                    fromRoomId: {{ (int) ($actionRecord->borrowing_from_room_id ?? 0) }},
                                                    fromRoom: @js($actionRecord->borrowed_from_room_name),
                                                    expectedReturn: @js($actionRecord->borrowing_expected_return_date),
                                                    status: @js($actionRecord->borrowing_status),
                                                })"
                                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-[#0025cc]/25 bg-[#0025cc]/5 text-[#0025cc] transition hover:bg-[#0025cc]/10 hover:text-[#001fa8]"
                                                data-tooltip="Return equipment"
                                                aria-label="Return equipment"
                                                title="Return equipment"
                                            >
                                                <i data-lucide="archive-restore" class="h-4 w-4"></i>
                                            </button>
                                        @endif

                                        @if ($canArchive)
                                            <form
                                                method="POST"
                                                action="{{ route('admin.borrowing.archive', $actionRecord->borrowing_record_id) }}"
                                                class="inline"
                                                data-pur-confirm="This returned record will be hidden from the active list. You can restore it anytime from Show archived."
                                                data-pur-confirm-title="Archive borrowing record?"
                                                data-pur-confirm-ok="Archive"
                                                data-pur-confirm-kind="archive"
                                            >
                                                @csrf
                                                <button
                                                    type="submit"
                                                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-emerald-700 transition hover:bg-slate-50"
                                                    data-tooltip="Archive record"
                                                    aria-label="Archive record"
                                                    title="Archive record"
                                                >
                                                    <i data-lucide="archive" class="h-4 w-4"></i>
                                                </button>
                                            </form>
                                        @endif

                                        @if ($canUnarchive)
                                            <form
                                                method="POST"
                                                action="{{ route('admin.borrowing.unarchive', $actionRecord->borrowing_record_id) }}"
                                                class="inline"
                                                data-pur-confirm="This record will return to the active borrowing list."
                                                data-pur-confirm-title="Restore from archive?"
                                                data-pur-confirm-ok="Restore"
                                                data-pur-confirm-kind="archive"
                                            >
                                                @csrf
                                                <button
                                                    type="submit"
                                                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-[#0025cc] transition hover:bg-slate-50"
                                                    data-tooltip="Restore from archive"
                                                    aria-label="Restore from archive"
                                                    title="Restore from archive"
                                                >
                                                    <i data-lucide="archive-restore" class="h-4 w-4"></i>
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>

                            </tr>



                        @empty

                            <tr>

                                <td
                                    colspan="6"
                                    class="px-6 py-16 text-center"
                                >

                                    {{-- ===================================================== --}}
                                    {{-- EMPTY STATE --}}
                                    {{-- ===================================================== --}}

                                    <div class="mx-auto flex max-w-sm flex-col items-center">

                                        {{-- ================================================= --}}
                                        {{-- ICON --}}
                                        {{-- ================================================= --}}

                                        <div
                                            class="flex h-12 w-12 items-center justify-center
                                                rounded-2xl border border-slate-200
                                                bg-slate-50 text-slate-400"
                                        >
                                            <i
                                                data-lucide="clipboard-list"
                                                class="h-5 w-5"
                                            ></i>
                                        </div>


                                        {{-- ================================================= --}}
                                        {{-- TITLE --}}
                                        {{-- ================================================= --}}

                                        <h3 class="mt-4 text-sm font-semibold text-slate-800">

                                            {{ !empty($showArchived) ? 'No archived borrowing records' : 'No borrowing records yet' }}

                                        </h3>


                                        {{-- ================================================= --}}
                                        {{-- DESCRIPTION --}}
                                        {{-- ================================================= --}}

                                        <p
                                            class="mt-1.5 max-w-xs text-xs leading-5
                                                text-slate-400"
                                        >

                                            Borrowing activity will appear here after
                                            equipment has been issued to a borrower.

                                        </p>

                                    </div>

                                </td>

                            </tr>

                        @endforelse

                    </tbody>

                </table>

            </div>

            {{-- ===================================================== --}}
            {{-- PAGINATION --}}
            {{-- ADD AFTER THE TABLE CONTAINER --}}
            {{-- KEEP INSIDE THE BORROWING RECORDS SECTION --}}
            {{-- ===================================================== --}}

            @if ($borrowings->hasPages())

                <div
                    class="flex flex-col gap-3 rounded-b-2xl border-t border-slate-200
                        bg-white px-5 py-4
                        sm:flex-row sm:items-center sm:justify-between"
                >

                    {{-- ================================================= --}}
                    {{-- PAGINATION INFORMATION --}}
                    {{-- ================================================= --}}

                    <p class="text-xs text-slate-500">

                        Showing

                        <span class="font-semibold text-slate-700">
                            {{ $borrowings->firstItem() }}
                        </span>

                        to

                        <span class="font-semibold text-slate-700">
                            {{ $borrowings->lastItem() }}
                        </span>

                        of

                        <span class="font-semibold text-slate-700">
                            {{ $borrowings->total() }}
                        </span>

                        borrowing records

                    </p>


                    {{-- ================================================= --}}
                    {{-- PAGINATION LINKS --}}
                    {{-- ================================================= --}}

                    <div>
                        {{ $borrowings->links() }}
                    </div>

                </div>

            @endif

        </section>
    @endif
</div>

    @include('admin.borrowing.partials.borrowers-modals')

    <!-- ===================================================== -->
    <!-- BORROW MODAL -->
    <!-- ===================================================== -->

    <div
        id="borrowModal"
        x-data="borrowEquipmentCart(@js($borrowableEquipmentJson ?? []))"
        x-cloak
        role="dialog"
        aria-modal="true"
        aria-labelledby="borrowModalTitle"
        class="fixed inset-0 z-50 hidden items-start justify-center overflow-y-auto bg-[#0b1220]/70 p-4"
        @keydown.escape.window="if (!$el.classList.contains('hidden')) { if (open) { open = false; } else { closeBorrowModal(); } }"
    >
        <div class="my-auto flex max-h-[90vh] w-full max-w-3xl flex-col overflow-hidden rounded-2xl bg-white shadow-xl">
            <div class="flex items-start justify-between gap-4 px-6 pt-6">
                <div class="min-w-0">
                    <h2 id="borrowModalTitle" class="text-xl font-semibold tracking-tight text-slate-900">Borrow equipment</h2>
                </div>
                <button
                    type="button"
                    onclick="closeBorrowModal()"
                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0025cc]/40"
                    aria-label="Close modal"
                >
                    <i data-lucide="x" aria-hidden="true" class="h-4 w-4"></i>
                </button>
            </div>

            <form
                method="POST"
                action="{{ route('admin.borrowing.store') }}"
                class="flex min-h-0 flex-1 flex-col"
                novalidate
                @submit="prepareSubmit($event)"
            >
                @csrf

                <div class="min-h-0 flex-1 space-y-5 overflow-y-auto px-6 py-5">
                    <div class="space-y-4 rounded-2xl bg-slate-50/80 p-4 ring-1 ring-slate-200/80">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Items to borrow <span class="text-red-500" aria-hidden="true">*</span></p>
                            </div>
                            <p aria-live="polite" class="rounded-lg bg-white px-2.5 py-1 text-xs font-medium text-slate-600 ring-1 ring-slate-200/80" x-text="badgeText"></p>
                        </div>

                        <div class="relative" @click.outside="open = false">
                            <label for="adminBorrowSearch" class="mb-1 block text-sm font-medium text-slate-700">Add equipment</label>
                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-[11.5rem_minmax(0,1fr)]">
                                <div class="relative">
                                    <select
                                        id="adminBorrowRoomFilter"
                                        x-model="roomFilter"
                                        @change="openList()"
                                        aria-label="Filter equipment by room"
                                        class="h-11 w-full appearance-none rounded-xl border-0 bg-white pl-3 pr-8 text-sm font-medium text-slate-700 outline-none ring-1 ring-slate-200/90 transition focus-visible:ring-2 focus-visible:ring-[#0025cc]/40"
                                    >
                                        <option value="">All rooms</option>
                                        <template x-for="r in rooms" :key="r">
                                            <option :value="r" x-text="r"></option>
                                        </template>
                                    </select>
                                    <i data-lucide="chevron-down" aria-hidden="true" class="pointer-events-none absolute right-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i>
                                </div>
                                <div class="relative">
                                    <i data-lucide="search" aria-hidden="true" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i>
                                    <input
                                        id="adminBorrowSearch"
                                        type="text"
                                        role="combobox"
                                        aria-autocomplete="list"
                                        :aria-expanded="open ? 'true' : 'false'"
                                        aria-controls="adminBorrowSearchList"
                                        aria-describedby="adminBorrowSearchHint"
                                        :aria-activedescendant="(open && filtered.length) ? ('adminBorrowOpt-' + highlight) : null"
                                        x-model="query"
                                        @focus="openList()"
                                        @input="openList()"
                                        @keydown.arrow-down.prevent="move(1)"
                                        @keydown.arrow-up.prevent="move(-1)"
                                        @keydown.enter.prevent="selectHighlighted()"
                                        @keydown.escape.stop="open = false"
                                        placeholder="Search name, tag, or serial"
                                        class="h-11 w-full rounded-xl border-0 bg-white pl-10 pr-3.5 text-sm text-slate-900 outline-none ring-1 ring-slate-200/90 placeholder:text-slate-400 transition focus-visible:ring-2 focus-visible:ring-[#0025cc]/40"
                                        autocomplete="off"
                                    >
                                </div>
                            </div>

                            <div
                                x-show="open"
                                x-cloak
                                class="absolute left-0 right-0 top-[calc(100%+0.35rem)] z-40 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl"
                            >
                                <div id="adminBorrowSearchList" role="listbox" aria-label="Available equipment" class="max-h-64 overflow-y-auto py-1">
                                    <template x-if="filtered.length === 0">
                                        <p class="px-3.5 py-4 text-sm text-slate-500">No matching equipment available.</p>
                                    </template>
                                    <template x-for="(item, index) in filtered" :key="item.id">
                                        <button
                                            type="button"
                                            :id="'adminBorrowOpt-' + index"
                                            role="option"
                                            :aria-selected="index === highlight ? 'true' : 'false'"
                                            :aria-disabled="isMaxed(item) ? 'true' : 'false'"
                                            @click="addItem(item)"
                                            class="flex w-full items-center gap-3 px-3 py-2.5 text-left transition"
                                            :class="[index === highlight ? 'bg-[#0025cc]/5' : 'hover:bg-slate-50', isMaxed(item) ? 'opacity-60' : '']"
                                        >
                                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-600">
                                                <i data-lucide="package" aria-hidden="true" class="h-4 w-4"></i>
                                            </span>
                                            <span class="min-w-0 flex-1">
                                                <span class="block truncate text-sm font-medium text-slate-900" x-text="item.name"></span>
                                                <span class="mt-0.5 block truncate text-xs text-slate-500" x-text="meta(item)"></span>
                                            </span>
                                            <template x-if="isMaxed(item)">
                                                <span class="shrink-0 rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-500">Max added</span>
                                            </template>
                                            <template x-if="!isMaxed(item) && inCartQty(item.id) > 0">
                                                <span class="shrink-0 rounded-md bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700" x-text="'In list (' + inCartQty(item.id) + '/' + item.available + ') · +1'"></span>
                                            </template>
                                            <template x-if="inCartQty(item.id) === 0">
                                                <span class="shrink-0 rounded-md bg-[#0025cc]/10 px-2 py-0.5 text-[11px] font-semibold text-[#0025cc]">+ Add</span>
                                            </template>
                                        </button>
                                    </template>
                                </div>
                            </div>
                            <p class="sr-only" aria-live="polite" aria-atomic="true" x-text="liveStatus"></p>
                            <p x-show="pickerError" x-cloak role="alert" class="mt-2 text-xs font-medium text-rose-600" x-text="pickerError"></p>
                        </div>

                        <div class="overflow-hidden rounded-xl bg-white ring-1 ring-slate-200/80">
                            <template x-if="cart.length === 0">
                                <div class="px-4 py-7 text-center">
                                    <p class="text-sm font-medium text-slate-700">No items selected yet</p>
                                    <p class="mt-1 text-xs text-slate-500">Search above and click an item to add it to this borrow.</p>
                                </div>
                            </template>
                            <template x-if="cart.length > 0">
                                <div class="divide-y divide-slate-100">
                                    <template x-for="(line, index) in cart" :key="line.id">
                                        <div class="flex flex-wrap items-center gap-3 px-4 py-3">
                                            <input type="hidden" :name="'items[' + index + '][equipment_id]'" :value="line.id">
                                            <input type="hidden" :name="'items[' + index + '][condition]'" :value="line.condition || ''">
                                            <div class="min-w-0 flex-1">
                                                <p class="truncate text-sm font-medium text-slate-900" x-text="line.name"></p>
                                                <p class="mt-0.5 truncate text-xs text-slate-500" x-text="meta(line)"></p>
                                            </div>
                                            <div class="flex items-center gap-2">
                                                <template x-if="line.available <= 1">
                                                    <span class="inline-flex h-9 items-center rounded-lg bg-slate-100 px-3 text-xs font-medium text-slate-600">
                                                        <input type="hidden" :name="'items[' + index + '][quantity]'" :value="line.quantity">
                                                        Qty 1
                                                    </span>
                                                </template>
                                                <template x-if="line.available > 1">
                                                    <div class="flex items-center gap-2">
                                                        <div class="inline-flex items-center rounded-lg border border-slate-200 bg-white" role="group" :aria-label="'Quantity for ' + line.name">
                                                            <button
                                                                type="button"
                                                                @click="stepLine(line, -1)"
                                                                :disabled="Number(line.quantity) <= 1"
                                                                :aria-label="'Decrease quantity for ' + line.name"
                                                                class="flex h-9 w-8 items-center justify-center rounded-l-lg text-slate-600 transition hover:bg-slate-50 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0025cc]/40 disabled:cursor-not-allowed disabled:opacity-40"
                                                            >
                                                                <i data-lucide="minus" aria-hidden="true" class="h-3.5 w-3.5"></i>
                                                            </button>
                                                            <input
                                                                type="text"
                                                                inputmode="numeric"
                                                                autocomplete="off"
                                                                :id="'cart-qty-' + line.id"
                                                                :name="'items[' + index + '][quantity]'"
                                                                :aria-label="'Quantity for ' + line.name + ' (max ' + line.available + ')'"
                                                                x-model="line.quantity"
                                                                @input="clampLine(line, false)"
                                                                @blur="clampLine(line, true)"
                                                                class="h-9 w-11 border-x border-slate-200 bg-white text-center text-sm font-medium text-slate-900 outline-none focus-visible:ring-2 focus-visible:ring-[#0025cc]/40"
                                                            >
                                                            <button
                                                                type="button"
                                                                @click="stepLine(line, 1)"
                                                                :disabled="Number(line.quantity) >= line.available"
                                                                :aria-label="'Increase quantity for ' + line.name"
                                                                class="flex h-9 w-8 items-center justify-center rounded-r-lg text-slate-600 transition hover:bg-slate-50 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0025cc]/40 disabled:cursor-not-allowed disabled:opacity-40"
                                                            >
                                                                <i data-lucide="plus" aria-hidden="true" class="h-3.5 w-3.5"></i>
                                                            </button>
                                                        </div>
                                                        <span class="text-xs font-medium text-slate-500" x-text="'of ' + line.available"></span>
                                                    </div>
                                                </template>
                                                <button
                                                    type="button"
                                                    @click="removeLine(index)"
                                                    class="flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-rose-700 transition hover:border-rose-200 hover:bg-rose-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0025cc]/40"
                                                    :aria-label="'Remove ' + line.name"
                                                >
                                                    <i data-lucide="trash-2" aria-hidden="true" class="h-4 w-4"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </template>
                        </div>
                        <p x-show="cartError" x-cloak role="alert" class="text-xs font-medium text-rose-600" x-text="cartError"></p>
                    </div>

                    <div
                        class="space-y-4 rounded-2xl bg-slate-50/80 p-4 ring-1 ring-slate-200/80"
                        x-data="borrowerPicker(@js(($registeredBorrowers ?? collect())->values()))"
                    >
                        <div>
                            <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Borrower</p>
                            <p class="mt-1 text-sm text-slate-600">Faculty and staff with campus accounts only.</p>
                        </div>
                        <div
                            id="borrowerCautionBanner"
                            class="hidden rounded-xl border px-3.5 py-3 text-sm"
                            role="alert"
                        ></div>
                        <input type="hidden" name="borrowing_borrower_custodian_id" :value="custodianId || ''">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="sm:col-span-2">
                                <label for="borrowerRegistered" class="mb-1.5 block text-sm font-medium text-slate-700">
                                    Faculty / staff <span class="text-red-500" aria-hidden="true">*</span>
                                </label>
                                <select
                                    id="borrowerRegistered"
                                    x-model="custodianId"
                                    @change="onRegisteredChange()"
                                    required
                                    data-searchable="1"
                                    data-search-placeholder="Search faculty or staff…"
                                    class="h-11 w-full rounded-xl border-0 bg-white px-3.5 text-sm text-slate-900 outline-none ring-1 ring-slate-200/90 transition focus-visible:ring-2 focus-visible:ring-[#0025cc]/40"
                                >
                                    <option value="">Select faculty or staff…</option>
                                    <template x-for="person in people" :key="person.id">
                                        <option :value="String(person.id)" x-text="person.label"></option>
                                    </template>
                                </select>
                                <p x-show="people.length === 0" class="mt-1.5 text-xs text-amber-700">No active faculty/staff accounts found. Add them under property custodians / faculty &amp; staff first.</p>
                            </div>
                            <div>
                                <label for="borrowerNameReadonly" class="mb-1.5 block text-sm font-medium text-slate-700">Borrower name</label>
                                <input
                                    id="borrowerNameReadonly"
                                    type="text"
                                    name="borrowing_borrower_name"
                                    x-model="registeredName"
                                    readonly
                                    required
                                    class="h-11 w-full rounded-xl border-0 bg-slate-100 px-3.5 text-sm text-slate-700 outline-none ring-1 ring-slate-200/80"
                                />
                            </div>
                            <div>
                                <label for="borrowDepartment" class="mb-1.5 block text-sm font-medium text-slate-700">
                                    Department <span class="text-slate-500 font-normal">(optional)</span>
                                </label>
                                <input
                                    id="borrowDepartment"
                                    type="text"
                                    name="borrowing_borrower_department"
                                    x-model="department"
                                    readonly
                                    placeholder="Filled from the selected account"
                                    class="h-11 w-full rounded-xl border-0 bg-slate-100 px-3.5 text-sm text-slate-900 outline-none ring-1 ring-slate-200/80 placeholder:text-slate-400"
                                />
                            </div>
                        </div>
                    </div>

                    @php
                        $adminOfficeTimeSlots = [];
                        for ($h = 9; $h <= 17; $h++) {
                            foreach ([0, 30] as $m) {
                                if ($h === 17 && $m > 0) {
                                    continue;
                                }
                                $val = sprintf('%02d:%02d', $h, $m);
                                $adminOfficeTimeSlots[$val] = Carbon::createFromTime($h, $m)->format('g:i A');
                            }
                        }
                    @endphp
                    <div class="space-y-4 rounded-2xl bg-slate-50/80 p-4 ring-1 ring-slate-200/80">
                        <div>
                            <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Schedule</p>
                            <p class="mt-1 text-sm text-slate-600">Equipment claiming and returns are available from <span class="font-semibold text-slate-800">9:00 AM to 5:00 PM</span>.</p>
                        </div>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="borrowDatePart" class="mb-1.5 block text-sm font-medium text-slate-700">
                                    Claim / borrow time <span class="text-red-500" aria-hidden="true">*</span>
                                </label>
                                <input type="hidden" id="borrowDate" name="borrowing_date" />
                                <div class="grid grid-cols-[minmax(0,1fr)_7.75rem] gap-2">
                                    <input
                                        id="borrowDatePart"
                                        type="date"
                                        required
                                        aria-label="Claim date"
                                        onchange="syncBorrowScheduleDates()"
                                        oninput="syncBorrowScheduleDates()"
                                        class="h-11 w-full rounded-xl border-0 bg-white px-3 text-sm text-slate-900 outline-none ring-1 ring-slate-200/90 transition focus-visible:ring-2 focus-visible:ring-[#0025cc]/40"
                                    />
                                    <select
                                        id="borrowTimePart"
                                        required
                                        aria-label="Claim time (9:00 AM to 5:00 PM)"
                                        onchange="syncBorrowScheduleDates()"
                                        class="h-11 w-full rounded-xl border-0 bg-white px-2.5 text-sm text-slate-900 outline-none ring-1 ring-slate-200/90 transition focus-visible:ring-2 focus-visible:ring-[#0025cc]/40"
                                    >
                                        @foreach ($adminOfficeTimeSlots as $slotVal => $slotLabel)
                                            <option value="{{ $slotVal }}">{{ $slotLabel }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <p class="mt-1 text-xs text-slate-500">When the borrower should claim the items (9:00 AM – 5:00 PM).</p>
                            </div>
                            <div>
                                <label for="borrowReturnDatePart" class="mb-1.5 block text-sm font-medium text-slate-700">
                                    Expected return by <span class="text-red-500" aria-hidden="true">*</span>
                                </label>
                                <input type="hidden" id="borrowExpectedReturn" name="borrowing_expected_return_date" />
                                <div class="grid grid-cols-[minmax(0,1fr)_7.75rem] gap-2">
                                    <input
                                        id="borrowReturnDatePart"
                                        type="date"
                                        required
                                        aria-label="Expected return date"
                                        onchange="syncBorrowScheduleDates()"
                                        oninput="syncBorrowScheduleDates()"
                                        class="h-11 w-full rounded-xl border-0 bg-white px-3 text-sm text-slate-900 outline-none ring-1 ring-slate-200/90 transition focus-visible:ring-2 focus-visible:ring-[#0025cc]/40"
                                    />
                                    <select
                                        id="borrowReturnTimePart"
                                        required
                                        aria-label="Expected return time (9:00 AM to 5:00 PM)"
                                        onchange="syncBorrowScheduleDates()"
                                        class="h-11 w-full rounded-xl border-0 bg-white px-2.5 text-sm text-slate-900 outline-none ring-1 ring-slate-200/90 transition focus-visible:ring-2 focus-visible:ring-[#0025cc]/40"
                                    >
                                        @foreach ($adminOfficeTimeSlots as $slotVal => $slotLabel)
                                            <option value="{{ $slotVal }}">{{ $slotLabel }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <p class="mt-1 text-xs text-slate-500">When items are expected back (9:00 AM – 5:00 PM).</p>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-4 rounded-2xl bg-slate-50/80 p-4 ring-1 ring-slate-200/80">
                        <div>
                            <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Notes</p>
                        </div>
                        <div class="space-y-4">
                            <div>
                                <label for="borrowPurpose" class="mb-1.5 block text-sm font-medium text-slate-700">
                                    Purpose <span class="text-red-500" aria-hidden="true">*</span>
                                </label>
                                <textarea
                                    id="borrowPurpose"
                                    name="borrowing_purpose"
                                    rows="2"
                                    required
                                    maxlength="2000"
                                    placeholder="Describe why the equipment is being borrowed"
                                    class="w-full resize-none rounded-xl border-0 bg-white px-3.5 py-2.5 text-sm leading-6 text-slate-900 outline-none ring-1 ring-slate-200/90 placeholder:text-slate-400 transition focus-visible:ring-2 focus-visible:ring-[#0025cc]/40"
                                ></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex shrink-0 flex-col gap-2 border-t border-slate-100 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                    <p x-show="cartError" x-cloak role="alert" class="text-xs font-medium text-rose-600 sm:max-w-sm" x-text="cartError"></p>
                    <div class="flex items-center justify-end gap-2 sm:ml-auto">
                        <button
                            type="button"
                            onclick="closeBorrowModal()"
                            class="rounded-xl px-3.5 py-2.5 text-sm font-medium text-slate-500 transition hover:bg-slate-100 hover:text-slate-900"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            class="rounded-xl bg-[#0025cc] px-4 py-2.5 text-sm font-medium text-white transition hover:bg-[#001fa8]"
                            x-text="'Confirm borrow'"
                        ></button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    @include('admin.borrowing.partials.details-drawer')

    <!-- ===================================================== -->
    <!-- RETURN MODAL -->
    <!-- ===================================================== -->

    <div
    id="returnModal"
    data-no-backdrop-close="1"
    onclick="if (event.target === this) closeReturnModal()"
    class="fixed inset-0 z-50 hidden items-center justify-center bg-[#0b1220]/70 p-4"
>
    <!-- ===================================== -->
    <!-- RETURN EQUIPMENT MODAL -->
    <!-- ===================================== -->
    <div
        class="flex max-h-[calc(100vh-2rem)] w-full max-w-xl flex-col overflow-hidden rounded-2xl border border-black/5 bg-white shadow-[0_24px_80px_rgba(0,0,0,0.16)]"
    >
        <!-- ===================================== -->
        <!-- MODAL HEADER -->
        <!-- ===================================== -->
        <div class="flex shrink-0 items-center justify-between gap-4 border-b border-dashed border-slate-300 px-5 py-3.5">
            <div>
                <h2 class="text-base font-semibold tracking-tight text-slate-950">
                    Return equipment
                </h2>
            </div>

            <!-- CLOSE BUTTON -->
            <button
                type="button"
                onclick="closeReturnModal()"
                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-900"
                aria-label="Close modal"
            >
                <i data-lucide="x" class="h-4 w-4"></i>
            </button>
        </div>

        <!-- ===================================== -->
        <!-- RETURN FORM -->
        <!-- ===================================== -->
        <form
            method="POST"
            action="{{ route('admin.borrowing.return') }}"
            class="flex min-h-0 flex-1 flex-col"
            onsubmit="return prepareReturnSubmit()"
        >
            @csrf

            <input
                type="hidden"
                id="returnBorrowingId"
                name="borrowing_record_id"
            />

            <!-- ===================================== -->
            <!-- MODAL CONTENT -->
            <!-- ===================================== -->
            <div class="min-h-0 flex-1 overflow-y-auto px-5 py-4">

                <div class="mb-3 grid grid-cols-2 gap-x-4 gap-y-2.5 rounded-xl border border-slate-200 bg-slate-50/50 px-3.5 py-3 text-sm">
                    <div class="min-w-0">
                        <p class="text-[11px] text-slate-400">Borrower</p>
                        <p id="returnBorrowerName" class="truncate font-semibold text-slate-950">—</p>
                        <p id="returnBorrowerDept" class="hidden truncate text-[11px] text-slate-500"></p>
                    </div>
                    <div class="min-w-0">
                        <p class="text-[11px] text-slate-400">Slip #</p>
                        <p id="returnSlipNo" class="truncate font-mono text-xs font-semibold text-slate-800">—</p>
                    </div>
                    <div class="min-w-0">
                        <p class="text-[11px] text-slate-400">Equipment</p>
                        <p id="returnEquipmentName" class="truncate font-medium text-slate-950"></p>
                    </div>
                    <div class="min-w-0">
                        <p class="text-[11px] text-slate-400">Items to process</p>
                        <p class="mt-0.5 inline-flex items-center gap-1.5 font-medium text-slate-950">
                            <i data-lucide="lock" class="h-3.5 w-3.5 shrink-0 text-slate-400"></i>
                            <span id="returnEquipmentQty" class="truncate"></span>
                        </p>
                    </div>
                    <div class="min-w-0">
                        <p class="text-[11px] text-slate-400">Tracking</p>
                        <p id="returnEquipmentTracking" class="truncate font-medium text-slate-950"></p>
                    </div>
                    <div class="min-w-0">
                        <p class="text-[11px] text-slate-400">Borrowed from</p>
                        <p id="returnEquipmentFrom" class="truncate font-medium text-slate-950"></p>
                    </div>
                </div>

                <div id="returnOverdueNotice" class="mb-3 hidden rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800">
                    This item is overdue.
                </div>

                <div class="space-y-3">
                    <input type="hidden" id="returnQuantity" name="return_quantity" value="1">
                    <input type="hidden" id="returnDamagedQuantity" name="damaged_quantity" value="0">
                    <input type="hidden" id="returnMissingQuantity" name="missing_quantity" value="0">
                    <input type="hidden" id="returnRoom" name="return_room_id" value="{{ ($returnStorageRooms ?? collect())->first()->room_id ?? '' }}">
                    <div id="returnHiddenUnitInputs" class="hidden"></div>

                    <div>
                        {{-- QR-First Return Scanner Bar (parity with PaAyo_mobile BorrowReturnScanScreen) --}}
                        <div class="mb-2.5 rounded-xl border border-indigo-100 bg-indigo-50/60 p-2.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-1.5 text-xs font-semibold text-indigo-900">
                                    <i data-lucide="qr-code" class="h-3.5 w-3.5 text-indigo-600"></i>
                                    <span>QR Scan Return</span>
                                    <span id="returnQrProgressPill" class="rounded-full bg-white px-2 py-0.5 text-[11px] font-bold text-indigo-700 ring-1 ring-indigo-200">0 scanned</span>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <button type="button"
                                            id="returnQrCameraToggleBtn"
                                            onclick="toggleReturnQrCamera()"
                                            class="inline-flex h-7 items-center gap-1 rounded-lg border border-indigo-200 bg-white px-2.5 text-[11px] font-semibold text-indigo-700 transition hover:bg-indigo-50">
                                        <i data-lucide="camera" class="h-3 w-3"></i>
                                        <span>Camera</span>
                                    </button>
                                    <button type="button"
                                            onclick="markUnscannedReturnUnitsMissing()"
                                            class="inline-flex h-7 items-center gap-1 rounded-lg border border-rose-200 bg-white px-2.5 text-[11px] font-semibold text-rose-700 transition hover:bg-rose-50"
                                            title="Flag all unscanned units as Missing">
                                        <span>Mark unscanned Missing</span>
                                    </button>
                                </div>
                            </div>
                            <div class="mt-2 flex items-center gap-1.5">
                                <input type="text"
                                       id="returnQrManualInput"
                                       placeholder="Scan or type QR code / asset tag and press Enter…"
                                       autocomplete="off"
                                       onkeydown="if (event.key === 'Enter') { event.preventDefault(); submitReturnQrScan(); }"
                                       class="h-8 flex-1 rounded-lg border border-slate-200 bg-white px-2.5 text-xs text-slate-800 outline-none focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100">
                                <button type="button"
                                        onclick="submitReturnQrScan()"
                                        class="inline-flex h-8 items-center rounded-lg bg-[#0025cc] px-3 text-xs font-semibold text-white transition hover:bg-blue-800">
                                    Verify
                                </button>
                            </div>
                            <div id="returnQrCameraWrap" class="mt-2 hidden overflow-hidden rounded-lg bg-slate-900">
                                <div id="returnQrReader"></div>
                            </div>
                            <p id="returnQrStatusBanner" onclick="setReturnQrBanner('', false)" title="Click to dismiss" class="mt-1.5 hidden cursor-pointer rounded-lg px-2.5 py-1 text-[11px] font-semibold"></p>
                        </div>

                        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <div class="flex items-center gap-2">
                                    <span class="text-sm font-medium text-slate-700">Items &amp; return destination</span>
                                    <span id="returnUnitsTotalBadge" class="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600"></span>
                                </div>
                                <!--<p class="text-[11px] text-slate-400">Good returns to room or storage · Damaged routes to storage · Missing has no return place.</p>-->
                            </div>
                            <span id="returnConditionCounts" class="text-[11px] font-medium text-slate-500"></span>
                        </div>
                        <div id="returnUnitCards" class="max-h-64 space-y-2 overflow-y-auto overscroll-contain pr-0.5"></div>
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-slate-50/50 px-4 py-3">
                        <div class="flex items-center justify-between gap-2 border-b border-dashed border-slate-200 pb-2">
                            <span class="text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500">Fee summary</span>
                            <div class="flex items-center gap-2">
                                <span id="returnLateDays" class="text-[11px] font-medium text-slate-500">On time</span>
                                <button
                                    type="button"
                                    id="returnPrintSlipBtn"
                                    onclick="printBorrowFineSlip()"
                                    class="hidden inline-flex items-center gap-1 rounded-md border border-slate-200 bg-white px-2 py-0.5 text-[11px] font-semibold text-slate-700 transition hover:bg-slate-50 hover:text-slate-950"
                                    title="Print return & fine slip for borrower"
                                >
                                    <i data-lucide="printer" class="h-3 w-3 text-slate-500"></i>
                                    <span>Print slip</span>
                                </button>
                            </div>
                        </div>

                        <div class="divide-y divide-slate-100 text-sm">
                            <div class="py-2">
                                <div class="flex items-start justify-between gap-4">
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5">
                                            <p class="text-[13px] font-medium text-slate-700">Late fee</p>
                                            <span id="returnLateFeeAdjustedBadge" class="hidden rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-semibold text-amber-800">Adjusted</span>
                                        </div>
                                        <p id="returnLateDetail" class="mt-0.5 text-[11px] text-slate-400">Returned on time</p>
                                    </div>
                                    <div class="flex shrink-0 items-center gap-2">
                                        <span id="returnLateFeeOriginal" class="hidden text-[12px] tabular-nums text-slate-400 line-through">₱0.00</span>
                                        <span id="returnLateFee" class="text-[13px] font-semibold tabular-nums text-slate-900">₱0.00</span>
                                        @if (\App\Support\RoleAccess::isAdmin(auth()->user()))
                                            <button
                                                type="button"
                                                id="returnLateFeeAdjustBtn"
                                                onclick="toggleLateFeeOverride()"
                                                class="hidden rounded-md border border-slate-200 bg-white px-2 py-0.5 text-[11px] font-semibold text-slate-700 transition hover:bg-slate-50 hover:text-slate-950"
                                                title="Override or waive late fee (System Administrator)"
                                            >
                                                Adjust
                                            </button>
                                        @endif
                                    </div>
                                </div>

                                @if (\App\Support\RoleAccess::isAdmin(auth()->user()))
                                    <div id="returnLateFeeOverridePanel" class="mt-2.5 hidden rounded-lg border border-amber-200/80 bg-amber-50/50 p-3">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="text-[11px] font-semibold uppercase tracking-wide text-amber-900">Admin late fee override</span>
                                            <button
                                                type="button"
                                                onclick="resetLateFeeOverride()"
                                                class="text-[11px] font-semibold text-slate-500 underline-offset-2 hover:text-slate-800 hover:underline"
                                            >
                                                Reset to default
                                            </button>
                                        </div>

                                        <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
                                            <div>
                                                <label for="returnExcusedDays" class="mb-1 block text-[11px] font-medium text-slate-600">
                                                    Excused days <span class="text-slate-400">(optional helper)</span>
                                                </label>
                                                <input
                                                    type="number"
                                                    id="returnExcusedDays"
                                                    min="0"
                                                    step="1"
                                                    value="0"
                                                    oninput="onExcusedDaysInput()"
                                                    placeholder="e.g. 2"
                                                    class="w-full rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs text-slate-900 outline-none focus:border-amber-400 focus:ring-2 focus:ring-amber-100"
                                                >
                                            </div>
                                            <div>
                                                <label for="returnLateFeeOverride" class="mb-1 block text-[11px] font-medium text-slate-600">
                                                    Adjusted late fee
                                                </label>
                                                <div class="flex overflow-hidden rounded-lg border border-slate-200 bg-white focus-within:border-amber-400 focus-within:ring-2 focus-within:ring-amber-100">
                                                    <span class="flex items-center border-r border-slate-200 bg-slate-50 px-2.5 text-xs font-semibold text-slate-600">₱</span>
                                                    <input
                                                        type="text"
                                                        inputmode="decimal"
                                                        id="returnLateFeeOverride"
                                                        name="late_fee_override"
                                                        autocomplete="off"
                                                        disabled
                                                        onfocus="onLateFeeOverrideFocus()"
                                                        oninput="onLateFeeOverrideInput()"
                                                        onblur="formatLateFeeOverride(true)"
                                                        placeholder="0.00"
                                                        class="w-full border-0 bg-white px-2.5 py-1.5 text-xs font-semibold tabular-nums text-slate-900 outline-none"
                                                    >
                                                </div>
                                            </div>
                                        </div>

                                        <div class="mt-2">
                                            <label for="returnLateFeeOverrideReason" class="mb-1 block text-[11px] font-medium text-slate-600">
                                                Reason for adjustment <span class="text-rose-500">*</span>
                                            </label>
                                            <input
                                                type="text"
                                                id="returnLateFeeOverrideReason"
                                                name="late_fee_override_reason"
                                                maxlength="500"
                                                disabled
                                                oninput="refreshReturnFees()"
                                                placeholder="e.g., Hospitalized for 2 days (medical certificate presented)"
                                                class="w-full rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs text-slate-900 outline-none placeholder:text-slate-400 focus:border-amber-400 focus:ring-2 focus:ring-amber-100"
                                            >
                                        </div>
                                    </div>
                                @endif
                            </div>

                            <div class="flex items-start justify-between gap-4 py-2">
                                <div class="min-w-0">
                                    <p class="text-[13px] font-medium text-slate-700">Damage fee</p>
                                    <p id="returnDamageDetail" class="mt-0.5 text-[11px] text-slate-400">No damaged items</p>
                                </div>
                                <span id="returnDamageFee" class="shrink-0 text-[13px] font-semibold tabular-nums text-slate-900">₱0.00</span>
                            </div>

                            <div class="flex items-start justify-between gap-4 py-2">
                                <div class="min-w-0">
                                    <p class="text-[13px] font-medium text-slate-700">Missing item fine</p>
                                    <p id="returnMissingDetail" class="mt-0.5 text-[11px] text-slate-400">No missing items</p>
                                </div>
                                <span id="returnMissingFine" class="shrink-0 text-[13px] font-semibold tabular-nums text-rose-700">₱0.00</span>
                            </div>
                        </div>

                        <div class="mt-1 flex items-center justify-between gap-4 border-t border-dashed border-slate-300 pt-2.5">
                            <span class="text-sm font-semibold text-slate-900">Total amount due</span>
                            <span id="returnFeeTotal" class="text-base font-bold tabular-nums text-slate-950">₱0.00</span>
                        </div>
                    </div>

                    <!-- RETURN REMARKS -->
                    <div>
                        <div
                            class="mb-1.5 flex items-center justify-between gap-4"
                        >
                            <label
                                for="returnRemarks"
                                class="text-sm font-medium text-slate-700"
                            >
                                Return remarks
                            </label>

                            <span class="text-xs text-slate-400">
                                Optional
                            </span>
                        </div>

                        <textarea
                            id="returnRemarks"
                            name="remarks"
                            rows="2"
                            placeholder="Add notes about the equipment condition or return"
                            class="w-full resize-none rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm leading-5 text-slate-900 outline-none transition placeholder:text-slate-400 hover:border-slate-300 focus:border-slate-400 focus:ring-4 focus:ring-slate-100"
                        ></textarea>
                    </div>
                </div>
            </div>

            <div class="shrink-0 border-t border-dashed border-slate-500"></div>

            <!-- ===================================== -->
            <!-- MODAL FOOTER -->
            <!-- ===================================== -->
            <div
                class="flex shrink-0 items-center justify-end gap-2 px-5 py-3"
            >
                <button
                    type="button"
                    onclick="closeReturnModal()"
                    class="rounded-lg px-3.5 py-2.5 text-sm font-medium text-slate-600 transition hover:bg-slate-100 hover:text-slate-950"
                >
                    Cancel
                </button>

                <button
                    type="submit"
                    id="returnConfirmBtn"
                    class="rounded-lg bg-[#0025cc] px-4 py-2.5 text-sm font-medium text-white transition hover:bg-[#001fad] focus:outline-none focus:ring-4 focus:ring-slate-200 active:bg-[#001a99] disabled:cursor-not-allowed disabled:opacity-50"
                >
                    Confirm return
                </button>
            </div>
        </form>
    </div>
</div>

    {{-- Minimalist Discard Return Changes Verification Modal --}}
    <div
        id="discardReturnModal"
        data-no-backdrop-close="1"
        onclick="if (event.target === this) closeDiscardReturnModal()"
        class="fixed inset-0 z-[110] hidden items-center justify-center bg-black/50 p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="discardReturnTitle"
    >
        <div class="w-full max-w-sm overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
            <div class="flex items-start gap-3 px-5 pt-5 pb-4">
                <div class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-600 ring-1 ring-amber-100">
                    <i data-lucide="alert-triangle" class="h-4 w-4"></i>
                </div>
                <div class="min-w-0 flex-1">
                    <h3 id="discardReturnTitle" class="text-[15px] font-semibold tracking-tight text-slate-900">
                        Discard return changes?
                    </h3>
                    <p class="mt-1 text-xs leading-relaxed text-slate-500">
                        You have unsaved condition selections, fines, or remarks. Closing now will discard them.
                    </p>
                </div>
            </div>
            <div class="flex items-center justify-end gap-2 border-t border-slate-100 bg-slate-50/50 px-5 py-3">
                <button
                    type="button"
                    onclick="closeDiscardReturnModal()"
                    class="inline-flex h-9 items-center justify-center rounded-lg border border-slate-200 bg-white px-3.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                >
                    Keep editing
                </button>
                <button
                    type="button"
                    onclick="confirmDiscardReturnModal()"
                    class="inline-flex h-9 items-center justify-center rounded-lg bg-rose-600 px-3.5 text-xs font-semibold text-white shadow-sm transition hover:bg-rose-700"
                >
                    Discard &amp; close
                </button>
            </div>
        </div>
    </div>

@if ($canEditBorrowFees ?? false)
    <div id="borrowFeesModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/40 p-4">
        <div class="w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-xl">
            <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-6 py-4">
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Borrowing</p>
                    <h2 class="mt-0.5 text-lg font-semibold text-slate-950">Borrow fees</h2>
                </div>
                <button type="button" onclick="closeBorrowFeesModal()" class="flex h-8 w-8 items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-900" aria-label="Close">
                    <i data-lucide="x" class="h-4 w-4"></i>
                </button>
            </div>
            <form method="POST" action="{{ route('admin.settings.borrow-fees.update') }}">
                @csrf
                <div class="space-y-4 px-6 py-5">
                    <label class="block text-sm font-medium text-slate-700">
                        Late fee per day
                        <span class="mt-2 flex overflow-hidden rounded-lg border border-slate-200 focus-within:border-slate-400 focus-within:ring-4 focus-within:ring-slate-100">
                            <span class="flex items-center bg-slate-50 px-3 text-sm font-semibold text-slate-600">₱</span>
                            <input
                                type="text"
                                inputmode="decimal"
                                name="late_fee_per_day"
                                required
                                data-peso-fee
                                autocomplete="off"
                                value="{{ ($borrowFeeRates['late_fee_per_day'] ?? 0) > 0 ? number_format($borrowFeeRates['late_fee_per_day'], 2) : '' }}"
                                class="w-full border-0 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none"
                            >
                        </span>
                        <span class="mt-1 block text-xs font-normal text-slate-400">Charged for each day past the expected return date.</span>
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        Damage fee
                        <span class="mt-2 flex overflow-hidden rounded-lg border border-slate-200 focus-within:border-slate-400 focus-within:ring-4 focus-within:ring-slate-100">
                            <span class="flex items-center bg-slate-50 px-3 text-sm font-semibold text-slate-600">₱</span>
                            <input
                                type="text"
                                inputmode="decimal"
                                name="damage_fee"
                                required
                                data-peso-fee
                                autocomplete="off"
                                value="{{ ($borrowFeeRates['damage_fee'] ?? 0) > 0 ? number_format($borrowFeeRates['damage_fee'], 2) : '' }}"
                                class="w-full border-0 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none"
                            >
                        </span>
                        <span class="mt-1 block text-xs font-normal text-slate-400">Default fine when an item is returned damaged.</span>
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        Missing item fee
                        <span class="mt-2 flex overflow-hidden rounded-lg border border-slate-200 focus-within:border-slate-400 focus-within:ring-4 focus-within:ring-slate-100">
                            <span class="flex items-center bg-slate-50 px-3 text-sm font-semibold text-slate-600">₱</span>
                            <input
                                type="text"
                                inputmode="decimal"
                                name="missing_fee"
                                required
                                data-peso-fee
                                autocomplete="off"
                                value="{{ ($borrowFeeRates['missing_fee'] ?? 0) > 0 ? number_format($borrowFeeRates['missing_fee'], 2) : '' }}"
                                class="w-full border-0 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none"
                            >
                        </span>
                        <span class="mt-1 block text-xs font-normal text-slate-400">Default fine for missing non-procurement items (procurement items use their unit price).</span>
                    </label>
                </div>
                <div class="flex items-center justify-end gap-2 border-t border-slate-100 px-6 py-4">
                    <button type="button" onclick="closeBorrowFeesModal()" class="rounded-lg px-3.5 py-2.5 text-sm font-medium text-slate-600 transition hover:bg-slate-100">Cancel</button>
                    <button type="submit" class="rounded-lg bg-[#0025cc] px-4 py-2.5 text-sm font-medium text-white transition hover:bg-[#001fad]">Save fees</button>
                </div>
            </form>
        </div>
    </div>
@endif

    {{-- Minimalist Deny Online Borrow Modal --}}
    <div
        id="denyOnlineBorrowModal"
        class="fixed inset-0 z-[100] hidden items-center justify-center bg-black/50 p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="denyOnlineBorrowTitle"
        onclick="if (event.target === this) closeDenyOnlineBorrowModal()"
    >
        <div class="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
            <div class="flex items-start justify-between gap-3 px-6 pt-6 pb-4">
                <div class="flex items-start gap-3">
                    <div class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-rose-50 text-rose-600 ring-1 ring-rose-100">
                        <i data-lucide="x-circle" class="h-4 w-4"></i>
                    </div>
                    <div>
                        <h3 id="denyOnlineBorrowTitle" class="text-[15px] font-semibold tracking-tight text-slate-900">
                            Deny online borrow?
                        </h3>
                        <p id="denyOnlineBorrowSlipLabel" class="mt-0.5 text-xs text-slate-500">
                            This request will be marked as denied and the borrower will be notified.
                        </p>
                    </div>
                </div>
                <button
                    type="button"
                    onclick="closeDenyOnlineBorrowModal()"
                    class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-600"
                    aria-label="Close"
                >
                    <i data-lucide="x" class="h-4 w-4"></i>
                </button>
            </div>

            <div class="px-6 pb-5">
                <div class="flex items-center justify-between mb-1.5">
                    <label for="denyOnlineBorrowReason" class="text-xs font-medium text-slate-700">
                        Reason <span class="font-normal text-slate-400">(optional)</span>
                    </label>
                    <span id="denyOnlineBorrowCounter" class="text-[11px] text-slate-400">0 / 500</span>
                </div>
                <textarea
                    id="denyOnlineBorrowReason"
                    rows="3"
                    maxlength="500"
                    placeholder="Why is this request denied?"
                    oninput="const c = document.getElementById('denyOnlineBorrowCounter'); if (c) c.textContent = this.value.length + ' / 500';"
                    class="w-full resize-none rounded-xl border border-slate-200 bg-slate-50/60 px-3.5 py-2.5 text-sm text-slate-800 placeholder:text-slate-400 outline-none transition focus:border-slate-400 focus:bg-white focus:ring-2 focus:ring-slate-100"
                ></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 border-t border-slate-100 bg-slate-50/50 px-6 py-3.5">
                <button
                    type="button"
                    onclick="closeDenyOnlineBorrowModal()"
                    class="inline-flex h-9 items-center justify-center rounded-lg border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    onclick="confirmDenyOnlineBorrow()"
                    class="inline-flex h-9 items-center justify-center gap-1.5 rounded-lg bg-rose-600 px-4 text-xs font-semibold text-white shadow-sm transition hover:bg-rose-700"
                >
                    Reject request
                </button>
            </div>
        </div>
    </div>

    <script>
        function borrowerPicker(people) {
            const list = Array.isArray(people) ? people : [];
            return {
                people: list,
                mode: 'registered',
                custodianId: '',
                registeredName: '',
                department: '',
                onRegisteredChange() {
                    const id = Number(this.custodianId || 0);
                    const person = this.people.find((row) => Number(row.id) === id);
                    this.registeredName = person ? String(person.name || '') : '';
                    this.department = person
                        ? String(person.department || person.organization || '')
                        : '';
                    if (typeof updateBorrowerCaution === 'function') {
                        updateBorrowerCaution(this.registeredName);
                    }
                },
            };
        }
        window.borrowerPicker = borrowerPicker;

        function borrowEquipmentCart(catalog) {
            return {
                catalog: Array.isArray(catalog) ? catalog : [],
                query: '',
                open: false,
                highlight: 0,
                roomFilter: '',
                cart: [],
                pickerError: '',
                cartError: '',
                liveStatus: '',
                get rooms() {
                    return Array.from(new Set(
                        this.catalog
                            .filter((item) => item.available > 0)
                            .map((item) => String(item.room || '').trim())
                            .filter(Boolean)
                    )).sort((a, b) => a.localeCompare(b));
                },
                get filtered() {
                    const q = String(this.query || '').trim().toLowerCase();
                    const roomVal = String(this.roomFilter || '').trim();
                    return this.catalog
                        .filter((item) => item.available > 0)
                        .filter((item) => !this.cart.some((line) => line.id === item.id))
                        .filter((item) => !roomVal || String(item.room || '').trim() === roomVal)
                        .filter((item) => {
                            if (!q) return true;
                            return [item.name, item.room, item.assetTag, item.serial, item.brand, item.model]
                                .filter(Boolean)
                                .join(' ')
                                .toLowerCase()
                                .includes(q);
                        })
                        .slice(0, 40);
                },
                get totalQty() {
                    return this.cart.reduce((sum, line) => sum + (Number(line.quantity) || 0), 0);
                },
                get badgeText() {
                    if (!this.cart.length) return 'No items selected';
                    const itemLabel = this.cart.length + ' item' + (this.cart.length === 1 ? '' : 's');
                    return this.totalQty > this.cart.length
                        ? (itemLabel + ' · ' + this.totalQty + ' total')
                        : itemLabel;
                },
                inCartQty(id) {
                    const line = this.cart.find((row) => row.id === id);
                    return line ? (Number(line.quantity) || 0) : 0;
                },
                isMaxed(item) {
                    return this.inCartQty(item.id) >= Number(item.available || 0);
                },
                meta(item) {
                    const bits = [];
                    const isBulk = String(item.tracking || '') === 'Bulk' || Number(item.available || 0) > 1;
                    if (isBulk) bits.push('Bulk lot');
                    if (item.assetTag) bits.push(item.assetTag);
                    if (item.serial) bits.push('SN ' + item.serial);
                    const brandModel = [item.brand, item.model].filter(Boolean).join(' ');
                    if (brandModel) bits.push(brandModel);
                    if (item.room) bits.push(item.room);
                    if (isBulk) bits.push(item.available + ' available');
                    const pending = Number(item.pending || 0);
                    if (pending > 0) bits.push(pending + ' pending');
                    return bits.join(' · ');
                },
                announce(message) {
                    this.liveStatus = '';
                    this.$nextTick(() => {
                        this.liveStatus = message || '';
                    });
                },
                openList() {
                    this.pickerError = '';
                    this.highlight = 0;
                    this.open = true;
                    this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
                },
                reset() {
                    this.query = '';
                    this.roomFilter = '';
                    this.open = false;
                    this.highlight = 0;
                    this.cart = [];
                    this.pickerError = '';
                    this.cartError = '';
                    this.liveStatus = '';
                },
                move(delta) {
                    if (!this.open) {
                        this.openList();
                        return;
                    }
                    if (!this.filtered.length) return;
                    this.highlight = (this.highlight + delta + this.filtered.length) % this.filtered.length;
                    this.$nextTick(() => {
                        const el = document.getElementById('adminBorrowOpt-' + this.highlight);
                        if (el) el.scrollIntoView({ block: 'nearest' });
                    });
                },
                selectHighlighted() {
                    if (!this.open || !this.filtered.length) return;
                    this.addItem(this.filtered[this.highlight] || this.filtered[0]);
                },
                addItem(item) {
                    this.pickerError = '';
                    if (!item || item.available < 1) {
                        this.pickerError = 'This item is not available right now.';
                        return;
                    }
                    const existing = this.cart.find((line) => line.id === item.id);
                    if (existing) {
                        const current = Number(existing.quantity) || 1;
                        if (current >= existing.available) {
                            this.pickerError = 'All available units of ' + existing.name + ' (' + existing.available + ') are already added.';
                            this.open = false;
                            return;
                        }
                        existing.quantity = current + 1;
                        this.announce('Increased ' + existing.name + ' to ' + existing.quantity + ' of ' + existing.available + '.');
                    } else {
                        this.cart.push({
                            id: item.id,
                            name: item.name,
                            room: item.room,
                            assetTag: item.assetTag,
                            serial: item.serial || '',
                            brand: item.brand || '',
                            model: item.model || '',
                            tracking: item.tracking,
                            available: item.available,
                            pending: Number(item.pending || 0),
                            quantity: 1,
                            condition: '',
                        });
                        this.announce('Added ' + item.name + '.');
                    }
                    this.query = '';
                    this.highlight = 0;
                    this.open = false;
                    this.cartError = '';
                    this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
                },
                stepLine(line, delta) {
                    const max = Math.max(1, Number(line.available) || 1);
                    const current = Math.max(1, parseInt(String(line.quantity ?? 1), 10) || 1);
                    const next = Math.min(max, Math.max(1, current + delta));
                    if (next === current) return;
                    line.quantity = next;
                    this.announce(line.name + ' quantity set to ' + next + '.');
                },
                clampLine(line, finalize = true) {
                    const digits = String(line.quantity ?? '').replace(/\D/g, '');
                    const max = Math.max(1, Number(line.available) || 1);
                    if (digits === '') {
                        line.quantity = finalize ? 1 : '';
                        return;
                    }
                    let qty = parseInt(digits, 10);
                    if (qty > max) qty = max;
                    if (finalize && qty < 1) qty = 1;
                    line.quantity = qty < 1 ? '' : qty;
                },
                removeLine(index) {
                    const removed = this.cart[index];
                    this.cart.splice(index, 1);
                    if (removed) {
                        this.announce('Removed ' + removed.name + '.');
                    }
                    this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
                },
                focusInvalidField(el, message) {
                    this.cartError = message || 'Please complete the required fields.';
                    if (!el) return;
                    try {
                        el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    } catch (e) { /* ignore */ }
                    this.$nextTick(() => {
                        try { el.focus({ preventScroll: false }); } catch (err) { el.focus?.(); }
                        if (typeof el.reportValidity === 'function') {
                            el.reportValidity();
                        }
                    });
                },
                prepareSubmit(event) {
                    this.cartError = '';
                    if (!this.cart.length) {
                        event.preventDefault();
                        this.focusInvalidField(
                            document.getElementById('adminBorrowSearch'),
                            'Add at least one equipment item.'
                        );
                        return;
                    }
                    for (const line of this.cart) {
                        this.clampLine(line);
                        if (line.quantity > line.available) {
                            event.preventDefault();
                            this.cartError = line.name + ' exceeds available quantity.';
                            return;
                        }
                    }

                    const borrowerSelect = document.getElementById('borrowerRegistered');
                    const borrowerInput = document.querySelector('#borrowModal [name="borrowing_borrower_name"]');
                    const borrowerName = String(borrowerInput?.value || '').trim();
                    const custodianId = String(borrowerSelect?.value || '').trim();
                    if (!custodianId || !borrowerName) {
                        event.preventDefault();
                        this.focusInvalidField(
                            borrowerSelect,
                            'Select a faculty or staff account.'
                        );
                        return;
                    }

                    const requiredFields = [
                        { id: 'borrowDate', message: 'Enter the borrow date.' },
                        { id: 'borrowExpectedReturn', message: 'Enter the expected return date.' },
                        { id: 'borrowPurpose', message: 'Enter the purpose of this borrow.' },
                    ];
                    for (const field of requiredFields) {
                        const el = document.getElementById(field.id);
                        const value = String(el?.value || '').trim();
                        if (!el || !value) {
                            event.preventDefault();
                            this.focusInvalidField(el, field.message);
                            return;
                        }
                    }

                    const bTimeVal = document.getElementById('borrowTimePart')?.value || '';
                    const rTimeVal = document.getElementById('borrowReturnTimePart')?.value || '';
                    if (bTimeVal && (bTimeVal < '09:00' || bTimeVal > '17:00')) {
                        event.preventDefault();
                        this.focusInvalidField(
                            document.getElementById('borrowTimePart'),
                            'Claim / borrow time must be between 9:00 AM and 5:00 PM.'
                        );
                        return;
                    }
                    if (rTimeVal && (rTimeVal < '09:00' || rTimeVal > '17:00')) {
                        event.preventDefault();
                        this.focusInvalidField(
                            document.getElementById('borrowReturnTimePart'),
                            'Expected return time must be between 9:00 AM and 5:00 PM.'
                        );
                        return;
                    }

                    const borrowDate = document.getElementById('borrowDate')?.value || '';
                    const expectedReturn = document.getElementById('borrowExpectedReturn')?.value || '';
                    const parseDt = (v) => v ? new Date(/^\d{4}-\d{2}-\d{2}$/.test(v) ? v + 'T00:00:00' : v) : null;
                    const borrowAt = parseDt(borrowDate);
                    const returnAt = parseDt(expectedReturn);
                    const today = new Date();
                    today.setHours(0, 0, 0, 0);
                    if (!borrowAt || Number.isNaN(borrowAt.getTime()) || !returnAt || Number.isNaN(returnAt.getTime())) {
                        event.preventDefault();
                        this.focusInvalidField(
                            document.getElementById('borrowDate'),
                            'Enter a valid borrow / return date and time.'
                        );
                        return;
                    }
                    if (borrowAt < today) {
                        event.preventDefault();
                        this.focusInvalidField(
                            document.getElementById('borrowDate'),
                            'Borrow date cannot be in the past.'
                        );
                        return;
                    }
                    if (returnAt < borrowAt) {
                        event.preventDefault();
                        this.focusInvalidField(
                            document.getElementById('borrowExpectedReturn'),
                            'Expected return must be on or after the borrow date and time.'
                        );
                        return;
                    }
                    const maxReturn = new Date(borrowAt.getTime() + (30 * 24 * 60 * 60 * 1000));
                    if (returnAt > maxReturn) {
                        event.preventDefault();
                        this.focusInvalidField(
                            document.getElementById('borrowExpectedReturn'),
                            'Expected return cannot be more than 30 days after the borrow date.'
                        );
                        return;
                    }

                    const form = event.target;
                    if (form?.dataset?.borrowCautionAccepted === '1') {
                        delete form.dataset.borrowCautionAccepted;
                        return;
                    }

                    const caution = typeof findBorrowerCaution === 'function'
                        ? findBorrowerCaution(borrowerName)
                        : null;
                    const overdue = Number(caution?.overdue || 0);
                    const open = Number(caution?.open || 0);
                    if (overdue > 0) {
                        event.preventDefault();
                        const ask = typeof window.purConfirm === 'function'
                            ? window.purConfirm({
                                title: 'Preventive caution',
                                text: 'This borrower has ' + overdue + ' overdue '
                                    + (overdue === 1 ? 'item' : 'items')
                                    + (open > 0 ? (' and ' + open + ' still out') : '')
                                    + '. Clear returns first, or continue lending anyway?',
                                confirmText: 'Continue lending',
                                cancelText: 'Go back',
                                kind: 'caution',
                            })
                            : Promise.resolve(window.confirm(
                                'Preventive caution: this borrower has ' + overdue +
                                ' overdue item(s) still out. Continue lending anyway?'
                            ));

                        ask.then((ok) => {
                            if (!ok) {
                                this.cartError = 'Borrow cancelled — clear overdue returns first, or continue lending.';
                                return;
                            }
                            form.dataset.borrowCautionAccepted = '1';
                            if (typeof form.requestSubmit === 'function') {
                                form.requestSubmit();
                            } else {
                                form.submit();
                            }
                        });
                    }
                },
            };
        }

        window.borrowEquipmentCart = borrowEquipmentCart;

        const borrowerCautions = @json($borrowerCautions ?? []);

        function findBorrowerCaution(name) {
            const needle = String(name || '').trim().toLowerCase();
            if (!needle) return null;
            if (borrowerCautions[name]) return borrowerCautions[name];
            const key = Object.keys(borrowerCautions).find((k) => k.trim().toLowerCase() === needle);
            return key ? borrowerCautions[key] : null;
        }

        function updateBorrowerCaution(name) {
            const banner = document.getElementById('borrowerCautionBanner');
            if (!banner) return;
            const caution = findBorrowerCaution(name);
            const overdue = Number(caution?.overdue || 0);
            const open = Number(caution?.open || 0);

            if (overdue > 0) {
                banner.className = 'rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-3 text-sm text-rose-800';
                banner.innerHTML =
                    '<div class="flex items-start gap-2">' +
                    '<i data-lucide="alert-triangle" class="mt-0.5 h-4 w-4 shrink-0"></i>' +
                    '<div><p class="font-semibold">Preventive caution</p>' +
                    '<p class="mt-0.5 text-xs leading-5">This borrower has <strong>' + overdue + '</strong> overdue ' +
                    (overdue === 1 ? 'item' : 'items') +
                    ' and <strong>' + open + '</strong> still out. Clear returns before lending more equipment.</p></div></div>';
                banner.classList.remove('hidden');
            } else if (open > 0) {
                banner.className = 'rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-3 text-sm text-amber-900';
                banner.innerHTML =
                    '<div class="flex items-start gap-2">' +
                    '<i data-lucide="clock-3" class="mt-0.5 h-4 w-4 shrink-0"></i>' +
                    '<div><p class="font-semibold">Open borrows</p>' +
                    '<p class="mt-0.5 text-xs leading-5">This borrower already has <strong>' + open + '</strong> ' +
                    (open === 1 ? 'item' : 'items') +
                    ' still borrowed. Confirm they can take more before continuing.</p></div></div>';
                banner.classList.remove('hidden');
            } else {
                banner.className = 'hidden rounded-xl border px-3.5 py-3 text-sm';
                banner.innerHTML = '';
            }
            if (window.lucide) window.lucide.createIcons();
        }

        function toLocalDatePart(date) {
            const pad = (n) => String(n).padStart(2, '0');
            return date.getFullYear()
                + '-' + pad(date.getMonth() + 1)
                + '-' + pad(date.getDate());
        }

        function toLocalTimePart(date) {
            const pad = (n) => String(n).padStart(2, '0');
            return pad(date.getHours()) + ':' + pad(date.getMinutes());
        }

        function syncBorrowScheduleDates() {
            const bDate = document.getElementById('borrowDatePart');
            const bTime = document.getElementById('borrowTimePart');
            const rDate = document.getElementById('borrowReturnDatePart');
            const rTime = document.getElementById('borrowReturnTimePart');
            const borrowHidden = document.getElementById('borrowDate');
            const expectedHidden = document.getElementById('borrowExpectedReturn');
            if (!bDate || !rDate || !borrowHidden || !expectedHidden) return;

            const bDateVal = String(bDate.value || '').trim();
            if (bDateVal) {
                rDate.min = bDateVal;
                if (rDate.value && rDate.value < bDateVal) {
                    rDate.value = bDateVal;
                }
                if (rDate.value === bDateVal && bTime?.value && rTime?.value && rTime.value < bTime.value) {
                    rTime.value = bTime.value;
                }
            } else {
                rDate.removeAttribute('min');
            }

            borrowHidden.value = bDateVal ? (bDateVal + 'T' + (bTime?.value || '00:00')) : '';
            const rDateVal = String(rDate.value || '').trim();
            expectedHidden.value = rDateVal ? (rDateVal + 'T' + (rTime?.value || '23:59')) : '';
        }

        function clampAdminOfficeTime(hm) {
            const val = String(hm || '').trim();
            if (!/^\d{2}:\d{2}$/.test(val)) return '09:00';
            if (val <= '09:00') return '09:00';
            if (val >= '17:00') return '17:00';
            const [hStr, mStr] = val.split(':');
            let h = Number(hStr);
            let m = Number(mStr);
            if (m === 0) return String(h).padStart(2, '0') + ':00';
            if (m <= 30) return String(h).padStart(2, '0') + ':30';
            h += 1;
            if (h >= 17) return '17:00';
            return String(h).padStart(2, '0') + ':00';
        }

        function seedBorrowScheduleDefaults() {
            const bDate = document.getElementById('borrowDatePart');
            const bTime = document.getElementById('borrowTimePart');
            const rDate = document.getElementById('borrowReturnDatePart');
            const rTime = document.getElementById('borrowReturnTimePart');
            if (!bDate || !rDate) return;

            const now = new Date();
            now.setSeconds(0, 0);
            const later = new Date(now.getTime() + (1 * 24 * 60 * 60 * 1000));

            if (!bDate.value) bDate.value = toLocalDatePart(now);
            if (bTime && !bTime.value) bTime.value = clampAdminOfficeTime(toLocalTimePart(now));
            if (!rDate.value) rDate.value = toLocalDatePart(later);
            if (rTime && !rTime.value) rTime.value = '17:00';
            bDate.min = toLocalDatePart(now);
            syncBorrowScheduleDates();
        }

        function openBorrowModal(preselectEquipmentId = null) {
            const modal = document.getElementById("borrowModal");
            if (!modal) return;
            const cartData = modal._x_dataStack?.[0];
            if (cartData?.reset) {
                cartData.reset();
            }
            if (preselectEquipmentId && cartData && typeof cartData.addItem === 'function') {
                const match = (cartData.catalog || []).find((item) => Number(item.id) === Number(preselectEquipmentId));
                if (match) {
                    cartData.addItem(match);
                }
            }
            const nameInput = document.querySelector('#borrowModal [name="borrowing_borrower_name"]');
            if (typeof updateBorrowerCaution === 'function') {
                updateBorrowerCaution(nameInput?.value || '');
            }
            modal.classList.remove("hidden");
            modal.classList.add("flex");
            document.body.style.overflow = 'hidden';
            seedBorrowScheduleDefaults();
            if (window.lucide) window.lucide.createIcons();
        }

        function closeBorrowModal() {
            const modal = document.getElementById("borrowModal");
            if (!modal) return;
            modal.classList.add("hidden");
            modal.classList.remove("flex");
            document.body.style.overflow = '';
            if (modal._x_dataStack?.[0]?.reset) {
                modal._x_dataStack[0].reset();
            }
            updateBorrowerCaution('');
        }

        let pendingDenyBorrowForm = null;

        window.closeDenyOnlineBorrowModal = function () {
            const modal = document.getElementById('denyOnlineBorrowModal');
            if (!modal) return;
            modal.classList.add('hidden');
            modal.classList.remove('flex');
            pendingDenyBorrowForm = null;
            document.body.style.overflow = '';
        };

        window.confirmDenyOnlineBorrow = function () {
            if (!pendingDenyBorrowForm) {
                closeDenyOnlineBorrowModal();
                return;
            }
            const form = pendingDenyBorrowForm;
            const textarea = document.getElementById('denyOnlineBorrowReason');
            const reason = String(textarea?.value || '').trim();
            const reasonInput = form.querySelector('input[name="reason"]');
            if (reasonInput) reasonInput.value = reason;
            closeDenyOnlineBorrowModal();
            form.submit();
        };

        window.submitDenyOnlineBorrow = function (event, slipNo) {
            event.preventDefault();
            const form = event.target;
            const modal = document.getElementById('denyOnlineBorrowModal');
            if (!modal) return false;

            pendingDenyBorrowForm = form;
            const textarea = document.getElementById('denyOnlineBorrowReason');
            const counter = document.getElementById('denyOnlineBorrowCounter');
            const subtitle = document.getElementById('denyOnlineBorrowSlipLabel');
            if (textarea) textarea.value = '';
            if (counter) counter.textContent = '0 / 500';
            if (subtitle) {
                subtitle.textContent = slipNo
                    ? ('Slip ' + slipNo + ' will be marked as denied.')
                    : 'This request will be marked as denied.';
            }

            modal.classList.remove('hidden');
            modal.classList.add('flex');
            document.body.style.overflow = 'hidden';
            if (window.lucide) window.lucide.createIcons();
            setTimeout(() => textarea?.focus(), 40);
            return false;
        };

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                const modal = document.getElementById('denyOnlineBorrowModal');
                if (modal && !modal.classList.contains('hidden')) {
                    closeDenyOnlineBorrowModal();
                }
            }
        });


        const borrowFeeRates = @json(\App\Support\BorrowingFees::rates());

        function peso(amount) {
            const value = Number(amount) || 0;
            return '₱' + value.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function returnDaysLate(expectedReturn) {
            if (!expectedReturn) return 0;
            const raw = String(expectedReturn).trim().replace(' ', 'T');
            const due = new Date(raw);
            if (Number.isNaN(due.getTime())) return 0;
            due.setHours(0, 0, 0, 0);
            const today = new Date();
            today.setHours(0, 0, 0, 0);
            if (today <= due) return 0;
            return Math.round((today - due) / 86400000);
        }

        let returnUniquenessLines = [];

        function returnOutstanding() {
            return Math.max(1, Number(document.getElementById('returnModal')?.dataset.outstanding || 1));
        }

        function readReturnCount(input, fallback, max) {
            if (!input || String(input.value).trim() === '') return fallback;
            const value = Math.floor(Number(input.value));
            if (!Number.isFinite(value)) return fallback;
            return Math.min(max, Math.max(0, value));
        }

        let returnUnitItems = [];
        const returnStorageRooms = @json(($returnStorageRooms ?? collect())->map(fn ($r) => ['id' => (int) $r->room_id, 'name' => (string) $r->room_name])->values()->all());
        let returnUnitState = {};

        function defaultStorageRoomId() {
            return returnStorageRooms.length ? String(returnStorageRooms[0].id) : '';
        }

        function defaultStorageRoomName() {
            return returnStorageRooms.length ? returnStorageRooms[0].name : 'Storage Room';
        }

        function isStorageRoomId(roomId) {
            return returnStorageRooms.some((r) => String(r.id) === String(roomId));
        }

        function effectiveReturnUnits() {
            if (returnUnitItems.length) {
                return returnUnitItems;
            }
            const modal = document.getElementById('returnModal');
            const fallbackFromId = Number(modal?.dataset.fromRoomId || 0);
            const fallbackFromName = String(modal?.dataset.fromRoom || '').trim();
            return returnUniquenessLines.map((line, idx) => ({
                key: '0:' + idx,
                name: document.getElementById('returnEquipmentName')?.innerText || 'Equipment',
                label: line,
                unit_cost: 0,
                from_room_id: fallbackFromId,
                from_room: fallbackFromName,
            }));
        }

        function isUnitSelectedForReturn(unitKey) {
            const st = returnUnitState[unitKey];
            return st ? (st.selected !== false) : true;
        }

        function getSelectedReturnUnits() {
            return effectiveReturnUnits().filter((u) => isUnitSelectedForReturn(u.key));
        }

        function getReturnKeysByCondition(condition) {
            return getSelectedReturnUnits()
                .filter((u) => (returnUnitState[u.key]?.condition || 'Good') === condition)
                .map((u) => u.key);
        }

        function toggleReturnUnitSelected(unit, checked) {
            const state = returnUnitState[unit.key] || {
                selected: true,
                condition: 'Good',
                roomId: Number(unit.from_room_id || 0) > 0 ? String(unit.from_room_id) : defaultStorageRoomId(),
                damageFine: defaultUnitDamageFine(),
                missingFine: defaultUnitMissingFine(unit),
            };
            state.selected = !!checked;
            returnUnitState[unit.key] = state;
            renderReturnUnitCards();
            syncReturnQuantities(false);
        }

        function defaultUnitDamageFine() {
            return Math.round(Math.max(0, Number(borrowFeeRates.damage_fee || 0)) * 100) / 100;
        }

        function defaultUnitMissingFine(unit) {
            const unitCost = unit?.is_procurement ? Number(unit?.unit_cost || 0) : 0;
            if (unitCost > 0) {
                return Math.round(unitCost * 100) / 100;
            }
            return Math.round(Math.max(0, Number(borrowFeeRates.missing_fee || 0)) * 100) / 100;
        }

        function setReturnUnitCondition(unit, condition) {
            const state = returnUnitState[unit.key] || {
                condition: 'Good',
                roomId: '',
                damageFine: defaultUnitDamageFine(),
                missingFine: defaultUnitMissingFine(unit),
            };
            state.condition = condition;
            if (state.damageFine === undefined || state.damageFine === null || Number.isNaN(Number(state.damageFine))) {
                state.damageFine = defaultUnitDamageFine();
            }
            if (state.missingFine === undefined || state.missingFine === null || Number.isNaN(Number(state.missingFine))) {
                state.missingFine = defaultUnitMissingFine(unit);
            }
            if (condition === 'Good') {
                const fromId = Number(unit.from_room_id || 0);
                state.roomId = fromId > 0 ? String(fromId) : defaultStorageRoomId();
            } else if (condition === 'Damaged') {
                state.roomId = isStorageRoomId(state.roomId) ? state.roomId : defaultStorageRoomId();
            } else {
                state.roomId = '';
            }
            returnUnitState[unit.key] = state;

            const damagedCount = getReturnKeysByCondition('Damaged').length;
            const missingCount = getReturnKeysByCondition('Missing').length;
            const minNeeded = damagedCount + missingCount;
            const qtyInput = document.getElementById('returnQuantity');
            const max = returnOutstanding();
            if (qtyInput && minNeeded > Number(qtyInput.value || 0)) {
                qtyInput.value = String(Math.min(max, minNeeded));
            }

            renderReturnUnitCards();
            syncReturnQuantities(false);
        }

        function formatFineInputValue(amount) {
            const num = Number(amount);
            if (!Number.isFinite(num) || num < 0) return '0.00';
            return num.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function setReturnUnitFine(unit, kind, rawVal) {
            if (!returnUnitState[unit.key]) {
                returnUnitState[unit.key] = {
                    condition: kind === 'damage' ? 'Damaged' : 'Missing',
                    roomId: kind === 'damage' ? defaultStorageRoomId() : '',
                    damageFine: defaultUnitDamageFine(),
                    missingFine: defaultUnitMissingFine(unit),
                };
            }
            const cleaned = String(rawVal || '').replace(/[^0-9.]/g, '');
            const parsed = Number(cleaned);
            const safe = Number.isFinite(parsed) && parsed >= 0 ? Math.round(parsed * 100) / 100 : 0;
            if (kind === 'damage') {
                returnUnitState[unit.key].damageFine = safe;
            } else {
                returnUnitState[unit.key].missingFine = safe;
            }
            syncReturnHiddenInputs();
            refreshReturnFees();
        }

        function computeUnitDamageFine(unit, state) {
            if (state && state.damageFine !== undefined && state.damageFine !== null && !Number.isNaN(Number(state.damageFine))) {
                return Math.max(0, Number(state.damageFine));
            }
            return defaultUnitDamageFine();
        }

        function computeUnitMissingFine(unit, state) {
            if (state && state.missingFine !== undefined && state.missingFine !== null && !Number.isNaN(Number(state.missingFine))) {
                return Math.max(0, Number(state.missingFine));
            }
            return defaultUnitMissingFine(unit);
        }

        function setReturnUnitRoom(unitKey, roomId) {
            if (!returnUnitState[unitKey]) {
                returnUnitState[unitKey] = { condition: 'Good', roomId: '' };
            }
            returnUnitState[unitKey].roomId = String(roomId || '');
            syncReturnHiddenInputs();
        }

        function syncReturnHiddenInputs() {
            const container = document.getElementById('returnHiddenUnitInputs');
            if (!container) return;
            container.replaceChildren();

            const units = effectiveReturnUnits();
            units.forEach((unit) => {
                const state = returnUnitState[unit.key] || {
                    selected: true,
                    condition: 'Good',
                    roomId: defaultStorageRoomId(),
                    damageFine: defaultUnitDamageFine(),
                    missingFine: defaultUnitMissingFine(unit),
                };
                if (state.selected === false) {
                    return;
                }
                const selInput = document.createElement('input');
                selInput.type = 'hidden';
                selInput.name = 'selected_units[]';
                selInput.value = unit.key;
                container.appendChild(selInput);

                if (state.condition === 'Damaged') {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'damaged_units[]';
                    input.value = unit.key;
                    container.appendChild(input);

                    const fineInput = document.createElement('input');
                    fineInput.type = 'hidden';
                    fineInput.name = 'damaged_unit_fines[' + unit.key + ']';
                    fineInput.value = computeUnitDamageFine(unit, state).toFixed(2);
                    container.appendChild(fineInput);
                } else if (state.condition === 'Missing') {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'missing_units[]';
                    input.value = unit.key;
                    container.appendChild(input);

                    const fineInput = document.createElement('input');
                    fineInput.type = 'hidden';
                    fineInput.name = 'missing_unit_fines[' + unit.key + ']';
                    fineInput.value = computeUnitMissingFine(unit, state).toFixed(2);
                    container.appendChild(fineInput);
                }
                if (state.condition !== 'Missing' && state.roomId) {
                    const roomInput = document.createElement('input');
                    roomInput.type = 'hidden';
                    roomInput.name = 'unit_return_rooms[' + unit.key + ']';
                    roomInput.value = state.roomId;
                    container.appendChild(roomInput);
                }
            });

            const fallbackRoomInput = document.getElementById('returnRoom');
            if (fallbackRoomInput) {
                const firstPhysical = units.find((u) => (returnUnitState[u.key]?.condition || 'Good') !== 'Missing');
                fallbackRoomInput.value = (firstPhysical && returnUnitState[firstPhysical.key]?.roomId) || defaultStorageRoomId();
            }
        }

        function renderReturnUnitCards() {
            const list = document.getElementById('returnUnitCards');
            if (!list) return;
            list.replaceChildren();

            const units = effectiveReturnUnits();
            const showCheckboxes = units.length > 1;
            const damageRate = Number(borrowFeeRates.damage_fee || 0);

            units.forEach((unit) => {
                const state = returnUnitState[unit.key] || {
                    selected: true,
                    condition: 'Good',
                    roomId: Number(unit.from_room_id || 0) > 0 ? String(unit.from_room_id) : defaultStorageRoomId(),
                    damageFine: defaultUnitDamageFine(),
                    missingFine: defaultUnitMissingFine(unit),
                };
                if (state.selected === undefined) state.selected = true;
                returnUnitState[unit.key] = state;
                const isSelected = state.selected !== false;

                const card = document.createElement('div');
                card.className = 'rounded-xl border p-3.5 transition ' + (
                    !isSelected
                        ? 'border-dashed border-slate-200 bg-slate-50/70 opacity-65'
                        : state.condition === 'Missing'
                            ? 'border-rose-200 bg-rose-50/35'
                            : state.condition === 'Damaged'
                                ? 'border-amber-200 bg-amber-50/35'
                                : 'border-slate-200 bg-white'
                );

                // Top row: optional checkbox + equipment name/tag + 3-way condition toggle (or Still out badge)
                const top = document.createElement('div');
                top.className = 'flex items-start justify-between gap-3';

                const leftWrap = document.createElement('div');
                leftWrap.className = 'flex min-w-0 flex-1 items-start gap-2.5';

                if (showCheckboxes) {
                    const cb = document.createElement('input');
                    cb.type = 'checkbox';
                    cb.checked = isSelected;
                    cb.className = 'mt-0.5 h-4 w-4 shrink-0 cursor-pointer rounded border-slate-300 text-[#0025cc] focus:ring-[#0025cc]/30';
                    cb.title = isSelected ? 'Uncheck if item is not being returned today' : 'Check to include this item in today\'s return';
                    cb.addEventListener('change', (e) => toggleReturnUnitSelected(unit, e.target.checked));
                    leftWrap.appendChild(cb);
                }

                const info = document.createElement('div');
                info.className = 'min-w-0 flex-1';

                const title = document.createElement('p');
                title.className = 'truncate text-[13px] font-semibold text-slate-900';
                title.textContent = unit.name || unit.label || 'Equipment';
                title.title = (unit.name ? (unit.name + ' · ') : '') + (unit.label || '');
                info.appendChild(title);

                // Concise metadata line (tag/serial + borrowed-from room)
                const metaParts = [];
                if (unit.label && unit.label !== unit.name) {
                    const cleanLabel = String(unit.label)
                        .replace(/^Tag\s+/i, '')
                        .replace(/\s*·\s*QR\s+.*$/i, '')
                        .trim();
                    if (cleanLabel) metaParts.push(cleanLabel);
                }
                if (unit.from_room) metaParts.push(unit.from_room);
                if (metaParts.length) {
                    const sub = document.createElement('p');
                    sub.className = 'mt-0.5 truncate text-[11px] text-slate-500';
                    sub.textContent = metaParts.join(' · ');
                    sub.title = metaParts.join(' · ');
                    info.appendChild(sub);
                }

                // Highlighted procurement price badge (only when from procurement)
                const unitCost = unit.is_procurement ? Number(unit.unit_cost || 0) : 0;
                if (isSelected && unit.is_procurement && unitCost > 0) {
                    const priceRow = document.createElement('div');
                    priceRow.className = 'mt-2';
                    const pricePill = document.createElement('span');
                    pricePill.className = 'inline-flex items-center gap-1.5 rounded-md bg-blue-50 px-2 py-0.5 text-[11px] font-semibold text-[#0025cc] ring-1 ring-blue-200/80 tabular-nums';
                    pricePill.textContent = 'Procurement price: ' + peso(unitCost);
                    priceRow.appendChild(pricePill);
                    info.appendChild(priceRow);
                }
                leftWrap.appendChild(info);
                top.appendChild(leftWrap);

                if (!isSelected) {
                    const stillOut = document.createElement('span');
                    stillOut.className = 'inline-flex shrink-0 items-center rounded-md bg-slate-200/70 px-2 py-0.5 text-[11px] font-semibold text-slate-600';
                    stillOut.textContent = 'Still out';
                    top.appendChild(stillOut);
                    card.appendChild(top);
                    list.appendChild(card);
                    return;
                }

                const toggleWrap = document.createElement('div');
                toggleWrap.className = 'inline-flex shrink-0 items-center rounded-lg bg-slate-100 p-0.5 text-[11px] font-medium';
                ['Good', 'Damaged', 'Missing'].forEach((cond) => {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    const active = state.condition === cond;
                    btn.className = 'rounded-md px-2.5 py-1 transition ' + (
                        active
                            ? (cond === 'Good'
                                ? 'bg-white text-emerald-700 shadow-sm ring-1 ring-emerald-200'
                                : cond === 'Damaged'
                                    ? 'bg-white text-amber-700 shadow-sm ring-1 ring-amber-200'
                                    : 'bg-white text-rose-700 shadow-sm ring-1 ring-rose-200')
                            : 'text-slate-500 hover:text-slate-800'
                    );
                    btn.textContent = cond;
                    btn.addEventListener('click', () => setReturnUnitCondition(unit, cond));
                    toggleWrap.appendChild(btn);
                });
                top.appendChild(toggleWrap);
                card.appendChild(top);

                // Bottom row: clean 2-sided destination + fine input
                const destRow = document.createElement('div');
                destRow.className = 'mt-3 flex flex-wrap items-center justify-between gap-2.5 border-t border-slate-200/60 pt-2.5';

                if (state.condition === 'Good') {
                    const lbl = document.createElement('span');
                    lbl.className = 'text-[11px] font-medium text-slate-500';
                    lbl.textContent = 'Return to';
                    destRow.appendChild(lbl);

                    const sel = document.createElement('select');
                    sel.className = 'min-w-[200px] flex-1 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-xs font-medium text-slate-800 outline-none transition focus:border-slate-400 focus:bg-white';

                    const fromId = Number(unit.from_room_id || 0);
                    if (fromId > 0 && unit.from_room && !isStorageRoomId(fromId)) {
                        const optFrom = document.createElement('option');
                        optFrom.value = String(fromId);
                        optFrom.textContent = unit.from_room + ' (Borrowed from)';
                        sel.appendChild(optFrom);
                    }
                    returnStorageRooms.forEach((sr) => {
                        const opt = document.createElement('option');
                        opt.value = String(sr.id);
                        opt.textContent = sr.name + ' (Storage)';
                        sel.appendChild(opt);
                    });

                    if (state.roomId && Array.from(sel.options).some((o) => o.value === String(state.roomId))) {
                        sel.value = String(state.roomId);
                    } else if (sel.options.length > 0) {
                        state.roomId = sel.options[0].value;
                        sel.value = state.roomId;
                    }
                    sel.addEventListener('change', () => setReturnUnitRoom(unit.key, sel.value));
                    destRow.appendChild(sel);
                } else if (state.condition === 'Damaged') {
                    const left = document.createElement('div');
                    left.className = 'flex min-w-0 flex-1 items-center gap-2';

                    if (returnStorageRooms.length > 1) {
                        const dot = document.createElement('span');
                        dot.className = 'h-2 w-2 shrink-0 rounded-full bg-amber-500';
                        left.appendChild(dot);

                        const sel = document.createElement('select');
                        sel.className = 'min-w-0 flex-1 rounded-lg border border-amber-200 bg-white px-2 py-1 text-xs font-medium text-slate-800 outline-none';
                        returnStorageRooms.forEach((sr) => {
                            const opt = document.createElement('option');
                            opt.value = String(sr.id);
                            opt.textContent = 'Under Maintenance → ' + sr.name;
                            sel.appendChild(opt);
                        });
                        sel.value = isStorageRoomId(state.roomId) ? String(state.roomId) : defaultStorageRoomId();
                        state.roomId = sel.value;
                        sel.addEventListener('change', () => setReturnUnitRoom(unit.key, sel.value));
                        left.appendChild(sel);
                    } else {
                        const dot = document.createElement('span');
                        dot.className = 'h-2 w-2 shrink-0 rounded-full bg-amber-500';
                        left.appendChild(dot);

                        const txt = document.createElement('span');
                        txt.className = 'truncate text-xs font-medium text-amber-900';
                        txt.textContent = 'Under Maintenance · ' + defaultStorageRoomName();
                        left.appendChild(txt);
                    }
                    destRow.appendChild(left);

                    const unitDamageFine = computeUnitDamageFine(unit, state);
                    const right = document.createElement('div');
                    right.className = 'flex shrink-0 items-center gap-1.5';
                    const fineLbl = document.createElement('span');
                    fineLbl.className = 'text-[11px] font-medium text-amber-800/80';
                    fineLbl.textContent = 'Fine';
                    right.appendChild(fineLbl);

                    const fineWrap = document.createElement('label');
                    fineWrap.className = 'inline-flex items-center overflow-hidden rounded-lg border border-amber-200 bg-white focus-within:border-amber-400 focus-within:ring-2 focus-within:ring-amber-100';
                    const prefix = document.createElement('span');
                    prefix.className = 'bg-amber-50 px-2 py-1 text-xs font-semibold text-amber-800';
                    prefix.textContent = '₱';
                    const fineInput = document.createElement('input');
                    fineInput.type = 'text';
                    fineInput.inputMode = 'decimal';
                    fineInput.autocomplete = 'off';
                    fineInput.value = formatFineInputValue(unitDamageFine);
                    fineInput.className = 'w-28 border-0 bg-white px-2.5 py-1 text-right text-xs font-semibold tabular-nums text-slate-900 outline-none';
                    fineInput.title = unitCost > 0
                        ? ('Damage fine (Procurement price: ' + peso(unitCost) + ')')
                        : 'Damage fine';
                    fineInput.addEventListener('focus', (e) => {
                        const parsed = parsePesoString(e.target.value);
                        if (!Number.isNaN(parsed)) {
                            e.target.value = String(parsed);
                        }
                    });
                    fineInput.addEventListener('input', (e) => setReturnUnitFine(unit, 'damage', e.target.value));
                    fineInput.addEventListener('blur', (e) => {
                        e.target.value = formatFineInputValue(computeUnitDamageFine(unit, returnUnitState[unit.key]));
                    });
                    fineWrap.appendChild(prefix);
                    fineWrap.appendChild(fineInput);
                    right.appendChild(fineWrap);
                    destRow.appendChild(right);
                } else {
                    const left = document.createElement('div');
                    left.className = 'flex min-w-0 flex-1 items-center gap-2';
                    const dot = document.createElement('span');
                    dot.className = 'h-2 w-2 shrink-0 rounded-full bg-rose-500';
                    left.appendChild(dot);

                    const txt = document.createElement('span');
                    txt.className = 'truncate text-xs font-medium text-rose-800';
                    txt.textContent = 'Missing · No return location';
                    left.appendChild(txt);
                    destRow.appendChild(left);

                    const unitMissingFine = computeUnitMissingFine(unit, state);
                    const right = document.createElement('div');
                    right.className = 'flex shrink-0 items-center gap-1.5';
                    const fineLbl = document.createElement('span');
                    fineLbl.className = 'text-[11px] font-medium text-rose-700/80';
                    fineLbl.textContent = 'Fine';
                    right.appendChild(fineLbl);

                    const fineWrap = document.createElement('label');
                    fineWrap.className = 'inline-flex items-center overflow-hidden rounded-lg border border-rose-200 bg-white focus-within:border-rose-400 focus-within:ring-2 focus-within:ring-rose-100';
                    const prefix = document.createElement('span');
                    prefix.className = 'bg-rose-50 px-2 py-1 text-xs font-semibold text-rose-700';
                    prefix.textContent = '₱';
                    const fineInput = document.createElement('input');
                    fineInput.type = 'text';
                    fineInput.inputMode = 'decimal';
                    fineInput.autocomplete = 'off';
                    fineInput.value = formatFineInputValue(unitMissingFine);
                    fineInput.className = 'w-28 border-0 bg-white px-2.5 py-1 text-right text-xs font-semibold tabular-nums text-slate-900 outline-none';
                    fineInput.title = unitCost > 0
                        ? ('Missing item fine (Procurement price: ' + peso(unitCost) + ')')
                        : 'Missing item fine';
                    fineInput.addEventListener('focus', (e) => {
                        const parsed = parsePesoString(e.target.value);
                        if (!Number.isNaN(parsed)) {
                            e.target.value = String(parsed);
                        }
                    });
                    fineInput.addEventListener('input', (e) => setReturnUnitFine(unit, 'missing', e.target.value));
                    fineInput.addEventListener('blur', (e) => {
                        e.target.value = formatFineInputValue(computeUnitMissingFine(unit, returnUnitState[unit.key]));
                    });
                    fineWrap.appendChild(prefix);
                    fineWrap.appendChild(fineInput);
                    right.appendChild(fineWrap);
                    destRow.appendChild(right);
                }

                card.appendChild(destRow);
                list.appendChild(card);
            });

            syncReturnHiddenInputs();
        }

        function syncReturnQuantities(finalize) {
            const max = returnOutstanding();
            const qtyInput = document.getElementById('returnQuantity');
            const damagedInput = document.getElementById('returnDamagedQuantity');
            const missingInput = document.getElementById('returnMissingQuantity');

            const selectedUnits = getSelectedReturnUnits();
            const selectedCount = selectedUnits.length;
            const stillOutCount = Math.max(0, max - selectedCount);
            const damagedKeys = getReturnKeysByCondition('Damaged');
            const missingKeys = getReturnKeysByCondition('Missing');
            const damaged = damagedKeys.length;
            const missing = missingKeys.length;
            const good = Math.max(0, selectedCount - damaged - missing);

            if (qtyInput) {
                qtyInput.max = String(max);
                qtyInput.value = String(selectedCount);
            }
            if (damagedInput) damagedInput.value = String(damaged);
            if (missingInput) missingInput.value = String(missing);

            const qtyDisplay = document.getElementById('returnEquipmentQty');
            if (qtyDisplay) {
                qtyDisplay.textContent = stillOutCount > 0
                    ? (selectedCount + ' of ' + max + ' items')
                    : (max + (max === 1 ? ' item' : ' items'));
            }

            const confirmBtn = document.getElementById('returnConfirmBtn');
            if (confirmBtn) {
                confirmBtn.disabled = selectedCount < 1;
            }

            const countsEl = document.getElementById('returnConditionCounts');
            if (countsEl) {
                const parts = [];
                if (good > 0) parts.push(good + ' Good');
                if (damaged > 0) parts.push(damaged + ' Damaged');
                if (missing > 0) parts.push(missing + ' Missing');
                if (stillOutCount > 0) parts.push(stillOutCount + ' Still out');
                countsEl.textContent = parts.join(' · ');
            }

            syncReturnHiddenInputs();
            renderReturnUniqueness();
            refreshReturnFees();
        }

        function renderReturnUniqueness() {
            const uniquenessList = document.getElementById('returnEquipmentUniqueness');
            const uniquenessSummary = document.getElementById('returnUniquenessSummary');
            if (!uniquenessList || !uniquenessSummary) return;

            const damagedSet = new Set(getReturnKeysByCondition('Damaged'));
            const missingSet = new Set(getReturnKeysByCondition('Missing'));
            const units = effectiveReturnUnits();

            uniquenessList.replaceChildren();
            units.forEach((unit) => {
                const item = document.createElement('li');
                item.className = 'break-words';
                if (missingSet.has(unit.key)) {
                    item.className = 'break-words font-semibold text-rose-700';
                    item.textContent = 'Missing · ' + unit.label;
                } else if (damagedSet.has(unit.key)) {
                    item.className = 'break-words font-semibold text-amber-700';
                    item.textContent = 'Damaged · ' + unit.label;
                } else {
                    item.textContent = unit.label;
                }
                uniquenessList.appendChild(item);
            });
            uniquenessSummary.textContent = units.length === 1 ? '1 item' : (units.length + ' items');
            uniquenessList.classList.remove('hidden');
        }

        let lateFeeOverrideActive = false;

        function parsePesoString(val) {
            const raw = String(val ?? '').replace(/,/g, '').trim();
            if (raw === '') return NaN;
            const num = Number(raw);
            return Number.isFinite(num) ? num : NaN;
        }

        function formatPesoNumber(num) {
            return Number(num || 0).toLocaleString('en-PH', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2,
            });
        }

        function formatLateFeeOverride(finalize) {
            const input = document.getElementById('returnLateFeeOverride');
            if (!input) return;
            const raw = String(input.value || '').replace(/,/g, '');
            if (raw.trim() === '') {
                input.value = '';
                return;
            }
            const cleaned = raw.replace(/[^\d.]/g, '');
            const dot = cleaned.indexOf('.');
            let whole = dot === -1 ? cleaned : cleaned.slice(0, dot);
            const cents = dot === -1 ? null : cleaned.slice(dot + 1).replace(/\./g, '');
            whole = whole.replace(/^0+(?=\d)/, '').slice(0, 7);
            if (whole === '') whole = '0';
            const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
            if (finalize) {
                input.value = grouped + '.' + (cents || '').slice(0, 2).padEnd(2, '0');
                return;
            }
            if (cents === null) {
                input.value = grouped;
                return;
            }
            input.value = grouped + '.' + cents.slice(0, 2);
        }

        function getLateFeeComputation() {
            const days = Number(document.getElementById('returnModal')?.dataset.lateDays || 0);
            const perDay = Number(borrowFeeRates.late_fee_per_day || 0);
            const units = getSelectedReturnUnits();
            const qty = units.length;
            const defaultLateFee = Math.round(days * perDay * qty * 100) / 100;
            const overrideInput = document.getElementById('returnLateFeeOverride');
            const reasonInput = document.getElementById('returnLateFeeOverrideReason');
            const parsedOverride = overrideInput && !overrideInput.disabled ? parsePesoString(overrideInput.value) : NaN;
            const hasOverride = lateFeeOverrideActive && days > 0 && !Number.isNaN(parsedOverride);
            const effectiveLateFee = hasOverride ? Math.max(0, Math.round(parsedOverride * 100) / 100) : defaultLateFee;
            const isAdjusted = hasOverride && Math.abs(effectiveLateFee - defaultLateFee) >= 0.01;
            const reason = reasonInput && !reasonInput.disabled ? String(reasonInput.value || '').trim() : '';
            return { days, perDay, qty, defaultLateFee, effectiveLateFee, isAdjusted, reason };
        }

        function toggleLateFeeOverride(forceOpen) {
            const panel = document.getElementById('returnLateFeeOverridePanel');
            const overrideInput = document.getElementById('returnLateFeeOverride');
            const reasonInput = document.getElementById('returnLateFeeOverrideReason');
            const excusedInput = document.getElementById('returnExcusedDays');
            const btn = document.getElementById('returnLateFeeAdjustBtn');
            if (!panel || !overrideInput || !reasonInput) return;

            const shouldOpen = typeof forceOpen === 'boolean' ? forceOpen : !lateFeeOverrideActive;
            if (!shouldOpen) {
                resetLateFeeOverride();
                return;
            }

            const { days, defaultLateFee } = getLateFeeComputation();
            lateFeeOverrideActive = true;
            panel.classList.remove('hidden');
            overrideInput.disabled = false;
            reasonInput.disabled = false;
            if (excusedInput) {
                excusedInput.max = String(Math.max(0, days));
                excusedInput.value = '0';
            }
            if (String(overrideInput.value || '').trim() === '') {
                overrideInput.value = formatPesoNumber(defaultLateFee);
            }
            if (btn) btn.textContent = 'Close';
            refreshReturnFees();
        }

        function resetLateFeeOverride() {
            const panel = document.getElementById('returnLateFeeOverridePanel');
            const overrideInput = document.getElementById('returnLateFeeOverride');
            const reasonInput = document.getElementById('returnLateFeeOverrideReason');
            const excusedInput = document.getElementById('returnExcusedDays');
            const btn = document.getElementById('returnLateFeeAdjustBtn');
            lateFeeOverrideActive = false;
            if (panel) panel.classList.add('hidden');
            if (overrideInput) {
                overrideInput.value = '';
                overrideInput.disabled = true;
            }
            if (reasonInput) {
                reasonInput.value = '';
                reasonInput.disabled = true;
            }
            if (excusedInput) excusedInput.value = '0';
            if (btn) btn.textContent = 'Adjust';
            refreshReturnFees();
        }

        function onExcusedDaysInput() {
            const excusedInput = document.getElementById('returnExcusedDays');
            const overrideInput = document.getElementById('returnLateFeeOverride');
            if (!excusedInput || !overrideInput) return;
            const { days, perDay, qty } = getLateFeeComputation();
            let excused = Math.floor(Number(excusedInput.value || 0));
            if (Number.isNaN(excused) || excused < 0) excused = 0;
            if (excused > days) {
                excused = days;
                excusedInput.value = String(days);
            }
            const chargeableDays = Math.max(0, days - excused);
            const adjusted = Math.round(chargeableDays * perDay * qty * 100) / 100;
            overrideInput.value = formatPesoNumber(adjusted);
            refreshReturnFees();
        }

        function onLateFeeOverrideFocus() {
            const input = document.getElementById('returnLateFeeOverride');
            if (!input) return;
            const parsed = parsePesoString(input.value);
            if (!Number.isNaN(parsed)) {
                input.value = Number.isInteger(parsed) ? String(parsed) : String(parsed);
            }
        }

        function onLateFeeOverrideInput() {
            const excusedInput = document.getElementById('returnExcusedDays');
            if (excusedInput) excusedInput.value = '';
            refreshReturnFees();
        }

        function refreshReturnFees() {
            const { days, perDay, qty, defaultLateFee, effectiveLateFee, isAdjusted, reason } = getLateFeeComputation();
            const max = returnOutstanding();
            const units = getSelectedReturnUnits();
            const damagedKeys = getReturnKeysByCondition('Damaged');
            const missingKeys = getReturnKeysByCondition('Missing');
            const damaged = damagedKeys.length;
            const missing = missingKeys.length;
            const lateFee = effectiveLateFee;
            const damageFee = damagedKeys.reduce((sum, key) => {
                const found = units.find((u) => u.key === key);
                return sum + computeUnitDamageFine(found, returnUnitState[key]);
            }, 0);
            const missingFine = missingKeys.reduce((sum, key) => {
                const found = units.find((u) => u.key === key);
                return sum + computeUnitMissingFine(found, returnUnitState[key]);
            }, 0);

            const daysEl = document.getElementById('returnLateDays');
            const lateEl = document.getElementById('returnLateFee');
            const lateOriginalEl = document.getElementById('returnLateFeeOriginal');
            const lateAdjustedBadge = document.getElementById('returnLateFeeAdjustedBadge');
            const lateAdjustBtn = document.getElementById('returnLateFeeAdjustBtn');
            const lateDetailEl = document.getElementById('returnLateDetail');
            const damageEl = document.getElementById('returnDamageFee');
            const damageDetailEl = document.getElementById('returnDamageDetail');
            const missingEl = document.getElementById('returnMissingFine');
            const missingDetailEl = document.getElementById('returnMissingDetail');
            const totalEl = document.getElementById('returnFeeTotal');
            const hint = document.getElementById('returnQuantityHint');

            if (daysEl) {
                daysEl.textContent = days > 0
                    ? (days + (days === 1 ? ' day overdue' : ' days overdue'))
                    : 'On time';
                daysEl.className = days > 0
                    ? 'text-[11px] font-semibold text-rose-600'
                    : 'text-[11px] font-medium text-emerald-600';
            }
            if (lateAdjustBtn) {
                lateAdjustBtn.classList.toggle('hidden', days <= 0);
            }
            if (lateOriginalEl) {
                lateOriginalEl.textContent = peso(defaultLateFee);
                lateOriginalEl.classList.toggle('hidden', !isAdjusted);
            }
            if (lateAdjustedBadge) {
                lateAdjustedBadge.classList.toggle('hidden', !isAdjusted);
            }
            if (lateEl) {
                lateEl.textContent = peso(lateFee);
            }
            if (lateDetailEl) {
                if (isAdjusted) {
                    lateDetailEl.textContent = 'Adjusted from ' + peso(defaultLateFee)
                        + (reason ? (' · ' + reason) : '');
                } else if (days > 0 && perDay > 0) {
                    lateDetailEl.textContent = qty + ' ' + (qty === 1 ? 'item' : 'items')
                        + ' × ' + days + ' ' + (days === 1 ? 'day overdue' : 'days overdue')
                        + ' × ' + peso(perDay) + '/day';
                } else if (days > 0) {
                    lateDetailEl.textContent = days + ' ' + (days === 1 ? 'day overdue' : 'days overdue') + ' · No daily late fee set';
                } else {
                    lateDetailEl.textContent = 'Returned on time';
                }
            }
            if (damageEl) {
                damageEl.textContent = peso(damageFee);
            }
            if (damageDetailEl) {
                damageDetailEl.textContent = damaged > 0
                    ? (damaged + ' ' + (damaged === 1 ? 'damaged item' : 'damaged items'))
                    : 'No damaged items';
            }
            if (missingEl) {
                missingEl.textContent = peso(missingFine);
            }
            if (missingDetailEl) {
                missingDetailEl.textContent = missing > 0
                    ? (missing + ' ' + (missing === 1 ? 'missing item' : 'missing items'))
                    : 'No missing items';
            }
            const totalDue = lateFee + damageFee + missingFine;
            if (hint) hint.textContent = 'Up to ' + max + ' still out';
            if (totalEl) totalEl.textContent = peso(totalDue);
            const printBtn = document.getElementById('returnPrintSlipBtn');
            if (printBtn) {
                printBtn.classList.toggle('hidden', totalDue <= 0);
            }
        }

        function prepareReturnSubmit() {
            syncReturnQuantities(true);
            const max = returnOutstanding();
            const qty = Math.floor(Number(document.getElementById('returnQuantity')?.value || 0));
            const damaged = Math.floor(Number(document.getElementById('returnDamagedQuantity')?.value || 0));
            const missing = Math.floor(Number(document.getElementById('returnMissingQuantity')?.value || 0));
            if (qty < 1 || qty > max) {
                window.alert('Enter a quantity from 1 to ' + max + '.');
                return false;
            }
            if ((damaged + missing) > qty) {
                window.alert('Damaged and missing items combined cannot exceed the quantity processed.');
                return false;
            }
            const { isAdjusted, reason } = getLateFeeComputation();
            const overrideInput = document.getElementById('returnLateFeeOverride');
            const reasonInput = document.getElementById('returnLateFeeOverrideReason');
            if (isAdjusted) {
                const val = parsePesoString(overrideInput?.value);
                if (Number.isNaN(val) || val < 0) {
                    window.alert('Enter a valid adjusted late fee (0 or greater).');
                    overrideInput?.focus();
                    return false;
                }
                if (!reason) {
                    window.alert('Please enter a reason for adjusting the late fee.');
                    reasonInput?.focus();
                    return false;
                }
                if (overrideInput) {
                    overrideInput.value = val.toFixed(2);
                }
            } else {
                if (overrideInput) overrideInput.disabled = true;
                if (reasonInput) reasonInput.disabled = true;
            }
            return true;
        }

        function formatPesoFee(input, finalize) {
            const raw = String(input.value || '').replace(/,/g, '');
            if (raw.trim() === '') {
                input.value = '';
                return;
            }
            const cleaned = raw.replace(/[^\d.]/g, '');
            const dot = cleaned.indexOf('.');
            let whole = dot === -1 ? cleaned : cleaned.slice(0, dot);
            let cents = dot === -1 ? null : cleaned.slice(dot + 1).replace(/\./g, '');
            whole = whole.replace(/^0+(?=\d)/, '').slice(0, 5);
            if (whole === '') whole = '0';
            const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
            if (finalize) {
                input.value = grouped + '.' + (cents || '').slice(0, 2).padEnd(2, '0');
                return;
            }
            if (cents === null) {
                input.value = grouped;
                return;
            }
            input.value = grouped + '.' + cents.slice(0, 2);
        }

        function bindPesoFeeInputs(root) {
            const scope = root || document;
            scope.querySelectorAll('[data-peso-fee]').forEach(function (input) {
                if (input.dataset.pesoBound === '1') return;
                input.dataset.pesoBound = '1';
                input.addEventListener('input', function () {
                    const end = input.selectionEnd;
                    const before = input.value.length;
                    formatPesoFee(input, false);
                    const delta = input.value.length - before;
                    const next = Math.max(0, (end || 0) + delta);
                    input.setSelectionRange(next, next);
                });
                input.addEventListener('blur', function () {
                    formatPesoFee(input, true);
                });
                formatPesoFee(input, true);
            });
            const form = scope.querySelector('#borrowFeesModal form');
            if (form && form.dataset.pesoBound !== '1') {
                form.dataset.pesoBound = '1';
                form.addEventListener('submit', function () {
                    form.querySelectorAll('[data-peso-fee]').forEach(function (input) {
                        formatPesoFee(input, true);
                        input.value = input.value.replace(/,/g, '');
                        if (input.value === '') input.value = '0';
                    });
                });
            }
        }

        function openBorrowFeesModal() {
            const modal = document.getElementById('borrowFeesModal');
            if (!modal) return;
            bindPesoFeeInputs(modal);
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            if (window.lucide) window.lucide.createIcons();
        }

        function closeBorrowFeesModal() {
            const modal = document.getElementById('borrowFeesModal');
            if (!modal) return;
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        let returnModalMeta = { slipNo: '', borrower: '', department: '' };

        window.printBorrowFineSlip = function (custom) {
            const esc = (v) => String(v ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');

            let slip;
            if (custom && typeof custom === 'object') {
                slip = custom;
            } else {
                const { days, perDay, qty, defaultLateFee, effectiveLateFee, isAdjusted, reason } = getLateFeeComputation();
                const units = getSelectedReturnUnits();
                const lateFee = effectiveLateFee;
                let damageFee = 0;
                let missingFine = 0;
                const items = units.map((u) => {
                    const st = returnUnitState[u.key] || { condition: 'Good' };
                    const cond = st.condition || 'Good';
                    let fine = 0;
                    if (cond === 'Damaged') {
                        fine = computeUnitDamageFine(u, st);
                        damageFee += fine;
                    } else if (cond === 'Missing') {
                        fine = computeUnitMissingFine(u, st);
                        missingFine += fine;
                    }
                    const cleanTag = String(u.label || '')
                        .replace(/^Tag\s+/i, '')
                        .replace(/\s*·\s*QR\s+.*$/i, '')
                        .trim();
                    return {
                        name: u.name || 'Equipment',
                        tag: cleanTag,
                        qty: 1,
                        condition: cond,
                        fine,
                    };
                });
                slip = {
                    slipNo: returnModalMeta.slipNo || ('BRW-' + (document.getElementById('returnBorrowingId')?.value || '')),
                    borrower: returnModalMeta.borrower || '—',
                    department: returnModalMeta.department || '',
                    date: new Date().toLocaleString('en-PH', { dateStyle: 'medium', timeStyle: 'short' }),
                    processedBy: @json(auth()->user()->user_full_name ?? auth()->user()->name ?? 'Property Custodian'),
                    lateDays: days,
                    lateFee,
                    lateDetail: isAdjusted
                        ? ('Adjusted from ' + peso(defaultLateFee) + (reason ? (' — ' + reason) : ''))
                        : (days > 0 && perDay > 0
                            ? (qty + ' ' + (qty === 1 ? 'item' : 'items') + ' × ' + days + ' ' + (days === 1 ? 'day' : 'days') + ' × ' + peso(perDay) + '/day')
                            : (days > 0 ? (days + ' days overdue') : 'Returned on time')),
                    damageFee,
                    missingFine,
                    total: lateFee + damageFee + missingFine,
                    remarks: String(document.getElementById('returnRemarks')?.value || '').trim(),
                    items,
                };
            }

            const itemRows = (slip.items || []).map((it) => `
                <tr>
                    <td style="padding:6px 0; border-bottom:1px dotted #cbd5e1;">
                        <div style="font-weight:600; color:#0f172a;">${esc(it.name)}${Number(it.qty || 1) > 1 ? ' ×' + esc(it.qty) : ''}</div>
                        ${it.tag ? `<div style="font-size:11px; color:#64748b;">${esc(it.tag)}</div>` : ''}
                    </td>
                    <td style="padding:6px 8px; border-bottom:1px dotted #cbd5e1; text-align:center; font-size:11px; font-weight:600; color:${it.condition === 'Missing' ? '#be123c' : (it.condition === 'Damaged' ? '#b45309' : '#047857')};">
                        ${esc(it.condition)}
                    </td>
                    <td style="padding:6px 0; border-bottom:1px dotted #cbd5e1; text-align:right; font-variant-numeric:tabular-nums; font-weight:600;">
                        ${Number(it.fine || 0) > 0 ? esc(peso(it.fine)) : '—'}
                    </td>
                </tr>
            `).join('');

            const html = `<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Return &amp; Fine Slip — ${esc(slip.slipNo)}</title>
<style>
    @page { margin: 12mm; }
    * { box-sizing: border-box; }
    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #0f172a; margin: 0; padding: 16px; background: #fff; }
    .receipt { max-width: 420px; margin: 0 auto; border: 1px solid #cbd5e1; border-radius: 12px; padding: 20px 22px; }
    .center { text-align: center; }
    .kicker { font-size: 10px; font-weight: 700; letter-spacing: 0.12em; text-transform: uppercase; color: #64748b; }
    .title { font-size: 16px; font-weight: 700; margin: 4px 0 2px; }
    .sub { font-size: 11px; color: #64748b; }
    .dash { border: 0; border-top: 1px dashed #94a3b8; margin: 12px 0; }
    .meta { width: 100%; font-size: 12px; border-collapse: collapse; }
    .meta td { padding: 2.5px 0; vertical-align: top; }
    .meta td:first-child { color: #64748b; width: 38%; }
    .meta td:last-child { text-align: right; font-weight: 600; color: #0f172a; }
    .items { width: 100%; font-size: 12px; border-collapse: collapse; margin-top: 4px; }
    .items th { font-size: 10px; text-transform: uppercase; letter-spacing: 0.06em; color: #64748b; text-align: left; padding-bottom: 6px; border-bottom: 1px solid #cbd5e1; }
    .sum { width: 100%; font-size: 12px; border-collapse: collapse; }
    .sum td { padding: 3.5px 0; vertical-align: top; }
    .sum td:last-child { text-align: right; font-variant-numeric: tabular-nums; font-weight: 600; }
    .sum .cap { display: block; font-size: 10.5px; font-weight: 400; color: #64748b; }
    .total { font-size: 15px; font-weight: 700; border-top: 1px dashed #64748b; padding-top: 8px !important; }
    .note { margin-top: 12px; padding: 8px 10px; border-radius: 8px; background: #f8fafc; border: 1px solid #e2e8f0; font-size: 11px; color: #334155; text-align: center; }
    .sigs { display: flex; gap: 20px; margin-top: 28px; }
    .sig { flex: 1; text-align: center; font-size: 11px; color: #475569; }
    .sig-line { border-top: 1px solid #334155; margin-bottom: 4px; }
    @media print { body { padding: 8px 0; } .receipt { max-width: 420px; margin: 0 auto; border: 1px solid #cbd5e1; border-radius: 12px; padding: 20px 22px; } }
</style>
</head>
<body>
<div class="receipt">
    <div class="center">
        <div class="kicker">PaAyo · Property &amp; Equipment Office</div>
        <div class="title">Equipment Return &amp; Fine Slip</div>
        <div class="sub">Order of Payment — For Accounting Settlement</div>
    </div>

    <hr class="dash">

    <table class="meta">
        <tr><td>Slip #</td><td>${esc(slip.slipNo || '—')}</td></tr>
        <tr><td>Date</td><td>${esc(slip.date || '')}</td></tr>
        <tr><td>Borrower</td><td>${esc(slip.borrower || '—')}</td></tr>
        ${slip.department ? `<tr><td>Department</td><td>${esc(slip.department)}</td></tr>` : ''}
        <tr><td>Processed by</td><td>${esc(slip.processedBy || 'Property Custodian')}</td></tr>
    </table>

    <hr class="dash">

    <table class="items">
        <thead>
            <tr>
                <th>Equipment</th>
                <th style="text-align:center;">Status</th>
                <th style="text-align:right;">Fine</th>
            </tr>
        </thead>
        <tbody>${itemRows}</tbody>
    </table>

    <hr class="dash">

    <table class="sum">
        <tr>
            <td>Late fee<span class="cap">${esc(slip.lateDetail || (Number(slip.lateDays || 0) > 0 ? (slip.lateDays + ' days overdue') : 'Returned on time'))}</span></td>
            <td>${esc(peso(slip.lateFee || 0))}</td>
        </tr>
        <tr>
            <td>Damage fee</td>
            <td>${esc(peso(slip.damageFee || 0))}</td>
        </tr>
        <tr>
            <td>Missing item fine</td>
            <td>${esc(peso(slip.missingFine || 0))}</td>
        </tr>
        <tr>
            <td class="total">Total Amount Due</td>
            <td class="total">${esc(peso(slip.total || 0))}</td>
        </tr>
    </table>

    ${slip.remarks ? `<div style="margin-top:10px; font-size:11px; color:#475569;"><strong>Remarks:</strong> ${esc(slip.remarks)}</div>` : ''}

    <div class="note">
        Please present this slip to the <strong>Accounting Office</strong> for payment and Official Receipt issuance.
    </div>

    <div class="sigs">
        <div class="sig">
            <div class="sig-line"></div>
            <div>${esc(slip.borrower || 'Borrower')}</div>
            <div style="font-size:10px; color:#94a3b8;">Borrower Signature</div>
        </div>
        <div class="sig">
            <div class="sig-line"></div>
            <div>${esc(slip.processedBy || 'Custodian')}</div>
            <div style="font-size:10px; color:#94a3b8;">Property Custodian</div>
        </div>
    </div>
</div>
<script>window.onload = function () { setTimeout(function () { window.print(); }, 180); };<\/script>
</body>
</html>`;

            const win = window.open('', '_blank');
            if (!win) {
                window.alert('Please allow pop-ups to print the fine slip.');
                return;
            }
            win.document.open();
            win.document.write(html);
            win.document.close();
        };

        window.printBorrowReleaseSlip = function (slip) {
            if (!slip || typeof slip !== 'object') return;
            const esc = (v) => String(v ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');

            const items = Array.isArray(slip.items) ? slip.items : [];
            const activeItems = items.filter((it) => it.status !== 'Cancelled' && it.status !== 'Denied');
            const rows = (activeItems.length ? activeItems : items).map((it, idx) => `
                <tr>
                    <td style="padding:6px 4px 6px 0; border-bottom:1px dotted #cbd5e1; color:#64748b; width:24px;">${idx + 1}.</td>
                    <td style="padding:6px 6px 6px 0; border-bottom:1px dotted #cbd5e1;">
                        <div style="font-weight:600; color:#0f172a;">${esc(it.equipment || 'Equipment')}</div>
                        ${it.assetTag ? `<div style="font-family:ui-monospace,Consolas,monospace; font-size:11px; color:#334155;">Tag: ${esc(it.assetTag)}</div>` : ''}
                        ${it.serialNumber ? `<div style="font-family:ui-monospace,Consolas,monospace; font-size:10.5px; color:#64748b;">S/N: ${esc(it.serialNumber)}</div>` : ''}
                    </td>
                    <td style="padding:6px 0; border-bottom:1px dotted #cbd5e1; text-align:right; font-weight:600; color:#0f172a;">
                        ${esc(it.quantity || 1)}
                    </td>
                </tr>
            `).join('');

            const html = `<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Equipment Release &amp; Accountability Slip — ${esc(slip.slipNo)}</title>
<style>
    @page { margin: 12mm; }
    * { box-sizing: border-box; }
    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #0f172a; margin: 0; padding: 16px; background: #fff; }
    .receipt { max-width: 480px; margin: 0 auto; border: 1px solid #cbd5e1; border-radius: 12px; padding: 20px 22px; }
    .center { text-align: center; }
    .kicker { font-size: 10px; font-weight: 700; letter-spacing: 0.12em; text-transform: uppercase; color: #64748b; }
    .title { font-size: 16px; font-weight: 700; margin: 4px 0 2px; }
    .sub { font-size: 11px; color: #64748b; }
    .dash { border: 0; border-top: 1px dashed #94a3b8; margin: 12px 0; }
    .meta { width: 100%; font-size: 12px; border-collapse: collapse; }
    .meta td { padding: 2.5px 0; vertical-align: top; }
    .meta td:first-child { color: #64748b; width: 38%; }
    .meta td:last-child { text-align: right; font-weight: 600; color: #0f172a; }
    .items { width: 100%; font-size: 12px; border-collapse: collapse; margin-top: 4px; }
    .items th { font-size: 10px; text-transform: uppercase; letter-spacing: 0.06em; color: #64748b; text-align: left; padding-bottom: 6px; border-bottom: 1px solid #cbd5e1; }
    .note { margin-top: 12px; padding: 8px 10px; border-radius: 8px; background: #f8fafc; border: 1px solid #e2e8f0; font-size: 11px; color: #334155; line-height: 1.45; }
    .sigs { display: flex; gap: 20px; margin-top: 28px; }
    .sig { flex: 1; text-align: center; font-size: 11px; color: #475569; }
    .sig-line { border-top: 1px solid #334155; margin-bottom: 4px; }
    @media print { body { padding: 8px 0; } .receipt { max-width: 480px; margin: 0 auto; border: 1px solid #cbd5e1; border-radius: 12px; padding: 20px 22px; } }
</style>
</head>
<body>
<div class="receipt">
    <div class="center">
        <div class="kicker">PaAyo · Property &amp; Equipment Office</div>
        <div class="title">Equipment Release &amp; Accountability Slip</div>
        <div class="sub">Borrower Handover Acknowledgment Record</div>
    </div>

    <hr class="dash">

    <table class="meta">
        <tr><td>Reference #</td><td style="font-family:ui-monospace,Consolas,monospace;">${esc(slip.slipNo)}</td></tr>
        <tr><td>Borrower</td><td>${esc(slip.borrower || '—')}</td></tr>
        ${slip.department ? `<tr><td>Department</td><td>${esc(slip.department)}</td></tr>` : ''}
        ${slip.location ? `<tr><td>Location</td><td>${esc(slip.location)}</td></tr>` : ''}
        <tr><td>Borrow date</td><td>${esc(slip.borrowDate || '—')}</td></tr>
        <tr><td>Expected return</td><td>${esc(slip.expectedReturn || '—')}</td></tr>
        <tr><td>Released at</td><td>${esc(slip.releasedAt || '—')}</td></tr>
        <tr><td>Released by</td><td>${esc(slip.releasedBy || 'Property Custodian')}</td></tr>
        ${slip.approvedBy ? `<tr><td>Approved by</td><td>${esc(slip.approvedBy)}</td></tr>` : ''}
    </table>

    <hr class="dash">

    <table class="items">
        <thead>
            <tr>
                <th>#</th>
                <th>Released Asset &amp; Tag</th>
                <th style="text-align:right;">Qty</th>
            </tr>
        </thead>
        <tbody>
            ${rows || '<tr><td colspan="3" style="padding:8px 0; color:#64748b;">No released items recorded.</td></tr>'}
        </tbody>
    </table>

    ${slip.purpose ? `<div style="margin-top:10px; font-size:11px; color:#475569;"><strong>Purpose:</strong> ${esc(slip.purpose)}</div>` : ''}

    <div class="note">
        I acknowledge receipt of the above-listed STI College Ormoc equipment in working condition and accept accountability to return all items on or before the expected return date.
    </div>

    <div class="sigs">
        <div class="sig">
            <div class="sig-line"></div>
            <div>${esc(slip.borrower || 'Borrower')}</div>
            <div style="font-size:10px; color:#94a3b8;">Borrower Signature &amp; Date</div>
        </div>
        <div class="sig">
            <div class="sig-line"></div>
            <div>${esc(slip.releasedBy || 'Property Custodian')}</div>
            <div style="font-size:10px; color:#94a3b8;">Releasing Personnel</div>
        </div>
    </div>
</div>
<script>window.onload = function () { setTimeout(function () { window.print(); }, 180); };<\/script>
</body>
</html>`;

            const win = window.open('', '_blank');
            if (!win) {
                window.alert('Please allow pop-ups to print the release slip.');
                return;
            }
            win.document.open();
            win.document.write(html);
            win.document.close();
        };

        function openReturnModal(payload) {
            const data = (payload && typeof payload === 'object')
                ? payload
                : { id: payload, equipment: arguments[1] || '' };

            const slipNo = String(data.slipNo || '').trim();
            const borrower = String(data.borrower || '').trim();
            const department = String(data.department || '').trim();
            returnModalMeta = { slipNo, borrower, department };

            const borrowerEl = document.getElementById('returnBorrowerName');
            const deptEl = document.getElementById('returnBorrowerDept');
            const slipEl = document.getElementById('returnSlipNo');
            if (borrowerEl) borrowerEl.textContent = borrower || '—';
            if (deptEl) {
                deptEl.textContent = department;
                deptEl.classList.toggle('hidden', !department);
            }
            if (slipEl) slipEl.textContent = slipNo || ('#' + (data.id || '—'));

            const tracking = String(data.tracking || '').trim() || 'Individual';
            const qty = Math.max(1, Number(data.quantity || 1));
            const assetTag = String(data.assetTag || '').trim();
            const uniqueness = Array.isArray(data.uniqueness)
                ? data.uniqueness.map((line) => String(line || '').trim()).filter(Boolean)
                : [];
            const fromRoomId = Number(data.fromRoomId || 0);
            const fromRoom = String(data.fromRoom || '').trim();
            const days = returnDaysLate(data.expectedReturn);
            const overdue = days > 0 || String(data.status || '') === 'Overdue';

            document.getElementById("returnBorrowingId").value = data.id || '';
            document.getElementById("returnEquipmentName").innerText = data.equipment || '—';
            returnUniquenessLines = uniqueness.length
                ? uniqueness
                : [assetTag ? ('Tag ' + assetTag) : 'No asset tag / serial'];
            returnUnitItems = Array.isArray(data.units) ? data.units : [];
            document.getElementById("returnEquipmentTracking").innerText = tracking;
            document.getElementById("returnEquipmentQty").innerText = qty + (qty === 1 ? ' item' : ' items');
            document.getElementById("returnEquipmentFrom").innerText = fromRoom || '—';
            const totalBadge = document.getElementById("returnUnitsTotalBadge");
            if (totalBadge) totalBadge.textContent = qty + ' total';

            const notice = document.getElementById('returnOverdueNotice');
            const modal = document.getElementById('returnModal');
            if (modal) {
                modal.dataset.lateDays = String(days);
                modal.dataset.outstanding = String(qty);
                modal.dataset.fromRoomId = String(fromRoomId);
                modal.dataset.fromRoom = fromRoom;
            }
            if (notice) {
                notice.classList.toggle('hidden', !overdue);
                notice.textContent = overdue
                    ? (days > 0
                        ? 'This borrow is overdue by ' + days + ' ' + (days === 1 ? 'day' : 'days') + '.'
                        : 'This borrow is overdue.')
                    : '';
            }
            const qtyInput = document.getElementById('returnQuantity');
            const damagedInput = document.getElementById('returnDamagedQuantity');
            const missingInput = document.getElementById('returnMissingQuantity');
            if (qtyInput) {
                qtyInput.max = String(qty);
                qtyInput.value = String(qty);
            }
            if (damagedInput) damagedInput.value = '0';
            if (missingInput) missingInput.value = '0';

            returnUnitState = {};
            returnScannedEquipmentIds = new Set();
            resetReturnQrUi();
            effectiveReturnUnits().forEach((unit) => {
                const uFromId = Number(unit.from_room_id || fromRoomId || 0);
                returnUnitState[unit.key] = {
                    selected: true,
                    condition: 'Good',
                    roomId: (uFromId > 0 && !isStorageRoomId(uFromId)) ? String(uFromId) : defaultStorageRoomId(),
                    damageFine: defaultUnitDamageFine(),
                    missingFine: defaultUnitMissingFine(unit),
                };
            });
            renderReturnUnitCards();

            const remarks = document.getElementById('returnRemarks');
            if (remarks) remarks.value = '';
            const uniquenessDetails = document.getElementById('returnUniquenessDetails');
            if (uniquenessDetails) uniquenessDetails.open = false;
            resetLateFeeOverride();
            syncReturnQuantities(true);

            returnModalInitialSnapshot = captureReturnModalSnapshot();

            document.getElementById("returnModal").classList.remove("hidden");
            document.getElementById("returnModal").classList.add("flex");
            if (window.lucide) window.lucide.createIcons();
        }

        let returnModalInitialSnapshot = '';

        function captureReturnModalSnapshot() {
            const units = effectiveReturnUnits().map((u) => {
                const st = returnUnitState[u.key] || {};
                return {
                    key: u.key,
                    selected: st.selected !== false,
                    condition: st.condition || 'Good',
                    roomId: String(st.roomId || ''),
                    damageFine: Number(st.damageFine ?? defaultUnitDamageFine()).toFixed(2),
                    missingFine: Number(st.missingFine ?? defaultUnitMissingFine(u)).toFixed(2),
                };
            });
            const remarks = String(document.getElementById('returnRemarks')?.value || '').trim();
            const overrideVal = lateFeeOverrideActive ? String(document.getElementById('returnLateFeeOverride')?.value || '').trim() : '';
            const overrideReason = lateFeeOverrideActive ? String(document.getElementById('returnLateFeeOverrideReason')?.value || '').trim() : '';
            return JSON.stringify({ units, remarks, overrideVal, overrideReason });
        }

        function hasReturnModalChanges() {
            if (!returnModalInitialSnapshot) return false;
            return captureReturnModalSnapshot() !== returnModalInitialSnapshot;
        }

        function openDiscardReturnModal() {
            const confirmModal = document.getElementById('discardReturnModal');
            if (!confirmModal) {
                closeReturnModal(true);
                return;
            }
            confirmModal.classList.remove('hidden');
            confirmModal.classList.add('flex');
            if (window.lucide) window.lucide.createIcons();
        }

        function closeDiscardReturnModal() {
            const confirmModal = document.getElementById('discardReturnModal');
            if (!confirmModal) return;
            confirmModal.classList.add('hidden');
            confirmModal.classList.remove('flex');
        }

        function confirmDiscardReturnModal() {
            closeDiscardReturnModal();
            closeReturnModal(true);
        }

        function closeReturnModal(force = false) {
            if (!force && hasReturnModalChanges()) {
                openDiscardReturnModal();
                return;
            }
            closeDiscardReturnModal();
            returnModalInitialSnapshot = '';
            document.getElementById("returnModal").classList.add("hidden");
            document.getElementById("returnModal").classList.remove("flex");
        }

        document.addEventListener('keydown', (e) => {
            if (e.key !== 'Escape') return;
            const discardModal = document.getElementById('discardReturnModal');
            if (discardModal && !discardModal.classList.contains('hidden')) {
                e.preventDefault();
                closeDiscardReturnModal();
                return;
            }
            const returnModal = document.getElementById('returnModal');
            if (returnModal && !returnModal.classList.contains('hidden')) {
                e.preventDefault();
                closeReturnModal(false);
            }
        });

        function borrowingActionMenu() {
            return {
                open: false,
                toggle() {
                    this.open = !this.open;
                    if (this.open) {
                        this.$nextTick(() => {
                            this.place();
                            if (window.lucide) window.lucide.createIcons();
                        });
                    }
                },
                place() {
                    const trigger = this.$refs.trigger;
                    const menu = this.$refs.menu;
                    if (!trigger || !menu) return;

                    const rect = trigger.getBoundingClientRect();
                    const menuHeight = menu.offsetHeight || 160;
                    const menuWidth = menu.offsetWidth || 192;
                    const spaceBelow = window.innerHeight - rect.bottom - 8;
                    const spaceAbove = rect.top - 8;
                    const openUp = spaceBelow < menuHeight && spaceAbove > spaceBelow;

                    menu.style.left = Math.max(8, rect.right - menuWidth) + 'px';
                    menu.style.top = openUp
                        ? Math.max(8, rect.top - menuHeight - 4) + 'px'
                        : (rect.bottom + 4) + 'px';
                },
            };
        }

        function closeBrwMenus() {
            document.querySelectorAll('[data-brw-menu]').forEach((menu) => {
                menu.classList.add('hidden');
            });
            document.querySelectorAll('[aria-haspopup="menu"][aria-expanded="true"]').forEach((btn) => {
                btn.setAttribute('aria-expanded', 'false');
            });
        }

        function toggleBrwMenu(trigger, menuId, event) {
            if (event) event.stopPropagation();
            const menu = document.getElementById(menuId);
            if (!menu || !trigger) return;
            const isOpen = !menu.classList.contains('hidden');
            closeBrwMenus();
            if (isOpen) return;

            if (menu.parentElement !== document.body) {
                document.body.appendChild(menu);
            }
            menu.classList.remove('hidden');
            const rect = trigger.getBoundingClientRect();
            const menuWidth = menu.offsetWidth || 210;
            const menuHeight = menu.offsetHeight || 160;
            const left = Math.max(8, Math.min(window.innerWidth - menuWidth - 8, rect.right - menuWidth));
            const spaceBelow = window.innerHeight - rect.bottom - 8;
            const openUp = spaceBelow < menuHeight && rect.top > menuHeight;
            const top = openUp
                ? Math.max(8, rect.top - menuHeight - 6)
                : Math.min(window.innerHeight - menuHeight - 8, rect.bottom + 6);
            menu.style.left = left + 'px';
            menu.style.top = top + 'px';
            trigger.setAttribute('aria-expanded', 'true');
            if (window.lucide) window.lucide.createIcons();
        }

        function toggleBrwSecondaryFilters() {
            const panel = document.getElementById('brwSecondaryFiltersPanel');
            const btn = document.getElementById('brwSecondaryFiltersBtn');
            if (!panel || !btn) return;
            const opening = panel.classList.contains('hidden');
            panel.classList.toggle('hidden', !opening);
            btn.setAttribute('aria-expanded', opening ? 'true' : 'false');
            if (opening && window.lucide) window.lucide.createIcons();
        }

        document.addEventListener('click', function (e) {
            if (!e.target.closest('[data-brw-menu]')) {
                closeBrwMenus();
            }
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') closeBrwMenus();
        });
        window.addEventListener('scroll', closeBrwMenus, true);
        window.addEventListener('resize', closeBrwMenus);

        @if (request()->boolean('open_borrow'))
            document.addEventListener('DOMContentLoaded', function () {
                if (typeof openBorrowModal === 'function') openBorrowModal();
            });
        @endif

        function openBlockBorrowerModal(payload) {
            const modal = document.getElementById('blockBorrowerModal');
            if (!modal) return;
            const name = payload?.name || '';
            document.getElementById('blockBorrowerNameInput').value = name;
            document.getElementById('blockBorrowerCustodianInput').value = payload?.custodian_id || '';
            document.getElementById('blockBorrowerDisplayName').textContent = name;
            const reasonEl = document.getElementById('blockBorrowerReasonInput');
            if (reasonEl) {
                if ((payload?.overdue || 0) > 0) {
                    reasonEl.value = 'Has ' + payload.overdue + ' overdue unreturned equipment item(s). Please return them before borrowing again.';
                } else if ((payload?.open || 0) > 0) {
                    reasonEl.value = 'Has ' + payload.open + ' unreturned equipment item(s). Clear pending returns first.';
                } else {
                    reasonEl.value = '';
                }
            }
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            if (reasonEl) setTimeout(() => reasonEl.focus(), 40);
        }

        function closeBlockBorrowerModal() {
            const modal = document.getElementById('blockBorrowerModal');
            if (!modal) return;
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        function openRejectOverrideModal(overrideId, borrowerName) {
            const modal = document.getElementById('rejectOverrideModal');
            const form = document.getElementById('rejectOverrideForm');
            if (!modal || !form) return;
            form.action = @json(url('/admin/borrowing/overrides')) + '/' + encodeURIComponent(overrideId) + '/reject';
            document.getElementById('rejectOverrideBorrowerName').textContent = borrowerName || 'this borrower';
            const remarks = document.getElementById('rejectOverrideRemarks');
            if (remarks) remarks.value = '';
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            if (remarks) setTimeout(() => remarks.focus(), 40);
        }

        function closeRejectOverrideModal() {
            const modal = document.getElementById('rejectOverrideModal');
            if (!modal) return;
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

    </script>

    {{-- BLOCK BORROWER MODAL --}}
    <div
        id="blockBorrowerModal"
        onclick="if (event.target === this) closeBlockBorrowerModal();"
        class="fixed inset-0 z-[120] hidden items-center justify-center bg-black/50 p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="blockBorrowerModalTitle"
    >
        <form method="POST" action="{{ route('admin.borrowing.block') }}" class="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
            @csrf
            <input type="hidden" id="blockBorrowerNameInput" name="borrower_name" value="">
            <input type="hidden" id="blockBorrowerCustodianInput" name="borrower_custodian_id" value="">

            <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-5 py-4">
                <div>
                    <h3 id="blockBorrowerModalTitle" class="text-base font-semibold text-slate-950">Restrict borrower</h3>
                    <p class="mt-0.5 text-xs text-slate-500">
                        Block <span id="blockBorrowerDisplayName" class="font-semibold text-slate-800"></span> from submitting new borrow requests.
                    </p>
                </div>
                <button type="button" onclick="closeBlockBorrowerModal()" class="flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Close">
                    <i data-lucide="x" class="h-4 w-4"></i>
                </button>
            </div>

            <div class="space-y-3 px-5 py-4">
                <div>
                    <label for="blockBorrowerReasonInput" class="mb-1.5 block text-xs font-semibold text-slate-700">
                        Reason shown to borrower <span class="text-rose-500">*</span>
                    </label>
                    <textarea
                        id="blockBorrowerReasonInput"
                        name="block_reason"
                        rows="3"
                        required
                        minlength="5"
                        maxlength="500"
                        placeholder="e.g. Unreturned overdue LCD Projector and Monitor. Return items to Property Office first."
                        class="w-full resize-none rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-900 outline-none transition focus:border-slate-400 focus:bg-white"
                    ></textarea>
                    <p class="mt-1 text-[11px] text-slate-400">If they have an emergency, they can still submit an urgent purpose request for your approval.</p>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 border-t border-slate-100 bg-slate-50/60 px-5 py-3">
                <button type="button" onclick="closeBlockBorrowerModal()" class="inline-flex h-9 items-center rounded-lg border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                    Cancel
                </button>
                <button type="submit" class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-rose-600 px-4 text-xs font-semibold text-white shadow-sm hover:bg-rose-700">
                    <i data-lucide="ban" class="h-3.5 w-3.5"></i>
                    <span>Restrict borrower</span>
                </button>
            </div>
        </form>
    </div>

    {{-- REJECT URGENT OVERRIDE MODAL --}}
    <div
        id="rejectOverrideModal"
        onclick="if (event.target === this) closeRejectOverrideModal();"
        class="fixed inset-0 z-[120] hidden items-center justify-center bg-black/50 p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="rejectOverrideModalTitle"
    >
        <form id="rejectOverrideForm" method="POST" action="" class="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
            @csrf
            <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-5 py-4">
                <div>
                    <h3 id="rejectOverrideModalTitle" class="text-base font-semibold text-slate-950">Reject urgent borrow request</h3>
                    <p class="mt-0.5 text-xs text-slate-500">
                        Decline temporary borrow pass for <span id="rejectOverrideBorrowerName" class="font-semibold text-slate-800"></span>.
                    </p>
                </div>
                <button type="button" onclick="closeRejectOverrideModal()" class="flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Close">
                    <i data-lucide="x" class="h-4 w-4"></i>
                </button>
            </div>

            <div class="px-5 py-4">
                <label for="rejectOverrideRemarks" class="mb-1.5 block text-xs font-semibold text-slate-700">Remarks (optional)</label>
                <textarea
                    id="rejectOverrideRemarks"
                    name="review_remarks"
                    rows="3"
                    maxlength="500"
                    placeholder="e.g. Please return your overdue equipment first before borrowing another unit."
                    class="w-full resize-none rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-900 outline-none transition focus:border-slate-400 focus:bg-white"
                ></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 border-t border-slate-100 bg-slate-50/60 px-5 py-3">
                <button type="button" onclick="closeRejectOverrideModal()" class="inline-flex h-9 items-center rounded-lg border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                    Cancel
                </button>
                <button type="submit" class="inline-flex h-9 items-center rounded-lg bg-rose-600 px-4 text-xs font-semibold text-white shadow-sm hover:bg-rose-700">
                    Reject request
                </button>
            </div>
        </form>
    </div>

    {{-- SETTLE / WAIVE BORROWING FINE MODAL --}}
    @php $affectedQueue = session('affected_borrow_queue'); @endphp
    @if (!empty($affectedQueue) && !empty($affectedQueue['slips']))
        <div id="affectedBorrowQueueModal" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-start justify-between gap-3 border-b border-rose-100 bg-rose-50/70 px-5 py-4">
                    <div>
                        <span class="inline-flex items-center rounded-full bg-rose-100 px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider text-rose-700">
                            {{ $affectedQueue['incident'] ?? 'Damaged / Missing' }} Return Alert
                        </span>
                        <h3 class="mt-1 text-base font-bold text-slate-900">
                            {{ count($affectedQueue['slips']) }} Queued Reservation{{ count($affectedQueue['slips']) === 1 ? '' : 's' }} Affected
                        </h3>
                        <p class="mt-0.5 text-xs text-slate-600">
                            These borrowers have upcoming reservations for {{ implode(', ', $affectedQueue['equipment_names'] ?? ['this item']) }}. You can keep them queued (pending repair/recovery) or reject them now with a note.
                        </p>
                    </div>
                    <button type="button" onclick="document.getElementById('affectedBorrowQueueModal')?.remove()" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 hover:bg-white hover:text-slate-700" aria-label="Close">
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>

                <form method="POST" action="{{ route('admin.borrowing.reject-queued') }}" class="space-y-4 p-5">
                    @csrf
                    <div>
                        <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Select queued reservations to reject</p>
                        <div class="max-h-48 space-y-2 overflow-y-auto pr-1">
                            @foreach ($affectedQueue['slips'] as $qSlip)
                                <label class="flex cursor-pointer items-start gap-2.5 rounded-xl border border-slate-200 bg-slate-50/70 p-3 transition hover:border-rose-200 hover:bg-rose-50/30">
                                    <input type="checkbox" name="slip_numbers[]" value="{{ $qSlip['slip_no'] }}" checked class="mt-0.5 h-4 w-4 rounded border-slate-300 text-rose-600 focus:ring-rose-500">
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                            <span class="text-xs font-bold text-slate-900">{{ $qSlip['borrower_name'] }}</span>
                                            <span class="rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-semibold text-amber-700 ring-1 ring-amber-200">{{ $qSlip['status'] }}</span>
                                        </div>
                                        <p class="mt-0.5 font-mono text-[11px] text-slate-500">{{ $qSlip['slip_no'] }} · {{ $qSlip['equipment_name'] }}</p>
                                        <p class="text-[11px] text-slate-500">{{ $qSlip['window'] }}</p>
                                    </div>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div>
                        <label for="affectedQueueReason" class="mb-1.5 block text-xs font-semibold text-slate-700">
                            Note to affected borrower(s) <span class="text-rose-500">*</span>
                        </label>
                        <textarea
                            id="affectedQueueReason"
                            name="reason"
                            rows="3"
                            required
                            minlength="5"
                            maxlength="500"
                            class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 outline-none transition focus:border-rose-400 focus:ring-2 focus:ring-rose-100"
                        >{{ $affectedQueue['default_reason'] ?? '' }}</textarea>
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-2 border-t border-slate-100 pt-3">
                        <button type="button" onclick="document.getElementById('affectedBorrowQueueModal')?.remove()" class="inline-flex h-9 items-center rounded-lg border border-slate-200 bg-white px-3.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50">
                            Keep in Queue
                        </button>
                        <button type="submit" class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-rose-600 px-4 text-xs font-semibold text-white transition hover:bg-rose-700">
                            <i data-lucide="x-circle" class="h-3.5 w-3.5"></i>
                            <span>Reject Selected &amp; Notify</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <div id="settleFeeModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4" onclick="if(event.target===this) closeSettleFeeModal()">
        <form id="settleFeeForm" method="POST" action="" class="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl" onclick="event.stopPropagation()">
            @csrf
            <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-5 py-4">
                <div>
                    <h3 class="text-sm font-bold text-slate-900">Record Fine Settlement</h3>
                    <p id="settleFeeSubtitle" class="mt-0.5 text-xs text-slate-500"></p>
                </div>
                <button type="button" onclick="closeSettleFeeModal()" class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Close">
                    <i data-lucide="x" class="h-4 w-4"></i>
                </button>
            </div>
            <div class="space-y-4 px-5 py-4 text-xs">
                <div class="flex items-center justify-between rounded-xl border border-rose-200 bg-rose-50/70 px-3.5 py-2.5">
                    <span class="font-medium text-rose-900">Assessed Fine Amount</span>
                    <span id="settleFeeAmount" class="font-mono text-sm font-bold text-rose-700">₱0.00</span>
                </div>
                <div>
                    <label class="mb-1.5 block font-semibold text-slate-700">Settlement Action</label>
                    <div class="grid grid-cols-2 gap-2">
                        <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 has-[:checked]:border-emerald-500 has-[:checked]:bg-emerald-50/60">
                            <input type="radio" name="action" value="paid" checked onchange="toggleSettleFeeOrField()" class="text-emerald-600">
                            <span class="font-semibold text-slate-800">Paid / Refunded</span>
                        </label>
                        <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 has-[:checked]:border-slate-500 has-[:checked]:bg-slate-50">
                            <input type="radio" name="action" value="waived" onchange="toggleSettleFeeOrField()" class="text-slate-600">
                            <span class="font-semibold text-slate-800">Waive Fine</span>
                        </label>
                    </div>
                </div>
                <div id="settleFeeOrWrap">
                    <label for="settleFeeOrInput" class="mb-1 block font-semibold text-slate-700">Cashier Official Receipt (OR#) <span class="text-rose-500">*</span></label>
                    <input
                        type="text"
                        id="settleFeeOrInput"
                        name="or_number"
                        maxlength="60"
                        required
                        placeholder="e.g. OR-2026-00412"
                        class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 font-mono text-xs text-slate-900 outline-none focus:border-[#0025cc]"
                    >
                </div>
                <div>
                    <label id="settleFeeNotesLabel" for="settleFeeNotes" class="mb-1 block font-semibold text-slate-700">Remarks <span class="font-normal text-slate-400">(optional)</span></label>
                    <input
                        type="text"
                        id="settleFeeNotes"
                        name="notes"
                        maxlength="255"
                        placeholder="e.g. Settled at Cashier"
                        class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-900 outline-none focus:border-[#0025cc]"
                    >
                </div>
            </div>
            <div class="flex items-center justify-end gap-2 border-t border-slate-100 bg-slate-50/60 px-5 py-3">
                <button type="button" onclick="closeSettleFeeModal()" class="inline-flex h-9 items-center rounded-lg border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                    Cancel
                </button>
                <button type="submit" class="inline-flex h-9 items-center rounded-lg bg-[#0025cc] px-4 text-xs font-semibold text-white shadow-sm hover:bg-[#001da8]">
                    Confirm settlement
                </button>
            </div>
        </form>
    </div>

    <script>
        function openSettleFeeModal(recordId, slipLabel, borrowerName, amount) {
            const modal = document.getElementById('settleFeeModal');
            const form = document.getElementById('settleFeeForm');
            const sub = document.getElementById('settleFeeSubtitle');
            const amt = document.getElementById('settleFeeAmount');
            const orInp = document.getElementById('settleFeeOrInput');
            const notesInp = document.getElementById('settleFeeNotes');
            if (!modal || !form) return;
            form.action = '/admin/borrowing/' + recordId + '/settle-fee';
            if (sub) sub.textContent = (slipLabel || '') + (borrowerName ? (' · ' + borrowerName) : '');
            if (amt) amt.textContent = '₱' + Number(amount || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            if (orInp) orInp.value = '';
            if (notesInp) notesInp.value = '';
            const paidRadio = form.querySelector('input[name="action"][value="paid"]');
            if (paidRadio) paidRadio.checked = true;
            toggleSettleFeeOrField();
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            if (orInp) setTimeout(() => orInp.focus(), 50);
        }
        function closeSettleFeeModal() {
            const modal = document.getElementById('settleFeeModal');
            if (!modal) return;
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }
        function toggleSettleFeeOrField() {
            const form = document.getElementById('settleFeeForm');
            const wrap = document.getElementById('settleFeeOrWrap');
            const orInp = document.getElementById('settleFeeOrInput');
            const notesInp = document.getElementById('settleFeeNotes');
            const notesLbl = document.getElementById('settleFeeNotesLabel');
            if (!form || !wrap || !orInp) return;
            const action = form.querySelector('input[name="action"]:checked')?.value || 'paid';
            const isPaid = action === 'paid';
            wrap.classList.toggle('hidden', !isPaid);
            orInp.required = isPaid;
            if (notesInp) {
                notesInp.required = !isPaid;
                notesInp.minLength = isPaid ? 0 : 3;
                notesInp.placeholder = isPaid
                    ? 'e.g. Settled at Cashier'
                    : 'e.g. Approved by School Admin — official school activity';
            }
            if (notesLbl) {
                notesLbl.innerHTML = isPaid
                    ? 'Remarks <span class="font-normal text-slate-400">(optional)</span>'
                    : 'Waiver Justification <span class="text-rose-500">*</span>';
            }
        }
    </script>

    {{-- QR Release / Partial Release Modal (parity with PaAyo_mobile BorrowReleaseScanScreen) --}}
    <style>
        .swal2-container { z-index: 100000 !important; }
        .brw-min-swal { border-radius: 16px !important; padding: 0 !important; border: 1px solid #e2e8f0 !important; box-shadow: 0 24px 60px rgba(15, 23, 42, 0.22) !important; overflow: hidden !important; }
        .brw-min-swal .swal2-html-container { margin: 0 !important; padding: 20px 22px 16px !important; text-align: left !important; }
        .brw-min-swal .swal2-actions { margin: 0 !important; padding: 12px 22px 16px !important; background: #f8fafc !important; border-top: 1px solid #f1f5f9 !important; width: 100% !important; justify-content: flex-end !important; gap: 8px !important; }
        .brw-min-btn { display: inline-flex; align-items: center; justify-content: center; height: 36px; padding: 0 14px; border-radius: 10px; font-size: 12.5px; font-weight: 600; cursor: pointer; transition: background .15s, border-color .15s; border: 1px solid transparent; }
        .brw-min-btn--ghost { background: #ffffff; border-color: #e2e8f0; color: #334155; }
        .brw-min-btn--ghost:hover { background: #f1f5f9; color: #0f172a; }
        .brw-min-btn--primary { background: #0025cc; color: #ffffff; }
        .brw-min-btn--primary:hover { background: #001fa8; }
        .brw-min-btn--danger { background: #dc2626; color: #ffffff; }
        .brw-min-btn--danger:hover { background: #b91c1c; }
        .brw-min-btn--success { background: #047857; color: #ffffff; }
        .brw-min-btn--success:hover { background: #065f46; }
    </style>
    <div id="qrReleaseModal"
         data-no-backdrop-close
         class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 p-4 backdrop-blur-sm"
         role="dialog"
         aria-modal="true"
         aria-labelledby="qrReleaseModalTitle">
        <div class="flex max-h-[90vh] w-full max-w-lg flex-col overflow-hidden rounded-2xl bg-white shadow-2xl ring-1 ring-slate-200">
            <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-5 py-4">
                <div class="min-w-0">
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-indigo-600">Release Equipment</p>
                    <h3 id="qrReleaseModalTitle" class="mt-0.5 truncate text-base font-bold text-slate-900">Release Slip</h3>
                    <p id="qrReleaseModalSub" class="mt-0.5 truncate text-xs text-slate-500"></p>
                </div>
                <button type="button" onclick="requestCloseQrReleaseModal()" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Close">
                    <i data-lucide="x" class="h-4 w-4"></i>
                </button>
            </div>

            <div class="min-h-0 flex-1 space-y-3 overflow-y-auto px-5 py-4">
                <div class="rounded-xl border border-indigo-100 bg-indigo-50/60 p-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-xs font-semibold text-indigo-950">Scan individual unit QRs</span>
                        <div class="flex items-center gap-2">
                            <span id="qrReleaseCounter" class="rounded-full bg-white px-2.5 py-0.5 text-[11px] font-bold text-indigo-700 ring-1 ring-indigo-200">0 / 0 scanned</span>
                            <button type="button"
                                    id="qrReleaseCameraToggleBtn"
                                    onclick="toggleReleaseQrCamera()"
                                    class="inline-flex h-7 items-center gap-1 rounded-lg border border-indigo-200 bg-white px-2.5 text-[11px] font-semibold text-indigo-700 transition hover:bg-indigo-50">
                                <i data-lucide="camera" class="h-3 w-3"></i>
                                <span>Camera</span>
                            </button>
                        </div>
                    </div>
                    <div class="mt-2 flex items-center gap-1.5">
                        <input type="text"
                               id="qrReleaseManualInput"
                               placeholder="Scan or type QR code / asset tag and press Enter…"
                               autocomplete="off"
                               onkeydown="if (event.key === 'Enter') { event.preventDefault(); submitReleaseQrScan(); }"
                               class="h-9 flex-1 rounded-lg border border-slate-200 bg-white px-3 text-xs text-slate-800 outline-none focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100">
                        <button type="button"
                                onclick="submitReleaseQrScan()"
                                class="inline-flex h-9 items-center rounded-lg bg-[#0025cc] px-3.5 text-xs font-semibold text-white transition hover:bg-blue-800">
                            Add
                        </button>
                    </div>
                    <div id="qrReleaseCameraWrap" class="mt-2 hidden overflow-hidden rounded-lg bg-slate-900">
                        <div id="qrReleaseReader"></div>
                    </div>
                    <p id="qrReleaseBanner" onclick="setQrReleaseBanner('', false)" title="Click to dismiss" class="mt-2 hidden cursor-pointer rounded-lg px-2.5 py-1.5 text-xs font-semibold"></p>
                </div>

                <div id="qrReleaseLinesList" class="space-y-2.5"></div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 bg-slate-50/70 px-5 py-3.5">
                <form id="qrReleaseQuickAllForm"
                      method="POST"
                      action="{{ route('admin.borrowing.release') }}"
                      class="inline"
                      data-pur-confirm="Release all originally reserved units on this slip without scanning individual QRs?"
                      data-pur-confirm-title="Release all reserved units?"
                      data-pur-confirm-ok="Release all">
                    @csrf
                    <input type="hidden" id="qrReleaseQuickSlipInput" name="slip" value="">
                    <button type="submit"
                            class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 transition hover:bg-slate-100">
                        <i data-lucide="package-check" class="h-3.5 w-3.5 text-slate-500"></i>
                        <span>Release all reserved</span>
                    </button>
                </form>

                <div class="flex items-center gap-2">
                    <button type="button"
                            onclick="requestCloseQrReleaseModal()"
                            class="inline-flex h-9 items-center rounded-lg border border-slate-200 bg-white px-3.5 text-xs font-semibold text-slate-600 transition hover:bg-slate-50">
                        Cancel
                    </button>
                    <button type="button"
                            id="qrReleaseCompleteBtn"
                            onclick="completeQrReleaseSubmit()"
                            disabled
                            class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#0025cc] px-4 text-xs font-semibold text-white shadow-sm transition hover:bg-blue-800 disabled:cursor-not-allowed disabled:opacity-50">
                        <span>Confirm release</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        let adminQrLibPromise = null;
        function ensureAdminQrLib() {
            if (window.Html5Qrcode) return Promise.resolve();
            if (!adminQrLibPromise) {
                adminQrLibPromise = new Promise((resolve, reject) => {
                    const s = document.createElement('script');
                    s.src = 'https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js';
                    s.onload = resolve;
                    s.onerror = () => { adminQrLibPromise = null; reject(new Error('Could not load QR camera library.')); };
                    document.head.appendChild(s);
                });
            }
            return adminQrLibPromise;
        }

        function adminCsrfToken() {
            return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
                || document.querySelector('input[name="_token"]')?.value
                || '';
        }

        // ── QR Release Modal State ──
        let qrReleaseState = { slipNo: '', borrower: '', lines: [], scannedIds: new Set() };
        let qrReleaseScanner = null;
        let qrReleaseScanBusy = false;
        let qrReleaseBannerTimer = null;

        function setQrReleaseBanner(msg, isError) {
            const el = document.getElementById('qrReleaseBanner');
            if (qrReleaseBannerTimer) {
                clearTimeout(qrReleaseBannerTimer);
                qrReleaseBannerTimer = null;
            }
            if (!el) return;
            if (!msg) {
                el.classList.add('hidden');
                el.textContent = '';
                return;
            }
            el.textContent = msg;
            el.className = 'mt-2 cursor-pointer rounded-lg px-2.5 py-1.5 text-xs font-semibold ' + (isError
                ? 'bg-rose-100 text-rose-800'
                : 'bg-emerald-100 text-emerald-800');
            el.classList.remove('hidden');
            qrReleaseBannerTimer = setTimeout(() => {
                qrReleaseBannerTimer = null;
                el.classList.add('hidden');
                el.textContent = '';
            }, 8000);
        }

        function renderQrReleaseLines() {
            const wrap = document.getElementById('qrReleaseLinesList');
            const counter = document.getElementById('qrReleaseCounter');
            const completeBtn = document.getElementById('qrReleaseCompleteBtn');
            const totalReq = qrReleaseState.lines.reduce((s, l) => s + Number(l.requested_qty || 1), 0);
            const totalScanned = qrReleaseState.scannedIds.size;

            if (counter) counter.textContent = totalScanned + ' / ' + totalReq + ' scanned';
            if (completeBtn) {
                completeBtn.disabled = totalScanned === 0;
                const isPartial = totalScanned > 0 && totalScanned < totalReq;
                completeBtn.textContent = isPartial
                    ? ('Partial release (' + totalScanned + '/' + totalReq + ')')
                    : (totalScanned > 0 ? ('Confirm release (' + totalScanned + ')') : 'Confirm release');
            }
            if (!wrap) return;

            wrap.innerHTML = qrReleaseState.lines.map((line, idx) => {
                const filled = line.scannedUnits.length >= line.requested_qty;
                const unitsHtml = line.scannedUnits.length
                    ? '<div class="mt-2 flex flex-wrap gap-1.5">' + line.scannedUnits.map((u) => `
                        <span class="inline-flex items-center gap-1 rounded-lg bg-indigo-50 px-2 py-1 text-[11px] font-semibold text-indigo-800 ring-1 ring-indigo-200">
                            <span>${escapeHtmlSafe(u.asset_tag || ('#' + u.equipment_id))}</span>
                            <button type="button" onclick="removeScannedReleaseUnit(${idx}, ${u.equipment_id})" class="ml-0.5 text-indigo-500 hover:text-rose-600" aria-label="Remove">&times;</button>
                        </span>
                    `).join('') + '</div>'
                    : '<p class="mt-1.5 text-[11px] text-slate-400">No units scanned yet.</p>';

                const subBits = [
                    line.room_name || '',
                    line.available_units > 0 ? (line.available_units + ' available in room') : '',
                ].filter(Boolean).join(' · ');

                return `
                    <div class="rounded-xl border ${filled ? 'border-emerald-200 bg-emerald-50/40' : 'border-slate-200 bg-white'} p-3">
                        <div class="flex items-center justify-between gap-2">
                            <div class="min-w-0">
                                <p class="truncate text-xs font-bold text-slate-900">${escapeHtmlSafe(line.equipment_name)}</p>
                                ${subBits ? `<p class="text-[11px] text-slate-500">${escapeHtmlSafe(subBits)}</p>` : ''}
                            </div>
                            <span class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-bold ${filled ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600'}">${line.scannedUnits.length} / ${line.requested_qty}</span>
                        </div>
                        ${unitsHtml}
                    </div>
                `;
            }).join('');
        }

        function escapeHtmlSafe(v) {
            return String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        }

        function openQrReleaseModal(payload) {
            qrReleaseState = {
                slipNo: String(payload?.slipNo || ''),
                borrower: String(payload?.borrower || ''),
                lines: (Array.isArray(payload?.lines) ? payload.lines : []).map((l) => ({
                    line_id: Number(l.line_id || 0),
                    equipment_name: String(l.equipment_name || 'Equipment'),
                    room_id: Number(l.room_id || 0),
                    room_name: String(l.room_name || ''),
                    requested_qty: Math.max(1, Number(l.requested_qty || 1)),
                    available_units: Number(l.available_units || 0),
                    scannedUnits: [],
                })),
                scannedIds: new Set(),
            };
            const title = document.getElementById('qrReleaseModalTitle');
            const sub = document.getElementById('qrReleaseModalSub');
            const quickSlip = document.getElementById('qrReleaseQuickSlipInput');
            const inp = document.getElementById('qrReleaseManualInput');
            if (title) title.textContent = 'Release · ' + qrReleaseState.slipNo;
            if (sub) sub.textContent = qrReleaseState.borrower;
            if (quickSlip) quickSlip.value = qrReleaseState.slipNo;
            if (inp) inp.value = '';
            setQrReleaseBanner('', false);
            renderQrReleaseLines();

            const modal = document.getElementById('qrReleaseModal');
            if (modal) {
                modal.classList.remove('hidden');
                modal.classList.add('flex');
                if (window.lucide) window.lucide.createIcons();
                if (inp) setTimeout(() => inp.focus(), 60);
            }
        }

        async function stopReleaseQrCamera() {
            if (qrReleaseScanner) {
                try { if (qrReleaseScanner.isScanning && qrReleaseScanner.isScanning()) await qrReleaseScanner.stop(); } catch (_) {}
                try { await qrReleaseScanner.clear(); } catch (_) {}
                qrReleaseScanner = null;
            }
            const wrap = document.getElementById('qrReleaseCameraWrap');
            if (wrap) wrap.classList.add('hidden');
        }

        function brwMinimalDialog({ tone = 'info', title, body, confirmText = 'Confirm', cancelText = 'Cancel', denyText = null, confirmStyle = 'primary', denyStyle = 'danger' }) {
            const palette = {
                warn: { bg: '#fffbeb', border: '#fde68a', color: '#d97706', svg: '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/>' },
                info: { bg: '#eef2ff', border: '#c7d2fe', color: '#0025cc', svg: '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>' },
                scan: { bg: '#ecfdf5', border: '#a7f3d0', color: '#047857', svg: '<rect width="5" height="5" x="3" y="3" rx="1"/><rect width="5" height="5" x="16" y="3" rx="1"/><rect width="5" height="5" x="3" y="16" rx="1"/><path d="M21 16h-3a2 2 0 0 0-2 2v3"/><path d="M21 21v.01"/><path d="M12 7v3a2 2 0 0 1-2 2H7"/>' },
            }[tone] || { bg: '#eef2ff', border: '#c7d2fe', color: '#0025cc', svg: '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>' };

            return Swal.fire({
                html: `
                    <div style="display:flex;align-items:flex-start;gap:13px;">
                        <div style="flex-shrink:0;width:36px;height:36px;border-radius:10px;background:${palette.bg};border:1px solid ${palette.border};color:${palette.color};display:flex;align-items:center;justify-content:center;margin-top:1px;">
                            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${palette.svg}</svg>
                        </div>
                        <div style="min-width:0;flex:1;">
                            <h3 style="margin:0;font-size:15px;font-weight:700;color:#0f172a;letter-spacing:-0.01em;line-height:1.3;">${escapeHtmlSafe(title)}</h3>
                            <p style="margin:5px 0 0;font-size:13px;line-height:1.5;color:#64748b;">${escapeHtmlSafe(body)}</p>
                        </div>
                    </div>
                `,
                width: 400,
                showCancelButton: true,
                showDenyButton: Boolean(denyText),
                reverseButtons: true,
                confirmButtonText: confirmText,
                cancelButtonText: cancelText,
                denyButtonText: denyText || undefined,
                buttonsStyling: false,
                backdrop: 'rgba(15, 23, 42, 0.45)',
                customClass: {
                    popup: 'brw-min-swal',
                    confirmButton: 'brw-min-btn brw-min-btn--' + confirmStyle,
                    denyButton: 'brw-min-btn brw-min-btn--' + denyStyle,
                    cancelButton: 'brw-min-btn brw-min-btn--ghost',
                },
            });
        }

        async function requestCloseQrReleaseModal() {
            const count = qrReleaseState.scannedIds ? qrReleaseState.scannedIds.size : 0;
            if (count > 0) {
                const msg = 'You have already scanned ' + count + ' ' + (count === 1 ? 'item' : 'items')
                    + ' for ' + (qrReleaseState.slipNo || 'this slip')
                    + '. Closing now will clear your scanned list.';
                let ok = false;
                if (window.Swal) {
                    const sw = await brwMinimalDialog({
                        tone: 'warn',
                        title: 'Discard scanned items?',
                        body: msg,
                        confirmText: 'Discard',
                        cancelText: 'Keep scanning',
                        confirmStyle: 'danger',
                    });
                    ok = Boolean(sw.isConfirmed);
                } else {
                    ok = window.confirm(msg);
                }
                if (!ok) return;
            }
            await closeQrReleaseModal();
        }

        async function closeQrReleaseModal() {
            setQrReleaseBanner('', false);
            await stopReleaseQrCamera();
            const modal = document.getElementById('qrReleaseModal');
            if (modal) {
                modal.classList.add('hidden');
                modal.classList.remove('flex');
            }
        }

        async function toggleReleaseQrCamera() {
            const wrap = document.getElementById('qrReleaseCameraWrap');
            if (!wrap) return;
            if (!wrap.classList.contains('hidden')) {
                await stopReleaseQrCamera();
                return;
            }
            wrap.classList.remove('hidden');
            try {
                await ensureAdminQrLib();
                qrReleaseScanner = new Html5Qrcode('qrReleaseReader');
                await qrReleaseScanner.start(
                    { facingMode: 'environment' },
                    { fps: 8, qrbox: { width: 200, height: 200 } },
                    async (decoded) => {
                        if (qrReleaseScanBusy) return;
                        qrReleaseScanBusy = true;
                        await verifyReleaseQrCode(String(decoded || '').trim());
                        setTimeout(() => { qrReleaseScanBusy = false; }, 900);
                    },
                    () => {}
                );
            } catch (err) {
                setQrReleaseBanner(err?.message || 'Camera unavailable. Type or use a USB scanner instead.', true);
                await stopReleaseQrCamera();
            }
        }

        async function submitReleaseQrScan() {
            const inp = document.getElementById('qrReleaseManualInput');
            if (!inp) return;
            const code = String(inp.value || '').trim();
            if (!code) return;
            inp.value = '';
            await verifyReleaseQrCode(code);
            inp.focus();
        }

        async function verifyReleaseQrCode(qr) {
            const totalReq = qrReleaseState.lines.reduce((s, l) => s + Number(l.requested_qty || 1), 0);
            if (qrReleaseState.scannedIds.size >= totalReq && totalReq > 0) {
                setQrReleaseBanner('Requested quantity (' + totalReq + ') is already filled.', true);
                return;
            }
            try {
                const res = await fetch('/admin/borrowing/' + encodeURIComponent(qrReleaseState.slipNo) + '/release/scan', {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': adminCsrfToken(),
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({ qr }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.success || !data.unit) {
                    setQrReleaseBanner(data.message || 'QR code does not match this borrow slip.', true);
                    return;
                }
                const unit = data.unit;
                if (qrReleaseState.scannedIds.has(Number(unit.equipment_id))) {
                    setQrReleaseBanner((unit.asset_tag || unit.name) + ' was already scanned.', true);
                    return;
                }
                let target = qrReleaseState.lines.find((l) => l.scannedUnits.length < l.requested_qty && l.line_id === Number(data.line_id));
                if (!target) {
                    target = qrReleaseState.lines.find((l) => l.scannedUnits.length < l.requested_qty && l.equipment_name.toLowerCase() === String(unit.name || '').toLowerCase());
                }
                if (!target) {
                    target = qrReleaseState.lines.find((l) => l.scannedUnits.length < l.requested_qty);
                }
                if (!target) {
                    setQrReleaseBanner('All requested quantities are already filled.', true);
                    return;
                }
                target.scannedUnits.push(unit);
                qrReleaseState.scannedIds.add(Number(unit.equipment_id));
                setQrReleaseBanner('Added ' + (unit.asset_tag || ('#' + unit.equipment_id)) + ' (' + target.scannedUnits.length + '/' + target.requested_qty + ')', false);
                renderQrReleaseLines();
            } catch (_) {
                setQrReleaseBanner('Could not verify QR code. Check your connection.', true);
            }
        }

        function removeScannedReleaseUnit(lineIdx, equipmentId) {
            const line = qrReleaseState.lines[lineIdx];
            if (!line) return;
            line.scannedUnits = line.scannedUnits.filter((u) => Number(u.equipment_id) !== Number(equipmentId));
            qrReleaseState.scannedIds.delete(Number(equipmentId));
            setQrReleaseBanner('Removed unit #' + equipmentId, false);
            renderQrReleaseLines();
        }

        async function completeQrReleaseSubmit() {
            const ids = Array.from(qrReleaseState.scannedIds);
            if (!ids.length) return;
            const totalReq = qrReleaseState.lines.reduce((s, l) => s + Number(l.requested_qty || 1), 0);
            const isPartial = ids.length < totalReq;
            const promptText = isPartial
                ? ('Release ' + ids.length + ' of ' + totalReq + ' requested items for ' + qrReleaseState.slipNo + '? The remaining ' + (totalReq - ids.length) + ' unfilled item(s) will be cancelled.')
                : ('Release all ' + ids.length + ' scanned item(s) for ' + qrReleaseState.slipNo + '?');

            let ok = false;
            if (window.Swal) {
                const sw = await brwMinimalDialog({
                    tone: isPartial ? 'warn' : 'info',
                    title: isPartial ? 'Complete partial release?' : 'Complete release?',
                    body: promptText,
                    confirmText: isPartial ? ('Release ' + ids.length) : 'Confirm release',
                    cancelText: 'Keep scanning',
                    confirmStyle: 'primary',
                });
                ok = Boolean(sw.isConfirmed);
            } else {
                ok = window.confirm(promptText);
            }
            if (!ok) return;

            const btn = document.getElementById('qrReleaseCompleteBtn');
            if (btn) { btn.disabled = true; btn.textContent = 'Releasing…'; }
            try {
                const res = await fetch('/admin/borrowing/' + encodeURIComponent(qrReleaseState.slipNo) + '/release/complete', {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': adminCsrfToken(),
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({ equipment_ids: ids }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.success) {
                    setQrReleaseBanner(data.message || 'Could not complete release.', true);
                    renderQrReleaseLines();
                    return;
                }
                await closeQrReleaseModal();
                window.location.reload();
            } catch (_) {
                setQrReleaseBanner('Network error while releasing equipment.', true);
                renderQrReleaseLines();
            }
        }

        // ── QR Return Scanner inside #returnModal ──
        let returnScannedEquipmentIds = new Set();
        let returnQrScanner = null;
        let returnQrScanBusy = false;
        let returnQrBannerTimer = null;

        function setReturnQrBanner(msg, isError) {
            const el = document.getElementById('returnQrStatusBanner');
            if (returnQrBannerTimer) {
                clearTimeout(returnQrBannerTimer);
                returnQrBannerTimer = null;
            }
            if (!el) return;
            if (!msg) {
                el.classList.add('hidden');
                el.textContent = '';
                return;
            }
            el.textContent = msg;
            el.className = 'mt-1.5 cursor-pointer rounded-lg px-2.5 py-1 text-[11px] font-semibold ' + (isError
                ? 'bg-rose-100 text-rose-800'
                : 'bg-emerald-100 text-emerald-800');
            el.classList.remove('hidden');
            returnQrBannerTimer = setTimeout(() => {
                returnQrBannerTimer = null;
                el.classList.add('hidden');
                el.textContent = '';
            }, 8000);
        }

        function updateReturnQrProgress() {
            const pill = document.getElementById('returnQrProgressPill');
            if (!pill) return;
            const total = effectiveReturnUnits().length;
            pill.textContent = returnScannedEquipmentIds.size + ' / ' + total + ' scanned';
        }

        async function stopReturnQrCamera() {
            if (returnQrScanner) {
                try { if (returnQrScanner.isScanning && returnQrScanner.isScanning()) await returnQrScanner.stop(); } catch (_) {}
                try { await returnQrScanner.clear(); } catch (_) {}
                returnQrScanner = null;
            }
            const wrap = document.getElementById('returnQrCameraWrap');
            if (wrap) wrap.classList.add('hidden');
        }

        function resetReturnQrUi() {
            stopReturnQrCamera();
            const inp = document.getElementById('returnQrManualInput');
            if (inp) inp.value = '';
            setReturnQrBanner('', false);
            updateReturnQrProgress();
        }

        async function toggleReturnQrCamera() {
            const wrap = document.getElementById('returnQrCameraWrap');
            if (!wrap) return;
            if (!wrap.classList.contains('hidden')) {
                await stopReturnQrCamera();
                return;
            }
            wrap.classList.remove('hidden');
            try {
                await ensureAdminQrLib();
                returnQrScanner = new Html5Qrcode('returnQrReader');
                await returnQrScanner.start(
                    { facingMode: 'environment' },
                    { fps: 8, qrbox: { width: 200, height: 200 } },
                    async (decoded) => {
                        if (returnQrScanBusy) return;
                        returnQrScanBusy = true;
                        await verifyReturnQrCode(String(decoded || '').trim());
                        setTimeout(() => { returnQrScanBusy = false; }, 1000);
                    },
                    () => {}
                );
            } catch (err) {
                setReturnQrBanner(err?.message || 'Camera unavailable. Type or use a USB scanner instead.', true);
                await stopReturnQrCamera();
            }
        }

        async function submitReturnQrScan() {
            const inp = document.getElementById('returnQrManualInput');
            if (!inp) return;
            const code = String(inp.value || '').trim();
            if (!code) return;
            inp.value = '';
            await verifyReturnQrCode(code);
            inp.focus();
        }

        async function verifyReturnQrCode(qr) {
            const slipNo = (document.getElementById('returnSlipNo')?.textContent || '').trim();
            if (!slipNo || slipNo === '—') {
                setReturnQrBanner('Slip number is unavailable for QR verification.', true);
                return;
            }
            try {
                const res = await fetch('/admin/borrowing/' + encodeURIComponent(slipNo) + '/return/scan', {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': adminCsrfToken(),
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({ qr }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.success || !data.unit) {
                    setReturnQrBanner(data.message || 'QR code does not belong to this borrowed slip.', true);
                    return;
                }
                const scanned = data.unit;
                const units = effectiveReturnUnits();
                const matched = units.find((u) => Number(u.record_id) === Number(scanned.record_id))
                    || units.find((u) => Number(u.equipment_id) === Number(scanned.equipment_id))
                    || units.find((u) => scanned.asset_tag && String(u.label || '').toLowerCase().includes(String(scanned.asset_tag).toLowerCase()));

                if (!matched) {
                    setReturnQrBanner('Matched equipment was not found in the open return list.', true);
                    return;
                }

                let chosenCondition = 'Good';
                let damageNote = '';
                if (window.Swal) {
                    const sw = await brwMinimalDialog({
                        tone: 'scan',
                        title: scanned.name || 'Mark return condition',
                        body: scanned.asset_tag ? ('Asset tag: ' + scanned.asset_tag + '. Select the physical condition of this returned unit.') : 'Select the physical condition of this returned unit.',
                        confirmText: 'Good',
                        denyText: 'Damaged',
                        cancelText: 'Cancel',
                        confirmStyle: 'success',
                        denyStyle: 'danger',
                    });
                    if (sw.isDismissed) return;
                    chosenCondition = sw.isDenied ? 'Damaged' : 'Good';

                    if (chosenCondition === 'Damaged') {
                        const noteSw = await Swal.fire({
                            html: `
                                <div style="text-align:left;">
                                    <h3 style="margin:0;font-size:15px;font-weight:700;color:#0f172a;">Describe damage (optional)</h3>
                                    <p style="margin:4px 0 10px;font-size:12.5px;color:#64748b;">${escapeHtmlSafe(scanned.name || 'Equipment')}${scanned.asset_tag ? ' · ' + escapeHtmlSafe(scanned.asset_tag) : ''}</p>
                                    <textarea id="brwScanDamageNoteInput" rows="2" placeholder="e.g. Cracked screen, loose hinge…" style="width:100%;border:1px solid #e2e8f0;border-radius:10px;padding:8px 10px;font-size:13px;color:#0f172a;outline:none;resize:none;"></textarea>
                                </div>
                            `,
                            width: 400,
                            showCancelButton: true,
                            reverseButtons: true,
                            confirmButtonText: 'Confirm Damaged',
                            cancelButtonText: 'Skip note',
                            buttonsStyling: false,
                            backdrop: 'rgba(15, 23, 42, 0.45)',
                            customClass: {
                                popup: 'brw-min-swal',
                                confirmButton: 'brw-min-btn brw-min-btn--danger',
                                cancelButton: 'brw-min-btn brw-min-btn--ghost',
                            },
                            didOpen: () => {
                                const ta = document.getElementById('brwScanDamageNoteInput');
                                if (ta) ta.focus();
                            },
                            preConfirm: () => {
                                const ta = document.getElementById('brwScanDamageNoteInput');
                                return ta ? String(ta.value || '').trim() : '';
                            },
                        });
                        if (noteSw.isConfirmed && noteSw.value) {
                            damageNote = String(noteSw.value).trim();
                        }
                    }
                }

                if (returnUnitState[matched.key]) {
                    returnUnitState[matched.key].selected = true;
                    returnUnitState[matched.key].condition = chosenCondition;
                }
                if (damageNote) {
                    const remarksEl = document.getElementById('returnRemarks');
                    if (remarksEl) {
                        const prefix = '[' + (scanned.asset_tag || scanned.name || 'Damaged') + '] ';
                        const existing = String(remarksEl.value || '').trim();
                        remarksEl.value = existing ? (existing + '\n' + prefix + damageNote) : (prefix + damageNote);
                    }
                }
                returnScannedEquipmentIds.add(matched.key);
                renderReturnUnitCards();
                syncReturnQuantities(false);
                updateReturnQrProgress();
                setReturnQrBanner((scanned.asset_tag || scanned.name) + ' verified & marked ' + chosenCondition.toUpperCase() + '.', false);
            } catch (_) {
                setReturnQrBanner('Could not verify return QR. Check your connection.', true);
            }
        }

        async function markUnscannedReturnUnitsMissing() {
            const units = effectiveReturnUnits();
            const unscanned = units.filter((u) => !returnScannedEquipmentIds.has(u.key) && returnUnitState[u.key]);
            if (!unscanned.length) {
                setReturnQrBanner('All units have already been scanned.', false);
                return;
            }

            let goodCount = 0;
            let damagedCount = 0;
            units.forEach((u) => {
                if (!returnScannedEquipmentIds.has(u.key)) return;
                const cond = returnUnitState[u.key]?.condition || 'Good';
                if (cond === 'Damaged') damagedCount++;
                else goodCount++;
            });

            if (window.Swal) {
                const missingListHtml = unscanned.map((u) => `
                    <li style="font-size:12.5px;font-weight:600;color:#991b1b;padding:2px 0;">• ${escapeHtmlSafe(u.name || 'Equipment')} ${u.label ? '<span style="font-family:monospace;font-weight:500;color:#b91c1c;">(' + escapeHtmlSafe(u.label) + ')</span>' : ''}</li>
                `).join('');
                const sw = await Swal.fire({
                    html: `
                        <div style="text-align:left;">
                            <h3 style="margin:0;font-size:15px;font-weight:700;color:#0f172a;">Return summary</h3>
                            <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:8px;">
                                <span style="padding:3px 9px;border-radius:999px;background:#ecfdf5;color:#047857;font-size:11.5px;font-weight:700;">Good: ${goodCount}</span>
                                <span style="padding:3px 9px;border-radius:999px;background:#fffbeb;color:#b45309;font-size:11.5px;font-weight:700;">Damaged: ${damagedCount}</span>
                                <span style="padding:3px 9px;border-radius:999px;background:#fef2f2;color:#dc2626;font-size:11.5px;font-weight:700;">Missing: ${unscanned.length}</span>
                            </div>
                            <div style="margin-top:12px;padding:10px 12px;border-radius:12px;background:#fef2f2;border:1px solid #fecaca;">
                                <p style="margin:0 0 6px;font-size:12px;font-weight:700;color:#b91c1c;">Unscanned items will be marked MISSING:</p>
                                <ul style="margin:0;padding:0;list-style:none;max-height:140px;overflow-y:auto;">${missingListHtml}</ul>
                            </div>
                        </div>
                    `,
                    width: 420,
                    showCancelButton: true,
                    reverseButtons: true,
                    confirmButtonText: 'Mark ' + unscanned.length + ' Missing',
                    cancelButtonText: 'Keep scanning',
                    buttonsStyling: false,
                    backdrop: 'rgba(15, 23, 42, 0.45)',
                    customClass: {
                        popup: 'brw-min-swal',
                        confirmButton: 'brw-min-btn brw-min-btn--danger',
                        cancelButton: 'brw-min-btn brw-min-btn--ghost',
                    },
                });
                if (!sw.isConfirmed) return;
            }

            unscanned.forEach((u) => {
                returnUnitState[u.key].selected = true;
                returnUnitState[u.key].condition = 'Missing';
            });
            renderReturnUnitCards();
            syncReturnQuantities(false);
            setReturnQrBanner('Marked ' + unscanned.length + ' unscanned unit' + (unscanned.length === 1 ? '' : 's') + ' as MISSING.', true);
        }
    </script>

@endsection
