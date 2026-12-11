@extends ("layouts.maintenance-layout")

@section ("title", "QR Code Tools")

@section ("content")
    @php
        $eqImageUrl = function ($path) {
            if (!filled($path)) {
                return '';
            }

            if (
                str_starts_with($path, 'http://')
                || str_starts_with($path, 'https://')
                || str_starts_with($path, '/storage/')
            ) {
                return $path;
            }

            return asset('storage/'.$path);
        };
    @endphp

    <div class="space-y-6">
        {{-- QR TOOLS DASHBOARD --}}
        <div class="mb-6 mt-6">
        </div>

        {{-- ========================================================= --}}
        {{-- EQUIPMENT QR CODE LIST --}}
        {{-- ========================================================= --}}

        <section
            class="overflow-hidden rounded-2xl border border-slate-200 bg-white"
            x-data="qrBatchPrint()"
        >

            {{-- ===================================================== --}}
            {{-- HEADER --}}
            {{-- ===================================================== --}}

            <div
                class="flex flex-col gap-4 border-b border-slate-200 px-5 py-4
                    sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="flex items-center gap-3">

                    {{-- HEADER ICON --}}
                    <div
                        class="flex h-9 w-9 shrink-0 items-center justify-center
                            rounded-lg bg-slate-100 text-slate-600"
                    >
                        <i data-lucide="qr-code" class="h-4 w-4"></i>
                    </div>


                    {{-- HEADER TEXT --}}
                    <div>

                        <h2 class="text-sm font-semibold text-slate-900">
                            {{ ($tab ?? 'equipment') === 'sets' ? 'Computer set QR codes' : 'Equipment QR Codes' }}
                        </h2>

                        <p class="mt-0.5 text-xs text-slate-400">
                            {{ ($tab ?? 'equipment') === 'sets'
                                ? 'One set label opens the members list; each unit keeps its own equipment QR'
                                : 'Select multiple rows to print different QR labels on one A4 sheet' }}
                        </p>

                    </div>

                </div>


                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        x-show="selected.length > 0"
                        x-cloak
                        @click="printSelected()"
                        class="inline-flex items-center gap-2 rounded-lg bg-[#0025cc] px-3 py-2 text-xs font-medium text-white transition hover:bg-[#001fad]"
                    >
                        <i data-lucide="printer" class="h-3.5 w-3.5"></i>
                        Print
                        <span x-text="selected.length"></span>
                        selected
                    </button>

                    {{-- TOTAL COUNT --}}
                    <div
                        class="inline-flex w-fit items-center gap-2
                            rounded-lg border border-slate-200
                            bg-slate-50 px-3 py-2
                            text-xs font-medium text-slate-500"
                    >
                        <i
                            data-lucide="package"
                            class="h-3.5 w-3.5"
                        ></i>

                        {{ ($tab ?? 'equipment') === 'sets' ? ($computerSets->total() ?? 0) : $equipment->total() }} total
                    </div>
                </div>

            </div>

            <div class="border-b border-slate-200 px-5 pt-3 pb-1">
                <div class="inline-flex rounded-full bg-slate-100 p-1">
                    <a
                        href="{{ request()->fullUrlWithQuery(['tab' => 'equipment', 'page' => null]) }}"
                        class="rounded-full px-4 py-1.5 text-sm font-semibold {{ ($tab ?? 'equipment') === 'equipment' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500' }}"
                    >Equipment</a>
                    <a
                        href="{{ request()->fullUrlWithQuery(['tab' => 'sets', 'page' => null]) }}"
                        class="rounded-full px-4 py-1.5 text-sm font-semibold {{ ($tab ?? 'equipment') === 'sets' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500' }}"
                    >Computer sets</a>
                </div>
            </div>

            @if (($tab ?? 'equipment') === 'sets')
                @include('admin.qr-tools._computer-sets')
            @else

            @if(!empty($attentionFocus))
                <div class="px-5 pt-4">
                    @include('partials.attention-focus-chip', ['focus' => $attentionFocus, 'total' => $equipment->total()])
                </div>
            @endif

            {{-- ===================================================== --}}
            {{-- SEARCH AND FILTER BAR --}}
            {{-- ADD BETWEEN HEADER AND TABLE --}}
            {{-- ===================================================== --}}

            <form method="GET" action="{{ url()->current() }}" data-auto-filter
                class="border-b border-slate-200 px-5 py-4"
            >

                <div
                    class="flex flex-col gap-3
                        lg:flex-row lg:items-center"
                >

                    {{-- ================================================= --}}
                    {{-- SEARCH --}}
                    {{-- ================================================= --}}

                    <div class="relative min-w-0 flex-1">

                        <i
                            data-lucide="search"
                            class="pointer-events-none absolute
                                left-3 top-1/2 h-4 w-4
                                -translate-y-1/2 text-slate-400"
                        ></i>

                        <input
                            type="search"
                            name="search"
                            value="{{ request('search') }}"
                            placeholder="Search equipment, asset tag, serial number, or QR code..."

                            class="h-9 w-full rounded-lg
                                border border-slate-200
                                bg-white pl-10 pr-3
                                text-sm text-slate-700
                                outline-none transition
                                placeholder:text-slate-400
                                focus:border-slate-400
                                focus:ring-2 focus:ring-slate-100"
                        >

                    </div>


                    {{-- ================================================= --}}
                    {{-- CATEGORY FILTER --}}
                    {{-- ================================================= --}}

                    <div class="relative">

                        <select
                            name="category"

                            class="h-9 min-w-[180px]
                                appearance-none rounded-lg
                                border border-slate-200
                                bg-white pl-3 pr-9
                                text-sm text-slate-600
                                outline-none transition
                                focus:border-slate-400
                                focus:ring-2 focus:ring-slate-100"
                        >

                            <option value="">
                                All Classifications
                            </option>

                            @foreach ($categories as $category)

                                <option
                                    value="{{ $category->equipment_category_id }}"

                                    @selected(
                                        request('category')
                                        == $category->equipment_category_id
                                    )
                                >
                                    {{ $category->equipment_category_name }}
                                </option>

                            @endforeach

                        </select>


                        <i
                            data-lucide="chevron-down"
                            class="pointer-events-none absolute
                                right-3 top-1/2 h-4 w-4
                                -translate-y-1/2 text-slate-400"
                        ></i>

                    </div>


                    {{-- ================================================= --}}
                    {{-- LOCATION FILTER --}}
                    {{-- ================================================= --}}

                    <div class="relative">

                        <select
                            name="room"

                            class="h-9 min-w-[180px]
                                appearance-none rounded-lg
                                border border-slate-200
                                bg-white pl-3 pr-9
                                text-sm text-slate-600
                                outline-none transition
                                focus:border-slate-400
                                focus:ring-2 focus:ring-slate-100"
                        >

                            <option value="">
                                All Locations
                            </option>

                            @foreach ($rooms as $room)

                                <option
                                    value="{{ $room->room_id }}"

                                    @selected(
                                        request('room')
                                        == $room->room_id
                                    )
                                >
                                    {{ $room->room_name }}{{ $room->floor_level ? ' · '.$room->floor_level : '' }}
                                </option>

                            @endforeach

                        </select>


                        <i
                            data-lucide="chevron-down"
                            class="pointer-events-none absolute
                                right-3 top-1/2 h-4 w-4
                                -translate-y-1/2 text-slate-400"
                        ></i>

                    </div>


                    {{-- ================================================= --}}
                    {{-- QR STATUS FILTER --}}
                    {{-- ================================================= --}}

                    <div class="relative">

                        <select
                            name="qr_status"

                            class="h-9 min-w-[170px]
                                appearance-none rounded-lg
                                border border-slate-200
                                bg-white pl-3 pr-9
                                text-sm text-slate-600
                                outline-none transition
                                focus:border-slate-400
                                focus:ring-2 focus:ring-slate-100"
                        >

                            <option value="">
                                All QR Status
                            </option>

                            <option
                                value="generated"
                                @selected(request('qr_status') === 'generated')
                            >
                                Generated
                            </option>

                            <option
                                value="not_generated"
                                @selected(request('qr_status') === 'not_generated')
                            >
                                Not Generated
                            </option>

                        </select>


                        <i
                            data-lucide="chevron-down"
                            class="pointer-events-none absolute
                                right-3 top-1/2 h-4 w-4
                                -translate-y-1/2 text-slate-400"
                        ></i>

                    </div>


                    {{-- ================================================= --}}
                    {{-- APPLY FILTERS --}}
                    {{-- ================================================= --}}

                    <button
                        type="submit"

                        class="inline-flex h-9 items-center
                            justify-center gap-2 rounded-lg
                            bg-[#0025cc] px-4
                            text-sm font-semibold text-white
                            transition
                            hover:bg-blue-800"
                    >

                        <i
                            data-lucide="filter"
                            class="h-4 w-4"
                        ></i>

                        Apply

                    </button>


                    {{-- ================================================= --}}
                    {{-- CLEAR FILTERS --}}
                    {{-- ONLY SHOW WHEN FILTERS ARE ACTIVE --}}
                    {{-- ================================================= --}}

                    @if (
                        request()->filled('search')
                        || request()->filled('category')
                        || request()->filled('room')
                        || request()->filled('qr_status')
                    )

                        <a
                            href="{{ url()->current() }}"

                            class="inline-flex h-10 items-center
                                justify-center gap-2 rounded-lg
                                border border-slate-200
                                bg-white px-4
                                text-sm font-medium text-slate-600
                                transition
                                hover:border-slate-300
                                hover:bg-slate-50
                                hover:text-slate-900"
                        >

                            <i
                                data-lucide="x"
                                class="h-4 w-4"
                            ></i>

                            Clear

                        </a>

                    @endif

                </div>

            </form>



            {{-- ===================================================== --}}
            {{-- TABLE --}}
            {{-- ===================================================== --}}

            <div class="overflow-x-auto">

                <table class="w-full min-w-[1000px] text-left">

                    {{-- ================================================= --}}
                    {{-- TABLE HEADER --}}
                    {{-- ================================================= --}}

                    <thead class="border-b border-slate-200 bg-slate-50/70">

                        <tr
                            class="text-[12px] font-semibold uppercase
                                tracking-[0.08em] text-black"
                        >

                            <th class="w-12 px-5 py-3">
                                <input
                                    type="checkbox"
                                    class="h-4 w-4 rounded border-slate-300 text-slate-900 focus:ring-slate-400"
                                    :checked="allSelectableSelected()"
                                    @change="toggleSelectAll($event.target.checked)"
                                    aria-label="Select all generated QR codes on this page"
                                >
                            </th>

                            <th class="px-5 py-3">
                                Equipment
                            </th>

                            <th class="px-5 py-3">
                                Classification
                            </th>

                            <th class="px-5 py-3">
                                Location
                            </th>

                            <th class="px-5 py-3">
                                QR Code
                            </th>

                            <th class="px-5 py-3 text-center">
                                Actions
                            </th>

                        </tr>

                    </thead>



                    {{-- ================================================= --}}
                    {{-- TABLE BODY --}}
                    {{-- ================================================= --}}

                    @php
                        $qrVisibleIds = collect($equipment instanceof \Illuminate\Pagination\AbstractPaginator ? $equipment->items() : $equipment)
                            ->pluck('equipment_id')
                            ->map(fn ($id) => (int) $id)
                            ->filter(fn ($id) => $id > 0)
                            ->unique()
                            ->values()
                            ->all();
                        $qrHoldersByEq = \App\Support\PropertyAssignments::activeByEquipment($qrVisibleIds);
                        $qrBorrowersByEq = ($qrVisibleIds !== [] && \Illuminate\Support\Facades\Schema::hasTable('borrowing_records_table'))
                            ? \Illuminate\Support\Facades\DB::table('borrowing_records_table')
                                ->whereIn('borrowing_equipment_id', $qrVisibleIds)
                                ->where('borrowing_status', 'Borrowed')
                                ->orderByDesc('borrowing_record_id')
                                ->get(['borrowing_equipment_id', 'borrowing_borrower_name'])
                                ->unique('borrowing_equipment_id')
                                ->mapWithKeys(fn ($r) => [(int) $r->borrowing_equipment_id => trim((string) ($r->borrowing_borrower_name ?? ''))])
                                ->all()
                            : [];
                    @endphp
                    <tbody class="divide-y divide-slate-100">

                        @forelse ($equipment as $item)

                            @php
                                // CHECK IF EQUIPMENT HAS A QR CODE
                                $hasQrCode =
                                    !empty($item->equipment_qr_code);
                            @endphp


                            <tr
                                class="group transition-colors
                                    hover:bg-slate-50/70"
                            >

                                {{-- ===================================== --}}
                                {{-- SELECT --}}
                                {{-- ===================================== --}}

                                <td class="px-5 py-4">
                                    @if ($hasQrCode)
                                        <input
                                            type="checkbox"
                                            class="h-4 w-4 rounded border-slate-300 text-slate-900 focus:ring-slate-400"
                                            value="{{ $item->equipment_qr_code }}"
                                            :checked="isSelected(@js($item->equipment_qr_code))"
                                            @change="toggleCode(@js($item->equipment_qr_code), $event.target.checked)"
                                            aria-label="Select {{ $item->equipment_name }} for printing"
                                        >
                                    @else
                                        <span class="block h-4 w-4"></span>
                                    @endif
                                </td>

                                {{-- ===================================== --}}
                                {{-- EQUIPMENT --}}
                                {{-- ===================================== --}}

                                <td class="px-5 py-4">

                                    <div class="flex items-center gap-3">

                                        {{-- EQUIPMENT PHOTO OR LAYOUT ICON --}}
                                        <div
                                            class="flex h-9 w-9 shrink-0
                                                items-center justify-center
                                                overflow-hidden rounded-lg
                                                border border-slate-200 bg-white"
                                        >
                                            @if (filled($item->equipment_image))
                                                <button
                                                    type="button"
                                                    onclick="event.stopPropagation(); openEquipmentPhotoViewer({{ json_encode($eqImageUrl($item->equipment_image)) }}, {{ json_encode($item->equipment_name) }})"
                                                    class="group relative h-full w-full"
                                                    aria-label="View {{ $item->equipment_name }} photo fullscreen"
                                                >
                                                    <img
                                                        src="{{ $eqImageUrl($item->equipment_image) }}"
                                                        alt="{{ $item->equipment_name }}"
                                                        class="h-full w-full object-cover"
                                                    >
                                                    <span class="absolute inset-0 flex items-center justify-center bg-[#0025cc]/0 transition group-hover:bg-[#0025cc]/40">
                                                        <i data-lucide="expand" class="h-3 w-3 text-white opacity-0 transition group-hover:opacity-100"></i>
                                                    </span>
                                                </button>
                                            @else
                                                <span
                                                    class="inline-flex h-5 w-5 items-center justify-center text-slate-400 [&_svg]:h-full [&_svg]:w-full"
                                                    data-equipment-layout-icon="{{ $item->equipment_name }}"
                                                ></span>
                                            @endif
                                        </div>


                                        {{-- EQUIPMENT NAME --}}
                                        <div class="min-w-0">

                                            @php
                                                $isInStorage = !empty($item->room_name) && \App\Support\RoomCategories::isStorageType($item->room_type ?? null);
                                                $isDeployed = !empty($item->room_name) && !$isInStorage;
                                                $isBorrowable = !empty($item->equipment_is_borrowable) && empty($item->workstation_id);
                                            @endphp
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <p
                                                    class="max-w-[220px] truncate
                                                        text-sm font-semibold
                                                        text-slate-800"
                                                >
                                                    {{ $item->equipment_name }}
                                                </p>
                                                @if ($isInStorage)
                                                    <span class="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-semibold text-amber-700 ring-1 ring-amber-200/70">
                                                        In Storage
                                                    </span>
                                                @elseif ($isDeployed)
                                                    <span class="inline-flex items-center rounded-full bg-sky-50 px-2 py-0.5 text-[10px] font-semibold text-sky-700 ring-1 ring-sky-200/70">
                                                        Deployed
                                                    </span>
                                                @endif
                                                @if ($isBorrowable)
                                                    <span class="inline-flex items-center rounded-full bg-indigo-50 px-2 py-0.5 text-[10px] font-semibold text-indigo-700 ring-1 ring-indigo-200/70">
                                                        Borrowable
                                                    </span>
                                                @endif
                                            </div>


                                            <p
                                                class="mt-0.5 max-w-[280px] truncate text-[11px] font-medium text-slate-500"
                                                title="{{ \App\Support\EquipmentIdentity::label($item) ?: 'No asset tag / serial' }}"
                                            >
                                                {{ \App\Support\EquipmentIdentity::label($item) ?: 'No asset tag / serial' }}
                                            </p>

                                        </div>

                                    </div>

                                </td>



                                {{-- ===================================== --}}
                                {{-- CATEGORY --}}
                                {{-- ===================================== --}}

                                <td class="px-5 py-4">
                                    @php
                                        $catLabel = trim((string) ($item->equipment_category_name ?? '')) ?: 'Uncategorized';
                                        $catLower = strtolower($catLabel);
                                        $catBadgeClass = match (true) {
                                            str_contains($catLower, 'computer') || str_contains($catLower, 'ict') || in_array($catLower, ['ce', 'ceq'], true)
                                                => 'bg-blue-50 text-blue-700 ring-1 ring-blue-200/70',
                                            str_contains($catLower, 'audio') || str_contains($catLower, 'visual') || in_array($catLower, ['ave', 'av'], true)
                                                => 'bg-violet-50 text-violet-700 ring-1 ring-violet-200/70',
                                            str_contains($catLower, 'office') || $catLower === 'oe'
                                                => 'bg-teal-50 text-teal-700 ring-1 ring-teal-200/70',
                                            str_contains($catLower, 'furniture') || str_contains($catLower, 'fixture') || $catLower === 'ff'
                                                => 'bg-amber-50 text-amber-700 ring-1 ring-amber-200/70',
                                            str_contains($catLower, 'lab') || str_contains($catLower, 'aircon') || str_contains($catLower, 'hvac') || str_contains($catLower, 'appliance') || str_contains($catLower, 'electrical')
                                                => 'bg-cyan-50 text-cyan-700 ring-1 ring-cyan-200/70',
                                            default
                                                => 'bg-slate-100 text-slate-600 ring-1 ring-slate-200/70',
                                        };
                                    @endphp

                                    <span
                                        class="inline-flex items-center rounded-md px-2.5 py-1 text-[11px] font-semibold {{ $catBadgeClass }}"
                                    >
                                        {{ $catLabel }}
                                    </span>

                                </td>



                                {{-- ===================================== --}}
                                {{-- LOCATION --}}
                                {{-- ===================================== --}}

                                <td class="px-5 py-4">
                                    @php
                                        $eqIdForHolder = (int) ($item->equipment_id ?? 0);
                                        $activeBorrower = $qrBorrowersByEq[$eqIdForHolder] ?? '';
                                        $activeHolder = $qrHoldersByEq[$eqIdForHolder] ?? null;
                                    @endphp
                                    @if ($item->room_name)
                                        <p class="text-sm font-medium text-slate-800">
                                            {{ $item->room_name }}
                                        </p>
                                        <p class="mt-0.5 text-[11px] text-slate-400">
                                            {{ collect([$item->building_name, $item->floor_level])->filter()->implode(' · ') ?: 'Room' }}
                                        </p>
                                    @else
                                        <span class="text-sm text-slate-400">Unassigned</span>
                                    @endif
                                    @if ($activeBorrower !== '')
                                        <span class="mt-1 inline-flex max-w-[190px] items-center gap-1 truncate rounded-full bg-sky-50 px-2 py-0.5 text-[10px] font-semibold text-sky-700 ring-1 ring-sky-200/70" title="Borrowed by {{ $activeBorrower }}">
                                            <i data-lucide="user" class="h-3 w-3 shrink-0"></i>
                                            <span class="truncate">Borrowed: {{ $activeBorrower }}</span>
                                        </span>
                                    @elseif (!empty($activeHolder['name']))
                                        <span class="mt-1 inline-flex max-w-[190px] items-center gap-1 truncate rounded-full bg-teal-50 px-2 py-0.5 text-[10px] font-semibold text-teal-700 ring-1 ring-teal-200/70" title="Assigned to {{ $activeHolder['name'] }}">
                                            <i data-lucide="user-check" class="h-3 w-3 shrink-0"></i>
                                            <span class="truncate">Assigned: {{ $activeHolder['name'] }}</span>
                                        </span>
                                    @endif
                                </td>



                                {{-- ===================================== --}}
                                {{-- QR CODE STATUS --}}
                                {{-- ===================================== --}}

                                <td class="px-5 py-4">

                                    @if ($hasQrCode)
                                        @php
                                            $eqQrModalPayload = [
                                                'equipment' => $item->equipment_name,
                                                'assetTag' => $item->equipment_asset_tag,
                                                'serial' => $item->equipment_serial_number,
                                                'room' => $item->room_name,
                                                'category' => $item->equipment_category_name,
                                                'qrImage' => url('/maintenance/equipment/qr-image/'.$item->equipment_qr_code),
                                                'qrCode' => $item->equipment_qr_code,
                                            ];
                                        @endphp
                                        <button
                                            type="button"
                                            onclick='openQrModal(@json($eqQrModalPayload))'
                                            class="group flex w-full max-w-sm items-center gap-3 rounded-xl text-left transition hover:bg-slate-50"
                                        >
                                            <div class="flex h-14 w-14 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-emerald-100 bg-white p-1.5 shadow-sm transition group-hover:border-emerald-200">
                                                <img
                                                    src="{{ url('/maintenance/equipment/qr-image/'.$item->equipment_qr_code) }}"
                                                    alt="QR {{ $item->equipment_qr_code }}"
                                                    loading="lazy"
                                                    class="h-full w-full object-contain"
                                                >
                                            </div>
                                            <div class="min-w-0">
                                                <div class="flex items-center gap-1.5 text-[12px] font-medium text-emerald-700">
                                                    <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                                                    Generated
                                                </div>
                                                <p
                                                    class="mt-1 max-w-[260px] truncate font-mono text-sm font-semibold text-slate-800 group-hover:text-[#0025cc]"
                                                    data-tooltip="{{ $item->equipment_qr_code }}"
                                                >
                                                    {{ $item->equipment_qr_code }}
                                                </p>
                                                <p class="mt-0.5 text-xs text-slate-500">Click to view QR</p>
                                            </div>
                                        </button>
                                    @else

                                        <div class="flex items-center gap-3">

                                            {{-- STATUS ICON --}}
                                            <div
                                                class="flex h-8 w-8 shrink-0
                                                    items-center justify-center
                                                    rounded-lg bg-slate-100
                                                    text-slate-400"
                                            >
                                                <i
                                                    data-lucide="qr-code"
                                                    class="h-3.5 w-3.5"
                                                ></i>
                                            </div>


                                            <div>

                                                <div
                                                    class="flex items-center gap-1.5
                                                        text-[12px] font-medium
                                                        text-slate-500"
                                                >
                                                    <span
                                                        class="h-1.5 w-1.5
                                                            rounded-full
                                                            bg-slate-300"
                                                    ></span>

                                                    Not generated
                                                </div>


                                                <p
                                                    class="mt-1 text-[11px]
                                                        text-slate-400"
                                                >
                                                    Generate a QR code to continue
                                                </p>

                                            </div>

                                        </div>

                                    @endif

                                </td>



                                {{-- ===================================== --}}
                                {{-- ACTIONS --}}
                                {{-- ===================================== --}}

                                <td class="px-5 py-4 text-center">

                                    @if ($hasQrCode)
                                        <div
                                            class="relative inline-block"
                                            x-data="qrActionMenu()"
                                        >

                                            {{-- ACTION MENU BUTTON --}}
                                            <button
                                                type="button"
                                                x-ref="trigger"

                                                @click="toggle()"

                                                @click.outside="open = false"

                                                class="inline-flex h-8 w-8 items-center
                                                    justify-center rounded-lg
                                                    bg-slate-100
                                                    text-slate-500 transition
                                                    hover:bg-slate-200
                                                    hover:text-slate-700"
                                                data-tooltip="Actions"
                                                aria-label="QR actions"
                                            >
                                                <i
                                                    data-lucide="ellipsis"
                                                    class="h-4 w-4"
                                                ></i>
                                            </button>



                                            {{-- ACTION DROPDOWN --}}
                                            <div
                                                x-ref="menu"

                                                x-cloak

                                                x-show="open"

                                                x-transition

                                                class="fixed z-[200] w-44 overflow-hidden
                                                    rounded-xl
                                                    border border-slate-200
                                                    bg-white p-1.5
                                                    text-left
                                                    shadow-lg shadow-slate-900/10"
                                            >

                                                <button
                                                    type="button"

                                                    @click="

                                                        open = false;

                                                        openQrModal({

                                                            equipment: @js($item->equipment_name),

                                                            assetTag: @js($item->equipment_asset_tag),

                                                            serial: @js($item->equipment_serial_number),

                                                            room: @js($item->room_name),

                                                            category: @js($item->equipment_category_name),

                                                            qrImage: @js(url('/maintenance/equipment/qr-image/'.$item->equipment_qr_code)),

                                                            qrCode: @js($item->equipment_qr_code)

                                                        })"


                                                    class="flex w-full items-center
                                                        gap-2.5 rounded-lg
                                                        px-3 py-2
                                                        text-xs font-medium
                                                        text-slate-600
                                                        transition
                                                        hover:bg-slate-50
                                                        hover:text-slate-900"
                                                >
                                                    <i
                                                        data-lucide="eye"
                                                        class="h-3.5 w-3.5"
                                                    ></i>

                                                    Preview QR code
                                                </button>

                                                <button
                                                    type="button"

                                                    @click="
                                                        open = false;

                                                        openQrPrint(
                                                            @js($item->equipment_qr_code)
                                                        );
                                                    "

                                                    class="flex w-full items-center
                                                        gap-2.5 rounded-lg
                                                        px-3 py-2
                                                        text-xs font-medium
                                                        text-slate-600
                                                        transition
                                                        hover:bg-slate-50
                                                        hover:text-slate-900"
                                                >

                                                    <i
                                                        data-lucide="printer"
                                                        class="h-3.5 w-3.5"
                                                    ></i>

                                                    Print QR

                                                </button>

                                                <button
                                                    type="button"
                                                    @click="
                                                        open = false;
                                                        copyQrId(@js($item->equipment_qr_code));
                                                    "
                                                    class="flex w-full items-center
                                                        gap-2.5 rounded-lg
                                                        px-3 py-2
                                                        text-xs font-medium
                                                        text-slate-600
                                                        transition
                                                        hover:bg-slate-50
                                                        hover:text-slate-900"
                                                >
                                                    <i
                                                        data-lucide="copy"
                                                        class="h-3.5 w-3.5"
                                                    ></i>

                                                    Copy QR ID
                                                </button>

                                                <div class="my-1 border-t border-slate-100"></div>

                                                <form
                                                    method="POST"

                                                    action="{{ route('admin.qr-tools.generate', $item->equipment_id) }}"

                                                    @submit.prevent="open = false; confirmQrGenerate($el, true, @js($item->equipment_name))"
                                                >

                                                    @csrf


                                                    <button
                                                        type="submit"

                                                        class="flex w-full items-center
                                                            gap-2.5 rounded-lg
                                                            px-3 py-2
                                                            text-xs font-medium
                                                            text-slate-600
                                                            transition
                                                            hover:bg-slate-50
                                                            hover:text-slate-900"
                                                    >
                                                        <i
                                                            data-lucide="refresh-cw"
                                                            class="h-3.5 w-3.5"
                                                        ></i>

                                                        Regenerate QR

                                                    </button>

                                                </form>

                                            </div>

                                        </div>
                                    @else
                                        <form
                                            method="POST"
                                            action="{{ route('admin.qr-tools.generate', $item->equipment_id) }}"
                                            @submit.prevent="confirmQrGenerate($el, false, @js($item->equipment_name))"
                                            class="inline-flex"
                                        >
                                            @csrf
                                            <button
                                                type="submit"
                                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-[#0025cc] text-white transition hover:bg-[#001fad]"
                                                data-tooltip="Generate QR"
                                                aria-label="Generate QR"
                                            >
                                                <i data-lucide="qr-code" class="h-4 w-4"></i>
                                            </button>
                                        </form>
                                    @endif

                                </td>

                            </tr>


                        @empty

                            <tr>

                                <td
                                    colspan="6"
                                    class="px-6 py-16 text-center"
                                >

                                    {{-- ===================================================== --}}
                                    {{-- EMPTY STATE --}}
                                    {{-- ===================================================== --}}

                                    <div class="mx-auto flex max-w-sm flex-col items-center">

                                        {{-- ================================================= --}}
                                        {{-- ICON --}}
                                        {{-- ================================================= --}}

                                        <div
                                            class="flex h-12 w-12 items-center justify-center
                                                rounded-2xl border border-slate-200
                                                bg-slate-50 text-slate-400"
                                        >
                                            <i
                                                data-lucide="qr-code"
                                                class="h-5 w-5"
                                            ></i>
                                        </div>


                                        {{-- ================================================= --}}
                                        {{-- TITLE --}}
                                        {{-- ================================================= --}}

                                        <h3 class="mt-4 text-sm font-semibold text-slate-800">

                                            {{
                                                request()->filled('search')
                                                || request()->filled('category')
                                                || request()->filled('qr_status')

                                                    ? 'No matching equipment'

                                                    : 'No equipment available'
                                            }}

                                        </h3>


                                        {{-- ================================================= --}}
                                        {{-- DESCRIPTION --}}
                                        {{-- ================================================= --}}

                                        <p
                                            class="mt-1.5 max-w-xs
                                                text-xs leading-5 text-slate-400"
                                        >

                                            {{
                                                request()->filled('search')
                                                || request()->filled('category')
                                                || request()->filled('qr_status')

                                                    ? 'No equipment matches your current search or filters. Try adjusting them.'

                                                    : 'Equipment added to the inventory will appear here for QR code management.'
                                            }}

                                        </p>

                                    </div>

                                </td>

                            </tr>

                        @endforelse

                    </tbody>

                </table>

            </div>

            {{-- ===================================================== --}}
        {{-- PAGINATION --}}
        {{-- PLACE AFTER TABLE CONTAINER --}}
        {{-- KEEP INSIDE EQUIPMENT QR CODE SECTION --}}
        {{-- ===================================================== --}}

        @if ($equipment->hasPages())

            <div
                class="flex flex-col gap-3 border-t border-slate-200
                    px-5 py-4 sm:flex-row sm:items-center
                    sm:justify-between"
            >

                {{-- ================================================= --}}
                {{-- PAGINATION INFORMATION --}}
                {{-- ================================================= --}}

                <p class="text-xs text-slate-500">

                    Showing

                    <span class="font-semibold text-slate-700">
                        {{ $equipment->firstItem() }}
                    </span>

                    to

                    <span class="font-semibold text-slate-700">
                        {{ $equipment->lastItem() }}
                    </span>

                    of

                    <span class="font-semibold text-slate-700">
                        {{ $equipment->total() }}
                    </span>

                    equipment

                </p>


                {{-- ================================================= --}}
                {{-- PAGINATION LINKS --}}
                {{-- ================================================= --}}

                <div>
                    {{ $equipment->links() }}
                </div>

            </div>

        @endif

            {{-- ===================================================== --}}
            {{-- BATCH PRINT BAR --}}
            {{-- ===================================================== --}}

            @endif

            <div
                x-show="selected.length > 0"
                x-cloak
                x-transition
                class="flex flex-col gap-3 border-t border-slate-200 bg-slate-50 px-5 py-4 sm:flex-row sm:items-center sm:justify-between"
            >
                <p class="text-sm text-slate-600">
                    <span class="font-semibold text-slate-900" x-text="selected.length"></span>
                    QR label<span x-show="selected.length !== 1">s</span> selected
                    <span class="text-slate-400">·</span>
                    <span class="text-slate-500">Prints up to 14 per A4 page</span>
                </p>

                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        @click="clearSelection()"
                        class="rounded-lg px-3.5 py-2 text-sm font-medium text-slate-500 transition hover:bg-white hover:text-slate-900"
                    >
                        Clear
                    </button>

                    <button
                        type="button"
                        @click="printSelected()"
                        class="inline-flex items-center gap-2 rounded-lg bg-[#0025cc] px-3.5 py-2 text-sm font-medium text-white transition hover:bg-[#001fad]"
                    >
                        <i data-lucide="printer" class="h-4 w-4"></i>
                        Print selected
                    </button>
                </div>
            </div>

        </section>
    </div>

    

    {{-- ===================================================== --}}
    {{-- QR PREVIEW MODAL --}}
    {{-- ===================================================== --}}

    <div
        x-data="qrPreviewModal()"
        x-show="open"
        x-cloak
        x-transition.opacity
        style="display: none;"
        class="fixed inset-0 z-[100] flex items-center justify-center bg-[#0b1220]/70 p-4"
    >

        <div
            @click.outside="close()"
            x-transition
            class="flex w-full max-w-xl flex-col overflow-hidden rounded-2xl bg-white shadow-[0_24px_64px_rgba(15,23,42,.16)]"
        >

            {{-- HEADER --}}
            <div class="flex items-start justify-between gap-4 px-6 pt-6 pb-2">
                <div class="min-w-0">
                    <h2 class="text-lg font-semibold tracking-tight text-slate-900">
                        QR code
                    </h2>
                    <p class="mt-1 truncate text-sm text-slate-500" x-text="equipment"></p>
                </div>

                <button
                    type="button"
                    @click="close()"
                    aria-label="Close modal"
                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-900"
                >
                    <i data-lucide="x" class="h-4 w-4"></i>
                </button>
            </div>

            {{-- CONTENT --}}
            <div class="px-6 py-6">
                <div class="flex flex-col items-center">
                    <div class="rounded-xl border border-slate-200 bg-white p-4">
                        <img
                            :src="qrImage"
                            alt="QR code"
                            class="h-52 w-52 object-contain"
                        >
                    </div>
                    <p class="mt-4 text-[11px] font-semibold uppercase tracking-wide text-slate-400">QR code</p>
                    <p
                        class="mt-1 max-w-full break-all text-center font-mono text-sm font-semibold tracking-wide text-slate-900"
                        x-text="qrCode"
                    ></p>
                </div>

                <dl class="mt-8 divide-y divide-slate-100 border-t border-slate-100">
                    <div class="flex items-baseline justify-between gap-6 py-3">
                        <dt class="text-sm text-slate-500" x-text="kind === 'computer_set' ? 'Set tag' : 'Asset Tag'"></dt>
                        <dd
                            class="truncate text-sm font-medium text-slate-900"
                            x-text="assetTag || 'Not Assigned'"
                        ></dd>
                    </div>
                    <div class="flex items-baseline justify-between gap-6 py-3">
                        <dt class="text-sm text-slate-500" x-text="kind === 'computer_set' ? 'Members' : 'Serial Number'"></dt>
                        <dd
                            class="truncate text-sm font-medium text-slate-900"
                            x-text="serial || (kind === 'computer_set' ? 'No members' : 'Not Available')"
                        ></dd>
                    </div>
                    <div class="flex items-baseline justify-between gap-6 py-3">
                        <dt class="text-sm text-slate-500">Room</dt>
                        <dd
                            class="truncate text-sm font-medium text-slate-900"
                            x-text="room || 'No room'"
                        ></dd>
                    </div>
                    <div class="flex items-baseline justify-between gap-6 py-3">
                        <dt class="text-sm text-slate-500" x-text="kind === 'computer_set' ? 'Type' : 'Classification'"></dt>
                        <dd
                            class="truncate text-sm font-medium text-slate-900"
                            x-text="category || '—'"
                        ></dd>
                    </div>
                </dl>
            </div>

            {{-- FOOTER --}}
            <div class="flex items-center justify-end gap-2 border-t border-slate-100 px-6 py-4">
                <button
                    type="button"
                    @click="close()"
                    class="rounded-lg px-3.5 py-2 text-sm font-medium text-slate-500 transition hover:bg-slate-100 hover:text-slate-900"
                >
                    Cancel
                </button>

                <div class="relative">
                    <button
                        type="button"
                        @click="downloadOpen = !downloadOpen"
                        class="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50"
                    >
                        <i data-lucide="download" class="h-4 w-4"></i>
                        Download
                        <i data-lucide="chevron-down" class="h-3.5 w-3.5 text-slate-400"></i>
                    </button>

                    <div
                        x-show="downloadOpen"
                        x-cloak
                        x-transition
                        @click.outside="downloadOpen = false"
                        class="absolute bottom-full right-0 z-50 mb-2 w-48 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-lg"
                    >
                        <button
                            type="button"
                            @click="downloadQrFile('pdf')"
                            class="flex w-full items-center gap-2.5 px-3.5 py-2.5 text-left text-sm text-slate-700 transition hover:bg-slate-50"
                        >
                            <i data-lucide="file-text" class="h-4 w-4 text-slate-400"></i>
                            PDF Label
                        </button>

                        <button
                            type="button"
                            @click="downloadQrFile('png')"
                            class="flex w-full items-center gap-2.5 border-t border-slate-100 px-3.5 py-2.5 text-left text-sm text-slate-700 transition hover:bg-slate-50"
                        >
                            <i data-lucide="image" class="h-4 w-4 text-slate-400"></i>
                            PNG Image
                        </button>

                        <button
                            type="button"
                            @click="downloadQrFile('svg')"
                            class="flex w-full items-center gap-2.5 border-t border-slate-100 px-3.5 py-2.5 text-left text-sm text-slate-700 transition hover:bg-slate-50"
                        >
                            <i data-lucide="shapes" class="h-4 w-4 text-slate-400"></i>
                            SVG Vector
                        </button>
                    </div>
                </div>

                <button
                    type="button"
                    @click="printQr()"
                    class="inline-flex items-center gap-2 rounded-lg bg-[#0025cc] px-3.5 py-2 text-sm font-medium text-white transition hover:bg-blue-800"
                >
                    <i data-lucide="printer" class="h-4 w-4"></i>
                    Print QR
                </button>
            </div>

        </div>

    </div>

    <style>

        /* ===================================== */
        /* PRINT QR LOADING LINE */
        /* ===================================== */

        .qr-print-loading-line {

            width: 35%;

            animation:
                qrPrintLoadingLine
                0.9s
                ease-in-out
                infinite;

        }


        /* ===================================== */
        /* LOADING LINE ANIMATION */
        /* ===================================== */

        @keyframes qrPrintLoadingLine {

            0% {

                transform:
                    translateX(-110%);

            }


            100% {

                transform:
                    translateX(300%);

            }

        }

        

    </style>

    <script>
        @php
            $qrPageSelectableCodes = ($tab ?? 'equipment') === 'sets'
                ? collect(
                    $computerSets instanceof \Illuminate\Contracts\Pagination\Paginator
                        ? $computerSets->items()
                        : ($computerSets ?? [])
                )
                    ->filter(fn ($set) => filled($set->computer_set_qr_code ?? null))
                    ->pluck('computer_set_qr_code')
                    ->values()
                : $equipment
                    ->filter(fn ($item) => ! empty($item->equipment_qr_code))
                    ->pluck('equipment_qr_code')
                    ->values();
        @endphp
        window.qrPageSelectableCodes = @json($qrPageSelectableCodes);

        function qrBatchPrint() {
            return {
                selected: [],
                pageCodes: window.qrPageSelectableCodes || [],

                isSelected(code) {
                    return this.selected.includes(code);
                },

                toggleCode(code, checked) {
                    if (checked) {
                        if (!this.selected.includes(code)) {
                            this.selected.push(code);
                        }
                        return;
                    }

                    this.selected = this.selected.filter((item) => item !== code);
                },

                allSelectableSelected() {
                    return this.pageCodes.length > 0
                        && this.pageCodes.every((code) => this.selected.includes(code));
                },

                someSelectableSelected() {
                    return this.pageCodes.some((code) => this.selected.includes(code));
                },

                toggleSelectAll(checked) {
                    if (checked) {
                        this.selected = Array.from(
                            new Set([...this.selected, ...this.pageCodes])
                        );
                        return;
                    }

                    this.selected = this.selected.filter(
                        (code) => !this.pageCodes.includes(code)
                    );
                },

                clearSelection() {
                    this.selected = [];
                },

                printSelected() {
                    if (!this.selected.length) {
                        return;
                    }

                    const printUrl =
                        @js(route('admin.qr-tools.print-batch')) + '?codes=' +
                        this.selected.map(encodeURIComponent).join(',');

                    Swal.fire({
                        title: 'Preparing Print',
                        html: `
                            <div class="mt-2 text-sm text-slate-500">
                                Preparing ${this.selected.length} QR label${this.selected.length === 1 ? '' : 's'} for printing...
                            </div>
                            <div class="mt-5 h-1 w-full overflow-hidden rounded-full bg-slate-100">
                                <div class="qr-print-loading-line h-full rounded-full bg-[#0025cc]"></div>
                            </div>
                        `,
                        width: 380,
                        allowOutsideClick: false,
                        allowEscapeKey: false,
                        showConfirmButton: false,
                        customClass: {
                            popup: 'rounded-2xl border border-slate-200 shadow-xl',
                        },
                    });

                    setTimeout(() => {
                        window.open(printUrl, '_blank');
                        Swal.close();
                    }, 700);
                },
            };
        }

        function copyQrId(qrId) {
            if (!qrId) {
                return;
            }

            navigator.clipboard
                .writeText(qrId)
                .then(function () {
                    if (typeof window.showMpToast === 'function') {
                        window.showMpToast(qrId, {
                            title: 'QR ID copied',
                            type: 'success',
                            timer: 3000,
                        });
                        return;
                    }

                    Swal.fire({
                        toast: true,
                        position: 'bottom-end',
                        icon: 'success',
                        title: 'QR ID copied',
                        text: qrId,
                        showConfirmButton: false,
                        timer: 3000,
                        timerProgressBar: true,
                    });
                })
                .catch(function () {
                    Swal.fire({
                        icon: 'error',
                        title: 'Copy Failed',
                        text: 'The QR ID could not be copied.',
                        confirmButtonText: 'Close',
                        customClass: {
                            popup: 'rounded-2xl',
                            confirmButton:
                                'rounded-xl bg-[#0025cc] px-5 py-2.5 text-sm font-medium text-white',
                        },
                        buttonsStyling: false,
                    });
                });
        }

        // =====================================
        // GLOBAL QR PRINT FUNCTION
        // USED BY ACTION MENU AND PREVIEW MODAL
        // =====================================

        function openQrPrint(qrCode) {

            // =====================================
            // VALIDATE QR CODE
            // =====================================

            if (!qrCode) {

                Swal.fire({

                    icon: 'error',

                    title: 'QR Code Unavailable',

                    text: 'This equipment does not have a QR code.',

                    confirmButtonText: 'Close',

                    buttonsStyling: false,

                    customClass: {

                        popup: 'rounded-2xl',

                        confirmButton:
                            'rounded-xl bg-[#0025cc] px-5 py-2.5 text-sm font-medium text-white'

                    }

                });

                return;
            }


            // =====================================
            // BUILD PRINT URL
            // =====================================

            const printUrl =
                @js(url('/admin/qr-tools')) + '/' +
                encodeURIComponent(qrCode) +
                '/print';


            // =====================================
            // SHOW SWEETALERT FIRST
            // =====================================

            // =====================================
            // SHOW SWEETALERT WITH LOADING LINE
            // =====================================

            Swal.fire({

                title: 'Preparing Print',

                html: `

                    <div class="mt-2 text-sm text-slate-500">
                        Preparing QR label for printing...
                    </div>


                    <!-- ===================================== -->
                    <!-- ANIMATED LOADING LINE -->
                    <!-- ===================================== -->

                    <div
                        class="mt-5 h-1 w-full overflow-hidden
                            rounded-full bg-slate-100"
                    >

                        <div
                            class="qr-print-loading-line
                                h-full rounded-full
                                bg-[#0025cc]"
                        ></div>

                    </div>

                `,

                width: 380,

                allowOutsideClick: false,

                allowEscapeKey: false,

                showConfirmButton: false,

                customClass: {

                    popup:
                        'rounded-2xl border border-slate-200 shadow-xl',

                    title:
                        'text-lg font-semibold text-slate-900',

                    htmlContainer:
                        'text-sm text-slate-500'

                }

            });


            // =====================================
            // WAIT FOR SWEETALERT TO BE VISIBLE
            // =====================================

            setTimeout(() => {

                // =====================================
                // CLOSE SWEETALERT FIRST
                // =====================================

                Swal.close();


                // =====================================
                // OPEN PRINT PAGE AFTER ALERT
                // =====================================

                window.open(
                    printUrl,
                    '_blank'
                );

            }, 900);

        }

        

        function confirmQrGenerate(form, isRegenerate, equipmentName) {
            if (!isRegenerate) {
                form.submit();
                return;
            }

            Swal.fire({
                icon: 'warning',
                title: 'Regenerate this QR code?',
                html:
                    '<p class="text-sm text-slate-600">This will replace the QR for <span class="font-semibold text-slate-900">' +
                    equipmentName +
                    '</span>.</p>' +
                    '<p class="mt-2 text-sm text-slate-500">Old labels and scans may no longer match.</p>',
                showCancelButton: true,
                confirmButtonText: 'Regenerate QR',
                cancelButtonText: 'Cancel',
                reverseButtons: true,
                buttonsStyling: false,
                customClass: {
                    popup: 'rounded-3xl border border-slate-200 shadow-2xl',
                    title: 'text-lg font-semibold text-slate-900',
                    htmlContainer: 'text-left',
                    confirmButton: 'rounded-xl bg-[#0025cc] px-5 py-2.5 text-sm font-medium text-white',
                    cancelButton: 'rounded-xl px-5 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-100',
                    actions: 'gap-2',
                },
            }).then(function (result) {
                if (result.isConfirmed) {
                    form.submit();
                }
            });
        }

        function qrActionMenu() {
            return {
                open: false,
                toggle() {
                    this.open = !this.open;
                    if (this.open) {
                        this.$nextTick(() => this.place());
                    }
                },
                place() {
                    const trigger = this.$refs.trigger;
                    const menu = this.$refs.menu;
                    if (!trigger || !menu) {
                        return;
                    }

                    const rect = trigger.getBoundingClientRect();
                    const menuHeight = menu.offsetHeight || 160;
                    const menuWidth = menu.offsetWidth || 176;
                    const spaceBelow = window.innerHeight - rect.bottom - 8;
                    const spaceAbove = rect.top - 8;
                    const openUp = spaceBelow < menuHeight && spaceAbove > spaceBelow;

                    menu.style.left = Math.max(8, rect.right - menuWidth) + 'px';
                    menu.style.top = openUp
                        ? Math.max(8, rect.top - menuHeight - 4) + 'px'
                        : (rect.bottom + 4) + 'px';
                },
            };
        }

        function openQrModal(data){

            window.dispatchEvent(

                new CustomEvent("open-qr-preview",{

                    detail:data

                })

            );

        }

        function qrPreviewModal(){

            return{

                open:false,

                downloadOpen: false,

                kind: 'equipment',

                equipment:'',

                assetTag:'',

                serial:'',

                room:'',

                category:'',

                qrImage:'',

                qrCode:'',

                init(){

                    window.addEventListener("open-qr-preview",(event)=>{

                        this.open = true;

                        this.kind = event.detail.kind || 'equipment';

                        this.equipment = event.detail.equipment;

                        this.assetTag = event.detail.assetTag;

                        this.serial = event.detail.serial;

                        this.room = event.detail.room;

                        this.category = event.detail.category;

                        this.qrImage = event.detail.qrImage;

                        this.qrCode = event.detail.qrCode;

                    });

                },

                close(){

                    this.downloadOpen = false;

                    this.open = false;

                },

                // =====================================
                // PRINT QR
                // OPEN PRINT PAGE IN NEW TAB
                // =====================================

                printQr() {

                    this.downloadOpen = false;

                    openQrPrint(
                        this.qrCode
                    );

                },


                // =====================================
                // DOWNLOAD QR FILE
                // USED BY PDF, PNG, AND SVG
                // =====================================

                downloadQrFile(type) {

                    // =====================================
                    // VALIDATE QR CODE
                    // =====================================

                    if (!this.qrCode) {

                        Swal.fire({

                            icon: 'error',

                            title: 'QR Code Unavailable',

                            text:
                                'This equipment does not have a QR code.',

                            confirmButtonText: 'Close',

                            buttonsStyling: false,

                            customClass: {

                                popup:
                                    'rounded-2xl border border-slate-200 shadow-xl',

                                confirmButton:
                                    'rounded-xl bg-[#0025cc] px-5 py-2.5 text-sm font-medium text-white'

                            }

                        });

                        return;
                    }


                    // =====================================
                    // DOWNLOAD TYPE CONFIGURATION
                    // =====================================

                    const downloadTypes = {

                        pdf: {

                            title:
                                'Preparing PDF',

                            message:
                                'Preparing QR label for download...',

                            extension:
                                'pdf'

                        },


                        png: {

                            title:
                                'Preparing PNG',

                            message:
                                'Preparing QR image for download...',

                            extension:
                                'png'

                        },


                        svg: {

                            title:
                                'Preparing SVG',

                            message:
                                'Preparing SVG vector for download...',

                            extension:
                                'svg'

                        }

                    };


                    // =====================================
                    // GET SELECTED DOWNLOAD CONFIGURATION
                    // =====================================

                    const config =
                        downloadTypes[type];


                    // =====================================
                    // STOP INVALID DOWNLOAD TYPE
                    // =====================================

                    if (!config) {

                        return;

                    }


                    // =====================================
                    // BUILD DOWNLOAD URL
                    // =====================================

                    const downloadUrl =
                        @js(url('/admin/qr-tools')) + '/' +
                        encodeURIComponent(this.qrCode) +
                        '/' +
                        config.extension;


                    // =====================================
                    // CLOSE DOWNLOAD DROPDOWN
                    // =====================================

                    this.downloadOpen = false;


                    // =====================================
                    // SHOW DOWNLOAD LOADING ALERT
                    // =====================================

                    Swal.fire({

                        title:
                            config.title,

                        html: `

                            <div class="mt-2 text-sm text-slate-500">

                                ${config.message}

                            </div>


                            <!-- ===================================== -->
                            <!-- ANIMATED LOADING LINE -->
                            <!-- ===================================== -->

                            <div
                                class="mt-5 h-1 w-full overflow-hidden
                                    rounded-full bg-slate-100"
                            >

                                <div
                                    class="qr-print-loading-line
                                        h-full rounded-full
                                        bg-[#0025cc]"
                                ></div>

                            </div>

                        `,

                        width: 380,

                        allowOutsideClick: false,

                        allowEscapeKey: false,

                        showConfirmButton: false,

                        customClass: {

                            popup:
                                'rounded-2xl border border-slate-200 shadow-xl',

                            title:
                                'text-lg font-semibold text-slate-900',

                            htmlContainer:
                                'text-sm text-slate-500'

                        }

                    });


                    // =====================================
                    // START DOWNLOAD AFTER FEEDBACK
                    // =====================================

                    setTimeout(() => {

                        window.location.href =
                            downloadUrl;


                        // =====================================
                        // CLOSE LOADING ALERT
                        // =====================================

                        setTimeout(() => {

                            Swal.close();

                        }, 500);

                    }, 800);

                }

            };

        }
    </script>

@include('layouts.partials.equipment-layout-icons')
@include('layouts.partials.equipment-photo-viewer')
@endsection
