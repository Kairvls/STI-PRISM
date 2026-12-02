<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marks a Procurement Request Completed only once every active ATP under it
 * has finished its full workflow (Completed RR with no open Back Orders,
 * plus an Approved Liquidation Report for Cash Advance ATPs).
 */
class ProcurementCompletion
{
    public static function syncFromLiq(object $liq): bool
    {
        $prId = (int) ($liq->liquidation_report_procurement_request_id ?? 0);

        if ($prId < 1 && ! empty($liq->liquidation_report_receiving_report_id) && Schema::hasTable('receiving_reports_table')) {
            $rr = DB::table('receiving_reports_table')
                ->where('receiving_report_id', $liq->liquidation_report_receiving_report_id)
                ->first();
            if ($rr) {
                $prId = self::resolvePrIdFromRr($rr);
            }
        }

        return $prId > 0 ? self::syncForProcurementRequest($prId) : false;
    }

    public static function syncFromRr(object $rr): bool
    {
        $prId = self::resolvePrIdFromRr($rr);

        return $prId > 0 ? self::syncForProcurementRequest($prId) : false;
    }

    public static function resolvePrIdFromRr(object $rr): int
    {
        $prId = (int) ($rr->receiving_report_procurement_request_id ?? 0);
        if ($prId > 0) {
            return $prId;
        }

        if (! empty($rr->receiving_report_ris_id) && Schema::hasTable('requisition_issue_slip_table') && Schema::hasColumn('requisition_issue_slip_table', 'ris_procurement_request_id')) {
            $prId = (int) DB::table('requisition_issue_slip_table')
                ->where('ris_id', $rr->receiving_report_ris_id)
                ->value('ris_procurement_request_id');
            if ($prId > 0) {
                return $prId;
            }
        }

        $atpId = (int) ($rr->receiving_report_atp_id ?? 0);
        if ($atpId < 1 && ! empty($rr->receiving_report_request_check_id) && Schema::hasTable('request_check_table')) {
            $atpId = (int) DB::table('request_check_table')
                ->where('request_check_id', $rr->receiving_report_request_check_id)
                ->value('request_check_authority_purchase_id');
        }

        if ($atpId > 0 && Schema::hasTable('authority_to_purchase_table') && Schema::hasTable('requisition_issue_slip_table') && Schema::hasColumn('requisition_issue_slip_table', 'ris_procurement_request_id')) {
            $prId = (int) DB::table('authority_to_purchase_table as atp')
                ->join('requisition_issue_slip_table as ris', 'atp.authority_purchase_ris_id', '=', 'ris.ris_id')
                ->where('atp.authority_purchase_id', $atpId)
                ->value('ris.ris_procurement_request_id');
        }

        return $prId;
    }

    public static function syncForProcurementRequest(int $prId): bool
    {
        if ($prId < 1 || ! Schema::hasTable('procurement_requests_table')) {
            return false;
        }

        if (
            ! Schema::hasTable('requisition_issue_slip_table')
            || ! Schema::hasColumn('requisition_issue_slip_table', 'ris_procurement_request_id')
            || ! Schema::hasTable('authority_to_purchase_table')
            || ! Schema::hasTable('receiving_reports_table')
        ) {
            return self::markCompleted($prId);
        }

        $risIds = DB::table('requisition_issue_slip_table')
            ->where('ris_procurement_request_id', $prId)
            ->when(Schema::hasColumn('requisition_issue_slip_table', 'ris_is_archived'), function ($q) {
                $q->where(function ($inner) {
                    $inner->whereNull('ris_is_archived')->orWhere('ris_is_archived', 0);
                });
            })
            ->whereNotIn('ris_status', ['Rejected', 'Rejected by the President', 'Cancelled'])
            ->pluck('ris_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($risIds === []) {
            return self::markCompleted($prId);
        }

        $atps = DB::table('authority_to_purchase_table')
            ->whereIn('authority_purchase_ris_id', $risIds)
            ->when(Schema::hasColumn('authority_to_purchase_table', 'authority_purchase_is_archived'), function ($q) {
                $q->where(function ($inner) {
                    $inner->whereNull('authority_purchase_is_archived')->orWhere('authority_purchase_is_archived', 0);
                });
            })
            ->whereNotIn('authority_purchase_status', ['Rejected', 'Cancelled'])
            ->get(['authority_purchase_id', 'authority_purchase_payment_path']);

        if ($atps->isEmpty()) {
            return false;
        }

        $hasRrAtpCol = Schema::hasColumn('receiving_reports_table', 'receiving_report_atp_id');
        $hasLiqTable = Schema::hasTable('liquidation_reports_table');
        $hasBoSupport = BackOrders::supported();

        foreach ($atps as $atp) {
            $atpId = (int) $atp->authority_purchase_id;

            // Find completed, non-archived RR covering this ATP.
            $rrQuery = DB::table('receiving_reports_table as rr')
                ->leftJoin('request_check_table as rfc', 'rr.receiving_report_request_check_id', '=', 'rfc.request_check_id')
                ->whereIn('rr.receiving_report_status', ['Completed', 'Accepted'])
                ->when(Schema::hasColumn('receiving_reports_table', 'receiving_report_is_archived'), function ($q) {
                    $q->where(function ($inner) {
                        $inner->whereNull('rr.receiving_report_is_archived')->orWhere('rr.receiving_report_is_archived', 0);
                    });
                });

            if ($hasRrAtpCol) {
                $rrQuery->where(function ($q) use ($atpId) {
                    $q->where('rr.receiving_report_atp_id', $atpId)
                        ->orWhere(function ($fallback) use ($atpId) {
                            $fallback->whereNull('rr.receiving_report_atp_id')
                                ->where('rfc.request_check_authority_purchase_id', $atpId);
                        });
                });
            } else {
                $rrQuery->where('rfc.request_check_authority_purchase_id', $atpId);
            }

            $rr = $rrQuery->select('rr.receiving_report_id', 'rfc.request_check_funding_type')->first();
            if (! $rr) {
                return false;
            }

            $rrId = (int) $rr->receiving_report_id;
            if ($hasBoSupport && ((BackOrders::unresolvedCounts([$rrId])[$rrId] ?? 0) > 0)) {
                return false;
            }

            $path = ProcurementPaymentPath::normalize(
                $atp->authority_purchase_payment_path ?? ($rr->request_check_funding_type ?? null)
            );
            if (ProcurementPaymentPath::requiresLiquidation($path)) {
                if (! $hasLiqTable) {
                    return false;
                }
                $hasApprovedLiq = DB::table('liquidation_reports_table')
                    ->where('liquidation_report_receiving_report_id', $rrId)
                    ->where('liquidation_report_status', 'Approved')
                    ->when(Schema::hasColumn('liquidation_reports_table', 'liquidation_report_is_archived'), function ($q) {
                        $q->where(function ($inner) {
                            $inner->whereNull('liquidation_report_is_archived')->orWhere('liquidation_report_is_archived', 0);
                        });
                    })
                    ->exists();

                if (! $hasApprovedLiq) {
                    return false;
                }
            }
        }

        return self::markCompleted($prId);
    }

    private static function markCompleted(int $prId): bool
    {
        $updated = DB::table('procurement_requests_table')
            ->where('procurement_request_id', $prId)
            ->whereIn('procurement_request_status', ['Approved', 'Pending'])
            ->update([
                'procurement_request_status' => 'Completed',
            ]);

        if ($updated > 0) {
            self::closeLinkedReplacementLifecycle($prId);
        }

        return $updated > 0;
    }

    /**
     * When a Replacement Request completes procurement, close any linked
     * 'For Replacement' incident reports, mark original broken units 'Replaced',
     * email reporters, and notify Maintenance that replacements are ready in Inventory.
     */
    private static function closeLinkedReplacementLifecycle(int $prId): void
    {
        $pr = DB::table('procurement_requests_table')
            ->where('procurement_request_id', $prId)
            ->first();
        if (! $pr) {
            return;
        }

        $reportIds = collect();
        $equipIds = collect();

        if (! empty($pr->procurement_request_report_id)) {
            $reportIds->push((int) $pr->procurement_request_report_id);
        }
        if (! empty($pr->procurement_request_equipment_id)) {
            $equipIds->push((int) $pr->procurement_request_equipment_id);
        }

        if (Schema::hasTable('procurement_request_items_table')) {
            $basketRows = DB::table('procurement_request_items_table')
                ->where('procurement_request_id', $prId)
                ->get(['report_id', 'equipment_id']);
            foreach ($basketRows as $br) {
                if (! empty($br->report_id)) {
                    $reportIds->push((int) $br->report_id);
                }
                if (! empty($br->equipment_id)) {
                    $equipIds->push((int) $br->equipment_id);
                }
            }
        }

        $reportIds = $reportIds->filter(fn ($id) => $id > 0)->unique()->values()->all();
        $equipIds = $equipIds->filter(fn ($id) => $id > 0)->unique()->values()->all();

        if ($reportIds !== [] && Schema::hasTable('reports_table')) {
            $openReports = DB::table('reports_table')
                ->whereIn('report_id', $reportIds)
                ->where('report_current_status', ReportStatuses::FOR_REPLACEMENT)
                ->get(['report_id', 'report_current_status', 'report_resolution_notes']);

            foreach ($openReports as $rep) {
                $rid = (int) $rep->report_id;
                $note = trim((string) ($rep->report_resolution_notes ?? ''));
                $suffix = 'Replacement procurement (Request #'.$prId.') completed and delivered.';
                $mergedNote = $note !== '' ? ($note.' · '.$suffix) : $suffix;

                DB::table('reports_table')
                    ->where('report_id', $rid)
                    ->update([
                        'report_current_status' => ReportStatuses::RESOLVED,
                        'report_resolution_notes' => $mergedNote,
                        'report_updated_at' => now(),
                    ]);

                if (ReportItems::tableExists()) {
                    DB::table('report_items_table')
                        ->where('report_id', $rid)
                        ->where('report_item_status', ReportStatuses::FOR_REPLACEMENT)
                        ->update([
                            'report_item_status' => ReportStatuses::RESOLVED,
                            'report_item_resolution_notes' => $suffix,
                            'report_item_updated_at' => now(),
                        ]);
                }

                if (class_exists(ReporterReportMail::class)) {
                    DB::afterCommit(function () use ($rid, $suffix) {
                        try {
                            ReporterReportMail::sendStatusChanged($rid, ReportStatuses::FOR_REPLACEMENT, ReportStatuses::RESOLVED, $suffix);
                        } catch (\Throwable $e) {
                        }
                    });
                }
            }
        }

        if ($equipIds !== [] && Schema::hasTable('equipment_table')) {
            DB::table('equipment_table')
                ->whereIn('equipment_id', $equipIds)
                ->where('equipment_inventory_status', EquipmentInventoryStatuses::FOR_REPLACEMENT)
                ->update([
                    'equipment_inventory_status' => EquipmentInventoryStatuses::REPLACED,
                ]);
        }

        if ($reportIds !== [] || $equipIds !== []) {
            WorkflowNotifier::toRole(
                WorkflowNotifier::ROLE_MAINTENANCE,
                'Replacement procurement completed',
                'Replacement Request #'.$prId.' has been delivered and completed. Replacement stock is ready for Inventory intake and deployment.',
                'replacement_completed',
                'PROC',
                $prId,
                '/maintenance/equipment/inventory'
            );
        }
    }
}
