@php
    $liq = $liq ?? null;
    $rows = ($rows ?? collect())->values();
    $oldItems = is_array(old('items')) ? array_values(old('items')) : [];
    $fmt = fn ($v) => \App\Support\Money::format($v);
    $todayDate = now()->format('Y-m-d');
    $defaultDeadlineDate = now()->addDays(\App\Support\LiquidationDeadline::DAYS)->format('Y-m-d');
    $liqMaxRows = 20;
    $liqRowCount = min($liqMaxRows, $oldItems !== [] ? count($oldItems) : max(1, $rows->count()));
    $signKey = $signKey ?? ($liq?->liquidation_report_id ? 'liq-'.$liq->liquidation_report_id : 'liq-create');
    $submittedSigRaw = old('liquidation_report_submitted_by_signature', $liq?->liquidation_report_submitted_by_signature ?? '');
    $submittedName = old(
        'liquidation_report_submitted_by_name',
        \App\Support\RisWorkflow::isDrawnSignature((string) $submittedSigRaw)
            ? trim((string) ($liq?->liquidation_report_employee_name ?? (auth()->user()->user_full_name ?? '')))
            : trim((string) ($submittedSigRaw !== '' ? $submittedSigRaw : (auth()->user()->user_full_name ?? '')))
    );
    $submittedImage = \App\Support\RisWorkflow::isDrawnSignature((string) $submittedSigRaw) ? $submittedSigRaw : '';
@endphp

<div class="mx-auto w-full max-w-[1095px] space-y-4 text-xs">
    {{-- Receipt-style Financial Summary --}}
    <div class="rounded-xl border border-slate-200 bg-white px-5 py-3.5 shadow-sm shadow-slate-900/5">
        <div class="space-y-1.5 border-b border-dashed border-slate-300/80 pb-2.5">
            <div class="flex items-center justify-between gap-3">
                <span class="text-slate-500">Amount Advanced</span>
                <span class="font-semibold tabular-nums text-slate-900" data-liq-summary-advance>{{ $fmt($liq?->liquidation_report_summary_amt_advanced ?? 0) }}</span>
            </div>
            <div class="flex items-center justify-between gap-3">
                <span class="text-slate-500">Total Actual Expense</span>
                <span class="font-semibold tabular-nums text-[#0025cc]" data-liq-summary-actual>{{ $fmt($liq?->liquidation_report_summary_actual_expense ?? 0) }}</span>
            </div>
        </div>
        <div class="flex items-center justify-between gap-3 pt-2.5">
            <span class="font-semibold text-slate-700">Balance / Cash to Return</span>
            <span class="text-sm font-bold tabular-nums text-amber-700" data-liq-summary-balance>{{ $fmt($liq?->liquidation_report_summary_balance ?? 0) }}</span>
        </div>
    </div>

    {{-- Report Details Card --}}
    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm shadow-slate-900/5 space-y-4">
        <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Liquidation Details</div>
        <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2 lg:grid-cols-3">
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-700">Employee Name <span class="text-rose-500">*</span></label>
                <input
                    type="text"
                    name="liquidation_report_employee_name"
                    value="{{ old('liquidation_report_employee_name', $liq?->liquidation_report_employee_name ?? (auth()->user()->user_full_name ?? '')) }}"
                    required
                    maxlength="{{ \App\Support\InputLimits::NAME }}"
                    class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                >
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-700">Cheque Number</label>
                <input
                    type="text"
                    name="liquidation_report_cheque_number"
                    value="{{ old('liquidation_report_cheque_number', $liq?->liquidation_report_cheque_number ?? '') }}"
                    maxlength="{{ \App\Support\InputLimits::SHORT }}"
                    placeholder="e.g. CHK-000123"
                    class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                >
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-700">Cash Advance Amount <span class="text-rose-500">*</span></label>
                <div class="relative">
                    <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-xs font-semibold text-slate-400">₱</span>
                    <input
                        type="text"
                        inputmode="decimal"
                        data-money
                        name="liquidation_report_amount_advance"
                        value="{{ old('liquidation_report_amount_advance', $liq?->liquidation_report_amount_advance ?? '') }}"
                        required
                        placeholder="0.00"
                        class="w-full rounded-lg border border-slate-200 bg-white py-2 pl-7 pr-3 text-right text-xs font-semibold tabular-nums text-slate-900 focus:border-[#0025cc] focus:outline-none"
                    >
                </div>
            </div>
            <div class="sm:col-span-2 lg:col-span-2">
                <label class="mb-1 block text-xs font-medium text-slate-700">Purpose <span class="text-rose-500">*</span></label>
                <input
                    type="text"
                    name="liquidation_report_purpose"
                    value="{{ old('liquidation_report_purpose', $liq?->liquidation_report_purpose ?? '') }}"
                    required
                    maxlength="{{ \App\Support\InputLimits::NOTES }}"
                    placeholder="Purpose of cash advance"
                    class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                >
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-700">Charge to Expense / Refundable Account</label>
                <input
                    type="text"
                    name="liquidation_report_charge_to_account"
                    value="{{ old('liquidation_report_charge_to_account', $liq?->liquidation_report_charge_to_account ?? '') }}"
                    maxlength="{{ \App\Support\InputLimits::NAME }}"
                    placeholder="e.g. Office Supplies"
                    class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                >
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-700">Date Released</label>
                <input
                    type="date"
                    name="liquidation_report_date_released"
                    value="{{ old('liquidation_report_date_released', filled($liq?->liquidation_report_date_released) ? $liq->liquidation_report_date_released : $todayDate) }}"
                    data-liq-date-released
                    class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                >
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-700">Date of Activity End</label>
                <input
                    type="date"
                    name="liquidation_report_activity_end_date"
                    value="{{ old('liquidation_report_activity_end_date', filled($liq?->liquidation_report_activity_end_date) ? $liq->liquidation_report_activity_end_date : $todayDate) }}"
                    data-liq-activity-end
                    class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                >
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-700">Submission Deadline</label>
                <input
                    type="date"
                    name="liquidation_report_submission_deadline"
                    value="{{ old('liquidation_report_submission_deadline', filled($liq?->liquidation_report_submission_deadline) ? $liq->liquidation_report_submission_deadline : $defaultDeadlineDate) }}"
                    data-liq-deadline
                    class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                >
                <p class="mt-0.5 text-[10px] text-slate-400">Auto: activity end (or released) + {{ \App\Support\LiquidationDeadline::DAYS }} days</p>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-700">Date Submitted</label>
                <input
                    type="date"
                    name="liquidation_report_date_submitted"
                    value="{{ old('liquidation_report_date_submitted', filled($liq?->liquidation_report_date_submitted) ? $liq->liquidation_report_date_submitted : $todayDate) }}"
                    class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                >
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-700">No. of Days Lapsed</label>
                <input
                    type="number"
                    min="0"
                    max="99999"
                    step="1"
                    inputmode="numeric"
                    name="liquidation_report_days_lapse"
                    value="{{ old('liquidation_report_days_lapse', $liq?->liquidation_report_days_lapse ?? '') }}"
                    data-liq-days-lapsed
                    placeholder="0"
                    class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs tabular-nums text-slate-800 focus:border-[#0025cc] focus:bg-white focus:outline-none"
                >
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-700">Other Income <span class="text-slate-400">(optional)</span></label>
                <div class="relative">
                    <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-xs font-semibold text-slate-400">₱</span>
                    <input
                        type="text"
                        inputmode="decimal"
                        data-money
                        name="liquidation_report_other_income"
                        value="{{ old('liquidation_report_other_income', $liq?->liquidation_report_other_income ?? '') }}"
                        placeholder="0.00"
                        class="w-full rounded-lg border border-slate-200 bg-white py-2 pl-7 pr-3 text-right text-xs tabular-nums text-slate-800 focus:border-[#0025cc] focus:outline-none"
                    >
                </div>
            </div>
        </div>
    </div>

    {{-- Expense Breakdown Table Card --}}
    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm shadow-slate-900/5" data-doc-rows data-doc-rows-min="1" data-doc-rows-max="{{ $liqMaxRows }}">
        <div class="mb-2.5 flex flex-wrap items-center justify-between gap-2">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Particulars &amp; Actual Expenses</span>
            <div class="flex items-center gap-3 text-[11px] font-semibold text-slate-600">
                <span>Advance: <span class="text-slate-900 tabular-nums" data-liq-total-advance>{{ $fmt($liq?->liquidation_report_summary_amt_advanced ?? 0) }}</span></span>
                <span>Actual: <span class="text-[#0025cc] tabular-nums" data-liq-total-actual>{{ $fmt($liq?->liquidation_report_summary_actual_expense ?? 0) }}</span></span>
            </div>
        </div>
        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full min-w-[740px] text-left text-xs">
                <thead class="bg-slate-50 text-[11px] font-semibold text-slate-500">
                    <tr class="border-b border-slate-200">
                        <th class="px-3 py-2.5">Particular / Breakdown <span class="text-rose-500">*</span></th>
                        <th class="w-28 px-2.5 py-2.5 text-right">Advance Amt</th>
                        <th class="w-28 px-2.5 py-2.5 text-right">Actual Amt</th>
                        <th class="w-28 px-2.5 py-2.5 text-right">Actual Total</th>
                        <th class="w-24 px-2.5 py-2.5 text-right">Variance</th>
                        <th class="w-36 px-2.5 py-2.5">Ref / OR No. <span class="text-rose-500">*</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100" data-doc-rows-body>
                    @for($i = 0; $i < $liqRowCount; $i++)
                        @php
                            $row = $oldItems[$i] ?? $rows[$i] ?? null;
                            $p = is_array($row) ? ($row['particulars'] ?? '') : ($row->liquidation_item_particulars ?? '');
                            $a = is_array($row) ? ($row['amount'] ?? '') : ($row->liquidation_item_particulars_amount ?? '');
                            $aa = is_array($row) ? ($row['actual_amount'] ?? '') : ($row->liquidation_item_actual_breakdown_amount ?? '');
                            $at = is_array($row) ? ($row['actual_total'] ?? '') : ($row->liquidation_item_actual_total_amount ?? '');
                            $ref = is_array($row) ? ($row['ref_no'] ?? '') : ($row->liquidation_item_ref_no ?? '');
                        @endphp
                        <tr data-doc-row>
                            <td class="px-2.5 py-2">
                                <input type="text" name="items[{{ $i }}][particulars]" value="{{ $p }}" maxlength="{{ \App\Support\InputLimits::NOTES }}" placeholder="Item or expense description" class="w-full rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none">
                            </td>
                            <td class="px-2 py-2">
                                <input type="text" inputmode="decimal" data-money name="items[{{ $i }}][amount]" value="{{ $a }}" placeholder="0.00" class="w-full rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-right text-xs tabular-nums text-slate-800 focus:border-[#0025cc] focus:outline-none">
                            </td>
                            <td class="px-2 py-2">
                                <input type="text" inputmode="decimal" data-money name="items[{{ $i }}][actual_amount]" value="{{ $aa }}" placeholder="0.00" class="w-full rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-right text-xs tabular-nums text-slate-800 focus:border-[#0025cc] focus:outline-none">
                            </td>
                            <td class="px-2 py-2">
                                <input type="text" inputmode="decimal" data-money name="items[{{ $i }}][actual_total]" value="{{ $at }}" placeholder="0.00" class="w-full rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-right text-xs font-semibold tabular-nums text-slate-900 focus:border-[#0025cc] focus:outline-none">
                            </td>
                            <td class="px-2.5 py-2 text-right font-medium tabular-nums text-slate-600" data-liq-row-variance>₱0.00</td>
                            <td class="px-2 py-2">
                                <input type="text" name="items[{{ $i }}][ref_no]" value="{{ $ref }}" maxlength="{{ \App\Support\InputLimits::SHORT }}" placeholder="e.g. OR-2026-001" class="w-full rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none">
                            </td>
                        </tr>
                    @endfor
                </tbody>
            </table>
        </div>
        <template data-doc-rows-template>
            <tr data-doc-row>
                <td class="px-2.5 py-2">
                    <input type="text" name="items[__INDEX__][particulars]" value="" maxlength="{{ \App\Support\InputLimits::NOTES }}" placeholder="Item or expense description" class="w-full rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none">
                </td>
                <td class="px-2 py-2">
                    <input type="text" inputmode="decimal" data-money name="items[__INDEX__][amount]" value="" placeholder="0.00" class="w-full rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-right text-xs tabular-nums text-slate-800 focus:border-[#0025cc] focus:outline-none">
                </td>
                <td class="px-2 py-2">
                    <input type="text" inputmode="decimal" data-money name="items[__INDEX__][actual_amount]" value="" placeholder="0.00" class="w-full rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-right text-xs tabular-nums text-slate-800 focus:border-[#0025cc] focus:outline-none">
                </td>
                <td class="px-2 py-2">
                    <input type="text" inputmode="decimal" data-money name="items[__INDEX__][actual_total]" value="" placeholder="0.00" class="w-full rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-right text-xs font-semibold tabular-nums text-slate-900 focus:border-[#0025cc] focus:outline-none">
                </td>
                <td class="px-2.5 py-2 text-right font-medium tabular-nums text-slate-600" data-liq-row-variance>₱0.00</td>
                <td class="px-2 py-2">
                    <input type="text" name="items[__INDEX__][ref_no]" value="" maxlength="{{ \App\Support\InputLimits::SHORT }}" placeholder="e.g. OR-2026-001" class="w-full rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none">
                </td>
            </tr>
        </template>
        @include('partials.doc-rows-editor', ['count' => $liqRowCount, 'max' => $liqMaxRows, 'min' => 1])
    </div>

    {{-- Cash Return & Submitter Details Card --}}
    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm shadow-slate-900/5">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-700">Cash Returned Under OR#</label>
                <input
                    type="text"
                    inputmode="decimal"
                    data-money
                    max="{{ \App\Support\InputLimits::COST }}"
                    name="liquidation_report_cash_returned_or_no"
                    value="{{ old('liquidation_report_cash_returned_or_no', is_numeric($liq?->liquidation_report_cash_returned_or_no) ? number_format((float) $liq->liquidation_report_cash_returned_or_no, 2) : ($liq?->liquidation_report_cash_returned_or_no ?? '')) }}"
                    placeholder="0.00"
                    data-cash-returned-input
                    class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs tabular-nums text-slate-800 focus:border-[#0025cc] focus:outline-none"
                >
                <p class="mt-1 hidden text-[10px] text-amber-800" data-cash-returned-hint></p>
                <p class="mt-1 hidden text-[11px] font-medium text-rose-600" data-cash-returned-error></p>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-700">Submitted By (Printed Name) <span class="text-rose-500">*</span></label>
                <div class="relative">
                    <img id="purSigOverlay-{{ $signKey }}" alt="" class="hidden" style="display:none;">
                    <input
                        type="text"
                        name="liquidation_report_submitted_by_name"
                        id="purSigName-{{ $signKey }}"
                        value="{{ $submittedName }}"
                        maxlength="255"
                        autocomplete="off"
                        class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                    >
                    <input
                        type="hidden"
                        name="liquidation_report_submitted_by_signature"
                        id="purSigImage-{{ $signKey }}"
                        value="{{ $submittedImage }}"
                    >
                </div>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-700">Submitted Date</label>
                <input
                    type="date"
                    name="liquidation_report_submitted_by_date"
                    value="{{ old('liquidation_report_submitted_by_date', filled($liq?->liquidation_report_submitted_by_date) ? \Carbon\Carbon::parse($liq->liquidation_report_submitted_by_date)->format('Y-m-d') : $todayDate) }}"
                    class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                >
            </div>
        </div>
    </div>
</div>
