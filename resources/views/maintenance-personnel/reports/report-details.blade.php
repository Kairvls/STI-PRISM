@extends("layouts.maintenance-layout")

@section("title", \App\Support\ReportGrouping::ticketCode($report))

@section("content")

@php
    $reportBack = $reportBack ?? [
        'url' => url('/maintenance/reports'),
        'label' => 'Reports',
    ];

    // Admins may open this page read-only; only Maintenance (not admin shell) can progress tickets.
    $canManageReportProgress = \App\Support\RoleAccess::hasRole(\App\Support\RoleAccess::MAINTENANCE)
        && ! \App\Support\RoleAccess::adminShell();

    $statusClasses = \App\Support\ReportStatuses::pillClasses($report->report_current_status);
    $statusDotClasses = \App\Support\ReportStatuses::dotClasses($report->report_current_status);
@endphp

    {{-- ===================================================== --}}
    {{-- REPORT DETAILS PAGE --}}
    {{-- MODERN MINIMALIST DESIGN --}}
    {{-- ===================================================== --}}

    <div>

        {{-- ================================================= --}}
        {{-- PAGE HEADER --}}
        {{-- ================================================= --}}

        <header class="mb-6">

            {{-- BREADCRUMB --}}

            <div
                class="mb-4 flex items-center gap-2 text-sm text-gray-400"
            >
                <a
                    href="{{ $reportBack['url'] }}"
                    class="transition hover:text-gray-700"
                >
                    {{ $reportBack['label'] }}
                </a>

                <i
                    data-lucide="chevron-right"
                    class="h-4 w-4"
                ></i>

                <span class="font-medium text-gray-600">
                    {{ \App\Support\ReportGrouping::ticketCode($report) }}
                </span>

                
            </div>


            {{-- ================================================= --}}
            {{-- REPORT IDENTITY --}}
            {{-- ================================================= --}}

            <div
                class="flex flex-col gap-5 lg:flex-row lg:items-start lg:justify-between"
            >

                <div class="min-w-0">

                    {{-- TITLE --}}

                    <h1
                        class="text-3xl font-bold tracking-tight text-gray-950 sm:text-4xl"
                    >
                        {{
                            $report->equipment_name
                            ?? $report->report_unlisted_equipment_name
                            ?? $report->report_suggested_issue
                            ?? "Reported Issue"
                        }}
                    </h1>


                    {{-- SUBMITTED DATE --}}

                    <div
                        class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-gray-500"
                    >

                        <span class="inline-flex items-center gap-2">
                            <i
                                data-lucide="calendar"
                                class="h-4 w-4"
                            ></i>

                            Submitted
                            {{
                                \Carbon\Carbon::parse(
                                    $report->report_submitted_at
                                )->format("M d, Y")
                            }}
                        </span>

                        <span class="inline-flex items-center gap-2">
                            <i
                                data-lucide="clock-3"
                                class="h-4 w-4"
                            ></i>

                            {{
                                \Carbon\Carbon::parse(
                                    $report->report_submitted_at
                                )->format("h:i A")
                            }}
                        </span>

                    </div>

                </div>

                <a
                    href="{{ $reportBack['url'] }}"
                    class="inline-flex h-10 shrink-0 items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 text-sm font-semibold text-slate-600 transition hover:bg-slate-50 hover:text-slate-950"
                >
                    <i data-lucide="arrow-left" class="h-4 w-4"></i>
                    Back
                </a>

            </div>

        </header>


        {{-- ================================================= --}}
        {{-- MAIN LAYOUT --}}
        {{-- ================================================= --}}

        <div
            class="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_340px]"
        >

            {{-- ================================================= --}}
            {{-- LEFT COLUMN --}}
            {{-- ================================================= --}}

            <main class="min-w-0">

                {{-- ================================================= --}}
                {{-- PRIMARY REPORT PANEL --}}
                {{-- ================================================= --}}

                <section
                    class="overflow-hidden rounded-2xl border border-gray-200 bg-white"
                >

                    {{-- PANEL HEADER --}}

                    <div
                        class="flex items-center justify-between border-b border-gray-100 px-6 py-5"
                    >
                        <div>
                            <h2
                                class="text-base font-semibold text-gray-900"
                            >
                                Report Details
                            </h2>

                            <p class="mt-1 text-sm text-gray-500">
                                Issue, equipment and location information.
                            </p>
                        </div>

                        <i
                            data-lucide="file-text"
                            class="h-5 w-5 text-gray-400"
                        ></i>
                    </div>


                    {{-- ================================================= --}}
                    {{-- ISSUE DETAILS --}}
                    {{-- ================================================= --}}

                    <div class="px-6 py-6">

                        {{-- SUGGESTED ISSUE --}}

                        <div
                            class="border-b border-gray-100 pb-6"
                        >
                            <p
                                class="text-xs font-semibold uppercase tracking-wider text-gray-400"
                            >
                                Suggested Issue
                            </p>

                            <p
                                class="mt-2 text-lg font-semibold text-gray-900"
                            >
                                {{
                                    $report->report_suggested_issue
                                    ?? "Not specified"
                                }}
                            </p>
                        </div>


                        {{-- PROBLEM DESCRIPTION --}}

                        <div
                            class="border-b border-gray-100 py-6"
                        >
                            <p
                                class="text-xs font-semibold uppercase tracking-wider text-gray-400"
                            >
                                Problem Description
                            </p>

                            <p
                                class="mt-2 whitespace-pre-line text-sm leading-7 text-gray-600"
                            >{{
                                $report->report_problem_description
                                ?? "No extra details from reporter."
                            }}</p>
                        </div>


                        {{-- ================================================= --}}
                        {{-- EQUIPMENT + LOCATION --}}
                        {{-- ================================================= --}}

                        <div
                            class="grid grid-cols-1 gap-6 border-b border-gray-100 py-6 md:grid-cols-2"
                        >

                            {{-- EQUIPMENT --}}

                            <div>

                                <div
                                    class="mb-4 flex items-center gap-2"
                                >
                                    <i
                                        data-lucide="monitor"
                                        class="h-4 w-4 text-gray-400"
                                    ></i>

                                    <p
                                        class="text-xs font-semibold uppercase tracking-wider text-gray-400"
                                    >
                                        Equipment
                                    </p>
                                </div>

                                <p
                                    class="font-semibold text-gray-900"
                                >
                                    {{
                                        $report->equipment_display
                                        ?? $report->equipment_name
                                        ?? $report->report_unlisted_equipment_name
                                        ?? "Not specified"
                                    }}
                                </p>

                                @php
                                    $detailItems = $reportItems ?? ($report->report_items ?? collect());
                                    $detailLocations = \App\Support\ReportItems::locationNames(collect($detailItems));
                                @endphp

                                @if ($detailItems->count() > 1)
                                    <ul class="mt-3 space-y-3">
                                        @foreach ($detailItems as $item)
                                            <li class="rounded-xl border border-gray-100 bg-gray-50 px-3 py-2">
                                                <p class="text-sm font-semibold text-gray-800">
                                                    {{ \App\Support\ReportItems::displayName($item) }}
                                                </p>
                                                @if (\App\Support\ReportItems::itemIssue($item))
                                                    <p class="mt-0.5 text-xs text-gray-600">
                                                        Issue: {{ \App\Support\ReportItems::itemIssue($item) }}
                                                    </p>
                                                @endif
                                                @if (\App\Support\ReportItems::hasPerItemDetails(collect($detailItems)) && trim((string) ($item->report_item_problem_description ?? '')) !== '')
                                                    <p class="mt-1 whitespace-pre-wrap text-xs italic leading-5 text-gray-700">“{{ trim($item->report_item_problem_description) }}”</p>
                                                @endif
                                                @if (count($detailLocations) > 1 && !empty($item->room_name))
                                                    <p class="mt-0.5 flex items-center gap-1 text-xs font-medium text-[#0037C7]">
                                                        <i data-lucide="map-pin" class="h-3 w-3 shrink-0"></i>
                                                        {{ $item->room_name }}
                                                    </p>
                                                @endif
                                                <p class="mt-0.5 text-xs text-gray-500">
                                                    Status: {{ $item->report_item_status }}
                                                    @if (!empty($item->equipment_inventory_status))
                                                        · Inventory: {{ \App\Support\EquipmentInventoryStatuses::display($item->equipment_inventory_status) }}
                                                    @endif
                                                </p>
                                                @include('components.tables.partials.report-item-repeat-badge', ['item' => $item])
                                                @include('components.tables.partials.report-item-checks', ['item' => $item])
                                                @include('components.tables.partials.report-item-equipment-details', [
                                                    'item' => $item,
                                                    'compact' => false,
                                                ])
                                            </li>
                                        @endforeach
                                    </ul>
                                @elseif ($detailItems->count() === 1 && ($detailItems->first()->repeat_state ?? null))
                                    @include('components.tables.partials.report-item-repeat-badge', ['item' => $detailItems->first()])
                                @elseif ($report->equipment_inventory_status)

                                    <p
                                        class="mt-1 text-sm text-gray-500"
                                    >
                                        {{
                                            $report->equipment_inventory_status
                                        }}
                                    </p>

                                @endif

                                @if ($detailItems->count() === 1)
                                    @include('components.tables.partials.report-item-checks', ['item' => $detailItems->first()])
                                @endif

                            </div>


                            {{-- LOCATION --}}

                            <div>

                                <div
                                    class="mb-4 flex items-center gap-2"
                                >
                                    <i
                                        data-lucide="map-pin"
                                        class="h-4 w-4 text-gray-400"
                                    ></i>

                                    <p
                                        class="text-xs font-semibold uppercase tracking-wider text-gray-400"
                                    >
                                        Location
                                    </p>
                                </div>

                                <p
                                    class="font-semibold text-gray-900"
                                >
                                    {{
                                        $report->room_name
                                        ?? "Room not specified"
                                    }}
                                </p>

                                @if (count($detailLocations) > 1)
                                    <p class="mt-1 text-sm font-medium text-[#0037C7]">
                                        {{ count($detailLocations) }} locations on this ticket:
                                        {{ implode(', ', $detailLocations) }}
                                    </p>
                                @endif

                                <p
                                    class="mt-1 text-sm text-gray-500"
                                >
                                    @if ($report->floor_level)
                                        {{ $report->floor_level }}
                                    @endif

                                    @if (
                                        $report->floor_level
                                        && $report->building_name
                                    )
                                        ·
                                    @endif

                                    @if ($report->building_name)
                                        {{ $report->building_name }}
                                    @endif
                                </p>

                            </div>

                        </div>


                        {{-- ================================================= --}}
                        {{-- ADDITIONAL REPORT INFORMATION --}}
                        {{-- ================================================= --}}

                        <div class="pt-6">

                            <p
                                class="mb-4 text-xs font-semibold uppercase tracking-wider text-gray-400"
                            >
                                Additional Information
                            </p>

                            <dl
                                class="grid grid-cols-1 gap-x-8 gap-y-5 sm:grid-cols-2"
                            >

                                <div>
                                    <dt class="text-sm text-gray-500">
                                        Problem Category
                                    </dt>

                                    <dd
                                        class="mt-1 text-sm font-semibold text-gray-900"
                                    >
                                        {{
                                            $report->report_category
                                            ?? "Unspecified"
                                        }}
                                    </dd>
                                </div>

                                @php
                                    $severityLevel = \App\Support\ReportSeverity::forReport($report);
                                    $severityMeta = \App\Support\ReportSeverity::meta($severityLevel);
                                    $severityReason = trim((string) ($report->report_severity_reason ?? ''));
                                    $canChangeSeverity = $canManageReportProgress
                                        && \App\Support\ReportSeverity::hasColumns()
                                        && empty($report->report_is_archived)
                                        && !in_array($report->report_current_status, ['Resolved', 'Rejected', 'Closed / Cancelled'], true);
                                    $severityFormHasErrors = $errors->has('severity') || $errors->has('severity_reason');
                                @endphp

                                <div class="sm:col-span-2">
                                    <dt class="text-sm text-gray-500">
                                        Priority
                                        <span class="text-xs text-gray-400">(set automatically)</span>
                                    </dt>

                                    <dd class="mt-1.5">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold {{ $severityMeta['pill'] }}">
                                                {{ $severityLevel }}
                                            </span>
                                            <span class="text-sm font-medium text-gray-700">
                                                {{ $severityMeta['meaning'] }}
                                            </span>
                                            <span class="text-xs text-gray-400">
                                                · {{ $severityMeta['target'] }}
                                            </span>
                                            @if (!empty($report->report_safety_hazard))
                                                <span class="inline-flex items-center gap-1 rounded-full bg-red-50 px-2 py-0.5 text-[11px] font-semibold text-red-700 ring-1 ring-red-200">
                                                    <i data-lucide="triangle-alert" class="h-3 w-3"></i>
                                                    Safety hazard
                                                </span>
                                            @endif
                                            @if (!empty($report->report_severity_is_manual))
                                                <span class="inline-flex items-center rounded-full bg-indigo-50 px-2 py-0.5 text-[11px] font-semibold text-indigo-700 ring-1 ring-indigo-200">
                                                    Changed by maintenance
                                                </span>
                                            @endif
                                        </div>

                                        @if ($severityReason !== '')
                                            <p class="mt-1.5 text-xs leading-relaxed text-gray-500">
                                                <span class="font-semibold text-gray-600">Why:</span>
                                                {{ $severityReason }}
                                            </p>
                                        @endif

                                        @php $detailSla = \App\Support\ReportSla::evaluate($report); @endphp
                                        <div class="mt-2.5 flex flex-wrap items-center gap-x-4 gap-y-1.5 rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-2.5 text-xs">
                                            <div class="flex items-center gap-1.5">
                                                <span class="font-semibold text-slate-600">SLA:</span>
                                                <span class="inline-flex items-center rounded-md px-2 py-0.5 text-[11px] font-semibold {{ $detailSla['badge_class'] }}">
                                                    {{ $detailSla['label'] }}
                                                </span>
                                            </div>
                                            @if ($detailSla['response_due'])
                                                <span class="text-slate-500">
                                                    Response: <strong class="font-semibold text-slate-800">{{ \App\Support\ReportSla::formatHours($detailSla['response_hours']) }}</strong>
                                                    <span class="text-slate-400">({{ $detailSla['response_due']->format('M j, g:i A') }})</span>
                                                </span>
                                            @endif
                                            @if ($detailSla['resolution_due'])
                                                <span class="text-slate-500">
                                                    Resolution: <strong class="font-semibold text-slate-800">{{ \App\Support\ReportSla::formatHours($detailSla['resolution_hours']) }}</strong>
                                                    <span class="text-slate-400">({{ $detailSla['resolution_due']->format('M j, g:i A') }})</span>
                                                </span>
                                            @endif
                                        </div>

                                        @if ($canChangeSeverity)
                                            <details class="group mt-3" @if ($severityFormHasErrors) open @endif>
                                                <summary class="inline-flex cursor-pointer list-none items-center gap-1 text-xs font-semibold text-indigo-600 hover:text-indigo-800">
                                                    <i data-lucide="pencil" class="h-3 w-3"></i>
                                                    Change priority
                                                </summary>

                                                <form
                                                    method="POST"
                                                    action="{{ route('maintenance.reports.severity.update', $report->report_id) }}"
                                                    class="mt-2 grid gap-2 rounded-lg border border-gray-200 bg-gray-50 p-3 sm:grid-cols-[10rem_1fr_auto] sm:items-start"
                                                >
                                                    @csrf
                                                    <select
                                                        name="severity"
                                                        class="rounded-md border border-gray-300 bg-white px-2 py-1.5 text-sm"
                                                        required
                                                    >
                                                        @foreach (\App\Support\ReportSeverity::levels() as $level)
                                                            <option value="{{ $level }}" @selected(old('severity', $severityLevel) === $level)>
                                                                {{ $level }} — {{ \App\Support\ReportSeverity::meta($level)['target'] }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                    <input
                                                        type="text"
                                                        name="severity_reason"
                                                        value="{{ old('severity_reason') }}"
                                                        minlength="5"
                                                        maxlength="300"
                                                        required
                                                        placeholder="Reason, e.g. Checked on site, still usable with a spare cable"
                                                        class="rounded-md border border-gray-300 bg-white px-2 py-1.5 text-sm"
                                                    >
                                                    <button
                                                        type="submit"
                                                        class="rounded-md bg-indigo-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-indigo-700"
                                                    >
                                                        Save
                                                    </button>
                                                    @if ($severityFormHasErrors)
                                                        <p class="text-xs font-medium text-red-600 sm:col-span-3">
                                                            {{ $errors->first('severity') ?: $errors->first('severity_reason') }}
                                                        </p>
                                                    @endif
                                                    <p class="text-[11px] text-gray-400 sm:col-span-3">
                                                        Your name and reason are saved on the report and in the activity log.
                                                    </p>
                                                </form>
                                            </details>
                                        @endif
                                    </dd>
                                </div>

                                @if (!empty($report->report_preferred_action_date))
                                    <div>
                                        <dt class="text-sm text-gray-500">
                                            Preferred date
                                        </dt>
                                        <dd class="mt-1 text-sm font-semibold text-gray-900">
                                            {{ \Carbon\Carbon::parse($report->report_preferred_action_date)->format('M d, Y') }}
                                            <span class="block text-xs font-normal text-gray-400">
                                                Requested by reporter — not a confirmed schedule
                                            </span>
                                        </dd>
                                    </div>
                                @endif

                            </dl>

                        </div>

                    </div>

                </section>


                {{-- ================================================= --}}
                {{-- EVIDENCE --}}
                {{-- ================================================= --}}

                @php
                    $evidencePhotos = collect($detailItems)
                        ->filter(fn ($item) => !empty($item->report_item_uploaded_image))
                        ->groupBy('report_item_uploaded_image')
                        ->map(fn ($items, $path) => [
                            'path' => $path,
                            'names' => $items->map(fn ($item) => \App\Support\ReportItems::displayName($item))->implode(', '),
                        ])
                        ->values();

                    $itemsWithoutPhoto = $detailItems->count() > 1 && $evidencePhotos->isNotEmpty()
                        ? collect($detailItems)
                            ->filter(fn ($item) => empty($item->report_item_uploaded_image))
                            ->map(fn ($item) => \App\Support\ReportItems::displayName($item))
                            ->values()
                        : collect();

                    if ($evidencePhotos->isEmpty() && $report->report_uploaded_image) {
                        $evidencePhotos = collect([['path' => $report->report_uploaded_image, 'names' => null]]);
                    }
                @endphp

                @if ($evidencePhotos->isNotEmpty())

                    <section
                        class="mt-6 overflow-hidden rounded-2xl border border-gray-200 bg-white"
                    >

                        <div
                            class="flex items-center justify-between border-b border-gray-100 px-6 py-5"
                        >
                            <div>
                                <h2
                                    class="text-base font-semibold text-gray-900"
                                >
                                    Uploaded Evidence
                                </h2>

                                <p class="mt-1 text-sm text-gray-500">
                                    {{ $evidencePhotos->count() > 1 ? $evidencePhotos->count() . ' photos attached to this report.' : 'Image attached to this report.' }}
                                </p>
                            </div>

                            <i
                                data-lucide="image"
                                class="h-5 w-5 text-gray-400"
                            ></i>
                        </div>

                        <div class="p-4">

                            <div class="{{ $evidencePhotos->count() > 1 ? 'grid gap-4 sm:grid-cols-2' : '' }}">
                                @foreach ($evidencePhotos as $photo)
                                    <figure class="overflow-hidden rounded-xl border border-gray-100 bg-gray-50">
                                        <a
                                            href="{{ asset('storage/' . $photo['path']) }}"
                                            target="_blank"
                                            rel="noopener"
                                        >
                                            <img
                                                src="{{ asset('storage/' . $photo['path']) }}"
                                                alt="Evidence for {{ $photo['names'] ?: 'report #' . $report->report_id }}"
                                                class="{{ $evidencePhotos->count() > 1 ? 'h-64' : 'max-h-[520px]' }} w-full object-contain"
                                            >
                                        </a>
                                        @if ($photo['names'] && $detailItems->count() > 1)
                                            <figcaption class="border-t border-gray-100 bg-white px-3 py-2 text-xs font-semibold text-gray-700">
                                                {{ $photo['names'] }}
                                            </figcaption>
                                        @endif
                                    </figure>
                                @endforeach
                            </div>

                            @if ($itemsWithoutPhoto->isNotEmpty())
                                <p class="mt-3 text-xs text-gray-500">
                                    No photo: {{ $itemsWithoutPhoto->implode(', ') }}
                                </p>
                            @endif

                        </div>

                    </section>

                @endif

            </main>


            {{-- ================================================= --}}
            {{-- RIGHT SIDEBAR --}}
            {{-- ================================================= --}}

            <aside class="space-y-5">

                {{-- ================================================= --}}
                {{-- REPORTER --}}
                {{-- ================================================= --}}

                <section
                    class="rounded-2xl border border-gray-200 bg-white p-5"
                >

                    <div
                        class="mb-5 flex items-center justify-between"
                    >
                        <h2
                            class="text-sm font-semibold text-gray-900"
                        >
                            Reporter
                        </h2>

                        <i
                            data-lucide="user-round"
                            class="h-4 w-4 text-gray-400"
                        ></i>
                    </div>


                    {{-- REPORTER IDENTITY --}}

                    <div class="mb-5">

                        <div
                            class="flex h-11 w-11 items-center justify-center rounded-full bg-gray-100 text-sm font-bold text-gray-600"
                        >
                            {{
                                strtoupper(
                                    substr(
                                        $report->reporter_full_name
                                        ?? "R",
                                        0,
                                        1
                                    )
                                )
                            }}
                        </div>

                        <p
                            class="mt-3 font-semibold text-gray-900"
                        >
                            {{
                                $report->reporter_full_name
                                ?? "Unknown Reporter"
                            }}
                        </p>

                        <p class="mt-1 text-sm text-gray-500">
                            Employee ID:
                            {{
                                $report->report_reporter_employee_id
                                ?? "Unavailable"
                            }}
                        </p>

                    </div>


                    {{-- REPORTER CONTACT --}}

                    <div
                        class="border-t border-gray-100 pt-4"
                    >
                        <p
                            class="text-xs font-semibold uppercase tracking-wider text-gray-400"
                        >
                            Contact Number
                        </p>

                        <p
                            class="mt-1.5 text-sm font-medium text-gray-700"
                        >
                            {{ \App\Support\PhoneNumber::formatForDisplay($report->reporter_contact_number) ?? "Not provided" }}
                        </p>
                    </div>

                    @if (! empty($report->report_logged_by) && ! empty($report->report_logged_by_name))
                        <div class="mt-5 border-t border-gray-100 pt-4">
                            <p class="text-xs font-semibold uppercase tracking-wider text-gray-400">
                                Logged by (walk-in)
                            </p>
                            <p class="mt-1.5 text-sm font-medium text-gray-700">
                                {{ $report->report_logged_by_name }}
                            </p>
                            <p class="mt-1 text-xs text-gray-500">
                                This report was entered by maintenance on behalf of the reporter above.
                            </p>
                        </div>
                    @endif

                </section>


                {{-- ================================================= --}}
                {{-- ACTIONS --}}
                {{-- ================================================= --}}

                {{-- ===================================================== --}}
                {{-- REPORT ACTION --}}
                {{-- ===================================================== --}}

                {{-- ===================================================== --}}
                {{-- REPORT ACTION --}}
                {{-- ===================================================== --}}

                <section
                    class="rounded-2xl border border-gray-200 bg-white p-5"
                >

                    {{-- ================================================= --}}
                    {{-- HEADER + CURRENT STATUS --}}
                    {{-- ================================================= --}}

                    <div
                        class="mb-5 flex items-start justify-between gap-3"
                    >
                        <div>
                            <h2 class="text-sm font-semibold text-gray-900">
                                Report Action
                            </h2>

                            <p class="mt-1 text-xs leading-5 text-gray-500">
                                @if ($canManageReportProgress)
                                    Update the current maintenance status.
                                @else
                                    View-only. Maintenance updates report progress.
                                @endif
                            </p>
                        </div>


                        {{-- ================================================= --}}
                        {{-- CURRENT STATUS --}}
                        {{-- ================================================= --}}

                        <span
                            class="inline-flex shrink-0 items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-semibold {{ $statusClasses }}"
                        >
                            <span
                                class="h-1.5 w-1.5 rounded-full {{ $statusDotClasses }}"
                            ></span>

                            {{ \App\Support\ReportStatuses::label($report->report_current_status) }}
                        </span>
                    </div>


                    {{-- ================================================= --}}
                    {{-- UPDATE STATUS --}}
                    {{-- ================================================= --}}

                    @if ($canManageReportProgress && in_array($report->report_current_status, ['Pending', 'Processing', 'Waiting for Parts'], true))

                        <button
                            type="button"
                            onclick="openUpdateStatusModal()"
                            class="flex w-full items-center justify-between rounded-xl bg-[#0025cc] px-4 py-3 text-sm font-semibold text-white transition hover:bg-[#001fad]"
                        >
                            <span class="flex items-center gap-2.5">

                                <i
                                    data-lucide="refresh-cw"
                                    class="h-4 w-4"
                                ></i>

                                Update status

                            </span>

                            <i
                                data-lucide="chevron-right"
                                class="h-4 w-4 text-gray-400"
                            ></i>
                        </button>

                    @elseif (! $canManageReportProgress)

                        <div
                            class="rounded-xl bg-slate-50 px-4 py-3 text-sm text-slate-500"
                        >
                            Status changes are limited to Maintenance personnel.
                        </div>

                    @else

                        {{-- ================================================= --}}
                        {{-- FINAL STATUS --}}
                        {{-- ================================================= --}}

                        <div
                            class="rounded-xl bg-gray-50 px-4 py-3 text-sm text-gray-500"
                        >
                            This report has reached a final status.
                        </div>

                    @endif

                </section>


                {{-- ================================================= --}}
                {{-- REPORT TIMELINE --}}
                {{-- ================================================= --}}

                <section
                    class="rounded-2xl border border-gray-200 bg-white p-5"
                >

                    <div
                        class="mb-5 flex items-center justify-between"
                    >
                        <h2
                            class="text-sm font-semibold text-gray-900"
                        >
                            Timeline
                        </h2>

                        <i
                            data-lucide="history"
                            class="h-4 w-4 text-gray-400"
                        ></i>
                    </div>


                    {{-- ================================================= --}}
                    {{-- SUBMITTED EVENT --}}
                    {{-- ================================================= --}}

                    <div class="relative pl-7">

                        <span
                            class="absolute left-[5px] top-2 h-[calc(100%-8px)] w-px bg-gray-200"
                        ></span>

                        <div class="relative pb-1">

                            <span
                                class="absolute -left-7 top-1.5 flex h-3 w-3 items-center justify-center rounded-full bg-[#0025cc] ring-4 ring-white"
                            ></span>

                            <p
                                class="text-sm font-semibold text-gray-900"
                            >
                                Report Submitted
                            </p>

                            <p
                                class="mt-1 text-xs leading-5 text-gray-500"
                            >
                                {{
                                    \Carbon\Carbon::parse(
                                        $report->report_submitted_at
                                    )->format(
                                        "M d, Y · h:i A"
                                    )
                                }}
                            </p>

                        </div>

                    </div>

                </section>

            </aside>

        </div>

    </div>

@if ($canManageReportProgress)
    {{-- ===================================================== --}}
{{-- UPDATE STATUS MODAL --}}
{{-- ===================================================== --}}

<div
    id="updateStatusModal"
    class="fixed inset-0 z-[100] hidden items-center justify-center bg-[#0b1220]/70 p-4"
    aria-hidden="true"
    onclick="closeUpdateStatusModal()"
>
    {{-- ================================================= --}}
    {{-- MODAL CONTAINER --}}
    {{-- ================================================= --}}

    <div
        class="flex max-h-[86vh] w-full max-w-lg flex-col overflow-hidden rounded-2xl bg-white shadow-2xl"
        onclick="event.stopPropagation()"
    >

        {{-- ================================================= --}}
        {{-- HEADER --}}
        {{-- ================================================= --}}

        <div
            class="flex items-start justify-between border-b border-gray-100 px-6 py-5"
        >
            <div>
                <p
                    class="text-xs font-semibold uppercase tracking-wider text-gray-400"
                >
                    {{ \App\Support\ReportGrouping::ticketCode($report) }}
                </p>

                <h2
                    class="mt-1 text-xl font-semibold text-gray-900"
                >
                    Update Status
                </h2>

                <p class="mt-1 text-sm text-gray-500">
                    Change the current maintenance status.
                </p>
            </div>

            <button
                type="button"
                onclick="closeUpdateStatusModal()"
                class="flex h-9 w-9 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-100 hover:text-gray-700"
                aria-label="Close"
            >
                <i
                    data-lucide="x"
                    class="h-5 w-5"
                ></i>
            </button>
        </div>


        {{-- ================================================= --}}
        {{-- FORM --}}
        {{-- ================================================= --}}

        <form
            action="{{ url(
                '/maintenance/reports/update-status/'
                . $report->report_id
            ) }}"
            method="POST"
            class="flex min-h-0 flex-1 flex-col"
        >
            @csrf

            <div class="min-h-0 flex-1 space-y-6 overflow-y-auto px-6 py-6">

                {{-- ================================================= --}}
                {{-- CURRENT STATUS --}}
                {{-- ================================================= --}}

                <div>
                    <p
                        class="text-xs font-semibold uppercase tracking-wider text-gray-400"
                    >
                        Current Status
                    </p>

                    <div class="mt-2 flex items-center gap-2">

                        <span
                            class="h-2 w-2 rounded-full {{ $statusDotClasses }}"
                        ></span>

                        <span
                            class="text-sm font-semibold text-gray-900"
                        >
                            {{ \App\Support\ReportStatuses::label($report->report_current_status) }}
                        </span>

                    </div>
                </div>


                {{-- ================================================= --}}
                {{-- STATUS SELECTION --}}
                {{-- ================================================= --}}

                @php
                    $detailModalItems = collect($reportItems ?? ($report->report_items ?? []))->values();
                    $detailOpenItems = $detailModalItems->filter(
                        fn ($item) => in_array((string) ($item->report_item_status ?? ''), ['Pending', 'Processing', 'Waiting for Parts'], true)
                    );
                    $useDetailPerItemPicker = $detailModalItems->count() > 1
                        && in_array($report->report_current_status, ['Processing', 'Waiting for Parts'], true)
                        && $detailOpenItems->isNotEmpty();
                @endphp

                @if ($useDetailPerItemPicker)
                    @include('maintenance-personnel.reports.partials.multi-item-status-picker', [
                        'items' => $detailModalItems,
                        'notesTargetId' => 'detailRemarksSection',
                        'replacementWarnTargetId' => 'detailReplacementWarning',
                        'submitBtnTargetId' => 'detailUpdateSubmitBtn',
                    ])
                    <p
                        id="detailReplacementWarning"
                        class="hidden text-xs leading-5 text-amber-700"
                    >
                        The inventory is checked for stock first. If a matching unit is in storage you can swap it in; otherwise this creates a procurement request for the Purchaser Department.
                    </p>
                @else
                    <div>
                        <p
                            class="mb-2.5 text-sm font-semibold text-gray-700"
                        >
                            New Status <span class="text-red-500">*</span>
                        </p>

                        @include('maintenance-personnel.reports.partials.status-choice-cards', [
                            'currentStatus' => $report->report_current_status,
                        ])

                        {{-- ================================================= --}}
                        {{-- WORKFLOW INFORMATION --}}
                        {{-- ================================================= --}}

                        @if (
                            $report->report_current_status ===
                            "Pending"
                        )

                            <div
                                id="detailStartInfo"
                                class="mt-3 hidden items-start gap-2 rounded-xl bg-gray-50 px-3.5 py-3 text-xs leading-5 text-gray-500"
                            >
                                <i
                                    data-lucide="info"
                                    class="mt-0.5 h-4 w-4 shrink-0"
                                ></i>

                                <p>
                                    Starting this report will make you
                                    responsible for handling it.
                                </p>
                            </div>

                        @endif

                    </div>
                @endif

                <div id="detailRemarksSection" class="hidden">
                    <label
                        for="detailRemarksInput"
                        class="mb-1.5 block text-sm font-medium text-gray-700"
                    >
                        Remarks <span id="detailRemarksBadge" class="font-normal text-gray-400">(optional)</span>
                    </label>
                    <textarea
                        id="detailRemarksInput"
                        name="remarks"
                        rows="3"
                        maxlength="{{ \App\Support\InputLimits::NOTES }}"
                        placeholder="Findings, actions taken, or justification"
                        class="w-full resize-none rounded-xl border border-gray-200 bg-white px-3.5 py-2.5 text-sm leading-6 text-gray-900 outline-none transition placeholder:text-gray-400 focus:border-gray-400"
                    ></textarea>
                </div>

            </div>


            {{-- ================================================= --}}
            {{-- FOOTER --}}
            {{-- ================================================= --}}

            <div
                class="flex items-center justify-end gap-3 border-t border-gray-100 bg-gray-50/70 px-6 py-4"
            >

                <button
                    type="button"
                    onclick="closeUpdateStatusModal()"
                    class="rounded-xl border border-gray-200 bg-white px-4 py-2.5 text-sm font-semibold text-gray-700 transition hover:bg-gray-50"
                >
                    Cancel
                </button>

                @if (
                    in_array(
                        $report->report_current_status,
                        [
                            "Pending",
                            "Processing",
                            "Waiting for Parts"
                        ]
                    )
                )

                    <button
                        type="submit"
                        id="detailUpdateSubmitBtn"
                        class="rounded-xl bg-[#0025cc] px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#001fad]"
                    >
                        Update status
                    </button>

                @endif

            </div>

        </form>

    </div>
</div>

<script>
    // =====================================================
    // OPEN UPDATE STATUS MODAL
    // =====================================================

    function openUpdateStatusModal() {

        const modal =
            document.getElementById(
                'updateStatusModal'
            );

        if (!modal) {
            return;
        }

        modal.classList.remove('hidden');
        modal.classList.add('flex');

        modal.setAttribute(
            'aria-hidden',
            'false'
        );

        document.body.classList.add(
            'overflow-hidden'
        );
    }


    // =====================================================
    // CLOSE UPDATE STATUS MODAL
    // =====================================================

    function updateStatusModalHasChanges(modal) {
        if (!modal) return false;
        const hasPerItem = Array.from(modal.querySelectorAll('input[data-mi-input]'))
            .some((el) => (el.value || '').trim() !== '');
        if (hasPerItem) return true;
        if (modal.querySelector('input[type="radio"][name="status"]:checked')) return true;
        const remarks = modal.querySelector('textarea[name="remarks"]');
        if (remarks && remarks.value.trim() !== '') return true;
        return false;
    }

    function resetDetailUpdateModal(modal) {
        if (!modal) return;
        const form = modal.querySelector('form');
        if (form) form.reset();
        modal.querySelectorAll('input[data-mi-input]').forEach((el) => { el.value = ''; });
        const root = modal.querySelector('[data-mi-root]');
        if (root && typeof window.miSyncPicker === 'function') {
            window.miSyncPicker(root);
        }
        document.getElementById('detailRemarksSection')?.classList.add('hidden');
        document.getElementById('detailReplacementWarning')?.classList.add('hidden');
        document.getElementById('detailStartInfo')?.classList.add('hidden');
    }

    function finalizeCloseUpdateStatusModal(modal) {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        modal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('overflow-hidden');
    }

    function closeUpdateStatusModal(force) {

        const modal =
            document.getElementById(
                'updateStatusModal'
            );

        if (!modal || modal.classList.contains('hidden')) {
            return;
        }

        if (!force && updateStatusModalHasChanges(modal)) {
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    title: 'Discard unsaved changes?',
                    text: 'You have unsaved status selections or notes. Closing now will clear them.',
                    showCancelButton: true,
                    reverseButtons: true,
                    confirmButtonText: 'Discard',
                    cancelButtonText: 'Keep editing',
                    buttonsStyling: false,
                    backdrop: 'rgba(15, 23, 42, 0.45)',
                    customClass: {
                        popup: 'rounded-2xl p-6 text-left shadow-2xl',
                        title: 'text-base font-semibold text-slate-900',
                        htmlContainer: 'text-xs text-slate-500',
                        actions: 'mt-5 w-full justify-end gap-2',
                        confirmButton: 'rounded-xl bg-rose-600 px-4 py-2 text-xs font-semibold text-white hover:bg-rose-700',
                        cancelButton: 'rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-medium text-slate-600 hover:bg-slate-50',
                    },
                }).then((res) => {
                    if (res.isConfirmed) {
                        resetDetailUpdateModal(modal);
                        finalizeCloseUpdateStatusModal(modal);
                    }
                });
                return;
            }
            if (!window.confirm('Discard unsaved status selections or notes?')) return;
            resetDetailUpdateModal(modal);
        }

        finalizeCloseUpdateStatusModal(modal);
    }


    // =====================================================
    // CLOSE MODAL WITH ESCAPE KEY
    // =====================================================

    document.addEventListener(
        'keydown',
        function (event) {

            if (event.key === 'Escape') {
                const stockModal = document.getElementById('replacementStockModal');
                if (stockModal && !stockModal.classList.contains('hidden')) return;
                if (typeof Swal !== 'undefined' && Swal.isVisible && Swal.isVisible()) return;
                closeUpdateStatusModal();
            }

        }
    );

    (function () {
        const modal = document.getElementById('updateStatusModal');
        if (!modal) return;
        const startInfo = document.getElementById('detailStartInfo');
        const remarksSection = document.getElementById('detailRemarksSection');
        const remarksInput = document.getElementById('detailRemarksInput');
        const remarksBadge = document.getElementById('detailRemarksBadge');

        modal.addEventListener('change', function (e) {
            if (!e.target.matches('input[type="radio"][name="status"]')) return;
            const val = e.target.value;

            if (startInfo) {
                startInfo.classList.toggle('hidden', val !== 'Processing');
                startInfo.classList.toggle('flex', val === 'Processing');
            }

            if (remarksSection && remarksInput && remarksBadge) {
                const showNotes = val !== 'Processing';
                const requireNotes = val === 'Rejected' || val === 'Closed / Cancelled';
                remarksSection.classList.toggle('hidden', !showNotes);
                remarksInput.required = requireNotes;
                remarksBadge.textContent = requireNotes ? '*' : '(optional)';
                remarksBadge.className = requireNotes ? 'font-semibold text-rose-500' : 'font-normal text-gray-400';
                remarksInput.placeholder = val === 'Rejected'
                    ? 'Provide the reason for rejecting this report...'
                    : (val === 'Closed / Cancelled'
                        ? 'Provide the reason for closing/cancelling this report...'
                        : 'Findings, actions taken, or justification');
            }
        });
    })();
</script>

@include('maintenance-personnel.reports.partials.replacement-stock-picker')
@endif

@endsection