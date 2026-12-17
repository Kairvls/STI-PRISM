<style>
    @keyframes scanner {
        0% {
            left: -40%;
        }

        100% {
            left: 140%;
        }
    }

    .scanner-bar {
        position: absolute;
        top: -4px;
        bottom: -4px;
        width: 180px;

        background: linear-gradient(
            90deg,
            transparent,
            rgba(255, 255, 255, 1),
            rgba(255, 255, 255, 0.7),
            transparent
        );

        filter: blur(12px);

        animation: scanner 2s linear infinite;
    }

    .report-action-label {
        display: none;
    }

    [data-report-action-list].is-inline {
        display: contents;
    }

    [data-report-action-list].is-floating {
        position: fixed;
        z-index: 80;
        display: flex;
        flex-direction: column;
        gap: 2px;
        min-width: 196px;
        padding: 6px;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        background: #fff;
        box-shadow: 0 12px 32px rgba(15, 23, 42, 0.14);
    }

    [data-report-action-list].is-floating form {
        margin: 0;
    }

    [data-report-action-list].is-floating .report-action-btn {
        display: flex;
        width: 100%;
        height: auto;
        min-height: 36px;
        align-items: center;
        justify-content: flex-start;
        gap: 8px;
        padding: 8px 10px;
        border: 0 !important;
        border-radius: 8px;
        background: transparent !important;
        color: #334155 !important;
        box-shadow: none !important;
        font-size: 13px;
        font-weight: 500;
    }

    [data-report-action-list].is-floating .report-action-btn:hover {
        background: #f8fafc !important;
    }

    [data-report-action-list].is-floating .report-action-label {
        display: inline;
    }

    [data-report-action-list].is-floating .report-action-btn.is-archive {
        color: #007a3f !important;
    }
</style>
@php
    $context = $context ?? 'maintenance';
    $isPurchaserUrgent = $context === 'purchaser-urgent';
    $listUrl = $isPurchaserUrgent ? route('purchaser.reports.urgent') : request()->url();
    $reportViewStorageKey = $isPurchaserUrgent ? 'prism-purchaser-urgent-report-view' : 'prism-report-view';
    $isArchiveView = request('archive') == 1 || request('view') === 'archive';
    $reporterOptions = $isPurchaserUrgent
        ? collect()
        : \Illuminate\Support\Facades\DB::table('reporters_table')
            ->whereExists(function ($query) use ($isArchiveView) {
                $query
                    ->select(\Illuminate\Support\Facades\DB::raw(1))
                    ->from('reports_table')
                    ->whereColumn('reports_table.report_reporter_employee_id', 'reporters_table.reporter_employee_id')
                    ->where('reports_table.report_is_archived', $isArchiveView);
            })
            ->orderBy('reporter_full_name')
            ->get(['reporter_employee_id', 'reporter_full_name']);
@endphp

<!-- ACTIVE / ARCHIVE AND DATE FILTER -->
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
<nav
    class="flex w-fit flex-wrap gap-1.5 rounded-[0.9rem] border border-slate-200 bg-white p-1.5 shadow-sm"
    aria-label="Reports list view"
>
    @foreach ([['label' => 'Active', 'icon' => 'folder-open', 'archive' => 0], ['label' => 'Archive', 'icon' => 'archive', 'archive' => 1]] as $listTab)
        @php $isCurrentTab = $isArchiveView === (bool) $listTab['archive']; @endphp
        <a
            href="{{ $listUrl }}?archive={{ $listTab['archive'] }}"
            class="inline-flex items-center gap-2 rounded-[0.65rem] px-[0.95rem] py-[0.55rem] text-[13px] transition
                {{ $isCurrentTab
                    ? 'bg-[#0025cc] font-bold text-white'
                    : 'font-semibold text-slate-500 hover:bg-slate-50 hover:text-slate-900' }}"
            @if ($isCurrentTab) aria-current="page" @endif
        >
            <i data-lucide="{{ $listTab['icon'] }}" class="h-3.5 w-3.5"></i>
            {{ $listTab['label'] }}
        </a>
    @endforeach
</nav>

<form
    method="GET"
    action="{{ $isPurchaserUrgent ? route('purchaser.reports.urgent') : '' }}"
    class="ml-auto flex items-center gap-2"
>
    @foreach (['focus', 'search', 'status', 'urgency', 'reporter', 'sort'] as $keptFilter)
        @if (request()->filled($keptFilter))
            <input type="hidden" name="{{ $keptFilter }}" value="{{ request($keptFilter) }}" />
        @endif
    @endforeach
    <input type="hidden" name="archive" value="{{ $isArchiveView ? 1 : 0 }}" />
    <i data-lucide="calendar" class="h-4 w-4 shrink-0 text-slate-400"></i>
    <input
        type="date"
        name="from"
        value="{{ request('from') }}"
        aria-label="Submitted from"
        title="Submitted from"
        onchange="this.form.requestSubmit()"
        class="h-9 rounded-lg border border-slate-200 bg-white px-2.5 text-sm text-slate-700 outline-none transition focus:border-slate-300 focus:ring-2 focus:ring-slate-900/5"
    />
    <span class="text-xs text-slate-400">to</span>
    <input
        type="date"
        name="to"
        value="{{ request('to') }}"
        aria-label="Submitted to"
        title="Submitted to"
        onchange="this.form.requestSubmit()"
        class="h-9 rounded-lg border border-slate-200 bg-white px-2.5 text-sm text-slate-700 outline-none transition focus:border-slate-300 focus:ring-2 focus:ring-slate-900/5"
    />
    @if (! $isPurchaserUrgent)
        @php $slaGuideRules = \App\Support\ReportSla::rules(); @endphp
        <div x-data="{ open: false }" class="relative" @click.outside="open = false">
            <button
                type="button"
                @click="open = !open"
                title="View SLA response and resolution timeframes set by System Admin"
                class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 hover:text-slate-950"
            >
                <i data-lucide="clock" class="h-3.5 w-3.5 text-slate-500"></i>
                <span>SLA guide</span>
            </button>

            <div
                x-show="open"
                x-cloak
                class="absolute right-0 top-[calc(100%+0.45rem)] z-40 w-80 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl"
            >
                <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3">
                    <div>
                        <p class="text-xs font-semibold text-slate-900">SLA Timeframe Guide</p>
                        <p class="text-[11px] text-slate-400">Set by System Administrator</p>
                    </div>
                    <button type="button" @click="open = false" class="text-slate-400 hover:text-slate-600" aria-label="Close">×</button>
                </div>
                <div class="px-4 py-2.5">
                    <div class="grid grid-cols-[minmax(0,1fr)_4.5rem_5rem] gap-2 border-b border-slate-100 pb-1.5 text-[10px] font-semibold uppercase tracking-wide text-slate-400">
                        <span>Priority</span>
                        <span class="text-right">Response</span>
                        <span class="text-right">Resolution</span>
                    </div>
                    <div class="divide-y divide-slate-100">
                        @foreach (\App\Support\ReportSeverity::levels() as $pLevel)
                            @php
                                $pRule = $slaGuideRules[$pLevel] ?? ['response_hours' => 24, 'resolution_hours' => 72];
                                $pPill = \App\Support\ReportSeverity::meta($pLevel)['pill'] ?? 'bg-slate-100 text-slate-700';
                            @endphp
                            <div class="grid grid-cols-[minmax(0,1fr)_4.5rem_5rem] items-center gap-2 py-2 text-xs">
                                <div>
                                    <span class="inline-flex items-center rounded-md px-2 py-0.5 text-[11px] font-semibold {{ $pPill }}">
                                        {{ $pLevel }}
                                    </span>
                                </div>
                                <span class="text-right font-semibold tabular-nums text-slate-700">
                                    {{ \App\Support\ReportSla::formatHours($pRule['response_hours']) }}
                                </span>
                                <span class="text-right font-semibold tabular-nums text-slate-900">
                                    {{ \App\Support\ReportSla::formatHours($pRule['resolution_hours']) }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                    <p class="mt-2 border-t border-slate-100 pt-2 text-[11px] text-slate-400">
                        Response = Pending → In Progress · Resolution = Submitted → Resolved.
                    </p>
                </div>
            </div>
        </div>
    @endif
</form>
</div>

<div
    class="overflow-visible rounded-2xl border border-gray-200 bg-white shadow-sm"
>

    <!-- FILTER BAR -->
    <div class="border-b border-slate-100 bg-slate-50/70 px-5 py-4">
        <div class="flex flex-col gap-3 lg:flex-row lg:items-center">
            <form
                method="GET"
                action="{{ $isPurchaserUrgent ? route('purchaser.reports.urgent') : '' }}"
                class="flex flex-1 flex-col items-stretch gap-2.5 lg:flex-row lg:items-center"
            >
                @if(request()->filled('focus'))
                    <input type="hidden" name="focus" value="{{ request('focus') }}" />
                @endif
                <input
                    type="hidden"
                    name="archive"
                    value="{{ $isArchiveView ? 1 : 0 }}"
                />
                @if (request()->filled('from'))
                    <input type="hidden" name="from" value="{{ request('from') }}" />
                @endif
                @if (request()->filled('to'))
                    <input type="hidden" name="to" value="{{ request('to') }}" />
                @endif

                <!-- SEARCH -->
                <div class="relative min-w-0 flex-1">
                    <svg class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <circle cx="11" cy="11" r="8" />
                        <path d="m21 21-4.35-4.35" />
                    </svg>
                    <input
                        type="text"
                        name="search"
                        value="{{ request('search') }}"
                        placeholder="Search ticket code, equipment, room, reporter, employee ID"
                        class="h-9 w-full rounded-lg border border-slate-200 bg-white pl-10 pr-4 text-sm text-slate-700 placeholder:text-slate-400 outline-none transition focus:border-slate-300 focus:ring-2 focus:ring-slate-900/5"
                    />
                </div>

                <!-- STATUS -->
                <div class="relative shrink-0">
                <select
                    name="status"
                    onchange="this.form.requestSubmit()"
                    class="h-9 w-full cursor-pointer appearance-none rounded-lg border border-slate-200 bg-white py-0 pl-3.5 pr-9 text-sm text-slate-700 outline-none transition focus:border-slate-300 focus:ring-2 focus:ring-slate-900/5 lg:w-[160px]"
                >
                    @if (request("archive") || $isArchiveView)
                        <option value="">All Archived Statuses</option>

                        <option
                            value="Resolved"
                            {{
                                request("status") == "Resolved"
                                    ? "selected"
                                    : ""
                            }}
                        >
                            Resolved
                        </option>

                        <option
                            value="Rejected"
                            {{
                                request("status") == "Rejected"
                                    ? "selected"
                                    : ""
                            }}
                        >
                            Rejected
                        </option>

                        <option
                            value="For Replacement"
                            {{
                                request("status") == "For Replacement"
                                    ? "selected"
                                    : ""
                            }}
                        >
                            For Replacement
                        </option>

                    @else
                        <option value="">All Statuses</option>
                        @foreach (\App\Support\ReportStatuses::ALL as $statusOption)
                            <option
                                value="{{ $statusOption }}"
                                {{ request("status") == $statusOption ? "selected" : "" }}
                            >
                                {{ \App\Support\ReportStatuses::label($statusOption) }}
                            </option>
                        @endforeach

                    @endif
                </select>
                    <svg class="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path d="m6 9 6 6 6-6" />
                    </svg>
                </div>

                <!-- DIVIDER -->
                @if (!$isPurchaserUrgent && !request()->is("maintenance/reports/urgent"))
                    <div class="hidden h-6 w-px bg-slate-200 lg:block"></div>
                @endif

                <!-- PRIORITIES BUTTON -->
                @if (!$isPurchaserUrgent && !request()->is("maintenance/reports/urgent"))
                    <div class="relative shrink-0">
                    <select
                        name="urgency"
                        onchange="this.form.requestSubmit()"
                        class="h-9 w-full cursor-pointer appearance-none rounded-lg border border-slate-200 bg-white py-0 pl-3.5 pr-9 text-sm text-slate-700 outline-none transition focus:border-slate-300 focus:ring-2 focus:ring-slate-900/5 lg:w-[160px]"
                    >
                        <option value="">All Priorities</option>
                        @foreach (\App\Support\ReportSeverity::priorities() as $priorityOption)
                            <option value="{{ $priorityOption }}" @selected(request("urgency") === $priorityOption || request("priority") === $priorityOption)>
                                {{ $priorityOption }}
                            </option>
                        @endforeach
                    </select>
                    <svg class="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path d="m6 9 6 6 6-6" />
                    </svg>
                    </div>

                @endif

                <!-- REPORTER NAME -->
                @if (!$isPurchaserUrgent)
                    <div class="relative shrink-0">
                        <select
                            name="reporter"
                            aria-label="Filter by reporter name"
                            data-searchable="1"
                            data-search-placeholder="Search reporter name…"
                            onchange="this.form.requestSubmit()"
                            class="h-9 w-full cursor-pointer appearance-none truncate rounded-lg border border-slate-200 bg-white py-0 pl-3.5 pr-9 text-sm text-slate-700 outline-none transition focus:border-slate-300 focus:ring-2 focus:ring-slate-900/5 lg:w-[170px]"
                        >
                            <option value="">All Reporters</option>
                            @foreach ($reporterOptions as $reporterOption)
                                <option
                                    value="{{ $reporterOption->reporter_employee_id }}"
                                    {{ (string) request('reporter') === (string) $reporterOption->reporter_employee_id ? 'selected' : '' }}
                                >
                                    {{ $reporterOption->reporter_full_name }}
                                </option>
                            @endforeach
                        </select>
                        <svg class="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path d="m6 9 6 6 6-6" />
                        </svg>
                    </div>

                    <!-- SORT ORDER -->
                    <div class="relative shrink-0">
                        <select
                            name="sort"
                            aria-label="Sort reports"
                            onchange="this.form.requestSubmit()"
                            class="h-9 w-full cursor-pointer appearance-none rounded-lg border border-slate-200 bg-white py-0 pl-3.5 pr-9 text-sm text-slate-700 outline-none transition focus:border-slate-300 focus:ring-2 focus:ring-slate-900/5 lg:w-[145px]"
                        >
                            <option value="" @selected(!in_array((string) request('sort', ''), ['newest', 'oldest'], true))>Priority first</option>
                            <option value="newest" @selected((string) request('sort', '') === 'newest')>Newest first</option>
                            <option value="oldest" @selected((string) request('sort', '') === 'oldest')>Oldest first</option>
                        </select>
                        <svg class="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path d="m6 9 6 6 6-6" />
                        </svg>
                    </div>
                @endif

                <!-- SEARCH BUTTON -->
                <button
                    type="submit"
                    
                    aria-label="Search"
                    class="group relative flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-neutral-100 text-slate-600 ring-1 ring-slate-200/80 transition hover:bg-neutral-200 hover:text-slate-800"
                >
                    <!--<svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" viewBox="0 0 24 24">
                        <path d="M4 8h2" />
                        <circle cx="9" cy="8" r="2.2" fill="currentColor" stroke="none" />
                        <path d="M12 8h8" />
                        <path d="M4 16h8" />
                        <circle cx="15" cy="16" r="2.2" fill="currentColor" stroke="none" />
                        <path d="M18 16h2" />
                    </svg>-->

                    <i
                            data-lucide="search"
                            class="h-4 w-4"
                        ></i>
                    <span class="pointer-events-none absolute bottom-full left-1/2 z-30 mb-1.5 -translate-x-1/2 whitespace-nowrap rounded-xl border border-slate-200/80 bg-white px-2 py-1 text-[10px] font-medium text-slate-700 opacity-0 shadow-[0_8px_24px_rgba(15,23,42,0.14)] transition group-hover:opacity-100">
                        Search
                    </span>
                </button>
            </form>

            <!-- DIVIDER -->
            <div class="hidden h-6 w-px bg-slate-200 lg:block"></div>

            <!-- VIEW TOGGLE -->
            <div
                class="flex shrink-0 items-center rounded-lg bg-slate-100 p-1"
            >
                <button
                    type="button"
                    id="card-view-btn"
                    onclick="setReportView('card')"
                    class="flex items-center gap-1.5 rounded-md px-3.5 py-1.5 text-xs font-semibold text-slate-400 transition hover:text-slate-600"
                >
                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <rect x="3" y="3" width="7" height="7" rx="1" />
                        <rect x="14" y="3" width="7" height="7" rx="1" />
                        <rect x="3" y="14" width="7" height="7" rx="1" />
                        <rect x="14" y="14" width="7" height="7" rx="1" />
                    </svg>
                    Cards
                </button>
                <button
                    type="button"
                    id="table-view-btn"
                    onclick="setReportView('table')"
                    class="flex items-center gap-1.5 rounded-md px-3.5 py-1.5 text-xs font-semibold text-slate-400 transition hover:text-slate-600"
                >
                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M3 10h18M3 6h18M3 14h18M3 18h18" /></svg>
                    Table
                </button>
            </div>
        </div>
    </div>

    <!-- CARD VIEW -->
    <div
        id="card-view"
        class="grid hidden grid-cols-1 gap-4 p-5 xl:grid-cols-2"
    >
        @forelse ($reports as $report)
        @include(
            'components.tables.partials.report-card',
            ['report' => $report, 'context' => $context]
        )
            

        @empty

            <div
                class="col-span-full flex min-h-[320px]
                    items-center justify-center px-6 py-16"
            >

                {{-- ===================================================== --}}
                {{-- EMPTY STATE --}}
                {{-- CARD VIEW --}}
                {{-- ===================================================== --}}

                <div class="flex max-w-sm flex-col items-center text-center">

                    <div
                        class="flex h-12 w-12 items-center justify-center
                            rounded-2xl border border-slate-200
                            bg-slate-50 text-slate-400"
                    >
                        <i
                            data-lucide="{{
                                request()->filled('search')
                                || request()->filled('status')
                                || request()->filled('urgency') || request()->filled('reporter') || request()->filled('from') || request()->filled('to')
                                    ? 'search-x'
                                    : 'clipboard-list'
                            }}"
                            class="h-5 w-5"
                        ></i>
                    </div>


                    <h3 class="mt-4 text-sm font-semibold text-slate-800">

                        {{
                            request()->filled('search')
                            || request()->filled('status')
                            || request()->filled('urgency') || request()->filled('reporter') || request()->filled('from') || request()->filled('to')

                                ? 'No matching reports'

                                : (
                                    $isArchiveView
                                        ? 'Archive is empty'
                                        : 'No reports yet'
                                )
                        }}

                    </h3>


                    <p class="mt-1.5 max-w-xs text-xs leading-5 text-slate-400">

                        {{
                            request()->filled('search')
                            || request()->filled('status')
                            || request()->filled('urgency') || request()->filled('reporter') || request()->filled('from') || request()->filled('to')

                                ? ($isPurchaserUrgent
                                    ? 'No urgent reports match your current search or filters.'
                                    : 'No maintenance reports match your current search or filters.')

                                : (
                                    $isArchiveView
                                        ? ($isPurchaserUrgent
                                            ? 'Archived urgent reports will appear here.'
                                            : 'Archived maintenance reports will appear here.')
                                        : ($isPurchaserUrgent
                                            ? 'Submitted urgent reports will appear here.'
                                            : 'Submitted maintenance reports will appear here.')
                                )
                        }}

                    </p>


                    @if (
                        request()->filled('search')
                        || request()->filled('status')
                        || request()->filled('urgency') || request()->filled('reporter') || request()->filled('from') || request()->filled('to')
                    )

                        <a
                            href="{{ $listUrl }}?archive={{ $isArchiveView ? 1 : 0 }}"

                            class="mt-5 inline-flex h-9 items-center gap-2
                                rounded-lg border border-slate-200
                                bg-white px-3.5
                                text-xs font-semibold text-slate-600
                                shadow-sm transition
                                hover:border-slate-300
                                hover:bg-slate-50
                                hover:text-slate-900"
                        >

                            <i
                                data-lucide="rotate-ccw"
                                class="h-3.5 w-3.5"
                            ></i>

                            Clear filters

                        </a>

                    @endif

                </div>

            </div>

        @endforelse
    </div>

    <!-- TABLE VIEW -->
    <div id="table-view" class="overflow-x-auto">
        <table class="w-full table-fixed">
            <thead>
                <tr class="border-b border-gray-100">
                    <th
                        class="w-[12%] bg-gray-50 px-5 py-3 text-left text-[12px] font-bold uppercase tracking-wider text-black"
                    >
                        Report No
                    </th>
                    <th
                        class="w-[18%] bg-gray-50 px-5 py-3 text-left text-[12px] font-bold uppercase tracking-wider text-black"
                    >
                        Reporter
                    </th>
                    <th
                        class="w-[22%] bg-gray-50 px-5 py-3 text-left text-[12px] font-bold uppercase tracking-wider text-black"
                    >
                        Room & Equipment
                    </th>
                    <!--<th
                        class="bg-gray-50 px-5 py-3 text-left text-[11px] font-bold uppercase tracking-wider text-gray-400"
                    >
                        Equipment
                    </th>-->
                    <th
                        class="w-[10%] bg-gray-50 px-5 py-3 text-left text-[12px] font-bold uppercase tracking-wider text-black"
                    >
                        Priority
                    </th>
                    <th
                        class="w-[12%] bg-gray-50 px-5 py-3 text-left text-[12px] font-bold uppercase tracking-wider text-black"
                    >
                        Status
                    </th>
                    <th
                        class="w-[12%] bg-gray-50 px-5 py-3 text-left text-[12px] font-bold uppercase tracking-wider text-black"
                    >
                        Date Submitted
                    </th>
                    <th
                        class="w-[14%] bg-gray-50 px-5 py-3 text-center text-[12px] font-bold uppercase tracking-wider text-black"
                    >
                        Actions
                    </th>
                </tr>
            </thead>
            <tbody>
                @forelse ($reports as $i => $report)
                    @php
                        $severityLevel = \App\Support\ReportSeverity::forReport($report);
                        $urgencyPill = \App\Support\ReportSeverity::meta($severityLevel)["pill"];

                        $currentStatus = $report->report_current_status;
                        $statusMap = [
                            "Pending" => \App\Support\ReportStatuses::pillClasses("Pending"),
                            "Processing" => \App\Support\ReportStatuses::pillClasses("Processing"),
                            "For Replacement" => \App\Support\ReportStatuses::pillClasses("For Replacement"),
                            "Resolved" => \App\Support\ReportStatuses::pillClasses("Resolved"),
                            "Rejected" => \App\Support\ReportStatuses::pillClasses("Rejected"),
                            "Closed / Cancelled" => \App\Support\ReportStatuses::pillClasses("Closed / Cancelled"),
                        ];
                        $canClaimPurchaserUrgent = $isPurchaserUrgent
                            && $currentStatus === 'Pending'
                            && empty($report->report_assigned_personnel_id)
                            && empty($report->report_assigned_purchaser_id);
                        $canArchivePurchaserUrgent = $isPurchaserUrgent
                            && ! $report->report_is_archived
                            && empty($report->report_assigned_personnel_id)
                            && in_array($currentStatus, ['Resolved', 'Rejected', 'For Replacement', 'Closed / Cancelled'], true)
                            && (
                                (int) $report->report_assigned_purchaser_id === (int) auth()->id()
                                || ($currentStatus === 'Rejected' && empty($report->report_assigned_purchaser_id))
                            );
                        $statusPill = $statusMap[$currentStatus] ?? "bg-slate-100 text-slate-600";
                        $canUpdate = in_array($currentStatus, ["Pending", "Processing"], true);
                        $showHistoryAction = (bool) $report->report_equipment_id;
                        $showMaintenanceArchive = ! $isPurchaserUrgent
                            && in_array($currentStatus, ["Resolved", "Rejected", "For Replacement"], true)
                            && ! $report->report_is_archived;
                        $showMaintenanceRestore = ! $isPurchaserUrgent && (bool) $report->report_is_archived;
                        $showPurchaserResolve = $isPurchaserUrgent
                            && $currentStatus === 'Processing'
                            && (int) $report->report_assigned_purchaser_id === (int) auth()->id();
                        $showPurchaserRestore = $isPurchaserUrgent
                            && $report->report_is_archived
                            && (int) $report->report_assigned_purchaser_id === (int) auth()->id();
                        $actionCount = 1 + ($showHistoryAction ? 1 : 0);
                        if ($isPurchaserUrgent) {
                            $actionCount += $canClaimPurchaserUrgent ? 2 : 0;
                            $actionCount += $showPurchaserResolve ? 2 : 0;
                            $actionCount += $canArchivePurchaserUrgent ? 1 : 0;
                            $actionCount += $showPurchaserRestore ? 1 : 0;
                        } else {
                            $actionCount += $canUpdate ? 1 : 0;
                            $actionCount += $showMaintenanceArchive ? 1 : 0;
                            $actionCount += $showMaintenanceRestore ? 1 : 0;
                        }
                        $collapseActions = $actionCount >= 4;
                        $rowBg = $loop->even ? "bg-gray-50/40" : "";
                    @endphp
                    <tr
                        class="border-b border-gray-100 hover:bg-yellow-50/30 transition {{ $rowBg }}"
                    >
                        <td class="px-5 py-4 text-sm font-semibold text-gray-500">
                            <span class="block truncate" title="{{ \App\Support\ReportGrouping::ticketCode($report) }}">
                                {{ \App\Support\ReportGrouping::ticketCode($report) }}
                            </span>
                        </td>
                        <td class="px-5 py-4">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-semibold text-gray-800" title="{{ $report->reporter_full_name ?? 'Unknown Reporter' }}">
                                    {{
                                        $report->reporter_full_name ??
                                            "Unknown Reporter"
                                    }}
                                </p>

                                <hr class="mb-1 mt-1" />

                                <p class="truncate text-xs text-black">
                                    ID: {{ $report->reporter_employee_id }}
                                </p>
                            </div>
                        </td>
                        <!--<td class="px-5 py-4 text-sm text-gray-600">
                            {{
                                $report->room_name ??
                                    "No Assigned Room"
                            }}
                        </td>
                        <td class="px-5 py-4 text-sm font-medium text-gray-700">
                            {{
                                $report->equipment_name ??
                                    "Unlisted Equipment"
                            }}
                        </td>-->

                        <td class="px-5 py-4 text-sm text-gray-600">
                            <div class="min-w-0">
                                <div class="flex min-w-0 flex-wrap items-center gap-1.5">
                                    @php
                                        $tableEqParts = \App\Support\ReportItems::splitMoreLabel(
                                            $report->equipment_display ?? $report->equipment_name ?? 'Unlisted'
                                        );
                                    @endphp
                                    <p class="min-w-0 truncate font-medium text-slate-800" title="{{ $tableEqParts['primary'] }}">
                                        {{ $tableEqParts['primary'] }}
                                    </p>
                                    @if ($tableEqParts['more'] > 0)
                                        <button
                                            type="button"
                                            onclick="openReportItemsHighlight({{ $report->report_id }})"
                                            data-tooltip="View all equipment on this ticket"
                                            class="inline-flex items-center rounded-md bg-[#0037C7]/10 px-1.5 py-0.5 text-[10px] font-bold text-[#0037C7] ring-1 ring-[#0037C7]/20 transition hover:bg-[#0037C7] hover:text-white"
                                        >
                                            +{{ $tableEqParts['more'] }} more
                                        </button>
                                    @endif
                                    @if ((int) ($report->report_related_count ?? 1) > 1)
                                        <button
                                            type="button"
                                            onclick="openReportHistory({{ $report->report_id }})"
                                            data-tooltip="{{ (int) $report->report_related_count }} reports on this equipment while it is still open"
                                            class="inline-flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full bg-rose-600 px-1 text-[10px] font-bold leading-none text-white transition hover:bg-rose-700"
                                        >
                                            {{ (int) $report->report_related_count }}
                                        </button>
                                    @endif
                                    @if ((int) ($report->repeat_flagged_count ?? 0) > 0)
                                        <button
                                            type="button"
                                            onclick="openReportItemsHighlight({{ $report->report_id }})"
                                            data-tooltip="{{ (int) $report->repeat_flagged_count }} equipment on this ticket were reported before and are still waiting"
                                            class="inline-flex shrink-0 items-center gap-1 rounded-md bg-rose-50 px-1.5 py-0.5 text-[10px] font-bold text-rose-700 ring-1 ring-rose-200 transition hover:bg-rose-600 hover:text-white"
                                        >
                                            <i data-lucide="alert-triangle" class="h-3 w-3"></i>
                                            Reported before
                                        </button>
                                    @endif
                                </div>
                                <p class="truncate text-xs text-slate-400" title="{{ implode(', ', $report->item_location_names ?? []) ?: $report->room_name }}">
                                    {{ \App\Support\ReportItems::locationLabel($report, '') }}
                                </p>
                            </div>
                        </td>

                        <td class="px-5 py-4">
                            @php $reportSla = \App\Support\ReportSla::evaluate($report); @endphp
                            <div class="flex flex-col items-start gap-1">
                                <span class="inline-flex items-center rounded-md px-2.5 py-1 text-[11px] font-medium {{ $urgencyPill }}" title="{{ $report->report_severity_reason ?? '' }}">
                                    {{ $severityLevel }}
                                </span>
                                <span
                                    class="inline-flex items-center gap-1 whitespace-nowrap rounded-md px-1.5 py-0.5 text-[10px] font-semibold {{ $reportSla['badge_class'] }}"
                                    title="{{ $reportSla['detail'] }}"
                                >
                                    {{ $reportSla['label'] }}
                                </span>
                            </div>
                        </td>
                        <td class="px-5 py-4">
                            <span class="inline-flex items-center rounded-md px-2.5 py-1 text-[11px] font-medium {{ $statusPill }}">
                                {{ \App\Support\ReportStatuses::label($currentStatus) }}
                            </span>
                        </td>
                        <td class="px-5 py-4 text-[12px] text-gray-600">
                            {{
                                \Carbon\Carbon::parse(
                                    $report->report_submitted_at,
                                )->format("M d, Y h:i A")
                            }}
                            @if (!empty($report->report_preferred_action_date))
                                <p class="mt-1 text-[11px] text-sky-700">
                                    Preferred: {{ \Carbon\Carbon::parse($report->report_preferred_action_date)->format("M d, Y") }}
                                </p>
                            @endif
                        </td>
                        <td class="px-5 py-4">
                            <div class="flex items-center justify-center gap-1.5" data-report-actions>
                                @if ($collapseActions)
                                    <button
                                        type="button"
                                        data-report-actions-toggle
                                        aria-label="Actions"
                                        aria-haspopup="menu"
                                        onclick="toggleReportRowMenu(event, this)"
                                        class="flex h-9 w-9 items-center justify-center rounded-lg bg-slate-100 text-slate-700 transition hover:bg-slate-200"
                                    >
                                        <i data-lucide="ellipsis-vertical" class="h-4 w-4"></i>
                                    </button>
                                @endif
                                <div data-report-action-list class="{{ $collapseActions ? '' : 'is-inline' }}" @if ($collapseActions) hidden @endif>
                                <button
                                    type="button"
                                    data-tooltip="View Report"
                                    onclick="openReportModal('view-modal-{{ $report->report_id }}'); switchReportViewTab({{ $report->report_id }}, 'details')"
                                    class="report-action-btn inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
                                    title="View"
                                >
                                    <i
                                        data-lucide="eye"
                                        class="h-4 w-4"
                                    ></i>
                                    <span class="report-action-label">View</span>
                                </button>
                                @if ($report->report_equipment_id)
                                    <button
                                        type="button"
                                        data-tooltip="Previous reports for this equipment"
                                        onclick="openReportHistory({{ $report->report_id }})"
                                        class="report-action-btn flex h-9 w-9 items-center justify-center rounded-lg bg-slate-100 text-slate-700 transition hover:bg-slate-200"
                                    >
                                        <i data-lucide="history" class="h-3.5 w-3.5"></i>
                                        <span class="report-action-label">History</span>
                                    </button>
                                @endif
                                @if ($isPurchaserUrgent)
                                    @if ($canClaimPurchaserUrgent)
                                        <form method="POST" action="{{ route('purchaser.reports.urgent.accept', $report->report_id) }}">
                                            @csrf
                                            <button type="submit" data-tooltip="Start processing" class="report-action-btn inline-flex h-9 items-center gap-1.5 rounded-lg bg-rose-600 px-3 text-xs font-semibold text-white transition hover:bg-rose-700">
                                                <i data-lucide="siren" class="h-3.5 w-3.5"></i>
                                                <span class="report-action-label">Start processing</span>
                                            </button>
                                        </form>
                                        <button type="button" data-tooltip="Reject Report" onclick="openReportModal('purchaser-reject-modal-{{ $report->report_id }}')" class="report-action-btn inline-flex h-9 items-center gap-1.5 rounded-lg border border-rose-200 bg-white px-3 text-xs font-semibold text-rose-700 transition hover:bg-rose-50">
                                            <i data-lucide="x" class="h-3.5 w-3.5"></i>
                                            <span class="report-action-label">Reject</span>
                                        </button>
                                    @endif
                                    @if (
                                        $currentStatus === 'Processing'
                                        && (int) $report->report_assigned_purchaser_id === (int) auth()->id()
                                    )
                                        <button type="button" data-tooltip="Resolve report" onclick="openReportModal('purchaser-resolve-modal-{{ $report->report_id }}')" class="report-action-btn inline-flex h-9 items-center gap-1.5 rounded-lg bg-emerald-600 px-3 text-xs font-semibold text-white transition hover:bg-emerald-700">
                                            <i data-lucide="circle-check" class="h-3.5 w-3.5"></i>
                                            <span class="report-action-label">Resolve</span>
                                        </button>
                                        <button type="button" data-tooltip="Send for replacement" onclick="openReportModal('purchaser-replacement-modal-{{ $report->report_id }}')" class="report-action-btn inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 transition hover:bg-slate-50">
                                            <i data-lucide="package-search" class="h-3.5 w-3.5"></i>
                                            <span class="report-action-label">For replacement</span>
                                        </button>
                                    @endif
                                    @if ($canArchivePurchaserUrgent)
                                        <form
                                            method="POST"
                                            action="{{ route('purchaser.reports.urgent.archive', $report->report_id) }}"
                                            data-pur-confirm="Archive this urgent report?"
                                            data-pur-confirm-title="Archive Report"
                                            data-pur-confirm-ok="Archive"
                                            data-pur-confirm-kind="archive"
                                        >
                                            @csrf
                                            <button data-tooltip="Archive" title="Archive" aria-label="Archive" class="report-action-btn is-archive inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-[#007a3f] transition hover:bg-slate-50">
                                                <i data-lucide="archive" class="h-4 w-4"></i>
                                                <span class="report-action-label">Archive</span>
                                            </button>
                                        </form>
                                    @endif
                                    @if ($report->report_is_archived && (int) $report->report_assigned_purchaser_id === (int) auth()->id())
                                        <form method="POST" action="{{ route('purchaser.reports.urgent.restore', $report->report_id) }}">
                                            @csrf
                                            <button data-tooltip="Restore Report" class="report-action-btn flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 text-xs text-[#0025cc] transition hover:bg-slate-50">
                                                <i data-lucide="archive-restore" class="h-3.5 w-3.5"></i>
                                                <span class="report-action-label">Restore</span>
                                            </button>
                                        </form>
                                    @endif
                                @else
                                @if ($canUpdate)
                                    <button
                                        type="button"
                                        data-tooltip="Update Report Status"
                                        onclick="openReportModal('update-modal-{{ $report->report_id }}')"
                                        class="report-action-btn flex h-9 w-9 items-center justify-center rounded-lg bg-[#0025cc] text-white transition hover:bg-[#001db3]"
                                    >
                                        <i
                                            data-lucide="refresh-cw"
                                            class="h-3.5 w-3.5"
                                        ></i>
                                        <span class="report-action-label">Update status</span>
                                    </button>
                                @endif
                                @if (
                                    in_array($currentStatus, ["Resolved", "Rejected", "For Replacement"]) &&
                                    !$report->report_is_archived
                                )
                                    <form
                                        method="POST"
                                        action="/maintenance/reports/archive/{{ $report->report_id }}"
                                        data-pur-confirm="Archive this report?"
                                        data-pur-confirm-title="Archive Report"
                                        data-pur-confirm-ok="Archive"
                                        data-pur-confirm-kind="archive"
                                    >
                                        @csrf

                                        <button
                                            data-tooltip="Archive"
                                            title="Archive"
                                            aria-label="Archive"
                                            class="report-action-btn is-archive inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-[#007a3f] transition hover:bg-slate-50"
                                        >
                                            <i
                                                data-lucide="archive"
                                                class="h-4 w-4"
                                            ></i>
                                            <span class="report-action-label">Archive</span>
                                        </button>
                                    </form>
                                @endif
                                @if ($report->report_is_archived)
                                    <form
                                        method="POST"
                                        action="/maintenance/reports/restore/{{ $report->report_id }}"
                                    >
                                        @csrf

                                        <button data-tooltip="Restore Report" class="report-action-btn flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 text-xs text-[#0025cc] transition hover:bg-slate-50">
                                        <i data-lucide="archive-restore" class="h-3.5 w-3.5"></i>
                                        <span class="report-action-label">Restore</span>
                                        </button>
                                    </form>

                                @endif
                                @endif
                                </div>
                            </div>
                        </td>
                    </tr>
                @empty

                    <tr>

                        <td
                            colspan="7"
                            class="px-6 py-16 text-center"
                        >

                            {{-- ===================================================== --}}
                            {{-- EMPTY STATE --}}
                            {{-- TABLE VIEW --}}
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
                                        data-lucide="{{
                                            request()->filled('search')
                                            || request()->filled('status')
                                            || request()->filled('urgency') || request()->filled('reporter') || request()->filled('from') || request()->filled('to')
                                                ? 'search-x'
                                                : 'clipboard-list'
                                        }}"
                                        class="h-5 w-5"
                                    ></i>
                                </div>


                                {{-- ================================================= --}}
                                {{-- TITLE --}}
                                {{-- ================================================= --}}

                                <h3 class="mt-4 text-sm font-semibold text-slate-800">

                                    {{
                                        request()->filled('search')
                                        || request()->filled('status')
                                        || request()->filled('urgency') || request()->filled('reporter') || request()->filled('from') || request()->filled('to')

                                            ? 'No matching reports'

                                            : (
                                                $isArchiveView
                                                    ? 'Archive is empty'
                                                    : 'No reports yet'
                                            )
                                    }}

                                </h3>


                                {{-- ================================================= --}}
                                {{-- DESCRIPTION --}}
                                {{-- ================================================= --}}

                                <p
                                    class="mt-1.5 max-w-xs text-xs leading-5
                                        text-slate-400"
                                >

                                    {{
                                        request()->filled('search')
                                        || request()->filled('status')
                                        || request()->filled('urgency') || request()->filled('reporter') || request()->filled('from') || request()->filled('to')

                                            ? ($isPurchaserUrgent
                                                ? 'No urgent reports match your current search or filters.'
                                                : 'No maintenance reports match your current search or filters.')

                                            : (
                                                $isArchiveView
                                                    ? ($isPurchaserUrgent
                                                        ? 'Archived urgent reports will appear here.'
                                                        : 'Archived maintenance reports will appear here.')
                                                    : ($isPurchaserUrgent
                                                        ? 'Submitted urgent reports will appear here.'
                                                        : 'Submitted maintenance reports will appear here.')
                                            )
                                    }}

                                </p>


                                {{-- ================================================= --}}
                                {{-- CLEAR FILTERS --}}
                                {{-- ONLY SHOW WHEN SEARCHING OR FILTERING --}}
                                {{-- ================================================= --}}

                                @if (
                                    request()->filled('search')
                                    || request()->filled('status')
                                    || request()->filled('urgency') || request()->filled('reporter') || request()->filled('from') || request()->filled('to')
                                )

                                    <a
                                        href="{{ $listUrl }}?archive={{ $isArchiveView ? 1 : 0 }}"

                                        class="mt-5 inline-flex h-9 items-center gap-2
                                            rounded-lg border border-slate-200
                                            bg-white px-3.5
                                            text-xs font-semibold text-slate-600
                                            shadow-sm transition
                                            hover:border-slate-300
                                            hover:bg-slate-50
                                            hover:text-slate-900"
                                    >

                                        <i
                                            data-lucide="rotate-ccw"
                                            class="h-3.5 w-3.5"
                                        ></i>

                                        Clear filters

                                    </a>

                                @endif

                            </div>

                        </td>

                    </tr>

                @endforelse
            </tbody>
        </table>
    </div>

    <!-- PAGINATION -->
    <div
        class="flex items-center justify-between border-t border-gray-100 bg-gray-50/50 px-5 py-3"
    >
        <p class="text-xs text-gray-400">{{ $reports->total() }} report{{
            $reports->total() !== 1
                ? "s"
                : ""
        }} found</p>
        {{ $reports->links() }}
    </div>
</div>
</div>
@include('components.tables.partials.report-view-drawers', [
    'reports' => $reports,
    'ticketLinkBase' => $isPurchaserUrgent ? null : url('/maintenance/reports'),
])

<!-- UPDATE MODALS -->
@unless($isPurchaserUrgent)
@foreach ($reports as $report)
    @php
        $statusDotClasses = match ($report->report_current_status) {
            'Pending' => 'bg-amber-500',
            'Processing' => 'bg-blue-500',
            'For Replacement' => 'bg-orange-500',
            'Resolved' => 'bg-emerald-500',
            'Rejected' => 'bg-red-500',
            'Closed / Cancelled' => 'bg-slate-500',
            default => 'bg-gray-400',
        };
        $updateItems = collect($report->report_items ?? []);
        $openUpdateItems = $updateItems->filter(
            fn ($item) => in_array($item->report_item_status, ['Pending', 'Processing', 'Waiting for Parts'], true)
        );
        $isMultiItemUpdate = $updateItems->count() > 1;
        $usePerItemPicker = $isMultiItemUpdate
            && in_array($report->report_current_status, ['Processing', 'Waiting for Parts'], true)
            && $openUpdateItems->isNotEmpty();
    @endphp
    <div id="update-modal-{{ $report->report_id }}" class="fixed inset-0 z-50 hidden bg-[#0b1220]/70">
        <div
            class="flex h-full w-full items-center justify-center p-4"
            onclick="closeReportModal('update-modal-{{ $report->report_id }}')"
        >
            <div
                class="flex max-h-[86vh] w-full max-w-lg flex-col overflow-hidden rounded-2xl bg-white shadow-2xl"
                onclick="event.stopPropagation()"
            >
                {{-- Header --}}
                <div class="flex shrink-0 items-start justify-between border-b border-gray-100 px-6 py-5">
                    <div class="min-w-0">
                        <p class="text-xs font-semibold uppercase tracking-wider text-gray-400">
                            {{ \App\Support\ReportGrouping::ticketCode($report) }}
                        </p>
                        <h2 class="mt-1 text-xl font-semibold text-gray-900">
                            Update Status
                        </h2>
                        <p class="mt-1 text-sm text-gray-500">
                            Change the current maintenance status.
                        </p>
                    </div>
                    <button
                        type="button"
                        onclick="closeReportModal('update-modal-{{ $report->report_id }}')"
                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700"
                        aria-label="Close"
                    >
                        <i data-lucide="x" class="h-5 w-5"></i>
                    </button>
                </div>

                <form
                    action="/maintenance/reports/update-status/{{ $report->report_id }}"
                    method="POST"
                    enctype="multipart/form-data"
                    class="flex min-h-0 flex-1 flex-col"
                >
                    @csrf

                    <div class="min-h-0 flex-1 space-y-6 overflow-y-auto px-6 py-6">
                        {{-- Current status --}}
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wider text-gray-400">
                                Current Status
                            </p>
                            <div class="mt-2 flex items-center gap-2">
                                <span class="h-2 w-2 rounded-full {{ $statusDotClasses }}"></span>
                                <span class="text-sm font-semibold text-gray-900">
                                    {{ \App\Support\ReportStatuses::label($report->report_current_status) }}
                                </span>
                            </div>
                        </div>

                        @if ($usePerItemPicker)
                            @include('maintenance-personnel.reports.partials.multi-item-status-picker', [
                                'items' => $updateItems,
                                'notesTargetId' => 'notes-section-'.$report->report_id,
                                'imageTargetId' => 'image-section-'.$report->report_id,
                                'replacementWarnTargetId' => 'replacement-warning-'.$report->report_id,
                                'submitBtnTargetId' => 'update-submit-btn-'.$report->report_id,
                            ])
                        @else
                            {{-- Change status --}}
                            <div>
                                <p class="mb-2.5 text-sm font-semibold text-gray-700">
                                    New Status <span class="text-red-500">*</span>
                                </p>
                                @include('maintenance-personnel.reports.partials.status-choice-cards', [
                                    'currentStatus' => $report->report_current_status,
                                ])

                                @if ($report->report_current_status == "Pending")
                                    <div id="start-info-{{ $report->report_id }}" class="mt-3 hidden items-start gap-2 rounded-xl bg-gray-50 px-3.5 py-3 text-xs leading-5 text-gray-500">
                                        <i data-lucide="info" class="mt-0.5 h-4 w-4 shrink-0"></i>
                                        <p>
                                            Starting this report will make you responsible for handling it.
                                            @if ($isMultiItemUpdate)
                                                You can resolve or send individual equipment for replacement after starting.
                                            @endif
                                        </p>
                                    </div>
                                @endif
                            </div>
                        @endif

                        <div id="notes-section-{{ $report->report_id }}" class="hidden">
                            <label for="remarks-{{ $report->report_id }}" class="mb-1.5 block text-sm font-medium text-slate-700">
                                Remarks <span id="remarks-badge-{{ $report->report_id }}" class="font-normal text-slate-400">(optional)</span>
                            </label>
                            <textarea
                                id="remarks-{{ $report->report_id }}"
                                name="remarks"
                                rows="4"
                                maxlength="{{ \App\Support\InputLimits::NOTES }}"
                                placeholder="Findings, actions taken, or justification"
                                class="w-full resize-none rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm leading-6 text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-slate-400"
                            ></textarea>
                        </div>

                        <div id="image-section-{{ $report->report_id }}" class="hidden">
                            <label class="mb-1.5 block text-sm text-slate-600">
                                Proof image <span class="text-slate-400">(optional)</span>
                            </label>
                            <label
                                for="proof_image_{{ $report->report_id }}"
                                class="flex cursor-pointer items-center gap-3 rounded-lg border border-slate-200 px-3 py-3 transition hover:bg-slate-50"
                            >
                                <div
                                    id="upload-icon-{{ $report->report_id }}"
                                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-md bg-slate-100 text-slate-500"
                                >
                                    <i data-lucide="image-plus" class="h-4 w-4"></i>
                                </div>
                                <div id="upload-text-container-{{ $report->report_id }}" class="min-w-0 flex-1">
                                    <p class="text-sm text-slate-800">Upload image</p>
                                    <p class="text-xs text-slate-400">PNG, JPG, JPEG or WEBP · 10MB max</p>
                                </div>
                                <input
                                    type="file"
                                    id="proof_image_{{ $report->report_id }}"
                                    name="proof_image"
                                    accept="image/*"
                                    onchange="previewImage(this, '{{ $report->report_id }}')"
                                    class="hidden"
                                />
                            </label>
                            <div
                                id="preview-container-{{ $report->report_id }}"
                                class="relative mt-3 hidden overflow-hidden rounded-lg border border-slate-200"
                            >
                                <img
                                    id="preview-img-{{ $report->report_id }}"
                                    class="max-h-48 w-full object-contain"
                                    alt="Proof preview"
                                />
                                <div class="absolute right-2 top-2 flex gap-1">
                                    <button
                                        type="button"
                                        onclick="openLightbox('preview-img-{{ $report->report_id }}')"
                                        data-tooltip="View image"
                                        class="flex h-8 w-8 items-center justify-center rounded-md bg-white text-slate-600 shadow-sm"
                                    >
                                        <i data-lucide="zoom-in" class="h-4 w-4"></i>
                                    </button>
                                    <button
                                        type="button"
                                        onclick="removeUploadedImage('{{ $report->report_id }}')"
                                        data-tooltip="Remove image"
                                        class="flex h-8 w-8 items-center justify-center rounded-md bg-white text-slate-600 shadow-sm hover:text-rose-600"
                                    >
                                        <i data-lucide="trash-2" class="h-4 w-4"></i>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <p
                            id="replacement-warning-{{ $report->report_id }}"
                            class="hidden text-sm text-amber-700"
                        >
                            The inventory is checked for stock first. If a matching unit is in storage you can swap it in; otherwise this creates a procurement request for the Purchaser Department.
                        </p>
                    </div>

                    {{-- Footer --}}
                    <div class="flex shrink-0 items-center justify-end gap-3 border-t border-gray-100 bg-gray-50/70 px-6 py-4">
                        <button
                            type="button"
                            onclick="closeReportModal('update-modal-{{ $report->report_id }}')"
                            class="rounded-xl border border-gray-200 bg-white px-4 py-2.5 text-sm font-semibold text-gray-700 transition hover:bg-gray-50"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            id="update-submit-btn-{{ $report->report_id }}"
                            class="rounded-xl bg-[#0025cc] px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#001fad]"
                        >
                            Update status
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endforeach

{{-- REJECT MODALS (original design) --}}
@foreach ($reports as $report)
    @continue($report->report_current_status !== 'Pending')
    @php
        $equipmentLabel = $report->equipment_display
            ?? $report->equipment_name
            ?? ($report->report_unlisted_equipment_name ?? "Equipment Report");
    @endphp
    <div id="reject-modal-{{ $report->report_id }}" class="fixed inset-0 z-50 hidden bg-[#0b1220]/70">
        <div
            class="flex h-full w-full items-center justify-center p-3 sm:p-6"
            onclick="closeReportModal('reject-modal-{{ $report->report_id }}')"
        >
            <div
                class="flex max-h-[86vh] w-full max-w-md flex-col overflow-hidden rounded-2xl bg-white shadow-xl"
                onclick="event.stopPropagation()"
            >
                <div class="flex items-start justify-between gap-4 px-6 pt-6">
                    <div class="min-w-0">
                        <p class="text-xs text-slate-400">{{ \App\Support\ReportGrouping::ticketCode($report) }} · {{ $report->report_current_status }}</p>
                        <h2 class="mt-1 truncate text-xl font-semibold tracking-tight text-slate-900">
                            {{ $equipmentLabel }}
                        </h2>
                    </div>
                    <button
                        type="button"
                        onclick="closeReportModal('reject-modal-{{ $report->report_id }}')"
                        class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-900"
                        aria-label="Close modal"
                    >
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>

                <form
                    action="/maintenance/reports/update-status/{{ $report->report_id }}"
                    method="POST"
                    class="flex min-h-0 flex-1 flex-col"
                >
                    @csrf
                    <input type="hidden" name="status" value="Rejected" />

                    <div class="min-h-0 flex-1 space-y-5 overflow-y-auto px-6 py-6">
                        <div>
                            <label class="mb-1.5 block text-sm text-slate-600">
                                Status
                            </label>
                            <div class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-900">
                                Rejected
                            </div>
                        </div>

                        <div>
                            <label for="reject-remarks-{{ $report->report_id }}" class="mb-1.5 block text-sm text-slate-600">
                                Remarks <span class="text-slate-400">(optional)</span>
                            </label>
                            <textarea
                                id="reject-remarks-{{ $report->report_id }}"
                                name="remarks"
                                rows="4"
                                maxlength="{{ \App\Support\InputLimits::NOTES }}"
                                placeholder="Findings, actions taken, or justification"
                                class="w-full resize-none rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm leading-6 text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-slate-400"
                            ></textarea>
                        </div>
                    </div>

                    <div class="flex shrink-0 justify-end gap-2 px-6 pb-6">
                        <button
                            type="button"
                            onclick="closeReportModal('reject-modal-{{ $report->report_id }}')"
                            class="rounded-lg px-4 py-2 text-sm font-medium text-slate-500 transition hover:bg-slate-100 hover:text-slate-900"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            class="rounded-lg bg-[#0037C7] px-4 py-2 text-sm font-medium text-white transition hover:bg-[#002C9B]"
                        >
                            Update
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endforeach
@endunless

@if($isPurchaserUrgent)
    @include('components.tables.partials.purchaser-urgent-report-modals', ['reports' => $reports])
@endif

<!-- GLOBAL LIGHTBOX MODAL CONTAINER -->
<div
    id="global-image-lightbox"
    class="animate-fade-in fixed inset-0 z-[100] flex hidden items-center justify-center bg-black/90 p-4 backdrop-blur-md"
    onclick="closeLightbox()"
>
    <!-- Top Bar Control Controls -->
    <div class="absolute right-4 top-4 flex items-center gap-3">
        <span
            id="lightbox-filename"
            class="hidden font-mono text-xs text-slate-400 sm:inline-block"
        ></span>
        <button
            type="button"
            onclick="closeLightbox()"
            class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/10 text-white transition hover:bg-white/20"
        >
            <i data-lucide="x" class="h-5 w-5"></i>
        </button>
    </div>

    <!-- Large Zoomed Dynamic Target Element -->
    <div
        class="max-h-[85vh] max-w-4xl overflow-hidden rounded-xl border border-white/10 shadow-2xl"
        onclick="event.stopPropagation()"
    >
        <img
            id="lightbox-target-img"
            class="h-full max-h-[85vh] w-full object-contain"
            src=""
            alt="Expanded Proof Preview"
        />
    </div>
</div>

@include('maintenance-personnel.reports.partials.replacement-stock-picker')

@once
<style>
    .swal2-container {
        z-index: 100000 !important;
    }
    .rpt-min-popup {
        border-radius: 16px !important;
        padding: 24px 24px 20px !important;
        width: 390px !important;
        max-width: calc(100vw - 2rem) !important;
        box-shadow: 0 20px 50px -12px rgba(15, 23, 42, 0.22), 0 0 0 1px rgba(15, 23, 42, 0.06) !important;
        text-align: left !important;
    }
    .rpt-min-title {
        font-size: 16px !important;
        font-weight: 600 !important;
        color: #0f172a !important;
        padding: 0 !important;
        margin: 0 0 6px !important;
        letter-spacing: -0.01em !important;
    }
    .rpt-min-html {
        font-size: 13px !important;
        line-height: 1.5 !important;
        color: #64748b !important;
        padding: 0 !important;
        margin: 0 !important;
    }
    .rpt-min-actions {
        margin: 20px 0 0 !important;
        padding: 0 !important;
        width: 100% !important;
        justify-content: flex-end !important;
        gap: 8px !important;
    }
    .rpt-min-btn-cancel {
        background: #ffffff !important;
        color: #475569 !important;
        border: 1px solid #e2e8f0 !important;
        border-radius: 10px !important;
        padding: 8px 14px !important;
        font-size: 13px !important;
        font-weight: 500 !important;
        margin: 0 !important;
        cursor: pointer !important;
    }
    .rpt-min-btn-cancel:hover {
        background: #f8fafc !important;
        color: #0f172a !important;
    }
    .rpt-min-btn-danger {
        background: #dc2626 !important;
        color: #ffffff !important;
        border: none !important;
        border-radius: 10px !important;
        padding: 8px 16px !important;
        font-size: 13px !important;
        font-weight: 600 !important;
        margin: 0 !important;
        cursor: pointer !important;
    }
    .rpt-min-btn-danger:hover {
        background: #b91c1c !important;
    }
</style>
@endonce

<script>
    function reportUpdateModalHasChanges(modal) {
        if (!modal) return false;
        const hasPerItem = Array.from(modal.querySelectorAll('input[data-mi-input]'))
            .some((el) => (el.value || '').trim() !== '');
        if (hasPerItem) return true;
        if (modal.querySelector('input[type="radio"][name="status"]:checked')) return true;
        const remarks = modal.querySelector('textarea[name="remarks"]');
        if (remarks && remarks.value.trim() !== '') return true;
        const file = modal.querySelector('input[type="file"][name="proof_image"]');
        if (file && file.files && file.files.length > 0) return true;
        return false;
    }

    function resetReportUpdateModal(modal) {
        if (!modal) return;
        const form = modal.querySelector('form');
        if (form) form.reset();
        modal.querySelectorAll('input[data-mi-input]').forEach((el) => { el.value = ''; });
        const root = modal.querySelector('[data-mi-root]');
        if (root && typeof window.miSyncPicker === 'function') {
            window.miSyncPicker(root);
        }
        const m = (modal.id || '').match(/^update-modal-(\d+)$/);
        if (m) {
            const reportId = m[1];
            ['notes-section-', 'image-section-', 'replacement-warning-', 'start-info-'].forEach((prefix) => {
                document.getElementById(prefix + reportId)?.classList.add('hidden');
            });
            if (typeof window.removeUploadedImage === 'function') {
                window.removeUploadedImage(reportId);
            }
        }
    }

    function openReportModal(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) modal.classList.remove("hidden");
        if (typeof window.initReportEquipmentTabCarousels === "function") {
            window.requestAnimationFrame(function () {
                window.initReportEquipmentTabCarousels();
            });
        }
    }

    function closeReportModal(modalId, force) {
        const modal = document.getElementById(modalId);
        if (!modal || modal.classList.contains("hidden")) return;

        if (!force && modalId.startsWith("update-modal-") && reportUpdateModalHasChanges(modal)) {
            if (typeof Swal !== "undefined") {
                Swal.fire({
                    title: "Discard unsaved changes?",
                    text: "You have unsaved status selections or notes. Closing now will clear them.",
                    showCancelButton: true,
                    reverseButtons: true,
                    confirmButtonText: "Discard",
                    cancelButtonText: "Keep editing",
                    buttonsStyling: false,
                    backdrop: "rgba(15, 23, 42, 0.45)",
                    customClass: {
                        popup: "rpt-min-popup",
                        title: "rpt-min-title",
                        htmlContainer: "rpt-min-html",
                        actions: "rpt-min-actions",
                        confirmButton: "rpt-min-btn-danger",
                        cancelButton: "rpt-min-btn-cancel",
                    },
                }).then((res) => {
                    if (res.isConfirmed) {
                        resetReportUpdateModal(modal);
                        modal.classList.add("hidden");
                    }
                });
                return;
            }
            if (!window.confirm("Discard unsaved status selections or notes?")) return;
            resetReportUpdateModal(modal);
        }

        modal.classList.add("hidden");
    }

    document.addEventListener("keydown", function (event) {
        if (event.key !== "Escape") return;
        const stockModal = document.getElementById("replacementStockModal");
        if (stockModal && !stockModal.classList.contains("hidden")) return;
        if (typeof Swal !== "undefined" && Swal.isVisible && Swal.isVisible()) return;
        const openUpdate = document.querySelector('[id^="update-modal-"]:not(.hidden)');
        if (openUpdate) {
            closeReportModal(openUpdate.id);
        }
    });

    function switchReportViewTab(reportId, tab) {
        const detailsPanel = document.getElementById(`report-panel-details-${reportId}`);
        const historyPanel = document.getElementById(`report-panel-history-${reportId}`);
        const detailsTab = document.getElementById(`report-tab-details-${reportId}`);
        const historyTab = document.getElementById(`report-tab-history-${reportId}`);

        if (!detailsPanel || !historyPanel || !detailsTab || !historyTab) {
            return;
        }

        const showHistory = tab === "history";
        detailsPanel.classList.toggle("hidden", showHistory);
        historyPanel.classList.toggle("hidden", !showHistory);

        const historyCountBox = document.getElementById(`report-rail-history-count-${reportId}`);
        if (historyCountBox) {
            historyCountBox.classList.toggle("hidden", !showHistory);
        }

        const activeTab =
            "border-b-2 border-[#0037C7] px-1 pb-3 text-sm font-medium text-slate-900";
        const idleTab =
            "border-b-2 border-transparent px-1 pb-3 text-sm font-medium text-slate-400 hover:text-slate-600";

        detailsTab.className = showHistory ? idleTab : activeTab;
        historyTab.className = showHistory ? activeTab : idleTab;
    }

    function openReportHistory(reportId) {
        openReportModal(`view-modal-${reportId}`);
        switchReportViewTab(reportId, "history");
    }

    function openReportItemsHighlight(reportId) {
        openReportModal(`view-modal-${reportId}`);
        switchReportViewTab(reportId, "details");

        window.setTimeout(function () {
            const panel = document.getElementById(
                `report-equipment-items-${reportId}`
            );
            if (!panel) return;

            panel.scrollIntoView({ behavior: "smooth", block: "nearest" });
            panel.classList.add(
                "ring-2",
                "ring-[#0037C7]",
                "ring-offset-2",
                "bg-sky-50/80"
            );

            window.setTimeout(function () {
                panel.classList.remove(
                    "ring-2",
                    "ring-[#0037C7]",
                    "ring-offset-2",
                    "bg-sky-50/80"
                );
            }, 1800);

            if (typeof lucide !== "undefined") lucide.createIcons();
        }, 80);
    }

    function setReportView(view) {
        const tableView = document.getElementById("table-view");
        const cardView = document.getElementById("card-view");
        const tableBtn = document.getElementById("table-view-btn");
        const cardBtn = document.getElementById("card-view-btn");
        if (!tableView || !cardView || !tableBtn || !cardBtn) return;

        const showTable = view === "table";
        tableView.classList.toggle("hidden", !showTable);
        cardView.classList.toggle("hidden", showTable);

        const activeClass = ["bg-white", "text-slate-900", "shadow-sm"];
        const inactiveClass = ["text-slate-400"];

        [tableBtn, cardBtn].forEach((btn) => {
            btn.classList.remove(...activeClass, ...inactiveClass);
        });

        if (showTable) {
            tableBtn.classList.add(...activeClass);
            cardBtn.classList.add(...inactiveClass);
        } else {
            cardBtn.classList.add(...activeClass);
            tableBtn.classList.add(...inactiveClass);
        }

        localStorage.setItem(@json($reportViewStorageKey), view);
    }

    document.addEventListener("DOMContentLoaded", function () {
        const savedView = localStorage.getItem(@json($reportViewStorageKey)) || "table";

        setReportView(savedView);
    });

    /* ==========================================
    STATUS FIELD TOGGLER
    ========================================== */

    function toggleStatusFields(selectElement) {
        const form = selectElement.closest("form");

        if (!form) return;

        const notes = form.querySelector('[id^="notes-section"]');
        const remarksInput = form.querySelector('textarea[name="remarks"]');
        const remarksBadge = form.querySelector('[id^="remarks-badge"]');
        const startInfo = form.querySelector('[id^="start-info"]');

        const image = form.querySelector('[id^="image-section"]');

        const replacementWarning = form.querySelector(
            '[id^="replacement-warning"]',
        );

        // Hide everything first
        if (notes) {
            notes.classList.add("hidden");
        }
        if (remarksInput) {
            remarksInput.required = false;
            remarksInput.placeholder = "Findings, actions taken, or justification";
        }
        if (remarksBadge) {
            remarksBadge.textContent = "(optional)";
            remarksBadge.className = "font-normal text-slate-400";
        }
        if (startInfo) {
            startInfo.classList.add("hidden");
            startInfo.classList.remove("flex");
        }

        if (image) {
            image.classList.add("hidden");
        }

        if (replacementWarning) {
            replacementWarning.classList.add("hidden");
        }

        // IN PROGRESS (PROCESSING)
        if (selectElement.value === "Processing") {
            if (startInfo) {
                startInfo.classList.remove("hidden");
                startInfo.classList.add("flex");
            }
        }

        // RESOLVED
        else if (selectElement.value === "Resolved") {
            if (notes) {
                notes.classList.remove("hidden");
            }

            if (image) {
                image.classList.remove("hidden");
            }
        }

        // REJECTED OR CLOSED / CANCELLED (remarks required)
        else if (
            selectElement.value === "Rejected" ||
            selectElement.value === "Closed / Cancelled"
        ) {
            if (notes) {
                notes.classList.remove("hidden");
            }
            if (remarksInput) {
                remarksInput.required = true;
                remarksInput.placeholder =
                    selectElement.value === "Rejected"
                        ? "Provide the reason for rejecting this report..."
                        : "Provide the reason for closing/cancelling this report...";
            }
            if (remarksBadge) {
                remarksBadge.textContent = "*";
                remarksBadge.className = "font-semibold text-rose-500";
            }
        }

        // FOR REPLACEMENT
        else if (selectElement.value === "For Replacement") {
            if (notes) {
                notes.classList.remove("hidden");
            }

            if (image) {
                image.classList.remove("hidden");
            }

            if (replacementWarning) {
                replacementWarning.classList.remove("hidden");
            }
        }
    }

    /* ==========================================
    DROPDOWN CHANGE EVENT
    ========================================== */

    document.addEventListener("change", function (e) {
        if (
            !e.target.matches(
                'select[name="status"], input[type="radio"][name="status"]',
            )
        )
            return;

        toggleStatusFields(e.target);
    });

    /* ==========================================
    IMAGE PREVIEW
    ========================================== */

    document.addEventListener("change", function (e) {
        if (!e.target.matches('input[name="proof_image"]')) return;

        const preview = e.target.closest("div")?.querySelector("img");

        if (!preview) return;

        if (!e.target.files.length) {
            preview.classList.add("hidden");
            return;
        }

        preview.src = URL.createObjectURL(e.target.files[0]);

        preview.classList.remove("hidden");
    });

    function previewImage(input, reportId) {
        const container = document.getElementById(
            `preview-container-${reportId}`,
        );
        const img = document.getElementById(`preview-img-${reportId}`);
        const textContainer = document.getElementById(
            `upload-text-container-${reportId}`,
        );
        const iconContainer = document.getElementById(
            `upload-icon-${reportId}`,
        );

        if (input.files && input.files[0]) {
            const file = input.files[0];

            // Convert file size into readable format (MB)
            const fileSizeMB = (file.size / (1024 * 1024)).toFixed(2);

            // 1. Update the preview window image view src
            const reader = new FileReader();
            reader.onload = function (e) {
                img.src = e.target.result;
                container.classList.remove("hidden");
            };
            reader.readAsDataURL(file);

            // 2. Change upload area styling to a "Success/Ready" state
            iconContainer.className =
                "p-3 rounded-xl bg-emerald-50 border border-emerald-100 text-emerald-600 mb-3";
            iconContainer.innerHTML =
                '<i data-lucide="check-circle-2" class="w-6 h-6"></i>';

            // 3. Swap text strings to display selected file info
            textContainer.innerHTML = `
                <p class="text-sm font-bold text-slate-800 break-all px-4">
                    Selected: <span class="text-blue-600 font-mono text-xs">${file.name}</span>
                </p>
                <div class="mt-1.5 flex items-center justify-center gap-2">
                    <span class="text-[10px] bg-slate-100 px-2 py-0.5 rounded-md text-slate-500 font-semibold">${fileSizeMB} MB</span>
                    <span class="text-[10px] bg-amber-100 text-amber-800 px-2 py-0.5 rounded-md font-bold uppercase tracking-wider">Click to Replace</span>
                </div>
            `;

            // Force refresh Lucide vector icons if available
            if (typeof lucide !== "undefined") lucide.createIcons();
        }
    }

    function removeUploadedImage(reportId) {
        const fileInput = document.getElementById(`proof_image_${reportId}`);
        const container = document.getElementById(
            `preview-container-${reportId}`,
        );
        const img = document.getElementById(`preview-img-${reportId}`);
        const textContainer = document.getElementById(
            `upload-text-container-${reportId}`,
        );
        const iconContainer = document.getElementById(
            `upload-icon-${reportId}`,
        );

        // Clear value logic states
        fileInput.value = "";
        img.src = "";
        container.classList.add("hidden");

        // Reset dropzone look back to standard empty default
        iconContainer.className =
            "p-3 rounded-xl bg-slate-50 border border-slate-100 text-blue-600 mb-3 group-hover:scale-110 group-hover:bg-yellow-50 group-hover:border-yellow-100 transition duration-200";
        iconContainer.innerHTML =
            '<i data-lucide="image-plus" class="w-6 h-6"></i>';

        textContainer.innerHTML = `
            <p class="text-sm font-bold text-slate-700">
                Click to upload photo <span class="text-xs font-medium text-slate-400 block sm:inline sm:ml-1">(Optional)</span>
            </p>
            <p class="text-[11px] font-medium text-slate-400 mt-1 uppercase tracking-wider">
                PNG, JPG, JPEG, WEBP up to 10MB
            </p>
        `;

        if (typeof lucide !== "undefined") lucide.createIcons();
    }

    function openLightbox(targetImgId) {
        const targetImg = document.getElementById(targetImgId);
        const lightbox = document.getElementById("global-image-lightbox");
        const lightboxImg = document.getElementById("lightbox-target-img");
        const filenameLabel = document.getElementById("lightbox-filename");
        const fileInput = document.getElementById(
            targetImgId.replace("preview-img-", "proof_image_"),
        );

        if (targetImg && targetImg.src) {
            // 1. Inject preview file src string target link directly
            lightboxImg.src = targetImg.src;

            // 2. Set dynamic title header label text if a native file object exists
            if (fileInput && fileInput.files && fileInput.files[0]) {
                filenameLabel.innerText = fileInput.files[0].name;
            } else {
                filenameLabel.innerText = "Proof Documentation Image";
            }

            // 3. Make modal frame view visible
            lightbox.classList.remove("hidden");
            document.body.style.overflow = "hidden"; // Lock background body scrolling actions

            if (typeof lucide !== "undefined") lucide.createIcons();
        }
    }

    function closeLightbox() {
        const lightbox = document.getElementById("global-image-lightbox");
        const lightboxImg = document.getElementById("lightbox-target-img");

        lightbox.classList.add("hidden");
        lightboxImg.src = ""; // Flush memory out buffer trace links
        document.body.style.overflow = ""; // Unlock baseline window frame scroll wheels
    }

    // Option shortcut: Hit 'Escape' window layout keys to quickly exit lightbox screen viewport safely
    document.addEventListener("keydown", function (e) {
        if (e.key === "Escape") {
            closeLightbox();
            closeReportRowMenu();
        }
    });

    let openReportRowMenu = null;

    function toggleReportRowMenu(event, button) {
        event.stopPropagation();
        const wrap = button.closest("[data-report-actions]");
        const list = wrap ? wrap.querySelector("[data-report-action-list]") : null;
        if (!wrap || !list) return;
        if (openReportRowMenu && openReportRowMenu.wrap === wrap) {
            closeReportRowMenu();
            return;
        }
        closeReportRowMenu();
        list.hidden = false;
        list.classList.add("is-floating");
        document.body.appendChild(list);
        const rect = button.getBoundingClientRect();
        const width = 196;
        let left = Math.min(rect.right - width, window.innerWidth - width - 8);
        if (left < 8) left = 8;
        let top = rect.bottom + 6;
        list.style.top = top + "px";
        list.style.left = left + "px";
        if (top + list.offsetHeight > window.innerHeight - 8) {
            list.style.top = Math.max(8, rect.top - list.offsetHeight - 6) + "px";
        }
        button.setAttribute("aria-expanded", "true");
        openReportRowMenu = { wrap, list, button };
        if (typeof lucide !== "undefined") lucide.createIcons();
    }

    function closeReportRowMenu() {
        if (!openReportRowMenu) return;
        const menu = openReportRowMenu;
        menu.list.classList.remove("is-floating");
        menu.list.hidden = true;
        menu.list.style.top = "";
        menu.list.style.left = "";
        menu.wrap.appendChild(menu.list);
        menu.button.setAttribute("aria-expanded", "false");
        openReportRowMenu = null;
    }

    document.addEventListener("click", function (event) {
        if (!openReportRowMenu) return;
        if (event.target.closest("[data-report-actions-toggle]")) return;
        if (openReportRowMenu.list.contains(event.target)) {
            setTimeout(closeReportRowMenu, 0);
            return;
        }
        closeReportRowMenu();
    });

    window.addEventListener("scroll", closeReportRowMenu, true);
    window.addEventListener("resize", closeReportRowMenu);
</script>
