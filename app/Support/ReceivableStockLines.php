<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Completed receiving-report lines that guide / feed maintenance inventory stocking.
 */
class ReceivableStockLines
{
    /**
     * Lines still needing stock (received qty greater than already-stocked qty).
     *
     * @return Collection<int, object>
     */
    public static function pending(): Collection
    {
        return self::guideLines()
            ->filter(fn ($line) => (int) ($line->remaining_qty ?? 0) > 0)
            ->values();
    }

    /**
     * All completed/accepted RR lines with PO context — used as the Add-to-stock guide list.
     *
     * @return Collection<int, object>
     */
    public static function guideLines(): Collection
    {
        $rows = self::baseRows();
        if ($rows->isEmpty()) {
            return collect();
        }

        $stockedByItem = self::stockedQuantities(
            $rows->pluck('receiving_report_item_id')->map(fn ($id) => (int) $id)->all()
        );

        $lines = self::hydrate($rows)->map(function ($line) use ($stockedByItem) {
            $itemId = (int) $line->receiving_report_item_id;
            $received = (int) ($line->quantity ?? 0);
            $stocked = (int) ($stockedByItem[$itemId] ?? 0);
            $remaining = max(0, $received - $stocked);

            $line->received_qty = $received;
            $line->stocked_qty = $stocked;
            $line->remaining_qty = $remaining;
            $line->is_selectable = $remaining > 0;
            $line->status_label = $remaining <= 0
                ? 'In inventory'
                : ($stocked > 0 ? 'Partial · '.$remaining.' left' : 'Ready to add');

            $labelParts = array_filter([
                $line->rr_number,
                $line->po_number ? 'PO '.$line->po_number : null,
                $line->article,
                'Recv '.$received,
                $remaining > 0 ? ('Left '.$remaining) : 'Done',
            ]);
            $line->label = implode(' · ', $labelParts);

            // Prefill form qty with remaining when this line can still be stocked.
            $line->quantity = $remaining > 0 ? $remaining : $received;

            return $line;
        })->values();

        return self::attachRisBrands(self::flagReplacements($lines));
    }

    /**
     * Copy the brand recorded on the RIS that this delivery came from.
     *
     * @param  Collection<int, object>  $lines
     * @return Collection<int, object>
     */
    private static function attachRisBrands(Collection $lines): Collection
    {
        $lines->each(function ($line) {
            $rrBrand = trim((string) ($line->rr_brand ?? ''));
            $line->brand = $rrBrand !== '' ? $rrBrand : null;
            $line->brand_presets = $rrBrand !== ''
                ? [['name' => $rrBrand, 'quantity' => max(1, (int) ($line->quantity ?? 1))]]
                : [];
        });

        if (
            $lines->isEmpty()
            || ! Schema::hasTable('requisition_issue_slip_items_table')
            || ! Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_brand_id')
            || ! Schema::hasTable('brands_table')
        ) {
            return $lines;
        }

        $risIdByAtp = [];
        $atpIds = $lines->pluck('authority_purchase_id')->map(fn ($id) => (int) $id)->filter()->unique()->values();
        if (
            $atpIds->isNotEmpty()
            && Schema::hasTable('authority_to_purchase_table')
            && Schema::hasColumn('authority_to_purchase_table', 'authority_purchase_ris_id')
        ) {
            $risIdByAtp = DB::table('authority_to_purchase_table')
                ->whereIn('authority_purchase_id', $atpIds->all())
                ->pluck('authority_purchase_ris_id', 'authority_purchase_id')
                ->all();
        }

        $risIds = collect($risIdByAtp)
            ->map(fn ($id) => (int) $id)
            ->merge($lines->pluck('ris_id')->map(fn ($id) => (int) $id))
            ->filter()
            ->unique()
            ->values();
        if ($risIds->isEmpty()) {
            return $lines;
        }

        $select = [
            'i.ris_id',
            'i.ris_item_name_description',
            'i.ris_item_brand_id',
            'b.brand_name',
            'i.ris_quantity_requested',
        ];
        $hasSplits = Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_brand_ids')
            && Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_brand_quantities');
        if ($hasSplits) {
            $select[] = 'i.ris_item_brand_ids';
            $select[] = 'i.ris_item_brand_quantities';
        }
        if (Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_supplier_id')) {
            $select[] = 'i.ris_item_supplier_id';
        }

        $items = DB::table('requisition_issue_slip_items_table as i')
            ->leftJoin('brands_table as b', 'b.brand_id', '=', 'i.ris_item_brand_id')
            ->whereIn('i.ris_id', $risIds->all())
            ->get($select);

        $brandNames = DB::table('brands_table')
            ->pluck('brand_name', 'brand_id')
            ->mapWithKeys(fn ($name, $id) => [(int) $id => $name]);
        $byRis = $items->groupBy(fn ($item) => (int) $item->ris_id);

        return $lines->map(function ($line) use ($risIdByAtp, $byRis, $brandNames, $hasSplits) {
            $risId = (int) ($line->ris_id ?? 0);
            if ($risId <= 0) {
                $risId = (int) ($risIdByAtp[(int) ($line->authority_purchase_id ?? 0)] ?? 0);
            }
            if ($risId <= 0) {
                return $line;
            }

            $needle = self::normalizeLabel($line->article ?? '');
            $candidates = ($byRis->get($risId) ?? collect())
                ->filter(fn ($item) => self::normalizeLabel($item->ris_item_name_description ?? '') === $needle)
                ->values();

            if ($candidates->count() > 1 && ! empty($line->supplier_id) && isset($candidates->first()->ris_item_supplier_id)) {
                $bySupplier = $candidates->filter(
                    fn ($item) => (int) ($item->ris_item_supplier_id ?? 0) === (int) $line->supplier_id
                )->values();
                if ($bySupplier->isNotEmpty()) {
                    $candidates = $bySupplier;
                }
            }

            $item = self::chooseRisItem($candidates, $line);
            if (! $item) {
                return $line;
            }

            $presets = self::brandPresetsForItem($item, $brandNames, $hasSplits);
            if ($presets !== []) {
                $rrBrand = trim((string) ($line->rr_brand ?? ''));
                if ($rrBrand !== '' && count($presets) === 1) {
                    $line->brand = $rrBrand;
                    $line->brand_presets = [['name' => $rrBrand, 'quantity' => max(1, (int) ($line->quantity ?? 1))]];
                } else {
                    $line->brand_presets = $presets;
                    $line->brand = $presets[0]['name'] ?? ($rrBrand !== '' ? $rrBrand : null);
                }
            }

            return $line;
        })->values();
    }

    /**
     * @param  Collection<int, object>  $candidates
     */
    private static function chooseRisItem(Collection $candidates, object $line): ?object
    {
        if ($candidates->isEmpty()) {
            return null;
        }
        if ($candidates->count() === 1) {
            return $candidates->first();
        }

        $target = (int) ($line->ordered_qty ?? $line->received_qty ?? $line->quantity ?? 0);
        $exact = $candidates->filter(fn ($item) => (int) ($item->ris_quantity_requested ?? 0) === $target)->values();
        if ($exact->count() === 1) {
            return $exact->first();
        }

        return $candidates
            ->sortBy(fn ($item) => abs((int) ($item->ris_quantity_requested ?? 0) - $target))
            ->first();
    }

    /**
     * @param  Collection<int|string, mixed>  $brandNames
     * @return list<array{name: string, quantity: int}>
     */
    private static function brandPresetsForItem(object $item, Collection $brandNames, bool $hasSplits): array
    {
        $presets = [];
        if ($hasSplits) {
            $ids = json_decode((string) ($item->ris_item_brand_ids ?? ''), true);
            $quantities = json_decode((string) ($item->ris_item_brand_quantities ?? ''), true);
            if (is_array($ids)) {
                foreach ($ids as $id) {
                    $name = trim((string) ($brandNames[(int) $id] ?? ''));
                    if ($name === '') {
                        continue;
                    }
                    $quantity = is_array($quantities) ? (int) ($quantities[(string) $id] ?? $quantities[(int) $id] ?? 0) : 0;
                    $presets[] = ['name' => $name, 'quantity' => max(1, $quantity)];
                }
            }
        }

        if ($presets === []) {
            $name = trim((string) ($item->brand_name ?? ''));
            if ($name === '' && ! empty($item->ris_item_brand_id)) {
                $name = trim((string) ($brandNames[(int) $item->ris_item_brand_id] ?? ''));
            }
            if ($name !== '') {
                $presets[] = [
                    'name' => $name,
                    'quantity' => max(1, (int) ($item->ris_quantity_requested ?? 1)),
                ];
            }
        }

        return $presets;
    }

    private static function normalizeLabel(mixed $value): string
    {
        $label = trim((string) $value);
        $label = preg_replace('/\s+/u', ' ', $label) ?? $label;

        return mb_strtolower($label);
    }

    /** Pending RR lines that replace For Replacement / back-order equipment. */
    public static function pendingReplacementCount(): int
    {
        return self::pending()->filter(fn ($line) => ! empty($line->is_replacement))->count();
    }

    public static function findPendingItem(int $itemId): ?object
    {
        return self::pending()->firstWhere('receiving_report_item_id', $itemId);
    }

    /**
     * @return Collection<int, object>
     */
    private static function baseRows(): Collection
    {
        if (
            ! Schema::hasTable('receiving_reports_table')
            || ! Schema::hasTable('receiving_report_items_table')
        ) {
            return collect();
        }

        $query = DB::table('receiving_report_items_table as ri')
            ->join('receiving_reports_table as rr', 'rr.receiving_report_id', '=', 'ri.receiving_report_id')
            ->where('ri.receiving_report_item_quantity', '>', 0);

        // Rows count as received once second count verified them, even while replacements are still pending.
        if (Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_verified')) {
            $query->where('ri.receiving_report_item_verified', 1)
                ->where('rr.receiving_report_status', '!=', 'Returned');
        } else {
            $query->whereIn('rr.receiving_report_status', ['Completed', 'Accepted']);
        }

        if (Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_condition')) {
            $query->where(function ($q) {
                $q->whereNull('ri.receiving_report_item_condition')
                    ->orWhereNotIn('ri.receiving_report_item_condition', ['bad_order', 'bad']);
            });
        }
        if (Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_damaged_qty')) {
            $query->whereRaw('ri.receiving_report_item_quantity > COALESCE(ri.receiving_report_item_damaged_qty, 0)');
        }

        $select = [
            'ri.receiving_report_item_id',
            'ri.receiving_report_id',
            'ri.receiving_report_item_article',
            'ri.receiving_report_item_quantity',
            'ri.receiving_report_item_unit',
        ];

        foreach ([
            'receiving_report_items_table' => [
                'receiving_report_item_ordered_qty' => 'ri.receiving_report_item_ordered_qty',
                'receiving_report_item_damaged_qty' => 'ri.receiving_report_item_damaged_qty',
                'receiving_report_item_serial_number' => 'ri.receiving_report_item_serial_number',
                'receiving_report_item_brand' => 'ri.receiving_report_item_brand',
                'receiving_report_item_unit_price' => 'ri.receiving_report_item_unit_price',
                'receiving_report_item_units_per_pack' => 'ri.receiving_report_item_units_per_pack',
                'receiving_report_item_amount' => 'ri.receiving_report_item_amount',
                'receiving_report_item_condition' => 'ri.receiving_report_item_condition',
                'receiving_report_item_supplier_id' => 'ri.receiving_report_item_supplier_id',
                'receiving_report_item_supplier_name' => 'ri.receiving_report_item_supplier_name',
                'receiving_report_item_equipment_id' => 'ri.receiving_report_item_equipment_id',
                'receiving_report_item_back_order_id' => 'ri.receiving_report_item_back_order_id',
            ],
            'receiving_reports_table' => [
                'receiving_report_form_number' => 'rr.receiving_report_form_number',
                'receiving_report_status' => 'rr.receiving_report_status',
                'receiving_report_date' => 'rr.receiving_report_date',
                'receiving_report_delivery_date' => 'rr.receiving_report_delivery_date',
                'receiving_report_invoice_no' => 'rr.receiving_report_invoice_no',
                'receiving_report_dr_no' => 'rr.receiving_report_dr_no',
                'receiving_report_supplier_id' => 'rr.receiving_report_supplier_id',
                'receiving_report_atp_id' => 'rr.receiving_report_atp_id',
                'receiving_report_request_check_id' => 'rr.receiving_report_request_check_id',
                'receiving_report_procurement_request_id' => 'rr.receiving_report_procurement_request_id',
                'receiving_report_ris_id' => 'rr.receiving_report_ris_id',
            ],
        ] as $table => $columns) {
            foreach ($columns as $column => $aliased) {
                if (Schema::hasColumn($table, $column)) {
                    $select[] = $aliased;
                }
            }
        }

        return $query
            ->orderByDesc('rr.receiving_report_id')
            ->orderBy('ri.receiving_report_item_id')
            ->get($select);
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return Collection<int, object>
     */
    private static function hydrate(Collection $rows): Collection
    {
        $supplierIds = $rows->map(function ($row) {
            return (int) ($row->receiving_report_item_supplier_id
                ?? $row->receiving_report_supplier_id
                ?? 0);
        })->filter()->unique()->values();

        $suppliers = collect();
        if ($supplierIds->isNotEmpty() && Schema::hasTable('suppliers_table')) {
            $query = DB::table('suppliers_table as s')->whereIn('s.supplier_id', $supplierIds->all());

            if (Schema::hasTable('physical_suppliers_table')) {
                $query->leftJoin('physical_suppliers_table as ps', 'ps.supplier_id', '=', 's.supplier_id');
            }
            if (Schema::hasTable('online_suppliers_table')) {
                $query->leftJoin('online_suppliers_table as os', 'os.supplier_id', '=', 's.supplier_id');
            }

            $nameExpr = "COALESCE("
                .(Schema::hasTable('physical_suppliers_table') ? 'ps.company_name, ' : '')
                .(Schema::hasTable('online_suppliers_table') ? 'os.shop_name, ' : '')
                ."'Unnamed supplier')";

            $suppliers = $query
                ->get([
                    's.supplier_id',
                    DB::raw($nameExpr.' as supplier_name'),
                ])
                ->keyBy('supplier_id');
        }

        $atpIds = $rows->map(fn ($row) => (int) ($row->receiving_report_atp_id ?? 0))
            ->filter()
            ->unique()
            ->values();

        $rfcIds = $rows->map(fn ($row) => (int) ($row->receiving_report_request_check_id ?? 0))
            ->filter()
            ->unique()
            ->values();

        $rfcToAtp = collect();
        if (
            $rfcIds->isNotEmpty()
            && Schema::hasTable('request_check_table')
            && Schema::hasColumn('request_check_table', 'request_check_authority_purchase_id')
        ) {
            $rfcToAtp = DB::table('request_check_table')
                ->whereIn('request_check_id', $rfcIds->all())
                ->pluck('request_check_authority_purchase_id', 'request_check_id');
        }

        foreach ($rows as $row) {
            if (empty($row->receiving_report_atp_id) && ! empty($row->receiving_report_request_check_id)) {
                $resolved = (int) ($rfcToAtp[(int) $row->receiving_report_request_check_id] ?? 0);
                if ($resolved > 0) {
                    $row->receiving_report_atp_id = $resolved;
                    $atpIds->push($resolved);
                }
            }
        }
        $atpIds = $atpIds->filter()->unique()->values();

        $atpMeta = collect();
        if ($atpIds->isNotEmpty() && Schema::hasTable('authority_to_purchase_table')) {
            $atpCols = ['authority_purchase_id', 'authority_purchase_date'];
            if (Schema::hasColumn('authority_to_purchase_table', 'authority_purchase_form_number')) {
                $atpCols[] = 'authority_purchase_form_number';
            }
            if (Schema::hasColumn('authority_to_purchase_table', 'authority_purchase_supplier_id')) {
                $atpCols[] = 'authority_purchase_supplier_id';
            }
            $atpMeta = DB::table('authority_to_purchase_table')
                ->whereIn('authority_purchase_id', $atpIds->all())
                ->get($atpCols)
                ->keyBy('authority_purchase_id');
        }

        $poByAtp = collect();
        if (
            $atpIds->isNotEmpty()
            && Schema::hasTable('purchase_order_atps_table')
            && Schema::hasTable('purchase_orders_table')
        ) {
            $poByAtp = DB::table('purchase_order_atps_table as poa')
                ->join('purchase_orders_table as po', 'po.purchase_order_id', '=', 'poa.purchase_order_id')
                ->whereIn('poa.authority_purchase_id', $atpIds->all())
                ->where('po.purchase_order_status', '!=', PurchaseOrderBasket::STATUS_CANCELLED)
                ->get([
                    'poa.authority_purchase_id',
                    'po.purchase_order_id',
                    'po.purchase_order_number',
                ])
                ->keyBy('authority_purchase_id');
        }

        $boStatsByRr = [];
        $rrIds = $rows->pluck('receiving_report_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        if ($rrIds !== [] && BackOrders::supported() && Schema::hasTable('back_orders_table')) {
            $boRows = DB::table('back_orders_table')
                ->whereIn('back_order_receiving_report_id', $rrIds)
                ->get(['back_order_receiving_report_id', 'back_order_status']);
            foreach ($boRows as $bo) {
                $rid = (int) $bo->back_order_receiving_report_id;
                if (! isset($boStatsByRr[$rid])) {
                    $boStatsByRr[$rid] = ['open' => 0, 'resolved' => 0];
                }
                $st = strtolower(trim((string) ($bo->back_order_status ?? '')));
                if (in_array($st, ['resolved', 'completed', 'closed', 'replaced', 'fulfilled', 'fulfilled_replacement', 'refunded_closed'], true)) {
                    $boStatsByRr[$rid]['resolved']++;
                } elseif (! in_array($st, ['cancelled', 'rejected'], true)) {
                    $boStatsByRr[$rid]['open']++;
                }
            }
        }

        return $rows->map(function ($row) use ($suppliers, $atpMeta, $poByAtp, $boStatsByRr) {
            $atpId = (int) ($row->receiving_report_atp_id ?? 0);
            $atp = $atpId > 0 ? $atpMeta->get($atpId) : null;
            $po = $atpId > 0 ? $poByAtp->get($atpId) : null;

            $supplierId = (int) ($row->receiving_report_item_supplier_id
                ?? $row->receiving_report_supplier_id
                ?? ($atp->authority_purchase_supplier_id ?? 0)
                ?? 0);
            $supplierName = trim((string) ($row->receiving_report_item_supplier_name ?? ''));
            if ($supplierName === '' && $supplierId > 0) {
                $supplierName = (string) ($suppliers->get($supplierId)->supplier_name ?? '');
            }

            $packSize = UomPack::extractPackSize(
                $row->receiving_report_item_unit ?? null,
                isset($row->receiving_report_item_units_per_pack) ? (float) $row->receiving_report_item_units_per_pack : null
            );
            $rawGoodQty = max(0, (int) ($row->receiving_report_item_quantity ?? 0) - (int) ($row->receiving_report_item_damaged_qty ?? 0));
            $qty = $rawGoodQty * $packSize;
            $ordered = isset($row->receiving_report_item_ordered_qty) && $row->receiving_report_item_ordered_qty !== null
                ? ((int) $row->receiving_report_item_ordered_qty * $packSize)
                : null;
            $unitPrice = isset($row->receiving_report_item_unit_price) && $row->receiving_report_item_unit_price !== null
                ? (float) $row->receiving_report_item_unit_price
                : null;
            $amount = isset($row->receiving_report_item_amount) && $row->receiving_report_item_amount !== null
                ? (float) $row->receiving_report_item_amount
                : null;
            $unitCost = $unitPrice !== null && $packSize > 1
                ? round($unitPrice / $packSize, 2)
                : $unitPrice;
            if ($unitCost === null && $amount !== null && $qty > 0) {
                $unitCost = round($amount / $qty, 2);
            }

            $purchaseDate = $row->receiving_report_date
                ?? $row->receiving_report_delivery_date
                ?? ($atp->authority_purchase_date ?? null);

            $rrBrand = trim((string) ($row->receiving_report_item_brand ?? ''));
            $article = EquipmentBrands::stripTrailingBrand(
                trim((string) ($row->receiving_report_item_article ?? 'Received item')),
                $rrBrand
            );
            $serialRaw = trim((string) ($row->receiving_report_item_serial_number ?? ''));
            $serialList = $serialRaw !== ''
                ? array_values(array_filter(array_map('trim', preg_split('/[\r\n,;]+/', $serialRaw) ?: []), fn ($s) => $s !== ''))
                : [];
            $rrNumber = trim((string) ($row->receiving_report_form_number ?? ''));
            if ($rrNumber === '') {
                $rrNumber = 'RR #'.$row->receiving_report_id;
            }
            $poNumber = trim((string) ($po->purchase_order_number ?? ''));
            $atpNumber = trim((string) ($atp->authority_purchase_form_number ?? ''));
            $invoiceNo = trim((string) ($row->receiving_report_invoice_no ?? ''));
            $drNo = trim((string) ($row->receiving_report_dr_no ?? ''));
            $rrDate = $row->receiving_report_date ?? $row->receiving_report_delivery_date ?? null;

            $rrIdInt = (int) $row->receiving_report_id;
            $boStat = $boStatsByRr[$rrIdInt] ?? ['open' => 0, 'resolved' => 0];
            $rawRrStatus = trim((string) ($row->receiving_report_status ?? ''));
            if ($boStat['open'] > 0 || strcasecmp($rawRrStatus, 'Incomplete') === 0) {
                $rrDeliveryStatus = 'partial';
                $rrDeliveryLabel = 'Partial Receive';
                $rrDeliveryNote = $boStat['open'] > 0
                    ? ($boStat['open'].' back order'.($boStat['open'] === 1 ? '' : 's').' pending')
                    : 'Partial delivery received';
            } elseif ($boStat['resolved'] > 0) {
                $rrDeliveryStatus = 'completed_from_bo';
                $rrDeliveryLabel = 'Completed';
                $rrDeliveryNote = 'Completed from Back Order';
            } else {
                $rrDeliveryStatus = 'completed';
                $rrDeliveryLabel = 'Completed';
                $rrDeliveryNote = '';
            }

            return (object) [
                'receiving_report_item_id' => (int) $row->receiving_report_item_id,
                'receiving_report_id' => $rrIdInt,
                'rr_number' => $rrNumber,
                'rr_delivery_status' => $rrDeliveryStatus,
                'rr_delivery_label' => $rrDeliveryLabel,
                'rr_delivery_note' => $rrDeliveryNote,
                'po_number' => $poNumber !== '' ? $poNumber : null,
                'purchase_order_id' => $po ? (int) $po->purchase_order_id : null,
                'atp_number' => $atpNumber !== '' ? $atpNumber : null,
                'authority_purchase_id' => $atpId > 0 ? $atpId : null,
                'article' => $article,
                'rr_brand' => $rrBrand !== '' ? $rrBrand : null,
                'serial_number' => $serialRaw !== '' ? $serialRaw : null,
                'serial_numbers' => $serialList,
                'quantity' => $qty,
                'pack_size' => $packSize,
                'packed_qty' => $rawGoodQty,
                'ordered_qty' => $ordered,
                'unit' => $row->receiving_report_item_unit ?? null,
                'unit_cost' => $unitCost,
                'amount' => $amount,
                'condition' => $row->receiving_report_item_condition ?? null,
                'supplier_id' => $supplierId > 0 ? $supplierId : null,
                'supplier_name' => $supplierName !== '' ? $supplierName : null,
                'purchase_date' => $purchaseDate ? (string) $purchaseDate : null,
                'rr_date' => $rrDate ? (string) $rrDate : null,
                'invoice_no' => $invoiceNo !== '' ? $invoiceNo : null,
                'dr_no' => $drNo !== '' ? $drNo : null,
                'back_order_id' => isset($row->receiving_report_item_back_order_id)
                    ? ((int) $row->receiving_report_item_back_order_id ?: null)
                    : null,
                'procurement_request_id' => isset($row->receiving_report_procurement_request_id)
                    ? ((int) $row->receiving_report_procurement_request_id ?: null)
                    : null,
                'ris_id' => isset($row->receiving_report_ris_id)
                    ? ((int) $row->receiving_report_ris_id ?: null)
                    : null,
                'label' => '',
                'is_replacement' => false,
                'is_back_order_replacement' => false,
                'replaces_label' => null,
            ];
        })->values();
    }

    /**
     * Mark lines bought for a replacement request or added as a back-order replacement row.
     *
     * @param  Collection<int, object>  $lines
     * @return Collection<int, object>
     */
    private static function flagReplacements(Collection $lines): Collection
    {
        if ($lines->isEmpty()) {
            return $lines;
        }

        $requestIdByRr = [];
        $labelByRequest = [];

        foreach ($lines->groupBy(fn ($line) => (int) $line->receiving_report_id) as $rrId => $rrLines) {
            $sample = $rrLines->first();
            $rrStub = (object) [
                'receiving_report_id' => (int) $rrId,
                'receiving_report_procurement_request_id' => $sample->procurement_request_id ?? null,
                'receiving_report_ris_id' => $sample->ris_id ?? null,
                'receiving_report_atp_id' => $sample->authority_purchase_id ?? null,
            ];
            $requestId = ReplacementDeliveries::requestIdForRr($rrStub);
            $requestIdByRr[(int) $rrId] = $requestId;
            if ($requestId > 0 && ! isset($labelByRequest[$requestId])) {
                $labelByRequest[$requestId] = ReplacementDeliveries::replacesLabelForRequest($requestId);
            }
        }

        $flagged = $lines->map(function ($line) use ($requestIdByRr, $labelByRequest) {
            $rrId = (int) $line->receiving_report_id;
            $boId = (int) ($line->back_order_id ?? 0);
            $requestId = (int) ($requestIdByRr[$rrId] ?? 0);
            $isBackOrderReplacement = $boId > 0;
            $isReplacement = $isBackOrderReplacement || $requestId > 0;

            $line->is_replacement = $isReplacement;
            $line->is_back_order_replacement = $isBackOrderReplacement;
            $line->replacement_request_id = $requestId > 0 ? $requestId : null;
            $line->replaces_label = $isReplacement
                ? ($labelByRequest[$requestId] ?? ($isBackOrderReplacement ? 'Back order replacement' : null))
                : null;
            $line->replaces_equipment_id = null;

            return $line;
        })->values();

        $equipmentIdByRr = [];
        foreach ($flagged->filter(fn ($line) => ! empty($line->is_replacement))->pluck('receiving_report_id')->unique() as $rrId) {
            $equipmentIdByRr[(int) $rrId] = ReplacementDeliveries::replacedEquipmentIdForRr((int) $rrId);
        }

        return $flagged->map(function ($line) use ($equipmentIdByRr) {
            if (! empty($line->is_replacement)) {
                $eqId = (int) ($equipmentIdByRr[(int) $line->receiving_report_id] ?? 0);
                $line->replaces_equipment_id = $eqId > 0 ? $eqId : null;
            }

            return $line;
        })->values();
    }

    /** Pending replacement-linked RR lines ready for Stock & Link. */
    public static function pendingReplacements(): Collection
    {
        return self::pending()
            ->filter(fn ($line) => ! empty($line->is_replacement))
            ->values();
    }

    /**
     * Stocked quantity per RR line (equipment reverse FK and legacy RR→equipment FK).
     *
     * @param  array<int, int>  $itemIds
     * @return array<int, int>
     */
    public static function stockedQuantities(array $itemIds): array
    {
        $itemIds = array_values(array_unique(array_filter(array_map('intval', $itemIds))));
        $totals = array_fill_keys($itemIds, 0);
        if ($itemIds === [] || ! Schema::hasTable('equipment_table')) {
            return $totals;
        }

        if (EquipmentStockLedger::enabled()) {
            return self::stockedQuantitiesFromLedger($itemIds, $totals);
        }

        $seenEquipment = [];

        if (Schema::hasColumn('equipment_table', 'equipment_receiving_report_item_id')) {
            $rows = DB::table('equipment_table')
                ->whereIn('equipment_receiving_report_item_id', $itemIds)
                ->get(['equipment_id', 'equipment_quantity', 'equipment_receiving_report_item_id']);
            foreach ($rows as $row) {
                $eqId = (int) $row->equipment_id;
                $itemId = (int) $row->equipment_receiving_report_item_id;
                if (! isset($totals[$itemId]) || isset($seenEquipment[$eqId])) {
                    continue;
                }
                $seenEquipment[$eqId] = true;
                $totals[$itemId] += max(1, (int) ($row->equipment_quantity ?? 1));
            }
        }

        if (Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_equipment_id')) {
            $links = DB::table('receiving_report_items_table as ri')
                ->join('equipment_table as e', 'e.equipment_id', '=', 'ri.receiving_report_item_equipment_id')
                ->whereIn('ri.receiving_report_item_id', $itemIds)
                ->whereNotNull('ri.receiving_report_item_equipment_id')
                ->where('ri.receiving_report_item_equipment_id', '>', 0)
                ->get([
                    'ri.receiving_report_item_id',
                    'e.equipment_id',
                    'e.equipment_quantity',
                ]);
            foreach ($links as $row) {
                $eqId = (int) $row->equipment_id;
                $itemId = (int) $row->receiving_report_item_id;
                if (! isset($totals[$itemId]) || isset($seenEquipment[$eqId])) {
                    continue;
                }
                $seenEquipment[$eqId] = true;
                $totals[$itemId] += max(1, (int) ($row->equipment_quantity ?? 1));
            }
        }

        return $totals;
    }

    /**
     * Receipts name the RR line. Older rows only have an opening balance, so that
     * balance counts once for the line stored on the equipment row.
     *
     * @param  list<int>  $itemIds
     * @param  array<int, int>  $totals
     * @return array<int, int>
     */
    private static function stockedQuantitiesFromLedger(array $itemIds, array $totals): array
    {
        $receipts = DB::table('equipment_stock_movements')
            ->where('movement_type', EquipmentStockLedger::RECEIPT)
            ->where('reference_type', 'receiving_report_item')
            ->whereIn('reference_id', $itemIds)
            ->groupBy('reference_id')
            ->selectRaw('reference_id, SUM(quantity_delta) as qty')
            ->get();

        foreach ($receipts as $row) {
            $itemId = (int) $row->reference_id;
            if (isset($totals[$itemId])) {
                $totals[$itemId] += (int) $row->qty;
            }
        }

        $receiptEquipment = DB::table('equipment_stock_movements')
            ->where('movement_type', EquipmentStockLedger::RECEIPT)
            ->where('reference_type', 'receiving_report_item')
            ->whereIn('reference_id', $itemIds)
            ->pluck('equipment_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->all();

        if (! Schema::hasColumn('equipment_table', 'equipment_receiving_report_item_id')) {
            return $totals;
        }

        $legacy = DB::table('equipment_table')
            ->whereIn('equipment_receiving_report_item_id', $itemIds)
            ->get(['equipment_id', 'equipment_quantity', 'equipment_receiving_report_item_id']);

        foreach ($legacy as $row) {
            $equipmentId = (int) $row->equipment_id;
            if (in_array($equipmentId, $receiptEquipment, true)) {
                continue;
            }
            $itemId = (int) $row->equipment_receiving_report_item_id;
            if (! isset($totals[$itemId])) {
                continue;
            }
            $opening = (int) DB::table('equipment_stock_movements')
                ->where('equipment_id', $equipmentId)
                ->where('movement_type', EquipmentStockLedger::OPENING_BALANCE)
                ->sum('quantity_delta');
            $totals[$itemId] += $opening > 0 ? $opening : max(1, (int) ($row->equipment_quantity ?? 1));
        }

        return $totals;
    }
}
