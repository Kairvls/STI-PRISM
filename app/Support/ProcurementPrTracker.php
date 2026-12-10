<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Single source of truth for tracking multi-supplier / multi-ATP Purchase Requests
 * across mixed payment methods (Direct Payment, Cash Installment, Cash Advance).
 *
 * A PR is only considered Completed when 100% of its active ATP legs finish:
 *  - Direct Payment / Cash Installment: ATP Approved → RFC Released → RR Completed (0 open Back Orders)
 *  - Cash Advance: ATP Approved → RFC Released → RR Completed (0 open Back Orders) → Liquidation Approved
 */
class ProcurementPrTracker
{
    /**
     * Build a full PR progress summary for a single RIS ID.
     *
     * @return array<string, mixed>|null
     */
    public static function summaryForRis(int $risId): ?array
    {
        if ($risId < 1 || ! Schema::hasTable('requisition_issue_slip_table')) {
            return null;
        }

        $ris = DB::table('requisition_issue_slip_table')
            ->where('ris_id', $risId)
            ->first();

        if (! $ris) {
            return null;
        }

        $requestNo = (string) ($ris->ris_request_no ?? '');

        return self::buildForRisRow($ris, $requestNo);
    }

    /**
     * Build a full PR progress summary for a Request No. (PR-YYYYMM-####).
     *
     * @return array<string, mixed>|null
     */
    public static function summaryForRequestNo(string $requestNo): ?array
    {
        $normalized = RequestExplorer::normalize($requestNo);
        if ($normalized === '') {
            return null;
        }

        $risId = RequestExplorer::resolveRisId($normalized);
        if (! $risId) {
            return null;
        }

        return self::summaryForRis($risId);
    }

    /**
     * Batch-build PR progress summaries keyed by normalized Request No.
     *
     * @param  array<int, string|null>  $requestNos
     * @return array<string, array<string, mixed>>
     */
    public static function summariesForRequestNos(array $requestNos): array
    {
        $normalized = collect($requestNos)
            ->filter(fn ($v) => is_string($v) && trim($v) !== '')
            ->map(fn ($v) => RequestExplorer::normalize((string) $v))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($normalized === [] || ! Schema::hasTable('requisition_issue_slip_table') || ! Schema::hasColumn('requisition_issue_slip_table', 'ris_request_no')) {
            return [];
        }

        $risRows = DB::table('requisition_issue_slip_table')
            ->whereIn('ris_request_no', $normalized)
            ->get()
            ->keyBy(fn ($r) => RequestExplorer::normalize((string) ($r->ris_request_no ?? '')));

        $out = [];
        foreach ($normalized as $reqNo) {
            $ris = $risRows->get($reqNo);
            if ($ris) {
                $out[$reqNo] = self::buildForRisRow($ris, $reqNo);
            }
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private static function buildForRisRow(object $ris, string $requestNo): array
    {
        $risId = (int) $ris->ris_id;
        $requestNo = $requestNo !== '' ? RequestExplorer::normalize($requestNo) : RequestExplorer::normalize((string) ($ris->ris_request_no ?? ''));

        if (! Schema::hasTable('authority_to_purchase_table')) {
            return self::emptySummary($risId, $requestNo);
        }

        $hasAtpArchived = Schema::hasColumn('authority_to_purchase_table', 'authority_purchase_is_archived');
        $atps = DB::table('authority_to_purchase_table as atp')
            ->where('atp.authority_purchase_ris_id', $risId)
            ->when($hasAtpArchived, function ($q) {
                $q->where(function ($inner) {
                    $inner->whereNull('atp.authority_purchase_is_archived')
                        ->orWhere('atp.authority_purchase_is_archived', 0);
                });
            })
            ->whereNotIn('atp.authority_purchase_status', ['Rejected', 'Cancelled'])
            ->orderBy('atp.authority_purchase_id')
            ->get();

        if ($atps->isEmpty()) {
            return self::emptySummary($risId, $requestNo);
        }

        $atpIds = $atps->pluck('authority_purchase_id')->map(fn ($id) => (int) $id)->all();

        // 1. Load RFCs linked to these ATPs (direct FK + pivot table if available)
        $rfcsByAtp = [];
        $allRfcIds = [];
        if (Schema::hasTable('request_check_table')) {
            $hasRfcArchived = Schema::hasColumn('request_check_table', 'request_check_is_archived');
            $rfcIdsFromPivot = [];
            $pivotPairs = [];
            if (Schema::hasTable('request_check_atps_table')) {
                $pivotRows = DB::table('request_check_atps_table')
                    ->whereIn('authority_purchase_id', $atpIds)
                    ->get(['request_check_id', 'authority_purchase_id']);
                foreach ($pivotRows as $pr) {
                    $rId = (int) $pr->request_check_id;
                    $aId = (int) $pr->authority_purchase_id;
                    $rfcIdsFromPivot[] = $rId;
                    $pivotPairs[$aId][] = $rId;
                }
            }

            $rfcs = DB::table('request_check_table')
                ->where(function ($q) use ($atpIds, $rfcIdsFromPivot) {
                    $q->whereIn('request_check_authority_purchase_id', $atpIds);
                    if ($rfcIdsFromPivot !== []) {
                        $q->orWhereIn('request_check_id', array_values(array_unique($rfcIdsFromPivot)));
                    }
                })
                ->when($hasRfcArchived, function ($q) {
                    $q->where(function ($inner) {
                        $inner->whereNull('request_check_is_archived')
                            ->orWhere('request_check_is_archived', 0);
                    });
                })
                ->whereNotIn('request_check_status', ['Rejected', 'Cancelled'])
                ->orderBy('request_check_id')
                ->get();

            $rfcsById = $rfcs->keyBy('request_check_id');
            foreach ($rfcs as $rfc) {
                $rId = (int) $rfc->request_check_id;
                $allRfcIds[] = $rId;
                $directAtp = (int) ($rfc->request_check_authority_purchase_id ?? 0);
                if ($directAtp > 0 && in_array($directAtp, $atpIds, true)) {
                    $rfcsByAtp[$directAtp][$rId] = $rfc;
                }
            }
            foreach ($pivotPairs as $aId => $rIds) {
                foreach ($rIds as $rId) {
                    if ($rfcsById->has($rId)) {
                        $rfcsByAtp[$aId][$rId] = $rfcsById->get($rId);
                    }
                }
            }
        }
        $allRfcIds = array_values(array_unique($allRfcIds));

        // 2. Load RRs linked to these ATPs / RFCs
        $rrsByAtp = [];
        $allRrIds = [];
        if (Schema::hasTable('receiving_reports_table')) {
            $hasRrArchived = Schema::hasColumn('receiving_reports_table', 'receiving_report_is_archived');
            $hasRrAtpCol = Schema::hasColumn('receiving_reports_table', 'receiving_report_atp_id');

            $rrs = DB::table('receiving_reports_table as rr')
                ->leftJoin('request_check_table as rfc', 'rr.receiving_report_request_check_id', '=', 'rfc.request_check_id')
                ->where(function ($q) use ($atpIds, $allRfcIds, $hasRrAtpCol) {
                    $added = false;
                    if ($hasRrAtpCol) {
                        $q->whereIn('rr.receiving_report_atp_id', $atpIds);
                        $added = true;
                    }
                    if ($allRfcIds !== []) {
                        if ($added) {
                            $q->orWhereIn('rr.receiving_report_request_check_id', $allRfcIds);
                        } else {
                            $q->whereIn('rr.receiving_report_request_check_id', $allRfcIds);
                        }
                        $added = true;
                    }
                    if (! $added) {
                        $q->whereRaw('1 = 0');
                    }
                })
                ->when($hasRrArchived, function ($q) {
                    $q->where(function ($inner) {
                        $inner->whereNull('rr.receiving_report_is_archived')
                            ->orWhere('rr.receiving_report_is_archived', 0);
                    });
                })
                ->whereNotIn('rr.receiving_report_status', ['Rejected', 'Cancelled', 'Returned'])
                ->select('rr.*', 'rfc.request_check_authority_purchase_id as rfc_atp_id')
                ->orderByDesc('rr.receiving_report_id')
                ->get();

            foreach ($rrs as $rr) {
                $rrId = (int) $rr->receiving_report_id;
                $allRrIds[] = $rrId;
                $aId = (int) ($rr->receiving_report_atp_id ?? $rr->rfc_atp_id ?? 0);
                if ($aId > 0 && ! isset($rrsByAtp[$aId])) {
                    $rrsByAtp[$aId] = $rr;
                }
            }
        }
        $allRrIds = array_values(array_unique($allRrIds));

        // 3. Back Orders unresolved counts per RR
        $openBoByRr = ($allRrIds !== [] && BackOrders::supported())
            ? BackOrders::unresolvedCounts($allRrIds)
            : [];

        // 3b. Inventory stocking status per RR
        $stockingByRr = $allRrIds !== [] ? self::stockingStatusByRrIds($allRrIds) : [];

        // 4. Liquidation Reports per RR
        $liqByRr = [];
        if ($allRrIds !== [] && Schema::hasTable('liquidation_reports_table')) {
            $hasLiqArchived = Schema::hasColumn('liquidation_reports_table', 'liquidation_report_is_archived');
            $liqs = DB::table('liquidation_reports_table')
                ->whereIn('liquidation_report_receiving_report_id', $allRrIds)
                ->when($hasLiqArchived, function ($q) {
                    $q->where(function ($inner) {
                        $inner->whereNull('liquidation_report_is_archived')
                            ->orWhere('liquidation_report_is_archived', 0);
                    });
                })
                ->whereNotIn('liquidation_report_status', ['Rejected', 'Cancelled'])
                ->orderByDesc('liquidation_report_id')
                ->get();

            foreach ($liqs as $liq) {
                $rrId = (int) $liq->liquidation_report_receiving_report_id;
                if (! isset($liqByRr[$rrId])) {
                    $liqByRr[$rrId] = $liq;
                }
            }
        }

        // 5. Evaluate each ATP leg
        $legs = [];
        $completedLegs = 0;
        $counts = [
            'atps_approved' => 0,
            'rfcs_released' => 0,
            'rrs_created' => 0,
            'rrs_completed' => 0,
            'back_orders_open' => 0,
            'liquidations_required' => 0,
            'liquidations_approved' => 0,
        ];
        $paymentBreakdown = [];
        $readyForRrRfcIds = [];

        foreach ($atps as $atp) {
            $atpId = (int) $atp->authority_purchase_id;
            $atpStatus = trim((string) ($atp->authority_purchase_status ?? ''));
            $atpApproved = in_array($atpStatus, ['Approved', 'Completed'], true);
            if ($atpApproved) {
                $counts['atps_approved']++;
            }

            $atpRfcs = array_values($rfcsByAtp[$atpId] ?? []);
            $primaryRfc = $atpRfcs[0] ?? null;

            $rawPath = $atp->authority_purchase_payment_path
                ?? ($primaryRfc->request_check_funding_type ?? null);
            $normPath = ProcurementPaymentPath::normalize($rawPath);
            $pathLabel = ProcurementPaymentPath::label($normPath) ?: 'Direct Payment';
            $requiresLiq = ProcurementPaymentPath::requiresLiquidation($normPath);

            $paymentBreakdown[$pathLabel] = ($paymentBreakdown[$pathLabel] ?? 0) + 1;
            if ($requiresLiq) {
                $counts['liquidations_required']++;
            }

            $rfcReleasedCount = 0;
            $firstReleasedRfcId = null;
            foreach ($atpRfcs as $r) {
                if (! empty($r->request_check_funds_released_at)) {
                    $rfcReleasedCount++;
                    if ($firstReleasedRfcId === null) {
                        $firstReleasedRfcId = (int) $r->request_check_id;
                    }
                }
            }
            $allRfcsReleased = count($atpRfcs) > 0 && $rfcReleasedCount === count($atpRfcs);
            $anyRfcReleased = $rfcReleasedCount > 0;
            if ($anyRfcReleased) {
                $counts['rfcs_released']++;
            }

            $rr = $rrsByAtp[$atpId] ?? null;
            $rrId = $rr ? (int) $rr->receiving_report_id : null;
            $rrStatus = $rr ? trim((string) ($rr->receiving_report_status ?? '')) : null;
            $rrCompleted = $rr && in_array($rrStatus, ['Completed', 'Accepted', 'Delivered'], true);
            $openBo = $rrId ? (int) ($openBoByRr[$rrId] ?? 0) : 0;

            if ($rr) {
                $counts['rrs_created']++;
            }
            if ($rrCompleted && $openBo === 0) {
                $counts['rrs_completed']++;
            }
            if ($openBo > 0) {
                $counts['back_orders_open'] += $openBo;
            }

            if ($firstReleasedRfcId !== null && ! $rr) {
                $readyForRrRfcIds[] = $firstReleasedRfcId;
            }

            $liq = ($rrId && isset($liqByRr[$rrId])) ? $liqByRr[$rrId] : null;
            $liqStatus = $liq ? trim((string) ($liq->liquidation_report_status ?? '')) : null;
            $liqApproved = $liq && $liqStatus === 'Approved';
            if ($requiresLiq && $liqApproved) {
                $counts['liquidations_approved']++;
            }

            // Determine leg status & next action
            $legDone = false;
            $legStatus = 'in_progress';
            $legBadge = 'In Progress';
            $nextAction = 'In progress';
            $nextOwner = 'Purchaser';

            if (! $atpApproved) {
                $legStatus = 'waiting_atp';
                $legBadge = 'Awaiting ATP';
                $nextAction = 'Approve ATP (' . ($atpStatus ?: 'Pending') . ')';
                $nextOwner = 'President';
            } elseif (count($atpRfcs) === 0) {
                $legStatus = 'waiting_rfc';
                $legBadge = 'Needs RFC';
                $nextAction = 'Create Request for Check';
                $nextOwner = 'Purchaser';
            } elseif (! $anyRfcReleased) {
                $legStatus = 'waiting_accounting';
                $checkReady = $primaryRfc && ! empty($primaryRfc->request_check_check_ready_at);
                $legBadge = $checkReady ? 'Check Ready' : 'With Accounting';
                $nextAction = $checkReady ? 'Pick up & release check' : 'Process & release check';
                $nextOwner = 'Accounting';
            } elseif (! $rr) {
                $legStatus = 'waiting_rr';
                $legBadge = 'Ready for RR';
                $nextAction = 'Create Receiving Report';
                $nextOwner = 'Purchaser';
            } elseif ($openBo > 0 || $rrStatus === 'Incomplete') {
                $legStatus = 'waiting_back_order';
                $legBadge = 'Partial Receive';
                $nextAction = $openBo > 0
                    ? ('Resolve ' . $openBo . ' open Back ' . ($openBo === 1 ? 'Order' : 'Orders'))
                    : 'Complete remaining delivery';
                $nextOwner = 'Purchaser / Receiving';
            } elseif (! $rrCompleted) {
                $legStatus = 'waiting_second_count';
                $legBadge = in_array($rrStatus, ['Draft', 'Minor Revision'], true) ? 'RR Draft' : 'For Second Count';
                $nextAction = in_array($rrStatus, ['Draft', 'Minor Revision'], true)
                    ? 'Submit RR for Second Count'
                    : 'Verify Second Count';
                $nextOwner = in_array($rrStatus, ['Draft', 'Minor Revision'], true) ? 'Purchaser' : 'Receiving Officer';
            } elseif ($requiresLiq && ! $liq) {
                $legStatus = 'waiting_liquidation';
                $legBadge = 'Needs Liquidation';
                $nextAction = 'Create Liquidation Report';
                $nextOwner = 'Purchaser';
            } elseif ($requiresLiq && ! $liqApproved) {
                $legStatus = 'waiting_liquidation';
                $legBadge = 'Liquidation ' . ($liqStatus ?: 'Pending');
                $nextAction = in_array($liqStatus, ['Draft', 'Minor Revision'], true)
                    ? 'Submit Liquidation Report'
                    : 'Approve Liquidation Report';
                $nextOwner = in_array($liqStatus, ['Draft', 'Minor Revision'], true) ? 'Purchaser' : 'Accounting';
            } else {
                $legDone = true;
                $legStatus = 'done';
                $legBadge = 'Completed';
                $nextAction = $requiresLiq ? 'Verified & Liquidated' : 'Verified by Receiving';
                $nextOwner = null;
                $completedLegs++;
            }

            $supplierName = trim((string) ($atp->authority_purchase_to ?? ''));
            if ($supplierName === '' && ! empty($atp->authority_purchase_supplier_id) && Schema::hasTable('suppliers_table')) {
                $supRow = DB::table('suppliers_table as s')
                    ->leftJoin('physical_suppliers_table as ps', 'ps.supplier_id', '=', 's.supplier_id')
                    ->leftJoin('online_suppliers_table as os', 'os.supplier_id', '=', 's.supplier_id')
                    ->where('s.supplier_id', (int) $atp->authority_purchase_supplier_id)
                    ->select([
                        Schema::hasColumn('suppliers_table', 'supplier_check_name') ? 's.supplier_check_name' : DB::raw('NULL as supplier_check_name'),
                        'ps.company_name',
                        'os.shop_name',
                    ])
                    ->first();
                if ($supRow) {
                    $supplierName = trim((string) ($supRow->supplier_check_name ?? ''))
                        ?: trim((string) ($supRow->company_name ?? ''))
                        ?: trim((string) ($supRow->shop_name ?? ''));
                }
            }
            if ($supplierName === '' && $primaryRfc) {
                $supplierName = trim((string) ($primaryRfc->request_check_payee ?? ''));
            }
            if ($supplierName === '') {
                $supplierName = 'Supplier';
            }

            $legs[] = [
                'atp_id' => $atpId,
                'atp_number' => (string) ($atp->authority_purchase_form_number ?: ('ATP #' . $atpId)),
                'atp_status' => $atpStatus,
                'atp_url' => RequestExplorer::viewUrlFor('atp', $atpId),
                'supplier_name' => $supplierName,
                'payment_path' => $normPath,
                'payment_label' => $pathLabel,
                'requires_liquidation' => $requiresLiq,
                'rfc_id' => $primaryRfc ? (int) $primaryRfc->request_check_id : null,
                'rfc_number' => $primaryRfc ? (string) ($primaryRfc->request_check_form_number ?: ('RFC #' . $primaryRfc->request_check_id)) : null,
                'rfc_count' => count($atpRfcs),
                'rfc_released_count' => $rfcReleasedCount,
                'rfc_released' => $allRfcsReleased,
                'rfc_any_released' => $anyRfcReleased,
                'rfc_url' => $primaryRfc ? RequestExplorer::viewUrlFor('rfc', (int) $primaryRfc->request_check_id) : null,
                'rr_id' => $rrId,
                'rr_number' => $rr ? (string) ($rr->receiving_report_form_number ?: ('RR #' . $rrId)) : null,
                'rr_status' => $rrStatus,
                'rr_completed' => $rrCompleted && $openBo === 0,
                'rr_url' => $rrId ? RequestExplorer::viewUrlFor('rr', $rrId) : null,
                'inventory_recorded' => (bool) ($rrId ? ($stockingByRr[$rrId]['fully_stocked'] ?? false) : false),
                'inventory_status_label' => $rrId && $rrCompleted
                    ? (string) ($stockingByRr[$rrId]['label'] ?? 'Pending Stocking')
                    : null,
                'open_back_orders' => $openBo,
                'liq_id' => $liq ? (int) $liq->liquidation_report_id : null,
                'liq_number' => $liq ? (string) ($liq->liquidation_report_form_number ?: ('LR #' . $liq->liquidation_report_id)) : null,
                'liq_status' => $liqStatus,
                'liq_approved' => $liqApproved,
                'liq_url' => $liq ? RequestExplorer::viewUrlFor('liq', (int) $liq->liquidation_report_id) : null,
                'leg_done' => $legDone,
                'leg_status' => $legStatus,
                'leg_badge' => $legBadge,
                'next_action' => $nextAction,
                'next_owner' => $nextOwner,
            ];
        }

        $totalLegs = count($legs);
        $percent = $totalLegs > 0 ? (int) round(($completedLegs / $totalLegs) * 100) : 0;
        $isComplete = $totalLegs > 0 && $completedLegs === $totalLegs;
        $allInventoryRecorded = $totalLegs > 0
            && collect($legs)->every(fn ($leg) => ! empty($leg['inventory_recorded']));
        $overallStatus = $isComplete
            ? ($allInventoryRecorded ? 'Inventory Recorded' : 'Completed')
            : ($completedLegs > 0 ? 'Partially Completed' : 'In Progress');

        return [
            'ris_id' => $risId,
            'request_no' => $requestNo,
            'total_legs' => $totalLegs,
            'completed_legs' => $completedLegs,
            'remaining_legs' => max(0, $totalLegs - $completedLegs),
            'percent' => $percent,
            'is_complete' => $isComplete,
            'inventory_recorded' => $allInventoryRecorded,
            'overall_status' => $overallStatus,
            'counts' => $counts,
            'payment_breakdown' => $paymentBreakdown,
            'ready_for_rr_rfc_ids' => array_values(array_unique($readyForRrRfcIds)),
            'legs' => $legs,
        ];
    }

    /**
     * Check whether verified Receiving Report items have been stocked into equipment_table.
     *
     * @param  array<int, int>  $rrIds
     * @return array<int, array{total_lines: int, stocked_lines: int, fully_stocked: bool, label: string}>
     */
    public static function stockingStatusByRrIds(array $rrIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $rrIds), fn ($id) => $id > 0)));
        if ($ids === [] || ! Schema::hasTable('receiving_report_items_table') || ! Schema::hasTable('equipment_table')) {
            return [];
        }

        $items = DB::table('receiving_report_items_table')
            ->whereIn('receiving_report_id', $ids)
            ->get();

        $itemIds = $items->pluck('receiving_report_item_id')->map(fn ($v) => (int) $v)->all();
        $stockedByItem = [];
        if ($itemIds !== [] && Schema::hasColumn('equipment_table', 'equipment_receiving_report_item_id')) {
            $stockedByItem = DB::table('equipment_table')
                ->whereIn('equipment_receiving_report_item_id', $itemIds)
                ->groupBy('equipment_receiving_report_item_id')
                ->selectRaw('equipment_receiving_report_item_id, COUNT(*) as cnt')
                ->pluck('cnt', 'equipment_receiving_report_item_id')
                ->map(fn ($v) => (int) $v)
                ->all();
        }

        $out = [];
        foreach ($ids as $rrId) {
            $rrItems = $items->where('receiving_report_id', $rrId);
            $total = 0;
            $stocked = 0;
            foreach ($rrItems as $line) {
                $rawQty = (int) ($line->receiving_report_item_quantity ?? 0);
                $damagedQty = (int) ($line->receiving_report_item_damaged_qty ?? 0);
                $goodQty = max(0, $rawQty - $damagedQty);
                if ($goodQty <= 0) {
                    continue;
                }
                $packSize = \App\Support\UomPack::extractPackSize(
                    isset($line->receiving_report_item_unit) ? (string) $line->receiving_report_item_unit : null,
                    isset($line->receiving_report_item_units_per_pack) && $line->receiving_report_item_units_per_pack !== ''
                        ? (float) $line->receiving_report_item_units_per_pack
                        : null
                );
                $expectedUnits = $goodQty * max(1, $packSize);
                $total++;
                $lineId = (int) $line->receiving_report_item_id;
                $stockedCnt = (int) ($stockedByItem[$lineId] ?? 0);
                $linkedEq = ! empty($line->receiving_report_item_equipment_id) || $stockedCnt >= $expectedUnits;
                if ($linkedEq) {
                    $stocked++;
                }
            }
            $fully = $total > 0 && $stocked >= $total;
            $label = $fully
                ? 'Inventory Recorded'
                : ($stocked > 0 ? 'Partially Stocked' : 'Pending Stocking');

            $out[$rrId] = [
                'total_lines' => $total,
                'stocked_lines' => $stocked,
                'fully_stocked' => $fully,
                'label' => $label,
            ];
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private static function emptySummary(int $risId, string $requestNo): array
    {
        return [
            'ris_id' => $risId,
            'request_no' => $requestNo,
            'total_legs' => 0,
            'completed_legs' => 0,
            'remaining_legs' => 0,
            'percent' => 0,
            'is_complete' => false,
            'overall_status' => 'In Progress',
            'counts' => [
                'atps_approved' => 0,
                'rfcs_released' => 0,
                'rrs_created' => 0,
                'rrs_completed' => 0,
                'back_orders_open' => 0,
                'liquidations_required' => 0,
                'liquidations_approved' => 0,
            ],
            'payment_breakdown' => [],
            'ready_for_rr_rfc_ids' => [],
            'legs' => [],
        ];
    }
}
