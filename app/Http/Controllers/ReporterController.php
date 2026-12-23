<?php

namespace App\Http\Controllers;

use App\Services\BorrowingSubmissionService;
use App\Services\ReportSubmissionService;
use App\Support\ComputerSets;
use App\Support\EventNames;
use App\Support\EventTypes;
use App\Support\IssueChecks;
use App\Support\PropertyAssignments;
use App\Support\ReportGrouping;
use App\Support\ReporterPins;
use App\Support\ReportSeverity;
use App\Support\SuggestedIssues;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ReporterController extends Controller
{
    private function reportStoreResponse(
        Request $request,
        bool $success,
        string $message,
        int $status = 200,
        array $extra = []
    ) {
        // Report modal always submits via fetch and expects JSON.
        return response()->json(array_merge([
            'success' => $success,
            'message' => $message,
        ], $extra), $success ? $status : ($status >= 400 ? $status : 422));
    }

    /*
    |--------------------------------------------------------------------------
    | LANDING PAGE
    |--------------------------------------------------------------------------
    */

    public function index()
    {
        $equipmentCountSub = ReportGrouping::applyLocationEquipmentFilters(
            DB::table('equipment_table')
                ->select('equipment_room_id', DB::raw('COUNT(*) as equipment_count'))
                ->whereNotNull('equipment_room_id')
                ->groupBy('equipment_room_id')
        );

        $rooms = DB::table('rooms_table')
            ->where('rooms_table.room_type', '!=', \App\Support\RoomCategories::STORAGE_TYPE)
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
            ->leftJoin(
                'buildings_table',
                'floors_table.floor_building_id',
                '=',
                'buildings_table.building_id'
            )
            ->leftJoinSub(
                $equipmentCountSub,
                'room_equipment_counts',
                'rooms_table.room_id',
                '=',
                'room_equipment_counts.equipment_room_id'
            )
            ->select(
                'rooms_table.*',
                'floors_table.floor_level',
                'buildings_table.building_name',
                DB::raw('COALESCE(room_equipment_counts.equipment_count, 0) as equipment_count')
            )
            ->orderByRaw("
                CASE
                    WHEN floors_table.floor_level LIKE '2nd%' THEN 1
                    WHEN floors_table.floor_level LIKE '3rd%' THEN 2
                    ELSE 99
                END ASC
            ")
            ->orderByRaw(
                "CASE WHEN floors_table.floor_level LIKE '3rd%' AND rooms_table.room_type = ? THEN 0 ELSE 1 END ASC",
                ['Lecture Room']
            )
            ->orderBy('rooms_table.room_name')
            ->get();

        $equipment = ReportGrouping::applyReporterEquipmentFilters(
            DB::table('equipment_table')
        )
            ->orderBy('equipment_name')
            ->get();

        $reportsQuery = Schema::hasTable('reports_table')
            ? DB::table('reports_table')
            : null;

        $equipmentQuery = Schema::hasTable('equipment_table')
            ? DB::table('equipment_table')
            : null;

        $totalRooms = $rooms->count();

        $totalEquipment = $equipmentQuery
            ? (clone $equipmentQuery)->where('equipment_inventory_status', '!=', 'Disposed')->count()
            : 0;

        $healthyEquipment = $equipmentQuery
            ? (clone $equipmentQuery)
                ->where('equipment_inventory_status', '!=', 'Disposed')
                ->where('equipment_condition_status', 'Good')
                ->count()
            : 0;

        $assetHealthPercent = $totalEquipment > 0
            ? round(($healthyEquipment / $totalEquipment) * 100, 1)
            : 0;

        $resolvedThisMonth = $reportsQuery
            ? (clone $reportsQuery)
                ->where('report_current_status', 'Resolved')
                ->whereBetween('report_submitted_at', [
                    now()->copy()->startOfMonth(),
                    now()->copy()->endOfMonth(),
                ])
                ->count()
            : 0;

        $resolvedLastMonth = $reportsQuery
            ? (clone $reportsQuery)
                ->where('report_current_status', 'Resolved')
                ->whereBetween('report_submitted_at', [
                    now()->copy()->subMonth()->startOfMonth(),
                    now()->copy()->subMonth()->endOfMonth(),
                ])
                ->count()
            : 0;

        $resolvedChangePercent = null;
        if ($resolvedLastMonth > 0) {
            $resolvedChangePercent = round((($resolvedThisMonth - $resolvedLastMonth) / $resolvedLastMonth) * 100, 1);
        } elseif ($resolvedThisMonth > 0) {
            $resolvedChangePercent = 100;
        }

        $weeklyReports = collect();
        $weeklyMax = 1;
        for ($i = 6; $i >= 0; $i--) {
            $day = now()->copy()->subDays($i);
            $count = $reportsQuery
                ? (clone $reportsQuery)->whereDate('report_submitted_at', $day->toDateString())->count()
                : 0;

            $weeklyReports->push((object) [
                'label' => $day->format('D'),
                'count' => $count,
            ]);
            $weeklyMax = max($weeklyMax, $count);
        }

        $weeklyReports = $weeklyReports->map(function ($day) use ($weeklyMax) {
            $day->height = $day->count > 0
                ? max(12, (int) round(($day->count / $weeklyMax) * 100))
                : 8;
            $day->isPeak = $day->count === $weeklyMax && $day->count > 0;
            return $day;
        });

        $resolvedAtColumn = $reportsQuery && Schema::hasColumn('reports_table', 'report_updated_at')
            ? 'report_updated_at'
            : 'report_submitted_at';

        $weekStart = now()->copy()->startOfWeek();
        $resolvedThisWeek = $reportsQuery
            ? (clone $reportsQuery)
                ->where('report_current_status', 'Resolved')
                ->where($resolvedAtColumn, '>=', $weekStart)
                ->count()
            : 0;

        $totalReports = $reportsQuery ? (clone $reportsQuery)->count() : 0;
        $openReports = $reportsQuery
            ? (clone $reportsQuery)
                ->whereIn('report_current_status', ['Pending', 'Processing'])
                ->when(
                    Schema::hasColumn('reports_table', 'report_is_archived'),
                    fn ($query) => $query->where('report_is_archived', false)
                )
                ->count()
            : 0;
        $resolvedReports = $reportsQuery
            ? (clone $reportsQuery)->where('report_current_status', 'Resolved')->count()
            : 0;

        $qrTaggedCount = $equipmentQuery
            ? (clone $equipmentQuery)
                ->whereNotNull('equipment_qr_code')
                ->where('equipment_qr_code', '!=', '')
                ->count()
            : 0;

        $maintenanceLead = Schema::hasTable('users_table')
            ? DB::table('users_table')
                ->leftJoin('roles_table', 'users_table.user_role_id', '=', 'roles_table.role_id')
                ->where('users_table.user_role_id', 2)
                ->select(
                    'users_table.user_full_name',
                    'users_table.user_employee_id',
                    'roles_table.role_name'
                )
                ->orderBy('users_table.user_full_name')
                ->first()
            : null;

        $leadInitials = 'PA';
        if ($maintenanceLead && $maintenanceLead->user_full_name) {
            $parts = preg_split('/\s+/', trim($maintenanceLead->user_full_name));
            $leadInitials = strtoupper(
                mb_substr($parts[0] ?? 'P', 0, 1)
                . mb_substr($parts[count($parts) - 1] ?? 'A', 0, 1)
            );
        }

        $recentReports = $reportsQuery
            ? (clone $reportsQuery)
                ->leftJoin('rooms_table', 'reports_table.report_room_id', '=', 'rooms_table.room_id')
                ->leftJoin('equipment_table', 'reports_table.report_equipment_id', '=', 'equipment_table.equipment_id')
                ->select(
                    'reports_table.report_current_status',
                    'reports_table.report_unlisted_equipment_name',
                    'reports_table.report_submitted_at',
                    'rooms_table.room_name',
                    'equipment_table.equipment_name'
                )
                ->orderByDesc('reports_table.report_submitted_at')
                ->limit(3)
                ->get()
            : collect();

        $statusMeta = [
            'Pending' => ['label' => 'Pending', 'color' => '#0025cc', 'dot' => '#0025cc'],
            'Processing' => ['label' => 'Processing', 'color' => '#0284c7', 'dot' => '#0284c7'],
            'For Replacement' => ['label' => 'For Replacement', 'color' => '#7c3aed', 'dot' => '#7c3aed'],
            'Resolved' => ['label' => 'Resolved', 'color' => '#16a34a', 'dot' => '#16a34a'],
            'Rejected' => ['label' => 'Rejected', 'color' => '#e11d48', 'dot' => '#e11d48'],
            'Closed / Cancelled' => ['label' => 'Closed / Cancelled', 'color' => '#6b7280', 'dot' => '#94a3b8'],
        ];

        $recentActivities = $recentReports->map(function ($report) use ($statusMeta) {
            $status = $report->report_current_status ?: 'Pending';
            $meta = $statusMeta[$status] ?? $statusMeta['Pending'];
            $subject = $report->equipment_name
                ?: $report->report_unlisted_equipment_name
                ?: 'Damage report';
            $place = $report->room_name ? ' · ' . $report->room_name : '';

            return (object) [
                'label' => $subject . $place,
                'status' => $meta['label'],
                'color' => $meta['color'],
                'dot' => $meta['dot'],
            ];
        });

        $buildings = Schema::hasTable('buildings_table')
            ? DB::table('buildings_table')
                ->orderBy('building_name')
                ->pluck('building_name')
                ->filter()
                ->values()
            : collect();

        $upcomingSchedules = Schema::hasTable('maintenance_schedules_table')
            ? DB::table('maintenance_schedules_table')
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
                ->whereNotNull('maintenance_schedules_table.maintenance_schedule_next_date')
                ->whereDate('maintenance_schedules_table.maintenance_schedule_next_date', '>=', today())
                ->orderBy('maintenance_schedules_table.maintenance_schedule_next_date')
                ->limit(3)
                ->select(
                    'maintenance_schedules_table.maintenance_schedule_title',
                    'maintenance_schedules_table.maintenance_schedule_description',
                    'maintenance_schedules_table.maintenance_schedule_next_date',
                    'equipment_table.equipment_name',
                    'rooms_table.room_name'
                )
                ->get()
            : collect();

        $announcements = $upcomingSchedules->map(function ($schedule) {
            $place = collect([
                $schedule->room_name,
                $schedule->equipment_name,
            ])->filter()->implode(' · ');

            return (object) [
                'announcement_title' => $schedule->maintenance_schedule_title ?: 'Scheduled maintenance',
                'announcement_description' => $schedule->maintenance_schedule_description
                    ?: ($place !== '' ? $place : 'Upcoming campus maintenance.'),
            ];
        });

        $yearStart = now()->copy()->startOfYear()->startOfDay();
        $yearEnd = now()->copy()->endOfYear()->endOfDay();
        $yearlyReportTotal = 0;
        if ($reportsQuery) {
            $yearlyReportTotal = (int) (clone $reportsQuery)
                ->whereBetween('report_submitted_at', [$yearStart, $yearEnd])
                ->when(
                    Schema::hasColumn('reports_table', 'report_is_archived'),
                    fn ($query) => $query->where('report_is_archived', false)
                )
                ->count();
        }
        $yearlyReportYear = (int) now()->year;

        $campusBuildings = $rooms
            ->groupBy(fn ($room) => $room->building_name ?: 'Campus Building')
            ->map(function ($buildingRooms, $buildingName) {
                $floors = $buildingRooms
                    ->groupBy(fn ($room) => (int) ($room->floor_level ?: 1))
                    ->sortKeys()
                    ->map(function ($floorRooms, $level) {
                        return (object) [
                            'level' => (int) $level,
                            'rooms' => $floorRooms->count(),
                        ];
                    })
                    ->values();

                return (object) [
                    'name' => $buildingName,
                    'floors' => $floors,
                    'room_count' => $buildingRooms->count(),
                    'floor_count' => $floors->count(),
                ];
            })
            ->values();

        if ($campusBuildings->isEmpty()) {
            $campusBuildings = collect([(object) [
                'name' => 'STI College Ormoc',
                'floors' => collect([
                    (object) ['level' => 1, 'rooms' => 8],
                    (object) ['level' => 2, 'rooms' => 8],
                    (object) ['level' => 3, 'rooms' => 6],
                ]),
                'room_count' => 22,
                'floor_count' => 3,
            ]]);
        }

        $borrowEventNames = EventNames::options();
        $borrowEventTypes = EventTypes::options();

        return view('landing.index', compact(
            'rooms',
            'equipment',
            'announcements',
            'assetHealthPercent',
            'resolvedChangePercent',
            'weeklyReports',
            'maintenanceLead',
            'leadInitials',
            'resolvedThisWeek',
            'recentActivities',
            'totalReports',
            'openReports',
            'resolvedReports',
            'totalRooms',
            'totalEquipment',
            'qrTaggedCount',
            'buildings',
            'upcomingSchedules',
            'campusBuildings',
            'yearlyReportTotal',
            'yearlyReportYear',
            'borrowEventNames',
            'borrowEventTypes'
        ));
    }

    /*
    |--------------------------------------------------------------------------
    | STORE REPORT
    |--------------------------------------------------------------------------
    */

    public function storeReport(Request $request, ReportSubmissionService $reports)
    {
        $reporter = ReporterPins::sessionReporter($request);

        if (! $reporter) {
            return $this->reportStoreResponse(
                $request,
                false,
                'Your reporter verification expired. Enter your employee ID and PIN again.',
                401,
                ['pin_required' => true]
            );
        }

        // The verified session decides who is reporting, never the form field.
        $request->merge(['report_reporter_employee_id' => $reporter->reporter_employee_id]);

        $result = $reports->submit($request);

        if ($result['success'] ?? false) {
            ReporterPins::endSession($request);
        }

        return $this->reportStoreResponse(
            $request,
            (bool) ($result['success'] ?? false),
            (string) ($result['message'] ?? 'Unable to submit report.'),
            (int) ($result['status'] ?? (($result['success'] ?? false) ? 200 : 422)),
            array_filter([
                'report_id' => $result['report_id'] ?? null,
                'ticket_code' => $result['ticket_code'] ?? null,
                'item_count' => $result['item_count'] ?? null,
                'repeat_count' => $result['repeat_count'] ?? null,
                'severity' => $result['severity'] ?? null,
                'severity_reason' => $result['severity_reason'] ?? null,
                'urgency' => $result['urgency'] ?? null,
                'merged' => $result['merged'] ?? null,
                'errors' => $result['errors'] ?? null,
            ], fn ($value) => $value !== null)
        );
    }

    /*
    |--------------------------------------------------------------------------
    | PREVIEW AUTOMATIC PRIORITY (same rules as submit)
    |--------------------------------------------------------------------------
    */

    public function previewSeverity(Request $request)
    {
        $validated = $request->validate([
            'items' => 'nullable|array|max:'.\App\Support\RisWorkflow::MAX_ITEMS,
            'items.*.equipment_id' => 'nullable|integer',
            'items.*.name' => 'nullable|string|'.\App\Support\InputLimits::name(),
            'items.*.issue' => 'nullable|string|'.\App\Support\InputLimits::name(),
            'items.*.room_id' => 'nullable|integer',
            'description' => 'nullable|string|max:5000',
        ]);

        $items = collect($validated['items'] ?? [])
            ->map(fn ($item) => [
                'equipment_id' => isset($item['equipment_id']) ? (int) $item['equipment_id'] : null,
                'name' => $item['name'] ?? null,
                'issue' => $item['issue'] ?? null,
                'room_id' => isset($item['room_id']) ? (int) $item['room_id'] : null,
            ])
            ->values()
            ->all();

        $assessment = ReportSeverity::assess($items, $validated['description'] ?? null);

        return response()->json($assessment + ReportSeverity::meta($assessment['level']));
    }

    /*
    |--------------------------------------------------------------------------
    | GET EQUIPMENT BY ROOM
    |--------------------------------------------------------------------------
    */

    public function getEquipmentByRoom($roomId)
    {
        $roomId = (int) $roomId;
        $roomType = DB::table('rooms_table')->where('room_id', $roomId)->value('room_type');
        if ($roomId < 1 || \App\Support\RoomCategories::isStorageType($roomType)) {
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

        $select = ['equipment_table.*'];

        if (Schema::hasTable('equipment_categories_table')) {
            $select[] = 'equipment_categories_table.equipment_category_name';
        }

        $equipment = ReportGrouping::annotatePickerReportability(
            ReportGrouping::enrichEquipmentWithOpenReports(
                $query->select($select)->orderBy('equipment_table.equipment_name')->get(),
                (int) $roomId
            )
        );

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
    | GET REPORTER INFORMATION
    |--------------------------------------------------------------------------
    */

    // =====================================================
    // GET REPORTER INFORMATION
    // PUBLIC VISITORS ONLY GET THE REPORTER THEY VERIFIED IN PHASE 1;
    // SIGNED-IN STAFF (WALK-IN LOGGING) CAN LOOK UP ANY EMPLOYEE ID
    // =====================================================

    public function getReporter(Request $request, $employeeId)
    {
        if (! $request->user()) {
            $reporter = ReporterPins::sessionMatches($request, (string) $employeeId);

            return response()->json($reporter ? [
                'reporter_full_name' => $reporter->reporter_full_name,
                'reporter_status' => $reporter->reporter_status,
            ] : null);
        }

        $reporter = DB::table('reporters_table')
            ->where('reporter_employee_id', $employeeId)
            ->first();

        if (! $reporter) {
            return response()->json(null);
        }

        // Try to resolve a linked custodian / department for this employee id.
        $custodian = DB::table('custodians_table as c')
            ->leftJoin('departments_table as d', 'd.department_id', '=', 'c.custodian_department_id')
            ->where(function ($q) use ($employeeId, $reporter) {
                $q->where('c.custodian_employee_id', $employeeId)
                  ->orWhere('c.custodian_reporter_id', DB::table('reporters_table')->where('reporter_employee_id', $employeeId)->value('reporter_id'));
            })
            ->where('c.custodian_status', '!=', 'Inactive')
            ->select('c.custodian_id', 'c.custodian_department_id', 'd.department_name')
            ->first();

        return response()->json([
            'reporter_full_name' => $reporter->reporter_full_name,
            'reporter_status' => $reporter->reporter_status,
            'department_id' => $custodian->custodian_department_id ?? null,
            'department_name' => $custodian->department_name ?? null,
        ]);
    }

    public function getAssignedEquipment(Request $request, $employeeId)
    {
        if (! $request->user() && ! ReporterPins::sessionMatches($request, (string) $employeeId)) {
            return response()->json([
                'equipment' => [],
                'default_room_id' => null,
                'default_room_name' => null,
            ]);
        }

        $employeeId = (string) $employeeId;
        $equipment = PropertyAssignments::reportableForEmployee($employeeId);
        $hint = PropertyAssignments::reporterDefaultRoom($employeeId, $equipment);

        return response()->json([
            'equipment' => $equipment->values(),
            'default_room_id' => $hint['room_id'] ?? null,
            'default_room_name' => $hint['room_name'] ?? null,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | PHASE 1: VERIFY EMPLOYEE ID + PIN
    |--------------------------------------------------------------------------
    */

    public function verifyPin(Request $request)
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

        // New session ID without rotating the CSRF token the open report form still uses.
        $request->session()->migrate(true);
        ReporterPins::startSession($request, $result['reporter']);

        return response()->json($this->pinSessionPayload($result['reporter']));
    }

    public function pinSession(Request $request)
    {
        $reporter = ReporterPins::sessionReporter($request);

        return response()->json($reporter
            ? $this->pinSessionPayload($reporter)
            : ['success' => false]);
    }

    public function exitPin(Request $request)
    {
        ReporterPins::endSession($request);

        return response()->json(['success' => true]);
    }

    private function pinSessionPayload(object $reporter): array
    {
        return [
            'success' => true,
            'reporter_employee_id' => $reporter->reporter_employee_id,
            'reporter_full_name' => $reporter->reporter_full_name,
            'reporter_status' => $reporter->reporter_status,
            'idle_minutes' => ReporterPins::SESSION_IDLE_MINUTES,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | FORGOT PIN
    | Same answer for every employee ID so the response never reveals who exists.
    |--------------------------------------------------------------------------
    */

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

    public function showPinReset(string $token)
    {
        $reset = ReporterPins::findReset($token);

        if (! $reset) {
            return redirect('/')
                ->with('success', 'That PIN reset link is invalid, already used, or expired. Choose Forgot PIN again to get a new one.')
                ->with('success_title', 'Link expired');
        }

        return view('landing.reset-reporter-pin', [
            'token' => $token,
            'reporterName' => $reset->reporter_full_name,
            'employeeId' => $reset->reporter_employee_id,
            'expiresAt' => $reset->expires_at,
        ]);
    }

    public function completePinReset(Request $request, string $token)
    {
        $reset = ReporterPins::findReset($token);

        if (! $reset) {
            return redirect('/')
                ->with('success', 'That PIN reset link is invalid, already used, or expired. Choose Forgot PIN again to get a new one.')
                ->with('success_title', 'Link expired');
        }

        $request->validate([
            'pin' => ['required', 'digits:'.ReporterPins::LENGTH, 'confirmed'],
        ], [
            'pin.digits' => 'PIN must be exactly '.ReporterPins::LENGTH.' digits.',
            'pin.confirmed' => 'The two PINs do not match.',
        ]);

        if (ReporterPins::matchesCurrentPin((int) $reset->reporter_id, $request->pin)) {
            return back()->withErrors(['pin' => 'This PIN cannot be used again. Choose a new PIN.']);
        }

        if ($reason = ReporterPins::weaknessReason($request->pin)) {
            return back()->withErrors(['pin' => $reason]);
        }

        ReporterPins::completeReset($reset, $request->pin);

        return redirect('/')
            ->with('success', 'Your new PIN is saved. Use it with your employee ID '.$reset->reporter_employee_id.' when you make a report.')
            ->with('success_title', 'PIN updated')
            ->with('open_report', true);
    }

    // REPORTCONTROLLER.PHP

    public function getSuggestions($equipmentId)
    {
        $equipment = DB::table(
            'equipment_table'
        )
        ->where(
            'equipment_id',
            $equipmentId
        )
        ->first();

        if (!$equipment) {

            return response()->json([]);

        }

        return response()->json(
            SuggestedIssues::namesForEquipment($equipment)
        );
    }

    /** Quick checks for the suggested issue the reporter picked on this equipment. */
    public function getIssueChecks(Request $request, $equipmentId)
    {
        $equipment = DB::table('equipment_table')->where('equipment_id', $equipmentId)->first();

        return response()->json([
            'checks' => $equipment ? IssueChecks::payloadsFor($equipment, (string) $request->query('issue', '')) : [],
        ]);
    }

    /** "That fixed it": no report is filed, but maintenance can see which checks solve problems. */
    public function selfFixed(Request $request)
    {
        $reporter = ReporterPins::ready() ? ReporterPins::sessionReporter($request) : null;

        if (! $reporter) {
            return response()->json([
                'success' => false,
                'pin_required' => true,
                'message' => 'Your reporter verification expired. Enter your employee ID and PIN again.',
            ], 401);
        }

        $validated = $request->validate([
            'equipment_id' => ['required', 'integer'],
            'check_id' => ['required', 'integer'],
        ]);

        $equipment = DB::table('equipment_table')->where('equipment_id', $validated['equipment_id'])->first();

        if (! $equipment || ! IssueChecks::recordSelfFix($equipment, (int) $validated['check_id'], $reporter, 'web')) {
            return response()->json(['success' => false, 'message' => 'That check was not found.'], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Glad it works now. No report was sent.',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | TEACHER ONLINE BORROWING (PIN session)
    |--------------------------------------------------------------------------
    */

    public function borrowBootstrap(Request $request, BorrowingSubmissionService $borrowing)
    {
        $reporter = ReporterPins::sessionReporter($request);

        if (! $reporter) {
            return response()->json([
                'success' => false,
                'pin_required' => true,
                'message' => 'Your verification expired. Enter your employee ID and PIN again.',
            ], 401);
        }

        $borrower = $borrowing->borrowerFromReporter($reporter);
        $caution = $borrowing->cautionForReporter($reporter);
        $blockStatus = \App\Support\BorrowerBlocklist::statusForReporter($reporter);
        $overdueRestricted = empty($blockStatus['has_active_pass'])
            && ((int) ($caution['overdue'] ?? 0)) > 0;

        $heldIds = $borrowing->activeHeldEquipmentIdsForBorrower(
            (int) ($borrower['custodian_id'] ?? 0),
            (string) ($borrower['name'] ?? '')
        );

        return response()->json([
            'success' => true,
            'borrower' => $borrower,
            'caution' => $caution,
            'block_status' => $blockStatus,
            'overdue_restricted' => $overdueRestricted,
            'equipment' => $borrowing->borrowableCatalog(true, $heldIds),
            'upcoming_reservations' => $borrowing->upcomingReservations(),
            'event_names' => EventNames::options()
                ->map(fn ($row) => (string) $row->event_name_label)
                ->values()
                ->all(),
            'event_types' => EventTypes::options()
                ->map(fn ($row) => (string) $row->event_type_name)
                ->values()
                ->all(),
        ]);
    }

    public function borrowEquipmentByQr(
        Request $request,
        string $qr,
        BorrowingSubmissionService $borrowing
    ) {
        $reporter = ReporterPins::sessionReporter($request);

        if (! $reporter) {
            return response()->json([
                'success' => false,
                'pin_required' => true,
                'message' => 'Your verification expired. Enter your employee ID and PIN again.',
            ], 401);
        }

        $borrower = $borrowing->borrowerFromReporter($reporter);
        $heldIds = $borrowing->activeHeldEquipmentIdsForBorrower(
            (int) ($borrower['custodian_id'] ?? 0),
            (string) ($borrower['name'] ?? '')
        );

        $result = $borrowing->resolveBorrowableByQr($qr, true, $heldIds);
        if (! ($result['success'] ?? false)) {
            return response()->json([
                'success' => false,
                'code' => $result['code'] ?? 'error',
                'message' => $result['message'] ?? 'Could not resolve this QR code.',
            ], (int) ($result['status'] ?? 422));
        }

        $eq = $result['equipment'];
        $targetName = mb_strtolower(trim((string) ($eq['name'] ?? '')));
        $targetRoomId = (int) ($eq['roomId'] ?? 0);
        $siblings = array_values(array_filter(
            $borrowing->borrowableCatalog(true, $heldIds),
            static fn (array $item) => (int) ($item['roomId'] ?? 0) === $targetRoomId
                && mb_strtolower(trim((string) ($item['name'] ?? ''))) === $targetName
                && (int) ($item['available'] ?? 0) > 0
        ));

        return response()->json([
            'success' => true,
            'type' => 'equipment',
            'equipment' => $eq,
            'siblings' => $siblings,
        ]);
    }

    public function storeTeacherBorrowing(Request $request, BorrowingSubmissionService $borrowing)
    {
        $reporter = ReporterPins::sessionReporter($request);
        $key = $reporter
            ? \App\Support\MobileSubmissions::key('borrow', $reporter->reporter_employee_id ?? null, $request->input('submission_id'))
            : null;

        return \App\Support\MobileSubmissions::once($key, fn () => $this->performStoreTeacherBorrowing($request, $borrowing));
    }

    private function performStoreTeacherBorrowing(Request $request, BorrowingSubmissionService $borrowing)
    {
        $reporter = ReporterPins::sessionReporter($request);

        if (! $reporter) {
            return response()->json([
                'success' => false,
                'pin_required' => true,
                'message' => 'Your verification expired. Enter your employee ID and PIN again.',
            ], 401);
        }

        $borrower = $borrowing->borrowerFromReporter($reporter);
        if (blank($borrower['name'] ?? null)) {
            return response()->json([
                'success' => false,
                'message' => 'Your reporter profile is missing a name. Ask the administrator to update it.',
            ], 422);
        }

        $blockStatus = \App\Support\BorrowerBlocklist::statusForReporter($reporter);
        if (! empty($blockStatus['blocked']) && empty($blockStatus['has_active_pass'])) {
            return response()->json([
                'success' => false,
                'blocked' => true,
                'block_status' => $blockStatus,
                'message' => 'Your borrowing access is currently restricted. Submit an urgent borrow request for System Administrator approval.',
            ], 403);
        }

        $caution = $borrowing->cautionForReporter($reporter);
        if (empty($blockStatus['has_active_pass']) && ((int) ($caution['overdue'] ?? 0)) > 0) {
            return response()->json([
                'success' => false,
                'overdue_restricted' => true,
                'caution' => $caution,
                'message' => 'Borrowing is restricted while you have overdue equipment. Return overdue items first to restore borrowing access.',
            ], 403);
        }

        $payload = $request->only([
            'borrowing_date',
            'borrowing_expected_return_date',
            'borrowing_purpose',
            'borrowing_event_name',
            'borrowing_event_type',
            'borrowing_event_location',
            'items',
        ]);

        $payload['borrowing_borrower_name'] = $borrower['name'];
        $payload['borrowing_borrower_department'] = $borrower['department'];
        $payload['borrowing_borrower_custodian_id'] = $borrower['custodian_id'];

        try {
            $result = $borrowing->create($payload, (string) $request->ip(), null, 'online');
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first() ?: 'Please check the borrow form and try again.';

            return response()->json([
                'success' => false,
                'message' => $message,
                'errors' => $e->errors(),
            ], 422);
        } catch (RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        ReporterPins::endSession($request);

        $lineCount = (int) ($result['line_count'] ?? 0);
        $slip = $result['slip_no'] ?? null;
        if (
            $slip
            && ! empty($blockStatus['blocked'])
            && ! empty($blockStatus['has_active_pass'])
            && Schema::hasColumn('borrowing_records_table', 'borrowing_is_watched')
        ) {
            DB::table('borrowing_records_table')
                ->where('borrowing_transaction_no', (string) $slip)
                ->update([
                    'borrowing_is_watched' => true,
                    'borrowing_override_request_id' => $blockStatus['pass_override_id'] ?? null,
                ]);
        }
        if ($slip) {
            \App\Support\BorrowingDecisionMail::sendSubmitted((string) $slip);
        }
        $borrowFrom = $result['borrow_from'] ?? ($payload['borrowing_date'] ?? null);
        $expectedReturn = $result['expected_return'] ?? ($payload['borrowing_expected_return_date'] ?? null);
        $status = $result['status'] ?? 'Pending';

        $message = $lineCount > 1
            ? "Your request for {$lineCount} items was submitted."
            : 'Your request for 1 item was submitted.';

        return response()->json([
            'success' => true,
            'message' => $message,
            'slip_no' => $slip,
            'line_count' => $lineCount,
            'status' => $status,
            'borrower_name' => $result['borrower_name'] ?? $borrower['name'],
            'borrow_from' => $borrowFrom,
            'expected_return' => $expectedReturn,
            'next_step' => 'A confirmation was sent to your email. Wait for the property custodian to review your request — you’ll be notified by email once it’s approved for pickup.',
        ]);
    }

    public function storeUrgentBorrowRequest(Request $request)
    {
        $reporter = ReporterPins::sessionReporter($request);

        if (! $reporter) {
            return response()->json([
                'success' => false,
                'pin_required' => true,
                'message' => 'Your verification expired. Enter your employee ID and PIN again.',
            ], 401);
        }

        $validated = $request->validate([
            'urgent_purpose' => ['required', 'string', 'min:10', 'max:800'],
        ], [
            'urgent_purpose.required' => 'Please explain why you urgently need to borrow equipment.',
            'urgent_purpose.min' => 'Please provide a brief explanation (at least 10 characters).',
        ]);

        try {
            $override = \App\Support\BorrowerBlocklist::submitUrgentRequest(
                $reporter,
                $validated['urgent_purpose']
            );
        } catch (RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Your urgent borrow request was sent to the System Administrator. You will receive an email once reviewed.',
            'pending_request' => [
                'override_id' => (int) $override->override_id,
                'urgent_purpose' => (string) $override->urgent_purpose,
                'created_at' => now()->format('M j, Y g:i A'),
            ],
            'block_status' => \App\Support\BorrowerBlocklist::statusForReporter($reporter),
        ]);
    }

    public function borrowStatus(Request $request, BorrowingSubmissionService $borrowing)
    {
        $reporter = ReporterPins::sessionReporter($request);

        if (! $reporter) {
            return response()->json([
                'success' => false,
                'pin_required' => true,
                'message' => 'Your verification expired. Enter your employee ID and PIN again.',
            ], 401);
        }

        $borrower = $borrowing->borrowerFromReporter($reporter);
        $slips = $borrowing->onlineSlipsForReporter($reporter);

        return response()->json([
            'success' => true,
            'borrower' => $borrower,
            'slips' => $slips,
        ]);
    }

    public function updateTeacherBorrowing(
        Request $request,
        string $slipNo,
        BorrowingSubmissionService $borrowing
    ) {
        $reporter = ReporterPins::sessionReporter($request);

        if (! $reporter) {
            return response()->json([
                'success' => false,
                'pin_required' => true,
                'message' => 'Your verification expired. Enter your employee ID and PIN again.',
            ], 401);
        }

        $payload = $request->only([
            'borrowing_date',
            'borrowing_expected_return_date',
            'borrowing_purpose',
            'borrowing_event_location',
            'items',
        ]);

        try {
            $result = $borrowing->updatePendingOnlineSlip(
                $slipNo,
                $reporter,
                $payload,
                (string) $request->ip()
            );
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first() ?: 'Please check the borrow form and try again.';

            return response()->json([
                'success' => false,
                'message' => $message,
                'errors' => $e->errors(),
            ], 422);
        } catch (RuntimeException $e) {
            $code = (int) $e->getCode();
            $status = in_array($code, [403, 404, 409, 422], true) ? $code : 422;

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], $status);
        }

        return response()->json([
            'success' => true,
            'message' => "Borrow request {$result['slip_no']} updated.",
            'slip_no' => $result['slip_no'],
            'line_count' => $result['line_count'],
            'status' => $result['status'],
            'borrow_from' => $result['borrow_from'],
            'expected_return' => $result['expected_return'],
        ]);
    }

    public function cancelTeacherBorrowing(
        Request $request,
        string $slipNo,
        BorrowingSubmissionService $borrowing
    ) {
        $reporter = ReporterPins::sessionReporter($request);

        if (! $reporter) {
            return response()->json([
                'success' => false,
                'pin_required' => true,
                'message' => 'Your verification expired. Enter your employee ID and PIN again.',
            ], 401);
        }

        try {
            $result = $borrowing->cancelPendingOnlineSlip(
                $slipNo,
                $reporter,
                (string) $request->ip()
            );
        } catch (RuntimeException $e) {
            $code = (int) $e->getCode();
            $status = in_array($code, [403, 404, 409, 422], true) ? $code : 422;

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], $status);
        }

        return response()->json([
            'success' => true,
            'message' => "Borrow request {$result['slip_no']} cancelled.",
            'slip_no' => $result['slip_no'],
            'status' => $result['status'],
            'cancelled_count' => $result['cancelled_count'],
        ]);
    }

}

