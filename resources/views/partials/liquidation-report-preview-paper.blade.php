@php
    $m = $model ?? 'liqPreview';
@endphp
<div class="liq-print-sheet mx-auto w-full max-w-[1095px] bg-white px-10 py-8 text-[12px] leading-relaxed text-black shadow">
    <div class="text-center text-[15px] font-bold tracking-wide">LIQUIDATION REPORT For CASH ADVANCES</div>

    {{-- Header meta (2 columns) --}}
    <div class="mt-8 grid grid-cols-2 gap-x-16 gap-y-1">
        <div class="space-y-1">
            <div class="flex items-end gap-3 py-1.5">
                <span class="w-[10rem] shrink-0">Employee Name:</span>
                <span class="min-h-[1.75rem] flex-1 border-b border-black pb-0.5 leading-7" x-text="{{ $m }}.employee_name || ''"></span>
            </div>
            <div class="flex items-end gap-3 py-1.5">
                <span class="w-[10rem] shrink-0">Cheque Number:</span>
                <span class="min-h-[1.75rem] flex-1 border-b border-black pb-0.5 leading-7" x-text="{{ $m }}.cheque_number || ''"></span>
            </div>
            <div class="flex items-end gap-3 py-1.5">
                <span class="w-[10rem] shrink-0">Purpose:</span>
                <span class="min-h-[1.75rem] flex-1 border-b border-black pb-0.5 leading-7 break-words" x-text="{{ $m }}.purpose || ''"></span>
            </div>
            <div class="flex items-end gap-3 py-1.5">
                <span class="w-[10rem] shrink-0">Amount:</span>
                <span class="min-h-[1.75rem] flex-1 border-b border-black pb-0.5 leading-7 tabular-nums" x-text="Number({{ $m }}.amount_advance || 0).toLocaleString('en-PH', {minimumFractionDigits:2, maximumFractionDigits:2})"></span>
            </div>
            <div class="flex items-end gap-3 py-1.5">
                <span class="w-[10rem] shrink-0">Date Released:</span>
                <span class="min-h-[1.75rem] flex-1 border-b border-black pb-0.5 leading-7" x-text="{{ $m }}.date_released_fmt || ''"></span>
            </div>
            <div class="flex items-end gap-3 py-1.5">
                <span class="w-[13.5rem] shrink-0 leading-snug">Charge to Expense/Refundable Account:</span>
                <span class="min-h-[1.75rem] flex-1 border-b border-black pb-0.5 leading-7" x-text="{{ $m }}.charge_to_account || ''"></span>
            </div>
        </div>
        <div class="space-y-1">
            <div class="flex items-end gap-3 py-1.5">
                <span class="w-[13.5rem] shrink-0 leading-snug">Date Of Activity End:</span>
                <span class="min-h-[1.75rem] flex-1 border-b border-black pb-0.5 leading-7" x-text="{{ $m }}.activity_end_fmt || ''"></span>
            </div>
            <div class="flex items-end gap-3 py-1.5">
                <span class="w-[13.5rem] shrink-0 leading-snug">Deadline For The Liquidation Submission:</span>
                <span class="min-h-[1.75rem] flex-1 border-b border-black pb-0.5 leading-7" x-text="{{ $m }}.deadline_fmt || ''"></span>
            </div>
            <div class="flex items-end gap-3 py-1.5">
                <span class="w-[13.5rem] shrink-0 leading-snug">Date Submitted:</span>
                <span class="min-h-[1.75rem] flex-1 border-b border-black pb-0.5 leading-7" x-text="{{ $m }}.date_submitted_fmt || ''"></span>
            </div>
            <div class="flex items-end gap-3 py-1.5">
                <span class="w-[13.5rem] shrink-0 leading-snug">No. Of Days Lapsed:</span>
                <span class="min-h-[1.75rem] flex-1 border-b border-black pb-0.5 leading-7" x-text="{{ $m }}.days_lapsed !== '' && {{ $m }}.days_lapsed !== null && typeof {{ $m }}.days_lapsed !== 'undefined' ? {{ $m }}.days_lapsed : ''"></span>
            </div>
            <div class="flex items-end gap-3 py-1.5">
                <span class="w-[13.5rem] shrink-0 leading-snug">Other Income:</span>
                <span class="min-h-[1.75rem] flex-1 border-b border-black pb-0.5 leading-7 tabular-nums" x-text="Number({{ $m }}.other_income || 0) > 0 ? ('₱' + Number({{ $m }}.other_income).toLocaleString('en-PH', {minimumFractionDigits:2, maximumFractionDigits:2})) : ''"></span>
            </div>
        </div>
    </div>

    {{-- Expense Breakdown Table --}}
    <table class="mt-8 w-full border-collapse border border-black text-center">
        <thead>
            <tr>
                <th class="border border-black px-2 py-2 align-middle" rowspan="2">PARTICULAR / Breakdown For Cash Advances</th>
                <th class="border border-black px-2 py-2 align-middle" rowspan="2">AMOUNT</th>
                <th class="border border-black px-2 py-2 align-middle" colspan="2">ACTUAL EXPENSES Amount</th>
                <th class="border border-black px-2 py-2 align-middle" rowspan="2">Variance</th>
                <th class="border border-black px-2 py-2 align-middle" colspan="1">Supporting Documents</th>
            </tr>
            <tr>
                <th class="border border-black px-2 py-1.5">Amount</th>
                <th class="border border-black px-2 py-1.5">Total Amount</th>
                <th class="border border-black px-2 py-1.5">REF.No.</th>
            </tr>
        </thead>
        <tbody>
            <template x-for="(row, rIdx) in ({{ $m }}.items || [])" :key="'lr-prev-' + rIdx">
                <tr>
                    <td class="h-9 border border-black px-2 text-left align-middle" x-text="row.particulars || ''"></td>
                    <td class="h-9 border border-black px-2 text-right align-middle tabular-nums" x-text="row.amount !== '' && row.amount !== null ? ('₱' + Number(row.amount || 0).toLocaleString('en-PH', {minimumFractionDigits:2, maximumFractionDigits:2})) : ''"></td>
                    <td class="h-9 border border-black px-2 text-right align-middle tabular-nums" x-text="row.actual_amount !== '' && row.actual_amount !== null ? ('₱' + Number(row.actual_amount || 0).toLocaleString('en-PH', {minimumFractionDigits:2, maximumFractionDigits:2})) : ''"></td>
                    <td class="h-9 border border-black px-2 text-right align-middle tabular-nums" x-text="row.actual_total !== '' && row.actual_total !== null ? ('₱' + Number(row.actual_total || 0).toLocaleString('en-PH', {minimumFractionDigits:2, maximumFractionDigits:2})) : ''"></td>
                    <td class="h-9 border border-black px-2 text-right align-middle tabular-nums" x-text="'₱' + Number(row.variance || 0).toLocaleString('en-PH', {minimumFractionDigits:2, maximumFractionDigits:2})"></td>
                    <td class="h-9 border border-black px-2 text-center align-middle" x-text="row.ref_no || ''"></td>
                </tr>
            </template>
            <template x-if="!({{ $m }}.items || []).length">
                <tr>
                    <td class="h-9 border border-black px-2 text-center text-slate-400" colspan="6">No items entered yet.</td>
                </tr>
            </template>
        </tbody>
        <tfoot>
            <tr class="font-semibold">
                <td class="border border-black px-2 py-2 text-left">Total Cash Advance</td>
                <td class="border border-black px-2 py-2 text-right tabular-nums" x-text="'₱' + Number({{ $m }}.amount_advance || 0).toLocaleString('en-PH', {minimumFractionDigits:2, maximumFractionDigits:2})"></td>
                <td class="border border-black px-2 py-2 text-left">Total Actual Expense</td>
                <td class="border border-black px-2 py-2 text-right tabular-nums" x-text="'₱' + Number({{ $m }}.total_actual || 0).toLocaleString('en-PH', {minimumFractionDigits:2, maximumFractionDigits:2})"></td>
                <td class="border border-black" colspan="2"></td>
            </tr>
        </tfoot>
    </table>

    {{-- Note / Summary --}}
    <div class="mt-6 space-y-2.5">
        <div class="font-semibold">Note:</div>
        <div class="flex items-baseline gap-3">
            <span class="w-44 shrink-0">Amount Advanced:</span>
            <span class="font-medium tabular-nums" x-text="'₱' + Number({{ $m }}.amount_advance || 0).toLocaleString('en-PH', {minimumFractionDigits:2, maximumFractionDigits:2})"></span>
        </div>
        <div class="flex items-baseline gap-3">
            <span class="w-44 shrink-0">Total Actual Expense:</span>
            <span class="font-medium tabular-nums" x-text="'₱' + Number({{ $m }}.total_actual || 0).toLocaleString('en-PH', {minimumFractionDigits:2, maximumFractionDigits:2})"></span>
        </div>
        <div class="flex flex-wrap items-end gap-x-10 gap-y-3">
            <div class="flex min-w-[16rem] items-baseline gap-3">
                <span class="w-44 shrink-0">Balance:</span>
                <span class="font-semibold tabular-nums" x-text="'₱' + Number({{ $m }}.balance || 0).toLocaleString('en-PH', {minimumFractionDigits:2, maximumFractionDigits:2})"></span>
            </div>
            <div class="flex min-w-[18rem] flex-1 items-end gap-3">
                <span class="shrink-0 font-medium">Cash Returned Under OR#:</span>
                <span class="min-h-[1.75rem] min-w-[8rem] max-w-xs flex-1 border-b border-black pb-0.5 leading-7 tabular-nums" x-text="{{ $m }}.cash_returned_or_no || ''"></span>
            </div>
        </div>
    </div>

    {{-- Signatories --}}
    <div class="mt-14 space-y-10">
        <div class="max-w-xl">
            <div class="flex items-start justify-between gap-8">
                <div class="font-semibold">Submitted By:</div>
                <div class="min-w-[8.5rem] text-right text-xs">
                    <div class="font-semibold">Date</div>
                    <div class="mt-1 min-h-[1.5rem] border-b border-black pb-0.5" x-text="{{ $m }}.date_submitted_fmt || ''"></div>
                </div>
            </div>
            <div class="relative mt-5 w-full">
                <span class="signature-name-stack relative block w-full border-b border-black pb-0.5 text-center">
                    <template x-if="{{ $m }}.submitted_signature">
                        <img
                            :src="{{ $m }}.submitted_signature"
                            alt=""
                            class="pointer-events-none absolute left-1/2 top-1/2 z-[10] max-h-[40px] w-auto max-w-[92%] -translate-x-1/2 -translate-y-1/2 object-contain"
                        >
                    </template>
                    <span class="relative z-[1] inline-block min-h-[1.5rem] text-xs font-medium" x-text="{{ $m }}.submitted_by_name || {{ $m }}.employee_name || ''"></span>
                </span>
            </div>
            <div class="mt-1 text-[11px] italic">(Name of employee)</div>
        </div>

        <div class="max-w-xl">
            <div class="flex items-start justify-between gap-8">
                <div class="font-semibold">Checked By:</div>
                <div class="min-w-[8.5rem] text-right text-xs">
                    <div class="font-semibold">Date</div>
                    <div class="mt-1 min-h-[1.5rem] border-b border-black pb-0.5"></div>
                </div>
            </div>
            <div class="mt-6 border-b border-black pb-0.5"></div>
            <div class="mt-1 text-[11px] italic">(Accountant)</div>
        </div>

        <div class="max-w-xl">
            <div class="flex items-start justify-between gap-8">
                <div class="font-semibold">Indorsed By:</div>
                <div class="min-w-[8.5rem] text-right text-xs">
                    <div class="font-semibold">Date</div>
                    <div class="mt-1 min-h-[1.5rem] border-b border-black pb-0.5"></div>
                </div>
            </div>
            <div class="mt-6 border-b border-black pb-0.5"></div>
            <div class="mt-1 text-[11px] italic">(Supervisor)</div>
        </div>

        <div class="max-w-xl">
            <div class="font-semibold">Recommending Approval:</div>
            <div class="mt-6 border-b border-black pb-0.5"></div>
            <div class="mt-1 text-[11px] italic">(Recommending Approval)</div>
        </div>
    </div>
</div>
