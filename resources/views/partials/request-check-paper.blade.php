@php
    $editable = $editable ?? false;
    $rfc = $rfc ?? null;
    $dateValue = old('request_check_date', $rfc?->request_check_date ?? ($editable && !$rfc ? now()->toDateString() : ''));
    $cashAdvancePayee = trim((string) ($cashAdvancePayee ?? ''));
    $payeeValue = old('request_check_payee', $rfc?->request_check_payee ?? '');
    if ($cashAdvancePayee !== '') {
        $payeeValue = $cashAdvancePayee;
    }
    $amountValue = old('request_check_amount_figures', $rfc?->request_check_amount_figures ?? '');
    $purposeValue = old('request_check_particulars_purpose', $rfc?->request_check_particulars_purpose ?? '');
    $requestedByValue = old(
        'request_check_requested_by',
        $rfc?->request_check_requested_by ?? ($editable ? (auth()->user()->user_full_name ?? '') : '')
    );
    $requestedBySignature = old(
        'request_check_requested_by_signature',
        $rfc?->request_check_requested_by_signature ?? ''
    );
    $signKey = $signKey ?? ($rfc?->request_check_id ? 'rfc-'.$rfc->request_check_id : 'rfc-create');
    $approvedBy = $rfc?->request_check_approved_by_signature ?? $rfc?->request_check_approved_by_admin ?? '';
    $paymentMethodCode = \App\Support\ProcurementPaymentPath::normalize(
        $fundingType ?? old('request_check_funding_type', $rfc?->request_check_funding_type ?? null)
    );
    $paymentMethodLabel = $paymentMethodCode ? \App\Support\ProcurementPaymentPath::label($paymentMethodCode) : '';
    $paymentMethodBadge = $paymentMethodCode ? \App\Support\ProcurementPaymentPath::badgeStyle($paymentMethodCode) : null;
    $printClass = $printClass ?? '';
    $printId = $printId ?? null;
@endphp

<div
    @if($printId) id="{{ $printId }}" @endif
    class="rfc-print-sheet mx-auto w-full max-w-[1095px] bg-white px-16 pb-5 pt-10 text-[15px] text-black shadow {{ $printClass }}"
>
    <div class="relative text-center">
        @if($paymentMethodLabel !== '')
            <span
                class="absolute left-0 top-0 inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11px] font-semibold"
                style="background:{{ $paymentMethodBadge['bg'] ?? '#eff6ff' }};border-color:{{ $paymentMethodBadge['border'] ?? '#bfdbfe' }};color:{{ $paymentMethodBadge['fg'] ?? '#1d4ed8' }};"
            >
                {{ $paymentMethodLabel }}
            </span>
        @endif
        <div class="text-2xl font-bold tracking-wide">STI COLLEGE- ORMOC, INC.</div>
        <div class="mt-1 text-xl font-bold italic tracking-wide">REQUEST FOR CHECK</div>
    </div>

    <div class="mt-8 flex justify-end">
        <div class="flex w-72 items-end gap-2">
            <span class="font-semibold">Date: @if($editable)<span class="text-red-500">*</span>@endif</span>
            @if($editable)
                <input type="date" name="request_check_date" value="{{ $dateValue }}" class="h-8 flex-1 border-0 border-b border-black bg-transparent px-1 outline-none">
            @else
                <span class="flex-1 border-b border-black px-1 pb-0.5">{{ $dateValue ? \Carbon\Carbon::parse($dateValue)->format('m/d/Y') : '' }}</span>
            @endif
        </div>
    </div>

    <div class="mt-10 space-y-8">
        <div class="flex items-end gap-3">
            <span class="w-24 shrink-0 font-semibold">Payee: @if($editable)<span class="text-red-500">*</span>@endif</span>
            @if($editable)
                <input type="text" name="request_check_payee" value="{{ $payeeValue }}" maxlength="{{ \App\Support\InputLimits::NAME }}" @if($cashAdvancePayee !== '') readonly title="Cash Advance is paid to the purchaser who made this request." @endif class="h-8 flex-1 border-0 border-b border-black bg-transparent px-1 outline-none">
            @else
                <span class="flex-1 border-b border-black px-1 pb-0.5">{{ $payeeValue }}</span>
            @endif
        </div>

        <div class="flex items-end gap-3">
            <span class="w-24 shrink-0 font-semibold">Amount: @if($editable)<span class="text-red-500">*</span>@endif</span>
            @if($editable)
                <div class="rfc-amount-line flex flex-1 items-end border-b border-black">
                    <input type="number" step="0.01" min="0" max="{{ \App\Support\InputLimits::COST }}" inputmode="decimal" data-money name="request_check_amount_figures" value="{{ $amountValue }}" readonly tabindex="-1" title="Amount comes from the selected ATP and cannot be edited." class="h-8 w-full flex-1 cursor-not-allowed border-0 bg-transparent px-1 outline-none">
                </div>
            @else
                <span class="flex-1 border-b border-black px-1 pb-0.5">
                    {{ $amountValue !== '' && $amountValue !== null ? '₱' . number_format((float) $amountValue, 2) : '' }}
                </span>
            @endif
        </div>

        <div>
            <div class="flex items-end gap-3">
                <span class="w-24 shrink-0 font-semibold">For: @if($editable)<span class="text-red-500">*</span>@endif</span>
                @if($editable)
                    <input type="text" name="request_check_particulars_purpose" value="{{ $purposeValue }}" maxlength="{{ \App\Support\InputLimits::PURPOSE }}" readonly tabindex="-1" title="For comes from the selected ATP and cannot be edited." class="h-8 flex-1 cursor-not-allowed border-0 border-b border-black bg-transparent px-1 outline-none">
                @else
                    <span class="flex-1 border-b border-black px-1 pb-0.5 min-h-[1.5rem]">{{ $purposeValue }}</span>
                @endif
            </div>
            <div class="mt-8 border-b border-black"></div>
        </div>
    </div>

    <div class="mt-12 grid grid-cols-2 gap-16">
        <div class="text-left">
            <div class="font-semibold">Requested by: @if($editable)<span class="text-red-500">*</span>@endif</div>
            @if($editable)
                <div class="relative mt-6 w-64">
                    <span class="signature-name-stack w-full">
                        <img
                            id="purSigOverlay-{{ $signKey }}"
                            alt=""
                            class="signature-image pointer-events-none absolute left-1/2 top-1/2 z-[10] max-h-[38px] w-auto max-w-[92%] -translate-x-1/2 -translate-y-1/2 object-contain object-center"
                            style="display:none;"
                        >
                        <input
                            type="text"
                            name="request_check_requested_by"
                            id="purSigName-{{ $signKey }}"
                            value="{{ $requestedByValue }}"
                            maxlength="255"
                            autocomplete="off"
                            class="relative z-[1] block w-full min-h-[1.5rem] border-0 border-b border-black bg-transparent pb-1 text-center text-sm outline-none"
                        >
                    </span>
                    <input
                        type="hidden"
                        name="request_check_requested_by_signature"
                        id="purSigImage-{{ $signKey }}"
                        value="{{ \App\Support\RisWorkflow::isDrawnSignature((string) $requestedBySignature) ? $requestedBySignature : '' }}"
                    >
                </div>
            @else
                {{-- Center name + signature on the underline (same as ATP / Approved by). --}}
                <div class="relative mt-6 flex w-64 min-h-[1.75rem] items-center justify-center border-b border-black pb-1 text-center">
                    @include('partials.drawn-signature', [
                        'value' => $requestedBySignature,
                        'printedName' => $requestedByValue,
                        'empty' => $requestedByValue,
                    ])
                </div>
            @endif
        </div>
        <div class="flex justify-end">
            <div class="w-64 text-left">
                <div class="font-semibold">Approved by:</div>
                <div
                    class="relative mt-6 flex w-full min-h-[1.75rem] items-center justify-center border-b border-black pb-1 text-center"
                    @if(!empty($accLiveSign)) id="accPaperSigTarget" @endif
                >
                    @if(!empty($accLiveSign) && !\App\Support\RisWorkflow::isDrawnSignature((string) ($approvedBy ?? '')))
                        <span class="signature-name-stack w-full">
                            <img
                                id="accPaperSigOverlay"
                                alt=""
                                class="signature-image pointer-events-none absolute left-1/2 top-1/2 z-[10] max-h-[38px] w-auto max-w-[92%] -translate-x-1/2 -translate-y-1/2 object-contain object-center"
                                style="display:none;"
                            >
                            <input
                                type="text"
                                id="accPaperSigPrintedName"
                                value="{{ \App\Support\AccountingSigner::currentUserName() ?: 'Accountant' }}"
                                maxlength="120"
                                autocomplete="off"
                                aria-label="Approved by printed name"
                                class="ris-signature-input relative z-[1] w-full border-0 bg-transparent px-1 text-center text-xs font-normal not-italic leading-5 text-slate-900 outline-none ring-0 focus:outline-none focus:ring-0"
                            >
                        </span>
                    @else
                        @include('partials.drawn-signature', [
                            'value' => $approvedBy,
                            'printedName' => \App\Support\AccountingSigner::forRfc($rfc ?? null),
                        ])
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    /* Screen: allow fullscreen modals to stretch height. Print: collapse to content. */
    .rfc-print-sheet .rfc-amount-line > * {
        width: 100% !important;
        flex: 1 1 0% !important;
    }

    .rfc-print-sheet .signature-name-stack {
        margin-left: auto;
        margin-right: auto;
    }

    @media print {
        .rfc-print-sheet {
            min-height: 0 !important;
            height: auto !important;
            box-shadow: none !important;
        }

        .rfc-print-sheet .signature-name-stack {
            margin-left: auto !important;
            margin-right: auto !important;
        }
    }
</style>
