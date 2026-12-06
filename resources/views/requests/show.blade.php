@extends($layout ?? 'layouts.purchaser-layout')

@section('title', 'Request '.$requestNo)
@section('page-title', 'Request '.$requestNo)
@section('page-subtitle', 'Documents under this Request No.')

@section('content')
@php
    $explorer = $explorer ?? null;
    $stageOrder = $stageOrder ?? \App\Support\RequestExplorer::STAGE_ORDER;
    $stageLabels = $stageLabels ?? \App\Support\RequestExplorer::STAGE_LABELS;
@endphp

<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="text-xs font-medium uppercase tracking-wide text-slate-400">Request No.</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-slate-950">{{ $requestNo }}</h1>
            @php
                $pathHint = is_array($explorer) ? ($explorer['payment_path'] ?? null) : null;
                $subtitle = match (true) {
                    \App\Support\ProcurementPaymentPath::requiresLiquidation($pathHint)
                        => 'Cash Advance: Canvass + RIS → ATP → Request for Check → Receiving Report → Liquidation Report.',
                    \App\Support\ProcurementPaymentPath::endsAtReceivingReport($pathHint)
                        => \App\Support\ProcurementPaymentPath::label($pathHint).': Canvass + RIS → ATP → Request for Check → Receiving Report.',
                    default
                        => 'Direct Payment / Cash Installment end at Receiving Report; Cash Advance ends at Liquidation Report.',
                };
            @endphp
            <p class="mt-1 text-sm text-slate-500">{{ $subtitle }}</p>
        </div>
        <a
            href="{{ url()->previous() !== url()->current() ? url()->previous() : url('/') }}"
            class="inline-flex h-9 items-center rounded-lg border border-gray-200 bg-white px-3 text-sm font-medium text-gray-700 transition hover:bg-gray-50"
        >Back</a>
    </div>

    @if(! $explorer)
        <div class="rounded-xl border border-amber-200 bg-amber-50 px-5 py-6 text-sm text-amber-900">
            No procurement documents were found for <strong class="tabular-nums">{{ $requestNo }}</strong>.
            Check the Request No. or open it from a form list that already shows this ticket.
        </div>
    @else
        @php
            $stages = $explorer['stages'] ?? [];
            $stageOrder = $explorer['stage_order']
                ?? \App\Support\RequestExplorer::visibleStageKeys($stages, $explorer['payment_path'] ?? null);
            $current = $explorer['current_stage'] ?? 'ris';
            $currentIndex = array_search($current, $stageOrder, true);
            if ($currentIndex === false) {
                $currentIndex = 0;
            }
        @endphp

        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-xs font-medium uppercase tracking-wide text-slate-400">Now at</p>
                    <p class="mt-1 text-lg font-semibold text-slate-950">{{ $stageLabels[$current] ?? strtoupper($current) }}</p>
                    @if(! empty($explorer['current_hint']))
                        <p class="mt-1 text-sm text-slate-500">{{ $explorer['current_hint'] }}</p>
                    @endif
                </div>
                <div class="text-right text-sm text-slate-500">
                    @if(! empty($explorer['payment_path_label']))
                        <p>Payment Method: <span class="font-medium text-slate-700">{{ $explorer['payment_path_label'] }}</span></p>
                    @endif
                    @if(! empty($explorer['funds']['label']))
                        <p class="mt-1">Funds: <span class="font-medium text-slate-700">{{ $explorer['funds']['label'] }}</span></p>
                    @endif
                </div>
            </div>

            <div class="mt-6 overflow-x-auto">
                <div class="flex min-w-[640px] items-start gap-0">
                    @foreach($stageOrder as $index => $key)
                        @php
                            $stage = $stages[$key] ?? null;
                            $exists = ! empty($stage['exists']);
                            $isCurrent = $key === $current;
                            $isPast = $index < $currentIndex;
                        @endphp
                        <div class="flex flex-1 flex-col items-center">
                            <div class="flex w-full items-center">
                                @if($index > 0)
                                    <div class="h-0.5 flex-1 {{ $isPast || $isCurrent ? 'bg-[#0025cc]' : 'bg-gray-200' }}"></div>
                                @else
                                    <div class="flex-1"></div>
                                @endif
                                <div
                                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-xs font-semibold
                                        {{ $isCurrent ? 'bg-[#0025cc] text-white ring-4 ring-blue-100' : ($exists ? 'bg-[#0025cc]/10 text-[#0025cc]' : 'bg-gray-100 text-gray-400') }}"
                                    title="{{ $stageLabels[$key] ?? strtoupper($key) }}"
                                >
                                    {{ strtoupper($key) }}
                                </div>
                                @if($index < count($stageOrder) - 1)
                                    <div class="h-0.5 flex-1 {{ $isPast ? 'bg-[#0025cc]' : 'bg-gray-200' }}"></div>
                                @else
                                    <div class="flex-1"></div>
                                @endif
                            </div>
                            <p class="mt-2 text-center text-[11px] font-medium {{ $isCurrent ? 'text-[#0025cc]' : 'text-slate-500' }}">
                                {{ $stageLabels[$key] ?? strtoupper($key) }}
                            </p>
                            @if($exists && ! empty($stage['label']))
                                @if(! empty($stage['view_url']))
                                    <a
                                        href="{{ $stage['view_url'] }}"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="mt-0.5 max-w-[9.5rem] break-all text-center text-xs font-semibold tabular-nums text-[#0025cc] hover:underline"
                                        title="Open {{ $stage['label'] }}"
                                    >{{ $stage['label'] }}</a>
                                @else
                                    <p class="mt-0.5 max-w-[9.5rem] break-all text-center text-xs font-semibold tabular-nums text-slate-800" title="{{ $stage['label'] }}">{{ $stage['label'] }}</p>
                                @endif
                            @else
                                <p class="mt-0.5 text-center text-xs text-slate-400">-</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
            <div class="border-b border-gray-100 px-5 py-4">
                <h2 class="text-base font-semibold text-slate-950">Documents in this request</h2>
                <p class="mt-0.5 text-xs text-slate-500">Open a form to view details in your portal.</p>
            </div>
            <ul class="divide-y divide-gray-100">
                @foreach($stageOrder as $key)
                    @php $stage = $stages[$key] ?? null; @endphp
                    <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-slate-900">{{ $stageLabels[$key] ?? strtoupper($key) }}</p>
                            @if(! empty($stage['exists']))
                                <p class="mt-0.5 text-sm text-slate-600">
                                    <span class="font-medium tabular-nums">{{ $stage['label'] }}</span>
                                    @if(! empty($stage['hint']))
                                        <span class="text-slate-400"> · {{ $stage['hint'] }}</span>
                                    @endif
                                </p>
                            @else
                                <p class="mt-0.5 text-sm text-slate-400">-</p>
                            @endif
                        </div>
                        @if(! empty($stage['exists']) && ! empty($stage['view_url']))
                            <a
                                href="{{ $stage['view_url'] }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex h-9 items-center rounded-lg bg-[#0025cc] px-3 text-xs font-semibold text-white transition hover:bg-[#001db3]"
                            >Open</a>
                        @elseif(! empty($stage['exists']))
                            <span class="text-xs text-slate-400">-</span>
                        @else
                            <span class="inline-flex h-9 items-center rounded-lg border border-dashed border-gray-200 px-3 text-xs text-gray-400">-</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>

        @php
            $prTracker = is_array($explorer['pr_tracker'] ?? null) ? $explorer['pr_tracker'] : null;
            $prLegs = is_array($prTracker['legs'] ?? null) ? $prTracker['legs'] : [];
            $prTotalLegs = (int) ($prTracker['total_legs'] ?? 0);
            $prDoneLegs = (int) ($prTracker['completed_legs'] ?? 0);
            $prPct = (int) ($prTracker['percent'] ?? 0);
            $prComplete = ! empty($prTracker['is_complete']);
            $prCounts = is_array($prTracker['counts'] ?? null) ? $prTracker['counts'] : [];
            $prPayBreakdown = is_array($prTracker['payment_breakdown'] ?? null) ? $prTracker['payment_breakdown'] : [];
        @endphp

        @if($prTotalLegs > 0)
            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <div class="border-b border-gray-100 px-5 py-4">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="text-base font-semibold text-slate-950">PR Completion Tracker</h2>
                                <span class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-[11px] font-bold {{ $prComplete ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-blue-200 bg-blue-50 text-[#0025cc]' }}">
                                    <span class="h-1.5 w-1.5 rounded-full {{ $prComplete ? 'bg-emerald-600' : 'bg-[#0025cc]' }}"></span>
                                    {{ $prTracker['overall_status'] ?? 'In Progress' }} · {{ $prDoneLegs }} of {{ $prTotalLegs }} {{ $prTotalLegs === 1 ? 'supplier leg' : 'supplier legs' }} completed ({{ $prPct }}%)
                                </span>
                            </div>
                            <p class="mt-1 text-xs text-slate-500">
                                Every supplier ATP under this PR is tracked independently by its payment method. This PR is marked <strong>Completed</strong> only once all {{ $prTotalLegs }} {{ $prTotalLegs === 1 ? 'leg finishes' : 'legs finish' }}.
                            </p>
                        </div>
                        @if($prPayBreakdown !== [])
                            <div class="flex flex-wrap items-center gap-1.5">
                                @foreach($prPayBreakdown as $payLabel => $payCount)
                                    <span class="inline-flex items-center rounded-full border border-slate-200 bg-slate-50 px-2.5 py-0.5 text-[11px] font-semibold text-slate-700">
                                        {{ $payLabel }}: {{ $payCount }}
                                    </span>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <div class="mt-3 h-2 w-full overflow-hidden rounded-full bg-slate-100">
                        <div
                            class="h-full rounded-full transition-all duration-300 {{ $prComplete ? 'bg-emerald-500' : 'bg-[#0025cc]' }}"
                            style="width: {{ $prPct }}%;"
                        ></div>
                    </div>

                    <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500">
                        <span>ATPs approved: <strong class="text-slate-800">{{ $prCounts['atps_approved'] ?? 0 }}/{{ $prTotalLegs }}</strong></span>
                        <span>RFCs released: <strong class="text-slate-800">{{ $prCounts['rfcs_released'] ?? 0 }}/{{ $prTotalLegs }}</strong></span>
                        <span>RRs verified: <strong class="text-slate-800">{{ $prCounts['rrs_completed'] ?? 0 }}/{{ $prTotalLegs }}</strong></span>
                        @if(($prCounts['back_orders_open'] ?? 0) > 0)
                            <span class="font-semibold text-amber-700">Open Back Orders: {{ $prCounts['back_orders_open'] }}</span>
                        @endif
                        @if(($prCounts['liquidations_required'] ?? 0) > 0)
                            <span>Cash Advance Liquidated: <strong class="text-slate-800">{{ $prCounts['liquidations_approved'] ?? 0 }}/{{ $prCounts['liquidations_required'] }}</strong></span>
                        @endif
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-100 text-left text-xs">
                        <thead class="bg-slate-50/80 text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-4 py-2.5">Supplier &amp; Payment</th>
                                <th class="px-3 py-2.5">ATP</th>
                                <th class="px-3 py-2.5">RFC / Funds</th>
                                <th class="px-3 py-2.5">Receiving Report</th>
                                <th class="px-3 py-2.5">Liquidation</th>
                                <th class="px-3 py-2.5">Status</th>
                                <th class="px-4 py-2.5">Next Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 bg-white">
                            @foreach($prLegs as $leg)
                                @php
                                    $legBadgeClass = match ($leg['leg_status'] ?? '') {
                                        'done' => 'border-emerald-200 bg-emerald-50 text-emerald-700',
                                        'waiting_back_order' => 'border-amber-200 bg-amber-50 text-amber-700',
                                        'waiting_liquidation' => 'border-indigo-200 bg-indigo-50 text-indigo-700',
                                        'waiting_rr', 'waiting_second_count' => 'border-sky-200 bg-sky-50 text-sky-700',
                                        default => 'border-slate-200 bg-slate-50 text-slate-700',
                                    };
                                @endphp
                                <tr class="hover:bg-slate-50/60">
                                    <td class="px-4 py-3">
                                        <p
                                            class="max-w-[180px] truncate font-semibold text-slate-900"
                                            title="{{ $leg['supplier_name'] }}"
                                            data-tip="{{ $leg['supplier_name'] }}"
                                            data-tip-place="above"
                                        >{{ $leg['supplier_name'] }}</p>
                                        <div class="mt-1">
                                            @include('partials.payment-method-badge', [
                                                'path' => $leg['payment_path'] ?? null,
                                                'size' => 'sm',
                                            ])
                                        </div>
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap">
                                        @if(! empty($leg['atp_url']))
                                            <a href="{{ $leg['atp_url'] }}" target="_blank" rel="noopener noreferrer" class="font-semibold tabular-nums text-[#0025cc] hover:underline">{{ $leg['atp_number'] }}</a>
                                        @else
                                            <span class="font-semibold tabular-nums text-slate-800">{{ $leg['atp_number'] }}</span>
                                        @endif
                                        <p class="mt-0.5 text-[11px] text-slate-500">{{ $leg['atp_status'] ?: '—' }}</p>
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap">
                                        @if(! empty($leg['rfc_id']))
                                            @if(! empty($leg['rfc_url']))
                                                <a href="{{ $leg['rfc_url'] }}" target="_blank" rel="noopener noreferrer" class="font-semibold tabular-nums text-[#0025cc] hover:underline">{{ $leg['rfc_number'] }}</a>
                                            @else
                                                <span class="font-semibold tabular-nums text-slate-800">{{ $leg['rfc_number'] }}</span>
                                            @endif
                                            @if(($leg['rfc_count'] ?? 1) > 1)
                                                <span class="text-[10px] text-slate-400">(+{{ $leg['rfc_count'] - 1 }})</span>
                                            @endif
                                            <p class="mt-0.5 text-[11px] {{ ! empty($leg['rfc_any_released']) ? 'font-medium text-emerald-700' : 'text-slate-500' }}">
                                                {{ ! empty($leg['rfc_any_released']) ? 'Funds released' : 'Pending release' }}
                                            </p>
                                        @else
                                            <span class="text-slate-400">Not created</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap">
                                        @if(! empty($leg['rr_id']))
                                            @if(! empty($leg['rr_url']))
                                                <a href="{{ $leg['rr_url'] }}" target="_blank" rel="noopener noreferrer" class="font-semibold tabular-nums text-[#0025cc] hover:underline">{{ $leg['rr_number'] }}</a>
                                            @else
                                                <span class="font-semibold tabular-nums text-slate-800">{{ $leg['rr_number'] }}</span>
                                            @endif
                                            <p class="mt-0.5 text-[11px] {{ ($leg['open_back_orders'] ?? 0) > 0 ? 'font-semibold text-amber-700' : (! empty($leg['rr_completed']) ? 'font-medium text-emerald-700' : 'text-slate-500') }}">
                                                {{ $leg['rr_status'] ?: '—' }}
                                                @if(($leg['open_back_orders'] ?? 0) > 0)
                                                    · {{ $leg['open_back_orders'] }} BO
                                                @endif
                                            </p>
                                        @else
                                            <span class="text-slate-400">Not created</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap">
                                        @if(empty($leg['requires_liquidation']))
                                            <span class="text-slate-400">N/A</span>
                                        @elseif(! empty($leg['liq_id']))
                                            @if(! empty($leg['liq_url']))
                                                <a href="{{ $leg['liq_url'] }}" target="_blank" rel="noopener noreferrer" class="font-semibold tabular-nums text-[#0025cc] hover:underline">{{ $leg['liq_number'] }}</a>
                                            @else
                                                <span class="font-semibold tabular-nums text-slate-800">{{ $leg['liq_number'] }}</span>
                                            @endif
                                            <p class="mt-0.5 text-[11px] {{ ! empty($leg['liq_approved']) ? 'font-medium text-emerald-700' : 'text-slate-500' }}">
                                                {{ $leg['liq_status'] ?: '—' }}
                                            </p>
                                        @else
                                            <span class="font-medium text-indigo-600">Required</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap">
                                        <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-semibold {{ $legBadgeClass }}">
                                            {{ $leg['leg_badge'] }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3">
                                        <p class="font-medium text-slate-800">{{ $leg['next_action'] }}</p>
                                        @if(! empty($leg['next_owner']))
                                            <p class="text-[11px] text-slate-400">{{ $leg['next_owner'] }}</p>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @elseif(! empty($explorer['atp_siblings']))
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="text-base font-semibold text-slate-950">Other ATPs on this RIS</h2>
                <p class="mt-0.5 text-xs text-slate-500">Multi-supplier RIS creates one ATP per supplier.</p>
                <ul class="mt-4 space-y-2">
                    @foreach($explorer['atp_siblings'] as $sibling)
                        <li class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-gray-100 px-3 py-2.5 text-sm">
                            <div>
                                <span class="font-medium text-slate-800">{{ $sibling['label'] }}</span>
                                @if(! empty($sibling['hint']))
                                    <span class="text-slate-400"> · {{ $sibling['hint'] }}</span>
                                @endif
                            </div>
                            @if(! empty($sibling['view_url']))
                                <a
                                    href="{{ $sibling['view_url'] }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="font-medium text-[#0025cc] hover:underline"
                                >Open</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    @endif
</div>
@endsection
