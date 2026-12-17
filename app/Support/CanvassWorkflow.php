<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class CanvassWorkflow
{
    public const STATUS_DRAFT = 'Draft';
    public const STATUS_AWAITING = 'Awaiting for review';
    public const STATUS_REVIEWING = 'Reviewing - Awaiting for approval';
    public const STATUS_REVIEWED_AWAITING = 'Reviewed - Awaiting for Approval';
    public const STATUS_FORWARDED_PRESIDENT = 'Forwarded to President';
    public const STATUS_RETURNED = 'Returned';
    public const STATUS_REJECTED = 'Rejected';
    public const STATUS_APPROVED_SCHOOL_ADMIN = 'Approved - by School Administrator';
    public const STATUS_APPROVED_PRESIDENT = 'Approved - by the President';
    public const STATUS_APPROVED = 'Approved';
    public const STATUS_CONVERTED = 'Converted to RIS';

    public const ITEM_PENDING = 'Pending';
    public const ITEM_APPROVED = 'Approved';
    public const ITEM_RETURNED = 'Returned';
    public const ITEM_REJECTED = 'Rejected';

    public const MIN_SUPPLIERS_PER_ITEM = 2;
    public const MAX_SUPPLIERS_PER_ITEM = 3;
    public const MAX_OFFERS_PER_SUPPLIER = 5;
    public const MAX_ITEMS = 30;
    public const MAX_ATTACHMENTS = 50;
    public const MAX_ATTACHMENT_KB = 5120; // 5 MB per file
    public const MAX_ATTACHMENTS_TOTAL_BYTES = 52428800; // 50 MB total

    public static function tablesExist(): bool
    {
        return Schema::hasTable('canvass_table')
            && Schema::hasTable('canvass_items_table')
            && Schema::hasTable('canvass_suppliers_table')
            && Schema::hasTable('canvass_offers_table');
    }

    /**
     * Decode stored JSON review/rejection images into display-ready entries.
     *
     * @return list<array{path: string, name: string, url: string}>
     */
    public static function decodeReviewImages(mixed $raw): array
    {
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
        } elseif (is_array($raw)) {
            $decoded = $raw;
        } else {
            return [];
        }

        if (! is_array($decoded)) {
            return [];
        }

        $out = [];
        foreach ($decoded as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $path = trim((string) ($entry['path'] ?? ''));
            if ($path === '') {
                continue;
            }
            $name = trim((string) ($entry['name'] ?? basename($path)));
            $out[] = [
                'path' => $path,
                'name' => $name !== '' ? $name : 'Attachment',
                'url' => asset('storage/'.ltrim($path, '/')),
            ];
        }

        return $out;
    }

    public static function statuses(): array
    {
        return [
            self::STATUS_DRAFT,
            self::STATUS_AWAITING,
            self::STATUS_REVIEWING,
            self::STATUS_REVIEWED_AWAITING,
            self::STATUS_FORWARDED_PRESIDENT,
            self::STATUS_RETURNED,
            self::STATUS_REJECTED,
            self::STATUS_APPROVED_SCHOOL_ADMIN,
            self::STATUS_APPROVED_PRESIDENT,
            self::STATUS_APPROVED,
            self::STATUS_CONVERTED,
        ];
    }

    public static function completedReviewStatuses(): array
    {
        return [
            self::STATUS_REVIEWED_AWAITING,
            self::STATUS_FORWARDED_PRESIDENT,
            self::STATUS_APPROVED_SCHOOL_ADMIN,
            self::STATUS_APPROVED_PRESIDENT,
            self::STATUS_APPROVED,
            self::STATUS_CONVERTED,
        ];
    }

    public static function resolveDisplayStatus(string $canvassStatus, ?string $linkedRisStatus = null): string
    {
        $risStatus = trim((string) ($linkedRisStatus ?? ''));
        if ($risStatus !== '' && in_array($canvassStatus, array_merge(self::completedReviewStatuses(), [self::STATUS_RETURNED, self::STATUS_REJECTED]), true)) {
            return match ($risStatus) {
                RisWorkflow::ACCEPTED => self::STATUS_REVIEWED_AWAITING,
                RisWorkflow::FORWARDED => self::STATUS_FORWARDED_PRESIDENT,
                RisWorkflow::DIRECTLY_APPROVED => self::STATUS_APPROVED_SCHOOL_ADMIN,
                RisWorkflow::PRESIDENT_APPROVED, RisWorkflow::APPROVED_LEGACY => self::STATUS_APPROVED_PRESIDENT,
                RisWorkflow::RETURNED_BY_PRESIDENT, RisWorkflow::MINOR_REVISION, RisWorkflow::PRESIDENT_REVISION => self::STATUS_RETURNED,
                RisWorkflow::PRESIDENT_REJECTED, RisWorkflow::PRESIDENT_REJECTED_LEGACY, 'Rejected' => self::STATUS_REJECTED,
                default => $canvassStatus,
            };
        }

        return $canvassStatus;
    }

    public static function syncStatusFromRis(int $risId, string $risStatus, ?string $reviewNote = null): void
    {
        if ($risId <= 0 || ! Schema::hasTable('canvass_table')) {
            return;
        }

        $mapped = match (trim($risStatus)) {
            RisWorkflow::ACCEPTED => self::STATUS_REVIEWED_AWAITING,
            RisWorkflow::FORWARDED => self::STATUS_FORWARDED_PRESIDENT,
            RisWorkflow::DIRECTLY_APPROVED => self::STATUS_APPROVED_SCHOOL_ADMIN,
            RisWorkflow::PRESIDENT_APPROVED, RisWorkflow::APPROVED_LEGACY => self::STATUS_APPROVED_PRESIDENT,
            RisWorkflow::RETURNED_BY_PRESIDENT, RisWorkflow::MINOR_REVISION, RisWorkflow::PRESIDENT_REVISION => self::STATUS_RETURNED,
            RisWorkflow::PRESIDENT_REJECTED, RisWorkflow::PRESIDENT_REJECTED_LEGACY, 'Rejected' => self::STATUS_REJECTED,
            default => null,
        };

        if ($mapped === null) {
            return;
        }

        $update = [
            'canvass_status' => $mapped,
            'canvass_updated_at' => now(),
        ];
        if ($reviewNote !== null && trim($reviewNote) !== '' && Schema::hasColumn('canvass_table', 'canvass_review_note')) {
            $update['canvass_review_note'] = trim($reviewNote);
        }

        DB::table('canvass_table')
            ->where('canvass_ris_id', $risId)
            ->update($update);
    }

    public static function pendingReviewStatuses(): array
    {
        return [
            self::STATUS_AWAITING,
            self::STATUS_REVIEWING,
        ];
    }

    /**
     * Editable by Purchaser while Draft, Awaiting for review, or Returned (before an official RIS is created).
     * Locked once School Admin starts reviewing, approves, or converts to RIS.
     */
    public static function canEdit(?object $canvass): bool
    {
        if (! $canvass || (int) ($canvass->canvass_is_archived ?? 0) === 1) {
            return false;
        }

        if (! empty($canvass->canvass_ris_id)) {
            return false;
        }

        return in_array((string) ($canvass->canvass_status ?? ''), [
            self::STATUS_DRAFT,
            self::STATUS_AWAITING,
            self::STATUS_RETURNED,
        ], true);
    }

    public static function canReview(?object $canvass): bool
    {
        if (! $canvass || (int) ($canvass->canvass_is_archived ?? 0) === 1) {
            return false;
        }

        return in_array((string) ($canvass->canvass_status ?? ''), self::pendingReviewStatuses(), true);
    }

    public static function canConvertToRis(?object $canvass): bool
    {
        if (! $canvass || (int) ($canvass->canvass_is_archived ?? 0) === 1) {
            return false;
        }

        return (string) ($canvass->canvass_status ?? '') === self::STATUS_APPROVED
            && empty($canvass->canvass_ris_id);
    }

    public static function displayNumber(?object $canvass): string
    {
        if (! $canvass) {
            return 'Canvass';
        }

        $num = trim((string) ($canvass->canvass_number ?? ''));
        if ($num !== '') {
            return $num;
        }

        return 'Draft Canvass #'.(int) ($canvass->canvass_id ?? 0);
    }

    public static function allocateNumber(): string
    {
        for ($attempt = 0; $attempt < 15; $attempt++) {
            $candidate = 'CVS-'.strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
            $exists = DB::table('canvass_table')->where('canvass_number', $candidate)->exists();
            if (! $exists) {
                return $candidate;
            }
        }

        return 'CVS-'.strtoupper(Str::random(8));
    }

    /**
     * Computes supplier order units across all 4 UOM cases (pcs->pcs, pcs->box, box->box, box->pcs).
     */
    public static function computeOfferUnits(int $requestedQty, float $unitsPerPack, ?string $reqUnit = null, ?string $offerUnit = null): int
    {
        return UomPack::computeOrderUnits($requestedQty, $unitsPerPack, $reqUnit, $offerUnit);
    }

    public static function computeOfferTotal(int $requestedQty, float $unitsPerPack, float $unitPrice, ?string $reqUnit = null, ?string $offerUnit = null): float
    {
        $offerUnits = self::computeOfferUnits($requestedQty, $unitsPerPack, $reqUnit, $offerUnit);

        return round($offerUnits * max(0.0, $unitPrice), 2);
    }

    public static function effectiveUnitCost(float $offerUnitPrice, float $unitsPerPack): float
    {
        $pack = $unitsPerPack > 0 ? $unitsPerPack : 1.0;

        return round(max(0.0, $offerUnitPrice) / $pack, 2);
    }

    /**
     * @return array{label: string, primary: string, secondary: string, class: string, style: string, dot: string}
     */
    public static function statusBadge(string $status, ?string $linkedRisStatus = null): array
    {
        $effective = self::resolveDisplayStatus($status, $linkedRisStatus);

        $badge = match ($effective) {
            self::STATUS_DRAFT => [
                'label' => 'In Preparation - Draft',
                'class' => 'bg-slate-100 text-slate-700 border-slate-200',
                'style' => 'background:#f1f5f9;border-color:#cbd5e1;color:#475569;',
                'dot' => '#64748b',
            ],
            self::STATUS_AWAITING => [
                'label' => 'Pending - For School Admin review',
                'class' => 'bg-amber-50 text-amber-800 border-amber-200',
                'style' => 'background:#fffbeb;border-color:#fde68a;color:#b45309;',
                'dot' => '#d97706',
            ],
            self::STATUS_REVIEWING => [
                'label' => 'Reviewing - Under School Admin review',
                'class' => 'bg-blue-50 text-blue-700 border-blue-200',
                'style' => 'background:#eff6ff;border-color:#bfdbfe;color:#1d4ed8;',
                'dot' => '#2563eb',
            ],
            self::STATUS_REVIEWED_AWAITING => [
                'label' => 'Reviewed - Awaiting approval',
                'class' => 'bg-blue-50 text-blue-700 border-blue-200',
                'style' => 'background:#eff6ff;border-color:#bfdbfe;color:#1d4ed8;',
                'dot' => '#2563eb',
            ],
            self::STATUS_FORWARDED_PRESIDENT => [
                'label' => 'Forwarded - To President for approval',
                'class' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                'style' => 'background:#eef2ff;border-color:#c7d2fe;color:#4338ca;',
                'dot' => '#4f46e5',
            ],
            self::STATUS_RETURNED => [
                'label' => 'Returned - For revision',
                'class' => 'bg-orange-50 text-orange-800 border-orange-200',
                'style' => 'background:#fff7ed;border-color:#fed7aa;color:#c2410c;',
                'dot' => '#ea580c',
            ],
            self::STATUS_REJECTED => [
                'label' => 'Rejected - Declined',
                'class' => 'bg-rose-50 text-rose-700 border-rose-200',
                'style' => 'background:#fef2f2;border-color:#fecaca;color:#dc2626;',
                'dot' => '#dc2626',
            ],
            self::STATUS_APPROVED_SCHOOL_ADMIN => [
                'label' => 'Approved - By School Administrator',
                'class' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                'style' => 'background:#ecfdf5;border-color:#a7f3d0;color:#047857;',
                'dot' => '#059669',
            ],
            self::STATUS_APPROVED_PRESIDENT => [
                'label' => 'Approved - By President',
                'class' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                'style' => 'background:#ecfdf5;border-color:#a7f3d0;color:#047857;',
                'dot' => '#059669',
            ],
            self::STATUS_APPROVED => [
                'label' => 'Approved - Ready for RIS',
                'class' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                'style' => 'background:#ecfdf5;border-color:#a7f3d0;color:#047857;',
                'dot' => '#059669',
            ],
            self::STATUS_CONVERTED => [
                'label' => 'Approved - Converted to RIS',
                'class' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                'style' => 'background:#ecfdf5;border-color:#a7f3d0;color:#047857;',
                'dot' => '#059669',
            ],
            default => [
                'label' => $effective !== '' ? $effective : 'In Preparation - Draft',
                'class' => 'bg-slate-100 text-slate-700 border-slate-200',
                'style' => 'background:#f1f5f9;border-color:#cbd5e1;color:#475569;',
                'dot' => '#64748b',
            ],
        };

        $parts = explode(' - ', $badge['label'], 2);
        $badge['primary'] = trim($parts[0]);
        $badge['secondary'] = isset($parts[1]) ? trim($parts[1]) : '';

        return $badge;
    }

    /**
     * Hydrate a canvass with its items, suppliers, brand offers, insights, and attachments.
     *
     * @return array{
     *   canvass: object,
     *   items: Collection,
     *   attachments: Collection,
     *   lowest_total_sum: float,
     *   approved_total_sum: float
     * }|null
     */
    public static function loadFull(int $canvassId): ?array
    {
        if (! self::tablesExist()) {
            return null;
        }

        $canvass = DB::table('canvass_table as c')
            ->leftJoin('users_table as owner', 'owner.user_id', '=', 'c.canvass_owner_user_id')
            ->leftJoin('users_table as reviewer', 'reviewer.user_id', '=', 'c.canvass_reviewed_by')
            ->leftJoin('requisition_issue_slip_table as ris', 'ris.ris_id', '=', 'c.canvass_ris_id')
            ->where('c.canvass_id', $canvassId)
            ->select([
                'c.*',
                'owner.user_full_name as owner_name',
                'reviewer.user_full_name as reviewer_name',
                'ris.ris_form_number as linked_ris_number',
                'ris.ris_status as linked_ris_status',
            ])
            ->first();

        if (! $canvass) {
            return null;
        }

        $rawItems = DB::table('canvass_items_table as ci')
            ->leftJoin('items_table as it', 'it.item_id', '=', 'ci.item_id')
            ->leftJoin('uom_table as u', 'u.uom_id', '=', 'ci.uom_id')
            ->where('ci.canvass_id', $canvassId)
            ->orderBy('ci.canvass_item_sort_order')
            ->orderBy('ci.canvass_item_id')
            ->select([
                'ci.*',
                'it.item_name as catalog_item_name',
                'u.uom_name',
            ])
            ->get();

        $itemIds = $rawItems->pluck('canvass_item_id')->all();

        $hasCheckNameCol = Schema::hasColumn('suppliers_table', 'supplier_check_name');
        $supNameExpr = $hasCheckNameCol
            ? 'COALESCE(NULLIF(TRIM(s.supplier_check_name), ""), ps.company_name, os.shop_name, CONCAT("Supplier #", cs.supplier_id))'
            : 'COALESCE(ps.company_name, os.shop_name, CONCAT("Supplier #", cs.supplier_id))';

        $rawSuppliers = $itemIds === []
            ? collect()
            : DB::table('canvass_suppliers_table as cs')
                ->leftJoin('suppliers_table as s', 's.supplier_id', '=', 'cs.supplier_id')
                ->leftJoin('physical_suppliers_table as ps', 'ps.supplier_id', '=', 's.supplier_id')
                ->leftJoin('online_suppliers_table as os', 'os.supplier_id', '=', 's.supplier_id')
                ->whereIn('cs.canvass_item_id', $itemIds)
                ->orderBy('cs.canvass_supplier_sort_order')
                ->orderBy('cs.canvass_supplier_id')
                ->select([
                    'cs.*',
                    's.supplier_store_type',
                    's.supplier_is_blacklisted',
                    's.supplier_blacklist_reason',
                    DB::raw($supNameExpr.' as supplier_display_name'),
                    DB::raw('COALESCE(ps.contact_person, os.contact_person) as supplier_contact_person'),
                ])
                ->get();

        // Disambiguate distinct supplier accounts sharing the same company/shop name (e.g. "AP Electronics · Peter Greg" vs "AP Electronics · ALVARO C. VEGA")
        $supplierIdsByBaseName = [];
        foreach ($rawSuppliers as $rs) {
            $baseKey = mb_strtolower(trim((string) ($rs->supplier_display_name ?? '')));
            if ($baseKey !== '') {
                $supplierIdsByBaseName[$baseKey][(int) $rs->supplier_id] = true;
            }
        }
        foreach ($rawSuppliers as $rs) {
            $base = trim((string) ($rs->supplier_display_name ?? ''));
            $baseKey = mb_strtolower($base);
            $contact = trim((string) ($rs->supplier_contact_person ?? ''));
            if (count($supplierIdsByBaseName[$baseKey] ?? []) > 1 && $contact !== '') {
                $rs->supplier_display_name = $base.' · '.$contact;
            }
        }

        $supplierRowIds = $rawSuppliers->pluck('canvass_supplier_id')->all();

        $rawOffers = $supplierRowIds === []
            ? collect()
            : DB::table('canvass_offers_table as co')
                ->leftJoin('brands_table as b', 'b.brand_id', '=', 'co.brand_id')
                ->leftJoin('uom_table as ou', 'ou.uom_id', '=', 'co.offer_uom_id')
                ->whereIn('co.canvass_supplier_id', $supplierRowIds)
                ->orderBy('co.offer_sort_order')
                ->orderBy('co.canvass_offer_id')
                ->select([
                    'co.*',
                    'b.brand_name',
                    'ou.uom_name as offer_uom_name',
                ])
                ->get();

        $supplierInsights = [];
        try {
            $supplierInsights = SupplierDeliveryInsights::bySupplierId(24);
        } catch (\Throwable) {
            $supplierInsights = [];
        }

        $brandInsights = [];
        try {
            if (class_exists(BrandDefectInsights::class) && method_exists(BrandDefectInsights::class, 'byBrandId')) {
                $brandInsights = BrandDefectInsights::byBrandId();
            }
        } catch (\Throwable) {
            $brandInsights = [];
        }

        $offersBySupplier = $rawOffers->groupBy('canvass_supplier_id');
        $suppliersByItem = $rawSuppliers->groupBy('canvass_item_id');

        $allocationsByItem = ($itemIds !== [] && Schema::hasTable('canvass_item_allocations_table'))
            ? DB::table('canvass_item_allocations_table')
                ->whereIn('canvass_item_id', $itemIds)
                ->get()
                ->groupBy('canvass_item_id')
            : collect();

        $lowestTotalSum = 0.0;
        $approvedTotalSum = 0.0;

        $items = $rawItems->map(function ($item) use (
            $suppliersByItem,
            $offersBySupplier,
            $allocationsByItem,
            $supplierInsights,
            $brandInsights,
            &$lowestTotalSum,
            &$approvedTotalSum
        ) {
            $qty = max(1, (int) $item->canvass_item_quantity);
            $flatOffers = collect();
            $itemAllocations = ($allocationsByItem->get($item->canvass_item_id) ?? collect())
                ->keyBy('canvass_offer_id');

            $suppliers = ($suppliersByItem->get($item->canvass_item_id) ?? collect())->map(function ($sup) use (
                $offersBySupplier,
                $itemAllocations,
                $qty,
                $item,
                $supplierInsights,
                $brandInsights,
                &$flatOffers
            ) {
                $supInsight = $supplierInsights[(int) $sup->supplier_id] ?? null;
                $sup->caution_risk = $supInsight->risk ?? null;
                $sup->caution_issues = (int) ($supInsight->issue_count ?? 0);
                $sup->caution_summary = trim((string) ($supInsight->pattern_summary ?? ''));
                $sup->caution_label = trim((string) ($supInsight->risk_label ?? ''));
                $sup->caution_last = trim((string) ($supInsight->last_issue ?? ''));

                $offers = ($offersBySupplier->get($sup->canvass_supplier_id) ?? collect())->map(function ($offer) use (
                    $qty,
                    $item,
                    $itemAllocations,
                    $sup,
                    $brandInsights,
                    &$flatOffers
                ) {
                    $unitsPerPack = max(0.01, (float) ($offer->offer_units_per_pack ?? 1));
                    $unitPrice = max(0.0, (float) ($offer->offer_unit_price ?? 0));
                    $reqUnitName = (string) ($item->uom_name ?? '');
                    $offUnitName = (string) ($offer->offer_uom_name ?? $reqUnitName);
                    $packDir = UomPack::direction($reqUnitName, $offUnitName);
                    $offerUnits = self::computeOfferUnits($qty, $unitsPerPack, $reqUnitName, $offUnitName);
                    $total = self::computeOfferTotal($qty, $unitsPerPack, $unitPrice, $reqUnitName, $offUnitName);
                    $alloc = $itemAllocations->get($offer->canvass_offer_id);

                    $offer->pack_direction = $packDir;
                    $offer->display_uom_label = in_array($packDir, ['req_to_pack', 'pack_same'], true)
                        ? UomPack::formatUnit($offUnitName, $unitsPerPack, $packDir === 'pack_same' ? 'pcs' : ($reqUnitName ?: 'pcs'))
                        : $offUnitName;
                    $offer->computed_offer_units = $offerUnits;
                    $offer->computed_total = $total;
                    $offer->effective_unit_cost = in_array($packDir, ['pack_to_base', 'none'], true)
                        ? round($unitPrice, 2)
                        : self::effectiveUnitCost($unitPrice, $unitsPerPack);
                    $offer->supplier_id = (int) $sup->supplier_id;
                    $offer->supplier_display_name = (string) $sup->supplier_display_name;
                    $offer->supplier_payment_method = ProcurementPaymentPath::normalize($sup->canvass_supplier_payment_method ?? null)
                        ?? ProcurementPaymentPath::DIRECT_PAYMENT;
                    $offer->supplier_is_blacklisted = (bool) ($sup->supplier_is_blacklisted ?? false);
                    $offer->supplier_blacklist_reason = trim((string) ($sup->supplier_blacklist_reason ?? ''));
                    $offer->supplier_caution_risk = $sup->caution_risk;
                    $offer->supplier_caution_issues = (int) ($sup->caution_issues ?? 0);
                    $offer->supplier_caution_summary = (string) ($sup->caution_summary ?? '');
                    $offer->supplier_caution_label = (string) ($sup->caution_label ?? '');
                    $offer->supplier_caution_last = (string) ($sup->caution_last ?? '');
                    $offer->is_selected = $alloc !== null
                        || (int) ($item->canvass_item_selected_offer_id ?? 0) === (int) $offer->canvass_offer_id;
                    $offer->approved_offer_units = $alloc ? (int) $alloc->approved_offer_units : ($offer->is_selected ? $offerUnits : 0);
                    $offer->approved_amount = $alloc ? (float) $alloc->approved_amount : ($offer->is_selected ? $total : 0.0);

                    $bInsight = $brandInsights[(int) $offer->brand_id] ?? null;
                    $offer->brand_avoid = (bool) ($bInsight->is_avoided ?? false);
                    $offer->brand_defect_count = (int) ($bInsight->defect_count ?? 0);

                    $flatOffers->push($offer);

                    return $offer;
                })->values();

                $sup->offers = $offers;

                return $sup;
            })->values();

            $sortedOffers = $flatOffers->sortBy('computed_total')->values();
            $lowestPrice = $sortedOffers->isNotEmpty() ? (float) $sortedOffers->first()->computed_total : null;

            foreach ($sortedOffers as $offer) {
                $offer->is_lowest = $lowestPrice !== null && abs((float) $offer->computed_total - $lowestPrice) < 0.005;
            }

            if ($lowestPrice !== null) {
                $lowestTotalSum += $lowestPrice;
            }

            $selectedOffers = $sortedOffers->filter(fn ($o) => $o->is_selected)->values();
            $selectedOffer = $selectedOffers->first();
            foreach ($selectedOffers as $so) {
                $approvedTotalSum += (float) $so->approved_amount;
            }

            $item->suppliers = $suppliers;
            $item->comparison_offers = $sortedOffers;
            $item->lowest_total = $lowestPrice;
            $item->selected_offer = $selectedOffer;
            $item->selected_offers = $selectedOffers;

            return $item;
        })->values();

        $attachments = Schema::hasTable('canvass_attachments_table')
            ? DB::table('canvass_attachments_table')
                ->where('canvass_id', $canvassId)
                ->orderBy('canvass_attachment_id')
                ->get()
            : collect();

        return [
            'canvass' => $canvass,
            'items' => $items,
            'attachments' => $attachments,
            'lowest_total_sum' => round($lowestTotalSum, 2),
            'approved_total_sum' => round($approvedTotalSum, 2),
        ];
    }

    /**
     * Build the RIS create-modal prefill payload from an approved canvass.
     *
     * @return array{
     *   canvass_id: int,
     *   canvass_number: string,
     *   procurement_request_id: ?int,
     *   purpose: string,
     *   urgency: string,
     *   purchaser_signature: ?string,
     *   items: list<array<string, mixed>>
     * }|null
     */
    public static function risPrefillPayload(int $canvassId): ?array
    {
        $loaded = self::loadFull($canvassId);
        if (! $loaded) {
            return null;
        }

        $canvass = $loaded['canvass'];
        if (! self::canConvertToRis($canvass)) {
            return null;
        }

        $risItems = [];
        foreach ($loaded['items'] as $item) {
            $offer = $item->selected_offer;
            if (! $offer) {
                continue;
            }

            $qty = max(1, (int) $item->canvass_item_quantity);
            $brandId = (string) $offer->brand_id;
            $supplierId = (string) $offer->supplier_id;

            $risItems[] = [
                'name_description' => (string) ($item->canvass_item_name ?: $item->catalog_item_name),
                'brand_ids' => $brandId !== '' ? [$brandId] : [],
                'brand_qtys' => $brandId !== '' ? [$brandId => $qty] : [],
                'brand_id' => $brandId,
                'supplier_ids' => $supplierId !== '' ? [$supplierId] : [],
                'supplier_id' => $supplierId,
                'uom_id' => (string) ($item->uom_id ?? ''),
                'quantity_requested' => $qty,
                'quantity_issued' => '',
                'unit_cost' => number_format((float) $offer->effective_unit_cost, 2, '.', ''),
            ];
        }

        if ($risItems === []) {
            return null;
        }

        return [
            'canvass_id' => (int) $canvass->canvass_id,
            'canvass_number' => self::displayNumber($canvass),
            'procurement_request_id' => $canvass->canvass_procurement_request_id
                ? (int) $canvass->canvass_procurement_request_id
                : null,
            'purpose' => (string) ($canvass->canvass_purpose ?? ''),
            'urgency' => RisWorkflow::normalizeUrgency($canvass->canvass_urgency ?? null),
            'purchaser_signature' => filled($canvass->canvass_purchaser_signature ?? null)
                ? (string) $canvass->canvass_purchaser_signature
                : null,
            'items' => $risItems,
        ];
    }

    public static function pendingReviewCount(): int
    {
        if (! self::tablesExist()) {
            return 0;
        }

        return (int) DB::table('canvass_table')
            ->where('canvass_is_archived', 0)
            ->whereIn('canvass_status', self::pendingReviewStatuses())
            ->count();
    }

    public static function presidentPendingReviewCount(): int
    {
        if (! self::tablesExist()) {
            return 0;
        }

        return (int) DB::table('canvass_table')
            ->where('canvass_is_archived', 0)
            ->where('canvass_status', self::STATUS_FORWARDED_PRESIDENT)
            ->whereNull('canvass_ris_id')
            ->count();
    }

    public static function canReviewForPortal(object $canvass, bool $isPresidentPortal): bool
    {
        if (! empty($canvass->canvass_is_archived)) {
            return false;
        }
        if ($isPresidentPortal) {
            return (string) ($canvass->canvass_status ?? '') === self::STATUS_FORWARDED_PRESIDENT
                && empty($canvass->canvass_ris_id);
        }

        return self::canReview($canvass);
    }

    /**
     * Sum of the lowest-priced supplier offer total across all non-rejected items.
     */
    public static function estimatedLowestTotal(array $loaded): float
    {
        $total = 0.0;
        foreach (($loaded['items'] ?? collect()) as $item) {
            if ((string) ($item->canvass_item_status ?? '') === self::ITEM_REJECTED) {
                continue;
            }
            $offers = $item->comparison_offers ?? collect();
            $minOfferTotal = null;
            foreach ($offers as $offer) {
                $offerTotal = isset($offer->computed_total_cost)
                    ? (float) $offer->computed_total_cost
                    : ((float) ($offer->computed_offer_units ?? 1) * (float) ($offer->offer_unit_price ?? 0));
                if ($minOfferTotal === null || $offerTotal < $minOfferTotal) {
                    $minOfferTotal = $offerTotal;
                }
            }
            if ($minOfferTotal !== null) {
                $total += $minOfferTotal;
            }
        }

        return round($total, 2);
    }

    public static function purchaserAttentionCount(?int $userId = null): int
    {
        if (! self::tablesExist()) {
            return 0;
        }

        $q = DB::table('canvass_table')
            ->where('canvass_is_archived', 0)
            ->whereIn('canvass_status', [self::STATUS_RETURNED, self::STATUS_APPROVED])
            ->whereNull('canvass_ris_id');

        if ($userId && ! RoleAccess::isAdmin()) {
            $q->where(function ($sub) use ($userId) {
                $sub->where('canvass_owner_user_id', $userId)
                    ->orWhereNull('canvass_owner_user_id');
            });
        }

        return (int) $q->count();
    }

    /**
     * Auto-create the Directly Approved RIS record AND per-supplier ATP draft records
     * once every item in a Canvass has been approved by the School Administrator.
     *
     * @return array{ris_id: int, ris_number: string, atp_ids: list<int>}
     */
    public static function createRisAndAtpsFromApprovedCanvass(int $canvassId, int $adminUserId): array
    {
        $loaded = self::loadFull($canvassId);
        if (! $loaded) {
            return ['ris_id' => 0, 'ris_number' => '', 'atp_ids' => []];
        }

        $canvass = $loaded['canvass'];
        if (! empty($canvass->canvass_ris_id)) {
            return [
                'ris_id' => (int) $canvass->canvass_ris_id,
                'ris_number' => (string) ($canvass->linked_ris_number ?? ''),
                'atp_ids' => [],
            ];
        }

        $now = now();
        $today = $now->toDateString();
        $ownerId = (int) ($canvass->canvass_owner_user_id ?: $adminUserId);
        $ownerName = trim((string) ($canvass->owner_name ?? ''))
            ?: (string) (DB::table('users_table')->where('user_id', $ownerId)->value('user_full_name') ?: 'Purchaser');
        $adminName = (string) (DB::table('users_table')->where('user_id', $adminUserId)->value('user_full_name') ?: 'School Administrator');

        $formNumber = RisWorkflow::allocateFormNumberOnSubmit();
        $requestNo = filled($canvass->canvass_request_no ?? null)
            ? (string) $canvass->canvass_request_no
            : ProcurementRequestNumber::allocate();

        $firstItemName = (string) ($loaded['items']->first()?->canvass_item_name ?? '');
        $manualTitle = trim($firstItemName ?: (string) ($canvass->canvass_purpose ?? ''));
        $manualTitle = $manualTitle !== '' ? mb_substr($manualTitle, 0, 255) : null;

        $adminSig = trim((string) ($canvass->canvass_admin_signature ?? ''));
        $purchaserSigRaw = trim((string) ($canvass->canvass_purchaser_signature ?? ''));
        $purchaserSig = $purchaserSigRaw !== ''
            ? (RisWorkflow::normalizeDrawnSignature($purchaserSigRaw) ?? $purchaserSigRaw)
            : '';

        $risPayload = [
            'ris_procurement_request_id' => $canvass->canvass_procurement_request_id ?: null,
            'ris_form_number' => $formNumber,
            'ris_supplier_id' => null,
            'ris_purpose_description' => $canvass->canvass_purpose ?: null,
            'ris_status' => RisWorkflow::ACCEPTED,
            'ris_requested_by_signature' => $ownerName,
            'ris_requested_by_date' => $canvass->canvass_submitted_at
                ? \Carbon\Carbon::parse($canvass->canvass_submitted_at)->toDateString()
                : $today,
            'ris_approved_by_signature' => null,
            'ris_approved_by_date' => null,
            'ris_issued_by_signature' => null,
            'ris_issued_by_date' => null,
            'ris_received_by_signature' => null,
            'ris_received_by_date' => null,
            'ris_submitted_by' => $ownerId,
            'ris_submitted_at' => $canvass->canvass_submitted_at ?: $now,
            'ris_created_at' => $now,
            'ris_updated_at' => $now,
        ];

        if (Schema::hasColumn('requisition_issue_slip_table', 'ris_canvass_id')) {
            $risPayload['ris_canvass_id'] = $canvassId;
        }
        if (Schema::hasColumn('requisition_issue_slip_table', 'ris_request_type')) {
            $risPayload['ris_request_type'] = RisWorkflow::requestType(
                $canvass->canvass_procurement_request_id ? (int) $canvass->canvass_procurement_request_id : null
            );
        }
        if (Schema::hasColumn('requisition_issue_slip_table', 'ris_urgency')) {
            $risPayload['ris_urgency'] = RisWorkflow::normalizeUrgency($canvass->canvass_urgency ?? null);
        }
        if (Schema::hasColumn('requisition_issue_slip_table', 'ris_manual_title')) {
            $risPayload['ris_manual_title'] = $manualTitle;
        }
        if (Schema::hasColumn('requisition_issue_slip_table', 'ris_created_by')) {
            $risPayload['ris_created_by'] = $ownerId;
        }
        if (Schema::hasColumn('requisition_issue_slip_table', 'ris_request_no')) {
            $risPayload['ris_request_no'] = $requestNo;
        }
        if (Schema::hasColumn('requisition_issue_slip_table', 'ris_checked_by_signature')) {
            $risPayload['ris_checked_by_signature'] = $adminSig !== '' ? $adminSig : $adminName;
        }
        if (Schema::hasColumn('requisition_issue_slip_table', 'ris_checked_by_date')) {
            $risPayload['ris_checked_by_date'] = $today;
        }

        $risId = (int) DB::table('requisition_issue_slip_table')->insertGetId($risPayload);

        if ($purchaserSig !== '') {
            $storedSig = RisWorkflow::storeRequestedBySignature($risId, $purchaserSig) ?? $purchaserSig;
            if (Schema::hasColumn('requisition_issue_slip_table', 'ris_requested_by_signature_image')) {
                DB::table('requisition_issue_slip_table')
                    ->where('ris_id', $risId)
                    ->update(['ris_requested_by_signature_image' => $storedSig]);
            }
        }

        // Insert RIS item rows & group lines per supplier for per-supplier ATP drafts.
        $hasUomCol = Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_uom_id');
        $hasBrandCol = Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_brand_id');
        $hasBrandIdsCol = Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_brand_ids');
        $hasBrandQtyCol = Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_brand_quantities');
        $hasSupCol = Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_supplier_id');
        $hasSupIdsCol = Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_supplier_ids');

        $risItemRows = [];
        $atpLinesBySupplier = [];

        foreach ($loaded['items'] as $item) {
            if ((string) ($item->canvass_item_status ?? '') !== self::ITEM_APPROVED) {
                continue;
            }
            $itemName = (string) ($item->canvass_item_name ?: $item->catalog_item_name);
            $selectedOffers = $item->selected_offers ?? collect();
            foreach ($selectedOffers as $offer) {
                $approvedUnits = max(1, (int) ($offer->approved_offer_units ?? $offer->computed_offer_units ?? 1));
                $offerPrice = round((float) ($offer->offer_unit_price ?? 0), 2);
                $supId = (int) $offer->supplier_id;
                $brandId = (int) $offer->brand_id;
                $uomId = $offer->offer_uom_id ? (int) $offer->offer_uom_id : ($item->uom_id ? (int) $item->uom_id : null);
                $rawUomLabel = (string) ($offer->offer_uom_name ?: ($item->uom_name ?: 'Unit'));
                $packDir = (string) ($offer->pack_direction ?? UomPack::direction($item->uom_name ?? null, $rawUomLabel));
                $isPackedContainer = in_array($packDir, ['req_to_pack', 'pack_same'], true) && ((float) ($offer->offer_units_per_pack ?? 1) > 1.0001);
                $packSize = $isPackedContainer ? round((float) $offer->offer_units_per_pack, 2) : 1.0;
                $packBase = $isPackedContainer
                    ? ($packDir === 'pack_same' ? 'pcs' : (trim((string) ($item->uom_name ?? '')) ?: 'pcs'))
                    : null;
                $uomLabel = $isPackedContainer
                    ? UomPack::formatUnit($rawUomLabel, $packSize, $packBase)
                    : $rawUomLabel;

                $row = [
                    'ris_id' => $risId,
                    'ris_item_name_description' => $itemName,
                    'ris_quantity_requested' => $approvedUnits,
                    'ris_quantity_issued' => $approvedUnits,
                    'ris_unit_cost' => $offerPrice,
                ];
                if (Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_units_per_pack')) {
                    $row['ris_item_units_per_pack'] = $packSize;
                }
                if (Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_pack_base_unit')) {
                    $row['ris_item_pack_base_unit'] = $packBase;
                }
                if ($hasUomCol) {
                    $row['ris_item_uom_id'] = $uomId;
                }
                if ($hasBrandCol) {
                    $row['ris_item_brand_id'] = $brandId ?: null;
                }
                if ($hasBrandIdsCol) {
                    $row['ris_item_brand_ids'] = $brandId ? json_encode([$brandId]) : null;
                }
                if ($hasBrandQtyCol) {
                    $row['ris_item_brand_quantities'] = $brandId ? json_encode([(string) $brandId => $approvedUnits]) : null;
                }
                if ($hasSupCol) {
                    $row['ris_item_supplier_id'] = $supId ?: null;
                }
                if ($hasSupIdsCol) {
                    $row['ris_item_supplier_ids'] = $supId ? json_encode([$supId]) : null;
                }
                $risItemRows[] = $row;

                $desc = $itemName;
                if (! empty($offer->brand_name)) {
                    $desc .= ' ('.$offer->brand_name.')';
                }
                $atpLinesBySupplier[$supId][] = [
                    'description' => $desc,
                    'quantity' => $approvedUnits,
                    'unit' => $uomLabel,
                    'units_per_pack' => $packSize,
                    'pack_base_unit' => $packBase,
                    'unit_price' => $offerPrice,
                ];
            }
        }

        if ($risItemRows !== []) {
            DB::table('requisition_issue_slip_items_table')->insert($risItemRows);
        }

        // Copy supporting canvass attachments onto the RIS
        if (
            Schema::hasTable('canvass_attachments_table')
            && Schema::hasTable('ris_attachments_table')
        ) {
            foreach ($loaded['attachments'] as $att) {
                DB::table('ris_attachments_table')->insert([
                    'ris_id' => $risId,
                    'ris_attachment_original_name' => $att->canvass_attachment_original_name,
                    'ris_attachment_path' => $att->canvass_attachment_stored_path,
                    'ris_attachment_mime_type' => $att->canvass_attachment_mime_type,
                    'ris_attachment_size' => (int) ($att->canvass_attachment_size ?? 0),
                    'ris_attachment_uploaded_by' => $att->canvass_attachment_uploaded_by ?? $ownerId,
                    'ris_attachment_created_at' => $now,
                ]);
            }
        }

        // Link Canvass to the newly created RIS (status becomes Reviewed - Awaiting for Approval
        // until School Admin Direct Approves or President approves the linked RIS).
        DB::table('canvass_table')
            ->where('canvass_id', $canvassId)
            ->update([
                'canvass_ris_id' => $risId,
                'canvass_status' => self::STATUS_REVIEWED_AWAITING,
                'canvass_updated_at' => $now,
            ]);

        // Auto-generate consolidated per-supplier ATPs immediately on review so
        // School Admin can inspect both RIS and ATP(s) in Reviewed RIS & Direct Approve.
        $atpIds = self::ensureAtpDraftsForApprovedRis($risId);

        return [
            'ris_id' => $risId,
            'ris_number' => $formNumber,
            'atp_ids' => $atpIds,
        ];
    }

    /**
     * Clean up auto-generated Pending/Draft ATPs linked to an RIS when the RIS is
     * rejected, returned for revision, or resubmitted — prevents orphaned or stale ATPs.
     */
    public static function cleanupPendingAtpsForRis(int $risId): void
    {
        if ($risId <= 0 || ! Schema::hasTable('authority_to_purchase_table')) {
            return;
        }

        $staleAtpIds = DB::table('authority_to_purchase_table')
            ->where('authority_purchase_ris_id', $risId)
            ->whereIn('authority_purchase_status', ['Draft', 'Pending'])
            ->pluck('authority_purchase_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($staleAtpIds === []) {
            return;
        }

        // Never delete an ATP that already has an RFC or RR linked to it.
        $protected = [];
        if (Schema::hasTable('request_check_table') && Schema::hasColumn('request_check_table', 'request_check_authority_purchase_id')) {
            $protected = array_merge(
                $protected,
                DB::table('request_check_table')
                    ->whereIn('request_check_authority_purchase_id', $staleAtpIds)
                    ->pluck('request_check_authority_purchase_id')
                    ->map(fn ($id) => (int) $id)
                    ->all()
            );
        }
        if (Schema::hasTable('request_check_atps_table') && Schema::hasColumn('request_check_atps_table', 'authority_purchase_id')) {
            $protected = array_merge(
                $protected,
                DB::table('request_check_atps_table')
                    ->whereIn('authority_purchase_id', $staleAtpIds)
                    ->pluck('authority_purchase_id')
                    ->map(fn ($id) => (int) $id)
                    ->all()
            );
        }
        if (Schema::hasTable('receiving_reports_table') && Schema::hasColumn('receiving_reports_table', 'receiving_report_atp_id')) {
            $protected = array_merge(
                $protected,
                DB::table('receiving_reports_table')
                    ->whereIn('receiving_report_atp_id', $staleAtpIds)
                    ->pluck('receiving_report_atp_id')
                    ->map(fn ($id) => (int) $id)
                    ->all()
            );
        }

        $deletable = array_values(array_diff($staleAtpIds, array_unique($protected)));
        if ($deletable === []) {
            return;
        }

        if (Schema::hasTable('authority_to_purchase_items_table')) {
            DB::table('authority_to_purchase_items_table')
                ->whereIn('authority_purchase_id', $deletable)
                ->delete();
        }
        DB::table('authority_to_purchase_table')
            ->whereIn('authority_purchase_id', $deletable)
            ->delete();
    }

    /**
     * Auto-generate per-supplier ATP drafts for a canvass-linked RIS once it is
     * Directly Approved or President-approved & Issued by, then returned to Purchaser.
     * Idempotent: returns existing ATP IDs if already generated.
     *
     * @return array<int>
     */
    public static function ensureAtpDraftsForApprovedRis(int $risId): array
    {
        if (
            $risId <= 0
            || ! self::tablesExist()
            || ! Schema::hasTable('authority_to_purchase_table')
            || ! Schema::hasTable('authority_to_purchase_items_table')
        ) {
            return [];
        }

        return DB::transaction(function () use ($risId): array {
        $ris = DB::table('requisition_issue_slip_table')->where('ris_id', $risId)->lockForUpdate()->first();
        if (! $ris) {
            return [];
        }

        $existing = DB::table('authority_to_purchase_table')
            ->where('authority_purchase_ris_id', $risId)
            ->where('authority_purchase_is_archived', 0)
            ->pluck('authority_purchase_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($existing !== []) {
            return $existing;
        }

        $canvassId = (int) ($ris->ris_canvass_id ?? 0);
        if ($canvassId <= 0) {
            $canvassId = (int) (DB::table('canvass_table')->where('canvass_ris_id', $risId)->value('canvass_id') ?? 0);
        }

        $loaded = $canvassId > 0 ? self::loadFull($canvassId) : null;
        $canvass = $loaded['canvass'] ?? null;
        $ownerId = (int) (($canvass->canvass_owner_user_id ?? 0) ?: ($ris->ris_submitted_by ?? $ris->ris_created_by ?? 0));
        $requestNo = (string) ($ris->ris_request_no ?? ($canvass->canvass_request_no ?? ''));
        $now = now();
        $today = $now->toDateString();

        $atpGroupsBySupplier = [];
        if ($loaded) {
            foreach ($loaded['items'] as $item) {
                if ((string) ($item->canvass_item_status ?? '') !== self::ITEM_APPROVED) {
                    continue;
                }
                $itemName = (string) ($item->canvass_item_name ?: $item->catalog_item_name);
                $selectedOffers = $item->selected_offers ?? collect();
                foreach ($selectedOffers as $offer) {
                    $approvedUnits = max(1, (int) ($offer->approved_offer_units ?? $offer->computed_offer_units ?? 1));
                    $offerPrice = round((float) ($offer->offer_unit_price ?? 0), 2);
                    $supId = (int) $offer->supplier_id;
                    $supName = trim((string) ($offer->supplier_display_name ?? ''));
                    $supBase = trim(explode('·', $supName)[0]);
                    $paymentMethod = ProcurementPaymentPath::normalize($offer->supplier_payment_method ?? null)
                        ?? ProcurementPaymentPath::DIRECT_PAYMENT;
                    $baseKey = $supId > 0
                        ? ('id:'.$supId)
                        : ($supBase !== '' ? mb_strtolower($supBase) : ($supName !== '' ? mb_strtolower($supName) : 'unknown'));
                    $groupKey = $baseKey.'|'.$paymentMethod;
                    $rawUomLabel = (string) ($offer->offer_uom_name ?: ($item->uom_name ?: 'Unit'));
                    $packDir = (string) ($offer->pack_direction ?? UomPack::direction($item->uom_name ?? null, $rawUomLabel));
                    $isPackedContainer = in_array($packDir, ['req_to_pack', 'pack_same'], true) && ((float) ($offer->offer_units_per_pack ?? 1) > 1.0001);
                    $packSize = $isPackedContainer ? round((float) $offer->offer_units_per_pack, 2) : 1.0;
                    $packBase = $isPackedContainer
                        ? ($packDir === 'pack_same' ? 'pcs' : (trim((string) ($item->uom_name ?? '')) ?: 'pcs'))
                        : null;
                    $uomLabel = $isPackedContainer
                        ? UomPack::formatUnit($rawUomLabel, $packSize, $packBase)
                        : $rawUomLabel;

                    if (! isset($atpGroupsBySupplier[$groupKey])) {
                        $atpGroupsBySupplier[$groupKey] = [
                            'supplier_id' => $supId > 0 ? $supId : null,
                            'payment_method' => $paymentMethod,
                            'lines' => [],
                        ];
                    } elseif (empty($atpGroupsBySupplier[$groupKey]['supplier_id']) && $supId > 0) {
                        $atpGroupsBySupplier[$groupKey]['supplier_id'] = $supId;
                    }

                    $desc = $itemName;
                    if (! empty($offer->brand_name)) {
                        $desc .= ' ('.$offer->brand_name.')';
                    }
                    $atpGroupsBySupplier[$groupKey]['lines'][] = [
                        'description' => $desc,
                        'quantity' => $approvedUnits,
                        'unit' => $uomLabel,
                        'units_per_pack' => $packSize,
                        'pack_base_unit' => $packBase,
                        'unit_price' => $offerPrice,
                    ];
                }
            }
        } else {
            // Fallback for legacy Reviewed RIS records not linked to a canvass: group RIS line items by supplier.
            $risItems = RisWorkflow::sheetItemsByRisIds([$risId])->get($risId, collect());
            foreach ($risItems as $ri) {
                $itemName = trim((string) ($ri->ris_item_name_description ?? ''));
                if ($itemName === '') {
                    continue;
                }
                $qty = max(1, (int) round((float) ($ri->ris_quantity_issued ?: ($ri->ris_quantity_requested ?: 1))));
                $unitPrice = round((float) ($ri->ris_unit_cost ?? 0), 2);
                $supId = (int) ($ri->ris_item_supplier_id ?? 0);
                $supName = trim((string) ($ri->supplier_display_name ?? ''));
                $supBase = trim(explode('·', $supName)[0]);
                $groupKey = $supBase !== '' ? mb_strtolower($supBase) : ($supName !== '' ? mb_strtolower($supName) : ('id:'.$supId));
                $rawUomLabel = trim((string) ($ri->uom_name ?? '')) ?: 'Unit';
                $packSize = max(1.0, round((float) ($ri->ris_item_units_per_pack ?? 1), 2));
                $packBase = trim((string) ($ri->ris_item_pack_base_unit ?? '')) ?: ($packSize > 1.0001 ? 'pcs' : null);
                $uomLabel = $packSize > 1.0001 ? UomPack::formatUnit($rawUomLabel, $packSize, $packBase) : $rawUomLabel;

                if (! isset($atpGroupsBySupplier[$groupKey])) {
                    $atpGroupsBySupplier[$groupKey] = [
                        'supplier_id' => $supId > 0 ? $supId : null,
                        'lines' => [],
                    ];
                } elseif (empty($atpGroupsBySupplier[$groupKey]['supplier_id']) && $supId > 0) {
                    $atpGroupsBySupplier[$groupKey]['supplier_id'] = $supId;
                }

                $brandLabel = trim((string) ($ri->brand_name ?? ''));
                $desc = $brandLabel !== '' ? ($itemName.' ('.$brandLabel.')') : $itemName;
                $atpGroupsBySupplier[$groupKey]['lines'][] = [
                    'description' => $desc,
                    'quantity' => $qty,
                    'unit' => $uomLabel,
                    'units_per_pack' => $packSize,
                    'pack_base_unit' => $packBase,
                    'unit_price' => $unitPrice,
                ];
            }
        }

        if ($atpGroupsBySupplier === []) {
            return [];
        }

        $atpIds = [];
        $isSplit = count($atpGroupsBySupplier) > 1;
        $hasSplitCol = AtpRisSuppliers::hasSplitColumn();
        $hasAtpReqNo = Schema::hasColumn('authority_to_purchase_table', 'authority_purchase_request_no');
        $hasReceivedSigCol = Schema::hasColumn('authority_to_purchase_table', 'authority_purchase_received_by_signature');
        $hasPaymentPathCol = Schema::hasColumn('authority_to_purchase_table', 'authority_purchase_payment_path');
        $hasPaymentPathChosenCol = Schema::hasColumn('authority_to_purchase_table', 'authority_purchase_payment_path_chosen_at');
        $ownerName = trim((string) (DB::table('users_table')->where('user_id', $ownerId)->value('user_full_name') ?? '')) ?: null;
        $purchaserSig = trim((string) ($canvass->canvass_purchaser_signature ?? ''));
        if ($purchaserSig === '' || ! RisWorkflow::isDrawnSignature($purchaserSig)) {
            $purchaserSig = RisWorkflow::requestedByDrawnSignature($ris);
        }
        if ($purchaserSig !== '' && RisWorkflow::isDrawnSignature($purchaserSig)) {
            $purchaserSig = RisWorkflow::normalizeDrawnSignature($purchaserSig) ?? $purchaserSig;
        } else {
            $purchaserSig = '';
        }

        foreach ($atpGroupsBySupplier as $group) {
            $supId = $group['supplier_id'];
            $lines = $group['lines'];
            $groupPaymentMethod = ProcurementPaymentPath::normalize($group['payment_method'] ?? null)
                ?? ProcurementPaymentPath::DIRECT_PAYMENT;
            $atpNumber = AtpFormNumber::next();
            $atpPayload = [
                'authority_purchase_ris_id' => $risId,
                'authority_purchase_form_number' => $atpNumber,
                'authority_purchase_supplier_id' => $supId ?: null,
                'authority_purchase_date' => $today,
                'authority_purchase_received_by_name' => $ownerName,
                'authority_purchase_reference_po_no' => null,
                'authority_purchase_status' => 'Pending',
                'authority_purchase_created_by' => $ownerId,
                'authority_purchase_is_archived' => 0,
                'authority_purchase_created_at' => $now,
                'authority_purchase_updated_at' => $now,
                'authority_purchase_submitted_by' => $ownerId ?: null,
                'authority_purchase_submitted_at' => $now,
            ];
            if ($hasReceivedSigCol && $purchaserSig !== '') {
                $atpPayload['authority_purchase_received_by_signature'] = $purchaserSig;
            }
            if ($hasSplitCol) {
                $atpPayload['authority_purchase_ris_supplier_split'] = $isSplit ? 1 : 0;
            }
            if ($hasAtpReqNo && $requestNo !== '') {
                $atpPayload['authority_purchase_request_no'] = $requestNo;
            }
            if ($hasPaymentPathCol) {
                $atpPayload['authority_purchase_payment_path'] = $groupPaymentMethod;
            }
            if ($hasPaymentPathChosenCol) {
                $atpPayload['authority_purchase_payment_path_chosen_at'] = $now;
            }

            $atpId = (int) DB::table('authority_to_purchase_table')->insertGetId($atpPayload);
            $atpIds[] = $atpId;

            $atpItems = [];
            $hasAtpPackCol = Schema::hasColumn('authority_to_purchase_items_table', 'atp_units_per_pack');
            $hasAtpPackBaseCol = Schema::hasColumn('authority_to_purchase_items_table', 'atp_pack_base_unit');
            foreach ($lines as $line) {
                $atpRow = [
                    'authority_purchase_id' => $atpId,
                    'atp_description' => $line['description'],
                    'atp_quantity' => $line['quantity'],
                    'atp_unit' => $line['unit'],
                    'atp_unit_price' => $line['unit_price'],
                    'atp_amount' => round($line['quantity'] * $line['unit_price'], 2),
                ];
                if ($hasAtpPackCol) {
                    $atpRow['atp_units_per_pack'] = max(1.0, (float) ($line['units_per_pack'] ?? 1));
                }
                if ($hasAtpPackBaseCol) {
                    $atpRow['atp_pack_base_unit'] = $line['pack_base_unit'] ?? null;
                }
                $atpItems[] = $atpRow;
            }
            if ($atpItems !== []) {
                DB::table('authority_to_purchase_items_table')->insert($atpItems);
            }
        }

        return $atpIds;
        });
    }

    /**
     * Mark all per-supplier ATPs linked to an approved RIS as Approved so Purchaser
     * can immediately choose a Payment Method and create an RFC without re-submitting ATPs.
     *
     * @return array<int>
     */
    public static function approveLinkedAtpsForRis(
        int $risId,
        ?string $adminSignature = null,
        ?string $adminName = null,
        ?int $adminUserId = null,
        string $approvalLevel = 'School Administrator'
    ): array {
        $atpIds = self::ensureAtpDraftsForApprovedRis($risId);
        if ($atpIds === []) {
            return [];
        }

        $now = now();
        $hasAuthSig = Schema::hasColumn('authority_to_purchase_table', 'authority_purchase_authorized_by_signature');
        $hasAuthName = Schema::hasColumn('authority_to_purchase_table', 'authority_purchase_authorized_by_name');
        $hasAuthBy = Schema::hasColumn('authority_to_purchase_table', 'authority_purchase_authorized_by');
        $hasAtpOic = Schema::hasColumn('authority_to_purchase_table', 'authority_purchase_oic_delegation_id');
        $hasReleasedAt = Schema::hasColumn('authority_to_purchase_table', 'authority_purchase_released_to_purchaser_at');
        $hasLogs = Schema::hasTable('approval_logs_table');
        $oicId = OicSession::activeId();
        $existingRows = DB::table('authority_to_purchase_table')
            ->whereIn('authority_purchase_id', $atpIds)
            ->get();

        foreach ($existingRows as $row) {
            $update = [
                'authority_purchase_status' => 'Approved',
                'authority_purchase_updated_at' => $now,
            ];
            if ($hasReleasedAt && empty($row->authority_purchase_released_to_purchaser_at)) {
                $update['authority_purchase_released_to_purchaser_at'] = $now;
            }
            if (! AtpFormNumber::isValid($row->authority_purchase_form_number ?? null)) {
                $update['authority_purchase_form_number'] = AtpFormNumber::next();
            }
            if (empty($row->authority_purchase_submitted_at)) {
                $update['authority_purchase_submitted_at'] = $now;
            }
            if ($hasAuthSig && $adminSignature !== null && trim($adminSignature) !== '') {
                $update['authority_purchase_authorized_by_signature'] = trim($adminSignature);
            }
            if ($hasAuthName && $adminName !== null && trim($adminName) !== '') {
                $update['authority_purchase_authorized_by_name'] = trim($adminName);
            }
            if ($hasAuthBy && $adminUserId !== null && $adminUserId > 0) {
                $update['authority_purchase_authorized_by'] = $adminUserId;
            }
            if ($hasAtpOic && $oicId) {
                $update['authority_purchase_oic_delegation_id'] = $oicId;
            }
            DB::table('authority_to_purchase_table')
                ->where('authority_purchase_id', $row->authority_purchase_id)
                ->update($update);

            if ($hasLogs && $adminUserId !== null && $adminUserId > 0) {
                try {
                    $resolvedLevel = trim($approvalLevel) !== '' ? trim($approvalLevel) : 'School Administrator';
                    $logPayload = [
                        'approval_log_reference_type' => 'ATP',
                        'approval_log_reference_id' => (int) $row->authority_purchase_id,
                        'approval_log_level' => $resolvedLevel,
                        'approval_log_approved_by' => $adminUserId,
                        'approval_log_approval_status' => 'Approved',
                        'approval_log_approval_remarks' => 'Authorized alongside RIS approval by '.($adminName ? trim($adminName) : $resolvedLevel).'.',
                        'approval_log_approved_at' => $now,
                    ];
                    if ($oicId && Schema::hasColumn('approval_logs_table', 'approval_log_oic_delegation_id')) {
                        $logPayload['approval_log_oic_delegation_id'] = $oicId;
                    }
                    if ($adminName && Schema::hasColumn('approval_logs_table', 'approval_log_actor_name')) {
                        $logPayload['approval_log_actor_name'] = trim($adminName);
                    }
                    DB::table('approval_logs_table')->insert($logPayload);
                } catch (\Throwable $e) {
                    // ignore logging failures
                }
            }
        }

        return $atpIds;
    }

    /**
     * Auto-generate approved per-supplier RFC(s) from approved Canvass ATP(s),
     * stamp the signer's approval signature, and immediately hand off to Accounting.
     *
     * @param  list<int>  $atpIds
     * @return list<int>
     */
    public static function createAndApproveRfcsForCanvass(
        int $canvassId,
        int $risId,
        array $atpIds,
        ?string $signerSignature,
        string $signerName,
        int $signerUserId
    ): array {
        $atpIds = array_values(array_unique(array_filter(array_map('intval', $atpIds), fn ($id) => $id > 0)));
        if ($atpIds === [] || ! Schema::hasTable('request_check_table')) {
            return [];
        }

        $loaded = self::loadFull($canvassId);
        if (! $loaded) {
            return [];
        }

        $canvass = $loaded['canvass'];
        $paymentMethodBySupplierId = [];
        foreach ($loaded['items'] as $it) {
            foreach ($it->comparison_offers ?? [] as $o) {
                $sid = (int) ($o->supplier_id ?? 0);
                if ($sid > 0 && ! empty($o->is_selected) && ! isset($paymentMethodBySupplierId[$sid])) {
                    $paymentMethodBySupplierId[$sid] = ProcurementPaymentPath::normalize($o->supplier_payment_method ?? null)
                        ?? ProcurementPaymentPath::DIRECT_PAYMENT;
                }
            }
            foreach ($it->suppliers ?? [] as $sup) {
                $sid = (int) ($sup->supplier_id ?? 0);
                if ($sid > 0 && ! isset($paymentMethodBySupplierId[$sid])) {
                    $paymentMethodBySupplierId[$sid] = ProcurementPaymentPath::normalize($sup->canvass_supplier_payment_method ?? null)
                        ?? ProcurementPaymentPath::DIRECT_PAYMENT;
                }
            }
        }

        $hasSupCheckName = Schema::hasColumn('suppliers_table', 'supplier_check_name');
        $atpSupNameExpr = $hasSupCheckName
            ? 'COALESCE(NULLIF(TRIM(s.supplier_check_name), ""), ps.company_name, os.shop_name, CONCAT("Supplier #", atp.authority_purchase_supplier_id))'
            : 'COALESCE(ps.company_name, os.shop_name, CONCAT("Supplier #", atp.authority_purchase_supplier_id))';

        $atps = DB::table('authority_to_purchase_table as atp')
            ->leftJoin('suppliers_table as s', 'atp.authority_purchase_supplier_id', '=', 's.supplier_id')
            ->leftJoin('physical_suppliers_table as ps', 's.supplier_id', '=', 'ps.supplier_id')
            ->leftJoin('online_suppliers_table as os', 's.supplier_id', '=', 'os.supplier_id')
            ->whereIn('atp.authority_purchase_id', $atpIds)
            ->select([
                'atp.*',
                DB::raw($atpSupNameExpr.' as supplier_display_name'),
            ])
            ->get();

        if ($atps->isEmpty()) {
            return [];
        }

        $totalsByAtp = DB::table('authority_to_purchase_items_table')
            ->whereIn('authority_purchase_id', $atpIds)
            ->select('authority_purchase_id', DB::raw('COALESCE(SUM(atp_amount), 0) as total_amount'))
            ->groupBy('authority_purchase_id')
            ->pluck('total_amount', 'authority_purchase_id');

        $columns = array_flip(Schema::getColumnListing('request_check_table'));
        $now = now();
        $today = $now->toDateString();
        $ownerUserId = (int) ($canvass->canvass_owner_user_id ?? $signerUserId);
        $ownerName = trim((string) ($canvass->owner_name ?? '')) ?: 'Purchaser';
        $purchaserSigRaw = trim((string) ($canvass->canvass_purchaser_signature ?? ''));
        $purchaserSig = $purchaserSigRaw !== ''
            ? (RisWorkflow::normalizeDrawnSignature($purchaserSigRaw) ?? $purchaserSigRaw)
            : null;
        $purpose = trim((string) ($canvass->canvass_purpose ?? '')) ?: ('Procurement for '.self::displayNumber($canvass));
        $requestNo = trim((string) ($canvass->canvass_request_no ?? '')) ?: null;
        $cleanSignerName = trim($signerName) ?: 'School Administrator';
        $cleanSignerSigRaw = ($signerSignature !== null && trim($signerSignature) !== '') ? trim($signerSignature) : $cleanSignerName;
        $cleanSignerSig = RisWorkflow::isDrawnSignature($cleanSignerSigRaw)
            ? (RisWorkflow::normalizeDrawnSignature($cleanSignerSigRaw) ?? $cleanSignerSigRaw)
            : $cleanSignerSigRaw;

        $createdRfcIds = [];

        foreach ($atps as $atp) {
            $atpId = (int) $atp->authority_purchase_id;

            // Idempotency: skip if an active non-rejected RFC already exists for this ATP
            $existingRfcId = (int) DB::table('request_check_table')
                ->where('request_check_authority_purchase_id', $atpId)
                ->where('request_check_is_archived', 0)
                ->whereNotIn('request_check_status', ['Rejected'])
                ->value('request_check_id');

            if ($existingRfcId > 0) {
                $createdRfcIds[] = $existingRfcId;
                continue;
            }

            $supplierId = (int) ($atp->authority_purchase_supplier_id ?? 0);
            $atpStoredPaymentPath = ProcurementPaymentPath::normalize($atp->authority_purchase_payment_path ?? null);
            $fundingType = $atpStoredPaymentPath
                ?? ($paymentMethodBySupplierId[$supplierId] ?? ProcurementPaymentPath::DIRECT_PAYMENT);
            if ($atpStoredPaymentPath === null && Schema::hasColumn('authority_to_purchase_table', 'authority_purchase_payment_path')) {
                $atpPathUpdate = ['authority_purchase_payment_path' => $fundingType];
                if (Schema::hasColumn('authority_to_purchase_table', 'authority_purchase_payment_path_chosen_at')) {
                    $atpPathUpdate['authority_purchase_payment_path_chosen_at'] = $now;
                }
                DB::table('authority_to_purchase_table')
                    ->where('authority_purchase_id', $atpId)
                    ->update($atpPathUpdate);
            }
            $supplierName = trim((string) ($atp->supplier_display_name ?? '')) ?: ('Supplier #'.$supplierId);
            $payee = ProcurementPaymentPath::payeeIsPurchaser($fundingType) ? $ownerName : $supplierName;
            $amountFigures = round((float) ($totalsByAtp[$atpId] ?? 0), 2);
            $amountWords = self::amountToPesoWords($amountFigures);

            $rawPayload = [
                'request_check_authority_purchase_id' => $atpId,
                'request_check_funding_type' => $fundingType,
                'request_check_date' => $today,
                'request_check_payee' => $payee,
                'request_check_amount_figures' => $amountFigures,
                'request_check_amount_words' => $amountWords,
                'request_check_particulars_purpose' => $purpose,
                'request_check_requested_by' => $ownerName,
                'request_check_requested_by_signature' => $purchaserSig,
                'request_check_requested_by_user_id' => $ownerUserId,
                'request_check_status' => 'Approved',
                'request_check_review_stage' => 'accounting',
                'request_check_submitted_by' => $ownerUserId,
                'request_check_submitted_at' => $now,
                'request_check_approved_by_user_id' => $signerUserId,
                'request_check_approved_by_admin' => $cleanSignerName,
                'request_check_approved_by_signature' => $cleanSignerSig,
                'request_check_oic_delegation_id' => OicSession::activeId(),
                'request_check_approved_at' => $now,
                'request_check_request_no' => $requestNo ?: ProcurementRequestNumber::resolveFromAtp($atpId),
                'request_check_form_number' => RfcFormNumber::next(),
                'request_check_is_archived' => 0,
                'request_check_created_at' => $now,
                'request_check_updated_at' => $now,
            ];

            $payload = array_intersect_key($rawPayload, $columns);
            $rfcId = (int) DB::table('request_check_table')->insertGetId($payload);
            RfcAtpLinks::sync($rfcId, [$atpId]);

            $rfcRow = DB::table('request_check_table')->where('request_check_id', $rfcId)->first();
            if ($rfcRow && AccountingHandoff::purchaserCanSendRfc($rfcRow)) {
                try {
                    AccountingHandoff::sendRfcToAccounting($rfcRow, $signerUserId);
                } catch (\Throwable $e) {
                    // Best-effort handoff if columns are not migrated yet
                }
            }

            $createdRfcIds[] = $rfcId;
        }

        return $createdRfcIds;
    }

    private static function amountToPesoWords(float $amount): string
    {
        $amount = max(0.0, round($amount, 2));
        $whole = (int) floor($amount);
        $cents = (int) round(($amount - $whole) * 100);
        if ($cents === 100) {
            $whole++;
            $cents = 0;
        }

        $words = self::numberToEnglishWords($whole);
        $pesoLabel = $whole === 1 ? 'Peso' : 'Pesos';
        if ($cents > 0) {
            return trim($words.' '.$pesoLabel.' and '.str_pad((string) $cents, 2, '0', STR_PAD_LEFT).'/100 Only');
        }

        return trim($words.' '.$pesoLabel.' Only');
    }

    private static function numberToEnglishWords(int $num): string
    {
        if ($num === 0) {
            return 'Zero';
        }
        $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
            'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
        $scales = ['', 'Thousand', 'Million', 'Billion'];

        $parts = [];
        $scaleIdx = 0;
        while ($num > 0) {
            $chunk = $num % 1000;
            if ($chunk > 0) {
                $chunkWords = [];
                if ($chunk >= 100) {
                    $chunkWords[] = $ones[(int) floor($chunk / 100)].' Hundred';
                    $chunk %= 100;
                }
                if ($chunk >= 20) {
                    $t = $tens[(int) floor($chunk / 10)];
                    $o = $chunk % 10;
                    $chunkWords[] = $o > 0 ? ($t.' '.$ones[$o]) : $t;
                } elseif ($chunk > 0) {
                    $chunkWords[] = $ones[$chunk];
                }
                if ($scales[$scaleIdx] !== '') {
                    $chunkWords[] = $scales[$scaleIdx];
                }
                array_unshift($parts, implode(' ', $chunkWords));
            }
            $num = (int) floor($num / 1000);
            $scaleIdx++;
        }

        return implode(' ', $parts);
    }

    /**
     * Batch-load linked non-archived ATPs (with supplier labels & line items) keyed by ris_id.
     */
    public static function linkedAtpsByRisIds(array $risIds): \Illuminate\Support\Collection
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $risIds), fn ($id) => $id > 0)));
        if (
            $ids === []
            || ! Schema::hasTable('authority_to_purchase_table')
            || ! Schema::hasTable('authority_to_purchase_items_table')
        ) {
            return collect();
        }

        $atpSelect = [
            'authority_to_purchase_table.*',
            'suppliers_table.supplier_store_type',
            'physical_suppliers_table.company_name',
            'online_suppliers_table.shop_name',
        ];
        if (Schema::hasColumn('suppliers_table', 'supplier_check_name')) {
            $atpSelect[] = 'suppliers_table.supplier_check_name';
        }

        $atps = DB::table('authority_to_purchase_table')
            ->leftJoin('suppliers_table', 'authority_to_purchase_table.authority_purchase_supplier_id', '=', 'suppliers_table.supplier_id')
            ->leftJoin('physical_suppliers_table', 'suppliers_table.supplier_id', '=', 'physical_suppliers_table.supplier_id')
            ->leftJoin('online_suppliers_table', 'suppliers_table.supplier_id', '=', 'online_suppliers_table.supplier_id')
            ->whereIn('authority_to_purchase_table.authority_purchase_ris_id', $ids)
            ->where('authority_to_purchase_table.authority_purchase_is_archived', 0)
            ->select($atpSelect)
            ->orderBy('authority_to_purchase_table.authority_purchase_id')
            ->get();

        if ($atps->isEmpty()) {
            return collect();
        }

        $atpIds = $atps->pluck('authority_purchase_id')->map(fn ($id) => (int) $id)->all();
        $itemsByAtp = DB::table('authority_to_purchase_items_table')
            ->whereIn('authority_purchase_id', $atpIds)
            ->orderBy('atp_item_id')
            ->get()
            ->groupBy('authority_purchase_id');

        foreach ($atps as $atp) {
            $atp->atpItems = $itemsByAtp->get($atp->authority_purchase_id, collect())->values();
        }

        return $atps->groupBy('authority_purchase_ris_id');
    }
}
