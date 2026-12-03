{{--
    Unified system-wide status / condition pill using the canonical semantic palette
    (inline !important styles prevent theme overrides from washing out badge colors).
    @include('partials.status-pill', ['status' => $value])
--}}
@php
    $statusRaw = trim((string) ($status ?? ''));
    $statusText = \App\Support\ReportStatuses::label(
        \App\Support\ProcurementDraftLabel::status($statusRaw)
    );
    $statusKey = strtolower($statusRaw !== '' ? $statusRaw : $statusText);

    // Canonical semantic palette: [bg, fg, border, dot]
    $palette = match (true) {
        $statusKey === '' || str_contains($statusKey, 'draft') || str_contains($statusKey, 'preparation')
            || $statusKey === 'inactive' || $statusKey === 'expired' || $statusKey === 'closed / cancelled'
            || $statusKey === 'closed' || $statusKey === 'cancelled' || $statusKey === 'replaced'
            => ['#f1f5f9', '#475569', '#cbd5e1', '#64748b'], // Slate: Draft / Inactive / Closed / Cancelled
        $statusKey === 'pending disposal' || str_contains($statusKey, 'pending') || str_contains($statusKey, 'awaiting')
            || str_contains($statusKey, 'fair') || str_contains($statusKey, 'partial')
            || str_contains($statusKey, 'incomplete') || str_contains($statusKey, 'maintenance')
            || str_contains($statusKey, 'pickup') || $statusKey === 'in storage'
            => ['#fffbeb', '#b45309', '#fde68a', '#d97706'], // Amber: Pending / Awaiting / Maintenance / In Storage
        str_contains($statusKey, 'reject') || str_contains($statusKey, 'overdue') || str_contains($statusKey, 'revoked')
            || str_contains($statusKey, 'damage') || str_contains($statusKey, 'defect') || str_contains($statusKey, 'critical')
            || str_contains($statusKey, 'dispos') || str_contains($statusKey, 'lost') || str_contains($statusKey, 'fail')
            || str_contains($statusKey, 'denied') || $statusKey === 'urgent'
            => ['#fff1f2', '#be123c', '#fecdd3', '#e11d48'], // Rose: Rejected / Overdue / Damaged / Disposed / Urgent
        $statusKey === 'returned' || str_contains($statusKey, 'returned from borrow')
            => ['#ecfdf5', '#047857', '#a7f3d0', '#059669'], // Emerald: Borrowed item returned
        str_contains($statusKey, 'replacement')
            => ['#f5f3ff', '#6d28d9', '#ddd6fe', '#7c3aed'], // Violet: For Replacement
        str_contains($statusKey, 'revision') || str_contains($statusKey, 'return')
            => ['#fff7ed', '#c2410c', '#fed7aa', '#ea580c'], // Orange: Returned for revision
        $statusKey === 'reviewed'
            => ['#f3e8ff', '#7e22ce', '#d8b4fe', '#9333ea'], // Purple: Reviewed
        str_contains($statusKey, 'forward') || str_contains($statusKey, 'president')
            => ['#eef2ff', '#4338ca', '#c7d2fe', '#4f46e5'], // Indigo: Forwarded / With President
        str_contains($statusKey, 'review') || str_contains($statusKey, 'submitted')
            => ['#fffbeb', '#b45309', '#fde68a', '#d97706'], // Amber: Under review / Submitted
        str_contains($statusKey, 'borrow')
            => ['#f0f9ff', '#0369a1', '#bae6fd', '#0284c7'], // Sky: Borrowed
        str_contains($statusKey, 'process') || str_contains($statusKey, 'progress')
            || str_contains($statusKey, 'released') || str_contains($statusKey, 'receiving')
            || $statusKey === 'deployed'
            => ['#eff6ff', '#1d4ed8', '#bfdbfe', '#2563eb'], // Blue: In Progress / Released / Deployed
        str_contains($statusKey, 'resolv') || str_contains($statusKey, 'approv') || str_contains($statusKey, 'accept')
            || str_contains($statusKey, 'deliver') || str_contains($statusKey, 'complet') || str_contains($statusKey, 'receiv')
            || str_contains($statusKey, 'signed') || str_contains($statusKey, 'paid') || str_contains($statusKey, 'verif')
            || in_array($statusKey, ['good', 'excellent', 'active', 'working', 'available', 'non-urgent'], true)
            => ['#ecfdf5', '#047857', '#a7f3d0', '#059669'], // Emerald: Approved / Completed / Resolved / Active / Good
        default
            => ['#f1f5f9', '#475569', '#cbd5e1', '#64748b'], // Slate fallback
    };
@endphp
<span
    class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-0.5 text-[11px] font-bold"
    style="background:{{ $palette[0] }} !important;color:{{ $palette[1] }} !important;box-shadow:inset 0 0 0 1px {{ $palette[2] }} !important;"
>
    <span class="h-1.5 w-1.5 shrink-0 rounded-full" style="background:{{ $palette[3] }} !important;"></span>
    <span>{{ $statusText !== '' ? $statusText : '—' }}</span>
</span>
