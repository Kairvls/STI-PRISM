<?php

namespace App\Services;

use App\Support\BorrowingDecisionMail;
use App\Support\BorrowingFees;
use App\Support\BorrowReportConflicts;
use App\Support\BorrowingSlipNumber;
use App\Support\ComputerSetQrCodes;
use App\Support\Custodians;
use App\Support\EquipmentConditions;
use App\Support\EquipmentInventoryStatuses;
use App\Support\EventNames;
use App\Support\EventTypes;
use App\Support\ReportItems;
use App\Support\RoomCategories;
use App\Support\WorkflowNotifier;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class BorrowingSubmissionService
{
    /** Statuses that actually hold stock (approved & out). Pending requests do not block stock until approved. */
    public const RESERVED_STATUSES = ['Ready for Pickup', 'Borrowed', 'Overdue'];

    /** Equipment inventory statuses eligible for online borrower reservations (even while currently out). */
    public const RESERVABLE_INVENTORY_STATUSES = [
        EquipmentInventoryStatuses::ACTIVE,
        EquipmentInventoryStatuses::BORROWED,
        'Ready for Pickup',
    ];

    /** Minimum minutes between claim and return for online (landing / mobile) requests. */
    public const MIN_ONLINE_BORROW_MINUTES = 30;

    /**
     * Upcoming active/approved/pending borrow windows for schedule preview (shared by Web & Mobile).
     *
     * @return list<array{equipment:string,qty:int,status:string,window:string}>
     */
    public function upcomingReservations(int $limit = 15): array
    {
        if (! Schema::hasTable('borrowing_records_table')) {
            return [];
        }

        return DB::table('borrowing_records_table as b')
            ->leftJoin('equipment_table as e', 'e.equipment_id', '=', 'b.borrowing_equipment_id')
            ->whereIn('b.borrowing_status', ['Pending', 'Approved', 'Ready for Pickup', 'Borrowed'])
            ->whereNotNull('b.borrowing_expected_return_date')
            ->where('b.borrowing_expected_return_date', '>=', now()->startOfDay())
            ->orderBy('b.borrowing_date')
            ->limit(max(1, min(50, $limit)))
            ->get(array_values(array_filter([
                'e.equipment_name',
                'e.equipment_room_id',
                Schema::hasColumn('borrowing_records_table', 'borrowing_from_room_id')
                    ? 'b.borrowing_from_room_id'
                    : null,
                Schema::hasColumn('borrowing_records_table', 'borrowing_transaction_no')
                    ? 'b.borrowing_transaction_no'
                    : null,
                'b.borrowing_quantity',
                'b.borrowing_status',
                'b.borrowing_date',
                'b.borrowing_expected_return_date',
            ])))
            ->map(function ($row) {
                $fromCarbon = $row->borrowing_date ? Carbon::parse($row->borrowing_date) : null;
                $toCarbon = $row->borrowing_expected_return_date
                    ? Carbon::parse($row->borrowing_expected_return_date)
                    : null;
                $from = $fromCarbon ? $fromCarbon->format('M d, g:i A') : '—';
                $to = $toCarbon ? $toCarbon->format('M d, g:i A') : '—';
                $roomId = (int) (($row->borrowing_from_room_id ?? 0) ?: ($row->equipment_room_id ?? 0));

                return [
                    'equipment' => (string) ($row->equipment_name ?: 'Equipment'),
                    'room_id' => $roomId,
                    'slip_no' => trim((string) ($row->borrowing_transaction_no ?? '')),
                    'qty' => max(1, (int) ($row->borrowing_quantity ?? 1)),
                    'status' => (string) ($row->borrowing_status ?? 'Pending'),
                    'window' => $from.' → '.$to,
                    'borrow_from_iso' => $fromCarbon ? $fromCarbon->format('Y-m-d\TH:i:s') : null,
                    'expected_return_iso' => $toCarbon ? $toCarbon->format('Y-m-d\TH:i:s') : null,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Automatically mark past-due active Borrowed rows as Overdue on read so
     * web and mobile always agree even between scheduled cron ticks.
     */
    public function syncOverdueBorrows(): int
    {
        if (
            ! Schema::hasTable('borrowing_records_table')
            || ! Schema::hasColumn('borrowing_records_table', 'borrowing_expected_return_date')
        ) {
            return 0;
        }

        return (int) DB::table('borrowing_records_table')
            ->where('borrowing_status', 'Borrowed')
            ->whereNotNull('borrowing_expected_return_date')
            ->where('borrowing_expected_return_date', '<', now())
            ->update(['borrowing_status' => 'Overdue']);
    }

    /**
     * Equipment IDs currently held (not yet returned) by this borrower:
     * Ready for Pickup, Borrowed, or Overdue.
     *
     * @return list<int>
     */
    public function activeHeldEquipmentIdsForBorrower(?int $custodianId, string $borrowerName): array
    {
        if (! Schema::hasTable('borrowing_records_table')) {
            return [];
        }

        $custodianId = (int) ($custodianId ?? 0);
        $name = trim($borrowerName);
        if ($custodianId < 1 && $name === '') {
            return [];
        }

        $hasCustodianCol = Schema::hasColumn('borrowing_records_table', 'borrowing_borrower_custodian_id');

        return DB::table('borrowing_records_table')
            ->whereIn('borrowing_status', self::RESERVED_STATUSES)
            ->where(function ($q) use ($custodianId, $name, $hasCustodianCol) {
                if ($custodianId > 0 && $hasCustodianCol) {
                    $q->where('borrowing_borrower_custodian_id', $custodianId);
                }
                if ($name !== '') {
                    $method = ($custodianId > 0 && $hasCustodianCol) ? 'orWhereRaw' : 'whereRaw';
                    $q->{$method}('LOWER(TRIM(borrowing_borrower_name)) = ?', [mb_strtolower($name)]);
                }
            })
            ->distinct()
            ->pluck('borrowing_equipment_id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->values()
            ->all();
    }

    /**
     * Active equipment still in inventory (storage), minus actually out qty.
     * Deployed equipment is excluded. Pending requests are surfaced as demand count, not deducted.
     *
     * @param  list<int>  $excludeEquipmentIds
     * @return list<array{id:int,name:string,room:string,roomId:int,assetTag:string,tracking:string,stock:int,available:int,pending:int}>
     */
    public function borrowableCatalog(bool $includeCurrentlyOut = false, array $excludeEquipmentIds = []): array
    {
        if (
            ! Schema::hasTable('equipment_table')
            || ! Schema::hasTable('borrowing_records_table')
            || ! Schema::hasTable('rooms_table')
        ) {
            return [];
        }

        $onLoanRows = DB::table('borrowing_records_table')
            ->select(
                'borrowing_equipment_id',
                DB::raw('COALESCE(SUM(borrowing_quantity), 0) as on_loan_qty'),
                DB::raw('MIN(borrowing_expected_return_date) as earliest_return_at')
            )
            ->whereIn('borrowing_status', self::RESERVED_STATUSES)
            ->groupBy('borrowing_equipment_id')
            ->get();

        $onLoanByEquipment = [];
        $earliestReturnByEquipment = [];
        foreach ($onLoanRows as $olRow) {
            $eid = (int) $olRow->borrowing_equipment_id;
            $onLoanByEquipment[$eid] = (int) ($olRow->on_loan_qty ?? 0);
            if (! empty($olRow->earliest_return_at)) {
                $earliestReturnByEquipment[$eid] = (string) $olRow->earliest_return_at;
            }
        }

        // Count pending demand by equipment_id (for Bulk) and by pool key (for Individual),
        // even if a pending row currently points at a unit that was already lent out.
        $pendingByBulkId = [];
        $pendingByPool = [];
        $pendingRows = DB::table('borrowing_records_table as b')
            ->join('equipment_table as e', 'b.borrowing_equipment_id', '=', 'e.equipment_id')
            ->where('b.borrowing_status', 'Pending')
            ->get([
                'b.borrowing_equipment_id',
                'b.borrowing_from_room_id',
                'b.borrowing_quantity',
                'e.equipment_name',
                'e.equipment_room_id',
                'e.equipment_tracking_mode',
            ]);

        foreach ($pendingRows as $pRow) {
            $qty = max(1, (int) ($pRow->borrowing_quantity ?? 1));
            $tracking = (string) ($pRow->equipment_tracking_mode ?? 'Individual');
            if ($tracking === 'Bulk') {
                $eid = (int) $pRow->borrowing_equipment_id;
                $pendingByBulkId[$eid] = ($pendingByBulkId[$eid] ?? 0) + $qty;
                continue;
            }
            $roomId = (int) ($pRow->borrowing_from_room_id ?: ($pRow->equipment_room_id ?? 0));
            $key = $this->borrowPoolKey((string) ($pRow->equipment_name ?? ''), $roomId);
            $pendingByPool[$key] = ($pendingByPool[$key] ?? 0) + $qty;
        }

        $hasCategoriesTable = Schema::hasTable('equipment_categories_table')
            && Schema::hasColumn('equipment_table', 'equipment_category_id');

        $query = DB::table('equipment_table')
            ->join(
                'rooms_table',
                'equipment_table.equipment_room_id',
                '=',
                'rooms_table.room_id'
            )
            ->when(
                $hasCategoriesTable,
                fn ($q) => $q->leftJoin(
                    'equipment_categories_table',
                    'equipment_table.equipment_category_id',
                    '=',
                    'equipment_categories_table.equipment_category_id'
                )
            )
            ->when(
                $includeCurrentlyOut,
                fn ($q) => $q->whereIn('equipment_inventory_status', self::RESERVABLE_INVENTORY_STATUSES),
                fn ($q) => $q->where('equipment_inventory_status', EquipmentInventoryStatuses::ACTIVE)
            )
            ->when(
                Schema::hasColumn('equipment_table', 'equipment_is_borrowable'),
                fn ($q) => $q->where('equipment_table.equipment_is_borrowable', true)
            )
            ->when(
                Schema::hasColumn('equipment_table', 'workstation_id'),
                fn ($q) => $q->whereNull('equipment_table.workstation_id')
            )
            ->where(function ($query) {
                $query->whereNull('equipment_table.equipment_condition_status')
                    ->orWhereNotIn('equipment_table.equipment_condition_status', EquipmentConditions::NOT_BORROWABLE);
            })
            ->when(
                Schema::hasColumn('rooms_table', 'room_is_archived'),
                fn ($q) => $q->where(fn ($inner) => $inner->whereNull('rooms_table.room_is_archived')->orWhere('rooms_table.room_is_archived', false))
            )
            ->when(
                Schema::hasTable('property_assignments_table')
                    && Schema::hasColumn('property_assignments_table', 'assignment_equipment_id'),
                fn ($q) => $q->whereNotExists(function ($sub) {
                    $sub->select(DB::raw(1))
                        ->from('property_assignments_table')
                        ->whereColumn(
                            'property_assignments_table.assignment_equipment_id',
                            'equipment_table.equipment_id'
                        )
                        ->where('property_assignments_table.assignment_status', 'Active');
                })
            );
        BorrowReportConflicts::excludeOpenReports($query);

        $select = [
            'equipment_table.*',
            'rooms_table.room_name',
            'rooms_table.room_type',
        ];
        if ($hasCategoriesTable) {
            $select[] = 'equipment_categories_table.equipment_category_name';
        }

        $excludeLookup = [];
        foreach ($excludeEquipmentIds as $exId) {
            $exId = (int) $exId;
            if ($exId > 0) {
                $excludeLookup[$exId] = true;
            }
        }

        $rows = $query
            ->select($select)
            ->orderBy('equipment_name', 'asc')
            ->orderBy('equipment_asset_tag', 'asc')
            ->orderBy('equipment_id', 'asc')
            ->get()
            ->reject(fn ($item) => isset($excludeLookup[(int) $item->equipment_id]))
            ->map(function ($item) use ($onLoanByEquipment, $earliestReturnByEquipment, $pendingByBulkId, $pendingByPool, $includeCurrentlyOut) {
                $stock = max(1, (int) ($item->equipment_quantity ?? 1));
                $onLoan = (int) ($onLoanByEquipment[$item->equipment_id] ?? 0);
                $availableNow = max(0, $stock - $onLoan);
                $available = $includeCurrentlyOut ? $stock : $availableNow;
                $expectedReturnRaw = $onLoan > 0 ? ($earliestReturnByEquipment[(int) $item->equipment_id] ?? null) : null;
                $expectedReturnAt = null;
                $expectedReturnLabel = null;
                if ($expectedReturnRaw) {
                    try {
                        $parsedRet = Carbon::parse($expectedReturnRaw);
                        $expectedReturnAt = $parsedRet->format('Y-m-d H:i:s');
                        $expectedReturnLabel = $parsedRet->format('M d, g:i A');
                    } catch (\Throwable $e) {
                        // ignore malformed date
                    }
                }
                $tracking = (string) ($item->equipment_tracking_mode ?? 'Individual');
                $roomId = (int) ($item->equipment_room_id ?? 0);
                $pending = $tracking === 'Bulk'
                    ? (int) ($pendingByBulkId[(int) $item->equipment_id] ?? 0)
                    : (int) ($pendingByPool[$this->borrowPoolKey((string) $item->equipment_name, $roomId)] ?? 0);

                return [
                    'id' => (int) $item->equipment_id,
                    'name' => (string) $item->equipment_name,
                    'room' => (string) ($item->room_name ?? ''),
                    'roomType' => trim((string) ($item->room_type ?? '')),
                    'roomId' => $roomId,
                    'category' => trim((string) ($item->equipment_category_name ?? '')),
                    'condition' => trim((string) ($item->equipment_condition_status ?? 'Good')) ?: 'Good',
                    'inventoryStatus' => trim((string) ($item->equipment_inventory_status ?? 'Active')) ?: 'Active',
                    'assetTag' => trim((string) ($item->equipment_asset_tag ?? '')),
                    'qrCode' => trim((string) ($item->equipment_qr_code ?? '')),
                    'serial' => trim((string) ($item->equipment_serial_number ?? '')),
                    'brand' => trim((string) ($item->equipment_brand_name ?? '')),
                    'model' => trim((string) ($item->equipment_model ?? '')),
                    'location' => trim((string) ($item->equipment_current_location ?? '')),
                    'placementZone' => trim((string) ($item->equipment_placement_zone ?? '')),
                    'purchaseDate' => $item->equipment_purchase_date ?? null,
                    'acquiredDate' => $item->equipment_acquired_date ?? null,
                    'warrantyExpiration' => $item->equipment_warranty_expiration ?? null,
                    'purchaseCost' => isset($item->equipment_purchase_cost) && $item->equipment_purchase_cost !== ''
                        ? (float) $item->equipment_purchase_cost
                        : null,
                    'usefulLifeYears' => isset($item->equipment_useful_life_years) && $item->equipment_useful_life_years !== ''
                        ? (int) $item->equipment_useful_life_years
                        : null,
                    'tracking' => $tracking,
                    'stock' => $stock,
                    'onLoan' => $onLoan,
                    'availableNow' => $availableNow,
                    'currentlyBorrowed' => $onLoan > 0,
                    'expectedReturnAt' => $expectedReturnAt,
                    'expectedReturnLabel' => $expectedReturnLabel,
                    'available' => $available,
                    'pending' => $pending,
                ];
            })
            ->filter(fn (array $item) => $includeCurrentlyOut ? ($item['stock'] > 0) : ($item['available'] > 0))
            ->values()
            ->all();

        return $rows;
    }

    /**
     * Find Pending reservations waiting for any of the given equipment IDs (or their room+name pool),
     * ordered FIFO by earliest requested claim date then record ID.
     *
     * @param  list<int>  $equipmentIds
     * @return list<array{position:int,slip_no:string,record_id:int,borrower_name:string,department:string,equipment_name:string,qty:int,claim_window:string}>
     */
    public function queuedReservationsForEquipment(array $equipmentIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $equipmentIds), fn ($id) => $id > 0)));
        if ($ids === [] || ! Schema::hasTable('borrowing_records_table') || ! Schema::hasTable('equipment_table')) {
            return [];
        }

        $seedRows = DB::table('equipment_table')
            ->whereIn('equipment_id', $ids)
            ->get(['equipment_id', 'equipment_name', 'equipment_room_id', 'equipment_tracking_mode']);

        if ($seedRows->isEmpty()) {
            return [];
        }

        $targetPoolKeys = [];
        $targetBulkIds = [];
        foreach ($seedRows as $seed) {
            if ((string) ($seed->equipment_tracking_mode ?? 'Individual') === 'Bulk') {
                $targetBulkIds[(int) $seed->equipment_id] = true;
            } else {
                $targetPoolKeys[$this->borrowPoolKey((string) ($seed->equipment_name ?? ''), (int) ($seed->equipment_room_id ?? 0))] = true;
            }
        }

        $pendingRows = DB::table('borrowing_records_table as b')
            ->join('equipment_table as e', 'e.equipment_id', '=', 'b.borrowing_equipment_id')
            ->where('b.borrowing_status', 'Pending')
            ->orderBy('b.borrowing_date', 'asc')
            ->orderBy('b.borrowing_record_id', 'asc')
            ->get([
                'b.borrowing_record_id',
                'b.borrowing_transaction_no',
                'b.borrowing_equipment_id',
                'b.borrowing_from_room_id',
                'b.borrowing_borrower_name',
                'b.borrowing_borrower_department',
                'b.borrowing_quantity',
                'b.borrowing_date',
                'b.borrowing_expected_return_date',
                'e.equipment_name',
                'e.equipment_room_id',
                'e.equipment_tracking_mode',
            ]);

        $grouped = [];
        foreach ($pendingRows as $row) {
            $isBulk = (string) ($row->equipment_tracking_mode ?? 'Individual') === 'Bulk';
            $matches = $isBulk
                ? isset($targetBulkIds[(int) $row->borrowing_equipment_id])
                : isset($targetPoolKeys[$this->borrowPoolKey((string) ($row->equipment_name ?? ''), (int) ($row->borrowing_from_room_id ?: ($row->equipment_room_id ?? 0)))]);

            if (! $matches) {
                continue;
            }

            $slipNo = trim((string) ($row->borrowing_transaction_no ?? ''));
            $key = $slipNo !== '' ? $slipNo : ('#'.(int) $row->borrowing_record_id);
            if (! isset($grouped[$key])) {
                $from = $row->borrowing_date ? Carbon::parse($row->borrowing_date)->format('M d, g:i A') : '—';
                $to = $row->borrowing_expected_return_date ? Carbon::parse($row->borrowing_expected_return_date)->format('M d, g:i A') : '—';
                $grouped[$key] = [
                    'slip_no' => $slipNo !== '' ? $slipNo : ('#'.(int) $row->borrowing_record_id),
                    'record_id' => (int) $row->borrowing_record_id,
                    'borrower_name' => trim((string) ($row->borrowing_borrower_name ?? '')) ?: 'Borrower',
                    'department' => trim((string) ($row->borrowing_borrower_department ?? '')),
                    'equipment_name' => trim((string) ($row->equipment_name ?? '')) ?: 'Equipment',
                    'qty' => 0,
                    'claim_window' => $from.' → '.$to,
                ];
            }
            $grouped[$key]['qty'] += max(1, (int) ($row->borrowing_quantity ?? 1));
        }

        $result = [];
        $pos = 1;
        foreach ($grouped as $entry) {
            $entry['position'] = $pos++;
            $result[] = $entry;
        }

        return $result;
    }

    /**
     * Compute FIFO queue rank and waiting-for-return metadata for Pending slips displayed on Admin Borrowing.
     *
     * @param  list<string>  $slipKeys  Slip numbers (or '#{record_id}' for legacy single rows)
     * @return array<string, array{position:int,total_queued:int,waiting_for_return:bool,expected_return_label:?string}>
     */
    public function queuePositionsForPendingSlips(array $slipKeys): array
    {
        $wanted = array_fill_keys(array_values(array_filter(array_map('trim', $slipKeys))), true);
        if ($wanted === [] || ! Schema::hasTable('borrowing_records_table') || ! Schema::hasTable('equipment_table')) {
            return [];
        }

        $pendingRows = DB::table('borrowing_records_table as b')
            ->join('equipment_table as e', 'e.equipment_id', '=', 'b.borrowing_equipment_id')
            ->where('b.borrowing_status', 'Pending')
            ->orderBy('b.borrowing_date', 'asc')
            ->orderBy('b.borrowing_record_id', 'asc')
            ->get([
                'b.borrowing_record_id',
                'b.borrowing_transaction_no',
                'b.borrowing_equipment_id',
                'b.borrowing_from_room_id',
                'e.equipment_name',
                'e.equipment_room_id',
                'e.equipment_tracking_mode',
            ]);

        if ($pendingRows->isEmpty()) {
            return [];
        }

        // Pool -> ordered list of unique slip keys in FIFO order.
        $poolQueues = [];
        $slipPools = [];
        foreach ($pendingRows as $row) {
            $slipNo = trim((string) ($row->borrowing_transaction_no ?? ''));
            $slipKey = $slipNo !== '' ? $slipNo : ('#'.(int) $row->borrowing_record_id);
            $isBulk = (string) ($row->equipment_tracking_mode ?? 'Individual') === 'Bulk';
            $poolKey = $isBulk
                ? ('bulk:'.(int) $row->borrowing_equipment_id)
                : ('pool:'.$this->borrowPoolKey((string) ($row->equipment_name ?? ''), (int) ($row->borrowing_from_room_id ?: ($row->equipment_room_id ?? 0))));

            if (! isset($poolQueues[$poolKey])) {
                $poolQueues[$poolKey] = [];
            }
            if (! in_array($slipKey, $poolQueues[$poolKey], true)) {
                $poolQueues[$poolKey][] = $slipKey;
            }
            $slipPools[$slipKey][$poolKey] = true;
        }

        // Active stock & earliest return per pool to know if a Pending slip is waiting for return.
        $activeOnLoan = DB::table('borrowing_records_table as b')
            ->join('equipment_table as e', 'e.equipment_id', '=', 'b.borrowing_equipment_id')
            ->whereIn('b.borrowing_status', self::RESERVED_STATUSES)
            ->get([
                'b.borrowing_equipment_id',
                'b.borrowing_from_room_id',
                'b.borrowing_quantity',
                'b.borrowing_expected_return_date',
                'e.equipment_name',
                'e.equipment_room_id',
                'e.equipment_tracking_mode',
            ]);

        $poolOnLoanQty = [];
        $poolEarliestReturn = [];
        foreach ($activeOnLoan as $aRow) {
            $isBulk = (string) ($aRow->equipment_tracking_mode ?? 'Individual') === 'Bulk';
            $poolKey = $isBulk
                ? ('bulk:'.(int) $aRow->borrowing_equipment_id)
                : ('pool:'.$this->borrowPoolKey((string) ($aRow->equipment_name ?? ''), (int) ($aRow->borrowing_from_room_id ?: ($aRow->equipment_room_id ?? 0))));
            $poolOnLoanQty[$poolKey] = ($poolOnLoanQty[$poolKey] ?? 0) + max(1, (int) ($aRow->borrowing_quantity ?? 1));
            if (! empty($aRow->borrowing_expected_return_date)) {
                $dt = (string) $aRow->borrowing_expected_return_date;
                if (! isset($poolEarliestReturn[$poolKey]) || $dt < $poolEarliestReturn[$poolKey]) {
                    $poolEarliestReturn[$poolKey] = $dt;
                }
            }
        }

        $poolTotalStock = [];
        $equipRows = DB::table('equipment_table')
            ->whereIn('equipment_inventory_status', self::RESERVABLE_INVENTORY_STATUSES)
            ->when(
                Schema::hasColumn('equipment_table', 'equipment_is_borrowable'),
                fn ($q) => $q->where('equipment_is_borrowable', true)
            )
            ->get(['equipment_id', 'equipment_name', 'equipment_room_id', 'equipment_tracking_mode', 'equipment_quantity']);

        foreach ($equipRows as $eq) {
            $isBulk = (string) ($eq->equipment_tracking_mode ?? 'Individual') === 'Bulk';
            $poolKey = $isBulk
                ? ('bulk:'.(int) $eq->equipment_id)
                : ('pool:'.$this->borrowPoolKey((string) ($eq->equipment_name ?? ''), (int) ($eq->equipment_room_id ?? 0)));
            $poolTotalStock[$poolKey] = ($poolTotalStock[$poolKey] ?? 0) + max(1, (int) ($eq->equipment_quantity ?? 1));
        }

        $meta = [];
        foreach (array_keys($wanted) as $slipKey) {
            if (! isset($slipPools[$slipKey])) {
                continue;
            }
            $bestPos = null;
            $maxTotal = 0;
            $waiting = false;
            $earliestRet = null;

            foreach (array_keys($slipPools[$slipKey]) as $poolKey) {
                $queue = $poolQueues[$poolKey] ?? [];
                $idx = array_search($slipKey, $queue, true);
                if ($idx !== false) {
                    $pos = $idx + 1;
                    $bestPos = $bestPos === null ? $pos : max($bestPos, $pos);
                    $maxTotal = max($maxTotal, count($queue));
                }
                $stock = (int) ($poolTotalStock[$poolKey] ?? 0);
                $onLoan = (int) ($poolOnLoanQty[$poolKey] ?? 0);
                if ($onLoan > 0 && $onLoan >= $stock) {
                    $waiting = true;
                    if (isset($poolEarliestReturn[$poolKey])) {
                        $ret = $poolEarliestReturn[$poolKey];
                        if ($earliestRet === null || $ret < $earliestRet) {
                            $earliestRet = $ret;
                        }
                    }
                }
            }

            // Only emit queue badge when waiting for a return OR competing with another pending reservation.
            if ($waiting || $maxTotal > 1) {
                $retLabel = null;
                if ($earliestRet) {
                    try {
                        $retLabel = Carbon::parse($earliestRet)->format('M d');
                    } catch (\Throwable $e) {
                        $retLabel = null;
                    }
                }
                $meta[$slipKey] = [
                    'position' => $bestPos ?? 1,
                    'total_queued' => max(1, $maxTotal),
                    'waiting_for_return' => $waiting,
                    'expected_return_label' => $retLabel,
                ];
            }
        }

        return $meta;
    }

    /**
     * Resolve a scanned equipment QR into a borrowable catalog row.
     * Computer-set QRs are rejected — scan the unit you want to borrow.
     *
     * @return array{success:bool,equipment?:array,code?:string,message?:string,status?:int}
     */
    public function resolveBorrowableByQr(string $rawQr, bool $includeCurrentlyOut = true, array $excludeEquipmentIds = []): array
    {
        $qr = trim(urldecode($rawQr));
        if (str_contains($qr, '/')) {
            $qr = basename(parse_url($qr, PHP_URL_PATH) ?: $qr);
        }
        $qr = trim($qr);

        if ($qr === '') {
            return [
                'success' => false,
                'code' => 'empty',
                'message' => 'No QR code detected. Try again.',
                'status' => 422,
            ];
        }

        if (ComputerSetQrCodes::ready()) {
            $set = ComputerSetQrCodes::findByCode($qr);
            if (! $set && Schema::hasTable('computer_sets_table')) {
                $set = DB::table('computer_sets_table')
                    ->whereRaw('LOWER(computer_set_qr_code) = ?', [mb_strtolower($qr)])
                    ->first();
            }
            if ($set) {
                return [
                    'success' => false,
                    'code' => 'computer_set',
                    'message' => 'That QR is for a computer set. Scan the QR on the specific equipment unit you want to borrow.',
                    'status' => 422,
                ];
            }
        }

        if (! Schema::hasTable('equipment_table')
            || ! Schema::hasColumn('equipment_table', 'equipment_qr_code')) {
            return [
                'success' => false,
                'code' => 'unavailable',
                'message' => 'QR lookup is not available right now.',
                'status' => 503,
            ];
        }

        $rawEquipment = DB::table('equipment_table')
            ->where(function ($q) use ($qr) {
                $lower = mb_strtolower($qr);
                $q->whereRaw('LOWER(equipment_qr_code) = ?', [$lower]);
                if (Schema::hasColumn('equipment_table', 'equipment_asset_tag')) {
                    $q->orWhereRaw('LOWER(equipment_asset_tag) = ?', [$lower]);
                }
            })
            ->first([
                'equipment_id',
                'equipment_name',
                'equipment_inventory_status',
                'equipment_condition_status',
                'equipment_is_borrowable',
            ]);

        $equipmentId = (int) ($rawEquipment->equipment_id ?? 0);

        if ($equipmentId <= 0) {
            return [
                'success' => false,
                'code' => 'not_found',
                'message' => 'No equipment matches this QR code.',
                'status' => 404,
            ];
        }

        $excludedInts = array_map('intval', $excludeEquipmentIds);
        if ($excludedInts !== [] && in_array($equipmentId, $excludedInts, true)) {
            $name = trim((string) ($rawEquipment->equipment_name ?? '')) ?: 'This equipment';

            return [
                'success' => false,
                'code' => 'already_held_by_borrower',
                'message' => "{$name} is currently borrowed by you and has not been returned yet. Return it first before borrowing it again.",
                'status' => 422,
            ];
        }

        $row = collect($this->borrowableCatalog($includeCurrentlyOut, $excludedInts))
            ->firstWhere('id', $equipmentId);

        if (! is_array($row)) {
            $name = trim((string) ($rawEquipment->equipment_name ?? '')) ?: 'This equipment';
            $inv = trim((string) ($rawEquipment->equipment_inventory_status ?? ''));
            $cond = trim((string) ($rawEquipment->equipment_condition_status ?? ''));
            $isBorrowable = ! empty($rawEquipment->equipment_is_borrowable);

            if ($inv === 'Under Maintenance' || $cond === 'Under Maintenance') {
                $reason = "{$name} cannot be borrowed because it is currently under maintenance.";
            } elseif (BorrowReportConflicts::hasOpenReport($equipmentId)) {
                $reason = "{$name} cannot be borrowed because it has an open maintenance report.";
            } elseif (in_array($inv, ['For Replacement', 'Replaced'], true)) {
                $reason = "{$name} cannot be borrowed because it is queued for replacement.";
            } elseif (in_array($inv, ['Disposed', 'Pending Disposal', 'Missing'], true)) {
                $reason = "{$name} is {$inv} and cannot be borrowed.";
            } elseif (in_array($cond, ['Damaged', 'Defective', 'Critical', 'Condemned', 'Missing', 'Disposed', 'Destroyed'], true)) {
                $reason = "{$name} cannot be borrowed because its condition is {$cond}.";
            } elseif (in_array($inv, ['Borrowed', 'Ready for Pickup'], true)) {
                $reason = "{$name} is currently borrowed or reserved for pickup.";
            } elseif (! $isBorrowable) {
                $reason = "{$name} is not marked as borrowable equipment.";
            } else {
                $reason = "{$name} is not available to borrow right now (it may be assigned to a person or all units are currently reserved).";
            }

            return [
                'success' => false,
                'code' => 'not_borrowable',
                'message' => $reason,
                'status' => 422,
            ];
        }

        return [
            'success' => true,
            'equipment' => $row,
        ];
    }

    /**
     * Identical individual units (same name, same stock room) are one bulk choice.
     * The borrower sets how many to take after adding that line.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function presentBorrowableCatalog(array $rows): array
    {
        $pools = [];
        $presented = [];

        foreach ($rows as $item) {
            $tracking = (string) ($item['tracking'] ?? 'Individual');
            $name = trim((string) ($item['name'] ?? ''));
            if ($tracking === 'Bulk' || $name === '') {
                $presented[] = $item;
                continue;
            }

            $key = $this->borrowPoolKey($name, (int) ($item['roomId'] ?? 0));
            $pools[$key][] = $item;
        }

        foreach ($pools as $members) {
            if (count($members) < 2) {
                $presented[] = $members[0];
                continue;
            }

            usort($members, fn (array $a, array $b) => ((int) $a['id']) <=> ((int) $b['id']));
            $first = $members[0];
            $tags = array_values(array_filter(array_map(fn (array $m) => trim((string) ($m['assetTag'] ?? '')), $members)));
            $tagRange = '';
            if (count($tags) === 1) {
                $tagRange = $tags[0];
            } elseif (count($tags) > 1) {
                $firstTag = $tags[0];
                $lastTag = $tags[count($tags) - 1];
                $lastDash = strrpos($lastTag, '-');
                $firstDash = strrpos($firstTag, '-');
                $samePrefix = $firstDash !== false && $lastDash !== false
                    && substr($firstTag, 0, $firstDash) === substr($lastTag, 0, $lastDash);
                $tagRange = $samePrefix
                    ? ($firstTag.' – '.substr($lastTag, $lastDash + 1))
                    : ($firstTag.' – '.$lastTag);
            }
            $presented[] = [
                'id' => (int) $first['id'],
                'name' => (string) $first['name'],
                'room' => (string) ($first['room'] ?? ''),
                'roomId' => (int) ($first['roomId'] ?? 0),
                'assetTag' => $tagRange,
                'serial' => '',
                'brand' => (string) ($first['brand'] ?? ''),
                'model' => (string) ($first['model'] ?? ''),
                'tracking' => 'Bulk',
                'stock' => array_sum(array_map(fn (array $member) => (int) $member['stock'], $members)),
                'available' => array_sum(array_map(fn (array $member) => (int) $member['available'], $members)),
                'pending' => (int) ($first['pending'] ?? 0),
                'grouped' => true,
            ];
        }

        usort($presented, function (array $a, array $b) {
            $byName = strcasecmp((string) $a['name'], (string) $b['name']);

            return $byName !== 0 ? $byName : ((int) $a['id'] <=> (int) $b['id']);
        });

        return array_values($presented);
    }

    private function borrowPoolKey(string $name, int $roomId): string
    {
        $name = mb_strtolower(trim(preg_replace('/\s+/', ' ', $name) ?? ''));

        return $name.'|'.$roomId;
    }

    /**
     * A bulk borrow of identical individual units becomes one record per unit.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    private function spreadIndividualQuantity(array $lines, bool $allowCurrentlyOut = false, array $excludeEquipmentIds = []): array
    {
        $claimed = [];
        $expanded = [];

        foreach ($lines as $line) {
            $seed = DB::table('equipment_table')
                ->where('equipment_id', (int) ($line['equipment_id'] ?? 0))
                ->lockForUpdate()
                ->first();

            $requested = max(1, (int) ($line['quantity'] ?? 1));
            $isBulk = $seed && (string) ($seed->equipment_tracking_mode ?? 'Individual') === 'Bulk';

            if (! $seed || $isBulk) {
                $expanded[] = $line;
                continue;
            }

            $units = $this->lockedIndividualPool($seed, $claimed, null, $allowCurrentlyOut, $excludeEquipmentIds);
            $seedId = (int) $seed->equipment_id;
            usort($units, function (array $a, array $b) use ($seedId): int {
                $aIsSeed = ((int) $a['id'] === $seedId) ? 0 : 1;
                $bIsSeed = ((int) $b['id'] === $seedId) ? 0 : 1;
                if ($aIsSeed !== $bIsSeed) {
                    return $aIsSeed <=> $bIsSeed;
                }

                $aOut = ! empty($a['currentlyOut']) ? 1 : 0;
                $bOut = ! empty($b['currentlyOut']) ? 1 : 0;
                if ($aOut !== $bOut) {
                    return $aOut <=> $bOut;
                }

                return (int) $a['id'] <=> (int) $b['id'];
            });
            $total = array_sum(array_column($units, 'available'));

            if ($requested > $total) {
                $name = trim((string) ($seed->equipment_name ?? ''));
                $label = $name !== '' ? $name : 'This equipment';

                if ($total === 0 && $excludeEquipmentIds !== []) {
                    throw new RuntimeException(
                        $label.' is currently borrowed by you and has not been returned yet. Return it first before borrowing it again.'
                    );
                }

                throw new RuntimeException($label.' only has '.$total.' available to borrow.');
            }

            $remaining = $requested;
            foreach ($units as $unit) {
                if ($remaining < 1) {
                    break;
                }

                $take = min($remaining, (int) $unit['available']);
                if ($take < 1) {
                    continue;
                }

                $expanded[] = [
                    'equipment_id' => (int) $unit['id'],
                    'quantity' => $take,
                    'condition' => $line['condition'] ?? null,
                ];
                $claimed[(int) $unit['id']] = ($claimed[(int) $unit['id']] ?? 0) + $take;
                $remaining -= $take;
            }
        }

        return $expanded;
    }

    /**
     * Active individual units that share the seed's name and stock room.
     *
     * @param  array<int, int>  $claimed
     * @return list<array{id:int,available:int}>
     */
    private function lockedIndividualPool(object $seed, array $claimed, ?int $overrideRoomId = null, bool $allowCurrentlyOut = false, array $excludeEquipmentIds = []): array
    {
        $roomId = $overrideRoomId !== null && $overrideRoomId > 0
            ? $overrideRoomId
            : (int) ($seed->equipment_room_id ?? 0);
        if ($roomId < 1) {
            return [];
        }
        $poolKey = $this->borrowPoolKey((string) ($seed->equipment_name ?? ''), $roomId);
        $excludedLookup = array_fill_keys(array_map('intval', $excludeEquipmentIds), true);

        $units = DB::table('equipment_table')
            ->where('equipment_room_id', $roomId)
            ->when(
                $allowCurrentlyOut,
                fn ($q) => $q->whereIn('equipment_inventory_status', self::RESERVABLE_INVENTORY_STATUSES),
                fn ($q) => $q->where('equipment_inventory_status', EquipmentInventoryStatuses::ACTIVE)
            )
            ->when(
                Schema::hasColumn('equipment_table', 'equipment_is_borrowable'),
                fn ($q) => $q->where('equipment_table.equipment_is_borrowable', true)
            )
            ->when(
                Schema::hasColumn('equipment_table', 'workstation_id'),
                fn ($q) => $q->whereNull('equipment_table.workstation_id')
            )
            ->where(function ($query) {
                $query->whereNull('equipment_condition_status')
                    ->orWhereNotIn('equipment_condition_status', EquipmentConditions::NOT_BORROWABLE);
            })
            ->where(function ($query) {
                $query->whereNull('equipment_tracking_mode')
                    ->orWhere('equipment_tracking_mode', '!=', 'Bulk');
            })
            ->when(
                Schema::hasTable('property_assignments_table'),
                fn ($q) => $q->whereNotExists(function ($sub) {
                    $sub->selectRaw('1')
                        ->from('property_assignments_table as pa')
                        ->whereColumn('pa.assignment_equipment_id', 'equipment_table.equipment_id')
                        ->where('pa.assignment_status', \App\Models\PropertyAssignment::STATUS_ACTIVE);
                })
            )
            ->tap(fn ($query) => BorrowReportConflicts::excludeOpenReports($query))
            ->orderBy('equipment_id')
            ->lockForUpdate()
            ->get(['equipment_id', 'equipment_name', 'equipment_quantity']);

        $pool = [];
        foreach ($units as $unit) {
            if (isset($excludedLookup[(int) $unit->equipment_id])) {
                continue;
            }
            if ($this->borrowPoolKey((string) ($unit->equipment_name ?? ''), $roomId) !== $poolKey) {
                continue;
            }
            $stock = max(1, (int) ($unit->equipment_quantity ?? 1));
            $onLoan = (int) DB::table('borrowing_records_table')
                ->where('borrowing_equipment_id', $unit->equipment_id)
                ->whereIn('borrowing_status', self::RESERVED_STATUSES)
                ->sum('borrowing_quantity');
            $alreadyClaimed = (int) ($claimed[(int) $unit->equipment_id] ?? 0);
            $available = $allowCurrentlyOut
                ? max(0, $stock - $alreadyClaimed)
                : max(0, $stock - $onLoan - $alreadyClaimed);

            if ($available < 1) {
                continue;
            }

            $pool[] = [
                'id' => (int) $unit->equipment_id,
                'available' => $available,
                'currentlyOut' => $onLoan >= $stock,
            ];
        }

        return $pool;
    }

    /**
     * Borrowing is limited to equipment that is still in a storage room.
     */
    private function assertStoredInInventory(object $equipment): void
    {
        $roomType = null;
        if (! empty($equipment->equipment_room_id) && Schema::hasTable('rooms_table')) {
            $roomType = DB::table('rooms_table')
                ->where('room_id', $equipment->equipment_room_id)
                ->value('room_type');
        }

        if ((string) $roomType === RoomCategories::STORAGE_TYPE) {
            return;
        }

        $name = trim((string) ($equipment->equipment_name ?? ''));
        $label = $name !== '' ? $name : 'This equipment';

        throw new RuntimeException(
            $label.' is deployed and cannot be borrowed. Only equipment still in inventory can be borrowed.'
        );
    }

    /**
     * Under maintenance, damaged, and defective equipment cannot be borrowed.
     */
    private function assertBorrowableCondition(object $equipment): void
    {
        $name = trim((string) ($equipment->equipment_name ?? ''));
        $label = $name !== '' ? $name : 'This equipment';

        if (property_exists($equipment, 'equipment_is_borrowable') && ! (bool) $equipment->equipment_is_borrowable) {
            throw new RuntimeException($label.' is marked as non-borrowable and cannot be borrowed.');
        }

        if (property_exists($equipment, 'workstation_id') && ! empty($equipment->workstation_id)) {
            throw new RuntimeException($label.' is assigned to a Computer Set and cannot be borrowed.');
        }

        $condition = (string) ($equipment->equipment_condition_status ?? '');
        $status = (string) ($equipment->equipment_inventory_status ?? '');
        $blocked = EquipmentConditions::blocksBorrowing($condition)
            || $status === EquipmentInventoryStatuses::UNDER_MAINTENANCE;

        if (! $blocked) {
            if (! empty($equipment->equipment_id) && BorrowReportConflicts::hasOpenReport((int) $equipment->equipment_id)) {
                throw new RuntimeException($label.' has an open maintenance report and cannot be borrowed.');
            }

            return;
        }

        $reason = match (true) {
            $condition === EquipmentConditions::DAMAGED => 'damaged',
            $condition === EquipmentConditions::DEFECTIVE => 'defective',
            $condition === EquipmentConditions::CRITICAL => 'in critical condition',
            $condition === EquipmentConditions::CONDEMNED => 'condemned',
            $condition === EquipmentConditions::MISSING => 'missing',
            $condition === EquipmentConditions::DISPOSED => 'disposed',
            default => 'under maintenance',
        };

        throw new RuntimeException($label.' is '.$reason.' and cannot be borrowed.');
    }

    /**
     * Resolve borrower display fields + optional custodian link for a reporter.
     *
     * @return array{name:string,employee_id:string,department:?string,custodian_id:?int}
     */
    public function borrowerFromReporter(object $reporter): array
    {
        $employeeId = (string) ($reporter->reporter_employee_id ?? '');
        $name = (string) ($reporter->reporter_full_name ?? '');
        $department = null;
        $custodianId = null;

        if (Schema::hasTable('custodians_table') && ($employeeId !== '' || ! empty($reporter->reporter_id))) {
            $custodianQuery = DB::table('custodians_table as c')
                ->where(function ($q) use ($employeeId, $reporter) {
                    if ($employeeId !== '') {
                        $q->whereRaw('UPPER(TRIM(c.custodian_employee_id)) = ?', [strtoupper(trim($employeeId))]);
                    }
                    if (! empty($reporter->reporter_id) && Schema::hasColumn('custodians_table', 'custodian_reporter_id')) {
                        $q->orWhere('c.custodian_reporter_id', (int) $reporter->reporter_id);
                    }
                })
                ->where(function ($q) {
                    $q->whereNull('c.custodian_status')
                        ->orWhere('c.custodian_status', '!=', 'Inactive');
                });

            $select = ['c.custodian_id', 'c.custodian_full_name'];
            if (Schema::hasColumn('custodians_table', 'custodian_organization')) {
                $select[] = 'c.custodian_organization';
            }

            if (Schema::hasTable('departments_table') && Schema::hasColumn('custodians_table', 'custodian_department_id')) {
                $custodianQuery->leftJoin(
                    'departments_table as d',
                    'd.department_id',
                    '=',
                    'c.custodian_department_id'
                );
                $select[] = 'd.department_name';
            }

            $custodian = $custodianQuery
                ->addSelect($select)
                ->orderBy('c.custodian_id')
                ->first();

            if ($custodian) {
                $custodianId = (int) $custodian->custodian_id;
                if (filled($custodian->custodian_full_name ?? null)) {
                    $name = (string) $custodian->custodian_full_name;
                }
                $department = filled($custodian->department_name ?? null)
                    ? (string) $custodian->department_name
                    : (filled($custodian->custodian_organization ?? null)
                        ? (string) $custodian->custodian_organization
                        : null);
            }
        }

        return [
            'name' => $name,
            'employee_id' => $employeeId,
            'department' => $department,
            'custodian_id' => $custodianId,
        ];
    }

    /**
     * Create borrowing record lines. Throws ValidationException or RuntimeException.
     *
     * @param  array<string, mixed>  $input
     * @return array{ids:list<int>,slip_no:?string,line_count:int,borrower_name:string,source:string,status:string,borrow_from:?string,expected_return:?string}
     */
    public function create(array $input, ?string $ip = null, ?int $actorUserId = null, string $source = 'admin'): array
    {
        $legacySingle = filled($input['borrowing_equipment_id'] ?? null)
            && empty($input['items']);

        $source = in_array($source, ['admin', 'online'], true) ? $source : 'admin';
        // Online landing submits wait for Property approval; desk create is immediate.
        $initialStatus = $source === 'online' ? 'Pending' : 'Borrowed';

        // Normalize date-only values (YYYY-MM-DD) before validation/storage.
        foreach (['borrowing_date', 'borrowing_expected_return_date'] as $scheduleKey) {
            if (! empty($input[$scheduleKey]) && is_string($input[$scheduleKey])) {
                $input[$scheduleKey] = self::normalizeScheduleDate($input[$scheduleKey]);
            }
        }

        $validated = validator($input, [
            'borrowing_borrower_name' => 'required|string|max:255',
            'borrowing_borrower_department' => 'nullable|string|max:255',
            'borrowing_borrower_custodian_id' => 'nullable|integer|min:1',
            'borrowing_date' => [
                'required',
                'date',
                function (string $attribute, mixed $value, \Closure $fail) use ($source) {
                    try {
                        $borrowDay = Carbon::parse((string) $value)->startOfDay();
                    } catch (\Throwable $e) {
                        $fail('Enter a valid borrow date.');

                        return;
                    }

                    if ($borrowDay->lt(now()->startOfDay())) {
                        $fail('Borrow date cannot be in the past.');

                        return;
                    }

                    $rawBorrow = trim((string) $value);
                    if (preg_match('/[T\s]\d{1,2}:\d{2}/', $rawBorrow)) {
                        $borrowAt = Carbon::parse($rawBorrow);
                        $hm = $borrowAt->format('H:i');
                        if ($hm < '09:00' || $hm > '17:00') {
                            $fail('Claim / borrow time must be between 9:00 AM and 5:00 PM.');

                            return;
                        }

                        // Online requests can't claim an earlier slot today
                        // (30-minute grace covers the slot that just started).
                        if ($source === 'online' && $borrowAt->lt(now()->subMinutes(30))) {
                            $fail('Claim time has already passed. Pick a later slot.');
                        }
                    }
                },
            ],
            'borrowing_expected_return_date' => [
                'required',
                'date',
                'after_or_equal:borrowing_date',
                function (string $attribute, mixed $value, \Closure $fail) use ($input, $source) {
                    try {
                        $borrowAt = Carbon::parse((string) ($input['borrowing_date'] ?? ''));
                        $returnAt = Carbon::parse((string) $value);
                    } catch (\Throwable $e) {
                        $fail('Enter a valid expected return date and time.');

                        return;
                    }

                    $rawReturn = trim((string) $value);
                    if (preg_match('/[T\s]\d{1,2}:\d{2}/', $rawReturn)) {
                        $hm = $returnAt->format('H:i');
                        if ($hm < '09:00' || $hm > '17:00') {
                            $fail('Expected return time must be between 9:00 AM and 5:00 PM.');

                            return;
                        }
                    }

                    if ($returnAt->lt($borrowAt)) {
                        $fail('Expected return must be on or after the claim / borrow date and time.');

                        return;
                    }

                    // Online requests: at least 30 minutes between claim and return.
                    $rawBorrow = trim((string) ($input['borrowing_date'] ?? ''));
                    if (
                        $source === 'online'
                        && preg_match('/[T\s]\d{1,2}:\d{2}/', $rawBorrow)
                        && preg_match('/[T\s]\d{1,2}:\d{2}/', $rawReturn)
                        && $returnAt->lt($borrowAt->copy()->addMinutes(self::MIN_ONLINE_BORROW_MINUTES))
                    ) {
                        $fail('Return must be at least '.self::MIN_ONLINE_BORROW_MINUTES.' minutes after the claim time.');

                        return;
                    }

                    // Soft max window: 30 days keeps campus equipment circulating.
                    if ($returnAt->gt($borrowAt->copy()->addDays(30))) {
                        $fail('Expected return cannot be more than 30 days after the borrow date.');
                    }
                },
            ],
            'borrowing_purpose' => 'required|string|max:2000',
            'borrowing_event_name' => [
                'nullable',
                'string',
                'max:50',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if (! filled($value)) {
                        return;
                    }
                    if (! EventNames::isActiveName(is_string($value) ? $value : null)) {
                        $fail('Select a valid event name.');
                    }
                },
            ],
            'borrowing_event_type' => [
                'nullable',
                'string',
                'max:50',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if (! filled($value)) {
                        return;
                    }
                    if (! EventTypes::isActiveName(is_string($value) ? $value : null)) {
                        $fail('Select a valid event type.');
                    }
                },
            ],
            'borrowing_event_location' => ($source === 'online' ? 'required' : 'nullable').'|string|max:150',
            'borrowing_equipment_condition' => 'nullable|string|max:255',
            'borrowing_equipment_id' => $legacySingle ? 'required|integer' : 'nullable|integer',
            'borrowing_quantity' => $legacySingle ? 'required|integer|min:1|max:5000' : 'nullable|integer|min:1|max:5000',
            'items' => $legacySingle ? 'nullable|array' : 'required|array|min:1|max:100',
            'items.*.equipment_id' => 'required_with:items|integer',
            'items.*.quantity' => 'required_with:items|integer|min:1|max:5000',
            'items.*.condition' => 'nullable|string|max:255',
        ], [
            'borrowing_date.required' => 'Enter the borrow date.',
            'borrowing_expected_return_date.required' => 'Enter the expected return date.',
            'borrowing_expected_return_date.after_or_equal' => 'Expected return must be on or after the borrow date.',
            'borrowing_event_name.max' => 'Event name may not be longer than 50 characters.',
            'borrowing_purpose.required' => 'Enter the purpose of this borrow.',
            'borrowing_event_location.required' => 'Enter where the equipment will be used.',
            'borrowing_event_location.max' => 'Location may not be longer than 150 characters.',
        ])->validate();

        // Preserve user-selected time (validated within 09:00–17:00);
        // fall back to 09:00 / 17:00 for date-only submissions.
        $rawBorrowDate = trim((string) $validated['borrowing_date']);
        $rawReturnDate = trim((string) $validated['borrowing_expected_return_date']);
        $hasBorrowTime = (bool) preg_match('/[T\s]\d{1,2}:\d{2}/', $rawBorrowDate);
        $hasReturnTime = (bool) preg_match('/[T\s]\d{1,2}:\d{2}/', $rawReturnDate);

        $validated['borrowing_date'] = $hasBorrowTime
            ? Carbon::parse($rawBorrowDate)->format('Y-m-d H:i:s')
            : Carbon::parse($rawBorrowDate)->setTime(9, 0, 0)->format('Y-m-d H:i:s');
        $validated['borrowing_expected_return_date'] = $hasReturnTime
            ? Carbon::parse($rawReturnDate)->format('Y-m-d H:i:s')
            : Carbon::parse($rawReturnDate)->setTime(17, 0, 0)->format('Y-m-d H:i:s');

        $borrowerCustodianId = (int) ($validated['borrowing_borrower_custodian_id'] ?? 0);
        if (
            $borrowerCustodianId < 1
            && Schema::hasTable('custodians_table')
            && filled($validated['borrowing_borrower_name'] ?? null)
        ) {
            $borrowerCustodianId = (int) DB::table('custodians_table')
                ->where('custodian_full_name', trim((string) $validated['borrowing_borrower_name']))
                ->value('custodian_id');
        }
        if ($borrowerCustodianId > 0 && ! DB::table('custodians_table')->where('custodian_id', $borrowerCustodianId)->exists()) {
            $borrowerCustodianId = 0;
        }

        $lines = $legacySingle
            ? [[
                'equipment_id' => (int) $validated['borrowing_equipment_id'],
                'quantity' => (int) $validated['borrowing_quantity'],
                'condition' => $validated['borrowing_equipment_condition'] ?? null,
            ]]
            : array_values($validated['items']);

        $merged = [];
        foreach ($lines as $line) {
            $id = (int) $line['equipment_id'];
            if (! isset($merged[$id])) {
                $merged[$id] = [
                    'equipment_id' => $id,
                    'quantity' => 0,
                    'condition' => $line['condition'] ?? null,
                ];
            }
            $merged[$id]['quantity'] += (int) $line['quantity'];
            if (! empty($line['condition'])) {
                $merged[$id]['condition'] = $line['condition'];
            }
        }
        $lines = array_values($merged);

        $createdIds = [];
        $names = [];
        $slipNo = null;

        DB::transaction(function () use (
            $validated,
            $lines,
            $borrowerCustodianId,
            $ip,
            $actorUserId,
            $source,
            $initialStatus,
            &$createdIds,
            &$names,
            &$slipNo
        ) {
            $slipNo = Schema::hasColumn('borrowing_records_table', 'borrowing_transaction_no')
                ? BorrowingSlipNumber::allocate()
                : null;

            if ($borrowerCustodianId > 0 && Custodians::tableReady()) {
                $custodian = Custodians::find($borrowerCustodianId);
                if ($custodian) {
                    $validated['borrowing_borrower_name'] = (string) ($custodian->custodian_full_name
                        ?? $validated['borrowing_borrower_name']);
                    if (blank($validated['borrowing_borrower_department'] ?? null)) {
                        if (filled($custodian->custodian_department ?? null)) {
                            $validated['borrowing_borrower_department'] = (string) $custodian->custodian_department;
                        } elseif (filled($custodian->department_name ?? null)) {
                            $validated['borrowing_borrower_department'] = (string) $custodian->department_name;
                        } elseif (filled($custodian->custodian_organization ?? null)) {
                            $validated['borrowing_borrower_department'] = (string) $custodian->custodian_organization;
                        }
                    }
                }
            }

            $allowCurrentlyOut = $source === 'online';
            $heldIds = $this->activeHeldEquipmentIdsForBorrower(
                $borrowerCustodianId,
                (string) ($validated['borrowing_borrower_name'] ?? '')
            );
            $lines = $this->spreadIndividualQuantity($lines, $allowCurrentlyOut, $heldIds);

            foreach ($lines as $line) {
                $equipment = DB::table('equipment_table')
                    ->where('equipment_id', $line['equipment_id'])
                    ->lockForUpdate()
                    ->first();

                if (! $equipment) {
                    throw new RuntimeException('One or more selected equipment items are not available.');
                }

                if ($heldIds !== [] && in_array((int) $equipment->equipment_id, $heldIds, true)) {
                    $tag = trim((string) ($equipment->equipment_asset_tag ?? ''));
                    $label = ($equipment->equipment_name ?? 'Equipment').($tag !== '' ? " ({$tag})" : '');

                    throw new RuntimeException(
                        $label.' is currently borrowed by you and has not been returned yet. Return it first before borrowing it again.'
                    );
                }

                $this->assertBorrowableCondition($equipment);

                $invStatus = (string) ($equipment->equipment_inventory_status ?? '');
                $statusAllowed = $source === 'online'
                    ? in_array($invStatus, self::RESERVABLE_INVENTORY_STATUSES, true)
                    : $invStatus === EquipmentInventoryStatuses::ACTIVE;

                if (! $statusAllowed) {
                    throw new RuntimeException(($equipment->equipment_name ?? 'Equipment').' is not available to borrow (status: '.($invStatus ?: 'Unavailable').').');
                }

                if (
                    Schema::hasTable('property_assignments_table')
                    && DB::table('property_assignments_table')
                        ->where('assignment_equipment_id', $equipment->equipment_id)
                        ->where('assignment_status', \App\Models\PropertyAssignment::STATUS_ACTIVE)
                        ->exists()
                ) {
                    throw new RuntimeException(($equipment->equipment_name ?? 'Equipment').' is currently assigned to a custodian and cannot be borrowed.');
                }

                if (
                    ! empty($equipment->equipment_room_id)
                    && Schema::hasColumn('rooms_table', 'room_is_archived')
                    && DB::table('rooms_table')->where('room_id', (int) $equipment->equipment_room_id)->where('room_is_archived', true)->exists()
                ) {
                    throw new RuntimeException(($equipment->equipment_name ?? 'Equipment').' is in an archived room and cannot be borrowed.');
                }

                // One open online request per borrower and equipment.
                if ($source === 'online') {
                    $duplicate = DB::table('borrowing_records_table')
                        ->where('borrowing_equipment_id', $equipment->equipment_id)
                        ->where('borrowing_status', 'Pending')
                        ->where(function ($q) use ($borrowerCustodianId, $validated) {
                            if (
                                $borrowerCustodianId > 0
                                && Schema::hasColumn('borrowing_records_table', 'borrowing_borrower_custodian_id')
                            ) {
                                $q->where('borrowing_borrower_custodian_id', $borrowerCustodianId);
                            } else {
                                $q->where('borrowing_borrower_name', $validated['borrowing_borrower_name']);
                            }
                        })
                        ->exists();
                    if ($duplicate) {
                        $tag = trim((string) ($equipment->equipment_asset_tag ?? ''));
                        $label = ($equipment->equipment_name ?? 'Equipment').($tag !== '' ? " ({$tag})" : '');

                        throw new RuntimeException(
                            $label
                            .' already has a pending request from you. Wait for it to be reviewed, or check your borrow status.'
                        );
                    }
                }

                $stock = max(1, (int) ($equipment->equipment_quantity ?? 1));
                $onLoan = (int) DB::table('borrowing_records_table')
                    ->where('borrowing_equipment_id', $equipment->equipment_id)
                    ->whereIn('borrowing_status', self::RESERVED_STATUSES)
                    ->sum('borrowing_quantity');
                $available = $source === 'online' ? $stock : max(0, $stock - $onLoan);

                if ((int) $line['quantity'] > $available) {
                    throw new RuntimeException(
                        ($equipment->equipment_name ?? 'Equipment')
                        .' only has '.$available.' available to borrow.'
                    );
                }

                $borrowInsert = [
                    'borrowing_equipment_id' => $equipment->equipment_id,
                    'borrowing_from_room_id' => $equipment->equipment_room_id,
                    'borrowing_borrower_name' => $validated['borrowing_borrower_name'],
                    'borrowing_borrower_department' => $validated['borrowing_borrower_department'] ?? null,
                    'borrowing_quantity' => (int) $line['quantity'],
                    'borrowing_equipment_condition' => $line['condition']
                        ?? ($validated['borrowing_equipment_condition'] ?? null),
                    'borrowing_date' => $validated['borrowing_date'],
                    'borrowing_expected_return_date' => $validated['borrowing_expected_return_date'],
                    'borrowing_purpose' => trim((string) ($validated['borrowing_purpose'] ?? '')),
                    'borrowing_destination_location' => null,
                    'borrowing_authorized_by' => null,
                    'borrowing_remarks' => null,
                    'borrowing_status' => $initialStatus,
                    'borrowing_created_at' => now(),
                ];
                if (Schema::hasColumn('borrowing_records_table', 'borrowing_source')) {
                    $borrowInsert['borrowing_source'] = $source;
                }
                if ($slipNo && Schema::hasColumn('borrowing_records_table', 'borrowing_transaction_no')) {
                    $borrowInsert['borrowing_transaction_no'] = $slipNo;
                }
                if (
                    $borrowerCustodianId > 0
                    && Schema::hasColumn('borrowing_records_table', 'borrowing_borrower_custodian_id')
                ) {
                    $borrowInsert['borrowing_borrower_custodian_id'] = $borrowerCustodianId;
                }
                if (Schema::hasColumn('borrowing_records_table', 'borrowing_event_name')) {
                    $borrowInsert['borrowing_event_name'] = filled($validated['borrowing_event_name'] ?? null)
                        ? trim((string) $validated['borrowing_event_name'])
                        : null;
                }
                if (Schema::hasColumn('borrowing_records_table', 'borrowing_event_type')) {
                    $borrowInsert['borrowing_event_type'] = filled($validated['borrowing_event_type'] ?? null)
                        ? (string) $validated['borrowing_event_type']
                        : null;
                }
                if (Schema::hasColumn('borrowing_records_table', 'borrowing_event_location')) {
                    $borrowInsert['borrowing_event_location'] = filled($validated['borrowing_event_location'] ?? null)
                        ? trim((string) $validated['borrowing_event_location'])
                        : null;
                }
                if ($initialStatus === 'Borrowed') {
                    if (Schema::hasColumn('borrowing_records_table', 'borrowing_released_at')) {
                        $borrowInsert['borrowing_released_at'] = now();
                    }
                    if (Schema::hasColumn('borrowing_records_table', 'borrowing_released_by')) {
                        $borrowInsert['borrowing_released_by'] = $actorUserId ?? Auth::id();
                    }
                }

                $borrowingId = DB::table('borrowing_records_table')->insertGetId($borrowInsert);

                // Inventory status flips only when the borrow is actually out (desk create / accept).
                if ($initialStatus === 'Borrowed') {
                    $remaining = $available - (int) $line['quantity'];
                    $isBulk = ($equipment->equipment_tracking_mode ?? 'Individual') === 'Bulk';
                    if (! $isBulk || $remaining <= 0) {
                        DB::table('equipment_table')
                            ->where('equipment_id', $equipment->equipment_id)
                            ->update(['equipment_inventory_status' => 'Borrowed']);
                    }
                }

                $eventKey = ($initialStatus === 'Pending' ? 'equipment_borrow_pending_' : 'equipment_borrowed_').$borrowingId;

                if (Schema::hasTable('notifications_table')) {
                    DB::table('notifications_table')->insertOrIgnore([
                        'notification_user_id' => null,
                        'notification_target_role' => WorkflowNotifier::ROLE_ADMIN,
                        'notification_title' => $initialStatus === 'Pending'
                            ? 'Online borrow needs approval'
                            : 'Equipment Borrowed',
                        'notification_message' => ($equipment->equipment_name ?? 'Equipment')
                            .' (x'.((int) $line['quantity']).') '
                            .($initialStatus === 'Pending'
                                ? 'requested online by '
                                : 'was borrowed by ')
                            .$validated['borrowing_borrower_name'].'.',
                        'notification_type' => $initialStatus === 'Pending' ? 'equipment_borrow_pending' : 'equipment_borrowed',
                        'notification_category' => 'Equipment',
                        'notification_reference_type' => 'borrowing_record',
                        'notification_reference_id' => $borrowingId,
                        'notification_url' => $initialStatus === 'Pending'
                            ? '/admin/borrowing?status=Pending&source=online'
                            : '/admin/borrowing',
                        'notification_event_key' => $eventKey,
                        'notification_created_at' => now(),
                    ]);
                }

                $createdIds[] = $borrowingId;
                $names[] = ($equipment->equipment_name ?? 'equipment').' × '.$line['quantity'];
            }

            $count = count($createdIds);
            $lastId = (int) end($createdIds);

            if (Schema::hasTable('audit_logs_table')) {
                DB::table('audit_logs_table')->insert([
                    'audit_log_user_id' => $actorUserId ?? Auth::id(),
                    'audit_log_action' => $initialStatus === 'Pending'
                        ? 'Requested equipment borrow'
                        : 'Borrowed equipment',
                    'audit_log_module' => 'Borrowing',
                    'audit_log_table_name' => 'borrowing_records_table',
                    'audit_log_reference_id' => $lastId,
                    'audit_log_description' => $initialStatus === 'Pending'
                        ? ($count > 1
                            ? ('Online borrow request ('.$count.' lines) from '.$validated['borrowing_borrower_name'].': '.implode(', ', $names).'.')
                            : ('Online borrow request: '.$names[0].' by '.$validated['borrowing_borrower_name'].'.'))
                        : ($count > 1
                            ? ('Borrowed '.$count.' item lines for '.$validated['borrowing_borrower_name'].': '.implode(', ', $names).'.')
                            : ('Borrowed '.$names[0].' to '.$validated['borrowing_borrower_name'].'.')),
                    'audit_log_ip_address' => $ip,
                    'audit_log_created_at' => now(),
                ]);
            }
        });

        return [
            'ids' => $createdIds,
            'slip_no' => $slipNo,
            'line_count' => count($createdIds),
            'borrower_name' => (string) ($validated['borrowing_borrower_name'] ?? ''),
            'source' => $source,
            'status' => $initialStatus,
            'borrow_from' => $validated['borrowing_date'] ?? null,
            'expected_return' => $validated['borrowing_expected_return_date'] ?? null,
        ];
    }

    /**
     * Accept a pending online slip (all lines) → Borrowed + inventory update.
     *
     * @return array{slip_no:string,line_count:int,borrower_name:string}
     */
    public function acceptPendingSlip(string $slipNo, ?int $actorUserId = null, ?string $ip = null): array
    {
        $slipNo = trim($slipNo);
        if ($slipNo === '' || ! Schema::hasColumn('borrowing_records_table', 'borrowing_transaction_no')) {
            throw new RuntimeException('Missing borrow slip number.');
        }

        $result = [
            'slip_no' => $slipNo,
            'line_count' => 0,
            'borrower_name' => '',
        ];

        DB::transaction(function () use ($slipNo, $actorUserId, $ip, &$result) {
            $lines = DB::table('borrowing_records_table')
                ->where('borrowing_transaction_no', $slipNo)
                ->where('borrowing_status', 'Pending')
                ->orderBy('borrowing_record_id')
                ->lockForUpdate()
                ->get();

            if ($lines->isEmpty()) {
                throw new RuntimeException('No pending borrow request found for that reference.');
            }

            foreach ($lines as $row) {
                $equipment = DB::table('equipment_table')
                    ->where('equipment_id', $row->borrowing_equipment_id)
                    ->lockForUpdate()
                    ->first();

                if (! $equipment) {
                    throw new RuntimeException('One or more requested items are no longer available.');
                }

                $qty = max(1, (int) ($row->borrowing_quantity ?? 1));
                $isBulk = (string) ($equipment->equipment_tracking_mode ?? 'Individual') === 'Bulk';
                $targetEquipment = $equipment;
                $available = 0;

                if ($isBulk) {
                    $this->assertBorrowableCondition($equipment);
                    if (($equipment->equipment_inventory_status ?? '') !== EquipmentInventoryStatuses::ACTIVE) {
                        throw new RuntimeException(
                            ($equipment->equipment_name ?? 'Equipment')
                            .' is no longer available to approve. Deny this request or wait for a return.'
                        );
                    }

                    $stock = max(1, (int) ($equipment->equipment_quantity ?? 1));
                    $onLoan = (int) DB::table('borrowing_records_table')
                        ->where('borrowing_equipment_id', $equipment->equipment_id)
                        ->whereIn('borrowing_status', self::RESERVED_STATUSES)
                        ->sum('borrowing_quantity');
                    $available = max(0, $stock - $onLoan);

                    if ($qty > $available) {
                        throw new RuntimeException(
                            ($equipment->equipment_name ?? 'Equipment')
                            .' only has '.$available.' available now ('.$qty.' requested). Another borrow was already approved or issued.'
                        );
                    }
                } else {
                    // For individual units, check if the originally linked unit is still free;
                    // if another approved request took it, transparently allocate another free unit in the same storage pool.
                    $originRoomId = (int) ($row->borrowing_from_room_id ?: ($equipment->equipment_room_id ?? 0));
                    $pool = $this->lockedIndividualPool($equipment, [], $originRoomId);

                    $chosen = null;
                    foreach ($pool as $unit) {
                        if ((int) $unit['id'] === (int) $equipment->equipment_id && (int) $unit['available'] >= $qty) {
                            $chosen = $unit;
                            break;
                        }
                    }
                    if (! $chosen) {
                        foreach ($pool as $unit) {
                            if ((int) $unit['available'] >= $qty) {
                                $chosen = $unit;
                                break;
                            }
                        }
                    }

                    if (! $chosen) {
                        $label = trim((string) ($equipment->equipment_name ?? '')) ?: 'Equipment';
                        throw new RuntimeException(
                            $label.' is no longer available — all units are already borrowed or unavailable. Deny this request or wait for a return.'
                        );
                    }

                    $available = (int) $chosen['available'];
                    if ((int) $chosen['id'] !== (int) $equipment->equipment_id) {
                        $targetEquipment = DB::table('equipment_table')
                            ->where('equipment_id', (int) $chosen['id'])
                            ->lockForUpdate()
                            ->first();
                        if (! $targetEquipment) {
                            throw new RuntimeException('Selected replacement unit is no longer available.');
                        }
                    }
                }

                $targetId = (int) $targetEquipment->equipment_id;

                $patch = [
                    'borrowing_status' => 'Ready for Pickup',
                    'borrowing_equipment_id' => $targetId,
                    'borrowing_from_room_id' => $targetEquipment->equipment_room_id,
                ];
                if (Schema::hasColumn('borrowing_records_table', 'borrowing_decided_at')) {
                    $patch['borrowing_decided_at'] = now();
                }
                if (Schema::hasColumn('borrowing_records_table', 'borrowing_decided_by')) {
                    $patch['borrowing_decided_by'] = $actorUserId;
                }
                if (Schema::hasColumn('borrowing_records_table', 'borrowing_rejection_reason')) {
                    $patch['borrowing_rejection_reason'] = null;
                }

                DB::table('borrowing_records_table')
                    ->where('borrowing_record_id', $row->borrowing_record_id)
                    ->update($patch);
            }

            $result['line_count'] = $lines->count();
            $result['borrower_name'] = (string) ($lines->first()->borrowing_borrower_name ?? '');

            if (Schema::hasTable('audit_logs_table')) {
                DB::table('audit_logs_table')->insert([
                    'audit_log_user_id' => $actorUserId ?? Auth::id(),
                    'audit_log_action' => 'Accepted online borrow',
                    'audit_log_module' => 'Borrowing',
                    'audit_log_table_name' => 'borrowing_records_table',
                    'audit_log_reference_id' => (int) $lines->first()->borrowing_record_id,
                    'audit_log_description' => 'Approved online borrow slip '.$slipNo
                        .' for '.$result['borrower_name'].' ('.$result['line_count'].' line'
                        .($result['line_count'] === 1 ? '' : 's').') — Ready for Pickup.',
                    'audit_log_ip_address' => $ip,
                    'audit_log_created_at' => now(),
                ]);
            }
        });

        BorrowingDecisionMail::sendDecision($slipNo, 'accepted');

        return $result;
    }

    /**
     * Release a Ready for Pickup slip when the borrower physically claims the equipment.
     *
     * @return array{slip_no:string,line_count:int,borrower_name:string}
     */
    public function releaseReadySlip(string $slipNo, ?int $actorUserId = null, ?string $ip = null): array
    {
        $slipNo = trim($slipNo);
        if ($slipNo === '' || ! Schema::hasColumn('borrowing_records_table', 'borrowing_transaction_no')) {
            throw new RuntimeException('Missing borrow slip number.');
        }

        $result = [
            'slip_no' => $slipNo,
            'line_count' => 0,
            'borrower_name' => '',
        ];

        DB::transaction(function () use ($slipNo, $actorUserId, $ip, &$result) {
            $lines = DB::table('borrowing_records_table')
                ->where('borrowing_transaction_no', $slipNo)
                ->where('borrowing_status', 'Ready for Pickup')
                ->orderBy('borrowing_record_id')
                ->lockForUpdate()
                ->get();

            if ($lines->isEmpty()) {
                throw new RuntimeException('No Ready for Pickup borrow slip found for '.$slipNo.'.');
            }

            foreach ($lines as $row) {
                $equipment = DB::table('equipment_table')
                    ->where('equipment_id', $row->borrowing_equipment_id)
                    ->lockForUpdate()
                    ->first();

                if (! $equipment) {
                    throw new RuntimeException('One of the equipment items on this slip no longer exists.');
                }

                $this->assertBorrowableCondition($equipment);

                $invStatus = (string) ($equipment->equipment_inventory_status ?? '');
                if (! in_array($invStatus, [EquipmentInventoryStatuses::ACTIVE, 'Ready for Pickup'], true)) {
                    throw new RuntimeException(($equipment->equipment_name ?? 'Equipment').' cannot be released (status: '.($invStatus ?: 'Unavailable').').');
                }

                $qty = max(1, (int) ($row->borrowing_quantity ?? 1));
                $isBulk = ($equipment->equipment_tracking_mode ?? 'Individual') === 'Bulk';

                $patch = [
                    'borrowing_status' => 'Borrowed',
                ];
                if (Schema::hasColumn('borrowing_records_table', 'borrowing_released_at')) {
                    $patch['borrowing_released_at'] = now();
                }
                if (Schema::hasColumn('borrowing_records_table', 'borrowing_released_by')) {
                    $patch['borrowing_released_by'] = $actorUserId;
                }

                DB::table('borrowing_records_table')
                    ->where('borrowing_record_id', $row->borrowing_record_id)
                    ->update($patch);

                if (! $isBulk) {
                    DB::table('equipment_table')
                        ->where('equipment_id', $equipment->equipment_id)
                        ->update(['equipment_inventory_status' => 'Borrowed']);
                } else {
                    $totalQty = max(1, (int) ($equipment->equipment_quantity ?? 1));
                    $outQty = (int) DB::table('borrowing_records_table')
                        ->where('borrowing_equipment_id', $equipment->equipment_id)
                        ->whereIn('borrowing_status', ['Borrowed', 'Overdue'])
                        ->sum('borrowing_quantity');
                    if ($totalQty - $outQty <= 0) {
                        DB::table('equipment_table')
                            ->where('equipment_id', $equipment->equipment_id)
                            ->update(['equipment_inventory_status' => 'Borrowed']);
                    }
                }
            }

            $result['line_count'] = $lines->count();
            $result['borrower_name'] = (string) ($lines->first()->borrowing_borrower_name ?? '');

            if (Schema::hasTable('audit_logs_table')) {
                DB::table('audit_logs_table')->insert([
                    'audit_log_user_id' => $actorUserId ?? Auth::id(),
                    'audit_log_action' => 'Released borrowed equipment',
                    'audit_log_module' => 'Borrowing',
                    'audit_log_table_name' => 'borrowing_records_table',
                    'audit_log_reference_id' => (int) $lines->first()->borrowing_record_id,
                    'audit_log_description' => 'Released borrow slip '.$slipNo
                        .' to '.$result['borrower_name'].' ('.$result['line_count'].' line'
                        .($result['line_count'] === 1 ? '' : 's').').',
                    'audit_log_ip_address' => $ip,
                    'audit_log_created_at' => now(),
                ]);
            }
        });

        BorrowingDecisionMail::sendReleased($slipNo);

        return $result;
    }

    /**
     * Cancel a Ready for Pickup slip (e.g., borrower did not show up).
     *
     * @return array{slip_no:string,line_count:int,borrower_name:string}
     */
    public function cancelReadySlip(string $slipNo, ?string $reason = null, ?int $actorUserId = null, ?string $ip = null): array
    {
        $slipNo = trim($slipNo);
        if ($slipNo === '' || ! Schema::hasColumn('borrowing_records_table', 'borrowing_transaction_no')) {
            throw new RuntimeException('Missing borrow slip number.');
        }

        $reason = trim((string) $reason);
        if ($reason === '') {
            $reason = 'Cancelled — not picked up.';
        }

        $result = [
            'slip_no' => $slipNo,
            'line_count' => 0,
            'borrower_name' => '',
        ];

        DB::transaction(function () use ($slipNo, $reason, $actorUserId, $ip, &$result) {
            $lines = DB::table('borrowing_records_table')
                ->where('borrowing_transaction_no', $slipNo)
                ->where('borrowing_status', 'Ready for Pickup')
                ->lockForUpdate()
                ->get();

            if ($lines->isEmpty()) {
                throw new RuntimeException('No Ready for Pickup borrow slip found for '.$slipNo.'.');
            }

            $ids = $lines->pluck('borrowing_record_id')->all();
            $patch = ['borrowing_status' => 'Cancelled'];
            if (Schema::hasColumn('borrowing_records_table', 'borrowing_rejection_reason')) {
                $patch['borrowing_rejection_reason'] = $reason;
            }
            if (Schema::hasColumn('borrowing_records_table', 'borrowing_decided_at')) {
                $patch['borrowing_decided_at'] = now();
            }
            if (Schema::hasColumn('borrowing_records_table', 'borrowing_decided_by')) {
                $patch['borrowing_decided_by'] = $actorUserId;
            }

            DB::table('borrowing_records_table')
                ->whereIn('borrowing_record_id', $ids)
                ->update($patch);

            $result['line_count'] = count($ids);
            $result['borrower_name'] = (string) ($lines->first()->borrowing_borrower_name ?? '');

            if (Schema::hasTable('audit_logs_table')) {
                DB::table('audit_logs_table')->insert([
                    'audit_log_user_id' => $actorUserId ?? Auth::id(),
                    'audit_log_action' => 'Cancelled pickup reservation',
                    'audit_log_module' => 'Borrowing',
                    'audit_log_table_name' => 'borrowing_records_table',
                    'audit_log_reference_id' => (int) $lines->first()->borrowing_record_id,
                    'audit_log_description' => 'Cancelled Ready for Pickup slip '.$slipNo
                        .' for '.$result['borrower_name'].': '.$reason,
                    'audit_log_ip_address' => $ip,
                    'audit_log_created_at' => now(),
                ]);
            }
        });

        BorrowingDecisionMail::sendDecision($slipNo, 'denied', $reason);

        return $result;
    }

    /**
     * Deny a pending online slip (all lines).
     *
     * @return array{slip_no:string,line_count:int,borrower_name:string}
     */
    public function denyPendingSlip(string $slipNo, ?string $reason = null, ?int $actorUserId = null, ?string $ip = null): array
    {
        $slipNo = trim($slipNo);
        if ($slipNo === '' || ! Schema::hasColumn('borrowing_records_table', 'borrowing_transaction_no')) {
            throw new RuntimeException('Missing borrow slip number.');
        }

        $reason = trim((string) $reason);
        if (strlen($reason) > 500) {
            throw new RuntimeException('Denial reason may not be longer than 500 characters.');
        }

        $result = [
            'slip_no' => $slipNo,
            'line_count' => 0,
            'borrower_name' => '',
        ];

        DB::transaction(function () use ($slipNo, $reason, $actorUserId, $ip, &$result) {
            $lines = DB::table('borrowing_records_table')
                ->where('borrowing_transaction_no', $slipNo)
                ->where('borrowing_status', 'Pending')
                ->lockForUpdate()
                ->get();

            if ($lines->isEmpty()) {
                throw new RuntimeException('No pending borrow request found for that slip.');
            }

            $ids = $lines->pluck('borrowing_record_id')->all();
            $patch = ['borrowing_status' => 'Denied'];
            if (Schema::hasColumn('borrowing_records_table', 'borrowing_rejection_reason')) {
                $patch['borrowing_rejection_reason'] = $reason !== '' ? $reason : null;
            }
            if (Schema::hasColumn('borrowing_records_table', 'borrowing_decided_at')) {
                $patch['borrowing_decided_at'] = now();
            }
            if (Schema::hasColumn('borrowing_records_table', 'borrowing_decided_by')) {
                $patch['borrowing_decided_by'] = $actorUserId;
            }

            DB::table('borrowing_records_table')
                ->whereIn('borrowing_record_id', $ids)
                ->update($patch);

            $result['line_count'] = count($ids);
            $result['borrower_name'] = (string) ($lines->first()->borrowing_borrower_name ?? '');

            if (Schema::hasTable('audit_logs_table')) {
                DB::table('audit_logs_table')->insert([
                    'audit_log_user_id' => $actorUserId ?? Auth::id(),
                    'audit_log_action' => 'Denied online borrow',
                    'audit_log_module' => 'Borrowing',
                    'audit_log_table_name' => 'borrowing_records_table',
                    'audit_log_reference_id' => (int) $lines->first()->borrowing_record_id,
                    'audit_log_description' => 'Denied online borrow slip '.$slipNo
                        .' for '.$result['borrower_name']
                        .($reason !== '' ? (': '.$reason) : '.'),
                    'audit_log_ip_address' => $ip,
                    'audit_log_created_at' => now(),
                ]);
            }
        });

        BorrowingDecisionMail::sendDecision($slipNo, 'denied', $reason !== '' ? $reason : null);

        return $result;
    }

    /**
     * A newly reported unit cannot go out: move its Pending / Ready for Pickup slip lines to a free unit
     * of the same item, or deny the line when none is free (bulk piles are always denied).
     *
     * @param  array<int, int|string>  $equipmentIds
     * @return array{swapped:int,denied:int}
     */
    public function releaseSlipsForReportedEquipment(array $equipmentIds, int $reportId, ?int $actorUserId = null, ?string $ip = null): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $equipmentIds))));
        $summary = ['swapped' => 0, 'denied' => 0];
        if ($ids === [] || ! Schema::hasTable('borrowing_records_table')) {
            return $summary;
        }

        $hasSlipNo = Schema::hasColumn('borrowing_records_table', 'borrowing_transaction_no');
        $deniedBySlip = [];

        DB::transaction(function () use ($ids, $reportId, $actorUserId, $ip, $hasSlipNo, &$summary, &$deniedBySlip) {
            $lines = DB::table('borrowing_records_table')
                ->whereIn('borrowing_equipment_id', $ids)
                ->whereIn('borrowing_status', ['Pending', 'Ready for Pickup'])
                ->orderBy('borrowing_record_id')
                ->lockForUpdate()
                ->get();

            $claimed = [];
            foreach ($lines as $line) {
                $equipment = DB::table('equipment_table')
                    ->where('equipment_id', (int) $line->borrowing_equipment_id)
                    ->lockForUpdate()
                    ->first();
                $name = trim((string) ($equipment->equipment_name ?? '')) ?: 'Equipment';
                $qty = max(1, (int) ($line->borrowing_quantity ?? 1));
                $isBulk = ($equipment->equipment_tracking_mode ?? 'Individual') === 'Bulk';
                $slipNo = $hasSlipNo ? (string) ($line->borrowing_transaction_no ?? '') : '';

                $replacement = null;
                if ($equipment && ! $isBulk) {
                    $originRoomId = (int) ($line->borrowing_from_room_id ?: ($equipment->equipment_room_id ?? 0));
                    foreach ($this->lockedIndividualPool($equipment, $claimed, $originRoomId) as $unit) {
                        if ((int) $unit['id'] !== (int) $equipment->equipment_id && (int) $unit['available'] >= $qty) {
                            $replacement = $unit;
                            break;
                        }
                    }
                }

                if ($replacement) {
                    $newId = (int) $replacement['id'];
                    $claimed[$newId] = ($claimed[$newId] ?? 0) + $qty;
                    DB::table('borrowing_records_table')
                        ->where('borrowing_record_id', $line->borrowing_record_id)
                        ->update(['borrowing_equipment_id' => $newId]);
                    $summary['swapped']++;
                    $this->auditReportConflict(
                        $actorUserId,
                        (int) $line->borrowing_record_id,
                        'Swapped borrow unit',
                        'Slip '.($slipNo ?: '#'.$line->borrowing_record_id).': '.$name.' #'.$line->borrowing_equipment_id
                            .' swapped to unit #'.$newId.' because the original was reported (Ticket #'.$reportId.').',
                        $ip
                    );

                    continue;
                }

                $reason = $name.' was reported for repair (Ticket #'.$reportId.') and removed from this request.';
                $patch = ['borrowing_status' => 'Denied'];
                if (Schema::hasColumn('borrowing_records_table', 'borrowing_rejection_reason')) {
                    $patch['borrowing_rejection_reason'] = $reason;
                }
                if (Schema::hasColumn('borrowing_records_table', 'borrowing_decided_at')) {
                    $patch['borrowing_decided_at'] = now();
                }
                if (Schema::hasColumn('borrowing_records_table', 'borrowing_decided_by')) {
                    $patch['borrowing_decided_by'] = $actorUserId;
                }
                DB::table('borrowing_records_table')
                    ->where('borrowing_record_id', $line->borrowing_record_id)
                    ->update($patch);
                $summary['denied']++;
                if ($slipNo !== '') {
                    $deniedBySlip[$slipNo][] = $reason;
                }
                $this->auditReportConflict(
                    $actorUserId,
                    (int) $line->borrowing_record_id,
                    'Cancelled borrow line',
                    'Slip '.($slipNo ?: '#'.$line->borrowing_record_id).': '.$reason,
                    $ip
                );
            }
        });

        foreach ($deniedBySlip as $slipNo => $reasons) {
            $remaining = DB::table('borrowing_records_table')
                ->where('borrowing_transaction_no', $slipNo)
                ->whereIn('borrowing_status', ['Pending', 'Ready for Pickup'])
                ->pluck('borrowing_status');
            $reason = implode(' ', $reasons);

            if ($remaining->isEmpty()) {
                BorrowingDecisionMail::sendDecision($slipNo, 'denied', $reason);
            } elseif (! $remaining->contains('Pending')) {
                BorrowingDecisionMail::sendDecision($slipNo, 'accepted', $reason.' The rest of your request is still ready for pickup.');
            }
        }

        return $summary;
    }

    private function auditReportConflict(?int $actorUserId, int $recordId, string $action, string $description, ?string $ip): void
    {
        if (! Schema::hasTable('audit_logs_table')) {
            return;
        }

        DB::table('audit_logs_table')->insert([
            'audit_log_user_id' => $actorUserId ?? Auth::id(),
            'audit_log_action' => $action,
            'audit_log_module' => 'Borrowing',
            'audit_log_table_name' => 'borrowing_records_table',
            'audit_log_reference_id' => $recordId,
            'audit_log_description' => $description,
            'audit_log_ip_address' => $ip,
            'audit_log_created_at' => now(),
        ]);
    }

    /**
     * Equipment this reporter still has, split into overdue and not-yet-due.
     *
     * @return array{
     *     overdue:int,
     *     open:int,
     *     overdue_items:list<array{name:string,qty:int,days:?int,days_label:string}>,
     *     borrowed_items:list<array{name:string,qty:int,days:?int,days_label:string}>
     * }
     */
    public function cautionForReporter(object $reporter): array
    {
        $empty = [
            'overdue' => 0,
            'open' => 0,
            'overdue_items' => [],
            'borrowed_items' => [],
            'late_fee_per_day' => 0.0,
            'total_accrued_late_fee' => 0.0,
            'total_unpaid_fees' => 0.0,
        ];
        if (! Schema::hasTable('borrowing_records_table')) {
            return $empty;
        }

        $this->syncOverdueBorrows();
        $rates = BorrowingFees::rates();
        $lateFeePerDay = (float) ($rates['late_fee_per_day'] ?? 0.0);

        $borrower = $this->borrowerFromReporter($reporter);
        $name = trim((string) ($borrower['name'] ?? ''));
        $custodianId = (int) ($borrower['custodian_id'] ?? 0);
        if ($name === '' && $custodianId < 1) {
            return $empty;
        }

        $rows = DB::table('borrowing_records_table')
            ->leftJoin(
                'equipment_table',
                'borrowing_records_table.borrowing_equipment_id',
                '=',
                'equipment_table.equipment_id'
            )
            ->whereIn('borrowing_records_table.borrowing_status', ['Borrowed', 'Overdue'])
            ->where(function ($q) use ($name, $custodianId) {
                if ($custodianId > 0 && Schema::hasColumn('borrowing_records_table', 'borrowing_borrower_custodian_id')) {
                    $q->where('borrowing_records_table.borrowing_borrower_custodian_id', $custodianId);
                }
                if ($name !== '') {
                    $method = ($custodianId > 0 && Schema::hasColumn('borrowing_records_table', 'borrowing_borrower_custodian_id'))
                        ? 'orWhereRaw'
                        : 'whereRaw';
                    $q->{$method}(
                        'LOWER(TRIM(borrowing_records_table.borrowing_borrower_name)) = ?',
                        [mb_strtolower($name)]
                    );
                }
            })
            ->orderBy('borrowing_records_table.borrowing_expected_return_date')
            ->orderBy('equipment_table.equipment_name')
            ->get([
                'borrowing_records_table.borrowing_status',
                'borrowing_records_table.borrowing_quantity',
                'borrowing_records_table.borrowing_date',
                'borrowing_records_table.borrowing_expected_return_date',
                'equipment_table.equipment_name',
                'equipment_table.equipment_asset_tag',
            ]);

        $overdueItems = [];
        $borrowedItems = [];
        $totalAccruedLateFee = 0.0;

        foreach ($rows as $row) {
            $itemName = trim((string) ($row->equipment_name ?? ''));
            $label = $itemName !== '' ? $itemName : 'Equipment';
            $assetTag = trim((string) ($row->equipment_asset_tag ?? ''));
            $qty = max(1, (int) ($row->borrowing_quantity ?? 1));
            $isOverdue = (string) ($row->borrowing_status ?? '') === 'Overdue';

            if ($isOverdue) {
                $days = $this->daysPast($row->borrowing_expected_return_date ?? null);
                $feeDays = BorrowingFees::daysLate($row->borrowing_expected_return_date ?? null);
                $estLateFee = round($feeDays * $lateFeePerDay * $qty, 2);
                $totalAccruedLateFee = round($totalAccruedLateFee + $estLateFee, 2);
                $overdueItems[] = [
                    'name' => $label,
                    'asset_tag' => $assetTag,
                    'qty' => $qty,
                    'days' => $days,
                    'days_label' => $days === null
                        ? 'Overdue'
                        : ($days === 1 ? '1 day overdue' : $days.' days overdue'),
                    'estimated_late_fee' => $estLateFee,
                ];
                continue;
            }

            $daysOut = $this->daysSince($row->borrowing_date ?? null);
            $borrowedItems[] = [
                'name' => $label,
                'asset_tag' => $assetTag,
                'qty' => $qty,
                'days' => $daysOut,
                'days_label' => $daysOut === null
                    ? 'Still borrowed'
                    : ($daysOut === 0
                        ? 'Borrowed today'
                        : ($daysOut === 1 ? '1 day borrowed' : $daysOut.' days borrowed')),
                'estimated_late_fee' => 0.0,
            ];
        }

        $totalUnpaidFees = 0.0;
        if (
            Schema::hasColumn('borrowing_records_table', 'borrowing_fee_status')
            && Schema::hasColumn('borrowing_records_table', 'borrowing_late_fee')
            && Schema::hasColumn('borrowing_records_table', 'borrowing_damage_fee')
        ) {
            $totalUnpaidFees = round((float) DB::table('borrowing_records_table')
                ->where('borrowing_fee_status', 'Unpaid')
                ->where(function ($q) use ($name, $custodianId) {
                    if ($custodianId > 0 && Schema::hasColumn('borrowing_records_table', 'borrowing_borrower_custodian_id')) {
                        $q->where('borrowing_borrower_custodian_id', $custodianId);
                    }
                    if ($name !== '') {
                        $method = ($custodianId > 0 && Schema::hasColumn('borrowing_records_table', 'borrowing_borrower_custodian_id'))
                            ? 'orWhereRaw'
                            : 'whereRaw';
                        $q->{$method}(
                            'LOWER(TRIM(borrowing_borrower_name)) = ?',
                            [mb_strtolower($name)]
                        );
                    }
                })
                ->selectRaw('COALESCE(SUM(COALESCE(borrowing_late_fee, 0) + COALESCE(borrowing_damage_fee, 0)), 0) as total')
                ->value('total'), 2);
        }

        return [
            'overdue' => count($overdueItems),
            'open' => count($overdueItems) + count($borrowedItems),
            'overdue_items' => $overdueItems,
            'borrowed_items' => $borrowedItems,
            'late_fee_per_day' => $lateFeePerDay,
            'total_accrued_late_fee' => $totalAccruedLateFee,
            'total_unpaid_fees' => $totalUnpaidFees,
        ];
    }

    private function daysPast(mixed $value): ?int
    {
        if (blank($value)) {
            return null;
        }

        try {
            $date = Carbon::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }

        if ($date->greaterThanOrEqualTo(today())) {
            return 1;
        }

        return max(1, (int) abs($date->diffInDays(today())));
    }

    private function daysSince(mixed $value): ?int
    {
        if (blank($value)) {
            return null;
        }

        try {
            $date = Carbon::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }

        if ($date->greaterThan(today())) {
            return 0;
        }

        return max(0, (int) abs($date->diffInDays(today())));
    }

    /**
     * Online borrow slips belonging to a PIN-verified reporter (grouped by slip).
     *
     * @return list<array{
     *     slip_no:string,
     *     status:string,
     *     status_label:string,
     *     borrow_from:?string,
     *     expected_return:?string,
     *     decided_at:?string,
     *     denial_reason:?string,
     *     item_count:int,
     *     items:list<array{name:string,qty:int,asset_tag:?string,serial:?string,room:?string}>
     * }>
     */
    public function onlineSlipsForReporter(object $reporter): array
    {
        if (! Schema::hasTable('borrowing_records_table')
            || ! Schema::hasColumn('borrowing_records_table', 'borrowing_transaction_no')) {
            return [];
        }

        $this->syncOverdueBorrows();
        $rates = BorrowingFees::rates();
        $lateFeePerDay = (float) ($rates['late_fee_per_day'] ?? 0.0);

        $borrower = $this->borrowerFromReporter($reporter);
        $name = trim((string) ($borrower['name'] ?? ''));
        $custodianId = (int) ($borrower['custodian_id'] ?? 0);

        if ($name === '' && $custodianId < 1) {
            return [];
        }

        $query = DB::table('borrowing_records_table')
            ->leftJoin('equipment_table', 'borrowing_records_table.borrowing_equipment_id', '=', 'equipment_table.equipment_id')
            ->when(
                Schema::hasColumn('borrowing_records_table', 'borrowing_source'),
                fn ($q) => $q->where('borrowing_records_table.borrowing_source', 'online')
            )
            ->where(function ($q) use ($name, $custodianId) {
                if ($custodianId > 0 && Schema::hasColumn('borrowing_records_table', 'borrowing_borrower_custodian_id')) {
                    $q->where('borrowing_records_table.borrowing_borrower_custodian_id', $custodianId);
                }
                if ($name !== '') {
                    $method = ($custodianId > 0 && Schema::hasColumn('borrowing_records_table', 'borrowing_borrower_custodian_id'))
                        ? 'orWhereRaw'
                        : 'whereRaw';
                    $q->{$method}('LOWER(TRIM(borrowing_records_table.borrowing_borrower_name)) = ?', [mb_strtolower($name)]);
                }
            })
            ->orderByDesc('borrowing_records_table.borrowing_record_id');

        $hasRooms = Schema::hasTable('rooms_table');
        if ($hasRooms) {
            $query->leftJoin(
                'rooms_table',
                'equipment_table.equipment_room_id',
                '=',
                'rooms_table.room_id'
            );
        }

        $hasReleasedBy = Schema::hasTable('users_table')
            && Schema::hasColumn('borrowing_records_table', 'borrowing_released_by')
            && Schema::hasColumn('users_table', 'user_full_name');
        if ($hasReleasedBy) {
            $query->leftJoin(
                'users_table as rel_user',
                'borrowing_records_table.borrowing_released_by',
                '=',
                'rel_user.user_id'
            );
        }

        $select = [
            'borrowing_records_table.borrowing_transaction_no',
            'borrowing_records_table.borrowing_equipment_id',
            'borrowing_records_table.borrowing_status',
            'borrowing_records_table.borrowing_date',
            'borrowing_records_table.borrowing_expected_return_date',
            'borrowing_records_table.borrowing_quantity',
            'borrowing_records_table.borrowing_purpose',
            'equipment_table.equipment_name',
        ];
        if (Schema::hasColumn('borrowing_records_table', 'borrowing_event_location')) {
            $select[] = 'borrowing_records_table.borrowing_event_location';
        }
        if (Schema::hasColumn('equipment_table', 'equipment_asset_tag')) {
            $select[] = 'equipment_table.equipment_asset_tag';
        }
        if (Schema::hasColumn('equipment_table', 'equipment_serial_number')) {
            $select[] = 'equipment_table.equipment_serial_number';
        }
        if ($hasRooms && Schema::hasColumn('rooms_table', 'room_name')) {
            $select[] = 'rooms_table.room_name';
        }
        if (Schema::hasColumn('borrowing_records_table', 'borrowing_rejection_reason')) {
            $select[] = 'borrowing_records_table.borrowing_rejection_reason';
        }
        if (Schema::hasColumn('borrowing_records_table', 'borrowing_decided_at')) {
            $select[] = 'borrowing_records_table.borrowing_decided_at';
        }
        foreach ([
            'borrowing_released_at',
            'borrowing_actual_return_date',
            'borrowing_return_condition',
            'borrowing_late_days',
            'borrowing_late_fee',
            'borrowing_damage_fee',
            'borrowing_fee_status',
            'borrowing_fee_or_number',
            'borrowing_fee_settlement_notes',
        ] as $optCol) {
            if (Schema::hasColumn('borrowing_records_table', $optCol)) {
                $select[] = 'borrowing_records_table.'.$optCol;
            }
        }
        if ($hasReleasedBy) {
            $select[] = 'rel_user.user_full_name as released_by_name';
        }

        $lines = $query->get($select);
        if ($lines->isEmpty()) {
            return [];
        }

        $statusPriority = [
            'Overdue' => 6,
            'Borrowed' => 5,
            'Ready for Pickup' => 4,
            'Pending' => 3,
            'Returned' => 2,
            'Denied' => 1,
            'Cancelled' => 1,
        ];
        $feeStatusPriority = [
            'Unpaid' => 3,
            'Paid' => 2,
            'Waived' => 1,
        ];
        $grouped = [];
        foreach ($lines as $row) {
            $slip = trim((string) ($row->borrowing_transaction_no ?? ''));
            if ($slip === '') {
                continue;
            }
            $rowStatus = (string) ($row->borrowing_status ?? 'Pending');
            $qty = max(1, (int) ($row->borrowing_quantity ?? 1));
            $rowLateDays = max(0, (int) ($row->borrowing_late_days ?? 0));
            $rowLateFee = round((float) ($row->borrowing_late_fee ?? 0), 2);
            $rowDamageFee = round((float) ($row->borrowing_damage_fee ?? 0), 2);
            $rowFeeStatus = trim((string) ($row->borrowing_fee_status ?? ''));
            $rowFeeOr = trim((string) ($row->borrowing_fee_or_number ?? ''));
            $rowFeeNotes = trim((string) ($row->borrowing_fee_settlement_notes ?? ''));
            $rowReturnCond = trim((string) ($row->borrowing_return_condition ?? ''));
            $rowReleasedAt = self::formatPublicDateTime($row->borrowing_released_at ?? null);
            $rowReleasedBy = trim((string) ($row->released_by_name ?? ''));
            $rowActualReturn = self::formatPublicDateTime($row->borrowing_actual_return_date ?? null);

            $rowDaysOverdue = 0;
            $rowEstLateFee = 0.0;
            if ($rowStatus === 'Overdue') {
                $rowDaysOverdue = BorrowingFees::daysLate($row->borrowing_expected_return_date ?? null);
                $rowEstLateFee = round($rowDaysOverdue * $lateFeePerDay * $qty, 2);
            }

            if (! isset($grouped[$slip])) {
                $fromIso = null;
                if (! empty($row->borrowing_date)) {
                    try {
                        $fromIso = Carbon::parse($row->borrowing_date)->format('Y-m-d\TH:i:s');
                    } catch (\Throwable) {
                        $fromIso = null;
                    }
                }
                $returnIso = null;
                if (! empty($row->borrowing_expected_return_date)) {
                    try {
                        $returnIso = Carbon::parse($row->borrowing_expected_return_date)->format('Y-m-d\TH:i:s');
                    } catch (\Throwable) {
                        $returnIso = null;
                    }
                }
                $isPending = $rowStatus === 'Pending';

                $grouped[$slip] = [
                    'slip_no' => $slip,
                    'status' => $rowStatus,
                    'status_label' => self::teacherStatusLabel($rowStatus),
                    'can_edit' => $isPending,
                    'can_cancel' => $isPending,
                    'borrow_from' => self::formatPublicDateTime($row->borrowing_date ?? null),
                    'borrow_from_iso' => $fromIso,
                    'expected_return' => self::formatPublicDateTime($row->borrowing_expected_return_date ?? null),
                    'expected_return_iso' => $returnIso,
                    'released_at' => $rowReleasedAt,
                    'released_by_name' => $rowReleasedBy !== '' ? $rowReleasedBy : null,
                    'actual_return_at' => $rowActualReturn,
                    'location' => trim((string) ($row->borrowing_event_location ?? '')),
                    'purpose' => trim((string) ($row->borrowing_purpose ?? '')),
                    'decided_at' => self::formatPublicDateTime($row->borrowing_decided_at ?? null),
                    'denial_reason' => $rowStatus === 'Denied'
                        ? (trim((string) ($row->borrowing_rejection_reason ?? '')) ?: null)
                        : null,
                    'partial_release_reason' => ($rowStatus === 'Cancelled'
                        && trim((string) ($row->borrowing_rejection_reason ?? '')) !== ''
                        && strcasecmp(trim((string) ($row->borrowing_rejection_reason ?? '')), 'Cancelled by borrower') !== 0)
                        ? trim((string) $row->borrowing_rejection_reason)
                        : null,
                    'late_days' => $rowLateDays,
                    'late_fee' => $rowLateFee,
                    'damage_fee' => $rowDamageFee,
                    'total_fee' => round($rowLateFee + $rowDamageFee, 2),
                    'fee_status' => $rowFeeStatus !== '' ? $rowFeeStatus : null,
                    'fee_or_number' => $rowFeeOr !== '' ? $rowFeeOr : null,
                    'fee_settlement_notes' => $rowFeeNotes !== '' ? $rowFeeNotes : null,
                    'days_overdue' => $rowDaysOverdue,
                    'estimated_late_fee' => $rowEstLateFee,
                    'late_fee_per_day' => $lateFeePerDay,
                    'item_count' => 0,
                    'items' => [],
                ];
            } else {
                if (($statusPriority[$rowStatus] ?? 0) > ($statusPriority[$grouped[$slip]['status']] ?? 0)) {
                    $grouped[$slip]['status'] = $rowStatus;
                    $grouped[$slip]['status_label'] = self::teacherStatusLabel($rowStatus);
                }
                if ($rowStatus !== 'Pending') {
                    $grouped[$slip]['can_edit'] = false;
                    $grouped[$slip]['can_cancel'] = false;
                }
                if ($grouped[$slip]['released_at'] === null && $rowReleasedAt !== null) {
                    $grouped[$slip]['released_at'] = $rowReleasedAt;
                }
                if ($grouped[$slip]['released_by_name'] === null && $rowReleasedBy !== '') {
                    $grouped[$slip]['released_by_name'] = $rowReleasedBy;
                }
                if ($grouped[$slip]['actual_return_at'] === null && $rowActualReturn !== null) {
                    $grouped[$slip]['actual_return_at'] = $rowActualReturn;
                }
                if ($grouped[$slip]['partial_release_reason'] === null && $rowStatus === 'Cancelled') {
                    $candPartialReason = trim((string) ($row->borrowing_rejection_reason ?? ''));
                    if ($candPartialReason !== '' && strcasecmp($candPartialReason, 'Cancelled by borrower') !== 0) {
                        $grouped[$slip]['partial_release_reason'] = $candPartialReason;
                    }
                }
                $grouped[$slip]['late_days'] = max((int) $grouped[$slip]['late_days'], $rowLateDays);
                $grouped[$slip]['late_fee'] = round(((float) $grouped[$slip]['late_fee']) + $rowLateFee, 2);
                $grouped[$slip]['damage_fee'] = round(((float) $grouped[$slip]['damage_fee']) + $rowDamageFee, 2);
                $grouped[$slip]['total_fee'] = round(((float) $grouped[$slip]['late_fee']) + ((float) $grouped[$slip]['damage_fee']), 2);
                $grouped[$slip]['days_overdue'] = max((int) $grouped[$slip]['days_overdue'], $rowDaysOverdue);
                $grouped[$slip]['estimated_late_fee'] = round(((float) $grouped[$slip]['estimated_late_fee']) + $rowEstLateFee, 2);

                if ($rowFeeStatus !== '') {
                    $curFs = (string) ($grouped[$slip]['fee_status'] ?? '');
                    if (($feeStatusPriority[$rowFeeStatus] ?? 0) > ($feeStatusPriority[$curFs] ?? 0)) {
                        $grouped[$slip]['fee_status'] = $rowFeeStatus;
                    }
                }
                if ($grouped[$slip]['fee_or_number'] === null && $rowFeeOr !== '') {
                    $grouped[$slip]['fee_or_number'] = $rowFeeOr;
                }
                if ($grouped[$slip]['fee_settlement_notes'] === null && $rowFeeNotes !== '') {
                    $grouped[$slip]['fee_settlement_notes'] = $rowFeeNotes;
                }
            }

            $assetTag = trim((string) ($row->equipment_asset_tag ?? ''));
            $serial = trim((string) ($row->equipment_serial_number ?? ''));
            $room = trim((string) ($row->room_name ?? ''));

            $grouped[$slip]['items'][] = [
                'equipment_id' => (int) ($row->borrowing_equipment_id ?? 0),
                'name' => (string) ($row->equipment_name ?: 'Equipment'),
                'qty' => $qty,
                'asset_tag' => $assetTag !== '' ? $assetTag : null,
                'serial' => $serial !== '' ? $serial : null,
                'room' => $room !== '' ? $room : null,
                'return_condition' => $rowReturnCond !== '' ? $rowReturnCond : null,
                'late_fee' => $rowLateFee,
                'damage_fee' => $rowDamageFee,
            ];
            $grouped[$slip]['item_count'] = count($grouped[$slip]['items']);
        }

        $pendingSlipNos = [];
        foreach ($grouped as $slipKey => $slipEntry) {
            if (($slipEntry['status'] ?? '') === 'Pending') {
                $pendingSlipNos[] = (string) $slipKey;
            }
        }
        $queueMetaBySlip = $pendingSlipNos !== []
            ? $this->queuePositionsForPendingSlips($pendingSlipNos)
            : [];

        foreach ($grouped as $slipKey => &$slipEntry) {
            if (($slipEntry['status'] ?? '') === 'Cancelled') {
                $slipEntry['partial_release_reason'] = null;
            }
            $qm = $queueMetaBySlip[(string) $slipKey] ?? null;
            $slipEntry['queue_position'] = $qm ? (int) $qm['position'] : null;
            $slipEntry['queue_total'] = $qm ? (int) $qm['total_queued'] : null;
            $slipEntry['waiting_for_return'] = $qm ? (bool) $qm['waiting_for_return'] : false;
            $slipEntry['expected_return_label'] = $qm['expected_return_label'] ?? null;
        }
        unset($slipEntry);

        return array_values($grouped);
    }

    /**
     * Allow a PIN-verified borrower to edit a slip while every line is still Pending.
     *
     * @param  array<string, mixed>  $input
     * @return array{slip_no:string,line_count:int,status:string,borrow_from:?string,expected_return:?string}
     */
    public function updatePendingOnlineSlip(
        string $slipNo,
        object $reporter,
        array $input,
        ?string $ip = null
    ): array {
        $slipNo = trim($slipNo);
        if ($slipNo === '' || ! Schema::hasTable('borrowing_records_table')) {
            throw new RuntimeException('Borrow slip not found.', 404);
        }

        $borrower = $this->borrowerFromReporter($reporter);
        $borrowerName = trim((string) ($borrower['name'] ?? ''));
        $borrowerDept = $borrower['department'] ?? null;
        $borrowerCustodianId = (int) ($borrower['custodian_id'] ?? 0);

        foreach (['borrowing_date', 'borrowing_expected_return_date'] as $scheduleKey) {
            if (! empty($input[$scheduleKey]) && is_string($input[$scheduleKey])) {
                $input[$scheduleKey] = self::normalizeScheduleDate($input[$scheduleKey]);
            }
        }

        $validated = validator($input, [
            'borrowing_date' => [
                'required',
                'date',
                function (string $attribute, mixed $value, \Closure $fail) {
                    try {
                        $borrowDay = Carbon::parse((string) $value)->startOfDay();
                    } catch (\Throwable) {
                        $fail('Enter a valid borrow date.');

                        return;
                    }
                    if ($borrowDay->lt(now()->startOfDay())) {
                        $fail('Borrow date cannot be in the past.');

                        return;
                    }
                    $raw = trim((string) $value);
                    if (preg_match('/[T\s]\d{1,2}:\d{2}/', $raw)) {
                        $at = Carbon::parse($raw);
                        $hm = $at->format('H:i');
                        if ($hm < '09:00' || $hm > '17:00') {
                            $fail('Claim / borrow time must be between 9:00 AM and 5:00 PM.');
                        }
                    }
                },
            ],
            'borrowing_expected_return_date' => [
                'required',
                'date',
                'after_or_equal:borrowing_date',
                function (string $attribute, mixed $value, \Closure $fail) use ($input) {
                    try {
                        $borrowAt = Carbon::parse((string) ($input['borrowing_date'] ?? ''));
                        $returnAt = Carbon::parse((string) $value);
                    } catch (\Throwable) {
                        $fail('Enter a valid expected return date and time.');

                        return;
                    }
                    $rawReturn = trim((string) $value);
                    if (preg_match('/[T\s]\d{1,2}:\d{2}/', $rawReturn)) {
                        $hm = $returnAt->format('H:i');
                        if ($hm < '09:00' || $hm > '17:00') {
                            $fail('Expected return time must be between 9:00 AM and 5:00 PM.');

                            return;
                        }
                    }
                    if ($returnAt->lt($borrowAt)) {
                        $fail('Expected return must be on or after the claim / borrow date and time.');

                        return;
                    }
                    $rawBorrow = trim((string) ($input['borrowing_date'] ?? ''));
                    if (
                        preg_match('/[T\s]\d{1,2}:\d{2}/', $rawBorrow)
                        && preg_match('/[T\s]\d{1,2}:\d{2}/', $rawReturn)
                        && $returnAt->lt($borrowAt->copy()->addMinutes(self::MIN_ONLINE_BORROW_MINUTES))
                    ) {
                        $fail('Return must be at least '.self::MIN_ONLINE_BORROW_MINUTES.' minutes after the claim time.');

                        return;
                    }
                    if ($returnAt->gt($borrowAt->copy()->addDays(30))) {
                        $fail('Expected return cannot be more than 30 days after the borrow date.');
                    }
                },
            ],
            'borrowing_purpose' => 'required|string|max:2000',
            'borrowing_event_location' => 'required|string|max:150',
            'items' => 'required|array|min:1|max:100',
            'items.*.equipment_id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1|max:5000',
        ], [
            'borrowing_date.required' => 'Enter the borrow date.',
            'borrowing_expected_return_date.required' => 'Enter the expected return date.',
            'borrowing_purpose.required' => 'Enter the purpose of this borrow.',
            'borrowing_event_location.required' => 'Enter where the equipment will be used.',
        ])->validate();

        $rawBorrowDate = trim((string) $validated['borrowing_date']);
        $rawReturnDate = trim((string) $validated['borrowing_expected_return_date']);
        $hasBorrowTime = (bool) preg_match('/[T\s]\d{1,2}:\d{2}/', $rawBorrowDate);
        $hasReturnTime = (bool) preg_match('/[T\s]\d{1,2}:\d{2}/', $rawReturnDate);

        $borrowAtSql = $hasBorrowTime
            ? Carbon::parse($rawBorrowDate)->format('Y-m-d H:i:s')
            : Carbon::parse($rawBorrowDate)->setTime(9, 0, 0)->format('Y-m-d H:i:s');
        $returnAtSql = $hasReturnTime
            ? Carbon::parse($rawReturnDate)->format('Y-m-d H:i:s')
            : Carbon::parse($rawReturnDate)->setTime(17, 0, 0)->format('Y-m-d H:i:s');

        $merged = [];
        foreach (array_values($validated['items']) as $line) {
            $id = (int) $line['equipment_id'];
            if (! isset($merged[$id])) {
                $merged[$id] = [
                    'equipment_id' => $id,
                    'quantity' => 0,
                    'condition' => null,
                ];
            }
            $merged[$id]['quantity'] += (int) $line['quantity'];
        }
        $lines = array_values($merged);

        $insertedCount = 0;

        DB::transaction(function () use (
            $slipNo,
            $borrowerName,
            $borrowerDept,
            $borrowerCustodianId,
            $validated,
            $borrowAtSql,
            $returnAtSql,
            $lines,
            $ip,
            &$insertedCount
        ) {
            $existing = DB::table('borrowing_records_table')
                ->where('borrowing_transaction_no', $slipNo)
                ->when(
                    Schema::hasColumn('borrowing_records_table', 'borrowing_source'),
                    fn ($q) => $q->where('borrowing_source', 'online')
                )
                ->where(function ($q) use ($borrowerName, $borrowerCustodianId) {
                    if ($borrowerCustodianId > 0 && Schema::hasColumn('borrowing_records_table', 'borrowing_borrower_custodian_id')) {
                        $q->where('borrowing_borrower_custodian_id', $borrowerCustodianId);
                    }
                    if ($borrowerName !== '') {
                        $method = ($borrowerCustodianId > 0 && Schema::hasColumn('borrowing_records_table', 'borrowing_borrower_custodian_id'))
                            ? 'orWhereRaw'
                            : 'whereRaw';
                        $q->{$method}('LOWER(TRIM(borrowing_borrower_name)) = ?', [mb_strtolower($borrowerName)]);
                    }
                })
                ->lockForUpdate()
                ->get();

            if ($existing->isEmpty()) {
                throw new RuntimeException('Borrow slip not found.', 404);
            }

            if ($existing->contains(fn ($row) => (string) ($row->borrowing_status ?? '') !== 'Pending')) {
                throw new RuntimeException('This request can no longer be edited because it was already reviewed.', 409);
            }

            $firstExisting = $existing->first();
            $wasWatched = Schema::hasColumn('borrowing_records_table', 'borrowing_is_watched')
                ? (bool) ($firstExisting->borrowing_is_watched ?? false)
                : false;
            $overrideRequestId = Schema::hasColumn('borrowing_records_table', 'borrowing_override_request_id')
                ? ($firstExisting->borrowing_override_request_id ?? null)
                : null;
            $eventName = Schema::hasColumn('borrowing_records_table', 'borrowing_event_name')
                ? ($firstExisting->borrowing_event_name ?? null)
                : null;
            $eventType = Schema::hasColumn('borrowing_records_table', 'borrowing_event_type')
                ? ($firstExisting->borrowing_event_type ?? null)
                : null;

            // Remove old pending lines for this slip before inserting the updated lines.
            DB::table('borrowing_records_table')
                ->whereIn('borrowing_record_id', $existing->pluck('borrowing_record_id')->all())
                ->delete();

            $heldIds = $this->activeHeldEquipmentIdsForBorrower(
                $borrowerCustodianId,
                $borrowerName !== '' ? $borrowerName : (string) ($firstExisting->borrowing_borrower_name ?? '')
            );
            $expandedLines = $this->spreadIndividualQuantity($lines, true, $heldIds);
            $firstNewId = 0;

            foreach ($expandedLines as $line) {
                $equipment = DB::table('equipment_table')
                    ->where('equipment_id', $line['equipment_id'])
                    ->lockForUpdate()
                    ->first();

                if (! $equipment) {
                    throw new RuntimeException('One or more selected equipment items are not available.', 422);
                }

                if ($heldIds !== [] && in_array((int) $equipment->equipment_id, $heldIds, true)) {
                    $tag = trim((string) ($equipment->equipment_asset_tag ?? ''));
                    $label = ($equipment->equipment_name ?? 'Equipment').($tag !== '' ? " ({$tag})" : '');

                    throw new RuntimeException(
                        $label.' is currently borrowed by you and has not been returned yet. Return it first before borrowing it again.',
                        422
                    );
                }

                $this->assertBorrowableCondition($equipment);

                if (! in_array((string) ($equipment->equipment_inventory_status ?? ''), self::RESERVABLE_INVENTORY_STATUSES, true)) {
                    throw new RuntimeException(($equipment->equipment_name ?? 'Equipment').' is not available to borrow.', 422);
                }

                $stock = max(1, (int) ($equipment->equipment_quantity ?? 1));

                if ((int) $line['quantity'] > $stock) {
                    throw new RuntimeException(
                        ($equipment->equipment_name ?? 'Equipment').' only has '.$stock.' available to borrow.',
                        422
                    );
                }

                $insert = [
                    'borrowing_equipment_id' => $equipment->equipment_id,
                    'borrowing_from_room_id' => $equipment->equipment_room_id,
                    'borrowing_borrower_name' => $borrowerName ?: (string) ($firstExisting->borrowing_borrower_name ?? ''),
                    'borrowing_borrower_department' => $borrowerDept ?? ($firstExisting->borrowing_borrower_department ?? null),
                    'borrowing_quantity' => (int) $line['quantity'],
                    'borrowing_equipment_condition' => $line['condition'] ?? null,
                    'borrowing_date' => $borrowAtSql,
                    'borrowing_expected_return_date' => $returnAtSql,
                    'borrowing_purpose' => trim((string) $validated['borrowing_purpose']),
                    'borrowing_destination_location' => null,
                    'borrowing_authorized_by' => null,
                    'borrowing_remarks' => null,
                    'borrowing_status' => 'Pending',
                    'borrowing_created_at' => $firstExisting->borrowing_created_at ?? now(),
                ];
                if (Schema::hasColumn('borrowing_records_table', 'borrowing_source')) {
                    $insert['borrowing_source'] = 'online';
                }
                if (Schema::hasColumn('borrowing_records_table', 'borrowing_transaction_no')) {
                    $insert['borrowing_transaction_no'] = $slipNo;
                }
                if ($borrowerCustodianId > 0 && Schema::hasColumn('borrowing_records_table', 'borrowing_borrower_custodian_id')) {
                    $insert['borrowing_borrower_custodian_id'] = $borrowerCustodianId;
                }
                if (Schema::hasColumn('borrowing_records_table', 'borrowing_event_location')) {
                    $insert['borrowing_event_location'] = trim((string) $validated['borrowing_event_location']);
                }
                if (Schema::hasColumn('borrowing_records_table', 'borrowing_event_name')) {
                    $insert['borrowing_event_name'] = $eventName;
                }
                if (Schema::hasColumn('borrowing_records_table', 'borrowing_event_type')) {
                    $insert['borrowing_event_type'] = $eventType;
                }
                if (Schema::hasColumn('borrowing_records_table', 'borrowing_is_watched') && $wasWatched) {
                    $insert['borrowing_is_watched'] = true;
                    $insert['borrowing_override_request_id'] = $overrideRequestId;
                }

                $newId = (int) DB::table('borrowing_records_table')->insertGetId($insert);
                if ($firstNewId === 0) {
                    $firstNewId = $newId;
                }
                $insertedCount++;
            }

            if ($firstNewId > 0 && Schema::hasTable('audit_logs_table')) {
                DB::table('audit_logs_table')->insert([
                    'audit_log_user_id' => null,
                    'audit_log_action' => 'Updated pending borrow slip',
                    'audit_log_module' => 'Borrowing',
                    'audit_log_table_name' => 'borrowing_records_table',
                    'audit_log_reference_id' => $firstNewId,
                    'audit_log_description' => 'Borrower updated pending online borrow slip '.$slipNo.' ('.$insertedCount.' item line(s)).',
                    'audit_log_ip_address' => $ip,
                    'audit_log_created_at' => now(),
                ]);
            }
        });

        return [
            'slip_no' => $slipNo,
            'line_count' => $insertedCount,
            'status' => 'Pending',
            'borrow_from' => self::formatPublicDateTime($borrowAtSql),
            'expected_return' => self::formatPublicDateTime($returnAtSql),
        ];
    }

    /**
     * Allow a PIN-verified borrower to cancel a slip while every line is still Pending.
     *
     * @return array{slip_no:string,cancelled_count:int,status:string}
     */
    public function cancelPendingOnlineSlip(
        string $slipNo,
        object $reporter,
        ?string $ip = null
    ): array {
        $slipNo = trim($slipNo);
        if ($slipNo === '' || ! Schema::hasTable('borrowing_records_table')) {
            throw new RuntimeException('Borrow slip not found.', 404);
        }

        $borrower = $this->borrowerFromReporter($reporter);
        $borrowerName = trim((string) ($borrower['name'] ?? ''));
        $borrowerCustodianId = (int) ($borrower['custodian_id'] ?? 0);
        $cancelledCount = 0;

        DB::transaction(function () use (
            $slipNo,
            $borrowerName,
            $borrowerCustodianId,
            $ip,
            &$cancelledCount
        ) {
            $existing = DB::table('borrowing_records_table')
                ->where('borrowing_transaction_no', $slipNo)
                ->when(
                    Schema::hasColumn('borrowing_records_table', 'borrowing_source'),
                    fn ($q) => $q->where('borrowing_source', 'online')
                )
                ->where(function ($q) use ($borrowerName, $borrowerCustodianId) {
                    if ($borrowerCustodianId > 0 && Schema::hasColumn('borrowing_records_table', 'borrowing_borrower_custodian_id')) {
                        $q->where('borrowing_borrower_custodian_id', $borrowerCustodianId);
                    }
                    if ($borrowerName !== '') {
                        $method = ($borrowerCustodianId > 0 && Schema::hasColumn('borrowing_records_table', 'borrowing_borrower_custodian_id'))
                            ? 'orWhereRaw'
                            : 'whereRaw';
                        $q->{$method}('LOWER(TRIM(borrowing_borrower_name)) = ?', [mb_strtolower($borrowerName)]);
                    }
                })
                ->lockForUpdate()
                ->get();

            if ($existing->isEmpty()) {
                throw new RuntimeException('Borrow slip not found.', 404);
            }

            if ($existing->contains(fn ($row) => (string) ($row->borrowing_status ?? '') !== 'Pending')) {
                throw new RuntimeException('This request can no longer be cancelled because it was already reviewed.', 409);
            }

            $patch = ['borrowing_status' => 'Cancelled'];
            if (Schema::hasColumn('borrowing_records_table', 'borrowing_rejection_reason')) {
                $patch['borrowing_rejection_reason'] = 'Cancelled by borrower';
            }
            if (Schema::hasColumn('borrowing_records_table', 'borrowing_decided_at')) {
                $patch['borrowing_decided_at'] = now();
            }

            $cancelledCount = DB::table('borrowing_records_table')
                ->whereIn('borrowing_record_id', $existing->pluck('borrowing_record_id')->all())
                ->update($patch);

            if (Schema::hasTable('audit_logs_table')) {
                DB::table('audit_logs_table')->insert([
                    'audit_log_user_id' => null,
                    'audit_log_action' => 'Cancelled pending borrow slip',
                    'audit_log_module' => 'Borrowing',
                    'audit_log_table_name' => 'borrowing_records_table',
                    'audit_log_reference_id' => (int) $existing->first()->borrowing_record_id,
                    'audit_log_description' => 'Borrower cancelled pending online borrow slip '.$slipNo.'.',
                    'audit_log_ip_address' => $ip,
                    'audit_log_created_at' => now(),
                ]);
            }
        });

        return [
            'slip_no' => $slipNo,
            'cancelled_count' => $cancelledCount,
            'status' => 'Cancelled',
        ];
    }

    public static function teacherStatusLabel(string $status): string
    {
        return match ($status) {
            'Pending' => 'Waiting for approval',
            'Ready for Pickup' => 'Approved — ready for pickup',
            'Borrowed' => 'Borrowed (out)',
            'Overdue' => 'Overdue — return ASAP',
            'Denied' => 'Denied',
            'Cancelled' => 'Cancelled',
            'Returned' => 'Returned',
            default => $status !== '' ? $status : 'Unknown',
        };
    }

    public static function formatPublicDateTime(mixed $value): ?string
    {
        if (! $value) {
            return null;
        }

        try {
            $dt = Carbon::parse($value);
            $raw = trim((string) $value);
            $hasTime = (bool) preg_match('/[T\s]\d{1,2}:\d{2}/', $raw)
                && ! preg_match('/[T\s]00:00(:00)?$/', $raw);

            return $hasTime ? $dt->format('M j, Y g:i A') : $dt->format('M j, Y');
        } catch (\Throwable $e) {
            return (string) $value;
        }
    }

    /**
     * Accept date or leftover datetime input; keep calendar day only.
     */
    public static function normalizeScheduleDate(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $hasTime = (bool) preg_match('/[T\s]\d{1,2}:\d{2}/', $value);
        $normalized = str_replace('T', ' ', $value);

        try {
            $parsed = Carbon::parse($normalized);

            return $hasTime ? $parsed->format('Y-m-d H:i') : $parsed->toDateString();
        } catch (\Throwable $e) {
            return $normalized;
        }
    }

    /** @deprecated Use normalizeScheduleDate() */
    public static function normalizeScheduleDateTime(?string $value): ?string
    {
        return self::normalizeScheduleDate($value);
    }

    public static function normalizeAdminQr(string $rawQr): string
    {
        $qr = trim(urldecode($rawQr));
        if (str_contains($qr, '/')) {
            $qr = basename(parse_url($qr, PHP_URL_PATH) ?: $qr);
        }

        return trim($qr);
    }

    /**
     * Verify a scanned QR / asset tag against a Ready for Pickup slip (shared by Mobile API & Web Admin).
     *
     * @return array{success:bool,status?:int,message?:string,line_id?:int,unit?:array<string,mixed>}
     */
    public function verifyAdminReleaseQr(string $slipNo, string $rawQr): array
    {
        $qr = self::normalizeAdminQr($rawQr);
        if ($qr === '') {
            return [
                'success' => false,
                'status' => 422,
                'message' => 'No QR code detected.',
            ];
        }

        $equipment = DB::table('equipment_table as e')
            ->leftJoin('rooms_table as r', 'e.equipment_room_id', '=', 'r.room_id')
            ->where(function ($q) use ($qr) {
                $lower = mb_strtolower($qr);
                $q->whereRaw('LOWER(e.equipment_qr_code) = ?', [$lower]);
                if (Schema::hasColumn('equipment_table', 'equipment_asset_tag')) {
                    $q->orWhereRaw('LOWER(e.equipment_asset_tag) = ?', [$lower]);
                }
            })
            ->first(array_filter([
                'e.equipment_id',
                'e.equipment_name',
                'e.equipment_asset_tag',
                'e.equipment_qr_code',
                'e.equipment_serial_number',
                'e.equipment_room_id',
                'e.equipment_inventory_status',
                'e.equipment_condition_status',
                Schema::hasColumn('equipment_table', 'equipment_is_borrowable') ? 'e.equipment_is_borrowable' : null,
                Schema::hasColumn('equipment_table', 'workstation_id') ? 'e.workstation_id' : null,
                'r.room_name',
            ]));

        if (! $equipment) {
            return [
                'success' => false,
                'status' => 404,
                'message' => 'No equipment matches this QR code.',
            ];
        }

        $inv = (string) ($equipment->equipment_inventory_status ?? '');
        if (! in_array($inv, [EquipmentInventoryStatuses::ACTIVE, 'Ready for Pickup'], true)) {
            return [
                'success' => false,
                'status' => 422,
                'message' => ($equipment->equipment_name ?? 'Equipment')." cannot be released (status: {$inv}).",
            ];
        }

        $conflictRow = DB::table('borrowing_records_table')
            ->where('borrowing_equipment_id', (int) $equipment->equipment_id)
            ->whereIn('borrowing_status', self::RESERVED_STATUSES)
            ->when(
                Schema::hasColumn('borrowing_records_table', 'borrowing_transaction_no'),
                fn ($q) => $q->where(function ($sub) use ($slipNo) {
                    $sub->whereNull('borrowing_transaction_no')
                        ->orWhere('borrowing_transaction_no', '!=', trim($slipNo));
                })
            )
            ->first(['borrowing_record_id', 'borrowing_transaction_no']);
        if ($conflictRow !== null) {
            $ref = trim((string) ($conflictRow->borrowing_transaction_no ?? ''));
            return [
                'success' => false,
                'status' => 422,
                'message' => ($equipment->equipment_name ?? 'This unit')
                    .' is already reserved or out on another borrow'
                    .($ref !== '' ? " ({$ref})" : '').'.',
            ];
        }

        try {
            $this->assertBorrowableCondition($equipment);
        } catch (RuntimeException $e) {
            return [
                'success' => false,
                'status' => 422,
                'message' => $e->getMessage(),
            ];
        }

        $slipLines = DB::table('borrowing_records_table as b')
            ->leftJoin('equipment_table as e', 'b.borrowing_equipment_id', '=', 'e.equipment_id')
            ->where('b.borrowing_transaction_no', trim($slipNo))
            ->where('b.borrowing_status', 'Ready for Pickup')
            ->orderBy('b.borrowing_record_id')
            ->get([
                'b.borrowing_record_id',
                'b.borrowing_from_room_id',
                'e.equipment_name',
                'e.equipment_room_id',
            ]);

        if ($slipLines->isEmpty()) {
            return [
                'success' => false,
                'status' => 409,
                'message' => 'This borrow slip is no longer Ready for Pickup.',
            ];
        }

        $eqNameLower = mb_strtolower(trim((string) ($equipment->equipment_name ?? '')));
        $eqRoomId = (int) ($equipment->equipment_room_id ?? 0);

        $matchedLineId = null;
        foreach ($slipLines as $line) {
            $lineName = mb_strtolower(trim((string) ($line->equipment_name ?? '')));
            $lineRoom = (int) ($line->borrowing_from_room_id ?: ($line->equipment_room_id ?? 0));
            if ($lineName === $eqNameLower && ($lineRoom === 0 || $lineRoom === $eqRoomId)) {
                $matchedLineId = (int) $line->borrowing_record_id;
                break;
            }
        }

        if ($matchedLineId === null) {
            return [
                'success' => false,
                'status' => 422,
                'message' => ($equipment->equipment_name ?? 'This item').' does not match any requested item on '.trim($slipNo).'.',
            ];
        }

        return [
            'success' => true,
            'line_id' => $matchedLineId,
            'unit' => [
                'equipment_id' => (int) $equipment->equipment_id,
                'asset_tag' => trim((string) ($equipment->equipment_asset_tag ?? '')),
                'qr_id' => trim((string) ($equipment->equipment_qr_code ?? '')),
                'name' => trim((string) ($equipment->equipment_name ?? 'Equipment')),
                'serial' => trim((string) ($equipment->equipment_serial_number ?? '')),
                'room' => trim((string) ($equipment->room_name ?? '')),
                'room_id' => $eqRoomId,
            ],
        ];
    }

    /**
     * Commit scanned individual equipment IDs for a Ready for Pickup slip (full or partial release).
     * Shared by Mobile API and Web Admin.
     *
     * @param  list<int>  $equipmentIds
     * @return array{slip_no:string,released_count:int,requested_count:int,message:string}
     */
    public function completeAdminQrRelease(
        string $slipNo,
        array $equipmentIds,
        ?int $actorId = null,
        ?string $ip = null,
        string $channel = 'web',
        ?string $partialReleaseReason = null
    ): array {
        $slipNo = trim($slipNo);
        $equipmentIds = array_values(array_unique(array_filter(array_map('intval', $equipmentIds))));
        if ($equipmentIds === []) {
            throw new RuntimeException('Scan at least one item QR code before completing release.', 422);
        }

        $releasedCount = 0;
        $requestedCount = 0;
        $releasedUnits = [];
        $releasedAt = now();
        $cleanPartialReason = trim((string) ($partialReleaseReason ?? ''));

        DB::transaction(function () use ($slipNo, $equipmentIds, $actorId, $ip, $channel, $releasedAt, $cleanPartialReason, &$releasedCount, &$requestedCount, &$releasedUnits) {
            $lines = DB::table('borrowing_records_table as b')
                ->leftJoin('equipment_table as e', 'b.borrowing_equipment_id', '=', 'e.equipment_id')
                ->where('b.borrowing_transaction_no', $slipNo)
                ->where('b.borrowing_status', 'Ready for Pickup')
                ->orderBy('b.borrowing_record_id')
                ->lockForUpdate()
                ->get([
                    'b.borrowing_record_id',
                    'b.borrowing_equipment_id',
                    'b.borrowing_from_room_id',
                    'e.equipment_name',
                    'e.equipment_room_id',
                ]);

            if ($lines->isEmpty()) {
                throw new RuntimeException('No Ready for Pickup borrow slip found for '.$slipNo.'.', 409);
            }

            $requestedCount = $lines->count();
            $oldReservedIds = $lines->pluck('borrowing_equipment_id')->map(fn ($v) => (int) $v)->all();

            $remainingLines = $lines->values()->all();
            $usedIds = [];

            foreach ($equipmentIds as $eid) {
                if (empty($remainingLines)) {
                    break;
                }
                $eq = DB::table('equipment_table')
                    ->where('equipment_id', $eid)
                    ->lockForUpdate()
                    ->first();
                if (! $eq) {
                    throw new RuntimeException("Equipment #{$eid} no longer exists.", 422);
                }
                $inv = (string) ($eq->equipment_inventory_status ?? '');
                if (! in_array($inv, [EquipmentInventoryStatuses::ACTIVE, 'Ready for Pickup'], true)) {
                    throw new RuntimeException(($eq->equipment_name ?? 'Equipment')." cannot be released (status: {$inv}).", 422);
                }

                $conflictRow = DB::table('borrowing_records_table')
                    ->where('borrowing_equipment_id', $eid)
                    ->whereIn('borrowing_status', self::RESERVED_STATUSES)
                    ->when(
                        Schema::hasColumn('borrowing_records_table', 'borrowing_transaction_no'),
                        fn ($q) => $q->where(function ($sub) use ($slipNo) {
                            $sub->whereNull('borrowing_transaction_no')
                                ->orWhere('borrowing_transaction_no', '!=', $slipNo);
                        })
                    )
                    ->lockForUpdate()
                    ->first(['borrowing_transaction_no']);
                if ($conflictRow) {
                    $ref = trim((string) ($conflictRow->borrowing_transaction_no ?? ''));
                    throw new RuntimeException(
                        ($eq->equipment_name ?? 'Equipment')
                        .' is already reserved or out on another borrow'
                        .($ref !== '' ? " ({$ref})" : '').'.',
                        422
                    );
                }

                $this->assertBorrowableCondition($eq);

                // Prefer matching a line with the same (equipment_name, room_id), then same name, then first remaining.
                $eqNameLower = mb_strtolower(trim((string) ($eq->equipment_name ?? '')));
                $eqRoomId = (int) ($eq->equipment_room_id ?? 0);
                $matchedIdx = null;

                foreach ($remainingLines as $idx => $candidate) {
                    $cName = mb_strtolower(trim((string) ($candidate->equipment_name ?? '')));
                    $cRoom = (int) ($candidate->borrowing_from_room_id ?: ($candidate->equipment_room_id ?? 0));
                    if ($cName === $eqNameLower && ($cRoom === 0 || $cRoom === $eqRoomId)) {
                        $matchedIdx = $idx;
                        break;
                    }
                }
                if ($matchedIdx === null) {
                    foreach ($remainingLines as $idx => $candidate) {
                        $cName = mb_strtolower(trim((string) ($candidate->equipment_name ?? '')));
                        if ($cName === $eqNameLower) {
                            $matchedIdx = $idx;
                            break;
                        }
                    }
                }
                if ($matchedIdx === null) {
                    $matchedIdx = array_key_first($remainingLines);
                }

                $line = $remainingLines[$matchedIdx];
                unset($remainingLines[$matchedIdx]);
                $remainingLines = array_values($remainingLines);

                $patch = [
                    'borrowing_equipment_id' => $eid,
                    'borrowing_status' => 'Borrowed',
                ];
                if ($eqRoomId > 0 && Schema::hasColumn('borrowing_records_table', 'borrowing_from_room_id')) {
                    $patch['borrowing_from_room_id'] = $eqRoomId;
                }
                if (Schema::hasColumn('borrowing_records_table', 'borrowing_released_at')) {
                    $patch['borrowing_released_at'] = now();
                }
                if (Schema::hasColumn('borrowing_records_table', 'borrowing_released_by')) {
                    $patch['borrowing_released_by'] = $actorId;
                }

                DB::table('borrowing_records_table')
                    ->where('borrowing_record_id', $line->borrowing_record_id)
                    ->update($patch);

                DB::table('equipment_table')
                    ->where('equipment_id', $eid)
                    ->update(['equipment_inventory_status' => 'Borrowed']);

                $usedIds[] = $eid;
                $releasedUnits[] = [
                    'equipment_id' => $eid,
                    'asset_tag' => trim((string) ($eq->equipment_asset_tag ?? '')),
                    'qr_id' => trim((string) ($eq->equipment_qr_code ?? '')),
                    'name' => trim((string) ($eq->equipment_name ?? 'Equipment')),
                    'serial' => trim((string) ($eq->equipment_serial_number ?? '')),
                ];
                $releasedCount++;
            }

            // Partial release: cancel unfilled lines cleanly.
            if (! empty($remainingLines)) {
                $unfilledIds = array_map(fn ($l) => (int) $l->borrowing_record_id, $remainingLines);
                $cancelPatch = ['borrowing_status' => 'Cancelled'];
                if (Schema::hasColumn('borrowing_records_table', 'borrowing_rejection_reason')) {
                    $cancelPatch['borrowing_rejection_reason'] = $cleanPartialReason !== ''
                        ? $cleanPartialReason
                        : 'Not released (partial release)';
                }
                if (Schema::hasColumn('borrowing_records_table', 'borrowing_decided_at')) {
                    $cancelPatch['borrowing_decided_at'] = now();
                }
                DB::table('borrowing_records_table')
                    ->whereIn('borrowing_record_id', $unfilledIds)
                    ->update($cancelPatch);
            }

            // Return any previously reserved Ready-for-Pickup units that weren't actually released back to Active.
            $unusedReserved = array_values(array_diff($oldReservedIds, $usedIds));
            if (! empty($unusedReserved)) {
                DB::table('equipment_table')
                    ->whereIn('equipment_id', $unusedReserved)
                    ->where('equipment_inventory_status', 'Ready for Pickup')
                    ->update(['equipment_inventory_status' => EquipmentInventoryStatuses::ACTIVE]);
            }

            if (Schema::hasTable('audit_logs_table')) {
                $via = $channel === 'mobile' ? 'mobile QR scan' : 'web QR scan';
                DB::table('audit_logs_table')->insert([
                    'audit_log_user_id' => $actorId,
                    'audit_log_action' => 'Released borrowed equipment (QR)',
                    'audit_log_module' => 'Borrowing',
                    'audit_log_table_name' => 'borrowing_records_table',
                    'audit_log_reference_id' => (int) $lines->first()->borrowing_record_id,
                    'audit_log_description' => "Released {$releasedCount} of {$requestedCount} item(s) for {$slipNo} via {$via}.",
                    'audit_log_ip_address' => (string) ($ip ?? ''),
                    'audit_log_created_at' => now(),
                ]);
            }
        });

        BorrowingDecisionMail::sendReleased($slipNo);

        $releasedByName = null;
        if ($actorId && Schema::hasTable('users_table') && Schema::hasColumn('users_table', 'user_full_name')) {
            $nameVal = DB::table('users_table')->where('user_id', $actorId)->value('user_full_name');
            $releasedByName = filled($nameVal) ? trim((string) $nameVal) : null;
        }

        $msg = $releasedCount < $requestedCount
            ? "Partially released {$releasedCount} of {$requestedCount} items for {$slipNo}."
            : "Released all {$releasedCount} items for {$slipNo}.";

        return [
            'slip_no' => $slipNo,
            'released_count' => $releasedCount,
            'requested_count' => $requestedCount,
            'released_at' => self::formatPublicDateTime($releasedAt),
            'released_by_name' => $releasedByName,
            'released_units' => $releasedUnits,
            'message' => $msg,
        ];
    }

    /**
     * Verify a scanned QR / asset tag belongs to an open borrowed unit on the given slip.
     * Shared by Mobile API and Web Admin.
     *
     * @return array{success:bool,status?:int,message?:string,unit?:array<string,mixed>}
     */
    public function verifyAdminReturnQr(string $slipNo, string $rawQr): array
    {
        $qr = self::normalizeAdminQr($rawQr);
        if ($qr === '') {
            return [
                'success' => false,
                'status' => 422,
                'message' => 'No QR code detected.',
            ];
        }

        $lower = mb_strtolower($qr);
        $row = DB::table('borrowing_records_table as b')
            ->join('equipment_table as e', 'b.borrowing_equipment_id', '=', 'e.equipment_id')
            ->leftJoin('rooms_table as r', 'e.equipment_room_id', '=', 'r.room_id')
            ->where('b.borrowing_transaction_no', trim($slipNo))
            ->whereIn('b.borrowing_status', ['Borrowed', 'Overdue'])
            ->where(function ($q) use ($lower) {
                $q->whereRaw('LOWER(e.equipment_qr_code) = ?', [$lower]);
                if (Schema::hasColumn('equipment_table', 'equipment_asset_tag')) {
                    $q->orWhereRaw('LOWER(e.equipment_asset_tag) = ?', [$lower]);
                }
            })
            ->first([
                'b.borrowing_record_id',
                'e.equipment_id',
                'e.equipment_name',
                'e.equipment_asset_tag',
                'e.equipment_qr_code',
                'e.equipment_serial_number',
                'r.room_name',
            ]);

        if (! $row) {
            return [
                'success' => false,
                'status' => 422,
                'message' => 'This QR code does not belong to an open borrowed unit on '.trim($slipNo).'.',
            ];
        }

        return [
            'success' => true,
            'unit' => [
                'record_id' => (int) $row->borrowing_record_id,
                'equipment_id' => (int) $row->equipment_id,
                'asset_tag' => trim((string) ($row->equipment_asset_tag ?? '')),
                'qr_id' => trim((string) ($row->equipment_qr_code ?? '')),
                'name' => trim((string) ($row->equipment_name ?? 'Equipment')),
                'serial' => trim((string) ($row->equipment_serial_number ?? '')),
                'room' => trim((string) ($row->room_name ?? '')),
            ],
        ];
    }

    /**
     * Automatically log a Pending Maintenance Report when borrowed equipment is returned Damaged
     * (shared by Web returnEquipment and Mobile completeBulkReturn).
     */
    public function autoCreateDamagedBorrowReport(
        int $equipmentId,
        int $roomId,
        object $record,
        string $equipmentName,
        string $borrowerName,
        ?string $actorEmployeeId = null
    ): void {
        if ($equipmentId < 1 || ! Schema::hasTable('reports_table')) {
            return;
        }

        $hasOpen = BorrowReportConflicts::hasOpenReport($equipmentId)
            || DB::table('reports_table')
                ->where('report_equipment_id', $equipmentId)
                ->where('report_current_status', 'For Replacement')
                ->exists();
        if ($hasOpen) {
            return;
        }

        $slipNo = trim((string) ($record->borrowing_transaction_no ?? ('BRW-'.$record->borrowing_record_id)));
        $desc = 'Returned damaged from borrow slip '.$slipNo.' (borrower: '.$borrowerName.'). Assess for repair or replacement.';

        $payload = [
            'report_equipment_id' => $equipmentId,
            'report_room_id' => $roomId > 0 ? $roomId : null,
            'report_suggested_issue' => 'Damaged on borrow return',
            'report_problem_description' => $desc,
            'report_urgency_level' => 'Urgent',
            'report_current_status' => 'Pending',
            'report_is_archived' => false,
            'report_submitted_at' => now(),
        ];
        if (Schema::hasColumn('reports_table', 'report_reporter_employee_id')) {
            $payload['report_reporter_employee_id'] = (string) ($record->borrowing_borrower_employee_id ?? $actorEmployeeId ?? Auth::user()?->user_employee_id ?? 'ADMIN');
        }
        $payload = collect($payload)
            ->filter(fn ($v, $k) => Schema::hasColumn('reports_table', (string) $k))
            ->all();

        $reportId = (int) DB::table('reports_table')->insertGetId($payload);
        if ($reportId > 0) {
            ReportItems::createForReport($reportId, [[
                'equipment_id' => $equipmentId,
                'room_id' => $roomId > 0 ? $roomId : null,
                'suggested_issue' => 'Damaged on borrow return',
                'problem_description' => $desc,
            ]]);

            WorkflowNotifier::toRole(
                WorkflowNotifier::ROLE_MAINTENANCE,
                'Damaged Borrow Return',
                $equipmentName.' ('.$slipNo.') was returned damaged by '.$borrowerName.' and queued for inspection.',
                'damaged_borrow_return',
                'REPORT',
                $reportId,
                '/maintenance/reports/all'
            );
        }
    }
}
