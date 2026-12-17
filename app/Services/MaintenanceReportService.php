<?php

namespace App\Services;

use App\Support\EquipmentInventoryStatuses;
use App\Support\PropertyAssignments;
use App\Support\ReplacementRequestBasket;
use App\Support\ReplacementStock;
use App\Support\ReportGrouping;
use App\Support\ReportItems;
use App\Support\ReporterReportMail;
use App\Support\ReportSeverity;
use App\Support\ReportStatuses;
use App\Support\RoomCategories;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MaintenanceReportService
{
    /**
     * @return array{success: bool, reports: array<int, array<string, mixed>>, total: int}
     */
    public function listReports(array $filters = []): array
    {
        $limit = min((int) ($filters['limit'] ?? 50), 100);
        $search = trim((string) ($filters['search'] ?? ''));
        $status = trim((string) ($filters['status'] ?? ''));
        $urgency = trim((string) ($filters['urgency'] ?? ''));
        $sort = strtolower(trim((string) ($filters['sort'] ?? 'priority')));
        if (! in_array($sort, ['priority', 'newest', 'oldest'], true)) {
            $sort = 'priority';
        }
        $showArchive = (bool) ($filters['archive'] ?? false);

        $query = DB::table('reports_table')
            ->leftJoin(
                'rooms_table',
                'reports_table.report_room_id',
                '=',
                'rooms_table.room_id'
            )
            ->leftJoin(
                'equipment_table',
                'reports_table.report_equipment_id',
                '=',
                'equipment_table.equipment_id'
            )
            ->leftJoin(
                'reporters_table',
                'reports_table.report_reporter_employee_id',
                '=',
                'reporters_table.reporter_employee_id'
            )
            ->leftJoin(
                'users_table as assigned_personnel',
                'reports_table.report_assigned_personnel_id',
                '=',
                'assigned_personnel.user_id'
            )
            ->leftJoin(
                'users_table as assigned_purchaser',
                'reports_table.report_assigned_purchaser_id',
                '=',
                'assigned_purchaser.user_id'
            );

        if ($showArchive) {
            $query->where('reports_table.report_is_archived', true);
        } else {
            $query->where('reports_table.report_is_archived', false);
            $query->where(function ($groupQuery) {
                $groupQuery
                    ->whereNull('reports_table.report_equipment_id')
                    ->when(
                        ReportItems::tableExists(),
                        fn ($q) => $q->orWhereRaw(ReportGrouping::multiItemReportSql())
                    )
                    ->orWhereNotIn(
                        'reports_table.report_current_status',
                        ReportGrouping::groupedStatuses()
                    )
                    ->orWhereRaw(
                        'reports_table.report_id = (
                            SELECT MAX(duplicate_reports.report_id)
                            FROM reports_table AS duplicate_reports
                            WHERE duplicate_reports.report_equipment_id = reports_table.report_equipment_id
                              AND duplicate_reports.report_room_id = reports_table.report_room_id
                              AND duplicate_reports.report_is_archived = 0
                              AND duplicate_reports.report_current_status IN ('.ReportGrouping::groupedStatusPlaceholders().')
                              AND '.ReportGrouping::groupBucketSql('duplicate_reports').'
                                = '.ReportGrouping::groupBucketSql('reports_table').'
                        )',
                        ReportGrouping::groupedStatuses()
                    );
            });
        }

        if ($sort === 'newest') {
            $query
                ->orderByRaw(ReportGrouping::lastReportedSql().' DESC')
                ->orderByDesc('reports_table.report_submitted_at')
                ->orderByDesc('reports_table.report_updated_at')
                ->orderByDesc('reports_table.report_id');
        } elseif ($sort === 'oldest') {
            $query
                ->orderBy('reports_table.report_submitted_at', 'asc')
                ->orderBy('reports_table.report_id', 'asc');
        } else {
            $query
                ->orderByRaw(
                    "CASE WHEN reports_table.report_urgency_level = 'Urgent' THEN 0 ELSE 1 END"
                )
                ->when(
                    ReportSeverity::hasColumns(),
                    fn ($q) => $q->orderByRaw(ReportSeverity::orderSql())
                )
                ->orderByRaw(ReportGrouping::lastReportedSql().' DESC')
                ->orderByDesc('reports_table.report_updated_at')
                ->orderByDesc('reports_table.report_id');
        }

        $query->select(
                'reports_table.*',
                'rooms_table.room_name',
                'equipment_table.equipment_name',
                'reporters_table.reporter_full_name',
                'reporters_table.reporter_employee_id',
                'assigned_personnel.user_full_name as assigned_personnel_name',
                'assigned_purchaser.user_full_name as assigned_purchaser_name'
            );

        if ($status !== '') {
            $query->where('reports_table.report_current_status', $status);
        }

        if ($urgency !== '') {
            $query->where('reports_table.report_urgency_level', $urgency);
        }

        if ($search !== '') {
            $ticketId = ReportGrouping::parseTicketSearch($search);

            $query->where(function ($subQuery) use ($search, $ticketId) {
                $subQuery
                    ->where('reports_table.report_id', 'LIKE', '%'.$search.'%')
                    ->orWhere('equipment_table.equipment_name', 'LIKE', $search.'%')
                    ->orWhere('rooms_table.room_name', 'LIKE', $search.'%')
                    ->orWhere('reporters_table.reporter_full_name', 'LIKE', $search.'%')
                    ->orWhere('reports_table.report_reporter_employee_id', 'LIKE', '%'.$search.'%');

                if ($ticketId !== null) {
                    $subQuery->orWhere('reports_table.report_id', $ticketId);
                }

                if (ReportItems::hasRoomColumn()) {
                    $subQuery->orWhereExists(function ($rooms) use ($search) {
                        $rooms->selectRaw('1')
                            ->from('report_items_table as search_items')
                            ->join('rooms_table as search_rooms', 'search_rooms.room_id', '=', 'search_items.report_item_room_id')
                            ->whereColumn('search_items.report_id', 'reports_table.report_id')
                            ->where('search_rooms.room_name', 'LIKE', $search.'%');
                    });
                }
            });
        }

        $total = (clone $query)->count();
        $reports = $query->limit($limit)->get();

        ReportItems::attachToReports($reports);

        return [
            'success' => true,
            'reports' => $reports
                ->map(fn ($report) => $this->serializeReport($report))
                ->values()
                ->all(),
            'total' => $total,
        ];
    }

    /**
     * @return array{success: bool, report?: array<string, mixed>, message?: string}
     */
    public function getReport(int $id): array
    {
        $report = $this->baseReportQuery()
            ->where('reports_table.report_id', $id)
            ->first();

        if (! $report) {
            return [
                'success' => false,
                'message' => 'Report not found.',
            ];
        }

        ReportItems::ensureLegacyItem($report);
        $items = ReportItems::forReport($id);
        $report->report_items = $items;
        $report->equipment_display = ReportItems::labelForReport($report, $items);
        $report->issue_display = ReportItems::issueLabelForReport($report, $items);

        return [
            'success' => true,
            'report' => $this->serializeReport($report),
        ];
    }

    /**
     * @param  array{
     *     status: string,
     *     remarks?: string|null,
     *     report_item_ids?: array<int, int|string>
     * }  $input
     * @return array{
     *     success: bool,
     *     message: string,
     *     report?: array<string, mixed>,
     *     partial?: bool
     * }
     */
    public function updateStatus(
        int $id,
        int $personnelId,
        array $input,
        ?string $imagePath = null,
        bool $adminOverride = false
    ): array {
        $newStatus = (string) ($input['status'] ?? '');
        $remarks = trim((string) ($input['remarks'] ?? ''));
        if (mb_strlen($remarks) > \App\Support\InputLimits::NOTES) {
            return [
                'success' => false,
                'message' => 'Remarks must not exceed '.\App\Support\InputLimits::NOTES.' characters.',
            ];
        }
        $selectedItemIds = collect($input['report_item_ids'] ?? [])
            ->map(fn ($itemId) => (int) $itemId)
            ->filter(fn ($itemId) => $itemId > 0)
            ->unique()
            ->values();
        $rawItemStatuses = collect($input['item_statuses'] ?? [])
            ->mapWithKeys(fn ($val, $key) => [(int) $key => trim((string) $val)])
            ->filter(fn ($val, $key) => $key > 0 && $val !== '');
        $replacementChoices = collect($input['replacement_choice'] ?? [])
            ->mapWithKeys(fn ($val, $key) => [(int) $key => trim((string) $val)])
            ->filter(fn ($val, $key) => $key > 0 && $val !== '')
            ->all();

        $equipmentForReplacement = [];
        $result = [
            'success' => false,
            'message' => 'Unable to update this report.',
        ];

        try {
        DB::transaction(function () use (
            $id,
            $personnelId,
            $newStatus,
            $remarks,
            $selectedItemIds,
            $rawItemStatuses,
            $replacementChoices,
            $imagePath,
            $adminOverride,
            &$equipmentForReplacement,
            &$result
        ) {
            $report = DB::table('reports_table')
                ->where('report_id', $id)
                ->lockForUpdate()
                ->first();

            if (! $report) {
                $result = [
                    'success' => false,
                    'message' => 'Report not found.',
                ];

                return;
            }

            if ($report->report_is_archived) {
                $result = [
                    'success' => false,
                    'message' => 'Archived reports cannot be updated.',
                ];

                return;
            }

            // Per-item mixed status decisions (multi-item reports, web parity).
            if ($rawItemStatuses->isNotEmpty()) {
                if (! in_array($report->report_current_status, [ReportStatuses::PROCESSING, ReportStatuses::WAITING_FOR_PARTS], true)) {
                    $result = [
                        'success' => false,
                        'message' => 'Per-item status updates are only available while a report is In Progress or Waiting for Parts.',
                    ];

                    return;
                }

                if (! $adminOverride && $report->report_assigned_purchaser_id !== null) {
                    $result = [
                        'success' => false,
                        'message' => 'This urgent report is being handled by the Purchaser.',
                    ];

                    return;
                }

                if (! $adminOverride && (int) $report->report_assigned_personnel_id !== (int) $personnelId) {
                    $result = [
                        'success' => false,
                        'message' => 'You are not assigned to this report.',
                    ];

                    return;
                }

                ReportItems::ensureLegacyItem($report);
                $allItems = ReportItems::forReport($id)->keyBy('report_item_id');

                $allowedItemTargets = [
                    ReportStatuses::PROCESSING,
                    ReportStatuses::WAITING_FOR_PARTS,
                    ReportStatuses::RESOLVED,
                    ReportStatuses::FOR_REPLACEMENT,
                ];

                $changes = collect();
                foreach ($rawItemStatuses as $itemId => $targetStatus) {
                    if (! in_array($targetStatus, $allowedItemTargets, true)) {
                        continue;
                    }
                    $item = $allItems->get((int) $itemId);
                    if (! $item) {
                        continue;
                    }
                    if (! in_array((string) $item->report_item_status, ReportItems::openStatuses(), true)) {
                        continue;
                    }
                    if ((string) $item->report_item_status === $targetStatus) {
                        continue;
                    }
                    $changes->push([
                        'item' => $item,
                        'status' => $targetStatus,
                    ]);
                }

                if ($changes->isEmpty()) {
                    $result = [
                        'success' => false,
                        'message' => 'Select a new status for at least one open equipment item.',
                    ];

                    return;
                }

                $resolvedEqIds = [];
                $countsByStatus = [];
                $hasReplacement = false;
                $swappedNotes = [];

                $replaceEntries = $changes->where('status', ReportStatuses::FOR_REPLACEMENT)->values();
                $swappedItemIds = [];
                if ($replaceEntries->isNotEmpty() && $replacementChoices !== []) {
                    $stockStep = $this->fulfillReplacementFromStock(
                        $report,
                        $allItems->values(),
                        $replaceEntries->pluck('item')->values(),
                        $replacementChoices,
                        $personnelId,
                        $remarks,
                        $imagePath
                    );
                    $swappedNotes = $stockStep['swapped'];
                    $swappedItemIds = $stockStep['swapped_item_ids'];
                    if ($swappedItemIds !== []) {
                        $label = ReportStatuses::label(ReportStatuses::RESOLVED);
                        $countsByStatus[$label] = ($countsByStatus[$label] ?? 0) + count($swappedItemIds);
                    }
                }

                foreach ($changes as $entry) {
                    $item = $entry['item'];
                    $target = (string) $entry['status'];
                    $itemId = (int) $item->report_item_id;
                    $eqId = (int) ($item->report_item_equipment_id ?? 0);

                    if ($target === ReportStatuses::FOR_REPLACEMENT && in_array($itemId, $swappedItemIds, true)) {
                        continue;
                    }

                    if ($target === ReportStatuses::RESOLVED) {
                        ReportItems::updateItem($itemId, ReportStatuses::RESOLVED, [
                            'report_item_resolution_notes' => $remarks !== '' ? $remarks : null,
                            'report_item_resolution_image' => $imagePath,
                        ]);
                        if ($eqId > 0) {
                            $resolvedEqIds[] = $eqId;
                        }
                    } elseif ($target === ReportStatuses::FOR_REPLACEMENT) {
                        $hasReplacement = true;
                        ReportItems::updateItem($itemId, ReportStatuses::FOR_REPLACEMENT, [
                            'report_item_replacement_notes' => $remarks !== '' ? $remarks : null,
                            'report_item_replacement_image' => $imagePath,
                        ]);
                        if ($eqId > 0) {
                            $equipmentForReplacement[] = $eqId;
                        }
                    } else {
                        $extra = [];
                        if ($remarks !== '') {
                            $extra['report_item_resolution_notes'] = $remarks;
                        }
                        ReportItems::updateItem($itemId, $target, $extra);
                    }

                    $label = ReportStatuses::label($target);
                    $countsByStatus[$label] = ($countsByStatus[$label] ?? 0) + 1;
                }

                $resolvedEqIds = array_values(array_unique(array_filter($resolvedEqIds)));
                if ($resolvedEqIds !== [] && Schema::hasTable('equipment_table')) {
                    $eqRows = DB::table('equipment_table')->whereIn('equipment_id', $resolvedEqIds)->get();
                    foreach ($eqRows as $eq) {
                        if ((string) ($eq->equipment_inventory_status ?? '') !== \App\Support\EquipmentInventoryStatuses::UNDER_MAINTENANCE) {
                            continue;
                        }
                        $hasOtherOpen = DB::table('reports_table')
                            ->where('report_equipment_id', $eq->equipment_id)
                            ->where('report_id', '!=', (int) $id)
                            ->when(Schema::hasColumn('reports_table', 'report_is_archived'), fn ($q) => $q->where('report_is_archived', false))
                            ->whereIn('report_current_status', ReportGrouping::openStatuses())
                            ->exists();
                        if (! $hasOtherOpen) {
                            DB::table('equipment_table')
                                ->where('equipment_id', $eq->equipment_id)
                                ->update([
                                    'equipment_inventory_status' => \App\Support\EquipmentInventoryStatuses::ACTIVE,
                                    'equipment_condition_status' => \App\Support\EquipmentConditions::GOOD,
                                ]);
                            \App\Support\EquipmentConditionHistory::record(
                                (int) $eq->equipment_id,
                                $eq->equipment_condition_status ?? null,
                                \App\Support\EquipmentConditions::GOOD,
                                'maintenance',
                                'Ticket #'.$id.' item marked Resolved'
                            );
                        }
                    }
                }

                if ($hasReplacement) {
                    DB::table('reports_table')
                        ->where('report_id', $id)
                        ->update([
                            'report_replacement_notes' => $remarks !== '' ? $remarks : null,
                            'report_replacement_image' => $imagePath,
                            'report_replacement_submitted_to_purchaser' => 1,
                            'report_updated_at' => now(),
                        ]);
                }

                ReportItems::refreshParentStatus($id);
                if ($hasReplacement) {
                    $this->ensureReplacementSideEffects($id, $personnelId);
                }
                $this->notifyReporterIfParentStatusChanged($id, (string) $report->report_current_status);

                $parts = [];
                foreach ($countsByStatus as $label => $cnt) {
                    $parts[] = "{$cnt} {$label}";
                }

                $message = $swappedNotes !== [] && ! $hasReplacement && count($countsByStatus) === 1
                    ? 'Replaced from inventory stock. No procurement request was needed. '.implode(' ', $swappedNotes)
                    : 'Updated '.implode(', ', $parts).'.'.($swappedNotes !== [] ? ' '.implode(' ', $swappedNotes) : '');

                $result = [
                    'success' => true,
                    'message' => $message,
                    'partial' => true,
                    'swapped_from_stock' => $swappedNotes !== [],
                    'report' => $this->getReportPayload($id),
                ];

                return;
            }

            $allowedTransitions = \App\Support\ReportStatuses::transitions();

            if (
                ! isset($allowedTransitions[$report->report_current_status])
                || ! in_array($newStatus, $allowedTransitions[$report->report_current_status], true)
            ) {
                $result = [
                    'success' => false,
                    'message' => 'This status cannot be changed to the selected value.',
                ];

                return;
            }

            if ($report->report_current_status === 'Pending') {
                if (! $adminOverride && $report->report_assigned_purchaser_id !== null) {
                    $result = [
                        'success' => false,
                        'message' => 'The Purchaser is already handling this urgent report.',
                    ];

                    return;
                }

                if (! $adminOverride && $report->report_assigned_personnel_id !== null) {
                    $result = [
                        'success' => false,
                        'message' => 'Another maintenance personnel is already assigned to this report.',
                    ];

                    return;
                }

                if ($newStatus === 'Processing') {
                    $payload = [
                        'report_current_status' => 'Processing',
                        'report_assigned_personnel_id' => $personnelId,
                        'report_updated_at' => now(),
                    ];
                    if ($adminOverride) {
                        $payload['report_assigned_purchaser_id'] = null;
                    }
                    $this->applyReportStatusUpdate($id, $report, $payload);

                    $result = [
                        'success' => true,
                        'message' => $adminOverride
                            ? 'Administrator override: report is now being processed.'
                            : 'Report is now being processed.',
                        'report' => $this->getReportPayload($id),
                    ];

                    return;
                }

                if ($newStatus === 'Rejected') {
                    $this->applyReportStatusUpdate($id, $report, [
                        'report_current_status' => 'Rejected',
                        'report_rejection_notes' => $remarks !== '' ? $remarks : null,
                        'report_updated_at' => now(),
                    ]);

                    $result = [
                        'success' => true,
                        'message' => 'Report rejected successfully.',
                        'report' => $this->getReportPayload($id),
                    ];

                    return;
                }

                if (
                    in_array($newStatus, [ReportStatuses::WAITING_FOR_PARTS, ReportStatuses::PROCESSING], true)
                    && $newStatus !== $report->report_current_status
                ) {
                    $updates = [
                        'report_current_status' => $newStatus,
                        'report_updated_at' => now(),
                    ];
                    if ($remarks !== '') {
                        $updates['report_resolution_notes'] = $remarks;
                    }
                    $this->applyReportStatusUpdate($id, $report, $updates);

                    $result = [
                        'success' => true,
                        'message' => 'Report marked as '.$newStatus.'.',
                        'report' => $this->getReportPayload($id),
                    ];

                    return;
                }

                if ($newStatus === ReportStatuses::CLOSED_CANCELLED) {
                    $this->applyReportStatusUpdate($id, $report, [
                        'report_current_status' => ReportStatuses::CLOSED_CANCELLED,
                        'report_rejection_notes' => $remarks !== '' ? $remarks : null,
                        'report_updated_at' => now(),
                    ]);

                    $result = [
                        'success' => true,
                        'message' => 'Report closed / cancelled successfully.',
                        'report' => $this->getReportPayload($id),
                    ];

                    return;
                }
            }

            if (in_array($report->report_current_status, ['Processing', ReportStatuses::WAITING_FOR_PARTS], true)) {
                if (! $adminOverride && $report->report_assigned_purchaser_id !== null) {
                    $result = [
                        'success' => false,
                        'message' => 'This urgent report is being handled by the Purchaser.',
                    ];

                    return;
                }

                if (
                    ! $adminOverride
                    && (int) $report->report_assigned_personnel_id !== (int) $personnelId
                ) {
                    $result = [
                        'success' => false,
                        'message' => 'You are not assigned to this report.',
                    ];

                    return;
                }

                ReportItems::ensureLegacyItem($report);
                $allItems = ReportItems::forReport($id);

                if (
                    ($newStatus === 'Resolved' || $newStatus === 'For Replacement')
                    && $allItems->count() > 1
                    && $selectedItemIds->isEmpty()
                ) {
                    $result = [
                        'success' => false,
                        'message' => 'Select at least one equipment item before updating status.',
                    ];

                    return;
                }

                if ($newStatus === 'Resolved') {
                    if ($allItems->count() > 1 && $selectedItemIds->isNotEmpty()) {
                        $targets = $allItems->whereIn('report_item_id', $selectedItemIds->all());

                        if ($targets->isEmpty()) {
                            $result = [
                                'success' => false,
                                'message' => 'Select at least one equipment item to resolve.',
                            ];

                            return;
                        }

                        $resolvedEqIds = [];
                        foreach ($targets as $item) {
                            ReportItems::updateItem((int) $item->report_item_id, 'Resolved', [
                                'report_item_resolution_notes' => $remarks !== '' ? $remarks : null,
                                'report_item_resolution_image' => $imagePath,
                            ]);
                            if (! empty($item->report_item_equipment_id)) {
                                $resolvedEqIds[] = (int) $item->report_item_equipment_id;
                            }
                        }

                        $resolvedEqIds = array_values(array_unique(array_filter($resolvedEqIds)));
                        if ($resolvedEqIds !== [] && Schema::hasTable('equipment_table')) {
                            $eqRows = DB::table('equipment_table')->whereIn('equipment_id', $resolvedEqIds)->get();
                            foreach ($eqRows as $eq) {
                                if ((string) ($eq->equipment_inventory_status ?? '') !== \App\Support\EquipmentInventoryStatuses::UNDER_MAINTENANCE) {
                                    continue;
                                }
                                $hasOtherOpen = DB::table('reports_table')
                                    ->where('report_equipment_id', $eq->equipment_id)
                                    ->where('report_id', '!=', (int) $id)
                                    ->when(Schema::hasColumn('reports_table', 'report_is_archived'), fn ($q) => $q->where('report_is_archived', false))
                                    ->whereIn('report_current_status', ReportGrouping::openStatuses())
                                    ->exists();
                                if (! $hasOtherOpen) {
                                    DB::table('equipment_table')
                                        ->where('equipment_id', $eq->equipment_id)
                                        ->update([
                                            'equipment_inventory_status' => \App\Support\EquipmentInventoryStatuses::ACTIVE,
                                            'equipment_condition_status' => \App\Support\EquipmentConditions::GOOD,
                                        ]);
                                    \App\Support\EquipmentConditionHistory::record(
                                        (int) $eq->equipment_id,
                                        $eq->equipment_condition_status ?? null,
                                        \App\Support\EquipmentConditions::GOOD,
                                        'maintenance',
                                        'Ticket #'.$id.' item marked Resolved'
                                    );
                                }
                            }
                        }

                        $this->notifyReporterIfParentStatusChanged($id, (string) $report->report_current_status);

                        $result = [
                            'success' => true,
                            'message' => 'Selected equipment marked as resolved. Remaining items can still be fixed or sent for replacement.',
                            'partial' => true,
                            'report' => $this->getReportPayload($id),
                        ];

                        return;
                    }

                    $this->applyReportStatusUpdate($id, $report, [
                        'report_current_status' => 'Resolved',
                        'report_resolution_notes' => $remarks !== '' ? $remarks : null,
                        'report_resolution_image' => $imagePath,
                        'report_updated_at' => now(),
                    ]);

                    $result = [
                        'success' => true,
                        'message' => 'Report resolved successfully.',
                        'report' => $this->getReportPayload($id),
                    ];

                    return;
                }

                if ($newStatus === 'For Replacement') {
                    $openTargets = ($allItems->count() > 1 && $selectedItemIds->isNotEmpty())
                        ? $allItems->whereIn('report_item_id', $selectedItemIds->all())
                        : $allItems;
                    $openTargets = $openTargets
                        ->filter(fn ($item) => in_array($item->report_item_status, ReportItems::openStatuses(), true))
                        ->values();

                    $swappedNotes = [];
                    if ($openTargets->isNotEmpty() && $replacementChoices !== []) {
                        $stockStep = $this->fulfillReplacementFromStock(
                            $report,
                            $allItems,
                            $openTargets,
                            $replacementChoices,
                            $personnelId,
                            $remarks,
                            $imagePath
                        );
                        $swappedNotes = $stockStep['swapped'];

                        if ($swappedNotes !== []) {
                            if ($allItems->count() > 1) {
                                ReportItems::refreshParentStatus($id);
                            }

                            if ($stockStep['procurement_item_ids'] === []) {
                                $this->notifyReporterIfParentStatusChanged($id, (string) $report->report_current_status);
                                $result = [
                                    'success' => true,
                                    'message' => 'Replaced from inventory stock. No procurement request was needed. '.implode(' ', $swappedNotes),
                                    'swapped_from_stock' => true,
                                    'report' => $this->getReportPayload($id),
                                ];

                                return;
                            }

                            $allItems = ReportItems::forReport($id);
                            $selectedItemIds = collect($stockStep['procurement_item_ids'])->values();
                        }
                    }

                    $partialReplacement = $allItems->count() > 1 && $selectedItemIds->isNotEmpty();

                    if ($partialReplacement) {
                        $targets = $allItems->whereIn('report_item_id', $selectedItemIds->all());

                        if ($targets->isEmpty()) {
                            $result = [
                                'success' => false,
                                'message' => 'Select at least one equipment item for replacement.',
                            ];

                            return;
                        }

                        foreach ($targets as $item) {
                            ReportItems::updateItem((int) $item->report_item_id, 'For Replacement', [
                                'report_item_replacement_notes' => $remarks !== '' ? $remarks : null,
                                'report_item_replacement_image' => $imagePath,
                            ]);

                            if (! empty($item->report_item_equipment_id)) {
                                $equipmentForReplacement[] = (int) $item->report_item_equipment_id;
                            }
                        }

                        DB::table('reports_table')
                            ->where('report_id', $id)
                            ->update([
                                'report_replacement_notes' => $remarks !== '' ? $remarks : null,
                                'report_replacement_image' => $imagePath,
                                'report_replacement_submitted_to_purchaser' => 1,
                                'report_updated_at' => now(),
                            ]);

                        ReportItems::refreshParentStatus($id);
                        $this->ensureReplacementSideEffects($id, $personnelId);
                        $this->notifyReporterIfParentStatusChanged($id, (string) $report->report_current_status);

                        $result = [
                            'success' => true,
                            'message' => 'Selected equipment submitted for replacement. Other items on this report can still be resolved separately.'.($swappedNotes !== [] ? ' '.implode(' ', $swappedNotes) : ''),
                            'partial' => true,
                            'swapped_from_stock' => $swappedNotes !== [],
                            'report' => $this->getReportPayload($id),
                        ];

                        return;
                    }

                    $this->applyReportStatusUpdate($id, $report, [
                        'report_current_status' => 'For Replacement',
                        'report_replacement_notes' => $remarks !== '' ? $remarks : null,
                        'report_replacement_image' => $imagePath,
                        'report_replacement_submitted_to_purchaser' => 1,
                        'report_updated_at' => now(),
                    ]);

                    $replacementItems = $allItems->filter(
                        fn ($item) => in_array($item->report_item_status, ReportItems::openStatuses(), true)
                    );

                    if ($replacementItems->isEmpty() && $allItems->isEmpty() && ! empty($report->report_equipment_id)) {
                        $replacementItems = collect([(object) [
                            'report_item_equipment_id' => $report->report_equipment_id,
                        ]]);
                    }

                    foreach ($replacementItems as $item) {
                        $equipmentId = (int) ($item->report_item_equipment_id ?? 0);
                        if ($equipmentId > 0) {
                            $equipmentForReplacement[] = $equipmentId;
                        }
                    }

                    $this->ensureReplacementSideEffects($id, $personnelId);

                    $result = [
                        'success' => true,
                        'message' => 'Report submitted for replacement successfully.',
                        'report' => $this->getReportPayload($id),
                    ];

                    return;
                }

                if ($newStatus === 'Rejected') {
                    $this->applyReportStatusUpdate($id, $report, [
                        'report_current_status' => 'Rejected',
                        'report_rejection_notes' => $remarks !== '' ? $remarks : null,
                        'report_updated_at' => now(),
                    ]);

                    $result = [
                        'success' => true,
                        'message' => 'Report rejected successfully.',
                        'report' => $this->getReportPayload($id),
                    ];

                    return;
                }

                if (
                    in_array($newStatus, [ReportStatuses::WAITING_FOR_PARTS, ReportStatuses::PROCESSING], true)
                    && $newStatus !== $report->report_current_status
                ) {
                    $updates = [
                        'report_current_status' => $newStatus,
                        'report_updated_at' => now(),
                    ];
                    if ($remarks !== '') {
                        $updates['report_resolution_notes'] = $remarks;
                    }
                    $this->applyReportStatusUpdate($id, $report, $updates);

                    $result = [
                        'success' => true,
                        'message' => 'Report marked as '.$newStatus.'.',
                        'report' => $this->getReportPayload($id),
                    ];

                    return;
                }

                if ($newStatus === ReportStatuses::CLOSED_CANCELLED) {
                    $this->applyReportStatusUpdate($id, $report, [
                        'report_current_status' => ReportStatuses::CLOSED_CANCELLED,
                        'report_rejection_notes' => $remarks !== '' ? $remarks : null,
                        'report_updated_at' => now(),
                    ]);

                    $result = [
                        'success' => true,
                        'message' => 'Report closed / cancelled successfully.',
                        'report' => $this->getReportPayload($id),
                    ];

                    return;
                }
            }

            if ($report->report_current_status === ReportStatuses::FOR_REPLACEMENT) {
                if (
                    ! $adminOverride
                    && (int) $report->report_assigned_personnel_id !== (int) $personnelId
                    && $report->report_assigned_personnel_id !== null
                ) {
                    $result = [
                        'success' => false,
                        'message' => 'You are not assigned to this report.',
                    ];

                    return;
                }

                if ($newStatus === ReportStatuses::RESOLVED) {
                    $this->applyReportStatusUpdate($id, $report, [
                        'report_current_status' => ReportStatuses::RESOLVED,
                        'report_resolution_notes' => $remarks !== '' ? $remarks : null,
                        'report_resolution_image' => $imagePath,
                        'report_updated_at' => now(),
                    ]);

                    $result = [
                        'success' => true,
                        'message' => 'Report resolved successfully.',
                        'report' => $this->getReportPayload($id),
                    ];

                    return;
                }

                if ($newStatus === ReportStatuses::CLOSED_CANCELLED) {
                    $this->applyReportStatusUpdate($id, $report, [
                        'report_current_status' => ReportStatuses::CLOSED_CANCELLED,
                        'report_rejection_notes' => $remarks !== '' ? $remarks : null,
                        'report_updated_at' => now(),
                    ]);

                    $result = [
                        'success' => true,
                        'message' => 'Report closed / cancelled successfully.',
                        'report' => $this->getReportPayload($id),
                    ];

                    return;
                }
            }
        });
        } catch (\RuntimeException $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }

        foreach (array_unique($equipmentForReplacement) as $equipmentId) {
            ReportGrouping::markEquipmentForReplacement((int) $equipmentId);
        }

        return $result;
    }

    /**
     * Fulfill any report items where mobile selected a storage stock unit in replacement_choice.
     *
     * @param  \Illuminate\Support\Collection<int, object>  $allItems
     * @param  \Illuminate\Support\Collection<int, object>  $targets
     * @param  array<int, string>  $choices
     * @return array{swapped: list<string>, swapped_item_ids: list<int>, procurement_item_ids: list<int>}
     */
    private function fulfillReplacementFromStock(
        object $report,
        \Illuminate\Support\Collection $allItems,
        \Illuminate\Support\Collection $targets,
        array $choices,
        int $personnelId,
        string $remarks,
        ?string $imagePath
    ): array {
        $swaps = [];
        $usedUnits = [];
        $procurementItemIds = [];

        foreach ($targets as $item) {
            $itemId = (int) $item->report_item_id;
            $choice = trim((string) ($choices[$itemId] ?? ''));
            $name = ReportItems::displayName($item);

            if ($choice === '' || strtolower($choice) === 'procurement') {
                $procurementItemIds[] = $itemId;
                continue;
            }

            $unitId = (int) $choice;
            $candidateIds = ReplacementStock::candidateIdsFor($item);
            if ($unitId <= 0 || ! in_array($unitId, $candidateIds, true) || isset($usedUnits[$unitId])) {
                throw new \RuntimeException('The stock unit picked for '.$name.' is no longer available. Check the stock again.');
            }

            $usedUnits[$unitId] = true;
            $swaps[] = [$item, $unitId];
        }

        $swappedNotes = [];
        $swappedItemIds = [];

        foreach ($swaps as [$item, $unitId]) {
            $note = $this->swapInStockUnit($report, $item, $unitId, $personnelId, $remarks);
            $resolution = trim($note.' '.$remarks);

            if ($allItems->count() > 1) {
                ReportItems::updateItem((int) $item->report_item_id, ReportStatuses::RESOLVED, [
                    'report_item_resolution_notes' => $resolution,
                    'report_item_resolution_image' => $imagePath,
                ]);
            } else {
                $this->applyReportStatusUpdate((int) $report->report_id, $report, [
                    'report_current_status' => ReportStatuses::RESOLVED,
                    'report_resolution_notes' => $resolution,
                    'report_resolution_image' => $imagePath,
                    'report_updated_at' => now(),
                ]);
            }

            $swappedNotes[] = $note;
            $swappedItemIds[] = (int) $item->report_item_id;
        }

        if ($swappedNotes !== [] && Schema::hasTable('audit_logs_table')) {
            DB::table('audit_logs_table')->insert([
                'audit_log_user_id' => $personnelId,
                'audit_log_action' => 'Replaced equipment from inventory stock',
                'audit_log_module' => 'Reports',
                'audit_log_table_name' => 'reports_table',
                'audit_log_reference_id' => (int) $report->report_id,
                'audit_log_description' => 'Report #'.$report->report_id.': '.implode(' ', $swappedNotes),
                'audit_log_ip_address' => request()?->ip() ?? '',
                'audit_log_created_at' => now(),
            ]);
        }

        return [
            'swapped' => $swappedNotes,
            'swapped_item_ids' => $swappedItemIds,
            'procurement_item_ids' => $procurementItemIds,
        ];
    }

    /**
     * Mobile-parity stock swap: deploy storage unit to target room, move broken unit to storage as Replaced,
     * carry over placement/workstation slots and custodian assignment, and log ReplacementStock::STOCK_SWAP.
     */
    private function swapInStockUnit(object $report, object $item, int $unitId, int $personnelId, string $remarks): string
    {
        $name = ReportItems::displayName($item);

        $unit = DB::table('equipment_table')->where('equipment_id', $unitId)->lockForUpdate()->first();
        $storageRoom = $unit ? DB::table('rooms_table')->where('room_id', $unit->equipment_room_id)->first() : null;
        if (! $unit || ! $storageRoom || ! RoomCategories::isStorageType($storageRoom->room_type ?? null)) {
            throw new \RuntimeException('The stock unit picked for '.$name.' is no longer in storage. Check the stock again.');
        }

        $replacedId = (int) ($item->report_item_equipment_id ?? 0);
        $replaced = $replacedId > 0
            ? DB::table('equipment_table')->where('equipment_id', $replacedId)->lockForUpdate()->first()
            : null;

        $targetRoomId = (int) ($replaced->equipment_room_id ?? 0)
            ?: (int) ($item->report_item_room_id ?? 0)
            ?: (int) ($report->report_room_id ?? 0);
        $targetRoom = $targetRoomId > 0 ? DB::table('rooms_table')->where('room_id', $targetRoomId)->first() : null;

        if (! $targetRoom) {
            throw new \RuntimeException($name.' has no room on file, so the stock unit has nowhere to go. Proceed with a procurement request instead.');
        }
        if (RoomCategories::isStorageType($targetRoom->room_type ?? null)) {
            throw new \RuntimeException($name.' is already in storage. Proceed with a procurement request instead.');
        }

        $unitTag = $unit->equipment_asset_tag ?: 'ID #'.$unit->equipment_id;
        $replacedTag = $replaced ? ($replaced->equipment_asset_tag ?: 'ID #'.$replaced->equipment_id) : null;

        $this->recordStockSwapTransfer(
            (int) $unit->equipment_id,
            (int) $storageRoom->room_id,
            (int) $targetRoom->room_id,
            $personnelId,
            'Stock swap for Report #'.$report->report_id.($replacedTag ? ': replaces '.$replacedTag.'.' : '.')
        );

        $unitUpdate = [
            'equipment_room_id' => $targetRoom->room_id,
            'equipment_inventory_status' => EquipmentInventoryStatuses::ACTIVE,
            'equipment_placement_zone' => 'Holding',
            'equipment_current_location' => 'Holding',
            'equipment_position_x' => 50,
            'equipment_position_y' => 90,
        ];
        if (Schema::hasColumn('equipment_table', 'equipment_replaces_id')) {
            $unitUpdate['equipment_replaces_id'] = $replaced->equipment_id ?? null;
        }

        $replacedIsSingle = $replaced
            && (($replaced->equipment_tracking_mode ?? null) === 'Individual' || (int) ($replaced->equipment_quantity ?? 1) <= 1);

        if ($replaced && (int) $replaced->equipment_room_id === (int) $targetRoom->room_id) {
            $unitUpdate['equipment_placement_zone'] = $replaced->equipment_placement_zone;
            $unitUpdate['equipment_current_location'] = $replaced->equipment_current_location;
            $unitUpdate['equipment_position_x'] = $replaced->equipment_position_x;
            $unitUpdate['equipment_position_y'] = $replaced->equipment_position_y;
            if (Schema::hasColumn('equipment_table', 'equipment_rotation')) {
                $unitUpdate['equipment_rotation'] = $replaced->equipment_rotation ?? null;
            }
            if (Schema::hasColumn('equipment_table', 'equipment_department_id')) {
                $unitUpdate['equipment_department_id'] = $replaced->equipment_department_id ?? null;
            }

            if ($replacedIsSingle) {
                foreach (['workstation_slot_id', 'workstation_id', 'workstation_template_slot_id'] as $wsCol) {
                    if (Schema::hasColumn('equipment_table', $wsCol)) {
                        $unitUpdate[$wsCol] = $replaced->{$wsCol} ?? null;
                    }
                }
            }
        }

        DB::table('equipment_table')->where('equipment_id', $unit->equipment_id)->update($unitUpdate);

        $custodianNote = '';

        if ($replacedIsSingle) {
            $assignment = PropertyAssignments::current((int) $replaced->equipment_id);

            $replacedUpdate = [
                'equipment_room_id' => $storageRoom->room_id,
                'equipment_inventory_status' => EquipmentInventoryStatuses::REPLACED,
                'equipment_placement_zone' => 'Holding',
                'equipment_current_location' => 'Holding',
                'equipment_position_x' => 50,
                'equipment_position_y' => 90,
            ];
            if (Schema::hasColumn('equipment_table', 'equipment_replaced_by_id')) {
                $replacedUpdate['equipment_replaced_by_id'] = $unit->equipment_id;
            }
            foreach (['workstation_slot_id', 'workstation_id', 'workstation_template_slot_id'] as $wsCol) {
                if (Schema::hasColumn('equipment_table', $wsCol)) {
                    $replacedUpdate[$wsCol] = null;
                }
            }

            DB::table('equipment_table')
                ->where('equipment_id', $replaced->equipment_id)
                ->update($replacedUpdate);

            $this->recordStockSwapTransfer(
                (int) $replaced->equipment_id,
                (int) $targetRoom->room_id,
                (int) $storageRoom->room_id,
                $personnelId,
                'Swapped out for '.$unitTag.' (Report #'.$report->report_id.'). Marked Replaced.'
            );

            if ($assignment) {
                PropertyAssignments::returnAssignment(
                    (int) $assignment->assignment_id,
                    'Damaged',
                    'Swapped out for '.$unitTag.' (Report #'.$report->report_id.').'
                );

                try {
                    PropertyAssignments::issue((int) $unit->equipment_id, (int) $assignment->assignment_custodian_id, [
                        'notes' => 'Replacement for '.$replacedTag.' (Report #'.$report->report_id.').',
                    ]);
                    $custodianNote = ' Issued to '.($assignment->custodian_full_name ?? 'the same person').'.';
                } catch (\RuntimeException $e) {
                    $custodianNote = ' Not re-issued to '.($assignment->custodian_full_name ?? 'the previous holder').': '.$e->getMessage();
                }
            }
        }

        ReplacementStock::log([
            'replacement_log_report_id' => $report->report_id,
            'replacement_log_report_item_id' => $item->report_item_id,
            'replacement_log_replaced_equipment_id' => $replaced->equipment_id ?? null,
            'replacement_log_replaced_label' => ReplacementStock::label($replaced, $name),
            'replacement_log_replaced_asset_tag' => $replaced->equipment_asset_tag ?? null,
            'replacement_log_replacement_equipment_id' => $unit->equipment_id,
            'replacement_log_replacement_label' => ReplacementStock::label($unit),
            'replacement_log_replacement_asset_tag' => $unit->equipment_asset_tag,
            'replacement_log_fulfillment_type' => ReplacementStock::STOCK_SWAP,
            'replacement_log_stock_was_available' => true,
            'replacement_log_from_room_id' => $storageRoom->room_id,
            'replacement_log_to_room_id' => $targetRoom->room_id,
            'replacement_log_notes' => $remarks !== '' ? $remarks : null,
            'replacement_log_performed_by' => $personnelId,
        ]);

        return $name.($replacedTag ? ' ('.$replacedTag.')' : '').' replaced with '.$unitTag
            .' from '.$storageRoom->room_name.'.'.$custodianNote;
    }

    private function recordStockSwapTransfer(
        int $equipmentId,
        int $fromRoomId,
        int $toRoomId,
        int $personnelId,
        string $remarks
    ): void {
        if (! Schema::hasTable('equipment_transfer_history_table')) {
            return;
        }

        $history = [
            'equipment_id' => $equipmentId,
            'from_room_id' => $fromRoomId,
            'to_room_id' => $toRoomId,
            'transferred_by' => $personnelId,
            'remarks' => $remarks,
            'created_at' => now(),
        ];
        if (Schema::hasColumn('equipment_transfer_history_table', 'approved_by')) {
            $history['approved_by'] = $personnelId;
        }

        DB::table('equipment_transfer_history_table')->insert($history);
    }

    private function ensureReplacementSideEffects(int $reportId, int $personnelId): void
    {
        $existingNotification = DB::table('notifications_table')
            ->where('notification_type', 'replacement')
            ->where('notification_message', 'Report #'.$reportId.' requires replacement.')
            ->exists();

        if (! $existingNotification) {
            \App\Support\WorkflowNotifier::toRole(
                \App\Support\WorkflowNotifier::ROLE_PURCHASER,
                'Replacement Request',
                'Report #'.$reportId.' requires replacement.',
                'replacement',
                'REPORT',
                $reportId,
                '/purchaser/procurement/replacement-requests'
            );
        }

        ReplacementRequestBasket::attachUnlinkedForReplacementItems($reportId, $personnelId);
    }

    private function applyReportStatusUpdate(int $id, object $report, array $updates): void
    {
        $oldStatus = trim((string) ($report->report_current_status ?? ''));
        $newStatus = trim((string) ($updates['report_current_status'] ?? ''));

        DB::table('reports_table')
            ->where('report_id', $id)
            ->update($updates);

        if (ReportItems::tableExists()) {
            ReportItems::ensureLegacyItem($report);

            $itemExtra = [];
            $status = $updates['report_current_status'] ?? null;

            if (array_key_exists('report_resolution_notes', $updates)) {
                $itemExtra['report_item_resolution_notes'] = $updates['report_resolution_notes'];
            }
            if (array_key_exists('report_resolution_image', $updates)) {
                $itemExtra['report_item_resolution_image'] = $updates['report_resolution_image'];
            }
            if (array_key_exists('report_replacement_notes', $updates)) {
                $itemExtra['report_item_replacement_notes'] = $updates['report_replacement_notes'];
            }
            if (array_key_exists('report_replacement_image', $updates)) {
                $itemExtra['report_item_replacement_image'] = $updates['report_replacement_image'];
            }
            if (array_key_exists('report_rejection_notes', $updates)) {
                $itemExtra['report_item_rejection_notes'] = $updates['report_rejection_notes'];
            }

            if ($status) {
                $payload = array_merge($itemExtra, [
                    'report_item_status' => $status,
                    'report_item_updated_at' => now(),
                ]);

                $query = DB::table('report_items_table')
                    ->where('report_id', $id);

                if (in_array($status, ReportItems::terminalStatuses(), true)) {
                    $eligible = ReportItems::openStatuses();
                    if ($status !== 'For Replacement') {
                        $eligible[] = 'For Replacement';
                    }
                    $query->whereIn('report_item_status', $eligible);
                }

                $query->update($payload);
                ReportItems::refreshParentStatus($id);
            }
        }

        ReportGrouping::syncOpenSiblings($report, $updates);

        // Sync equipment status with ticket lifecycle (Processing/Waiting for Parts -> Under Maintenance; Resolved/Closed/Rejected -> Active/Good)
        if (
            in_array($newStatus, ['Processing', ReportStatuses::WAITING_FOR_PARTS, 'Resolved', 'Rejected', ReportStatuses::CLOSED_CANCELLED], true)
            && Schema::hasTable('equipment_table')
        ) {
            $eqIds = collect();
            if (! empty($report->report_equipment_id)) {
                $eqIds->push((int) $report->report_equipment_id);
            }
            if (ReportItems::tableExists()) {
                $eqIds = $eqIds->merge(
                    DB::table('report_items_table')
                        ->where('report_id', (int) $id)
                        ->whereNotNull('report_item_equipment_id')
                        ->pluck('report_item_equipment_id')
                );
            }
            $eqIds = $eqIds->map(fn ($v) => (int) $v)->filter(fn ($v) => $v > 0)->unique()->values()->all();
            if ($eqIds !== []) {
                $eqRows = DB::table('equipment_table')->whereIn('equipment_id', $eqIds)->get();
                foreach ($eqRows as $eq) {
                    $curInv = (string) ($eq->equipment_inventory_status ?? '');
                    if (in_array($newStatus, ['Processing', ReportStatuses::WAITING_FOR_PARTS], true)
                        && $curInv === \App\Support\EquipmentInventoryStatuses::ACTIVE
                    ) {
                        DB::table('equipment_table')
                            ->where('equipment_id', $eq->equipment_id)
                            ->update([
                                'equipment_inventory_status' => \App\Support\EquipmentInventoryStatuses::UNDER_MAINTENANCE,
                                'equipment_condition_status' => \App\Support\EquipmentConditions::UNDER_MAINTENANCE,
                            ]);
                        \App\Support\EquipmentConditionHistory::record(
                            (int) $eq->equipment_id,
                            $eq->equipment_condition_status ?? null,
                            \App\Support\EquipmentConditions::UNDER_MAINTENANCE,
                            'maintenance',
                            'Ticket #'.$id.' moved to '.$newStatus
                        );
                    } elseif (in_array($newStatus, ['Resolved', 'Rejected', ReportStatuses::CLOSED_CANCELLED], true)
                        && in_array($curInv, [
                            \App\Support\EquipmentInventoryStatuses::UNDER_MAINTENANCE,
                            \App\Support\EquipmentInventoryStatuses::FOR_REPLACEMENT,
                        ], true)
                    ) {
                        $hasOtherOpen = DB::table('reports_table')
                            ->where('report_equipment_id', $eq->equipment_id)
                            ->where('report_id', '!=', (int) $id)
                            ->when(Schema::hasColumn('reports_table', 'report_is_archived'), fn ($q) => $q->where('report_is_archived', false))
                            ->whereIn('report_current_status', ReportGrouping::openStatuses())
                            ->exists();
                        if (! $hasOtherOpen) {
                            DB::table('equipment_table')
                                ->where('equipment_id', $eq->equipment_id)
                                ->update([
                                    'equipment_inventory_status' => \App\Support\EquipmentInventoryStatuses::ACTIVE,
                                    'equipment_condition_status' => \App\Support\EquipmentConditions::GOOD,
                                ]);
                            \App\Support\EquipmentConditionHistory::record(
                                (int) $eq->equipment_id,
                                $eq->equipment_condition_status ?? null,
                                \App\Support\EquipmentConditions::GOOD,
                                'maintenance',
                                'Ticket #'.$id.' marked '.$newStatus
                            );
                        }
                    }
                }
            }
        }

        $note = trim((string) (
            $updates['report_resolution_notes']
            ?? $updates['report_replacement_notes']
            ?? $updates['report_rejection_notes']
            ?? ''
        ));

        if ($newStatus !== '' && strcasecmp($oldStatus, $newStatus) !== 0) {
            $this->notifyReporterIfParentStatusChanged(
                $id,
                $oldStatus,
                $newStatus,
                $note !== '' ? $note : null
            );
        }
    }

    private function notifyReporterIfParentStatusChanged(
        int $reportId,
        string $oldStatus,
        ?string $newStatus = null,
        ?string $note = null
    ): void {
        $newStatus = trim((string) ($newStatus ?? DB::table('reports_table')
            ->where('report_id', $reportId)
            ->value('report_current_status')));
        $oldStatus = trim($oldStatus);

        if ($newStatus === '' || strcasecmp($oldStatus, $newStatus) === 0) {
            return;
        }

        DB::afterCommit(function () use ($reportId, $oldStatus, $newStatus, $note) {
            try {
                ReporterReportMail::sendStatusChanged($reportId, $oldStatus, $newStatus, $note);
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    private function baseReportQuery()
    {
        return DB::table('reports_table')
            ->leftJoin(
                'rooms_table',
                'reports_table.report_room_id',
                '=',
                'rooms_table.room_id'
            )
            ->leftJoin(
                'equipment_table',
                'reports_table.report_equipment_id',
                '=',
                'equipment_table.equipment_id'
            )
            ->leftJoin(
                'reporters_table',
                'reports_table.report_reporter_employee_id',
                '=',
                'reporters_table.reporter_employee_id'
            )
            ->leftJoin(
                'users_table as assigned_personnel',
                'reports_table.report_assigned_personnel_id',
                '=',
                'assigned_personnel.user_id'
            )
            ->leftJoin(
                'users_table as assigned_purchaser',
                'reports_table.report_assigned_purchaser_id',
                '=',
                'assigned_purchaser.user_id'
            )
            ->select(
                'reports_table.*',
                'rooms_table.room_name',
                'equipment_table.equipment_name',
                'reporters_table.reporter_full_name',
                'reporters_table.reporter_employee_id',
                'assigned_personnel.user_full_name as assigned_personnel_name',
                'assigned_purchaser.user_full_name as assigned_purchaser_name'
            );
    }

    /**
     * @return array<string, mixed>
     */
    private function getReportPayload(int $id): array
    {
        $payload = $this->getReport($id);

        return $payload['report'] ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeReport(object $report): array
    {
        $items = collect($report->report_items ?? []);

        return [
            'id' => (int) $report->report_id,
            'ticket_code' => ReportGrouping::ticketCode($report),
            'status' => (string) ($report->report_current_status ?? 'Pending'),
            'urgency' => (string) ($report->report_urgency_level ?? 'Non-Urgent'),
            'severity' => ReportSeverity::forReport($report),
            'severity_reason' => $report->report_severity_reason ?? null,
            'room' => (string) ($report->room_name ?? ''),
            'room_id' => isset($report->report_room_id) ? (int) $report->report_room_id : null,
            'equipment_display' => (string) ($report->equipment_display
                ?? ReportItems::labelForReport($report, $items)),
            'issue_display' => (string) ($report->issue_display
                ?? ReportItems::issueLabelForReport($report, $items)),
            'description' => $report->report_problem_description ?? null,
            'reporter_name' => $report->reporter_full_name ?? null,
            'reporter_employee_id' => $report->report_reporter_employee_id ?? null,
            'assigned_personnel_name' => $report->assigned_personnel_name ?? null,
            'assigned_personnel_id' => isset($report->report_assigned_personnel_id)
                ? (int) $report->report_assigned_personnel_id
                : null,
            'assigned_purchaser_name' => $report->assigned_purchaser_name ?? null,
            'assigned_purchaser_id' => isset($report->report_assigned_purchaser_id)
                ? (int) $report->report_assigned_purchaser_id
                : null,
            'is_archived' => (bool) ($report->report_is_archived ?? false),
            'submitted_at' => $report->report_submitted_at ?? null,
            'updated_at' => $report->report_updated_at ?? null,
            'preferred_action_date' => $report->report_preferred_action_date ?? null,
            'item_count' => $items->count(),
            'items' => $items->map(fn ($item) => $this->serializeItem($item))->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeItem(object $item): array
    {
        $trackingMode = $item->equipment_tracking_mode ?? 'Individual';
        $zone = $item->equipment_placement_zone
            ?? $item->equipment_current_location
            ?? null;
        $roomType = $item->room_type ?? null;
        $isStorageRoom = RoomCategories::isStorageType($roomType);
        $qty = $item->equipment_quantity ?? null;

        return [
            'id' => (int) $item->report_item_id,
            'equipment_id' => isset($item->report_item_equipment_id)
                ? (int) $item->report_item_equipment_id
                : null,
            'equipment_name' => ReportItems::displayName($item),
            'unlisted_name' => $item->report_item_unlisted_equipment_name ?? null,
            'issue' => ReportItems::itemIssue($item),
            'description' => $item->report_item_problem_description ?? null,
            'status' => (string) ($item->report_item_status ?? 'Pending'),
            'asset_tag' => $item->equipment_asset_tag ?? null,
            'brand' => $item->equipment_brand_name ?? null,
            'model' => $item->equipment_model ?? null,
            'serial_number' => $item->equipment_serial_number ?? null,
            'category' => $item->equipment_category_name ?? null,
            'condition' => $item->equipment_condition_status ?? null,
            'inventory_status' => $item->equipment_inventory_status ?? null,
            'quantity' => $qty,
            'tracking_mode' => $trackingMode,
            'qty_mode' => trim((string) ($qty ?? '1')).' · '.$trackingMode,
            'warranty_expiration' => $item->equipment_warranty_expiration ?? null,
            'acquired_date' => $item->equipment_acquired_date ?? null,
            'purchase_date' => $item->equipment_purchase_date ?? null,
            'purchase_cost' => $item->equipment_purchase_cost ?? null,
            'room' => $item->room_name ?? null,
            'room_type' => $roomType,
            'zone' => $zone,
            'placement' => $isStorageRoom ? 'In storage' : 'Deployed',
            'image' => $item->equipment_image ?? null,
            'is_listed' => ! empty($item->report_item_equipment_id),
        ];
    }
}
