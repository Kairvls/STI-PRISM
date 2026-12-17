<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\MaintenanceReportService;
use App\Support\ComputerSetQrCodes;
use App\Support\ComputerSets;
use App\Support\EquipmentConditions;
use App\Support\EquipmentInventoryStatuses;
use App\Support\EquipmentSchedules;
use App\Support\EquipmentTimeline;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Http\JsonResponse;

class MobileMaintenanceController extends Controller
{
    // =====================================================
    // MICROSOFT LOGIN
    // =====================================================

    public function login(Request $request)
    {

    }

    // =====================================================
    // LIST EQUIPMENT
    // =====================================================

    public function listEquipment(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $limit = min((int) $request->query('limit', 100), 200);

        $query = DB::table('equipment_table')
            ->leftJoin(
                'equipment_categories_table',
                'equipment_table.equipment_category_id',
                '=',
                'equipment_categories_table.equipment_category_id'
            )
            ->leftJoin(
                'rooms_table',
                'equipment_table.equipment_room_id',
                '=',
                'rooms_table.room_id'
            )
            ->select(
                'equipment_table.equipment_id as id',
                'equipment_table.equipment_qr_code as qr_code',
                'equipment_table.equipment_asset_tag as asset_tag',
                'equipment_table.equipment_name as name',
                'equipment_table.equipment_brand_name as brand',
                'equipment_table.equipment_model as model',
                'equipment_table.equipment_serial_number as serial_number',
                'rooms_table.room_name as room',
                'rooms_table.room_type as room_type',
                'equipment_categories_table.equipment_category_name as category',
                'equipment_table.equipment_condition_status as condition',
                'equipment_table.equipment_inventory_status as inventory_status',
                'equipment_table.equipment_warranty_expiration as warranty_expiration',
                Schema::hasColumn('equipment_table', 'equipment_is_borrowable')
                    ? 'equipment_table.equipment_is_borrowable as is_borrowable'
                    : DB::raw('0 as is_borrowable')
            )
            // Mobile only surfaces QR-tagged equipment: a generated QR code is
            // the enrollment gate for maintenance monitoring/scheduling.
            ->whereNotNull('equipment_table.equipment_qr_code')
            ->where('equipment_table.equipment_qr_code', '!=', '')
            ->orderBy('equipment_table.equipment_name');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('equipment_table.equipment_name', 'like', "%{$search}%")
                    ->orWhere('equipment_table.equipment_asset_tag', 'like', "%{$search}%")
                    ->orWhere('equipment_table.equipment_qr_code', 'like', "%{$search}%")
                    ->orWhere('rooms_table.room_name', 'like', "%{$search}%")
                    ->orWhere('equipment_table.equipment_brand_name', 'like', "%{$search}%");
            });
        }

        $equipment = $query->limit($limit)->get()->map(function ($row) {
            $reason = EquipmentSchedules::schedulabilityError($row, $row->room_type ?? null);
            $row->is_borrowable = (bool) ($row->is_borrowable ?? false);
            $row->can_schedule = $reason === null;
            $row->schedule_blocked_reason = $reason;

            return $row;
        });

        return response()->json([
            'success' => true,
            'equipment' => $equipment,
        ]);
    }

    // =====================================================
    // LIST ALL MAINTENANCE HISTORY
    // =====================================================

    public function listHistory(Request $request): JsonResponse
    {
        $limit = min((int) $request->query('limit', 50), 100);

        $history = DB::table('equipment_maintenance_history_table')
            ->leftJoin(
                'users_table',
                'equipment_maintenance_history_table.equipment_maintenance_personnel_id',
                '=',
                'users_table.user_id'
            )
            ->leftJoin(
                'equipment_table',
                'equipment_maintenance_history_table.equipment_maintenance_equipment_id',
                '=',
                'equipment_table.equipment_id'
            )
            ->leftJoin(
                'rooms_table',
                'equipment_table.equipment_room_id',
                '=',
                'rooms_table.room_id'
            )
            ->select(
                'equipment_maintenance_history_table.*',
                'users_table.user_full_name',
                'equipment_table.equipment_id',
                'equipment_table.equipment_name',
                'equipment_table.equipment_qr_code',
                'rooms_table.room_name'
            )
            // Mobile only surfaces QR-tagged equipment.
            ->whereNotNull('equipment_table.equipment_qr_code')
            ->where('equipment_table.equipment_qr_code', '!=', '')
            ->orderBy(
                'equipment_maintenance_created_at',
                'desc'
            )
            ->limit($limit)
            ->get();

        return response()->json([
            'success' => true,
            'history' => $history,
        ]);
    }

    // =====================================================
    // LIST ALL MAINTENANCE SCHEDULES
    // =====================================================

    public function listSchedules(Request $request): JsonResponse
    {
        $limit = min((int) $request->query('limit', 50), 100);

        // Keep overdue flag fresh for Active schedules past next_date.
        DB::table('maintenance_schedules_table')
            ->where('maintenance_schedule_status', 'Active')
            ->whereNotNull('maintenance_schedule_next_date')
            ->whereDate('maintenance_schedule_next_date', '<', today())
            ->update([
                'maintenance_schedule_status' => 'Overdue',
            ]);

        $schedules = DB::table('maintenance_schedules_table')
            ->leftJoin(
                'equipment_table',
                'maintenance_schedules_table.maintenance_schedule_equipment_id',
                '=',
                'equipment_table.equipment_id'
            )
            ->leftJoin(
                'rooms_table',
                'equipment_table.equipment_room_id',
                '=',
                'rooms_table.room_id'
            )
            ->select(
                'maintenance_schedules_table.*',
                'equipment_table.equipment_id',
                'equipment_table.equipment_name',
                'equipment_table.equipment_qr_code',
                'rooms_table.room_name'
            )
            // Mobile only surfaces schedules whose equipment has a QR code.
            ->whereNotNull('equipment_table.equipment_qr_code')
            ->where('equipment_table.equipment_qr_code', '!=', '')
            ->orderByRaw("
                CASE maintenance_schedule_status
                    WHEN 'Overdue' THEN 0
                    WHEN 'Active' THEN 1
                    ELSE 2
                END
            ")
            ->orderBy(
                'maintenance_schedule_next_date',
                'asc'
            )
            ->limit($limit)
            ->get();

        return response()->json([
            'success' => true,
            'schedules' => $schedules,
        ]);
    }

    // =====================================================
    // RECENT ACTIVITY (HOME DASHBOARD)
    // =====================================================

    public function recent(): JsonResponse
    {
        // Active schedules within this many days are treated as "Due soon".
        $dueSoonDays = 7;

        // Keep overdue flag fresh for Active schedules past next_date.
        DB::table('maintenance_schedules_table')
            ->where('maintenance_schedule_status', 'Active')
            ->whereNotNull('maintenance_schedule_next_date')
            ->whereDate('maintenance_schedule_next_date', '<', today())
            ->update([
                'maintenance_schedule_status' => 'Overdue',
            ]);

        // Mobile only counts QR-tagged equipment (the monitoring gate).
        $equipmentCount = DB::table('equipment_table')
            ->whereNotNull('equipment_qr_code')
            ->where('equipment_qr_code', '!=', '')
            ->count();

        $underMaintenance = DB::table('equipment_table')
            ->where('equipment_inventory_status', 'Under Maintenance')
            ->whereNotNull('equipment_qr_code')
            ->where('equipment_qr_code', '!=', '')
            ->count();

        // Only count schedules whose equipment has a QR code (mobile scope).
        $overdueSchedules = DB::table('maintenance_schedules_table')
            ->join(
                'equipment_table',
                'maintenance_schedules_table.maintenance_schedule_equipment_id',
                '=',
                'equipment_table.equipment_id'
            )
            ->where('maintenance_schedule_status', 'Overdue')
            ->whereNotNull('equipment_table.equipment_qr_code')
            ->where('equipment_table.equipment_qr_code', '!=', '')
            ->count();

        $dueSoonSchedulesCount = DB::table('maintenance_schedules_table')
            ->join(
                'equipment_table',
                'maintenance_schedules_table.maintenance_schedule_equipment_id',
                '=',
                'equipment_table.equipment_id'
            )
            ->where('maintenance_schedule_status', 'Active')
            ->whereNotNull('maintenance_schedule_next_date')
            ->whereNotNull('equipment_table.equipment_qr_code')
            ->where('equipment_table.equipment_qr_code', '!=', '')
            ->whereDate('maintenance_schedule_next_date', '>=', today())
            ->whereDate(
                'maintenance_schedule_next_date',
                '<=',
                today()->addDays($dueSoonDays)
            )
            ->count();

        $scheduleSelect = function ($query) {
            return $query
                ->leftJoin(
                    'equipment_table',
                    'maintenance_schedules_table.maintenance_schedule_equipment_id',
                    '=',
                    'equipment_table.equipment_id'
                )
                ->leftJoin(
                    'rooms_table',
                    'equipment_table.equipment_room_id',
                    '=',
                    'rooms_table.room_id'
                )
                ->select(
                    'maintenance_schedules_table.*',
                    'equipment_table.equipment_id',
                    'equipment_table.equipment_name',
                    'equipment_table.equipment_qr_code',
                    'rooms_table.room_name'
                )
                // Mobile scope: schedules for QR-tagged equipment only.
                ->whereNotNull('equipment_table.equipment_qr_code')
                ->where('equipment_table.equipment_qr_code', '!=', '');
        };

        $recentHistory = DB::table('equipment_maintenance_history_table')
            ->leftJoin(
                'users_table',
                'equipment_maintenance_history_table.equipment_maintenance_personnel_id',
                '=',
                'users_table.user_id'
            )
            ->leftJoin(
                'equipment_table',
                'equipment_maintenance_history_table.equipment_maintenance_equipment_id',
                '=',
                'equipment_table.equipment_id'
            )
            ->leftJoin(
                'rooms_table',
                'equipment_table.equipment_room_id',
                '=',
                'rooms_table.room_id'
            )
            ->select(
                'equipment_maintenance_history_table.*',
                'users_table.user_full_name',
                'equipment_table.equipment_id',
                'equipment_table.equipment_name',
                'equipment_table.equipment_qr_code',
                'rooms_table.room_name'
            )
            // Mobile scope: recent fixes for QR-tagged equipment only.
            ->whereNotNull('equipment_table.equipment_qr_code')
            ->where('equipment_table.equipment_qr_code', '!=', '')
            ->orderBy('equipment_maintenance_created_at', 'desc')
            ->limit(3)
            ->get();

        $dueSoonSchedules = $scheduleSelect(
            DB::table('maintenance_schedules_table')
        )
            ->where('maintenance_schedule_status', 'Active')
            ->whereNotNull('maintenance_schedule_next_date')
            ->whereDate('maintenance_schedule_next_date', '>=', today())
            ->whereDate(
                'maintenance_schedule_next_date',
                '<=',
                today()->addDays($dueSoonDays)
            )
            ->orderBy('maintenance_schedule_next_date', 'asc')
            ->limit(3)
            ->get();

        $upcomingSchedules = $scheduleSelect(
            DB::table('maintenance_schedules_table')
        )
            ->whereIn('maintenance_schedule_status', ['Active', 'Overdue'])
            ->orderByRaw("
                CASE maintenance_schedule_status
                    WHEN 'Overdue' THEN 0
                    ELSE 1
                END
            ")
            ->orderBy('maintenance_schedule_next_date', 'asc')
            ->limit(5)
            ->get();

        $attentionEquipment = DB::table('equipment_table')
            ->leftJoin(
                'rooms_table',
                'equipment_table.equipment_room_id',
                '=',
                'rooms_table.room_id'
            )
            ->leftJoin(
                'equipment_categories_table',
                'equipment_table.equipment_category_id',
                '=',
                'equipment_categories_table.equipment_category_id'
            )
            ->select(
                'equipment_table.equipment_id as id',
                'equipment_table.equipment_qr_code as qr_code',
                'equipment_table.equipment_asset_tag as asset_tag',
                'equipment_table.equipment_name as name',
                'equipment_table.equipment_brand_name as brand',
                'equipment_table.equipment_model as model',
                'equipment_table.equipment_serial_number as serial_number',
                'rooms_table.room_name as room',
                'rooms_table.room_type as room_type',
                'equipment_categories_table.equipment_category_name as category',
                'equipment_table.equipment_condition_status as condition',
                'equipment_table.equipment_inventory_status as inventory_status',
                'equipment_table.equipment_warranty_expiration as warranty_expiration',
                Schema::hasColumn('equipment_table', 'equipment_is_borrowable')
                    ? 'equipment_table.equipment_is_borrowable as is_borrowable'
                    : DB::raw('0 as is_borrowable')
            )
            ->whereIn('equipment_inventory_status', [
                'Under Maintenance',
                'For Replacement',
            ])
            ->whereNotNull('equipment_table.equipment_qr_code')
            ->where('equipment_table.equipment_qr_code', '!=', '')
            // Most-recent first (newest-added as recency proxy).
            ->orderByDesc('equipment_table.equipment_created_at')
            ->orderByDesc('equipment_table.equipment_id')
            ->limit(3)
            ->get();

        return response()->json([
            'success' => true,
            'summary' => [
                'equipment_count' => $equipmentCount,
                'under_maintenance' => $underMaintenance,
                'overdue_schedules' => $overdueSchedules,
                'due_soon_schedules' => $dueSoonSchedulesCount,
                'due_soon_days' => $dueSoonDays,
            ],
            'recent_history' => $recentHistory,
            'due_soon_schedules' => $dueSoonSchedules,
            'upcoming_schedules' => $upcomingSchedules,
            'attention_equipment' => $attentionEquipment,
        ]);
    }

    // =====================================================
    // GET EQUIPMENT BY QR
    // =====================================================

    public function equipment($qr): JsonResponse
    {
        $qr = $this->normalizeQrCode((string) $qr);

        // Computer-set QR → members (parity with web equipmentByQr).
        $computerSet = $this->findComputerSetByQr($qr);
        if ($computerSet) {
            $members = ComputerSets::members((int) $computerSet->computer_set_id)
                ->map(fn ($m) => $this->mapSetMemberToEquipment($m))
                ->values();

            return response()->json([
                'success' => true,
                'type' => 'computer_set',
                'computer_set' => [
                    'id' => (int) $computerSet->computer_set_id,
                    'tag' => $computerSet->computer_set_tag ?? null,
                    'name' => $computerSet->computer_set_name ?? null,
                    'qr_code' => $computerSet->computer_set_qr_code ?? null,
                    'room_id' => $computerSet->computer_set_room_id ?? null,
                    'room' => $computerSet->room_name ?? null,
                    'status' => $computerSet->computer_set_status ?? null,
                ],
                'members' => $members,
            ]);
        }

        // =====================================================
        // FIND EQUIPMENT USING QR CODE
        // =====================================================

        $equipment = DB::table('equipment_table')

            ->leftJoin(
                'equipment_categories_table',
                'equipment_table.equipment_category_id',
                '=',
                'equipment_categories_table.equipment_category_id'
            )

            ->leftJoin(
                'rooms_table',
                'equipment_table.equipment_room_id',
                '=',
                'rooms_table.room_id'
            )

            ->whereRaw(
                'LOWER(equipment_table.equipment_qr_code) = ?',
                [mb_strtolower($qr)]
            )

            ->select(
                'equipment_table.*',
                'equipment_categories_table.equipment_category_name',
                'rooms_table.room_name',
                'rooms_table.room_type'
            )

            ->first();

        // =====================================================
        // EQUIPMENT NOT FOUND
        // =====================================================

        if (!$equipment) {

            return response()->json([
                'success' => false,
                'message' => 'Equipment not found.'
            ], 404);

        }

        // =====================================================
        // GET MAINTENANCE SCHEDULE
        // =====================================================

        $schedule = DB::table('maintenance_schedules_table')

            ->where(
                'maintenance_schedule_equipment_id',
                $equipment->equipment_id
            )

            ->first();

        // =====================================================
        // GET RECENT MAINTENANCE HISTORY
        // =====================================================

        $history = DB::table('equipment_maintenance_history_table')

            ->where(
                'equipment_maintenance_equipment_id',
                $equipment->equipment_id
            )

            ->orderBy(
                'equipment_maintenance_created_at',
                'desc'
            )

            ->limit(5)

            ->get();

        // =====================================================
        // RETURN COMPLETE EQUIPMENT PROFILE
        // =====================================================

        return response()->json([

            'success' => true,

            'type' => 'equipment',

            'equipment' => [

                'id' => $equipment->equipment_id,

                'qr_code' => $equipment->equipment_qr_code,

                'asset_tag' => $equipment->equipment_asset_tag,

                'name' => $equipment->equipment_name,

                'brand' => $equipment->equipment_brand_name,

                'model' => $equipment->equipment_model,

                'serial_number' => $equipment->equipment_serial_number,

                'room' => $equipment->room_name,

                'room_type' => $equipment->room_type ?? null,

                'is_borrowable' => (bool) ($equipment->equipment_is_borrowable ?? false),

                'can_schedule' => EquipmentSchedules::schedulabilityError($equipment, $equipment->room_type ?? null) === null,

                'schedule_blocked_reason' => EquipmentSchedules::schedulabilityError($equipment, $equipment->room_type ?? null),

                'category' => $equipment->equipment_category_name,

                'condition' => $equipment->equipment_condition_status,

                'inventory_status' => $equipment->equipment_inventory_status,

                'purchase_date' => $equipment->equipment_purchase_date,

                'warranty_expiration' => $equipment->equipment_warranty_expiration,

            ],

            'schedule' => $schedule,

            'recent_history' => $history,

        ]);
    }

    /**
     * Mark a schedule cycle complete (parity with web completeSchedule).
     * Writes a history row and advances next_date for recurring frequencies.
     */
    public function completeSchedule(Request $request, $scheduleId): JsonResponse
    {
        $validated = $request->validate([
            'findings' => ['required', 'string'],
            'repair_action' => ['required', 'string'],
            'maintenance_status' => ['required', 'string', 'max:100'],
            'replacement_remarks' => ['nullable', 'string'],
            'proof_image' => ['nullable', 'image', 'max:4096'],
        ]);

        $schedule = DB::table('maintenance_schedules_table')
            ->where('maintenance_schedule_id', (int) $scheduleId)
            ->first();

        if (! $schedule) {
            return response()->json([
                'success' => false,
                'message' => 'Maintenance schedule not found.',
            ], 404);
        }

        $blockedReason = EquipmentSchedules::cannotMarkCompleteReason($schedule);
        if ($blockedReason !== null) {
            return response()->json([
                'success' => false,
                'code' => 'not_completable',
                'message' => $blockedReason,
            ], 422);
        }

        $proofImage = null;
        if ($request->hasFile('proof_image')) {
            $proofImage = $request->file('proof_image')->store('maintenance-proofs', 'public');
        }

        DB::transaction(function () use ($validated, $schedule, $proofImage) {
            $history = [
                'equipment_maintenance_equipment_id' => $schedule->maintenance_schedule_equipment_id,
                'equipment_maintenance_personnel_id' => Auth::id(),
                'equipment_maintenance_findings' => $validated['findings'],
                'equipment_maintenance_repair_action' => $validated['repair_action'],
                'equipment_maintenance_status' => $validated['maintenance_status'],
                'equipment_maintenance_completed_at' => now(),
                'equipment_maintenance_created_at' => now(),
            ];

            if (Schema::hasColumn('equipment_maintenance_history_table', 'equipment_maintenance_replacement_remarks')
                && filled($validated['replacement_remarks'] ?? null)) {
                $history['equipment_maintenance_replacement_remarks'] = $validated['replacement_remarks'];
            }

            if ($proofImage !== null
                && Schema::hasColumn('equipment_maintenance_history_table', 'equipment_maintenance_proof_image')) {
                $history['equipment_maintenance_proof_image'] = $proofImage;
            }

            DB::table('equipment_maintenance_history_table')->insert($history);

            DB::table('maintenance_schedules_table')
                ->where('maintenance_schedule_id', $schedule->maintenance_schedule_id)
                ->update(EquipmentSchedules::completionUpdatePayload($schedule));

            $eq = DB::table('equipment_table')
                ->where('equipment_id', $schedule->maintenance_schedule_equipment_id)
                ->first();
            if (
                $eq
                && (string) ($eq->equipment_inventory_status ?? '') === \App\Support\EquipmentInventoryStatuses::UNDER_MAINTENANCE
                && ! in_array((string) ($validated['maintenance_status'] ?? ''), ['For Replacement', 'Needs Replacement', 'Damaged', 'Critical', 'Condemned'], true)
            ) {
                $hasOpenReport = Schema::hasTable('reports_table') && DB::table('reports_table')
                    ->where('report_equipment_id', $eq->equipment_id)
                    ->whereIn('report_current_status', \App\Support\ReportGrouping::openStatuses())
                    ->exists();
                if (! $hasOpenReport) {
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
                        'maintenance_schedule',
                        'Preventive maintenance schedule #'.$schedule->maintenance_schedule_id.' completed via mobile'
                    );
                }
            }
        });

        $fresh = DB::table('maintenance_schedules_table')
            ->where('maintenance_schedule_id', $schedule->maintenance_schedule_id)
            ->first();

        return response()->json([
            'success' => true,
            'message' => 'Maintenance marked complete.',
            'schedule' => $fresh,
        ]);
    }

    private function normalizeQrCode(string $qr): string
    {
        $qr = trim(urldecode($qr));
        if (str_contains($qr, '/')) {
            $qr = basename(parse_url($qr, PHP_URL_PATH) ?: $qr);
        }

        return trim($qr);
    }

    private function findComputerSetByQr(string $qr): ?object
    {
        if ($qr === '' || ! ComputerSetQrCodes::ready()) {
            return null;
        }

        $set = ComputerSetQrCodes::findByCode($qr);
        if ($set) {
            return $set;
        }

        return DB::table('computer_sets_table as cs')
            ->leftJoin('rooms_table as r', 'r.room_id', '=', 'cs.computer_set_room_id')
            ->whereRaw('LOWER(cs.computer_set_qr_code) = ?', [mb_strtolower($qr)])
            ->select('cs.*', 'r.room_name')
            ->first();
    }

    private function mapSetMemberToEquipment(object $m): array
    {
        return [
            'id' => (int) $m->equipment_id,
            'qr_code' => $m->equipment_qr_code ?? null,
            'asset_tag' => $m->equipment_asset_tag ?? null,
            'name' => $m->equipment_name ?? 'Equipment',
            'brand' => $m->equipment_brand_name ?? null,
            'model' => $m->equipment_model ?? null,
            'serial_number' => $m->equipment_serial_number ?? null,
            'room' => $m->equipment_room_name ?? null,
            'room_id' => $m->equipment_room_id ?? null,
            'category' => $m->equipment_category_name ?? null,
            'condition' => $m->equipment_condition_status ?? null,
            'inventory_status' => $m->equipment_inventory_status ?? null,
            'member_role' => $m->member_role ?? null,
            'needs_replacement' => (bool) ($m->needs_replacement ?? false),
        ];
    }

    // =====================================================
    // FULL EQUIPMENT PROFILE (view-only, mirrors web asset details)
    // =====================================================

    public function equipmentProfile($id): JsonResponse
    {
        $timeline = EquipmentTimeline::forEquipment((int) $id);
        $profile = $timeline['equipment'] ?? null;

        if (! $profile) {
            return response()->json([
                'success' => false,
                'message' => 'Equipment not found.',
            ], 404);
        }

        $events = collect($timeline['events'] ?? []);
        $transfers = $events->where('type', 'transfer')->values();
        $maintenance = $events->where('type', 'maintenance')->values();
        $disposal = $events->where('type', 'disposal')->first();

        $roomId = DB::table('equipment_table')
            ->where('equipment_id', (int) $id)
            ->value('equipment_room_id');

        $deployedAt = $profile['acquired_date'] ?: $profile['created_at'];
        if ($roomId && Schema::hasTable('equipment_transfer_history_table')) {
            $intoCurrent = DB::table('equipment_transfer_history_table')
                ->where('equipment_id', (int) $id)
                ->where('to_room_id', $roomId)
                ->orderByDesc('created_at')
                ->value('created_at');
            if ($intoCurrent) {
                $deployedAt = $intoCurrent;
            }
        }

        return response()->json([
            'success' => true,
            'equipment' => $profile,
            'lifecycle' => [
                'deployed_at' => $deployedAt,
                'last_moved_at' => data_get($transfers->first(), 'occurred_at'),
                'last_maintenance_at' => data_get($maintenance->first(), 'occurred_at'),
                'disposed_at' => data_get($disposal, 'occurred_at'),
            ],
            'events' => $events->all(),
            'counts' => $timeline['counts'] ?? [],
        ]);
    }

    // =====================================================
    // UPDATE EQUIPMENT
    // =====================================================

    public function updateEquipment(Request $request, $id): JsonResponse
    {
        // =====================================================
        // VALIDATE REQUEST
        // =====================================================

        $validated = $request->validate([

            'asset_tag' => [
                'nullable',
                'string',
                'max:'.\App\Support\InputLimits::ASSET_TAG,
            ],

            'brand_name' => [
                'nullable',
                'string',
                \App\Support\InputLimits::name(),
            ],

            'model' => [
                'nullable',
                'string',
                \App\Support\InputLimits::name(),
            ],

            'serial_number' => [
                'nullable',
                'string',
                'max:'.\App\Support\InputLimits::SERIAL,
            ],

            'condition_status' => [
                'required',
                \App\Support\EquipmentConditions::ruleIn(),
            ],

            'inventory_status' => [
                'required',
                \App\Support\EquipmentInventoryStatuses::ruleIn(),
            ],

            'current_location' => [
                'nullable',
                'string',
                'max:'.\App\Support\InputLimits::LOCATION,
            ],

        ]);

        // =====================================================
        // CHECK IF EQUIPMENT EXISTS
        // =====================================================

        $equipment = DB::table('equipment_table')

            ->where(
                'equipment_id',
                $id
            )

            ->first();

        if (!$equipment) {

            return response()->json([

                'success' => false,

                'message' => 'Equipment not found.'

            ], 404);

        }

        $alreadyDisposed = ($equipment->equipment_inventory_status ?? '') === EquipmentInventoryStatuses::DISPOSED;

        if ($alreadyDisposed) {
            $validated['condition_status'] = $equipment->equipment_condition_status;
            $validated['inventory_status'] = $equipment->equipment_inventory_status;
        } elseif (
            ($validated['condition_status'] ?? '') === EquipmentConditions::DISPOSED
            || ($validated['inventory_status'] ?? '') === EquipmentInventoryStatuses::DISPOSED
            || ! in_array($validated['condition_status'], EquipmentConditions::ASSIGNABLE, true)
            || ! in_array($validated['inventory_status'], EquipmentInventoryStatuses::ASSIGNABLE, true)
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Disposal is handled in Equipment Disposal. Set the condition to Defective or Damaged, then dispose it there.',
            ], 422);
        }

        // =====================================================
        // UPDATE EQUIPMENT
        // =====================================================

        DB::table('equipment_table')

            ->where(
                'equipment_id',
                $id
            )

            ->update([

                'equipment_asset_tag'
                    => array_key_exists('asset_tag', $validated) ? $validated['asset_tag'] : $equipment->equipment_asset_tag,

                'equipment_brand_name'
                    => array_key_exists('brand_name', $validated) ? $validated['brand_name'] : $equipment->equipment_brand_name,

                'equipment_model'
                    => array_key_exists('model', $validated) ? $validated['model'] : $equipment->equipment_model,

                'equipment_serial_number'
                    => array_key_exists('serial_number', $validated) ? $validated['serial_number'] : $equipment->equipment_serial_number,

                'equipment_condition_status'
                    => $validated['condition_status'],

                'equipment_inventory_status'
                    => $validated['inventory_status'],

                'equipment_current_location'
                    => array_key_exists('current_location', $validated) ? $validated['current_location'] : $equipment->equipment_current_location,

            ]);

        // =====================================================
        // RETURN UPDATED EQUIPMENT
        // =====================================================

        $updatedEquipment = DB::table('equipment_table')

            ->where(
                'equipment_id',
                $id
            )

            ->first();

        return response()->json([

            'success' => true,

            'message' => 'Equipment updated successfully.',

            'equipment' => $updatedEquipment,

        ]);
    }

    // =====================================================
    // GET MAINTENANCE HISTORY
    // =====================================================

    public function history($equipmentId): JsonResponse
    {
        $history = DB::table('equipment_maintenance_history_table')

            ->leftJoin(
                'users_table',
                'equipment_maintenance_history_table.equipment_maintenance_personnel_id',
                '=',
                'users_table.user_id'
            )

            ->where(
                'equipment_maintenance_equipment_id',
                $equipmentId
            )

            ->select(

                'equipment_maintenance_history_table.*',

                'users_table.user_full_name'

            )

            ->orderBy(
                'equipment_maintenance_created_at',
                'desc'
            )

            ->get();

        return response()->json([

            'success' => true,

            'history' => $history

        ]);
    }

    // =====================================================
    // STORE MAINTENANCE HISTORY
    // =====================================================

    public function storeHistory(Request $request): JsonResponse
    {
        // =====================================================
        // VALIDATE REQUEST
        // =====================================================

        $validated = $request->validate([

            'equipment_id' => [
                'required',
                'exists:equipment_table,equipment_id'
            ],

            'personnel_id' => [
                'nullable',
                'integer',
            ],

            'report_id' => [
                'nullable',
                'exists:reports_table,report_id'
            ],

            'findings' => [
                'required',
                'string'
            ],

            'repair_action' => [
                'nullable',
                'string'
            ],

            'replacement_remarks' => [
                'nullable',
                'string'
            ],

            'parts_used' => [
                'nullable',
                'string',
                'max:1000',
            ],

            'repair_cost' => [
                'nullable',
                'numeric',
                'min:0',
                'max:'.\App\Support\InputLimits::COST,
            ],

            'downtime_hours' => [
                'nullable',
                'numeric',
                'min:0',
                'max:'.\App\Support\InputLimits::HOURS,
            ],

            'condition_status' => [
                'nullable',
                \Illuminate\Validation\Rule::in(EquipmentConditions::ASSIGNABLE),
            ],

            'status' => [
                'required',
                'in:Pending,Processing,Resolved,For Replacement'
            ],

            'proof_image' => [
                'nullable',
                'image',
                'max:5120'
            ],

        ]);

        // =====================================================
        // UPLOAD PROOF IMAGE
        // =====================================================

        $proofImage = null;

        if ($request->hasFile('proof_image')) {

            $proofImage = $request
                ->file('proof_image')
                ->store(
                    'maintenance-history',
                    'public'
                );

        }

        // =====================================================
        // SAVE MAINTENANCE HISTORY
        // =====================================================

        $equipment = DB::table('equipment_table')
            ->where('equipment_id', (int) $validated['equipment_id'])
            ->first();
        if (! $equipment) {
            return response()->json(['success' => false, 'message' => 'Equipment not found.'], 404);
        }
        if (in_array((string) ($equipment->equipment_inventory_status ?? ''), ['Disposed', 'Pending Disposal'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot record maintenance history for disposed or pending-disposal equipment.',
            ], 422);
        }

        $actorId = (int) (Auth::id() ?: 0);

        DB::transaction(function () use ($validated, $equipment, $proofImage, $actorId) {
            $historyRow = [
                'equipment_maintenance_equipment_id' => $validated['equipment_id'],
                'equipment_maintenance_report_id' => $validated['report_id'] ?? null,
                'equipment_maintenance_personnel_id' => $actorId ?: null,
                'equipment_maintenance_findings' => $validated['findings'],
                'equipment_maintenance_repair_action' => $validated['repair_action'] ?? null,
                'equipment_maintenance_replacement_remarks' => $validated['replacement_remarks'] ?? null,
                'equipment_maintenance_status' => $validated['status'],
                'equipment_maintenance_completed_at' => now(),
                'equipment_maintenance_created_at' => now(),
                'equipment_maintenance_proof_image' => $proofImage,
            ];

            if (Schema::hasColumn('equipment_maintenance_history_table', 'equipment_maintenance_parts_used')) {
                $historyRow['equipment_maintenance_parts_used'] = isset($validated['parts_used']) && trim((string) $validated['parts_used']) !== ''
                    ? trim((string) $validated['parts_used'])
                    : null;
            }
            if (Schema::hasColumn('equipment_maintenance_history_table', 'equipment_maintenance_repair_cost')) {
                $historyRow['equipment_maintenance_repair_cost'] = isset($validated['repair_cost']) && $validated['repair_cost'] !== ''
                    ? round((float) $validated['repair_cost'], 2)
                    : null;
            }
            if (Schema::hasColumn('equipment_maintenance_history_table', 'equipment_maintenance_downtime_hours')) {
                $historyRow['equipment_maintenance_downtime_hours'] = isset($validated['downtime_hours']) && $validated['downtime_hours'] !== ''
                    ? round((float) $validated['downtime_hours'], 2)
                    : null;
            }

            DB::table('equipment_maintenance_history_table')->insert($historyRow);

            $conditionStatus = ! empty($validated['condition_status'])
                ? (string) $validated['condition_status']
                : match ($validated['status']) {
                    'Resolved' => 'Good',
                    'Processing' => 'Under Maintenance',
                    'Pending' => 'Under Maintenance',
                    'For Replacement' => 'Damaged',
                };

            $inventoryStatus = $validated['status'] === 'For Replacement'
                ? EquipmentInventoryStatuses::FOR_REPLACEMENT
                : (! empty($validated['condition_status'])
                    ? EquipmentConditions::syncInventoryStatus($conditionStatus)
                    : match ($validated['status']) {
                        'Resolved' => EquipmentInventoryStatuses::ACTIVE,
                        'Processing' => EquipmentInventoryStatuses::UNDER_MAINTENANCE,
                        default => EquipmentInventoryStatuses::UNDER_MAINTENANCE,
                    });

            $eqUpdates = ['equipment_condition_status' => $conditionStatus];
            $currentInventoryStatus = (string) ($equipment->equipment_inventory_status ?? '');
            if ($currentInventoryStatus !== EquipmentInventoryStatuses::BORROWED
                && ! ($validated['status'] !== 'For Replacement' && in_array($currentInventoryStatus, [
                    EquipmentInventoryStatuses::FOR_REPLACEMENT,
                    EquipmentInventoryStatuses::REPLACED,
                ], true))
            ) {
                $eqUpdates['equipment_inventory_status'] = $inventoryStatus;
            }

            DB::table('equipment_table')
                ->where('equipment_id', $validated['equipment_id'])
                ->update($eqUpdates);

            \App\Support\EquipmentConditionHistory::record(
                (int) $validated['equipment_id'],
                $equipment->equipment_condition_status ?? null,
                $conditionStatus,
                'maintenance',
                $validated['findings']
            );
        });

        return response()->json([
            'success' => true,
            'message' => 'Maintenance record saved successfully.',
        ], 201);
    }

    // =====================================================
    // GET MAINTENANCE SCHEDULE
    // =====================================================

    public function schedule($equipmentId): JsonResponse
    {
        // =====================================================
        // GET MAINTENANCE SCHEDULES
        // =====================================================

        $schedules = DB::table('maintenance_schedules_table')

            ->where(
                'maintenance_schedule_equipment_id',
                $equipmentId
            )

            ->orderBy(
                'maintenance_schedule_next_date',
                'asc'
            )

            ->get();

        // =====================================================
        // NO SCHEDULE FOUND
        // =====================================================

        if ($schedules->isEmpty()) {

            return response()->json([

                'success' => false,

                'message' => 'No maintenance schedule found.'

            ], 404);

        }

        // =====================================================
        // RETURN MAINTENANCE SCHEDULES
        // =====================================================

        return response()->json([

            'success' => true,

            'schedules' => $schedules

        ]);
    }

    // =====================================================
    // CREATE MAINTENANCE SCHEDULE
    // =====================================================

    public function storeSchedule(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'equipment_id' => [
                'required',
                'integer',
                'exists:equipment_table,equipment_id',
            ],
            'title' => [
                'required',
                'string',
                'max:255',
            ],
            'description' => [
                'nullable',
                'string',
            ],
            'frequency' => [
                'required',
                'string',
                'max:100',
            ],
            'next_date' => [
                'required',
                'date',
                'after_or_equal:today',
            ],
        ], [
            'next_date.after_or_equal' => 'Next maintenance date cannot be in the past.',
        ]);

        $targetEquipment = DB::table('equipment_table')
            ->leftJoin('rooms_table', 'equipment_table.equipment_room_id', '=', 'rooms_table.room_id')
            ->where('equipment_table.equipment_id', (int) $validated['equipment_id'])
            ->select('equipment_table.*', 'rooms_table.room_type')
            ->first();

        $schedError = $targetEquipment
            ? EquipmentSchedules::schedulabilityError($targetEquipment, $targetEquipment->room_type ?? null)
            : 'Equipment not found.';
        if ($schedError !== null) {
            return response()->json([
                'success' => false,
                'message' => $schedError,
            ], 422);
        }

        $dupError = EquipmentSchedules::duplicateScheduleError(
            (int) $validated['equipment_id'],
            (string) $validated['title'],
            (string) $validated['frequency'],
            (string) $validated['next_date']
        );
        if ($dupError !== null) {
            return response()->json([
                'success' => false,
                'message' => $dupError,
            ], 422);
        }

        $scheduleId = DB::table('maintenance_schedules_table')->insertGetId([
            'maintenance_schedule_equipment_id' => $validated['equipment_id'],
            'maintenance_schedule_title' => $validated['title'],
            'maintenance_schedule_description' => $validated['description'] ?? null,
            'maintenance_schedule_frequency' => $validated['frequency'],
            'maintenance_schedule_next_date' => $validated['next_date'],
            'maintenance_schedule_status' => 'Active',
        ]);

        $schedule = DB::table('maintenance_schedules_table')
            ->where('maintenance_schedule_id', $scheduleId)
            ->first();

        return response()->json([
            'success' => true,
            'message' => 'Maintenance schedule created successfully.',
            'schedule' => $schedule,
        ], 201);
    }

    // =====================================================
    // UPDATE MAINTENANCE SCHEDULE
    // =====================================================

    public function updateSchedule(Request $request, $scheduleId): JsonResponse
    {
        // =====================================================
        // VALIDATE REQUEST
        // =====================================================

        $validated = $request->validate([

            'title' => [
                'required',
                'string',
                'max:255'
            ],

            'description' => [
                'nullable',
                'string'
            ],

            'frequency' => [
                'required',
                'string',
                'max:100'
            ],

            'next_date' => [
                'required',
                'date'
            ],

            'last_date' => [
                'nullable',
                'date'
            ],

            'status' => [
                'required',
                'in:Active,Completed,Overdue'
            ],

        ]);

        // =====================================================
        // CHECK IF SCHEDULE EXISTS
        // =====================================================

        $schedule = DB::table('maintenance_schedules_table')
            ->where('maintenance_schedule_id', $scheduleId)
            ->first();

        if (! $schedule) {
            return response()->json([
                'success' => false,
                'message' => 'Maintenance schedule not found.',
            ], 404);
        }

        $existingNextDate = $schedule->maintenance_schedule_next_date
            ? \Carbon\Carbon::parse($schedule->maintenance_schedule_next_date)->toDateString()
            : null;
        $newNextDate = \Carbon\Carbon::parse($validated['next_date'])->toDateString();

        if (
            $newNextDate !== $existingNextDate
            && \Carbon\Carbon::parse($newNextDate)->startOfDay()->lt(now()->startOfDay())
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Next maintenance date cannot be in the past.',
                'errors' => [
                    'next_date' => ['Next maintenance date cannot be in the past.'],
                ],
            ], 422);
        }

        $nextStatus = (string) $validated['status'];
        if (
            in_array($nextStatus, ['Overdue', 'Pending'], true)
            && \Carbon\Carbon::parse($newNextDate)->startOfDay()->gte(now()->startOfDay())
        ) {
            $nextStatus = 'Active';
        }

        if (in_array($nextStatus, ['Active', 'Overdue'], true)) {
            $dupError = EquipmentSchedules::duplicateScheduleError(
                (int) $schedule->maintenance_schedule_equipment_id,
                (string) $validated['title'],
                (string) $validated['frequency'],
                $newNextDate,
                (int) $scheduleId
            );
            if ($dupError !== null) {
                return response()->json([
                    'success' => false,
                    'message' => $dupError,
                ], 422);
            }
        }

        // =====================================================
        // UPDATE SCHEDULE(S)
        // =====================================================

        DB::table('maintenance_schedules_table')
            ->where('maintenance_schedule_id', $scheduleId)
            ->update([
                'maintenance_schedule_title' => $validated['title'],
                'maintenance_schedule_description' => $validated['description'] ?? null,
                'maintenance_schedule_frequency' => $validated['frequency'],
                'maintenance_schedule_next_date' => $newNextDate,
                'maintenance_schedule_last_date' => $validated['last_date'] ?? null,
                'maintenance_schedule_status' => $nextStatus,
            ]);

        $updatedSchedule = DB::table('maintenance_schedules_table')
            ->where('maintenance_schedule_id', $scheduleId)
            ->first();

        // =====================================================
        // RETURN RESPONSE
        // =====================================================

        return response()->json([
            'success' => true,
            'message' => 'Maintenance schedule updated successfully.',
            'schedule' => $updatedSchedule,
        ]);
    }

    // =====================================================
    // LIST MAINTENANCE REPORTS
    // =====================================================

    public function listReports(Request $request, MaintenanceReportService $reports): JsonResponse
    {
        $payload = $reports->listReports([
            'search' => $request->query('search'),
            'status' => $request->query('status'),
            'urgency' => $request->query('urgency'),
            'sort' => $request->query('sort'),
            'archive' => $request->boolean('archive'),
            'limit' => $request->query('limit', 50),
        ]);

        return response()->json($payload);
    }

    // =====================================================
    // SHOW MAINTENANCE REPORT
    // =====================================================

    public function showReport(int $id, MaintenanceReportService $reports): JsonResponse
    {
        $payload = $reports->getReport($id);

        if (! ($payload['success'] ?? false)) {
            return response()->json($payload, 404);
        }

        return response()->json($payload);
    }

    // =====================================================
    // CHECK REPLACEMENT STOCK CANDIDATES FOR REPORT
    // =====================================================

    public function replacementStock(Request $request, int $id): JsonResponse
    {
        $report = DB::table('reports_table')->where('report_id', $id)->first();
        if (! $report || $report->report_is_archived) {
            return response()->json(['message' => 'Report not found.'], 404);
        }

        \App\Support\ReportItems::ensureLegacyItem($report);

        $selected = collect((array) $request->input('item_ids', []))
            ->map(fn ($itemId) => (int) $itemId)
            ->filter()
            ->all();

        $items = \App\Support\ReportItems::forReport($id)
            ->filter(fn ($item) => in_array($item->report_item_status, \App\Support\ReportItems::openStatuses(), true))
            ->when($selected !== [], fn ($items) => $items->whereIn('report_item_id', $selected))
            ->values();

        return response()->json(\App\Support\ReplacementStock::summary($items));
    }

    // =====================================================
    // UPDATE MAINTENANCE REPORT STATUS
    // =====================================================

    public function updateReportStatus(
        Request $request,
        int $id,
        MaintenanceReportService $reports
    ): JsonResponse {
        $rawItemStatuses = collect($request->input('item_statuses', []))
            ->mapWithKeys(fn ($val, $key) => [(int) $key => trim((string) $val)])
            ->filter(fn ($val, $key) => $key > 0 && $val !== '');
        $hasPerItemStatuses = $rawItemStatuses->isNotEmpty();

        $validated = $request->validate([
            'status' => [
                \Illuminate\Validation\Rule::requiredIf(! $hasPerItemStatuses),
                'nullable',
                \App\Support\ReportStatuses::updateRuleIn(),
            ],
            'item_statuses' => 'nullable|array',
            'item_statuses.*' => [
                'nullable',
                'string',
                \Illuminate\Validation\Rule::in([
                    \App\Support\ReportStatuses::PROCESSING,
                    \App\Support\ReportStatuses::WAITING_FOR_PARTS,
                    \App\Support\ReportStatuses::RESOLVED,
                    \App\Support\ReportStatuses::FOR_REPLACEMENT,
                ]),
            ],
            'remarks' => 'nullable|string|'.\App\Support\InputLimits::notes(),
            'proof_image' => 'nullable|image|max:5120',
            'report_item_ids' => 'nullable|array',
            'report_item_ids.*' => 'integer',
            'replacement_choice' => 'nullable|array',
            'replacement_choice.*' => 'nullable|string|max:20',
        ]);

        $imagePath = null;

        if ($request->hasFile('proof_image')) {
            $imagePath = $request
                ->file('proof_image')
                ->store('maintenance-proofs', 'public');
        }

        $payload = $reports->updateStatus(
            $id,
            (int) $request->user()->user_id,
            [
                'status' => $validated['status'] ?? null,
                'item_statuses' => $rawItemStatuses->all(),
                'remarks' => $validated['remarks'] ?? null,
                'report_item_ids' => $validated['report_item_ids'] ?? [],
                'replacement_choice' => $validated['replacement_choice'] ?? [],
            ],
            $imagePath,
            \App\Support\RoleAccess::isAdmin($request->user())
        );

        $status = ($payload['success'] ?? false) ? 200 : 422;

        return response()->json($payload, $status);
    }
}