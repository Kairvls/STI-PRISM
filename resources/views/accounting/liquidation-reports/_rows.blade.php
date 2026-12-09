@forelse ($records as $row)
    @php
        $when = $row->liquidation_report_submitted_at ?? $row->liquidation_report_date_submitted ?? $row->liquidation_report_created_at;
        $deadline = $row->liquidation_report_submission_deadline ?? null;
        $deadlineQs = !empty($deadlineFilter ?? null) ? '&deadline=' . urlencode($deadlineFilter) : '';
    @endphp
    <tr class="transition hover:bg-gray-50/70">
        <td class="px-5 py-4">
            <div class="flex items-center gap-3">
                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-gray-200 bg-gray-50 text-gray-500">
                    <i data-lucide="receipt" class="h-4 w-4"></i>
                </div>
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="font-semibold text-gray-900">
                            {{ $row->liquidation_report_form_number ?? ('LIQ-'.$row->liquidation_report_id) }}
                        </p>
                        @include('accounting.partials.deadline-badge', ['deadline' => $deadline])
                        @include('partials.ris-urgency-badge', [
                            'urgent' => \App\Support\DocumentUrgency::isUrgent('LIQ', $row),
                            'size' => 'sm',
                            'title' => 'Inherited from linked RIS',
                        ])
                    </div>
                </div>
            </div>
        </td>
        <td class="px-5 py-4">
            @php
                $liqReqNo = trim((string) ($row->liquidation_report_request_no ?? ''));
                $liqChequeNo = trim((string) ($row->liquidation_report_cheque_number ?? ''));
                $liqPcvNo = trim((string) ($row->petty_cash_form_number ?? ''));
                if ($liqPcvNo === '' && str_starts_with(strtoupper($liqChequeNo), 'PCV-')) {
                    $liqPcvNo = $liqChequeNo;
                }
                $liqPcType = strtolower((string) ($row->petty_cash_type ?? ''));
            @endphp
            @if($liqReqNo !== '' && !str_starts_with(strtoupper($liqReqNo), 'PCV-'))
                @include('partials.procurement-request-no', ['requestNo' => $liqReqNo, 'inline' => true, 'showLabel' => false])
            @elseif($liqPcvNo !== '')
                <div class="inline-flex flex-col items-start gap-1">
                    <span class="font-mono text-xs font-semibold text-slate-800 whitespace-nowrap">{{ $liqPcvNo }}</span>
                    @if($liqPcType === 'reimbursement')
                        <span class="inline-flex items-center rounded-full bg-purple-50 px-2 py-0.5 text-[10px] font-semibold text-purple-700">Reimbursement</span>
                    @else
                        <span class="inline-flex items-center rounded-full bg-blue-50 px-2 py-0.5 text-[10px] font-semibold text-blue-700">Petty Cash</span>
                    @endif
                </div>
            @else
                <span class="text-xs text-gray-400">—</span>
            @endif
        </td>
        <td class="px-5 py-4 text-gray-700">{{ $row->receiving_report_form_number ?? '—' }}</td>
        <td class="px-5 py-4 text-gray-600">{{ $row->liquidation_report_employee_name ?? '—' }}</td>
        <td class="whitespace-nowrap px-5 py-4 text-gray-600">
            <div>{{ $when ? \Carbon\Carbon::parse($when)->format('M d, Y') : '—' }}</div>
            @if ($deadline)
                <div class="mt-0.5 text-[10px] font-medium text-gray-400">
                    Deadline {{ \Carbon\Carbon::parse($deadline)->format('M d, Y') }}
                </div>
            @endif
        </td>
        <td class="px-5 py-4">
            @php
                $accLiqStatus = trim((string) ($row->liquidation_report_status ?? ''));
                $accLiqReviewable = in_array($accLiqStatus, ['Submitted', 'Under Review', 'Resubmitted'], true);
                $accLiqBadge = match (true) {
                    $accLiqReviewable => [
                        'pill' => 'For Verification',
                        'sub' => 'Awaiting verification',
                        'bg' => '#eff6ff', 'fg' => '#1d4ed8', 'border' => '#bfdbfe', 'dot' => '#1d4ed8',
                    ],
                    in_array($accLiqStatus, ['Minor Revision', 'Returned', 'For revision'], true) => [
                        'pill' => 'Returned',
                        'sub' => 'Returned for revision',
                        'bg' => '#fff7ed', 'fg' => '#c2410c', 'border' => '#fed7aa', 'dot' => '#c2410c',
                    ],
                    $accLiqStatus === 'Approved' => [
                        'pill' => 'Approved',
                        'sub' => 'Verified & closed',
                        'bg' => '#ecfdf5', 'fg' => '#047857', 'border' => '#a7f3d0', 'dot' => '#047857',
                    ],
                    $accLiqStatus === 'Rejected' => [
                        'pill' => 'Rejected',
                        'sub' => 'Declined',
                        'bg' => '#fef2f2', 'fg' => '#dc2626', 'border' => '#fecaca', 'dot' => '#dc2626',
                    ],
                    default => [
                        'pill' => \App\Support\ProcurementStatus::label($accLiqStatus, 'liq'),
                        'sub' => '',
                        'bg' => '#f1f5f9', 'fg' => '#475569', 'border' => '#cbd5e1', 'dot' => '#64748b',
                    ],
                };
            @endphp
            <div class="inline-flex flex-col items-start">
                <span
                    class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-0.5 text-[11px] font-bold"
                    style="background:{{ $accLiqBadge['bg'] }};color:{{ $accLiqBadge['fg'] }};border-color:{{ $accLiqBadge['border'] }};"
                >
                    <span class="h-1.5 w-1.5 shrink-0 rounded-full" style="background:{{ $accLiqBadge['dot'] }};"></span>
                    <span>{{ $accLiqBadge['pill'] }}</span>
                </span>
                @if($accLiqBadge['sub'] !== '')
                    <span class="mt-1 whitespace-nowrap text-[11px] font-medium leading-tight text-slate-500">
                        {{ $accLiqBadge['sub'] }}
                    </span>
                @endif
            </div>
        </td>
        <td class="px-5 py-4 text-right">
            <div class="inline-flex items-center justify-end gap-1.5">
                @if($accLiqReviewable)
                    <button
                        type="button"
                        onclick="window.openLiqVerifyModal({{ (int) $row->liquidation_report_id }})"
                        class="relative inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl transition hover:opacity-85"
                        style="background:#eff6ff;color:#0025cc;"
                        data-tip="Verify liquidation"
                        data-tip-place="above"
                        aria-label="Verify liquidation"
                    >
                        <i data-lucide="clipboard-check" class="h-4 w-4"></i>
                        <span class="pointer-events-none absolute -right-1 -top-1 flex h-2.5 w-2.5">
                            <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-amber-400 opacity-75"></span>
                            <span class="relative inline-flex h-2.5 w-2.5 rounded-full bg-amber-500 ring-2 ring-white"></span>
                        </span>
                    </button>
                    <button
                        type="button"
                        onclick="window.openLiqReviseModal({{ (int) $row->liquidation_report_id }}, @js($row->liquidation_report_form_number ?? ('LIQ-'.$row->liquidation_report_id)), @js($row->liquidation_report_employee_name ?: 'Purchaser'))"
                        class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border transition"
                        style="background:#fff7ed;border-color:#fdba74;color:#c2410c;"
                        onmouseenter="this.style.background='#ffedd5'"
                        onmouseleave="this.style.background='#fff7ed'"
                        data-tip="Return for Revision"
                        data-tip-place="above"
                        aria-label="Return for revision"
                    >
                        <i data-lucide="undo-2" class="h-4 w-4"></i>
                    </button>
                    @php
                        $preSummary = [
                            'rr_number' => (string) ($row->receiving_report_form_number ?? '—'),
                            'employee' => (string) ($row->liquidation_report_employee_name ?? '—'),
                            'cheque_number' => (string) ($row->liquidation_report_cheque_number ?? ''),
                            'purpose' => (string) ($row->liquidation_report_purpose ?? ''),
                            'charge_to_account' => (string) ($row->liquidation_report_charge_to_account ?? ''),
                            'date_released' => filled($row->liquidation_report_date_released ?? null) ? \Carbon\Carbon::parse($row->liquidation_report_date_released)->format('M d, Y') : '—',
                            'date_submitted' => filled($row->liquidation_report_date_submitted ?? $row->liquidation_report_submitted_at ?? null) ? \Carbon\Carbon::parse($row->liquidation_report_date_submitted ?? $row->liquidation_report_submitted_at)->format('M d, Y') : '—',
                            'deadline' => filled($row->liquidation_report_submission_deadline ?? null) ? \Carbon\Carbon::parse($row->liquidation_report_submission_deadline)->format('M d, Y') : '—',
                            'cash_returned_or_no' => (string) ($row->liquidation_report_cash_returned_or_no ?? ''),
                            'amount_advanced' => $row->liquidation_report_summary_amt_advanced !== null ? (float) $row->liquidation_report_summary_amt_advanced : 0.0,
                            'actual_expense' => $row->liquidation_report_summary_actual_expense !== null ? (float) $row->liquidation_report_summary_actual_expense : 0.0,
                            'balance' => $row->liquidation_report_summary_balance !== null ? (float) $row->liquidation_report_summary_balance : 0.0,
                            'items' => collect($row->preloaded_rows ?? [])->map(fn ($it) => [
                                'particulars' => (string) ($it->liquidation_item_particulars ?? ''),
                                'amount' => $it->liquidation_item_particulars_amount !== null ? (float) $it->liquidation_item_particulars_amount : 0.0,
                                'actual_amount' => $it->liquidation_item_actual_breakdown_amount !== null ? (float) $it->liquidation_item_actual_breakdown_amount : 0.0,
                                'actual_total' => $it->liquidation_item_actual_total_amount !== null ? (float) $it->liquidation_item_actual_total_amount : 0.0,
                                'variance' => $it->liquidation_item_variance !== null ? (float) $it->liquidation_item_variance : 0.0,
                                'ref_no' => (string) ($it->liquidation_item_ref_no ?? ''),
                            ])->values()->all(),
                        ];
                    @endphp
                    <template
                        id="acc-liq-paper-{{ (int) $row->liquidation_report_id }}"
                        data-form-number="{{ $row->liquidation_report_form_number ?? ('LIQ-'.$row->liquidation_report_id) }}"
                        data-rr-number="{{ $row->receiving_report_form_number ?? '—' }}"
                        data-employee="{{ $row->liquidation_report_employee_name ?? '—' }}"
                        data-attachments='@json($row->preloaded_attachments ?? [])'
                        data-summary='@json($preSummary)'
                    >@include('partials.liquidation-report-paper', [
                        'editable' => false,
                        'liq' => $row,
                        'rows' => $row->preloaded_rows ?? collect(),
                        'accLiveSign' => true,
                    ])</template>
                @endif
                <x-view-action-button
                    :href="'/accounting/liquidation-reports/'.$row->liquidation_report_id.'?return_status='.urlencode($filter ?? 'incoming').$deadlineQs"
                    label="View"
                    title="Review liquidation"
                    aria-label="Review liquidation"
                    data-tip="Review liquidation"
                />
            </div>
        </td>
    </tr>
@empty
    <tr>
        <td colspan="8">
            <div class="pur-empty my-2">No liquidation reports in this queue.</div>
        </td>
    </tr>
@endforelse
