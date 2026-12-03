@php
    $risStatusLabel = \App\Support\ProcurementStatus::forRis($ris);
    $risStatusStyle = \App\Support\ProcurementStatus::style($risStatusLabel);
    $wrapLabel = ! empty($wrap) || \App\Support\ProcurementStatus::wraps($risStatusLabel);
    $structuredBadge = \App\Support\ProcurementStatus::structured($risStatusLabel, 'ris');
@endphp

@if ($structuredBadge)
    @php
        $badgeAlignEnd = ($align ?? 'start') === 'end';
    @endphp
    <div class="inline-flex flex-col {{ $badgeAlignEnd ? 'items-end text-right' : 'items-start' }}">
        <span
            class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-0.5 text-[11px] font-bold"
            style="background:{{ $structuredBadge['bg'] }};color:{{ $structuredBadge['fg'] }};border-color:{{ $structuredBadge['border'] }};"
            data-tip="{{ $structuredBadge['pill'] }} — {{ $structuredBadge['sub'] }}"
        >
            <span class="h-1.5 w-1.5 shrink-0 rounded-full" style="background:{{ $structuredBadge['dot'] }};"></span>
            <span>{{ $structuredBadge['pill'] }}</span>
        </span>
        <div class="mt-1 text-[11px] font-medium leading-tight text-slate-600">{{ $structuredBadge['sub'] }}</div>
    </div>
@else
    <span
        class="max-w-full rounded-full px-2.5 py-1 text-xs font-semibold {{ $wrapLabel ? 'inline-block max-w-[9.5rem] whitespace-normal break-words text-left leading-snug' : 'inline-flex items-center whitespace-nowrap leading-4' }}"
        style="{{ $risStatusStyle }}"
        data-tip="{{ $risStatusLabel }}"
    >
        {{ $risStatusLabel }}
    </span>
@endif
