@php
    $rawPath = $path ?? ($rfc->request_check_funding_type ?? ($atp->authority_purchase_payment_path ?? null));
    $normalizedPath = \App\Support\ProcurementPaymentPath::normalize(is_string($rawPath) ? $rawPath : null);
    $label = $normalizedPath ? \App\Support\ProcurementPaymentPath::label($normalizedPath) : null;
    $palette = $normalizedPath ? \App\Support\ProcurementPaymentPath::badgeStyle($normalizedPath) : null;
    $badgeStyle = $palette ? $palette['inline'] : 'background:#f1f5f9;color:#475569;border:1px solid #cbd5e1;';
    $sizeClass = ($size ?? 'md') === 'sm' ? 'px-1.5 py-0.5 text-[10px]' : 'px-2.5 py-0.5 text-xs';
@endphp

@if ($label)
    <span
        class="inline-flex items-center gap-1 rounded-full font-semibold whitespace-nowrap {{ $sizeClass }}"
        style="{{ $badgeStyle }}"
        title="Payment method: {{ $label }}"
    >
        {{ $label }}
    </span>
@endif
