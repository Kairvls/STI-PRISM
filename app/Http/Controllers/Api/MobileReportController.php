<?php

namespace App\Http\Controllers\Api;

use App\Support\BorrowReportConflicts;
use App\Support\ComputerSetQrCodes;
use App\Support\ComputerSets;
use App\Support\Custodians;
use App\Support\IssueChecks;
use App\Support\MobileSubmissions;
use App\Support\PropertyAssignments;
use App\Support\ReportGrouping;
use App\Support\ReportItems;
use App\Support\ReporterPins;
use App\Support\ReporterReportMail;
use App\Support\ReportSeverity;
use App\Support\RoomCategories;
use App\Support\SuggestedIssues;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Log;

class MobileReportController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | GET ROOMS
    |--------------------------------------------------------------------------
    */

    public function rooms()
    {
        $equipmentCountSub = ReportGrouping::applyLocationEquipmentFilters(
            DB::table('equipment_table')
                ->select('equipment_room_id', DB::raw('COUNT(*) as equipment_count'))
                ->whereNotNull('equipment_room_id')
                ->groupBy('equipment_room_id')
        );

        $rooms = DB::table('rooms_table')
            ->where('rooms_table.room_type', '!=', RoomCategories::STORAGE_TYPE)
            ->when(
                Schema::hasColumn('rooms_table', 'room_is_archived'),
                fn ($query) => $query->where('rooms_table.room_is_archived', false)
            )

            ->leftJoin(
                'floors_table',
                'rooms_table.room_floor_id',
                '=',
                'floors_table.floor_id'
            )

            ->leftJoinSub(
                $equipmentCountSub,
                'room_equipment_counts',
                'rooms_table.room_id',
                '=',
                'room_equipment_counts.equipment_room_id'
            )

            ->select(

                'rooms_table.room_id',

                DB::raw("
                    CONCAT(
                        floors_table.floor_level,
                        ' - ',
                        rooms_table.room_name
                    ) AS location
                "),

                DB::raw('COALESCE(room_equipment_counts.equipment_count, 0) as equipment_count')

            )

            ->orderBy('floors_table.floor_level')

            ->orderBy('rooms_table.room_name')

            ->get();

        return response()->json($rooms);
    }

    /*
    |--------------------------------------------------------------------------
    | GET EQUIPMENT BY ROOM
    |--------------------------------------------------------------------------
    */

    public function equipment($roomId)
    {
        $roomId = (int) $roomId;
        $roomType = DB::table('rooms_table')->where('room_id', $roomId)->value('room_type');
        if ($roomId < 1 || RoomCategories::isStorageType($roomType)) {
            return response()->json([]);
        }

        $query = ReportGrouping::applyLocationPickerEquipmentFilters(
            DB::table('equipment_table')
                ->where('equipment_table.equipment_room_id', $roomId)
        );

        if (Schema::hasTable('equipment_categories_table')) {
            $query->leftJoin(
                'equipment_categories_table',
                'equipment_table.equipment_category_id',
                '=',
                'equipment_categories_table.equipment_category_id'
            );
        }

        $columns = [
            'equipment_table.equipment_id',
            'equipment_table.equipment_name',
            'equipment_table.equipment_brand_name',
            'equipment_table.equipment_model',
            'equipment_table.equipment_inventory_status',
            'equipment_table.equipment_condition_status',
        ];

        foreach ([
            'equipment_asset_tag',
            'equipment_serial_number',
            'equipment_placement_zone',
            'equipment_category_id',
        ] as $optional) {
            if (Schema::hasColumn('equipment_table', $optional)) {
                $columns[] = "equipment_table.$optional";
            }
        }

        if (Schema::hasTable('equipment_categories_table')) {
            $columns[] = 'equipment_categories_table.equipment_category_name';
        }

        $equipment = ReportGrouping::enrichEquipmentWithOpenReports(
            $query
                ->select($columns)
                ->orderBy('equipment_table.equipment_name')
                ->get(),
            (int) $roomId
        );

        $equipment = ReportGrouping::annotatePickerReportability($equipment);

        $membership = ComputerSets::membershipMapForEquipmentIds(
            $equipment->pluck('equipment_id')->map(fn ($id) => (int) $id)->all()
        );

        $equipment = $equipment->map(function ($row) use ($membership) {
            $set = $membership[(int) $row->equipment_id] ?? null;
            $row->computer_set_id = $set->computer_set_id ?? null;
            $row->computer_set_tag = $set->computer_set_tag ?? null;
            $row->computer_set_name = $set->computer_set_name ?? null;
            $row->computer_set_member_role = $set->member_role ?? null;

            return $row;
        });

        return response()->json($equipment);
    }

    /*
    |--------------------------------------------------------------------------
    | GET REPORTABLE EQUIPMENT BY QR (reporter scan-to-add)
    |--------------------------------------------------------------------------
    */

    public function equipmentByQr(Request $request, string $qr)
    {
        $qr = trim(urldecode($qr));
        if (str_contains($qr, '/')) {
            $qr = basename(parse_url($qr, PHP_URL_PATH) ?: $qr);
        }
        $qr = trim($qr);

        $reporter = $this->reporterForQrScan($request);
        $myCustodianIds = $this->custodianIdsForReporter($reporter);

        // Computer-set QR → pickable members (parity with web + held rules).
        if (ComputerSetQrCodes::ready() && $qr !== '') {
            $computerSet = ComputerSetQrCodes::findByCode($qr)
                ?: DB::table('computer_sets_table as cs')
                    ->leftJoin('rooms_table as r', 'r.room_id', '=', 'cs.computer_set_room_id')
                    ->whereRaw('LOWER(cs.computer_set_qr_code) = ?', [mb_strtolower($qr)])
                    ->select('cs.*', 'r.room_name')
                    ->first();

            if ($computerSet) {
                $setMembers = ComputerSets::members((int) $computerSet->computer_set_id);
                if ($setMembers->isEmpty()) {
                    return response()->json([
                        'success' => false,
                        'code' => 'empty_set',
                        'message' => 'This computer set has no equipment members yet.',
                    ], 422);
                }

                $memberIds = $setMembers
                    ->pluck('equipment_id')
                    ->map(fn ($id) => (int) $id)
                    ->filter()
                    ->values()
                    ->all();
                $holders = PropertyAssignments::activeByEquipment($memberIds);

                $setRoomId = $computerSet->computer_set_room_id ?? null;
                $setRoomName = $computerSet->room_name ?? null;
                $otherHeldCount = 0;
                $members = $setMembers
                    ->map(function ($m) use ($setRoomId, $setRoomName, $holders, $myCustodianIds, $reporter, &$otherHeldCount) {
                        $equipmentId = (int) $m->equipment_id;
                        $roomId = $m->equipment_room_id ?: $setRoomId;
                        $roomName = $m->equipment_room_name ?: $setRoomName;
                        $status = (string) ($m->equipment_inventory_status ?? '');
                        $condition = (string) ($m->equipment_condition_status ?? '');

                        $held = $this->heldOwnershipFromMap($equipmentId, $holders, $myCustodianIds);
                        $canReport = ! empty($roomId)
                            && empty($m->needs_replacement)
                            && strcasecmp($status, 'For Replacement') !== 0
                            && strcasecmp($status, 'Replaced') !== 0
                            && strcasecmp($status, 'Disposed') !== 0
                            && strcasecmp($status, 'Pending Disposal') !== 0
                            && strcasecmp($status, 'Missing') !== 0
                            && strcasecmp($status, 'Under Maintenance') !== 0;

                        $block = null;
                        if ($held === 'other') {
                            $otherHeldCount++;
                            $canReport = false;
                            $block = $reporter
                                ? 'This equipment is assigned to another person.'
                                : 'This equipment is assigned to someone. Verify your Employee ID and PIN first if it\'s yours.';
                        } elseif (empty($roomId)) {
                            $canReport = false;
                            $block = 'This equipment is not assigned to a location yet.';
                        } elseif (! $canReport) {
                            $block = $m->needs_replacement || strcasecmp($status, 'For Replacement') === 0
                                ? 'Already queued for replacement.'
                                : 'This equipment can\'t be reported right now.';
                        } elseif ($held === 'none'
                            && (strcasecmp($status, 'Active') !== 0 || strcasecmp($condition, 'Good') !== 0)) {
                            // Shared room gear still uses the stricter Active + Good rule.
                            $canReport = false;
                            $block = 'This equipment can\'t be reported right now.';
                        }

                        return [
                            'equipment_id' => $equipmentId,
                            'equipment_name' => $m->equipment_name ?? 'Equipment',
                            'equipment_brand_name' => $m->equipment_brand_name ?? null,
                            'equipment_model' => $m->equipment_model ?? null,
                            'equipment_qr_code' => $m->equipment_qr_code ?? null,
                            'equipment_asset_tag' => $m->equipment_asset_tag ?? null,
                            'equipment_serial_number' => $m->equipment_serial_number ?? null,
                            'equipment_category_name' => $m->equipment_category_name ?? null,
                            'equipment_condition_status' => $m->equipment_condition_status ?? null,
                            'equipment_inventory_status' => $m->equipment_inventory_status ?? null,
                            'computer_set_member_role' => $m->member_role ?? null,
                            'room_id' => $roomId !== null ? (int) $roomId : null,
                            'room_name' => $roomName,
                            'location' => $roomName,
                            'held_status' => $held,
                            'can_report' => $canReport,
                            'report_block_reason' => $block,
                        ];
                    })
                    ->filter(fn ($row) => ! empty($row['room_id']))
                    ->values();

                if ($members->isEmpty()) {
                    return response()->json([
                        'success' => false,
                        'code' => 'no_location',
                        'message' => 'This computer set has no equipment with a location yet.',
                    ], 422);
                }

                $reportable = $members->where('can_report', true)->count();
                if ($reportable === 0 && $otherHeldCount === $members->count()) {
                    return response()->json([
                        'success' => false,
                        'code' => 'held_by_other',
                        'message' => $reporter
                            ? 'This computer set is assigned to another person.'
                            : 'This computer set is assigned to someone. Verify your Employee ID and PIN first if it\'s yours.',
                    ], 422);
                }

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
                    ],
                    'members' => $members,
                ]);
            }
        }

        $base = DB::table('equipment_table')
            ->whereRaw('LOWER(equipment_table.equipment_qr_code) = ?', [mb_strtolower($qr)]);

        $raw = (clone $base)->select(
            'equipment_id',
            'equipment_room_id',
            'equipment_name',
            'equipment_inventory_status',
            'equipment_condition_status'
        )->first();

        if (! $raw) {
            return response()->json([
                'success' => false,
                'code' => 'not_found',
                'message' => 'No equipment matches this QR code.',
            ], 404);
        }

        $equipmentId = (int) $raw->equipment_id;
        $held = $this->heldOwnership($equipmentId, $myCustodianIds);

        if ($held === 'other') {
            return response()->json([
                'success' => false,
                'code' => 'held_by_other',
                'message' => $reporter
                    ? 'This equipment is assigned to another person.'
                    : 'This equipment is assigned to someone. Verify your Employee ID and PIN first if it\'s yours.',
            ], 422);
        }

        if (empty($raw->equipment_room_id)) {
            return response()->json([
                'success' => false,
                'code' => 'no_location',
                'message' => 'This equipment is not assigned to a location yet.',
            ], 422);
        }

        // Own held units: allow like "Your held equipment" (not only Active+Good room list).
        if ($held === 'mine') {
            $heldRow = $this->heldScanEquipmentRow($equipmentId);
            if (! $heldRow) {
                return response()->json([
                    'success' => false,
                    'code' => 'not_reportable',
                    'message' => 'This equipment can\'t be reported right now.',
                ], 422);
            }

            return response()->json([
                'success' => true,
                'type' => 'equipment',
                'equipment' => $heldRow,
            ]);
        }

        $equipment = $this->reportableEquipmentRows(clone $base)->first();

        if (! $equipment) {
            return response()->json([
                'success' => false,
                'code' => 'not_reportable',
                'message' => $this->reportBlockMessage($raw),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'type' => 'equipment',
            'equipment' => $equipment,
        ]);
    }

    private function reportBlockMessage(object $raw): string
    {
        $name = trim((string) ($raw->equipment_name ?? '')) ?: 'This equipment';
        $inv = trim((string) ($raw->equipment_inventory_status ?? ''));
        $cond = trim((string) ($raw->equipment_condition_status ?? ''));

        if ($inv === 'For Replacement') {
            return "{$name} is already queued for replacement and cannot be reported again.";
        }
        if ($inv === 'Replaced') {
            return "{$name} has already been replaced and cannot be reported.";
        }
        if ($inv === 'Under Maintenance' || $cond === 'Under Maintenance') {
            return "{$name} is currently under maintenance and is already being handled.";
        }
        if ($inv === 'Borrowed') {
            return "{$name} is currently borrowed. Damage during a loan is recorded upon return.";
        }
        if (in_array($inv, ['Disposed', 'Pending Disposal'], true)) {
            return "{$name} is marked as {$inv} and cannot be reported.";
        }
        if (in_array($cond, ['Damaged', 'Defective', 'Destroyed'], true)) {
            return "{$name} is already marked as {$cond} and awaiting maintenance action.";
        }

        if (! empty($raw->equipment_room_id) && Schema::hasTable('rooms_table')) {
            $room = DB::table('rooms_table')
                ->where('room_id', (int) $raw->equipment_room_id)
                ->first(['room_type', 'room_is_archived']);
            if ($room && RoomCategories::isStorageType($room->room_type ?? null)) {
                return "{$name} is currently in storage and cannot be reported from the public form.";
            }
            if ($room && ! empty($room->room_is_archived)) {
                return "{$name} belongs to an archived room and cannot be reported.";
            }
        }

        return "{$name} can't be reported right now (it may already have an open replacement request).";
    }

    private function reporterForQrScan(Request $request): ?object
    {
        return ReporterPins::apiReporter($request)
            ?? ($request->hasSession() ? ReporterPins::sessionReporter($request) : null);
    }

    /**
     * @return list<int>
     */
    private function custodianIdsForReporter(?object $reporter): array
    {
        if (! $reporter) {
            return [];
        }

        return Custodians::idsForEmployee((string) ($reporter->reporter_employee_id ?? ''));
    }

    /**
     * @param  list<int>  $myCustodianIds
     * @return 'none'|'mine'|'other'
     */
    private function heldOwnership(int $equipmentId, array $myCustodianIds): string
    {
        if ($equipmentId <= 0 || ! PropertyAssignments::tableReady()) {
            return 'none';
        }

        $current = PropertyAssignments::current($equipmentId);
        if (! $current) {
            return 'none';
        }

        $custodianId = (int) ($current->assignment_custodian_id ?? 0);
        if ($custodianId <= 0) {
            return 'none';
        }

        if ($myCustodianIds !== [] && in_array($custodianId, $myCustodianIds, true)) {
            return 'mine';
        }

        // Held, but not by this reporter (or identity unknown) → not theirs.
        return 'other';
    }

    /**
     * @param  array<int, array<string, mixed>>  $holders
     * @param  list<int>  $myCustodianIds
     * @return 'none'|'mine'|'other'
     */
    private function heldOwnershipFromMap(int $equipmentId, array $holders, array $myCustodianIds): string
    {
        if (! isset($holders[$equipmentId])) {
            return 'none';
        }

        $custodianId = (int) ($holders[$equipmentId]['custodian_id'] ?? 0);
        if ($custodianId <= 0) {
            return 'none';
        }

        if ($myCustodianIds !== [] && in_array($custodianId, $myCustodianIds, true)) {
            return 'mine';
        }

        return 'other';
    }

    /**
     * Shape a held unit for scan→prefill (mirrors assigned-equipment fields).
     */
    private function heldScanEquipmentRow(int $equipmentId): ?object
    {
        $row = DB::table('equipment_table')
            ->join('rooms_table as room', 'room.room_id', '=', 'equipment_table.equipment_room_id')
            ->leftJoin('floors_table', 'room.room_floor_id', '=', 'floors_table.floor_id')
            ->where('equipment_table.equipment_id', $equipmentId)
            ->where('room.room_type', '!=', RoomCategories::STORAGE_TYPE)
            ->when(
                Schema::hasColumn('rooms_table', 'room_is_archived'),
                fn ($q) => $q->where('room.room_is_archived', false)
            )
            ->where('equipment_table.equipment_inventory_status', '!=', 'Disposed')
            ->select(
                'equipment_table.equipment_id',
                'equipment_table.equipment_name',
                'equipment_table.equipment_brand_name',
                'equipment_table.equipment_model',
                'equipment_table.equipment_qr_code',
                'equipment_table.equipment_asset_tag',
                'equipment_table.equipment_serial_number',
                'equipment_table.equipment_inventory_status',
                'equipment_table.equipment_condition_status',
                'room.room_id',
                'room.room_name',
                DB::raw("CONCAT(floors_table.floor_level, ' - ', room.room_name) AS location")
            )
            ->first();

        if (! $row) {
            return null;
        }

        $inventory = (string) ($row->equipment_inventory_status ?? '');
        if (in_array($inventory, ['For Replacement', 'Replaced', 'Pending Disposal', 'Missing'], true)) {
            return null;
        }

        $row->can_report = true;
        $row->report_block_reason = null;

        return $row;
    }

    /*
    |--------------------------------------------------------------------------
    | GET EQUIPMENT ASSIGNED TO A REPORTER (property assignment)
    |--------------------------------------------------------------------------
    */

    public function assignedEquipment(Request $request, string $employeeId)
    {
        if (! $this->tokenReporterFor($request, $employeeId)) {
            return $this->pinRequiredResponse();
        }

        // Same payload as the web reporter form: held units (incl. computer-set
        // members), can_report / block reasons, and a default room hint.
        $equipment = PropertyAssignments::reportableForEmployee($employeeId);
        $hint = PropertyAssignments::reporterDefaultRoom($employeeId, $equipment);

        return response()->json([
            'equipment' => $equipment->values(),
            'default_room_id' => $hint['room_id'] ?? null,
            'default_room_name' => $hint['room_name'] ?? null,
        ]);
    }

    /**
     * Reportable equipment with its room, location label and any open report.
     */
    private function reportableEquipmentRows($base)
    {
        $query = ReportGrouping::applyReporterEquipmentFilters($base)
            ->join('rooms_table', 'equipment_table.equipment_room_id', '=', 'rooms_table.room_id')
            ->leftJoin('floors_table', 'rooms_table.room_floor_id', '=', 'floors_table.floor_id')
            ->where('rooms_table.room_type', '!=', RoomCategories::STORAGE_TYPE)
            ->when(
                Schema::hasColumn('rooms_table', 'room_is_archived'),
                fn ($q) => $q->where('rooms_table.room_is_archived', false)
            );

        if (Schema::hasTable('equipment_categories_table')) {
            $query->leftJoin(
                'equipment_categories_table',
                'equipment_table.equipment_category_id',
                '=',
                'equipment_categories_table.equipment_category_id'
            );
        }

        $columns = [
            'equipment_table.equipment_id',
            'equipment_table.equipment_name',
            'equipment_table.equipment_brand_name',
            'equipment_table.equipment_model',
            'equipment_table.equipment_qr_code',
            'rooms_table.room_id',
            'rooms_table.room_name',
            DB::raw("CONCAT(floors_table.floor_level, ' - ', rooms_table.room_name) AS location"),
        ];

        foreach ([
            'equipment_asset_tag',
            'equipment_serial_number',
            'equipment_placement_zone',
            'equipment_category_id',
        ] as $optional) {
            if (Schema::hasColumn('equipment_table', $optional)) {
                $columns[] = "equipment_table.$optional";
            }
        }

        if (Schema::hasTable('equipment_categories_table')) {
            $columns[] = 'equipment_categories_table.equipment_category_name';
        }

        return $query->select($columns)
            ->orderBy('rooms_table.room_name')
            ->orderBy('equipment_table.equipment_name')
            ->get()
            ->groupBy('room_id')
            ->flatMap(fn ($rows, $roomId) => ReportGrouping::enrichEquipmentWithOpenReports($rows, (int) $roomId))
            ->values();
    }

    /*
    |--------------------------------------------------------------------------
    | GET SUGGESTED ISSUES
    |--------------------------------------------------------------------------
    */

    public function suggestedIssues($equipmentId)
    {
        $equipment = DB::table('equipment_table')

            ->where(
                'equipment_id',
                $equipmentId
            )

            ->first();

        if (!$equipment) {

            return response()->json([]);

        }

        $issues = SuggestedIssues::templatesQuery($equipment)
            ->orderBy('issue_template_name')
            ->select('issue_template_id', 'issue_template_name')
            ->get();

        $checksByTemplate = IssueChecks::payloadsForTemplates(
            $issues->pluck('issue_template_id')->map(fn ($id) => (int) $id)->all()
        );

        return response()->json($issues->map(fn ($issue) => [
            'issue_template_id' => $issue->issue_template_id,
            'issue_template_name' => $issue->issue_template_name,
            'checks' => $checksByTemplate[(int) $issue->issue_template_id] ?? [],
        ])->values());
    }

    /*
    |--------------------------------------------------------------------------
    | QUICK CHECKS
    | Simple things the reporter tries before the item goes on a report.
    |--------------------------------------------------------------------------
    */

    public function issueChecks(Request $request, $equipmentId)
    {
        $equipment = DB::table('equipment_table')->where('equipment_id', $equipmentId)->first();

        return response()->json([
            'checks' => $equipment ? IssueChecks::payloadsFor($equipment, (string) $request->query('issue', '')) : [],
        ]);
    }

    public function selfFixed(Request $request)
    {
        $reporter = ReporterPins::apiReporter($request);

        if (! $reporter) {
            return $this->pinRequiredResponse();
        }

        $request->validate([
            'equipment_id' => ['required', 'integer'],
            'check_id' => ['required', 'integer'],
        ]);

        $equipment = DB::table('equipment_table')->where('equipment_id', $request->equipment_id)->first();

        if (! $equipment || ! IssueChecks::recordSelfFix($equipment, (int) $request->check_id, $reporter, 'mobile')) {
            return response()->json([
                'success' => false,
                'message' => 'That check was not found.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Glad it works now. No report was sent.',
        ]);
    }

    public function globalSuggestedIssues()
    {
        $issues = DB::table('issue_templates_table')

            ->select(
                'issue_template_id',
                'issue_template_name'
            )

            ->orderBy('issue_template_name')

            ->get();

        return response()->json($issues);
    }

    /*
    |--------------------------------------------------------------------------
    | GET REPORTER INFORMATION
    |--------------------------------------------------------------------------
    */

    public function reporter(Request $request, $employeeId)
    {
        $reporter = $this->tokenReporterFor($request, (string) $employeeId);

        if (! $reporter) {
            return $this->pinRequiredResponse();
        }

        return response()->json($this->reporterPayload($reporter));
    }

    /*
    |--------------------------------------------------------------------------
    | VERIFY EMPLOYEE ID + PIN
    | Returns a short-lived token the app sends as X-Reporter-Token.
    |--------------------------------------------------------------------------
    */

    public function verifyReporter(Request $request)
    {
        $request->validate([
            'employee_id' => ['required', 'string', 'max:20'],
            'pin' => ['required', 'string', 'max:12'],
        ]);

        if (! ReporterPins::ready()) {
            return response()->json([
                'success' => false,
                'message' => 'Reporter PINs are not set up yet. Please contact the system administrator.',
            ], 503);
        }

        $result = ReporterPins::verify($request->employee_id, $request->pin, (string) $request->ip());

        if (! $result['ok']) {
            return response()->json([
                'success' => false,
                'code' => $result['code'] ?? null,
                'message' => $result['message'],
                'retry_after' => $result['retry_after'] ?? null,
            ], $result['status']);
        }

        return response()->json([
            'success' => true,
            'token' => ReporterPins::issueApiToken($result['reporter']),
            'expires_in' => ReporterPins::API_TOKEN_MINUTES * 60,
            'reporter' => $this->reporterPayload($result['reporter']),
        ]);
    }

    public function logoutReporter(Request $request)
    {
        ReporterPins::revokeApiToken(ReporterPins::apiTokenFromRequest($request));

        return response()->json(['success' => true]);
    }

    public function forgotPin(Request $request)
    {
        $request->validate([
            'employee_id' => ['required', 'string', 'max:20'],
        ]);

        $result = ReporterPins::requestResetLink($request->employee_id);

        if ($result['limited']) {
            return response()->json([
                'success' => false,
                'code' => 'limited',
                'retry_after' => $result['retry_after'],
                'message' => $result['message'],
            ], 429);
        }

        return response()->json([
            'success' => true,
            'message' => $result['message'],
        ]);
    }

    private function tokenReporterFor(Request $request, string $employeeId): ?object
    {
        $reporter = ReporterPins::apiReporter($request);

        if (! $reporter) {
            return null;
        }

        return ReporterPins::normalizeEmployeeId($reporter->reporter_employee_id) === ReporterPins::normalizeEmployeeId($employeeId)
            ? $reporter
            : null;
    }

    private function pinRequiredResponse()
    {
        return response()->json([
            'success' => false,
            'pin_required' => true,
            'message' => 'Verify your employee ID and PIN first.',
        ], 401);
    }

    private function reporterPayload(object $reporter): array
    {
        return [
            'reporter_id' => $reporter->reporter_id,
            'reporter_employee_id' => $reporter->reporter_employee_id,
            'reporter_full_name' => $reporter->reporter_full_name,
            'reporter_email_address' => $reporter->reporter_email_address,
            'reporter_contact_number' => $reporter->reporter_contact_number,
            'reporter_employment_type' => $reporter->reporter_employment_type ?? null,
            'reporter_status' => $reporter->reporter_status,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | SUBMIT REPORT
    |--------------------------------------------------------------------------
    */

    public function submitReport(Request $request)
    {
        $tokenReporter = ReporterPins::apiReporter($request);
        $key = $tokenReporter
            ? MobileSubmissions::key('report', $tokenReporter->reporter_employee_id ?? null, $request->input('submission_id'))
            : null;

        return MobileSubmissions::once($key, fn () => $this->storeReport($request));
    }

    private function storeReport(Request $request)
    {
        $tokenReporter = ReporterPins::apiReporter($request);

        if (! $tokenReporter) {
            return $this->pinRequiredResponse();
        }

        // The verified token decides who is reporting, never the request body.
        $request->merge(['employee_id' => $tokenReporter->reporter_employee_id]);

        /*
        |--------------------------------------------------------------------------
        | VALIDATION
        |--------------------------------------------------------------------------
        */

        $request->validate([

            'employee_id' => 'required',

            'room_id' => 'required|integer',

            'equipment_id' => 'nullable|integer',

            // Same cap as the web reporter (RisWorkflow::MAX_ITEMS).
            'equipment_ids' => 'nullable|array|max:50',

            'equipment_ids.*' => 'integer',

            'equipment_issues' => 'nullable|array',

            'equipment_issues.*' => 'nullable|string|max:255',

            'manual_equipment_name' => 'nullable|string|max:255',

            'manual_equipment_names' => 'nullable|array|max:50',

            'manual_equipment_names.*' => 'nullable|string|max:255',

            'manual_equipment_issues' => 'nullable|array',

            'manual_equipment_issues.*' => 'nullable|string|max:255',

            // Per-item details, parallel to equipment_ids / manual_equipment_names.
            'equipment_details' => 'nullable|array',

            'equipment_details.*' => 'nullable|string|max:2000',

            'manual_equipment_details' => 'nullable|array',

            'manual_equipment_details.*' => 'nullable|string|max:2000',

            // Quick-check answers, parallel to equipment_ids: JSON string or list of {id, answer}.
            'equipment_checks' => 'nullable|array|max:50',

            // JSON string (current app) or list of {id, answer} (older clients).
            'equipment_checks.*' => [
                'nullable',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if (is_string($value) && mb_strlen($value) > 5000) {
                        $fail('Quick-check answers are too long. Please redo the quick check.');
                    } elseif (is_array($value) && count($value) > 50) {
                        $fail('Too many quick-check answers for one equipment.');
                    }
                },
            ],

            // Parallel to manual_equipment_names; items may come from different rooms.
            'manual_equipment_rooms' => 'nullable|array',

            'manual_equipment_rooms.*' => 'nullable|integer',

            'issue_template_id' => 'nullable|integer',

            'description' => 'nullable|string|max:2000',

            // Older app builds still send priority; the system decides it now.
            'priority' => 'nullable|string',

            'preferred_action_date' => ReportGrouping::preferredActionDateRules(),

            'photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:10240',

            // One optional photo per item: keyed by equipment id / manual_equipment_names index.
            'equipment_photos' => 'nullable|array|max:50',

            'equipment_photos.*' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:10240',

            'manual_equipment_photos' => 'nullable|array|max:50',

            'manual_equipment_photos.*' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:10240',

        ], [
            'equipment_ids.max' => 'A report can have up to 50 equipment. Submit this one, then start another.',
            'equipment_photos.max' => 'A report can have up to 50 photos.',
            'manual_equipment_photos.max' => 'A report can have up to 50 photos.',
            'equipment_issues.*.max' => 'Each issue must be 255 characters or fewer.',
            'equipment_details.*.max' => 'Each problem description must be 2,000 characters or fewer.',
            'equipment_photos.*.image' => 'Each photo must be an image (JPG, PNG or WEBP).',
            'equipment_photos.*.mimes' => 'Each photo must be a JPG, PNG or WEBP image.',
            'equipment_photos.*.max' => 'Each photo must be 10 MB or smaller.',
            'manual_equipment_photos.*.image' => 'Each photo must be an image (JPG, PNG or WEBP).',
            'manual_equipment_photos.*.mimes' => 'Each photo must be a JPG, PNG or WEBP image.',
            'manual_equipment_photos.*.max' => 'Each photo must be 10 MB or smaller.',
            'description.max' => 'The description must be 2,000 characters or fewer.',
        ]);

        $rawEquipmentIds = collect($request->input('equipment_ids', []));
        $rawEquipmentIssues = collect($request->input('equipment_issues', []));
        $rawEquipmentDetails = collect($request->input('equipment_details', []));
        $rawEquipmentChecks = collect($request->input('equipment_checks', []));

        $equipmentIds = $rawEquipmentIds
            ->when(
                $request->filled('equipment_id'),
                fn ($ids) => $ids->push($request->equipment_id)
            )
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values();

        $equipmentIssuesById = [];
        $equipmentDetailsById = [];
        $equipmentChecksById = [];
        foreach ($rawEquipmentIds as $index => $rawId) {
            $equipmentId = (int) $rawId;
            if ($equipmentId <= 0) {
                continue;
            }
            $equipmentIssuesById[$equipmentId] = trim((string) ($rawEquipmentIssues[$index] ?? ''));
            $equipmentDetailsById[$equipmentId] = trim((string) ($rawEquipmentDetails[$index] ?? ''));
            $equipmentChecksById[$equipmentId] = IssueChecks::normalizeAnswers($rawEquipmentChecks[$index] ?? null);
        }

        $manualNames = collect($request->input('manual_equipment_names', []))
            ->when(
                filled(trim((string) $request->manual_equipment_name)),
                fn ($names) => $names->push($request->manual_equipment_name)
            )
            ->map(fn ($name) => trim((string) $name))
            ->filter()
            ->values();

        // Preserve first occurrence for case-insensitive uniqueness while
        // keeping parallel issue indexes aligned via a rebuild below.
        $manualIssuesRaw = collect($request->input('manual_equipment_issues', []))
            ->map(fn ($issue) => trim((string) $issue))
            ->values();

        while ($manualIssuesRaw->count() < collect($request->input('manual_equipment_names', []))->count()) {
            $manualIssuesRaw->push('');
        }

        $rawManualDetails = collect($request->input('manual_equipment_details', []));

        $dedupedManuals = [];
        $manualIssues = [];
        $manualDetails = [];
        $manualPhotoKeys = [];
        $seenManual = [];
        $sourceManuals = collect($request->input('manual_equipment_names', []))
            ->when(
                filled(trim((string) $request->manual_equipment_name)),
                fn ($names) => $names->push($request->manual_equipment_name)
            )
            ->values();

        foreach ($sourceManuals as $index => $rawName) {
            $name = trim((string) $rawName);
            if ($name === '') {
                continue;
            }
            $key = mb_strtolower($name);
            if (isset($seenManual[$key])) {
                continue;
            }
            $seenManual[$key] = true;
            $dedupedManuals[] = $name;
            $manualIssues[] = trim((string) ($manualIssuesRaw[$index] ?? ''));
            $manualDetails[] = trim((string) ($rawManualDetails[$index] ?? ''));
            $manualPhotoKeys[] = $index;
        }

        $manualNames = collect($dedupedManuals);
        $manualIssues = collect($manualIssues);
        $manualDetails = collect($manualDetails);

        /*
        |--------------------------------------------------------------------------
        | EQUIPMENT VALIDATION
        |--------------------------------------------------------------------------
        */

        if ($equipmentIds->isEmpty() && $manualNames->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Please select at least one equipment or enter a manual equipment name.',
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | BUILD SHARED FALLBACK ISSUE (legacy single-item clients)
        |--------------------------------------------------------------------------
        */

        $sharedIssueName = null;

        if ($request->filled('issue_template_id')) {
            $issue = DB::table('issue_templates_table')
                ->where('issue_template_id', $request->issue_template_id)
                ->first();

            if ($issue) {
                $sharedIssueName = $issue->issue_template_name;
            }
        }

        $sharedDescription = trim((string) $request->description);
        $sharedFallback = $sharedIssueName ?: $sharedDescription;

        if (
            $request->filled('equipment_id')
            && $sharedFallback !== ''
            && ! isset($equipmentIssuesById[(int) $request->equipment_id])
        ) {
            $equipmentIssuesById[(int) $request->equipment_id] = $sharedFallback;
        }

        /*
        |--------------------------------------------------------------------------
        | ISSUE VALIDATION (per item, matching web)
        |--------------------------------------------------------------------------
        */

        $missingListedIssue = $equipmentIds->contains(
            function ($equipmentId) use ($equipmentIssuesById, $equipmentDetailsById, $sharedFallback) {
                $itemIssue = trim((string) ($equipmentIssuesById[$equipmentId] ?? ''));

                return $itemIssue === ''
                    && ($equipmentDetailsById[$equipmentId] ?? '') === ''
                    && $sharedFallback === '';
            }
        );

        $missingManualIssue = $manualNames->keys()->contains(
            function ($index) use ($manualIssues, $manualDetails, $sharedFallback) {
                $itemIssue = trim((string) ($manualIssues[$index] ?? ''));

                return $itemIssue === ''
                    && ($manualDetails[$index] ?? '') === ''
                    && $sharedFallback === '';
            }
        );

        if ($missingListedIssue || $missingManualIssue) {
            return response()->json([
                'success' => false,
                'message' => 'Please select a suggested issue or describe the problem for each equipment.',
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | VERIFY REPORTER
        |--------------------------------------------------------------------------
        */

        $reporter = DB::table('reporters_table')

            ->where(
                'reporter_employee_id',
                $request->employee_id
            )

            ->first();

        if (!$reporter) {

            return response()->json([

                'success' => false,

                'message' => 'Employee ID not found.'

            ], 404);

        }

        if (strtolower(trim((string) ($reporter->reporter_status ?? ''))) !== 'active') {
            return response()->json([
                'success' => false,
                'message' => 'This reporter account is inactive and cannot submit reports.',
            ], 403);
        }

        /*
        |--------------------------------------------------------------------------
        | SAVE PHOTO
        |--------------------------------------------------------------------------
        */

        $equipmentRoomIds = collect();
        $validEquipment = collect();

        if ($equipmentIds->isNotEmpty()) {
            $validEquipment = DB::table('equipment_table')
                ->whereIn('equipment_id', $equipmentIds->all())
                ->whereNotNull('equipment_room_id')
                ->get()
                ->keyBy('equipment_id');

            if ($validEquipment->count() !== $equipmentIds->count()) {
                return response()->json([
                    'success' => false,
                    'message' => 'One or more selected equipment could not be found or have no location.',
                ], 422);
            }

            $equipmentRoomIds = $validEquipment->map(fn ($row) => (int) $row->equipment_room_id);

            foreach ($equipmentIds as $equipmentId) {
                $row = $validEquipment->get($equipmentId);
                $inventory = trim((string) ($row->equipment_inventory_status ?? ''));

                // Status may have changed after the item was added on the phone.
                if (
                    ReportGrouping::equipmentIsForReplacement((int) $equipmentId)
                    || in_array($inventory, ['Replaced', 'Disposed', 'Pending Disposal', 'Missing', 'Under Maintenance'], true)
                ) {
                    return response()->json([
                        'success' => false,
                        'code' => 'not_reportable',
                        'equipment_id' => (int) $equipmentId,
                        'message' => $row
                            ? $this->reportBlockMessage($row)
                            : 'An equipment is already marked for replacement and cannot be reported again.',
                    ], 422);
                }
            }

            $onLoanIds = BorrowReportConflicts::onLoanEquipmentIds($equipmentIds->all());
            if ($onLoanIds !== []) {
                $name = $validEquipment->get($onLoanIds[0])->equipment_name ?? 'This equipment';

                return response()->json([
                    'success' => false,
                    'message' => $name.' is currently on loan. Damage will be recorded when it is returned.',
                ], 422);
            }
        }

        $rawManualRooms = $request->input('manual_equipment_rooms', []);
        $manualRoomIds = collect();
        foreach ($manualNames->keys() as $position) {
            $rawKey = $manualPhotoKeys[$position] ?? null;
            $roomId = (int) ($rawKey !== null ? ($rawManualRooms[$rawKey] ?? 0) : 0);
            $manualRoomIds[$position] = $roomId > 0 ? $roomId : (int) $request->room_id;
        }

        $roomIdsToCheck = $manualRoomIds->concat([(int) $request->room_id])->filter(fn ($v) => $v > 0)->unique()->values();
        if ($roomIdsToCheck->isNotEmpty()) {
            $existingRooms = DB::table('rooms_table')
                ->whereIn('room_id', $roomIdsToCheck->all())
                ->count();

            if ($existingRooms !== $roomIdsToCheck->count()) {
                return response()->json([
                    'success' => false,
                    'message' => 'One or more selected locations could not be found.',
                ], 422);
            }
        }

        $storePhoto = fn ($file) => $file instanceof \Illuminate\Http\UploadedFile && $file->isValid()
            ? $file->store('reports', 'public')
            : null;

        // Older app builds send one photo for the whole report; it fills items without their own.
        $sharedPhotoPath = $storePhoto($request->file('photo'));

        $equipmentPhotoPaths = [];
        foreach ($equipmentIds as $equipmentId) {
            $equipmentPhotoPaths[$equipmentId] = $storePhoto($request->file('equipment_photos.'.$equipmentId))
                ?? $sharedPhotoPath;
        }

        $manualPhotoPaths = [];
        foreach ($manualNames->keys() as $position) {
            $rawKey = $manualPhotoKeys[$position] ?? null;
            $manualPhotoPaths[$position] = ($rawKey !== null
                ? $storePhoto($request->file('manual_equipment_photos.'.$rawKey))
                : null) ?? $sharedPhotoPath;
        }

        // An item with its own details but no picked issue is an "Other" problem,
        // so the shared fallback only fills items that sent neither.
        $resolveItemIssue = function (?string $itemIssue, string $details = '') use ($sharedFallback): string {
            $itemIssue = trim((string) $itemIssue);

            if ($itemIssue !== '') {
                return $itemIssue;
            }

            return $details !== '' ? '' : $sharedFallback;
        };

        $severityItems = [];
        $detailEntries = [];
        foreach ($equipmentIds as $equipmentId) {
            $details = $equipmentDetailsById[$equipmentId] ?? '';
            $severityItems[] = [
                'equipment_id' => (int) $equipmentId,
                'issue' => $resolveItemIssue($equipmentIssuesById[$equipmentId] ?? '', $details),
                'room_id' => $equipmentRoomIds[$equipmentId],
                'checks' => $equipmentChecksById[$equipmentId] ?? [],
            ];
            if ($details !== '') {
                $detailEntries[] = [(string) ($validEquipment->get($equipmentId)->equipment_name ?? 'Equipment'), $details];
            }
        }
        foreach ($manualNames as $index => $manualName) {
            $details = $manualDetails[$index] ?? '';
            $severityItems[] = [
                'name' => $manualName,
                'issue' => $resolveItemIssue($manualIssues[$index] ?? '', $details),
                'room_id' => $manualRoomIds[$index],
            ];
            if ($details !== '') {
                $detailEntries[] = [$manualName, $details];
            }
        }

        // Ticket-level summary of every item's details; procurement and RIS read this column.
        $itemTotal = $equipmentIds->count() + $manualNames->count();
        $ticketDescription = collect($detailEntries)
            ->map(fn ($entry) => $itemTotal > 1 ? $entry[0].': '.$entry[1] : $entry[1])
            ->prepend($sharedDescription)
            ->filter()
            ->implode("\n");

        $severity = ReportSeverity::assess($severityItems, $ticketDescription);

        $preferredDate = ReportGrouping::hasPreferredActionDateColumn()
            ? ReportGrouping::resolvePreferredActionDate(
                $severity['urgency'],
                $request->preferred_action_date
            )
            : null;

        [$alreadyReportedIds, $freshIds] = $equipmentIds->partition(
            fn ($equipmentId) => (bool) ReportGrouping::findOpenReport(
                (int) $equipmentId,
                $equipmentRoomIds[$equipmentId]
            )
        );

        // Not-yet-reported equipment leads, so a mixed ticket gets its own list row
        // instead of stacking under an older open ticket.
        $newEquipmentIds = $freshIds->merge($alreadyReportedIds)->values();

        /*
        |--------------------------------------------------------------------------
        | INSERT REPORT
        |--------------------------------------------------------------------------
        */

        $primaryEquipmentId = $newEquipmentIds->first();
        $primaryManual = $primaryEquipmentId ? null : $manualNames->first();
        $primaryIssue = $primaryEquipmentId
            ? $resolveItemIssue($equipmentIssuesById[$primaryEquipmentId] ?? '', $equipmentDetailsById[$primaryEquipmentId] ?? '')
            : $resolveItemIssue($manualIssues->first() ?? '', $manualDetails->first() ?? '');
        $primaryIssue = $primaryIssue !== ''
            ? $primaryIssue
            : (string) collect($severityItems)->pluck('issue')->filter()->first();

        $primaryRoomId = $primaryEquipmentId
            ? $equipmentRoomIds[$primaryEquipmentId]
            : ($manualRoomIds->first() ?: (int) $request->room_id);

        $photoPath = $newEquipmentIds->map(fn ($id) => $equipmentPhotoPaths[$id] ?? null)
            ->merge($manualPhotoPaths)
            ->filter()
            ->first();

        $reportPayload = [

            'report_reporter_employee_id' => $request->employee_id,

            'report_room_id' => $primaryRoomId,

            'report_equipment_id' => $primaryEquipmentId,

            'report_unlisted_equipment_name' => $primaryManual,

            'report_suggested_issue' => $primaryIssue !== '' ? $primaryIssue : null,

            'report_problem_description' => $ticketDescription !== '' ? $ticketDescription : null,

            'report_urgency_level' => $severity['urgency'],

            'report_current_status' => 'Pending',

            'report_uploaded_image' => $photoPath,

            'report_is_archived' => false,

            'report_is_overdue' => false,

            'report_submitted_at' => now(),

            'report_updated_at' => now(),

        ] + ReportSeverity::columnsFor($severity);

        if (Schema::hasColumn('reports_table', 'report_related_count')) {
            $reportPayload['report_related_count'] = 1;
        }

        if (ReportGrouping::hasLastReportedColumn()) {
            $reportPayload['report_last_reported_at'] = $reportPayload['report_submitted_at'];
        }

        if (ReportGrouping::hasPreferredActionDateColumn()) {
            $reportPayload['report_preferred_action_date'] = $preferredDate;
        }

        $reportId = DB::table('reports_table')->insertGetId($reportPayload);

        $itemPayloads = [];

        foreach ($newEquipmentIds as $equipmentId) {
            $details = $equipmentDetailsById[$equipmentId] ?? '';
            $itemIssue = $resolveItemIssue($equipmentIssuesById[$equipmentId] ?? '', $details);
            $itemDetails = $details !== '' ? $details : $sharedDescription;

            $itemPayloads[] = [
                'equipment_id' => (int) $equipmentId,
                'suggested_issue' => $itemIssue !== '' ? $itemIssue : null,
                'problem_description' => $itemDetails !== '' ? $itemDetails : null,
                'uploaded_image' => $equipmentPhotoPaths[$equipmentId] ?? null,
                'room_id' => $equipmentRoomIds[$equipmentId],
                'checks' => $equipmentChecksById[$equipmentId] ?? [],
            ];
        }

        foreach ($manualNames as $index => $manualName) {
            $details = $manualDetails[$index] ?? '';
            $itemIssue = $resolveItemIssue($manualIssues[$index] ?? '', $details);
            $itemDetails = $details !== '' ? $details : $sharedDescription;

            $itemPayloads[] = [
                'unlisted_name' => $manualName,
                'suggested_issue' => $itemIssue !== '' ? $itemIssue : null,
                'problem_description' => $itemDetails !== '' ? $itemDetails : null,
                'uploaded_image' => $manualPhotoPaths[$index] ?? null,
                'room_id' => $manualRoomIds[$index],
            ];
        }

        ReportItems::createForReport((int) $reportId, $itemPayloads);

        if (collect($newEquipmentIds)->isNotEmpty()) {
            try {
                app(\App\Services\BorrowingSubmissionService::class)->releaseSlipsForReportedEquipment(
                    collect($newEquipmentIds)->all(),
                    (int) $reportId,
                    null,
                    $request->ip()
                );
            } catch (\Throwable $e) {
                Log::warning('Could not release borrow slips for reported equipment', [
                    'report_id' => $reportId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $report = DB::table('reports_table')
            ->where('report_id', $reportId)
            ->first();

        // Report is already saved. Don't fail the API if Reverb/Pusher is offline.
        try {
            event(new \App\Events\ReportSubmitted($report));
            Log::info('Broadcast fired', [
                'report_id' => $reportId,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Report broadcast failed (report still saved)', [
                'report_id' => $reportId,
                'error' => $e->getMessage(),
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | SUCCESS
        |--------------------------------------------------------------------------
        */

        $ticketCode = ReportGrouping::ticketCode($report ?? (int) $reportId, $reportPayload['report_submitted_at']);

        $message = count($itemPayloads) > 1
            ? 'Report '.$ticketCode.' submitted successfully with '.count($itemPayloads).' equipment items.'
            : 'Report '.$ticketCode.' submitted successfully.';

        $repeatCount = $alreadyReportedIds->count();
        if ($repeatCount > 0) {
            $message .= ' '.($repeatCount === 1 ? '1 equipment was' : $repeatCount.' equipment were')
                .' already reported and still waiting, so maintenance will see '
                .($repeatCount === 1 ? 'it' : 'them').' flagged as priority.';
        }

        ReporterReportMail::afterSuccessfulSubmit(
            (int) $reportId,
            (string) $request->employee_id,
            $severity['urgency'] ?? null,
            'Mobile'
        );

        return response()->json([

            'success' => true,

            'message' => $message,
            'report_id' => $reportId,
            'ticket_code' => $ticketCode,
            'item_count' => count($itemPayloads),
            'repeat_count' => $repeatCount,
            'severity' => $severity['level'],
            'severity_reason' => $severity['reason'],
            'urgency' => $severity['urgency'],

        ]);

    }
}
