@php
    $badgeLabel = \App\Support\ProcurementStatus::label($status ?? '', $doc ?? null, [
        'submitted' => $submitted ?? null,
        'revision' => $revision ?? null,
        'overdue' => ! empty($overdue),
    ]);
    $badge = \App\Support\ProcurementStatus::structured($badgeLabel, $doc ?? null);
    $badgeAlignEnd = ($align ?? 'start') === 'end';
    $badgeTip = $badge['sub'] !== '' ? ($badge['pill'].' — '.$badge['sub']) : $badge['pill'];
@endphp
<div class="inline-flex flex-col {{ $badgeAlignEnd ? 'items-end text-right' : 'items-start' }}">
    <span
        class="acc-status-badge inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-0.5 text-[11px] font-bold leading-4"
        style="background:{{ $badge['bg'] }} !important;color:{{ $badge['fg'] }} !important;box-shadow:inset 0 0 0 1px {{ $badge['border'] }} !important;"
        data-tip="{{ $badgeTip }}"
    >
        <span class="h-1.5 w-1.5 shrink-0 rounded-full" style="background:{{ $badge['dot'] }} !important;"></span>
        <span>{{ $badge['pill'] }}</span>
    </span>
    @if ($badge['sub'] !== '')
        <div class="mt-1 whitespace-nowrap text-[11px] font-medium leading-tight text-slate-600">{{ $badge['sub'] }}</div>
    @endif
</div>
