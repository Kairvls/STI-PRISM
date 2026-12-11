@extends ("layouts.maintenance-layout")

@section ("title", ($isStockPage ?? false) ? "Equipment in Storage" : "Equipment Inventory")

@section ("content")
    @php
        $isStockPage = $isStockPage ?? (($scope ?? 'stock') === 'stock');
        $isInventoryHub = ! $isStockPage;
        $canMaintain = \App\Support\RoleAccess::hasRole(\App\Support\RoleAccess::MAINTENANCE);
        $inAdminPortal = request()->is('admin/*');
        // The Administrator adds, edits and disposes; Maintenance only transfers stock out and views the full register.
        $canManage = $inAdminPortal;
        $canEditStatus = $canMaintain && ! $inAdminPortal;
        $canTransfer = ($isStockPage || $isInventoryHub) && ($inAdminPortal || $canMaintain);
        $equipmentActionBase = $inAdminPortal ? '/admin/inventory' : '/maintenance/equipment';
        $disposeAction = $inAdminPortal ? '/admin/inventory/dispose' : '/maintenance/disposal/store';
        $markReplacedAction = $inAdminPortal ? '/admin/inventory/mark-replaced' : '/maintenance/disposal/mark-replaced';
        $inventoryExportPdfUrl = $inAdminPortal ? '/admin/inventory/export-pdf' : '/maintenance/equipment/inventory/export-pdf';
        $showHistory = $isInventoryHub && ($movementHistory ?? null) !== null && request('view') === 'history';
        $showReplacementArrived = $isInventoryHub && request('view') === 'replacement';
        $selectable = $canTransfer && ! $showHistory && ! $showReplacementArrived;
        $acquisitionReady = \App\Support\EquipmentAcquisition::ready();
        $acquisitionSuppliers = \App\Support\EquipmentAcquisition::supplierOptions();
        $equipmentBrands = \App\Support\EquipmentBrands::options();
        $equipmentModels = \App\Support\EquipmentModels::options();
        $acquisitionPeople = ($isStockPage || $isInventoryHub) ? \App\Support\Custodians::assignable() : collect();
        $transferNeedsApproval = $canTransfer && \App\Support\TransferRequests::requiresApproval();
        $pendingTransferIds = $canTransfer ? \App\Support\TransferRequests::pendingEquipmentIds() : [];
        $pendingTransferCount = $canTransfer ? \App\Support\TransferRequests::pendingCount() : 0;
        $transferRequestsUrl = $inAdminPortal ? '/admin/inventory/transfer-requests' : '/maintenance/equipment/transfer-requests';
        $transferPeople = $canTransfer ? $acquisitionPeople : collect();
        $transferDepartments = $canTransfer ? \App\Support\Departments::options() : collect();
        $replacementCandidates = $isInventoryHub ? \App\Support\EquipmentAcquisition::replacementCandidates() : collect();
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

    <div class="space-y-3">
        @php
            $hasActiveSearch = request()->filled('search');
            $hasActiveStatus = request()->filled('status');
            $hasActiveCategory = request()->filled('category');
            $hasActiveRoom = ! $isStockPage && request()->filled('room');
            $hasActiveCondition = request()->filled('condition');
            $hasActiveDateFrom = request()->filled('date_from');
            $hasActiveDateTo = request()->filled('date_to');
            $hasActiveDate = $hasActiveDateFrom || $hasActiveDateTo;
            $hasActiveEditedFrom = request()->filled('edited_from');
            $hasActiveEditedTo = request()->filled('edited_to');
            $hasActiveEditedDate = $hasActiveEditedFrom || $hasActiveEditedTo;
            $activeSort = in_array((string) request('sort', ''), ['created_desc', 'updated_desc', 'created_asc'], true)
                ? (string) request('sort')
                : '';
            $hasActiveSort = $activeSort !== '';
            $sortLabels = [
                'created_desc' => 'Recently Added',
                'updated_desc' => 'Recently Edited',
                'created_asc' => 'Oldest Added',
            ];
            $secondaryFilterCount = ($hasActiveCategory ? 1 : 0)
                + ($hasActiveRoom ? 1 : 0)
                + ($hasActiveCondition ? 1 : 0)
                + ($hasActiveDate ? 1 : 0)
                + ($hasActiveEditedDate ? 1 : 0)
                + ($hasActiveSort ? 1 : 0);
            $hasActiveFilters = $hasActiveSearch
                || $hasActiveStatus
                || $hasActiveCategory
                || $hasActiveRoom
                || $hasActiveCondition
                || $hasActiveDate
                || $hasActiveEditedDate
                || $hasActiveSort;

            $openBalanceReports = $openBalance['reports'] ?? [];
            $openBalancePending = (int) (($openBalance['totals']['pending_stock'] ?? 0));
            $openBalancePendingReplacement = (int) (($openBalance['totals']['pending_replacement'] ?? 0));
            $showOpenBalanceBtn = $isInventoryHub && $canManage && ! empty($openBalanceReports);

            $exportQuery = http_build_query(request()->only(['search', 'category', 'condition', 'status', 'room', 'date_from', 'date_to', 'edited_from', 'edited_to', 'sort']));
            $inventoryUrl = $inAdminPortal ? url('/admin/inventory') : url('/maintenance/equipment/inventory');
            $addEquipmentUrl = $inAdminPortal ? url('/admin/inventory/create') : $inventoryUrl;
            $disposalUrl = $inAdminPortal ? url('/admin/disposal') : url('/maintenance/disposal');
            $historyUrl = $inAdminPortal ? url('/admin/equipment/history') : url('/maintenance/equipment/history');
            $qrToolsUrl = url('/admin/qr-tools');
        @endphp

        <!-- COMPACT PAGE HEADER -->
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex min-w-0 items-center gap-2">
                <h1 class="truncate text-lg font-semibold tracking-tight text-slate-900">
                    {{ $isStockPage ? 'Equipment in Storage' : 'Equipment Inventory' }}
                </h1>
                <span class="inline-flex shrink-0 items-center rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600">
                    {{ number_format($equipment->total()) }} {{ \Illuminate\Support\Str::plural('item', $equipment->total()) }}
                </span>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if ($selectable)
                    <button
                        type="button"
                        id="inventoryInlineTransferBtn"
                        onclick="openInventoryTransferSelectedModal()"
                        class="hidden inline-flex h-9 items-center gap-1.5 rounded-lg border border-sky-200 bg-sky-50 px-3 text-xs font-semibold text-sky-800 transition hover:bg-sky-100"
                    >
                        <i data-lucide="map-pin-house" class="h-3.5 w-3.5 text-sky-600"></i>
                        <span>{{ $isStockPage ? 'Deploy selected' : 'Deploy / Transfer selected' }}</span>
                        <span id="inventoryInlineTransferCount" class="inline-flex min-w-[1.2rem] items-center justify-center rounded-full bg-sky-700 px-1.5 py-0.5 text-[10px] font-bold text-white">0</span>
                    </button>
                @endif
                @if ($isStockPage)
                    <div class="relative">
                        <button
                            type="button"
                            id="inventoryToolsMenuBtn"
                            onclick="toggleEqMenu(this, 'inventoryToolsMenu', event)"
                            aria-haspopup="menu"
                            aria-expanded="false"
                            class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 hover:text-slate-900"
                        >
                            <i data-lucide="more-horizontal" class="h-4 w-4 text-slate-500"></i>
                            <span>Actions</span>
                            <span id="inventoryToolsBadge" class="{{ $pendingTransferCount > 0 ? '' : 'hidden' }} inline-flex min-w-[1.15rem] items-center justify-center rounded-full bg-slate-900 px-1.5 py-0.5 text-[10px] font-bold leading-none text-white">{{ $pendingTransferCount }}</span>
                            <i data-lucide="chevron-down" class="h-3.5 w-3.5 text-slate-400"></i>
                        </button>

                        <div
                            id="inventoryToolsMenu"
                            data-eq-menu
                            role="menu"
                            class="fixed z-[90] hidden w-60 rounded-xl border border-slate-200 bg-white p-1.5 shadow-xl shadow-slate-950/10"
                        >
                            @if ($canTransfer)
                                @if (! $showHistory && ! $showReplacementArrived)
                                    <button
                                        type="button"
                                        role="menuitem"
                                        id="inventoryTransferSelectedBtn"
                                        onclick="closeEqMenus(); openInventoryTransferSelectedModal()"
                                        disabled
                                        class="flex w-full items-center justify-between gap-2 rounded-lg px-2.5 py-1.5 text-left text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-950 disabled:cursor-not-allowed disabled:opacity-45"
                                    >
                                        <span class="inline-flex items-center gap-2">
                                            <i data-lucide="check-square" class="h-3.5 w-3.5 text-slate-400"></i>
                                            Deploy selected
                                        </span>
                                        <span id="inventoryTransferSelectedCount" class="inline-flex min-w-[1.2rem] items-center justify-center rounded-full bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold text-slate-700">0</span>
                                    </button>
                                    @if ($canManage)
                                        <button
                                            type="button"
                                            role="menuitem"
                                            id="inventoryDisposeSelectedBtn"
                                            onclick="closeEqMenus(); openInventoryDisposeSelectedModal()"
                                            disabled
                                            class="flex w-full items-center justify-between gap-2 rounded-lg px-2.5 py-1.5 text-left text-xs font-medium text-rose-700 transition hover:bg-rose-50 disabled:cursor-not-allowed disabled:opacity-45"
                                        >
                                            <span class="inline-flex items-center gap-2">
                                                <i data-lucide="archive-x" class="h-3.5 w-3.5 text-rose-500"></i>
                                                Dispose selected
                                            </span>
                                            <span id="inventoryDisposeSelectedCount" class="inline-flex min-w-[1.2rem] items-center justify-center rounded-full bg-rose-100 px-1.5 py-0.5 text-[10px] font-bold text-rose-700">0</span>
                                        </button>
                                    @endif
                                    <button
                                        type="button"
                                        role="menuitem"
                                        onclick="closeEqMenus(); openInventoryTransferAllModal()"
                                        @if (empty($stockTransferIds ?? [])) disabled @endif
                                        class="flex w-full items-center gap-2 rounded-lg px-2.5 py-1.5 text-left text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-950 disabled:cursor-not-allowed disabled:opacity-45"
                                    >
                                        <i data-lucide="arrow-right-from-line" class="h-3.5 w-3.5 text-sky-600"></i>
                                        <span>Deploy all filtered</span>
                                    </button>
                                    <div class="my-1 border-t border-slate-100"></div>
                                @endif
                                <a
                                    href="{{ $transferRequestsUrl }}"
                                    role="menuitem"
                                    class="flex w-full items-center justify-between gap-2 rounded-lg px-2.5 py-1.5 text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-950"
                                >
                                    <span class="inline-flex items-center gap-2">
                                        <i data-lucide="shield-check" class="h-3.5 w-3.5 text-slate-400"></i>
                                        Transfer requests
                                    </span>
                                    @if ($pendingTransferCount > 0)
                                        <span class="inline-flex min-w-[1.2rem] items-center justify-center rounded-full bg-amber-500 px-1.5 py-0.5 text-[10px] font-bold text-white">{{ $pendingTransferCount }}</span>
                                    @endif
                                </a>
                            @endif
                            <a
                                href="{{ $inventoryExportPdfUrl }}?{{ $exportQuery }}"
                                role="menuitem"
                                class="flex w-full items-center gap-2 rounded-lg px-2.5 py-1.5 text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-950"
                            >
                                <i data-lucide="file-down" class="h-3.5 w-3.5 text-slate-400"></i>
                                <span>Export PDF</span>
                            </a>
                        </div>
                    </div>
                @else
                    <div class="relative">
                        <button
                            type="button"
                            id="allEquipmentUtilitiesBtn"
                            onclick="toggleEqMenu(this, 'allEquipmentUtilitiesMenu', event)"
                            aria-haspopup="menu"
                            aria-expanded="false"
                            class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 hover:text-slate-900"
                        >
                            <i data-lucide="more-horizontal" class="h-4 w-4 text-slate-500"></i>
                            <span>Actions</span>
                            @if ($showOpenBalanceBtn && $openBalancePending > 0)
                                <span class="inline-flex min-w-[1.15rem] items-center justify-center rounded-full bg-amber-600 px-1.5 py-0.5 text-[10px] font-bold leading-none text-white">{{ $openBalancePending }}</span>
                            @endif
                            <i data-lucide="chevron-down" class="h-3.5 w-3.5 text-slate-400"></i>
                        </button>

                        <div
                            id="allEquipmentUtilitiesMenu"
                            data-eq-menu
                            role="menu"
                            class="fixed z-[90] hidden w-60 rounded-xl border border-slate-200 bg-white p-1.5 shadow-xl shadow-slate-950/10"
                        >
                            @if ($canTransfer && ! $showHistory && ! $showReplacementArrived)
                                <button
                                    type="button"
                                    role="menuitem"
                                    id="inventoryTransferSelectedBtn"
                                    onclick="closeEqMenus(); openInventoryTransferSelectedModal()"
                                    disabled
                                    class="flex w-full items-center justify-between gap-2 rounded-lg px-2.5 py-1.5 text-left text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-950 disabled:cursor-not-allowed disabled:opacity-45"
                                >
                                    <span class="inline-flex items-center gap-2">
                                        <i data-lucide="map-pin-house" class="h-3.5 w-3.5 text-slate-400"></i>
                                        Deploy / Transfer selected
                                    </span>
                                    <span id="inventoryTransferSelectedCount" class="inline-flex min-w-[1.2rem] items-center justify-center rounded-full bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold text-slate-700">0</span>
                                </button>
                                <button
                                    type="button"
                                    role="menuitem"
                                    onclick="closeEqMenus(); openInventoryTransferAllModal()"
                                    @if (empty($stockTransferIds ?? [])) disabled @endif
                                    class="flex w-full items-center gap-2 rounded-lg px-2.5 py-1.5 text-left text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-950 disabled:cursor-not-allowed disabled:opacity-45"
                                >
                                    <i data-lucide="map-pin-house" class="h-3.5 w-3.5 text-sky-600"></i>
                                    <span>Deploy / Transfer all filtered</span>
                                </button>
                                <a
                                    href="{{ $transferRequestsUrl }}"
                                    role="menuitem"
                                    class="flex w-full items-center justify-between gap-2 rounded-lg px-2.5 py-1.5 text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-950"
                                >
                                    <span class="inline-flex items-center gap-2">
                                        <i data-lucide="shield-check" class="h-3.5 w-3.5 text-slate-400"></i>
                                        Transfer requests
                                    </span>
                                    @if ($pendingTransferCount > 0)
                                        <span class="inline-flex min-w-[1.2rem] items-center justify-center rounded-full bg-amber-500 px-1.5 py-0.5 text-[10px] font-bold text-white">{{ $pendingTransferCount }}</span>
                                    @endif
                                </a>
                                <div class="my-1 border-t border-slate-100"></div>
                            @endif
                            @if ($showOpenBalanceBtn)
                                <button
                                    type="button"
                                    role="menuitem"
                                    onclick="closeEqMenus(); openInventoryOpenBalanceModal()"
                                    class="flex w-full items-center justify-between gap-2 rounded-lg px-2.5 py-1.5 text-left text-xs font-medium text-amber-800 transition hover:bg-amber-50"
                                >
                                    <span class="inline-flex items-center gap-2">
                                        <i data-lucide="scale" class="h-3.5 w-3.5 text-amber-600"></i>
                                        RR ready to stock
                                    </span>
                                    @if ($openBalancePending > 0)
                                        <span class="inline-flex min-w-[1.2rem] items-center justify-center rounded-full bg-amber-600 px-1.5 py-0.5 text-[10px] font-bold text-white">{{ $openBalancePending }}</span>
                                    @endif
                                </button>
                                <div class="my-1 border-t border-slate-100"></div>
                            @endif
                            <a
                                href="{{ $inventoryExportPdfUrl }}?{{ $exportQuery }}"
                                role="menuitem"
                                class="flex w-full items-center gap-2 rounded-lg px-2.5 py-1.5 text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-950"
                            >
                                <i data-lucide="file-down" class="h-3.5 w-3.5 text-slate-400"></i>
                                <span>Export PDF</span>
                            </a>
                            @if ($inAdminPortal)
                                <a
                                    href="{{ $qrToolsUrl }}"
                                    role="menuitem"
                                    class="flex w-full items-center gap-2 rounded-lg px-2.5 py-1.5 text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-950"
                                >
                                    <i data-lucide="qr-code" class="h-3.5 w-3.5 text-slate-400"></i>
                                    <span>Batch QR / Tagging</span>
                                </a>
                            @endif
                            <a
                                href="{{ $inventoryUrl }}"
                                role="menuitem"
                                class="flex w-full items-center gap-2 rounded-lg px-2.5 py-1.5 text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-950"
                            >
                                <i data-lucide="warehouse" class="h-3.5 w-3.5 text-slate-400"></i>
                                <span>Equipment in Storage</span>
                            </a>
                            <a
                                href="{{ $historyUrl }}"
                                role="menuitem"
                                class="flex w-full items-center gap-2 rounded-lg px-2.5 py-1.5 text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-950"
                            >
                                <i data-lucide="history" class="h-3.5 w-3.5 text-slate-400"></i>
                                <span>Equipment History</span>
                            </a>
                            <div class="my-1 border-t border-slate-100"></div>
                            <a
                                href="{{ $disposalUrl }}"
                                role="menuitem"
                                class="flex w-full items-center gap-2 rounded-lg px-2.5 py-1.5 text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-950"
                            >
                                <i data-lucide="archive-x" class="h-3.5 w-3.5 text-slate-400"></i>
                                <span>Equipment Disposal</span>
                            </a>
                        </div>
                    </div>

                    @if ($canManage)
                        <button
                            type="button"
                            onclick="openAddEquipmentModal()"
                            class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#0025cc] px-3.5 text-xs font-semibold text-white shadow-sm transition hover:bg-blue-800 disabled:cursor-not-allowed disabled:opacity-50"
                            @if (!($defaultStorageRoomId ?? null)) disabled @endif
                        >
                            <i data-lucide="plus" class="h-4 w-4"></i>
                            <span>Add equipment</span>
                        </button>
                    @endif
                @endif
            </div>
        </div>

        @if ($isStockPage && ! $canManage)
            <div class="flex items-start gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-700">
                <i data-lucide="info" class="mt-0.5 h-4 w-4 shrink-0 text-slate-400"></i>
                <p>
                    Deploy equipment in storage to a room, a person or a department from here.
                    @if ($transferNeedsApproval)
                        Each transfer is sent to the Administrator for approval first.
                    @endif
                    Adding and new inventory items are done by the Administrator. You can update condition and inventory status, and dispose Defective or Damaged equipment.
                </p>
            </div>
        @endif
        @if ($isStockPage && $canManage && !($defaultStorageRoomId ?? null))
            <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                Create a storage room (room type <span class="font-semibold">Storage / Stockroom</span>) before adding equipment to inventory.
            </div>
        @endif

        <!-- DASHBOARD CARDS -->
        @if ($isStockPage)
            @php
                $stockMonthlyHint = $equipmentMonthlyPercentage === null
                    ? 'New activity vs last month'
                    : (($equipmentMonthlyPercentage > 0 ? '+' : '') . number_format($equipmentMonthlyPercentage, 2) . '% vs last month');
            @endphp
        @else
            @php
                $equipmentMonthlyHint = $equipmentMonthlyPercentage === null
                    ? 'New activity vs last month'
                    : (($equipmentMonthlyPercentage > 0 ? '+' : '') . number_format($equipmentMonthlyPercentage, 2) . '% vs last month');
            @endphp
        @endif

        <!-- FILTER SECTION 
        <div class="rounded-2xl border border-slate-200 bg-white p-5">
            <form data-auto-filter method="GET">
                <div class="grid grid-cols-1 gap-4 lg:grid-cols-5">
                    <div class="lg:col-span-2">
                        <input
                            type="text"
                            name="search"
                            value="{{ request('search') }}"
                            placeholder="Search equipment..."
                            class="w-full rounded-xl border border-slate-300 px-4 py-3 text-black focus:ring-2 focus:ring-blue-500"
                        />
                    </div>

                    <div>
                        <select
                            name="category"
                            class="w-full rounded-xl border border-slate-300 px-4 py-3 text-black"
                        >
                            <option value="">All Classifications</option>

                            @foreach ($categories as $category)
                                <option
                                    value="{{ $category->equipment_category_id }}"
                                    {{
                                        request("category") ==
                                        $category->equipment_category_id
                                            ? "selected"
                                            : ""
                                    }}
                                >
                                    {{ $category->equipment_category_name }}
                                </option>

                            @endforeach
                        </select>
                    </div>

                    <div>
                        <select
                            name="room"
                            class="w-full rounded-xl border border-slate-300 px-4 py-3 text-black"
                        >
                            <option value="">All Rooms</option>

                            @foreach ($rooms as $room)
                                <option
                                    value="{{ $room->room_id }}"
                                    {{
                                        request("room") == $room->room_id
                                            ? "selected"
                                            : ""
                                    }}
                                >
                                    {{ $room->room_name }}
                                </option>

                            @endforeach
                        </select>
                    </div>

                    <div>
                        <select
                            name="status"
                            class="w-full rounded-xl border border-slate-300 px-4 py-3 text-black"
                        >
                            <option value="">All Status</option>
                            @foreach (\App\Support\EquipmentInventoryStatuses::ALL as $statusValue)
                                <option value="{{ $statusValue }}" @selected(request('status') === $statusValue)>
                                    {{ \App\Support\EquipmentInventoryStatuses::display($statusValue) }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="mt-4 flex justify-end">
                    <button
                        type="submit"
                        class="rounded-xl bg-blue-600 px-6 py-3 font-semibold text-white hover:bg-blue-700"
                    >
                        Search
                    </button>
                </div>
            </form>
        </div>-->

        @if ($isInventoryHub)
            @php
                $replacementArrivedCount = (int) ($pendingReplacementReceivableCount ?? ($pendingReplacementLines ?? collect())->count());
                $viewTabs = [
                    'all' => [
                        'label' => 'All equipment',
                        'icon' => 'layers',
                        'count' => $equipment->total(),
                        'url' => request()->fullUrlWithQuery(['view' => null, 'history' => null, 'history_search' => null, 'history_page' => null]),
                    ],
                    'replacement' => [
                        'label' => 'Replacement arrived',
                        'icon' => 'package-check',
                        'count' => $replacementArrivedCount,
                        'url' => request()->fullUrlWithQuery(['view' => 'replacement', 'page' => null, 'history' => null, 'history_search' => null, 'history_page' => null]),
                    ],
                    'history' => [
                        'label' => 'Movement history',
                        'icon' => 'history',
                        'count' => $movementCounts['all'] ?? 0,
                        'url' => request()->fullUrlWithQuery(['view' => 'history', 'page' => null]),
                    ],
                ];
                $activeViewTab = $showHistory ? 'history' : ($showReplacementArrived ? 'replacement' : 'all');
            @endphp
            <div id="inventory-tables" class="-mb-3 flex scroll-mt-24 items-center">
                <div class="inline-flex rounded-xl bg-slate-100 p-1" role="tablist" aria-label="Inventory view">
                    @foreach ($viewTabs as $tabKey => $tab)
                        <a
                            href="{{ $tab['url'] }}#inventory-tables"
                            role="tab"
                            aria-selected="{{ $activeViewTab === $tabKey ? 'true' : 'false' }}"
                            class="inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-medium transition {{ $activeViewTab === $tabKey ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-800' }}"
                        >
                            <i data-lucide="{{ $tab['icon'] }}" class="h-4 w-4"></i>
                            {{ $tab['label'] }}
                            <span class="rounded-full px-1.5 text-[11px] font-semibold {{ $activeViewTab === $tabKey ? 'bg-slate-100 text-slate-600' : 'bg-white text-slate-500' }}">{{ number_format($tab['count']) }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif

        @if ($showReplacementArrived)
            @include('maintenance-personnel.equipment.partials.inventory-replacement-arrived')
        @elseif (! $showHistory)
        <!-- EQUIPMENT TABLE -->
        <div
            class="overflow-hidden rounded-2xl border border-slate-200 bg-white"
        >
            <div class="overflow-x-auto">

                {{-- ===================================================== --}}
                {{-- CONSOLIDATED FILTER BAR + COLLAPSIBLE SECONDARY PANEL --}}
                {{-- ===================================================== --}}

                @php
                    $statusOptions = $isStockPage
                        ? [
                            '' => ['label' => 'All statuses', 'count' => null],
                            \App\Support\EquipmentInventoryStatuses::ACTIVE => ['label' => \App\Support\EquipmentInventoryStatuses::IN_STOCK_LABEL, 'count' => null],
                            \App\Support\EquipmentInventoryStatuses::UNDER_MAINTENANCE => ['label' => \App\Support\EquipmentInventoryStatuses::UNDER_MAINTENANCE, 'count' => null],
                            \App\Support\EquipmentInventoryStatuses::FOR_REPLACEMENT => ['label' => \App\Support\EquipmentInventoryStatuses::FOR_REPLACEMENT, 'count' => null],
                            \App\Support\EquipmentInventoryStatuses::REPLACED => ['label' => \App\Support\EquipmentInventoryStatuses::REPLACED, 'count' => null],
                            \App\Support\EquipmentInventoryStatuses::PENDING_DISPOSAL => ['label' => \App\Support\EquipmentInventoryStatuses::PENDING_DISPOSAL, 'count' => null],
                        ]
                        : [
                            '' => ['label' => 'All Status', 'count' => (int) ($totalEquipment ?? 0)],
                            \App\Support\EquipmentInventoryStatuses::ACTIVE => ['label' => \App\Support\EquipmentInventoryStatuses::AVAILABLE_LABEL, 'count' => (int) ($activeEquipment ?? 0)],
                            \App\Support\EquipmentInventoryStatuses::BORROWED => ['label' => \App\Support\EquipmentInventoryStatuses::BORROWED, 'count' => (int) ($borrowedEquipment ?? 0)],
                            \App\Support\EquipmentInventoryStatuses::UNDER_MAINTENANCE => ['label' => \App\Support\EquipmentInventoryStatuses::UNDER_MAINTENANCE, 'count' => (int) ($underMaintenanceEquipment ?? 0)],
                            \App\Support\EquipmentInventoryStatuses::FOR_REPLACEMENT => ['label' => \App\Support\EquipmentInventoryStatuses::FOR_REPLACEMENT, 'count' => (int) ($forReplacementEquipment ?? 0)],
                            \App\Support\EquipmentInventoryStatuses::REPLACED => ['label' => \App\Support\EquipmentInventoryStatuses::REPLACED, 'count' => (int) ($replacedEquipment ?? 0)],
                            \App\Support\EquipmentInventoryStatuses::PENDING_DISPOSAL => ['label' => \App\Support\EquipmentInventoryStatuses::PENDING_DISPOSAL, 'count' => null],
                            \App\Support\EquipmentInventoryStatuses::DISPOSED => ['label' => \App\Support\EquipmentInventoryStatuses::DISPOSED, 'count' => (int) ($disposedEquipment ?? 0)],
                        ];

                    $selectedCategoryName = $hasActiveCategory
                        ? optional($categories->firstWhere('equipment_category_id', (int) request('category')))->equipment_category_name
                        : null;
                    $selectedRoomName = $hasActiveRoom
                        ? optional($rooms->firstWhere('room_id', (int) request('room')))->room_name
                        : null;
                @endphp

                <div class="border-b border-slate-200 bg-white px-4 py-2.5">
                    <form
                        id="equipmentFilterForm"
                        method="GET"
                        action="{{ url()->current() }}"
                        class="space-y-2"
                    >
                        {{-- COMPACT SINGLE-ROW TOOLBAR (Search + Status + Filters toggle) --}}
                        <div class="flex flex-wrap items-center gap-2 lg:flex-nowrap">
                            {{-- SEARCH (submits on Enter) --}}
                            <div class="relative min-w-[200px] flex-1">
                                <i
                                    data-lucide="search"
                                    class="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400"
                                ></i>
                                <input
                                    type="search"
                                    name="search"
                                    value="{{ request('search') }}"
                                    placeholder="Search name, brand, asset tag, or serial…"
                                    class="h-9 w-full rounded-lg border border-slate-200 bg-slate-50/70 pl-9 pr-3 text-xs text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-slate-400 focus:bg-white focus:ring-2 focus:ring-slate-100"
                                >
                            </div>

                            {{-- PRIMARY FILTER: STATUS (auto-submits on change) --}}
                            <div class="relative w-full sm:w-48 lg:shrink-0">
                                <i
                                    data-lucide="list-filter"
                                    class="pointer-events-none absolute left-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400"
                                ></i>
                                <select
                                    name="status"
                                    aria-label="Filter by status"
                                    data-searchable="1"
                                    data-preserve-order="1"
                                    data-search-placeholder="Search status…"
                                    onchange="this.form.submit()"
                                    class="h-9 w-full appearance-none rounded-lg border border-slate-200 bg-white pl-8 pr-8 text-xs font-medium text-slate-700 outline-none transition focus:border-slate-400 focus:ring-2 focus:ring-slate-100"
                                >
                                    @foreach ($statusOptions as $statusValue => $statusOption)
                                        <option
                                            value="{{ $statusValue }}"
                                            @selected((string) request('status', '') === (string) $statusValue)
                                        >
                                            {{ $statusOption['label'] }}@if ($statusOption['count'] !== null) ({{ number_format($statusOption['count']) }})@endif
                                        </option>
                                    @endforeach
                                </select>
                                <i
                                    data-lucide="chevron-down"
                                    class="pointer-events-none absolute right-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400"
                                ></i>
                            </div>

                            {{-- CONDITION FILTER (outside collapsible, beside Status) --}}
                            <div class="relative shrink-0">
                                <select
                                    id="eqFilterCondition"
                                    name="condition"
                                    aria-label="Filter by condition"
                                    onchange="this.form.submit()"
                                    class="h-9 appearance-none rounded-lg border border-slate-200 bg-white pl-3 pr-8 text-xs font-semibold text-slate-700 outline-none transition hover:border-slate-300 focus:border-slate-400 focus:ring-2 focus:ring-slate-100"
                                >
                                    <option value="">All Conditions</option>
                                    @foreach (\App\Support\EquipmentConditions::FILTERABLE as $conditionValue)
                                        @if ($isStockPage && $conditionValue === 'Disposed')
                                            @continue
                                        @endif
                                        <option value="{{ $conditionValue }}" @selected(request('condition') === $conditionValue)>
                                            {{ \App\Support\EquipmentConditions::label($conditionValue) }}
                                        </option>
                                    @endforeach
                                </select>
                                <i data-lucide="chevron-down" class="pointer-events-none absolute right-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400"></i>
                            </div>

                            @if (! $isStockPage)
                                {{-- PLACEMENT FILTER (All / Equipment in Storage / Deployed Equipment) --}}
                                <div class="relative shrink-0">
                                    <select
                                        name="placement"
                                        aria-label="Filter by placement"
                                        onchange="this.form.submit()"
                                        class="h-9 appearance-none rounded-lg border border-slate-200 bg-white pl-3 pr-8 text-xs font-semibold text-slate-700 outline-none transition hover:border-slate-300 focus:border-slate-400 focus:ring-2 focus:ring-slate-100"
                                    >
                                        <option value="" @selected(! request()->filled('placement'))>All Placement</option>
                                        <option value="storage" @selected(request('placement') === 'storage')>Equipment in Storage</option>
                                        <option value="deployed" @selected(request('placement') === 'deployed')>Deployed Equipment</option>
                                    </select>
                                    <i data-lucide="chevron-down" class="pointer-events-none absolute right-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400"></i>
                                </div>
                            @endif

                            {{-- COMPACT FILTERS DRAWER TOGGLE --}}
                            <button
                                type="button"
                                id="eqSecondaryFiltersBtn"
                                onclick="toggleEqSecondaryFilters()"
                                aria-expanded="false"
                                aria-controls="eqSecondaryFiltersPanel"
                                class="inline-flex h-9 shrink-0 items-center gap-1.5 rounded-lg border px-3 text-xs font-semibold transition {{ $secondaryFilterCount > 0 ? 'border-blue-200 bg-blue-50/70 text-[#0025cc] hover:bg-blue-50' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50' }}"
                            >
                                <i data-lucide="sliders-horizontal" class="h-3.5 w-3.5"></i>
                                <span>Other Filters</span>
                                @if ($secondaryFilterCount > 0)
                                    <span class="inline-flex h-4 min-w-[1rem] items-center justify-center rounded-full bg-[#0025cc] px-1 text-[10px] font-bold leading-none text-white">{{ $secondaryFilterCount }}</span>
                                @endif
                            </button>
                        </div>

                        {{-- COMPACT COLLAPSIBLE FILTER DRAWER (Single submit path) --}}
                        <div
                            id="eqSecondaryFiltersPanel"
                            class="hidden space-y-3 rounded-lg border border-slate-200 bg-slate-50/80 p-3"
                        >
                            {{-- Row 1: Classification, Room (All Equipment), Sort by --}}
                            <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 {{ $isStockPage ? 'lg:grid-cols-2' : 'lg:grid-cols-3' }}">
                                {{-- CLASSIFICATION --}}
                                <div>
                                    <label for="eqFilterCategory" class="mb-1 block text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                                        Classification
                                    </label>
                                    <div class="relative">
                                        <select
                                            id="eqFilterCategory"
                                            name="category"
                                            data-searchable="1"
                                            data-search-placeholder="Search category…"
                                            class="h-9 w-full appearance-none rounded-lg border border-slate-200 bg-white pl-2.5 pr-8 text-xs text-slate-700 outline-none transition focus:border-slate-400 focus:ring-2 focus:ring-slate-100"
                                        >
                                            <option value="">All Classifications</option>
                                            @foreach ($categories as $category)
                                                <option
                                                    value="{{ $category->equipment_category_id }}"
                                                    @selected(request('category') == $category->equipment_category_id)
                                                >
                                                    {{ $category->equipment_category_name }}
                                                </option>
                                            @endforeach
                                        </select>
                                        <i data-lucide="chevron-down" class="pointer-events-none absolute right-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400"></i>
                                    </div>
                                </div>

                                {{-- ROOM (All Equipment only) --}}
                                @unless ($isStockPage)
                                    <div>
                                        <label for="eqFilterRoom" class="mb-1 block text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                                            Location / Room
                                        </label>
                                        <div class="relative">
                                            <select
                                                id="eqFilterRoom"
                                                name="room"
                                                data-searchable="1"
                                                data-search-placeholder="Search room…"
                                                class="h-9 w-full appearance-none rounded-lg border border-slate-200 bg-white pl-2.5 pr-8 text-xs text-slate-700 outline-none transition focus:border-slate-400 focus:ring-2 focus:ring-slate-100"
                                            >
                                                <option value="">All Rooms</option>
                                                @foreach ($rooms as $room)
                                                    <option
                                                        value="{{ $room->room_id }}"
                                                        @selected(request('room') == $room->room_id)
                                                    >
                                                        {{ \App\Support\RoomCategories::isStorageType($room->room_type ?? null) ? 'Storage · '.$room->room_name : $room->room_name }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            <i data-lucide="chevron-down" class="pointer-events-none absolute right-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400"></i>
                                        </div>
                                    </div>
                                @endunless

                                {{-- SORT BY / RECENCY --}}
                                <div>
                                    <label for="eqFilterSort" class="mb-1 block text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                                        Sort by
                                    </label>
                                    <div class="relative">
                                        <select
                                            id="eqFilterSort"
                                            name="sort"
                                            class="h-9 w-full appearance-none rounded-lg border border-slate-200 bg-white pl-2.5 pr-8 text-xs text-slate-700 outline-none transition focus:border-slate-400 focus:ring-2 focus:ring-slate-100"
                                        >
                                            <option value="" @selected($activeSort === '')>{{ $isStockPage ? 'Default (Recent returns & added)' : 'Default (Recently added)' }}</option>
                                            <option value="created_desc" @selected($activeSort === 'created_desc')>Recently Added</option>
                                            <option value="updated_desc" @selected($activeSort === 'updated_desc')>Recently Edited / Updated</option>
                                            <option value="created_asc" @selected($activeSort === 'created_asc')>Oldest Added</option>
                                        </select>
                                        <i data-lucide="chevron-down" class="pointer-events-none absolute right-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400"></i>
                                    </div>
                                </div>
                            </div>

                            {{-- Quick Recency Presets + Reset / Apply --}}
                            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200/80 pt-2.5">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Quick sort:</span>
                                    @foreach ($sortLabels as $sortKey => $sortLabel)
                                        <a
                                            href="{{ request()->fullUrlWithQuery(['sort' => $activeSort === $sortKey ? null : $sortKey, 'page' => null]) }}"
                                            class="inline-flex h-7 items-center rounded-full border px-2.5 text-[11px] font-semibold transition {{ $activeSort === $sortKey ? 'border-[#0025cc] bg-[#0025cc] text-white' : 'border-slate-200 bg-white text-slate-600 hover:border-slate-300 hover:bg-slate-100 hover:text-slate-900' }}"
                                        >
                                            {{ $sortLabel }}
                                        </a>
                                    @endforeach
                                </div>

                                <div class="flex items-center gap-2">
                                    @if ($hasActiveFilters)
                                        <a
                                            href="{{ url()->current() }}"
                                            class="inline-flex h-8 items-center gap-1 rounded-lg px-2.5 text-xs font-medium text-slate-600 transition hover:bg-slate-200/60 hover:text-slate-900"
                                        >
                                            <i data-lucide="rotate-ccw" class="h-3 w-3"></i>
                                            <span>Reset</span>
                                        </a>
                                    @endif
                                    <button
                                        type="submit"
                                        class="inline-flex h-8 items-center rounded-lg bg-[#0025cc] px-3.5 text-xs font-semibold text-white transition hover:bg-blue-800"
                                    >
                                        Apply filters
                                    </button>
                                </div>
                            </div>
                        </div>

                        {{-- COMPACT ACTIVE FILTER CHIPS --}}
                        @if ($hasActiveFilters)
                            <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                                <span class="font-medium text-slate-400">Active:</span>
                                @if ($hasActiveSearch)
                                    <a
                                        href="{{ request()->fullUrlWithQuery(['search' => null, 'page' => null]) }}"
                                        class="inline-flex items-center gap-1 rounded-full border border-slate-200 bg-slate-50 px-2 py-0.5 font-medium text-slate-700 transition hover:border-slate-300 hover:bg-slate-100"
                                    >
                                        <span>Search: "{{ \Illuminate\Support\Str::limit(request('search'), 24) }}"</span>
                                        <i data-lucide="x" class="h-3 w-3 text-slate-400"></i>
                                    </a>
                                @endif
                                @if ($hasActiveStatus)
                                    <a
                                        href="{{ request()->fullUrlWithQuery(['status' => null, 'page' => null]) }}"
                                        class="inline-flex items-center gap-1 rounded-full border border-slate-200 bg-slate-50 px-2 py-0.5 font-medium text-slate-700 transition hover:border-slate-300 hover:bg-slate-100"
                                    >
                                        <span>Status: {{ $statusOptions[request('status')]['label'] ?? request('status') }}</span>
                                        <i data-lucide="x" class="h-3 w-3 text-slate-400"></i>
                                    </a>
                                @endif
                                @if ($selectedCategoryName)
                                    <a
                                        href="{{ request()->fullUrlWithQuery(['category' => null, 'page' => null]) }}"
                                        class="inline-flex items-center gap-1 rounded-full border border-slate-200 bg-slate-50 px-2 py-0.5 font-medium text-slate-700 transition hover:border-slate-300 hover:bg-slate-100"
                                    >
                                        <span>Classification: {{ $selectedCategoryName }}</span>
                                        <i data-lucide="x" class="h-3 w-3 text-slate-400"></i>
                                    </a>
                                @endif
                                @if ($selectedRoomName)
                                    <a
                                        href="{{ request()->fullUrlWithQuery(['room' => null, 'page' => null]) }}"
                                        class="inline-flex items-center gap-1 rounded-full border border-slate-200 bg-slate-50 px-2 py-0.5 font-medium text-slate-700 transition hover:border-slate-300 hover:bg-slate-100"
                                    >
                                        <span>Room: {{ $selectedRoomName }}</span>
                                        <i data-lucide="x" class="h-3 w-3 text-slate-400"></i>
                                    </a>
                                @endif
                                @if ($hasActiveCondition)
                                    <a
                                        href="{{ request()->fullUrlWithQuery(['condition' => null, 'page' => null]) }}"
                                        class="inline-flex items-center gap-1 rounded-full border border-slate-200 bg-slate-50 px-2 py-0.5 font-medium text-slate-700 transition hover:border-slate-300 hover:bg-slate-100"
                                    >
                                        <span>Condition: {{ request('condition') }}</span>
                                        <i data-lucide="x" class="h-3 w-3 text-slate-400"></i>
                                    </a>
                                @endif
                                @if ($hasActiveDate)
                                    @php
                                        $dateFromLabel = $hasActiveDateFrom ? \Carbon\Carbon::parse(request('date_from'))->format('M j, Y') : null;
                                        $dateToLabel = $hasActiveDateTo ? \Carbon\Carbon::parse(request('date_to'))->format('M j, Y') : null;
                                        $dateChipLabel = match (true) {
                                            $dateFromLabel && $dateToLabel => $dateFromLabel . ' – ' . $dateToLabel,
                                            (bool) $dateFromLabel => 'From ' . $dateFromLabel,
                                            default => 'Until ' . $dateToLabel,
                                        };
                                    @endphp
                                    <a
                                        href="{{ request()->fullUrlWithQuery(['date_from' => null, 'date_to' => null, 'page' => null]) }}"
                                        class="inline-flex items-center gap-1 rounded-full border border-slate-200 bg-slate-50 px-2 py-0.5 font-medium text-slate-700 transition hover:border-slate-300 hover:bg-slate-100"
                                    >
                                        <span>Added: {{ $dateChipLabel }}</span>
                                        <i data-lucide="x" class="h-3 w-3 text-slate-400"></i>
                                    </a>
                                @endif
                                @if ($hasActiveEditedDate)
                                    @php
                                        $editedFromLabel = $hasActiveEditedFrom ? \Carbon\Carbon::parse(request('edited_from'))->format('M j, Y') : null;
                                        $editedToLabel = $hasActiveEditedTo ? \Carbon\Carbon::parse(request('edited_to'))->format('M j, Y') : null;
                                        $editedChipLabel = match (true) {
                                            $editedFromLabel && $editedToLabel => $editedFromLabel . ' – ' . $editedToLabel,
                                            (bool) $editedFromLabel => 'From ' . $editedFromLabel,
                                            default => 'Until ' . $editedToLabel,
                                        };
                                    @endphp
                                    <a
                                        href="{{ request()->fullUrlWithQuery(['edited_from' => null, 'edited_to' => null, 'page' => null]) }}"
                                        class="inline-flex items-center gap-1 rounded-full border border-slate-200 bg-slate-50 px-2 py-0.5 font-medium text-slate-700 transition hover:border-slate-300 hover:bg-slate-100"
                                    >
                                        <span>Edited: {{ $editedChipLabel }}</span>
                                        <i data-lucide="x" class="h-3 w-3 text-slate-400"></i>
                                    </a>
                                @endif
                                @if ($hasActiveSort)
                                    <a
                                        href="{{ request()->fullUrlWithQuery(['sort' => null, 'page' => null]) }}"
                                        class="inline-flex items-center gap-1 rounded-full border border-blue-200 bg-blue-50/70 px-2 py-0.5 font-medium text-[#0025cc] transition hover:bg-blue-100"
                                    >
                                        <span>Sort: {{ $sortLabels[$activeSort] ?? $activeSort }}</span>
                                        <i data-lucide="x" class="h-3 w-3 text-blue-500"></i>
                                    </a>
                                @endif
                            </div>
                        @endif
                    </form>
                </div>



                

                <table class="w-full text-left" @if ($selectable) id="inventoryStockTable" @endif>
                    <thead class="border-b border-slate-200 bg-slate-50/80">
                        <tr>
                            @if ($selectable)
                                <th class="w-10 px-3 py-2 text-center">
                                    <input
                                        type="checkbox"
                                        id="inventorySelectAllPage"
                                        class="h-4 w-4 rounded border-slate-300 text-slate-900 focus:ring-slate-400"
                                        onclick="toggleInventorySelectAllPage(this)"
                                        aria-label="Select all on this page"
                                    />
                                </th>
                            @endif
                            <th class="px-4 py-2 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                                Equipment
                            </th>

                            <th class="px-3.5 py-2 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                                Location
                            </th>

                            <th class="px-3.5 py-2 text-center text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                                Condition
                            </th>

                            <th class="px-3.5 py-2 text-center text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                                Status
                            </th>

                            <th class="px-3.5 py-2 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                                {{ $isStockPage ? 'Added' : 'Next maintenance' }}
                            </th>

                            <th class="w-32 px-4 py-2 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                                Actions
                            </th>
                        </tr>
                    </thead>

                    @php
                        $invVisibleIds = collect();
                        foreach (($equipment instanceof \Illuminate\Pagination\AbstractPaginator ? $equipment->items() : $equipment) as $visItem) {
                            if (!empty($visItem->equipment_id)) {
                                $invVisibleIds->push((int) $visItem->equipment_id);
                            }
                            if (!empty($visItem->grouped_members) && is_iterable($visItem->grouped_members)) {
                                foreach ($visItem->grouped_members as $visChild) {
                                    if (!empty($visChild->equipment_id)) {
                                        $invVisibleIds->push((int) $visChild->equipment_id);
                                    }
                                }
                            }
                        }
                        $invVisibleIds = $invVisibleIds->filter(fn ($id) => $id > 0)->unique()->values()->all();
                        $invHoldersByEq = \App\Support\PropertyAssignments::activeByEquipment($invVisibleIds);
                        $invBorrowersByEq = ($invVisibleIds !== [] && \Illuminate\Support\Facades\Schema::hasTable('borrowing_records_table'))
                            ? \Illuminate\Support\Facades\DB::table('borrowing_records_table')
                                ->whereIn('borrowing_equipment_id', $invVisibleIds)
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
                                $conditionClass = match ($item->equipment_condition_status ?? "") {
                                    "Good" => "bg-emerald-50 text-emerald-700 ring-emerald-200/80",
                                    "Under Maintenance" => "bg-amber-50 text-amber-700 ring-amber-200/80",
                                    "Critical" => "bg-orange-100 text-orange-800 ring-orange-200/80",
                                    "Defective" => "bg-orange-50 text-orange-700 ring-orange-200/80",
                                    "Damaged" => "bg-rose-50 text-rose-700 ring-rose-200/80",
                                    "Condemned" => "bg-red-100 text-red-800 ring-red-200/80",
                                    "Missing" => "bg-amber-100 text-amber-800 ring-amber-200/80",
                                    "Disposed" => "bg-slate-200 text-slate-700 ring-slate-300/80",
                                    default => "bg-slate-100 text-slate-600 ring-slate-200/80",
                                };
                                $conditionDotClass = \App\Support\EquipmentConditions::dotClasses($item->equipment_condition_status ?? null);

                                $inventoryClass = match ($item->equipment_inventory_status ?? "") {
                                    "Active" => "bg-emerald-50 text-emerald-700 ring-emerald-200/80",
                                    "Borrowed" => "bg-sky-50 text-sky-700 ring-sky-200/80",
                                    "Under Maintenance" => "bg-amber-50 text-amber-700 ring-amber-200/80",
                                    "For Replacement" => "bg-violet-50 text-violet-700 ring-violet-200/80",
                                    "Replaced" => "bg-blue-50 text-blue-700 ring-blue-200/80",
                                    "Pending Disposal" => "bg-amber-50 text-amber-700 ring-amber-200/80",
                                    "Disposed" => "bg-rose-50 text-rose-700 ring-rose-200/80",
                                    default => "bg-slate-100 text-slate-600 ring-slate-200/80",
                                };
                                $inventoryDotClass = match ($item->equipment_inventory_status ?? "") {
                                    "Active" => "bg-emerald-500",
                                    "Borrowed" => "bg-sky-500",
                                    "Under Maintenance", "Pending Disposal" => "bg-amber-500",
                                    "For Replacement" => "bg-violet-500",
                                    "Replaced" => "bg-blue-500",
                                    "Disposed" => "bg-rose-500",
                                    default => "bg-slate-400",
                                };

                                $placementZone = trim((string) (
                                    $item->equipment_placement_zone
                                    ?: $item->equipment_current_location
                                    ?: ''
                                ));
                                $isStorageStock = \App\Support\RoomCategories::isStorageType($item->room_type ?? null);
                                $placementLabel = $isStorageStock ? 'In Storage' : 'Deployed';
                                $placementClass = $isStorageStock
                                    ? 'bg-amber-50 text-amber-700 ring-amber-200/80'
                                    : 'bg-sky-50 text-sky-700 ring-sky-200/80';
                                $isStoresRow = \App\Support\EquipmentTrackingModes::isStores(
                                    $item->equipment_tracking_mode ?? null,
                                    isset($item->equipment_category_id) ? (int) $item->equipment_category_id : null,
                                    $item->equipment_category_name ?? null
                                );
                                $canDisposeRow = ! $isStoresRow
                                    && \App\Support\EquipmentConditions::isDisposable($item->equipment_condition_status ?? null)
                                    && ! in_array($item->equipment_inventory_status ?? '', [
                                        \App\Support\EquipmentInventoryStatuses::DISPOSED,
                                        \App\Support\EquipmentInventoryStatuses::PENDING_DISPOSAL,
                                    ], true);
                                $rowCondition = trim((string) ($item->equipment_condition_status ?? 'Good'));
                                $rowInvStatus = trim((string) ($item->equipment_inventory_status ?? ''));
                                $rowPendingTransfer = $canTransfer && isset($pendingTransferIds[(int) $item->equipment_id]);
                                $rowLockReason = null;
                                if (! empty($item->grouped_bulk)) {
                                    $rowLockReason = 'Grouped units — open View or Storage/Deployed to move individual units.';
                                } elseif ($rowPendingTransfer) {
                                    $rowLockReason = 'Awaiting transfer approval.';
                                } else {
                                    $rowLockReason = \App\Support\TransferLocks::reason($item, $openLoans ?? collect());
                                }
                                $rowIsDeployable = $rowLockReason === null;
                                $rowCanTransfer = $canTransfer && $rowIsDeployable;
                                $rowTransferLabel = $isStorageStock
                                    ? ($transferNeedsApproval ? 'Request deployment' : 'Deploy')
                                    : ($transferNeedsApproval ? 'Request transfer' : 'Transfer');
                                $rowTransferShort = $isStorageStock
                                    ? ($transferNeedsApproval ? 'Request' : 'Deploy')
                                    : ($transferNeedsApproval ? 'Request' : 'Transfer');
                                $rowCanEditStock = $canManage && $isInventoryHub && empty($item->grouped_bulk);
                                $rowCanMarkReplaced = $canManage && $rowInvStatus === 'For Replacement';
                                $rowCanAdminDispose = $canManage && $canDisposeRow;
                                $rowCanMaintEdit = $canEditStatus && empty($item->grouped_bulk);
                                $rowCanMaintDispose = $rowCanMaintEdit && $canDisposeRow;
                                $rowOnlyDeploy = $rowCanTransfer
                                    && ! $rowPendingTransfer
                                    && ! $rowCanEditStock
                                    && ! $rowCanMarkReplaced
                                    && ! $rowCanAdminDispose
                                    && ! $rowCanMaintEdit
                                    && ! $rowCanMaintDispose;
                                $rowOnlyDispose = ($rowCanAdminDispose || $rowCanMaintDispose)
                                    && ! $rowCanTransfer
                                    && ! $rowPendingTransfer
                                    && ! $rowCanEditStock
                                    && ! $rowCanMarkReplaced
                                    && ! $rowCanMaintEdit;
                                $rowHasMenu = ! $rowOnlyDeploy && ! $rowOnlyDispose && (
                                    $rowPendingTransfer
                                    || $rowCanTransfer
                                    || $rowCanEditStock
                                    || $rowCanMarkReplaced
                                    || $rowCanAdminDispose
                                    || $rowCanMaintEdit
                                    || $rowCanMaintDispose
                                );
                                $rowMenuId = 'eqRowMenu_' . (int) $item->equipment_id . '_' . $loop->index;
                                $groupedMembers = (! $isStockPage && is_array($item->grouped_members ?? null) && count($item->grouped_members) > 1)
                                    ? $item->grouped_members
                                    : [];
                                $isGroupedParent = count($groupedMembers) > 1;
                                $eqGroupKey = 'eq-grp-' . (int) $item->equipment_id . '-' . $loop->index;
                            @endphp
                            <tr class="align-middle transition-colors duration-150 hover:bg-slate-50/80" @if ($isGroupedParent) data-pkg-group-header="{{ $eqGroupKey }}" @endif>
                                @if ($selectable)
                                    <td class="px-3 py-3 text-center align-middle">
                                        @if ($rowLockReason !== null)
                                            <input
                                                type="checkbox"
                                                class="h-4 w-4 cursor-not-allowed rounded border-slate-200 opacity-40"
                                                disabled
                                                aria-label="{{ $rowLockReason }}"
                                                title="{{ $rowLockReason }}"
                                                data-tooltip="{{ $rowLockReason }}"
                                            />
                                        @else
                                        <input
                                            type="checkbox"
                                            class="inventory-stock-checkbox h-4 w-4 rounded border-slate-300 text-slate-900 focus:ring-slate-400"
                                            value="{{ (int) $item->equipment_id }}"
                                            data-name="{{ $item->equipment_name }}"
                                            data-tag="{{ $item->equipment_asset_tag }}"
                                            data-category="{{ $item->equipment_category_name }}"
                                            data-qty="{{ $item->equipment_quantity }}"
                                            data-status="{{ $item->equipment_inventory_status ?? '' }}"
                                            data-disposable="{{ $canDisposeRow ? '1' : '0' }}"
                                            onchange="syncInventoryTransferSelection()"
                                            aria-label="Select {{ $item->equipment_name }}"
                                        />
                                        @endif
                                    </td>
                                @endif
                                <td class="px-4 py-3 align-middle">
                                    <div class="flex items-center gap-2.5">
                                        @if ($isGroupedParent)
                                            <button
                                                type="button"
                                                onclick="toggleEqGroup('{{ $eqGroupKey }}', this)"
                                                aria-expanded="false"
                                                title="Expand {{ count($groupedMembers) }} unique units"
                                                class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-md text-slate-400 transition hover:bg-slate-200/70 hover:text-slate-800"
                                            >
                                                <i data-lucide="chevron-right" class="eq-group-chevron h-4 w-4 transition-transform duration-150"></i>
                                            </button>
                                        @endif
                                        <div class="flex h-8 w-8 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-white ring-1 ring-slate-200/80">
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
                                                    <span class="absolute inset-0 flex items-center justify-center bg-slate-950/0 transition group-hover:bg-slate-950/40">
                                                        <i data-lucide="expand" class="h-3 w-3 text-white opacity-0 transition group-hover:opacity-100"></i>
                                                    </span>
                                                </button>
                                            @else
                                                <span
                                                    class="inline-flex h-4 w-4 items-center justify-center [&_svg]:h-full [&_svg]:w-full"
                                                    data-equipment-layout-icon="{{ $item->equipment_name }}"
                                                ></span>
                                            @endif
                                        </div>
                                        <div class="flex min-w-0 flex-col">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="truncate text-[15px] font-semibold leading-snug text-slate-900">
                                                    {{ $item->equipment_name }}
                                                </span>
                                                @if ($isGroupedParent)
                                                    @php
                                                        $grpInStorage = (int) ($item->grouped_in_storage ?? 0);
                                                        $grpDeployed = (int) ($item->grouped_deployed ?? 0);
                                                    @endphp
                                                    @if ($grpInStorage > 0)
                                                        <span class="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-semibold leading-none text-amber-800 ring-1 ring-inset ring-amber-200/80">
                                                            {{ $grpDeployed > 0 ? ($grpInStorage . ' In Storage') : 'In Storage' }}
                                                        </span>
                                                    @endif
                                                    @if ($grpDeployed > 0)
                                                        <span class="inline-flex items-center rounded-full bg-sky-50 px-2 py-0.5 text-[11px] font-semibold leading-none text-sky-700 ring-1 ring-inset ring-sky-200/80">
                                                            {{ $grpInStorage > 0 ? ($grpDeployed . ' Deployed') : 'Deployed' }}
                                                        </span>
                                                    @endif
                                                @else
                                                    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-semibold leading-none ring-1 ring-inset {{ $placementClass }}">
                                                        {{ $placementLabel }}
                                                    </span>
                                                @endif
                                                @php $rowIsBorrowable = ! isset($item->equipment_is_borrowable) || (bool) $item->equipment_is_borrowable; @endphp
                                                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-semibold leading-none ring-1 ring-inset {{ $rowIsBorrowable ? 'bg-indigo-50 text-indigo-700 ring-indigo-200/80' : 'bg-slate-100 text-slate-600 ring-slate-200/80' }}">
                                                    {{ $rowIsBorrowable ? 'Borrowable' : 'Not borrowable' }}
                                                </span>
                                            </div>

                                            <div class="mt-0.5 flex flex-wrap items-center gap-x-1.5 text-xs leading-tight text-slate-500">
                                                <span class="font-mono text-xs text-slate-500">{{ \App\Support\EquipmentIdentity::unitTagLabel($item) ?: "No Asset Tag" }}</span>
                                                <span class="text-slate-300">·</span>
                                                <span>{{ $item->equipment_category_name ?: 'Uncategorized' }}</span>
                                                <span class="text-slate-300">·</span>
                                                <span>Qty {{ $item->equipment_quantity }}</span>
                                            </div>
                                        </div>
                                    </div>
                                </td>

                                <td class="px-3 py-3 align-middle">
                                    @php
                                        $itemEqId = (int) ($item->equipment_id ?? 0);
                                        $itemBorrower = $invBorrowersByEq[$itemEqId] ?? '';
                                        $itemHolder = $invHoldersByEq[$itemEqId] ?? null;
                                        $groupAssignedCnt = 0;
                                        $groupBorrowedCnt = 0;
                                        if ($isGroupedParent && !empty($groupedMembers)) {
                                            foreach ($groupedMembers as $gc) {
                                                $gcId = (int) ($gc->equipment_id ?? 0);
                                                if (!empty($invBorrowersByEq[$gcId])) {
                                                    $groupBorrowedCnt++;
                                                } elseif (!empty($invHoldersByEq[$gcId]['name'])) {
                                                    $groupAssignedCnt++;
                                                }
                                            }
                                        }
                                    @endphp
                                    @if ($isGroupedParent && is_array($item->grouped_rooms ?? null) && count($item->grouped_rooms) > 1)
                                        <p class="text-sm font-medium leading-tight text-slate-700">{{ count($item->grouped_rooms) }} locations</p>
                                        <p class="mt-0.5 truncate text-xs leading-tight text-slate-400" title="{{ implode(', ', $item->grouped_rooms) }}">
                                            {{ implode(', ', array_slice($item->grouped_rooms, 0, 2)) }}{{ count($item->grouped_rooms) > 2 ? ' +' . (count($item->grouped_rooms) - 2) : '' }}
                                        </p>
                                    @else
                                        <p class="text-sm font-medium leading-tight {{ filled($item->room_name) ? 'text-slate-700' : 'text-slate-400' }}">{{ $item->room_name ?: 'Unassigned' }}</p>
                                        @if ($placementZone !== '' && strcasecmp($placementZone, 'Holding') !== 0)
                                            <p class="mt-0.5 text-xs leading-tight text-slate-400">{{ $placementZone }}</p>
                                        @endif
                                    @endif
                                    @if ($isGroupedParent)
                                        @if ($groupBorrowedCnt > 0 || $groupAssignedCnt > 0)
                                            <div class="mt-1 flex flex-wrap items-center gap-1">
                                                @if ($groupBorrowedCnt > 0)
                                                    <span class="inline-flex items-center gap-1 rounded-full bg-sky-50 px-2 py-0.5 text-[10px] font-semibold text-sky-700 ring-1 ring-sky-200/70">
                                                        <i data-lucide="user" class="h-3 w-3 shrink-0"></i>
                                                        <span>{{ $groupBorrowedCnt }} borrowed</span>
                                                    </span>
                                                @endif
                                                @if ($groupAssignedCnt > 0)
                                                    <span class="inline-flex items-center gap-1 rounded-full bg-teal-50 px-2 py-0.5 text-[10px] font-semibold text-teal-700 ring-1 ring-teal-200/70">
                                                        <i data-lucide="user-check" class="h-3 w-3 shrink-0"></i>
                                                        <span>{{ $groupAssignedCnt }} assigned</span>
                                                    </span>
                                                @endif
                                            </div>
                                        @endif
                                    @elseif ($itemBorrower !== '')
                                        <span class="mt-1 inline-flex max-w-[180px] items-center gap-1 truncate rounded-full bg-sky-50 px-2 py-0.5 text-[10px] font-semibold text-sky-700 ring-1 ring-sky-200/70" title="Borrowed by {{ $itemBorrower }}">
                                            <i data-lucide="user" class="h-3 w-3 shrink-0"></i>
                                            <span class="truncate">Borrowed: {{ $itemBorrower }}</span>
                                        </span>
                                    @elseif (!empty($itemHolder['name']))
                                        <span class="mt-1 inline-flex max-w-[180px] items-center gap-1 truncate rounded-full bg-teal-50 px-2 py-0.5 text-[10px] font-semibold text-teal-700 ring-1 ring-teal-200/70" title="Assigned to {{ $itemHolder['name'] }}">
                                            <i data-lucide="user-check" class="h-3 w-3 shrink-0"></i>
                                            <span class="truncate">Assigned: {{ $itemHolder['name'] }}</span>
                                        </span>
                                    @endif
                                </td>

                                <td class="px-3 py-3 text-center align-middle">
                                    <span class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset {{ $conditionClass }}">
                                        <span class="h-1.5 w-1.5 rounded-full {{ $conditionDotClass }}"></span>
                                        {{ \App\Support\EquipmentConditions::label($item->equipment_condition_status) }}
                                    </span>
                                </td>

                                <td class="px-3 py-3 text-center align-middle">
                                    <span class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset {{ $inventoryClass }}">
                                        <span class="h-1.5 w-1.5 rounded-full {{ $inventoryDotClass }}"></span>
                                        {{ \App\Support\EquipmentInventoryStatuses::display($item->equipment_inventory_status, $isStockPage) }}
                                    </span>
                                </td>

                                <td class="whitespace-nowrap px-3 py-3 text-left align-middle">
                                    @if ($isStockPage)
                                        @php
                                            $stockedAt = $item->equipment_acquired_date ?: $item->equipment_purchase_date;
                                            $stockedDays = filled($stockedAt)
                                                ? (int) \Carbon\Carbon::parse($stockedAt)->startOfDay()->diffInDays(today(), false)
                                                : null;
                                            $returnedAt = $item->equipment_latest_returned_at ?? null;
                                        @endphp
                                        @if (filled($returnedAt))
                                            <p class="text-sm font-medium leading-tight text-slate-700">{{ \Carbon\Carbon::parse($returnedAt)->format('M j, Y') }}</p>
                                            <p class="mt-0.5 inline-flex items-center gap-1 text-xs font-semibold leading-tight text-sky-700">
                                                <span class="h-1.5 w-1.5 rounded-full bg-sky-500"></span>
                                                Returned from borrow
                                            </p>
                                        @elseif ($stockedDays !== null)
                                            <p class="text-sm font-medium leading-tight text-slate-700">{{ \Carbon\Carbon::parse($stockedAt)->format('M j, Y') }}</p>
                                            <p class="mt-0.5 text-xs leading-tight {{ $stockedDays > 90 ? 'font-medium text-amber-600' : 'text-slate-400' }}">
                                                @if ($stockedDays <= 0)
                                                    Added today
                                                @else
                                                    {{ $stockedDays }} {{ \Illuminate\Support\Str::plural('day', $stockedDays) }} in storage
                                                @endif
                                            </p>
                                        @else
                                            <span class="text-[13px] text-slate-400">Not recorded</span>
                                        @endif
                                    @elseif (filled($item->next_maintenance_date ?? null))
                                        @php
                                            $maintenanceOverdue = \App\Support\EquipmentNextMaintenance::isOverdue($item);
                                        @endphp
                                        <div class="flex items-center gap-1.5">
                                            <a
                                                href="{{ $inAdminPortal
                                                    ? url('/admin/operations/schedules').'?'.http_build_query(['q' => $item->equipment_name])
                                                    : url('/maintenance/schedules').'?'.http_build_query(['search' => $item->equipment_name]) }}"
                                                class="text-sm font-medium transition hover:text-[#0025cc] {{ $maintenanceOverdue ? 'text-rose-700' : 'text-slate-700' }}"
                                            >{{ \Carbon\Carbon::parse($item->next_maintenance_date)->format('M j, Y') }}</a>
                                            @if ($maintenanceOverdue)
                                                <span class="inline-flex items-center rounded-full bg-rose-50 px-1.5 py-0.5 text-[11px] font-semibold leading-none text-rose-700 ring-1 ring-inset ring-rose-200/80">Overdue</span>
                                            @endif
                                        </div>
                                    @else
                                        <span class="text-[13px] text-slate-400">No schedule</span>
                                    @endif
                                </td>

                                <td class="px-3 py-3 text-left align-middle">
                                    <div class="flex items-center justify-start gap-1">
                                        {{-- PRIMARY ROW ACTION --}}
                                        @php
                                            $parentModalPayload = \App\Support\LayoutEquipmentPayload::fromRow($item, $eqImageUrl($item->equipment_image));
                                            if ($isGroupedParent && !empty($groupedMembers)) {
                                                $parentModalPayload['unit_items'] = collect($groupedMembers)
                                                    ->map(fn ($gc) => \App\Support\LayoutEquipmentPayload::fromRow($gc, $eqImageUrl($gc->equipment_image ?? null)))
                                                    ->values()
                                                    ->all();
                                            }
                                        @endphp
                                        <button
                                            type="button"
                                            onclick='openEquipmentModal(@json($parentModalPayload))'
                                            class="inline-flex h-8 w-8 items-center justify-center rounded-md border border-slate-200 bg-white text-slate-600 transition hover:border-slate-300 hover:bg-slate-50 hover:text-slate-950"
                                            aria-label="View {{ $item->equipment_name }}"
                                            title="View details"
                                        >
                                            <i data-lucide="eye" class="h-4 w-4"></i>
                                        </button>

                                        @if ($rowOnlyDeploy)
                                            <button
                                                type="button"
                                                onclick="openInventoryTransferToModal(
                                                    {{ (int) $item->equipment_id }},
                                                    {{ json_encode($item->equipment_name) }},
                                                    {{ json_encode($item->room_name ?? '') }},
                                                    {{ json_encode($item->equipment_asset_tag ?? '') }},
                                                    {{ json_encode($item->equipment_tracking_mode ?? 'Individual') }},
                                                    {{ (int) ($item->equipment_quantity ?? 1) }}
                                                )"
                                                class="inline-flex h-8 items-center justify-center gap-1 rounded-md border border-sky-200 bg-sky-50/70 px-2.5 text-[13px] font-semibold text-sky-700 transition hover:border-sky-300 hover:bg-sky-100 hover:text-sky-900"
                                                aria-label="{{ $rowTransferLabel }} {{ $item->equipment_name }}"
                                                title="{{ $rowTransferLabel }}"
                                            >
                                                <i data-lucide="{{ $isStorageStock ? 'arrow-right-from-line' : 'map-pin-house' }}" class="h-3.5 w-3.5"></i>
                                                <span>{{ $rowTransferShort }}</span>
                                            </button>
                                        @elseif ($rowOnlyDispose)
                                            <button
                                                type="button"
                                                onclick="openInventoryDisposeModal(
                                                    {{ (int) $item->equipment_id }},
                                                    {{ json_encode($item->equipment_name) }},
                                                    {{ (int) ($item->equipment_room_id ?? 0) }},
                                                    {{ json_encode($item->equipment_asset_tag ?? '') }},
                                                    {{ json_encode($item->equipment_category_name ?? '') }},
                                                    {{ json_encode($item->equipment_quantity ?? 1) }}
                                                )"
                                                class="inline-flex h-8 items-center justify-center gap-1 rounded-md border border-rose-200 bg-rose-50/70 px-2.5 text-[13px] font-semibold text-rose-700 transition hover:border-rose-300 hover:bg-rose-100 hover:text-rose-900"
                                                aria-label="Dispose {{ $item->equipment_name }}"
                                                title="Send to Equipment Disposal"
                                            >
                                                <i data-lucide="archive-x" class="h-3.5 w-3.5"></i>
                                                <span>Dispose</span>
                                            </button>
                                        @elseif ($rowHasMenu)
                                            <button
                                                type="button"
                                                onclick="toggleEqMenu(this, '{{ $rowMenuId }}', event)"
                                                aria-haspopup="menu"
                                                aria-expanded="false"
                                                aria-label="More actions for {{ $item->equipment_name }}"
                                                title="More actions"
                                                class="inline-flex h-8 w-8 items-center justify-center rounded-md border border-slate-200 bg-white text-slate-500 transition hover:border-slate-300 hover:bg-slate-50 hover:text-slate-900"
                                            >
                                                <i data-lucide="more-horizontal" class="h-3.5 w-3.5"></i>
                                            </button>

                                            <div
                                                id="{{ $rowMenuId }}"
                                                data-eq-menu
                                                role="menu"
                                                class="fixed z-[90] hidden w-48 rounded-xl border border-slate-200 bg-white p-1.5 text-left shadow-xl shadow-slate-950/10"
                                            >
                                                @if ($rowPendingTransfer)
                                                    <a
                                                        href="{{ $transferRequestsUrl }}"
                                                        role="menuitem"
                                                        class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-xs font-medium text-amber-700 transition hover:bg-amber-50"
                                                    >
                                                        <i data-lucide="clock" class="h-3.5 w-3.5"></i>
                                                        <span>Awaiting approval</span>
                                                    </a>
                                                @elseif ($rowCanTransfer)
                                                    <button
                                                        type="button"
                                                        role="menuitem"
                                                        onclick="closeEqMenus(); openInventoryTransferToModal(
                                                            {{ (int) $item->equipment_id }},
                                                            {{ json_encode($item->equipment_name) }},
                                                            {{ json_encode($item->room_name ?? '') }},
                                                            {{ json_encode($item->equipment_asset_tag ?? '') }},
                                                            {{ json_encode($item->equipment_tracking_mode ?? 'Individual') }},
                                                            {{ (int) ($item->equipment_quantity ?? 1) }}
                                                        )"
                                                        class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-950"
                                                    >
                                                        <i data-lucide="{{ $isStorageStock ? 'arrow-right-from-line' : 'map-pin-house' }}" class="h-3.5 w-3.5 text-sky-600"></i>
                                                        <span>{{ $rowTransferLabel }}</span>
                                                    </button>
                                                @endif

                                                @if ($rowCanEditStock)
                                                    <button
                                                        type="button"
                                                        role="menuitem"
                                                        onclick="closeEqMenus(); openEditEquipmentModal(
                                                            '{{ $item->equipment_id }}',
                                                            '{{ $item->equipment_category_id }}',
                                                            '{{ $item->equipment_room_id }}',
                                                            '{{ $item->equipment_asset_tag }}',
                                                            '{{ $item->equipment_name }}',
                                                            '{{ $item->equipment_brand_name }}',
                                                            '{{ $item->equipment_model }}',
                                                            '{{ $item->equipment_serial_number }}',
                                                            '{{ $item->equipment_quantity }}',
                                                            '{{ $item->equipment_condition_status }}',
                                                            '{{ $item->equipment_inventory_status }}',
                                                            '{{ $item->equipment_purchase_date ? \Carbon\Carbon::parse($item->equipment_purchase_date)->format('Y-m-d') : '' }}',
                                                            '{{ $item->equipment_acquired_date ? \Carbon\Carbon::parse($item->equipment_acquired_date)->format('Y-m-d') : '' }}',
                                                            '{{ $item->equipment_purchase_cost ?? '' }}',
                                                            '{{ $item->equipment_warranty_expiration ? \Carbon\Carbon::parse($item->equipment_warranty_expiration)->format('Y-m-d') : '' }}',
                                                            '{{ $item->equipment_useful_life_years ?? '' }}',
                                                            {{ json_encode($eqImageUrl($item->equipment_image)) }},
                                                            {{ json_encode(\App\Support\EquipmentAcquisition::formPayload($item)) }},
                                                            {{ (isset($item->equipment_is_borrowable) ? (bool) $item->equipment_is_borrowable : true) ? 'true' : 'false' }}
                                                        )"
                                                        class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-950"
                                                    >
                                                        <i data-lucide="pencil" class="h-3.5 w-3.5 text-[#0025cc]"></i>
                                                        <span>Edit equipment</span>
                                                    </button>
                                                @endif

                                                @if ($rowCanMarkReplaced)
                                                    <button
                                                        type="button"
                                                        role="menuitem"
                                                        onclick="closeEqMenus(); openInventoryMarkReplacedModal(
                                                            {{ (int) $item->equipment_id }},
                                                            {{ json_encode($item->equipment_name) }}
                                                        )"
                                                        class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-950"
                                                    >
                                                        <i data-lucide="replace" class="h-3.5 w-3.5 text-blue-600"></i>
                                                        <span>Mark as replaced</span>
                                                    </button>
                                                @endif

                                                @if ($rowCanMaintEdit)
                                                    <button
                                                        type="button"
                                                        role="menuitem"
                                                        onclick="closeEqMenus(); openMaintenanceStatusModal(
                                                            {{ (int) $item->equipment_id }},
                                                            {{ json_encode($item->equipment_name) }},
                                                            {{ json_encode($item->equipment_condition_status ?? '') }},
                                                            {{ json_encode($item->equipment_inventory_status ?? '') }}
                                                        )"
                                                        class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-950"
                                                    >
                                                        <i data-lucide="pencil" class="h-3.5 w-3.5 text-[#0025cc]"></i>
                                                        <span>Edit status</span>
                                                    </button>
                                                @endif

                                                @if ($rowCanAdminDispose || $rowCanMaintDispose)
                                                    @if ($rowPendingTransfer || $rowCanTransfer || $rowCanEditStock || $rowCanMarkReplaced || $rowCanMaintEdit)
                                                        <div class="my-1 border-t border-slate-100"></div>
                                                    @endif
                                                    <button
                                                        type="button"
                                                        role="menuitem"
                                                        onclick="closeEqMenus(); openInventoryDisposeModal(
                                                            {{ (int) $item->equipment_id }},
                                                            {{ json_encode($item->equipment_name) }},
                                                            {{ (int) ($item->equipment_room_id ?? 0) }},
                                                            {{ json_encode($item->equipment_asset_tag ?? '') }},
                                                            {{ json_encode($item->equipment_category_name ?? '') }},
                                                            {{ json_encode($item->equipment_quantity ?? 1) }}
                                                        )"
                                                        class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-xs font-semibold text-rose-600 transition hover:bg-rose-50 hover:text-rose-700"
                                                    >
                                                        <i data-lucide="archive-x" class="h-3.5 w-3.5"></i>
                                                        <span>Dispose</span>
                                                    </button>
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                            @if ($isGroupedParent)
                                @foreach ($groupedMembers as $childIdx => $child)
                                    @php
                                        $childInStorage = \App\Support\RoomCategories::isStorageType($child->room_type ?? null);
                                        $childCondClass = \App\Support\EquipmentConditions::pillClasses($child->equipment_condition_status ?? null);
                                        $childCondDot = \App\Support\EquipmentConditions::dotClasses($child->equipment_condition_status ?? null);
                                        $childInvStatus = (string) ($child->equipment_inventory_status ?? 'Active');
                                        $childInvClass = match ($childInvStatus) {
                                            'Active' => 'bg-emerald-50 text-emerald-700 ring-emerald-200/80',
                                            'Borrowed' => 'bg-sky-50 text-sky-700 ring-sky-200/80',
                                            'Under Maintenance' => 'bg-amber-50 text-amber-700 ring-amber-200/80',
                                            'Missing' => 'bg-amber-100 text-amber-800 ring-amber-200/80',
                                            'For Replacement' => 'bg-violet-50 text-violet-700 ring-violet-200/80',
                                            'Pending Disposal', 'Disposed' => 'bg-rose-50 text-rose-700 ring-rose-200/80',
                                            default => 'bg-slate-100 text-slate-600 ring-slate-200/80',
                                        };
                                        $childInvDot = match ($childInvStatus) {
                                            'Active' => 'bg-emerald-500',
                                            'Borrowed' => 'bg-sky-500',
                                            'Under Maintenance', 'Missing' => 'bg-amber-500',
                                            'For Replacement' => 'bg-violet-500',
                                            'Pending Disposal', 'Disposed' => 'bg-rose-500',
                                            default => 'bg-slate-400',
                                        };
                                        $childCanDispose = $canManage
                                            && \App\Support\EquipmentConditions::isDisposable($child->equipment_condition_status ?? null)
                                            && ! in_array($childInvStatus, ['Disposed', 'Pending Disposal'], true)
                                            && ! isset($pendingDisposalIds[(int) $child->equipment_id]);
                                        $childLockReason = \App\Support\TransferLocks::reason($child, $openLoans);
                                        $childBrandModel = trim(($child->equipment_brand_name ?? '') . ' ' . ($child->equipment_model ?? ''));
                                    @endphp
                                    <tr
                                        data-eq-group-body="{{ $eqGroupKey }}"
                                        data-pkg-group-body="{{ $eqGroupKey }}"
                                        class="hidden border-t border-slate-100 bg-slate-50/75 align-middle transition-colors hover:bg-blue-50/40"
                                    >
                                        @if ($selectable)
                                            <td class="px-3 py-2.5 align-middle"></td>
                                        @endif
                                        <td class="relative py-2.5 pl-12 pr-4 align-middle">
                                            {{-- Tree connector lines matching Add to Inventory --}}
                                            <span
                                                aria-hidden="true"
                                                class="pointer-events-none absolute left-6 w-px bg-slate-200 {{ $loop->last ? 'top-0 h-1/2' : 'inset-y-0' }}"
                                            ></span>
                                            <span
                                                aria-hidden="true"
                                                class="pointer-events-none absolute left-6 top-1/2 h-px w-4 bg-slate-200"
                                            ></span>
                                            <div class="flex items-center gap-2.5">
                                                @if ($selectable)
                                                    @if ($childLockReason !== null)
                                                        <input type="checkbox" disabled class="h-4 w-4 shrink-0 cursor-not-allowed rounded border-slate-200 opacity-40" title="{{ $childLockReason }}" />
                                                    @else
                                                        <input
                                                            type="checkbox"
                                                            class="inventory-stock-checkbox h-4 w-4 shrink-0 rounded border-slate-300 text-slate-900 focus:ring-slate-400"
                                                            value="{{ (int) ($child->equipment_id ?? 0) }}"
                                                            data-name="{{ $child->equipment_name ?? '' }}"
                                                            data-tag="{{ $child->equipment_asset_tag ?? '' }}"
                                                            data-category="{{ $child->equipment_category_name ?? '' }}"
                                                            data-qty="{{ $child->equipment_quantity ?? 1 }}"
                                                            data-status="{{ $childInvStatus }}"
                                                            data-disposable="{{ $childCanDispose ? '1' : '0' }}"
                                                            onchange="syncInventoryTransferSelection()"
                                                        />
                                                    @endif
                                                @endif
                                                <div class="flex min-w-0 flex-col">
                                                    <div class="flex flex-wrap items-center gap-1.5">
                                                        <span class="font-mono text-xs font-semibold text-slate-800">
                                                            {{ ! empty($child->equipment_asset_tag) ? $child->equipment_asset_tag : ('Unit #' . ($childIdx + 1)) }}
                                                        </span>
                                                        <span class="inline-flex items-center rounded-full px-1.5 py-0.5 text-[10px] font-semibold ring-1 ring-inset {{ $childInStorage ? 'bg-amber-50 text-amber-800 ring-amber-200/80' : 'bg-sky-50 text-sky-700 ring-sky-200/80' }}">
                                                            {{ $childInStorage ? 'In Storage' : 'Deployed' }}
                                                        </span>
                                                    </div>
                                                    <div class="mt-0.5 flex flex-wrap items-center gap-x-2 text-[11px] text-slate-500">
                                                        @if ($childBrandModel !== '')
                                                            <span>{{ $childBrandModel }}</span>
                                                        @endif
                                                        @if (filled($child->equipment_serial_number ?? null))
                                                            <span class="font-mono text-slate-600">S/N: {{ $child->equipment_serial_number }}</span>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-3 py-2.5 align-middle text-xs font-medium text-slate-700">
                                            @php
                                                $childEqId = (int) ($child->equipment_id ?? 0);
                                                $childBorrower = $invBorrowersByEq[$childEqId] ?? '';
                                                $childHolder = $invHoldersByEq[$childEqId] ?? null;
                                            @endphp
                                            <div>{{ ! empty($child->room_name) ? $child->room_name : 'Unassigned' }}</div>
                                            @if ($childBorrower !== '')
                                                <span class="mt-1 inline-flex max-w-[170px] items-center gap-1 truncate rounded-full bg-sky-50 px-2 py-0.5 text-[10px] font-semibold text-sky-700 ring-1 ring-sky-200/70" title="Borrowed by {{ $childBorrower }}">
                                                    <i data-lucide="user" class="h-3 w-3 shrink-0"></i>
                                                    <span class="truncate">Borrowed: {{ $childBorrower }}</span>
                                                </span>
                                            @elseif (!empty($childHolder['name']))
                                                <span class="mt-1 inline-flex max-w-[170px] items-center gap-1 truncate rounded-full bg-teal-50 px-2 py-0.5 text-[10px] font-semibold text-teal-700 ring-1 ring-teal-200/70" title="Assigned to {{ $childHolder['name'] }}">
                                                    <i data-lucide="user-check" class="h-3 w-3 shrink-0"></i>
                                                    <span class="truncate">Assigned: {{ $childHolder['name'] }}</span>
                                                </span>
                                            @endif
                                        </td>
                                        <td class="px-3 py-2.5 text-center align-middle">
                                            <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $childCondClass }}">
                                                <span class="h-1.5 w-1.5 rounded-full {{ $childCondDot }}"></span>
                                                {{ \App\Support\EquipmentConditions::label($child->equipment_condition_status ?? 'Good') }}
                                            </span>
                                        </td>
                                        <td class="px-3 py-2.5 text-center align-middle">
                                            <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold ring-1 ring-inset {{ $childInvClass }}">
                                                <span class="h-1.5 w-1.5 rounded-full {{ $childInvDot }}"></span>
                                                {{ \App\Support\EquipmentInventoryStatuses::display($childInvStatus, $isStockPage) }}
                                            </span>
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-2.5 text-xs text-slate-400">
                                            {{ filled($child->next_maintenance_date ?? null) ? \Carbon\Carbon::parse($child->next_maintenance_date)->format('M j, Y') : 'No schedule' }}
                                        </td>
                                        <td class="px-3 py-2.5 align-middle">
                                            <div class="flex items-center gap-1">
                                                <button
                                                    type="button"
                                                    onclick='openEquipmentModal(@json(\App\Support\LayoutEquipmentPayload::fromRow($child, $eqImageUrl($child->equipment_image ?? null))))'
                                                    class="inline-flex h-7 w-7 items-center justify-center rounded-md border border-slate-200 bg-white text-slate-600 transition hover:border-slate-300 hover:bg-slate-50 hover:text-slate-950"
                                                    title="View unit details"
                                                >
                                                    <i data-lucide="eye" class="h-3.5 w-3.5"></i>
                                                </button>
                                                @if ($canManage && $childInvStatus !== 'Disposed')
                                                    <button
                                                        type="button"
                                                        onclick="openEditEquipmentModal(
                                                            {{ (int) $child->equipment_id }},
                                                            {{ json_encode($child->equipment_name) }},
                                                            {{ (int) ($child->equipment_category_id ?? 0) }},
                                                            {{ (int) ($child->equipment_room_id ?? 0) }},
                                                            {{ (int) ($child->equipment_quantity ?? 1) }},
                                                            {{ json_encode($child->equipment_condition_status ?? 'Good') }},
                                                            {{ json_encode($childInvStatus) }},
                                                            {{ json_encode($child->equipment_brand_name ?? '') }},
                                                            {{ json_encode($child->equipment_model ?? '') }},
                                                            {{ json_encode($child->equipment_serial_number ?? '') }},
                                                            {{ json_encode($child->equipment_asset_tag ?? '') }},
                                                            {{ json_encode($child->equipment_purchase_date ?? '') }},
                                                            {{ json_encode($child->equipment_purchase_cost ?? '') }},
                                                            {{ json_encode($child->equipment_warranty_expiration ?? '') }},
                                                            {{ json_encode($child->equipment_useful_life_years ?? '') }},
                                                            {{ json_encode($child->equipment_tracking_mode ?? 'Individual') }},
                                                            {{ ! isset($child->equipment_is_borrowable) || (bool) $child->equipment_is_borrowable ? 'true' : 'false' }}
                                                        )"
                                                        class="inline-flex h-7 w-7 items-center justify-center rounded-md border border-slate-200 bg-white text-slate-600 transition hover:border-slate-300 hover:bg-slate-50 hover:text-slate-950"
                                                        title="Edit unit"
                                                    >
                                                        <i data-lucide="pencil" class="h-3.5 w-3.5"></i>
                                                    </button>
                                                @endif
                                                @if ($canTransfer && $childLockReason === null && $childInvStatus !== 'Disposed')
                                                    <button
                                                        type="button"
                                                        onclick="openInventoryTransferToModal(
                                                            {{ (int) $child->equipment_id }},
                                                            {{ json_encode($child->equipment_name) }},
                                                            {{ json_encode($child->room_name ?? '') }},
                                                            {{ json_encode($child->equipment_asset_tag ?? '') }},
                                                            {{ json_encode($child->equipment_tracking_mode ?? 'Individual') }},
                                                            {{ (int) ($child->equipment_quantity ?? 1) }}
                                                        )"
                                                        class="inline-flex h-7 w-7 items-center justify-center rounded-md border border-sky-200 bg-sky-50 text-sky-700 transition hover:bg-sky-100"
                                                        title="{{ $childInStorage ? 'Deploy to room' : 'Transfer room' }}"
                                                    >
                                                        <i data-lucide="{{ $childInStorage ? 'arrow-right-from-line' : 'arrow-left-right' }}" class="h-3.5 w-3.5"></i>
                                                    </button>
                                                @endif
                                                @if ($childCanDispose)
                                                    <button
                                                        type="button"
                                                        onclick="openInventoryDisposeModal(
                                                            {{ (int) $child->equipment_id }},
                                                            {{ json_encode($child->equipment_name) }},
                                                            {{ (int) ($child->equipment_room_id ?? 0) }},
                                                            {{ json_encode($child->equipment_asset_tag ?? '') }},
                                                            {{ json_encode($child->equipment_category_name ?? '') }},
                                                            {{ json_encode($child->equipment_quantity ?? 1) }}
                                                        )"
                                                        class="inline-flex h-7 w-7 items-center justify-center rounded-md border border-rose-200 bg-rose-50 text-rose-600 transition hover:bg-rose-100"
                                                        title="Dispose unit"
                                                    >
                                                        <i data-lucide="archive-x" class="h-3.5 w-3.5"></i>
                                                    </button>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            @endif

                        @empty

                            <tr>

                                <td
                                    colspan="{{ $selectable ? 7 : 6 }}"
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
                                                data-lucide="{{
                                                    request()->filled('search')
                                                    || request()->filled('category')
                                                    || request()->filled('room')
                                                    || request()->filled('status')
                                                    || request()->filled('condition')
                                                        ? 'search-x'
                                                        : 'package-open'
                                                }}"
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
                                                || request()->filled('room')
                                                || request()->filled('status')
                                                || request()->filled('condition')

                                                    ? 'No matching equipment'

                                                    : 'No equipment yet'
                                            }}

                                        </h3>


                                        {{-- ================================================= --}}
                                        {{-- DESCRIPTION --}}
                                        {{-- ================================================= --}}

                                        <p
                                            class="mt-1.5 max-w-xs text-xs leading-5
                                                text-slate-400"
                                        >

                                            {{
                                                request()->filled('search')
                                                || request()->filled('category')
                                                || request()->filled('room')
                                                || request()->filled('status')
                                                || request()->filled('condition')

                                                    ? 'No equipment matches your current search or filters. Try adjusting them.'

                                                    : 'Equipment added to the inventory will appear here.'
                                            }}

                                        </p>


                                        {{-- ================================================= --}}
                                        {{-- CLEAR FILTERS --}}
                                        {{-- ONLY SHOW WHEN FILTERING --}}
                                        {{-- ================================================= --}}

                                        @if (
                                            request()->filled('search')
                                            || request()->filled('category')
                                            || request()->filled('room')
                                            || request()->filled('status')
                                            || request()->filled('condition')
                                        )

                                            <a
                                                href="{{ url()->current() }}"

                                                class="mt-5 inline-flex h-9 items-center gap-2
                                                    rounded-lg border border-slate-200
                                                    bg-white px-3.5
                                                    text-xs font-semibold text-slate-600
                                                    shadow-sm transition
                                                    hover:border-slate-300
                                                    hover:bg-slate-50
                                                    hover:text-slate-900"
                                            >

                                                <i
                                                    data-lucide="rotate-ccw"
                                                    class="h-3.5 w-3.5"
                                                ></i>

                                                Clear filters

                                            </a>

                                        @endif

                                    </div>

                                </td>

                            </tr>

                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- ===================================================== --}}
            {{-- PAGINATION --}}
            {{-- PLACE INSIDE EQUIPMENT TABLE CARD --}}
            {{-- DIRECTLY BELOW TABLE CONTAINER --}}
            {{-- ===================================================== --}}

            @if ($equipment->hasPages())

                <div
                    class="flex flex-col gap-2
                        border-t border-slate-200
                        px-4 py-2.5
                        sm:flex-row
                        sm:items-center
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
        </div>
        @endif

        @if ($showHistory)
            @php
                $historyDirection = (string) request('history', '');
                $historyTabs = [
                    '' => ['label' => 'All', 'count' => $movementCounts['all'] ?? 0],
                    'out' => ['label' => 'Moved out', 'count' => $movementCounts['out'] ?? 0],
                    'in' => ['label' => 'Returned to storage', 'count' => $movementCounts['in'] ?? 0],
                    'between' => ['label' => 'Between storage rooms', 'count' => $movementCounts['between'] ?? 0],
                ];
                $directionBadge = [
                    'out' => 'bg-sky-50 text-sky-700 ring-sky-200/70',
                    'in' => 'bg-emerald-50 text-emerald-700 ring-emerald-200/70',
                    'between' => 'bg-slate-100 text-slate-600 ring-slate-200',
                ];
                $directionIcon = ['out' => 'arrow-up-right', 'in' => 'arrow-down-left', 'between' => 'arrow-left-right'];
            @endphp
            <div id="movement-history" class="scroll-mt-24 overflow-hidden rounded-2xl border border-slate-200 bg-white">
                <div class="flex flex-col gap-3 border-b border-slate-200 px-5 py-4 xl:flex-row xl:items-center xl:justify-between">
                    <div class="min-w-0">
                        <h2 class="flex items-center gap-2 text-base font-semibold text-slate-900">
                            <i data-lucide="history" class="h-4 w-4 text-slate-400"></i>
                            Movement history
                        </h2>
                    </div>
                    <form method="GET" action="{{ url()->current() }}#movement-history" class="flex shrink-0 items-center gap-2">
                        @foreach (request()->except(['history_search', 'history_page']) as $key => $value)
                            @if (is_scalar($value))
                                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                            @endif
                        @endforeach
                        <div class="relative">
                            <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i>
                            <input
                                type="text"
                                name="history_search"
                                value="{{ request('history_search') }}"
                                placeholder="Search equipment, tag, room, person"
                                class="h-10 w-64 rounded-lg border border-slate-200 bg-white pl-9 pr-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-slate-300 focus:outline-none focus:ring-2 focus:ring-slate-900/10"
                            >
                        </div>
                        <button type="submit" class="inline-flex h-10 items-center rounded-lg bg-[#0025cc] px-4 text-sm font-semibold text-white transition hover:bg-blue-800">Search</button>
                        @if (request()->filled('history_search'))
                            <a
                                href="{{ request()->fullUrlWithQuery(['history_search' => null, 'history_page' => null]) }}#movement-history"
                                class="inline-flex h-10 w-10 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-50 hover:text-slate-900"
                                data-tooltip="Clear search"
                            ><i data-lucide="x" class="h-4 w-4"></i></a>
                        @endif
                    </form>
                </div>

                <div class="flex items-center gap-1 overflow-x-auto whitespace-nowrap border-b border-slate-100 px-5 py-2 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                    @foreach ($historyTabs as $tabKey => $tab)
                        <a
                            href="{{ request()->fullUrlWithQuery(['history' => $tabKey !== '' ? $tabKey : null, 'history_page' => null]) }}#movement-history"
                            class="inline-flex shrink-0 items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm transition {{ $historyDirection === $tabKey ? 'bg-gray-100/80 font-medium text-black' : 'text-slate-500 hover:bg-slate-100 hover:text-slate-800' }}"
                        >
                            {{ $tab['label'] }}
                            <span class="rounded-full bg-white px-1.5 text-[11px] font-semibold text-slate-500 ring-1 ring-slate-200">{{ $tab['count'] }}</span>
                        </a>
                    @endforeach
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead class="border-b border-slate-200 bg-slate-50/80">
                            <tr class="text-left text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                <th class="px-5 py-3">Date</th>
                                <th class="px-4 py-3">Equipment</th>
                                <th class="px-4 py-3">Movement</th>
                                <th class="px-4 py-3">Moved by</th>
                                <th class="px-4 py-3">Remarks</th>
                                <th class="px-4 py-3">Now in</th>
                                <th class="px-4 py-3 text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($movementHistory as $move)
                                @php
                                    $movedAt = $move->created_at ? \Illuminate\Support\Carbon::parse($move->created_at) : null;
                                    $movePayload = \App\Support\LayoutEquipmentPayload::fromRow($move, $eqImageUrl($move->equipment_image ?? null));
                                @endphp
                                <tr class="align-top transition hover:bg-slate-50/60">
                                    <td class="whitespace-nowrap px-5 py-3.5">
                                        @if ($movedAt)
                                            <p class="text-sm font-medium text-slate-900">{{ $movedAt->format('M j, Y') }}</p>
                                            <p class="text-xs text-slate-500">{{ $movedAt->format('g:i A') }} · {{ $movedAt->diffForHumans() }}</p>
                                        @else
                                            <span class="text-sm text-slate-400">—</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3.5">
                                        <button
                                            type="button"
                                            onclick='openEquipmentModal(@json($movePayload))'
                                            class="text-left text-sm font-semibold text-slate-900 hover:text-[#0025cc] hover:underline"
                                        >{{ $move->equipment_name }}</button>
                                        <p class="text-xs text-slate-500">
                                            {{ $move->equipment_asset_tag ?: 'No asset tag' }}
                                            @if (($move->equipment_tracking_mode ?? '') === 'Bulk')
                                                · Bulk · Qty {{ (int) $move->equipment_quantity }}
                                            @endif
                                        </p>
                                    </td>
                                    <td class="px-4 py-3.5">
                                        <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold ring-1 {{ $directionBadge[$move->direction] }}">
                                            <i data-lucide="{{ $directionIcon[$move->direction] }}" class="h-3 w-3"></i>
                                            {{ $move->direction_label }}
                                        </span>
                                        <p class="mt-1.5 flex flex-wrap items-center gap-1 text-sm text-slate-700">
                                            <span>{{ $move->from_room_name ?: 'Unknown room' }}</span>
                                            <i data-lucide="arrow-right" class="h-3.5 w-3.5 text-slate-400"></i>
                                            <span class="font-medium text-slate-900">{{ $move->to_room_name ?: 'Unknown room' }}</span>
                                        </p>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3.5 text-sm text-slate-700">{{ $move->moved_by_name ?: 'System' }}</td>
                                    <td class="max-w-xs px-4 py-3.5 text-sm text-slate-600">{{ $move->remarks ?: '—' }}</td>
                                    <td class="whitespace-nowrap px-4 py-3.5">
                                        <p class="text-sm text-slate-700">{{ $move->current_room_name ?: '—' }}</p>
                                        @if (in_array($move->equipment_inventory_status, ['Disposed', 'Under Maintenance', 'Borrowed', 'For Replacement', 'Replaced'], true))
                                            <p class="text-xs text-slate-500">{{ $move->equipment_inventory_status }}</p>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3.5">
                                        <div class="flex justify-center">
                                            <button
                                                type="button"
                                                onclick='openEquipmentModal(@json($movePayload))'
                                                class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
                                                aria-label="View"
                                                title="View"
                                                data-tooltip="View"
                                            >
                                                <i data-lucide="eye" class="h-4 w-4"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="px-5 py-10 text-center">
                                        <i data-lucide="history" class="mx-auto h-6 w-6 text-slate-300"></i>
                                        <p class="mt-2 text-sm font-medium text-slate-700">
                                            {{ request()->filled('history_search') || $historyDirection !== '' ? 'No movements match this filter.' : 'No equipment has been moved yet.' }}
                                        </p>
                                        <p class="mt-1 text-xs text-slate-500">Transfers out of or back into a storage room are recorded here automatically.</p>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($movementHistory->hasPages())
                    <div class="flex flex-col gap-3 border-t border-slate-200 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                        <p class="text-xs text-slate-500">
                            Showing <span class="font-semibold text-slate-700">{{ $movementHistory->firstItem() }}</span>
                            to <span class="font-semibold text-slate-700">{{ $movementHistory->lastItem() }}</span>
                            of <span class="font-semibold text-slate-700">{{ $movementHistory->total() }}</span> movements
                        </p>
                        <div>{{ $movementHistory->links() }}</div>
                    </div>
                @endif
            </div>
        @endif

        @if ($isInventoryHub && $canManage)
            @include('maintenance-personnel.equipment.partials.inventory-open-balance')
        @endif
    </div>

    @php
        $eqField = 'h-11 w-full rounded-xl border-0 bg-slate-50 px-3.5 text-sm text-slate-900 outline-none ring-1 ring-slate-200/80 placeholder:text-slate-400 transition focus:bg-white focus:ring-2 focus:ring-slate-900/10';
        $eqLabel = 'mb-1.5 block text-xs font-medium uppercase tracking-wide text-slate-500';
    @endphp

        @include('maintenance-personnel.equipment.partials.equipment-asset-drawer', [
            'equipmentActiveMeansInStock' => $isStockPage,
        ])
    @if ($isInventoryHub && $canManage)
        @include('maintenance-personnel.equipment.partials.add-equipment-wizard', ['isStockPage' => true, 'wizardTitle' => 'Add to inventory'])
        @include('maintenance-personnel.equipment.partials.batch-add-wizard')
    @endif

    @if ($canManage)
    <div
        id="editEquipmentModal"
        data-no-backdrop-close="1"
        onclick="if (event.target === this) closeEditEquipmentModal();"
        class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 p-4"
    >
        <form id="editEquipmentForm" method="POST" enctype="multipart/form-data" class="flex max-h-[90vh] w-full max-w-4xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl shadow-slate-950/10">
            @csrf
            <div class="flex items-start justify-between px-6 pt-6">
                <div>
                    <h2 class="text-lg font-semibold tracking-tight text-slate-900">Edit equipment</h2>
                </div>
                <button type="button" onclick="closeEditEquipmentModal()" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-900" aria-label="Close">
                    <i data-lucide="x" class="h-4 w-4"></i>
                </button>
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto px-6 py-5">
                <div class="mb-5 rounded-2xl bg-slate-50/80 p-4 ring-1 ring-slate-200/80">
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Photo (optional)</p>
                    <div class="mt-3 flex items-center gap-4">
                        <button
                            type="button"
                            id="edit_image_button"
                            onclick="openEquipmentPhotoViewer(document.getElementById('edit_image_preview')?.src, document.getElementById('edit_equipment_name')?.value || 'Equipment photo')"
                            class="group relative hidden h-20 w-20 shrink-0 overflow-hidden rounded-xl bg-white ring-1 ring-slate-200/80"
                            aria-label="View equipment photo fullscreen"
                        >
                            <img id="edit_image_preview" src="" alt="Equipment photo" class="h-full w-full object-cover">
                            <span class="absolute inset-0 flex items-center justify-center bg-slate-950/0 transition group-hover:bg-slate-950/40">
                                <i data-lucide="expand" class="h-4 w-4 text-white opacity-0 transition group-hover:opacity-100"></i>
                            </span>
                        </button>
                        <div id="edit_image_placeholder" class="flex h-20 w-20 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-white ring-1 ring-slate-200/80">
                            <span id="edit_layout_icon" class="inline-flex h-8 w-8 items-center justify-center [&_svg]:h-full [&_svg]:w-full"></span>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium text-slate-900">Change equipment photo</p>
                            <p class="mt-0.5 text-xs text-slate-400">JPG, PNG, WebP, or GIF. Max 5 MB. Leave empty to keep the current photo.</p>
                            <p id="edit_image_hint" class="mt-0.5 hidden text-xs text-slate-500">Click the photo to view it full screen.</p>
                            <div class="mt-2 flex flex-wrap items-center gap-2">
                                <label class="inline-flex h-9 cursor-pointer items-center rounded-lg bg-white px-3 text-xs font-semibold text-slate-700 ring-1 ring-slate-200/80 transition hover:bg-slate-50">
                                    Choose image
                                    <input
                                        id="edit_equipment_image"
                                        type="file"
                                        name="equipment_image"
                                        accept="image/jpeg,image/png,image/webp,image/gif"
                                        class="sr-only"
                                    >
                                </label>
                                <button
                                    type="button"
                                    id="edit_clear_image"
                                    class="hidden h-9 items-center rounded-lg px-3 text-xs font-semibold text-rose-600 hover:bg-rose-50"
                                >
                                    Remove
                                </button>
                                <input type="hidden" name="remove_equipment_image" id="edit_remove_image" value="0">
                            </div>
                            @error('equipment_image')
                                <p class="mt-2 text-xs font-medium text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </div>
                <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <div class="space-y-4 rounded-2xl bg-slate-50/80 p-4 ring-1 ring-slate-200/80">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">What & where</p>
                        <div>
                            <label for="edit_equipment_name" class="{{ $eqLabel }}">Equipment name</label>
                            <input id="edit_equipment_name" type="text" name="equipment_name" required maxlength="{{ \App\Support\InputLimits::NAME }}" class="{{ $eqField }}" />
                        </div>
                        <div>
                            <label for="edit_category" class="{{ $eqLabel }}">Classification</label>
                            <select id="edit_category" name="equipment_category_id" required class="{{ $eqField }} bg-slate-100 text-slate-600 cursor-not-allowed" disabled title="Classification cannot be changed after stock-in.">
                                <option value="">Select classification</option>
                                @foreach ($categories as $category)
                                    <option value="{{ $category->equipment_category_id }}">{{ $category->equipment_category_name }}</option>
                                @endforeach
                            </select>
                            <input type="hidden" id="edit_category_locked" name="equipment_category_id" value="" disabled />
                        </div>
                        <div>
                            <label for="edit_room" class="{{ $eqLabel }}">Room</label>
                            <select id="edit_room" name="equipment_room_id" required class="{{ $eqField }} bg-slate-100 text-slate-600 cursor-not-allowed" disabled title="To move this item, use Deploy or Transfer.">
                                <option value="">Select room</option>
                                @foreach ($rooms as $room)
                                    <option value="{{ $room->room_id }}">
                                        {{ \App\Support\RoomCategories::isStorageType($room->room_type ?? null) ? 'Storage · '.$room->room_name : $room->room_name }}
                                    </option>
                                @endforeach
                            </select>
                            <input type="hidden" id="edit_room_locked" name="equipment_room_id" value="" disabled />
                        </div>
                    </div>
                    <div class="space-y-4 rounded-2xl bg-slate-50/80 p-4 ring-1 ring-slate-200/80">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Status</p>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label for="edit_quantity" class="{{ $eqLabel }}">Qty</label>
                                <input
                                    id="edit_quantity"
                                    type="number"
                                    min="1"
                                    max="{{ \App\Support\InputLimits::QTY }}"
                                    name="equipment_quantity"
                                    class="{{ $eqField }} bg-slate-100 text-slate-600 cursor-not-allowed"
                                    readonly
                                    tabindex="-1"
                                    title="Quantity cannot be changed here."
                                />
                            </div>
                            <div>
                                <label for="edit_condition" class="{{ $eqLabel }}">Condition</label>
                                <select id="edit_condition" class="{{ $eqField }} bg-slate-100 text-slate-600 cursor-not-allowed" disabled title="Condition is updated through Damage Reports, Maintenance, and Borrow Returns.">
                                    <option value="Good">Good</option>
                                    <option value="Under Maintenance">Under Maintenance</option>
                                    <option value="Defective">Defective</option>
                                    <option value="Damaged">Damaged</option>
                                </select>
                                <input type="hidden" id="edit_condition_locked" name="equipment_condition_status" value="" />
                            </div>
                        </div>
                        <div>
                            <label for="edit_status" class="{{ $eqLabel }}">Inventory status</label>
                            <select id="edit_status" class="{{ $eqField }} bg-slate-100 text-slate-600 cursor-not-allowed" disabled title="Inventory status is managed automatically by Borrowing, Maintenance, Replacement, and Disposal.">
                                <option value="Active">{{ \App\Support\EquipmentInventoryStatuses::AVAILABLE_LABEL }}</option>
                                <option value="Under Maintenance">Under maintenance</option>
                            </select>
                            <input type="hidden" id="edit_status_locked" name="equipment_inventory_status" value="" />
                            <p id="edit_disposal_lock_note" class="mt-1.5 hidden text-[11px] leading-4 text-slate-500">This unit is already disposed.</p>
                        </div>
                        <div>
                            <label for="edit_is_borrowable" class="{{ $eqLabel }}">Borrowing policy</label>
                            <select id="edit_is_borrowable" name="equipment_is_borrowable" class="{{ $eqField }}">
                                <option value="1">Borrowable</option>
                                <option value="0">Not borrowable</option>
                            </select>
                            <input type="hidden" id="edit_is_borrowable_locked" value="" disabled />
                            <p id="edit_borrowable_lock_note" class="mt-1.5 hidden text-[11px] leading-4 text-slate-500">Cannot be changed while this item is currently borrowed.</p>
                        </div>
                    </div>
                </div>
                <details class="mt-5 rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-200/80">
                    <summary class="cursor-pointer text-sm font-medium text-slate-700">More details</summary>
                    <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <label for="edit_asset_tag" class="{{ $eqLabel }}">Asset tag</label>
                            <input id="edit_asset_tag" type="text" name="equipment_asset_tag" maxlength="{{ \App\Support\InputLimits::ASSET_TAG }}" class="{{ $eqField }}" />
                        </div>
                        <div>
                            <label for="edit_brand" class="{{ $eqLabel }}">Brand name</label>
                            <select
                                id="edit_brand"
                                name="equipment_brand_name"
                                data-searchable="1"
                                data-search-placeholder="Search brands…"
                                data-add-url="{{ url('/admin/inventory/brands/quick-add') }}"
                                data-add-label="Add new brand"
                                data-add-placeholder="New brand name"
                                class="{{ $eqField }}"
                            >
                                <option value="">Select brand</option>
                                @foreach ($equipmentBrands as $brandOption)
                                    <option value="{{ $brandOption }}">{{ $brandOption }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="edit_model" class="{{ $eqLabel }}">Model</label>
                            <select
                                id="edit_model"
                                name="equipment_model"
                                data-searchable="1"
                                data-search-placeholder="Search models…"
                                data-add-url="{{ url('/admin/inventory/models/quick-add') }}"
                                data-add-label="Add new model"
                                data-add-placeholder="New model name"
                                class="{{ $eqField }}"
                            >
                                <option value="">Select model</option>
                                @foreach ($equipmentModels as $modelOption)
                                    <option value="{{ $modelOption }}">{{ $modelOption }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="edit_serial" class="{{ $eqLabel }}">Serial number</label>
                            <input id="edit_serial" type="text" name="equipment_serial_number" maxlength="{{ \App\Support\InputLimits::SERIAL }}" placeholder="e.g. SN-ABC/12+34" class="{{ $eqField }}" />
                        </div>
                        <div>
                            <label for="edit_purchase_date" class="{{ $eqLabel }}">Purchased</label>
                            <input id="edit_purchase_date" type="date" name="equipment_purchase_date" class="{{ $eqField }} bg-slate-100 text-slate-600 cursor-not-allowed" readonly tabindex="-1" title="From intake or procurement; not editable here." />
                        </div>
                        <div>
                            <label for="edit_acquired_date" class="{{ $eqLabel }}">Acquired</label>
                            <input id="edit_acquired_date" type="date" name="equipment_acquired_date" class="{{ $eqField }} bg-slate-100 text-slate-600 cursor-not-allowed" readonly tabindex="-1" title="From intake or procurement; not editable here." />
                        </div>
                        <div>
                            <label for="edit_purchase_cost" class="{{ $eqLabel }}">Purchase cost (₱)</label>
                            <input id="edit_purchase_cost" type="text" inputmode="decimal" name="equipment_purchase_cost" placeholder="0.00" class="{{ $eqField }} tabular-nums bg-slate-100 text-slate-600 cursor-not-allowed" readonly tabindex="-1" title="From intake or procurement; not editable here." />
                        </div>
                        <div>
                            <label
                                for="edit_warranty_expiration"
                                class="{{ $eqLabel }}"
                            >
                                Warranty expiration
                            </label>

                            <input
                                id="edit_warranty_expiration"
                                type="date"
                                name="equipment_warranty_expiration"
                                class="{{ $eqField }}"
                            />
                        </div>
                        <div>
                            <label for="edit_useful_life_years" class="{{ $eqLabel }}">Useful lifespan (years)</label>
                            <input
                                id="edit_useful_life_years"
                                type="number"
                                name="equipment_useful_life_years"
                                min="1"
                                max="{{ \App\Support\EquipmentLifecycle::MAX_USEFUL_LIFE_YEARS }}"
                                step="1"
                                placeholder="Default 5"
                                class="{{ $eqField }}"
                            />
                        </div>
                    </div>
                    @if ($acquisitionReady)
                        <div class="mt-5 border-t border-slate-200/80 pt-4">
                            <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Acquisition</p>
                            <p id="edit_acquisition_linked" class="mt-2 hidden rounded-xl bg-white px-3 py-2 text-xs text-slate-600 ring-1 ring-slate-200/80">
                                Linked to a Receiving Report. Supplier, PO, ATP / RIS and RR come from the procurement documents and cannot be edited here.
                            </p>
                            <div id="edit_acquisition_fields" class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                <div>
                                    <label for="edit_acquisition_source" class="{{ $eqLabel }}">How was it acquired?</label>
                                    <select id="edit_acquisition_source" name="equipment_acquisition_source" class="{{ $eqField }}">
                                        <option value="">Not recorded</option>
                                        @foreach (\App\Support\EquipmentAcquisition::SOURCES as $sourceKey => $sourceLabel)
                                            <option value="{{ $sourceKey }}">{{ $sourceLabel }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label for="edit_acquisition_supplier" class="{{ $eqLabel }}">Supplier / donor</label>
                                    <select
                                        id="edit_acquisition_supplier"
                                        name="acquisition_supplier"
                                        data-searchable="1"
                                        data-search-placeholder="Search suppliers…"
                                        onchange="syncEditSupplierName()"
                                        class="{{ $eqField }}"
                                    >
                                        <option value="">Not recorded</option>
                                        <option value="{{ \App\Support\EquipmentAcquisition::OTHER_SUPPLIER }}">Other — type the name</option>
                                        @foreach ($acquisitionSuppliers as $supplierOption)
                                            <option value="{{ $supplierOption->supplier_id }}">{{ $supplierOption->supplier_name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div id="edit_supplier_name_wrap" class="hidden">
                                    <label for="edit_supplier_name" class="{{ $eqLabel }}">Supplier / donor name</label>
                                    <input id="edit_supplier_name" type="text" name="equipment_supplier_name" maxlength="255" class="{{ $eqField }}" />
                                </div>
                                <div>
                                    <label for="edit_reference_number" class="{{ $eqLabel }}">Reference no.</label>
                                    <input id="edit_reference_number" type="text" name="equipment_reference_number" maxlength="120" placeholder="OR / invoice / DR no." class="{{ $eqField }}" />
                                </div>
                                <div class="sm:col-span-2 lg:col-span-4">
                                    <label for="edit_acquisition_notes" class="{{ $eqLabel }}">Notes</label>
                                    <input id="edit_acquisition_notes" type="text" name="equipment_acquisition_notes" maxlength="500" placeholder="e.g. Donated by Batch 2019 alumni" class="{{ $eqField }}" />
                                </div>
                            </div>
                        </div>
                    @endif
                </details>
            </div>

            <div class="border-t border-slate-100 px-6 py-4">
                <label for="edit_edit_reason" class="{{ $eqLabel }}">Reason for change <span class="text-rose-500">*</span></label>
                <textarea
                    id="edit_edit_reason"
                    name="equipment_edit_reason"
                    rows="2"
                    required
                    maxlength="500"
                    placeholder="e.g. Updated serial number, model, warranty date, or borrowing policy"
                    class="mt-1.5 w-full rounded-xl border-0 bg-slate-50 px-3.5 py-2.5 text-sm text-slate-900 outline-none ring-1 ring-slate-200/80 placeholder:text-slate-400 transition focus:bg-white focus:ring-2 focus:ring-slate-900/10"
                ></textarea>
                <div class="mt-4 flex items-center justify-end gap-2">
                    <button type="button" onclick="closeEditEquipmentModal()" class="h-10 rounded-xl px-4 text-sm font-medium text-slate-600 transition hover:bg-slate-100">Cancel</button>
                    <button type="submit" class="h-10 rounded-lg bg-[#0025cc] px-5 text-sm font-medium text-white transition hover:bg-blue-800">Save changes</button>
                </div>
            </div>
        </form>
    </div>

    <div
        id="discardEditEquipmentModal"
        data-no-backdrop-close="1"
        onclick="if (event.target === this) cancelDiscardEditEquipment();"
        class="fixed inset-0 z-[70] hidden items-center justify-center bg-black/50 p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="discardEditEquipmentTitle"
    >
        <div class="w-full max-w-sm overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
            <div class="px-5 pt-5 pb-4">
                <h3 id="discardEditEquipmentTitle" class="text-sm font-semibold text-slate-950">Discard equipment changes?</h3>
                <p class="mt-1.5 text-xs leading-relaxed text-slate-500">
                    You have unsaved changes to this equipment record. Closing now will discard them.
                </p>
            </div>
            <div class="flex items-center justify-end gap-2 border-t border-slate-100 bg-slate-50/60 px-5 py-3">
                <button
                    type="button"
                    onclick="cancelDiscardEditEquipment()"
                    class="inline-flex h-8 items-center rounded-lg border border-slate-200 bg-white px-3.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                >
                    Keep editing
                </button>
                <button
                    type="button"
                    onclick="confirmDiscardEditEquipment()"
                    class="inline-flex h-8 items-center rounded-lg bg-rose-600 px-3.5 text-xs font-semibold text-white shadow-sm transition hover:bg-rose-700"
                >
                    Discard
                </button>
            </div>
        </div>
    </div>
    @endif

    @if ($canEditStatus)
    <div
        id="maintenanceStatusModal"
        class="fixed inset-0 z-50 hidden items-center justify-center bg-[#0b1220]/70 p-4"
    >
        <form id="maintenanceStatusForm" method="POST" class="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl shadow-slate-950/10">
            @csrf
            <div class="flex items-start justify-between gap-4 px-6 pt-6">
                <div class="min-w-0">
                    <h2 class="text-lg font-semibold tracking-tight text-slate-900">Edit equipment</h2>
                    <p id="maintenanceStatusName" class="mt-1 truncate text-sm text-slate-500"></p>
                </div>
                <button type="button" onclick="closeMaintenanceStatusModal()" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-900" aria-label="Close">
                    <i data-lucide="x" class="h-4 w-4"></i>
                </button>
            </div>
            <div class="space-y-4 px-6 py-5">
                <div>
                    <label for="maintenance_condition" class="{{ $eqLabel }}">Condition</label>
                    <select id="maintenance_condition" name="equipment_condition_status" required class="{{ $eqField }}">
                        @foreach (\App\Support\EquipmentConditions::ASSIGNABLE as $condVal)
                            <option value="{{ $condVal }}">{{ \App\Support\EquipmentConditions::label($condVal) }}</option>
                        @endforeach
                    </select>
                    <p id="maintenance_condition_hint" class="mt-1.5 text-[11px] leading-4 text-slate-500">Critical, Damaged, and Condemned equipment can be disposed from Equipment Disposal.</p>
                </div>
                <div>
                    <label for="maintenance_status" class="{{ $eqLabel }}">Inventory status</label>
                    <select id="maintenance_status" name="equipment_inventory_status" required class="{{ $eqField }}">
                        <option value="Active">{{ $isStockPage ? \App\Support\EquipmentInventoryStatuses::IN_STOCK_LABEL : 'Active' }}</option>
                        <option value="Under Maintenance">Under maintenance</option>
                    </select>
                    <input type="hidden" id="maintenance_status_locked" value="" disabled />
                    <p id="maintenance_disposal_lock_note" class="mt-1.5 hidden text-[11px] leading-4 text-slate-500">This unit is already disposed. Condition and inventory status stay with Equipment Disposal.</p>
                </div>
            </div>
            <div class="flex items-center justify-end gap-2 px-6 py-4">
                <button type="button" onclick="closeMaintenanceStatusModal()" class="h-10 rounded-xl px-4 text-sm font-medium text-slate-600 transition hover:bg-slate-100">Cancel</button>
                <button type="submit" id="maintenanceStatusSave" class="h-10 rounded-lg bg-[#0025cc] px-5 text-sm font-medium text-white transition hover:bg-blue-800 disabled:cursor-not-allowed disabled:opacity-50">Save changes</button>
            </div>
        </form>
    </div>
    <script>
        function openMaintenanceStatusModal(id, name, condition, status) {
            const form = document.getElementById("maintenanceStatusForm");
            form.action = @json(url('/maintenance/equipment/inventory/status')) + "/" + id;
            document.getElementById("maintenanceStatusName").textContent = name || "Equipment";
            setEqSelectValue("maintenance_condition", condition || "Good");
            lockDocumentStatus("maintenance_status", "maintenance_status_locked", status || "Active");
            const locked = status === "Disposed" || status === "Pending Disposal";
            const conditionSelect = document.getElementById("maintenance_condition");
            if (conditionSelect) {
                conditionSelect.querySelectorAll("option[data-locked-disposed]").forEach(function (opt) { opt.remove(); });
                if (locked && condition && !Array.from(conditionSelect.options).some(function (opt) { return opt.value === condition; })) {
                    const opt = new Option(condition, condition);
                    opt.dataset.lockedDisposed = "1";
                    conditionSelect.add(opt);
                    conditionSelect.value = condition;
                }
                conditionSelect.disabled = locked;
            }
            const statusSelect = document.getElementById("maintenance_status");
            if (statusSelect && locked) {
                statusSelect.disabled = true;
            }
            document.getElementById("maintenance_condition_hint").classList.toggle("hidden", locked);
            document.getElementById("maintenance_disposal_lock_note").classList.toggle("hidden", !locked);
            document.getElementById("maintenanceStatusSave").disabled = locked;
            const modal = document.getElementById("maintenanceStatusModal");
            modal.classList.remove("hidden");
            modal.classList.add("flex");
            if (window.lucide) window.lucide.createIcons();
        }

        function closeMaintenanceStatusModal() {
            if (window.closeEqSelectPanel) closeEqSelectPanel();
            const modal = document.getElementById("maintenanceStatusModal");
            modal.classList.add("hidden");
            modal.classList.remove("flex");
        }
    </script>
    @endif



    <script>
        function syncEditDisposalLock(condition, status) {
            const locked = status === "Disposed" || status === "Pending Disposal";
            const select = document.getElementById("edit_condition");
            if (select) {
                select.querySelectorAll("option[data-locked-disposed]").forEach(function (opt) {
                    opt.remove();
                });
                if (locked && condition) {
                    if (!Array.from(select.options).some(function (opt) { return opt.value === condition; })) {
                        const opt = new Option(condition, condition);
                        opt.dataset.lockedDisposed = "1";
                        select.add(opt);
                    }
                    select.value = condition;
                }
                select.disabled = true;
            }
            const statusSelect = document.getElementById("edit_status");
            if (statusSelect && locked) {
                statusSelect.disabled = true;
            }
            const conditionSelect = document.getElementById("edit_condition");
            if (!locked && condition === "Disposed" && conditionSelect) {
                conditionSelect.value = "Defective";
            }
            const hint = document.getElementById("edit_condition_hint");
            const note = document.getElementById("edit_disposal_lock_note");
            if (hint) hint.classList.toggle("hidden", locked);
            if (note) note.classList.toggle("hidden", !locked);
        }

        function openEditEquipmentModal(
            id,
            category,
            room,
            assetTag,
            name,
            brand,
            model,
            serial,
            quantity,
            condition,
            status,
            purchaseDate,
            acquiredDate,
            purchaseCost,
            warranty,
            usefulLifeYears,
            imageUrl,
            acquisition,
            isBorrowable = true
        ) {
            document.getElementById("editEquipmentForm").action =
                @json($equipmentActionBase.'/update/') + id;

            const borrowableSelect = document.getElementById("edit_is_borrowable");
            const borrowableLocked = document.getElementById("edit_is_borrowable_locked");
            const borrowableNote = document.getElementById("edit_borrowable_lock_note");
            const borrowableVal = isBorrowable === false ? "0" : "1";
            const lockBorrowable = status === "Borrowed" || status === "Disposed";
            if (borrowableSelect) {
                borrowableSelect.value = borrowableVal;
                borrowableSelect.disabled = lockBorrowable;
                borrowableSelect.classList.toggle("bg-slate-100", lockBorrowable);
                borrowableSelect.classList.toggle("text-slate-600", lockBorrowable);
                borrowableSelect.classList.toggle("cursor-not-allowed", lockBorrowable);
                if (lockBorrowable) {
                    borrowableSelect.removeAttribute("name");
                } else {
                    borrowableSelect.setAttribute("name", "equipment_is_borrowable");
                }
            }
            if (borrowableLocked) {
                borrowableLocked.disabled = !lockBorrowable;
                borrowableLocked.value = borrowableVal;
                if (lockBorrowable) {
                    borrowableLocked.setAttribute("name", "equipment_is_borrowable");
                } else {
                    borrowableLocked.removeAttribute("name");
                }
            }
            if (borrowableNote) {
                borrowableNote.textContent = status === "Disposed"
                    ? "Cannot be changed on a disposed item."
                    : "Cannot be changed while this item is currently borrowed.";
                borrowableNote.classList.toggle("hidden", !lockBorrowable);
            }

            document.getElementById("edit_equipment_name").value = name;

            document.getElementById("edit_asset_tag").value = assetTag;

            (function setCatalogSelect(id, value) {
                const select = document.getElementById(id);
                if (!select) return;
                const label = String(value || '').trim();
                if (label && !Array.from(select.options).some((opt) => opt.value === label)) {
                    select.add(new Option(label, label));
                }
                select.value = label;
            })("edit_brand", brand);
            (function setCatalogSelect(id, value) {
                const select = document.getElementById(id);
                if (!select) return;
                const label = String(value || '').trim();
                if (label && !Array.from(select.options).some((opt) => opt.value === label)) {
                    select.add(new Option(label, label));
                }
                select.value = label;
            })("edit_model", model);

            document.getElementById("edit_serial").value = serial;

            document.getElementById("edit_purchase_date").value = purchaseDate || "";

            document.getElementById("edit_acquired_date").value = acquiredDate || "";

            const rawCost = String(purchaseCost ?? "").replace(/,/g, "").trim();
            const parsedCost = rawCost !== "" && !Number.isNaN(Number(rawCost)) ? Number(rawCost) : null;
            document.getElementById("edit_purchase_cost").value = parsedCost !== null
                ? parsedCost.toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 })
                : "";

            document.getElementById("edit_warranty_expiration").value = warranty;

            const usefulLifeInput = document.getElementById("edit_useful_life_years");
            if (usefulLifeInput) {
                usefulLifeInput.value = usefulLifeYears || "";
            }

            document.getElementById("edit_quantity").value = quantity;

            setEqSelectValue("edit_condition", condition);
            const condSelect = document.getElementById("edit_condition");
            const condLocked = document.getElementById("edit_condition_locked");
            if (condSelect) condSelect.disabled = true;
            if (condLocked) condLocked.value = condition || "";

            lockDocumentStatus("edit_status", "edit_status_locked", status);
            const statusSelect = document.getElementById("edit_status");
            const statusLocked = document.getElementById("edit_status_locked");
            if (statusSelect) {
                statusSelect.disabled = true;
                statusSelect.removeAttribute("name");
            }
            if (statusLocked) {
                statusLocked.disabled = false;
                statusLocked.setAttribute("name", "equipment_inventory_status");
                statusLocked.value = status || "";
            }

            syncEditDisposalLock(condition, status);

            lockEditCategoryAndRoom(category, room);

            setEditEquipmentImage(imageUrl, name);

            setEditAcquisition(acquisition || {});

            syncEditProcurementLocks(!!(acquisition && acquisition.linked_rr));

            window.editEquipmentSnapshot = snapshotEditEquipmentForm(
                document.getElementById("edit_condition")?.value || condition,
                document.getElementById("edit_status")?.value
                    || document.getElementById("edit_status_locked")?.value
                    || status
            );

            const reasonField = document.getElementById("edit_edit_reason");
            if (reasonField) reasonField.value = "";

            document
                .getElementById("editEquipmentModal")
                .classList.remove("hidden");

            document.getElementById("editEquipmentModal").classList.add("flex");

            if (window.lucide) {
                window.lucide.createIcons();
            }
        }

        function lockEditCategoryAndRoom(categoryId, roomId) {
            setEqSelectValue("edit_category", categoryId);
            setEqSelectValue("edit_room", roomId);
            const catSelect = document.getElementById("edit_category");
            const roomSelect = document.getElementById("edit_room");
            const catHidden = document.getElementById("edit_category_locked");
            const roomHidden = document.getElementById("edit_room_locked");
            [catSelect, roomSelect].forEach(function (el) {
                if (!el) return;
                el.disabled = true;
                el.removeAttribute("name");
            });
            if (catHidden) {
                catHidden.disabled = false;
                catHidden.value = categoryId || "";
            }
            if (roomHidden) {
                roomHidden.disabled = false;
                roomHidden.value = roomId || "";
            }
        }

        function syncEditProcurementLocks(linkedRr) {
            const setFieldLocked = function (el, locked, fieldName) {
                if (!el) return;
                const isSelect = el.tagName === "SELECT";
                if (isSelect) {
                    el.disabled = locked;
                } else {
                    el.readOnly = locked;
                    el.tabIndex = locked ? -1 : 0;
                }
                el.classList.toggle("bg-slate-100", locked);
                el.classList.toggle("text-slate-600", locked);
                el.classList.toggle("cursor-not-allowed", locked);
                if (locked) {
                    el.removeAttribute("name");
                    el.title = "Already recorded and locked.";
                } else if (fieldName) {
                    el.setAttribute("name", fieldName);
                    el.title = "Not yet recorded — can be filled once.";
                }
            };

            // Always locked procurement/intake dates & cost
            ["edit_purchase_date", "edit_acquired_date", "edit_purchase_cost"].forEach(function (id) {
                setFieldLocked(document.getElementById(id), true, null);
            });

            // Fill-once identity fields: locked once populated, editable only if currently blank
            const fillOnceFields = [
                ["edit_equipment_name", "equipment_name"],
                ["edit_asset_tag", "equipment_asset_tag"],
                ["edit_brand", "equipment_brand_name"],
                ["edit_model", "equipment_model"],
                ["edit_serial", "equipment_serial_number"],
            ];
            fillOnceFields.forEach(function (pair) {
                const el = document.getElementById(pair[0]);
                if (!el) return;
                const hasValue = String(el.value || "").trim() !== "";
                const shouldLock = hasValue || (linkedRr && pair[0] === "edit_equipment_name");
                setFieldLocked(el, shouldLock, pair[1]);
            });
        }

        function snapshotEditEquipmentForm(condition, status) {
            return {
                name: document.getElementById("edit_equipment_name")?.value || "",
                assetTag: document.getElementById("edit_asset_tag")?.value || "",
                serial: document.getElementById("edit_serial")?.value || "",
                brand: document.getElementById("edit_brand")?.value || "",
                model: document.getElementById("edit_model")?.value || "",
                condition: condition || "",
                status: status || "",
                borrowable: document.getElementById("edit_is_borrowable")?.value || "",
                warranty: document.getElementById("edit_warranty_expiration")?.value || "",
                usefulLife: document.getElementById("edit_useful_life_years")?.value || "",
                source: document.getElementById("edit_acquisition_source")?.value || "",
                supplier: document.getElementById("edit_acquisition_supplier")?.value || "",
                supplierName: document.getElementById("edit_supplier_name")?.value || "",
                reference: document.getElementById("edit_reference_number")?.value || "",
                notes: document.getElementById("edit_acquisition_notes")?.value || "",
            };
        }

        function buildEditEquipmentChangeSummary() {
            const snap = window.editEquipmentSnapshot;
            if (!snap) return "";
            const lines = [];
            const current = snapshotEditEquipmentForm(
                document.getElementById("edit_condition")?.value,
                document.getElementById("edit_status")?.value || document.getElementById("edit_status_locked")?.value
            );
            const pairs = [
                ["name", "Name"],
                ["assetTag", "Asset tag"],
                ["serial", "Serial"],
                ["brand", "Brand"],
                ["model", "Model"],
                ["condition", "Condition"],
                ["status", "Status"],
                ["warranty", "Warranty"],
                ["usefulLife", "Useful life"],
                ["notes", "Notes"],
            ];
            pairs.forEach(function (pair) {
                const key = pair[0];
                const label = pair[1];
                if (String(snap[key] || "") !== String(current[key] || "")) {
                    lines.push(label);
                }
            });
            const fileInput = document.getElementById("edit_equipment_image");
            if (fileInput && fileInput.files && fileInput.files.length) {
                lines.push("Photo");
            }
            if (document.getElementById("edit_remove_image")?.value === "1") {
                lines.push("Photo removed");
            }
            return lines.length ? ("Updating: " + lines.join(", ") + ".") : "No field changes detected besides your reason.";
        }

        function setEditAcquisition(acquisition) {
            const fields = document.getElementById("edit_acquisition_fields");
            if (!fields) {
                return;
            }
            const linked = !!acquisition.linked_rr;
            document.getElementById("edit_acquisition_linked")?.classList.toggle("hidden", !linked);
            fields.classList.toggle("hidden", linked);
            fields.querySelectorAll("input, select").forEach((el) => {
                el.disabled = linked;
            });

            setEqSelectValue("edit_acquisition_source", acquisition.source || "");
            setEqSelectValue("edit_acquisition_supplier", acquisition.supplier || "");
            document.getElementById("edit_supplier_name").value = acquisition.supplier_name || "";
            document.getElementById("edit_reference_number").value = acquisition.reference || "";
            document.getElementById("edit_acquisition_notes").value = acquisition.notes || "";
            syncEditSupplierName();
        }

        (function () {
            const form = document.getElementById("editEquipmentForm");
            if (!form) return;
            form.addEventListener("submit", function (event) {
                if (form.dataset.purConfirmAccepted === "1") {
                    delete form.dataset.purConfirmAccepted;
                    return;
                }
                event.preventDefault();
                event.stopPropagation();
                const reason = (document.getElementById("edit_edit_reason")?.value || "").trim();
                if (reason.length < 3) {
                    document.getElementById("edit_edit_reason")?.focus();
                    return;
                }
                const summary = buildEditEquipmentChangeSummary();
                const message = summary + " Continue?";
                if (typeof window.purConfirm !== "function") {
                    form.dataset.purConfirmAccepted = "1";
                    form.requestSubmit ? form.requestSubmit() : form.submit();
                    return;
                }
                window.purConfirm({
                    title: "Save equipment changes?",
                    text: message,
                    confirmText: "Save changes",
                    kind: "caution",
                }).then(function (ok) {
                    if (!ok) return;
                    form.dataset.purConfirmAccepted = "1";
                    form.requestSubmit ? form.requestSubmit() : form.submit();
                });
            }, true);
        })();

        function syncEditSupplierName() {
            const select = document.getElementById("edit_acquisition_supplier");
            const wrap = document.getElementById("edit_supplier_name_wrap");
            const input = document.getElementById("edit_supplier_name");
            if (!select || !wrap || !input) {
                return;
            }
            const isOther = select.value === @json(\App\Support\EquipmentAcquisition::OTHER_SUPPLIER);
            wrap.classList.toggle("hidden", !isOther);
            input.disabled = select.disabled || !isOther;
        }

        function setEditEquipmentImage(imageUrl, name) {
            const preview = document.getElementById("edit_image_preview");
            const previewButton = document.getElementById("edit_image_button");
            const placeholder = document.getElementById("edit_image_placeholder");
            const layoutIcon = document.getElementById("edit_layout_icon");
            const hint = document.getElementById("edit_image_hint");
            const clearButton = document.getElementById("edit_clear_image");
            const fileInput = document.getElementById("edit_equipment_image");
            const removeInput = document.getElementById("edit_remove_image");
            const equipmentName = name || document.getElementById("edit_equipment_name")?.value || "";

            if (fileInput) {
                fileInput.value = "";
            }
            if (removeInput) {
                removeInput.value = "0";
            }

            if (layoutIcon && window.PrismEquipmentIcons) {
                layoutIcon.innerHTML = window.PrismEquipmentIcons.svg(equipmentName);
            }

            if (imageUrl) {
                preview.src = imageUrl;
                previewButton.classList.remove("hidden");
                placeholder.classList.add("hidden");
                hint?.classList.remove("hidden");
                clearButton.classList.remove("hidden");
                clearButton.classList.add("inline-flex");
            } else {
                preview.src = "";
                previewButton.classList.add("hidden");
                placeholder.classList.remove("hidden");
                hint?.classList.add("hidden");
                clearButton.classList.add("hidden");
                clearButton.classList.remove("inline-flex");
            }

            if (window.lucide) {
                window.lucide.createIcons();
            }
        }

        document.addEventListener("DOMContentLoaded", function () {
            const fileInput = document.getElementById("edit_equipment_image");
            const clearButton = document.getElementById("edit_clear_image");

            fileInput?.addEventListener("change", function (event) {
                const file = event.target.files?.[0];
                const preview = document.getElementById("edit_image_preview");
                const previewButton = document.getElementById("edit_image_button");
                const placeholder = document.getElementById("edit_image_placeholder");
                const removeInput = document.getElementById("edit_remove_image");
                const removeButton = document.getElementById("edit_clear_image");

                if (removeInput) {
                    removeInput.value = "0";
                }

                if (!file) {
                    return;
                }

                preview.src = URL.createObjectURL(file);
                previewButton.classList.remove("hidden");
                placeholder.classList.add("hidden");
                document.getElementById("edit_image_hint")?.classList.remove("hidden");
                removeButton.classList.remove("hidden");
                removeButton.classList.add("inline-flex");

                if (window.lucide) {
                    window.lucide.createIcons();
                }
            });

            clearButton?.addEventListener("click", function () {
                setEditEquipmentImage("");
                document.getElementById("edit_remove_image").value = "1";
            });

            document.getElementById("edit_equipment_name")?.addEventListener("input", function () {
                const previewButton = document.getElementById("edit_image_button");
                const layoutIcon = document.getElementById("edit_layout_icon");
                if (!layoutIcon || !window.PrismEquipmentIcons) {
                    return;
                }
                if (previewButton && !previewButton.classList.contains("hidden")) {
                    return;
                }
                layoutIcon.innerHTML = window.PrismEquipmentIcons.svg(this.value);
            });
        });

        function hasEditEquipmentUnsavedChanges() {
            const snap = window.editEquipmentSnapshot;
            if (!snap) return false;
            const current = snapshotEditEquipmentForm(
                document.getElementById("edit_condition")?.value || document.getElementById("edit_condition_locked")?.value,
                document.getElementById("edit_status")?.value || document.getElementById("edit_status_locked")?.value
            );
            const changed = Object.keys(snap).some(function (k) {
                return String(current[k] ?? "") !== String(snap[k] ?? "");
            });
            if (changed) return true;
            const reasonVal = (document.getElementById("edit_edit_reason")?.value || "").trim();
            if (reasonVal !== "") return true;
            const fileInput = document.getElementById("edit_equipment_image");
            if (fileInput && fileInput.files && fileInput.files.length > 0) return true;
            return false;
        }

        function closeEditEquipmentModal(force = false) {
            if (!force && hasEditEquipmentUnsavedChanges()) {
                const confirmModal = document.getElementById("discardEditEquipmentModal");
                if (confirmModal) {
                    confirmModal.classList.remove("hidden");
                    confirmModal.classList.add("flex");
                    return;
                }
            }
            const confirmModal = document.getElementById("discardEditEquipmentModal");
            if (confirmModal) {
                confirmModal.classList.add("hidden");
                confirmModal.classList.remove("flex");
            }
            if (window.closeEqSelectPanel) {
                closeEqSelectPanel();
            }
            document
                .getElementById("editEquipmentModal")
                .classList.add("hidden");

            document
                .getElementById("editEquipmentModal")
                .classList.remove("flex");
        }

        function cancelDiscardEditEquipment() {
            const confirmModal = document.getElementById("discardEditEquipmentModal");
            if (confirmModal) {
                confirmModal.classList.add("hidden");
                confirmModal.classList.remove("flex");
            }
        }

        function confirmDiscardEditEquipment() {
            closeEditEquipmentModal(true);
        }

        document.addEventListener("keydown", function (e) {
            if (e.key !== "Escape") return;
            const discardModal = document.getElementById("discardEditEquipmentModal");
            if (discardModal && !discardModal.classList.contains("hidden")) {
                e.preventDefault();
                cancelDiscardEditEquipment();
                return;
            }
            const editModal = document.getElementById("editEquipmentModal");
            if (editModal && !editModal.classList.contains("hidden")) {
                e.preventDefault();
                closeEditEquipmentModal(false);
            }
        });

        function lockDocumentStatus(selectId, hiddenId, status) {
            const select = document.getElementById(selectId);
            const hidden = document.getElementById(hiddenId);
            if (!select) return;
            const manual = ["Active", "Under Maintenance"];
            const current = status || "Active";
            select.querySelectorAll("option[data-locked-doc]").forEach(function (opt) { opt.remove(); });
            if (manual.indexOf(current) === -1) {
                const opt = new Option(current, current);
                opt.dataset.lockedDoc = "1";
                select.add(opt);
                select.value = current;
                select.disabled = true;
                select.removeAttribute("name");
                if (hidden) {
                    hidden.disabled = false;
                    hidden.name = "equipment_inventory_status";
                    hidden.value = current;
                }
                return;
            }
            select.disabled = false;
            select.name = "equipment_inventory_status";
            setEqSelectValue(selectId, current);
            if (hidden) {
                hidden.disabled = true;
                hidden.removeAttribute("name");
                hidden.value = "";
            }
        }

        function openStockMovementModal(equipmentId, equipmentName, onHand) {
            const modal = document.getElementById("stockMovementModal");
            if (!modal) return;
            document.getElementById("stockMovementEquipmentId").value = equipmentId;
            document.getElementById("stockMovementName").textContent = equipmentName || "Stock";
            document.getElementById("stockMovementOnHand").textContent = String(onHand ?? 0);
            document.getElementById("stockMovementQuantity").value = "";
            document.getElementById("stockMovementReason").value = "";
            const kind = document.getElementById("stockMovementKind");
            if (kind) kind.value = "issue";
            syncStockMovementHint();
            modal.classList.remove("hidden");
            modal.classList.add("flex");
        }

        function closeStockMovementModal() {
            const modal = document.getElementById("stockMovementModal");
            if (!modal) return;
            modal.classList.add("hidden");
            modal.classList.remove("flex");
        }

        function syncStockMovementHint() {
            const kind = document.getElementById("stockMovementKind");
            const hint = document.getElementById("stockMovementHint");
            const label = document.getElementById("stockMovementQtyLabel");
            if (!kind || !hint || !label) return;
            if (kind.value === "adjustment") {
                label.textContent = "Counted on hand";
                hint.textContent = "Enter what you counted. The difference from the book is posted as an adjustment.";
            } else if (kind.value === "spoilage") {
                label.textContent = "Quantity to write off";
                hint.textContent = "Removes damaged or unusable bulk stock. This does not create a disposal record.";
            } else {
                label.textContent = "Quantity to issue";
                hint.textContent = "Removes stock that was given out. The reason should say who received it.";
            }
        }

        function clearInventoryDisposeReasonError() {
            const reason = document.getElementById("inventoryDisposeReason");
            const reasonError = document.getElementById("inventoryDisposeReasonError");
            if (reason) {
                reason.classList.remove("border-rose-400", "ring-4", "ring-rose-100");
            }
            if (reasonError) {
                reasonError.textContent = "";
                reasonError.classList.add("hidden");
            }
        }

        function inventoryEquipmentIdentity(item) {
            const block = document.createElement("div");
            block.className = "min-w-0";

            const name = document.createElement("p");
            name.className = "font-semibold text-slate-900";
            name.textContent = item.name || "Equipment";

            const tag = document.createElement("p");
            tag.className = "mt-1 text-xs text-slate-400";
            tag.textContent = item.tag || "No Asset Tag";

            const meta = document.createElement("p");
            meta.className = "mt-0.5 text-xs text-slate-400";
            const category = item.category || "Uncategorized";
            const qty = item.qty === undefined || item.qty === null || item.qty === "" ? "1" : String(item.qty);
            meta.textContent = category + " · Qty " + qty;

            block.append(name, tag, meta);
            return block;
        }

        function fillInventoryDisposeEquipment(items) {
            const box = document.getElementById("inventoryDisposeEquipmentName");
            box.replaceChildren();
            items.forEach((item, index) => {
                const block = inventoryEquipmentIdentity(item);
                if (index > 0) {
                    block.classList.add("mt-3", "border-t", "border-slate-200", "pt-3");
                }
                box.appendChild(block);
            });
        }

        function openInventoryDisposeModal(equipmentId, equipmentName, roomId, assetTag, category, quantity) {
            document.getElementById("inventoryDisposeIds").innerHTML = "";
            document.getElementById("inventoryDisposeEquipmentId").value = equipmentId;
            document.getElementById("inventoryDisposeTitle").textContent = "Dispose equipment";
            fillInventoryDisposeEquipment([{
                name: equipmentName,
                tag: assetTag,
                category: category,
                qty: quantity,
            }]);
            setEqSelectValue("inventoryDisposeLocation", roomId ? String(roomId) : "");
            document.getElementById("inventoryDisposeReason").value = "";
            clearInventoryDisposeReasonError();
            showInventoryDisposeModal();
        }

        function openInventoryDisposeSelectedModal() {
            const boxes = getInventoryDisposableSelected();
            if (!boxes.length) return;

            const container = document.getElementById("inventoryDisposeIds");
            container.innerHTML = "";
            boxes.forEach((box) => {
                const input = document.createElement("input");
                input.type = "hidden";
                input.name = "equipment_ids[]";
                input.value = box.value;
                container.appendChild(input);
            });

            document.getElementById("inventoryDisposeEquipmentId").value = "";
            document.getElementById("inventoryDisposeTitle").textContent = "Dispose " + boxes.length + (boxes.length === 1 ? " item" : " items");
            fillInventoryDisposeEquipment(boxes.map((box) => ({
                name: box.dataset.name,
                tag: box.dataset.tag,
                category: box.dataset.category,
                qty: box.dataset.qty,
            })));
            setEqSelectValue("inventoryDisposeLocation", "");
            document.getElementById("inventoryDisposeReason").value = "";
            clearInventoryDisposeReasonError();
            showInventoryDisposeModal();
        }

        function openInventoryMarkReplacedModal(equipmentId, equipmentName) {
            document.getElementById("inventoryMarkReplacedEquipmentId").value = equipmentId;
            document.getElementById("inventoryMarkReplacedEquipmentName").textContent = equipmentName || "Equipment";
            document.getElementById("inventoryMarkReplacedReason").value = "";
            const modal = document.getElementById("inventoryMarkReplacedModal");
            modal.classList.remove("hidden");
            modal.classList.add("flex");
            if (window.lucide) window.lucide.createIcons();
        }

        function closeInventoryMarkReplacedModal() {
            const modal = document.getElementById("inventoryMarkReplacedModal");
            modal.classList.add("hidden");
            modal.classList.remove("flex");
        }

        function showInventoryDisposeModal() {
            const modal = document.getElementById("inventoryDisposeModal");
            modal.classList.remove("hidden");
            modal.classList.add("flex");
            document.body.style.overflow = "hidden";

            if (window.lucide) {
                window.lucide.createIcons();
            }

            const reason = document.getElementById("inventoryDisposeReason");
            if (reason) {
                setTimeout(function () {
                    reason.focus();
                }, 40);
            }
        }

        function closeInventoryDisposeModal() {
            const modal = document.getElementById("inventoryDisposeModal");
            modal.classList.add("hidden");
            modal.classList.remove("flex");
            document.body.style.overflow = "";
        }

        function validateInventoryDisposeForm(event) {
            const reason = document.getElementById("inventoryDisposeReason");
            const reasonError = document.getElementById("inventoryDisposeReasonError");
            if (!reason) return true;

            const value = String(reason.value || "").trim();
            if (value !== "") {
                clearInventoryDisposeReasonError();
                return true;
            }

            event.preventDefault();
            reason.classList.add("border-rose-400", "ring-4", "ring-rose-100");
            if (reasonError) {
                reasonError.textContent = "Enter a reason for disposal.";
                reasonError.classList.remove("hidden");
            }
            reason.focus();
            return false;
        }

        document.addEventListener("keydown", function (event) {
            if (event.key !== "Escape") return;
            const modal = document.getElementById("inventoryDisposeModal");
            if (!modal || modal.classList.contains("hidden")) return;
            closeInventoryDisposeModal();
        });

        function openInventoryTransferToModal(equipmentId, equipmentName, roomName, assetTag, trackingMode, quantity) {
            document.getElementById("inventoryTransferEquipmentId").value = equipmentId;
            document.getElementById("inventoryTransferEquipmentName").textContent = equipmentName || "Equipment";
            document.getElementById("inventoryTransferCurrentRoom").textContent = roomName || "—";
            document.getElementById("inventoryTransferAssetTag").textContent = assetTag || "No asset tag";
            resetInventoryTransferDestination("inventoryTransfer");
            setInventoryTransferQuantity("inventoryTransfer", trackingMode, quantity);
            document.getElementById("inventoryTransferRemarks").value = "";

            const modal = document.getElementById("inventoryTransferToModal");
            modal.classList.remove("hidden");
            modal.classList.add("flex");
            if (window.lucide) window.lucide.createIcons();
        }

        function closeInventoryTransferToModal() {
            const modal = document.getElementById("inventoryTransferToModal");
            modal.classList.add("hidden");
            modal.classList.remove("flex");
        }

        function openInventoryTransferAllModal() {
            const count = Number(document.getElementById("inventoryTransferAllCount")?.dataset.count || 0);
            if (!count) return;

            resetInventoryTransferDestination("inventoryTransferAll");
            document.getElementById("inventoryTransferAllRemarks").value = "";

            const modal = document.getElementById("inventoryTransferAllModal");
            modal.classList.remove("hidden");
            modal.classList.add("flex");
            if (window.lucide) window.lucide.createIcons();
        }

        function closeInventoryTransferAllModal() {
            const modal = document.getElementById("inventoryTransferAllModal");
            modal.classList.add("hidden");
            modal.classList.remove("flex");
        }

        function getInventorySelectedIds() {
            return Array.from(document.querySelectorAll('.inventory-stock-checkbox:checked'))
                .map((input) => Number(input.value))
                .filter((id) => Number.isFinite(id) && id > 0);
        }

        function getInventoryDisposableSelected() {
            return Array.from(document.querySelectorAll('.inventory-stock-checkbox:checked'))
                .filter((input) => input.dataset.disposable === '1');
        }

        function syncInventoryTransferSelection() {
            const selected = getInventorySelectedIds();
            const disposableSelected = getInventoryDisposableSelected();
            const countEl = document.getElementById('inventoryTransferSelectedCount');
            const btn = document.getElementById('inventoryTransferSelectedBtn');
            const selectAll = document.getElementById('inventorySelectAllPage');
            const boxes = document.querySelectorAll('.inventory-stock-checkbox');

            if (countEl) countEl.textContent = String(selected.length);
            if (btn) btn.disabled = selected.length === 0;

            const inlineBtn = document.getElementById('inventoryInlineTransferBtn');
            const inlineCount = document.getElementById('inventoryInlineTransferCount');
            if (inlineCount) inlineCount.textContent = String(selected.length);
            if (inlineBtn) inlineBtn.classList.toggle('hidden', selected.length === 0);

            const disposeCount = document.getElementById('inventoryDisposeSelectedCount');
            const disposeBtn = document.getElementById('inventoryDisposeSelectedBtn');
            if (disposeCount) disposeCount.textContent = String(disposableSelected.length);
            if (disposeBtn) disposeBtn.disabled = disposableSelected.length === 0;

            const toolsBadge = document.getElementById('inventoryToolsBadge');
            if (toolsBadge) {
                const pendingTransfers = {{ (int) ($pendingTransferCount ?? 0) }};
                const badgeTotal = selected.length > 0 ? selected.length : pendingTransfers;
                toolsBadge.textContent = String(badgeTotal);
                toolsBadge.classList.toggle('hidden', badgeTotal <= 0);
            }

            if (selectAll && boxes.length) {
                selectAll.checked = selected.length === boxes.length;
                selectAll.indeterminate = selected.length > 0 && selected.length < boxes.length;
            }
        }

        function toggleInventorySelectAllPage(source) {
            document.querySelectorAll('.inventory-stock-checkbox').forEach((input) => {
                input.checked = !!source.checked;
            });
            syncInventoryTransferSelection();
        }

        function openInventoryTransferSelectedModal() {
            const selected = Array.from(document.querySelectorAll('.inventory-stock-checkbox:checked'));
            if (!selected.length) return;

            const items = selected.map((input) => ({
                id: input.value,
                name: input.dataset.name || 'Item',
                tag: input.dataset.tag || '',
                category: input.dataset.category || '',
                qty: input.dataset.qty || '1',
            }));

            const countLabel = document.getElementById('inventoryTransferSelectedModalCount');
            if (countLabel) countLabel.textContent = String(items.length);

            buildInventoryBatchTransferRows(
                document.getElementById('inventoryTransferSelectedRows'),
                document.getElementById('inventoryTransferSelectedRowTemplate'),
                items
            );

            initInventoryTransferCarousel(items);

            const applyAll = document.getElementById('inventoryTransferSelectedApplyAll');
            if (applyAll) applyAll.classList.toggle('hidden', items.length < 2);

            document.getElementById('inventoryTransferSelectedRemarks').value = '';

            const modal = document.getElementById('inventoryTransferSelectedModal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            if (window.lucide) window.lucide.createIcons();
        }

        let invTransferCarouselIdx = 0;

        function initInventoryTransferCarousel(items) {
            invTransferCarouselIdx = 0;
            const nav = document.getElementById('inventoryTransferSelectedCarouselNav');
            const pills = document.getElementById('inventoryTransferSelectedPills');
            if (!nav || !pills) return;
            const multi = items.length > 1;
            nav.classList.toggle('hidden', !multi);
            nav.classList.toggle('flex', multi);
            pills.innerHTML = items.map((it, idx) =>
                `<button type="button" data-slide-pill="${idx}" onclick="goToInventoryTransferSlide(${idx})" title="${String(it.tag || it.name || ('Item ' + (idx + 1))).replace(/"/g, '&quot;')}" class="inline-flex h-7 items-center gap-1 rounded-full px-2.5 text-xs font-semibold transition"><span>Item ${idx + 1}</span></button>`
            ).join('');
            renderInventoryTransferSlide();
        }

        function goToInventoryTransferSlide(idx) {
            const container = document.getElementById('inventoryTransferSelectedRows');
            if (!container) return;
            const slides = Array.from(container.children);
            if (!slides.length) return;
            invTransferCarouselIdx = Math.max(0, Math.min(idx, slides.length - 1));
            renderInventoryTransferSlide();
        }

        function stepInventoryTransferSlide(delta) {
            goToInventoryTransferSlide(invTransferCarouselIdx + delta);
        }

        function renderInventoryTransferSlide() {
            const container = document.getElementById('inventoryTransferSelectedRows');
            if (!container) return;
            const slides = Array.from(container.children);
            const total = slides.length;
            slides.forEach((slide, i) => {
                slide.classList.toggle('hidden', total > 1 && i !== invTransferCarouselIdx);
            });
            const counter = document.getElementById('inventoryTransferSelectedCounter');
            if (counter) counter.textContent = (invTransferCarouselIdx + 1) + ' of ' + total;
            const prevBtn = document.getElementById('inventoryTransferSelectedPrev');
            const nextBtn = document.getElementById('inventoryTransferSelectedNext');
            if (prevBtn) prevBtn.disabled = invTransferCarouselIdx <= 0;
            if (nextBtn) nextBtn.disabled = invTransferCarouselIdx >= total - 1;
            document.querySelectorAll('#inventoryTransferSelectedPills [data-slide-pill]').forEach((pill) => {
                const i = Number(pill.getAttribute('data-slide-pill'));
                const active = i === invTransferCarouselIdx;
                pill.className = 'inline-flex h-7 items-center gap-1 rounded-full px-2.5 text-xs font-semibold transition ' + (
                    active
                        ? 'bg-[#0025cc] text-white shadow-sm'
                        : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                );
            });
        }

        document.addEventListener('invalid', function (event) {
            const container = document.getElementById('inventoryTransferSelectedRows');
            if (!container || !container.contains(event.target)) return;
            const slides = Array.from(container.children);
            const idx = slides.findIndex((slide) => slide.contains(event.target));
            if (idx >= 0 && idx !== invTransferCarouselIdx) {
                goToInventoryTransferSlide(idx);
            }
        }, true);

        function closeInventoryTransferSelectedModal() {
            const modal = document.getElementById('inventoryTransferSelectedModal');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        document.addEventListener('DOMContentLoaded', () => {
            syncInventoryTransferSelection();
        });
    </script>

    @if ($canTransfer)
    <div
        id="inventoryTransferSelectedModal"
        class="fixed inset-0 z-50 hidden items-center justify-center bg-[#0b1220]/70 p-4"
    >
        <div class="flex max-h-[92vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
            <div class="shrink-0 border-b border-slate-200 px-6 py-5">
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <div class="mb-3 flex h-10 w-10 items-center justify-center rounded-full bg-sky-50 text-sky-700">
                            <i data-lucide="check-square" class="h-4 w-4"></i>
                        </div>
                        <h2 class="text-lg font-semibold tracking-tight text-slate-950">Deploy selected</h2>
                        <p class="mt-1 text-sm text-slate-500">
                            Choose a destination for each of
                            <span id="inventoryTransferSelectedModalCount" class="font-semibold text-slate-800">0</span>
                            selected item(s). Destinations can differ.
                        </p>
                    </div>
                    <button type="button" onclick="closeInventoryTransferSelectedModal()" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700" aria-label="Close">
                        <i data-lucide="x" class="h-5 w-5"></i>
                    </button>
                </div>
            </div>

            <form
                action="{{ $equipmentActionBase }}/transfer-batch"
                method="POST"
                class="flex min-h-0 flex-1 flex-col"
                data-pur-confirm="{{ $transferNeedsApproval ? 'These items will be sent for the Administrator\'s approval. They stay where they are until approved.' : 'The selected items will be transferred to the destinations you chose.' }}"
                data-pur-confirm-title="{{ $transferNeedsApproval ? 'Send for approval?' : 'Save transfer?' }}"
                data-pur-confirm-ok="{{ $transferNeedsApproval ? 'Send for approval' : 'Save' }}"
                data-pur-confirm-close="1"
            >
                @csrf

                <div class="min-h-0 flex-1 space-y-5 overflow-y-auto px-6 py-6">
                    @if ($transferNeedsApproval ?? false)
                        <div class="flex items-start gap-2.5 rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-3 text-xs leading-5 text-amber-900">
                            <i data-lucide="shield-alert" class="mt-0.5 h-4 w-4 shrink-0"></i>
                            <p>
                                <span class="font-semibold">Needs the Administrator's approval.</span>
                                Items with the same destination are grouped into one request.
                            </p>
                        </div>
                    @endif

                    <div class="flex items-center justify-between gap-3">
                        <p class="text-sm font-semibold text-slate-800">Per-item destinations</p>
                        <button
                            type="button"
                            id="inventoryTransferSelectedApplyAll"
                            onclick="applyFirstBatchDestinationToAll(document.getElementById('inventoryTransferSelectedRows'))"
                            class="text-xs font-semibold text-[#0025cc] transition hover:text-blue-800"
                        >
                            Apply first to all
                        </button>
                    </div>

                    <div id="inventoryTransferSelectedCarouselNav" class="hidden flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200/80 bg-slate-50/80 px-3 py-2">
                        <div id="inventoryTransferSelectedPills" class="flex flex-wrap items-center gap-1.5"></div>
                        <div class="flex items-center gap-1.5">
                            <span id="inventoryTransferSelectedCounter" class="mr-1 text-xs font-medium tabular-nums text-slate-500">1 of 1</span>
                            <button type="button" id="inventoryTransferSelectedPrev" onclick="stepInventoryTransferSlide(-1)" class="inline-flex h-7 items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40">&lsaquo; Prev</button>
                            <button type="button" id="inventoryTransferSelectedNext" onclick="stepInventoryTransferSlide(1)" class="inline-flex h-7 items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40">Next &rsaquo;</button>
                        </div>
                    </div>

                    <div id="inventoryTransferSelectedRows" class="space-y-3"></div>

                    <div>
                        <div class="mb-2 flex items-center justify-between gap-4">
                            <label for="inventoryTransferSelectedRemarks" class="text-sm font-semibold text-slate-700">Remarks</label>
                            <span class="text-xs text-slate-400">Optional</span>
                        </div>
                        <textarea id="inventoryTransferSelectedRemarks" name="remarks" rows="3" placeholder="e.g. 5 mice for Room 204" class="w-full resize-none rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm leading-6 text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-slate-400 focus:ring-4 focus:ring-slate-100"></textarea>
                    </div>
                </div>

                <div class="flex shrink-0 items-center justify-end gap-3 border-t border-slate-200 bg-slate-50 px-6 py-4">
                    <button type="button" onclick="closeInventoryTransferSelectedModal()" class="inline-flex h-10 items-center justify-center px-2 text-sm font-medium text-slate-600 transition hover:text-slate-950">Cancel</button>
                    <button type="submit" class="inline-flex h-10 items-center justify-center rounded-lg bg-[#0025cc] px-4 text-sm font-semibold text-white transition hover:bg-blue-800">{{ $transferNeedsApproval ? 'Send for approval' : 'Save' }}</button>
                </div>
            </form>
        </div>

        @include('maintenance-personnel.equipment.partials.inventory-transfer-batch-row-template', [
            'templateId' => 'inventoryTransferSelectedRowTemplate',
            'prefixBase' => 'invSel',
            'roomOptions' => $deployRooms ?? collect(),
        ])
    </div>

    <div
        id="inventoryTransferToModal"
        class="fixed inset-0 z-50 hidden items-center justify-center bg-[#0b1220]/70 p-4"
    >
        <div class="flex max-h-[85vh] w-full max-w-xl flex-col overflow-hidden rounded-2xl border border-black/5 bg-white shadow-[0_24px_80px_rgba(0,0,0,0.16)]">
            <div class="flex shrink-0 items-start justify-between gap-6 px-6 pb-5 pt-6">
                <div class="min-w-0">
                    <div class="mb-4 flex h-10 w-10 items-center justify-center rounded-full bg-sky-50 text-sky-700">
                        <i data-lucide="move" class="h-4 w-4"></i>
                    </div>
                    <h2 class="text-lg font-semibold tracking-tight text-slate-950">Deploy equipment</h2>
                    <p class="mt-2 text-sm leading-6 text-slate-500">
                        Send this item to a room, a person or a department. It lands in Holding until placed on the floor.
                    </p>
                </div>
                <button type="button" onclick="closeInventoryTransferToModal()" class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-900" aria-label="Close">
                    <i data-lucide="x" class="h-4 w-4"></i>
                </button>
            </div>

            <form action="{{ $equipmentActionBase }}/transfer" method="POST" class="flex min-h-0 flex-1 flex-col">
                @csrf
                <input type="hidden" name="equipment_id" id="inventoryTransferEquipmentId" value="" />

                <div class="min-h-0 flex-1 overflow-y-auto border-y border-slate-100 px-6 py-5 space-y-5">
                    <div class="divide-y divide-slate-100 overflow-hidden rounded-xl border border-slate-200 bg-slate-50/60">
                        <div class="flex items-center justify-between gap-6 px-4 py-3.5">
                            <span class="shrink-0 text-sm text-slate-500">Equipment</span>
                            <span id="inventoryTransferEquipmentName" class="min-w-0 truncate text-right text-sm font-semibold text-slate-950"></span>
                        </div>
                        <div class="flex items-center justify-between gap-6 px-4 py-3.5">
                            <span class="shrink-0 text-sm text-slate-500">Asset tag</span>
                            <span id="inventoryTransferAssetTag" class="min-w-0 truncate text-right text-sm font-medium text-slate-800"></span>
                        </div>
                        <div class="flex items-center justify-between gap-6 px-4 py-3.5">
                            <span class="shrink-0 text-sm text-slate-500">Current room</span>
                            <span id="inventoryTransferCurrentRoom" class="min-w-0 truncate text-right text-sm font-medium text-slate-800"></span>
                        </div>
                    </div>

                    @include('maintenance-personnel.equipment.partials.inventory-transfer-destination', ['prefix' => 'inventoryTransfer'])

                    <div>
                        <label for="inventoryTransferRemarks" class="mb-2 block text-sm font-medium text-slate-700">Remarks (optional)</label>
                        <textarea id="inventoryTransferRemarks" name="remarks" rows="3" placeholder="e.g. Deployed for Room 204 use" class="w-full rounded-lg border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-slate-400 focus:ring-4 focus:ring-slate-100"></textarea>
                    </div>
                </div>

                <div class="flex shrink-0 items-center justify-end gap-2 px-6 py-4">
                    <button type="button" onclick="closeInventoryTransferToModal()" class="h-10 rounded-xl px-4 text-sm font-medium text-slate-600 transition hover:bg-slate-100">Cancel</button>
                    <button type="submit" class="h-10 rounded-xl bg-[#0025cc] px-5 text-sm font-medium text-white transition hover:bg-blue-800">{{ $transferNeedsApproval ? 'Send for approval' : 'Transfer' }}</button>
                </div>
            </form>
        </div>
    </div>

    <div
        id="inventoryTransferAllModal"
        class="fixed inset-0 z-50 hidden items-center justify-center bg-[#0b1220]/70 p-4"
    >
        <div class="w-full max-w-lg overflow-hidden rounded-2xl border border-black/5 bg-white shadow-[0_24px_80px_rgba(0,0,0,0.16)]">
            <div class="flex items-start justify-between gap-6 px-6 pb-5 pt-6">
                <div class="min-w-0">
                    <div class="mb-4 flex h-10 w-10 items-center justify-center rounded-full bg-sky-50 text-sky-700">
                        <i data-lucide="boxes" class="h-4 w-4"></i>
                    </div>
                    <h2 class="text-lg font-semibold tracking-tight text-slate-950">Transfer all equipment in storage</h2>
                    <p class="mt-2 text-sm leading-6 text-slate-500">
                        Deploy all
                        <span
                            id="inventoryTransferAllCount"
                            data-count="{{ count($stockTransferIds ?? []) }}"
                            class="font-semibold text-slate-800"
                        >{{ number_format(count($stockTransferIds ?? [])) }}</span>
                        filtered storage item(s) to one room, person or department.
                    </p>
                </div>
                <button type="button" onclick="closeInventoryTransferAllModal()" class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-900" aria-label="Close">
                    <i data-lucide="x" class="h-4 w-4"></i>
                </button>
            </div>

            <form
                action="{{ $equipmentActionBase }}/transfer-batch"
                method="POST"
                data-pur-confirm="{{ $transferNeedsApproval ? 'Every filtered storage item will be sent for the Administrator\'s approval. They stay where they are until approved.' : 'Every filtered storage item will be transferred to the destination you chose.' }}"
                data-pur-confirm-title="{{ $transferNeedsApproval ? 'Send for approval?' : 'Save transfer?' }}"
                data-pur-confirm-ok="{{ $transferNeedsApproval ? 'Send for approval' : 'Save' }}"
                data-pur-confirm-close="1"
            >
                @csrf
                @foreach (($stockTransferIds ?? []) as $transferId)
                    <input type="hidden" name="equipment_ids[]" value="{{ $transferId }}" />
                @endforeach

                <div class="max-h-[60vh] overflow-y-auto border-y border-slate-100 px-6 py-5 space-y-5">
                    @include('maintenance-personnel.equipment.partials.inventory-transfer-destination', ['prefix' => 'inventoryTransferAll'])

                    <div>
                        <label for="inventoryTransferAllRemarks" class="mb-2 block text-sm font-medium text-slate-700">Remarks (optional)</label>
                        <textarea id="inventoryTransferAllRemarks" name="remarks" rows="3" placeholder="e.g. Deployed filtered equipment to Computer Laboratory 1" class="w-full rounded-lg border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-slate-400 focus:ring-4 focus:ring-slate-100"></textarea>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 px-6 py-4">
                    <button type="button" onclick="closeInventoryTransferAllModal()" class="h-10 rounded-xl px-4 text-sm font-medium text-slate-600 transition hover:bg-slate-100">Cancel</button>
                    <button type="submit" class="h-10 rounded-xl bg-[#0025cc] px-5 text-sm font-medium text-white transition hover:bg-blue-800">{{ $transferNeedsApproval ? 'Send for approval' : 'Save' }}</button>
                </div>
            </form>
        </div>
    </div>
    @endif

    @if ($canManage)
    <div
        id="inventoryMarkReplacedModal"
        class="fixed inset-0 z-50 hidden items-center justify-center bg-[#0b1220]/70 p-4"
        onclick="if (event.target === this) closeInventoryMarkReplacedModal()"
    >
        <div class="w-full max-w-md overflow-hidden rounded-2xl border border-black/5 bg-white shadow-[0_24px_80px_rgba(0,0,0,0.16)]">
            <div class="flex items-start justify-between gap-6 px-6 pb-5 pt-6">
                <div class="min-w-0">
                    <div class="mb-4 flex h-10 w-10 items-center justify-center rounded-full bg-blue-50 text-blue-700">
                        <i data-lucide="replace" class="h-4 w-4"></i>
                    </div>
                    <h2 class="text-lg font-semibold tracking-tight text-slate-950">Mark as Replaced</h2>
                    <p class="mt-2 text-sm leading-6 text-slate-500">
                        No replacement unit will be installed. This closes For Replacement so the unit can be moved to Disposal.
                    </p>
                </div>
                <button
                    type="button"
                    onclick="closeInventoryMarkReplacedModal()"
                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-900"
                    aria-label="Close modal"
                >
                    <i data-lucide="x" class="h-4 w-4"></i>
                </button>
            </div>
            <form action="{{ $markReplacedAction }}" method="POST">
                @csrf
                <input type="hidden" name="equipment_id" id="inventoryMarkReplacedEquipmentId" value="" />
                <div class="space-y-5 border-y border-slate-100 px-6 py-5">
                    <div>
                        <p class="mb-1 text-sm font-medium text-slate-700">Equipment</p>
                        <div id="inventoryMarkReplacedEquipmentName" class="rounded-lg border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-sm text-slate-900"></div>
                    </div>
                    <div>
                        <label for="inventoryMarkReplacedReason" class="mb-2 block text-sm font-medium text-slate-700">
                            Reason <span class="text-red-500">*</span>
                        </label>
                        <textarea
                            id="inventoryMarkReplacedReason"
                            name="reason"
                            rows="3"
                            required
                            maxlength="1000"
                            placeholder="Why is there no successor for this unit?"
                            class="w-full rounded-lg border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 outline-none transition hover:border-slate-300 focus:border-slate-400 focus:ring-4 focus:ring-slate-100"
                        ></textarea>
                    </div>
                </div>
                <div class="flex items-center justify-end gap-2 px-6 py-4">
                    <button type="button" onclick="closeInventoryMarkReplacedModal()" class="h-10 rounded-xl px-4 text-sm font-medium text-slate-600 transition hover:bg-slate-100">
                        Cancel
                    </button>
                    <button type="submit" class="h-10 rounded-xl bg-[#0025cc] px-5 text-sm font-medium text-white transition hover:bg-blue-800">
                        Mark as replaced
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif

    @if ($canManage)
    <div
        id="stockMovementModal"
        class="fixed inset-0 z-50 hidden items-center justify-center bg-[#0b1220]/70 p-4"
        onclick="if (event.target === this) closeStockMovementModal()"
    >
        <div class="w-full max-w-md overflow-hidden rounded-2xl border border-black/5 bg-white shadow-[0_24px_80px_rgba(0,0,0,0.16)]">
            <div class="flex items-start justify-between gap-6 px-6 pb-5 pt-6">
                <div>
                    <h2 class="text-lg font-semibold tracking-tight text-slate-950">Stock movement</h2>
                    <p class="mt-2 text-sm leading-6 text-slate-500">
                        <span id="stockMovementName" class="font-medium text-slate-800"></span>
                        · On hand <span id="stockMovementOnHand">0</span>
                    </p>
                </div>
                <button type="button" onclick="closeStockMovementModal()" class="flex h-8 w-8 items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-900" aria-label="Close">
                    <i data-lucide="x" class="h-4 w-4"></i>
                </button>
            </div>
            <form action="{{ url('/admin/inventory/stock-movement') }}" method="POST">
                @csrf
                <input type="hidden" name="equipment_id" id="stockMovementEquipmentId" value="" />
                <div class="space-y-4 border-y border-slate-100 px-6 py-5">
                    <div>
                        <label for="stockMovementKind" class="mb-2 block text-sm font-medium text-slate-700">Type</label>
                        <select id="stockMovementKind" name="kind" onchange="syncStockMovementHint()" class="w-full rounded-lg border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900">
                            <option value="issue">Issue</option>
                            <option value="spoilage">Spoilage / write-off</option>
                            <option value="adjustment">Count adjustment</option>
                        </select>
                        <p id="stockMovementHint" class="mt-1.5 text-[11px] leading-4 text-slate-500"></p>
                    </div>
                    <div>
                        <label for="stockMovementQuantity" id="stockMovementQtyLabel" class="mb-2 block text-sm font-medium text-slate-700">Quantity</label>
                        <input id="stockMovementQuantity" name="quantity" type="number" min="0" required class="w-full rounded-lg border border-slate-200 px-3.5 py-2.5 text-sm" />
                    </div>
                    <div>
                        <label for="stockMovementReason" class="mb-2 block text-sm font-medium text-slate-700">Reason <span class="text-red-500">*</span></label>
                        <textarea id="stockMovementReason" name="reason" rows="3" required maxlength="1000" class="w-full rounded-lg border border-slate-200 px-3.5 py-2.5 text-sm" placeholder="Why is this quantity changing?"></textarea>
                    </div>
                </div>
                <div class="flex items-center justify-end gap-2 px-6 py-4">
                    <button type="button" onclick="closeStockMovementModal()" class="h-10 rounded-xl px-4 text-sm font-medium text-slate-600 transition hover:bg-slate-100">Cancel</button>
                    <button type="submit" class="h-10 rounded-xl bg-[#0025cc] px-5 text-sm font-medium text-white transition hover:bg-blue-800">Post</button>
                </div>
            </form>
        </div>
    </div>
    @endif

    @if ($canManage || $canEditStatus)
    <div
        id="inventoryDisposeModal"
        class="fixed inset-0 z-50 hidden items-center justify-center bg-[#0b1220]/70 p-4"
        onclick="if (event.target === this) closeInventoryDisposeModal()"
    >
        <div class="w-full max-w-md overflow-hidden rounded-2xl border border-black/5 bg-white shadow-[0_24px_80px_rgba(0,0,0,0.16)]">
            <div class="flex items-start justify-between gap-6 px-6 pb-5 pt-6">
                <div class="min-w-0">
                    <div class="mb-4 flex h-10 w-10 items-center justify-center rounded-full bg-rose-50 text-rose-600">
                        <i data-lucide="archive-x" class="h-4 w-4"></i>
                    </div>
                    <h2 id="inventoryDisposeTitle" class="text-lg font-semibold tracking-tight text-slate-950">
                        Dispose equipment
                    </h2>
                    <p class="mt-2 text-sm leading-6 text-slate-500">
                        Only Defective or Damaged equipment can be sent to Equipment Disposal. It stays pending until you finalize it there, and it can be restored with the condition it had before.
                    </p>
                </div>
                <button
                    type="button"
                    onclick="closeInventoryDisposeModal()"
                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-900"
                    aria-label="Close modal"
                >
                    <i data-lucide="x" class="h-4 w-4"></i>
                </button>
            </div>

            <form action="{{ $disposeAction }}" method="POST" novalidate onsubmit="return validateInventoryDisposeForm(event)">
                @csrf
                <input type="hidden" name="equipment_id" id="inventoryDisposeEquipmentId" value="" />
                <div id="inventoryDisposeIds"></div>

                <div class="border-y border-slate-100 px-6 py-5">
                    <div class="space-y-5">
                        <div>
                            <p class="mb-1 text-sm font-medium text-slate-700">Equipment</p>
                            <div id="inventoryDisposeEquipmentName" class="max-h-48 overflow-y-auto rounded-lg border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-sm text-slate-900"></div>
                        </div>

                        <div>
                            <label for="inventoryDisposeReason" class="mb-2 block text-sm font-medium text-slate-700">
                                Reason <span class="text-red-500">*</span>
                            </label>
                            <textarea
                                id="inventoryDisposeReason"
                                name="reason"
                                rows="3"
                                required
                                maxlength="1000"
                                placeholder="Why is this equipment being disposed?"
                                oninput="clearInventoryDisposeReasonError()"
                                class="w-full rounded-lg border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 hover:border-slate-300 focus:border-slate-400 focus:ring-4 focus:ring-slate-100"
                            ></textarea>
                            <p id="inventoryDisposeReasonError" class="mt-1.5 hidden text-xs font-medium text-rose-600"></p>
                        </div>

                        <div>
                            <label for="inventoryDisposeLocation" class="mb-2 block text-sm font-medium text-slate-700">
                                Location <span class="text-red-500">*</span>
                            </label>
                            <select
                                id="inventoryDisposeLocation"
                                name="room_id"
                                required
                                data-searchable="1"
                                data-search-placeholder="Search rooms…"
                                class="w-full rounded-lg border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 outline-none transition hover:border-slate-300 focus:border-slate-400 focus:ring-4 focus:ring-slate-100"
                            >
                                <option value="">Select room</option>
                                @foreach ($disposalRooms as $room)
                                    <option value="{{ $room->room_id }}">
                                        {{ \App\Support\RoomCategories::isStorageType($room->room_type ?? null) ? 'Storage · '.$room->room_name : $room->room_name }}
                                    </option>
                                @endforeach
                            </select>
                            <p class="mt-1.5 text-[11px] leading-4 text-slate-500">The equipment is transferred to this room.</p>
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 px-6 py-4">
                    <button
                        type="button"
                        onclick="closeInventoryDisposeModal()"
                        class="h-10 rounded-xl px-4 text-sm font-medium text-slate-600 transition hover:bg-slate-100"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        class="h-10 rounded-xl bg-rose-600 px-5 text-sm font-medium text-white transition hover:bg-rose-700"
                    >
                        {{ \App\Support\DisposalRequests::requiresApproval() ? 'Send for approval' : 'Dispose' }}
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif

    @include('layouts.partials.equipment-layout-icons')
    @include('layouts.partials.equipment-asset-tag')
    @include('layouts.partials.equipment-category-detect')
    @include('layouts.partials.equipment-photo-viewer')

    <style>
        .eq-modal-scroll {
            scrollbar-width: thin;
            scrollbar-color: #94a3b8 transparent;
        }

        .eq-modal-scroll::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }

        .eq-modal-scroll::-webkit-scrollbar-track {
            background: transparent;
        }

        .eq-modal-scroll::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 999px;
        }

        .eq-modal-scroll::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }

        .monitoring-scroll {
            scrollbar-gutter: stable;
            scrollbar-width: thin;
            scrollbar-color: #cbd5e1 transparent;
        }

        .monitoring-scroll::-webkit-scrollbar {
            width: 8px;
        }

        .monitoring-scroll::-webkit-scrollbar-track {
            background: transparent;
        }

        .monitoring-scroll::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 999px;
            border: 2px solid transparent;
            background-clip: content-box;
        }
    </style>

    <script>
        (function () {
            let activeMenu = null;
            let activeTrigger = null;
            let menuOpenedAt = 0;

            function closeEqMenus() {
                document.querySelectorAll('[data-eq-menu]').forEach(function (menu) {
                    menu.classList.add('hidden');
                });
                if (activeTrigger) {
                    activeTrigger.setAttribute('aria-expanded', 'false');
                }
                activeMenu = null;
                activeTrigger = null;
            }

            function positionEqMenu(trigger, menu) {
                if (menu.parentNode !== document.body) {
                    document.body.appendChild(menu);
                }

                menu.style.position = 'fixed';
                menu.style.zIndex = '9999';
                menu.style.visibility = 'hidden';
                menu.classList.remove('hidden');

                const rect = trigger.getBoundingClientRect();
                const menuWidth = menu.offsetWidth || 200;
                const menuHeight = menu.offsetHeight || 160;
                const gap = 6;
                const margin = 12;

                let left = rect.right - menuWidth;
                if (left < margin) {
                    left = Math.max(margin, rect.left);
                }
                if (left + menuWidth > window.innerWidth - margin) {
                    left = Math.max(margin, window.innerWidth - menuWidth - margin);
                }

                const spaceBelow = window.innerHeight - rect.bottom - margin;
                let top = rect.bottom + gap;
                if (spaceBelow < menuHeight && rect.top - margin > menuHeight) {
                    top = rect.top - menuHeight - gap;
                }
                if (top < margin) {
                    top = margin;
                }

                menu.style.left = Math.round(left) + 'px';
                menu.style.top = Math.round(top) + 'px';
                menu.style.visibility = '';
            }

            window.closeEqMenus = closeEqMenus;

            window.toggleEqMenu = function (trigger, menuId, evt) {
                if (evt && typeof evt.stopPropagation === 'function') {
                    evt.stopPropagation();
                }

                const menu = document.getElementById(menuId);
                if (!menu || !trigger) return;

                const isSame = activeMenu === menu && !menu.classList.contains('hidden');
                closeEqMenus();
                if (isSame) return;

                positionEqMenu(trigger, menu);
                trigger.setAttribute('aria-expanded', 'true');
                activeMenu = menu;
                activeTrigger = trigger;
                menuOpenedAt = Date.now();

                if (window.lucide && menu.querySelector('i[data-lucide]')) {
                    window.lucide.createIcons();
                }
            };

            window.toggleEqSecondaryFilters = function () {
                const panel = document.getElementById('eqSecondaryFiltersPanel');
                const btn = document.getElementById('eqSecondaryFiltersBtn');
                if (!panel || !btn) return;
                const willOpen = panel.classList.contains('hidden');
                panel.classList.toggle('hidden', !willOpen);
                btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
                if (willOpen && window.lucide) {
                    window.lucide.createIcons();
                }
            };

            document.addEventListener('click', function (event) {
                if (!activeMenu || !activeTrigger) return;
                if (activeMenu.contains(event.target) || activeTrigger.contains(event.target)) return;
                closeEqMenus();
            });

            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && activeMenu) {
                    closeEqMenus();
                }
            });

            window.addEventListener('scroll', function (event) {
                if (!activeMenu) return;
                if (Date.now() - menuOpenedAt < 100) return;
                if (event.target && activeMenu.contains(event.target)) return;
                closeEqMenus();
            }, true);

            window.addEventListener('resize', function () {
                if (activeMenu) closeEqMenus();
            });
        })();
    </script>

    @if ($isInventoryHub && $canManage && request()->boolean('add'))
        <script>
            (function () {
                let opened = false;
                function triggerAddEquipmentModal() {
                    if (opened || typeof openAddEquipmentModal !== 'function') return;
                    const modal = document.getElementById('addEquipmentModal');
                    if (!modal) return;
                    opened = true;
                    openAddEquipmentModal();
                    try {
                        const url = new URL(window.location.href);
                        url.searchParams.delete('add');
                        window.history.replaceState({}, '', url.toString());
                    } catch (e) {}
                }

                document.addEventListener('alpine:initialized', triggerAddEquipmentModal);
                window.addEventListener('load', function () {
                    setTimeout(triggerAddEquipmentModal, 50);
                });
            })();
        </script>
    @endif

    <script>
        window.toggleEqGroup = function (groupKey, btn) {
            if (!groupKey) return;
            var rows = document.querySelectorAll('tr[data-eq-group-body="' + groupKey + '"]');
            if (!rows.length) return;
            var opening = rows[0].classList.contains('hidden');
            rows.forEach(function (tr) {
                tr.classList.toggle('hidden', !opening);
            });
            if (btn) {
                btn.setAttribute('aria-expanded', opening ? 'true' : 'false');
                var icon = btn.querySelector('.eq-group-chevron');
                if (icon) {
                    icon.style.transform = opening ? 'rotate(90deg)' : '';
                }
            }
            if (window.lucide && typeof window.lucide.createIcons === 'function') {
                window.lucide.createIcons();
            }
        };
    </script>

@endsection
