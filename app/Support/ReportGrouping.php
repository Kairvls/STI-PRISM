<?php

namespace App\Support;

use App\Models\PropertyAssignment;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReportGrouping
{
    public static function openStatuses(): array
    {
        return [
            ReportStatuses::PENDING,
            ReportStatuses::PROCESSING,
            ReportStatuses::WAITING_FOR_PARTS,
        ];
    }

    public static function todayCount(): int
    {
        if (! Schema::hasTable('reports_table')) {
            return 0;
        }

        return DB::table('reports_table')
            ->where('report_is_archived', false)
            ->whereRaw(self::lastReportedSql().' BETWEEN ? AND ?', [
                now()->startOfDay(),
                now()->endOfDay(),
            ])
            ->count();
    }

    /**
     * Statuses that stack under one equipment+room list row.
     * Rejected / Closed stay as their own rows (not stacked).
     */
    public static function groupedStatuses(): array
    {
        return [
            ReportStatuses::PENDING,
            ReportStatuses::PROCESSING,
            ReportStatuses::WAITING_FOR_PARTS,
            ReportStatuses::RESOLVED,
            ReportStatuses::FOR_REPLACEMENT,
        ];
    }

    /** `?, ?, …` placeholders matching {@see groupedStatuses()}. */
    public static function groupedStatusPlaceholders(): string
    {
        return implode(', ', array_fill(0, count(self::groupedStatuses()), '?'));
    }

    public static function groupBucketSql(string $table = 'reports_table'): string
    {
        return "CASE
            WHEN {$table}.report_current_status IN ('Pending', 'Processing', 'Waiting for Parts') THEN 'open'
            WHEN {$table}.report_current_status = 'Resolved' THEN 'resolved'
            WHEN {$table}.report_current_status = 'For Replacement' THEN 'replacement'
            WHEN {$table}.report_current_status IN ('Rejected', 'Closed / Cancelled') THEN 'closed'
            ELSE {$table}.report_current_status
        END";
    }

    /**
     * Tickets with several equipment always keep their own list row; only
     * single-equipment tickets stack under the newest ticket for that equipment.
     */
    public static function multiItemReportSql(string $table = 'reports_table'): string
    {
        return "(SELECT COUNT(*) FROM report_items_table AS stack_items WHERE stack_items.report_id = {$table}.report_id) > 1";
    }

    /**
     * Ticket's main room is $roomId, or any of its items was reported there.
     */
    public static function whereTicketTouchesRoom($query, int $roomId, string $table = 'reports_table')
    {
        $query->where($table.'.report_room_id', $roomId);

        if (ReportItems::hasRoomColumn()) {
            $query->orWhereExists(function ($sub) use ($roomId, $table) {
                $sub->selectRaw('1')
                    ->from('report_items_table as room_items')
                    ->whereColumn('room_items.report_id', $table.'.report_id')
                    ->where('room_items.report_item_room_id', $roomId);
            });
        }

        return $query;
    }

    public static function findOpenReport(int $equipmentId, int $roomId)
    {
        if (ReportItems::tableExists()) {
            $viaItem = DB::table('reports_table')
                ->join(
                    'report_items_table',
                    'report_items_table.report_id',
                    '=',
                    'reports_table.report_id'
                )
                ->where('report_items_table.report_item_equipment_id', $equipmentId)
                ->when(
                    ReportItems::hasRoomColumn(),
                    fn ($query) => $query->whereRaw(
                        'COALESCE(report_items_table.report_item_room_id, reports_table.report_room_id) = ?',
                        [$roomId]
                    ),
                    fn ($query) => $query->where('reports_table.report_room_id', $roomId)
                )
                ->whereIn('report_items_table.report_item_status', self::openStatuses())
                ->where('reports_table.report_is_archived', false)
                ->orderBy('reports_table.report_submitted_at', 'asc')
                ->select('reports_table.*')
                ->first();

            if ($viaItem) {
                return $viaItem;
            }
        }

        return DB::table('reports_table')
            ->where('report_equipment_id', $equipmentId)
            ->where('report_room_id', $roomId)
            ->whereIn('report_current_status', self::openStatuses())
            ->where('report_is_archived', false)
            ->orderBy('report_submitted_at', 'asc')
            ->first();
    }

    public static function equipmentIsForReplacement(int $equipmentId): bool
    {
        $equipment = DB::table('equipment_table')
            ->where('equipment_id', $equipmentId)
            ->first();

        if (!$equipment) {
            return false;
        }

        $inventoryStatus = strtolower((string) ($equipment->equipment_inventory_status ?? ''));
        $conditionStatus = strtolower((string) ($equipment->equipment_condition_status ?? ''));

        if (
            str_contains($inventoryStatus, 'replacement')
            || str_contains($inventoryStatus, 'replaced')
            || str_contains($inventoryStatus, 'disposed')
            || str_contains($conditionStatus, 'replacement')
        ) {
            return true;
        }

        if (ReportItems::tableExists()) {
            $viaItem = DB::table('report_items_table')
                ->join(
                    'reports_table',
                    'reports_table.report_id',
                    '=',
                    'report_items_table.report_id'
                )
                ->where('report_items_table.report_item_equipment_id', $equipmentId)
                ->where('report_items_table.report_item_status', 'For Replacement')
                ->where('reports_table.report_is_archived', false)
                ->exists();

            if ($viaItem) {
                return true;
            }
        }

        return DB::table('reports_table')
            ->where('report_equipment_id', $equipmentId)
            ->where('report_current_status', 'For Replacement')
            ->where('report_is_archived', false)
            ->exists();
    }

    public static function applyReporterEquipmentFilters($query)
    {
        $query = $query
            ->where('equipment_inventory_status', 'Active')
            ->whereNotIn('equipment_inventory_status', ['Disposed', 'For Replacement', 'Replaced'])
            ->where('equipment_condition_status', 'Good')
            ->whereNotIn('equipment_id', function ($subQuery) {
                $subQuery
                    ->select('report_equipment_id')
                    ->from('reports_table')
                    ->whereNotNull('report_equipment_id')
                    ->where('report_current_status', 'For Replacement')
                    ->where('report_is_archived', false);
            });

        if (ReportItems::tableExists()) {
            $query->whereNotIn('equipment_id', function ($subQuery) {
                $subQuery
                    ->select('report_items_table.report_item_equipment_id')
                    ->from('report_items_table')
                    ->join(
                        'reports_table',
                        'reports_table.report_id',
                        '=',
                        'report_items_table.report_id'
                    )
                    ->whereNotNull('report_items_table.report_item_equipment_id')
                    ->where('report_items_table.report_item_status', 'For Replacement')
                    ->where('reports_table.report_is_archived', false);
            });
        }

        return $query;
    }

    /**
     * Hide stockroom inventory from public location / room pickers.
     */
    public static function excludeStorageRoomEquipment($query, string $equipmentTable = 'equipment_table')
    {
        return $query->whereNotIn($equipmentTable.'.equipment_room_id', function ($subQuery) {
            $subQuery
                ->select('room_id')
                ->from('rooms_table')
                ->where('room_type', RoomCategories::STORAGE_TYPE);
        });
    }

    /**
     * Hide units under an active property assignment from the shared room list
     * (those stay available via “Equipment assigned to you”).
     */
    public static function excludePersonHeldEquipment($query, string $equipmentTable = 'equipment_table')
    {
        if (! PropertyAssignments::tableReady()) {
            return $query;
        }

        return $query->whereNotIn($equipmentTable.'.equipment_id', function ($subQuery) {
            $subQuery
                ->select('assignment_equipment_id')
                ->from('property_assignments_table')
                ->where('assignment_status', PropertyAssignment::STATUS_ACTIVE)
                ->whereNotNull('assignment_equipment_id');
        });
    }

    /**
     * Room dropdown + per-location equipment list: reportable, not inventory, not person-held.
     */
    public static function applyLocationEquipmentFilters($query)
    {
        return self::excludePersonHeldEquipment(
            self::excludeStorageRoomEquipment(
                self::applyReporterEquipmentFilters($query)
            )
        );
    }

    /**
     * Room equipment picker query: hides In Storage, Borrowed, Disposed, Pending Disposal,
     * Replaced, and person-held equipment, while keeping Under Maintenance and For Replacement
     * visible so the UI can render them disabled with a status pill (preventing unlisted duplicates).
     */
    public static function applyLocationPickerEquipmentFilters($query)
    {
        $filtered = $query
            ->whereNotIn('equipment_table.equipment_inventory_status', [
                'Disposed',
                'Pending Disposal',
                'Replaced',
                'Borrowed',
                'Missing',
            ])
            ->where(function ($q) {
                $q->where(function ($active) {
                    $active
                        ->where('equipment_table.equipment_inventory_status', 'Active')
                        ->where('equipment_table.equipment_condition_status', 'Good');
                })
                    ->orWhere('equipment_table.equipment_inventory_status', 'Under Maintenance')
                    ->orWhere('equipment_table.equipment_condition_status', 'Under Maintenance')
                    ->orWhere('equipment_table.equipment_inventory_status', 'For Replacement');
            });

        return self::excludePersonHeldEquipment(
            self::excludeStorageRoomEquipment($filtered)
        );
    }

    /**
     * Annotate picker equipment rows with `reportable`, `unavailable_status`, and `unavailable_reason`.
     * Reportable items are sorted first; disabled items appear below them.
     *
     * @return \Illuminate\Support\Collection<int, object>
     */
    public static function annotatePickerReportability(iterable $equipment)
    {
        $rows = collect($equipment);
        $ids = $rows->pluck('equipment_id')->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();

        $replacementIds = [];
        if ($ids !== []) {
            $legacy = DB::table('reports_table')
                ->whereIn('report_equipment_id', $ids)
                ->where('report_current_status', 'For Replacement')
                ->where('report_is_archived', false)
                ->pluck('report_equipment_id')
                ->all();
            foreach ($legacy as $eqId) {
                $replacementIds[(int) $eqId] = true;
            }

            if (ReportItems::tableExists()) {
                $itemReps = DB::table('report_items_table')
                    ->join('reports_table', 'reports_table.report_id', '=', 'report_items_table.report_id')
                    ->whereIn('report_items_table.report_item_equipment_id', $ids)
                    ->where('report_items_table.report_item_status', 'For Replacement')
                    ->where('reports_table.report_is_archived', false)
                    ->pluck('report_items_table.report_item_equipment_id')
                    ->all();
                foreach ($itemReps as $eqId) {
                    $replacementIds[(int) $eqId] = true;
                }
            }
        }

        return $rows
            ->map(function ($row) use ($replacementIds) {
                $eqId = (int) ($row->equipment_id ?? 0);
                $invStatus = (string) ($row->equipment_inventory_status ?? '');
                $condStatus = (string) ($row->equipment_condition_status ?? '');

                if ($invStatus === 'For Replacement' || isset($replacementIds[$eqId])) {
                    $row->reportable = false;
                    $row->unavailable_status = 'For Replacement';
                    $row->unavailable_reason = 'Queued for replacement';
                } elseif ($invStatus === 'Under Maintenance' || $condStatus === 'Under Maintenance') {
                    $row->reportable = false;
                    $row->unavailable_status = 'Under Maintenance';
                    $row->unavailable_reason = 'Currently under maintenance';
                } elseif ($invStatus === 'Active' && $condStatus === 'Good') {
                    $row->reportable = true;
                    $row->unavailable_status = null;
                    $row->unavailable_reason = null;
                } else {
                    $row->reportable = false;
                    $row->unavailable_status = $condStatus !== '' ? $condStatus : $invStatus;
                    $row->unavailable_reason = 'Unavailable for reporting';
                }

                return $row;
            })
            ->sortBy([
                fn ($row) => $row->reportable ? 0 : 1,
                fn ($row) => strtolower((string) ($row->equipment_name ?? '')),
            ])
            ->values();
    }

    /**
     * @return \Illuminate\Support\Collection<int, object>
     */
    public static function openReportsByEquipmentInRoom(int $roomId)
    {
        $map = collect();

        $legacyReports = DB::table('reports_table')
            ->where('report_room_id', $roomId)
            ->whereNotNull('report_equipment_id')
            ->whereIn('report_current_status', self::openStatuses())
            ->where('report_is_archived', false)
            ->orderBy('report_submitted_at', 'asc')
            ->get([
                'report_id',
                'report_equipment_id',
                'report_current_status',
                'report_submitted_at',
            ]);

        foreach ($legacyReports as $report) {
            $equipmentId = (int) $report->report_equipment_id;
            if ($equipmentId > 0 && ! $map->has($equipmentId)) {
                $map->put($equipmentId, $report);
            }
        }

        if (ReportItems::tableExists()) {
            $itemReports = DB::table('report_items_table')
                ->join(
                    'reports_table',
                    'reports_table.report_id',
                    '=',
                    'report_items_table.report_id'
                )
                ->when(
                    ReportItems::hasRoomColumn(),
                    fn ($query) => $query->whereRaw(
                        'COALESCE(report_items_table.report_item_room_id, reports_table.report_room_id) = ?',
                        [$roomId]
                    ),
                    fn ($query) => $query->where('reports_table.report_room_id', $roomId)
                )
                ->whereNotNull('report_items_table.report_item_equipment_id')
                ->whereIn('report_items_table.report_item_status', self::openStatuses())
                ->where('reports_table.report_is_archived', false)
                ->orderBy('reports_table.report_submitted_at', 'asc')
                ->get([
                    'reports_table.report_id',
                    'reports_table.report_current_status',
                    'reports_table.report_submitted_at',
                    'report_items_table.report_item_equipment_id',
                ]);

            foreach ($itemReports as $report) {
                $equipmentId = (int) $report->report_item_equipment_id;
                if ($equipmentId > 0 && ! $map->has($equipmentId)) {
                    $map->put($equipmentId, $report);
                }
            }
        }

        return $map;
    }

    /**
     * @param  iterable<int, object|array<string, mixed>>  $equipment
     * @return \Illuminate\Support\Collection<int, object|array<string, mixed>>
     */
    public static function enrichEquipmentWithOpenReports(iterable $equipment, int $roomId)
    {
        $openReports = self::openReportsByEquipmentInRoom($roomId);

        return collect($equipment)->map(function ($item) use ($openReports) {
            $equipmentId = (int) (is_array($item)
                ? ($item['equipment_id'] ?? 0)
                : ($item->equipment_id ?? 0));

            $openReport = $openReports->get($equipmentId);
            if (! $openReport) {
                return $item;
            }

            $meta = [
                'open_report_id' => (int) $openReport->report_id,
                'open_report_ticket_code' => self::ticketCode($openReport),
                'open_report_status' => (string) (
                    $openReport->report_current_status
                    ?? $openReport->report_item_status
                    ?? 'Pending'
                ),
            ];

            if (is_array($item)) {
                return array_merge($item, $meta);
            }

            foreach ($meta as $key => $value) {
                $item->{$key} = $value;
            }

            return $item;
        })->values();
    }

    public static function mergeIntoOpenReport(
        object $openReport,
        array $incoming
    ): int {
        $countColumn = Schema::hasColumn('reports_table', 'report_related_count');
        $notesColumn = Schema::hasColumn('reports_table', 'report_related_notes');

        $updates = [
            'report_updated_at' => now(),
        ];

        if (self::hasLastReportedColumn()) {
            $updates['report_last_reported_at'] = now();
        }

        if (
            ($incoming['urgency'] ?? 'Non-Urgent') === 'Urgent'
            && $openReport->report_urgency_level !== 'Urgent'
        ) {
            $updates['report_urgency_level'] = 'Urgent';
        }

        if (
            self::hasPreferredActionDateColumn()
            && ($incoming['urgency'] ?? 'Non-Urgent') !== 'Urgent'
            && ($openReport->report_urgency_level ?? 'Non-Urgent') !== 'Urgent'
        ) {
            $incomingDate = $incoming['preferred_action_date'] ?? null;
            $existingDate = $openReport->report_preferred_action_date ?? null;

            if ($incomingDate) {
                if (!$existingDate || $incomingDate < $existingDate) {
                    $updates['report_preferred_action_date'] = $incomingDate;
                }
            }
        }

        if ($countColumn) {
            $updates['report_related_count'] = max(
                1,
                (int) ($openReport->report_related_count ?? 1)
            ) + 1;
        }

        if ($notesColumn) {
            $note = trim(sprintf(
                '%s — %s reported again%s',
                now()->format('M d, Y h:i A'),
                $incoming['reporter_id'] ?? 'Unknown reporter',
                !empty($incoming['issue']) ? ': '.$incoming['issue'] : '.'
            ));

            $existing = trim((string) ($openReport->report_related_notes ?? ''));

            $updates['report_related_notes'] = $existing === ''
                ? $note
                : $existing."\n".$note;
        }

        DB::table('reports_table')
            ->where('report_id', $openReport->report_id)
            ->update($updates);

        return (int) $openReport->report_id;
    }

    public static function nonUrgentReminderGraceDays(): int
    {
        return 3;
    }

    /**
     * Earliest selectable preferred date for Non-Urgent reports (today + 2 days).
     */
    public static function preferredActionDateMinimumDaysAhead(): int
    {
        return 2;
    }

    public static function preferredActionDateMinimum(): string
    {
        return today()
            ->addDays(self::preferredActionDateMinimumDaysAhead())
            ->toDateString();
    }

    public static function preferredActionDateColumn(): string
    {
        return 'report_preferred_action_date';
    }

    public static function hasPreferredActionDateColumn(): bool
    {
        return Schema::hasColumn('reports_table', self::preferredActionDateColumn());
    }

    public static function hasLastReportedColumn(): bool
    {
        static $has = null;

        return $has ??= Schema::hasColumn('reports_table', 'report_last_reported_at');
    }

    /**
     * Latest time anyone reported this ticket (new submit or a merged re-report).
     */
    public static function lastReportedSql(string $table = 'reports_table'): string
    {
        return self::hasLastReportedColumn()
            ? "COALESCE({$table}.report_last_reported_at, {$table}.report_submitted_at)"
            : "{$table}.report_submitted_at";
    }

    public static function lastReportedAt(object $report): ?string
    {
        return $report->report_last_reported_at ?? $report->report_submitted_at ?? null;
    }

    public static function hasLoggedByColumn(): bool
    {
        return Schema::hasColumn('reports_table', 'report_logged_by');
    }

    public static function preferredActionDateRules(): array
    {
        return [
            'nullable',
            'date',
            'after_or_equal:'.self::preferredActionDateMinimum(),
        ];
    }

    public static function resolvePreferredActionDate(?string $urgency, mixed $date): ?string
    {
        if ($urgency !== 'Non-Urgent' || !self::hasPreferredActionDateColumn()) {
            return null;
        }

        $date = is_string($date) ? trim($date) : '';

        return $date === '' ? null : $date;
    }

    public static function applyNonUrgentReminderWindow($query)
    {
        $submittedPastGrace = function ($q) {
            if (!ReportSeverity::hasColumns()) {
                $q->whereDate('reports_table.report_submitted_at', '<=', today()->subDays(self::nonUrgentReminderGraceDays())->toDateString());

                return;
            }

            $q->where(function ($bySeverity) {
                $bySeverity->where(function ($low) {
                    $low->where('reports_table.report_severity', ReportSeverity::LOW)
                        ->whereDate('reports_table.report_submitted_at', '<=', today()->subDays(ReportSeverity::reminderGraceDays(ReportSeverity::LOW))->toDateString());
                })->orWhere(function ($other) {
                    $other->where(fn ($s) => $s->whereNull('reports_table.report_severity')->orWhere('reports_table.report_severity', '!=', ReportSeverity::LOW))
                        ->whereDate('reports_table.report_submitted_at', '<=', today()->subDays(ReportSeverity::reminderGraceDays(ReportSeverity::MEDIUM))->toDateString());
                });
            });
        };

        if (!self::hasPreferredActionDateColumn()) {
            return $query->where($submittedPastGrace);
        }

        return $query->where(function ($due) use ($submittedPastGrace) {
            $due->where(function ($dated) {
                $dated
                    ->whereNotNull('reports_table.report_preferred_action_date')
                    ->whereDate('reports_table.report_preferred_action_date', '<=', today());
            })->orWhere(function ($undated) use ($submittedPastGrace) {
                $undated
                    ->whereNull('reports_table.report_preferred_action_date')
                    ->where($submittedPastGrace);
            });
        });
    }

    public static function nonUrgentReminderWindowLabel(): string
    {
        if (!ReportSeverity::hasColumns()) {
            return self::nonUrgentReminderGraceDays().' days';
        }

        return ReportSeverity::reminderGraceDays(ReportSeverity::MEDIUM).' days (Medium) or '
            .ReportSeverity::reminderGraceDays(ReportSeverity::LOW).' days (Low)';
    }

    /**
     * Keep unusable equipment in inventory as For Replacement.
     * Disposal is intentional only (via Disposal module / Dispose action).
     */
    public static function markEquipmentForReplacement(int $equipmentId): void
    {
        $equipment = DB::table('equipment_table')
            ->where('equipment_id', $equipmentId)
            ->first();

        if (!$equipment) {
            return;
        }

        $currentStatus = strtolower((string) ($equipment->equipment_inventory_status ?? ''));

        if ($currentStatus === 'disposed') {
            return;
        }

        DB::table('equipment_table')
            ->where('equipment_id', $equipmentId)
            ->update([
                'equipment_inventory_status' => 'For Replacement',
                'equipment_condition_status' => 'Damaged',
            ]);
    }

    /** @deprecated Use markEquipmentForReplacement(); disposal is no longer automatic. */
    public static function moveUnusableEquipmentToDisposal(int $equipmentId, ?string $reason = null): void
    {
        self::markEquipmentForReplacement($equipmentId);
    }

    public static function backfillMissingDisposals(): void
    {
        // Intentionally empty: For Replacement stays in inventory until disposed on purpose.
    }

    /**
     * Ensure every Disposed inventory item has a disposal record so it appears in Disposal.
     */
    public static function ensureDisposedAppearInDisposalModule(): void
    {
        $disposedIds = DB::table('equipment_table')
            ->where('equipment_inventory_status', 'Disposed')
            ->pluck('equipment_id');

        if ($disposedIds->isEmpty()) {
            return;
        }

        $existing = DB::table('disposal_records_table')
            ->whereIn('disposal_equipment_id', $disposedIds)
            ->pluck('disposal_equipment_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $missing = $disposedIds
            ->map(fn ($id) => (int) $id)
            ->diff($existing)
            ->values();

        foreach ($missing as $equipmentId) {
            $equipment = DB::table('equipment_table')
                ->where('equipment_id', $equipmentId)
                ->first();

            if (!$equipment) {
                continue;
            }

            $roomName = null;
            if (!empty($equipment->equipment_room_id)) {
                $roomName = DB::table('rooms_table')
                    ->where('room_id', $equipment->equipment_room_id)
                    ->value('room_name');
            }

            DB::table('disposal_records_table')->insert([
                'disposal_equipment_id' => $equipmentId,
                'disposal_reason' => 'Equipment marked as disposed.',
                'disposal_area_location' => $roomName,
                'disposal_approved_by' => Auth::id(),
                'disposal_disposed_at' => now(),
            ]);
        }
    }

    public static function syncOpenSiblings(object $report, array $updates): void
    {
        if (empty($report->report_equipment_id) || empty($report->report_room_id)) {
            return;
        }

        unset($updates['report_related_count'], $updates['report_related_notes']);

        DB::table('reports_table')
            ->where('report_equipment_id', $report->report_equipment_id)
            ->where('report_room_id', $report->report_room_id)
            ->where('report_id', '!=', $report->report_id)
            ->whereIn('report_current_status', self::openStatuses())
            ->where('report_is_archived', false)
            ->update($updates);
    }

    /**
     * Human-friendly ticket code for display (not a DB column).
     * Example: RPT-20260901-074
     */
    public static function ticketCode(object|int|null $report, mixed $submittedAt = null): string
    {
        if (is_object($report)) {
            $id = (int) ($report->report_id ?? 0);
            $submittedAt = $report->report_submitted_at ?? $submittedAt;
        } else {
            $id = (int) ($report ?? 0);
        }

        $ymd = now()->format('Ymd');
        if (! empty($submittedAt)) {
            try {
                $ymd = \Carbon\Carbon::parse($submittedAt)->format('Ymd');
            } catch (\Throwable $e) {
                // keep today fallback
            }
        }

        return sprintf('RPT-%s-%03d', $ymd, max(0, $id));
    }

    /**
     * Extract a report_id from ticket-code or raw id search text.
     */
    public static function parseTicketSearch(?string $search): ?int
    {
        $search = trim((string) $search);
        if ($search === '') {
            return null;
        }

        if (preg_match('/^RPT-(\d{8})-(\d+)$/i', $search, $matches)) {
            return (int) $matches[2];
        }

        if (preg_match('/^#?(\d+)$/', $search, $matches)) {
            return (int) $matches[1];
        }

        return null;
    }

    /**
     * @return list<int>
     */
    public static function extractReportHashIds(?string $text): array
    {
        if (! preg_match_all('/\bReport\s*#(\d+)\b/i', (string) $text, $matches)) {
            return [];
        }

        return array_values(array_unique(array_map('intval', $matches[1])));
    }

    /**
     * Load report rows keyed by id for ticket rewriting on activity text.
     *
     * @param  iterable<object>  $activities
     * @return \Illuminate\Support\Collection<int, object>
     */
    public static function reportsForTicketRewrite(iterable $activities): \Illuminate\Support\Collection
    {
        $ids = [];
        foreach ($activities as $activity) {
            foreach (self::extractReportHashIds($activity->audit_log_description ?? null) as $id) {
                $ids[] = $id;
            }
            if (($activity->audit_log_table_name ?? '') === 'reports_table'
                && filled($activity->audit_log_reference_id ?? null)) {
                $ids[] = (int) $activity->audit_log_reference_id;
            }
        }

        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids === []) {
            return collect();
        }

        return \Illuminate\Support\Facades\DB::table('reports_table')
            ->whereIn('report_id', $ids)
            ->get(['report_id', 'report_submitted_at'])
            ->keyBy('report_id');
    }

    /**
     * Replace "Report #74" with the real ticket (RPT-…) for display. Missing/zero ids become "-".
     *
     * @param  iterable<int|string, object|string|null>  $reportsById  report_id => report row or submitted_at
     */
    public static function rewriteReportHashes(?string $text, iterable $reportsById = []): string
    {
        $text = (string) ($text ?? '');
        if ($text === '') {
            return $text;
        }

        $byId = [];
        foreach ($reportsById as $key => $row) {
            $byId[(int) (is_object($row) ? ($row->report_id ?? $key) : $key)] = $row;
        }

        $rewritten = preg_replace_callback('/\bReport\s*#(\d+)\b/i', function (array $match) use ($byId) {
            $id = (int) $match[1];
            if ($id <= 0) {
                return '-';
            }

            $row = $byId[$id] ?? null;
            if (is_object($row)) {
                return self::ticketCode($row);
            }

            return self::ticketCode($id, $row);
        }, $text);

        return $rewritten ?? $text;
    }
}
