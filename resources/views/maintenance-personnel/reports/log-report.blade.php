@extends($reportLayout ?? 'layouts.maintenance-layout')

@section('title', $reportPageTitle ?? 'Log Walk-in Report')

@php
    $reportPageTitle = $reportPageTitle ?? 'Log Walk-in Report';
    $reportStoreUrl = $reportStoreUrl ?? route('maintenance.reports.log.store');
    $reportSubmitLabel = $reportSubmitLabel ?? 'Log report';
    $reportLogTitle = $reportLogTitle ?? 'Walk-in report log';
    $reportLogIntro = $reportLogIntro ?? 'Reports entered through this page, with who logged them and who reported the concern.';
    $reportDetailsBase = $reportDetailsBase ?? '/maintenance/reports/details/';
    $seedEmployeeId = strtoupper(preg_replace('/\s+/', '', (string) old('report_reporter_employee_id', $prefillEmployeeId ?? '')));
    $walkInReports = $walkInReports ?? collect();
@endphp

@push('scripts')
<style>
    .swal2-container .swal2-popup.paayo-swal {
        font-family: 'Plus Jakarta Sans', sans-serif !important;
        width: 400px !important;
        max-width: calc(100vw - 32px) !important;
        border-radius: 28px !important;
        border: 1px solid #e8ecf4 !important;
        background:
            radial-gradient(ellipse 80% 50% at 50% 0%, rgba(199, 216, 255, .45), transparent 62%),
            #ffffff !important;
        box-shadow: 0 32px 80px rgba(15, 23, 42, .18) !important;
        padding: 2.1rem 1.75rem 1.5rem !important;
    }
    .swal2-container .swal2-popup.paayo-swal .swal2-title,
    .paayo-swal-heading {
        font-family: 'Plus Jakarta Sans', sans-serif !important;
        font-size: 1.4rem !important;
        font-weight: 800 !important;
        letter-spacing: -.035em !important;
        color: #1a1a2e !important;
        line-height: 1.2 !important;
        margin: 0 0 8px !important;
        padding: 0 !important;
    }
    .swal2-container .swal2-popup.paayo-swal .swal2-html-container,
    .paayo-swal-text {
        font-family: 'Plus Jakarta Sans', sans-serif !important;
        color: #6b7280 !important;
        font-size: .95rem !important;
        line-height: 1.55 !important;
        margin: 0 auto !important;
        max-width: 300px;
    }
    .swal2-container .swal2-popup.paayo-swal .swal2-actions {
        margin: 22px 0 0 !important;
        width: 100% !important;
    }
    .swal2-container .swal2-popup.paayo-swal .swal2-confirm,
    .paayo-swal-btn {
        background: #0025cc !important;
        color: #fff !important;
        border: 0 !important;
        border-radius: 999px !important;
        font-family: 'Plus Jakarta Sans', sans-serif !important;
        font-weight: 600 !important;
        font-size: .95rem !important;
        padding: 12px 32px !important;
        min-width: 140px !important;
        box-shadow: 0 12px 28px rgba(0, 37, 204, .24) !important;
    }
    .swal2-container .swal2-popup.paayo-swal .swal2-icon {
        border: 0 !important;
        width: 58px !important;
        height: 58px !important;
        margin: 0 auto 1.05rem !important;
        border-radius: 18px !important;
        box-shadow: 0 12px 24px rgba(0, 37, 204, .18);
    }
    .swal2-container .swal2-popup.paayo-swal .swal2-icon.swal2-success,
    .swal2-container .swal2-popup.paayo-swal .paayo-icon-success {
        background: #0025cc !important;
        color: #fff !important;
    }
    .swal2-container .swal2-popup.paayo-swal .swal2-icon.swal2-error,
    .swal2-container .swal2-popup.paayo-swal .paayo-icon-error {
        background: #fef2f2 !important;
        color: #dc2626 !important;
    }
    .swal2-container .swal2-popup.paayo-swal .swal2-success-ring,
    .swal2-container .swal2-popup.paayo-swal .swal2-success-circular-line-left,
    .swal2-container .swal2-popup.paayo-swal .swal2-success-circular-line-right,
    .swal2-container .swal2-popup.paayo-swal .swal2-success-fix {
        display: none !important;
    }
    .swal2-container .swal2-popup.paayo-swal .swal2-icon svg {
        width: 26px !important;
        height: 26px !important;
    }
    .paayo-swal-in { animation: paayoSwalIn .28s ease; }
    @keyframes paayoSwalIn {
        from { opacity: 0; transform: translateY(18px) scale(.97); }
        to { opacity: 1; transform: none; }
    }

    .lr-equipment-picker {
        position: relative;
    }

    .lr-equipment-native {
        position: absolute;
        width: 1px;
        height: 1px;
        opacity: 0;
        pointer-events: none;
    }

    .lr-equipment-trigger {
        width: 100%;
        min-height: 44px;
        height: 44px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        border-radius: 0.75rem;
        border: 1px solid #e2e8f0;
        background: #fff;
        padding: 0 12px;
        text-align: left;
        font-size: 0.875rem;
        color: #1e293b;
        cursor: pointer;
    }

    .lr-equipment-trigger.is-placeholder {
        color: #64748b;
    }

    .lr-equipment-trigger.is-open,
    .lr-equipment-trigger:focus-visible {
        border-color: #94a3b8;
        outline: none;
        box-shadow: none;
    }

    .lr-equipment-trigger-label {
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .lr-equipment-menu {
        position: absolute;
        top: calc(100% + 4px);
        left: 0;
        right: 0;
        z-index: 40;
        border-radius: 0.5rem;
        border: 1px solid #e2e8f0;
        background: #fff;
        box-shadow: none;
        padding: 4px;
    }

    .lr-equipment-menu.is-hidden {
        display: none;
    }

    .lr-equipment-list {
        max-height: 280px;
        overflow-y: auto;
        overflow-x: hidden;
        scrollbar-width: thin;
        scrollbar-color: #c7d2fe #f8fafc;
    }

    .lr-equipment-item {
        width: 100%;
        display: flex;
        flex-direction: column;
        align-items: flex-start;
        justify-content: center;
        gap: 4px;
        border: 0;
        border-radius: 0.75rem;
        background: transparent;
        padding: 11px 14px;
        text-align: left;
        cursor: pointer;
        color: #1e293b;
    }

    .lr-equipment-item:hover,
    .lr-equipment-item.is-active {
        background: #f8fafc;
        color: #0f172a;
    }

    .lr-equipment-item-main {
        font-size: 0.875rem;
        font-weight: 500;
        line-height: 1.4;
    }

    .lr-equipment-item-sub {
        font-size: 0.75rem;
        font-weight: 400;
        line-height: 1.35;
        color: #94a3b8;
    }

    .lr-equipment-item.is-active .lr-equipment-item-sub {
        color: #64748b;
    }

    .lr-equipment-empty {
        padding: 16px 12px;
        text-align: center;
        font-size: 0.8125rem;
        color: #64748b;
    }

    .lr-picker-search {
        position: sticky;
        top: 0;
        z-index: 1;
        padding: 4px 4px 8px;
        background: #fff;
    }

    .lr-picker-search input {
        width: 100%;
        height: 38px;
        border-radius: 0.65rem;
        border: 1px solid #e2e8f0;
        background: #f8fafc;
        padding: 0 12px;
        font-size: 0.8125rem;
        color: #0f172a;
        outline: none;
    }

    .lr-picker-search input:focus {
        border-color: #93c5fd;
        background: #fff;
        box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15);
    }

    .lr-issue-section {
        overflow: visible;
    }

    .lr-field {
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    .lr-field-label {
        display: flex;
        align-items: baseline;
        justify-content: space-between;
        gap: 12px;
        font-size: 0.8125rem;
        font-weight: 500;
        color: #475569;
    }

    .lr-field-hint {
        font-size: 0.75rem;
        font-weight: 400;
        color: #94a3b8;
    }

    .lr-issue-panel {
        min-height: 0;
        border-radius: 0.5rem;
        border: 1px solid #e2e8f0;
        background: #fff;
        padding: 12px;
    }

    .lr-issue-placeholder {
        font-size: 0.8125rem;
        line-height: 1.5;
        color: #94a3b8;
    }

    .lr-issue-chips {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
    }

    .lr-issue-chip {
        border: 1px solid #e2e8f0;
        border-radius: 999px;
        background: #fff;
        padding: 6px 12px;
        font-size: 0.8125rem;
        font-weight: 500;
        line-height: 1.3;
        color: #475569;
        cursor: pointer;
        transition: border-color 0.15s ease, color 0.15s ease, background 0.15s ease;
    }

    .lr-issue-chip:hover {
        border-color: #cbd5e1;
        color: #0f172a;
    }

    .lr-issue-chip.is-active {
        border-color: #0025cc;
        background: #0025cc;
        color: #fff;
    }

    .lr-textarea {
        width: 100%;
        min-height: 96px;
        resize: vertical;
        border-radius: 0.5rem;
        border: 1px solid #e2e8f0;
        background: #fff;
        padding: 10px 12px;
        font-size: 0.875rem;
        line-height: 1.55;
        color: #0f172a;
        outline: none;
        transition: border-color 0.15s ease;
    }

    .lr-textarea:focus {
        border-color: #94a3b8;
    }

    .lr-upload-zone {
        position: relative;
        display: block;
        border-radius: 0.5rem;
        border: 1px dashed #d1d5db;
        background: #fff;
        padding: 14px;
        cursor: pointer;
        transition: border-color 0.15s ease;
    }

    .lr-upload-zone:hover {
        border-color: #94a3b8;
    }

    .lr-upload-zone.has-file {
        border-style: solid;
        border-color: #e2e8f0;
    }

    .lr-upload-zone input[type="file"] {
        position: absolute;
        inset: 0;
        opacity: 0;
        cursor: pointer;
    }

    .lr-upload-copy {
        font-size: 0.8125rem;
        line-height: 1.5;
        color: #64748b;
    }

    .lr-upload-copy strong {
        font-weight: 500;
        color: #0f172a;
    }

    .lr-upload-preview {
        display: none;
        width: 100%;
        max-height: 160px;
        margin-top: 10px;
        object-fit: contain;
        border-radius: 0.375rem;
        border: 1px solid #e2e8f0;
    }

    .lr-upload-zone.has-file .lr-upload-preview {
        display: block;
    }

    .lr-upload-remove {
        position: absolute;
        top: 10px;
        right: 10px;
        z-index: 2;
        display: none;
        border: 0;
        background: transparent;
        padding: 4px;
        font-size: 0.75rem;
        font-weight: 500;
        color: #64748b;
        cursor: pointer;
    }

    .lr-upload-zone.has-file .lr-upload-remove {
        display: inline-flex;
    }

    .lr-upload-remove:hover {
        color: #0f172a;
    }

    .lr-employee-id-field {
        display: flex;
        align-items: stretch;
        height: 2.75rem;
        overflow: hidden;
        border-radius: 0.75rem;
        border: 1px solid #e2e8f0;
        background: #fff;
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }

    .lr-employee-id-field:focus-within {
        border-color: #3b82f6;
        box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.2);
    }

    .lr-employee-id-field.is-disabled {
        background: #f8fafc;
        opacity: 0.85;
    }

    .lr-employee-id-prefix,
    .lr-employee-id-suffix {
        display: inline-flex;
        align-items: center;
        font-size: 0.875rem;
        font-weight: 600;
        letter-spacing: 0.04em;
        color: #64748b;
        background: #f8fafc;
        user-select: none;
    }

    .lr-employee-id-prefix {
        padding: 0 0 0 0.875rem;
    }

    .lr-employee-id-suffix {
        padding: 0 0.875rem 0 0;
        min-width: 2rem;
        justify-content: center;
    }

    .lr-employee-id-suffix.is-empty {
        color: #94a3b8;
    }

    .lr-employee-id-field input {
        flex: 1;
        min-width: 0;
        border: 0;
        background: transparent;
        padding: 0 0.5rem;
        font-size: 0.875rem;
        font-weight: 600;
        letter-spacing: 0.12em;
        color: #0f172a;
        outline: none;
        text-align: center;
    }

    .lr-employee-id-field.is-disabled input {
        pointer-events: none;
        color: #94a3b8;
    }
</style>
@endpush

@section('content')
    @php
        $openWalkInModal = $errors->any() || filled(old('report_reporter_employee_id')) || request()->boolean('open');
    @endphp

    <div class="space-y-6">
        @if (session('success'))
            <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                {{ session('success') }}
            </div>
        @endif
        @if ($errors->any())
            <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                {{ $errors->first() }}
            </div>
        @endif

        <div class="flex justify-end">
            <button
                type="button"
                id="openWalkInReportModalBtn"
                onclick="openWalkInReportModal()"
                class="inline-flex h-11 shrink-0 items-center justify-center gap-2 rounded-xl bg-[#0025cc] px-5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#001fa8]"
            >
                <i data-lucide="clipboard-pen" class="h-4 w-4"></i>
                {{ $reportPageTitle }}
            </button>
        </div>

        <section class="pb-2">
            <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 class="text-lg font-bold tracking-tight text-slate-900">{{ $reportLogTitle }}</h2>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ $reportLogIntro }}
                    </p>
                </div>
                @if ($walkInReports instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                        {{ $walkInReports->total() }} record{{ $walkInReports->total() === 1 ? '' : 's' }}
                    </p>
                @endif
            </div>

            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                @if ($walkInReports instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $walkInReports->count() > 0)
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-sm">
                            <thead class="bg-slate-50">
                                <tr>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Report No</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Logged</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Reporter</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Location</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Equipment</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Priority</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Status</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Logged by</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-slate-500"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($walkInReports as $report)
                                    @php
                                        $statusClasses = \App\Support\ReportStatuses::pillClasses($report->report_current_status);
                                        $severityLevel = \App\Support\ReportSeverity::forReport($report);
                                        $urgencyClasses = \App\Support\ReportSeverity::meta($severityLevel)['pill'];
                                        $equipmentLabel = $report->equipment_display
                                            ?? $report->equipment_name
                                            ?? $report->report_unlisted_equipment_name
                                            ?? 'Unlisted equipment';
                                        $locationLabel = trim(collect([
                                            $report->floor_level ?? null,
                                            $report->room_name ?? null,
                                        ])->filter()->implode(' · ')) ?: '—';
                                    @endphp
                                    <tr class="hover:bg-slate-50/80">
                                        <td class="whitespace-nowrap px-4 py-3 font-semibold text-slate-900">
                                            {{ \App\Support\ReportGrouping::ticketCode($report) }}
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3 text-slate-600">
                                            {{ $report->report_submitted_at ? \Carbon\Carbon::parse($report->report_submitted_at)->format('M d, Y g:i A') : '—' }}
                                        </td>
                                        <td class="px-4 py-3">
                                            <p class="font-medium text-slate-800">{{ $report->reporter_full_name ?? 'Unknown' }}</p>
                                            <p class="text-xs text-slate-500">{{ $report->report_reporter_employee_id ?? '—' }}</p>
                                        </td>
                                        <td class="px-4 py-3 text-slate-700">{{ $locationLabel }}</td>
                                        <td class="max-w-[220px] truncate px-4 py-3 text-slate-700" title="{{ $equipmentLabel }}">
                                            {{ $equipmentLabel }}
                                        </td>
                                        <td class="px-4 py-3">
                                            @php $walkInSla = \App\Support\ReportSla::evaluate($report); @endphp
                                            <div class="flex flex-col items-start gap-1">
                                                <span class="inline-flex rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $urgencyClasses }}" title="{{ $report->report_severity_reason ?? '' }}">
                                                    {{ $severityLevel }}
                                                </span>
                                                <span
                                                    class="inline-flex whitespace-nowrap rounded-md px-1.5 py-0.5 text-[10px] font-semibold {{ $walkInSla['badge_class'] }}"
                                                    title="{{ $walkInSla['detail'] }}"
                                                >
                                                    {{ $walkInSla['label'] }}
                                                </span>
                                            </div>
                                        </td>
                                        <td class="px-4 py-3">
                                            <span class="inline-flex rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $statusClasses }}">
                                                {{ \App\Support\ReportStatuses::label($report->report_current_status) ?: '—' }}
                                            </span>
                                        </td>
                                        <td class="px-4 py-3 text-slate-700">
                                            {{ $report->report_logged_by_name ?? '—' }}
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3 text-right">
                                            @php
                                                $walkInPreviewPayload = [
                                                    'ticket' => \App\Support\ReportGrouping::ticketCode($report),
                                                    'submitted' => $report->report_submitted_at ? \Carbon\Carbon::parse($report->report_submitted_at)->format('M d, Y g:i A') : '—',
                                                    'reporter' => $report->reporter_full_name ?? 'Unknown',
                                                    'employeeId' => $report->report_reporter_employee_id ?? '—',
                                                    'location' => $locationLabel,
                                                    'equipment' => $equipmentLabel,
                                                    'priority' => $severityLevel,
                                                    'priorityClass' => $urgencyClasses,
                                                    'status' => \App\Support\ReportStatuses::label($report->report_current_status) ?: '—',
                                                    'statusClass' => $statusClasses,
                                                    'slaLabel' => $walkInSla['label'],
                                                    'slaClass' => $walkInSla['badge_class'],
                                                    'slaDetail' => $walkInSla['detail'],
                                                    'loggedBy' => $report->report_logged_by_name ?? '—',
                                                    'issue' => trim((string) ($report->report_issue_description ?? $report->report_description ?? '')),
                                                    'detailsUrl' => url(rtrim($reportDetailsBase, '/').'/'.$report->report_id),
                                                ];
                                            @endphp
                                            <button
                                                type="button"
                                                onclick="openWalkInPreview(@js($walkInPreviewPayload))"
                                                class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 hover:text-slate-950"
                                            >
                                                <i data-lucide="eye" class="h-3.5 w-3.5 text-slate-500"></i>
                                                <span>View</span>
                                            </button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if ($walkInReports->hasPages())
                        <div class="border-t border-slate-200 px-4 py-3">
                            {{ $walkInReports->links() }}
                        </div>
                    @endif
                @else
                    <div class="px-6 py-12 text-center">
                        <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                            <i data-lucide="clipboard-list" class="h-5 w-5"></i>
                        </div>
                        <p class="text-sm font-semibold text-slate-700">No walk-in reports logged yet</p>
                        <p class="mt-1 text-sm text-slate-500">Submitted walk-in reports appear here.</p>
                        <button
                            type="button"
                            onclick="openWalkInReportModal()"
                            class="mt-4 inline-flex h-10 items-center gap-2 rounded-xl bg-[#0025cc] px-4 text-sm font-semibold text-white transition hover:bg-[#001fa8]"
                        >
                            <i data-lucide="plus" class="h-4 w-4"></i>
                            {{ $reportPageTitle }}
                        </button>
                    </div>
                @endif
            </div>
        </section>
    </div>

    {{-- Walk-in Report Quick Preview Modal --}}
    <div
        id="walkInPreviewModal"
        onclick="if (event.target === this) closeWalkInPreview()"
        class="fixed inset-0 z-[100] hidden items-center justify-center bg-black/50 p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="walkInPreviewTicket"
    >
        <div class="w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
            <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-6 py-4">
                <div class="min-w-0">
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Walk-in Report Preview</p>
                    <h3 id="walkInPreviewTicket" class="mt-0.5 text-base font-bold tracking-tight text-slate-950">—</h3>
                    <div class="mt-2 flex flex-wrap items-center gap-1.5">
                        <span id="walkInPreviewStatus" class="inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-semibold"></span>
                        <span id="walkInPreviewPriority" class="inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-semibold"></span>
                        <span id="walkInPreviewSla" class="inline-flex rounded-md px-2 py-0.5 text-[11px] font-semibold"></span>
                    </div>
                </div>
                <button
                    type="button"
                    onclick="closeWalkInPreview()"
                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                    aria-label="Close preview"
                >
                    <i data-lucide="x" class="h-4 w-4"></i>
                </button>
            </div>

            <div class="space-y-4 px-6 py-4">
                <div class="grid grid-cols-2 gap-x-4 gap-y-3 rounded-xl border border-slate-200 bg-slate-50/60 p-3.5 text-xs">
                    <div class="min-w-0">
                        <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Reporter</p>
                        <p id="walkInPreviewReporter" class="mt-0.5 truncate font-semibold text-slate-900">—</p>
                        <p id="walkInPreviewEmployeeId" class="truncate text-[11px] text-slate-500">—</p>
                    </div>
                    <div class="min-w-0">
                        <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Logged by</p>
                        <p id="walkInPreviewLoggedBy" class="mt-0.5 truncate font-semibold text-slate-900">—</p>
                        <p id="walkInPreviewSubmitted" class="truncate text-[11px] text-slate-500">—</p>
                    </div>
                    <div class="min-w-0">
                        <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Equipment</p>
                        <p id="walkInPreviewEquipment" class="mt-0.5 truncate font-semibold text-slate-900">—</p>
                    </div>
                    <div class="min-w-0">
                        <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Location</p>
                        <p id="walkInPreviewLocation" class="mt-0.5 truncate font-semibold text-slate-900">—</p>
                    </div>
                </div>

                <div>
                    <p class="mb-1 text-[11px] font-semibold uppercase tracking-wide text-slate-400">Reported Issue</p>
                    <p id="walkInPreviewIssue" class="rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs leading-relaxed text-slate-700">—</p>
                </div>

                <p id="walkInPreviewSlaDetail" class="text-[11px] text-slate-500"></p>
            </div>

            <div class="flex items-center justify-end gap-2 border-t border-slate-100 bg-slate-50/50 px-6 py-3.5">
                <button
                    type="button"
                    onclick="closeWalkInPreview()"
                    class="inline-flex h-9 items-center rounded-lg border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                >
                    Close
                </button>
                <a
                    id="walkInPreviewFullLink"
                    href="#"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#0025cc] px-4 text-xs font-semibold text-white shadow-sm transition hover:bg-blue-800"
                >
                    <span>Open full details</span>
                    <i data-lucide="arrow-up-right" class="h-3.5 w-3.5"></i>
                </a>
            </div>
        </div>
    </div>

    <script>
        window.openWalkInPreview = function (data) {
            const modal = document.getElementById('walkInPreviewModal');
            if (!modal || !data) return;

            const setText = (id, val) => {
                const el = document.getElementById(id);
                if (el) el.textContent = val || '—';
            };

            setText('walkInPreviewTicket', data.ticket);
            setText('walkInPreviewReporter', data.reporter);
            setText('walkInPreviewEmployeeId', data.employeeId);
            setText('walkInPreviewLoggedBy', data.loggedBy);
            setText('walkInPreviewSubmitted', data.submitted);
            setText('walkInPreviewEquipment', data.equipment);
            setText('walkInPreviewLocation', data.location);
            setText('walkInPreviewIssue', data.issue || 'No additional description recorded.');
            setText('walkInPreviewSlaDetail', data.slaDetail || '');

            const statusEl = document.getElementById('walkInPreviewStatus');
            if (statusEl) {
                statusEl.textContent = data.status || '—';
                statusEl.className = 'inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-semibold ' + (data.statusClass || 'bg-slate-100 text-slate-600');
            }
            const prioEl = document.getElementById('walkInPreviewPriority');
            if (prioEl) {
                prioEl.textContent = data.priority || '—';
                prioEl.className = 'inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-semibold ' + (data.priorityClass || 'bg-slate-100 text-slate-600');
            }
            const slaEl = document.getElementById('walkInPreviewSla');
            if (slaEl) {
                slaEl.textContent = data.slaLabel || '';
                slaEl.className = 'inline-flex rounded-md px-2 py-0.5 text-[11px] font-semibold ' + (data.slaClass || 'bg-slate-100 text-slate-600');
            }
            const linkEl = document.getElementById('walkInPreviewFullLink');
            if (linkEl) {
                linkEl.href = data.detailsUrl || '#';
            }

            modal.classList.remove('hidden');
            modal.classList.add('flex');
            document.body.style.overflow = 'hidden';
            if (window.lucide) window.lucide.createIcons();
        };

        window.closeWalkInPreview = function () {
            const modal = document.getElementById('walkInPreviewModal');
            if (!modal) return;
            modal.classList.add('hidden');
            modal.classList.remove('flex');
            document.body.style.overflow = '';
        };

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                const modal = document.getElementById('walkInPreviewModal');
                if (modal && !modal.classList.contains('hidden')) {
                    closeWalkInPreview();
                }
            }
        });
    </script>

    <div
        id="walkInReportModal"
        class="{{ $openWalkInModal ? '' : 'hidden ' }}fixed inset-0 z-[80] flex items-center justify-center bg-[#0b1220]/70 p-3 sm:p-6"
        style="background: rgba(11, 18, 32, 0.7);"
        aria-hidden="{{ $openWalkInModal ? 'false' : 'true' }}"
    >
        <div class="walk-in-report-modal-wrap relative flex max-h-[92vh] w-full max-w-3xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
            <div class="flex shrink-0 items-start justify-between gap-3 border-b border-slate-100 px-5 py-4">
                <div class="min-w-0">
                    <h2 class="text-lg font-semibold tracking-tight text-slate-950">{{ $reportPageTitle }}</h2>
                </div>
                <button
                    type="button"
                    onclick="closeWalkInReportModal()"
                    class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                    aria-label="Close"
                >
                    <i data-lucide="x" class="h-4 w-4"></i>
                </button>
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto px-5 py-5">
                <form
                    method="POST"
                    action="{{ $reportStoreUrl }}"
                    enctype="multipart/form-data"
                    id="walkInReportForm"
                    class="space-y-5"
                >
                    @csrf

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-500">Reporter</h2>
                @php
                    $oldEmployeeId = $seedEmployeeId;
                    $oldType = '';
                    $oldIdDigits = '';
                    if (preg_match('/^OMC(\d{1,5})([FS])$/i', $oldEmployeeId, $m)) {
                        $oldIdDigits = $m[1];
                        $oldType = strtoupper($m[2]) === 'S' ? 'Staff' : 'Faculty';
                    } elseif (preg_match('/^\d{1,5}$/', $oldEmployeeId)) {
                        $oldIdDigits = $oldEmployeeId;
                    }
                    $oldSuffix = $oldType === 'Staff' ? 'S' : ($oldType === 'Faculty' ? 'F' : '');
                @endphp
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="reporterTypeSelect" class="mb-1.5 block text-sm font-medium text-slate-700">Type <span class="text-red-500">*</span></label>
                        <select
                            id="reporterTypeSelect"
                            class="h-11 w-full rounded-xl border border-slate-200 px-3 text-sm text-slate-800 outline-none ring-blue-500/30 focus:border-blue-500 focus:ring-2"
                        >
                            <option value="">Select type</option>
                            <option value="Faculty" @selected($oldType === 'Faculty')>Faculty</option>
                            <option value="Staff" @selected($oldType === 'Staff')>Staff</option>
                        </select>
                        <p class="mt-1.5 text-xs text-slate-400">Faculty ends with F, Staff ends with S.</p>
                    </div>
                    <div>
                        <label for="employeeIdDigits" class="mb-1.5 block text-sm font-medium text-slate-700">Employee ID <span class="text-red-500">*</span></label>
                        <div id="employeeIdField" class="lr-employee-id-field {{ $oldType ? '' : 'is-disabled' }}">
                            <span class="lr-employee-id-prefix">OMC</span>
                            <input
                                id="employeeIdDigits"
                                type="text"
                                inputmode="numeric"
                                maxlength="5"
                                placeholder="00127"
                                value="{{ $oldIdDigits }}"
                                autocomplete="off"
                                {{ $oldType ? '' : 'readonly' }}
                            >
                            <span id="employeeIdSuffix" class="lr-employee-id-suffix {{ $oldSuffix ? '' : 'is-empty' }}">{{ $oldSuffix ?: '?' }}</span>
                        </div>
                        <input
                            type="hidden"
                            name="report_reporter_employee_id"
                            id="employeeIdInput"
                            value="{{ $oldEmployeeId }}"
                            required
                        >
                        <p class="mt-1.5 text-xs text-slate-400" id="employeeIdHint">
                            {{ $oldType ? 'Enter the 5-digit number only. OMC and '.$oldSuffix.' are fixed.' : 'Select type first, then enter the 5-digit number.' }}
                        </p>
                    </div>
                    <p id="employeeError" class="hidden sm:col-span-2 text-sm text-red-500"></p>
                    <div id="pendingReporterBox" class="hidden sm:col-span-2 rounded-xl border border-amber-100 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                        This reporter application is still waiting for maintenance approval. You can log reports after they are confirmed as faculty or staff.
                    </div>
                    <div id="reporterInfoBox" class="hidden sm:col-span-2 rounded-xl border border-emerald-100 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                        <p class="font-semibold" id="reporterName"></p>
                        <p class="mt-0.5 text-emerald-800/80" id="reporterMeta"></p>
                    </div>
                    <div id="reporterErrorBox" class="hidden sm:col-span-2 rounded-xl border border-rose-100 bg-rose-50 px-4 py-3 text-sm text-rose-800"></div>
                </div>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-500">Location & Equipment</h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="roomPickerTrigger" class="mb-1.5 block text-sm font-medium text-slate-700">Location <span class="text-red-500">*</span></label>
                        <div class="lr-equipment-picker" id="locationPicker">
                            <select
                                name="report_room_id"
                                id="roomSelect"
                                required
                                class="lr-equipment-native"
                                tabindex="-1"
                                aria-hidden="true"
                            >
                                <option value="">Select location</option>
                                @foreach ($rooms as $room)
                                    @php
                                        $roomLabel = trim(collect([
                                            $room->floor_level ?? null,
                                            $room->room_name ?? null,
                                            'Eq.'.(int) ($room->equipment_count ?? 0),
                                        ])->filter()->implode(' - '));
                                    @endphp
                                    <option
                                        value="{{ $room->room_id }}"
                                        data-label="{{ $roomLabel }}"
                                        data-search="{{ strtolower($roomLabel) }}"
                                        @selected((string) old('report_room_id') === (string) $room->room_id)
                                    >
                                        {{ $roomLabel }}
                                    </option>
                                @endforeach
                            </select>
                            <button
                                type="button"
                                id="roomPickerTrigger"
                                class="lr-equipment-trigger {{ old('report_room_id') ? '' : 'is-placeholder' }}"
                                aria-haspopup="listbox"
                                aria-expanded="false"
                            >
                                <span id="roomPickerLabel" class="lr-equipment-trigger-label">
                                    @php
                                        $selectedRoomLabel = 'Select location';
                                        if (old('report_room_id')) {
                                            foreach ($rooms as $room) {
                                                if ((string) $room->room_id === (string) old('report_room_id')) {
                                                    $selectedRoomLabel = trim(collect([
                                                        $room->floor_level ?? null,
                                                        $room->room_name ?? null,
                                                        'Eq.'.(int) ($room->equipment_count ?? 0),
                                                    ])->filter()->implode(' - '));
                                                    break;
                                                }
                                            }
                                        }
                                    @endphp
                                    {{ $selectedRoomLabel }}
                                </span>
                                <i data-lucide="chevron-down" class="h-4 w-4 shrink-0 text-slate-500"></i>
                            </button>
                            <div id="roomPickerMenu" class="lr-equipment-menu is-hidden" role="listbox" aria-label="Location options">
                                <div class="lr-picker-search">
                                    <input
                                        type="search"
                                        id="roomPickerSearch"
                                        placeholder="Search location..."
                                        autocomplete="off"
                                    >
                                </div>
                                <div id="roomPickerList" class="lr-equipment-list"></div>
                            </div>
                        </div>
                        <p id="locationError" class="mt-1 hidden text-sm text-red-500">Please select a location.</p>
                    </div>

                    <div>
                        <div class="mb-1.5 flex items-center justify-between">
                            <label for="equipmentSelect" class="text-sm font-medium text-slate-700">Equipment <span class="text-red-500">*</span></label>
                            <button type="button" id="toggleManualEquipment" class="text-xs font-semibold text-[#0025cc] hover:underline">
                                Not listed?
                            </button>
                        </div>
                        <div id="equipmentDropdownWrap" class="flex gap-2">
                            <div class="lr-equipment-picker min-w-0 flex-1">
                                <select
                                    id="equipmentSelect"
                                    class="lr-equipment-native"
                                    tabindex="-1"
                                    aria-hidden="true"
                                >
                                    <option value="">Select equipment</option>
                                </select>
                                <button
                                    type="button"
                                    id="equipmentPickerTrigger"
                                    class="lr-equipment-trigger is-placeholder"
                                    aria-haspopup="listbox"
                                    aria-expanded="false"
                                >
                                    <span id="equipmentPickerLabel" class="lr-equipment-trigger-label">Select equipment</span>
                                    <i data-lucide="chevron-down" class="h-4 w-4 shrink-0 text-slate-500"></i>
                                </button>
                                <div id="equipmentPickerMenu" class="lr-equipment-menu is-hidden" role="listbox" aria-label="Equipment options">
                                    <div id="equipmentPickerList" class="lr-equipment-list"></div>
                                </div>
                            </div>
                            <button type="button" id="addEquipmentBtn" class="h-11 shrink-0 rounded-xl bg-[#0025cc] px-4 text-sm font-semibold text-white hover:bg-[#001fa8]">
                                Add
                            </button>
                        </div>
                        <div id="equipmentManualWrap" class="hidden">
                            <div class="flex gap-2">
                                <input
                                    type="text"
                                    id="equipmentManualInput"
                                    maxlength="255"
                                    placeholder="Equipment name"
                                    class="h-11 min-w-0 flex-1 rounded-xl border border-slate-200 px-3 text-sm text-slate-800 outline-none ring-blue-500/30 focus:border-blue-500 focus:ring-2"
                                >
                                <button type="button" id="addManualEquipmentBtn" class="h-11 shrink-0 rounded-xl bg-[#0025cc] px-4 text-sm font-semibold text-white hover:bg-[#001fa8]">
                                    Add
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                <div id="selectedEquipmentList" class="mt-4 space-y-2"></div>
                <p id="equipmentError" class="mt-1 hidden text-sm text-red-500"></p>
                <div id="selectedEquipmentInputs"></div>
            </section>

            <section class="lr-issue-section overflow-visible rounded-xl border border-slate-200 bg-white p-5 sm:p-6">
                <h2 class="mb-5 text-sm font-medium text-slate-700">Issue</h2>

                <div class="space-y-5">
                    <div class="lr-field">
                        <div class="lr-field-label">
                            <span>Suggested issue</span>
                            <span class="lr-field-hint">Optional</span>
                        </div>
                        <div id="suggestedIssuesWrap" class="lr-issue-panel">
                            <p class="lr-issue-placeholder">Select equipment and click Add to load suggested issues.</p>
                        </div>
                        <input type="hidden" name="report_suggested_issue" id="suggestedIssueInput" value="{{ old('report_suggested_issue') }}">
                        <p id="issueError" class="hidden text-sm text-red-500">Please select a suggested issue or provide additional details.</p>
                    </div>

                    <div class="lr-field">
                        <div class="lr-field-label">
                            <label for="problemDescription">Additional details</label>
                            <span class="lr-field-hint">For the selected equipment · optional if an issue is picked</span>
                        </div>
                        <textarea
                            id="problemDescription"
                            rows="3"
                            disabled
                            placeholder="Select equipment first, then describe its problem"
                            data-placeholder-ready="Describe this equipment's problem (mention sparks, smoke, or exposed wires if any)"
                            data-placeholder-idle="Select equipment first, then describe its problem"
                            class="lr-textarea disabled:cursor-not-allowed disabled:opacity-60"
                        ></textarea>
                    </div>

                    <div class="lr-field">
                        <div class="lr-field-label">
                            <span>Photos</span>
                            <span class="lr-field-hint">Optional</span>
                        </div>
                        <p class="text-sm text-slate-500">
                            Use <strong class="text-[#0025cc]">Add photo</strong> on each equipment in the list above. PNG, JPG, or WEBP up to 10MB each.
                        </p>
                    </div>
                </div>
            </section>

            <div class="flex flex-wrap items-center justify-end gap-3 border-t border-slate-100 pt-4">
                <button
                    type="button"
                    onclick="closeWalkInReportModal()"
                    class="inline-flex h-11 items-center rounded-xl border border-slate-200 px-5 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                >
                    Cancel
                </button>
                <button type="submit" class="inline-flex h-11 items-center rounded-xl bg-[#0025cc] px-6 text-sm font-semibold text-white shadow-sm hover:bg-[#001fa8]">
                    {{ $reportSubmitLabel }}
                </button>
            </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        (function () {
            const modal = document.getElementById('walkInReportModal');

            window.openWalkInReportModal = function () {
                if (!modal) return;
                modal.classList.remove('hidden');
                modal.setAttribute('aria-hidden', 'false');
                document.body.classList.add('overflow-hidden');
                if (window.lucide && typeof window.lucide.createIcons === 'function') {
                    window.lucide.createIcons();
                }
            };

            window.closeWalkInReportModal = function () {
                if (!modal) return;
                modal.classList.add('hidden');
                modal.setAttribute('aria-hidden', 'true');
                document.body.classList.remove('overflow-hidden');
            };

            if (modal) {
                modal.addEventListener('click', function (e) {
                    if (e.target === modal) window.closeWalkInReportModal();
                });
            }

            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && modal && !modal.classList.contains('hidden')) {
                    window.closeWalkInReportModal();
                }
            });

            @if ($openWalkInModal)
                document.addEventListener('DOMContentLoaded', function () {
                    window.openWalkInReportModal();
                });
            @endif
        })();
    </script>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const employeeInput = document.getElementById('employeeIdInput');
            const employeeDigitsInput = document.getElementById('employeeIdDigits');
            const reporterTypeSelect = document.getElementById('reporterTypeSelect');
            const employeeIdSuffix = document.getElementById('employeeIdSuffix');
            const employeeIdField = document.getElementById('employeeIdField');
            const employeeIdHint = document.getElementById('employeeIdHint');
            const reporterInfoBox = document.getElementById('reporterInfoBox');
            const reporterErrorBox = document.getElementById('reporterErrorBox');
            const reporterName = document.getElementById('reporterName');
            const reporterMeta = document.getElementById('reporterMeta');
            const roomSelect = document.getElementById('roomSelect');
            const roomPickerTrigger = document.getElementById('roomPickerTrigger');
            const roomPickerMenu = document.getElementById('roomPickerMenu');
            const roomPickerList = document.getElementById('roomPickerList');
            const roomPickerLabel = document.getElementById('roomPickerLabel');
            const roomPickerSearch = document.getElementById('roomPickerSearch');
            const locationPicker = document.getElementById('locationPicker');
            const equipmentSelect = document.getElementById('equipmentSelect');
            const equipmentPickerTrigger = document.getElementById('equipmentPickerTrigger');
            const equipmentPickerLabel = document.getElementById('equipmentPickerLabel');
            const equipmentPickerMenu = document.getElementById('equipmentPickerMenu');
            const equipmentPickerList = document.getElementById('equipmentPickerList');
            const equipmentManualInput = document.getElementById('equipmentManualInput');
            const equipmentDropdownWrap = document.getElementById('equipmentDropdownWrap');
            const equipmentManualWrap = document.getElementById('equipmentManualWrap');
            const toggleManualEquipment = document.getElementById('toggleManualEquipment');
            const addEquipmentBtn = document.getElementById('addEquipmentBtn');
            const addManualEquipmentBtn = document.getElementById('addManualEquipmentBtn');
            const selectedEquipmentList = document.getElementById('selectedEquipmentList');
            const selectedEquipmentInputs = document.getElementById('selectedEquipmentInputs');
            const suggestedIssuesWrap = document.getElementById('suggestedIssuesWrap');
            const suggestedIssueInput = document.getElementById('suggestedIssueInput');
            const problemDescription = document.getElementById('problemDescription');
            const employeeError = document.getElementById('employeeError');
            const locationError = document.getElementById('locationError');
            const equipmentError = document.getElementById('equipmentError');
            const issueError = document.getElementById('issueError');
            const pendingReporterBox = document.getElementById('pendingReporterBox');
            const walkInReportForm = document.getElementById('walkInReportForm');

            let manualMode = false;
            let roomEquipmentCache = [];
            let selectedItems = [];
            let reporterVerified = false;
            let reporterPending = false;
            let verifyTimer = null;

            function suffixForType(type) {
                if (type === 'Faculty') return 'F';
                if (type === 'Staff') return 'S';
                return '';
            }

            function syncEmployeeIdField() {
                if (!employeeDigitsInput || !employeeInput || !employeeIdSuffix || !employeeIdField) return '';

                const type = reporterTypeSelect ? reporterTypeSelect.value : '';
                const suffix = suffixForType(type);
                const digits = String(employeeDigitsInput.value || '').replace(/\D/g, '').slice(0, 5);
                employeeDigitsInput.value = digits;
                employeeIdSuffix.textContent = suffix || '?';
                employeeIdSuffix.classList.toggle('is-empty', !suffix);

                if (type) {
                    employeeIdField.classList.remove('is-disabled');
                    employeeDigitsInput.removeAttribute('readonly');
                    if (employeeIdHint) {
                        employeeIdHint.textContent = 'Enter the 5-digit number only. OMC and ' + suffix + ' are fixed.';
                    }
                } else {
                    employeeIdField.classList.add('is-disabled');
                    employeeDigitsInput.setAttribute('readonly', 'readonly');
                    if (employeeIdHint) {
                        employeeIdHint.textContent = 'Select type first, then enter the 5-digit number.';
                    }
                }

                const fullId = (type && digits.length === 5 && suffix)
                    ? ('OMC' + digits + suffix)
                    : '';
                employeeInput.value = fullId;
                return fullId;
            }

            function clearReporterFeedback() {
                reporterVerified = false;
                reporterPending = false;
                reporterInfoBox.classList.add('hidden');
                reporterErrorBox.classList.add('hidden');
                pendingReporterBox.classList.add('hidden');
                employeeError.classList.add('hidden');
                if (employeeIdField) employeeIdField.style.borderColor = '';
            }

            function verifyReporterById(id) {
                clearReporterFeedback();
                if (!id || id.length < 8) return;

                fetch('/get-reporter/' + encodeURIComponent(id))
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        if (data && data.reporter_status === 'Pending Approval') {
                            reporterPending = true;
                            reporterErrorBox.textContent = 'This reporter application is still waiting for maintenance approval.';
                            reporterErrorBox.classList.remove('hidden');
                            return;
                        }
                        if (data && data.reporter_full_name && data.reporter_status === 'Active') {
                            reporterVerified = true;
                            reporterName.textContent = data.reporter_full_name;
                            const typeLabel = reporterTypeSelect && reporterTypeSelect.value
                                ? reporterTypeSelect.value
                                : 'Active';
                            reporterMeta.textContent = typeLabel + ' reporter · ' + id;
                            reporterInfoBox.classList.remove('hidden');
                            return;
                        }
                        if (data && data.reporter_full_name && data.reporter_status !== 'Active') {
                            reporterErrorBox.textContent = 'This reporter account is inactive and cannot submit maintenance reports.';
                            reporterErrorBox.classList.remove('hidden');
                            return;
                        }
                        reporterErrorBox.textContent = 'Employee ID not recognized.';
                        reporterErrorBox.classList.remove('hidden');
                    })
                    .catch(function () {
                        reporterErrorBox.textContent = 'Could not verify employee ID.';
                        reporterErrorBox.classList.remove('hidden');
                    });
            }

            function queueReporterVerify() {
                const fullId = syncEmployeeIdField();
                clearReporterFeedback();
                if (verifyTimer) clearTimeout(verifyTimer);
                if (fullId.length < 8) return;
                verifyTimer = setTimeout(function () {
                    verifyReporterById(fullId);
                }, 250);
            }

            function hideFormErrors() {
                employeeError.classList.add('hidden');
                employeeError.textContent = '';
                locationError.classList.add('hidden');
                equipmentError.classList.add('hidden');
                equipmentError.textContent = '';
                issueError.classList.add('hidden');
                reporterErrorBox.classList.add('hidden');
                pendingReporterBox.classList.add('hidden');
                if (employeeInput) employeeInput.style.borderColor = '';
                if (reporterTypeSelect) reporterTypeSelect.style.borderColor = '';
                if (employeeIdField) employeeIdField.style.borderColor = '';
                roomSelect.style.borderColor = '';
                equipmentSelect.style.borderColor = '';
                if (equipmentPickerTrigger) {
                    equipmentPickerTrigger.style.borderColor = '';
                }
                if (equipmentManualInput) {
                    equipmentManualInput.style.borderColor = '';
                }
            }

            function getSelectedIssue() {
                return (suggestedIssueInput.value || '').trim();
            }

            function getDetailsForAdd() {
                return (problemDescription.value || '').trim();
            }

            // Details describe one equipment, so they only open once one is picked.
            function syncDetailsAvailability() {
                if (!problemDescription) return;
                const picked = manualMode
                    ? !!equipmentManualInput.value.trim()
                    : !!equipmentSelect.value;
                if (!picked) problemDescription.value = '';
                problemDescription.disabled = !picked;
                problemDescription.placeholder = picked
                    ? problemDescription.dataset.placeholderReady
                    : problemDescription.dataset.placeholderIdle;
            }

            const MAX_PHOTO_BYTES = 10 * 1024 * 1024;

            // One hidden file input per item; it is moved, not recreated, on re-render so the file survives.
            function ensurePhotoInput(item) {
                if (item.photoInput) return item.photoInput;

                const input = document.createElement('input');
                input.type = 'file';
                input.accept = 'image/jpeg,image/png,image/webp';
                input.className = 'hidden';
                input.addEventListener('change', function () {
                    const file = this.files && this.files[0];
                    if (item.photoUrl) URL.revokeObjectURL(item.photoUrl);
                    item.photoUrl = null;

                    if (file && file.size > MAX_PHOTO_BYTES) {
                        this.value = '';
                        equipmentError.textContent = 'Each photo must be 10MB or smaller.';
                        equipmentError.classList.remove('hidden');
                    } else if (file) {
                        item.photoUrl = URL.createObjectURL(file);
                    }
                    renderSelectedItems();
                });

                item.photoInput = input;
                return input;
            }

            function renderSelectedItems() {
                selectedEquipmentList.innerHTML = '';
                selectedEquipmentInputs.innerHTML = '';
                let manualIndex = 0;
                const spansRooms = new Set(selectedItems.map(function (item) { return String(item.roomId || ''); })).size > 1;

                selectedItems.forEach(function (item, index) {
                    const row = document.createElement('div');
                    row.className = 'flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2';
                    row.innerHTML =
                        '<div class="min-w-0 flex-1"><p class="truncate text-sm font-semibold text-slate-800"></p>' +
                        '<p class="truncate text-xs text-slate-500"></p></div>' +
                        '<div class="flex shrink-0 items-center gap-1.5" data-photo-slot></div>' +
                        '<button type="button" data-remove-item class="shrink-0 rounded-lg bg-rose-50 px-2 py-1 text-[11px] font-bold text-rose-600 hover:bg-rose-100">Remove</button>';
                    row.querySelector('p:first-child').textContent = item.name;
                    row.querySelector('p:last-child').textContent = 'Issue: ' + (item.issue || 'Other');
                    if (item.details) {
                        const detailsNote = document.createElement('p');
                        detailsNote.className = 'mt-0.5 line-clamp-2 text-xs italic text-slate-600';
                        detailsNote.textContent = '“' + item.details + '”';
                        detailsNote.title = item.details;
                        row.querySelector('.min-w-0').appendChild(detailsNote);
                    }
                    if (spansRooms && item.roomLabel) {
                        const roomNote = document.createElement('p');
                        roomNote.className = 'mt-0.5 truncate text-xs font-medium text-[#0025cc]';
                        roomNote.textContent = item.roomLabel;
                        row.querySelector('.min-w-0').appendChild(roomNote);
                    }
                    if (item.openReportTicket) {
                        const openNote = document.createElement('p');
                        openNote.className = 'mt-0.5 truncate text-xs text-slate-500';
                        openNote.textContent = 'Already reported in ' + item.openReportTicket + ' — it will be flagged as priority on the new ticket.';
                        row.querySelector('.min-w-0').appendChild(openNote);
                    }

                    const photoInput = ensurePhotoInput(item);
                    const photoSlot = row.querySelector('[data-photo-slot]');
                    if (item.photoUrl) {
                        const view = document.createElement('a');
                        view.href = item.photoUrl;
                        view.target = '_blank';
                        view.rel = 'noopener';
                        view.title = 'View photo';
                        view.className = 'block h-10 w-10 overflow-hidden rounded-lg border border-slate-300 bg-white';
                        const img = document.createElement('img');
                        img.src = item.photoUrl;
                        img.alt = '';
                        img.className = 'h-full w-full object-cover';
                        view.appendChild(img);

                        const clear = document.createElement('button');
                        clear.type = 'button';
                        clear.title = 'Remove photo';
                        clear.setAttribute('aria-label', 'Remove photo');
                        clear.className = 'flex h-6 w-6 items-center justify-center rounded-full bg-slate-100 text-sm font-bold text-slate-500 hover:bg-rose-100 hover:text-rose-600';
                        clear.innerHTML = '&times;';
                        clear.addEventListener('click', function () {
                            photoInput.value = '';
                            photoInput.dispatchEvent(new Event('change'));
                        });

                        photoSlot.append(view, clear);
                    } else {
                        const add = document.createElement('button');
                        add.type = 'button';
                        add.className = 'inline-flex items-center gap-1 rounded-lg border border-dashed border-slate-400 bg-white px-2 py-1 text-[11px] font-bold text-[#0025cc] hover:border-[#0025cc] hover:bg-blue-50';
                        add.textContent = 'Add photo';
                        add.addEventListener('click', function () { photoInput.click(); });
                        photoSlot.appendChild(add);
                    }

                    row.querySelector('[data-remove-item]').addEventListener('click', function () {
                        if (item.photoUrl) URL.revokeObjectURL(item.photoUrl);
                        selectedItems.splice(index, 1);
                        renderSelectedItems();
                        rebuildEquipmentSelect();
                    });
                    selectedEquipmentList.appendChild(row);

                    photoInput.name = item.type === 'id'
                        ? 'report_equipment_images[' + item.id + ']'
                        : 'report_equipment_manual_images[' + manualIndex + ']';
                    if (item.type !== 'id') manualIndex += 1;
                    selectedEquipmentInputs.appendChild(photoInput);

                    if (item.type === 'id') {
                        const idInput = document.createElement('input');
                        idInput.type = 'hidden';
                        idInput.name = 'report_equipment_ids[]';
                        idInput.value = item.id;
                        selectedEquipmentInputs.appendChild(idInput);

                        const issueInput = document.createElement('input');
                        issueInput.type = 'hidden';
                        issueInput.name = 'report_equipment_issues[]';
                        issueInput.value = item.issue || '';
                        selectedEquipmentInputs.appendChild(issueInput);

                        const detailsInput = document.createElement('input');
                        detailsInput.type = 'hidden';
                        detailsInput.name = 'report_equipment_details[]';
                        detailsInput.value = item.details || '';
                        selectedEquipmentInputs.appendChild(detailsInput);
                    } else {
                        const nameInput = document.createElement('input');
                        nameInput.type = 'hidden';
                        nameInput.name = 'report_equipment_manuals[]';
                        nameInput.value = item.name;
                        selectedEquipmentInputs.appendChild(nameInput);

                        const issueInput = document.createElement('input');
                        issueInput.type = 'hidden';
                        issueInput.name = 'report_equipment_manual_issues[]';
                        issueInput.value = item.issue || '';
                        selectedEquipmentInputs.appendChild(issueInput);

                        const roomInput = document.createElement('input');
                        roomInput.type = 'hidden';
                        roomInput.name = 'report_equipment_manual_rooms[]';
                        roomInput.value = item.roomId || '';
                        selectedEquipmentInputs.appendChild(roomInput);

                        const detailsInput = document.createElement('input');
                        detailsInput.type = 'hidden';
                        detailsInput.name = 'report_equipment_manual_details[]';
                        detailsInput.value = item.details || '';
                        selectedEquipmentInputs.appendChild(detailsInput);
                    }
                });
            }

            function getAddedEquipmentIds() {
                return new Set(
                    selectedItems
                        .filter(function (item) { return item.type === 'id'; })
                        .map(function (item) { return String(item.id); })
                );
            }

            function formatEquipmentPrimaryLabel(equipment) {
                const name = String(equipment.equipment_name || 'Equipment').trim();
                const tag = String(equipment.equipment_asset_tag || '').trim();
                return tag ? name + ' · #' + tag : name + ' · #' + equipment.equipment_id;
            }

            function syncLocationPickerLabel() {
                if (!roomPickerLabel || !roomPickerTrigger || !roomSelect) return;
                const option = roomSelect.options[roomSelect.selectedIndex];
                const label = option && option.value
                    ? (option.getAttribute('data-label') || option.textContent.trim())
                    : 'Select location';
                roomPickerLabel.textContent = label;
                roomPickerTrigger.classList.toggle('is-placeholder', !roomSelect.value);
                if (roomPickerTrigger) {
                    roomPickerTrigger.style.borderColor = '';
                }
            }

            function closeLocationPicker() {
                if (!roomPickerMenu || !roomPickerTrigger) return;
                roomPickerMenu.classList.add('is-hidden');
                roomPickerTrigger.classList.remove('is-open');
                roomPickerTrigger.setAttribute('aria-expanded', 'false');
            }

            function openLocationPicker() {
                if (!roomPickerMenu || !roomPickerTrigger) return;
                if (roomPickerSearch) roomPickerSearch.value = '';
                renderLocationPickerList();
                roomPickerMenu.classList.remove('is-hidden');
                roomPickerTrigger.classList.add('is-open');
                roomPickerTrigger.setAttribute('aria-expanded', 'true');
                if (roomPickerSearch) {
                    requestAnimationFrame(function () { roomPickerSearch.focus(); });
                }
            }

            function renderLocationPickerList() {
                if (!roomPickerList || !roomSelect) return;
                const query = String(roomPickerSearch && roomPickerSearch.value || '')
                    .toLowerCase()
                    .trim();
                roomPickerList.innerHTML = '';
                let visibleCount = 0;

                Array.from(roomSelect.options).forEach(function (option) {
                    if (!option.value) return;
                    const label = option.getAttribute('data-label') || option.textContent.trim();
                    const search = option.getAttribute('data-search') || label.toLowerCase();
                    if (query && search.indexOf(query) === -1) return;

                    visibleCount += 1;
                    const item = document.createElement('button');
                    item.type = 'button';
                    item.className = 'lr-equipment-item' + (roomSelect.value === option.value ? ' is-active' : '');
                    item.innerHTML = '<span class="lr-equipment-item-main"></span>';
                    item.querySelector('.lr-equipment-item-main').textContent = label;
                    item.addEventListener('click', function () {
                        roomSelect.value = option.value;
                        roomSelect.dispatchEvent(new Event('change', { bubbles: true }));
                        syncLocationPickerLabel();
                        closeLocationPicker();
                    });
                    roomPickerList.appendChild(item);
                });

                if (visibleCount === 0) {
                    roomPickerList.innerHTML = '<div class="lr-equipment-empty">No locations match your search.</div>';
                }
            }

            function syncEquipmentPickerLabel() {
                if (!equipmentPickerLabel || !equipmentPickerTrigger) return;
                const option = equipmentSelect.options[equipmentSelect.selectedIndex];
                const label = option && option.value
                    ? option.textContent.trim()
                    : 'Select equipment';
                equipmentPickerLabel.textContent = label;
                equipmentPickerTrigger.classList.toggle('is-placeholder', !equipmentSelect.value);
                syncDetailsAvailability();
            }

            function closeEquipmentPicker() {
                if (!equipmentPickerMenu || !equipmentPickerTrigger) return;
                equipmentPickerMenu.classList.add('is-hidden');
                equipmentPickerTrigger.classList.remove('is-open');
                equipmentPickerTrigger.setAttribute('aria-expanded', 'false');
            }

            function openEquipmentPicker() {
                if (!equipmentPickerMenu || !equipmentPickerTrigger) return;
                renderEquipmentPickerList();
                equipmentPickerMenu.classList.remove('is-hidden');
                equipmentPickerTrigger.classList.add('is-open');
                equipmentPickerTrigger.setAttribute('aria-expanded', 'true');
            }

            function renderEquipmentPickerList() {
                if (!equipmentPickerList) return;

                const added = getAddedEquipmentIds();
                equipmentPickerList.innerHTML = '';
                let visibleCount = 0;

                roomEquipmentCache.forEach(function (equipment) {
                    const id = String(equipment.equipment_id || '');
                    if (!id || added.has(id)) return;

                    visibleCount += 1;
                    const isUnavailable = equipment.reportable === false;
                    const item = document.createElement('button');
                    item.type = 'button';
                    item.disabled = isUnavailable;
                    item.className = 'lr-equipment-item' + (equipmentSelect.value === id ? ' is-active' : '');
                    if (isUnavailable) {
                        item.style.opacity = '0.68';
                        item.style.cursor = 'not-allowed';
                        item.title = equipment.unavailable_reason || 'Unavailable for reporting';
                        const isReplacement = equipment.unavailable_status === 'For Replacement';
                        const pillStyle = isReplacement
                            ? 'background:#f5f3ff;color:#6d28d9;border:1px solid #ddd6fe;'
                            : 'background:#fffbeb;color:#b45309;border:1px solid #fde68a;';
                        item.innerHTML =
                            '<span class="lr-equipment-item-main" style="display:flex;align-items:center;justify-content:space-between;gap:8px;width:100%;">' +
                                '<span class="lr-equipment-item-title" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"></span>' +
                                '<span style="flex-shrink:0;border-radius:9999px;padding:2px 8px;font-size:10px;font-weight:700;line-height:1.2;' + pillStyle + '">' +
                                    String(equipment.unavailable_status || '').replace(/</g, '&lt;') +
                                '</span>' +
                            '</span>' +
                            '<span class="lr-equipment-item-sub">' +
                                String(equipment.unavailable_reason || '').replace(/</g, '&lt;') +
                            '</span>';
                        item.querySelector('.lr-equipment-item-title').textContent = formatEquipmentPrimaryLabel(equipment);
                    } else {
                        item.innerHTML =
                            '<span class="lr-equipment-item-main"></span>' +
                            (equipment.open_report_ticket_code
                                ? '<span class="lr-equipment-item-sub">Open report: ' + equipment.open_report_ticket_code + '</span>'
                                : '');
                        item.querySelector('.lr-equipment-item-main').textContent = formatEquipmentPrimaryLabel(equipment);
                        item.addEventListener('click', function () {
                            equipmentSelect.value = id;
                            equipmentSelect.dispatchEvent(new Event('change', { bubbles: true }));
                            syncEquipmentPickerLabel();
                            closeEquipmentPicker();
                        });
                    }
                    equipmentPickerList.appendChild(item);
                });

                if (visibleCount === 0) {
                    equipmentPickerList.innerHTML = '<div class="lr-equipment-empty">No equipment available for this room.</div>';
                }
            }

            function rebuildEquipmentSelect() {
                const added = getAddedEquipmentIds();
                equipmentSelect.innerHTML = '<option value="">Select equipment</option>';
                roomEquipmentCache.forEach(function (equipment) {
                    const id = String(equipment.equipment_id || '');
                    if (!id || added.has(id)) return;
                    const option = document.createElement('option');
                    option.value = id;
                    option.disabled = equipment.reportable === false;
                    option.textContent = formatEquipmentPrimaryLabel(equipment);
                    equipmentSelect.appendChild(option);
                });
                syncEquipmentPickerLabel();
                renderEquipmentPickerList();
            }

            function clearSuggestedIssues(message) {
                suggestedIssuesWrap.innerHTML =
                    '<p class="lr-issue-placeholder">' +
                    (message || 'Select equipment and click Add to load suggested issues.') +
                    '</p>';
                suggestedIssueInput.value = '';
            }

            function renderSuggestedIssues(issues) {
                const selectedIssue = suggestedIssueInput.value;
                suggestedIssuesWrap.innerHTML = '';

                if (!issues.length) {
                    clearSuggestedIssues('No suggested issues for this equipment. Use additional details.');
                    return;
                }

                const chipsWrap = document.createElement('div');
                chipsWrap.className = 'lr-issue-chips';

                issues.forEach(function (issue) {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'lr-issue-chip' + (selectedIssue === issue ? ' is-active' : '');
                    btn.textContent = issue;
                    btn.addEventListener('click', function () {
                        chipsWrap.querySelectorAll('.lr-issue-chip').forEach(function (el) {
                            el.classList.remove('is-active');
                        });
                        btn.classList.add('is-active');
                        suggestedIssueInput.value = issue;
                        issueError.classList.add('hidden');
                    });
                    chipsWrap.appendChild(btn);
                });

                suggestedIssuesWrap.appendChild(chipsWrap);
            }

            function loadSuggestions(equipmentId) {
                if (!equipmentId) {
                    clearSuggestedIssues();
                    return;
                }
                fetch('/get-suggestions/' + equipmentId)
                    .then(function (r) { return r.json(); })
                    .then(function (data) { renderSuggestedIssues(Array.isArray(data) ? data : []); })
                    .catch(function () { clearSuggestedIssues('Could not load suggested issues.'); });
            }

            const genericIssueSuggestions = [
                'Not Functioning',
                'Physical Damage',
                'Missing Parts',
                'Needs Inspection',
                'Needs Replacement',
                'Cannot Operate',
                'Electrical Issue',
                'Connectivity Issue',
                'Power Failure',
                'Malfunctioning Component',
            ];

            function loadGenericSuggestions() {
                renderSuggestedIssues(genericIssueSuggestions);
            }

            if (reporterTypeSelect) {
                reporterTypeSelect.addEventListener('change', function () {
                    queueReporterVerify();
                    if (this.value && employeeDigitsInput && !employeeDigitsInput.hasAttribute('readonly')) {
                        employeeDigitsInput.focus();
                    }
                });
            }

            if (employeeDigitsInput) {
                employeeDigitsInput.addEventListener('input', queueReporterVerify);
            }

            roomSelect.addEventListener('change', function () {
                locationError.classList.add('hidden');
                roomSelect.style.borderColor = '';
                if (roomPickerTrigger) roomPickerTrigger.style.borderColor = '';
                syncLocationPickerLabel();
                const roomId = this.value;
                roomEquipmentCache = [];
                closeEquipmentPicker();
                equipmentSelect.innerHTML = '<option value="">Select equipment</option>';
                syncEquipmentPickerLabel();
                clearSuggestedIssues();
                if (!roomId) return;

                fetch('/get-equipment/' + roomId)
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        roomEquipmentCache = Array.isArray(data) ? data : [];
                        rebuildEquipmentSelect();
                    });
            });

            if (roomPickerTrigger) {
                roomPickerTrigger.addEventListener('click', function () {
                    if (roomPickerMenu.classList.contains('is-hidden')) {
                        closeEquipmentPicker();
                        openLocationPicker();
                    } else {
                        closeLocationPicker();
                    }
                });
            }

            if (roomPickerSearch) {
                roomPickerSearch.addEventListener('input', renderLocationPickerList);
                roomPickerSearch.addEventListener('keydown', function (event) {
                    if (event.key === 'Escape') {
                        closeLocationPicker();
                        roomPickerTrigger && roomPickerTrigger.focus();
                    }
                });
            }

            equipmentSelect.addEventListener('change', function () {
                loadSuggestions(this.value);
                syncEquipmentPickerLabel();
            });

            if (equipmentPickerTrigger) {
                equipmentPickerTrigger.addEventListener('click', function () {
                    if (equipmentPickerMenu.classList.contains('is-hidden')) {
                        closeLocationPicker();
                        openEquipmentPicker();
                    } else {
                        closeEquipmentPicker();
                    }
                });
            }

            document.addEventListener('click', function (event) {
                if (roomPickerMenu && !roomPickerMenu.classList.contains('is-hidden')) {
                    if (!event.target.closest('#locationPicker')) {
                        closeLocationPicker();
                    }
                }
                if (equipmentPickerMenu && !equipmentPickerMenu.classList.contains('is-hidden')) {
                    if (!event.target.closest('#equipmentDropdownWrap .lr-equipment-picker')) {
                        closeEquipmentPicker();
                    }
                }
            });

            toggleManualEquipment.addEventListener('click', function () {
                manualMode = !manualMode;
                equipmentDropdownWrap.classList.toggle('hidden', manualMode);
                equipmentManualWrap.classList.toggle('hidden', !manualMode);
                toggleManualEquipment.textContent = manualMode ? 'Use listed equipment' : 'Not listed?';
                equipmentError.classList.add('hidden');
                issueError.classList.add('hidden');
                suggestedIssueInput.value = '';

                if (manualMode) {
                    equipmentSelect.value = '';
                    closeEquipmentPicker();
                    syncEquipmentPickerLabel();
                    loadGenericSuggestions();
                } else {
                    equipmentManualInput.value = '';
                    if (equipmentSelect.value) {
                        loadSuggestions(equipmentSelect.value);
                    } else {
                        clearSuggestedIssues('Select equipment and click Add to load suggested issues.');
                    }
                }
                syncDetailsAvailability();
            });

            equipmentManualInput.addEventListener('input', syncDetailsAvailability);

            addEquipmentBtn.addEventListener('click', function () {
                const equipmentId = equipmentSelect.value;
                const issue = getSelectedIssue();
                const details = getDetailsForAdd();
                const currentRoomId = roomSelect.value;
                const roomOption = roomSelect.options[roomSelect.selectedIndex];
                const roomLabel = roomOption
                    ? (roomOption.getAttribute('data-label') || roomOption.textContent.trim())
                    : '';

                equipmentError.classList.add('hidden');
                equipmentSelect.style.borderColor = '';
                if (equipmentPickerTrigger) {
                    equipmentPickerTrigger.style.borderColor = '';
                }
                issueError.classList.add('hidden');

                if (!currentRoomId) {
                    locationError.classList.remove('hidden');
                    if (roomPickerTrigger) {
                        roomPickerTrigger.style.borderColor = '#dc2626';
                        roomPickerTrigger.focus();
                    } else {
                        roomSelect.style.borderColor = '#dc2626';
                        roomSelect.focus();
                    }
                    return;
                }

                if (!equipmentId) {
                    equipmentError.textContent = 'Please select equipment, then a suggested issue or additional details, then Add.';
                    equipmentError.classList.remove('hidden');
                    if (equipmentPickerTrigger) {
                        equipmentPickerTrigger.style.borderColor = '#dc2626';
                        equipmentPickerTrigger.focus();
                    }
                    return;
                }

                if (!issue && !details) {
                    equipmentError.textContent = 'Please select a suggested issue or provide additional details before adding this equipment.';
                    equipmentError.classList.remove('hidden');
                    issueError.classList.remove('hidden');
                    return;
                }

                if (selectedItems.some(function (item) { return item.type === 'id' && String(item.id) === String(equipmentId); })) {
                    equipmentError.textContent = 'That equipment is already added.';
                    equipmentError.classList.remove('hidden');
                    return;
                }

                const equipmentFromCache = roomEquipmentCache.find(function (equipment) {
                    return String(equipment.equipment_id || '') === String(equipmentId);
                });
                const label = equipmentFromCache
                    ? formatEquipmentPrimaryLabel(equipmentFromCache)
                    : equipmentSelect.options[equipmentSelect.selectedIndex].textContent.trim();
                selectedItems.push({
                    type: 'id',
                    id: equipmentId,
                    name: label,
                    issue: issue,
                    details: details,
                    openReportTicket: equipmentFromCache?.open_report_ticket_code || '',
                    roomId: String(currentRoomId),
                    roomLabel: roomLabel,
                });
                problemDescription.value = '';
                renderSelectedItems();
                rebuildEquipmentSelect();
                equipmentSelect.value = '';
                syncEquipmentPickerLabel();
                clearSuggestedIssues();
            });

            addManualEquipmentBtn.addEventListener('click', function () {
                const name = equipmentManualInput.value.trim();
                const issue = getSelectedIssue();
                const details = getDetailsForAdd();
                const currentRoomId = roomSelect.value;
                const roomOption = roomSelect.options[roomSelect.selectedIndex];
                const roomLabel = roomOption
                    ? (roomOption.getAttribute('data-label') || roomOption.textContent.trim())
                    : '';

                equipmentError.classList.add('hidden');
                equipmentManualInput.style.borderColor = '';
                issueError.classList.add('hidden');

                if (!currentRoomId) {
                    locationError.classList.remove('hidden');
                    if (roomPickerTrigger) {
                        roomPickerTrigger.style.borderColor = '#dc2626';
                        roomPickerTrigger.focus();
                    } else {
                        roomSelect.style.borderColor = '#dc2626';
                        roomSelect.focus();
                    }
                    return;
                }

                if (!name) {
                    equipmentError.textContent = 'Please enter an equipment name.';
                    equipmentError.classList.remove('hidden');
                    equipmentManualInput.style.borderColor = '#dc2626';
                    return;
                }

                if (!issue && !details) {
                    equipmentError.textContent = 'Please select a suggested issue or provide additional details before adding this equipment.';
                    equipmentError.classList.remove('hidden');
                    issueError.classList.remove('hidden');
                    return;
                }

                if (selectedItems.some(function (item) {
                    return item.type === 'manual' && item.name.toLowerCase() === name.toLowerCase();
                })) {
                    equipmentError.textContent = 'That equipment name is already added.';
                    equipmentError.classList.remove('hidden');
                    return;
                }

                selectedItems.push({
                    type: 'manual',
                    name: name,
                    issue: issue,
                    details: details,
                    roomId: String(currentRoomId),
                    roomLabel: roomLabel,
                });
                problemDescription.value = '';
                renderSelectedItems();
                equipmentManualInput.value = '';
                syncDetailsAvailability();
                clearSuggestedIssues();
                loadGenericSuggestions();
            });

            walkInReportForm.addEventListener('submit', function (e) {
                hideFormErrors();
                syncEmployeeIdField();

                const type = reporterTypeSelect ? reporterTypeSelect.value : '';
                const digits = employeeDigitsInput
                    ? String(employeeDigitsInput.value || '').replace(/\D/g, '')
                    : '';

                if (!type) {
                    e.preventDefault();
                    employeeError.textContent = 'Select Faculty or Staff first.';
                    employeeError.classList.remove('hidden');
                    if (reporterTypeSelect) {
                        reporterTypeSelect.style.borderColor = '#dc2626';
                        reporterTypeSelect.focus();
                    }
                    return;
                }

                if (digits.length !== 5) {
                    e.preventDefault();
                    employeeError.textContent = 'Enter the 5-digit employee number.';
                    employeeError.classList.remove('hidden');
                    if (employeeIdField) employeeIdField.style.borderColor = '#dc2626';
                    if (employeeDigitsInput) employeeDigitsInput.focus();
                    return;
                }

                const roomId = roomSelect.value;
                selectedItems.forEach(function (item) {
                    if (!item.roomId && roomId) {
                        item.roomId = String(roomId);
                    }
                });

                const firstItemRoomId = selectedItems
                    .map(function (item) { return String(item.roomId || ''); })
                    .find(Boolean);

                if (firstItemRoomId) {
                    roomSelect.value = firstItemRoomId;
                }

                if (!roomSelect.value) {
                    e.preventDefault();
                    locationError.classList.remove('hidden');
                    if (roomPickerTrigger) {
                        roomPickerTrigger.style.borderColor = '#dc2626';
                        roomPickerTrigger.focus();
                    } else {
                        roomSelect.style.borderColor = '#dc2626';
                        roomSelect.focus();
                    }
                    return;
                }

                if (!selectedItems.length) {
                    e.preventDefault();
                    equipmentError.textContent = 'Please add at least one equipment.';
                    equipmentError.classList.remove('hidden');
                    if (manualMode) {
                        equipmentManualInput.style.borderColor = '#dc2626';
                        equipmentManualInput.focus();
                    } else {
                        if (equipmentPickerTrigger) {
                            equipmentPickerTrigger.style.borderColor = '#dc2626';
                            equipmentPickerTrigger.focus();
                        }
                    }
                    return;
                }

                const itemsMissingIssue = selectedItems.filter(function (item) {
                    return !String(item.issue || '').trim() && !String(item.details || '').trim();
                });

                if (itemsMissingIssue.length > 0) {
                    e.preventDefault();
                    equipmentError.textContent = 'Each equipment in the list needs a suggested issue or details. Remove incomplete items and add them again.';
                    equipmentError.classList.remove('hidden');
                    return;
                }

                if (problemDescription.value.trim()) {
                    e.preventDefault();
                    equipmentError.textContent = "You wrote details but didn't add that equipment yet. Click Add to include it, or clear the details.";
                    equipmentError.classList.remove('hidden');
                    problemDescription.focus();
                    return;
                }

                if (suggestedIssueInput && selectedItems.length > 0) {
                    suggestedIssueInput.value = selectedItems[0].issue || '';
                }

                if (reporterPending) {
                    e.preventDefault();
                    pendingReporterBox.classList.remove('hidden');
                    pendingReporterBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    return;
                }

                if (!reporterVerified) {
                    e.preventDefault();
                    employeeError.textContent = 'Employee ID not recognized.';
                    employeeError.classList.remove('hidden');
                    if (employeeIdField) employeeIdField.style.borderColor = '#dc2626';
                    if (employeeDigitsInput) employeeDigitsInput.focus();
                }
            });

            if (window.lucide) lucide.createIcons();

            syncEmployeeIdField();
            syncLocationPickerLabel();
            if (employeeInput && employeeInput.value.trim().length >= 8) {
                verifyReporterById(employeeInput.value.trim());
            }

            if (roomSelect.value) {
                roomSelect.dispatchEvent(new Event('change'));
            }

            function paayoSwal(options) {
                const tone = options.tone || 'success';
                const swalIcon = tone === 'error' ? 'error' : 'success';
                const icons = {
                    success: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>',
                    error: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="m9 9 6 6M15 9l-6 6"/></svg>',
                };

                return Swal.fire({
                    icon: swalIcon,
                    iconHtml: icons[tone] || icons.success,
                    title: options.title || '',
                    text: options.html ? undefined : (options.text || ''),
                    html: options.html || undefined,
                    showConfirmButton: options.showConfirmButton !== false,
                    confirmButtonText: options.confirmText || 'OK',
                    buttonsStyling: false,
                    backdrop: 'rgba(11, 18, 32, 0.7)',
                    width: 400,
                    timer: options.timer,
                    timerProgressBar: !!options.timer,
                    showClass: { popup: 'swal2-show paayo-swal-in' },
                    customClass: {
                        popup: 'paayo-swal',
                        title: 'paayo-swal-heading',
                        htmlContainer: 'paayo-swal-text',
                        confirmButton: 'paayo-swal-btn',
                        icon: 'paayo-icon-' + tone,
                    },
                });
            }

        });
    </script>
@endsection
