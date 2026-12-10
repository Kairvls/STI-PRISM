<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $equipment->equipment_name }} · QR Asset History | PaAyo</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
    @php
        $fmtDate = static function ($value): string {
            if (! $value) return '—';
            try {
                return \Carbon\Carbon::parse($value)->format('M d, Y');
            } catch (\Throwable $e) {
                return (string) $value;
            }
        };
        $cost = is_numeric($equipment->equipment_purchase_cost ?? null)
            ? '₱'.number_format((float) $equipment->equipment_purchase_cost, 2)
            : '—';
    @endphp

    <div class="mx-auto max-w-4xl px-4 py-6 sm:px-6 sm:py-8">
        {{-- Header / Asset Profile --}}
        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-100 bg-slate-900 px-5 py-5 text-white">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="rounded-md bg-amber-400/20 px-2 py-0.5 font-mono text-xs font-semibold text-amber-300 ring-1 ring-amber-400/30">
                            {{ $equipment->equipment_asset_tag ?: $equipment->equipment_qr_code }}
                        </span>
                        <span class="rounded-md bg-white/10 px-2 py-0.5 text-xs font-medium text-slate-200">
                            {{ $equipment->equipment_category_name ?? 'Uncategorized' }}
                        </span>
                    </div>
                    <h1 class="mt-2 text-xl font-bold tracking-tight sm:text-2xl">{{ $equipment->equipment_name }}</h1>
                    <p class="mt-0.5 text-xs text-slate-300">
                        {{ trim(($equipment->equipment_brand_name ?? '').' '.($equipment->equipment_model ?? '')) ?: 'No brand/model recorded' }}
                        @if(!empty($equipment->equipment_serial_number))
                            · S/N: <span class="font-mono text-white">{{ $equipment->equipment_serial_number }}</span>
                        @endif
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <span class="rounded-full bg-emerald-500/20 px-3 py-1 text-xs font-semibold text-emerald-200 ring-1 ring-emerald-400/30">
                        {{ \App\Support\EquipmentConditions::label($equipment->equipment_condition_status ?? 'Good') }}
                    </span>
                    <span class="rounded-full bg-sky-500/20 px-3 py-1 text-xs font-semibold text-sky-200 ring-1 ring-sky-400/30">
                        {{ \App\Support\EquipmentInventoryStatuses::display($equipment->equipment_inventory_status ?? 'Active') }}
                    </span>
                    @auth
                        <a href="{{ url('/admin/operations/equipment/'.$equipment->equipment_id) }}"
                           class="rounded-lg bg-white px-3 py-1.5 text-xs font-semibold text-slate-900 transition hover:bg-slate-100">
                            Open in Admin
                        </a>
                    @endauth
                </div>
            </div>

            {{-- Asset Profile Grid --}}
            <dl class="grid grid-cols-2 gap-4 p-5 text-sm sm:grid-cols-4">
                <div>
                    <dt class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">QR Code</dt>
                    <dd class="mt-1 font-mono text-xs font-semibold text-slate-800">{{ $equipment->equipment_qr_code ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Current Location</dt>
                    <dd class="mt-1 font-medium text-slate-800">{{ $equipment->room_name ?? 'Unassigned' }}</dd>
                </div>
                <div>
                    <dt class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Purchase Date / Cost</dt>
                    <dd class="mt-1 font-medium text-slate-800">{{ $fmtDate($equipment->equipment_purchase_date ?? null) }} · {{ $cost }}</dd>
                </div>
                <div>
                    <dt class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Warranty Expiration</dt>
                    <dd class="mt-1 font-medium text-slate-800">{{ $fmtDate($equipment->equipment_warranty_expiration ?? null) }}</dd>
                </div>
            </dl>
        </div>

        {{-- 4 History Sections --}}
        <div class="mt-6 grid grid-cols-1 gap-5 md:grid-cols-2">
            {{-- Procurement Records --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h2 class="text-sm font-bold text-slate-900">Procurement Records</h2>
                    <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">{{ $procurementRecords->count() }}</span>
                </div>
                @if($procurementRecords->isEmpty())
                    <p class="mt-3 text-xs text-slate-400">No linked procurement records found.</p>
                @else
                    <ul class="mt-3 space-y-3">
                        @foreach($procurementRecords->take(8) as $ev)
                            <li class="rounded-xl border border-slate-100 bg-slate-50/70 p-3">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-xs font-semibold text-slate-900">{{ $ev['title'] ?? 'Procurement' }}</span>
                                    <span class="text-[11px] text-slate-400">{{ $ev['date_label'] ?? $fmtDate($ev['date'] ?? null) }}</span>
                                </div>
                                @if(!empty($ev['summary'] ?? $ev['description'] ?? null))
                                    <p class="mt-1 text-xs text-slate-600">{{ $ev['summary'] ?? $ev['description'] }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- Maintenance Records --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h2 class="text-sm font-bold text-slate-900">Maintenance &amp; Repair Records</h2>
                    <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">{{ $maintenanceRecords->count() }}</span>
                </div>
                @if($maintenanceRecords->isEmpty())
                    <p class="mt-3 text-xs text-slate-400">No maintenance or damage reports recorded.</p>
                @else
                    <ul class="mt-3 space-y-3">
                        @foreach($maintenanceRecords->take(8) as $ev)
                            <li class="rounded-xl border border-slate-100 bg-slate-50/70 p-3">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-xs font-semibold text-slate-900">{{ $ev['title'] ?? 'Maintenance' }}</span>
                                    <span class="text-[11px] text-slate-400">{{ $ev['date_label'] ?? $fmtDate($ev['date'] ?? null) }}</span>
                                </div>
                                @if(!empty($ev['summary'] ?? $ev['description'] ?? null))
                                    <p class="mt-1 text-xs text-slate-600">{{ $ev['summary'] ?? $ev['description'] }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- Borrowing History --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h2 class="text-sm font-bold text-slate-900">Borrowing History</h2>
                    <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">{{ $borrowingHistory->count() }}</span>
                </div>
                @if($borrowingHistory->isEmpty())
                    <p class="mt-3 text-xs text-slate-400">No borrowing records for this asset yet.</p>
                @else
                    <ul class="mt-3 space-y-3">
                        @foreach($borrowingHistory->take(8) as $ev)
                            <li class="rounded-xl border border-slate-100 bg-slate-50/70 p-3">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-xs font-semibold text-slate-900">{{ $ev['title'] ?? 'Borrow' }}</span>
                                    <span class="text-[11px] text-slate-400">{{ $ev['date_label'] ?? $fmtDate($ev['date'] ?? null) }}</span>
                                </div>
                                @if(!empty($ev['summary'] ?? $ev['description'] ?? null))
                                    <p class="mt-1 text-xs text-slate-600">{{ $ev['summary'] ?? $ev['description'] }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- Location History --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h2 class="text-sm font-bold text-slate-900">Location &amp; Assignment History</h2>
                    <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">{{ $locationHistory->count() }}</span>
                </div>
                @if($locationHistory->isEmpty())
                    <p class="mt-3 text-xs text-slate-400">No room transfers or custodian changes recorded yet.</p>
                @else
                    <ul class="mt-3 space-y-3">
                        @foreach($locationHistory->take(8) as $ev)
                            <li class="rounded-xl border border-slate-100 bg-slate-50/70 p-3">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-xs font-semibold text-slate-900">{{ $ev['title'] ?? 'Location Change' }}</span>
                                    <span class="text-[11px] text-slate-400">{{ $ev['date_label'] ?? $fmtDate($ev['date'] ?? null) }}</span>
                                </div>
                                @if(!empty($ev['summary'] ?? $ev['description'] ?? null))
                                    <p class="mt-1 text-xs text-slate-600">{{ $ev['summary'] ?? $ev['description'] }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </div>
</body>
</html>
