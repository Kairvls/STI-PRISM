<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An open maintenance report always outranks a borrow: reported equipment cannot be lent,
 * and equipment out on loan is reported through the return flow instead.
 */
class BorrowReportConflicts
{
    /**
     * Equipment ids (from the given list) with a Pending or Processing report.
     *
     * @param  array<int, int|string>  $equipmentIds
     * @return list<int>
     */
    public static function openReportEquipmentIds(array $equipmentIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $equipmentIds))));
        if ($ids === [] || ! Schema::hasTable('reports_table')) {
            return [];
        }

        $found = [];

        if (ReportItems::tableExists()) {
            $found = DB::table('report_items_table')
                ->join('reports_table', 'reports_table.report_id', '=', 'report_items_table.report_id')
                ->whereIn('report_items_table.report_item_equipment_id', $ids)
                ->whereIn('report_items_table.report_item_status', ReportItems::openStatuses())
                ->where('reports_table.report_is_archived', false)
                ->pluck('report_items_table.report_item_equipment_id')
                ->all();
        }

        // Older tickets carry the item on the report row only, without report_items rows.
        $legacy = DB::table('reports_table')
            ->whereIn('report_equipment_id', $ids)
            ->whereIn('report_current_status', ReportItems::openStatuses())
            ->where('report_is_archived', false)
            ->when(ReportItems::tableExists(), fn ($q) => $q->whereNotExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('report_items_table')
                    ->whereColumn('report_items_table.report_id', 'reports_table.report_id');
            }))
            ->pluck('report_equipment_id')
            ->all();

        return array_values(array_unique(array_map('intval', array_merge($found, $legacy))));
    }

    /**
     * Leaves out equipment with a Pending or Processing report.
     *
     * @param  \Illuminate\Database\Query\Builder  $query
     */
    public static function excludeOpenReports($query, string $equipmentIdColumn = 'equipment_table.equipment_id')
    {
        if (! Schema::hasTable('reports_table')) {
            return $query;
        }

        $open = ReportItems::openStatuses();
        $hasItems = ReportItems::tableExists();

        if ($hasItems) {
            $query->whereNotExists(function ($sub) use ($open, $equipmentIdColumn) {
                $sub->select(DB::raw(1))
                    ->from('report_items_table as bro_ri')
                    ->join('reports_table as bro_r', 'bro_r.report_id', '=', 'bro_ri.report_id')
                    ->whereColumn('bro_ri.report_item_equipment_id', $equipmentIdColumn)
                    ->whereIn('bro_ri.report_item_status', $open)
                    ->where('bro_r.report_is_archived', false);
            });
        }

        return $query->whereNotExists(function ($sub) use ($open, $equipmentIdColumn, $hasItems) {
            $sub->select(DB::raw(1))
                ->from('reports_table as bro_lr')
                ->whereColumn('bro_lr.report_equipment_id', $equipmentIdColumn)
                ->whereIn('bro_lr.report_current_status', $open)
                ->where('bro_lr.report_is_archived', false)
                ->when($hasItems, fn ($q) => $q->whereNotExists(function ($inner) {
                    $inner->select(DB::raw(1))
                        ->from('report_items_table as bro_lri')
                        ->whereColumn('bro_lri.report_id', 'bro_lr.report_id');
                }));
        });
    }

    public static function hasOpenReport(int $equipmentId): bool
    {
        return self::openReportEquipmentIds([$equipmentId]) !== [];
    }

    /**
     * Equipment ids (from the given list) currently Borrowed or Overdue.
     *
     * @param  array<int, int|string>  $equipmentIds
     * @return list<int>
     */
    public static function onLoanEquipmentIds(array $equipmentIds): array
    {
        return TransferLocks::openLoans($equipmentIds)->keys()->map(fn ($id) => (int) $id)->values()->all();
    }
}
