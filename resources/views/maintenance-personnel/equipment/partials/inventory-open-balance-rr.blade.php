@php
    $rrKey = (string) $report['receiving_report_id'];
    $rrTotals = $report['totals'];
    $rrPending = (int) ($rrTotals['pending_stock'] ?? 0);
    $rrBackorder = (int) ($rrTotals['backorder'] ?? 0);
    $rrLineCount = count($report['lines']);
    $rrPaperwork = implode(' · ', array_filter([
        $report['atp_number'] ?? null,
        !empty($report['dr_no']) ? 'DR '.$report['dr_no'] : null,
        !empty($report['invoice_no']) ? 'Invoice '.$report['invoice_no'] : null,
    ]));
    $rrDate = null;
    if (!empty($report['date'])) {
        try {
            $rrDate = \Illuminate\Support\Carbon::parse($report['date'])->format('M j, Y');
        } catch (\Throwable $e) {
            $rrDate = null;
        }
    }
@endphp
<div class="bg-white">
    <button
        type="button"
        class="grid w-full grid-cols-[minmax(0,1fr)_3.5rem_3.5rem_4.5rem] items-center gap-3 px-6 py-3.5 text-left transition hover:bg-slate-50/90"
        :aria-expanded="openRr['{{ $rrKey }}'] ? 'true' : 'false'"
        @click="toggleRr('{{ $rrKey }}')"
    >
        <span class="flex min-w-0 items-center gap-3">
            <span class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-md text-slate-400 transition-transform" :class="openRr['{{ $rrKey }}'] ? 'rotate-90 text-slate-700' : ''">
                <i data-lucide="chevron-right" class="h-4 w-4"></i>
            </span>
            <span class="min-w-0 flex-1">
                <span class="flex flex-wrap items-center gap-2">
                    <span class="text-sm font-semibold text-slate-900">{{ $report['rr_number'] }}</span>
                    @if ($rrPending <= 0)
                        <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-700">In inventory</span>
                    @endif
                    @if ($rrBackorder > 0)
                        <span
                            class="rounded-full bg-rose-50 px-2 py-0.5 text-[10px] font-medium text-rose-700 ring-1 ring-rose-200/70"
                            title="Ordered {{ (int) ($rrTotals['ordered'] ?? 0) }} · Received {{ (int) ($rrTotals['received'] ?? 0) }} · {{ $rrBackorder }} on back order"
                        >
                            {{ $rrBackorder }} back order
                        </span>
                    @endif
                    @if (!empty($report['has_replacement']))
                        <span
                            class="rounded-full bg-violet-50 px-2 py-0.5 text-[10px] font-medium text-violet-700 ring-1 ring-violet-200/70"
                            @if (!empty($report['replaces_label'])) title="Replaces {{ $report['replaces_label'] }}" @endif
                        >
                            Replacement
                        </span>
                    @endif
                </span>
                @php
                    $rrMetaParts = array_filter([
                        $report['supplier_name'] ?: null,
                        $rrDate,
                        $rrLineCount.' '.($rrLineCount === 1 ? 'item' : 'items'),
                        ((float) ($report['amount'] ?? 0) > 0) ? '₱'.number_format((float) $report['amount'], 2) : null,
                        $rrPaperwork !== '' ? $rrPaperwork : null,
                    ]);
                @endphp
                <span class="mt-0.5 block truncate text-xs text-slate-500">
                    {{ implode(' · ', $rrMetaParts) }}
                </span>
            </span>
        </span>
        <span class="text-right text-sm tabular-nums text-slate-600">{{ (int) $rrTotals['received'] }}</span>
        <span class="text-right text-sm tabular-nums text-slate-500">{{ (int) $rrTotals['stocked'] }}</span>
        <span class="justify-self-end text-right text-xs font-semibold tabular-nums {{ $rrPending > 0 ? 'inline-flex min-w-[2rem] justify-center rounded-full bg-amber-50 px-2 py-0.5 text-amber-800 ring-1 ring-amber-200/80' : 'text-slate-400' }}">{{ $rrPending }}</span>
    </button>

    <div
        x-show="openRr['{{ $rrKey }}']"
        x-cloak
        class="border-t border-slate-100 bg-slate-50/70"
    >
        @foreach (collect($report['lines'])->sortByDesc(fn ($l) => (int) ($l['pending_stock'] ?? 0))->values() as $line)
            @php
                $lineId = (int) $line['receiving_report_item_id'];
                $pending = (int) $line['pending_stock'];
                $stocked = (int) ($line['stocked'] ?? 0);
                $lineBackorder = (int) ($line['backorder'] ?? max(0, (int) ($line['ordered'] ?? 0) - (int) ($line['received'] ?? 0)));
                $units = $line['units'] ?? [];
                $isLastLine = $loop->last;
                $lineCost = implode(' · ', array_filter([
                    !empty($line['unit']) ? (int) $line['received'].' '.$line['unit'] : null,
                    $line['unit_cost'] !== null ? '₱'.number_format((float) $line['unit_cost'], 2).' each' : null,
                    $line['amount'] !== null && (int) $line['received'] > 1 ? '₱'.number_format((float) $line['amount'], 2).' total' : null,
                ]));
            @endphp
            <div class="relative border-b border-slate-200/70 last:border-b-0">
                <span class="pointer-events-none absolute left-[2.1rem] top-0 bottom-0 w-4" aria-hidden="true">
                    <span class="absolute left-0 w-px bg-slate-200 {{ $isLastLine ? 'top-0 h-1/2' : 'inset-y-0' }}"></span>
                    <span class="absolute left-0 top-1/2 h-px w-full -translate-y-px bg-slate-200"></span>
                </span>

                <div class="flex flex-wrap items-center justify-between gap-3 py-3 pl-14 pr-6">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="truncate text-sm font-medium text-slate-900">{{ $line['article'] }}</p>
                            @if ($lineBackorder > 0)
                                <span
                                    class="rounded-full bg-rose-50 px-2 py-0.5 text-[10px] font-medium text-rose-700 ring-1 ring-rose-200/70"
                                    title="Ordered {{ (int) ($line['ordered'] ?? 0) }}, received {{ (int) ($line['received'] ?? 0) }} — {{ $lineBackorder }} still on back order"
                                >
                                    {{ $lineBackorder }} back order
                                </span>
                            @endif
                            @if (!empty($line['is_replacement']))
                                <span class="rounded-full bg-violet-50 px-2 py-0.5 text-[10px] font-medium text-violet-700 ring-1 ring-violet-200/70">Replacement</span>
                            @endif
                        </div>
                        @if (!empty($line['is_replacement']) && !empty($line['replaces_label']))
                            <p class="mt-0.5 truncate text-xs text-violet-700">Replaces {{ $line['replaces_label'] }}</p>
                        @endif
                        <div class="mt-0.5 flex flex-wrap items-center gap-x-2.5 gap-y-0.5 text-xs text-slate-500">
                            @if ($lineCost !== '')
                                <span>{{ $lineCost }}</span>
                            @endif
                            @if ($stocked > 0)
                                <span class="text-slate-300">·</span>
                                <span>{{ (int) $line['in_storage'] }} in storage · {{ (int) $line['deployed'] }} deployed{{ (int) $line['disposed'] > 0 ? ' · '.(int) $line['disposed'].' disposed' : '' }}</span>
                            @endif
                            @if (!empty($units))
                                <span class="text-slate-300">·</span>
                                <button type="button" class="font-medium text-[#0025cc] hover:underline" @click="toggleLine('{{ $lineId }}')">
                                    <span x-text="openLine['{{ $lineId }}'] ? 'Hide records' : 'View {{ count($units) }} {{ \Illuminate\Support\Str::plural('record', count($units)) }}'"></span>
                                </button>
                            @endif
                        </div>
                    </div>

                    <div class="flex shrink-0 items-center gap-3">
                        @if ($pending > 0)
                            <button
                                type="button"
                                class="inline-flex h-8 items-center gap-1.5 rounded-lg bg-[#0025cc] px-3 text-xs font-semibold text-white shadow-sm transition hover:bg-[#001db3]"
                                onclick="openAddEquipmentModal({{ $lineId }})"
                            >
                                <i data-lucide="plus" class="h-3.5 w-3.5"></i>
                                Add {{ $pending }} to inventory
                            </button>
                        @else
                            <span class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-medium text-emerald-700">Stocked</span>
                        @endif
                    </div>
                </div>

                @if (!empty($units))
                    <ul x-show="openLine['{{ $lineId }}']" x-cloak class="mb-2.5 ml-14 mr-5 divide-y divide-slate-100 overflow-hidden rounded-xl bg-white ring-1 ring-slate-200/80">
                        @foreach ($units as $unit)
                            @php
                                $placementClass = match ($unit['placement']) {
                                    'deployed' => 'bg-[#0025cc]/5 text-[#0025cc]',
                                    'disposed' => 'bg-rose-50 text-rose-700',
                                    'unplaced' => 'bg-amber-50 text-amber-700',
                                    default => 'bg-slate-100 text-slate-600',
                                };
                                $isBulk = ($unit['tracking'] ?? 'Individual') === 'Bulk';
                                $unitUniqueness = trim((string) ($unit['uniqueness'] ?? '')) ?: 'No asset tag / serial';
                            @endphp
                            <li>
                                <a href="{{ \App\Support\EquipmentViewReturn::viewUrl((int) $unit['equipment_id']) }}" class="flex items-center justify-between gap-3 px-3.5 py-2.5 transition hover:bg-slate-50">
                                    <span class="min-w-0">
                                        <span class="block truncate text-[13px] font-medium text-slate-900">
                                            {{ $unit['name'] }}
                                            @if ($isBulk && (int) $unit['quantity'] > 1)
                                                <span class="font-normal text-slate-500">× {{ (int) $unit['quantity'] }}</span>
                                            @endif
                                        </span>
                                        <span class="group/uniqueness relative mt-0.5 block min-w-0">
                                            <span class="block truncate font-mono text-[12px] font-medium text-slate-700" title="{{ $unitUniqueness }}">{{ $unitUniqueness }}</span>
                                        </span>
                                        @if (!empty($unit['condition']))
                                            <span class="mt-0.5 block truncate text-[11px] text-slate-600">{{ $unit['condition'] }}</span>
                                        @endif
                                    </span>
                                    <span class="flex shrink-0 items-center gap-2">
                                        <span class="hidden max-w-[10rem] truncate text-[11px] text-slate-600 sm:inline">{{ $unit['room_name'] ?: 'No room' }}</span>
                                        <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold capitalize {{ $placementClass }}">{{ $unit['placement'] }}</span>
                                        <i data-lucide="chevron-right" class="h-3.5 w-3.5 text-slate-300"></i>
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endforeach
    </div>
</div>
