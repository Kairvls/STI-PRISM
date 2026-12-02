@php
    $hasAvailFilters = filled($availQuery ?? '') || filled($availRoom ?? '');
@endphp

<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white">
    {{-- Compact Filter Toolbar (matching Borrowing Records & Borrowers List) --}}
    <div class="border-b border-slate-200 bg-white px-4 py-2.5">
        <form method="GET" action="{{ route('admin.borrowing.index') }}" class="flex flex-wrap items-center gap-2 lg:flex-nowrap">
            <input type="hidden" name="view" value="available">

            <div class="relative min-w-[200px] flex-1">
                <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400"></i>
                <input
                    type="search"
                    name="avail_q"
                    value="{{ $availQuery ?? '' }}"
                    placeholder="Search equipment, asset tag, serial, brand, or room…"
                    class="h-9 w-full rounded-lg border border-slate-200 bg-slate-50/70 pl-9 pr-3 text-xs text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-slate-400 focus:bg-white focus:ring-2 focus:ring-slate-100"
                >
            </div>

            <div class="relative w-full sm:w-52 lg:shrink-0">
                <i data-lucide="map-pin" class="pointer-events-none absolute left-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400"></i>
                <select
                    name="avail_room"
                    aria-label="Filter by location"
                    onchange="this.form.submit()"
                    class="h-9 w-full appearance-none rounded-lg border border-slate-200 bg-white pl-8 pr-8 text-xs font-medium text-slate-700 outline-none transition focus:border-slate-400 focus:ring-2 focus:ring-slate-100"
                >
                    <option value="">All locations</option>
                    @foreach (($availableRooms ?? collect()) as $roomName)
                        <option value="{{ $roomName }}" @selected(($availRoom ?? '') === $roomName)>
                            {{ $roomName }}
                        </option>
                    @endforeach
                </select>
                <i data-lucide="chevron-down" class="pointer-events-none absolute right-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400"></i>
            </div>

            @if ($hasAvailFilters)
                <a
                    href="{{ route('admin.borrowing.index', ['view' => 'available']) }}"
                    class="inline-flex h-9 shrink-0 items-center gap-1 rounded-lg border border-slate-200 bg-white px-3 text-xs font-medium text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
                >
                    <i data-lucide="x" class="h-3.5 w-3.5"></i>
                    <span>Clear</span>
                </a>
            @endif
        </form>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-left">
            <thead class="border-b border-slate-200 bg-slate-50/70">
                <tr class="text-[11px] font-semibold uppercase tracking-[0.06em] text-slate-500">
                    <th class="px-5 py-2.5">Equipment</th>
                    <th class="px-4 py-2.5">Classification</th>
                    <th class="px-4 py-2.5">Location</th>
                    <th class="px-4 py-2.5">Condition</th>
                    <th class="px-4 py-2.5">Available</th>
                    <th class="w-[156px] px-4 py-2.5 text-left">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse (($availableEquipment ?? collect()) as $item)
                    @php
                        $itemId = (int) ($item['id'] ?? 0);
                        $itemName = (string) ($item['name'] ?? 'Equipment');
                        $brandModel = trim(implode(' ', array_filter([
                            $item['brand'] ?? '',
                            $item['model'] ?? '',
                        ])));
                        $assetTag = trim((string) ($item['assetTag'] ?? ''));
                        $serial = trim((string) ($item['serial'] ?? ''));
                        $category = trim((string) ($item['category'] ?? ''));
                        $room = trim((string) ($item['room'] ?? ''));
                        $roomType = trim((string) ($item['roomType'] ?? ''));
                        $isStorage = strcasecmp($roomType, \App\Support\RoomCategories::STORAGE_TYPE) === 0;
                        $condition = trim((string) ($item['condition'] ?? 'Good')) ?: 'Good';
                        $isBulk = ($item['tracking'] ?? 'Individual') === 'Bulk' || (int) ($item['stock'] ?? 1) > 1;
                        $availableQty = (int) ($item['available'] ?? 1);
                        $stockQty = (int) ($item['stock'] ?? 1);
                        $pendingQty = (int) ($item['pending'] ?? 0);

                        $condLower = mb_strtolower($condition);
                        $condBadge = match (true) {
                            $condLower === 'good' => 'bg-emerald-50 text-emerald-700 ring-emerald-200/70',
                            str_contains($condLower, 'maintenance') => 'bg-amber-50 text-amber-800 ring-amber-200/70',
                            default => 'bg-slate-100 text-slate-700 ring-slate-200/70',
                        };
                        $condDot = match (true) {
                            $condLower === 'good' => 'bg-emerald-500',
                            str_contains($condLower, 'maintenance') => 'bg-amber-500',
                            default => 'bg-slate-400',
                        };

                        $drawerAssetPayload = [
                            'id' => $itemId,
                            'name' => $itemName,
                            'category_name' => $category !== '' ? $category : null,
                            'quantity' => $stockQty,
                            'tracking_mode' => (string) ($item['tracking'] ?? 'Individual'),
                            'condition' => $condition,
                            'inventory_status' => (string) ($item['inventoryStatus'] ?? 'Active'),
                            'asset_tag' => $assetTag !== '' ? $assetTag : null,
                            'serial_number' => $serial !== '' ? $serial : null,
                            'brand' => trim((string) ($item['brand'] ?? '')) ?: null,
                            'model' => trim((string) ($item['model'] ?? '')) ?: null,
                            'location' => trim((string) ($item['location'] ?? '')) ?: null,
                            'placement_zone' => trim((string) ($item['placementZone'] ?? '')) ?: null,
                            'purchase_date' => $item['purchaseDate'] ?? null,
                            'acquired_date' => $item['acquiredDate'] ?? null,
                            'warranty_expiration' => $item['warrantyExpiration'] ?? null,
                            'purchase_cost' => $item['purchaseCost'] ?? null,
                            'useful_life_years' => $item['usefulLifeYears'] ?? null,
                            'qr_code' => trim((string) ($item['qrCode'] ?? '')) ?: null,
                            'is_borrowable' => true,
                            'room_name' => $room !== '' ? $room : null,
                            'room_type' => $roomType !== '' ? $roomType : null,
                            'view_url' => url('/maintenance/equipment/view/' . $itemId),
                        ];
                    @endphp
                    <tr class="transition-colors hover:bg-slate-50/70">
                        <td class="px-5 py-3">
                            <div class="flex items-start gap-3">
                                <span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-slate-200/80 bg-slate-50 text-slate-500">
                                    <i data-lucide="box" class="h-4 w-4"></i>
                                </span>
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <p class="text-[15px] font-semibold text-slate-900">
                                            {{ $itemName }}@if ($brandModel !== '') <span class="font-normal text-slate-500">({{ $brandModel }})</span>@endif
                                        </p>
                                        @if ($isStorage)
                                            <span class="inline-flex items-center rounded-md bg-amber-50 px-1.5 py-0.5 text-[10px] font-semibold text-amber-800 ring-1 ring-amber-200/70">In storage</span>
                                        @else
                                            <span class="inline-flex items-center rounded-md bg-sky-50 px-1.5 py-0.5 text-[10px] font-semibold text-sky-700 ring-1 ring-sky-200/70">Deployed</span>
                                        @endif
                                    </div>
                                    <div class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs text-slate-500">
                                        @if ($assetTag !== '')
                                            <span class="font-mono text-[11px] font-medium text-slate-600">{{ $assetTag }}</span>
                                        @endif
                                        @if ($serial !== '')
                                            <span class="text-slate-300">&middot;</span>
                                            <span>SN {{ $serial }}</span>
                                        @endif
                                        @if ($isBulk)
                                            <span class="text-slate-300">&middot;</span>
                                            <span>Bulk lot</span>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-3 text-xs font-medium text-slate-700">
                            {{ $category !== '' ? $category : '—' }}
                        </td>
                        <td class="px-4 py-3 text-xs font-medium text-slate-700">
                            {{ $room !== '' ? $room : '—' }}
                        </td>
                        <td class="px-4 py-3">
                            <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 {{ $condBadge }}">
                                <span class="h-1.5 w-1.5 rounded-full {{ $condDot }}"></span>
                                {{ $condition }}
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-200/70">
                                    @if ($isBulk)
                                        {{ number_format($availableQty) }} of {{ number_format($stockQty) }} free
                                    @else
                                        Free to borrow
                                    @endif
                                </span>
                                @if ($pendingQty > 0)
                                    <span
                                        class="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-700 ring-1 ring-amber-200/70"
                                        title="Pending online borrow requests for this equipment"
                                    >
                                        {{ number_format($pendingQty) }} pending
                                    </span>
                                @endif
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-1.5">
                                <button
                                    type="button"
                                    onclick='openEquipmentModal(@json($drawerAssetPayload))'
                                    title="View equipment details"
                                    aria-label="View {{ $itemName }}"
                                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
                                >
                                    <i data-lucide="eye" class="h-4 w-4"></i>
                                </button>
                                <button
                                    type="button"
                                    onclick="openBorrowModal({{ $itemId }})"
                                    class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-blue-200 bg-blue-50/70 px-2.5 text-xs font-semibold text-[#0025cc] transition hover:bg-blue-100/70"
                                >
                                    <i data-lucide="plus" class="h-3.5 w-3.5"></i>
                                    <span>Borrow</span>
                                </button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-5 py-14 text-center">
                            <p class="text-sm font-semibold text-slate-700">
                                {{ $hasAvailFilters ? 'No matching equipment available to borrow' : 'No borrowable equipment currently free' }}
                            </p>
                            <p class="mt-1 text-xs text-slate-400">
                                {{ $hasAvailFilters ? 'Try clearing your search or location filter.' : 'All borrowable units are currently out on loan, assigned, or marked not borrowable.' }}
                            </p>
                            @if ($hasAvailFilters)
                                <a
                                    href="{{ route('admin.borrowing.index', ['view' => 'available']) }}"
                                    class="mt-4 inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                                >
                                    <i data-lucide="x" class="h-3.5 w-3.5"></i>
                                    <span>Clear filters</span>
                                </a>
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if (method_exists($availableEquipment, 'hasPages') && $availableEquipment->hasPages())
        <div class="flex flex-col gap-3 border-t border-slate-200 px-5 py-3.5 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-xs text-slate-500">
                Showing <span class="font-semibold text-slate-700">{{ $availableEquipment->firstItem() }}</span>
                to <span class="font-semibold text-slate-700">{{ $availableEquipment->lastItem() }}</span>
                of <span class="font-semibold text-slate-700">{{ $availableEquipment->total() }}</span> available items
            </p>
            <div>{{ $availableEquipment->links() }}</div>
        </div>
    @endif
</div>

@include('maintenance-personnel.equipment.partials.equipment-asset-drawer')

