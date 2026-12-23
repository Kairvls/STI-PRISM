<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use App\Services\ReportSubmissionService;
use App\Support\Custodians;
use App\Support\Departments;
use App\Support\EquipmentTimeline;
use App\Support\EquipmentAcquisition;
use App\Support\EquipmentBatchIntake;
use App\Support\EquipmentConditions;
use App\Support\EquipmentInventoryStatuses;
use App\Support\EquipmentStockLedger;
use App\Support\AdminPortal;
use App\Support\BorrowingFees;
use App\Support\IssueChecks;
use App\Support\MaintenanceAttentionSummary;
use App\Support\ReportGrouping;
use App\Support\ReplacementRequestBasket;
use App\Support\ReplacementStock;
use App\Support\BorrowReportConflicts;
use App\Support\ReportItems;
use App\Support\PersonNames;
use App\Support\ReporterApprovals;
use App\Support\ReporterImport;
use App\Support\ReporterPins;
use App\Support\ReportSeverity;
use App\Support\RoomCategories;
use App\Support\RoomDepartments;
use App\Support\RoomName;
use App\Support\RoomStatuses;
use App\Support\SuggestedIssues;
use App\Support\EquipmentQrCodes;
use App\Support\EquipmentViewReturn;
use App\Support\ReportDetailsReturn;
use App\Support\EquipmentLifecycle;
use App\Support\EquipmentAuditPack;
use App\Support\ReporterAuditPack;
use App\Support\EquipmentConditionHistory;
use App\Support\EquipmentMonitoring;
use App\Support\EquipmentNextMaintenance;
use App\Support\EquipmentOpenBalance;
use App\Support\EquipmentTrackingModes;
use App\Support\EquipmentSchedules;
use App\Support\PropertyAssignments;
use App\Support\ReceivableStockLines;
use App\Support\ReceivableStockImporter;
use App\Support\SemesterInspections;
use App\Support\StockMovementHistory;
use App\Support\ReplacementDeliveries;
use App\Support\RoleAccess;
use App\Support\BulkQuantityTransfer;
use App\Support\TransferDestinations;
use App\Support\DisposalRequests;
use App\Support\TransferLocks;
use App\Support\TransferRequests;
use App\Support\WorkflowNotifier;
use App\Support\BuildingLayout3D;
use App\Models\RoomActivityLog;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class MaintenanceController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | DASHBOARD
    |--------------------------------------------------------------------------
    */

    // =====================================================
    // REPLACE YOUR CURRENT dashboard() METHOD
    // STARTING HERE
    // =====================================================

    public function dashboard()
    {
        // =====================================================
        // CURRENT LOGGED IN USER
        // =====================================================

        $user = Auth::user();


        // =====================================================
        // ACTIVE / OPEN REPORT STATISTICS
        // =====================================================

        $pendingReports = DB::table('reports_table')
            ->where('report_current_status', 'Pending')
            ->where('report_is_archived', false)
            ->count();


        $urgentReports = DB::table('reports_table')
            ->where('report_urgency_level', 'Urgent')
            ->whereNotIn(
                'report_current_status',
                [
                    'Resolved',
                    'Rejected',
                    'For Replacement',
                ]
            )
            ->where('report_is_archived', false)
            ->count();


        $underMaintenance = DB::table('equipment_table')
            ->where(
                'equipment_inventory_status',
                'Under Maintenance'
            )
            ->count();

        // =====================================================
        // TOTAL EQUIPMENT
        // USED BY EQUIPMENT STATISTICS CARD
        // =====================================================

        $totalEquipment = DB::table('equipment_table')
            ->where(
                'equipment_inventory_status',
                '!=',
                'Disposed'
            )
            ->count();


        $borrowedEquipment = DB::table('borrowing_records_table')
            ->where('borrowing_status', 'Borrowed')
            ->count();


        // =====================================================
        // PENDING REPORTS SUBMITTED TODAY
        // =====================================================

        $pendingReportsToday = DB::table('reports_table')
            ->where('report_current_status', 'Pending')
            ->whereDate('report_submitted_at', today())
            ->where('report_is_archived', false)
            ->count();


        // =====================================================
        // DAILY REMINDER COUNTS
        // Urgent: pending or overdue
        // Non-urgent: remind from preferred date, or after 2 days (Medium) / 5 days (Low) if none
        // =====================================================

        $attentionCounts = MaintenanceAttentionSummary::counts();
        $urgentReportsNeedingAction = $attentionCounts['urgentReportsNeedingAction'];
        $nonUrgentReportsNeedingAction = $attentionCounts['nonUrgentReportsNeedingAction'];
        $overdueMaintenance = $attentionCounts['overdueMaintenance'];


        // =====================================================
        // URGENT REPORT LIST
        // LATEST 5 ACTIVE URGENT REPORTS
        // =====================================================

        $urgentReportList = DB::table('reports_table')

            ->leftJoin(
                'rooms_table',
                'reports_table.report_room_id',
                '=',
                'rooms_table.room_id'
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

            ->where(
                'reports_table.report_urgency_level',
                'Urgent'
            )

            ->whereNotIn(
                'reports_table.report_current_status',
                [
                    'Resolved',
                    'Rejected',
                    'For Replacement',
                ]
            )

            ->where(
                'reports_table.report_is_archived',
                false
            )

            ->select(array_values(array_filter([
                'reports_table.*',
                'rooms_table.room_name',
                'floors_table.floor_level',
                'buildings_table.building_name',
                'equipment_table.equipment_name',
                'reporters_table.reporter_full_name',
                ...\App\Support\EquipmentIdentity::columns(),
            ])))

            ->orderBy(
                'reports_table.report_submitted_at',
                'desc'
            )

            ->limit(5)

            ->get();


        // =====================================================
        // DASHBOARD QUICK ACTION MODAL DATA
        // =====================================================


        // =====================================================
        // EQUIPMENT CATEGORIES
        // USED BY ADD EQUIPMENT MODAL
        // =====================================================

        $categories = collect();

        $usedAssetTags = collect();

        // =====================================================
        // EQUIPMENT
        // USED BY SCHEDULE AND BORROWING MODALS
        // =====================================================

        $equipment = collect();

        // Create-schedule modal: Active equipment with a generated QR (matches Schedules module)
        $scheduleEquipment = DB::table('equipment_table')
            ->leftJoin(
                'rooms_table',
                'equipment_table.equipment_room_id',
                '=',
                'rooms_table.room_id'
            )
            ->where('equipment_inventory_status', 'Active')
            ->whereNotNull('equipment_table.equipment_qr_code')
            ->where('equipment_table.equipment_qr_code', '!=', '')
            ->select(
                'equipment_table.equipment_id',
                'equipment_table.equipment_name',
                'equipment_table.equipment_asset_tag',
                'equipment_table.equipment_qr_code',
                'rooms_table.room_name'
            )
            ->orderBy('equipment_name')
            ->get();

        $scheduleEquipmentJson = $scheduleEquipment->map(fn ($item) => [
            'id' => (int) $item->equipment_id,
            'name' => (string) $item->equipment_name,
            'room' => (string) ($item->room_name ?? ''),
            'qr' => (string) ($item->equipment_qr_code ?? ''),
            'assetTag' => (string) ($item->equipment_asset_tag ?? ''),
        ])->values();


        // =====================================================
        // NEW DASHBOARD DATA
        //
        // REPORT TREND
        // LAST 30 DAYS
        // =====================================================

        $reportTrendStartDate =
            now()
                ->copy()
                ->subDays(29)
                ->startOfDay();


        $reportTrendEndDate =
            now()
                ->copy()
                ->endOfDay();


        // =====================================================
        // GET DATABASE COUNTS GROUPED BY DATE
        // =====================================================

        $reportTrendRows = DB::table('reports_table')

            ->selectRaw(
                '
                DATE(report_submitted_at) AS report_date,
                COUNT(*) AS report_count
                '
            )

            ->whereBetween(
                'report_submitted_at',
                [
                    $reportTrendStartDate,
                    $reportTrendEndDate,
                ]
            )

            ->groupByRaw(
                'DATE(report_submitted_at)'
            )

            ->orderByRaw(
                'DATE(report_submitted_at)'
            )

            ->get()

            ->keyBy('report_date');


        // =====================================================
        // BUILD ALL 30 DAYS
        //
        // DAYS WITHOUT REPORTS MUST STILL APPEAR AS ZERO
        // =====================================================

        $reportTrendLabels = [];

        $reportTrendData = [];


        for ($i = 29; $i >= 0; $i--) {

            $date =
                now()
                    ->copy()
                    ->subDays($i);


            $databaseDate =
                $date->format('Y-m-d');


            $reportTrendLabels[] =
                $date->format('M j');


            $reportTrendData[] =
                (int) (
                    $reportTrendRows
                        ->get($databaseDate)
                        ->report_count
                    ?? 0
                );

        }

        // =====================================================
        // ACTIVE REPORT TREND
        // LAST 30 DAYS
        //
        // COUNTS REPORTS SUBMITTED EACH DAY
        // THAT ARE STILL PENDING OR PROCESSING
        // =====================================================

        $activeReportTrendRows = DB::table('reports_table')

            ->selectRaw(
                '
                DATE(report_submitted_at) AS report_date,
                COUNT(*) AS report_count
                '
            )

            ->whereIn(
                'report_current_status',
                [
                    'Pending',
                    'Processing',
                ]
            )

            ->where(
                'report_is_archived',
                false
            )

            ->whereBetween(
                'report_submitted_at',
                [
                    $reportTrendStartDate,
                    $reportTrendEndDate,
                ]
            )

            ->groupByRaw(
                'DATE(report_submitted_at)'
            )

            ->orderByRaw(
                'DATE(report_submitted_at)'
            )

            ->get()

            ->keyBy('report_date');


        // =====================================================
        // BUILD ALL 30 DAYS
        // DAYS WITHOUT ACTIVE REPORTS = ZERO
        // =====================================================

        $activeReportTrendLabels = [];

        $activeReportTrendData = [];


        for ($i = 29; $i >= 0; $i--) {

            $date = now()
                ->copy()
                ->subDays($i);


            $databaseDate =
                $date->format('Y-m-d');


            $activeReportTrendLabels[] =
                $date->format('M j');


            $activeReportTrendData[] =
                (int) (
                    $activeReportTrendRows
                        ->get($databaseDate)
                        ->report_count
                    ?? 0
                );

        }


        // =====================================================
        // NEW DASHBOARD DATA
        //
        // REPORT STATUS DONUT CHART
        // ALL NON ARCHIVED REPORTS
        // =====================================================

        $reportStatusRows = DB::table('reports_table')

            ->select(
                'report_current_status'
            )

            ->selectRaw(
                'COUNT(*) AS status_count'
            )

            ->where(
                'report_is_archived',
                false
            )

            ->groupBy(
                'report_current_status'
            )

            ->pluck(
                'status_count',
                'report_current_status'
            );


        // =====================================================
        // FIXED STATUS ORDER
        //
        // THIS KEEPS THE CHART ORDER CONSISTENT
        // =====================================================

        $reportStatusChart = [

            'labels' => \App\Support\ReportStatuses::ALL,

            'data' => collect(\App\Support\ReportStatuses::ALL)
                ->map(fn (string $label) => (int) $reportStatusRows->get($label, 0))
                ->all(),

        ];


        $reportsByLocation = collect();
        $resolutionRate = 0;
        $rooms = collect();
        $locationHealth = [
            'normal' => 0,
            'maintenance_needed' => 0,
            'critical' => 0,
        ];
        $mostReportedLocation = null;

        // =====================================================
        // RECENT ACTIVITIES
        // LATEST 5 RECORDS
        // =====================================================

        // =====================================================
        // RECENT ACTIVITIES
        // REAL MAINTENANCE PERSONNEL AUDIT LOGS
        // =====================================================

        $recentActivities = DB::table('audit_logs_table')

            // =================================================
            // ONLY ACTIVITIES PERFORMED BY CURRENT USER
            // =================================================

            ->where(
                'audit_log_user_id',
                Auth::id()
            )

            // =================================================
            // ONLY MAINTENANCE RELATED ACTIVITIES
            //
            // THIS PREVENTS PURCHASER OR OTHER MODULE LOGS
            // FROM APPEARING HERE.
            // =================================================

            ->whereNotNull(
                'audit_log_module'
            )

            // =================================================
            // NEWEST ACTIVITIES FIRST
            // =================================================

            ->orderByDesc(
                'audit_log_created_at'
            )

            ->limit(5)

            ->get();

        $recentActivityReports = ReportGrouping::reportsForTicketRewrite($recentActivities);

        $recentActivities = $recentActivities

            // =================================================
            // CONVERT AUDIT LOG DATA INTO THE FORMAT EXPECTED
            // BY YOUR EXISTING DASHBOARD.BLADE.PHP
            // =================================================

            ->map(function ($activity) use ($recentActivityReports) {

                // =================================================
                // BASIC ACTIVITY INFORMATION
                // =================================================

                $activity->title =
                    $activity->audit_log_action
                    ?? 'System Activity';

                $activity->description = ReportGrouping::rewriteReportHashes(
                    $activity->audit_log_description ?? 'Activity recorded.',
                    $recentActivityReports
                );

                $activity->created_at =
                    $activity->audit_log_created_at;


                // =================================================
                // REPORT ID
                //
                // ONLY SET THIS WHEN THE ACTIVITY BELONGS
                // TO REPORTS_TABLE.
                // =================================================

                $activity->report_id =
                    $activity->audit_log_table_name === 'reports_table'
                        ? $activity->audit_log_reference_id
                        : null;

                // =================================================
                // ACTIVITY DESTINATION
                //
                // DETERMINE WHERE THE VIEW BUTTON SHOULD GO
                // BASED ON THE AUDIT LOG SOURCE.
                // =================================================

                $activity->url = match (
                    $activity->audit_log_table_name
                ) {

                    'reports_table' =>
                        $activity->audit_log_reference_id
                            ? url(
                                '/maintenance/reports/details/'
                                . $activity->audit_log_reference_id
                            )
                            : null,

                    'equipment_table' =>
                        $activity->audit_log_reference_id
                            ? url(
                                '/maintenance/equipment/view/'
                                . $activity->audit_log_reference_id
                            )
                            : null,

                    'maintenance_schedules_table' =>
                        url('/maintenance/schedules/all'),

                    'borrowing_records_table' =>
                        RoleAccess::isAdmin(auth()->user()) ? url('/admin/borrowing') : null,

                    'rooms_table' =>
                        $activity->audit_log_reference_id
                            ? url('/maintenance/property-assignments/rooms/'.$activity->audit_log_reference_id)
                            : null,

                    default =>
                        null,
                };


                // =================================================
                // ICON BASED ON MODULE
                // =================================================

                $activity->icon = match (
                    $activity->audit_log_module
                ) {

                    'Reports' =>
                        'clipboard-list',

                    'Equipment' =>
                        'monitor',

                    'Schedules' =>
                        'calendar',

                    'Borrowing' =>
                        'package',

                    'Infrastructure' =>
                        'building-2',

                    default =>
                        'activity',
                };


                // =================================================
                // DEFAULT ICON APPEARANCE
                // =================================================

                $activity->background =
                    '#f3f4f6';

                $activity->color =
                    '#374151';


                return $activity;
            });

        // =====================================================
        // ACTIVITY PREVIEW
        // LATEST 15 ACTIVITIES FOR DASHBOARD MODAL
        // =====================================================

        $activityPreview = DB::table('audit_logs_table')

            // =================================================
            // ONLY CURRENT LOGGED IN MAINTENANCE PERSONNEL
            // =================================================

            ->where(
                'audit_log_user_id',
                Auth::id()
            )

            // =================================================
            // ONLY MODULE BASED ACTIVITIES
            // =================================================

            ->whereNotNull(
                'audit_log_module'
            )

            // =================================================
            // NEWEST FIRST
            // =================================================

            ->orderByDesc(
                'audit_log_created_at'
            )

            ->limit(15)

            ->get();

        $activityPreviewReports = ReportGrouping::reportsForTicketRewrite($activityPreview);

        $activityPreview = $activityPreview

            // =================================================
            // PREPARE FOR DASHBOARD MODAL
            // =================================================

            ->map(function ($activity) use ($activityPreviewReports) {

                // =================================================
                // ACTIVITY INFORMATION
                // =================================================

                $activity->title =
                    $activity->audit_log_action
                    ?? 'System Activity';

                $activity->description = ReportGrouping::rewriteReportHashes(
                    $activity->audit_log_description ?? 'Activity recorded.',
                    $activityPreviewReports
                );

                $activity->created_at =
                    $activity->audit_log_created_at;


                // =================================================
                // ICON
                // =================================================

                $activity->icon = match (
                    $activity->audit_log_module
                ) {
                    'Reports' =>
                        'clipboard-list',

                    'Equipment' =>
                        'monitor',

                    'Schedules' =>
                        'calendar',

                    'Borrowing' =>
                        'package',

                    'Infrastructure' =>
                        'building-2',

                    default =>
                        'activity',
                };


                // =================================================
                // ACTIVITY DESTINATION
                // =================================================

                $activity->url = match (
                    $activity->audit_log_table_name
                ) {

                    'reports_table' =>
                        $activity->audit_log_reference_id
                            ? url(
                                '/maintenance/reports/details/'
                                . $activity->audit_log_reference_id
                            )
                            : null,

                    'equipment_table' =>
                        $activity->audit_log_reference_id
                            ? url(
                                '/maintenance/equipment/view/'
                                . $activity->audit_log_reference_id
                            )
                            : null,

                    'maintenance_schedules_table' =>
                        url('/maintenance/schedules/all'),

                    'borrowing_records_table' =>
                        RoleAccess::isAdmin(auth()->user()) ? url('/admin/borrowing') : null,

                    'rooms_table' =>
                        $activity->audit_log_reference_id
                            ? url('/maintenance/property-assignments/rooms/'.$activity->audit_log_reference_id)
                            : null,

                    default =>
                        null,
                };


                return $activity;
            });

        // =====================================================
        // BUILD CALENDAR EVENTS
        // Equipment maintenance + room inspections + semestral
        // =====================================================

        $calendarEvents = collect();

        if (Schema::hasTable('maintenance_schedules_table')) {
            $calendarSchedules = DB::table('maintenance_schedules_table')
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
                ->select(array_values(array_filter([
                    'maintenance_schedules_table.maintenance_schedule_id',
                    'maintenance_schedules_table.maintenance_schedule_title',
                    'maintenance_schedules_table.maintenance_schedule_description',
                    'maintenance_schedules_table.maintenance_schedule_frequency',
                    'maintenance_schedules_table.maintenance_schedule_next_date',
                    'maintenance_schedules_table.maintenance_schedule_last_date',
                    'maintenance_schedules_table.maintenance_schedule_status',
                    'equipment_table.equipment_name',
                    'rooms_table.room_name',
                    ...\App\Support\EquipmentIdentity::columns(),
                ])))
                ->orderBy('maintenance_schedules_table.maintenance_schedule_next_date', 'asc')
                ->get();

            foreach ($calendarSchedules as $schedule) {
                $scheduleDate = \Carbon\Carbon::parse($schedule->maintenance_schedule_next_date);
                $title = $schedule->maintenance_schedule_title
                    ?: ($schedule->equipment_name ?: 'Equipment maintenance');
                $status = (string) ($schedule->maintenance_schedule_status ?: 'Active');
                if (strcasecmp($status, 'Completed') !== 0 && $scheduleDate->copy()->startOfDay()->lt(today())) {
                    $status = 'Overdue';
                }
                $meta = collect([
                    ($schedule->equipment_name && $schedule->equipment_name !== $title) ? $schedule->equipment_name : null,
                    $schedule->room_name ?? null,
                    $schedule->maintenance_schedule_frequency ?? null,
                ])->filter()->implode(' · ');
                $href = url('/maintenance/schedules/all?search='.urlencode($title));

                $calendarEvents->push([
                    'id' => $schedule->maintenance_schedule_id,
                    'type' => 'schedule',
                    'date' => $scheduleDate->format('Y-m-d'),
                    'date_label' => $scheduleDate->format('M j, Y'),
                    'time' => null,
                    'title' => $title,
                    'description' => $schedule->equipment_name
                        ?? $schedule->maintenance_schedule_description
                        ?? 'Scheduled Maintenance',
                    'location' => $schedule->room_name ?? 'Unknown Room',
                    'urgent' => false,
                    'status' => $status,
                    'frequency' => $schedule->maintenance_schedule_frequency,
                    'identity' => \App\Support\EquipmentIdentity::label($schedule),
                    'meta' => $meta,
                    'badge' => 'Equipment',
                    'tone' => 'equipment',
                    'href' => $href,
                    'url' => $href,
                ]);
            }
        }

        if (\App\Support\RoomInspections::ready()) {
            $roomSchedules = DB::table(\App\Support\RoomInspections::SCHEDULES.' as s')
                ->leftJoin('rooms_table as r', 'r.room_id', '=', 's.room_inspection_schedule_room_id')
                ->whereNotNull('s.room_inspection_schedule_next_date')
                ->orderBy('s.room_inspection_schedule_next_date')
                ->get([
                    's.room_inspection_schedule_id',
                    's.room_inspection_schedule_title',
                    's.room_inspection_schedule_next_date',
                    's.room_inspection_schedule_status',
                    's.room_inspection_schedule_frequency',
                    'r.room_name',
                ]);

            foreach ($roomSchedules as $row) {
                $when = \Carbon\Carbon::parse($row->room_inspection_schedule_next_date);
                $title = $row->room_inspection_schedule_title ?: 'Room inspection';
                $status = (string) ($row->room_inspection_schedule_status ?: 'Active');
                if (strcasecmp($status, 'Completed') !== 0 && $when->copy()->startOfDay()->lt(today())) {
                    $status = 'Overdue';
                }
                $meta = collect([$row->room_name ?? null, $row->room_inspection_schedule_frequency ?? null])
                    ->filter()
                    ->implode(' · ');
                $href = \App\Support\SchedulePortal::schedulesUrl('/rooms');

                $calendarEvents->push([
                    'id' => $row->room_inspection_schedule_id ?? null,
                    'type' => 'room',
                    'date' => $when->format('Y-m-d'),
                    'date_label' => $when->format('M j, Y'),
                    'time' => null,
                    'title' => $title,
                    'description' => $row->room_name ?: 'Room inspection',
                    'location' => $row->room_name ?? 'Unknown Room',
                    'urgent' => false,
                    'status' => $status,
                    'frequency' => $row->room_inspection_schedule_frequency,
                    'identity' => '',
                    'meta' => $meta,
                    'badge' => 'Room',
                    'tone' => 'room',
                    'href' => $href,
                    'url' => $href,
                ]);
            }
        }

        if (Schema::hasTable('semester_inspection_campaigns_table')) {
            $campaigns = DB::table('semester_inspection_campaigns_table')
                ->whereNotNull('campaign_due_date')
                ->whereNotIn('campaign_status', ['Cancelled', 'Archived'])
                ->orderBy('campaign_due_date')
                ->get([
                    'campaign_id',
                    'campaign_title',
                    'campaign_academic_year',
                    'campaign_semester',
                    'campaign_due_date',
                    'campaign_status',
                ]);

            foreach ($campaigns as $row) {
                $when = \Carbon\Carbon::parse($row->campaign_due_date);
                $title = $row->campaign_title ?: 'Semestral inspection';
                $status = (string) ($row->campaign_status ?: 'Active');
                if (! in_array($status, ['Completed', 'Cancelled', 'Archived'], true) && $when->copy()->startOfDay()->lt(today())) {
                    $status = 'Overdue';
                }
                $meta = collect([$row->campaign_semester ?? null, $row->campaign_academic_year ?? null])
                    ->filter()
                    ->implode(' · ');
                $href = \App\Support\SchedulePortal::semesterUrl('/'.$row->campaign_id);

                $calendarEvents->push([
                    'id' => $row->campaign_id,
                    'type' => 'semestral',
                    'date' => $when->format('Y-m-d'),
                    'date_label' => $when->format('M j, Y'),
                    'time' => null,
                    'title' => $title,
                    'description' => $meta ?: 'Semestral inspection',
                    'location' => null,
                    'urgent' => false,
                    'status' => $status,
                    'frequency' => $row->campaign_semester,
                    'identity' => '',
                    'meta' => $meta,
                    'badge' => 'Semestral',
                    'tone' => 'semestral',
                    'href' => $href,
                    'url' => $href,
                ]);
            }
        }

        $calendarEvents = $calendarEvents
            ->sortBy(fn ($event) => $event['date'].' '.($event['time'] ?? '00:00'))
            ->values();

        // =====================================================
        // GROUP EVENTS BY DATE
        //
        // EXAMPLE:
        //
        // 2026-07-14 => [
        //     REPORT,
        //     REPORT,
        //     SCHEDULE,
        // ]
        // =====================================================

        $calendarEventsByDate =
            $calendarEvents->groupBy('date');


        // =====================================================
        // CURRENT MONTH CALENDAR TOTALS
        // =====================================================

        $calendarReportCount =
            $calendarEvents
                ->where('type', 'report')
                ->count();


        $calendarScheduleCount =
            $calendarEvents
                ->where('type', 'schedule')
                ->count();


        $calendarUrgentCount =
            $calendarEvents
                ->where('type', 'report')
                ->where('urgent', true)
                ->count();


        // =====================================================
        // DEFAULT SELECTED DATE
        //
        // TODAY IF TODAY IS INSIDE CURRENT CALENDAR MONTH
        // =====================================================

        $calendarSelectedDate =
            now()->format('Y-m-d');


        // =====================================================
        // PRESERVE YOUR EXISTING CURRENT MONTH ACTIVITY CHART
        //
        // WE WILL REMOVE IT FROM THE NEW BLADE LATER,
        // BUT KEEPING THE VARIABLE PREVENTS EXISTING BLADE ERRORS
        // WHILE YOU ARE BETWEEN PART 1 AND PART 2.
        // =====================================================

        $currentMonthStart =
            now()->startOfMonth();


        $currentMonthEnd =
            now()->endOfMonth();


        $monthlyReportDates =
            DB::table('reports_table')

                ->whereBetween(
                    'report_submitted_at',
                    [
                        $currentMonthStart,
                        $currentMonthEnd,
                    ]
                )

                ->pluck(
                    'report_submitted_at'
                );


        $reportActivityChart = [

            $monthlyReportDates
                ->filter(function ($date) {

                    $day =
                        \Carbon\Carbon::parse($date)->day;


                    return
                        $day >= 1
                        &&
                        $day <= 7;

                })
                ->count(),


            $monthlyReportDates
                ->filter(function ($date) {

                    $day =
                        \Carbon\Carbon::parse($date)->day;


                    return
                        $day >= 8
                        &&
                        $day <= 14;

                })
                ->count(),


            $monthlyReportDates
                ->filter(function ($date) {

                    $day =
                        \Carbon\Carbon::parse($date)->day;


                    return
                        $day >= 15
                        &&
                        $day <= 21;

                })
                ->count(),


            $monthlyReportDates
                ->filter(function ($date) {

                    $day =
                        \Carbon\Carbon::parse($date)->day;


                    return
                        $day >= 22
                        &&
                        $day <= 28;

                })
                ->count(),


            $monthlyReportDates
                ->filter(function ($date) {

                    $day =
                        \Carbon\Carbon::parse($date)->day;


                    return
                        $day >= 29;

                })
                ->count(),

        ];

        // =====================================================
        // EQUIPMENT CONDITION CHART
        //
        // CURRENT SNAPSHOT OF ALL REGISTERED EQUIPMENT.
        //
        // NO MONTH FILTER.
        // NO YEAR FILTER.
        // NO DROPDOWN.
        //
        // THE CHART AUTOMATICALLY UPDATES WHEN AN
        // EQUIPMENT CONDITION CHANGES.
        // =====================================================

        $equipmentConditionRows =
            DB::table('equipment_table')

                ->select(
                    'equipment_condition_status'
                )

                ->selectRaw(
                    'COUNT(*) AS condition_count'
                )

                // =================================================
                // ONLY INCLUDE EQUIPMENT WITH A CONDITION
                // =================================================

                ->whereNotNull(
                    'equipment_condition_status'
                )

                // =================================================
                // GROUP EQUIPMENT BY CURRENT CONDITION
                // =================================================

                ->groupBy(
                    'equipment_condition_status'
                )

                ->pluck(
                    'condition_count',
                    'equipment_condition_status'
                );


        // =====================================================
        // EQUIPMENT CONDITION CHART DATA
        //
        // FIXED ORDER IS IMPORTANT FOR YOUR CONCENTRIC
        // BUBBLE CHART DESIGN.
        //
        // THE JAVASCRIPT SORTS THESE FROM HIGHEST TO LOWEST
        // BEFORE DRAWING THE CIRCLES.
        // =====================================================

        $equipmentConditionChart = [

            'labels' => \App\Support\EquipmentConditions::ALL,

            'data' => collect(\App\Support\EquipmentConditions::ALL)
                ->map(fn (string $label) => (int) $equipmentConditionRows->get($label, 0))
                ->all(),

        ];

        // =====================================================
        // MAINTENANCE SCHEDULE WORKLOAD
        //
        // CURRENT PERIOD:
        // NEXT 30 DAYS INCLUDING TODAY
        //
        // PREVIOUS PERIOD:
        // PREVIOUS 30 DAYS BEFORE TODAY
        //
        // BOTH DATASETS USE THE SAME 30 X AXIS POSITIONS
        // SO THEY CAN BE COMPARED IN THE LINE CHART.
        // =====================================================


        // =====================================================
        // CURRENT PERIOD DATE RANGE
        // TODAY UNTIL 29 DAYS FROM TODAY
        // =====================================================

        $maintenanceWorkloadStartDate =
            now()
                ->copy()
                ->startOfDay();


        $maintenanceWorkloadEndDate =
            now()
                ->copy()
                ->addDays(29)
                ->endOfDay();


        // =====================================================
        // PREVIOUS PERIOD DATE RANGE
        // 30 DAYS BEFORE TODAY UNTIL YESTERDAY
        // =====================================================

        $maintenancePreviousWorkloadStartDate =
            now()
                ->copy()
                ->subDays(30)
                ->startOfDay();


        $maintenancePreviousWorkloadEndDate =
            now()
                ->copy()
                ->subDay()
                ->endOfDay();


        // =====================================================
        // CURRENT PERIOD QUERY
        //
        // GET ACTIVE MAINTENANCE SCHEDULES FOR NEXT 30 DAYS
        // =====================================================

        $maintenanceWorkloadRows =

            DB::table(
                'maintenance_schedules_table'
            )

                ->selectRaw(
                    '
                    maintenance_schedule_next_date AS schedule_date,
                    COUNT(*) AS schedule_count
                    '
                )

                ->whereNotNull(
                    'maintenance_schedule_next_date'
                )

                ->where(
                    'maintenance_schedule_status',
                    'Active'
                )

                ->whereBetween(

                    'maintenance_schedule_next_date',

                    [

                        $maintenanceWorkloadStartDate
                            ->toDateString(),

                        $maintenanceWorkloadEndDate
                            ->toDateString(),

                    ]

                )

                ->groupBy(
                    'maintenance_schedule_next_date'
                )

                ->orderBy(
                    'maintenance_schedule_next_date'
                )

                ->get()

                ->keyBy(
                    'schedule_date'
                );


        // =====================================================
        // PREVIOUS PERIOD QUERY
        //
        // GET MAINTENANCE SCHEDULE COUNTS FROM PREVIOUS 30 DAYS
        //
        // DO NOT FILTER ONLY ACTIVE HERE.
        //
        // WHY:
        //
        // A SCHEDULE FROM THE PREVIOUS PERIOD MAY NOW BE:
        // COMPLETED
        // OVERDUE
        // ACTIVE
        //
        // FILTERING ONLY ACTIVE WOULD REMOVE VALID HISTORICAL DATA.
        // =====================================================

        $maintenancePreviousWorkloadRows =

            DB::table(
                'maintenance_schedules_table'
            )

                ->selectRaw(
                    '
                    maintenance_schedule_next_date AS schedule_date,
                    COUNT(*) AS schedule_count
                    '
                )

                ->whereNotNull(
                    'maintenance_schedule_next_date'
                )

                ->whereBetween(

                    'maintenance_schedule_next_date',

                    [

                        $maintenancePreviousWorkloadStartDate
                            ->toDateString(),

                        $maintenancePreviousWorkloadEndDate
                            ->toDateString(),

                    ]

                )

                ->groupBy(
                    'maintenance_schedule_next_date'
                )

                ->orderBy(
                    'maintenance_schedule_next_date'
                )

                ->get()

                ->keyBy(
                    'schedule_date'
                );


        // =====================================================
        // BUILD CHART DATA
        //
        // BOTH ARRAYS MUST CONTAIN EXACTLY 30 VALUES.
        //
        // CURRENT:
        // INDEX 0 = TODAY
        // INDEX 29 = 29 DAYS FROM TODAY
        //
        // PREVIOUS:
        // INDEX 0 = 30 DAYS AGO
        // INDEX 29 = YESTERDAY
        // =====================================================

        $maintenanceWorkloadLabels = [];

        $maintenanceWorkloadData = [];

        $maintenancePreviousWorkloadData = [];


        for ($i = 0; $i < 30; $i++) {


            // =================================================
            // CURRENT PERIOD DATE
            // =================================================

            $currentDate =

                now()
                    ->copy()
                    ->addDays($i);


            $currentDatabaseDate =

                $currentDate
                    ->format('Y-m-d');


            // =================================================
            // PREVIOUS PERIOD DATE
            //
            // INDEX 0  = 30 DAYS AGO
            // INDEX 29 = YESTERDAY
            // =================================================

            $previousDate =

                now()
                    ->copy()
                    ->subDays(30)
                    ->addDays($i);


            $previousDatabaseDate =

                $previousDate
                    ->format('Y-m-d');


            // =================================================
            // X AXIS LABEL
            //
            // LABELS DISPLAY THE CURRENT PERIOD DATES.
            // =================================================

            $maintenanceWorkloadLabels[] =

                $currentDate
                    ->format('M j');


            // =================================================
            // CURRENT PERIOD VALUE
            // =================================================

            $maintenanceWorkloadData[] =

                (int) (

                    optional(

                        $maintenanceWorkloadRows
                            ->get($currentDatabaseDate)

                    )->schedule_count

                    ?? 0

                );


            // =================================================
            // PREVIOUS PERIOD VALUE
            // =================================================

            $maintenancePreviousWorkloadData[] =

                (int) (

                    optional(

                        $maintenancePreviousWorkloadRows
                            ->get($previousDatabaseDate)

                    )->schedule_count

                    ?? 0

                );

        }

        // =====================================================
        // MINI DASHBOARD CHARTS
        // LAST 7 DAYS
        // =====================================================

        $miniChartStartDate = now()
            ->copy()
            ->subDays(6)
            ->startOfDay();

        $miniChartEndDate = now()
            ->copy()
            ->endOfDay();


        // =====================================================
        // URGENT REPORTS
        // =====================================================

        $urgentChartRows = DB::table('reports_table')

            ->selectRaw('
                DATE(report_submitted_at) AS chart_date,
                COUNT(*) AS chart_count
            ')

            ->whereBetween(
                'report_submitted_at',
                [
                    $miniChartStartDate,
                    $miniChartEndDate,
                ]
            )

            ->where(
                'report_urgency_level',
                'Urgent'
            )

            ->whereNotIn(
                'report_current_status',
                [
                    'Resolved',
                    'Rejected',
                    'For Replacement',
                ]
            )

            ->groupByRaw(
                'DATE(report_submitted_at)'
            )

            ->orderByRaw(
                'DATE(report_submitted_at)'
            )

            ->get()

            ->keyBy('chart_date');


        // =====================================================
        // MAINTENANCE HISTORY
        // =====================================================

        $maintenanceChartRows = DB::table(
            'equipment_maintenance_history_table'
        )

            ->selectRaw('
                DATE(equipment_maintenance_created_at) AS chart_date,
                COUNT(*) AS chart_count
            ')

            ->whereBetween(
                'equipment_maintenance_created_at',
                [
                    $miniChartStartDate,
                    $miniChartEndDate,
                ]
            )

            ->groupByRaw(
                'DATE(equipment_maintenance_created_at)'
            )

            ->orderByRaw(
                'DATE(equipment_maintenance_created_at)'
            )

            ->get()

            ->keyBy('chart_date');


        // =====================================================
        // BORROWING HISTORY
        // =====================================================

        $borrowedChartRows = DB::table(
            'borrowing_records_table'
        )

            ->selectRaw('
                borrowing_date AS chart_date,
                COUNT(*) AS chart_count
            ')

            ->whereBetween(
                'borrowing_date',
                [
                    $miniChartStartDate->toDateString(),
                    $miniChartEndDate->toDateString(),
                ]
            )

            ->groupBy(
                'borrowing_date'
            )

            ->orderBy(
                'borrowing_date'
            )

            ->get()

            ->keyBy('chart_date');


        // =====================================================
        // BUILD COMPLETE 7 DAY ARRAYS
        // =====================================================

        $miniChartLabels = [];

        $urgentChartData = [];

        $maintenanceChartData = [];

        $borrowedChartData = [];


        for ($i = 6; $i >= 0; $i--) {

            $date = now()
                ->copy()
                ->subDays($i);

            $databaseDate =
                $date->format('Y-m-d');

            $miniChartLabels[] =
                $date->format('D');


            $urgentChartData[] =

                (int)(

                    optional(

                        $urgentChartRows
                            ->get($databaseDate)

                    )->chart_count

                    ?? 0

                );


            $maintenanceChartData[] =

                (int)(

                    optional(

                        $maintenanceChartRows
                            ->get($databaseDate)

                    )->chart_count

                    ?? 0

                );


            $borrowedChartData[] =

                (int)(

                    optional(

                        $borrowedChartRows
                            ->get($databaseDate)

                    )->chart_count

                    ?? 0

                );

        }


        // =====================================================
        // LIFECYCLE + SEMESTER INSPECTION SNAPSHOTS
        // =====================================================

        $lifecycleAlerts = EquipmentLifecycle::agingAlerts(5);
        try {
            $nearestLifespan = \App\Support\AdminDashboardLists::nearestLifespanBroadcasts(true);
        } catch (\Throwable) {
            $nearestLifespan = ['total' => 0, 'due' => [], 'rows' => []];
        }

        $overdueSchedules = collect();
        $latestBorrowed = collect();
        $overdueBorrowed = collect();
        try {
            if (Schema::hasTable('maintenance_schedules_table')) {
                $overdueSchedules = DB::table('maintenance_schedules_table as s')
                    ->leftJoin('equipment_table as e', 'e.equipment_id', '=', 's.maintenance_schedule_equipment_id')
                    ->leftJoin('rooms_table as r', 'r.room_id', '=', 'e.equipment_room_id')
                    ->whereNotNull('s.maintenance_schedule_next_date')
                    ->whereDate('s.maintenance_schedule_next_date', '<', today())
                    ->where(function ($query) {
                        $query->whereNull('s.maintenance_schedule_status')
                            ->orWhereRaw('LOWER(s.maintenance_schedule_status) != ?', ['completed']);
                    })
                    ->orderBy('s.maintenance_schedule_next_date')
                    ->limit(5)
                    ->get([
                        's.maintenance_schedule_title',
                        's.maintenance_schedule_next_date',
                        's.maintenance_schedule_frequency',
                        'e.equipment_name',
                        'r.room_name',
                        ...\App\Support\EquipmentIdentity::columns('e'),
                    ]);
            }

            if (Schema::hasTable('borrowing_records_table')) {
                $borrowSelect = [
                    'b.borrowing_record_id',
                    'b.borrowing_borrower_name',
                    'b.borrowing_expected_return_date',
                    'b.borrowing_status',
                    'b.borrowing_equipment_id',
                    'e.equipment_name',
                    ...\App\Support\EquipmentIdentity::columns('e'),
                ];
                if (Schema::hasColumn('borrowing_records_table', 'borrowing_date')) {
                    $borrowSelect[] = 'b.borrowing_date';
                }
                if (Schema::hasColumn('borrowing_records_table', 'borrowing_purpose')) {
                    $borrowSelect[] = 'b.borrowing_purpose';
                }

                $borrowBase = fn () => DB::table('borrowing_records_table as b')
                    ->leftJoin('equipment_table as e', 'e.equipment_id', '=', 'b.borrowing_equipment_id')
                    ->select(array_values(array_unique($borrowSelect)));

                $latestBorrowed = $borrowBase()
                    ->where('b.borrowing_status', 'Borrowed')
                    ->orderByDesc('b.borrowing_record_id')
                    ->limit(5)
                    ->get();

                $overdueBorrowed = $borrowBase()
                    ->where(function ($query) {
                        $query->where('b.borrowing_status', 'Overdue')
                            ->orWhere(function ($late) {
                                $late->where('b.borrowing_status', 'Borrowed')
                                    ->whereNotNull('b.borrowing_expected_return_date')
                                    ->whereDate('b.borrowing_expected_return_date', '<', today());
                            });
                    })
                    ->orderByDesc('b.borrowing_record_id')
                    ->limit(5)
                    ->get();
            }
        } catch (\Throwable) {
            $overdueSchedules = collect();
            $latestBorrowed = collect();
            $overdueBorrowed = collect();
        }
        $warrantyAlerts = EquipmentMonitoring::warrantyAlerts(5);
        $semesterInspectionDue = SemesterInspections::activeCampaignsDueSoon(7, 4);
        $metricsDashboard = $this->dashboardMetricsBundle();


        // =====================================================
        // RETURN DASHBOARD VIEW
        // =====================================================

        return view(

            'maintenance-personnel.dashboard',

            compact(

                // =================================================
                // USER
                // =================================================

                'user',


                // =================================================
                // EXISTING STATISTICS
                // =================================================

                'pendingReports',

                'pendingReportsToday',

                'urgentReportsNeedingAction',

                'nonUrgentReportsNeedingAction',

                'urgentReports',

                'totalEquipment',

                'underMaintenance',

                'borrowedEquipment',

                'overdueMaintenance',


                // =================================================
                // EXISTING DASHBOARD DATA
                // =================================================

                'urgentReportList',

                'recentActivities',

                'activityPreview',

                'reportActivityChart',


                // =================================================
                // NEW DASHBOARD DATA
                // =================================================

                'reportTrendLabels',

                'reportTrendData',

                'reportStatusChart',

                'reportsByLocation',

                'resolutionRate',

                'locationHealth',

                'mostReportedLocation',

                'calendarEvents',

                'calendarEventsByDate',

                'calendarReportCount',

                'calendarScheduleCount',

                'calendarUrgentCount',

                'calendarSelectedDate',

                'equipmentConditionChart',

                'activeReportTrendLabels',

                'activeReportTrendData',

                'maintenanceWorkloadLabels',

                'maintenanceWorkloadData',

                'maintenancePreviousWorkloadData',

                'miniChartLabels',

                'urgentChartData',

                'maintenanceChartData',

                'borrowedChartData',

                'categories',

                'rooms',

                'equipment',

                'scheduleEquipment',

                'scheduleEquipmentJson',

                'usedAssetTags',

                'lifecycleAlerts',
                'warrantyAlerts',

                'semesterInspectionDue',

                'metricsDashboard',

                'nearestLifespan',

                'overdueSchedules',

                'latestBorrowed',

                'overdueBorrowed',

            )

        );
    }

    public function buildingLayout(): View
    {
        $floors = BuildingLayout3D::floors();
        $roomsByFloor = BuildingLayout3D::rooms()->groupBy('floor_id');

        return view('maintenance-personnel.building-layout', compact('floors', 'roomsByFloor'));
    }

    /**
     * Period / year slices for the dashboard Metrics + Active Workload widgets.
     *
     * @return array{
     *     period: string,
     *     periods: array<string, array<string, mixed>>,
     *     years: array<int, array<string, mixed>>,
     *     periodLabels: array<string, string>
     * }
     */
    private function dashboardMetricsBundle(): array
    {
        $now = now();
        $yearNow = (int) $now->format('Y');

        // First paint: only the default "all" slice. Other periods/years load on demand.
        return [
            'period' => 'all',
            'year' => $yearNow,
            'periods' => [
                'all' => $this->dashboardMetricsSlice(null, null),
            ],
            'years' => [],
            'periodLabels' => [
                'week' => 'Week',
                'month' => 'Month',
                'year' => 'Year',
                'all' => 'All',
            ],
            'metrics_url' => url('/maintenance/dashboard/metrics'),
            'year_options' => range($yearNow, $yearNow - 3),
        ];
    }

    /**
     * Lazy metrics slice for dashboard period/year toggles.
     */
    public function dashboardMetrics(Request $request)
    {
        $now = now();
        $period = (string) $request->query('period', '');
        $year = (int) $request->query('year', 0);

        if ($year >= 2000 && $year <= ((int) $now->format('Y') + 1)) {
            return response()->json([
                'ok' => true,
                'kind' => 'year',
                'key' => (string) $year,
                'slice' => $this->dashboardMetricsSlice(
                    $now->copy()->setYear($year)->startOfYear(),
                    $now->copy()->setYear($year)->endOfYear()
                ),
            ]);
        }

        $ranges = [
            'week' => [$now->copy()->startOfWeek(), $now->copy()->endOfWeek()],
            'month' => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
            'year' => [$now->copy()->startOfYear(), $now->copy()->endOfYear()],
            'all' => [null, null],
        ];

        if (! isset($ranges[$period])) {
            return response()->json(['ok' => false, 'message' => 'Unknown period'], 422);
        }

        [$from, $to] = $ranges[$period];

        return response()->json([
            'ok' => true,
            'kind' => 'period',
            'key' => $period,
            'slice' => $this->dashboardMetricsSlice($from, $to),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function dashboardMetricsSlice($from, $to): array
    {
        $statusQuery = DB::table('reports_table')
            ->where('report_is_archived', false);

        if ($from && $to) {
            $statusQuery->whereBetween('report_submitted_at', [$from, $to]);
        }

        $statusRows = $statusQuery
            ->select('report_current_status')
            ->selectRaw('COUNT(*) AS status_count')
            ->groupBy('report_current_status')
            ->pluck('status_count', 'report_current_status');

        $pending = (int) $statusRows->get('Pending', 0);
        $processing = (int) $statusRows->get('Processing', 0);
        $resolved = (int) $statusRows->get('Resolved', 0);
        $replacement = (int) $statusRows->get('For Replacement', 0);
        $rejected = (int) $statusRows->get('Rejected', 0);
        $submitted = $pending + $processing + $resolved + $replacement + $rejected;
        $accepted = max(0, $submitted - $rejected);
        $actioned = $processing + $resolved + $replacement;
        $closed = $resolved + $replacement;

        $overdueQuery = DB::table('maintenance_schedules_table')
            ->where(function ($query) {
                $query
                    ->where('maintenance_schedule_status', 'Overdue')
                    ->orWhere(function ($activePastDue) {
                        $activePastDue
                            ->where('maintenance_schedule_status', 'Active')
                            ->whereDate(
                                'maintenance_schedule_next_date',
                                '<',
                                today()
                            );
                    });
            });

        if ($from && $to) {
            $overdueQuery->whereBetween(
                'maintenance_schedule_next_date',
                [$from->toDateString(), $to->toDateString()]
            );
        }

        $overdue = (int) $overdueQuery->count();
        $open = $pending + $overdue;
        $fillPercent = $open > 0
            ? min(92, max(18, (int) round(($pending / max(1, $open)) * 100)))
            : 22;
        $handled = $open > 0
            ? max(0, 100 - (int) round(($overdue / max(1, $open)) * 100))
            : 100;

        return [
            'pending' => $pending,
            'overdue' => $overdue,
            'open' => $open,
            'handled' => $handled,
            'fill_percent' => $fillPercent,
            'wave_y' => 200 - (($fillPercent / 100) * 200),
            'reports' => [
                'pending' => $pending,
                'processing' => $processing,
                'resolved' => $resolved,
                'replacement' => $replacement,
                'rejected' => $rejected,
                'submitted' => $submitted,
                'accepted' => $accepted,
                'actioned' => $actioned,
                'closed' => $closed,
            ],
        ];
    }

    // =====================================================
    // REPLACE YOUR CURRENT dashboard() METHOD
    // END HERE
    // =====================================================

    private function applyReportStatusUpdate($id, $report, array $updates): void
    {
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

                // Don't overwrite items that already have a final outcome
                // when applying a whole-report resolve/replace/reject.
                if (in_array($status, ReportItems::terminalStatuses(), true)) {
                    $eligible = ReportItems::openStatuses();
                    if ($status !== 'For Replacement') {
                        $eligible[] = 'For Replacement';
                    }
                    $query->whereIn('report_item_status', $eligible);
                }

                $query->update($payload);
                ReportItems::refreshParentStatus((int) $id);
            }
        }

        ReportGrouping::syncOpenSiblings($report, $updates);

        // Sync equipment status with ticket lifecycle (Processing/Waiting for Parts -> Under Maintenance, Resolved/Closed/Rejected -> Active/Good)
        $newStatus = $updates['report_current_status'] ?? null;
        if (in_array($newStatus, ['Processing', \App\Support\ReportStatuses::WAITING_FOR_PARTS, 'Resolved', 'Rejected', \App\Support\ReportStatuses::CLOSED_CANCELLED], true) && Schema::hasTable('equipment_table')) {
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
                    if (in_array($newStatus, ['Processing', \App\Support\ReportStatuses::WAITING_FOR_PARTS], true) && $curInv === EquipmentInventoryStatuses::ACTIVE) {
                        DB::table('equipment_table')
                            ->where('equipment_id', $eq->equipment_id)
                            ->update([
                                'equipment_inventory_status' => EquipmentInventoryStatuses::UNDER_MAINTENANCE,
                                'equipment_condition_status' => EquipmentConditions::UNDER_MAINTENANCE,
                            ]);
                        EquipmentConditionHistory::record(
                            (int) $eq->equipment_id,
                            $eq->equipment_condition_status ?? null,
                            EquipmentConditions::UNDER_MAINTENANCE,
                            'maintenance',
                            'Ticket #'.$id.' moved to '.$newStatus
                        );
                    } elseif (in_array($newStatus, ['Resolved', 'Rejected', \App\Support\ReportStatuses::CLOSED_CANCELLED], true)
                        && in_array($curInv, [
                            EquipmentInventoryStatuses::UNDER_MAINTENANCE,
                            EquipmentInventoryStatuses::FOR_REPLACEMENT,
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
                                    'equipment_inventory_status' => EquipmentInventoryStatuses::ACTIVE,
                                    'equipment_condition_status' => EquipmentConditions::GOOD,
                                ]);
                            EquipmentConditionHistory::record(
                                (int) $eq->equipment_id,
                                $eq->equipment_condition_status ?? null,
                                EquipmentConditions::GOOD,
                                'maintenance',
                                'Ticket #'.$id.' marked '.$newStatus
                            );
                        }
                    }
                }
            }
        }

        // Notify the reporter by email after commit (avoids SMTP I/O while holding DB locks)
        if ($newStatus && class_exists(\App\Support\ReporterReportMail::class)) {
            $oldStatus = (string) ($report->report_current_status ?? '');
            $note = $updates['report_resolution_notes']
                ?? $updates['report_replacement_notes']
                ?? $updates['report_rejection_notes']
                ?? null;
            $reportIdInt = (int) $id;
            DB::afterCommit(function () use ($reportIdInt, $oldStatus, $newStatus, $note) {
                try {
                    \App\Support\ReporterReportMail::sendStatusChanged($reportIdInt, $oldStatus, (string) $newStatus, $note);
                } catch (\Throwable $e) {
                }
            });
        }
    }

    /*
    |--------------------------------------------------------------------------
    | REUSABLE REPORT QUERY
    |--------------------------------------------------------------------------
    */

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function submittedDateRange(mixed $from, mixed $to): array
    {
        $start = $this->submittedFilterDate($from);
        $end = $this->submittedFilterDate($to);

        if ($start && $end && $start > $end) {
            return [$end, $start];
        }

        return [$start, $end];
    }

    private function submittedFilterDate(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $date = \DateTime::createFromFormat('Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $value : null;
    }

    private function reportsQuery()
    {
        $request = request();
        $showArchive = $request->archive == 1;
        $isArchiveMode = $request->boolean('archive');
        $exactTicketId = preg_match('/^RPT-\d{8}-\d+$/i', trim((string) $request->search))
            ? ReportGrouping::parseTicketSearch((string) $request->search)
            : null;

        return DB::table('reports_table')

            /*
            |--------------------------------------------------------------------------
            | JOINS
            |--------------------------------------------------------------------------
            */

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

            // =====================================================
            // JOIN ASSIGNED MAINTENANCE PERSONNEL HERE
            // =====================================================

            ->leftJoin(
                'users_table as assigned_personnel',
                'reports_table.report_assigned_personnel_id',
                '=',
                'assigned_personnel.user_id'
            )


            // =====================================================
            // JOIN ASSIGNED PURCHASER HERE
            // =====================================================

            ->leftJoin(
                'users_table as assigned_purchaser',
                'reports_table.report_assigned_purchaser_id',
                '=',
                'assigned_purchaser.user_id'
            )

            /*
            |--------------------------------------------------------------------------
            | SEARCH SYSTEM
            |--------------------------------------------------------------------------
            */

            ->when(

                $request->filled('search'),

                function ($query) use ($request) {
                    $search = trim((string) $request->search);
                    $ticketId = ReportGrouping::parseTicketSearch($search);

                    $query->where(function ($subQuery) use ($search, $ticketId) {
                        $subQuery
                            ->where(
                                'reports_table.report_id',
                                'LIKE',
                                '%'.$search.'%'
                            )
                            ->orWhere(
                                'equipment_table.equipment_name',
                                'LIKE',
                                $search.'%'
                            )
                            ->orWhere(
                                'rooms_table.room_name',
                                'LIKE',
                                $search.'%'
                            )
                            ->orWhere(
                                'reporters_table.reporter_full_name',
                                'LIKE',
                                $search.'%'
                            )
                            ->orWhere(
                                'reports_table.report_reporter_employee_id',
                                'LIKE',
                                '%'.$search.'%'
                            );

                        if ($ticketId !== null) {
                            $subQuery->orWhere('reports_table.report_id', $ticketId);
                        }
                    });
                }

            )

            ->when(
                $request->filled('status'),
                function ($query) use ($request, $isArchiveMode) {

                    if (
                        $isArchiveMode &&
                        !in_array(
                            $request->status,
                            ['Resolved', 'Rejected', 'For Replacement']
                        )
                    ) {
                        return;
                    }

                    $query->where(
                        'reports_table.report_current_status',
                        $request->status
                    );

                }
            )

            /* ADD THIS HERE */
            ->when(
                $request->filled('urgency'),
                function ($query) use ($request) {

                    if (ReportSeverity::isLevel($request->urgency) && ReportSeverity::hasColumns()) {
                        $query->where('reports_table.report_severity', $request->urgency);

                        return;
                    }

                    // Match the badge: a stack with any urgent report counts as Urgent.
                    $query->whereRaw(
                        "CASE WHEN COALESCE(open_report_group.has_urgent, 0) = 1 THEN 'Urgent' ELSE reports_table.report_urgency_level END = ?",
                        [$request->urgency]
                    );

                }
            )

            ->when(
                $request->filled('from') || $request->filled('to'),
                function ($query) use ($request) {
                    [$from, $to] = $this->submittedDateRange($request->input('from'), $request->input('to'));

                    if ($from) {
                        $query->whereDate('reports_table.report_submitted_at', '>=', $from);
                    }

                    if ($to) {
                        $query->whereDate('reports_table.report_submitted_at', '<=', $to);
                    }
                }
            )

            ->when(
                $request->filled('reporter'),
                function ($query) use ($request, $showArchive) {
                    $reporterId = (string) $request->reporter;

                    // A stacked row also matches when this reporter filed any report in its stack.
                    $query->where(function ($reporterQuery) use ($reporterId, $showArchive) {
                        $reporterQuery->where('reports_table.report_reporter_employee_id', $reporterId);

                        if (! $showArchive) {
                            $reporterQuery->orWhereExists(function ($stack) use ($reporterId) {
                                $stack
                                    ->select(DB::raw(1))
                                    ->from('reports_table as stacked_reports')
                                    ->whereColumn('stacked_reports.report_equipment_id', 'reports_table.report_equipment_id')
                                    ->whereColumn('stacked_reports.report_room_id', 'reports_table.report_room_id')
                                    ->where('stacked_reports.report_is_archived', false)
                                    ->whereIn('stacked_reports.report_current_status', ReportGrouping::groupedStatuses())
                                    ->whereRaw(
                                        ReportGrouping::groupBucketSql('stacked_reports').' = '.ReportGrouping::groupBucketSql('reports_table')
                                    )
                                    ->where('stacked_reports.report_reporter_employee_id', $reporterId);
                            });
                        }
                    });
                }
            )

            //REPORTS ARCHIVE SWITCH
            ->when(
                $showArchive,
                function ($query) {
                    $query->where(
                        'reports_table.report_is_archived',
                        true
                    );
                },
                function ($query) use ($exactTicketId) {
                    $query->where(
                        'reports_table.report_is_archived',
                        false
                    );

                    // Shared with the daily reminder counts so both see the same rows.
                    MaintenanceAttentionSummary::applyActiveGroupRows($query, $exactTicketId);
                }
            )

            ->tap(fn ($query) => MaintenanceAttentionSummary::joinReportGroupStats($query))

            /*
            |--------------------------------------------------------------------------
            | ORDERING
            | Default: Priority first (SLA triage). Optional ?sort=newest / ?sort=oldest
            | switches to pure chronological ordering by last reported timestamp.
            |--------------------------------------------------------------------------
            */

            ->when(
                in_array((string) request()->query('sort', ''), ['newest', 'oldest'], true),
                function ($query) {
                    $dir = (string) request()->query('sort', '') === 'oldest' ? 'ASC' : 'DESC';
                    $query
                        ->orderByRaw(
                            'COALESCE(open_report_group.group_last_reported_at, '.ReportGrouping::lastReportedSql().') '.$dir
                        )
                        ->orderBy('reports_table.report_id', $dir);
                },
                function ($query) {
                    $query
                        ->when(
                            ReportSeverity::hasColumns(),
                            fn ($q) => $q->orderByRaw($this->displayedPriorityOrderSql())
                        )
                        ->orderByRaw(
                            "CASE
                                WHEN reports_table.report_current_status IN ('Pending', 'Processing') THEN 0
                                ELSE 1
                            END"
                        )
                        ->when(
                            ReportItems::tableExists(),
                            fn ($q) => $q->orderByRaw($this->reportedBeforeOrderSql())
                        )
                        ->orderByRaw(
                            'COALESCE(open_report_group.group_last_reported_at, '.ReportGrouping::lastReportedSql().') DESC'
                        )
                        ->orderByDesc('reports_table.report_id');
                }
            )

            /*
            |--------------------------------------------------------------------------
            | SELECT DATA
            |--------------------------------------------------------------------------
            */

            ->select(array_values(array_filter([

                'reports_table.*',

                'rooms_table.room_name',

                'equipment_table.equipment_name',

                'reporters_table.reporter_full_name',

                'reporters_table.reporter_employee_id',

                // =====================================================
                // ASSIGNED MAINTENANCE PERSONNEL NAME HERE
                // =====================================================

                'assigned_personnel.user_full_name
                    as assigned_personnel_name',


                // =====================================================
                // ASSIGNED PURCHASER NAME HERE
                // =====================================================

                'assigned_purchaser.user_full_name
                    as assigned_purchaser_name',

                Schema::hasColumn('reports_table', 'report_related_count')
                    ? DB::raw('COALESCE(open_report_group.open_count, reports_table.report_related_count, 1) as grouped_report_count')
                    : DB::raw('COALESCE(open_report_group.open_count, 1) as grouped_report_count'),

                DB::raw("CASE WHEN open_report_group.has_urgent = 1 THEN 'Urgent' ELSE reports_table.report_urgency_level END as grouped_urgency"),

                DB::raw('COALESCE(open_report_group.group_last_reported_at, '.ReportGrouping::lastReportedSql().') as grouped_last_reported_at'),

            ])));
    }

    // =====================================================
    // RETURN A SINGLE REPORT CARD
    // =====================================================

    public function reportCard($id)
    {
        $report = $this->reportsQuery()
            ->where('reports_table.report_id', $id)
            ->first();

        abort_if(!$report, 404);

        $this->attachEquipmentReportHistory(collect([$report]));

        return view(
            'components.tables.partials.report-card',
            compact('report')
        );
    }


    // =====================================================
    // REUSABLE EQUIPMENT DASHBOARD DATA
    // USED BY ALL REPORT PAGES
    // =====================================================

    // =====================================================
    // REUSABLE REPORT DASHBOARD DATA
    // USED BY ALL REPORT PAGES
    // =====================================================

    private function reportDashboardData()
    {
        // =====================================================
        // TOTAL REPORTS
        // =====================================================

        $totalReports = DB::table('reports_table')
            ->count();


        // =====================================================
        // PENDING REPORTS
        // =====================================================

        $pendingReports = DB::table('reports_table')

            ->where(
                'report_current_status',
                'Pending'
            )

            ->count();


        // =====================================================
        // PROCESSING REPORTS
        // =====================================================

        $processingReports = DB::table('reports_table')

            ->where(
                'report_current_status',
                'Processing'
            )

            ->count();


        // =====================================================
        // RESOLVED REPORTS
        // =====================================================

        $resolvedReports = DB::table('reports_table')

            ->where(
                'report_current_status',
                'Resolved'
            )

            ->count();

        // =====================================================
        // REPORT STATUS MONTHLY PERCENTAGE HELPER
        // =====================================================

        $calculateStatusMonthlyPercentage = function ($status) {

            // =====================================================
            // CURRENT MONTH COUNT
            // =====================================================

            $currentMonthCount = DB::table('reports_table')

                ->where(
                    'report_current_status',
                    $status
                )

                ->whereBetween(
                    'report_submitted_at',
                    [
                        now()->copy()->startOfMonth(),
                        now()->copy()->endOfMonth(),
                    ]
                )

                ->count();


            // =====================================================
            // PREVIOUS MONTH COUNT
            // =====================================================

            $previousMonthCount = DB::table('reports_table')

                ->where(
                    'report_current_status',
                    $status
                )

                ->whereBetween(
                    'report_submitted_at',
                    [
                        now()
                            ->copy()
                            ->subMonthNoOverflow()
                            ->startOfMonth(),

                        now()
                            ->copy()
                            ->subMonthNoOverflow()
                            ->endOfMonth(),
                    ]
                )

                ->count();


            // =====================================================
            // CALCULATE PERCENTAGE CHANGE
            // =====================================================

            if ($previousMonthCount > 0) {

                return
                    (
                        (
                            $currentMonthCount
                            - $previousMonthCount
                        )
                        / $previousMonthCount
                    )
                    * 100;

            }


            // =====================================================
            // PREVIOUS MONTH = 0
            // CURRENT MONTH HAS RECORDS
            // =====================================================

            if ($currentMonthCount > 0) {

                return null;

            }


            // =====================================================
            // BOTH MONTHS = 0
            // =====================================================

            return 0;
        };


        // =====================================================
        // CALCULATE EACH STATUS PERCENTAGE
        // =====================================================

        $pendingMonthlyPercentage =
            $calculateStatusMonthlyPercentage('Pending');


        $processingMonthlyPercentage =
            $calculateStatusMonthlyPercentage('Processing');


        $resolvedMonthlyPercentage =
            $calculateStatusMonthlyPercentage('Resolved');


        // =====================================================
        // CURRENT MONTH REPORTS
        // =====================================================

        $currentMonthReports = DB::table('reports_table')

            ->whereBetween(
                'report_submitted_at',
                [
                    now()->copy()->startOfMonth(),
                    now()->copy()->endOfMonth(),
                ]
            )

            ->count();


        // =====================================================
        // PREVIOUS MONTH REPORTS
        // =====================================================

        $previousMonthReports = DB::table('reports_table')

            ->whereBetween(
                'report_submitted_at',
                [
                    now()
                        ->copy()
                        ->subMonthNoOverflow()
                        ->startOfMonth(),

                    now()
                        ->copy()
                        ->subMonthNoOverflow()
                        ->endOfMonth(),
                ]
            )

            ->count();


        // =====================================================
        // REPORT MONTHLY PERCENTAGE CHANGE
        // =====================================================

        if ($previousMonthReports > 0) {

            $reportMonthlyPercentage =
                (
                    (
                        $currentMonthReports
                        - $previousMonthReports
                    )
                    / $previousMonthReports
                )
                * 100;

        } elseif ($currentMonthReports > 0) {

            $reportMonthlyPercentage = null;

        } else {

            $reportMonthlyPercentage = 0;

        }


        // =====================================================
        // REPORTS PER MONTH
        // LAST 12 MONTHS
        // =====================================================

        $monthlyReportRows = DB::table('reports_table')

            ->selectRaw(
                '
                YEAR(report_submitted_at) AS report_year,
                MONTH(report_submitted_at) AS report_month,
                COUNT(*) AS report_count
                '
            )

            ->where(
                'report_submitted_at',
                '>=',
                now()
                    ->copy()
                    ->subMonths(11)
                    ->startOfMonth()
            )

            ->groupByRaw(
                '
                YEAR(report_submitted_at),
                MONTH(report_submitted_at)
                '
            )

            ->orderByRaw(
                '
                YEAR(report_submitted_at),
                MONTH(report_submitted_at)
                '
            )

            ->get()

            ->keyBy(function ($row) {

                return
                    $row->report_year
                    . '-'
                    . str_pad(
                        $row->report_month,
                        2,
                        '0',
                        STR_PAD_LEFT
                    );

            });


        // =====================================================
        // BUILD ALL 12 MONTHS
        // FILL MISSING MONTHS WITH ZERO
        // =====================================================

        $reportMonthlyTrend = collect();


        for ($i = 11; $i >= 0; $i--) {

            $month = now()
                ->copy()
                ->subMonths($i)
                ->startOfMonth();


            $key = $month->format('Y-m');


            $reportMonthlyTrend->push([

                'month' =>
                    $month->format('M'),

                'count' =>
                    (int) (
                        $monthlyReportRows
                            ->get($key)
                            ->report_count
                        ?? 0
                    ),

            ]);

        }


        // =====================================================
        // RETURN REPORT DASHBOARD VARIABLES
        // =====================================================

        return compact(
            'totalReports',
            'pendingReports',
            'processingReports',
            'resolvedReports',
            'reportMonthlyPercentage',
            'reportMonthlyTrend',
            'pendingMonthlyPercentage',

            'processingMonthlyPercentage',

            'resolvedMonthlyPercentage'
        );
    }


    

    

    public function allReports()
    {
        $reports = $this->reportsQuery()
            ->paginate(8)
            ->withQueryString();

        return $this->reportsView($reports, true);
    }

    /*
    |--------------------------------------------------------------------------
    | INCOMING REPORTS E - 1
    |--------------------------------------------------------------------------
    */

    public function incomingReports()
    {
        $attentionFocus = $this->reminderFocus(request(), 'reports.incoming', ['status', 'urgency', 'archive', 'view']);

        $reports = $this->reportsQuery()

            ->when($attentionFocus, fn ($query) => MaintenanceAttentionSummary::scopeNonUrgentPending($query))

            ->paginate(8)

            ->withQueryString();

        return $this->reportsView($reports, false, $attentionFocus);
    }

    /**
     * A daily reminder link (?focus=...) replaces the page's own status/priority/archive
     * filters so the list matches the reminder count; search can still narrow it.
     */
    private function reminderFocus(Request $request, string $page, array $overriddenFilters): ?array
    {
        $focus = $request->query('focus');
        $details = MaintenanceAttentionSummary::focusDetails($page, is_string($focus) ? $focus : null);

        if (! $details) {
            return null;
        }

        foreach ($overriddenFilters as $filter) {
            $request->query->remove($filter);
        }

        return $details + [
            'clear_url' => $request->fullUrlWithoutQuery(['focus', 'page']),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | URGENT REPORTS
    |--------------------------------------------------------------------------
    */

    public function urgentReports()
    {
        $attentionFocus = $this->reminderFocus(request(), 'reports.urgent', ['status', 'urgency', 'archive', 'view']);

        $reports = $this->reportsQuery()

            ->whereRaw(
                "CASE WHEN COALESCE(open_report_group.has_urgent, 0) = 1 THEN 'Urgent' ELSE reports_table.report_urgency_level END = 'Urgent'"
            )

            ->when($attentionFocus, fn ($query) => MaintenanceAttentionSummary::scopeUrgentAction($query, (int) Auth::id()))

            ->paginate(8)

            ->withQueryString();

        return $this->reportsView($reports, false, $attentionFocus);
    }

    // =====================================================
    // TODAY'S REPORTS
    // =====================================================

    public function todayReports()
    {
        // =====================================================
        // GET REPORTS SUBMITTED TODAY
        // =====================================================

        $reports = $this->reportsQuery()

            ->whereRaw(
                'DATE('.ReportGrouping::lastReportedSql().') = ?',
                [today()->toDateString()]
            )

            ->paginate(8)

            ->withQueryString();


        // =====================================================
        // USE YOUR EXISTING REPORTS PAGE
        // =====================================================

        return $this->reportsView($reports);
    }

    // =====================================================
    // RETURN REPORTS PAGE WITH SHARED DASHBOARD DATA
    // =====================================================

    private function attachEquipmentReportHistory($reports): void
    {
        $equipmentIds = collect($reports)
            ->pluck('report_equipment_id')
            ->filter()
            ->unique()
            ->values();

        if ($equipmentIds->isEmpty()) {
            foreach ($reports as $report) {
                $report->equipment_report_history = collect();
            }

            return;
        }

        $history = DB::table('reports_table')
            ->leftJoin(
                'reporters_table',
                'reports_table.report_reporter_employee_id',
                '=',
                'reporters_table.reporter_employee_id'
            )
            ->leftJoin(
                'rooms_table',
                'reports_table.report_room_id',
                '=',
                'rooms_table.room_id'
            )
            ->whereIn('reports_table.report_equipment_id', $equipmentIds)
            ->orderByDesc('reports_table.report_submitted_at')
            ->select(
                'reports_table.report_id',
                'reports_table.report_equipment_id',
                'reports_table.report_reporter_employee_id',
                'reports_table.report_urgency_level',
                'reports_table.report_current_status',
                'reports_table.report_suggested_issue',
                'reports_table.report_problem_description',
                'reports_table.report_submitted_at',
                'reports_table.report_is_archived',
                'reporters_table.reporter_full_name',
                'rooms_table.room_name'
            )
            ->get()
            ->groupBy('report_equipment_id');

        foreach ($reports as $report) {
            $report->equipment_report_history = $history->get(
                $report->report_equipment_id,
                collect()
            );
        }
    }

    private function sortReportsUrgentFirst($reports)
    {
        return $reports
            ->sort(function ($a, $b) {
                $aRank = $this->reportListSortRank($a);
                $bRank = $this->reportListSortRank($b);

                foreach ($aRank as $index => $value) {
                    if ($value !== $bRank[$index]) {
                        return $value <=> $bRank[$index];
                    }
                }

                return 0;
            })
            ->values();
    }

    /**
     * Same priority the table shows, including the Urgent bump up to High.
     */
    private function displayedPriorityOrderSql(): string
    {
        $severity = "CASE reports_table.report_severity
            WHEN 'Critical' THEN 0 WHEN 'High' THEN 1 WHEN 'Medium' THEN 2 WHEN 'Low' THEN 3 ELSE 2 END";
        $urgency = "CASE WHEN COALESCE(open_report_group.has_urgent, 0) = 1 THEN 'Urgent' ELSE reports_table.report_urgency_level END";

        return "CASE WHEN ({$urgency}) = 'Urgent' THEN LEAST({$severity}, 1) ELSE {$severity} END";
    }

    /**
     * 0 when this ticket's equipment was already on an earlier open report.
     */
    private function reportedBeforeOrderSql(): string
    {
        return "CASE WHEN EXISTS (
            SELECT 1
            FROM report_items_table AS current_item
            INNER JOIN report_items_table AS earlier_item
                ON earlier_item.report_item_equipment_id = current_item.report_item_equipment_id
               AND earlier_item.report_id <> current_item.report_id
            INNER JOIN reports_table AS earlier_report
                ON earlier_report.report_id = earlier_item.report_id
            WHERE current_item.report_id = reports_table.report_id
              AND current_item.report_item_equipment_id IS NOT NULL
              AND current_item.report_item_status IN ('Pending', 'Processing')
              AND earlier_item.report_item_status IN ('Pending', 'Processing')
              AND earlier_report.report_is_archived = 0
              AND (
                    earlier_report.report_submitted_at < reports_table.report_submitted_at
                    OR (
                        earlier_report.report_submitted_at = reports_table.report_submitted_at
                        AND earlier_report.report_id < reports_table.report_id
                    )
              )
        ) THEN 0 ELSE 1 END";
    }

    /**
     * The priority shown on the row groups the whole list. Inside each priority,
     * open work stays above later statuses, Reported before is stacked first,
     * and the newest report is on top.
     *
     * @return list<int>
     */
    private function reportListSortRank($report): array
    {
        $status = $report->report_current_status ?? '';
        $open = in_array($status, ['Pending', 'Processing'], true) ? 0 : 1;
        $severity = match (ReportSeverity::forReport($report)) {
            'Critical' => 0,
            'High' => 1,
            'Low' => 3,
            default => 2,
        };
        $reportedBefore = (int) ($report->repeat_flagged_count ?? 0) > 0 ? 0 : 1;
        $stamp = strtotime((string) ($report->grouped_last_reported_at ?? ReportGrouping::lastReportedAt($report) ?? '')) ?: 0;

        return [$severity, $open, $reportedBefore, $stamp > 0 ? -$stamp : 0, -1 * (int) ($report->report_id ?? 0)];
    }

    private function reportsView($reports, bool $showReportStats = false, ?array $attentionFocus = null)
    {
        $reports->getCollection()->transform(function ($report) {
            if (isset($report->grouped_report_count)) {
                $report->report_related_count = (int) $report->grouped_report_count;
            }

            if (!empty($report->grouped_urgency)) {
                $report->report_urgency_level = $report->grouped_urgency;
            }

            return $report;
        });

        $this->attachEquipmentReportHistory($reports->getCollection());
        ReportItems::attachToReports($reports->getCollection());
        ReportItems::attachTimelines($reports->getCollection());

        if (! in_array((string) request()->query('sort', ''), ['newest', 'oldest'], true)) {
            $reports->setCollection(
                $this->sortReportsUrgentFirst($reports->getCollection())
            );
        }

        return view(
            'maintenance-personnel.reports.all-reports',

            array_merge(
                [
                    'reports' => $reports,
                    'allReports' => $showReportStats,
                    'attentionFocus' => $attentionFocus,
                ],

                // =====================================================
                // ADD SHARED REPORT DASHBOARD DATA HERE
                // =====================================================

                $this->reportDashboardData()
            )
        );
    }

    /*
    |--------------------------------------------------------------------------
    | PENDING REPORTS
    |--------------------------------------------------------------------------
    */

    public function pendingReports()
    {
        $reports = $this->reportsQuery()

            ->where(
                'report_current_status',
                'Pending'
            )

            ->paginate(8)

            ->withQueryString();

        return $this->reportsView($reports);
    }

    /*
    |--------------------------------------------------------------------------
    | PROCESSING REPORTS
    |--------------------------------------------------------------------------
    */

    public function processingReports()
    {
        $reports = $this->reportsQuery()

            ->where(
                'report_current_status',
                'Processing'
            )

            ->paginate(8)

            ->withQueryString();

        return $this->reportsView($reports);
    }

    /*
    |--------------------------------------------------------------------------
    | RESOLVED REPORTS
    |--------------------------------------------------------------------------
    */

    public function resolvedReports()
    {
        $reports = $this->reportsQuery()

            ->where(
                'report_current_status',
                'Resolved'
            )

            ->paginate(8)

            ->withQueryString();

        return $this->reportsView($reports);
    }

    /*
    |--------------------------------------------------------------------------
    | REPLACEMENT REPORTS
    |--------------------------------------------------------------------------
    */

    public function replacementReports()
    {
        $reports = $this->reportsQuery()

            ->where(
                'report_current_status',
                'For Replacement'
            )

            ->paginate(8)

            ->withQueryString();

        return $this->reportsView($reports);
    }

    /*
    |--------------------------------------------------------------------------
    | REJECTED REPORTS
    |--------------------------------------------------------------------------
    */

    public function rejectedReports()
    {
        $reports = $this->reportsQuery()

            ->where(
                'report_current_status',
                'Rejected'
            )

            ->paginate(8)

            ->withQueryString();

        return $this->reportsView($reports);
    }

    /*
    |--------------------------------------------------------------------------
    | REPORT DETAILS
    |--------------------------------------------------------------------------
    */

    public function reportDetails(int $id)
    {
        /*
        |--------------------------------------------------------------------------
        | RETURN SINGLE REPORT
        |--------------------------------------------------------------------------
        */

        $report = DB::table('reports_table')

            // =====================================================
            // ROOM
            // =====================================================

            ->leftJoin(
                'rooms_table',
                'reports_table.report_room_id',
                '=',
                'rooms_table.room_id'
            )

            // =====================================================
            // FLOOR
            // =====================================================

            ->leftJoin(
                'floors_table',
                'rooms_table.room_floor_id',
                '=',
                'floors_table.floor_id'
            )

            // =====================================================
            // BUILDING
            // =====================================================

            ->leftJoin(
                'buildings_table',
                'floors_table.floor_building_id',
                '=',
                'buildings_table.building_id'
            )

            // =====================================================
            // EQUIPMENT
            // =====================================================

            ->leftJoin(
                'equipment_table',
                'reports_table.report_equipment_id',
                '=',
                'equipment_table.equipment_id'
            )

            // =====================================================
            // REPORTER
            // =====================================================

            ->leftJoin(
                'reporters_table',
                'reports_table.report_reporter_employee_id',
                '=',
                'reporters_table.reporter_employee_id'
            )

            ->leftJoin(
                'users_table as logged_by_user',
                'reports_table.report_logged_by',
                '=',
                'logged_by_user.user_id'
            )

            // =====================================================
            // SELECT REPORT INFORMATION
            // =====================================================

            ->select(

                // =================================================
                // REPORT
                // =================================================

                'reports_table.*',

                // =================================================
                // ROOM
                // =================================================

                'rooms_table.room_name',

                // =================================================
                // FLOOR
                // THIS WAS MISSING
                // =================================================

                'floors_table.floor_level',

                // =================================================
                // BUILDING
                // =================================================

                'buildings_table.building_name',

                // =================================================
                // EQUIPMENT
                // =================================================

                'equipment_table.equipment_name',

                'equipment_table.equipment_inventory_status',

                // =================================================
                // REPORTER
                // =================================================

                'reporters_table.reporter_full_name',

                'reporters_table.reporter_employee_id',

                'reporters_table.reporter_contact_number',

                'logged_by_user.user_full_name as report_logged_by_name'

            )

            // =====================================================
            // FIND REPORT
            // =====================================================

            ->where(
                'reports_table.report_id',
                $id
            )

            ->first();


        /*
        |--------------------------------------------------------------------------
        | REPORT NOT FOUND
        |--------------------------------------------------------------------------
        */

        if (!$report) {

            abort(
                404,
                'Report not found.'
            );
        }


        /*
        |--------------------------------------------------------------------------
        | DEBUG
        |--------------------------------------------------------------------------
        */

        // dd($report);


        /*
        |--------------------------------------------------------------------------
        | RELATED REPORTS
        |--------------------------------------------------------------------------
        */

        $relatedReports = collect();

        ReportItems::ensureLegacyItem($report);
        $report->report_items = ReportItems::forReport((int) $report->report_id);
        ReportItems::annotateRepeats([$report]);
        $reportItems = $report->report_items;
        $report->equipment_display = ReportItems::labelForReport($report, $reportItems);
        $report->issue_display = ReportItems::issueLabelForReport($report, $reportItems);


        /*
        |--------------------------------------------------------------------------
        | RETURN REPORT DETAILS VIEW
        |--------------------------------------------------------------------------
        */

        $reportBack = ReportDetailsReturn::resolve(request());

        return view(
            'maintenance-personnel.reports.report-details',
            compact(
                'report',
                'relatedReports',
                'reportItems',
                'reportBack'
            )
        );
    }


    public function assignReportPage($id)
    {
        $report = DB::table('reports_table')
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
            ->where(
                'reports_table.report_id',
                $id
            )
            ->first();

        if (!$report) {
            return redirect()
                ->back()
                ->with('error', 'Report not found.');
        }

        if ($report->report_current_status !== 'Pending') {
            return redirect()
                ->to('/maintenance/reports/details/' . $id)
                ->with('error', 'Only pending reports can be assigned.');
        }

        $personnel = DB::table('users_table')
            ->where(
                'user_role_id',
                2
            )
            ->orderBy('user_full_name')
            ->get();

        return view(
            'maintenance-personnel.reports.assign-report',
            compact(
                'report',
                'personnel'
            )
        );
    }

    // =====================================================
    // ASSIGN REPORT TO MAINTENANCE PERSONNEL
    // =====================================================

    public function assignReport(Request $request, $id)
    {
        // =====================================================
        // VALIDATE PERSONNEL ID HERE
        // =====================================================

        $request->validate([

            'personnel_id' =>
                'required|integer|exists:users_table,user_id',

        ]);


        // =====================================================
        // DATABASE TRANSACTION HERE
        // =====================================================

        return DB::transaction(function () use (
            $request,
            $id
        ) {


            // =================================================
            // LOCK REPORT ROW HERE
            // =================================================

            $report = DB::table('reports_table')

                ->where(
                    'report_id',
                    $id
                )

                ->lockForUpdate()

                ->first();


            // =================================================
            // REPORT MUST EXIST
            // =================================================

            if (!$report) {

                return back()->with(
                    'error',
                    'Report not found.'
                );

            }


            // =================================================
            // REPORT MUST NOT BE ARCHIVED
            // =================================================

            if ($report->report_is_archived) {

                return back()->with(
                    'error',
                    'Archived reports cannot be assigned.'
                );

            }


            // =================================================
            // REPORT MUST STILL BE PENDING
            // =================================================

            if (
                $report->report_current_status
                !==
                'Pending'
            ) {

                return back()->with(
                    'error',
                    'Only pending reports can be assigned.'
                );

            }


            // =================================================
            // PURCHASER MUST NOT ALREADY OWN REPORT
            // =================================================

            if (
                $report->report_assigned_purchaser_id
                !==
                null
            ) {

                return back()->with(
                    'error',
                    'The Purchaser is already handling this urgent report.'
                );

            }


            // =================================================
            // MAINTENANCE PERSONNEL MUST NOT ALREADY BE ASSIGNED
            // =================================================

            if (
                $report->report_assigned_personnel_id
                !==
                null
            ) {

                return back()->with(
                    'error',
                    'Another maintenance personnel is already assigned to this report.'
                );

            }


            // =================================================
            // MAKE SURE SELECTED USER IS MAINTENANCE PERSONNEL
            //
            // YOUR CURRENT CONTROLLER USES ROLE ID 2
            // FOR MAINTENANCE PERSONNEL.
            // =================================================

            $candidateUser = \App\Models\User::find((int) $request->personnel_id);
            $validPersonnel = $candidateUser && (
                (int) ($candidateUser->user_role_id ?? 0) === 2
                || \App\Support\RoleAccess::hasRole($candidateUser, 'Maintenance')
            );

            if (!$validPersonnel) {
                return back()->with(
                    'error',
                    'Selected user is not a maintenance personnel.'
                );
            }

            $this->applyReportStatusUpdate($id, $report, [
                'report_assigned_personnel_id' => (int) $request->personnel_id,
                'report_current_status' => 'Processing',
                'report_updated_at' => now(),
            ]);

            $this->logActivity(
                'Assigned report',
                'Reports',
                'reports_table',
                (int) $id,
                'Assigned Report #' . $id . ' to ' . ($candidateUser->user_full_name ?? 'Maintenance') . '.'
            );


            // =================================================
            // RETURN REPORT DETAILS PAGE
            // =================================================

            return redirect()

                ->to(
                    '/maintenance/reports/details/' . $id
                )

                ->with(
                    'success',
                    'Report assigned successfully.'
                );

        });
    }



    /**
     * Status / severity changes belong to Maintenance work, not admin monitoring.
     */
    private function ensureCanManageReportProgress(): void
    {
        if (! RoleAccess::hasRole(RoleAccess::MAINTENANCE) || RoleAccess::adminShell()) {
            abort(403, 'Only Maintenance personnel can update report progress.');
        }
    }

    public function updateStatusPage($id)
    {
        $this->ensureCanManageReportProgress();

        $report = DB::table('reports_table')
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
            ->where(
                'reports_table.report_id',
                $id
            )
            ->first();

        if (!$report) {
            abort(404, 'Report not found.');
        }

        ReportItems::ensureLegacyItem($report);
        $report->report_items = ReportItems::forReport((int) $report->report_id);
        ReportItems::annotateRepeats([$report]);
        $reportItems = $report->report_items;
        $report->equipment_display = ReportItems::labelForReport($report, $reportItems);
        $report->issue_display = ReportItems::issueLabelForReport($report, $reportItems);

        return view(
            'maintenance-personnel.reports.update-status',
            compact('report', 'reportItems')
        );
    }

    // =====================================================
    // UPDATE REPORT STATUS
    // MAINTENANCE PERSONNEL
    // =====================================================

    public function updateReportSeverity(Request $request, int $id)
    {
        $this->ensureCanManageReportProgress();

        if (!ReportSeverity::hasColumns()) {
            return back()->with('error', 'Automatic priority is not set up yet. Run the database migrations first.');
        }

        $validated = $request->validate([
            'severity' => 'required|in:' . implode(',', ReportSeverity::levels()),
            'severity_reason' => 'required|string|min:5|max:300',
        ], [
            'severity_reason.required' => 'Please give a reason for changing the priority.',
            'severity_reason.min' => 'Please give a clearer reason (at least 5 characters).',
        ]);

        $report = DB::table('reports_table')->where('report_id', $id)->first();

        if (!$report) {
            return back()->with('error', 'Report not found.');
        }

        if ($report->report_is_archived) {
            return back()->with('error', 'Archived reports cannot be updated.');
        }

        if (in_array($report->report_current_status, ['Resolved', 'Rejected', \App\Support\ReportStatuses::CLOSED_CANCELLED], true)) {
            return back()->with('error', 'Closed reports keep the priority they had.');
        }

        $newLevel = $validated['severity'];
        $oldLevel = ReportSeverity::forReport($report);
        $reason = trim($validated['severity_reason']);
        $changedBy = Auth::user()?->user_full_name ?: 'Maintenance';

        if ($newLevel === $oldLevel && $report->report_severity === $newLevel) {
            return back()->with('error', 'The report is already ' . $newLevel . ' priority.');
        }

        DB::table('reports_table')->where('report_id', $id)->update([
            'report_severity' => $newLevel,
            'report_urgency_level' => ReportSeverity::urgencyFor($newLevel),
            'report_severity_is_manual' => true,
            'report_severity_reason' => mb_substr('Changed by ' . $changedBy . ' (was ' . $oldLevel . '): ' . $reason, 0, 500),
            'report_updated_at' => now(),
        ]);

        $this->logActivity(
            'Changed report priority',
            'Reports',
            'reports_table',
            $id,
            'Changed Report #' . $id . ' priority from ' . $oldLevel . ' to ' . $newLevel . '. Reason: ' . $reason
        );

        return back()->with('success', 'Priority changed to ' . $newLevel . '.');
    }

    public function updateStatus(Request $request, $id)
    {
        $this->ensureCanManageReportProgress();

        // =====================================================
        // VALIDATE REQUEST HERE
        // =====================================================

        $rawItemStatuses = collect($request->input('item_statuses', []))
            ->mapWithKeys(fn ($val, $key) => [(int) $key => trim((string) $val)])
            ->filter(fn ($val, $key) => $key > 0 && $val !== '');

        $hasPerItemStatuses = $rawItemStatuses->isNotEmpty();

        $request->validate([

            'status' => [
                \Illuminate\Validation\Rule::requiredIf(! $hasPerItemStatuses),
                'nullable',
                \App\Support\ReportStatuses::updateRuleIn(),
            ],

            'item_statuses' =>
                'nullable|array',

            'item_statuses.*' => [
                'nullable',
                'string',
                \Illuminate\Validation\Rule::in([
                    'Processing',
                    \App\Support\ReportStatuses::WAITING_FOR_PARTS,
                    'Resolved',
                    'For Replacement',
                ]),
            ],

            'remarks' => [
                \Illuminate\Validation\Rule::requiredIf(
                    ! $hasPerItemStatuses && in_array(
                        $request->input('status'),
                        [
                            \App\Support\ReportStatuses::REJECTED,
                            \App\Support\ReportStatuses::CLOSED_CANCELLED,
                        ],
                        true
                    )
                ),
                'nullable',
                'string',
                \App\Support\InputLimits::notes(),
            ],

            'proof_image' =>
                'nullable|image|max:5120',

            'report_item_ids' =>
                'nullable|array',

            'report_item_ids.*' =>
                'integer',

            'replacement_choice' =>
                'nullable|array',

            'replacement_choice.*' =>
                'nullable|string|max:20',

        ], [
            'status.required' => 'Please select a status to update.',
            'remarks.required' => 'Please provide a reason when rejecting or closing/cancelling a report.',
        ]);


        // =====================================================
        // STORE IMAGE BEFORE DATABASE TRANSACTION
        //
        // FILE STORAGE SHOULD NOT BE DONE WHILE HOLDING
        // A DATABASE ROW LOCK.
        // =====================================================

        $imagePath = null;


        if ($request->hasFile('proof_image')) {

            $imagePath = $request
                ->file('proof_image')
                ->store(
                    'maintenance-proofs',
                    'public'
                );

        }


        // =====================================================
        // CURRENT MAINTENANCE PERSONNEL ID HERE
        // =====================================================

        $personnelId = Auth::id();


        // =====================================================
        // STATUS REQUESTED BY USER HERE
        // =====================================================

        $newStatus = $request->status;


        // =====================================================
        // DATABASE TRANSACTION HERE
        // =====================================================

        $equipmentForReplacement = [];

        $response = DB::transaction(function () use (

            $request,

            $id,

            $personnelId,

            $newStatus,

            $rawItemStatuses,

            $hasPerItemStatuses,

            $imagePath,

            &$equipmentForReplacement

        ) {


            // =================================================
            // LOCK REPORT ROW HERE
            //
            // ONLY ONE REQUEST CAN MODIFY THIS REPORT
            // AT A TIME.
            // =================================================

            $report = DB::table('reports_table')

                ->where(
                    'report_id',
                    $id
                )

                ->lockForUpdate()

                ->first();


            // =================================================
            // STOP IF REPORT DOES NOT EXIST
            // =================================================

            if (!$report) {

                return back()->with(
                    'error',
                    'Report not found.'
                );

            }


            // =================================================
            // BLOCK ARCHIVED REPORTS
            // =================================================

            if ($report->report_is_archived) {

                return back()->with(
                    'error',
                    'Archived reports cannot be updated.'
                );

            }


            // =================================================
            // PER-ITEM MIXED STATUS UPDATE (MULTI-ITEM REPORTS)
            // =================================================

            if ($hasPerItemStatuses) {
                if (! in_array($report->report_current_status, ['Processing', \App\Support\ReportStatuses::WAITING_FOR_PARTS], true)) {
                    return back()->with('error', 'Per-item status updates are only available while a report is In Progress or Waiting for Parts.');
                }

                if ($report->report_assigned_purchaser_id !== null) {
                    return back()->with('error', 'This urgent report is being handled by the Purchaser.');
                }

                if (
                    ! \App\Support\RoleAccess::isAdmin()
                    && (int) $report->report_assigned_personnel_id !== (int) $personnelId
                ) {
                    return back()->with('error', 'You are not assigned to this report.');
                }

                ReportItems::ensureLegacyItem($report);
                $allItems = ReportItems::forReport((int) $id)->keyBy('report_item_id');

                $changes = collect();
                foreach ($rawItemStatuses as $itemId => $targetStatus) {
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
                    return back()->with('error', 'Select a new status for at least one open equipment item.');
                }

                $replaceEntries = $changes->where('status', 'For Replacement')->values();
                $resolveEntries = $changes->where('status', 'Resolved')->values();
                $progressEntries = $changes->whereIn('status', ['Processing', \App\Support\ReportStatuses::WAITING_FOR_PARTS])->values();

                $stockStep = ['response' => null, 'swapped' => [], 'procurement' => []];
                $procurementIds = collect();

                if ($replaceEntries->isNotEmpty()) {
                    $replaceIds = $replaceEntries->map(fn ($e) => (int) $e['item']->report_item_id)->values();
                    $stockStep = $this->fulfillReplacementFromStock(
                        $request,
                        $report,
                        $allItems->values(),
                        $replaceIds,
                        (int) $personnelId,
                        $imagePath
                    );

                    if ($stockStep['response']) {
                        return $stockStep['response'];
                    }

                    $procurementIds = $stockStep['swapped'] !== []
                        ? collect(array_keys($stockStep['procurement']))->map(fn ($v) => (int) $v)->values()
                        : $replaceIds;
                }

                $countsByStatus = [];

                foreach ($progressEntries as $entry) {
                    $item = $entry['item'];
                    $target = $entry['status'];
                    $extra = [];
                    if ($request->filled('remarks')) {
                        $extra['report_item_resolution_notes'] = $request->remarks;
                    }
                    ReportItems::updateItem((int) $item->report_item_id, $target, $extra);
                    $countsByStatus[$target] = ($countsByStatus[$target] ?? 0) + 1;
                }

                foreach ($resolveEntries as $entry) {
                    $item = $entry['item'];
                    ReportItems::updateItem((int) $item->report_item_id, 'Resolved', [
                        'report_item_resolution_notes' => $request->remarks,
                        'report_item_resolution_image' => $imagePath,
                    ]);
                    if (! empty($item->report_item_equipment_id) && Schema::hasTable('equipment_table')) {
                        DB::table('equipment_table')
                            ->where('equipment_id', (int) $item->report_item_equipment_id)
                            ->where('equipment_inventory_status', EquipmentInventoryStatuses::UNDER_MAINTENANCE)
                            ->update([
                                'equipment_inventory_status' => EquipmentInventoryStatuses::ACTIVE,
                                'equipment_condition_status' => EquipmentConditions::GOOD,
                            ]);
                    }
                    $countsByStatus['Resolved'] = ($countsByStatus['Resolved'] ?? 0) + 1;
                }

                if ($procurementIds->isNotEmpty()) {
                    $procurementTargets = $allItems->only($procurementIds->all())->values();
                    foreach ($procurementTargets as $item) {
                        ReportItems::updateItem((int) $item->report_item_id, 'For Replacement', [
                            'report_item_replacement_notes' => $request->remarks,
                            'report_item_replacement_image' => $imagePath,
                        ]);
                        if (! empty($item->report_item_equipment_id)) {
                            $equipmentForReplacement[] = (int) $item->report_item_equipment_id;
                        }
                        $countsByStatus['For Replacement'] = ($countsByStatus['For Replacement'] ?? 0) + 1;
                    }

                    DB::table('reports_table')
                        ->where('report_id', $id)
                        ->update([
                            'report_replacement_notes' => $request->remarks,
                            'report_replacement_image' => $imagePath,
                            'report_replacement_submitted_to_purchaser' => 1,
                            'report_updated_at' => now(),
                        ]);

                    $existingNotification = DB::table('notifications_table')
                        ->where('notification_type', 'replacement')
                        ->where('notification_message', 'Report #'.$id.' requires replacement.')
                        ->exists();

                    if (! $existingNotification) {
                        \App\Support\WorkflowNotifier::toRole(
                            \App\Support\WorkflowNotifier::ROLE_PURCHASER,
                            'Replacement Request',
                            'Report #'.$id.' requires replacement.',
                            'replacement',
                            'REPORT',
                            (int) $id,
                            '/purchaser/procurement/replacement-requests'
                        );
                    }

                    ReplacementRequestBasket::attachUnlinkedForReplacementItems(
                        (int) $id,
                        (int) $personnelId
                    );

                    $this->logProcurementReplacements((int) $id, $stockStep['procurement'], $request->remarks);
                }

                if ($stockStep['swapped'] !== []) {
                    $countsByStatus['Swapped from stock'] = count($stockStep['swapped']);
                }

                ReportItems::refreshParentStatus((int) $id);

                $summaryParts = [];
                foreach ($countsByStatus as $label => $cnt) {
                    $summaryParts[] = $cnt.' '.$label;
                }
                $summaryText = implode(', ', $summaryParts);

                $this->logActivity(
                    'Updated report item statuses',
                    'Reports',
                    'reports_table',
                    (int) $id,
                    'Updated '.$changes->count().' equipment item(s) on '.ReportGrouping::ticketCode($report ?? (int) $id).' ('.$summaryText.').'
                );

                return back()->with(
                    'success',
                    'Updated '.$changes->count().' equipment item'.($changes->count() === 1 ? '' : 's').': '.$summaryText.'.'
                );
            }


            // =================================================
            // ALLOWED MAINTENANCE STATUS TRANSITIONS HERE
            // =================================================

            $allowedTransitions = \App\Support\ReportStatuses::transitions();


            // =================================================
            // VALIDATE STATUS TRANSITION HERE
            // =================================================

            if (

                !isset(
                    $allowedTransitions[
                        $report->report_current_status
                    ]
                )

                ||

                !in_array(

                    $newStatus,

                    $allowedTransitions[
                        $report->report_current_status
                    ],

                    true

                )

            ) {

                return back()->with(
                    'error',
                    'This status cannot be changed to the selected value.'
                );

            }


            // =================================================
            // PENDING REPORT ACTIONS HERE
            // =================================================

            if (
                $report->report_current_status
                ===
                'Pending'
            ) {


                // =================================================
                // PURCHASER ALREADY CLAIMED REPORT
                // =================================================

                if (
                    $report->report_assigned_purchaser_id
                    !==
                    null
                ) {

                    return back()->with(
                        'error',
                        'The Purchaser is already handling this urgent report.'
                    );

                }


                // =================================================
                // ANOTHER MAINTENANCE PERSONNEL ALREADY ASSIGNED
                // =================================================

                if (
                    $report->report_assigned_personnel_id
                    !==
                    null
                ) {

                    return back()->with(
                        'error',
                        'Another maintenance personnel is already assigned to this report.'
                    );

                }


                // =================================================
                // START PROCESSING
                //
                // CLAIM REPORT FOR CURRENT MAINTENANCE PERSONNEL.
                // =================================================

                if (
                    $newStatus
                    ===
                    'Processing'
                ) {

                    $this->applyReportStatusUpdate($id, $report, [
                        'report_current_status' => 'Processing',
                        'report_assigned_personnel_id' => $personnelId,
                        'report_updated_at' => now(),
                    ]);

                        $this->logActivity(
                            'Started processing report',
                            'Reports',
                            'reports_table',
                            (int) $id,
                            'Started processing '.ReportGrouping::ticketCode($report ?? (int) $id).'.'
                        );


                    return back()

                        ->with(
                            'success',
                            'Report is now being processed.'
                        );

                }


                // =================================================
                // REJECT PENDING REPORT HERE
                //
                // REJECTION DOES NOT ASSIGN THE REPORT.
                // =================================================

                if (
                    $newStatus
                    ===
                    'Rejected'
                ) {

                    $this->applyReportStatusUpdate($id, $report, [
                        'report_current_status' => 'Rejected',
                        'report_rejection_notes' => $request->remarks,
                        'report_updated_at' => now(),
                    ]);

                        $this->logActivity(
                            'Rejected report',
                            'Reports',
                            'reports_table',
                            (int) $id,
                            'Rejected Report #' . $id . '.'
                        );


                    return back()

                        ->with(
                            'success',
                            'Report rejected successfully.'
                        );

                }

            }


            // =================================================
            // PROCESSING REPORT ACTIONS HERE
            // =================================================

            if (in_array($report->report_current_status, ['Processing', \App\Support\ReportStatuses::WAITING_FOR_PARTS], true)) {


                // =================================================
                // BLOCK MAINTENANCE FROM MODIFYING REPORT
                // CLAIMED BY PURCHASER
                // =================================================

                if (
                    $report->report_assigned_purchaser_id
                    !==
                    null
                ) {

                    return back()->with(
                        'error',
                        'This urgent report is being handled by the Purchaser.'
                    );

                }


                // =================================================
                // ONLY ASSIGNED MAINTENANCE PERSONNEL CAN UPDATE
                // THE PROCESSING REPORT.
                // =================================================

                if (
                    ! \App\Support\RoleAccess::isAdmin()
                    && (int) $report->report_assigned_personnel_id
                    !==
                    (int) $personnelId
                ) {

                    return back()->with(
                        'error',
                        'You are not assigned to this report.'
                    );

                }


                // =================================================
                // RESOLVE REPORT HERE
                // =================================================

                if (
                    $newStatus
                    ===
                    'Resolved'
                ) {

                    ReportItems::ensureLegacyItem($report);
                    $allItems = ReportItems::forReport((int) $id);
                    $selectedItemIds = collect($request->input('report_item_ids', []))
                        ->map(fn ($itemId) => (int) $itemId)
                        ->filter(fn ($itemId) => $itemId > 0)
                        ->unique()
                        ->values();

                    if ($allItems->count() > 1 && $selectedItemIds->isNotEmpty()) {
                        $targets = $allItems->whereIn('report_item_id', $selectedItemIds->all());

                        if ($targets->isEmpty()) {
                            return back()->with(
                                'error',
                                'Select at least one equipment item to resolve.'
                            );
                        }

                        foreach ($targets as $item) {
                            ReportItems::updateItem((int) $item->report_item_id, 'Resolved', [
                                'report_item_resolution_notes' => $request->remarks,
                                'report_item_resolution_image' => $imagePath,
                            ]);
                            if (! empty($item->report_item_equipment_id) && Schema::hasTable('equipment_table')) {
                                DB::table('equipment_table')
                                    ->where('equipment_id', (int) $item->report_item_equipment_id)
                                    ->where('equipment_inventory_status', EquipmentInventoryStatuses::UNDER_MAINTENANCE)
                                    ->update([
                                        'equipment_inventory_status' => EquipmentInventoryStatuses::ACTIVE,
                                        'equipment_condition_status' => EquipmentConditions::GOOD,
                                    ]);
                            }
                        }

                        ReportItems::refreshParentStatus((int) $id);

                        $this->logActivity(
                            'Resolved report items',
                            'Reports',
                            'reports_table',
                            (int) $id,
                            'Resolved '. $targets->count() .' equipment item(s) on Report #' . $id . '.'
                        );

                        return back()
                            ->with(
                                'success',
                                'Selected equipment marked as resolved. Remaining items can still be fixed or sent for replacement.'
                            );
                    }

                    $this->applyReportStatusUpdate($id, $report, [
                        'report_current_status' => 'Resolved',
                        'report_resolution_notes' => $request->remarks,
                        'report_resolution_image' => $imagePath,
                        'report_updated_at' => now(),
                    ]);

                        $this->logActivity(
                            'Resolved report',
                            'Reports',
                            'reports_table',
                            (int) $id,
                            'Resolved Report #' . $id . '.'
                        );


                    return back()

                        ->with(
                            'success',
                            'Report resolved successfully.'
                        );

                }


                // =================================================
                // SEND REPORT FOR REPLACEMENT HERE
                // =================================================

                if (
                    $newStatus
                    ===
                    'For Replacement'
                ) {


                    ReportItems::ensureLegacyItem($report);
                    $allItems = ReportItems::forReport((int) $id);
                    $selectedItemIds = collect($request->input('report_item_ids', []))
                        ->map(fn ($itemId) => (int) $itemId)
                        ->filter(fn ($itemId) => $itemId > 0)
                        ->unique()
                        ->values();

                    $stockStep = $this->fulfillReplacementFromStock(
                        $request,
                        $report,
                        $allItems,
                        $selectedItemIds,
                        (int) $personnelId,
                        $imagePath
                    );

                    if ($stockStep['response']) {
                        return $stockStep['response'];
                    }

                    if ($stockStep['swapped'] !== []) {
                        $allItems = ReportItems::forReport((int) $id);
                        $selectedItemIds = collect(array_keys($stockStep['procurement']));
                    }

                    $partialReplacement = $allItems->count() > 1 && $selectedItemIds->isNotEmpty();

                    if ($partialReplacement) {
                        $targets = $allItems->whereIn('report_item_id', $selectedItemIds->all());

                        if ($targets->isEmpty()) {
                            return back()->with(
                                'error',
                                'Select at least one equipment item for replacement.'
                            );
                        }

                        foreach ($targets as $item) {
                            ReportItems::updateItem((int) $item->report_item_id, 'For Replacement', [
                                'report_item_replacement_notes' => $request->remarks,
                                'report_item_replacement_image' => $imagePath,
                            ]);

                            if (!empty($item->report_item_equipment_id)) {
                                $equipmentForReplacement[] = (int) $item->report_item_equipment_id;
                            }
                        }

                        DB::table('reports_table')
                            ->where('report_id', $id)
                            ->update([
                                'report_replacement_notes' => $request->remarks,
                                'report_replacement_image' => $imagePath,
                                'report_replacement_submitted_to_purchaser' => 1,
                                'report_updated_at' => now(),
                            ]);

                        ReportItems::refreshParentStatus((int) $id);

                        $this->logActivity(
                            'Submitted report items for replacement',
                            'Reports',
                            'reports_table',
                            (int) $id,
                            'Submitted '.$targets->count().' equipment item(s) on '.ReportGrouping::ticketCode($report ?? (int) $id).' for replacement.'
                        );
                    } else {
                        // =================================================
                        // UPDATE REPORT HERE
                        // =================================================

                        $this->applyReportStatusUpdate($id, $report, [
                            'report_current_status' => 'For Replacement',
                            'report_replacement_notes' => $request->remarks,
                            'report_replacement_image' => $imagePath,
                            'report_replacement_submitted_to_purchaser' => 1,
                            'report_updated_at' => now(),
                        ]);

                        $replacementItems = $allItems->filter(
                            fn ($item) => in_array($item->report_item_status, ReportItems::openStatuses(), true)
                        );

                        if ($replacementItems->isEmpty() && $allItems->isEmpty() && !empty($report->report_equipment_id)) {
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

                        $this->logActivity(
                            'Submitted report for replacement',
                            'Reports',
                            'reports_table',
                            (int) $id,
                            'Submitted '.ReportGrouping::ticketCode($report ?? (int) $id).' for equipment replacement.'
                        );
                    }


                    // =================================================
                    // CREATE PURCHASER NOTIFICATION HERE
                    // =================================================

                    $existingNotification =
                        DB::table('notifications_table')

                            ->where(
                                'notification_type',
                                'replacement'
                            )

                            ->where(
                                'notification_message',
                                'Report #' . $id . ' requires replacement.'
                            )

                            ->exists();


                    if (!$existingNotification) {
                        \App\Support\WorkflowNotifier::toRole(
                            \App\Support\WorkflowNotifier::ROLE_PURCHASER,
                            'Replacement Request',
                            'Report #' . $id . ' requires replacement.',
                            'replacement',
                            'REPORT',
                            (int) $id,
                            '/purchaser/procurement/replacement-requests'
                        );
                    }


                    ReplacementRequestBasket::attachUnlinkedForReplacementItems(
                        (int) $id,
                        (int) $personnelId
                    );

                    $this->logProcurementReplacements((int) $id, $stockStep['procurement'], $request->remarks);

                    $message = $partialReplacement
                        ? 'Selected equipment submitted for replacement. Other items on this report can still be resolved separately.'
                        : 'Report submitted for replacement successfully.';

                    if ($stockStep['swapped'] !== []) {
                        $message = 'Swapped in from inventory stock: '.implode(' ', $stockStep['swapped'])
                            .' The rest was sent to the Purchaser as a procurement request.';
                    }

                    return back()

                        ->with(
                            'success',
                            $message
                        );

                }

            }


            // =================================================
            // HANDLE WAITING FOR PARTS / RESUME PROCESSING
            // =================================================
            if (in_array($report->report_current_status, ['Processing', \App\Support\ReportStatuses::WAITING_FOR_PARTS], true)
                && in_array($newStatus, [\App\Support\ReportStatuses::WAITING_FOR_PARTS, 'Processing'], true)
                && $newStatus !== $report->report_current_status
            ) {
                $statusUpdates = [
                    'report_current_status' => $newStatus,
                    'report_updated_at' => now(),
                ];
                if ($request->filled('remarks')) {
                    $statusUpdates['report_resolution_notes'] = $request->remarks;
                }
                $this->applyReportStatusUpdate($id, $report, $statusUpdates);

                $this->logActivity(
                    $newStatus === \App\Support\ReportStatuses::WAITING_FOR_PARTS ? 'Marked report waiting for parts' : 'Resumed report processing',
                    'Reports',
                    'reports_table',
                    (int) $id,
                    'Marked Report #'.$id.' as '.$newStatus.'.'
                );

                return back()->with('success', 'Report marked as '.$newStatus.'.');
            }

            // =================================================
            // HANDLE FOR REPLACEMENT -> RESOLVED
            // =================================================
            if ($report->report_current_status === \App\Support\ReportStatuses::FOR_REPLACEMENT && $newStatus === 'Resolved') {
                $resolveUpdates = [
                    'report_current_status' => 'Resolved',
                    'report_updated_at' => now(),
                ];
                if ($request->filled('remarks')) {
                    $resolveUpdates['report_resolution_notes'] = $request->remarks;
                }
                if ($imagePath) {
                    $resolveUpdates['report_resolution_image'] = $imagePath;
                }
                $this->applyReportStatusUpdate($id, $report, $resolveUpdates);

                $this->logActivity(
                    'Resolved report',
                    'Reports',
                    'reports_table',
                    (int) $id,
                    'Marked Report #'.$id.' as Resolved.'
                );

                return back()->with('success', 'Report resolved successfully.');
            }

            // =================================================
            // HANDLE REJECTED (FROM PROCESSING) OR CLOSED / CANCELLED
            // =================================================
            if (in_array($newStatus, ['Rejected', \App\Support\ReportStatuses::CLOSED_CANCELLED], true)) {
                $closeUpdates = [
                    'report_current_status' => $newStatus,
                    'report_updated_at' => now(),
                ];
                if ($request->filled('remarks')) {
                    $closeUpdates['report_rejection_notes'] = $request->remarks;
                }
                $this->applyReportStatusUpdate($id, $report, $closeUpdates);

                $this->logActivity(
                    $newStatus === 'Rejected' ? 'Rejected report' : 'Closed report',
                    'Reports',
                    'reports_table',
                    (int) $id,
                    'Marked Report #' . $id . ' as ' . $newStatus . '.'
                );

                return back()->with('success', 'Report marked as ' . $newStatus . '.');
            }

            // =================================================
            // FALLBACK RESPONSE HERE
            // =================================================

            return back()->with(
                'error',
                'Unable to update this report.'
            );

        });

        foreach (array_unique($equipmentForReplacement) as $equipmentId) {
            ReportGrouping::markEquipmentForReplacement((int) $equipmentId);
        }

        return $response;
    }

    public function replacementLog(Request $request)
    {
        $type = in_array($request->query('type'), ReplacementStock::FULFILLMENT_TYPES, true)
            ? $request->query('type')
            : null;
        $search = trim((string) $request->query('search', ''));

        $counts = ReplacementStock::tableReady()
            ? DB::table(ReplacementStock::TABLE)
                ->selectRaw('replacement_log_fulfillment_type as type, COUNT(*) as total')
                ->groupBy('replacement_log_fulfillment_type')
                ->pluck('total', 'type')
                ->all()
            : [];

        $logs = ReplacementStock::tableReady()
            ? DB::table(ReplacementStock::TABLE.' as l')
                ->leftJoin('users_table as u', 'u.user_id', '=', 'l.replacement_log_performed_by')
                ->leftJoin('rooms_table as from_room', 'from_room.room_id', '=', 'l.replacement_log_from_room_id')
                ->leftJoin('rooms_table as to_room', 'to_room.room_id', '=', 'l.replacement_log_to_room_id')
                ->when($type, fn ($q) => $q->where('l.replacement_log_fulfillment_type', $type))
                ->when($search !== '', function ($q) use ($search) {
                    $like = '%'.$search.'%';
                    $q->where(function ($w) use ($like, $search) {
                        $w->where('l.replacement_log_replaced_label', 'like', $like)
                            ->orWhere('l.replacement_log_replaced_asset_tag', 'like', $like)
                            ->orWhere('l.replacement_log_replacement_label', 'like', $like)
                            ->orWhere('l.replacement_log_replacement_asset_tag', 'like', $like)
                            ->orWhere('u.user_full_name', 'like', $like);
                        if (ctype_digit(ltrim($search, '#'))) {
                            $w->orWhere('l.replacement_log_report_id', (int) ltrim($search, '#'));
                        }
                    });
                })
                ->orderByDesc('l.replacement_log_performed_at')
                ->orderByDesc('l.replacement_log_id')
                ->select(
                    'l.*',
                    'u.user_full_name as performed_by_name',
                    'from_room.room_name as from_room_name',
                    'to_room.room_name as to_room_name'
                )
                ->paginate(8)
                ->withQueryString()
            : new \Illuminate\Pagination\LengthAwarePaginator([], 0, 20);

        return view('maintenance-personnel.equipment.replacement-log', compact('logs', 'counts', 'type', 'search'));
    }

    /**
     * Stockroom units that could replace the report items about to be sent "For Replacement".
     */
    public function replacementStock(Request $request, $id)
    {
        $report = DB::table('reports_table')->where('report_id', $id)->first();
        if (! $report || $report->report_is_archived) {
            return response()->json(['message' => 'Report not found.'], 404);
        }

        ReportItems::ensureLegacyItem($report);

        $selected = collect((array) $request->input('item_ids', []))
            ->map(fn ($itemId) => (int) $itemId)
            ->filter()
            ->all();

        $items = ReportItems::forReport((int) $id)
            ->filter(fn ($item) => in_array($item->report_item_status, ReportItems::openStatuses(), true))
            ->when($selected !== [], fn ($items) => $items->whereIn('report_item_id', $selected))
            ->values();

        return response()->json(ReplacementStock::summary($items));
    }

    /**
     * Swaps stock units in for the items the user picked them for. Items with stock but no
     * decision are refused; the rest are returned for the procurement flow.
     *
     * @return array{response: mixed, swapped: array<int, string>, procurement: array<int, bool>}
     */
    private function fulfillReplacementFromStock(
        Request $request,
        object $report,
        \Illuminate\Support\Collection $allItems,
        \Illuminate\Support\Collection $selectedItemIds,
        int $personnelId,
        ?string $imagePath
    ): array {
        $result = ['response' => null, 'swapped' => [], 'procurement' => []];

        if ($allItems->isEmpty()) {
            return $result;
        }

        $targets = ($allItems->count() > 1 && $selectedItemIds->isNotEmpty())
            ? $allItems->whereIn('report_item_id', $selectedItemIds->all())
            : $allItems;
        $targets = $targets
            ->filter(fn ($item) => in_array($item->report_item_status, ReportItems::openStatuses(), true))
            ->values();

        $choices = (array) $request->input('replacement_choice', []);
        $swaps = [];
        $usedUnits = [];

        foreach ($targets as $item) {
            $itemId = (int) $item->report_item_id;
            $candidateIds = ReplacementStock::candidateIdsFor($item);
            $choice = trim((string) ($choices[$itemId] ?? ''));
            $name = ReportItems::displayName($item);

            if ($candidateIds === []) {
                $result['procurement'][$itemId] = false;
                continue;
            }

            if ($choice === '') {
                $result['response'] = back()->with(
                    'error',
                    'The inventory still has stock for '.$name.'. Pick a stock unit to swap in, or choose to proceed with a procurement request.'
                );

                return $result;
            }

            if ($choice === 'procurement') {
                $result['procurement'][$itemId] = true;
                continue;
            }

            $unitId = (int) $choice;
            if (! in_array($unitId, $candidateIds, true) || isset($usedUnits[$unitId])) {
                $result['response'] = back()->with(
                    'error',
                    'The stock unit picked for '.$name.' is no longer available. Check the stock again.'
                );

                return $result;
            }

            $usedUnits[$unitId] = true;
            $swaps[] = [$item, $unitId];
        }

        if ($swaps === []) {
            return $result;
        }

        try {
            DB::transaction(function () use ($request, $report, $allItems, $swaps, $personnelId, $imagePath, &$result) {
                foreach ($swaps as [$item, $unitId]) {
                    $note = $this->swapInStockUnit($request, $report, $item, $unitId, $personnelId);
                    $resolution = trim($note.' '.trim((string) $request->remarks));

                    if ($allItems->count() > 1) {
                        ReportItems::updateItem((int) $item->report_item_id, 'Resolved', [
                            'report_item_resolution_notes' => $resolution,
                            'report_item_resolution_image' => $imagePath,
                        ]);
                    } else {
                        $this->applyReportStatusUpdate($report->report_id, $report, [
                            'report_current_status' => 'Resolved',
                            'report_resolution_notes' => $resolution,
                            'report_resolution_image' => $imagePath,
                            'report_updated_at' => now(),
                        ]);
                    }

                    $result['swapped'][] = $note;
                }
            });
        } catch (\RuntimeException $e) {
            $result['swapped'] = [];
            $result['response'] = back()->with('error', $e->getMessage());

            return $result;
        }

        $this->logActivity(
            'Replaced equipment from inventory stock',
            'Reports',
            'reports_table',
            (int) $report->report_id,
            'Report #'.$report->report_id.': '.implode(' ', $result['swapped'])
        );

        if ($result['procurement'] === []) {
            $result['response'] = back()->with(
                'success',
                'Replaced from inventory stock. No procurement request was needed. '.implode(' ', $result['swapped'])
            );
        }

        return $result;
    }

    /**
     * Deploys a stock unit where the reported unit was, sends the reported unit to the
     * stockroom as For Replacement, carries over its custodian, and logs the mapping.
     * Must run inside a transaction; throws RuntimeException when the swap cannot happen.
     */
    private function swapInStockUnit(Request $request, object $report, object $item, int $unitId, int $personnelId): string
    {
        $noDestination = ['type' => null, 'department_id' => null, 'custodian_id' => null, 'label' => null, 'error' => null];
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

        $this->recordInventoryTransfer(
            $request,
            $unit,
            $storageRoom,
            $targetRoom,
            $noDestination,
            false,
            'Stock swap for Report #'.$report->report_id.($replacedTag ? ': replaces '.$replacedTag.'.' : '.'),
            $personnelId,
            $personnelId
        );

        $unitUpdate = [
            'equipment_inventory_status' => 'Active',
            'equipment_replaces_id' => $replaced->equipment_id ?? null,
        ];

        $replacedIsSingle = $replaced
            && (($replaced->equipment_tracking_mode ?? null) === 'Individual' || (int) ($replaced->equipment_quantity ?? 1) <= 1);

        if ($replaced && (int) $replaced->equipment_room_id === (int) $targetRoom->room_id) {
            $unitUpdate += [
                'equipment_department_id' => $replaced->equipment_department_id,
                'equipment_placement_zone' => $replaced->equipment_placement_zone,
                'equipment_current_location' => $replaced->equipment_current_location,
                'equipment_position_x' => $replaced->equipment_position_x,
                'equipment_position_y' => $replaced->equipment_position_y,
                'equipment_rotation' => $replaced->equipment_rotation,
            ];

            if ($replacedIsSingle) {
                $unitUpdate += [
                    'workstation_slot_id' => $replaced->workstation_slot_id,
                    'workstation_id' => $replaced->workstation_id,
                    'workstation_template_slot_id' => $replaced->workstation_template_slot_id,
                ];
            }
        }

        DB::table('equipment_table')->where('equipment_id', $unit->equipment_id)->update($unitUpdate);

        $custodianNote = '';

        if ($replacedIsSingle) {
            $assignment = PropertyAssignments::current((int) $replaced->equipment_id);

            DB::table('equipment_table')
                ->where('equipment_id', $replaced->equipment_id)
                ->update([
                    'equipment_replaced_by_id' => $unit->equipment_id,
                    'equipment_inventory_status' => EquipmentInventoryStatuses::REPLACED,
                    'workstation_slot_id' => null,
                    'workstation_id' => null,
                    'workstation_template_slot_id' => null,
                ]);

            $this->recordInventoryTransfer(
                $request,
                DB::table('equipment_table')->where('equipment_id', $replaced->equipment_id)->first(),
                $targetRoom,
                $storageRoom,
                $noDestination,
                false,
                'Swapped out for '.$unitTag.' (Report #'.$report->report_id.'). Marked Replaced.',
                $personnelId,
                $personnelId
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
            'replacement_log_notes' => $request->remarks,
            'replacement_log_performed_by' => $personnelId,
        ]);

        return $name.($replacedTag ? ' ('.$replacedTag.')' : '').' replaced with '.$unitTag
            .' from '.$storageRoom->room_name.'.'.$custodianNote;
    }

    /**
     * @param  array<int, bool>  $items  report item id => whether stock was available (manual override)
     */
    private function logProcurementReplacements(int $reportId, array $items, ?string $remarks): void
    {
        foreach ($items as $itemId => $stockWasAvailable) {
            $item = DB::table('report_items_table')->where('report_item_id', $itemId)->first();
            if (! $item || $item->report_item_status !== 'For Replacement') {
                continue;
            }

            $equipment = ! empty($item->report_item_equipment_id)
                ? DB::table('equipment_table')->where('equipment_id', $item->report_item_equipment_id)->first()
                : null;

            ReplacementStock::log([
                'replacement_log_report_id' => $reportId,
                'replacement_log_report_item_id' => $itemId,
                'replacement_log_replaced_equipment_id' => $equipment->equipment_id ?? null,
                'replacement_log_replaced_label' => ReplacementStock::label($equipment, $item->report_item_unlisted_equipment_name ?: 'Unlisted equipment'),
                'replacement_log_replaced_asset_tag' => $equipment->equipment_asset_tag ?? null,
                'replacement_log_fulfillment_type' => ReplacementStock::PROCUREMENT,
                'replacement_log_stock_was_available' => $stockWasAvailable,
                'replacement_log_procurement_request_id' => DB::table('procurement_request_items_table')
                    ->where('report_item_id', $itemId)
                    ->orderByDesc('procurement_request_item_id')
                    ->value('procurement_request_id'),
                'replacement_log_to_room_id' => $item->report_item_room_id ?? ($equipment->equipment_room_id ?? null),
                'replacement_log_notes' => $remarks,
            ]);
        }
    }

    public function archiveReport($id)
    {
        DB::table('reports_table')
            ->where('report_id', $id)
            ->update([
                'report_is_archived' => true
            ]);

        return back()
            ->with(
                'success',
                'Report archived successfully.'
            );
    }

    public function restoreReport($id)
    {
        DB::table('reports_table')
            ->where('report_id', $id)
            ->update([
                'report_is_archived' => false
            ]);

        return back()
            ->with(
                'success',
                'Report restored successfully.'
            );
    }


    /*
    |--------------------------------------------------------------------------
    | EQUIPMENT INVENTORY & STATUS E - 2
    |--------------------------------------------------------------------------
    */

    public function equipmentInventory(Request $request)
    {
        /*
        |--------------------------------------------------------------------------
        | PAGE SCOPE (sidebar routes)
        | /inventory = storage stock; /all = full register
        |--------------------------------------------------------------------------
        */

        $scope = $request->is('maintenance/equipment/all', 'maintenance/equipment/all/*', 'admin/equipment/all')
            ? 'all'
            : 'stock';

        $storageType = RoomCategories::STORAGE_TYPE;
        $isStockPage = $scope === 'stock';

        /*
        |--------------------------------------------------------------------------
        | FILTER DATA
        |--------------------------------------------------------------------------
        */

        $categories = DB::table(
            'equipment_categories_table'
        )
            ->orderBy(
                'equipment_category_name'
            )
            ->get();

        $allRooms = DB::table(
            'rooms_table'
        )
            ->when(
                Schema::hasColumn('rooms_table', 'room_is_archived'),
                fn ($query) => $query->where('room_is_archived', false)
            )
            ->orderByRaw(
                'CASE WHEN room_type = ? THEN 0 ELSE 1 END',
                [$storageType]
            )
            ->orderBy(
                'room_name'
            )
            ->get();

        $storageRooms = $allRooms
            ->filter(fn ($room) => RoomCategories::isStorageType($room->room_type ?? null))
            ->values();

        $rooms = $isStockPage ? $storageRooms : $allRooms;

        $defaultStorageRoomId = optional($storageRooms->first())->room_id;

        $storageJoin = function ($query) use ($storageType) {
            return $query
                ->join(
                    'rooms_table',
                    'equipment_table.equipment_room_id',
                    '=',
                    'rooms_table.room_id'
                )
                ->where('rooms_table.room_type', $storageType);
        };

        // =====================================================
        // TOTAL EQUIPMENT (fleet or storage-scoped)
        // =====================================================

        if ($isStockPage) {
            $liveStockQuery = $storageJoin(DB::table('equipment_table'))
                ->whereNotIn('equipment_table.equipment_inventory_status', [
                    'Disposed',
                    EquipmentInventoryStatuses::PENDING_DISPOSAL,
                    TransferLocks::BORROWED,
                ]);

            $totalEquipment = (clone $liveStockQuery)->count();
            $stockTotalQuantity = (int) (clone $liveStockQuery)
                ->sum('equipment_table.equipment_quantity');
            $stockTypeCount = (int) (clone $liveStockQuery)
                ->select('equipment_table.equipment_name')
                ->distinct()
                ->count('equipment_table.equipment_name');
            $storageRoomsWithStock = (int) (clone $liveStockQuery)
                ->select('equipment_table.equipment_room_id')
                ->distinct()
                ->count('equipment_table.equipment_room_id');

            $activeEquipment = 0;
            $underMaintenanceEquipment = 0;
            $borrowedEquipment = 0;
            $forReplacementEquipment = 0;
            $replacedEquipment = 0;
            $disposedEquipment = 0;
        } else {
            $stockTotalQuantity = 0;
            $stockTypeCount = 0;
            $storageRoomsWithStock = 0;

            $statusCountRows = DB::table('equipment_table')
                ->select('equipment_inventory_status', DB::raw('COUNT(*) as total'))
                ->groupBy('equipment_inventory_status')
                ->pluck('total', 'equipment_inventory_status');

            $totalEquipment = (int) $statusCountRows->sum();

            $activeEquipment = (int) $statusCountRows->get('Active', 0);
            $underMaintenanceEquipment = (int) $statusCountRows->get('Under Maintenance', 0);
            $borrowedEquipment = (int) $statusCountRows->get('Borrowed', 0);
            $forReplacementEquipment = (int) $statusCountRows->get('For Replacement', 0);
            $replacedEquipment = (int) $statusCountRows->get('Replaced', 0);
            $disposedEquipment = (int) $statusCountRows->get('Disposed', 0);
        }

        // =====================================================
        // CURRENT / PREVIOUS MONTH REGISTRATIONS
        // =====================================================

        if ($isStockPage) {
            $currentMonthEquipment = $storageJoin(DB::table('equipment_table'))
                ->whereBetween(
                    'equipment_table.equipment_created_at',
                    [
                        now()->copy()->startOfMonth(),
                        now()->copy()->endOfMonth(),
                    ]
                )
                ->count();

            $previousMonthEquipment = $storageJoin(DB::table('equipment_table'))
                ->whereBetween(
                    'equipment_table.equipment_created_at',
                    [
                        now()->copy()->subMonthNoOverflow()->startOfMonth(),
                        now()->copy()->subMonthNoOverflow()->endOfMonth(),
                    ]
                )
                ->count();
        } else {
            $currentMonthEquipment =
                DB::table('equipment_table')
                    ->whereBetween(
                        'equipment_created_at',
                        [
                            now()->copy()->startOfMonth(),
                            now()->copy()->endOfMonth(),
                        ]
                    )
                    ->count();

            $previousMonthEquipment =
                DB::table('equipment_table')
                    ->whereBetween(
                        'equipment_created_at',
                        [
                            now()->copy()->subMonthNoOverflow()->startOfMonth(),
                            now()->copy()->subMonthNoOverflow()->endOfMonth(),
                        ]
                    )
                    ->count();
        }

        // =====================================================
        // EQUIPMENT MONTHLY PERCENTAGE CHANGE
        // =====================================================

        if ($previousMonthEquipment > 0) {

            $equipmentMonthlyPercentage =
                (
                    (
                        $currentMonthEquipment
                        - $previousMonthEquipment
                    )
                    / $previousMonthEquipment
                )
                * 100;

        } elseif ($currentMonthEquipment > 0) {

            // =====================================================
            // PREVIOUS MONTH = 0
            // CURRENT MONTH HAS EQUIPMENT
            // =====================================================

            $equipmentMonthlyPercentage = null;

        } else {

            // =====================================================
            // BOTH MONTHS = 0
            // =====================================================

            $equipmentMonthlyPercentage = 0;

        }


        // =====================================================
        // ACTIVE EQUIPMENT PERCENTAGE
        // PERCENTAGE OF ALL EQUIPMENT
        // =====================================================

        $activeEquipmentPercentage =
            (! $isStockPage && $totalEquipment > 0)

                ? (
                    $activeEquipment
                    / $totalEquipment
                ) * 100

                : 0;


        // =====================================================
        // UNDER MAINTENANCE EQUIPMENT PERCENTAGE
        // PERCENTAGE OF ALL EQUIPMENT
        // =====================================================

        $underMaintenanceEquipmentPercentage =
            (! $isStockPage && $totalEquipment > 0)

                ? (
                    $underMaintenanceEquipment
                    / $totalEquipment
                ) * 100

                : 0;


        // =====================================================
        // DISPOSED EQUIPMENT PERCENTAGE
        // PERCENTAGE OF ALL EQUIPMENT
        // =====================================================

        $disposedEquipmentPercentage =
            (! $isStockPage && $totalEquipment > 0)

                ? (
                    $disposedEquipment
                    / $totalEquipment
                ) * 100

                : 0;


        // =====================================================
        // EQUIPMENT REGISTERED PER MONTH
        // LAST 12 MONTHS
        // =====================================================

        if ($isStockPage) {
            $monthlyEquipmentRows = $storageJoin(DB::table('equipment_table'))
                ->selectRaw('
                    YEAR(equipment_table.equipment_created_at) AS equipment_year,
                    MONTH(equipment_table.equipment_created_at) AS equipment_month,
                    COUNT(*) AS equipment_count
                ')
                ->whereNotNull('equipment_table.equipment_created_at')
                ->where(
                    'equipment_table.equipment_created_at',
                    '>=',
                    now()->copy()->subMonths(11)->startOfMonth()
                )
                ->groupByRaw('
                    YEAR(equipment_table.equipment_created_at),
                    MONTH(equipment_table.equipment_created_at)
                ')
                ->orderByRaw('
                    YEAR(equipment_table.equipment_created_at),
                    MONTH(equipment_table.equipment_created_at)
                ')
                ->get()
                ->keyBy(function ($row) {
                    return $row->equipment_year.'-'.str_pad((string) $row->equipment_month, 2, '0', STR_PAD_LEFT);
                });
        } else {
            $monthlyEquipmentRows =
                DB::table('equipment_table')
                    ->selectRaw('
                    YEAR(equipment_created_at)
                        AS equipment_year,

                    MONTH(equipment_created_at)
                        AS equipment_month,

                    COUNT(*)
                        AS equipment_count
                    ')
                    ->whereNotNull('equipment_created_at')
                    ->where(
                        'equipment_created_at',
                        '>=',
                        now()->copy()->subMonths(11)->startOfMonth()
                    )
                    ->groupByRaw('
                    YEAR(equipment_created_at),
                    MONTH(equipment_created_at)
                    ')
                    ->orderByRaw('
                    YEAR(equipment_created_at),
                    MONTH(equipment_created_at)
                    ')
                    ->get()
                    ->keyBy(function ($row) {
                        return $row->equipment_year
                            .'-'
                            .str_pad($row->equipment_month, 2, '0', STR_PAD_LEFT);
                    });
        }

        // =====================================================
        // BUILD COMPLETE 12 MONTH EQUIPMENT TREND
        // FILL MISSING MONTHS WITH ZERO
        // =====================================================

        $equipmentMonthlyTrend = collect();


        for ($i = 11; $i >= 0; $i--) {

            $month = now()
                ->copy()
                ->subMonths($i)
                ->startOfMonth();


            $key = $month->format('Y-m');


            $equipmentMonthlyTrend->push([

                'month' =>
                    $month->format('M'),

                'count' =>
                    (int) (
                        $monthlyEquipmentRows
                            ->get($key)
                            ->equipment_count
                        ?? 0
                    ),

            ]);

        }


        /*
        |--------------------------------------------------------------------------
        | EQUIPMENT QUERY
        |--------------------------------------------------------------------------
        */

        $hasAuditLogsTable = Schema::hasTable('audit_logs_table');
        $hasBorrowingTable = Schema::hasTable('borrowing_records_table');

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
            );

        if ($hasAuditLogsTable) {
            $latestEditsSub = DB::table('audit_logs_table')
                ->selectRaw('audit_log_reference_id as eq_id, MAX(audit_log_created_at) as last_edited_at')
                ->where('audit_log_table_name', 'equipment_table')
                ->groupBy('audit_log_reference_id');
            $query->leftJoinSub($latestEditsSub, 'eq_edits', function ($join) {
                $join->on('eq_edits.eq_id', '=', 'equipment_table.equipment_id');
            });
        }

        if ($hasBorrowingTable) {
            $latestReturnsSub = DB::table('borrowing_records_table')
                ->selectRaw('borrowing_equipment_id as eq_id, MAX(borrowing_actual_return_date) as latest_returned_at')
                ->where('borrowing_status', 'Returned')
                ->whereNotNull('borrowing_actual_return_date')
                ->groupBy('borrowing_equipment_id');
            $query->leftJoinSub($latestReturnsSub, 'eq_returns', function ($join) {
                $join->on('eq_returns.eq_id', '=', 'equipment_table.equipment_id');
            });
        }

        $query->select(
            'equipment_table.*',
            'equipment_categories_table.equipment_category_name',
            'rooms_table.room_name',
            'rooms_table.room_type',
            DB::raw($hasAuditLogsTable
                ? 'COALESCE(eq_edits.last_edited_at, equipment_table.equipment_created_at) as equipment_last_edited_at'
                : 'equipment_table.equipment_created_at as equipment_last_edited_at'),
            DB::raw($hasBorrowingTable
                ? 'eq_returns.latest_returned_at as equipment_latest_returned_at'
                : 'NULL as equipment_latest_returned_at')
        );

        EquipmentNextMaintenance::apply($query);


        /*
        |--------------------------------------------------------------------------
        | SEARCH FILTER
        |--------------------------------------------------------------------------
        */

        if ($request->filled('search')) {

            $query->where(function ($q) use ($request) {

                $q->where(
                    'equipment_table.equipment_name',
                    'LIKE',
                    '%' . $request->search . '%'
                )

                ->orWhere(
                    'equipment_table.equipment_brand_name',
                    'LIKE',
                    '%' . $request->search . '%'
                )

                ->orWhere(
                    'equipment_table.equipment_asset_tag',
                    'LIKE',
                    '%' . $request->search . '%'
                )

                ->orWhere(
                    'equipment_table.equipment_serial_number',
                    'LIKE',
                    '%' . $request->search . '%'
                );

            });

        }


        /*
        |--------------------------------------------------------------------------
        | CATEGORY FILTER
        |--------------------------------------------------------------------------
        */

        if ($request->filled('category')) {

            $query->where(
                'equipment_table.equipment_category_id',
                $request->category
            );

        }


        /*
        |--------------------------------------------------------------------------
        | ROOM FILTER
        |--------------------------------------------------------------------------
        */

        if ($request->filled('room')) {

            $query->where(
                'equipment_table.equipment_room_id',
                $request->room
            );

        }


        /*
        |--------------------------------------------------------------------------
        | STATUS FILTER
        |--------------------------------------------------------------------------
        */

        if ($isStockPage) {
            // Borrowed stock is off campus until it is returned.
            $query->whereNotIn(
                'equipment_table.equipment_inventory_status',
                ['Disposed', TransferLocks::BORROWED]
            )->where(
                'rooms_table.room_type',
                $storageType
            );

            $stockStatuses = [
                EquipmentInventoryStatuses::ACTIVE,
                EquipmentInventoryStatuses::UNDER_MAINTENANCE,
                EquipmentInventoryStatuses::FOR_REPLACEMENT,
                EquipmentInventoryStatuses::REPLACED,
            ];
            if ($request->filled('status') && in_array((string) $request->status, $stockStatuses, true)) {
                $query->where(
                    'equipment_table.equipment_inventory_status',
                    $request->status
                );
            }
        } elseif ($request->filled('status')) {

            $query->where(
                'equipment_table.equipment_inventory_status',
                $request->status
            );

        } else {
            // "All" = live inventory (includes For Replacement); Disposed stays on its own tab
            $query->whereNotIn(
                'equipment_table.equipment_inventory_status',
                ['Disposed']
            );
        }

        /*
        |--------------------------------------------------------------------------
        | CONDITION FILTER
        |--------------------------------------------------------------------------
        */

        if ($request->filled('condition')) {
            $condition = (string) $request->condition;
            if (in_array($condition, EquipmentConditions::ALL, true)) {
                $query->where(
                    'equipment_table.equipment_condition_status',
                    $condition
                );
            }
        }

        if (! $isStockPage && $request->filled('placement')) {
            $placementFilter = (string) $request->query('placement', '');
            $storageRoomIdsForFilter = DB::table('rooms_table')
                ->get(['room_id', 'room_type'])
                ->filter(fn ($r) => \App\Support\RoomCategories::isStorageType($r->room_type ?? null))
                ->pluck('room_id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();
            if ($placementFilter === 'storage') {
                if ($storageRoomIdsForFilter !== []) {
                    $query->whereIn('equipment_table.equipment_room_id', $storageRoomIdsForFilter);
                } else {
                    $query->whereRaw('1 = 0');
                }
            } elseif ($placementFilter === 'deployed') {
                if ($storageRoomIdsForFilter !== []) {
                    $query->whereNotIn('equipment_table.equipment_room_id', $storageRoomIdsForFilter);
                }
            }
        }

        /*
        |--------------------------------------------------------------------------
        | DATE ADDED FILTER
        |--------------------------------------------------------------------------
        */

        if ($request->filled('date_from')) {
            try {
                $fromDate = \Carbon\Carbon::parse((string) $request->date_from)->startOfDay();
                $query->where('equipment_table.equipment_created_at', '>=', $fromDate);
            } catch (\Throwable $e) {
                // Ignore invalid date input.
            }
        }

        if ($request->filled('date_to')) {
            try {
                $toDate = \Carbon\Carbon::parse((string) $request->date_to)->endOfDay();
                $query->where('equipment_table.equipment_created_at', '<=', $toDate);
            } catch (\Throwable $e) {
                // Ignore invalid date input.
            }
        }

        /*
        |--------------------------------------------------------------------------
        | DATE EDITED / UPDATED FILTER
        |--------------------------------------------------------------------------
        */

        $editedExpr = $hasAuditLogsTable
            ? 'COALESCE(eq_edits.last_edited_at, equipment_table.equipment_created_at)'
            : 'equipment_table.equipment_created_at';

        if ($request->filled('edited_from')) {
            try {
                $editedFrom = \Carbon\Carbon::parse((string) $request->edited_from)->startOfDay()->format('Y-m-d H:i:s');
                $query->whereRaw($editedExpr.' >= ?', [$editedFrom]);
            } catch (\Throwable $e) {
                // Ignore invalid date input.
            }
        }

        if ($request->filled('edited_to')) {
            try {
                $editedTo = \Carbon\Carbon::parse((string) $request->edited_to)->endOfDay()->format('Y-m-d H:i:s');
                $query->whereRaw($editedExpr.' <= ?', [$editedTo]);
            } catch (\Throwable $e) {
                // Ignore invalid date input.
            }
        }

        $sort = (string) $request->query('sort', '');
        if (! in_array($sort, ['', 'created_desc', 'updated_desc', 'created_asc'], true)) {
            $sort = '';
        }

        /*
        |--------------------------------------------------------------------------
        | PAGINATION
        |--------------------------------------------------------------------------
        */

        $pendingTransferIds = TransferRequests::pendingEquipmentIds();
        $pendingDisposalIds = DisposalRequests::pendingEquipmentIds();
        $eligibleCandidates = (clone $query)
            ->orderBy('equipment_table.equipment_id')
            ->get([
                'equipment_table.equipment_id',
                'equipment_table.equipment_name',
                'equipment_table.equipment_inventory_status',
                'equipment_table.equipment_condition_status',
            ]);
        $eligibleCandidateIds = $eligibleCandidates->pluck('equipment_id')->map(fn ($id) => (int) $id)->all();
        $allCandidateLoans = TransferLocks::openLoans($eligibleCandidateIds);
        $stockTransferIds = $eligibleCandidates
            ->filter(function ($row) use ($pendingTransferIds, $allCandidateLoans) {
                $id = (int) $row->equipment_id;

                return ! isset($pendingTransferIds[$id]) && TransferLocks::reason($row, $allCandidateLoans) === null;
            })
            ->pluck('equipment_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        if ($isStockPage) {
            if ($sort === 'updated_desc') {
                $query->orderByRaw($editedExpr.' DESC')->orderByDesc('equipment_table.equipment_id');
            } elseif ($sort === 'created_asc') {
                $query->orderBy('equipment_table.equipment_created_at', 'asc')->orderBy('equipment_table.equipment_id', 'asc');
            } elseif ($sort === 'created_desc') {
                $query->orderBy('equipment_table.equipment_created_at', 'desc')->orderByDesc('equipment_table.equipment_id');
            } else {
                // Default inventory ordering strictly prioritizes recently returned borrowed equipment at the top.
                if ($hasBorrowingTable) {
                    $query->orderByRaw(
                        'CASE WHEN eq_returns.latest_returned_at IS NOT NULL AND eq_returns.latest_returned_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 0 ELSE 1 END ASC'
                    )->orderByRaw(
                        "GREATEST(COALESCE(eq_returns.latest_returned_at, '1970-01-01 00:00:00'), COALESCE(equipment_table.equipment_created_at, '1970-01-01 00:00:00')) DESC"
                    );
                } else {
                    $query->orderBy('equipment_table.equipment_created_at', 'desc');
                }
                $query->orderByDesc('equipment_table.equipment_id');
            }

            $equipment = $query
                ->paginate(8)
                ->withQueryString();
        } else {
            $grouped = \App\Support\EquipmentIdentity::presentAllEquipment(
                (clone $query)->orderBy('equipment_table.equipment_asset_tag')->get(),
                $sort !== '' ? $sort : 'created_desc'
            );
            $perPage = 8;
            $page = \Illuminate\Pagination\LengthAwarePaginator::resolveCurrentPage();
            $equipment = new \Illuminate\Pagination\LengthAwarePaginator(
                $grouped->forPage($page, $perPage)->values(),
                $grouped->count(),
                $perPage,
                $page,
                ['path' => $request->url(), 'query' => $request->query()]
            );
        }

        $pageEquipmentIds = collect($equipment->items())
            ->flatMap(function ($row) {
                $ids = [(int) ($row->equipment_id ?? 0)];
                if (! empty($row->grouped_members) && is_iterable($row->grouped_members)) {
                    foreach ($row->grouped_members as $m) {
                        $ids[] = (int) ($m->equipment_id ?? 0);
                    }
                }

                return $ids;
            })
            ->filter()
            ->unique()
            ->values()
            ->all();
        $openLoans = TransferLocks::openLoans($pageEquipmentIds);

        $deployRooms = $allRooms
            ->reject(fn ($room) => RoomCategories::isStorageType($room->room_type ?? null))
            ->values();

        $disposalRooms = $allRooms;

        $usedAssetTags = collect(\App\Support\EquipmentIdentity::reservedAssetTags());

        $isInventoryHub = ! $isStockPage;

        $pendingReceivableLines = $isInventoryHub
            ? ReceivableStockLines::pending()
            : collect();
        $pendingReceivableCount = $pendingReceivableLines->count();
        $pendingReplacementLines = $isInventoryHub
            ? $pendingReceivableLines->filter(fn ($line) => ! empty($line->is_replacement))->values()
            : collect();
        $pendingReplacementReceivableCount = $pendingReplacementLines->count();

        $openBalance = $isInventoryHub
            ? EquipmentOpenBalance::summary(50)
            : ['lines' => [], 'totals' => []];

        $monitoring = $isStockPage
            ? [
                'ghost' => EquipmentMonitoring::ghostStock(8),
                'warranty' => EquipmentMonitoring::warrantyAlerts(8),
                'ghost_count' => EquipmentMonitoring::ghostStockCount(),
                'warranty_count' => EquipmentMonitoring::warrantyAlertCount(),
            ]
            : null;

        $movementHistory = $isInventoryHub ? StockMovementHistory::paginate($request) : null;
        $movementCounts = $isInventoryHub ? StockMovementHistory::counts() : null;

        /*
        |--------------------------------------------------------------------------
        | RETURN VIEW
        |--------------------------------------------------------------------------
        */

        return view(
            'maintenance-personnel.equipment.index',

            compact(
                'equipment',
                'categories',
                'rooms',
                'storageRooms',
                'deployRooms',
                'disposalRooms',
                'stockTransferIds',
                'openLoans',
                'pendingDisposalIds',
                'usedAssetTags',
                'pendingReceivableCount',
                'pendingReplacementReceivableCount',
                'pendingReplacementLines',
                'openBalance',
                'monitoring',
                'movementHistory',
                'movementCounts',
                'scope',
                'isStockPage',
                'defaultStorageRoomId',
                'stockTotalQuantity',
                'stockTypeCount',
                'storageRoomsWithStock',

                // =====================================================
                // EQUIPMENT DASHBOARD COUNTS
                // =====================================================

                'totalEquipment',
                'activeEquipment',
                'underMaintenanceEquipment',
                'borrowedEquipment',
                'forReplacementEquipment',
                'replacedEquipment',
                'disposedEquipment',

                // =====================================================
                // EQUIPMENT MONTHLY DATA
                // =====================================================

                'currentMonthEquipment',
                'previousMonthEquipment',
                'equipmentMonthlyPercentage',

                // =====================================================
                // EQUIPMENT STATUS PERCENTAGES
                // =====================================================

                'activeEquipmentPercentage',
                'underMaintenanceEquipmentPercentage',
                'disposedEquipmentPercentage',

                // =====================================================
                // EQUIPMENT 12 MONTH TREND
                // =====================================================

                'equipmentMonthlyTrend'
            )
        );
    }

    /*
    |--------------------------------------------------------------------------
    | DEPLOYED STOCKS (equipment assigned to rooms)
    |--------------------------------------------------------------------------
    */
    public function deployedStocks(Request $request)
    {
        $categories = DB::table('equipment_categories_table')
            ->orderBy('equipment_category_name')
            ->get();

        $rooms = DB::table('rooms_table')
            ->when(
                Schema::hasColumn('rooms_table', 'room_is_archived'),
                fn ($query) => $query->where('room_is_archived', false)
            )
            ->orderByRaw(
                'CASE WHEN room_type = ? THEN 0 ELSE 1 END',
                [RoomCategories::STORAGE_TYPE]
            )
            ->orderBy('room_name')
            ->get();

        $deployedUrl = url($request->is('admin/*') ? '/admin/inventory/deployed' : '/maintenance/equipment/deployed');
        $includeStorage = $request->boolean('include_storage');
        $focusEquipmentId = 0;
        $attentionFocus = null;
        $transferRecordId = max(0, (int) $request->query('record', 0));
        if ($transferRecordId > 0) {
            $focusEquipmentId = (int) DB::table('equipment_transfer_history_table')
                ->where('transfer_id', $transferRecordId)
                ->value('equipment_id');
            foreach (['search', 'category', 'room', 'department', 'condition', 'status', 'on_floor'] as $filter) {
                $request->query->remove($filter);
            }
            // The item may have been moved back to storage since.
            $includeStorage = true;
            $equipmentName = trim((string) DB::table('equipment_table')->where('equipment_id', $focusEquipmentId)->value('equipment_name'));
            $attentionFocus = \App\Support\RecordFocus::make(
                $equipmentName !== '' ? $equipmentName : 'Transfer #'.$transferRecordId,
                $deployedUrl,
                'transferred equipment'
            );
        }

        $roomFilter = $request->filled('room')
            ? $rooms->firstWhere('room_id', (int) $request->room)
            : null;
        if ($roomFilter && RoomCategories::isStorageType($roomFilter->room_type ?? null)) {
            $includeStorage = true;
        }

        $hasDepartment = Schema::hasColumn('equipment_table', 'equipment_department_id')
            && Schema::hasTable('departments_table');
        $departmentFilter = $hasDepartment && $request->filled('department')
            ? (int) $request->department
            : 0;
        if ($departmentFilter > 0) {
            // A department owns equipment wherever it sits, including storage.
            $includeStorage = true;
        }

        $base = DB::table('equipment_table')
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
            ->whereNotNull('equipment_table.equipment_room_id')
            ->whereNotIn('equipment_table.equipment_inventory_status', ['Disposed']);

        if ($focusEquipmentId > 0) {
            $base->where('equipment_table.equipment_id', $focusEquipmentId);
        }

        $onLoanOffCampus = (clone $base)
            ->where('equipment_table.equipment_inventory_status', TransferLocks::BORROWED)
            ->where(function ($query) {
                $query->whereNull('rooms_table.room_type')
                    ->orWhere('rooms_table.room_type', '!=', RoomCategories::STORAGE_TYPE);
            })
            ->count();

        if ($request->filled('status')) {
            $base->where('equipment_table.equipment_inventory_status', $request->status);
        } elseif ($focusEquipmentId === 0) {
            // Borrowed items are off campus, so they are not counted as deployed.
            $base->where('equipment_table.equipment_inventory_status', '!=', TransferLocks::BORROWED);
        }

        if (! $includeStorage) {
            $base->where(function ($query) {
                $query->whereNull('rooms_table.room_type')
                    ->orWhere('rooms_table.room_type', '!=', RoomCategories::STORAGE_TYPE);
            });
        }

        if ($request->filled('room')) {
            $base->where('equipment_table.equipment_room_id', $request->room);
        }

        if ($request->filled('category')) {
            $base->where('equipment_table.equipment_category_id', $request->category);
        }

        if ($request->filled('condition')) {
            $base->where('equipment_table.equipment_condition_status', $request->condition);
        }

        if ($departmentFilter > 0) {
            $base->where('equipment_table.equipment_department_id', $departmentFilter);
        }

        if ($request->filled('search')) {
            $search = '%'.$request->search.'%';
            $base->where(function ($query) use ($search) {
                $query->where('equipment_table.equipment_name', 'LIKE', $search)
                    ->orWhere('equipment_table.equipment_brand_name', 'LIKE', $search)
                    ->orWhere('equipment_table.equipment_model', 'LIKE', $search)
                    ->orWhere('equipment_table.equipment_asset_tag', 'LIKE', $search)
                    ->orWhere('equipment_table.equipment_serial_number', 'LIKE', $search)
                    ->orWhere('rooms_table.room_name', 'LIKE', $search);
            });
        }

        if ($request->boolean('on_floor')) {
            $base->where(function ($query) {
                $query->whereNull('equipment_table.equipment_placement_zone')
                    ->orWhere('equipment_table.equipment_placement_zone', '!=', 'Holding');
            })->where(function ($query) {
                $query->whereNull('equipment_table.equipment_current_location')
                    ->orWhere('equipment_table.equipment_current_location', '!=', 'Holding');
            });
        }

        $totals = (clone $base)
            ->selectRaw('COUNT(DISTINCT equipment_table.equipment_room_id) as rooms_with_stock')
            ->selectRaw('COALESCE(SUM(equipment_table.equipment_quantity), 0) as total_quantity')
            ->selectRaw("COALESCE(SUM(CASE WHEN COALESCE(NULLIF(equipment_table.equipment_placement_zone, ''), equipment_table.equipment_current_location, '') = 'Holding' THEN 0 ELSE equipment_table.equipment_quantity END), 0) as on_floor_quantity")
            ->first();

        $unitQuery = (clone $base)->select(
            'equipment_table.*',
            'equipment_categories_table.equipment_category_name',
            'rooms_table.room_name',
            'rooms_table.room_type'
        );
        if ($hasDepartment) {
            $unitQuery->leftJoin('departments_table as unit_dept', 'equipment_table.equipment_department_id', '=', 'unit_dept.department_id')
                ->addSelect('unit_dept.department_name as unit_department_name');
        }

        $hasTransferHistory = Schema::hasTable('equipment_transfer_history_table');
        $fallbackTimestamp = Schema::hasColumn('equipment_table', 'equipment_created_at')
            ? 'equipment_table.equipment_created_at'
            : (Schema::hasColumn('equipment_table', 'created_at') ? 'equipment_table.created_at' : 'equipment_table.equipment_acquired_date');

        if ($hasTransferHistory) {
            $unitQuery->selectRaw(
                '(SELECT MAX(created_at) FROM equipment_transfer_history_table
                  WHERE equipment_transfer_history_table.equipment_id = equipment_table.equipment_id) as last_deployed_at'
            );
            $unitQuery
                ->orderByRaw("COALESCE((SELECT MAX(created_at) FROM equipment_transfer_history_table WHERE equipment_transfer_history_table.equipment_id = equipment_table.equipment_id), {$fallbackTimestamp}) DESC")
                ->orderByRaw('COALESCE((SELECT MAX(transfer_id) FROM equipment_transfer_history_table WHERE equipment_transfer_history_table.equipment_id = equipment_table.equipment_id), 0) DESC')
                ->orderByDesc('equipment_table.equipment_id');
        } else {
            $unitQuery
                ->orderByDesc($fallbackTimestamp)
                ->orderByDesc('equipment_table.equipment_id');
        }

        $equipment = $unitQuery
            ->paginate(8)
            ->withQueryString();

        $pendingTransferIds = TransferRequests::pendingEquipmentIds();
        $pendingDisposalIds = DisposalRequests::pendingEquipmentIds();
        $pageEquipmentIds = $equipment->pluck('equipment_id')->all();
        $openLoans = TransferLocks::openLoans($pageEquipmentIds);
        $activeAssignments = PropertyAssignments::activeByEquipment($pageEquipmentIds);
        foreach ($equipment as $row) {
            $row->transfer_pending = isset($pendingTransferIds[(int) $row->equipment_id]);
            $row->disposal_pending = isset($pendingDisposalIds[(int) $row->equipment_id]);
            $row->open_loan = $openLoans->get((int) $row->equipment_id);
            $row->transfer_lock = TransferLocks::reason($row, $openLoans);
            $row->active_assignment = $activeAssignments[(int) $row->equipment_id] ?? null;
        }

        $filteredDeployedIds = (clone $base)
            ->orderBy('equipment_table.equipment_id')
            ->pluck('equipment_table.equipment_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
        $transferAllLoans = TransferLocks::openLoans($filteredDeployedIds);
        $transferAllRows = $filteredDeployedIds === []
            ? collect()
            : DB::table('equipment_table')
                ->whereIn('equipment_id', $filteredDeployedIds)
                ->get(['equipment_id', 'equipment_name', 'equipment_inventory_status', 'equipment_condition_status']);
        $deployedTransferIds = $transferAllRows
            ->filter(function ($row) use ($pendingTransferIds, $transferAllLoans) {
                $id = (int) $row->equipment_id;

                return ! isset($pendingTransferIds[$id]) && ! TransferLocks::reason($row, $transferAllLoans);
            })
            ->pluck('equipment_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        $transfersThisMonth = 0;
        $transfersLastMonth = 0;
        if (Schema::hasTable('equipment_transfer_history_table')) {
            $transfersThisMonth = DB::table('equipment_transfer_history_table')
                ->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])
                ->count();
            $transfersLastMonth = DB::table('equipment_transfer_history_table')
                ->whereBetween('created_at', [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()])
                ->count();
        }

        $isAdmin = RoleAccess::isAdmin(Auth::user());

        return view('maintenance-personnel.equipment.deployed', [
            'equipment' => $equipment,
            'categories' => $categories,
            'rooms' => $rooms,
            'disposalRooms' => $rooms,
            'deployRooms' => $rooms->reject(fn ($room) => RoomCategories::isStorageType($room->room_type ?? null))->values(),
            'roomsWithStock' => (int) ($totals->rooms_with_stock ?? 0),
            'totalDeployedQty' => (int) ($totals->total_quantity ?? 0),
            'onFloorQty' => (int) ($totals->on_floor_quantity ?? 0),
            'transfersThisMonth' => $transfersThisMonth,
            'transfersLastMonth' => $transfersLastMonth,
            'transferNeedsApproval' => TransferRequests::requiresApproval(),
            'pendingTransferCount' => TransferRequests::pendingCount(),
            'transferActionBase' => $isAdmin ? '/admin/inventory' : '/maintenance/equipment',
            'transferRequestsUrl' => $isAdmin ? '/admin/inventory/transfer-requests' : '/maintenance/equipment/transfer-requests',
            'disposeAction' => $request->is('admin/*') || ! RoleAccess::hasRole(RoleAccess::MAINTENANCE)
                ? '/admin/inventory/dispose'
                : '/maintenance/disposal/store',
            'markReplacedAction' => $request->is('admin/*') || ! RoleAccess::hasRole(RoleAccess::MAINTENANCE)
                ? '/admin/inventory/mark-replaced'
                : '/maintenance/disposal/mark-replaced',
            'disposalNeedsApproval' => DisposalRequests::requiresApproval(),
            'pendingDisposalCount' => DisposalRequests::pendingCount(),
            'disposalRequestsUrl' => $isAdmin ? '/admin/disposal/requests' : '/maintenance/disposal/requests',
            'transferPeople' => Custodians::assignable(),
            'transferDepartments' => Departments::options(),
            'deployedTransferIds' => $deployedTransferIds,
            'attentionFocus' => $attentionFocus,
            'deployedUrl' => $deployedUrl,
            'onLoanOffCampus' => $request->filled('status') ? 0 : $onLoanOffCampus,
            'borrowingUrl' => RoleAccess::isAdmin(Auth::user()) ? route('admin.borrowing.index') : null,
            'filters' => [
                'search' => $request->get('search', ''),
                'room' => $request->get('room', ''),
                'category' => $request->get('category', ''),
                'department' => $departmentFilter ?: '',
                'condition' => $request->get('condition', ''),
                'status' => $request->get('status', ''),
                'on_floor' => $request->boolean('on_floor'),
                'include_storage' => $includeStorage,
            ],
        ]);
    }

    /**
     * PDF of storage inventory rows matching the current In storage filters.
     */
    public function exportEquipmentInventoryPdf(Request $request)
    {
        $storageType = RoomCategories::STORAGE_TYPE;
        $stockStatuses = [
            EquipmentInventoryStatuses::ACTIVE,
            EquipmentInventoryStatuses::UNDER_MAINTENANCE,
            EquipmentInventoryStatuses::FOR_REPLACEMENT,
            EquipmentInventoryStatuses::REPLACED,
        ];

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
            ->where('rooms_table.room_type', $storageType)
            ->whereNotIn('equipment_table.equipment_inventory_status', [
                EquipmentInventoryStatuses::DISPOSED,
                TransferLocks::BORROWED,
            ]);

        if ($request->filled('search')) {
            $search = '%'.$request->search.'%';
            $query->where(function ($q) use ($search) {
                $q->where('equipment_table.equipment_name', 'LIKE', $search)
                    ->orWhere('equipment_table.equipment_brand_name', 'LIKE', $search)
                    ->orWhere('equipment_table.equipment_asset_tag', 'LIKE', $search)
                    ->orWhere('equipment_table.equipment_serial_number', 'LIKE', $search);
            });
        }

        if ($request->filled('category')) {
            $query->where('equipment_table.equipment_category_id', $request->category);
        }

        if ($request->filled('status') && in_array((string) $request->status, $stockStatuses, true)) {
            $query->where('equipment_table.equipment_inventory_status', $request->status);
        }

        if ($request->filled('condition') && in_array((string) $request->condition, EquipmentConditions::ALL, true)) {
            $query->where('equipment_table.equipment_condition_status', $request->condition);
        }

        if ($request->filled('date_from')) {
            try {
                $query->where(
                    'equipment_table.equipment_created_at',
                    '>=',
                    \Carbon\Carbon::parse((string) $request->date_from)->startOfDay()
                );
            } catch (\Throwable $e) {
                // Ignore invalid date input.
            }
        }

        if ($request->filled('date_to')) {
            try {
                $query->where(
                    'equipment_table.equipment_created_at',
                    '<=',
                    \Carbon\Carbon::parse((string) $request->date_to)->endOfDay()
                );
            } catch (\Throwable $e) {
                // Ignore invalid date input.
            }
        }

        $rows = $query
            ->select(
                'equipment_table.equipment_name',
                'equipment_table.equipment_asset_tag',
                'equipment_table.equipment_quantity',
                'equipment_table.equipment_condition_status',
                'equipment_table.equipment_inventory_status',
                'equipment_table.equipment_created_at',
                'equipment_categories_table.equipment_category_name',
                'rooms_table.room_name'
            )
            ->orderBy('equipment_table.equipment_name')
            ->orderBy('equipment_table.equipment_asset_tag')
            ->limit(2000)
            ->get()
            ->map(fn ($row) => [
                (string) ($row->equipment_name ?? '—'),
                (string) ($row->equipment_asset_tag ?: '—'),
                (string) ($row->equipment_category_name ?: '—'),
                (string) ($row->room_name ?: '—'),
                number_format((int) ($row->equipment_quantity ?? 1)),
                (string) ($row->equipment_condition_status ?: '—'),
                EquipmentInventoryStatuses::display($row->equipment_inventory_status, true) ?: '—',
                ! empty($row->equipment_created_at)
                    ? \Carbon\Carbon::parse($row->equipment_created_at)->format('M j, Y')
                    : '—',
            ])
            ->all();

        $filterBits = array_filter([
            $request->filled('search') ? 'search' : null,
            $request->filled('category') ? 'classification' : null,
            $request->filled('condition') ? 'condition '.$request->condition : null,
            $request->filled('status') ? 'status '.EquipmentInventoryStatuses::display((string) $request->status, true) : null,
            ($request->filled('date_from') || $request->filled('date_to'))
                ? 'date '.($request->filled('date_from') ? $request->date_from : '…').' to '.($request->filled('date_to') ? $request->date_to : '…')
                : null,
        ]);

        $pdf = Pdf::loadView('maintenance-personnel.equipment.table-export-pdf', [
            'title' => 'Equipment Inventory — In storage',
            'headers' => ['Equipment', 'Asset tag', 'Classification', 'Location', 'Qty', 'Condition', 'Status', 'Added'],
            'rows' => $rows,
            'generatedAt' => now()->format('M j, Y g:i A'),
            'filterNote' => $filterBits === [] ? 'All storage stock' : 'Filtered by '.implode(', ', $filterBits),
        ])->setPaper('a4', 'landscape');

        return $pdf->download('equipment-inventory-'.now()->format('Ymd-His').'.pdf');
    }

    /**
     * PDF of deployed equipment rows matching the current Deployed filters.
     */
    public function exportDeployedEquipmentPdf(Request $request)
    {
        $includeStorage = $request->boolean('include_storage');
        $hasDepartment = Schema::hasColumn('equipment_table', 'equipment_department_id')
            && Schema::hasTable('departments_table');
        $departmentFilter = $hasDepartment && $request->filled('department')
            ? (int) $request->department
            : 0;
        if ($departmentFilter > 0) {
            $includeStorage = true;
        }

        $base = DB::table('equipment_table')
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
            ->whereNotNull('equipment_table.equipment_room_id')
            ->whereNotIn('equipment_table.equipment_inventory_status', [EquipmentInventoryStatuses::DISPOSED]);

        if ($request->filled('status')) {
            $base->where('equipment_table.equipment_inventory_status', $request->status);
        } else {
            $base->where('equipment_table.equipment_inventory_status', '!=', TransferLocks::BORROWED);
        }

        if (! $includeStorage) {
            $base->where(function ($query) {
                $query->whereNull('rooms_table.room_type')
                    ->orWhere('rooms_table.room_type', '!=', RoomCategories::STORAGE_TYPE);
            });
        }

        if ($request->filled('room')) {
            $base->where('equipment_table.equipment_room_id', $request->room);
        }

        if ($request->filled('category')) {
            $base->where('equipment_table.equipment_category_id', $request->category);
        }

        if ($request->filled('condition')) {
            $base->where('equipment_table.equipment_condition_status', $request->condition);
        }

        if ($departmentFilter > 0) {
            $base->where('equipment_table.equipment_department_id', $departmentFilter);
        }

        if ($request->filled('search')) {
            $search = '%'.$request->search.'%';
            $base->where(function ($query) use ($search) {
                $query->where('equipment_table.equipment_name', 'LIKE', $search)
                    ->orWhere('equipment_table.equipment_brand_name', 'LIKE', $search)
                    ->orWhere('equipment_table.equipment_model', 'LIKE', $search)
                    ->orWhere('equipment_table.equipment_asset_tag', 'LIKE', $search)
                    ->orWhere('equipment_table.equipment_serial_number', 'LIKE', $search)
                    ->orWhere('rooms_table.room_name', 'LIKE', $search);
            });
        }

        if ($request->boolean('on_floor')) {
            $base->where(function ($query) {
                $query->whereNull('equipment_table.equipment_placement_zone')
                    ->orWhere('equipment_table.equipment_placement_zone', '!=', 'Holding');
            })->where(function ($query) {
                $query->whereNull('equipment_table.equipment_current_location')
                    ->orWhere('equipment_table.equipment_current_location', '!=', 'Holding');
            });
        }

        $unitQuery = (clone $base)->select(
            'equipment_table.equipment_name',
            'equipment_table.equipment_asset_tag',
            'equipment_table.equipment_quantity',
            'equipment_table.equipment_condition_status',
            'equipment_table.equipment_inventory_status',
            'equipment_table.equipment_placement_zone',
            'equipment_table.equipment_current_location',
            'equipment_categories_table.equipment_category_name',
            'rooms_table.room_name'
        );

        if ($hasDepartment) {
            $unitQuery->leftJoin('departments_table as unit_dept', 'equipment_table.equipment_department_id', '=', 'unit_dept.department_id')
                ->addSelect('unit_dept.department_name as unit_department_name');
        }

        $fallbackTimestamp = Schema::hasColumn('equipment_table', 'equipment_created_at')
            ? 'equipment_table.equipment_created_at'
            : (Schema::hasColumn('equipment_table', 'created_at') ? 'equipment_table.created_at' : 'equipment_table.equipment_acquired_date');

        if (Schema::hasTable('equipment_transfer_history_table')) {
            $unitQuery
                ->orderByRaw("COALESCE((SELECT MAX(created_at) FROM equipment_transfer_history_table WHERE equipment_transfer_history_table.equipment_id = equipment_table.equipment_id), {$fallbackTimestamp}) DESC")
                ->orderByRaw('COALESCE((SELECT MAX(transfer_id) FROM equipment_transfer_history_table WHERE equipment_transfer_history_table.equipment_id = equipment_table.equipment_id), 0) DESC')
                ->orderByDesc('equipment_table.equipment_id');
        } else {
            $unitQuery
                ->orderByDesc($fallbackTimestamp)
                ->orderByDesc('equipment_table.equipment_id');
        }

        $rows = $unitQuery
            ->limit(2000)
            ->get()
            ->map(function ($row) use ($hasDepartment) {
                $zone = trim((string) ($row->equipment_placement_zone ?: $row->equipment_current_location ?: ''));
                $location = (string) ($row->room_name ?: '—');
                if ($zone !== '' && strcasecmp($zone, 'Holding') !== 0) {
                    $location .= ' · '.$zone;
                }

                return [
                    (string) ($row->equipment_name ?? '—'),
                    (string) ($row->equipment_asset_tag ?: '—'),
                    (string) ($row->equipment_category_name ?: '—'),
                    $location,
                    $hasDepartment ? (string) (($row->unit_department_name ?? null) ?: 'No department') : '—',
                    (string) ($row->equipment_condition_status ?: '—'),
                    (string) ($row->equipment_inventory_status ?: '—'),
                    number_format((int) ($row->equipment_quantity ?? 1)),
                ];
            })
            ->all();

        $filterBits = array_filter([
            $request->filled('search') ? 'search' : null,
            $request->filled('room') ? 'room' : null,
            $request->filled('category') ? 'category' : null,
            $departmentFilter > 0 ? 'department' : null,
            $request->filled('status') ? 'status '.$request->status : null,
        ]);

        $pdf = Pdf::loadView('maintenance-personnel.equipment.table-export-pdf', [
            'title' => 'Deployed Equipment',
            'headers' => ['Equipment', 'Asset tag', 'Classification', 'Location', 'Department', 'Condition', 'Status', 'Qty'],
            'rows' => $rows,
            'generatedAt' => now()->format('M j, Y g:i A'),
            'filterNote' => $filterBits === [] ? 'All deployed units' : 'Filtered by '.implode(', ', $filterBits),
        ])->setPaper('a4', 'landscape');

        return $pdf->download('deployed-equipment-'.now()->format('Ymd-His').'.pdf');
    }

    /*
    |--------------------------------------------------------------------------
    | ROOMS DIRECTORY
    |--------------------------------------------------------------------------
    */

    public function roomsDirectory(Request $request)
    {
        $sort = $request->get('sort', 'room_name');
        $dir = $request->get('dir') === 'desc' ? 'desc' : 'asc';
        $orderColumns = [
            'room_name' => 'rooms_table.room_name',
            'type' => 'rooms_table.room_type',
            'floor' => 'floors_table.floor_level',
            'equipment' => 'equipment_count',
        ];
        $orderBy = $orderColumns[$sort] ?? 'rooms_table.room_name';

        $query = DB::table('rooms_table')
            ->when(
                Schema::hasColumn('rooms_table', 'room_is_archived'),
                fn ($q) => $q->where('rooms_table.room_is_archived', false)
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
            ->leftJoin(
                'equipment_table',
                function ($join) {
                    $join->on(
                        'rooms_table.room_id',
                        '=',
                        'equipment_table.equipment_room_id'
                    );
                }
            )
            ->select(array_values(array_filter([
                'rooms_table.room_id',
                'rooms_table.room_name',
                'rooms_table.room_type',
                'rooms_table.room_floor_id',
                'rooms_table.room_status',
                Schema::hasColumn('rooms_table', 'room_image') ? 'rooms_table.room_image' : null,
                'floors_table.floor_level',
                'buildings_table.building_id',
                'buildings_table.building_name',
                // Match Building Layout "Assets registered": total quantity in the room.
                DB::raw('COALESCE(SUM(equipment_table.equipment_quantity), 0) as equipment_count'),
                DB::raw('COUNT(equipment_table.equipment_id) as archive_equipment_count'),
            ])))
            ->groupBy(array_values(array_filter([
                'rooms_table.room_id',
                'rooms_table.room_name',
                'rooms_table.room_type',
                'rooms_table.room_floor_id',
                'rooms_table.room_status',
                Schema::hasColumn('rooms_table', 'room_image') ? 'rooms_table.room_image' : null,
                'floors_table.floor_level',
                'buildings_table.building_id',
                'buildings_table.building_name',
            ])));

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('rooms_table.room_name', 'like', '%'.$search.'%')
                    ->orWhere('buildings_table.building_name', 'like', '%'.$search.'%')
                    ->orWhere('floors_table.floor_level', 'like', '%'.$search.'%');
                if (RoomDepartments::ready()) {
                    $q->orWhereExists(function ($sub) use ($search) {
                        $sub->select(DB::raw(1))
                            ->from(RoomDepartments::TABLE.' as rd')
                            ->join('departments_table as d', 'd.department_id', '=', 'rd.department_id')
                            ->whereColumn('rd.room_id', 'rooms_table.room_id')
                            ->where('d.department_name', 'like', '%'.$search.'%');
                    });
                } elseif (Schema::hasColumn('rooms_table', 'room_department_id') && Schema::hasTable('departments_table')) {
                    $q->orWhereExists(function ($sub) use ($search) {
                        $sub->select(DB::raw(1))
                            ->from('departments_table as d')
                            ->whereColumn('d.department_id', 'rooms_table.room_department_id')
                            ->where('d.department_name', 'like', '%'.$search.'%');
                    });
                }
            });
        }

        if ($request->filled('room')) {
            $query->where('rooms_table.room_id', (int) $request->room);
        }

        if ($request->filled('type')) {
            $query->where('rooms_table.room_type', $request->type);
        }

        if ($request->filled('status')) {
            $query->whereIn(
                'rooms_table.room_status',
                RoomStatuses::storedValuesFor((string) $request->status)
            );
        }

        if ($request->filled('floor')) {
            $query->where('rooms_table.room_floor_id', (int) $request->floor);
        }

        $rooms = $query
            ->orderBy($orderBy, $dir)
            ->paginate(8)
            ->withQueryString();

        $departmentsByRoom = RoomDepartments::forRooms($rooms->getCollection()->pluck('room_id'));
        $rooms->getCollection()->transform(function ($room) use ($departmentsByRoom) {
            $depts = $departmentsByRoom[(int) $room->room_id] ?? [];
            $room->departments = $depts;
            $room->department_ids = collect($depts)->pluck('id')->all();
            $room->department_name = RoomDepartments::label($depts);

            return $room;
        });

        $buildings = DB::table('buildings_table')
            ->orderBy('building_name')
            ->get();

        $floors = DB::table('floors_table')
            ->leftJoin(
                'buildings_table',
                'floors_table.floor_building_id',
                '=',
                'buildings_table.building_id'
            )
            ->select(
                'floors_table.floor_id',
                'floors_table.floor_level',
                'buildings_table.building_name'
            )
            ->orderBy('buildings_table.building_name')
            ->orderBy('floors_table.floor_level')
            ->get();

        $roomNameOptions = DB::table('rooms_table')
            ->when(
                Schema::hasColumn('rooms_table', 'room_is_archived'),
                fn ($q) => $q->where('room_is_archived', false)
            )
            ->orderBy('room_name')
            ->get(['room_id', 'room_name']);

        $roomStatuses = RoomStatuses::all();
        $roomTypes = RoomCategories::options();
        $departments = Departments::options();
        $managedRoomTypes = RoomCategories::manageList(trim((string) $request->get('type_search', '')));
        $roomTypesReady = RoomCategories::tableReady();

        $activeRoomsQuery = DB::table('rooms_table')
            ->when(
                Schema::hasColumn('rooms_table', 'room_is_archived'),
                fn ($q) => $q->where('room_is_archived', false)
            );

        $totalRooms = (clone $activeRoomsQuery)->count();

        $normalRooms = (clone $activeRoomsQuery)
            ->whereIn('room_status', RoomStatuses::storedValuesFor(RoomStatuses::AVAILABLE))
            ->count();

        $needsAttentionRooms = (clone $activeRoomsQuery)
            ->whereIn('room_status', RoomStatuses::storedValuesFor(RoomStatuses::UNAVAILABLE))
            ->count();

        $roomsWithEquipment = DB::table('rooms_table')
            ->when(
                Schema::hasColumn('rooms_table', 'room_is_archived'),
                fn ($q) => $q->where('rooms_table.room_is_archived', false)
            )
            ->whereExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('equipment_table')
                    ->whereColumn(
                        'equipment_table.equipment_room_id',
                        'rooms_table.room_id'
                    )
                    ->whereNotIn(
                        'equipment_table.equipment_inventory_status',
                        ['Disposed']
                    );
            })
            ->count();

        $roomsWithEquipmentPercentage = $totalRooms > 0
            ? ($roomsWithEquipment / $totalRooms) * 100
            : 0;

        $needsAttentionPercentage = $totalRooms > 0
            ? ($needsAttentionRooms / $totalRooms) * 100
            : 0;

        $normalRoomsPercentage = $totalRooms > 0
            ? ($normalRooms / $totalRooms) * 100
            : 0;

        $createdAtColumn = Schema::hasColumn('rooms_table', 'room_created_at')
            ? 'room_created_at'
            : (Schema::hasColumn('rooms_table', 'created_at') ? 'created_at' : null);

        $currentMonthRooms = 0;
        $previousMonthRooms = 0;
        $roomMonthlyPercentage = 0;
        $roomMonthlyTrend = collect();

        if ($createdAtColumn) {
            $currentMonthRooms = DB::table('rooms_table')
                ->when(
                    Schema::hasColumn('rooms_table', 'room_is_archived'),
                    fn ($q) => $q->where('room_is_archived', false)
                )
                ->whereBetween($createdAtColumn, [
                    now()->copy()->startOfMonth(),
                    now()->copy()->endOfMonth(),
                ])
                ->count();

            $previousMonthRooms = DB::table('rooms_table')
                ->when(
                    Schema::hasColumn('rooms_table', 'room_is_archived'),
                    fn ($q) => $q->where('room_is_archived', false)
                )
                ->whereBetween($createdAtColumn, [
                    now()->copy()->subMonthNoOverflow()->startOfMonth(),
                    now()->copy()->subMonthNoOverflow()->endOfMonth(),
                ])
                ->count();

            if ($previousMonthRooms > 0) {
                $roomMonthlyPercentage =
                    (($currentMonthRooms - $previousMonthRooms) / $previousMonthRooms) * 100;
            } elseif ($currentMonthRooms > 0) {
                $roomMonthlyPercentage = null;
            } else {
                $roomMonthlyPercentage = 0;
            }

            $monthlyRoomRows = DB::table('rooms_table')
                ->when(
                    Schema::hasColumn('rooms_table', 'room_is_archived'),
                    fn ($q) => $q->where('room_is_archived', false)
                )
                ->selectRaw(
                    'YEAR('.$createdAtColumn.') AS room_year, MONTH('.$createdAtColumn.') AS room_month, COUNT(*) AS room_count'
                )
                ->where($createdAtColumn, '>=', now()->copy()->subMonths(11)->startOfMonth())
                ->groupBy('room_year', 'room_month')
                ->get()
                ->keyBy(fn ($row) => sprintf('%04d-%02d', $row->room_year, $row->room_month));

            $roomMonthlyTrend = collect(range(0, 11))->map(function ($offset) use ($monthlyRoomRows) {
                $month = now()->copy()->subMonths(11 - $offset)->startOfMonth();
                $key = $month->format('Y-m');

                return [
                    'label' => $month->format('M Y'),
                    'count' => (int) ($monthlyRoomRows[$key]->room_count ?? 0),
                ];
            });
        } else {
            $roomMonthlyTrend = collect(range(0, 11))->map(fn () => [
                'label' => '',
                'count' => 0,
            ]);
        }

        $roomNames = DB::table('rooms_table')
            ->when(
                Schema::hasColumn('rooms_table', 'room_is_archived'),
                fn ($q) => $q->where('room_is_archived', false)
            )
            ->pluck('room_name');

        $duplicateRoomGroups = RoomName::duplicateGroupCount($roomNames);

        $historyRoom = null;
        $reportHistory = null;
        $roomLifecycleEvents = collect();
        $roomLifecycleSummary = [];
        $roomLifecycleStageCounts = [];
        $historyPeriod = '';
        $historyMonth = null;

        if ($request->filled('history')) {
            $historyRoom = DB::table('rooms_table')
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
                ->where('rooms_table.room_id', $request->history)
                ->select(
                    'rooms_table.*',
                    'floors_table.floor_level',
                    'buildings_table.building_name'
                )
                ->first();

            if (! $historyRoom) {
                return redirect()
                    ->route('admin.rooms.index')
                    ->with('error', 'Room not found.');
            }

            $roomId = (int) $historyRoom->room_id;
            $historyFrom = null;
            $historyTo = null;

            try {
                if ($request->filled('history_month')) {
                    $historyMonth = \Carbon\Carbon::createFromFormat('Y-m', $request->history_month)->startOfMonth();
                    $historyFrom = $historyMonth->copy()->startOfMonth();
                    $historyTo = $historyMonth->copy()->endOfMonth();
                } elseif ($request->filled('history_date')) {
                    $day = \Carbon\Carbon::parse($request->history_date);
                    $historyFrom = $day->copy()->startOfDay();
                    $historyTo = $day->copy()->endOfDay();
                } else {
                    $historyPeriod = (string) $request->get('history_period', '');
                    $periodStarts = [
                        'today' => now()->copy()->startOfDay(),
                        'week' => now()->copy()->startOfWeek(),
                        'month' => now()->copy()->startOfMonth(),
                        'year' => now()->copy()->startOfYear(),
                    ];
                    if (isset($periodStarts[$historyPeriod])) {
                        $historyFrom = $periodStarts[$historyPeriod];
                    }
                }
            } catch (\Throwable $e) {
                $historyFrom = null;
                $historyTo = null;
                $historyMonth = null;
                $historyPeriod = '';
            }

            $historyQuery = DB::table('reports_table')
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
                    'rooms_table',
                    'reports_table.report_room_id',
                    '=',
                    'rooms_table.room_id'
                )
                ->where(fn ($q) => ReportGrouping::whereTicketTouchesRoom($q, $roomId))
                ->when(
                    Schema::hasColumn('reports_table', 'report_is_archived'),
                    fn ($q) => $q->where('reports_table.report_is_archived', false)
                )
                ->select(
                    'reports_table.*',
                    'equipment_table.equipment_name',
                    'reporters_table.reporter_full_name',
                    'reporters_table.reporter_employee_id',
                    'assigned_personnel.user_full_name as assigned_personnel_name',
                    'rooms_table.room_name'
                );

            if ($historyFrom) {
                $historyQuery->where('reports_table.report_submitted_at', '>=', $historyFrom);
            }
            if ($historyTo) {
                $historyQuery->where('reports_table.report_submitted_at', '<=', $historyTo);
            }

            if ($request->filled('history_search')) {
                $historySearch = trim((string) $request->history_search);
                $historyQuery->where(function ($query) use ($historySearch) {
                    $query->whereRaw(
                        'CAST(reports_table.report_id AS CHAR) LIKE ?',
                        ['%'.$historySearch.'%']
                    )
                        ->orWhere('equipment_table.equipment_name', 'like', '%'.$historySearch.'%')
                        ->orWhere('reports_table.report_unlisted_equipment_name', 'like', '%'.$historySearch.'%')
                        ->orWhere('reports_table.report_suggested_issue', 'like', '%'.$historySearch.'%')
                        ->orWhere('reports_table.report_problem_description', 'like', '%'.$historySearch.'%')
                        ->orWhere('reporters_table.reporter_full_name', 'like', '%'.$historySearch.'%');
                });
            }

            if (
                $request->filled('history_status')
                && in_array(
                    $request->history_status,
                    ['Pending', 'Processing', 'Resolved', 'For Replacement', 'Rejected'],
                    true
                )
            ) {
                $historyQuery->where(
                    'reports_table.report_current_status',
                    $request->history_status
                );
            }

            $reportHistory = $historyQuery
                ->orderByDesc('reports_table.report_submitted_at')
                ->paginate(8, ['*'], 'history_page')
                ->withQueryString();

            ReportItems::attachToReports($reportHistory->getCollection());
            ReportItems::attachTimelines($reportHistory->getCollection());

            $lifecycle = \App\Support\RoomTimeline::forRoom($roomId, [
                'from' => $historyFrom,
                'to' => $historyTo,
                'search' => $request->input('history_search'),
            ]);

            $roomLifecycleEvents = collect($lifecycle['events'] ?? []);
            $roomLifecycleSummary = $lifecycle['summary'] ?? [];
            $roomLifecycleStageCounts = $lifecycle['stage_counts'] ?? [];
        }

        return view(
            'admin.rooms.index',
            compact(
                'rooms',
                'buildings',
                'floors',
                'roomNameOptions',
                'roomStatuses',
                'roomTypes',
                'departments',
                'managedRoomTypes',
                'roomTypesReady',
                'totalRooms',
                'normalRooms',
                'normalRoomsPercentage',
                'needsAttentionRooms',
                'needsAttentionPercentage',
                'roomsWithEquipment',
                'roomsWithEquipmentPercentage',
                'roomMonthlyPercentage',
                'roomMonthlyTrend',
                'duplicateRoomGroups',
                'sort',
                'dir',
                'historyRoom',
                'reportHistory',
                'roomLifecycleEvents',
                'roomLifecycleSummary',
                'roomLifecycleStageCounts',
                'historyPeriod',
                'historyMonth'
            )
        );
    }

    public function storeDirectoryRoom(Request $request)
    {
        $roomTypes = RoomCategories::values();

        // Support both single-room legacy fields and multi-row rooms[] payload.
        if (! $request->has('rooms') && $request->filled('room_name')) {
            $request->merge([
                'rooms' => [[
                    'room_name' => $request->input('room_name'),
                    'room_floor_id' => $request->input('room_floor_id'),
                    'room_type' => $request->input('room_type'),
                    'room_status' => $request->input('room_status'),
                    'department_ids' => $request->input('department_ids', $request->input('room_department_id') ? [$request->input('room_department_id')] : []),
                ]],
            ]);
        }

        $validated = $request->validate([
            'rooms' => ['required', 'array', 'min:1', 'max:50'],
            'rooms.*.room_name' => ['required', 'string', 'max:255'],
            'rooms.*.room_floor_id' => ['required', 'exists:floors_table,floor_id'],
            'rooms.*.room_type' => ['nullable', 'in:'.implode(',', $roomTypes)],
            'rooms.*.room_status' => ['nullable', Rule::in(RoomStatuses::all())],
            'rooms.*.department_ids' => ['nullable', 'array'],
            'rooms.*.department_ids.*' => [
                'integer',
                Rule::exists('departments_table', 'department_id'),
            ],
        ]);

        $rows = collect($validated['rooms'])
            ->map(function ($row) {
                $departmentIds = collect($row['department_ids'] ?? [])
                    ->map(fn ($id) => (int) $id)
                    ->filter(fn ($id) => $id > 0)
                    ->unique()
                    ->values()
                    ->all();

                return [
                    'room_name' => trim($row['room_name']),
                    'room_floor_id' => (int) $row['room_floor_id'],
                    'room_type' => ($row['room_type'] ?? null) ?: 'Lecture Room',
                    'room_status' => RoomStatuses::normalize($row['room_status'] ?? null),
                    'department_ids' => $departmentIds,
                ];
            })
            ->filter(fn ($row) => $row['room_name'] !== '')
            ->values();

        if ($rows->isEmpty()) {
            return back()
                ->withErrors(['rooms' => 'Add at least one room with a name.'])
                ->withInput();
        }

        $errors = [];
        $seenNames = [];

        foreach ($rows as $index => $row) {
            $name = $row['room_name'];

            foreach ($seenNames as $otherIndex => $otherName) {
                if (RoomName::matches($name, $otherName)) {
                    $errors['rooms.'.$index.'.room_name'] =
                        '“'.$name.'” duplicates “'.$otherName.'” in this form (row '.($otherIndex + 1).').';
                    break;
                }
            }

            if (! isset($errors['rooms.'.$index.'.room_name'])) {
                $matched = $this->matchingRoomName($name);
                if ($matched) {
                    $errors['rooms.'.$index.'.room_name'] =
                        '“'.$name.'” is the same room as “'.$matched->room_name.'”. Spellings like ComLab 1, Com Lab 1, and Computer Laboratory 1 are treated as one room.';
                }
            }

            $seenNames[$index] = $name;
        }

        if ($errors !== []) {
            return back()->withErrors($errors)->withInput();
        }

        $floorIndexes = [];

        DB::transaction(function () use ($rows, &$floorIndexes) {
            foreach ($rows as $row) {
                $floorId = $row['room_floor_id'];

                if (! isset($floorIndexes[$floorId])) {
                    $floorIndexes[$floorId] = DB::table('rooms_table')
                        ->where('room_floor_id', $floorId)
                        ->count();
                }

                $index = $floorIndexes[$floorId];
                $floorIndexes[$floorId]++;

                $values = [
                    'room_floor_id' => $floorId,
                    'room_name' => $row['room_name'],
                    'room_type' => $row['room_type'],
                    'room_status' => $row['room_status'],
                    'room_x' => 70 + (($index % 6) * 190),
                    'room_y' => 80 + ((int) floor($index / 6) * 190),
                    'room_width' => 150,
                    'room_height' => 105,
                ];

                if (Schema::hasColumn('rooms_table', 'room_color')) {
                    $values['room_color'] = '#60A5FA';
                }

                if (Schema::hasColumn('rooms_table', 'room_is_archived')) {
                    $values['room_is_archived'] = false;
                }

                if (Schema::hasColumn('rooms_table', 'room_created_at')) {
                    $values['room_created_at'] = now();
                }

                if (Schema::hasColumn('rooms_table', 'room_updated_at')) {
                    $values['room_updated_at'] = now();
                }

                if (Schema::hasColumn('rooms_table', 'created_at')) {
                    $values['created_at'] = now();
                }

                if (Schema::hasColumn('rooms_table', 'updated_at')) {
                    $values['updated_at'] = now();
                }

                $roomId = (int) DB::table('rooms_table')->insertGetId($values);
                RoomDepartments::sync($roomId, $row['department_ids'] ?? []);
            }
        });

        $count = $rows->count();

        return redirect()
            ->route('admin.rooms.index')
            ->with(
                'success',
                $count === 1 ? 'Room added.' : "{$count} rooms added."
            );
    }

    public function updateDirectoryRoom(Request $request, $id)
    {
        $room = DB::table('rooms_table')->where('room_id', $id)->first();
        if (! $room) {
            return back()->withErrors(['room_name' => 'Room not found.']);
        }

        $roomTypes = RoomCategories::values($room->room_type ?? null);
        $validated = $request->validate([
            'room_name' => ['required', 'string', 'max:255'],
            'room_floor_id' => ['required', 'exists:floors_table,floor_id'],
            'room_type' => ['nullable', 'in:'.implode(',', $roomTypes)],
            'room_status' => ['nullable', Rule::in(RoomStatuses::all())],
            'department_ids' => ['nullable', 'array'],
            'department_ids.*' => [
                'integer',
                Rule::exists('departments_table', 'department_id'),
            ],
        ]);

        $matched = $this->matchingRoomName($validated['room_name'], (int) $id);
        if ($matched) {
            return back()
                ->withErrors([
                    'room_name' => '“'.$validated['room_name'].'” is the same room as “'.$matched->room_name.'”.',
                ])
                ->withInput();
        }

        $departmentIds = collect($validated['department_ids'] ?? [])
            ->map(fn ($deptId) => (int) $deptId)
            ->filter(fn ($deptId) => $deptId > 0)
            ->unique()
            ->values()
            ->all();

        $values = [
            'room_name' => trim($validated['room_name']),
            'room_floor_id' => $validated['room_floor_id'],
            'room_type' => $validated['room_type'] ?: $room->room_type,
            'room_status' => RoomStatuses::normalize($validated['room_status'] ?? $room->room_status),
        ];
        if (Schema::hasColumn('rooms_table', 'room_updated_at')) {
            $values['room_updated_at'] = now();
        }
        if (Schema::hasColumn('rooms_table', 'updated_at')) {
            $values['updated_at'] = now();
        }

        $oldDeptIds = RoomDepartments::idsForRoom((int) $id);
        $oldDeptLabel = RoomDepartments::label(RoomDepartments::forRooms([(int) $id])[(int) $id] ?? []);
        $newDeptLabel = $departmentIds === []
            ? '—'
            : DB::table('departments_table')
                ->whereIn('department_id', $departmentIds)
                ->orderBy('department_name')
                ->pluck('department_name')
                ->implode(', ');

        $changes = [];
        if (trim((string) $room->room_name) !== $values['room_name']) {
            $changes[] = 'name “'.$room->room_name.'” → “'.$values['room_name'].'”';
        }
        if ((int) $room->room_floor_id !== (int) $values['room_floor_id']) {
            $changes[] = 'floor updated';
        }
        if ((string) ($room->room_type ?? '') !== (string) $values['room_type']) {
            $changes[] = 'type “'.($room->room_type ?: '—').'” → “'.$values['room_type'].'”';
        }
        if ((string) ($room->room_status ?? '') !== (string) $values['room_status']) {
            $changes[] = 'status “'.($room->room_status ?: '—').'” → “'.$values['room_status'].'”';
        }
        $oldSorted = $oldDeptIds;
        sort($oldSorted);
        $newSorted = $departmentIds;
        sort($newSorted);
        if ($oldSorted !== $newSorted) {
            $changes[] = 'departments “'.$oldDeptLabel.'” → “'.$newDeptLabel.'”';
        }

        DB::table('rooms_table')->where('room_id', $id)->update($values);
        RoomDepartments::sync((int) $id, $departmentIds);

        if ($changes !== [] && Schema::hasTable('room_activity_logs_table')) {
            RoomActivityLog::create([
                'room_id' => (int) $id,
                'user_id' => Auth::id(),
                'activity_type' => 'room_updated',
                'activity_title' => 'Room Updated',
                'activity_description' => implode('; ', $changes),
                'created_at' => now(),
            ]);
        }

        return redirect()->route('admin.rooms.index')->with('success', 'Room updated.');
    }

    public function archiveDirectoryRoom(Request $request, $id)
    {
        return redirect()
            ->route('admin.rooms.index')
            ->with(
                'error',
                'Rooms cannot be archived. A room stays in the building — edit its type, name, or status instead; changes are kept in history.'
            );
    }

    public function mergeDuplicateRooms()
    {
        $rooms = DB::table('rooms_table')
            ->when(
                Schema::hasColumn('rooms_table', 'room_is_archived'),
                fn ($q) => $q->where(function ($query) {
                    $query->where('room_is_archived', false)->orWhereNull('room_is_archived');
                })
            )
            ->orderBy('room_id')
            ->get();

        $groups = [];
        foreach ($rooms as $room) {
            $placed = false;
            foreach ($groups as $index => $group) {
                if (RoomName::matches($room->room_name, $group[0]->room_name)) {
                    $groups[$index][] = $room;
                    $placed = true;
                    break;
                }
            }
            if (! $placed) {
                $groups[] = [$room];
            }
        }

        $merged = 0;
        foreach ($groups as $group) {
            if (count($group) < 2) {
                continue;
            }
            $keep = $group[0];
            foreach (array_slice($group, 1) as $duplicate) {
                DB::table('equipment_table')
                    ->where('equipment_room_id', $duplicate->room_id)
                    ->update(['equipment_room_id' => $keep->room_id]);

                if (Schema::hasColumn('rooms_table', 'room_is_archived')) {
                    DB::table('rooms_table')->where('room_id', $duplicate->room_id)->update([
                        'room_is_archived' => true,
                        'room_archived_at' => Schema::hasColumn('rooms_table', 'room_archived_at') ? now() : null,
                    ]);
                } else {
                    DB::table('rooms_table')->where('room_id', $duplicate->room_id)->delete();
                }
                $merged++;
            }
        }

        return redirect()
            ->route('admin.rooms.index')
            ->with('success', $merged > 0 ? "Merged {$merged} duplicate room(s)." : 'No duplicate rooms found.');
    }

    public function storeRoomType(Request $request)
    {
        abort_unless(RoomCategories::tableReady(), 503, 'Run php artisan migrate to enable room types.');

        $validated = $request->validate([
            'room_type_name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('room_types_table', 'room_type_name'),
            ],
            'room_type_label' => ['nullable', 'string', 'max:120'],
            'room_type_is_storage' => ['nullable', 'boolean'],
        ]);

        RoomCategories::create([
            'room_type_name' => $validated['room_type_name'],
            'room_type_label' => $validated['room_type_label'] ?? null,
            'room_type_is_storage' => $request->boolean('room_type_is_storage'),
        ]);

        return redirect()
            ->route('admin.rooms.index', ['manage_types' => 1])
            ->with('success', 'Room type added.');
    }

    public function updateRoomType(Request $request, int $id)
    {
        abort_unless(RoomCategories::tableReady(), 503, 'Run php artisan migrate to enable room types.');

        $type = RoomCategories::find($id);
        if (! $type) {
            return back()->with('error', 'Room type not found.');
        }

        $validated = $request->validate([
            'room_type_name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('room_types_table', 'room_type_name')->ignore($id, 'room_type_id'),
            ],
            'room_type_label' => ['nullable', 'string', 'max:120'],
            'room_type_is_storage' => ['nullable', 'boolean'],
        ]);

        RoomCategories::update($id, [
            'room_type_name' => $validated['room_type_name'],
            'room_type_label' => $validated['room_type_label'] ?? null,
            'room_type_is_storage' => $request->boolean('room_type_is_storage'),
        ]);

        return redirect()
            ->route('admin.rooms.index', ['manage_types' => 1])
            ->with('success', 'Room type updated.');
    }

    public function archiveRoomType(Request $request, int $id)
    {
        abort_unless(RoomCategories::tableReady(), 503, 'Run php artisan migrate to enable room types.');

        $type = RoomCategories::find($id);
        if (! $type) {
            return back()->with('error', 'Room type not found.');
        }

        $archive = ! $request->boolean('restore');
        RoomCategories::setArchived($id, $archive);

        return redirect()
            ->route('admin.rooms.index', ['manage_types' => 1])
            ->with('success', $archive ? 'Room type archived.' : 'Room type restored.');
    }

    public function destroyRoomType(int $id)
    {
        abort_unless(RoomCategories::tableReady(), 503, 'Run php artisan migrate to enable room types.');

        $type = RoomCategories::find($id);
        if (! $type) {
            return back()->with('error', 'Room type not found.');
        }

        if (! RoomCategories::delete($id)) {
            return redirect()
                ->route('admin.rooms.index', ['manage_types' => 1])
                ->with('error', 'Cannot delete “'.$type->room_type_name.'” while rooms still use it. Archive it instead, or reassign those rooms first.');
        }

        return redirect()
            ->route('admin.rooms.index', ['manage_types' => 1])
            ->with('success', 'Room type deleted.');
    }

    private function matchingRoomName(string $name, ?int $ignoreId = null)
    {
        $existingRooms = DB::table('rooms_table')
            ->when(
                Schema::hasColumn('rooms_table', 'room_is_archived'),
                fn ($q) => $q->where(function ($query) {
                    $query->where('room_is_archived', false)->orWhereNull('room_is_archived');
                })
            )
            ->when($ignoreId, fn ($q) => $q->where('room_id', '!=', $ignoreId))
            ->get(['room_id', 'room_name']);

        return $existingRooms->first(
            fn ($existing) => RoomName::matches($name, (string) $existing->room_name)
        );
    }

    public function roomEquipmentPeek($id)
    {
        $room = DB::table('rooms_table')
            ->where('room_id', $id)
            ->first();

        if (! $room) {
            return response()->json(['message' => 'Room not found.'], 404);
        }

        $items = DB::table('equipment_table')
            ->leftJoin(
                'equipment_categories_table',
                'equipment_table.equipment_category_id',
                '=',
                'equipment_categories_table.equipment_category_id'
            )
            ->where('equipment_table.equipment_room_id', $id)
            ->whereNotIn('equipment_table.equipment_inventory_status', ['Disposed', 'For Replacement', 'Replaced'])
            ->orderBy('equipment_table.equipment_name')
            ->orderBy('equipment_table.equipment_asset_tag')
            ->orderBy('equipment_table.equipment_serial_number')
            ->select(
                'equipment_table.equipment_id',
                'equipment_table.equipment_name',
                'equipment_table.equipment_quantity',
                'equipment_table.equipment_inventory_status',
                'equipment_table.equipment_asset_tag',
                'equipment_table.equipment_serial_number',
                'equipment_table.equipment_qr_code',
                'equipment_table.equipment_tracking_mode',
                'equipment_categories_table.equipment_category_name'
            )
            ->get()
            ->map(function ($item) {
                $isBulk = ($item->equipment_tracking_mode ?? 'Individual') === 'Bulk';
                $identifiers = collect([
                    filled($item->equipment_asset_tag) ? 'Tag '.$item->equipment_asset_tag : null,
                    (! $isBulk && filled($item->equipment_serial_number)) ? 'Serial '.$item->equipment_serial_number : null,
                    filled($item->equipment_qr_code) ? 'QR '.$item->equipment_qr_code : null,
                    $isBulk ? 'Qty '.(int) $item->equipment_quantity : null,
                ])->filter()->values()->all();

                return [
                    'equipment_id' => (int) $item->equipment_id,
                    'equipment_name' => (string) $item->equipment_name,
                    'equipment_quantity' => (int) ($item->equipment_quantity ?? 1),
                    'equipment_inventory_status' => (string) ($item->equipment_inventory_status ?? ''),
                    'equipment_category_name' => (string) ($item->equipment_category_name ?? 'Uncategorized'),
                    'equipment_asset_tag' => (string) ($item->equipment_asset_tag ?? ''),
                    'equipment_serial_number' => (string) ($item->equipment_serial_number ?? ''),
                    'equipment_qr_code' => (string) ($item->equipment_qr_code ?? ''),
                    'equipment_tracking_mode' => (string) ($item->equipment_tracking_mode ?? 'Individual'),
                    'uniqueness' => $identifiers !== []
                        ? implode(' · ', $identifiers)
                        : 'No asset tag / serial',
                ];
            })
            ->values();

        $deployedBase = request()->is('admin/*')
            ? url('/admin/inventory/deployed')
            : url('/maintenance/equipment/deployed');

        return response()->json([
            'room' => $room->room_name,
            'count' => $items->count(),
            'items' => $items,
            'inventory_url' => $deployedBase.'?room='.$id,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | EQUIPMENT CATEGORIES
    |--------------------------------------------------------------------------
    */

    public function equipmentCategories(Request $request)
    {
        // =====================================================
        // BUILD CATEGORY QUERY
        // =====================================================

        $query = DB::table('equipment_categories_table')

            ->leftJoin(
                'equipment_table',
                'equipment_categories_table.equipment_category_id',
                '=',
                'equipment_table.equipment_category_id'
            )

            ->select(
                'equipment_categories_table.equipment_category_id',
                'equipment_categories_table.equipment_category_name',

                DB::raw(
                    'COUNT(equipment_table.equipment_id) AS equipment_count'
                )
            )

            ->groupBy(
                'equipment_categories_table.equipment_category_id',
                'equipment_categories_table.equipment_category_name'
            );


        // =====================================================
        // SEARCH CATEGORY
        // =====================================================

        if ($request->filled('search')) {

            $query->where(
                'equipment_categories_table.equipment_category_name',
                'LIKE',
                '%' . $request->search . '%'
            );

        }


        // =====================================================
        // GET CATEGORY COUNTS
        // =====================================================

        $totalCategories =
            DB::table('equipment_categories_table')
                ->count();


        $categoriesInUse =
            DB::table('equipment_table')

                ->whereNotNull('equipment_category_id')

                ->distinct()

                ->count('equipment_category_id');


        $unusedCategories =
            $totalCategories - $categoriesInUse;


        $totalEquipment =
            DB::table('equipment_table')
                ->count();


        // =====================================================
        // PAGINATION
        // =====================================================

        $categories = $query

            ->orderBy(
                'equipment_categories_table.equipment_category_name',
                'asc'
            )

            ->paginate(8)

            ->withQueryString();

        // =====================================================
        // TOTAL CATEGORIES
        // =====================================================

        $totalCategories =
            DB::table('equipment_categories_table')
                ->count();


        // =====================================================
        // CATEGORIES CURRENTLY USED
        // =====================================================

        $categoriesInUse =
            DB::table('equipment_categories_table')

                ->join(
                    'equipment_table',
                    'equipment_categories_table.equipment_category_id',
                    '=',
                    'equipment_table.equipment_category_id'
                )

                ->distinct()

                ->count(
                    'equipment_categories_table.equipment_category_id'
                );


        // =====================================================
        // UNUSED CATEGORIES
        // =====================================================

        $unusedCategories =
            $totalCategories
            - $categoriesInUse;


        // =====================================================
        // EQUIPMENT WITH CATEGORY
        // =====================================================

        $categorizedEquipment =
            DB::table('equipment_table')

                ->whereNotNull(
                    'equipment_category_id'
                )

                ->count();


        // =====================================================
        // CATEGORY USAGE PERCENTAGES
        // =====================================================

        $categoriesInUsePercentage =
            $totalCategories > 0

                ? (
                    $categoriesInUse
                    / $totalCategories
                ) * 100

                : 0;


        $unusedCategoriesPercentage =
            $totalCategories > 0

                ? (
                    $unusedCategories
                    / $totalCategories
                ) * 100

                : 0;


        $totalEquipment =
            DB::table('equipment_table')
                ->count();


        $categorizedEquipmentPercentage =
            $totalEquipment > 0

                ? (
                    $categorizedEquipment
                    / $totalEquipment
                ) * 100

                : 0;

        // =====================================================
        // CURRENT MONTH CATEGORY CREATION
        // =====================================================

        $currentMonthCategories =
            DB::table('equipment_categories_table')

                ->whereBetween(
                    'equipment_category_created_at',
                    [
                        now()
                            ->copy()
                            ->startOfMonth(),

                        now()
                            ->copy()
                            ->endOfMonth(),
                    ]
                )

                ->count();


        // =====================================================
        // PREVIOUS MONTH CATEGORY CREATION
        // =====================================================

        $previousMonthCategories =
            DB::table('equipment_categories_table')

                ->whereBetween(
                    'equipment_category_created_at',
                    [
                        now()
                            ->copy()
                            ->subMonthNoOverflow()
                            ->startOfMonth(),

                        now()
                            ->copy()
                            ->subMonthNoOverflow()
                            ->endOfMonth(),
                    ]
                )

                ->count();


        // =====================================================
        // CATEGORY MONTHLY PERCENTAGE CHANGE
        // =====================================================

        if ($previousMonthCategories > 0) {

            $categoryMonthlyPercentage =
                (
                    (
                        $currentMonthCategories
                        - $previousMonthCategories
                    )
                    / $previousMonthCategories
                )
                * 100;

        } elseif ($currentMonthCategories > 0) {

            // =====================================================
            // PREVIOUS MONTH = 0
            // CURRENT MONTH HAS NEW CATEGORIES
            // =====================================================

            $categoryMonthlyPercentage = null;

        } else {

            // =====================================================
            // BOTH MONTHS = 0
            // =====================================================

            $categoryMonthlyPercentage = 0;

        }


        // =====================================================
        // CATEGORYS CREATED PER MONTH
        // LAST 12 MONTHS
        // =====================================================

        $monthlyCategoryRows =
            DB::table('equipment_categories_table')

                ->selectRaw(
                    '
                    YEAR(equipment_category_created_at) AS category_year,
                    MONTH(equipment_category_created_at) AS category_month,
                    COUNT(*) AS category_count
                    '
                )

                ->whereNotNull(
                    'equipment_category_created_at'
                )

                ->where(
                    'equipment_category_created_at',
                    '>=',
                    now()
                        ->copy()
                        ->subMonths(11)
                        ->startOfMonth()
                )

                ->groupByRaw(
                    '
                    YEAR(equipment_category_created_at),
                    MONTH(equipment_category_created_at)
                    '
                )

                ->orderByRaw(
                    '
                    YEAR(equipment_category_created_at),
                    MONTH(equipment_category_created_at)
                    '
                )

                ->get()

                ->keyBy(function ($row) {

                    return
                        $row->category_year
                        . '-'
                        . str_pad(
                            $row->category_month,
                            2,
                            '0',
                            STR_PAD_LEFT
                        );

                });


        // =====================================================
        // BUILD COMPLETE 12 MONTH CATEGORY TREND
        // =====================================================

        $categoryMonthlyTrend = collect();


        for ($i = 11; $i >= 0; $i--) {

            $month = now()
                ->copy()
                ->subMonths($i)
                ->startOfMonth();


            $key = $month->format('Y-m');


            $categoryMonthlyTrend->push([

                'month' =>
                    $month->format('M'),

                'count' =>
                    (int) (
                        $monthlyCategoryRows
                            ->get($key)
                            ->category_count
                        ?? 0
                    ),

            ]);

        }


        // =====================================================
        // RETURN CATEGORY PAGE
        // =====================================================

        $categoryTypeCounts = \App\Support\EquipmentCategoryTypes::countsByCategory();

        $catalogTab = strtolower(trim((string) $request->query('tab', 'classifications')));
        if (! in_array($catalogTab, ['classifications', 'brands', 'models'], true)) {
            $catalogTab = 'classifications';
        }

        $catalogBrands = $catalogTab === 'brands'
            ? \App\Support\EquipmentBrands::manageList($request->query('search'), 15)
            : null;
        $catalogModels = $catalogTab === 'models'
            ? \App\Support\EquipmentModels::manageList($request->query('search'), 15)
            : null;

        return view(
            'admin.categories.index',

            compact(
                'categories',

                'totalCategories',
                'categoriesInUse',
                'unusedCategories',

                'categorizedEquipment',
                'totalEquipment',

                'categoriesInUsePercentage',
                'unusedCategoriesPercentage',
                'categorizedEquipmentPercentage',

                'categoryMonthlyPercentage',
                'categoryMonthlyTrend',
                'categoryTypeCounts',
                'catalogTab',
                'catalogBrands',
                'catalogModels'
            )
        );
    }

    public function storeCatalogBrand(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:'.\App\Support\EquipmentBrands::maxLength()],
            'status' => ['nullable', 'in:Active,Inactive'],
        ], [], ['name' => 'brand name']);

        \App\Support\EquipmentBrands::quickAdd($validated['name']);
        if (($validated['status'] ?? 'Active') === 'Inactive') {
            $brand = \App\Models\Brand::query()
                ->whereRaw('LOWER(brand_name) = ?', [mb_strtolower(trim($validated['name']))])
                ->first();
            if ($brand) {
                \App\Support\EquipmentBrands::update((int) $brand->brand_id, $brand->brand_name, 'Inactive');
            }
        }

        return redirect()
            ->route('admin.equipment-categories.index', ['tab' => 'brands'])
            ->with('success', 'Brand saved.');
    }

    public function updateCatalogBrand(Request $request, $id)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:'.\App\Support\EquipmentBrands::maxLength()],
            'status' => ['required', 'in:Active,Inactive'],
        ], [], ['name' => 'brand name']);

        try {
            \App\Support\EquipmentBrands::update((int) $id, $validated['name'], $validated['status']);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()
                ->route('admin.equipment-categories.index', ['tab' => 'brands'])
                ->with('error', $e->errors()['name'][0] ?? 'Could not update brand.');
        }

        return redirect()
            ->route('admin.equipment-categories.index', ['tab' => 'brands'])
            ->with('success', 'Brand updated.');
    }

    public function destroyCatalogBrand($id)
    {
        try {
            \App\Support\EquipmentBrands::delete((int) $id);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()
                ->route('admin.equipment-categories.index', ['tab' => 'brands'])
                ->with('error', $e->errors()['name'][0] ?? 'Could not delete brand.');
        }

        return redirect()
            ->route('admin.equipment-categories.index', ['tab' => 'brands'])
            ->with('success', 'Brand deleted.');
    }

    public function storeCatalogModel(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:'.\App\Support\EquipmentModels::maxLength()],
            'active' => ['nullable', 'boolean'],
        ], [], ['name' => 'model']);

        \App\Support\EquipmentModels::quickAdd($validated['name']);

        if (array_key_exists('active', $validated) && ! (bool) $validated['active'] && \App\Support\EquipmentModels::tableReady()) {
            $row = DB::table(\App\Support\EquipmentModels::TABLE)
                ->whereRaw('LOWER(model_name) = ?', [mb_strtolower(trim($validated['name']))])
                ->first();
            if ($row) {
                \App\Support\EquipmentModels::update((int) $row->model_id, $validated['name'], false);
            }
        }

        return redirect()
            ->route('admin.equipment-categories.index', ['tab' => 'models'])
            ->with('success', 'Model saved.');
    }

    public function updateCatalogModel(Request $request, $id)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:'.\App\Support\EquipmentModels::maxLength()],
            'active' => ['required', 'boolean'],
        ], [], ['name' => 'model']);

        try {
            \App\Support\EquipmentModels::update(
                (int) $id,
                $validated['name'],
                (bool) $validated['active']
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()
                ->route('admin.equipment-categories.index', ['tab' => 'models'])
                ->with('error', $e->errors()['name'][0] ?? 'Could not update model.');
        }

        return redirect()
            ->route('admin.equipment-categories.index', ['tab' => 'models'])
            ->with('success', 'Model updated.');
    }

    public function destroyCatalogModel($id)
    {
        try {
            \App\Support\EquipmentModels::delete((int) $id);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()
                ->route('admin.equipment-categories.index', ['tab' => 'models'])
                ->with('error', $e->errors()['name'][0] ?? 'Could not delete model.');
        }

        return redirect()
            ->route('admin.equipment-categories.index', ['tab' => 'models'])
            ->with('success', 'Model deleted.');
    }


    /*
    |--------------------------------------------------------------------------
    | STORE EQUIPMENT CATEGORY
    |--------------------------------------------------------------------------
    */

    public function storeEquipmentCategory(Request $request)
    {
        // =====================================================
        // VALIDATE CATEGORY
        // =====================================================

        $validated = $request->validate([

            'equipment_category_name' =>
                'required|string|max:'.\App\Support\InputLimits::CATEGORY_NAME.'|unique:equipment_categories_table,equipment_category_name',

        ]);


        // =====================================================
        // INSERT CATEGORY
        // =====================================================

        $cleanName = trim($validated['equipment_category_name']);

        DB::table('equipment_categories_table')

            ->insert([

                'equipment_category_name' =>
                    $cleanName,

                'equipment_category_created_at' =>
                    now(),

            ]);


        // =====================================================
        // RETURN TO CATEGORY PAGE
        // =====================================================

        return back()->with(
            'success',
            'Equipment classification added successfully.'
        );
    }

    public function quickAddClassification(Request $request)
    {
        $max = \App\Support\InputLimits::CATEGORY_NAME;
        $request->validate(
            ['name' => ['required', 'string', 'max:'.$max]],
            [],
            ['name' => 'classification']
        );

        $name = trim(preg_replace('/\s+/u', ' ', (string) $request->input('name')) ?? '');
        if ($name === '') {
            return response()->json(['message' => 'Type the classification name first.'], 422);
        }

        $existing = DB::table('equipment_categories_table')
            ->whereRaw('LOWER(equipment_category_name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing) {
            return response()->json([
                'id' => (string) $existing->equipment_category_id,
                'name' => (string) $existing->equipment_category_name,
                'existing' => true,
            ]);
        }

        $id = (int) DB::table('equipment_categories_table')->insertGetId([
            'equipment_category_name' => $name,
            'equipment_category_created_at' => now(),
        ]);

        $this->logActivity(
            'Added classification',
            'Classification',
            'equipment_categories_table',
            $id,
            'Added classification '.$name.' from equipment intake.'
        );

        return response()->json([
            'id' => (string) $id,
            'name' => $name,
            'existing' => false,
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | UPDATE EQUIPMENT CATEGORY
    |--------------------------------------------------------------------------
    */

    public function updateEquipmentCategory(
        Request $request,
        $id
    )
    {
        // =====================================================
        // CHECK CATEGORY EXISTS
        // =====================================================

        $category =
            DB::table('equipment_categories_table')

                ->where(
                    'equipment_category_id',
                    $id
                )

                ->first();


        if (!$category) {

            return back()->with(
                'error',
                'Equipment classification not found.'
            );

        }


        // =====================================================
        // VALIDATE CATEGORY
        // =====================================================

        $validated = $request->validate([

            'equipment_category_name' => [

                'required',

                'string',

                'max:'.\App\Support\InputLimits::CATEGORY_NAME,

                'unique:equipment_categories_table,equipment_category_name,' .
                    $id .
                    ',equipment_category_id',

            ],

        ]);


        // =====================================================
        // UPDATE CATEGORY
        // =====================================================

        $newName = trim($validated['equipment_category_name']);

        DB::table('equipment_categories_table')

            ->where(
                'equipment_category_id',
                $id
            )

            ->update([

                'equipment_category_name' =>
                    $newName,

            ]);


        return back()->with(
            'success',
            'Equipment classification updated successfully.'
        );
    }


    /*
    |--------------------------------------------------------------------------
    | DELETE EQUIPMENT CATEGORY
    |--------------------------------------------------------------------------
    */

    public function categoryTypes($id)
    {
        $category = DB::table('equipment_categories_table')
            ->where('equipment_category_id', $id)
            ->first();

        abort_unless($category, 404);

        $types = \App\Support\EquipmentCategoryTypes::forCategory((int) $id, false)
            ->map(fn ($row) => [
                'id' => (int) $row->type_id,
                'name' => (string) $row->type_name,
                'aliases' => (string) ($row->type_aliases ?? ''),
                'active' => (bool) $row->type_is_active,
                'in_use' => ! empty($row->in_use),
            ])
            ->values();

        return response()->json([
            'category_id' => (int) $category->equipment_category_id,
            'category_name' => (string) $category->equipment_category_name,
            'types' => $types,
        ]);
    }

    public function storeCategoryType(Request $request, $id)
    {
        $category = DB::table('equipment_categories_table')
            ->where('equipment_category_id', $id)
            ->first();

        abort_unless($category, 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:'.\App\Support\EquipmentCategoryTypes::maxLength()],
            'aliases' => ['nullable', 'string', 'max:255'],
        ], [], [
            'name' => 'equipment name',
            'aliases' => 'also match',
        ]);

        $type = \App\Support\EquipmentCategoryTypes::quickAdd(
            (int) $id,
            $validated['name'],
            $validated['aliases'] ?? null
        );

        if ($request->expectsJson()) {
            return response()->json([
                'id' => $type->type_id,
                'name' => $type->type_name,
                'existing' => $type->existing,
                'category_id' => (int) $id,
                'category_name' => (string) $category->equipment_category_name,
            ]);
        }

        return back()->with(
            'success',
            $type->existing
                ? 'Equipment name already listed under this classification.'
                : 'Equipment name added to classification.'
        );
    }

    public function updateCategoryType(Request $request, $id, $typeId)
    {
        $category = DB::table('equipment_categories_table')
            ->where('equipment_category_id', $id)
            ->first();
        abort_unless($category, 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:'.\App\Support\EquipmentCategoryTypes::maxLength()],
            'aliases' => ['nullable', 'string', 'max:255'],
            'active' => ['sometimes', 'boolean'],
        ], [], [
            'name' => 'equipment name',
            'aliases' => 'also match',
        ]);

        try {
            \App\Support\EquipmentCategoryTypes::update(
                (int) $typeId,
                $validated['name'],
                $validated['aliases'] ?? null,
                array_key_exists('active', $validated) ? (bool) $validated['active'] : true
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            if ($request->expectsJson()) {
                throw $e;
            }

            return back()->with('error', $e->errors()['name'][0] ?? 'Could not update equipment name.');
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back()->with('success', 'Equipment name updated.');
    }

    public function deleteCategoryType(Request $request, $id, $typeId)
    {
        $category = DB::table('equipment_categories_table')
            ->where('equipment_category_id', $id)
            ->first();
        abort_unless($category, 404);

        $type = DB::table(\App\Support\EquipmentCategoryTypes::TABLE)
            ->where('type_id', $typeId)
            ->where('equipment_category_id', $id)
            ->first();
        abort_unless($type, 404);

        try {
            \App\Support\EquipmentCategoryTypes::delete((int) $typeId);
        } catch (\Illuminate\Validation\ValidationException $e) {
            if ($request->expectsJson()) {
                throw $e;
            }

            return back()->with('error', $e->errors()['name'][0] ?? 'Could not remove equipment name.');
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back()->with('success', 'Equipment name removed from classification.');
    }

    public function quickAddCategoryType(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:'.\App\Support\EquipmentCategoryTypes::maxLength()],
            'category_id' => ['required', 'integer', 'exists:equipment_categories_table,equipment_category_id'],
            'aliases' => ['nullable', 'string', 'max:255'],
        ], [], [
            'name' => 'equipment name',
            'category_id' => 'classification',
        ]);

        $type = \App\Support\EquipmentCategoryTypes::quickAdd(
            (int) $validated['category_id'],
            $validated['name'],
            $validated['aliases'] ?? null
        );

        $category = DB::table('equipment_categories_table')
            ->where('equipment_category_id', $validated['category_id'])
            ->first();

        return response()->json([
            'id' => $type->type_name,
            'name' => $type->type_name,
            'type_id' => $type->type_id,
            'existing' => $type->existing,
            'category_id' => (string) $validated['category_id'],
            'category_name' => (string) ($category->equipment_category_name ?? ''),
        ]);
    }

    public function deleteEquipmentCategory($id)
    {
        // =====================================================
        // CHECK CATEGORY EXISTS
        // =====================================================

        $category =
            DB::table('equipment_categories_table')

                ->where(
                    'equipment_category_id',
                    $id
                )

                ->first();


        if (!$category) {

            return back()->with(
                'error',
                'Equipment classification not found.'
            );

        }


        // =====================================================
        // CHECK IF EQUIPMENT IS USING CATEGORY
        // =====================================================

        $equipmentCount =
            DB::table('equipment_table')

                ->where(
                    'equipment_category_id',
                    $id
                )

                ->count();


        // =====================================================
        // BLOCK DELETE WHEN CATEGORY IS IN USE
        // =====================================================

        $subCategoryCount = Schema::hasTable('item_subcategories_table')
            ? DB::table('item_subcategories_table')->where('item_category_id', $id)->count()
            : 0;

        if ($equipmentCount > 0 || $subCategoryCount > 0) {

            return back()->with(
                'error',
                'This classification cannot be deleted because equipment or sub categories are still assigned to it.'
            );

        }


        // =====================================================
        // DELETE CATEGORY
        // =====================================================

        DB::table('equipment_categories_table')

            ->where(
                'equipment_category_id',
                $id
            )

            ->delete();


        return back()->with(
            'success',
            'Equipment classification deleted successfully.'
        );
    }

    public function suggestedIssues(Request $request)
    {
        $hasComponentColumn = Schema::hasColumn(
            'issue_templates_table',
            'issue_template_component'
        );

        $query = DB::table('issue_templates_table')
            ->leftJoin(
                'equipment_categories_table',
                'issue_templates_table.issue_template_category_id',
                '=',
                'equipment_categories_table.equipment_category_id'
            )
            ->select(
                'issue_templates_table.*',
                'equipment_categories_table.equipment_category_name'
            );

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('issue_templates_table.issue_template_name', 'LIKE', '%'.$request->search.'%')
                    ->orWhere('equipment_categories_table.equipment_category_name', 'LIKE', '%'.$request->search.'%');
            });
        }

        if ($request->filled('category')) {
            $query->where('issue_templates_table.issue_template_category_id', $request->category);
        }

        $issues = $query
            ->orderBy('equipment_categories_table.equipment_category_name')
            ->when(
                $hasComponentColumn,
                fn ($q) => $q->orderBy('issue_templates_table.issue_template_component')
            )
            ->orderBy('issue_templates_table.issue_template_name')
            ->paginate(8)
            ->withQueryString();

        $categories = DB::table('equipment_categories_table')
            ->orderBy('equipment_category_name')
            ->get();

        $components = SuggestedIssues::components();

        $totalIssues = DB::table('issue_templates_table')->count();

        $categoriesCovered = (int) DB::table('issue_templates_table')
            ->whereNotNull('issue_template_category_id')
            ->selectRaw('COUNT(DISTINCT issue_template_category_id) as aggregate')
            ->value('aggregate');

        $totalCategories = max(1, $categories->count());
        $categoriesCoveredPercentage = ($categoriesCovered / $totalCategories) * 100;

        if ($hasComponentColumn) {
            $componentSpecificIssues = DB::table('issue_templates_table')
                ->whereNotNull('issue_template_component')
                ->where('issue_template_component', '!=', '')
                ->count();
        } else {
            $componentSpecificIssues = 0;
        }

        $categoryWideIssues = max(0, $totalIssues - $componentSpecificIssues);
        $categoryWidePercentage = $totalIssues > 0
            ? ($categoryWideIssues / $totalIssues) * 100
            : 0;
        $componentSpecificPercentage = $totalIssues > 0
            ? ($componentSpecificIssues / $totalIssues) * 100
            : 0;

        $currentMonthIssues = DB::table('issue_templates_table')
            ->whereBetween('issue_template_created_at', [
                now()->copy()->startOfMonth(),
                now()->copy()->endOfMonth(),
            ])
            ->count();

        $previousMonthIssues = DB::table('issue_templates_table')
            ->whereBetween('issue_template_created_at', [
                now()->copy()->subMonthNoOverflow()->startOfMonth(),
                now()->copy()->subMonthNoOverflow()->endOfMonth(),
            ])
            ->count();

        if ($previousMonthIssues > 0) {
            $issuesMonthlyPercentage =
                (($currentMonthIssues - $previousMonthIssues) / $previousMonthIssues) * 100;
        } elseif ($currentMonthIssues > 0) {
            $issuesMonthlyPercentage = null;
        } else {
            $issuesMonthlyPercentage = 0;
        }

        $monthlyIssueRows = DB::table('issue_templates_table')
            ->selectRaw('
                YEAR(issue_template_created_at) AS issue_year,
                MONTH(issue_template_created_at) AS issue_month,
                COUNT(*) AS issue_count
            ')
            ->whereNotNull('issue_template_created_at')
            ->where(
                'issue_template_created_at',
                '>=',
                now()->copy()->subMonths(11)->startOfMonth()
            )
            ->groupByRaw('
                YEAR(issue_template_created_at),
                MONTH(issue_template_created_at)
            ')
            ->orderByRaw('
                YEAR(issue_template_created_at),
                MONTH(issue_template_created_at)
            ')
            ->get()
            ->keyBy(function ($row) {
                return $row->issue_year.'-'.str_pad((string) $row->issue_month, 2, '0', STR_PAD_LEFT);
            });

        $issuesMonthlyTrend = collect();

        for ($i = 11; $i >= 0; $i--) {
            $month = now()->copy()->subMonths($i)->startOfMonth();
            $key = $month->format('Y-m');

            $issuesMonthlyTrend->push([
                'month' => $month->format('M Y'),
                'count' => (int) ($monthlyIssueRows[$key]->issue_count ?? 0),
            ]);
        }

        $checkCounts = IssueChecks::countsByTemplate();
        $selfFixesTotal = IssueChecks::selfFixCount();
        $selfFixesThisMonth = IssueChecks::selfFixCount(now()->startOfMonth());

        return view(
            'admin.suggested-issues.index',
            compact(
                'checkCounts',
                'selfFixesTotal',
                'selfFixesThisMonth',
                'issues',
                'categories',
                'components',
                'totalIssues',
                'categoriesCovered',
                'categoriesCoveredPercentage',
                'categoryWideIssues',
                'categoryWidePercentage',
                'componentSpecificIssues',
                'componentSpecificPercentage',
                'issuesMonthlyPercentage',
                'issuesMonthlyTrend'
            )
        );
    }

    public function storeSuggestedIssue(Request $request)
    {
        $validated = $request->validate([
            'issue_template_category_id' => 'required|exists:equipment_categories_table,equipment_category_id',
            'issue_template_name' => 'required|string|max:255',
            'issue_template_component' => 'nullable|string|max:64',
            'issue_template_severity' => 'nullable|in:' . implode(',', ReportSeverity::levels()),
        ]);

        $payload = [
            'issue_template_category_id' => $validated['issue_template_category_id'],
            'issue_template_name' => trim($validated['issue_template_name']),
            'issue_template_created_at' => now(),
        ];

        if (Schema::hasColumn('issue_templates_table', 'issue_template_component')) {
            $payload['issue_template_component'] = ($validated['issue_template_component'] ?? null) ?: null;
        }

        if (ReportSeverity::hasTemplateColumn()) {
            $payload['issue_template_severity'] = ($validated['issue_template_severity'] ?? null) ?: null;
        }

        DB::table('issue_templates_table')->insert($payload);

        return back()->with('success', 'Suggested issue added.');
    }

    public function updateSuggestedIssue(Request $request, $id)
    {
        $validated = $request->validate([
            'issue_template_category_id' => 'required|exists:equipment_categories_table,equipment_category_id',
            'issue_template_name' => 'required|string|max:255',
            'issue_template_component' => 'nullable|string|max:64',
            'issue_template_severity' => 'nullable|in:' . implode(',', ReportSeverity::levels()),
        ]);

        $payload = [
            'issue_template_category_id' => $validated['issue_template_category_id'],
            'issue_template_name' => trim($validated['issue_template_name']),
        ];

        if (Schema::hasColumn('issue_templates_table', 'issue_template_component')) {
            $payload['issue_template_component'] = ($validated['issue_template_component'] ?? null) ?: null;
        }

        if (ReportSeverity::hasTemplateColumn()) {
            $payload['issue_template_severity'] = ($validated['issue_template_severity'] ?? null) ?: null;
        }

        DB::table('issue_templates_table')
            ->where('issue_template_id', $id)
            ->update($payload);

        return back()->with('success', 'Suggested issue updated.');
    }

    public function deleteSuggestedIssue($id)
    {
        if (IssueChecks::ready()) {
            DB::table(IssueChecks::TABLE)->where('issue_template_id', $id)->delete();
        }

        DB::table('issue_templates_table')
            ->where('issue_template_id', $id)
            ->delete();

        return back()->with('success', 'Suggested issue deleted.');
    }

    public function equipmentHistory(Request $request)
    {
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
            ->leftJoin('reports_table', function ($join) {
                $join->on('reports_table.report_equipment_id', '=', 'equipment_table.equipment_id');
            })
            ->select(
                'equipment_table.equipment_id',
                'equipment_table.equipment_name',
                'equipment_table.equipment_inventory_status',
                'equipment_table.equipment_condition_status',
                'equipment_table.equipment_asset_tag',
                'equipment_table.equipment_serial_number',
                'equipment_categories_table.equipment_category_name',
                'rooms_table.room_name',
                DB::raw('COUNT(DISTINCT reports_table.report_id) as report_count'),
                DB::raw('MAX(reports_table.report_submitted_at) as last_reported_at')
            )
            ->groupBy(
                'equipment_table.equipment_id',
                'equipment_table.equipment_name',
                'equipment_table.equipment_inventory_status',
                'equipment_table.equipment_condition_status',
                'equipment_table.equipment_asset_tag',
                'equipment_table.equipment_serial_number',
                'equipment_categories_table.equipment_category_name',
                'rooms_table.room_name'
            );

        if (Schema::hasTable('equipment_transfer_history_table')) {
            $query->addSelect(DB::raw(
                '(SELECT COUNT(*) FROM equipment_transfer_history_table
                  WHERE equipment_transfer_history_table.equipment_id = equipment_table.equipment_id) as transfer_count'
            ));
            $query->addSelect(DB::raw(
                '(SELECT MAX(created_at) FROM equipment_transfer_history_table
                  WHERE equipment_transfer_history_table.equipment_id = equipment_table.equipment_id) as last_transfer_at'
            ));
        } else {
            $query->addSelect(DB::raw('0 as transfer_count'));
            $query->addSelect(DB::raw('NULL as last_transfer_at'));
        }

        if (Schema::hasTable('equipment_maintenance_history_table')) {
            $query->addSelect(DB::raw(
                '(SELECT COUNT(*) FROM equipment_maintenance_history_table
                  WHERE equipment_maintenance_history_table.equipment_maintenance_equipment_id = equipment_table.equipment_id) as maintenance_count'
            ));
            $query->addSelect(DB::raw(
                '(SELECT MAX(COALESCE(equipment_maintenance_completed_at, equipment_maintenance_created_at))
                  FROM equipment_maintenance_history_table
                  WHERE equipment_maintenance_history_table.equipment_maintenance_equipment_id = equipment_table.equipment_id) as last_maintenance_at'
            ));
        } else {
            $query->addSelect(DB::raw('0 as maintenance_count'));
            $query->addSelect(DB::raw('NULL as last_maintenance_at'));
        }

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $search = '%'.$request->search.'%';
                $q->where('equipment_table.equipment_name', 'LIKE', $search)
                    ->orWhere('rooms_table.room_name', 'LIKE', $search)
                    ->orWhere('equipment_categories_table.equipment_category_name', 'LIKE', $search)
                    ->orWhere('equipment_table.equipment_asset_tag', 'LIKE', $search)
                    ->orWhere('equipment_table.equipment_serial_number', 'LIKE', $search);
            });
        }

        $selectedTypes = collect((array) $request->input('types', []))
            ->filter()
            ->values()
            ->all();

        $matchingIds = EquipmentTimeline::matchingEquipmentIds(
            $request->input('date_from'),
            $request->input('date_to'),
            $selectedTypes ?: null
        );

        if ($matchingIds !== null) {
            if ($matchingIds->isEmpty()) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('equipment_table.equipment_id', $matchingIds);
            }
        }

        $equipment = $query
            ->orderByDesc(DB::raw('COALESCE(MAX(reports_table.report_submitted_at), equipment_table.equipment_created_at)'))
            ->orderBy('equipment_table.equipment_name')
            ->paginate(8)
            ->withQueryString();

        $equipment->getCollection()->transform(function ($item) {
            $timestamps = collect([
                $item->last_reported_at,
                $item->last_transfer_at ?? null,
                $item->last_maintenance_at ?? null,
            ])->filter();

            $item->last_activity_at = $timestamps->max();
            $item->event_count = (int) $item->report_count
                + (int) ($item->transfer_count ?? 0)
                + (int) ($item->maintenance_count ?? 0);

            return $item;
        });

        $totalEquipment = DB::table('equipment_table')->count();

        $equipmentWithReports = (int) DB::table('reports_table')
            ->whereNotNull('report_equipment_id')
            ->selectRaw('COUNT(DISTINCT report_equipment_id) as aggregate')
            ->value('aggregate');

        $equipmentWithReportsPercentage = $totalEquipment > 0
            ? ($equipmentWithReports / $totalEquipment) * 100
            : 0;

        $totalReports = DB::table('reports_table')
            ->whereNotNull('report_equipment_id')
            ->count();

        $openReports = DB::table('reports_table')
            ->whereNotNull('report_equipment_id')
            ->whereIn('report_current_status', ['Pending', 'Processing'])
            ->count();

        $openReportsPercentage = $totalReports > 0
            ? ($openReports / $totalReports) * 100
            : 0;

        $currentMonthReports = DB::table('reports_table')
            ->whereNotNull('report_equipment_id')
            ->whereBetween('report_submitted_at', [
                now()->copy()->startOfMonth(),
                now()->copy()->endOfMonth(),
            ])
            ->count();

        $previousMonthReports = DB::table('reports_table')
            ->whereNotNull('report_equipment_id')
            ->whereBetween('report_submitted_at', [
                now()->copy()->subMonthNoOverflow()->startOfMonth(),
                now()->copy()->subMonthNoOverflow()->endOfMonth(),
            ])
            ->count();

        if ($previousMonthReports > 0) {
            $reportsMonthlyPercentage =
                (($currentMonthReports - $previousMonthReports) / $previousMonthReports) * 100;
        } elseif ($currentMonthReports > 0) {
            $reportsMonthlyPercentage = null;
        } else {
            $reportsMonthlyPercentage = 0;
        }

        $monthlyReportRows = DB::table('reports_table')
            ->selectRaw('
                YEAR(report_submitted_at) AS report_year,
                MONTH(report_submitted_at) AS report_month,
                COUNT(*) AS report_count
            ')
            ->whereNotNull('report_equipment_id')
            ->whereNotNull('report_submitted_at')
            ->where(
                'report_submitted_at',
                '>=',
                now()->copy()->subMonths(11)->startOfMonth()
            )
            ->groupByRaw('
                YEAR(report_submitted_at),
                MONTH(report_submitted_at)
            ')
            ->orderByRaw('
                YEAR(report_submitted_at),
                MONTH(report_submitted_at)
            ')
            ->get()
            ->keyBy(function ($row) {
                return $row->report_year.'-'.str_pad((string) $row->report_month, 2, '0', STR_PAD_LEFT);
            });

        $reportsMonthlyTrend = collect();

        for ($i = 11; $i >= 0; $i--) {
            $month = now()->copy()->subMonths($i)->startOfMonth();
            $key = $month->format('Y-m');

            $reportsMonthlyTrend->push([
                'month' => $month->format('M Y'),
                'count' => (int) ($monthlyReportRows[$key]->report_count ?? 0),
            ]);
        }

        $eventTypes = EquipmentTimeline::eventTypes();
        $historyUrl = $request->is('admin/*', 'school-admin/*')
            ? AdminPortal::route('equipment-history.index')
            : url('/maintenance/equipment/history');
        // School Administrators open equipment through their own monitor page.
        $profileUrlBase = AdminPortal::isSchoolAdmin() ? AdminPortal::url('operations/equipment') : null;

        return view(
            'maintenance-personnel.equipment.history',
            compact(
                'historyUrl',
                'profileUrlBase',
                'equipment',
                'totalEquipment',
                'equipmentWithReports',
                'equipmentWithReportsPercentage',
                'totalReports',
                'openReports',
                'openReportsPercentage',
                'reportsMonthlyPercentage',
                'reportsMonthlyTrend',
                'selectedTypes',
                'eventTypes'
            )
        );
    }

    public function equipmentTimeline(Request $request, $id)
    {
        // Browser navigations (address bar / soft-nav fallback) should not dump raw JSON.
        if (! $request->wantsJson()) {
            return redirect()->to(EquipmentViewReturn::viewUrl((int) $id));
        }

        $payload = EquipmentTimeline::forEquipment((int) $id, [
            'from' => $request->input('from', $request->input('date_from')),
            'to' => $request->input('to', $request->input('date_to')),
            'types' => $request->input('types'),
        ]);

        if (! $payload['equipment']) {
            return response()->json(['message' => 'Equipment not found.'], 404);
        }

        return response()->json($payload);
    }

    /*
    |--------------------------------------------------------------------------
    | VIEW EQUIPMENT
    |--------------------------------------------------------------------------
    */

    public function viewEquipment($id)
    {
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

            ->select(

                'equipment_table.*',

                'equipment_categories_table.equipment_category_name',

                'rooms_table.room_name',

                'rooms_table.room_type'

            )

            ->where(
                'equipment_table.equipment_id',
                $id
            )

            ->first();

        if (!$equipment) {

            return redirect()
                ->back()
                ->with(
                    'error',
                    'Equipment not found.'
                );

        }

        $equipment->equipment_department_name = ! empty($equipment->equipment_department_id)
            ? (Departments::find((int) $equipment->equipment_department_id)->department_name ?? null)
            : null;

        $equipmentBack = EquipmentViewReturn::resolve(request());
        $lifecycle = EquipmentTimeline::forEquipment((int) $id);
        $stockMovements = EquipmentStockLedger::history((int) $id);
        $lifecycleProfile = $lifecycle['equipment'] ?? null;
        $lifecycleEvents = collect($lifecycle['events'] ?? []);
        $lifecycleCounts = $lifecycle['counts'] ?? [];
        $conditionHistory = EquipmentConditionHistory::forEquipment((int) $id, 20);
        $repairCostTotal = 0.0;
        if (Schema::hasTable('equipment_maintenance_history_table')
            && Schema::hasColumn('equipment_maintenance_history_table', 'equipment_maintenance_repair_cost')) {
            $repairCostTotal = (float) DB::table('equipment_maintenance_history_table')
                ->where('equipment_maintenance_equipment_id', $id)
                ->sum('equipment_maintenance_repair_cost');
        }

        $propertyAssignment = PropertyAssignments::current((int) $id);
        $assignmentHistory = PropertyAssignments::history((int) $id);
        $assignmentBlocker = PropertyAssignments::blocker($equipment);
        $assignablePeople = $assignmentBlocker === null
            ? \App\Support\Custodians::assignable()
            : collect();

        $isAdminPortal = RoleAccess::hasRole(RoleAccess::ADMIN);
        $canMaintainRole = RoleAccess::hasRole(RoleAccess::MAINTENANCE);
        $isStorageItem = RoomCategories::isStorageType($equipment->room_type ?? null);
        $transferLockReason = TransferLocks::reason($equipment);
        $isDisposalStatus = in_array($equipment->equipment_inventory_status ?? '', [
            EquipmentInventoryStatuses::DISPOSED,
            EquipmentInventoryStatuses::PENDING_DISPOSAL,
        ], true);
        $canTransferItem = ($isAdminPortal || $canMaintainRole) && $transferLockReason === null && ! $isDisposalStatus;
        $hasPendingTransfer = ($isAdminPortal || $canMaintainRole)
            && isset(TransferRequests::pendingEquipmentIds()[(int) $equipment->equipment_id]);
        $transferNeedsApproval = $canTransferItem && TransferRequests::requiresApproval();
        $transferActionUrl = $isAdminPortal
            ? url('/admin/inventory/transfer')
            : url('/maintenance/equipment/transfer');
        $transferRequestsUrl = $isAdminPortal
            ? url('/admin/inventory/transfer-requests')
            : url('/maintenance/equipment/transfer-requests');

        $canViewMaintenanceSchedules = $isAdminPortal || $canMaintainRole;
        $maintenanceScheduleBaseUrl = $isAdminPortal
            ? url('/admin/schedules')
            : url('/maintenance/schedules');

        $maintenanceSchedules = collect();
        if (Schema::hasTable('maintenance_schedules_table')) {
            $todayDate = today()->toDateString();
            $maintenanceSchedules = DB::table('maintenance_schedules_table')
                ->where('maintenance_schedule_equipment_id', (int) $id)
                ->orderByRaw(
                    "CASE
                        WHEN maintenance_schedule_status = 'Overdue' THEN 0
                        WHEN maintenance_schedule_status = 'Active' AND maintenance_schedule_next_date IS NOT NULL AND DATE(maintenance_schedule_next_date) < ? THEN 0
                        WHEN maintenance_schedule_status = 'Active' THEN 1
                        ELSE 2
                    END ASC",
                    [$todayDate]
                )
                ->orderByRaw('CASE WHEN maintenance_schedule_next_date IS NULL THEN 1 ELSE 0 END ASC')
                ->orderBy('maintenance_schedule_next_date', 'asc')
                ->orderByDesc('maintenance_schedule_last_date')
                ->orderByDesc('maintenance_schedule_created_at')
                ->get()
                ->map(function ($row) use ($todayDate) {
                    $status = (string) ($row->maintenance_schedule_status ?? '');
                    $nextDate = $row->maintenance_schedule_next_date ?? null;
                    $isOverdue = $status === 'Overdue'
                        || ($status === 'Active' && filled($nextDate) && substr((string) $nextDate, 0, 10) < $todayDate);
                    $row->is_overdue = $isOverdue;
                    $row->display_status = $isOverdue ? 'Overdue' : ($status !== '' ? $status : 'Active');

                    return $row;
                });
        }

        $allActiveRooms = $canTransferItem
            ? DB::table('rooms_table')
                ->when(
                    Schema::hasColumn('rooms_table', 'room_is_archived'),
                    fn ($query) => $query->where('room_is_archived', false)
                )
                ->orderByRaw(
                    'CASE WHEN room_type = ? THEN 1 ELSE 0 END',
                    [RoomCategories::STORAGE_TYPE]
                )
                ->orderBy('room_name')
                ->get()
            : collect();

        $deployRooms = $allActiveRooms
            ->reject(fn ($room) => RoomCategories::isStorageType($room->room_type ?? null))
            ->values();

        $transferRoomOptions = $isStorageItem ? $deployRooms : $allActiveRooms;
        $transferPeople = $canTransferItem ? \App\Support\Custodians::assignable() : collect();
        $transferDepartments = $canTransferItem ? Departments::options() : collect();

        return view(
            'maintenance-personnel.equipment.view',
            compact(
                'equipment',
                'equipmentBack',
                'lifecycleProfile',
                'lifecycleEvents',
                'lifecycleCounts',
                'conditionHistory',
                'repairCostTotal',
                'propertyAssignment',
                'assignmentHistory',
                'assignmentBlocker',
                'assignablePeople',
                'stockMovements',
                'isStorageItem',
                'canTransferItem',
                'hasPendingTransfer',
                'transferNeedsApproval',
                'transferActionUrl',
                'transferRequestsUrl',
                'deployRooms',
                'transferRoomOptions',
                'transferPeople',
                'transferDepartments',
                'maintenanceSchedules',
                'canViewMaintenanceSchedules',
                'maintenanceScheduleBaseUrl'
            ) + ['reportSummary' => $lifecycle['report_summary'] ?? null]
        );
    }


    /*
    |--------------------------------------------------------------------------
    | CREATE EQUIPMENT
    |--------------------------------------------------------------------------
    */
    public function createEquipment()
    {
        $inventoryUrl = request()->is('admin/*')
            ? url('/admin/inventory')
            : url('/maintenance/equipment/inventory');

        $query = array_merge(request()->query(), ['add' => 1]);

        return redirect()->to($inventoryUrl . '?' . http_build_query($query));
    }


    /*
    |--------------------------------------------------------------------------
    | STORE EQUIPMENT
    |--------------------------------------------------------------------------
    */
    public function receivableStockLines()
    {
        $mapLine = static function ($line) {
            $ordered = $line->ordered_qty !== null ? (int) $line->ordered_qty : null;
            $received = (int) ($line->received_qty ?? $line->quantity ?? 0);
            $backorder = ($ordered !== null) ? max(0, $ordered - $received) : 0;

            return [
                'id' => $line->receiving_report_item_id,
                'receiving_report_item_id' => $line->receiving_report_item_id,
                'receiving_report_id' => $line->receiving_report_id,
                'rr_number' => $line->rr_number,
                'rr_delivery_status' => $line->rr_delivery_status ?? 'completed',
                'rr_delivery_label' => $line->rr_delivery_label ?? 'Completed',
                'rr_delivery_note' => $line->rr_delivery_note ?? '',
                'po_number' => $line->po_number,
                'atp_number' => $line->atp_number,
                'article' => $line->article,
                'brand' => $line->brand ?? null,
                'brand_presets' => $line->brand_presets ?? [],
                'serial_number' => $line->serial_number ?? null,
                'serial_numbers' => $line->serial_numbers ?? [],
                'quantity' => $line->quantity,
                'received_qty' => $received,
                'ordered_qty' => $ordered,
                'backorder_qty' => $backorder,
                'stocked_qty' => (int) ($line->stocked_qty ?? 0),
                'remaining_qty' => (int) ($line->remaining_qty ?? 0),
                'is_selectable' => (bool) ($line->is_selectable ?? false),
                'status_label' => $line->status_label ?? null,
                'unit' => $line->unit,
                'unit_cost' => $line->unit_cost,
                'amount' => $line->amount,
                'supplier_id' => $line->supplier_id,
                'supplier_name' => $line->supplier_name,
                'purchase_date' => $line->purchase_date,
                'rr_date' => $line->rr_date,
                'invoice_no' => $line->invoice_no,
                'dr_no' => $line->dr_no,
                'label' => $line->label,
                'is_replacement' => (bool) ($line->is_replacement ?? false),
                'is_back_order_replacement' => (bool) ($line->is_back_order_replacement ?? false),
                'replaces_label' => $line->replaces_label ?? null,
                'replaces_equipment_id' => $line->replaces_equipment_id ?? null,
                'replacement_request_id' => $line->replacement_request_id ?? null,
            ];
        };

        $guide = ReceivableStockLines::guideLines()->map($mapLine)->values();
        $pending = $guide->filter(fn ($line) => ! empty($line['is_selectable']))->values();
        $replacementCount = $pending->filter(fn ($line) => ! empty($line['is_replacement']))->count();

        return response()->json([
            'ok' => true,
            'lines' => $pending,
            'guide' => $guide,
            'count' => $pending->count(),
            'guide_count' => $guide->count(),
            'replacement_count' => $replacementCount,
        ]);
    }

    public function stockPendingReceivables(Request $request)
    {
        $message = 'Bulk “Add all pending” is disabled. Use Add to inventory for equipment (Individual units), or Replacement arrived → Stock & Link for replacement deliveries.';
        if ($request->expectsJson()) {
            return response()->json(['ok' => false, 'message' => $message], 410);
        }

        return redirect('/admin/inventory')
            ->with('error', $message);
    }

    public function equipmentOpenBalance()
    {
        $summary = EquipmentOpenBalance::summary(100);

        return response()->json([
            'ok' => true,
            'lines' => $summary['lines'],
            'totals' => $summary['totals'],
        ]);
    }

    public function equipmentAuditPack($id)
    {
        return EquipmentAuditPack::download((int) $id);
    }

    public function storeEquipment(Request $request)
    {
        // =====================================================
        // VALIDATE EQUIPMENT
        // =====================================================

        $validated = $request->validate([

            'equipment_name' => 'required|string|'.\App\Support\InputLimits::name(),

            'equipment_category_id' => 'required',

            'equipment_room_id' => 'required',

            'equipment_quantity' => 'required|integer|min:1|max:'.min(200, \App\Support\InputLimits::QTY),

            'equipment_tracking_mode' => 'nullable|in:Bulk,Individual',

            'equipment_condition_status' => 'nullable|'.\App\Support\EquipmentConditions::assignableRule(),

            'equipment_inventory_status' => 'nullable|'.\App\Support\EquipmentInventoryStatuses::assignableRule(),

            'equipment_asset_tag' => [
                \Illuminate\Validation\Rule::requiredIf(fn () => blank($request->input('items'))),
                'nullable',
                'string',
                'max:'.\App\Support\InputLimits::ASSET_TAG,
            ],

            'equipment_brand_name' => [
                \Illuminate\Validation\Rule::requiredIf(fn () => blank($request->input('items'))),
                'nullable',
                'string',
                \App\Support\InputLimits::name(),
            ],

            'equipment_model' => [
                'nullable',
                'string',
                \App\Support\InputLimits::name(),
            ],

            'equipment_serial_number' => [
                \Illuminate\Validation\Rule::requiredIf(fn () => \App\Support\EquipmentQrCodes::requiresSerialNumberForCategoryId((int) $request->input('equipment_category_id')) && blank($request->input('items'))),
                'nullable',
                'string',
                'max:'.\App\Support\InputLimits::SERIAL,
            ],

            'equipment_purchase_date' => 'nullable|date|before_or_equal:today',

            'equipment_acquired_date' => array_values(array_filter([
                'nullable',
                'date',
                'before_or_equal:today',
                $request->filled('equipment_purchase_date') ? 'after_or_equal:equipment_purchase_date' : null,
            ])),

            'equipment_purchase_cost' => [
                \Illuminate\Validation\Rule::requiredIf(fn () => blank($request->input('items'))),
                'nullable',
                'numeric',
                'min:0',
                'max:'.\App\Support\InputLimits::COST,
            ],

            'equipment_warranty_expiration' => [
                'nullable',
                'date',
            ],

            'equipment_useful_life_years' => [
                \Illuminate\Validation\Rule::requiredIf(fn () => blank($request->input('items'))),
                'nullable',
                'integer',
                'min:1',
                'max:'.\App\Support\EquipmentLifecycle::MAX_USEFUL_LIFE_YEARS,
            ],

            'receiving_report_item_id' => 'nullable|integer|min:1',

            'intake_basis' => 'nullable|in:receiving,non_procurement',

            'intake_reason' => 'nullable|string|'.\App\Support\InputLimits::notes(),

            'items' => 'nullable|array|max:200',

            'items.*.equipment_asset_tag' => 'required|string|max:'.\App\Support\InputLimits::ASSET_TAG,

            'items.*.equipment_serial_number' => [
                \Illuminate\Validation\Rule::requiredIf(fn () => \App\Support\EquipmentQrCodes::requiresSerialNumberForCategoryId((int) $request->input('equipment_category_id'))),
                'nullable',
                'string',
                'max:'.\App\Support\InputLimits::SERIAL,
            ],

            'items.*.equipment_brand_name' => 'required|string|'.\App\Support\InputLimits::name(),

            'items.*.equipment_model' => 'nullable|string|'.\App\Support\InputLimits::name(),

            'items.*.equipment_condition_status' => 'nullable|'.\App\Support\EquipmentConditions::assignableRule(),

            'items.*.equipment_purchase_date' => 'nullable|date|before_or_equal:today',

            'items.*.equipment_purchase_cost' => 'required|numeric|min:0|max:'.\App\Support\InputLimits::COST,

            'items.*.equipment_useful_life_years' => 'required|integer|min:1|max:'.\App\Support\EquipmentLifecycle::MAX_USEFUL_LIFE_YEARS,

            'items.*.equipment_warranty_expiration' => 'nullable|date',

            'equipment_image' => 'nullable|image|mimes:jpeg,jpg,png,webp,gif|max:5120',

            'items.*.equipment_image' => 'nullable|image|mimes:jpeg,jpg,png,webp,gif|max:5120',

            'deploy_room_id' => 'nullable|integer|min:1',
            'items.*.deploy_room_id' => 'nullable|integer|min:0',
            'items.*.custodian_id' => 'nullable|integer|min:0',
            'items.*.replaces_equipment_id' => 'nullable|integer|min:0',

            'custodian_id' => 'nullable|integer|min:1',

            'replaces_equipment_id' => 'nullable|integer|min:1',

        ] + EquipmentAcquisition::validationRules());

        $trackingMode = EquipmentTrackingModes::INDIVIDUAL;
        $items = array_values($validated['items'] ?? []);
        $quantity = (int) $validated['equipment_quantity'];
        $intakeBasis = $validated['intake_basis'] ?? null;
        $rrItemId = (int) ($validated['receiving_report_item_id'] ?? 0);
        $rrLine = null;
        $supplierId = null;

        $categoryIdForTracking = (int) ($validated['equipment_category_id'] ?? 0);
        $categoryNameForTag = DB::table('equipment_categories_table')
            ->where('equipment_category_id', $categoryIdForTracking)
            ->value('equipment_category_name');

        // Inventory stocking should come from a completed RR line (what was delivered).
        // Non-procurement intake remains available with a required reason (donation/legacy).
        $isInventoryRedirect = str_contains((string) $request->headers->get('referer', ''), '/admin/inventory')
            || str_contains((string) $request->headers->get('referer', ''), '/admin/equipment/all')
            || $request->boolean('require_receiving_basis');

        if ($isInventoryRedirect || $intakeBasis === 'receiving' || $rrItemId > 0) {
            if ($intakeBasis === 'non_procurement') {
                $reason = trim((string) ($validated['intake_reason'] ?? ''));
                if ($reason === '') {
                    return back()
                        ->withErrors(['intake_reason' => 'Enter a reason for non-procurement intake (donation, legacy, found, etc.).'])
                        ->withInput();
                }
                if (EquipmentAcquisition::ready() && blank($validated['equipment_acquisition_source'] ?? null)) {
                    return back()
                        ->withErrors(['equipment_acquisition_source' => 'Select how this equipment was acquired.'])
                        ->withInput();
                }
            } else {
                if ($rrItemId < 1) {
                    return back()
                        ->withErrors(['receiving_report_item_id' => 'Select a received RR line as the basis for this equipment.'])
                        ->withInput();
                }

                $rrLine = ReceivableStockLines::findPendingItem($rrItemId);
                if (! $rrLine) {
                    return back()
                        ->withErrors(['receiving_report_item_id' => 'That RR line is unavailable or already in inventory.'])
                        ->withInput();
                }

                $rrAvailableQty = max(1, (int) ($rrLine->remaining_qty ?? $rrLine->quantity ?? 1));
                if ($quantity !== $rrAvailableQty) {
                    return back()
                        ->withErrors([
                            'equipment_quantity' => 'Quantity must match the remaining available quantity ('.$rrAvailableQty.') on '.$rrLine->rr_number.'.',
                        ])
                        ->withInput();
                }
                $quantity = $rrAvailableQty;
                $validated['equipment_quantity'] = $rrAvailableQty;

                $validated['equipment_condition_status'] = 'Good';
                foreach ($items as $index => $item) {
                    $items[$index]['equipment_condition_status'] = 'Good';
                }

                $supplierId = $rrLine->supplier_id ? (int) $rrLine->supplier_id : null;
                if (empty($validated['equipment_purchase_date']) && ! empty($rrLine->purchase_date)) {
                    $validated['equipment_purchase_date'] = $rrLine->purchase_date;
                }
                if (
                    (! array_key_exists('equipment_purchase_cost', $validated) || $validated['equipment_purchase_cost'] === null)
                    && $rrLine->unit_cost !== null
                ) {
                    $validated['equipment_purchase_cost'] = $rrLine->unit_cost;
                }
            }
        }

        $roomId = (int) ($validated['equipment_room_id'] ?? 0);
        $room = $roomId > 0
            ? DB::table('rooms_table')
                ->where('room_id', $roomId)
                ->when(
                    Schema::hasColumn('rooms_table', 'room_is_archived'),
                    fn ($query) => $query->where('room_is_archived', false)
                )
                ->first()
            : null;

        if (! $room) {
            $fallbackStorageRoomId = DB::table('rooms_table')
                ->where('room_type', RoomCategories::STORAGE_TYPE)
                ->when(
                    Schema::hasColumn('rooms_table', 'room_is_archived'),
                    fn ($query) => $query->where('room_is_archived', false)
                )
                ->orderBy('room_name')
                ->value('room_id');

            if ($fallbackStorageRoomId) {
                $validated['equipment_room_id'] = (int) $fallbackStorageRoomId;
                $roomId = (int) $fallbackStorageRoomId;
            } else {
                return back()
                    ->withErrors([
                        'equipment_room_id' => 'Select a room, or create a storage room first.',
                    ])
                    ->withInput();
            }
        } elseif (! RoomCategories::isStorageType($room->room_type ?? null)) {
            // Inventory stocking must land in a storage room.
            $fallbackStorageRoomId = DB::table('rooms_table')
                ->where('room_type', RoomCategories::STORAGE_TYPE)
                ->when(
                    Schema::hasColumn('rooms_table', 'room_is_archived'),
                    fn ($query) => $query->where('room_is_archived', false)
                )
                ->orderBy('room_name')
                ->value('room_id');

            if ($fallbackStorageRoomId) {
                $validated['equipment_room_id'] = (int) $fallbackStorageRoomId;
            } else {
                return back()
                    ->withErrors([
                        'equipment_room_id' => 'New equipment goes into a storage room first. Create one, or use Transfers to deploy it later.',
                    ])
                    ->withInput();
            }
        }

        // Purchased date/cost come from purchaser/receiving when possible.
        // Manual inventory adds only stamp when the asset entered campus stock.
        $acquiredDate = $validated['equipment_acquired_date'] ?? now()->toDateString();
        $purchaseDate = $validated['equipment_purchase_date'] ?? null;
        $purchaseCost = $validated['equipment_purchase_cost'] ?? null;
        $usefulLifeYears = array_key_exists('equipment_useful_life_years', $validated)
            && $validated['equipment_useful_life_years'] !== null
            && $validated['equipment_useful_life_years'] !== ''
                ? (int) $validated['equipment_useful_life_years']
                : null;

        if ($trackingMode === 'Individual' && count($items) > 0 && count($items) !== $quantity) {
            return back()
                ->withErrors(['items' => 'Item count must match the quantity.'])
                ->withInput();
        }

        // Bulk stock keeps unique name-per-room; Individual units may share a display name.
        if ($trackingMode === 'Bulk') {
            $duplicateName = DB::table('equipment_table')
                ->where('equipment_room_id', $validated['equipment_room_id'])
                ->whereRaw('LOWER(equipment_name) = ?', [mb_strtolower(trim((string) $request->equipment_name))])
                ->whereNotIn('equipment_inventory_status', ['Disposed'])
                ->exists();

            if ($duplicateName) {
                return back()
                    ->withErrors(['equipment_name' => 'That equipment name already exists in this room.'])
                    ->withInput();
            }
        }

        $identifierError = $this->validateEquipmentIdentifierUniqueness(
            $items,
            $validated,
            $trackingMode
        );

        if ($identifierError !== null) {
            return back()
                ->withErrors($identifierError)
                ->withInput();
        }

        $acquisitionColumns = [];
        if (EquipmentAcquisition::ready()) {
            $acquisitionColumns = $rrLine
                ? ['equipment_acquisition_source' => EquipmentAcquisition::PROCUREMENT]
                : EquipmentAcquisition::manualColumns($validated, $validated['intake_reason'] ?? null);
        }

        $deployRoom = null;
        $deployRoomId = (int) ($validated['deploy_room_id'] ?? 0);
        if ($deployRoomId > 0) {
            $deployRoom = DB::table('rooms_table')
                ->where('room_id', $deployRoomId)
                ->when(
                    Schema::hasColumn('rooms_table', 'room_is_archived'),
                    fn ($query) => $query->where('room_is_archived', false)
                )
                ->first();
            if (! $deployRoom || RoomCategories::isStorageType($deployRoom->room_type ?? null)) {
                return back()
                    ->withErrors(['deploy_room_id' => 'Choose a classroom, lab, or office to deploy to.'])
                    ->withInput();
            }
        }

        $itemRooms = collect();
        if ($trackingMode === 'Individual' && count($items) > 0) {
            $itemRooms = \App\Support\RrLineIntake::deployRooms(array_column($items, 'deploy_room_id'));
        }

        $custodianId = (int) ($validated['custodian_id'] ?? 0);
        if ($custodianId > 0) {
            if (! $deployRoom) {
                return back()
                    ->withErrors(['custodian_id' => 'Deploy the equipment to a room before assigning it to a person.'])
                    ->withInput();
            }
            if ($trackingMode !== 'Individual') {
                return back()
                    ->withErrors(['custodian_id' => 'Only individually tracked equipment can be assigned to a person.'])
                    ->withInput();
            }
        }

        $createdIds = [];
        $createdRooms = [];
        $createdCustodians = [];
        $createdReplaces = [];
        $deployedRoomNames = [];

        // Shared photo applies to Bulk / single Individual units only.
        // Multi Individual units use optional per-row images on step 2.
        $useSharedImage = !($trackingMode === 'Individual' && $quantity > 1);
        $imagePath = $useSharedImage
            ? $this->storeOptionalEquipmentImage($request)
            : null;

        // =====================================================
        // START TRANSACTION
        // =====================================================

        try {
        DB::transaction(function () use (
            $request,
            $validated,
            $trackingMode,
            $categoryNameForTag,
            $items,
            $quantity,
            $imagePath,
            $useSharedImage,
            $acquiredDate,
            $purchaseDate,
            $purchaseCost,
            $usefulLifeYears,
            $rrLine,
            $supplierId,
            $acquisitionColumns,
            $deployRoom,
            $itemRooms,
            $custodianId,
            &$createdIds,
            &$createdRooms,
            &$createdCustodians,
            &$createdReplaces,
            &$deployedRoomNames
        ) {
            if ($rrLine && Schema::hasTable('receiving_report_items_table')) {
                $lockedRrItem = DB::table('receiving_report_items_table')
                    ->where('receiving_report_item_id', (int) $rrLine->receiving_report_item_id)
                    ->lockForUpdate()
                    ->first();
                $stillPending = $lockedRrItem
                    ? ReceivableStockLines::findPendingItem((int) $rrLine->receiving_report_item_id)
                    : null;
                if (! $stillPending) {
                    throw new \RuntimeException('That RR line has already been added to inventory.');
                }
            }

            $hasSupplierColumn = Schema::hasColumn('equipment_table', 'equipment_supplier_id');
            $hasStockedBy = Schema::hasColumn('equipment_table', 'equipment_stocked_by');
            $hasRrItemFk = Schema::hasColumn('equipment_table', 'equipment_receiving_report_item_id');
            $hasLotCode = Schema::hasColumn('equipment_table', 'equipment_stock_lot_code');
            $stockedBy = Auth::id();
            $lotCode = $rrLine
                ? ('RR'.$rrLine->receiving_report_id.'-L'.$rrLine->receiving_report_item_id)
                : null;

            $applyLifecycleMeta = function (array $payload) use (
                $hasSupplierColumn,
                $supplierId,
                $hasStockedBy,
                $stockedBy,
                $hasRrItemFk,
                $rrLine,
                $hasLotCode,
                $lotCode,
                $acquisitionColumns,
                $request
            ): array {
                $payload = array_merge($payload, $acquisitionColumns);
                if ($hasSupplierColumn && $supplierId) {
                    $payload['equipment_supplier_id'] = $supplierId;
                }
                if ($hasStockedBy && $stockedBy) {
                    $payload['equipment_stocked_by'] = $stockedBy;
                }
                if ($hasRrItemFk && $rrLine) {
                    $payload['equipment_receiving_report_item_id'] = (int) $rrLine->receiving_report_item_id;
                }
                if ($hasLotCode && $lotCode) {
                    $payload['equipment_stock_lot_code'] = $lotCode;
                }
                if (Schema::hasColumn('equipment_table', 'equipment_is_borrowable')) {
                    $payload['equipment_is_borrowable'] = $request->has('equipment_is_borrowable')
                        ? $request->boolean('equipment_is_borrowable')
                        : true;
                }

                return $payload;
            };

            if ($trackingMode === 'Bulk') {
                $payload = $applyLifecycleMeta([
                    'equipment_category_id' => $validated['equipment_category_id'],
                    'equipment_room_id' => $validated['equipment_room_id'],
                    'equipment_asset_tag' => $validated['equipment_asset_tag'] ?? null,
                    'equipment_name' => $validated['equipment_name'],
                    'equipment_brand_name' => $validated['equipment_brand_name'] ?? null,
                    'equipment_model' => $validated['equipment_model'] ?? null,
                    'equipment_serial_number' => $validated['equipment_serial_number'] ?? null,
                    'equipment_quantity' => $quantity,
                    'equipment_tracking_mode' => 'Bulk',
                    'equipment_condition_status' => $validated['equipment_condition_status'] ?? 'Good',
                    'equipment_inventory_status' => $validated['equipment_inventory_status'] ?? 'Active',
                    'equipment_purchase_date' => $purchaseDate,
                    'equipment_acquired_date' => $acquiredDate,
                    'equipment_purchase_cost' => $purchaseCost,
                    'equipment_warranty_expiration' => $validated['equipment_warranty_expiration'] ?? null,
                    'equipment_useful_life_years' => $usefulLifeYears,
                    'equipment_image' => $imagePath,
                    'equipment_placement_zone' => 'Holding',
                    'equipment_current_location' => 'Holding',
                    'equipment_position_x' => 50,
                    'equipment_position_y' => 90,
                    'equipment_created_at' => now(),
                ]);

                $equipmentId = DB::table('equipment_table')->insertGetId($payload);

                EquipmentQrCodes::assignIfEligible((int) $equipmentId);
                EquipmentStockLedger::recordReceipt(
                    (int) $equipmentId,
                    $quantity,
                    (int) ($validated['equipment_room_id'] ?? 0) ?: null,
                    $rrLine ? (int) $rrLine->receiving_report_item_id : null
                );
                $createdIds[] = (int) $equipmentId;
            } else {
                $rows = count($items) > 0
                    ? $items
                    : array_fill(0, $quantity, []);

                foreach ($rows as $index => $item) {
                    $rowImagePath = $useSharedImage
                        ? $imagePath
                        : $this->storeUploadedEquipmentImage(
                            $request->file("items.{$index}.equipment_image")
                        );

                    $unitAssetTag = trim((string) (
                        $item['equipment_asset_tag']
                        ?? (($quantity === 1) ? ($validated['equipment_asset_tag'] ?? '') : '')
                    ));
                    if ($unitAssetTag === '') {
                        $unitAssetTag = \App\Support\EquipmentIdentity::nextAssetTag(
                            (string) $validated['equipment_name'],
                            $categoryNameForTag ? (string) $categoryNameForTag : null
                        );
                    }

                    $payload = $applyLifecycleMeta([
                        'equipment_category_id' => $validated['equipment_category_id'],
                        'equipment_room_id' => $validated['equipment_room_id'],
                        'equipment_asset_tag' => $unitAssetTag,
                        'equipment_name' => $validated['equipment_name'],
                        'equipment_brand_name' => $item['equipment_brand_name']
                            ?? ($validated['equipment_brand_name'] ?? null),
                        'equipment_model' => $item['equipment_model']
                            ?? ($validated['equipment_model'] ?? null),
                        'equipment_serial_number' => $item['equipment_serial_number']
                            ?? (($quantity === 1) ? ($validated['equipment_serial_number'] ?? null) : null),
                        'equipment_quantity' => 1,
                        'equipment_tracking_mode' => 'Individual',
                        'equipment_condition_status' => $item['equipment_condition_status']
                            ?? ($validated['equipment_condition_status'] ?? 'Good'),
                        'equipment_inventory_status' => $validated['equipment_inventory_status'] ?? 'Active',
                        'equipment_purchase_date' => filled($item['equipment_purchase_date'] ?? null)
                            ? $item['equipment_purchase_date']
                            : $purchaseDate,
                        'equipment_acquired_date' => $acquiredDate,
                        'equipment_purchase_cost' => filled($item['equipment_purchase_cost'] ?? null)
                            ? $item['equipment_purchase_cost']
                            : $purchaseCost,
                        'equipment_warranty_expiration' => $item['equipment_warranty_expiration']
                            ?? ($validated['equipment_warranty_expiration'] ?? null),
                        'equipment_useful_life_years' => filled($item['equipment_useful_life_years'] ?? null)
                            ? (int) $item['equipment_useful_life_years']
                            : $usefulLifeYears,
                        'equipment_image' => $rowImagePath,
                        'equipment_placement_zone' => 'Holding',
                        'equipment_current_location' => 'Holding',
                        'equipment_position_x' => 50,
                        'equipment_position_y' => 90,
                        'equipment_created_at' => now(),
                    ]);

                    $equipmentId = DB::table('equipment_table')->insertGetId($payload);

                    EquipmentQrCodes::assignIfEligible((int) $equipmentId);
                    EquipmentStockLedger::recordReceipt(
                        (int) $equipmentId,
                        1,
                        (int) ($validated['equipment_room_id'] ?? 0) ?: null,
                        $rrLine ? (int) $rrLine->receiving_report_item_id : null
                    );
                    $createdIds[] = (int) $equipmentId;
                    $createdRooms[(int) $equipmentId] = $itemRooms->get((int) ($item['deploy_room_id'] ?? 0)) ?? $deployRoom;
                    $createdCustodians[(int) $equipmentId] = (int) ($item['custodian_id'] ?? 0);
                    $createdReplaces[(int) $equipmentId] = (int) ($item['replaces_equipment_id'] ?? 0);
                }
            }

            if (
                $rrLine
                && ! empty($createdIds)
                && Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_equipment_id')
            ) {
                DB::table('receiving_report_items_table')
                    ->where('receiving_report_item_id', $rrLine->receiving_report_item_id)
                    ->where(function ($q) {
                        $q->whereNull('receiving_report_item_equipment_id')
                            ->orWhere('receiving_report_item_equipment_id', 0);
                    })
                    ->update([
                        'receiving_report_item_equipment_id' => (int) $createdIds[0],
                    ]);
            }

            $replacesId = (int) $request->input('replaces_equipment_id', 0);
            if ($replacesId < 1 && $rrLine) {
                $replacesId = $this->resolveReplacedEquipmentIdFromRr((int) $rrLine->receiving_report_id);
            }
            if (! empty($createdIds) && Schema::hasColumn('equipment_table', 'equipment_replaces_id')) {
                $linkedOldIds = [];
                foreach ($createdIds as $newId) {
                    $targetReplace = ($createdReplaces[$newId] ?? 0) > 0 ? (int) $createdReplaces[$newId] : $replacesId;
                    if ($targetReplace > 0) {
                        DB::table('equipment_table')
                            ->where('equipment_id', $newId)
                            ->update(['equipment_replaces_id' => $targetReplace]);
                        if (! isset($linkedOldIds[$targetReplace])) {
                            $linkedOldIds[$targetReplace] = $newId;
                        }
                    }
                }
                if (Schema::hasColumn('equipment_table', 'equipment_replaced_by_id')) {
                    foreach ($linkedOldIds as $oldId => $firstNewId) {
                        DB::table('equipment_table')
                            ->where('equipment_id', $oldId)
                            ->update(['equipment_replaced_by_id' => $firstNewId]);
                    }
                }
            }

            if (! empty($createdIds)) {
                $storageRoomId = (int) $validated['equipment_room_id'];
                $hasTransferHistory = Schema::hasTable('equipment_transfer_history_table');
                foreach ($createdIds as $newId) {
                    $toRoom = $createdRooms[$newId] ?? $deployRoom;
                    if (! $toRoom) {
                        continue;
                    }
                    if ($hasTransferHistory) {
                        DB::table('equipment_transfer_history_table')->insert([
                            'equipment_id' => $newId,
                            'from_room_id' => $storageRoomId ?: null,
                            'to_room_id' => (int) $toRoom->room_id,
                            'transferred_by' => Auth::id(),
                            'remarks' => 'Deployed on intake',
                            'created_at' => now(),
                        ]);
                    }
                    DB::table('equipment_table')
                        ->where('equipment_id', $newId)
                        ->update(['equipment_room_id' => (int) $toRoom->room_id]);
                    $deployedRoomNames[] = (string) $toRoom->room_name;
                }
            }

            if (! empty($createdIds)) {
                $byCustodian = [];
                foreach ($createdIds as $newId) {
                    $toRoom = $createdRooms[$newId] ?? $deployRoom;
                    $unitCustodian = ($createdCustodians[$newId] ?? 0) > 0
                        ? (int) $createdCustodians[$newId]
                        : $custodianId;
                    if ($unitCustodian > 0 && $toRoom) {
                        $byCustodian[$unitCustodian][] = $newId;
                    }
                }
                foreach ($byCustodian as $cId => $idsForCustodian) {
                    PropertyAssignments::issueMany($idsForCustodian, (int) $cId, [
                        'notes' => 'Issued on intake',
                    ]);
                }
            }

            $count = count($createdIds);
            $lastId = (int) end($createdIds);

            $basisNote = '';
            if ($rrLine) {
                $basisNote = ' Basis: '.$rrLine->rr_number
                    .($rrLine->po_number ? ' / PO '.$rrLine->po_number : '')
                    .($rrLine->supplier_name ? ' / '.$rrLine->supplier_name : '')
                    .'.';
            } elseif (filled($acquisitionColumns['equipment_acquisition_source'] ?? null)) {
                $basisNote = ' Source: '.EquipmentAcquisition::sourceLabel($acquisitionColumns['equipment_acquisition_source']).'.';
            }
            $basisNote .= \App\Support\RrLineIntake::deployNote($deployedRoomNames);

            $this->logActivity(
                'Added equipment',
                'Equipment',
                'equipment_table',
                $lastId,
                ($count > 1
                    ? 'Added '.$count.' × '.$validated['equipment_name'].' to the equipment inventory.'
                    : 'Added '.$validated['equipment_name'].' to the equipment inventory.')
                .$basisNote
            );

        });
        } catch (\RuntimeException $e) {
            return back()
                ->withErrors(['custodian_id' => $e->getMessage()])
                ->withInput();
        }

        // =====================================================
        // SUCCESS
        // =====================================================

        $count = count($createdIds);
        $message = $count > 1
            ? "{$count} equipment records added successfully."
            : 'Equipment added successfully.';
        $message .= \App\Support\RrLineIntake::deployNote($deployedRoomNames);
        if ($custodianId > 0) {
            $message .= ' Issued to the accountable person.';
        }

        return redirect(
            $this->equipmentIntakeRedirectUrl($request)
        )->with('success', $message);
    }

    private function equipmentIntakeRedirectUrl(Request $request): string
    {
        $refererPath = (string) parse_url((string) $request->headers->get('referer', ''), PHP_URL_PATH);
        if (rtrim($refererPath, '/') === '/admin/inventory') {
            return url('/admin/inventory');
        }

        return url('/admin/equipment/all');
    }

    public function storeEquipmentBatch(Request $request)
    {
        $data = EquipmentBatchIntake::validate($request->all());
        $result = EquipmentBatchIntake::store($data, fn ($file) => $this->storeUploadedEquipmentImage($file));

        $roomSummary = collect($result['rooms'])
            ->map(fn ($qty, $room) => $room.' ('.$qty.')')
            ->implode(', ');

        $this->logActivity(
            'Added equipment',
            'Equipment',
            'equipment_table',
            $result['last_id'],
            'Batch intake: '.$result['created'].' record(s) from '.$result['lines'].' item line(s). '
                .($roomSummary !== '' ? 'Placed in '.$roomSummary.'.' : '')
        );

        $message = $result['created'].' equipment record'.($result['created'] === 1 ? '' : 's')
            .' added from '.$result['lines'].' item'.($result['lines'] === 1 ? '' : 's').'.';
        if ($result['assigned'] > 0) {
            $message .= ' '.$result['assigned'].' issued under '.implode(', ', $result['documents']).'.';
        }

        session()->flash('success', $message);

        return response()->json([
            'success' => true,
            'message' => $message,
            'redirect' => $this->equipmentIntakeRedirectUrl($request),
            'result' => $result,
        ]);
    }

    public function quickAddSupplier(Request $request)
    {
        $request->validate(['name' => 'required|string|max:255'], [], ['name' => 'supplier name']);
        $supplier = \App\Support\EquipmentAcquisition::quickAddSupplier((string) $request->input('name'));

        if (! $supplier->existing) {
            $this->logActivity(
                'Added supplier',
                'Supplier',
                'suppliers_table',
                $supplier->supplier_id,
                'Added supplier '.$supplier->supplier_name.' from equipment intake.'
            );
        }

        return response()->json([
            'id' => (string) $supplier->supplier_id,
            'name' => $supplier->supplier_name,
            'existing' => $supplier->existing,
        ]);
    }

    public function quickAddBrand(Request $request)
    {
        $request->validate(
            ['name' => ['required', 'string', 'max:'.\App\Support\EquipmentBrands::maxLength()]],
            [],
            ['name' => 'brand name']
        );

        $brand = \App\Support\EquipmentBrands::quickAdd((string) $request->input('name'));

        if (! $brand->existing) {
            $this->logActivity(
                'Added brand',
                'Brand',
                'brands_table',
                null,
                'Added brand '.$brand->name.' from equipment intake.'
            );
        }

        return response()->json([
            'id' => $brand->id,
            'name' => $brand->name,
            'existing' => $brand->existing,
        ]);
    }

    public function quickAddModel(Request $request)
    {
        $request->validate(
            ['name' => ['required', 'string', 'max:'.\App\Support\EquipmentModels::maxLength()]],
            [],
            ['name' => 'model']
        );

        $model = \App\Support\EquipmentModels::quickAdd((string) $request->input('name'));

        if (! $model->existing) {
            $this->logActivity(
                'Added model',
                'Model',
                'equipment_models_table',
                null,
                'Added model '.$model->name.' from equipment intake.'
            );
        }

        return response()->json([
            'id' => $model->id,
            'name' => $model->name,
            'existing' => $model->existing,
        ]);
    }

    public function storeEquipmentFromRrLines(Request $request)
    {
        $data = \App\Support\RrLineIntake::validate($request->all());
        $result = \App\Support\RrLineIntake::store($data, fn ($file) => $this->storeUploadedEquipmentImage($file));

        $message = $result['created'].' equipment record'.($result['created'] === 1 ? '' : 's')
            .' added to inventory from '.$result['lines'].' RR line'.($result['lines'] === 1 ? '' : 's').'.'
            .\App\Support\RrLineIntake::deployNote($result['deploy_rooms']);
        if ($result['assigned'] > 0) {
            $message .= ' '.$result['assigned'].' issued under '.implode(', ', $result['documents']).'.';
        }

        $this->logActivity('Added equipment', 'Equipment', 'equipment_table', $result['last_id'], $message);

        session()->flash('success', $message);

        return response()->json([
            'success' => true,
            'message' => $message,
            'redirect' => $this->equipmentIntakeRedirectUrl($request),
        ]);
    }

    /**
     * @return array<string, string>|null
     */
    private function validateEquipmentIdentifierUniqueness(
        array $items,
        array $validated,
        string $trackingMode
    ): ?array {
        $candidates = count($items) > 0
            ? $items
            : [[
                'equipment_asset_tag' => $validated['equipment_asset_tag'] ?? null,
                'equipment_serial_number' => $validated['equipment_serial_number'] ?? null,
            ]];

        $assetTags = [];
        $serials = [];

        foreach ($candidates as $index => $item) {
            $tag = trim((string) ($item['equipment_asset_tag'] ?? ''));
            $serial = trim((string) ($item['equipment_serial_number'] ?? ''));

            if ($tag !== '') {
                $key = mb_strtolower($tag);
                if (isset($assetTags[$key])) {
                    return ['items' => 'Duplicate asset tag in this batch.'];
                }
                $assetTags[$key] = true;

                if (
                    DB::table('equipment_table')
                        ->whereRaw('LOWER(equipment_asset_tag) = ?', [$key])
                        ->whereNotIn('equipment_inventory_status', ['Disposed'])
                        ->exists()
                    || \App\Support\EquipmentIdentity::tagIsReserved($tag)
                ) {
                    return ["items.{$index}.equipment_asset_tag" => "Asset tag \"{$tag}\" is already in use."];
                }
            }

            if ($serial !== '') {
                $key = mb_strtolower($serial);
                if (isset($serials[$key])) {
                    return ['items' => 'Duplicate serial number in this batch.'];
                }
                $serials[$key] = true;

                if (
                    DB::table('equipment_table')
                        ->whereRaw('LOWER(equipment_serial_number) = ?', [$key])
                        ->whereNotIn('equipment_inventory_status', ['Disposed'])
                        ->exists()
                ) {
                    return ["items.{$index}.equipment_serial_number" => "Serial number \"{$serial}\" is already in use."];
                }
            }
        }

        return null;
    }

    
    /*
    |--------------------------------------------------------------------------
    | UPDATE EQUIPMENT
    |--------------------------------------------------------------------------
    */

    public function updateEquipment(
        Request $request,
        $id
    )
    {
        // =====================================================
        // GET CURRENT EQUIPMENT
        // =====================================================

        $equipment = DB::table('equipment_table')

            ->where(
                'equipment_id',
                $id
            )

            ->first();


        // =====================================================
        // EQUIPMENT NOT FOUND
        // =====================================================

        if (!$equipment) {

            return back()->with(
                'error',
                'Equipment not found.'
            );
        }

        $request->validate([
            'equipment_edit_reason' => 'required|string|min:3|max:500',
        ], [
            'equipment_edit_reason.required' => 'Enter a short reason for this change.',
            'equipment_edit_reason.min' => 'The reason must be at least 3 characters.',
        ]);

        if ((int) ($request->equipment_room_id ?? 0) !== (int) ($equipment->equipment_room_id ?? 0)) {
            return back()
                ->with('error', 'Room changes must use Transfer from Inventory. Other fields were not saved.')
                ->withInput();
        }

        if ((int) ($request->equipment_category_id ?? 0) !== (int) ($equipment->equipment_category_id ?? 0)) {
            return back()
                ->with('error', 'Classification cannot be changed after stock-in.')
                ->withInput();
        }

        if (
            Schema::hasColumn('equipment_table', 'equipment_is_borrowable')
            && $request->has('equipment_is_borrowable')
            && in_array((string) ($equipment->equipment_inventory_status ?? ''), [EquipmentInventoryStatuses::BORROWED, EquipmentInventoryStatuses::DISPOSED], true)
            && $request->boolean('equipment_is_borrowable') !== (bool) ($equipment->equipment_is_borrowable ?? true)
        ) {
            return back()
                ->with('error', 'Borrowing policy cannot be changed while this item is currently '.strtolower((string) $equipment->equipment_inventory_status).'.')
                ->withInput();
        }

        if (
            Schema::hasColumn('equipment_table', 'equipment_is_borrowable')
            && $request->has('equipment_is_borrowable')
            && in_array((string) ($equipment->equipment_inventory_status ?? ''), [EquipmentInventoryStatuses::BORROWED, EquipmentInventoryStatuses::DISPOSED], true)
            && $request->boolean('equipment_is_borrowable') !== (bool) ($equipment->equipment_is_borrowable ?? true)
        ) {
            return back()
                ->with('error', 'Borrowing policy cannot be changed while this item is currently '.strtolower((string) $equipment->equipment_inventory_status).'.')
                ->withInput();
        }

        $linkedRr = (int) ($equipment->equipment_receiving_report_item_id ?? 0) > 0;

        // Bulk stock keeps unique name-per-room; Individual units may share a display name.
        $duplicateName = ($equipment->equipment_tracking_mode ?? 'Individual') === 'Bulk'
            && DB::table('equipment_table')
                ->where('equipment_room_id', $request->equipment_room_id)
                ->where('equipment_id', '!=', $id)
                ->whereRaw('LOWER(equipment_name) = ?', [mb_strtolower(trim((string) $request->equipment_name))])
                ->whereNotIn('equipment_inventory_status', ['Disposed'])
                ->exists();

        if ($duplicateName) {
            return back()
                ->withErrors(['equipment_name' => 'That equipment name already exists in this room.'])
                ->withInput();
        }

        // Enforce unique asset tag & serial number among active/non-disposed equipment
        $assetTag = trim((string) $request->input('equipment_asset_tag', ''));
        if ($assetTag !== '') {
            $dupTag = DB::table('equipment_table')
                ->where('equipment_id', '!=', $id)
                ->whereRaw('LOWER(equipment_asset_tag) = ?', [mb_strtolower($assetTag)])
                ->whereNotIn('equipment_inventory_status', ['Disposed'])
                ->exists();
            if ($dupTag) {
                return back()
                    ->withErrors(['equipment_asset_tag' => 'That asset tag is already assigned to another active unit.'])
                    ->withInput();
            }
        }
        $serialNo = trim((string) $request->input('equipment_serial_number', ''));
        if ($serialNo !== '') {
            $dupSerial = DB::table('equipment_table')
                ->where('equipment_id', '!=', $id)
                ->whereRaw('LOWER(equipment_serial_number) = ?', [mb_strtolower($serialNo)])
                ->whereNotIn('equipment_inventory_status', ['Disposed'])
                ->exists();
            if ($dupSerial) {
                return back()
                    ->withErrors(['equipment_serial_number' => 'That serial number is already assigned to another active unit.'])
                    ->withInput();
            }
        }

        $request->validate([
            'equipment_image' => 'nullable|image|mimes:jpeg,jpg,png,webp,gif|max:5120',
            'remove_equipment_image' => 'nullable',
            'equipment_useful_life_years' => 'nullable|integer|min:1|max:'.\App\Support\EquipmentLifecycle::MAX_USEFUL_LIFE_YEARS,
            'equipment_purchase_cost' => 'nullable|numeric|min:0',
        ] + EquipmentAcquisition::validationRules());

        $alreadyDisposed = in_array(
            (string) ($equipment->equipment_inventory_status ?? ''),
            [EquipmentInventoryStatuses::DISPOSED, EquipmentInventoryStatuses::PENDING_DISPOSAL],
            true
        );

        $editReason = trim((string) $request->input('equipment_edit_reason', ''));

        // Condition and inventory status are workflow-driven (Damage Reports, Maintenance, Borrowing, Disposal)
        // and cannot be manually overwritten from Edit Equipment.
        $savedCondition = $equipment->equipment_condition_status;
        $savedInventoryStatus = $equipment->equipment_inventory_status;

        $acquisitionColumns = EquipmentAcquisition::ready()
            && (int) ($equipment->equipment_receiving_report_item_id ?? 0) < 1
            && $request->has('equipment_acquisition_source')
                ? EquipmentAcquisition::manualColumns($request->all())
                : [];

        $previousImage = $equipment->equipment_image ?? null;
        $imagePath = $previousImage;

        if ($request->hasFile('equipment_image')) {
            $imagePath = $this->storeOptionalEquipmentImage($request);
        } elseif ($request->boolean('remove_equipment_image')) {
            $imagePath = null;
        }

        // =====================================================
        // START TRANSACTION
        // =====================================================

        $changeNotes = $this->equipmentEditChangeNotes($equipment, $request, $savedCondition, $imagePath !== ($equipment->equipment_image ?? null));

        DB::transaction(function () use (
            $request,
            $id,
            $equipment,
            $imagePath,
            $acquisitionColumns,
            $savedCondition,
            $savedInventoryStatus,
            $linkedRr,
            $editReason,
            $changeNotes
        ) {
            $oldCondition = $equipment->equipment_condition_status ?? null;
            $newCondition = $savedCondition;

            DB::table('equipment_table')

                ->where(
                    'equipment_id',
                    $id
                )

                ->update([

                    'equipment_category_id'
                        => (int) ($equipment->equipment_category_id ?? 0),

                    'equipment_room_id'
                        => (int) ($equipment->equipment_room_id ?? 0),

                    'equipment_asset_tag'
                        => filled($equipment->equipment_asset_tag ?? null)
                            ? $equipment->equipment_asset_tag
                            : ($request->filled('equipment_asset_tag') ? trim((string) $request->equipment_asset_tag) : $equipment->equipment_asset_tag),

                    'equipment_name'
                        => filled($equipment->equipment_name ?? null)
                            ? $equipment->equipment_name
                            : ($request->filled('equipment_name') ? trim((string) $request->equipment_name) : $equipment->equipment_name),

                    'equipment_brand_name'
                        => filled($equipment->equipment_brand_name ?? null)
                            ? $equipment->equipment_brand_name
                            : ($request->filled('equipment_brand_name') ? trim((string) $request->equipment_brand_name) : $equipment->equipment_brand_name),

                    'equipment_model'
                        => filled($equipment->equipment_model ?? null)
                            ? $equipment->equipment_model
                            : ($request->filled('equipment_model') ? trim((string) $request->equipment_model) : $equipment->equipment_model),

                    'equipment_serial_number'
                        => filled($equipment->equipment_serial_number ?? null)
                            ? $equipment->equipment_serial_number
                            : ($request->filled('equipment_serial_number') ? trim((string) $request->equipment_serial_number) : $equipment->equipment_serial_number),

                    'equipment_quantity'
                        => EquipmentStockLedger::enabled()
                            ? $equipment->equipment_quantity
                            : $request->equipment_quantity,

                    'equipment_condition_status'
                        => $savedCondition,

                    'equipment_inventory_status'
                        => $savedInventoryStatus,

                    'equipment_purchase_date'
                        => $equipment->equipment_purchase_date,

                    'equipment_acquired_date'
                        => $equipment->equipment_acquired_date,

                    'equipment_purchase_cost'
                        => $equipment->equipment_purchase_cost,

                    'equipment_warranty_expiration'
                        => $request->equipment_warranty_expiration,

                    'equipment_useful_life_years'
                        => $request->filled('equipment_useful_life_years')
                            ? max(1, min(\App\Support\EquipmentLifecycle::MAX_USEFUL_LIFE_YEARS, (int) $request->equipment_useful_life_years))
                            : null,

                    'equipment_image'
                        => $imagePath,

                ] + (Schema::hasColumn('equipment_table', 'equipment_is_borrowable') && $request->has('equipment_is_borrowable')
                    ? ['equipment_is_borrowable' => $request->boolean('equipment_is_borrowable')]
                    : []) + $acquisitionColumns);

            EquipmentConditionHistory::record(
                (int) $id,
                $oldCondition,
                $newCondition,
                'equipment_edit',
                'Condition updated via edit form. Reason: '.$editReason
            );

            // =================================================
            // RECENT ACTIVITY
            // =================================================

            $audit = 'Updated equipment information for '
                .($request->equipment_name ?? $equipment->equipment_name)
                .'. Reason: '.$editReason;
            if ($changeNotes !== '') {
                $audit .= ' Changes: '.$changeNotes;
            }

            $this->logActivity(

                'Updated equipment',

                'Equipment',

                'equipment_table',

                (int) $id,

                $audit

            );

        });


        // =====================================================
        // SUCCESS
        // =====================================================

        if ($previousImage && $previousImage !== $imagePath) {
            $this->deleteEquipmentImageIfUnused($previousImage);
        }

        return back()->with(
            'success',
            'Equipment updated successfully.'
        );
    }

    /**
     * Maintenance may change only condition and inventory status.
     */
    public function updateEquipmentStatus(Request $request, $id)
    {
        if (! RoleAccess::hasRole(RoleAccess::MAINTENANCE)) {
            return back()->with('error', 'Only Maintenance can update condition and inventory status here.');
        }

        $equipment = DB::table('equipment_table')->where('equipment_id', $id)->first();
        if (! $equipment) {
            return back()->with('error', 'Equipment not found.');
        }

        $alreadyDisposed = in_array((string) ($equipment->equipment_inventory_status ?? ''), [
            EquipmentInventoryStatuses::DISPOSED,
            EquipmentInventoryStatuses::PENDING_DISPOSAL,
        ], true);
        if ($alreadyDisposed) {
            return back()->with('error', 'This unit is in disposal. Condition and inventory status stay with Equipment Disposal.');
        }

        $validated = $request->validate([
            'equipment_condition_status' => ['required', Rule::in(EquipmentConditions::ASSIGNABLE)],
            'equipment_inventory_status' => ['required', Rule::in(EquipmentInventoryStatuses::ALL)],
        ], [
            'equipment_condition_status.in' => 'Disposed is set only from Equipment Disposal. Choose Good, Under Maintenance, Defective, or Damaged.',
            'equipment_inventory_status.in' => 'Choose a known inventory status.',
        ]);

        $keptStatus = $this->keptInventoryStatus(
            (string) ($equipment->equipment_inventory_status ?? ''),
            (string) $validated['equipment_inventory_status']
        );

        DB::table('equipment_table')
            ->where('equipment_id', $id)
            ->update([
                'equipment_condition_status' => $validated['equipment_condition_status'],
                'equipment_inventory_status' => $keptStatus,
            ]);

        EquipmentConditionHistory::record(
            (int) $id,
            $equipment->equipment_condition_status ?? null,
            $validated['equipment_condition_status'],
            'equipment_edit',
            'Condition updated by Maintenance'
        );

        $this->logActivity(
            'Updated equipment status',
            'Equipment',
            'equipment_table',
            (int) $id,
            'Updated condition and inventory status for '.($equipment->equipment_name ?? 'equipment').'.'
        );

        return back()->with('success', 'Condition and inventory status updated.');
    }

    private function resolveReplacedEquipmentIdFromRr(int $receivingReportId): int
    {
        return ReplacementDeliveries::replacedEquipmentIdForRr($receivingReportId);
    }

    private function storeOptionalEquipmentImage(Request $request): ?string
    {
        return $this->storeUploadedEquipmentImage(
            $request->file('equipment_image')
        );
    }

    private function storeUploadedEquipmentImage($file): ?string
    {
        if (!$file) {
            return null;
        }

        return $file->store('equipment-images', 'public');
    }

    private function deleteEquipmentImageIfUnused(?string $path): void
    {
        if (!filled($path)) {
            return;
        }

        $stillUsed = DB::table('equipment_table')
            ->where('equipment_image', $path)
            ->exists();

        if ($stillUsed) {
            return;
        }

        Storage::disk('public')->delete($path);
    }

    /*
    |--------------------------------------------------------------------------
    | EQUIPMENT TRANSFER & HISTORY E - 2.0
    |--------------------------------------------------------------------------
    */

    public function equipmentTransferHistory(Request $request)
    {
        $record = max(0, (int) $request->query('record', 0));

        return redirect('/maintenance/equipment/deployed'.($record > 0 ? '?record='.$record : ''));
    }

    /*
    |--------------------------------------------------------------------------
    | EQUIPMENT HISTORY API
    |--------------------------------------------------------------------------
    */

    public function getEquipmentHistory($id)
    {
        $history = DB::table(
            'equipment_maintenance_history_table'
        )

        ->where(
            'equipment_maintenance_equipment_id',
            $id
        )

        ->orderBy(
            'equipment_maintenance_created_at',
            'desc'
        )

        ->get();

        return response()->json(
            $history
        );
    }

    /*
    |--------------------------------------------------------------------------
    | TRANSFER EQUIPMENT
    |--------------------------------------------------------------------------
    */

    public function transferEquipment(Request $request)
    {
        $destination = $this->inventoryTransferDestination($request->all());
        if ($destination['error']) {
            return back()->with('error', $destination['error']);
        }

        $plan = $this->planSingleTransfer((int) $request->equipment_id, (int) $request->room_id, $destination);
        if ($plan['error']) {
            return back()->with('error', $plan['error']);
        }

        $transferQuantity = BulkQuantityTransfer::resolveQuantity(
            $plan['equipment'],
            $request->filled('transfer_quantity') ? (int) $request->input('transfer_quantity') : null
        );

        if (TransferRequests::requiresApproval()) {
            return $this->submitTransferRequest(
                'single',
                [(int) $plan['equipment']->equipment_id],
                $plan['room'],
                $destination,
                $request->remarks,
                $transferQuantity
            );
        }

        try {
            DB::transaction(fn () => $this->recordInventoryTransfer(
                $request,
                $plan['equipment'],
                $plan['oldRoom'],
                $plan['room'],
                $destination,
                $plan['sameRoom'],
                $request->remarks,
                Auth::id(),
                Auth::id(),
                $transferQuantity
            ));
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        $message = $this->singleTransferMessage($destination, $plan['room']);
        $stock = max(1, (int) ($plan['equipment']->equipment_quantity ?? 1));
        if (BulkQuantityTransfer::isBulk($plan['equipment']) && $transferQuantity < $stock) {
            $message = 'Transferred '.$transferQuantity.' of '.$stock.' to '
                .($destination['label'] ?: ($plan['room']->room_name ?? 'the destination')).'.';
        }

        return back()->with('success', $message);
    }

    public function transferEquipmentBatch(Request $request)
    {
        if ($request->has('transfers')) {
            return $this->transferEquipmentBatchPerItem($request);
        }

        $validated = $request->validate([
            'equipment_ids' => 'required|array|min:1',
            'equipment_ids.*' => 'integer',
            'room_id' => 'required|integer',
            'remarks' => 'nullable|string|max:1000',
        ]);

        $destination = $this->inventoryTransferDestination($request->all());
        if ($destination['error']) {
            return back()->with('error', $destination['error']);
        }

        $destinationRoom = $this->batchTransferRoom((int) $validated['room_id']);
        if (is_string($destinationRoom)) {
            return back()->with('error', $destinationRoom);
        }

        $ids = collect($validated['equipment_ids'])
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        if (TransferRequests::requiresApproval()) {
            return $this->submitTransferRequest('batch', $ids, $destinationRoom, $destination, $validated['remarks'] ?? null);
        }

        $result = $this->runBatchTransfer(
            $request,
            $ids,
            $destinationRoom,
            $destination,
            $validated['remarks'] ?? 'Batch transfer from Inventory',
            Auth::id(),
            Auth::id()
        );

        return back()->with($result['transferred'] > 0 ? 'success' : 'error', $result['message']);
    }

    /**
     * Batch transfer where each selected item can have its own room / person / department.
     * Same destinations are grouped so approval requests and messages stay readable.
     */
    private function transferEquipmentBatchPerItem(Request $request)
    {
        $validated = $request->validate([
            'transfers' => 'required|array|min:1|max:100',
            'transfers.*.equipment_id' => 'required|integer',
            'transfers.*.room_id' => 'required|integer',
            'transfers.*.destination_type' => 'nullable|in:room,person,department',
            'transfers.*.custodian_id' => 'nullable|integer',
            'transfers.*.department_id' => 'nullable|integer',
            'remarks' => 'nullable|string|max:1000',
        ]);

        $groups = [];
        foreach ($validated['transfers'] as $row) {
            $destination = $this->inventoryTransferDestination($row);
            if ($destination['error']) {
                return back()->with('error', $destination['error']);
            }

            $destinationRoom = $this->batchTransferRoom((int) $row['room_id']);
            if (is_string($destinationRoom)) {
                return back()->with('error', $destinationRoom);
            }

            $key = implode(':', [
                (int) $row['room_id'],
                (string) ($destination['type'] ?? 'room'),
                (int) ($destination['custodian_id'] ?? 0),
                (int) ($destination['department_id'] ?? 0),
            ]);

            if (! isset($groups[$key])) {
                $groups[$key] = [
                    'ids' => [],
                    'room' => $destinationRoom,
                    'destination' => $destination,
                ];
            }

            $groups[$key]['ids'][] = (int) $row['equipment_id'];
        }

        foreach ($groups as &$group) {
            $group['ids'] = array_values(array_unique(array_filter($group['ids'], fn ($id) => $id > 0)));
        }
        unset($group);

        $groups = array_values(array_filter($groups, fn ($group) => $group['ids'] !== []));
        if ($groups === []) {
            return back()->with('error', 'No equipment was selected for transfer.');
        }

        $remarks = $validated['remarks'] ?? null;

        if (TransferRequests::requiresApproval()) {
            return $this->submitTransferRequestGroups($groups, $remarks);
        }

        $totalTransferred = 0;
        $messages = [];
        foreach ($groups as $group) {
            $result = $this->runBatchTransfer(
                $request,
                $group['ids'],
                $group['room'],
                $group['destination'],
                $remarks ?: 'Batch transfer from Inventory',
                Auth::id(),
                Auth::id()
            );
            $totalTransferred += $result['transferred'];
            $messages[] = $result['message'];
        }

        return back()->with(
            $totalTransferred > 0 ? 'success' : 'error',
            implode(' ', array_filter($messages))
        );
    }

    /*
    |--------------------------------------------------------------------------
    | TRANSFER REQUESTS (non-administrators need the Administrator's approval)
    |--------------------------------------------------------------------------
    */

    public function transferRequests(Request $request)
    {
        $requested = (string) $request->query('status', TransferRequests::PENDING);
        $status = in_array($requested, TransferRequests::STATUSES, true) ? $requested : null;

        return view('maintenance-personnel.equipment.transfer-requests', [
            'requests' => TransferRequests::list($status),
            'counts' => TransferRequests::statusCounts(),
            'status' => $status,
            'isAdminPortal' => $request->is('admin/*'),
        ]);
    }

    public function approveTransferRequest(Request $request, $id)
    {
        $outcome = DB::transaction(function () use ($request, $id) {
            $row = TransferRequests::find((int) $id, true);
            if (! $row || $row->transfer_request_status !== TransferRequests::PENDING) {
                return ['ok' => false, 'handled' => true, 'message' => 'This request was already handled.'];
            }

            $destination = $this->inventoryTransferDestination(TransferRequests::destinationInput($row));
            if ($destination['error']) {
                return ['ok' => false, 'message' => $destination['error']];
            }

            $ids = TransferRequests::equipmentIds($row);
            $requestedBy = $row->transfer_request_requested_by ? (int) $row->transfer_request_requested_by : null;
            $remarks = $row->transfer_request_remarks;

            if ($row->transfer_request_kind === 'batch') {
                $room = $this->batchTransferRoom((int) $row->transfer_request_room_id);
                if (is_string($room)) {
                    return ['ok' => false, 'message' => $room];
                }

                $result = $this->runBatchTransfer(
                    $request,
                    $ids,
                    $room,
                    $destination,
                    $remarks ?? 'Batch transfer from Inventory',
                    $requestedBy,
                    Auth::id()
                );
                if ($result['transferred'] === 0) {
                    return ['ok' => false, 'message' => $result['message']];
                }
                $message = $result['message'];
            } else {
                $plan = $this->planSingleTransfer($ids[0] ?? 0, (int) $row->transfer_request_room_id, $destination);
                if ($plan['error']) {
                    return ['ok' => false, 'message' => $plan['error']];
                }

                try {
                    DB::transaction(fn () => $this->recordInventoryTransfer(
                        $request,
                        $plan['equipment'],
                        $plan['oldRoom'],
                        $plan['room'],
                        $destination,
                        $plan['sameRoom'],
                        $remarks,
                        $requestedBy,
                        Auth::id(),
                        TransferRequests::quantity($row)
                    ));
                } catch (\RuntimeException $e) {
                    return ['ok' => false, 'message' => $e->getMessage()];
                }
                $message = $this->singleTransferMessage($destination, $plan['room']);
            }

            TransferRequests::close((int) $row->transfer_request_id, TransferRequests::APPROVED, $request->input('note'), $message);
            $this->notifyTransferRequester($row, 'Transfer approved', 'Your transfer request was approved. '.$message, 'equipment_transfer_approved');

            return ['ok' => true, 'message' => 'Transfer approved. '.$message];
        });

        if ($outcome['ok'] || ! empty($outcome['handled'])) {
            return back()->with($outcome['ok'] ? 'success' : 'error', $outcome['message']);
        }

        return back()->with('error', 'Could not approve: '.$outcome['message'].' Reject the request if it is no longer valid.');
    }

    public function rejectTransferRequest(Request $request, $id)
    {
        $validated = $request->validate([
            'note' => 'required|string|max:1000',
        ], [
            'note.required' => 'Give a reason so the requester knows why the transfer was rejected.',
        ]);

        $row = TransferRequests::find((int) $id);
        if (! $row || $row->transfer_request_status !== TransferRequests::PENDING) {
            return back()->with('error', 'This request was already handled.');
        }

        TransferRequests::close((int) $row->transfer_request_id, TransferRequests::REJECTED, $validated['note']);
        $this->notifyTransferRequester(
            $row,
            'Transfer rejected',
            'Your request to transfer '.TransferRequests::itemsLabel(TransferRequests::equipmentIds($row))
                .' was rejected. Reason: '.trim($validated['note']),
            'equipment_transfer_rejected'
        );

        return back()->with('success', 'Transfer request rejected. The equipment was not moved.');
    }

    public function cancelTransferRequest($id)
    {
        $row = TransferRequests::find((int) $id);
        if (! $row || $row->transfer_request_status !== TransferRequests::PENDING) {
            return back()->with('error', 'This request was already handled.');
        }
        if ((int) $row->transfer_request_requested_by !== (int) Auth::id()) {
            return back()->with('error', 'Only the person who sent the request can cancel it.');
        }

        TransferRequests::close((int) $row->transfer_request_id, TransferRequests::CANCELLED);

        return back()->with('success', 'Transfer request cancelled.');
    }

    private function submitTransferRequest(
        string $kind,
        array $equipmentIds,
        object $room,
        array $destination,
        ?string $remarks,
        ?int $quantity = null
    ) {
        $outcome = $this->createTransferRequestOutcome($kind, $equipmentIds, $room, $destination, $remarks, $quantity);

        return back()->with($outcome['ok'] ? 'success' : 'error', $outcome['message']);
    }

    /**
     * @param  array<int, array{ids: array<int, int>, room: object, destination: array}>  $groups
     */
    private function submitTransferRequestGroups(array $groups, ?string $remarks)
    {
        $created = 0;
        $messages = [];

        foreach ($groups as $group) {
            $outcome = $this->createTransferRequestOutcome(
                'batch',
                $group['ids'],
                $group['room'],
                $group['destination'],
                $remarks
            );
            $messages[] = $outcome['message'];
            if ($outcome['ok'] && ($outcome['created'] ?? false)) {
                $created++;
            }
        }

        if ($created === 0) {
            return back()->with('error', $messages[0] ?? 'Could not create transfer requests.');
        }

        if (count($groups) === 1) {
            return back()->with('success', $messages[0]);
        }

        return back()->with(
            'success',
            $created.' transfer request'.($created === 1 ? '' : 's').' sent to the Administrator for approval (grouped by destination). The equipment stays where it is until approved.'
        );
    }

    /**
     * @return array{ok: bool, created: bool, message: string}
     */
    private function createTransferRequestOutcome(
        string $kind,
        array $equipmentIds,
        object $room,
        array $destination,
        ?string $remarks,
        ?int $quantity = null
    ): array {
        $pending = TransferRequests::pendingEquipmentIds();
        $free = array_values(array_filter($equipmentIds, fn ($id) => ! isset($pending[$id])));
        $waiting = count($equipmentIds) - count($free);

        if ($free === []) {
            return [
                'ok' => false,
                'created' => false,
                'message' => count($equipmentIds) === 1
                    ? 'This equipment already has a transfer waiting for the Administrator\'s approval.'
                    : 'All of these items already have transfers waiting for the Administrator\'s approval.',
            ];
        }

        $loans = TransferLocks::openLoans($free);
        $lockReasons = DB::table('equipment_table')
            ->whereIn('equipment_id', $free)
            ->get()
            ->mapWithKeys(fn ($equipment) => [(int) $equipment->equipment_id => TransferLocks::reason($equipment, $loans)])
            ->filter();
        $free = array_values(array_filter($free, fn ($id) => ! $lockReasons->has($id)));

        if ($free === []) {
            return [
                'ok' => false,
                'created' => false,
                'message' => (string) $lockReasons->first(),
            ];
        }

        $requestId = TransferRequests::create($kind, $free, (int) $room->room_id, $destination, $remarks, $quantity);

        $target = $destination['label'] ? $destination['label'].' ('.$room->room_name.')' : $room->room_name;
        WorkflowNotifier::toRole(
            WorkflowNotifier::ROLE_ADMIN,
            'Equipment transfer needs approval',
            (Auth::user()->user_full_name ?? 'Maintenance').' asked to transfer '
                .TransferRequests::itemsLabel($free).' to '.$target.'.',
            'equipment_transfer_request',
            'equipment_transfer_request',
            $requestId,
            '/admin/inventory/transfer-requests'
        );

        $message = 'Transfer request sent to the Administrator for approval. The equipment stays where it is until it is approved.';
        if ($waiting > 0) {
            $message .= ' '.$waiting.' item'.($waiting === 1 ? ' was' : 's were').' left out because they already have a pending request.';
        }
        if ($lockReasons->isNotEmpty()) {
            $locked = $lockReasons->count();
            $message .= ' '.$locked.' item'.($locked === 1 ? ' was' : 's were').' left out because '
                .($locked === 1 ? 'it is' : 'they are').' on loan or under maintenance.';
        }

        return ['ok' => true, 'created' => true, 'message' => $message];
    }

    private function notifyTransferRequester(object $row, string $title, string $message, string $type): void
    {
        if (empty($row->transfer_request_requested_by)) {
            return;
        }

        WorkflowNotifier::toUser(
            (int) $row->transfer_request_requested_by,
            WorkflowNotifier::ROLE_MAINTENANCE,
            $title,
            $message,
            $type,
            'equipment_transfer_request',
            (int) $row->transfer_request_id,
            '/maintenance/equipment/transfer-requests?status=all'
        );
    }

    private function singleTransferMessage(array $destination, object $room): string
    {
        return $destination['label']
            ? 'Equipment transferred to '.$destination['label'].' ('.$room->room_name.').'
            : 'Equipment transferred successfully.';
    }

    /**
     * Checks a one-item transfer and loads what it needs.
     *
     * @return array{error: ?string, equipment: ?object, oldRoom: ?object, room: ?object, sameRoom: bool}
     */
    private function planSingleTransfer(int $equipmentId, int $roomId, array $destination): array
    {
        $fail = fn (string $message) => ['error' => $message, 'equipment' => null, 'oldRoom' => null, 'room' => null, 'sameRoom' => false];

        $equipment = DB::table('equipment_table')->where('equipment_id', $equipmentId)->first();
        if (! $equipment) {
            return $fail('Equipment not found.');
        }

        if ($locked = TransferLocks::reason($equipment)) {
            return $fail($locked);
        }

        if (in_array($equipment->equipment_inventory_status ?? '', [
            EquipmentInventoryStatuses::DISPOSED,
            EquipmentInventoryStatuses::PENDING_DISPOSAL,
        ], true)) {
            return $fail('This unit is in disposal and cannot be transferred.');
        }

        $room = DB::table('rooms_table')
            ->where('room_id', $roomId)
            ->when(Schema::hasColumn('rooms_table', 'room_is_archived'), fn ($q) => $q->where(fn ($i) => $i->whereNull('room_is_archived')->orWhere('room_is_archived', 0)))
            ->first();
        if (! $room) {
            return $fail('Destination room not found or is archived.');
        }
        if (in_array((string) ($room->room_status ?? ''), ['Unavailable', 'Under Maintenance'], true)) {
            return $fail('Cannot transfer equipment into a room that is '.$room->room_status.'.');
        }

        $sameRoom = (int) $equipment->equipment_room_id === $roomId;

        // Handing an item to a person or department may keep it in the room it is already in.
        if ($sameRoom && in_array($destination['type'], [null, 'room'], true)) {
            return $fail('Equipment is already assigned to this room.');
        }

        return [
            'error' => null,
            'equipment' => $equipment,
            'oldRoom' => DB::table('rooms_table')->where('room_id', $equipment->equipment_room_id)->first(),
            'room' => $room,
            'sameRoom' => $sameRoom,
        ];
    }

    /**
     * Active classroom/lab for a batch transfer, or the reason it cannot be used.
     *
     * @return object|string
     */
    private function batchTransferRoom(int $roomId)
    {
        $room = DB::table('rooms_table')
            ->where('room_id', $roomId)
            ->when(
                Schema::hasColumn('rooms_table', 'room_is_archived'),
                fn ($query) => $query->where('room_is_archived', false)
            )
            ->first();

        if (! $room) {
            return 'Destination room not found.';
        }

        if (RoomCategories::isStorageType($room->room_type ?? null)) {
            return 'Choose a classroom or lab for a batch transfer. To move a unit into storage, transfer it on its own.';
        }

        if (in_array((string) ($room->room_status ?? ''), ['Unavailable', 'Under Maintenance'], true)) {
            return 'Cannot transfer equipment into a room that is '.$room->room_status.'.';
        }

        return $room;
    }

    /**
     * @return array{transferred: int, skipped: int, message: string}
     */
    private function runBatchTransfer(
        Request $request,
        array $ids,
        object $destinationRoom,
        array $destination,
        ?string $remarks,
        ?int $transferredBy,
        ?int $approvedBy
    ): array {
        $transferred = 0;
        $skipped = 0;
        $firstSkipReason = null;

        DB::transaction(function () use ($ids, $destinationRoom, $destination, $request, $remarks, $transferredBy, $approvedBy, &$transferred, &$skipped, &$firstSkipReason) {
            foreach ($ids as $equipmentId) {
                $equipment = DB::table('equipment_table')
                    ->where('equipment_id', $equipmentId)
                    ->whereNotIn('equipment_inventory_status', ['Disposed', EquipmentInventoryStatuses::PENDING_DISPOSAL])
                    ->first();

                if (! $equipment) {
                    $skipped++;
                    continue;
                }

                if ($locked = TransferLocks::reason($equipment)) {
                    $skipped++;
                    $firstSkipReason ??= $locked;
                    continue;
                }

                $sameRoom = (int) $equipment->equipment_room_id === (int) $destinationRoom->room_id;
                if ($sameRoom && in_array($destination['type'], [null, 'room'], true)) {
                    $skipped++;
                    continue;
                }

                $oldRoom = DB::table('rooms_table')
                    ->where('room_id', $equipment->equipment_room_id)
                    ->first();

                try {
                    DB::transaction(fn () => $this->recordInventoryTransfer(
                        $request,
                        $equipment,
                        $oldRoom,
                        $destinationRoom,
                        $destination,
                        $sameRoom,
                        $remarks,
                        $transferredBy,
                        $approvedBy
                    ));
                } catch (\RuntimeException $e) {
                    $skipped++;
                    $firstSkipReason ??= ($equipment->equipment_name ?? 'Item').': '.$e->getMessage();
                    continue;
                }

                $transferred++;
            }
        });

        if ($transferred === 0) {
            return [
                'transferred' => 0,
                'skipped' => $skipped,
                'message' => $firstSkipReason
                    ?? ($skipped > 0
                        ? 'No equipment was transferred. Items may already be in that room.'
                        : 'No equipment was transferred.'),
            ];
        }

        $message = $transferred.' equipment item'.($transferred === 1 ? '' : 's')
            .' transferred to '
            .($destination['label'] ? $destination['label'].' ('.$destinationRoom->room_name.')' : $destinationRoom->room_name)
            .'.';

        if ($skipped > 0) {
            $message .= ' '.$skipped.' skipped.'.($firstSkipReason ? ' '.$firstSkipReason : '');
        }

        return ['transferred' => $transferred, 'skipped' => $skipped, 'message' => $message];
    }

    /**
     * Optional "transfer to" target sent by the Inventory and Deployed Equipment transfer forms.
     * Input without destination_type only moves the room.
     *
     * @return array{type: ?string, department_id: ?int, custodian_id: ?int, label: ?string, error: ?string}
     */
    private function inventoryTransferDestination(array $input): array
    {
        $none = ['type' => null, 'department_id' => null, 'custodian_id' => null, 'label' => null, 'error' => null];

        switch ((string) ($input['destination_type'] ?? '')) {
            case 'room':
                return ['type' => 'room'] + $none;

            case 'department':
                $department = Departments::find((int) ($input['department_id'] ?? 0));
                if (! $department || ! empty($department->department_is_archived)) {
                    return ['error' => 'Choose the department receiving the equipment.'] + $none;
                }

                return [
                    'type' => 'department',
                    'department_id' => (int) $department->department_id,
                    'label' => $department->department_name,
                ] + $none;

            case 'person':
                $person = Custodians::find((int) ($input['custodian_id'] ?? 0));
                if (! $person || ($person->custodian_status ?? null) !== Custodians::STATUS_ACTIVE) {
                    return ['error' => 'Choose an active person to receive the equipment.'] + $none;
                }

                return [
                    'type' => 'person',
                    'department_id' => ! empty($person->custodian_department_id) ? (int) $person->custodian_department_id : null,
                    'custodian_id' => (int) $person->custodian_id,
                    'label' => $person->custodian_full_name,
                ] + $none;
        }

        return $none;
    }

    /**
     * Moves one item, tags its department, issues it to the person when chosen,
     * and writes the transfer history, notification and audit log.
     * Must run inside a transaction; throws RuntimeException when the item cannot go to the person.
     */
    private function recordInventoryTransfer(
        Request $request,
        object $equipment,
        ?object $oldRoom,
        object $newRoom,
        array $destination,
        bool $sameRoom,
        ?string $remarks,
        ?int $transferredBy,
        ?int $approvedBy,
        ?int $transferQuantity = null
    ): void {
        $sourceStock = max(1, (int) ($equipment->equipment_quantity ?? 1));
        $moveQty = BulkQuantityTransfer::resolveQuantity($equipment, $transferQuantity);
        $partialBulk = ! $sameRoom
            && BulkQuantityTransfer::isBulk($equipment)
            && $moveQty < $sourceStock;

        if ($partialBulk) {
            $equipment = BulkQuantityTransfer::preparePartialMove(
                $equipment,
                $moveQty,
                (int) $newRoom->room_id
            );
            // Split-off row is already in the destination room (or merged there).
            $sameRoom = true;
        }

        $history = [
            'equipment_id' => $equipment->equipment_id,
            'from_room_id' => $oldRoom->room_id ?? null,
            'to_room_id' => $newRoom->room_id,
            'transferred_by' => $transferredBy,
            'remarks' => $remarks,
            'created_at' => now(),
        ];
        if (Schema::hasColumn('equipment_transfer_history_table', 'approved_by')) {
            $history['approved_by'] = $approvedBy;
        }
        if (Schema::hasColumn('equipment_transfer_history_table', 'to_department_id')) {
            $history['to_department_id'] = $destination['department_id'];
            $history['to_custodian_id'] = $destination['custodian_id'];
        }

        $transferId = DB::table('equipment_transfer_history_table')->insertGetId($history);

        $equipmentUpdate = $sameRoom ? [] : [
            'equipment_room_id' => $newRoom->room_id,
            'equipment_placement_zone' => 'Holding',
            'equipment_current_location' => 'Holding',
            'equipment_position_x' => 50,
            'equipment_position_y' => 90,
        ];
        if (! $sameRoom) {
            foreach (['workstation_slot_id', 'workstation_id', 'workstation_template_slot_id'] as $wsCol) {
                if (Schema::hasColumn('equipment_table', $wsCol)) {
                    $equipmentUpdate[$wsCol] = null;
                }
            }
        }
        if ($destination['type'] !== null && Schema::hasColumn('equipment_table', 'equipment_department_id')) {
            $equipmentUpdate['equipment_department_id'] = $destination['department_id'];
        }
        if ($equipmentUpdate !== []) {
            DB::table('equipment_table')
                ->where('equipment_id', $equipment->equipment_id)
                ->update($equipmentUpdate);
        }

        if ($destination['type'] === 'person') {
            PropertyAssignments::issue((int) $equipment->equipment_id, (int) $destination['custodian_id'], [
                'notes' => $remarks ?: 'Issued through an Inventory transfer.',
            ]);
        } elseif (Schema::hasTable('property_assignments_table')) {
            if (\App\Support\RoomCategories::isStorageType($newRoom->room_type ?? null)) {
                $returnPayload = [
                    'assignment_status' => 'Returned',
                    'assignment_returned_at' => now(),
                ];
                if (Schema::hasColumn('property_assignments_table', 'assignment_return_notes')) {
                    $returnPayload['assignment_return_notes'] = $remarks ?: 'Returned to Storage Room via Inventory transfer.';
                }
                if (Schema::hasColumn('property_assignments_table', 'assignment_updated_at')) {
                    $returnPayload['assignment_updated_at'] = now();
                }
                DB::table('property_assignments_table')
                    ->where('assignment_equipment_id', $equipment->equipment_id)
                    ->where('assignment_status', 'Active')
                    ->update($returnPayload);
            } elseif (! $sameRoom && Schema::hasColumn('property_assignments_table', 'assignment_room_id')) {
                DB::table('property_assignments_table')
                    ->where('assignment_equipment_id', $equipment->equipment_id)
                    ->where('assignment_status', 'Active')
                    ->update(['assignment_room_id' => $newRoom->room_id]);
            }
        }

        $qtyNote = $partialBulk ? ($moveQty.' of '.$sourceStock.' ') : '';
        $summary = $qtyNote.($equipment->equipment_name ?? 'Equipment')
            .' was transferred from '
            .($oldRoom->room_name ?? 'Unassigned Location')
            .' to '
            .($destination['label'] ? $destination['label'].' ('.($newRoom->room_name ?? 'Unknown Location').')' : ($newRoom->room_name ?? 'Unknown Location'))
            .'.';

        DB::table('notifications_table')->insertOrIgnore([
            'notification_user_id' => null,
            'notification_target_role' => 'Maintenance Personnel',
            'notification_title' => 'Equipment Transferred',
            'notification_message' => $summary,
            'notification_type' => 'equipment_transferred',
            'notification_category' => 'Equipment',
            'notification_reference_type' => 'equipment_transfer',
            'notification_reference_id' => $transferId,
            'notification_url' => '/maintenance/equipment/deployed',
            'notification_event_key' => 'equipment_transferred_'.$transferId,
            'notification_created_at' => now(),
        ]);

        DB::table('audit_logs_table')->insert([
            'audit_log_user_id' => Auth::id(),
            'audit_log_action' => 'Transferred equipment',
            'audit_log_module' => 'Equipment',
            'audit_log_table_name' => 'equipment_table',
            'audit_log_reference_id' => $equipment->equipment_id,
            'audit_log_description' => $summary,
            'audit_log_ip_address' => $request->ip(),
            'audit_log_created_at' => now(),
        ]);
    }

    public function storeMaintenanceHistory(Request $request)
    {
        $validated = $request->validate([
            'equipment_id' => ['required', 'integer', 'exists:equipment_table,equipment_id'],
            'status' => ['required', 'string', 'max:50'],
            'findings' => ['nullable', 'string', 'max:2000'],
            'repair_action' => ['nullable', 'string', 'max:2000'],
            'parts_used' => ['nullable', 'string', 'max:1000'],
            'repair_cost' => ['nullable', 'numeric', 'min:0', 'max:'.\App\Support\InputLimits::COST],
            'downtime_hours' => ['nullable', 'numeric', 'min:0', 'max:'.\App\Support\InputLimits::HOURS],
            'condition_status' => ['nullable', Rule::in(EquipmentConditions::ASSIGNABLE)],
            'proof_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $equipment = DB::table('equipment_table')->where('equipment_id', (int) $validated['equipment_id'])->first();
        if (! $equipment) {
            return back()->with('error', 'Equipment not found.');
        }
        if (in_array((string) ($equipment->equipment_inventory_status ?? ''), [
            EquipmentInventoryStatuses::DISPOSED,
            EquipmentInventoryStatuses::PENDING_DISPOSAL,
        ], true)) {
            return back()->with('error', 'Cannot log maintenance history for disposed or pending-disposal equipment.');
        }

        $imagePath = null;
        if ($request->hasFile('proof_image')) {
            $imagePath = $request
                ->file('proof_image')
                ->store('maintenance-history', 'public');
        }

        DB::transaction(function () use ($request, $validated, $equipment, $imagePath) {
            DB::table('equipment_maintenance_history_table')->insert(array_filter([
                'equipment_maintenance_equipment_id' => (int) $validated['equipment_id'],
                'equipment_maintenance_status' => $validated['status'],
                'equipment_maintenance_findings' => $validated['findings'] ?? null,
                'equipment_maintenance_repair_action' => $validated['repair_action'] ?? null,
                'equipment_maintenance_parts_used' => Schema::hasColumn('equipment_maintenance_history_table', 'equipment_maintenance_parts_used')
                    ? ($validated['parts_used'] ?? null)
                    : null,
                'equipment_maintenance_repair_cost' => Schema::hasColumn('equipment_maintenance_history_table', 'equipment_maintenance_repair_cost')
                    && isset($validated['repair_cost'])
                    ? round((float) $validated['repair_cost'], 2)
                    : null,
                'equipment_maintenance_downtime_hours' => Schema::hasColumn('equipment_maintenance_history_table', 'equipment_maintenance_downtime_hours')
                    && isset($validated['downtime_hours'])
                    ? round((float) $validated['downtime_hours'], 2)
                    : null,
                'equipment_maintenance_personnel_id' => Auth::id(),
                'equipment_maintenance_completed_at' => in_array($validated['status'], ['Completed', 'Done', 'Fixed'], true) ? now() : null,
                'equipment_maintenance_proof_image' => $imagePath,
                'equipment_maintenance_created_at' => now(),
            ], fn ($value) => $value !== null));

            if (! empty($validated['condition_status']) && Schema::hasTable('equipment_table')) {
                $from = $equipment->equipment_condition_status ?? null;
                $to = $validated['condition_status'];
                $eqUpdates = ['equipment_condition_status' => $to];
                if (! in_array((string) ($equipment->equipment_inventory_status ?? ''), [
                    EquipmentInventoryStatuses::BORROWED,
                    EquipmentInventoryStatuses::FOR_REPLACEMENT,
                    EquipmentInventoryStatuses::REPLACED,
                ], true)) {
                    $eqUpdates['equipment_inventory_status'] = EquipmentConditions::syncInventoryStatus($to);
                }
                DB::table('equipment_table')
                    ->where('equipment_id', (int) $validated['equipment_id'])
                    ->update($eqUpdates);
                EquipmentConditionHistory::record(
                    (int) $validated['equipment_id'],
                    $from,
                    $to,
                    'maintenance',
                    $validated['findings'] ?? null
                );
            }

            $this->logActivity(
                'maintenance_history_logged',
                'Logged maintenance history ('.$validated['status'].') for '.($equipment->equipment_name ?? 'Equipment #'.$validated['equipment_id'])
            );
        });

        return back()->with('success', 'Maintenance history recorded.');
    }

    // =====================================================
    // GET EQUIPMENT TRANSFER HISTORY
    // =====================================================

    public function getTransferHistory($id)
    {

        // =====================================================
        // GET TRANSFER RECORDS
        // =====================================================

        $history = DB::table(
            'equipment_transfer_history_table'
        )

        ->leftJoin(
            'rooms_table as from_room',
            'equipment_transfer_history_table.from_room_id',
            '=',
            'from_room.room_id'
        )

        ->leftJoin(
            'rooms_table as to_room',
            'equipment_transfer_history_table.to_room_id',
            '=',
            'to_room.room_id'
        )

        ->where(
            'equipment_transfer_history_table.equipment_id',
            $id
        );

        $destinationColumns = TransferDestinations::join($history);

        $history = $history->select(

            'equipment_transfer_history_table.transfer_id',

            'equipment_transfer_history_table.equipment_id',

            'equipment_transfer_history_table.from_room_id',

            'equipment_transfer_history_table.to_room_id',

            'equipment_transfer_history_table.remarks',

            'equipment_transfer_history_table.created_at',

            'from_room.room_name as from_room_name',

            'to_room.room_name as to_room_name',

            ...$destinationColumns

        )

        ->orderBy(
            'equipment_transfer_history_table.created_at',
            'desc'
        )

        ->get()

        ->map(function ($row) {
            $row->to_destination_label = TransferDestinations::label($row);

            return $row;
        });


        // =====================================================
        // RETURN JSON RESPONSE
        // =====================================================

        return response()->json($history);

    }

    /*
    |--------------------------------------------------------------------------
    | EQUIPMENT LIFECYCLE (layout asset details)
    |--------------------------------------------------------------------------
    */
    public function equipmentLifecycle($id)
    {
        $equipment = DB::table('equipment_table')
            ->where('equipment_id', $id)
            ->first();

        if (! $equipment) {
            return response()->json(['message' => 'Equipment not found.'], 404);
        }

        $transfers = collect();
        if (Schema::hasTable('equipment_transfer_history_table')) {
            $transfers = DB::table('equipment_transfer_history_table')
                ->leftJoin(
                    'rooms_table as from_room',
                    'equipment_transfer_history_table.from_room_id',
                    '=',
                    'from_room.room_id'
                )
                ->leftJoin(
                    'rooms_table as to_room',
                    'equipment_transfer_history_table.to_room_id',
                    '=',
                    'to_room.room_id'
                )
                ->where('equipment_transfer_history_table.equipment_id', $id)
                ->select(
                    'equipment_transfer_history_table.transfer_id',
                    'equipment_transfer_history_table.from_room_id',
                    'equipment_transfer_history_table.to_room_id',
                    'equipment_transfer_history_table.remarks',
                    'equipment_transfer_history_table.created_at',
                    'from_room.room_name as from_room_name',
                    'to_room.room_name as to_room_name'
                )
                ->orderByDesc('equipment_transfer_history_table.created_at')
                ->limit(10)
                ->get();
        }

        $maintenance = collect();
        if (Schema::hasTable('equipment_maintenance_history_table')) {
            $maintenance = DB::table('equipment_maintenance_history_table')
                ->where('equipment_maintenance_equipment_id', $id)
                ->orderByDesc('equipment_maintenance_created_at')
                ->limit(5)
                ->get()
                ->map(function ($row) {
                    return [
                        'findings' => $row->equipment_maintenance_findings,
                        'repair' => $row->equipment_maintenance_repair_action,
                        'status' => $row->equipment_maintenance_status,
                        'at' => $row->equipment_maintenance_completed_at
                            ?: $row->equipment_maintenance_created_at,
                    ];
                });
        }

        $disposal = null;
        if (Schema::hasTable('disposal_records_table')) {
            $disposal = DB::table('disposal_records_table')
                ->where('disposal_equipment_id', $id)
                ->orderByDesc('disposal_disposed_at')
                ->first();
        }

        $currentRoomId = $equipment->equipment_room_id;
        $deployedAt = $equipment->equipment_created_at;
        $lastMovedAt = null;

        $latestTransfer = $transfers->first();
        if ($latestTransfer) {
            $lastMovedAt = $latestTransfer->created_at;
        }

        $intoCurrent = $transfers->first(function ($row) use ($currentRoomId) {
            return (int) $row->to_room_id === (int) $currentRoomId;
        });

        if ($intoCurrent) {
            $deployedAt = $intoCurrent->created_at;
        } elseif ($equipment->equipment_acquired_date) {
            $deployedAt = $equipment->equipment_acquired_date;
        }

        $maintenanceSchedules = collect();
        if (Schema::hasTable('maintenance_schedules_table')) {
            $todayDate = today()->toDateString();
            $maintenanceSchedules = DB::table('maintenance_schedules_table')
                ->where('maintenance_schedule_equipment_id', (int) $id)
                ->orderByRaw(
                    "CASE
                        WHEN maintenance_schedule_status = 'Overdue' THEN 0
                        WHEN maintenance_schedule_status = 'Active' AND maintenance_schedule_next_date IS NOT NULL AND DATE(maintenance_schedule_next_date) < ? THEN 0
                        WHEN maintenance_schedule_status = 'Active' THEN 1
                        ELSE 2
                    END ASC",
                    [$todayDate]
                )
                ->orderByRaw('CASE WHEN maintenance_schedule_next_date IS NULL THEN 1 ELSE 0 END ASC')
                ->orderBy('maintenance_schedule_next_date', 'asc')
                ->orderByDesc('maintenance_schedule_last_date')
                ->orderByDesc('maintenance_schedule_created_at')
                ->limit(5)
                ->get()
                ->map(function ($row) use ($todayDate) {
                    $status = (string) ($row->maintenance_schedule_status ?? '');
                    $nextDate = $row->maintenance_schedule_next_date ?? null;
                    $isOverdue = $status === 'Overdue'
                        || ($status === 'Active' && filled($nextDate) && substr((string) $nextDate, 0, 10) < $todayDate);

                    return [
                        'id' => (int) $row->maintenance_schedule_id,
                        'title' => (string) ($row->maintenance_schedule_title ?? ''),
                        'frequency' => (string) ($row->maintenance_schedule_frequency ?? ''),
                        'next_date' => $nextDate,
                        'last_date' => $row->maintenance_schedule_last_date ?? null,
                        'status' => $isOverdue ? 'Overdue' : ($status !== '' ? $status : 'Active'),
                        'raw_status' => $status,
                        'is_overdue' => $isOverdue,
                    ];
                })
                ->values();
        }

        $nextMaintenanceSchedule = $maintenanceSchedules->first(function (array $row) {
            return in_array($row['raw_status'], \App\Support\EquipmentNextMaintenance::OPEN_STATUSES, true);
        });

        $timeline = EquipmentTimeline::forEquipment((int) $id);

        return response()->json([
            'equipment_id' => (int) $equipment->equipment_id,
            'deployed_at' => $deployedAt,
            'last_moved_at' => $lastMovedAt,
            'disposed_at' => $disposal->disposal_disposed_at ?? null,
            'disposal_reason' => $disposal->disposal_reason ?? null,
            'disposal_area' => $disposal->disposal_area_location ?? null,
            'last_maintenance_at' => data_get($maintenance->first(), 'at'),
            'transfers' => $transfers->values(),
            'maintenance' => $maintenance->values(),
            'maintenance_schedules' => $maintenanceSchedules->values(),
            'next_maintenance_schedule' => $nextMaintenanceSchedule,
            'procurement' => $timeline['equipment'] ?? null,
            'events' => $timeline['events'] ?? [],
            'stages' => $timeline['stages'] ?? [],
            'stage_counts' => $timeline['stage_counts'] ?? [],
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | QR CODE TOOLS E - 2.1
    |--------------------------------------------------------------------------
    */

    /*
    |--------------------------------------------------------------------------
    | QR CODE TOOLS E - 2.1
    |--------------------------------------------------------------------------
    */

    

    /*
    |--------------------------------------------------------------------------
    | EQUIPMENT LOOKUP BY QR
    |--------------------------------------------------------------------------
    */

    public function equipmentByQr($qrCode)
    {
        $qrCode = trim(urldecode((string) $qrCode));
        if (str_contains($qrCode, '/')) {
            $qrCode = basename(parse_url($qrCode, PHP_URL_PATH) ?: $qrCode);
        }

        $computerSet = \App\Support\ComputerSetQrCodes::findByCode($qrCode);
        if ($computerSet) {
            $members = \App\Support\ComputerSets::members((int) $computerSet->computer_set_id);

            return view('public.computer-set-qr-view', [
                'computerSet' => $computerSet,
                'members' => $members,
            ]);
        }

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

            ->where(
                'equipment_qr_code',
                $qrCode
            )

            ->select(
                'equipment_table.*',
                'equipment_categories_table.equipment_category_name',
                'rooms_table.room_name'
            )

            ->first();

        if (!$equipment) {

            abort(404);

        }

        /*
        |--------------------------------------------------------------------------
        | SAVE SCAN LOG
        |--------------------------------------------------------------------------
        */

        DB::table(
            'qr_code_logs_table'
        )

        ->insert([

            'qr_code_equipment_id' =>
                $equipment->equipment_id,

            'qr_code_scanned_by' =>
                Auth::check()
                    ? Auth::id()
                    : null,

            'qr_code_scan_location' =>
                request()->ip(),

            'qr_code_scan_device' =>
                request()->userAgent(),

            'qr_code_scanned_at' =>
                now()

        ]);

        /*
        |--------------------------------------------------------------------------
        | MAINTENANCE HISTORY E - 2.2
        |--------------------------------------------------------------------------
        */

        $maintenanceHistory = DB::table(
            'equipment_maintenance_history_table'
        )

        ->where(
            'equipment_maintenance_equipment_id',
            $equipment->equipment_id
        )

        ->orderBy(
            'equipment_maintenance_created_at',
            'desc'
        )

        ->get();

        /*
        |--------------------------------------------------------------------------
        | TRANSFER HISTORY E - 2.3
        |--------------------------------------------------------------------------
        */

        $transferHistory = DB::table(
            'equipment_transfer_history_table'
        )

        ->leftJoin(
            'rooms_table as from_room',
            'equipment_transfer_history_table.from_room_id',
            '=',
            'from_room.room_id'
        )

        ->leftJoin(
            'rooms_table as to_room',
            'equipment_transfer_history_table.to_room_id',
            '=',
            'to_room.room_id'
        )

        ->where(
            'equipment_transfer_history_table.equipment_id',
            $equipment->equipment_id
        )

        ->select(

            'equipment_transfer_history_table.*',

            'from_room.room_name as from_room_name',

            'to_room.room_name as to_room_name'

        )

        ->orderBy(
            'created_at',
            'desc'
        )

        ->get();

        return view(
            'public.equipment-qr-view',
            compact(
                'equipment',
                'maintenanceHistory',
                'transferHistory'
            )
        );
    }

    /*
    |--------------------------------------------------------------------------
    | MAINTENANCE SLA PERFORMANCE & SCORECARD (System Admin)
    |--------------------------------------------------------------------------
    */

    public function slaPerformance(Request $request)
    {
        $dateWindow = $this->resolveBorrowingSummaryWindow($request);
        $period = $dateWindow['period'];
        $dateFrom = $dateWindow['dateFrom'];
        $dateTo = $dateWindow['dateTo'];
        $dateRangeLabel = $dateWindow['label'];
        $search = trim((string) $request->query('search', ''));
        $ratingFilter = trim((string) $request->query('rating', 'all'));
        if (! in_array($ratingFilter, ['all', 'Excellent', 'Good', 'Needs Attention', 'Poor'], true)) {
            $ratingFilter = 'all';
        }

        $summaryReport = $this->buildSlaPeriodSummary($dateWindow['start'], $dateWindow['end']);
        $scorecard = $this->buildPersonnelSlaScorecard($dateWindow['start'], $dateWindow['end'], $search, $ratingFilter);
        $slaRules = \App\Support\ReportSla::rules();

        return view('admin.reports.sla-performance', compact(
            'summaryReport',
            'scorecard',
            'slaRules',
            'period',
            'dateFrom',
            'dateTo',
            'dateRangeLabel',
            'search',
            'ratingFilter'
        ));
    }

    public function exportSlaPerformancePdf(Request $request)
    {
        $dateWindow = $this->resolveBorrowingSummaryWindow($request);
        $search = trim((string) $request->query('search', ''));
        $ratingFilter = trim((string) $request->query('rating', 'all'));

        $scorecard = $this->buildPersonnelSlaScorecard($dateWindow['start'], $dateWindow['end'], $search, $ratingFilter);

        $rows = collect($scorecard)->map(function (array $p) {
            return [
                $p['name'],
                (string) $p['total'],
                (string) $p['met'],
                (string) $p['missed'],
                (string) $p['in_progress'],
                $p['compliance_pct'] !== null ? ($p['compliance_pct'].'%') : '—',
                $p['avg_resolution_label'],
                $p['rating'],
            ];
        })->all();

        $subtitle = $dateWindow['label'] !== '' ? $dateWindow['label'] : 'All Time';

        return \App\Support\TablePdfExport::download(
            'Maintenance SLA Performance — '.$subtitle,
            ['Personnel', 'Handled', 'Met SLA', 'Missed / Overdue', 'On Track', 'Compliance', 'Avg. Resolution', 'Rating'],
            $rows,
            'sla-performance-'.now()->format('Ymd-His').'.pdf'
        );
    }

    /**
     * @return array<string, array{label:string,sub:string,total:int,met:int,missed:int,on_track:int,compliance_pct:?int}>
     */
    private function buildSlaPeriodSummary(?Carbon $customStart, ?Carbon $customEnd): array
    {
        $now = now();
        $windows = [
            'today' => [
                'label' => 'Today',
                'sub' => $now->format('M j, Y'),
                'start' => $now->copy()->startOfDay(),
                'end' => $now->copy()->endOfDay(),
            ],
            'week' => [
                'label' => 'This Week',
                'sub' => $now->copy()->startOfWeek()->format('M j').' – '.$now->copy()->endOfWeek()->format('M j'),
                'start' => $now->copy()->startOfWeek(),
                'end' => $now->copy()->endOfWeek(),
            ],
            'month' => [
                'label' => 'This Month',
                'sub' => $now->format('F Y'),
                'start' => $now->copy()->startOfMonth(),
                'end' => $now->copy()->endOfMonth(),
            ],
            'year' => [
                'label' => 'This Year',
                'sub' => $now->format('Y'),
                'start' => $now->copy()->startOfYear(),
                'end' => $now->copy()->endOfYear(),
            ],
        ];

        $compute = function (Carbon $start, Carbon $end): array {
            $rows = DB::table('reports_table')
                ->whereBetween('report_submitted_at', [$start, $end])
                ->get();

            $total = 0;
            $met = 0;
            $missed = 0;
            $onTrack = 0;

            foreach ($rows as $row) {
                $sla = \App\Support\ReportSla::evaluate($row);
                if (in_array($sla['state'], ['paused', 'closed', 'unknown'], true)) {
                    continue;
                }
                $total++;
                if ($sla['state'] === 'met') {
                    $met++;
                } elseif (in_array($sla['state'], ['missed', 'breached'], true)) {
                    $missed++;
                } else {
                    $onTrack++;
                }
            }

            $evaluated = $met + $missed;

            return [
                'total' => $total,
                'met' => $met,
                'missed' => $missed,
                'on_track' => $onTrack,
                'compliance_pct' => $evaluated > 0 ? (int) round(($met / $evaluated) * 100) : null,
            ];
        };

        $out = [];
        foreach ($windows as $key => $meta) {
            $out[$key] = array_merge([
                'label' => $meta['label'],
                'sub' => $meta['sub'],
            ], $compute($meta['start'], $meta['end']));
        }

        if ($customStart && $customEnd) {
            $out['custom'] = array_merge([
                'label' => 'Selected Range',
                'sub' => $customStart->isSameDay($customEnd)
                    ? $customStart->format('M j, Y')
                    : $customStart->format('M j').' – '.$customEnd->format('M j, Y'),
            ], $compute($customStart, $customEnd));
        }

        return $out;
    }

    /**
     * @return list<array{
     *     user_id:int,
     *     name:string,
     *     role:string,
     *     total:int,
     *     met:int,
     *     missed:int,
     *     in_progress:int,
     *     paused:int,
     *     compliance_pct:?int,
     *     avg_resolution_label:string,
     *     rating:string,
     *     rating_class:string
     * }>
     */
    private function buildPersonnelSlaScorecard(?Carbon $start, ?Carbon $end, string $search = '', string $ratingFilter = 'all'): array
    {
        $query = DB::table('reports_table as r')
            ->leftJoin('users_table as u', 'u.user_id', '=', 'r.report_assigned_personnel_id')
            ->leftJoin('roles_table as rl', 'rl.role_id', '=', 'u.user_role_id')
            ->select([
                'r.*',
                'u.user_full_name as assigned_name',
                'rl.role_name as assigned_role',
            ]);

        if ($start && $end) {
            $query->whereBetween('r.report_submitted_at', [$start, $end]);
        } elseif ($start) {
            $query->where('r.report_submitted_at', '>=', $start);
        } elseif ($end) {
            $query->where('r.report_submitted_at', '<=', $end);
        }

        $reports = $query->get();

        // Seed all active maintenance personnel so even staff with 0 tickets in a period are visible.
        $buckets = [];
        $staff = DB::table('users_table as u')
            ->leftJoin('roles_table as rl', 'rl.role_id', '=', 'u.user_role_id')
            ->where(function ($q) {
                $q->whereRaw('LOWER(COALESCE(rl.role_name, "")) LIKE ?', ['%maintenance%'])
                    ->orWhereExists(function ($sub) {
                        $sub->select(DB::raw(1))
                            ->from('user_roles_table as ur')
                            ->join('roles_table as rl2', 'rl2.role_id', '=', 'ur.role_id')
                            ->whereColumn('ur.user_id', 'u.user_id')
                            ->whereRaw('LOWER(COALESCE(rl2.role_name, "")) LIKE ?', ['%maintenance%']);
                    });
            })
            ->orderBy('u.user_full_name')
            ->get(['u.user_id', 'u.user_full_name', 'rl.role_name as assigned_role']);

        foreach ($staff as $u) {
            $uid = (int) $u->user_id;
            $buckets[$uid] = [
                'user_id' => $uid,
                'name' => trim((string) ($u->user_full_name ?: 'Maintenance Staff')),
                'role' => trim((string) ($u->assigned_role ?: 'Maintenance Personnel')),
                'total' => 0,
                'met' => 0,
                'missed' => 0,
                'in_progress' => 0,
                'paused' => 0,
                'res_minutes_sum' => 0,
                'res_minutes_count' => 0,
            ];
        }

        foreach ($reports as $row) {
            $uid = (int) ($row->report_assigned_personnel_id ?? 0);
            if (! isset($buckets[$uid])) {
                $buckets[$uid] = [
                    'user_id' => $uid,
                    'name' => $uid > 0 ? trim((string) ($row->assigned_name ?: 'Staff #'.$uid)) : 'Unassigned Queue',
                    'role' => $uid > 0 ? trim((string) ($row->assigned_role ?: 'Maintenance')) : 'Not yet claimed',
                    'total' => 0,
                    'met' => 0,
                    'missed' => 0,
                    'in_progress' => 0,
                    'paused' => 0,
                    'res_minutes_sum' => 0,
                    'res_minutes_count' => 0,
                ];
            }

            $sla = \App\Support\ReportSla::evaluate($row);
            if ($sla['state'] === 'closed' || $sla['state'] === 'unknown') {
                continue;
            }
            if ($sla['state'] === 'paused') {
                $buckets[$uid]['paused']++;
                continue;
            }

            $buckets[$uid]['total']++;
            if ($sla['state'] === 'met') {
                $buckets[$uid]['met']++;
            } elseif (in_array($sla['state'], ['missed', 'breached'], true)) {
                $buckets[$uid]['missed']++;
            } else {
                $buckets[$uid]['in_progress']++;
            }

            if (($row->report_current_status ?? '') === 'Resolved' && $sla['submitted_at']) {
                $rawResolved = $row->report_resolved_at
                    ?? $row->report_date_resolved
                    ?? $row->report_updated_at
                    ?? $row->updated_at
                    ?? null;
                if ($rawResolved) {
                    try {
                        $resAt = Carbon::parse($rawResolved);
                        if ($resAt->gte($sla['submitted_at'])) {
                            $buckets[$uid]['res_minutes_sum'] += (int) $sla['submitted_at']->diffInMinutes($resAt);
                            $buckets[$uid]['res_minutes_count']++;
                        }
                    } catch (\Throwable $e) {
                        // ignore invalid timestamp
                    }
                }
            }
        }

        $result = [];
        foreach ($buckets as $b) {
            // Skip Unassigned if it has 0 tickets in this period
            if ($b['user_id'] === 0 && $b['total'] === 0) {
                continue;
            }

            $evaluated = $b['met'] + $b['missed'];
            $pct = $evaluated > 0 ? (int) round(($b['met'] / $evaluated) * 100) : null;

            if ($pct === null) {
                $rating = 'No Data';
                $ratingClass = 'bg-slate-100 text-slate-500';
            } elseif ($pct >= 90) {
                $rating = 'Excellent';
                $ratingClass = 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200/70';
            } elseif ($pct >= 75) {
                $rating = 'Good';
                $ratingClass = 'bg-blue-50 text-blue-700 ring-1 ring-blue-200/70';
            } elseif ($pct >= 50) {
                $rating = 'Needs Attention';
                $ratingClass = 'bg-amber-50 text-amber-800 ring-1 ring-amber-200/70';
            } else {
                $rating = 'Poor';
                $ratingClass = 'bg-rose-50 text-rose-700 ring-1 ring-rose-200/70';
            }

            $avgLabel = $b['res_minutes_count'] > 0
                ? \App\Support\ReportSla::formatMinutes((int) round($b['res_minutes_sum'] / $b['res_minutes_count']))
                : '—';

            if ($search !== '' && stripos($b['name'].' '.$b['role'], $search) === false) {
                continue;
            }
            if ($ratingFilter !== 'all' && $rating !== $ratingFilter) {
                continue;
            }

            $result[] = [
                'user_id' => $b['user_id'],
                'name' => $b['name'],
                'role' => $b['role'],
                'total' => $b['total'],
                'met' => $b['met'],
                'missed' => $b['missed'],
                'in_progress' => $b['in_progress'],
                'paused' => $b['paused'],
                'compliance_pct' => $pct,
                'avg_resolution_label' => $avgLabel,
                'rating' => $rating,
                'rating_class' => $ratingClass,
            ];
        }

        usort($result, function (array $a, array $b) {
            if ($a['user_id'] === 0) {
                return 1;
            }
            if ($b['user_id'] === 0) {
                return -1;
            }
            $byTotal = $b['total'] <=> $a['total'];

            return $byTotal !== 0 ? $byTotal : strcasecmp($a['name'], $b['name']);
        });

        return $result;
    }

    /*
    |--------------------------------------------------------------------------
    | INVENTORY ADDED SUMMARY REPORT (Today / Week / Month / Year / Range)
    |--------------------------------------------------------------------------
    */

    public function equipmentSummary(Request $request)
    {
        $dateWindow = $this->resolveBorrowingSummaryWindow($request);
        $period = $dateWindow['period'];
        $dateFrom = $dateWindow['dateFrom'];
        $dateTo = $dateWindow['dateTo'];
        $dateRangeLabel = $dateWindow['label'];

        $sourceFilter = trim((string) $request->query('source', 'all'));
        if (! in_array($sourceFilter, ['all', 'procurement', 'other'], true)) {
            $sourceFilter = 'all';
        }
        $search = trim((string) $request->query('search', ''));

        $dateExpr = $this->equipmentAddedDateExpr('e');
        $hasAcqCol = Schema::hasColumn('equipment_table', 'equipment_acquisition_source');
        $hasRrCol = Schema::hasColumn('equipment_table', 'equipment_receiving_report_item_id');

        $summaryReport = $this->buildEquipmentSummaryStats($dateWindow['start'], $dateWindow['end']);

        $query = DB::table('equipment_table as e')
            ->leftJoin('rooms_table as r', 'e.equipment_room_id', '=', 'r.room_id')
            ->leftJoin('equipment_categories_table as c', 'e.equipment_category_id', '=', 'c.equipment_category_id')
            ->when(
                Schema::hasColumn('equipment_table', 'equipment_is_archived'),
                fn ($q) => $q->where(fn ($inner) => $inner->where('e.equipment_is_archived', false)->orWhereNull('e.equipment_is_archived'))
            );

        if ($dateWindow['start'] && $dateWindow['end']) {
            $query->whereBetween(DB::raw($dateExpr), [$dateWindow['start']->toDateTimeString(), $dateWindow['end']->toDateTimeString()]);
        } elseif ($dateWindow['start']) {
            $query->where(DB::raw($dateExpr), '>=', $dateWindow['start']->toDateTimeString());
        } elseif ($dateWindow['end']) {
            $query->where(DB::raw($dateExpr), '<=', $dateWindow['end']->toDateTimeString());
        }

        if ($sourceFilter === 'procurement') {
            $query->where(function ($q) use ($hasAcqCol, $hasRrCol) {
                if ($hasAcqCol) {
                    $q->whereRaw('LOWER(TRIM(COALESCE(e.equipment_acquisition_source, ""))) = ?', ['procurement']);
                }
                if ($hasRrCol) {
                    $q->orWhere('e.equipment_receiving_report_item_id', '>', 0);
                }
            });
        } elseif ($sourceFilter === 'other') {
            if ($hasAcqCol) {
                $query->whereRaw('LOWER(TRIM(COALESCE(e.equipment_acquisition_source, ""))) != ?', ['procurement']);
            }
            if ($hasRrCol) {
                $query->where(function ($q) {
                    $q->whereNull('e.equipment_receiving_report_item_id')
                        ->orWhere('e.equipment_receiving_report_item_id', '<=', 0);
                });
            }
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($q) use ($like) {
                $q->where('e.equipment_name', 'like', $like)
                    ->orWhere('e.equipment_asset_tag', 'like', $like)
                    ->orWhere('e.equipment_brand_name', 'like', $like)
                    ->orWhere('e.equipment_serial_number', 'like', $like)
                    ->orWhere('r.room_name', 'like', $like)
                    ->orWhere('c.equipment_category_name', 'like', $like);
            });
        }

        $records = $query
            ->select([
                'e.*',
                'r.room_name',
                'c.equipment_category_name as category_name',
                DB::raw($dateExpr.' as added_at_resolved'),
            ])
            ->orderByDesc(DB::raw($dateExpr))
            ->orderByDesc('e.equipment_id')
            ->paginate(8)
            ->withQueryString();

        return view('admin.equipment.summary', compact(
            'summaryReport',
            'records',
            'period',
            'dateFrom',
            'dateTo',
            'dateRangeLabel',
            'sourceFilter',
            'search'
        ));
    }

    public function exportEquipmentSummaryPdf(Request $request)
    {
        $dateWindow = $this->resolveBorrowingSummaryWindow($request);
        $sourceFilter = trim((string) $request->query('source', 'all'));
        $search = trim((string) $request->query('search', ''));
        $dateExpr = $this->equipmentAddedDateExpr('e');
        $hasAcqCol = Schema::hasColumn('equipment_table', 'equipment_acquisition_source');
        $hasRrCol = Schema::hasColumn('equipment_table', 'equipment_receiving_report_item_id');

        $query = DB::table('equipment_table as e')
            ->leftJoin('rooms_table as r', 'e.equipment_room_id', '=', 'r.room_id')
            ->leftJoin('equipment_categories_table as c', 'e.equipment_category_id', '=', 'c.equipment_category_id')
            ->when(
                Schema::hasColumn('equipment_table', 'equipment_is_archived'),
                fn ($q) => $q->where(fn ($inner) => $inner->where('e.equipment_is_archived', false)->orWhereNull('e.equipment_is_archived'))
            );

        if ($dateWindow['start'] && $dateWindow['end']) {
            $query->whereBetween(DB::raw($dateExpr), [$dateWindow['start']->toDateTimeString(), $dateWindow['end']->toDateTimeString()]);
        } elseif ($dateWindow['start']) {
            $query->where(DB::raw($dateExpr), '>=', $dateWindow['start']->toDateTimeString());
        } elseif ($dateWindow['end']) {
            $query->where(DB::raw($dateExpr), '<=', $dateWindow['end']->toDateTimeString());
        }

        if ($sourceFilter === 'procurement') {
            $query->where(function ($q) use ($hasAcqCol, $hasRrCol) {
                if ($hasAcqCol) {
                    $q->whereRaw('LOWER(TRIM(COALESCE(e.equipment_acquisition_source, ""))) = ?', ['procurement']);
                }
                if ($hasRrCol) {
                    $q->orWhere('e.equipment_receiving_report_item_id', '>', 0);
                }
            });
        } elseif ($sourceFilter === 'other') {
            if ($hasAcqCol) {
                $query->whereRaw('LOWER(TRIM(COALESCE(e.equipment_acquisition_source, ""))) != ?', ['procurement']);
            }
            if ($hasRrCol) {
                $query->where(function ($q) {
                    $q->whereNull('e.equipment_receiving_report_item_id')
                        ->orWhere('e.equipment_receiving_report_item_id', '<=', 0);
                });
            }
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($q) use ($like) {
                $q->where('e.equipment_name', 'like', $like)
                    ->orWhere('e.equipment_asset_tag', 'like', $like)
                    ->orWhere('r.room_name', 'like', $like)
                    ->orWhere('c.equipment_category_name', 'like', $like);
            });
        }

        $rows = $query
            ->select([
                'e.equipment_name',
                'e.equipment_asset_tag',
                'e.equipment_quantity',
                'e.equipment_purchase_cost',
                'e.equipment_acquisition_source',
                'r.room_name',
                'c.equipment_category_name as category_name',
                DB::raw($dateExpr.' as added_at_resolved'),
            ])
            ->orderByDesc(DB::raw($dateExpr))
            ->limit(1000)
            ->get()
            ->map(function ($row) {
                $qty = max(1, (int) ($row->equipment_quantity ?? 1));
                $cost = (float) ($row->equipment_purchase_cost ?? 0);

                return [
                    trim(($row->equipment_name ?: 'Equipment').($row->equipment_asset_tag ? ' ('.$row->equipment_asset_tag.')' : '')),
                    (string) ($row->category_name ?: '—'),
                    (string) ($row->equipment_acquisition_source ?: 'Direct / Existing'),
                    (string) ($row->room_name ?: '—'),
                    (string) $qty,
                    $cost > 0 ? ('₱'.number_format($cost * $qty, 2)) : '—',
                    $row->added_at_resolved ? \App\Support\TablePdfExport::date($row->added_at_resolved) : '—',
                ];
            })
            ->all();

        $subtitle = $dateWindow['label'] !== '' ? $dateWindow['label'] : 'All Time';

        return \App\Support\TablePdfExport::download(
            'Inventory Added Summary — '.$subtitle,
            ['Equipment', 'Category', 'Source', 'Location', 'Qty', 'Total Cost', 'Date Added'],
            $rows,
            'inventory-added-summary-'.now()->format('Ymd-His').'.pdf'
        );
    }

    private function equipmentAddedDateExpr(string $alias = 'equipment_table'): string
    {
        $hasAcqDate = Schema::hasColumn('equipment_table', 'equipment_acquired_date');
        $hasCreatedAt = Schema::hasColumn('equipment_table', 'equipment_created_at');
        if ($hasAcqDate && $hasCreatedAt) {
            return "COALESCE({$alias}.equipment_acquired_date, {$alias}.equipment_created_at)";
        }
        if ($hasAcqDate) {
            return "{$alias}.equipment_acquired_date";
        }
        if ($hasCreatedAt) {
            return "{$alias}.equipment_created_at";
        }

        return "{$alias}.created_at";
    }

    /**
     * @return array<string, array{label:string,sub:string,units:int,records:int,procurement:int,other:int,value:float}>
     */
    private function buildEquipmentSummaryStats(?Carbon $customStart, ?Carbon $customEnd): array
    {
        $now = now();
        $windows = [
            'today' => [
                'label' => 'Today',
                'sub' => $now->format('M j, Y'),
                'start' => $now->copy()->startOfDay(),
                'end' => $now->copy()->endOfDay(),
            ],
            'week' => [
                'label' => 'This Week',
                'sub' => $now->copy()->startOfWeek()->format('M j').' – '.$now->copy()->endOfWeek()->format('M j'),
                'start' => $now->copy()->startOfWeek(),
                'end' => $now->copy()->endOfWeek(),
            ],
            'month' => [
                'label' => 'This Month',
                'sub' => $now->format('F Y'),
                'start' => $now->copy()->startOfMonth(),
                'end' => $now->copy()->endOfMonth(),
            ],
            'year' => [
                'label' => 'This Year',
                'sub' => $now->format('Y'),
                'start' => $now->copy()->startOfYear(),
                'end' => $now->copy()->endOfYear(),
            ],
        ];

        $dateExpr = $this->equipmentAddedDateExpr('e');
        $hasArchived = Schema::hasColumn('equipment_table', 'equipment_is_archived');
        $hasAcqCol = Schema::hasColumn('equipment_table', 'equipment_acquisition_source');
        $hasRrCol = Schema::hasColumn('equipment_table', 'equipment_receiving_report_item_id');

        $compute = function (Carbon $start, Carbon $end) use ($dateExpr, $hasArchived, $hasAcqCol, $hasRrCol): array {
            $cols = ['e.equipment_quantity', 'e.equipment_purchase_cost'];
            if ($hasAcqCol) {
                $cols[] = 'e.equipment_acquisition_source';
            }
            if ($hasRrCol) {
                $cols[] = 'e.equipment_receiving_report_item_id';
            }

            $rows = DB::table('equipment_table as e')
                ->when($hasArchived, fn ($q) => $q->where(fn ($inner) => $inner->where('e.equipment_is_archived', false)->orWhereNull('e.equipment_is_archived')))
                ->whereBetween(DB::raw($dateExpr), [$start->toDateTimeString(), $end->toDateTimeString()])
                ->get($cols);

            $units = 0;
            $records = 0;
            $procurement = 0;
            $other = 0;
            $value = 0.0;

            foreach ($rows as $r) {
                $qty = max(1, (int) ($r->equipment_quantity ?? 1));
                $isProc = ($hasRrCol && (int) ($r->equipment_receiving_report_item_id ?? 0) > 0)
                    || ($hasAcqCol && strtolower(trim((string) ($r->equipment_acquisition_source ?? ''))) === 'procurement');
                $units += $qty;
                $records++;
                if ($isProc) {
                    $procurement += $qty;
                } else {
                    $other += $qty;
                }
                $value += ((float) ($r->equipment_purchase_cost ?? 0)) * $qty;
            }

            return [
                'units' => $units,
                'records' => $records,
                'procurement' => $procurement,
                'other' => $other,
                'value' => round($value, 2),
            ];
        };

        $out = [];
        foreach ($windows as $key => $meta) {
            $out[$key] = array_merge([
                'label' => $meta['label'],
                'sub' => $meta['sub'],
            ], $compute($meta['start'], $meta['end']));
        }

        if ($customStart && $customEnd) {
            $out['custom'] = array_merge([
                'label' => 'Selected Range',
                'sub' => $customStart->isSameDay($customEnd)
                    ? $customStart->format('M j, Y')
                    : $customStart->format('M j').' – '.$customEnd->format('M j, Y'),
            ], $compute($customStart, $customEnd));
        }

        return $out;
    }

    /*
    |--------------------------------------------------------------------------
    | BORROWING RETURN SUMMARY REPORT (Good / Damaged / Missing)
    |--------------------------------------------------------------------------
    */

    public function borrowingSummary(Request $request)
    {
        $dateWindow = $this->resolveBorrowingSummaryWindow($request);
        $period = $dateWindow['period'];
        $dateFrom = $dateWindow['dateFrom'];
        $dateTo = $dateWindow['dateTo'];
        $dateRangeLabel = $dateWindow['label'];

        $conditionFilter = trim((string) $request->query('condition', 'all'));
        if (! in_array($conditionFilter, ['all', 'Good', 'Damaged', 'Missing'], true)) {
            $conditionFilter = 'all';
        }
        $search = trim((string) $request->query('search', ''));

        $summaryReport = $this->buildBorrowingSummaryStats($dateWindow['start'], $dateWindow['end']);

        $query = DB::table('borrowing_records_table as b')
            ->leftJoin('equipment_table as e', 'b.borrowing_equipment_id', '=', 'e.equipment_id')
            ->leftJoin('rooms_table as from_room', 'from_room.room_id', '=', 'b.borrowing_from_room_id')
            ->leftJoin('rooms_table as to_room', 'to_room.room_id', '=', 'b.borrowing_returned_to_room_id')
            ->leftJoin('users_table as returned_by', 'returned_by.user_id', '=', 'b.borrowing_returned_by')
            ->where('b.borrowing_status', 'Returned');

        if ($dateWindow['start'] && $dateWindow['end']) {
            $query->whereBetween('b.borrowing_actual_return_date', [$dateWindow['start'], $dateWindow['end']]);
        } elseif ($dateWindow['start']) {
            $query->where('b.borrowing_actual_return_date', '>=', $dateWindow['start']);
        } elseif ($dateWindow['end']) {
            $query->where('b.borrowing_actual_return_date', '<=', $dateWindow['end']);
        }

        if ($conditionFilter === 'Good') {
            $query->where(function ($q) {
                $q->where('b.borrowing_return_condition', 'Good')
                    ->orWhereNull('b.borrowing_return_condition')
                    ->orWhere('b.borrowing_return_condition', '');
            });
        } elseif (in_array($conditionFilter, ['Damaged', 'Missing'], true)) {
            $query->where('b.borrowing_return_condition', $conditionFilter);
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($q) use ($like) {
                $q->where('e.equipment_name', 'like', $like)
                    ->orWhere('e.equipment_asset_tag', 'like', $like)
                    ->orWhere('b.borrowing_borrower_name', 'like', $like)
                    ->orWhere('b.borrowing_borrower_department', 'like', $like)
                    ->orWhere('b.borrowing_transaction_no', 'like', $like);
            });
        }

        $records = $query
            ->select([
                'b.*',
                'e.equipment_name',
                'e.equipment_asset_tag',
                'from_room.room_name as borrowed_from_room_name',
                'to_room.room_name as returned_to_room_name',
                'returned_by.user_full_name as returned_by_name',
            ])
            ->orderByDesc('b.borrowing_actual_return_date')
            ->orderByDesc('b.borrowing_record_id')
            ->paginate(8)
            ->withQueryString();

        return view('admin.borrowing.summary', compact(
            'summaryReport',
            'records',
            'period',
            'dateFrom',
            'dateTo',
            'dateRangeLabel',
            'conditionFilter',
            'search'
        ));
    }

    public function exportBorrowingSummaryPdf(Request $request)
    {
        $dateWindow = $this->resolveBorrowingSummaryWindow($request);
        $conditionFilter = trim((string) $request->query('condition', 'all'));
        $search = trim((string) $request->query('search', ''));

        $query = DB::table('borrowing_records_table as b')
            ->leftJoin('equipment_table as e', 'b.borrowing_equipment_id', '=', 'e.equipment_id')
            ->leftJoin('rooms_table as to_room', 'to_room.room_id', '=', 'b.borrowing_returned_to_room_id')
            ->where('b.borrowing_status', 'Returned');

        if ($dateWindow['start'] && $dateWindow['end']) {
            $query->whereBetween('b.borrowing_actual_return_date', [$dateWindow['start'], $dateWindow['end']]);
        } elseif ($dateWindow['start']) {
            $query->where('b.borrowing_actual_return_date', '>=', $dateWindow['start']);
        } elseif ($dateWindow['end']) {
            $query->where('b.borrowing_actual_return_date', '<=', $dateWindow['end']);
        }

        if ($conditionFilter === 'Good') {
            $query->where(function ($q) {
                $q->where('b.borrowing_return_condition', 'Good')
                    ->orWhereNull('b.borrowing_return_condition')
                    ->orWhere('b.borrowing_return_condition', '');
            });
        } elseif (in_array($conditionFilter, ['Damaged', 'Missing'], true)) {
            $query->where('b.borrowing_return_condition', $conditionFilter);
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($q) use ($like) {
                $q->where('e.equipment_name', 'like', $like)
                    ->orWhere('e.equipment_asset_tag', 'like', $like)
                    ->orWhere('b.borrowing_borrower_name', 'like', $like)
                    ->orWhere('b.borrowing_transaction_no', 'like', $like);
            });
        }

        $rows = $query
            ->select([
                'b.borrowing_transaction_no',
                'b.borrowing_borrower_name',
                'b.borrowing_quantity',
                'b.borrowing_return_condition',
                'b.borrowing_actual_return_date',
                'b.borrowing_late_fee',
                'b.borrowing_damage_fee',
                'e.equipment_name',
                'e.equipment_asset_tag',
                'to_room.room_name as returned_to_room_name',
            ])
            ->orderByDesc('b.borrowing_actual_return_date')
            ->limit(1000)
            ->get()
            ->map(function ($row) {
                $cond = trim((string) ($row->borrowing_return_condition ?? '')) ?: 'Good';
                $fine = round((float) ($row->borrowing_late_fee ?? 0) + (float) ($row->borrowing_damage_fee ?? 0), 2);

                return [
                    (string) ($row->borrowing_transaction_no ?: '—'),
                    trim(($row->equipment_name ?: 'Equipment').($row->equipment_asset_tag ? ' ('.$row->equipment_asset_tag.')' : '')),
                    (string) ($row->borrowing_borrower_name ?: '—'),
                    (string) max(1, (int) ($row->borrowing_quantity ?? 1)),
                    $cond,
                    $row->borrowing_actual_return_date ? \App\Support\TablePdfExport::date($row->borrowing_actual_return_date) : '—',
                    $fine > 0 ? ('₱'.number_format($fine, 2)) : '—',
                ];
            })
            ->all();

        $subtitle = $dateWindow['label'] !== '' ? $dateWindow['label'] : 'All Time';

        return \App\Support\TablePdfExport::download(
            'Borrowing Return Summary — '.$subtitle,
            ['Slip #', 'Equipment', 'Borrower', 'Qty', 'Condition', 'Returned On', 'Fine'],
            $rows,
            'borrowing-return-summary-'.now()->format('Ymd-His').'.pdf'
        );
    }

    /**
     * @return array{period:string,dateFrom:string,dateTo:string,start:?Carbon,end:?Carbon,label:string}
     */
    private function resolveBorrowingSummaryWindow(Request $request): array
    {
        $period = trim((string) $request->query('period', ''));
        if (! in_array($period, ['today', 'week', 'month', 'year', 'custom'], true)) {
            $period = '';
        }

        $dateFrom = trim((string) $request->query('date_from', ''));
        $dateTo = trim((string) $request->query('date_to', ''));
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $dateFrom = '';
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $dateTo = '';
        }
        if ($dateFrom !== '' || $dateTo !== '') {
            $period = 'custom';
        }
        if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        $now = now();
        $start = null;
        $end = null;
        $label = '';

        if ($period === 'today') {
            $start = $now->copy()->startOfDay();
            $end = $now->copy()->endOfDay();
            $label = 'Today · '.$now->format('M j, Y');
        } elseif ($period === 'week') {
            $start = $now->copy()->startOfWeek();
            $end = $now->copy()->endOfWeek();
            $label = 'This Week · '.$start->format('M j').' – '.$end->format('M j, Y');
        } elseif ($period === 'month') {
            $start = $now->copy()->startOfMonth();
            $end = $now->copy()->endOfMonth();
            $label = 'This Month · '.$now->format('F Y');
        } elseif ($period === 'year') {
            $start = $now->copy()->startOfYear();
            $end = $now->copy()->endOfYear();
            $label = 'This Year · '.$now->format('Y');
        } elseif ($period === 'custom') {
            $start = $dateFrom !== '' ? Carbon::parse($dateFrom)->startOfDay() : null;
            $end = $dateTo !== '' ? Carbon::parse($dateTo)->endOfDay() : ($start ? $start->copy()->endOfDay() : null);
            if ($start && $end) {
                $label = $start->isSameDay($end)
                    ? $start->format('M j, Y')
                    : ($start->year === $end->year
                        ? $start->format('M j').' – '.$end->format('M j, Y')
                        : $start->format('M j, Y').' – '.$end->format('M j, Y'));
            } elseif ($start) {
                $label = 'From '.$start->format('M j, Y');
            } elseif ($end) {
                $label = 'Up to '.$end->format('M j, Y');
            }
        }

        return [
            'period' => $period,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'start' => $start,
            'end' => $end,
            'label' => $label,
        ];
    }

    /**
     * @return array<string, array{label:string,sub:string,total:int,good:int,damaged:int,missing:int,fines:float}>
     */
    private function buildBorrowingSummaryStats(?Carbon $customStart, ?Carbon $customEnd): array
    {
        $now = now();
        $windows = [
            'today' => [
                'label' => 'Today',
                'sub' => $now->format('M j, Y'),
                'start' => $now->copy()->startOfDay(),
                'end' => $now->copy()->endOfDay(),
            ],
            'week' => [
                'label' => 'This Week',
                'sub' => $now->copy()->startOfWeek()->format('M j').' – '.$now->copy()->endOfWeek()->format('M j'),
                'start' => $now->copy()->startOfWeek(),
                'end' => $now->copy()->endOfWeek(),
            ],
            'month' => [
                'label' => 'This Month',
                'sub' => $now->format('F Y'),
                'start' => $now->copy()->startOfMonth(),
                'end' => $now->copy()->endOfMonth(),
            ],
            'year' => [
                'label' => 'This Year',
                'sub' => $now->format('Y'),
                'start' => $now->copy()->startOfYear(),
                'end' => $now->copy()->endOfYear(),
            ],
        ];

        $compute = function (Carbon $start, Carbon $end): array {
            $rows = DB::table('borrowing_records_table')
                ->where('borrowing_status', 'Returned')
                ->whereBetween('borrowing_actual_return_date', [$start, $end])
                ->get(['borrowing_quantity', 'borrowing_return_condition', 'borrowing_late_fee', 'borrowing_damage_fee']);

            $good = 0;
            $damaged = 0;
            $missing = 0;
            $fines = 0.0;

            foreach ($rows as $r) {
                $qty = max(1, (int) ($r->borrowing_quantity ?? 1));
                $cond = trim((string) ($r->borrowing_return_condition ?? ''));
                if ($cond === 'Damaged') {
                    $damaged += $qty;
                } elseif ($cond === 'Missing') {
                    $missing += $qty;
                } else {
                    $good += $qty;
                }
                $fines += (float) ($r->borrowing_late_fee ?? 0) + (float) ($r->borrowing_damage_fee ?? 0);
            }

            return [
                'total' => $good + $damaged + $missing,
                'good' => $good,
                'damaged' => $damaged,
                'missing' => $missing,
                'fines' => round($fines, 2),
            ];
        };

        $out = [];
        foreach ($windows as $key => $meta) {
            $out[$key] = array_merge([
                'label' => $meta['label'],
                'sub' => $meta['sub'],
            ], $compute($meta['start'], $meta['end']));
        }

        if ($customStart && $customEnd) {
            $out['custom'] = array_merge([
                'label' => 'Selected Range',
                'sub' => $customStart->isSameDay($customEnd)
                    ? $customStart->format('M j, Y')
                    : $customStart->format('M j').' – '.$customEnd->format('M j, Y'),
            ], $compute($customStart, $customEnd));
        }

        return $out;
    }

    /*
    |--------------------------------------------------------------------------
    | BORROWING LIST - BORROWING MODULE - E 2.4
    |--------------------------------------------------------------------------
    */

    public function borrowing(Request $request)
    {
        // =====================================================
        // UPDATE OVERDUE BORROWING RECORDS
        // =====================================================

        DB::table('borrowing_records_table')

            ->where(
                'borrowing_status',
                'Borrowed'
            )

            ->whereNotNull(
                'borrowing_expected_return_date'
            )

            ->where(
                'borrowing_expected_return_date',
                '<',
                now()
            )

            ->update([

                'borrowing_status' => 'Overdue',

            ]);


        // =====================================================
        // GET BORROWING RECORDS
        // =====================================================

        // =====================================================
        // BUILD BORROWING RECORDS QUERY
        // SEARCH AND FILTERS ARE APPLIED BEFORE PAGINATION
        // =====================================================

        $showArchived = $request->boolean('archived');

        $hasRrUnitCostJoin = Schema::hasTable('receiving_report_items_table')
            && Schema::hasColumn('equipment_table', 'equipment_receiving_report_item_id')
            && Schema::hasColumn('receiving_report_items_table', 'unit_cost');
        $hasAcqSourceCol = Schema::hasColumn('equipment_table', 'equipment_acquisition_source');
        $hasRrItemCol = Schema::hasColumn('equipment_table', 'equipment_receiving_report_item_id');
        $hasDecidedByCol = Schema::hasColumn('borrowing_records_table', 'borrowing_decided_by');
        $hasReleasedByCol = Schema::hasColumn('borrowing_records_table', 'borrowing_released_by');

        $query = DB::table('borrowing_records_table')

            ->leftJoin(
                'equipment_table',
                'borrowing_records_table.borrowing_equipment_id',
                '=',
                'equipment_table.equipment_id'
            )

            ->leftJoin('rooms_table as borrow_from_room', 'borrow_from_room.room_id', '=', 'borrowing_records_table.borrowing_from_room_id')
            ->leftJoin('rooms_table as borrow_return_room', 'borrow_return_room.room_id', '=', 'borrowing_records_table.borrowing_returned_to_room_id')
            ->leftJoin('users_table as borrow_returned_by', 'borrow_returned_by.user_id', '=', 'borrowing_records_table.borrowing_returned_by')
            ->when($hasDecidedByCol, function ($q) {
                $q->leftJoin('users_table as borrow_decided_by', 'borrow_decided_by.user_id', '=', 'borrowing_records_table.borrowing_decided_by');
            })
            ->when($hasReleasedByCol, function ($q) {
                $q->leftJoin('users_table as borrow_released_by', 'borrow_released_by.user_id', '=', 'borrowing_records_table.borrowing_released_by');
            })
            ->when($hasRrUnitCostJoin, function ($q) {
                $q->leftJoin(
                    'receiving_report_items_table as rr_item',
                    'rr_item.receiving_report_item_id',
                    '=',
                    'equipment_table.equipment_receiving_report_item_id'
                );
            })
            ->select(array_filter([
                'borrowing_records_table.*',
                'equipment_table.equipment_name',
                'equipment_table.equipment_asset_tag',
                'equipment_table.equipment_serial_number',
                'equipment_table.equipment_brand_name',
                'equipment_table.equipment_model',
                'equipment_table.equipment_tracking_mode',
                'equipment_table.equipment_purchase_cost',
                $hasAcqSourceCol ? 'equipment_table.equipment_acquisition_source' : null,
                $hasRrItemCol ? 'equipment_table.equipment_receiving_report_item_id' : null,
                $hasRrUnitCostJoin
                    ? DB::raw('COALESCE(NULLIF(equipment_table.equipment_purchase_cost, 0), NULLIF(rr_item.unit_cost, 0), 0) as resolved_unit_cost')
                    : DB::raw('COALESCE(equipment_table.equipment_purchase_cost, 0) as resolved_unit_cost'),
                'borrow_from_room.room_name as borrowed_from_room_name',
                'borrow_return_room.room_name as returned_to_room_name',
                'borrow_returned_by.user_full_name as returned_by_name',
                $hasDecidedByCol ? 'borrow_decided_by.user_full_name as decided_by_name' : null,
                $hasReleasedByCol ? 'borrow_released_by.user_full_name as released_by_name' : null,
            ]));

        if (Schema::hasColumn('borrowing_records_table', 'borrowing_is_archived')) {
            if ($showArchived) {
                $query->where('borrowing_records_table.borrowing_is_archived', true);
            } else {
                $query->where(function ($q) {
                    $q->where('borrowing_records_table.borrowing_is_archived', false)
                        ->orWhereNull('borrowing_records_table.borrowing_is_archived');
                });
            }
        }

        $recordId = max(0, (int) $request->query('record', 0));
        $attentionFocus = null;

        if ($recordId > 0) {
            $record = (clone $query)->where('borrowing_records_table.borrowing_record_id', $recordId)->first();
            $query->where('borrowing_records_table.borrowing_record_id', $recordId);
            $request->query->remove('search');
            $request->query->remove('status');
            $attentionFocus = \App\Support\RecordFocus::make(
                $record ? trim(($record->equipment_name ?: 'Equipment').' · '.($record->borrowing_borrower_name ?: 'Borrower')) : 'Borrowing #'.$recordId,
                route('admin.borrowing.index'),
                'borrowing record'
            );
        } else {
            $attentionFocus = $this->reminderFocus($request, 'borrowing', ['status']);
        }

        if ($attentionFocus && $recordId === 0) {
            MaintenanceAttentionSummary::scopeOverdueBorrowings($query);
        }


        // =====================================================
        // SEARCH FILTER
        // SEARCHES ALL BORROWING RECORDS
        // =====================================================

        if ($request->filled('search')) {

            $query->where(function ($q) use ($request) {

                $q->where(
                    'equipment_table.equipment_name',
                    'LIKE',
                    '%' . $request->search . '%'
                )

                ->orWhere(
                    'borrowing_records_table.borrowing_borrower_name',
                    'LIKE',
                    '%' . $request->search . '%'
                )

                ->orWhere(
                    'borrowing_records_table.borrowing_borrower_department',
                    'LIKE',
                    '%' . $request->search . '%'
                )

                ->orWhere(
                    'borrowing_records_table.borrowing_authorized_by',
                    'LIKE',
                    '%' . $request->search . '%'
                );

                if (Schema::hasColumn('borrowing_records_table', 'borrowing_transaction_no')) {
                    $q->orWhere(
                        'borrowing_records_table.borrowing_transaction_no',
                        'LIKE',
                        '%' . $request->search . '%'
                    );
                }

                if (Schema::hasColumn('borrowing_records_table', 'borrowing_event_name')) {
                    $q->orWhere(
                        'borrowing_records_table.borrowing_event_name',
                        'LIKE',
                        '%' . $request->search . '%'
                    )
                    ->orWhere(
                        'borrowing_records_table.borrowing_event_location',
                        'LIKE',
                        '%' . $request->search . '%'
                    );
                }

            });

        }


        // =====================================================
        // STATUS FILTER
        // =====================================================

        if ($request->filled('status')) {

            $query->where(
                'borrowing_records_table.borrowing_status',
                $request->status
            );

        }

        // =====================================================
        // SOURCE FILTER (admin desk vs online teacher request)
        // =====================================================

        $sourceFilter = trim((string) $request->query('source', ''));
        if (
            $sourceFilter !== ''
            && Schema::hasColumn('borrowing_records_table', 'borrowing_source')
            && in_array($sourceFilter, ['online', 'admin'], true)
        ) {
            $query->where(
                'borrowing_records_table.borrowing_source',
                $sourceFilter
            );
        }

        // =====================================================
        // BORROWER FILTER
        // =====================================================

        $borrowerFilter = trim((string) $request->query('borrower', ''));
        if ($borrowerFilter !== '') {
            $query->where(
                'borrowing_records_table.borrowing_borrower_name',
                $borrowerFilter
            );
        }

        $slipFilter = trim((string) $request->query('slip', ''));
        if (
            $slipFilter !== ''
            && Schema::hasColumn('borrowing_records_table', 'borrowing_transaction_no')
        ) {
            $query->where(
                'borrowing_records_table.borrowing_transaction_no',
                $slipFilter
            );
        }

        // =====================================================
        // BORROW DATE RANGE FILTER
        // =====================================================

        $dateFrom = trim((string) $request->query('date_from', ''));
        $dateTo = trim((string) $request->query('date_to', ''));
        if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $query->whereDate('borrowing_records_table.borrowing_date', '>=', $dateFrom);
        }
        if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $query->whereDate('borrowing_records_table.borrowing_date', '<=', $dateTo);
        }

        $borrowers = DB::table('borrowing_records_table')
            ->whereNotNull('borrowing_borrower_name')
            ->where('borrowing_borrower_name', '!=', '')
            ->distinct()
            ->orderBy('borrowing_borrower_name')
            ->pluck('borrowing_borrower_name');

        // Open / overdue counts per borrower — used for preventive caution UI.
        $borrowerCautions = DB::table('borrowing_records_table')
            ->select(
                'borrowing_borrower_name',
                DB::raw("SUM(CASE WHEN borrowing_status = 'Overdue' THEN 1 ELSE 0 END) as overdue_count"),
                DB::raw("SUM(CASE WHEN borrowing_status IN ('Borrowed', 'Overdue') THEN 1 ELSE 0 END) as open_count")
            )
            ->whereNotNull('borrowing_borrower_name')
            ->where('borrowing_borrower_name', '!=', '')
            ->whereIn('borrowing_status', ['Borrowed', 'Overdue'])
            ->groupBy('borrowing_borrower_name')
            ->get()
            ->mapWithKeys(function ($row) {
                $name = trim((string) $row->borrowing_borrower_name);

                return [$name => [
                    'overdue' => (int) $row->overdue_count,
                    'open' => (int) $row->open_count,
                ]];
            })
            ->all();


        // =====================================================
        // PAGINATE FILTERED BORROWING RECORDS
        // Group by slip when viewing the main table so every page
        // displays 8 distinct slips and multi-item slips never split
        // across pages.
        // =====================================================

        $hasTransactionNoCol = Schema::hasColumn('borrowing_records_table', 'borrowing_transaction_no');
        $groupBySlip = $hasTransactionNoCol && $recordId === 0 && $slipFilter === '';

        if ($groupBySlip) {
            $slipGroupExpr = "COALESCE(NULLIF(TRIM(borrowing_records_table.borrowing_transaction_no), ''), CONCAT('REC#', borrowing_records_table.borrowing_record_id))";

            $groupedSub = (clone $query)
                ->select([
                    DB::raw("{$slipGroupExpr} as slip_group_key"),
                    DB::raw('MIN(borrowing_records_table.borrowing_record_id) as primary_record_id'),
                    DB::raw('MAX(borrowing_records_table.borrowing_created_at) as latest_created_at'),
                    DB::raw('MAX(borrowing_records_table.borrowing_record_id) as latest_record_id'),
                ])
                ->groupBy(DB::raw($slipGroupExpr));

            $borrowings = DB::query()
                ->fromSub($groupedSub, 'grouped_slips')
                ->orderByDesc('latest_created_at')
                ->orderByDesc('latest_record_id')
                ->paginate(8)
                ->withQueryString();

            $pagePrimaryIds = collect($borrowings->items())
                ->pluck('primary_record_id')
                ->map(fn ($id) => (int) $id)
                ->filter()
                ->values();

            if ($pagePrimaryIds->isNotEmpty()) {
                $rowsById = (clone $query)
                    ->whereIn('borrowing_records_table.borrowing_record_id', $pagePrimaryIds->all())
                    ->get()
                    ->keyBy('borrowing_record_id');

                $orderedRows = $pagePrimaryIds
                    ->map(fn (int $id) => $rowsById->get($id))
                    ->filter()
                    ->values();

                $borrowings->setCollection($orderedRows);
            } else {
                $borrowings->setCollection(collect());
            }
        } else {
            $borrowings = $query
                ->orderBy('borrowing_records_table.borrowing_created_at', 'desc')
                ->orderBy('borrowing_records_table.borrowing_record_id', 'desc')
                ->paginate(8)
                ->withQueryString();
        }

        // Attach sibling equipment for multi-item slips shown on this page.
        if ($hasTransactionNoCol && $recordId === 0) {
            $pageSlipNos = collect($borrowings->items())
                ->map(fn ($row) => trim((string) ($row->borrowing_transaction_no ?? '')))
                ->filter()
                ->unique()
                ->values();

            $slipItemsByNo = collect();
            if ($pageSlipNos->isNotEmpty()) {
                $slipItemsByNo = DB::table('borrowing_records_table')
                    ->leftJoin(
                        'equipment_table',
                        'borrowing_records_table.borrowing_equipment_id',
                        '=',
                        'equipment_table.equipment_id'
                    )
                    ->leftJoin('rooms_table as borrow_from_room', 'borrow_from_room.room_id', '=', 'borrowing_records_table.borrowing_from_room_id')
                    ->leftJoin('rooms_table as borrow_return_room', 'borrow_return_room.room_id', '=', 'borrowing_records_table.borrowing_returned_to_room_id')
                    ->leftJoin('users_table as borrow_returned_by', 'borrow_returned_by.user_id', '=', 'borrowing_records_table.borrowing_returned_by')
                    ->when($hasDecidedByCol, function ($q) {
                        $q->leftJoin('users_table as borrow_decided_by', 'borrow_decided_by.user_id', '=', 'borrowing_records_table.borrowing_decided_by');
                    })
                    ->when($hasReleasedByCol, function ($q) {
                        $q->leftJoin('users_table as borrow_released_by', 'borrow_released_by.user_id', '=', 'borrowing_records_table.borrowing_released_by');
                    })
                    ->when($hasRrUnitCostJoin, function ($q) {
                        $q->leftJoin(
                            'receiving_report_items_table as rr_item',
                            'rr_item.receiving_report_item_id',
                            '=',
                            'equipment_table.equipment_receiving_report_item_id'
                        );
                    })
                    ->whereIn('borrowing_records_table.borrowing_transaction_no', $pageSlipNos->all())
                    ->orderBy('borrowing_records_table.borrowing_record_id')
                    ->get(array_values(array_filter([
                        'borrowing_records_table.*',
                        'equipment_table.equipment_name',
                        'equipment_table.equipment_asset_tag',
                        'equipment_table.equipment_serial_number',
                        'equipment_table.equipment_qr_code',
                        'equipment_table.equipment_quantity',
                        'equipment_table.equipment_brand_name',
                        'equipment_table.equipment_model',
                        'equipment_table.equipment_tracking_mode',
                        'equipment_table.equipment_purchase_cost',
                        $hasAcqSourceCol ? 'equipment_table.equipment_acquisition_source' : null,
                        $hasRrItemCol ? 'equipment_table.equipment_receiving_report_item_id' : null,
                        $hasRrUnitCostJoin
                            ? DB::raw('COALESCE(NULLIF(equipment_table.equipment_purchase_cost, 0), NULLIF(rr_item.unit_cost, 0), 0) as resolved_unit_cost')
                            : DB::raw('COALESCE(equipment_table.equipment_purchase_cost, 0) as resolved_unit_cost'),
                        'borrow_from_room.room_name as borrowed_from_room_name',
                        'borrow_return_room.room_name as returned_to_room_name',
                        'borrow_returned_by.user_full_name as returned_by_name',
                        $hasDecidedByCol ? 'borrow_decided_by.user_full_name as decided_by_name' : null,
                        $hasReleasedByCol ? 'borrow_released_by.user_full_name as released_by_name' : null,
                    ])))
                    ->groupBy(fn ($row) => trim((string) ($row->borrowing_transaction_no ?? '')));
            }

            foreach ($borrowings as $row) {
                $slipNo = trim((string) ($row->borrowing_transaction_no ?? ''));
                $siblings = $slipNo !== ''
                    ? ($slipItemsByNo->get($slipNo) ?? collect([$row]))
                    : collect([$row]);
                $row->slip_items = $siblings->values();
            }
        } else {
            foreach ($borrowings as $row) {
                $row->slip_items = collect([$row]);
            }
        }


        // =====================================================
        // GET EQUIPMENT AVAILABLE TO BORROW
        // Inventory stock only. Deployed equipment cannot be borrowed.
        // Skip the full catalog when focusing one slip/record —
        // that payload is only needed for the Borrow modal.
        // =====================================================

        $needsBorrowCatalog = $recordId === 0 && $slipFilter === '';
        $equipment = collect();
        $borrowableEquipmentJson = collect();

        if ($needsBorrowCatalog) {
            $borrowableEquipmentJson = collect(
                app(\App\Services\BorrowingSubmissionService::class)->borrowableCatalog()
            );
            $equipment = $borrowableEquipmentJson;
        }


        // =====================================================
        // TOTAL BORROWING RECORDS
        // =====================================================

        $totalBorrowingRecords =
            DB::table('borrowing_records_table')
                ->count();


        // =====================================================
        // ON LOAN
        //
        // BORROWED + OVERDUE ARE BOTH STILL OUT
        // =====================================================

        $onLoanBorrowings =
            DB::table('borrowing_records_table')

                ->whereIn(
                    'borrowing_status',
                    [
                        'Borrowed',
                        'Overdue',
                    ]
                )

                ->count();


        // =====================================================
        // RETURNED
        // =====================================================

        $returnedBorrowings =
            DB::table('borrowing_records_table')

                ->where(
                    'borrowing_status',
                    'Returned'
                )

                ->count();


        // =====================================================
        // OVERDUE
        // =====================================================

        $overdueBorrowings =
            DB::table('borrowing_records_table')

                ->where(
                    'borrowing_status',
                    'Overdue'
                )

                ->count();


        // =====================================================
        // CURRENT MONTH BORROWING RECORDS
        // =====================================================

        $currentMonthBorrowings =
            DB::table('borrowing_records_table')

                ->whereBetween(
                    'borrowing_created_at',
                    [
                        now()->copy()->startOfMonth(),
                        now()->copy()->endOfMonth(),
                    ]
                )

                ->count();


        // =====================================================
        // PREVIOUS MONTH BORROWING RECORDS
        // =====================================================

        $previousMonthBorrowings =
            DB::table('borrowing_records_table')

                ->whereBetween(
                    'borrowing_created_at',
                    [
                        now()
                            ->copy()
                            ->subMonthNoOverflow()
                            ->startOfMonth(),

                        now()
                            ->copy()
                            ->subMonthNoOverflow()
                            ->endOfMonth(),
                    ]
                )

                ->count();


        // =====================================================
        // MONTHLY PERCENTAGE CHANGE
        // =====================================================

        if ($previousMonthBorrowings > 0) {

            $borrowingMonthlyPercentage =
                (
                    (
                        $currentMonthBorrowings
                        - $previousMonthBorrowings
                    )
                    / $previousMonthBorrowings
                )
                * 100;

        } elseif ($currentMonthBorrowings > 0) {

            $borrowingMonthlyPercentage = null;

        } else {

            $borrowingMonthlyPercentage = 0;

        }


        // =====================================================
        // ON LOAN PERCENTAGE
        // =====================================================

        $onLoanPercentage =
            $totalBorrowingRecords > 0

                ? (
                    $onLoanBorrowings
                    / $totalBorrowingRecords
                ) * 100

                : 0;


        // =====================================================
        // RETURNED PERCENTAGE
        // =====================================================

        $returnedPercentage =
            $totalBorrowingRecords > 0

                ? (
                    $returnedBorrowings
                    / $totalBorrowingRecords
                ) * 100

                : 0;


        // =====================================================
        // OVERDUE PERCENTAGE
        // =====================================================

        $overduePercentage =
            $totalBorrowingRecords > 0

                ? (
                    $overdueBorrowings
                    / $totalBorrowingRecords
                ) * 100

                : 0;


        // =====================================================
        // BORROWING RECORDS PER MONTH
        // LAST 12 MONTHS
        // =====================================================

        $monthlyBorrowingRows =
            DB::table('borrowing_records_table')

                ->selectRaw(
                    '
                    YEAR(borrowing_created_at) AS borrowing_year,
                    MONTH(borrowing_created_at) AS borrowing_month,
                    COUNT(*) AS borrowing_count
                    '
                )

                ->where(
                    'borrowing_created_at',
                    '>=',
                    now()
                        ->copy()
                        ->subMonths(11)
                        ->startOfMonth()
                )

                ->groupByRaw(
                    '
                    YEAR(borrowing_created_at),
                    MONTH(borrowing_created_at)
                    '
                )

                ->orderByRaw(
                    '
                    YEAR(borrowing_created_at),
                    MONTH(borrowing_created_at)
                    '
                )

                ->get()

                ->keyBy(function ($row) {

                    return
                        $row->borrowing_year
                        . '-'
                        . str_pad(
                            $row->borrowing_month,
                            2,
                            '0',
                            STR_PAD_LEFT
                        );

                });


        // =====================================================
        // BUILD COMPLETE 12 MONTH TREND
        // =====================================================

        $borrowingMonthlyTrend = collect();


        for ($i = 11; $i >= 0; $i--) {

            $month = now()
                ->copy()
                ->subMonths($i)
                ->startOfMonth();


            $key = $month->format('Y-m');


            $borrowingMonthlyTrend->push([

                'month' =>
                    $month->format('M'),

                'count' =>
                    (int) (
                        $monthlyBorrowingRows
                            ->get($key)
                            ->borrowing_count
                        ?? 0
                    ),

            ]);

        }


        // =====================================================
        // RETURN BORROWING PAGE
        // =====================================================

        // Registered picker = External borrower registry only (not campus faculty/staff directory).
        $registeredBorrowers = \App\Support\Borrowers::registeredOptions();
        $eventTypes = \App\Support\EventTypes::options();
        $eventNames = \App\Support\EventNames::options();

        $requestedView = (string) $request->query('view', 'records');
        $activeView = in_array($requestedView, ['borrowers', 'available', 'urgent'], true) && ! $showArchived
            ? $requestedView
            : 'records';
        $borrowerDirectoryStats = \App\Support\Borrowers::stats();
        $borrowerDirFilter = (string) $request->query('borrower_filter', 'all');
        if (! in_array($borrowerDirFilter, ['all', 'registered', 'history'], true)) {
            $borrowerDirFilter = 'all';
        }
        $borrowerDirQuery = trim((string) $request->query('borrower_q', ''));
        if ($activeView === 'borrowers') {
            $allDirectoryRows = \App\Support\Borrowers::directory($borrowerDirQuery !== '' ? $borrowerDirQuery : null, $borrowerDirFilter);
            $dirPage = max(1, (int) $request->query('borrowers_page', 1));
            $dirPerPage = 15;
            $borrowerDirectory = new \Illuminate\Pagination\LengthAwarePaginator(
                $allDirectoryRows->forPage($dirPage, $dirPerPage)->values(),
                $allDirectoryRows->count(),
                $dirPerPage,
                $dirPage,
                [
                    'path' => $request->url(),
                    'pageName' => 'borrowers_page',
                    'query' => $request->query(),
                ]
            );
        } else {
            $borrowerDirectory = collect();
        }

        $availableEquipmentCount = $borrowableEquipmentJson->count();
        $availQuery = trim((string) $request->query('avail_q', ''));
        $availRoom = trim((string) $request->query('avail_room', ''));
        $availableRooms = $borrowableEquipmentJson
            ->pluck('room')
            ->filter()
            ->unique()
            ->sort()
            ->values();

        if ($activeView === 'available') {
            $filteredAvailable = $borrowableEquipmentJson
                ->when($availRoom !== '', fn ($col) => $col->filter(fn ($row) => ($row['room'] ?? '') === $availRoom))
                ->when($availQuery !== '', function ($col) use ($availQuery) {
                    $needle = mb_strtolower($availQuery);

                    return $col->filter(function ($row) use ($needle) {
                        $haystack = mb_strtolower(implode(' ', array_filter([
                            $row['name'] ?? '',
                            $row['assetTag'] ?? '',
                            $row['serial'] ?? '',
                            $row['brand'] ?? '',
                            $row['model'] ?? '',
                            $row['room'] ?? '',
                            $row['category'] ?? '',
                        ])));

                        return str_contains($haystack, $needle);
                    });
                })
                ->values();

            $availPage = max(1, (int) $request->query('available_page', 1));
            $availPerPage = 15;
            $availableEquipment = new \Illuminate\Pagination\LengthAwarePaginator(
                $filteredAvailable->forPage($availPage, $availPerPage)->values(),
                $filteredAvailable->count(),
                $availPerPage,
                $availPage,
                [
                    'path' => $request->url(),
                    'pageName' => 'available_page',
                    'query' => $request->query(),
                ]
            );
        } else {
            $availableEquipment = collect();
        }

        $activeBlockLookup = \App\Support\BorrowerBlocklist::activeBlockLookup();
        $pendingOverrides = \App\Support\BorrowerBlocklist::pendingOverrides();
        $activePasses = \App\Support\BorrowerBlocklist::activeApprovedPasses();
        $watchedBorrows = \App\Support\BorrowerBlocklist::watchedBorrows();
        $urgentWatchedCount = $pendingOverrides->count() + $activePasses->count() + $watchedBorrows->count();

        $pendingSlipKeys = [];
        foreach ($borrowings as $bRow) {
            $bItems = collect($bRow->slip_items ?? [$bRow]);
            if ($bItems->contains(fn ($it) => ($it->borrowing_status ?? '') === 'Pending')) {
                $sNo = trim((string) ($bRow->borrowing_transaction_no ?? ''));
                $pendingSlipKeys[] = $sNo !== '' ? $sNo : ('#'.(int) $bRow->borrowing_record_id);
            }
        }
        $pendingQueueMeta = $pendingSlipKeys !== []
            ? app(\App\Services\BorrowingSubmissionService::class)->queuePositionsForPendingSlips($pendingSlipKeys)
            : [];

        return view(
            'admin.borrowing.index',

            compact(
                'borrowings',
                'pendingQueueMeta',
                'equipment',
                'borrowableEquipmentJson',
                'availableEquipmentCount',
                'availableEquipment',
                'availableRooms',
                'availQuery',
                'availRoom',
                'borrowers',
                'borrowerFilter',
                'borrowerCautions',
                'activeBlockLookup',
                'pendingOverrides',
                'activePasses',
                'watchedBorrows',
                'urgentWatchedCount',
                'registeredBorrowers',
                'eventTypes',
                'eventNames',
                'slipFilter',
                'dateFrom',
                'dateTo',
                'showArchived',
                'activeView',
                'borrowerDirectory',
                'borrowerDirectoryStats',
                'borrowerDirFilter',
                'borrowerDirQuery',

                // =================================================
                // BORROWING DASHBOARD VARIABLES
                // =================================================

                'totalBorrowingRecords',
                'currentMonthBorrowings',
                'previousMonthBorrowings',
                'borrowingMonthlyPercentage',

                'onLoanBorrowings',
                'onLoanPercentage',

                'returnedBorrowings',
                'returnedPercentage',

                'overdueBorrowings',
                'overduePercentage',

                'borrowingMonthlyTrend',

                'attentionFocus'
            ) + [
                'returnStorageRooms' => DB::table('rooms_table')
                    ->where('room_type', RoomCategories::STORAGE_TYPE)
                    ->when(
                        Schema::hasColumn('rooms_table', 'room_is_archived'),
                        fn ($query) => $query->where(fn ($q) => $q->whereNull('room_is_archived')->orWhere('room_is_archived', false))
                    )
                    ->orderBy('room_name')
                    ->get(['room_id', 'room_name']),
            ]
        );
    }

    /**
     * Redirect legacy /admin/borrowing/borrowers URL into Borrowing's integrated Borrowers List view.
     */
    public function borrowers(Request $request)
    {
        $query = array_filter([
            'view' => 'borrowers',
            'borrower_q' => trim((string) $request->query('q', $request->query('borrower_q', ''))),
            'borrower_filter' => (string) $request->query('filter', $request->query('borrower_filter', '')),
        ], fn ($value) => $value !== '');

        return redirect()->route('admin.borrowing.index', $query);
    }

    /**
     * JSON list of borrow records for one borrower (Borrowers page Records modal).
     */
    public function borrowerRecords(Request $request)
    {
        $name = trim((string) $request->query('name', ''));
        abort_if($name === '', 422, 'Borrower name is required.');

        $records = \App\Support\Borrowers::recordsForName($name);

        return response()->json([
            'name' => $name,
            'count' => $records->count(),
            'records' => $records->values(),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | EVENT TYPES (borrow event / activity registry)
    |--------------------------------------------------------------------------
    */

    public function eventTypes(Request $request)
    {
        abort_unless(
            \App\Support\EventTypes::tableReady() || \App\Support\EventNames::tableReady(),
            404
        );

        $tab = (string) $request->query('tab', 'names');
        if (! in_array($tab, ['names', 'types'], true)) {
            $tab = 'names';
        }
        $q = trim((string) $request->query('q', ''));
        $names = \App\Support\EventNames::manageList($q !== '' ? $q : null);
        $types = \App\Support\EventTypes::manageList($q !== '' ? $q : null);

        return view('admin.borrowing.event-types', compact('names', 'types', 'q', 'tab'));
    }

    public function storeEventType(Request $request)
    {
        abort_unless(\App\Support\EventTypes::tableReady(), 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:'.\App\Support\EventTypes::MAX_NAME],
        ], [
            'name.required' => 'Enter the event type name.',
            'name.max' => 'Event type may not be longer than '.\App\Support\EventTypes::MAX_NAME.' characters.',
        ]);

        \App\Support\EventTypes::create($validated['name']);

        return redirect()
            ->route('admin.borrowing.event-types', ['tab' => 'types'])
            ->with('success', 'Event type saved.');
    }

    public function updateEventType(Request $request, int $id)
    {
        abort_unless(\App\Support\EventTypes::tableReady(), 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:'.\App\Support\EventTypes::MAX_NAME],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'Enter the event type name.',
            'name.max' => 'Event type may not be longer than '.\App\Support\EventTypes::MAX_NAME.' characters.',
        ]);

        \App\Support\EventTypes::update(
            $id,
            $validated['name'],
            $request->boolean('is_active', true)
        );

        return redirect()
            ->route('admin.borrowing.event-types', ['tab' => 'types'])
            ->with('success', 'Event type updated.');
    }

    public function archiveEventType(int $id)
    {
        abort_unless(\App\Support\EventTypes::tableReady(), 404);
        \App\Support\EventTypes::archive($id);

        return redirect()
            ->route('admin.borrowing.event-types', ['tab' => 'types'])
            ->with('success', 'Event type archived.');
    }

    public function restoreEventType(int $id)
    {
        abort_unless(\App\Support\EventTypes::tableReady(), 404);
        \App\Support\EventTypes::restore($id);

        return redirect()
            ->route('admin.borrowing.event-types', ['tab' => 'types'])
            ->with('success', 'Event type restored.');
    }

    public function quickAddEventType(Request $request)
    {
        abort_unless(\App\Support\EventTypes::tableReady(), 404);

        $request->validate(
            ['name' => ['required', 'string', 'max:'.\App\Support\EventTypes::MAX_NAME]],
            [],
            ['name' => 'event type']
        );

        $type = \App\Support\EventTypes::quickAdd((string) $request->input('name'));

        // id = name so the borrow form stores the label in borrowing_event_type.
        return response()->json([
            'id' => $type->event_type_name,
            'name' => $type->event_type_name,
            'existing' => $type->existing,
        ]);
    }

    public function storeEventName(Request $request)
    {
        abort_unless(\App\Support\EventNames::tableReady(), 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:'.\App\Support\EventNames::MAX_NAME],
        ], [
            'name.required' => 'Enter the event name.',
            'name.max' => 'Event name may not be longer than '.\App\Support\EventNames::MAX_NAME.' characters.',
        ]);

        \App\Support\EventNames::create($validated['name']);

        return redirect()
            ->route('admin.borrowing.event-types', ['tab' => 'names'])
            ->with('success', 'Event name saved.');
    }

    public function archiveEventName(int $id)
    {
        abort_unless(\App\Support\EventNames::tableReady(), 404);
        \App\Support\EventNames::archive($id);

        return redirect()
            ->route('admin.borrowing.event-types', ['tab' => 'names'])
            ->with('success', 'Event name archived.');
    }

    public function restoreEventName(int $id)
    {
        abort_unless(\App\Support\EventNames::tableReady(), 404);
        \App\Support\EventNames::restore($id);

        return redirect()
            ->route('admin.borrowing.event-types', ['tab' => 'names'])
            ->with('success', 'Event name restored.');
    }

    public function quickAddEventName(Request $request)
    {
        abort_unless(\App\Support\EventNames::tableReady(), 404);

        $request->validate(
            ['name' => ['required', 'string', 'max:'.\App\Support\EventNames::MAX_NAME]],
            [],
            ['name' => 'event name']
        );

        $row = \App\Support\EventNames::quickAdd((string) $request->input('name'));

        return response()->json([
            'id' => $row->event_name_label,
            'name' => $row->event_name_label,
            'existing' => $row->existing,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | STORE BORROWING
    |--------------------------------------------------------------------------
    */

    /**
     * Register an outside-school borrower into the shared people directory (custodians).
     */
    public function storeExternalBorrower(Request $request)
    {
        abort_unless(\App\Support\Custodians::tableReady(), 404);

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:50'],
            'organization' => ['required', 'string', 'max:50'],
            'position' => ['nullable', 'string', 'max:120'],
            'contact_number' => \App\Support\PhoneNumber::rules(false),
            'email' => ['nullable', 'string', 'max:150', 'email:filter'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'full_name.required' => 'Enter the borrower full name.',
            'full_name.max' => 'Full name may not be longer than 50 characters.',
            'organization.required' => 'Enter the organization or company.',
            'organization.max' => 'Organization may not be longer than 50 characters.',
            'position.max' => 'Role / title may not be longer than 120 characters.',
            'email.email' => 'Enter a valid email address.',
            'email.max' => 'Email may not be longer than 150 characters.',
        ]);

        $id = \App\Support\Custodians::create([
            'custodian_full_name' => $validated['full_name'],
            'custodian_organization' => $validated['organization'],
            'custodian_position' => $validated['position'] ?? null,
            'custodian_contact_number' => \App\Support\PhoneNumber::normalizeForStorage($validated['contact_number'] ?? null),
            'custodian_email_address' => $validated['email'] ?? null,
            'custodian_notes' => $validated['notes'] ?? null,
            'custodian_affiliation' => \App\Support\Custodians::AFFILIATION_EXTERNAL,
            'custodian_status' => \App\Support\Custodians::STATUS_ACTIVE,
        ]);

        // Link existing borrow history rows with the same borrower name.
        if (
            Schema::hasTable('borrowing_records_table')
            && Schema::hasColumn('borrowing_records_table', 'borrowing_borrower_custodian_id')
        ) {
            $name = trim($validated['full_name']);
            DB::table('borrowing_records_table')
                ->whereRaw('TRIM(borrowing_borrower_name) = ?', [$name])
                ->where(function ($q) {
                    $q->whereNull('borrowing_borrower_custodian_id')
                        ->orWhere('borrowing_borrower_custodian_id', 0);
                })
                ->update(['borrowing_borrower_custodian_id' => $id]);

            DB::table('borrowing_records_table')
                ->whereRaw('TRIM(borrowing_borrower_name) = ?', [$name])
                ->where(function ($q) {
                    $q->whereNull('borrowing_borrower_department')
                        ->orWhere('borrowing_borrower_department', '');
                })
                ->update(['borrowing_borrower_department' => $validated['organization']]);
        }

        $person = \App\Support\Custodians::find($id);

        $payload = [
            'id' => $id,
            'name' => (string) ($person->custodian_full_name ?? $validated['full_name']),
            'department' => (string) ($person->custodian_department ?? ''),
            'organization' => (string) ($person->custodian_organization ?? $validated['organization']),
            'affiliation' => \App\Support\Custodians::AFFILIATION_EXTERNAL,
            'position' => (string) ($person->custodian_position ?? ($validated['position'] ?? '')),
            'employee_id' => '',
            'label' => \App\Support\Custodians::optionLabel($person ?: (object) [
                'custodian_full_name' => $validated['full_name'],
                'custodian_affiliation' => \App\Support\Custodians::AFFILIATION_EXTERNAL,
                'custodian_organization' => $validated['organization'],
                'custodian_position' => $validated['position'] ?? null,
            ]),
        ];

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'borrower' => $payload,
                'message' => 'External borrower registered.',
            ]);
        }

        if ($request->input('redirect_to') === 'borrowers' || str_contains((string) $request->headers->get('referer'), 'view=borrowers') || str_contains((string) $request->headers->get('referer'), '/borrowing/borrowers')) {
            return redirect()
                ->route('admin.borrowing.index', ['view' => 'borrowers'])
                ->with('success', 'External borrower registered: '.$payload['name'].'.');
        }

        return back()->with('success', 'External borrower registered.');
    }

    public function storeBorrowing(Request $request, \App\Services\BorrowingSubmissionService $borrowing)
    {
        $payload = $request->all();
        unset($payload['borrowing_authorized_by']);

        $borrowerName = trim((string) ($payload['borrowing_borrower_name'] ?? ''));
        $borrowerCustodianId = max(0, (int) ($payload['borrowing_borrower_custodian_id'] ?? 0));
        if ($borrowerName !== '' || $borrowerCustodianId > 0) {
            $activeBlock = \App\Support\BorrowerBlocklist::activeBlockFor(
                null,
                $borrowerName !== '' ? $borrowerName : null,
                $borrowerCustodianId > 0 ? $borrowerCustodianId : null
            );
            if ($activeBlock) {
                $activePass = \App\Support\BorrowerBlocklist::activePassFor(
                    $activeBlock,
                    null,
                    $borrowerName !== '' ? $borrowerName : null
                );
                if (! $activePass) {
                    $reason = trim((string) ($activeBlock->reason ?? ''));

                    return back()->with(
                        'error',
                        ($borrowerName !== '' ? $borrowerName : 'This borrower')
                        .' is currently restricted from borrowing'
                        .($reason !== '' ? ' ('.$reason.')' : '')
                        .'. Unblock the borrower or grant a temporary override pass before issuing equipment.'
                    )->withInput();
                }
            }
        }

        try {
            $result = $borrowing->create($payload, (string) $request->ip(), Auth::id(), 'admin');
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        $lineCount = (int) ($result['line_count'] ?? 0);
        if (! empty($result['slip_no']) && class_exists(\App\Support\BorrowingDecisionMail::class)) {
            \App\Support\BorrowingDecisionMail::sendLogged((string) $result['slip_no']);
        }

        return back()->with(
            'success',
            $lineCount > 1
                ? "Borrowed {$lineCount} equipment lines successfully."
                : 'Equipment borrowed successfully.'
        );
    }

    public function acceptOnlineBorrowing(Request $request, \App\Services\BorrowingSubmissionService $borrowing)
    {
        $validated = $request->validate([
            'slip' => 'required|string|max:40',
        ]);

        try {
            $result = $borrowing->acceptPendingSlip(
                $validated['slip'],
                Auth::id(),
                (string) $request->ip()
            );
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with(
            'success',
            'Approved online borrow slip '.$result['slip_no']
            .' for '.$result['borrower_name'].' — Ready for Pickup.'
        );
    }

    public function releaseReadyBorrowing(Request $request, \App\Services\BorrowingSubmissionService $borrowing)
    {
        $validated = $request->validate([
            'slip' => 'required|string|max:40',
        ]);

        try {
            $result = $borrowing->releaseReadySlip(
                $validated['slip'],
                Auth::id(),
                (string) $request->ip()
            );
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with(
            'success',
            'Released borrow slip '.$result['slip_no']
            .' to '.$result['borrower_name'].'. Status is now Borrowed.'
        );
    }

    public function verifyBorrowReleaseQr(
        Request $request,
        string $slipNo,
        \App\Services\BorrowingSubmissionService $borrowing
    ) {
        if (! RoleAccess::isAdmin(Auth::user())) {
            return response()->json([
                'success' => false,
                'message' => 'Only System Administrators can release borrowed equipment.',
            ], 403);
        }

        $result = $borrowing->verifyAdminReleaseQr($slipNo, (string) $request->input('qr', ''));
        if (! ($result['success'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Could not verify QR code.',
            ], (int) ($result['status'] ?? 422));
        }

        return response()->json([
            'success' => true,
            'line_id' => $result['line_id'] ?? null,
            'unit' => $result['unit'] ?? null,
        ]);
    }

    public function completeBorrowRelease(
        Request $request,
        string $slipNo,
        \App\Services\BorrowingSubmissionService $borrowing
    ) {
        if (! RoleAccess::isAdmin(Auth::user())) {
            return response()->json([
                'success' => false,
                'message' => 'Only System Administrators can release borrowed equipment.',
            ], 403);
        }

        $rawIds = $request->input('equipment_ids', []);
        $equipmentIds = is_array($rawIds) ? $rawIds : [];

        try {
            $result = $borrowing->completeAdminQrRelease(
                $slipNo,
                $equipmentIds,
                Auth::id(),
                (string) $request->ip(),
                'web'
            );
        } catch (\RuntimeException $e) {
            $code = (int) $e->getCode();

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], in_array($code, [404, 409, 422], true) ? $code : 422);
        }

        return response()->json([
            'success' => true,
            'message' => $result['message'],
            'released_count' => $result['released_count'],
            'requested_count' => $result['requested_count'],
        ]);
    }

    public function verifyBorrowReturnQr(
        Request $request,
        string $slipNo,
        \App\Services\BorrowingSubmissionService $borrowing
    ) {
        if (! RoleAccess::isAdmin(Auth::user())) {
            return response()->json([
                'success' => false,
                'message' => 'Only System Administrators can return borrowed equipment.',
            ], 403);
        }

        $result = $borrowing->verifyAdminReturnQr($slipNo, (string) $request->input('qr', ''));
        if (! ($result['success'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Could not verify return QR.',
            ], (int) ($result['status'] ?? 422));
        }

        return response()->json([
            'success' => true,
            'unit' => $result['unit'] ?? null,
        ]);
    }

    public function cancelReadyBorrowing(Request $request, \App\Services\BorrowingSubmissionService $borrowing)
    {
        $validated = $request->validate([
            'slip' => 'required|string|max:40',
            'reason' => 'nullable|string|max:500',
        ]);

        try {
            $result = $borrowing->cancelReadySlip(
                $validated['slip'],
                $validated['reason'] ?? null,
                Auth::id(),
                (string) $request->ip()
            );
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with(
            'success',
            'Cancelled Ready for Pickup slip '.$result['slip_no']
            .' for '.$result['borrower_name'].'.'
        );
    }

    public function denyOnlineBorrowing(Request $request, \App\Services\BorrowingSubmissionService $borrowing)
    {
        $validated = $request->validate([
            'slip' => 'required|string|max:40',
            'reason' => 'nullable|string|max:500',
        ]);

        try {
            $result = $borrowing->denyPendingSlip(
                $validated['slip'],
                $validated['reason'] ?? null,
                Auth::id(),
                (string) $request->ip()
            );
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with(
            'success',
            'Denied online borrow slip '.$result['slip_no']
            .' for '.$result['borrower_name'].'.'
        );
    }

    public function blockBorrower(Request $request)
    {
        if (! RoleAccess::isAdmin(Auth::user())) {
            abort(403, 'Only System Administrators can restrict borrowers.');
        }

        $validated = $request->validate([
            'borrower_name' => 'required|string|max:190',
            'borrower_employee_id' => 'nullable|string|max:64',
            'borrower_custodian_id' => 'nullable|integer|min:1',
            'block_reason' => 'required|string|min:5|max:500',
        ], [
            'block_reason.required' => 'Enter a clear reason for restricting this borrower.',
            'block_reason.min' => 'Reason must be at least 5 characters.',
        ]);

        $custodianId = ! empty($validated['borrower_custodian_id']) ? (int) $validated['borrower_custodian_id'] : null;
        if (\App\Support\BorrowerBlocklist::violationCountFor($validated['borrower_name'], $custodianId) < 1) {
            return back()->with('error', $validated['borrower_name'].' has no borrowing violations on record and cannot be restricted.');
        }

        \App\Support\BorrowerBlocklist::blockBorrower(
            $validated['borrower_name'],
            $validated['block_reason'],
            $validated['borrower_employee_id'] ?? null,
            $custodianId,
            Auth::id()
        );

        DB::table('audit_logs_table')->insert([
            'audit_log_user_id' => Auth::id(),
            'audit_log_action' => 'Blocked borrower',
            'audit_log_module' => 'Borrowing',
            'audit_log_table_name' => 'borrower_blocklist_table',
            'audit_log_reference_id' => null,
            'audit_log_description' => 'Restricted '.$validated['borrower_name'].' from borrowing. Reason: '.$validated['block_reason'],
            'audit_log_ip_address' => $request->ip(),
            'audit_log_created_at' => now(),
        ]);

        return back()->with('success', $validated['borrower_name'].' has been restricted from borrowing.');
    }

    public function unblockBorrower(Request $request, int $id)
    {
        if (! RoleAccess::isAdmin(Auth::user())) {
            abort(403, 'Only System Administrators can restore borrower access.');
        }

        $block = DB::table('borrower_blocklist_table')->where('block_id', $id)->first();
        if (! $block) {
            return back()->with('error', 'Restriction record not found.');
        }

        \App\Support\BorrowerBlocklist::unblockBorrower($id, Auth::id(), $request->input('unblock_remarks'));

        DB::table('audit_logs_table')->insert([
            'audit_log_user_id' => Auth::id(),
            'audit_log_action' => 'Unblocked borrower',
            'audit_log_module' => 'Borrowing',
            'audit_log_table_name' => 'borrower_blocklist_table',
            'audit_log_reference_id' => $id,
            'audit_log_description' => 'Restored borrowing access for '.$block->borrower_name.'.',
            'audit_log_ip_address' => $request->ip(),
            'audit_log_created_at' => now(),
        ]);

        return back()->with('success', 'Restored borrowing access for '.$block->borrower_name.'.');
    }

    public function approveBorrowerOverride(Request $request, int $id)
    {
        if (! RoleAccess::isAdmin(Auth::user())) {
            abort(403, 'Only System Administrators can approve urgent borrow passes.');
        }

        $validated = $request->validate([
            'duration_minutes' => 'nullable|integer|min:15|max:480',
            'review_remarks' => 'nullable|string|max:500',
        ]);

        $duration = (int) ($validated['duration_minutes'] ?? 60);
        $approved = \App\Support\BorrowerBlocklist::approveOverride(
            $id,
            $duration,
            $validated['review_remarks'] ?? null,
            Auth::id()
        );

        if (! $approved) {
            return back()->with('error', 'This urgent request was already processed or not found.');
        }

        $expiresLabel = $approved->pass_expires_at
            ? \Carbon\Carbon::parse($approved->pass_expires_at)->format('g:i A')
            : '';

        DB::table('audit_logs_table')->insert([
            'audit_log_user_id' => Auth::id(),
            'audit_log_action' => 'Approved urgent borrow pass',
            'audit_log_module' => 'Borrowing',
            'audit_log_table_name' => 'borrower_override_requests_table',
            'audit_log_reference_id' => $id,
            'audit_log_description' => 'Granted '.$duration.'-min temporary borrow pass to '.$approved->borrower_name.' (until '.$expiresLabel.').',
            'audit_log_ip_address' => $request->ip(),
            'audit_log_created_at' => now(),
        ]);

        return back()->with(
            'success',
            'Approved temporary borrow pass for '.$approved->borrower_name.' (valid for '.$duration.' mins until '.$expiresLabel.'). Email sent.'
        );
    }

    public function rejectBorrowerOverride(Request $request, int $id)
    {
        if (! RoleAccess::isAdmin(Auth::user())) {
            abort(403, 'Only System Administrators can review urgent borrow requests.');
        }

        $validated = $request->validate([
            'review_remarks' => 'nullable|string|max:500',
        ]);

        $rejected = \App\Support\BorrowerBlocklist::rejectOverride(
            $id,
            $validated['review_remarks'] ?? null,
            Auth::id()
        );

        if (! $rejected) {
            return back()->with('error', 'This urgent request was already processed or not found.');
        }

        return back()->with('success', 'Rejected urgent borrow request from '.$rejected->borrower_name.'.');
    }

    /*
    |--------------------------------------------------------------------------
    | RETURN EQUIPMENT
    |--------------------------------------------------------------------------
    */

    public function returnEquipment(Request $request)
    {
        if ($request->filled('late_fee_override')) {
            $request->merge([
                'late_fee_override' => str_replace(',', '', trim((string) $request->input('late_fee_override'))),
            ]);
        }

        $request->validate([
            'borrowing_record_id' => 'required|integer',
            'return_quantity' => 'required|integer|min:1|max:5000',
            'damaged_quantity' => 'nullable|integer|min:0|max:5000',
            'missing_quantity' => 'nullable|integer|min:0|max:5000',
            'selected_units' => 'nullable|array',
            'selected_units.*' => 'string|max:80',
            'damaged_units' => 'nullable|array',
            'damaged_units.*' => 'string|max:80',
            'missing_units' => 'nullable|array',
            'missing_units.*' => 'string|max:80',
            'unit_return_rooms' => 'nullable|array',
            'unit_return_rooms.*' => 'nullable|integer',
            'remarks' => 'nullable|string|max:1000',
            'return_room_id' => 'nullable|integer',
            'late_fee_override' => 'nullable|numeric|min:0|max:1000000',
            'late_fee_override_reason' => 'nullable|string|max:500',
        ]);

        $record = DB::table('borrowing_records_table')
            ->where('borrowing_record_id', $request->borrowing_record_id)
            ->first();

        if (! $record) {
            return back()->with('error', 'Borrowing record not found.');
        }

        $slipNo = trim((string) ($record->borrowing_transaction_no ?? ''));
        $fallbackRoomId = (int) $request->input('return_room_id', 0);
        $defaultStorageRoom = $this->borrowReturnStorageRoom($fallbackRoomId);
        $unitReturnRooms = collect($request->input('unit_return_rooms', []))
            ->map(fn ($v) => (int) $v)
            ->filter(fn ($v) => $v > 0)
            ->all();
        $returnMessage = 'Equipment returned successfully.';
        $alreadyReturned = false;
        $quantityError = null;
        $returnQty = (int) $request->input('return_quantity');

        // Parse explicitly selected unit keys ("recordId:unitIdx") when partial return checkboxes are used.
        $selectedUnitKeys = collect($request->input('selected_units', []))
            ->map(fn ($v) => trim((string) $v))
            ->filter()
            ->unique()
            ->values();
        $hasSelectedUnits = $selectedUnitKeys->isNotEmpty();
        $selectedKeySet = $hasSelectedUnits ? array_flip($selectedUnitKeys->all()) : null;
        $selectedByRecord = [];
        foreach ($selectedUnitKeys as $key) {
            $rid = (int) explode(':', $key)[0];
            if ($rid > 0) {
                $selectedByRecord[$rid] = ($selectedByRecord[$rid] ?? 0) + 1;
            }
        }
        if ($hasSelectedUnits) {
            $returnQty = $selectedUnitKeys->count();
        }

        // Parse explicitly checked unit keys ("recordId:unitIdx") when provided by the condition toggles.
        $damagedUnitKeys = collect($request->input('damaged_units', []))
            ->map(fn ($v) => trim((string) $v))
            ->filter()
            ->when($hasSelectedUnits, fn ($c) => $c->filter(fn ($v) => isset($selectedKeySet[$v])))
            ->unique()
            ->values();
        $missingUnitKeys = collect($request->input('missing_units', []))
            ->map(fn ($v) => trim((string) $v))
            ->filter()
            ->when($hasSelectedUnits, fn ($c) => $c->filter(fn ($v) => isset($selectedKeySet[$v])))
            ->reject(fn ($v) => $damagedUnitKeys->contains($v))
            ->unique()
            ->values();

        $hasExplicitUnits = $damagedUnitKeys->isNotEmpty() || $missingUnitKeys->isNotEmpty();
        $damagedQty = $hasExplicitUnits ? $damagedUnitKeys->count() : (int) $request->input('damaged_quantity', 0);
        $missingQty = $hasExplicitUnits ? $missingUnitKeys->count() : (int) $request->input('missing_quantity', 0);

        $canOverrideFines = \App\Support\RoleAccess::isAdmin(Auth::user());
        $damagedByRecord = [];
        $damagedUnitFinesRaw = $canOverrideFines ? $request->input('damaged_unit_fines', []) : [];
        $missingUnitFinesRaw = $canOverrideFines ? $request->input('missing_unit_fines', []) : [];
        $damagedFinesByRecord = [];
        foreach ($damagedUnitKeys as $key) {
            $rid = (int) explode(':', $key)[0];
            if ($rid > 0) {
                $damagedByRecord[$rid] = ($damagedByRecord[$rid] ?? 0) + 1;
                if (array_key_exists($key, $damagedUnitFinesRaw) && $damagedUnitFinesRaw[$key] !== '' && $damagedUnitFinesRaw[$key] !== null) {
                    $clean = (float) str_replace(',', '', (string) $damagedUnitFinesRaw[$key]);
                    $damagedFinesByRecord[$rid][] = round(max(0, min(9999999.99, $clean)), 2);
                } else {
                    $damagedFinesByRecord[$rid][] = null;
                }
            }
        }
        $missingByRecord = [];
        $missingFinesByRecord = [];
        foreach ($missingUnitKeys as $key) {
            $rid = (int) explode(':', $key)[0];
            if ($rid > 0) {
                $missingByRecord[$rid] = ($missingByRecord[$rid] ?? 0) + 1;
                if (array_key_exists($key, $missingUnitFinesRaw) && $missingUnitFinesRaw[$key] !== '' && $missingUnitFinesRaw[$key] !== null) {
                    $clean = (float) str_replace(',', '', (string) $missingUnitFinesRaw[$key]);
                    $missingFinesByRecord[$rid][] = round(max(0, min(9999999.99, $clean)), 2);
                } else {
                    $missingFinesByRecord[$rid][] = null;
                }
            }
        }

        $goodRoomByRecord = [];
        $damagedRoomByRecord = [];
        $damagedKeySet = array_flip($damagedUnitKeys->all());
        $missingKeySet = array_flip($missingUnitKeys->all());
        foreach ($unitReturnRooms as $key => $rId) {
            if (isset($missingKeySet[$key])) {
                continue;
            }
            $rid = (int) explode(':', (string) $key)[0];
            if ($rid <= 0) {
                continue;
            }
            if (isset($damagedKeySet[$key])) {
                $damagedRoomByRecord[$rid] = $rId;
            } else {
                $goodRoomByRecord[$rid] = $rId;
            }
        }

        $mailSummary = [
            'damaged_count' => 0,
            'missing_count' => 0,
            'late_days' => 0,
            'late_fee_total' => 0.0,
            'damage_fine_total' => 0.0,
            'missing_fine_total' => 0.0,
            'fee_total' => 0.0,
        ];

        DB::transaction(function () use (
            $request,
            $record,
            $slipNo,
            $fallbackRoomId,
            $defaultStorageRoom,
            $goodRoomByRecord,
            $damagedRoomByRecord,
            $returnQty,
            $damagedQty,
            $missingQty,
            $hasSelectedUnits,
            $selectedByRecord,
            $hasExplicitUnits,
            $damagedByRecord,
            $damagedFinesByRecord,
            $missingByRecord,
            $missingFinesByRecord,
            &$returnMessage,
            &$alreadyReturned,
            &$quantityError,
            &$mailSummary
        ) {
            $openLines = DB::table('borrowing_records_table')
                ->whereIn('borrowing_status', ['Borrowed', 'Overdue'])
                ->when(
                    $slipNo !== '' && Schema::hasColumn('borrowing_records_table', 'borrowing_transaction_no'),
                    fn ($query) => $query->where('borrowing_transaction_no', $slipNo),
                    fn ($query) => $query->where('borrowing_record_id', $record->borrowing_record_id)
                )
                ->orderBy('borrowing_record_id')
                ->lockForUpdate()
                ->get();

            if ($openLines->isEmpty()) {
                $alreadyReturned = true;

                return;
            }

            $outstanding = (int) $openLines->sum(fn ($line) => max(1, (int) ($line->borrowing_quantity ?? 1)));
            if ($returnQty > $outstanding) {
                $quantityError = 'Only '.$outstanding.' '.($outstanding === 1 ? 'item is' : 'items are').' still out.';

                return;
            }
            if (($damagedQty + $missingQty) > $returnQty) {
                $quantityError = 'Damaged and missing items combined cannot exceed the quantity processed.';

                return;
            }

            $rates = BorrowingFees::rates();
            $lateDays = BorrowingFees::daysLate($record->borrowing_expected_return_date ?? null);
            $latePerUnit = round($lateDays * $rates['late_fee_per_day'], 2);
            $defaultLateFeeTotal = round($latePerUnit * $returnQty, 2);
            $lateFeeOverridden = false;
            $lateFeeOverrideReason = '';
            $effectiveLateFeeTotal = $defaultLateFeeTotal;
            $lateFeeRemainder = 0.0;

            if (
                RoleAccess::isAdmin(Auth::user())
                && $lateDays > 0
                && $request->filled('late_fee_override')
            ) {
                $requestedLateFee = round(max(0.0, (float) $request->input('late_fee_override')), 2);
                if (abs($requestedLateFee - $defaultLateFeeTotal) >= 0.01) {
                    $lateFeeOverrideReason = trim((string) $request->input('late_fee_override_reason', ''));
                    if ($lateFeeOverrideReason === '') {
                        $quantityError = 'Please enter a reason for adjusting the late fee.';

                        return;
                    }
                    $lateFeeOverridden = true;
                    $effectiveLateFeeTotal = $requestedLateFee;
                    $latePerUnit = $returnQty > 0 ? round($requestedLateFee / $returnQty, 2) : 0.0;
                    $lateFeeRemainder = round($requestedLateFee - ($latePerUnit * $returnQty), 2);
                    $existingRemarks = trim((string) $request->input('remarks', ''));
                    $overrideNote = '[Late fee adjusted from '.BorrowingFees::money($defaultLateFeeTotal)
                        .' to '.BorrowingFees::money($requestedLateFee)
                        .' — '.$lateFeeOverrideReason.']';
                    $request->merge([
                        'remarks' => implode(' · ', array_filter([$existingRemarks, $overrideNote])),
                    ]);
                }
            }

            $damagePerUnit = $rates['damage_fee'];
            $missingPerUnit = $rates['missing_fee'];
            $remainingToReturn = $returnQty;
            $remainingDamaged = $damagedQty;
            $remainingMissing = $missingQty;
            $returnedUnits = 0;
            $lateFeeRecordedTotal = 0.0;
            $damagedTotalCount = 0;
            $damageFineTotal = 0.0;
            $missingTotalCount = 0;
            $missingFineTotal = 0.0;
            $primaryName = 'Equipment';
            $borrowerName = '';
            $primaryId = 0;

            // When explicit checkboxes are used, process lines with checked units first so partial returns hit checked items.
            $orderedLines = $hasExplicitUnits
                ? $openLines->sortByDesc(function ($line) use ($damagedByRecord, $missingByRecord) {
                    $rid = (int) $line->borrowing_record_id;

                    return ($damagedByRecord[$rid] ?? 0) + ($missingByRecord[$rid] ?? 0);
                })->values()
                : $openLines;

            foreach ($orderedLines as $index => $line) {
                if ($remainingToReturn <= 0) {
                    break;
                }

                $equipment = DB::table('equipment_table')
                    ->where('equipment_id', $line->borrowing_equipment_id)
                    ->lockForUpdate()
                    ->first();

                $lineId = (int) $line->borrowing_record_id;
                $lineQty = max(1, (int) ($line->borrowing_quantity ?? 1));
                if ($hasSelectedUnits) {
                    $take = min($lineQty, (int) ($selectedByRecord[$lineId] ?? 0));
                    if ($take <= 0) {
                        continue;
                    }
                } else {
                    $take = min($lineQty, $remainingToReturn);
                }

                if ($hasExplicitUnits || $hasSelectedUnits) {
                    $damageTake = min($take, (int) ($damagedByRecord[$lineId] ?? 0));
                    $missingTake = min(max(0, $take - $damageTake), (int) ($missingByRecord[$lineId] ?? 0));
                } else {
                    $damageTake = min($take, $remainingDamaged);
                    $missingTake = min(max(0, $take - $damageTake), $remainingMissing);
                }
                $goodTake = max(0, $take - $damageTake - $missingTake);

                $unitCost = $this->resolveEquipmentUnitCost($equipment);
                $defaultMissingPerUnit = $unitCost > 0 ? $unitCost : $missingPerUnit;
                $lineMissingFine = 0.0;
                if ($missingTake > 0) {
                    $lineMissFines = $missingFinesByRecord[$lineId] ?? [];
                    for ($mi = 0; $mi < $missingTake; $mi++) {
                        $explicit = $lineMissFines[$mi] ?? null;
                        $lineMissingFine = round($lineMissingFine + ($explicit !== null ? $explicit : $defaultMissingPerUnit), 2);
                    }
                }
                $lineMissingPerUnit = $missingTake > 0 ? round($lineMissingFine / $missingTake, 2) : $defaultMissingPerUnit;

                $lineDamageFine = 0.0;
                if ($damageTake > 0) {
                    $lineDmgFines = $damagedFinesByRecord[$lineId] ?? [];
                    for ($di = 0; $di < $damageTake; $di++) {
                        $explicit = $lineDmgFines[$di] ?? null;
                        $lineDamageFine = round($lineDamageFine + ($explicit !== null ? $explicit : $damagePerUnit), 2);
                    }
                }
                $lineDamagePerUnit = $damageTake > 0 ? round($lineDamageFine / $damageTake, 2) : $damagePerUnit;

                $originRoomId = (int) ($line->borrowing_from_room_id ?? 0);
                $pickedGoodRoomId = (int) ($goodRoomByRecord[$lineId] ?? $fallbackRoomId);
                $pickedDamagedRoomId = (int) ($damagedRoomByRecord[$lineId] ?? $fallbackRoomId);
                $goodTargetRoom = $this->borrowReturnTargetRoom($pickedGoodRoomId, $originRoomId);
                $damagedTargetRoom = $this->borrowReturnTargetRoom($pickedDamagedRoomId, $originRoomId);
                $singleConditionCount = ($goodTake > 0 ? 1 : 0) + ($damageTake > 0 ? 1 : 0) + ($missingTake > 0 ? 1 : 0);
                $isLastLine = ($remainingToReturn - $take) <= 0;
                $lineLateFee = round(($latePerUnit * $take) + ($isLastLine ? $lateFeeRemainder : 0.0), 2);
                if ($lineLateFee < 0) {
                    $lineLateFee = 0.0;
                }
                if ($take === $lineQty && $singleConditionCount === 1) {
                    $cond = $missingTake > 0 ? 'Missing' : ($damageTake > 0 ? 'Damaged' : 'Good');
                    $lineTargetRoom = $cond === 'Missing'
                        ? null
                        : ($cond === 'Damaged' ? $damagedTargetRoom : $goodTargetRoom);
                    $lineFees = [
                        'days' => $lateDays,
                        'late_fee' => $lineLateFee,
                        'damage_fee' => $missingTake > 0
                            ? $lineMissingFine
                            : $lineDamageFine,
                    ];
                    $this->returnBorrowedLine(
                        $request,
                        $line,
                        $equipment,
                        $lineTargetRoom,
                        $damagedTargetRoom,
                        $damageTake,
                        $missingTake,
                        $lineMissingPerUnit,
                        $lineFees,
                        $cond
                    );
                } else {
                    $lineLatePerUnit = $take > 0 ? round($lineLateFee / $take, 2) : $latePerUnit;
                    $this->returnPartialQuantity(
                        $request,
                        $line,
                        $equipment,
                        $goodTargetRoom,
                        $damagedTargetRoom,
                        $goodTake,
                        $damageTake,
                        $missingTake,
                        $lineMissingPerUnit,
                        $lateDays,
                        $lineLatePerUnit,
                        $lineDamagePerUnit
                    );
                }
                $lateFeeRecordedTotal = round($lateFeeRecordedTotal + $lineLateFee, 2);

                if ($returnedUnits === 0) {
                    $primaryName = $equipment?->equipment_name ?? 'Equipment';
                    $borrowerName = (string) ($line->borrowing_borrower_name ?? '');
                    $primaryId = $lineId;
                }

                $remainingToReturn -= $take;
                $remainingDamaged = max(0, $remainingDamaged - $damageTake);
                $remainingMissing = max(0, $remainingMissing - $missingTake);
                $returnedUnits += $take;
                $damagedTotalCount += $damageTake;
                $damageFineTotal = round($damageFineTotal + $lineDamageFine, 2);
                $missingTotalCount += $missingTake;
                $missingFineTotal = round($missingFineTotal + $lineMissingFine, 2);
            }

            $finalLateFeeTotal = $lateFeeOverridden ? $effectiveLateFeeTotal : $lateFeeRecordedTotal;
            $feeTotal = round($finalLateFeeTotal + $damageFineTotal + $missingFineTotal, 2);
            $returnMessage = 'Processed '.$returnedUnits.' of '.$outstanding.' '
                .($outstanding === 1 ? 'item' : 'items')
                .'.';
            if ($lateFeeOverridden) {
                $returnMessage .= ' Late fee adjusted from '.BorrowingFees::money($defaultLateFeeTotal)
                    .' to '.BorrowingFees::money($finalLateFeeTotal).'.';
            }
            if ($damagedTotalCount > 0) {
                $returnMessage .= ' '.$damagedTotalCount.' marked damaged'
                    .($damageFineTotal > 0 ? ' (fine: '.BorrowingFees::money($damageFineTotal).')' : '')
                    .'.';
            }
            if ($missingTotalCount > 0) {
                $returnMessage .= ' '.$missingTotalCount.' marked missing (fine: '.BorrowingFees::money($missingFineTotal).').';
            }
            if ($feeTotal > 0) {
                $returnMessage .= ' Total amount due: '.BorrowingFees::money($feeTotal).'.';
                $fineParts = [];
                if ($finalLateFeeTotal > 0) {
                    $fineParts[] = $lateFeeOverridden ? 'adjusted late fee' : 'late fee';
                }
                if ($damagedTotalCount > 0 && $damageFineTotal > 0) {
                    $fineParts[] = $damagedTotalCount.' damaged';
                }
                if ($missingTotalCount > 0 && $missingFineTotal > 0) {
                    $fineParts[] = $missingTotalCount.' missing';
                }
                WorkflowNotifier::toRole(
                    WorkflowNotifier::ROLE_ACCOUNTING,
                    'Borrowing Fine Due',
                    $borrowerName.' owes '.BorrowingFees::money($feeTotal).' for '.$primaryName
                        .($fineParts !== [] ? ' ('.implode(', ', $fineParts).')' : '')
                        .'. Collect payment and issue an Official Receipt.',
                    'borrowing_fine_due',
                    'BORROW',
                    $primaryId,
                    '/accounting/dashboard'
                );
            }

            DB::table('notifications_table')->insertOrIgnore([
                'notification_user_id' => null,
                'notification_target_role' => WorkflowNotifier::ROLE_ADMIN,
                'notification_title' => 'Equipment Returned',
                'notification_message' => $returnedUnits.' '.($returnedUnits === 1 ? 'item' : 'items')
                    .' ('.$primaryName.') processed for '.$borrowerName
                    .($damagedTotalCount > 0 ? ' · '.$damagedTotalCount.' damaged' : '')
                    .($missingTotalCount > 0 ? ' · '.$missingTotalCount.' missing ('.BorrowingFees::money($missingFineTotal).' fine)' : '')
                    .'.',
                'notification_type' => 'equipment_returned',
                'notification_category' => 'Equipment',
                'notification_reference_type' => 'borrowing_record',
                'notification_reference_id' => $primaryId,
                'notification_url' => '/admin/borrowing',
                'notification_event_key' => 'equipment_returned_'.$primaryId.'_'.now()->format('YmdHis').'_'.$returnedUnits,
                'notification_created_at' => now(),
            ]);

            DB::table('audit_logs_table')->insert([
                'audit_log_user_id' => Auth::id(),
                'audit_log_action' => 'Returned equipment',
                'audit_log_module' => 'Borrowing',
                'audit_log_table_name' => 'borrowing_records_table',
                'audit_log_reference_id' => $primaryId,
                'audit_log_description' => 'Processed '
                    .$returnedUnits.' of '.$outstanding.' '
                    .$primaryName
                    .' from '
                    .$borrowerName
                    .($lateFeeOverridden ? ' (late fee adjusted from '.BorrowingFees::money($defaultLateFeeTotal).' to '.BorrowingFees::money($finalLateFeeTotal).': '.$lateFeeOverrideReason.')' : '')
                    .($damagedTotalCount > 0 ? ' ('.$damagedTotalCount.' damaged)' : '')
                    .($missingTotalCount > 0 ? ' ('.$missingTotalCount.' missing · fine '.BorrowingFees::money($missingFineTotal).')' : '')
                    .'.',
                'audit_log_ip_address' => $request->ip(),
                'audit_log_created_at' => now(),
            ]);
            $mailSummary = [
                'damaged_count' => $damagedTotalCount,
                'missing_count' => $missingTotalCount,
                'late_days' => $lateDays,
                'late_fee_total' => round($finalLateFeeTotal, 2),
                'damage_fine_total' => round($damageFineTotal, 2),
                'missing_fine_total' => round($missingFineTotal, 2),
                'fee_total' => round($feeTotal, 2),
            ];
        });

        if ($alreadyReturned) {
            return back()->with('error', 'This equipment has already been returned.');
        }

        if ($quantityError) {
            return back()->with('error', $quantityError);
        }

        if ($slipNo !== '' && class_exists(\App\Support\BorrowingDecisionMail::class)) {
            \App\Support\BorrowingDecisionMail::sendReturned((string) $slipNo, (string) $returnMessage, $mailSummary);
        }

        $damagedCount = (int) ($mailSummary['damaged_count'] ?? 0);
        $missingCount = (int) ($mailSummary['missing_count'] ?? 0);
        $redirect = back()->with('success', $returnMessage);
        if ($damagedCount > 0 || $missingCount > 0) {
            $affectedQueue = $this->findAffectedQueuedReservations(
                (int) $request->input('borrowing_record_id'),
                (string) $slipNo,
                $damagedCount > 0 && $missingCount > 0 ? 'Damaged & Missing' : ($missingCount > 0 ? 'Missing' : 'Damaged')
            );
            if ($affectedQueue !== null) {
                $redirect->with('affected_borrow_queue', $affectedQueue);
            }
        } else {
            $returnedIds = DB::table('borrowing_records_table')
                ->when(
                    $slipNo !== '' && Schema::hasColumn('borrowing_records_table', 'borrowing_transaction_no'),
                    fn ($q) => $q->where('borrowing_transaction_no', $slipNo),
                    fn ($q) => $q->where('borrowing_record_id', (int) $request->input('borrowing_record_id'))
                )
                ->pluck('borrowing_equipment_id')
                ->map(fn ($id) => (int) $id)
                ->filter(fn ($id) => $id > 0)
                ->unique()
                ->values()
                ->all();

            if ($returnedIds !== []) {
                $nextQueue = app(\App\Services\BorrowingSubmissionService::class)
                    ->queuedReservationsForEquipment($returnedIds);
                if ($nextQueue !== []) {
                    $firstNext = $nextQueue[0];
                    $redirect->with('next_in_queue_borrow', [
                        'slip_no' => $firstNext['slip_no'],
                        'borrower_name' => $firstNext['borrower_name'],
                        'equipment_name' => $firstNext['equipment_name'],
                        'qty' => $firstNext['qty'],
                        'claim_window' => $firstNext['claim_window'],
                        'total_queued' => count($nextQueue),
                    ]);

                    \App\Support\WorkflowNotifier::notifyRole(
                        \App\Support\WorkflowNotifier::ROLE_ADMIN,
                        'borrowing_queue_ready',
                        'Next borrower in queue ready',
                        $firstNext['equipment_name'].' was returned. Queue #1: '.$firstNext['borrower_name'].' ('.$firstNext['slip_no'].', '.$firstNext['claim_window'].') is ready for approval.',
                        route('admin.borrowing.index', ['search' => $firstNext['slip_no']]),
                        ['slip_no' => $firstNext['slip_no']]
                    );
                }
            }
        }

        return $redirect;
    }

    private function findAffectedQueuedReservations(int $returnedRecordId, string $returnedSlipNo, string $incidentLabel): ?array
    {
        $returnedRows = DB::table('borrowing_records_table')
            ->when(
                $returnedSlipNo !== '' && Schema::hasColumn('borrowing_records_table', 'borrowing_transaction_no'),
                fn ($q) => $q->where('borrowing_transaction_no', $returnedSlipNo),
                fn ($q) => $q->where('borrowing_record_id', $returnedRecordId)
            )
            ->get(['borrowing_record_id', 'borrowing_equipment_id']);

        $equipIds = $returnedRows->pluck('borrowing_equipment_id')->filter()->map(fn ($v) => (int) $v)->unique()->values()->all();
        if ($equipIds === []) {
            return null;
        }

        $queued = DB::table('borrowing_records_table as b')
            ->leftJoin('equipment_table as e', 'e.equipment_id', '=', 'b.borrowing_equipment_id')
            ->whereIn('b.borrowing_equipment_id', $equipIds)
            ->whereIn('b.borrowing_status', ['Pending', 'Approved', 'Ready for Pickup'])
            ->when(
                $returnedSlipNo !== '' && Schema::hasColumn('borrowing_records_table', 'borrowing_transaction_no'),
                fn ($q) => $q->where(function ($sub) use ($returnedSlipNo) {
                    $sub->whereNull('b.borrowing_transaction_no')
                        ->orWhere('b.borrowing_transaction_no', '!=', $returnedSlipNo);
                }),
                fn ($q) => $q->where('b.borrowing_record_id', '!=', $returnedRecordId)
            )
            ->orderBy('b.borrowing_date')
            ->get([
                'b.borrowing_record_id',
                'b.borrowing_transaction_no',
                'b.borrowing_borrower_name',
                'b.borrowing_status',
                'b.borrowing_date',
                'b.borrowing_expected_return_date',
                'e.equipment_name',
            ]);

        if ($queued->isEmpty()) {
            return null;
        }

        $slips = [];
        $seenSlips = [];
        $equipmentNames = [];
        foreach ($queued as $qRow) {
            $qSlipNo = trim((string) ($qRow->borrowing_transaction_no ?? ''));
            if ($qSlipNo === '') {
                $qSlipNo = '#'.$qRow->borrowing_record_id;
            }
            if (isset($seenSlips[$qSlipNo])) {
                continue;
            }
            $seenSlips[$qSlipNo] = true;
            $eqName = trim((string) ($qRow->equipment_name ?? 'Equipment'));
            if ($eqName !== '' && ! in_array($eqName, $equipmentNames, true)) {
                $equipmentNames[] = $eqName;
            }
            $from = $qRow->borrowing_date ? Carbon::parse($qRow->borrowing_date)->format('M d, Y g:i A') : '—';
            $to = $qRow->borrowing_expected_return_date ? Carbon::parse($qRow->borrowing_expected_return_date)->format('M d, Y g:i A') : '—';
            $slips[] = [
                'slip_no' => $qSlipNo,
                'borrower_name' => (string) ($qRow->borrowing_borrower_name ?? 'Borrower'),
                'status' => (string) ($qRow->borrowing_status ?? 'Pending'),
                'equipment_name' => $eqName,
                'window' => $from.' → '.$to,
            ];
        }

        if ($slips === []) {
            return null;
        }

        $defaultReason = 'Your reservation could not be fulfilled because '.implode(', ', $equipmentNames).' was recently returned '.strtolower($incidentLabel).' and is currently unavailable for borrowing.';

        return [
            'incident' => $incidentLabel,
            'equipment_names' => $equipmentNames,
            'slips' => $slips,
            'default_reason' => $defaultReason,
        ];
    }

    public function rejectQueuedReservations(Request $request)
    {
        $validated = $request->validate([
            'slip_numbers' => 'required|array|min:1',
            'slip_numbers.*' => 'required|string|max:120',
            'reason' => 'required|string|min:5|max:500',
        ]);

        $reason = trim((string) $validated['reason']);
        $actorId = (int) (Auth::id() ?? 0);
        $svc = app(\App\Services\BorrowingSubmissionService::class);
        $rejected = 0;

        foreach (array_unique($validated['slip_numbers']) as $slipNo) {
            $slipNo = trim((string) $slipNo);
            if ($slipNo === '') {
                continue;
            }
            try {
                if (str_starts_with($slipNo, '#')) {
                    $recId = (int) ltrim($slipNo, '#');
                    if ($recId > 0) {
                        DB::table('borrowing_records_table')
                            ->where('borrowing_record_id', $recId)
                            ->whereIn('borrowing_status', ['Pending', 'Approved', 'Ready for Pickup'])
                            ->update([
                                'borrowing_status' => 'Cancelled',
                                'borrowing_notes' => $reason,
                                'borrowing_updated_at' => now(),
                            ]);
                        $rejected++;
                    }
                    continue;
                }

                $firstStatus = (string) (DB::table('borrowing_records_table')
                    ->where('borrowing_transaction_no', $slipNo)
                    ->whereIn('borrowing_status', ['Pending', 'Approved', 'Ready for Pickup'])
                    ->value('borrowing_status') ?? '');

                if ($firstStatus === 'Pending') {
                    $svc->denyPendingSlip($slipNo, $actorId, $reason);
                    $rejected++;
                } elseif (in_array($firstStatus, ['Approved', 'Ready for Pickup'], true)) {
                    $svc->cancelReadySlip($slipNo, $actorId, $reason);
                    $rejected++;
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('rejectQueuedReservations failed for slip '.$slipNo.': '.$e->getMessage());
            }
        }

        if ($rejected > 0) {
            $this->logActivity(
                'Rejected queued reservations',
                'Borrowing',
                'borrowing_records_table',
                null,
                "Rejected {$rejected} queued reservation(s) due to unavailable equipment: {$reason}"
            );
        }

        return back()->with(
            $rejected > 0 ? 'success' : 'error',
            $rejected > 0
                ? "Rejected {$rejected} queued reservation".($rejected === 1 ? '' : 's').' and notified the borrower(s).'
                : 'No eligible queued reservations were found to reject.'
        );
    }

    /**
     * Record Cashier OR# payment or waive assessed borrowing fines for a slip.
     */
    public function settleBorrowingFee(Request $request, int $record)
    {
        abort_unless(\App\Support\RoleAccess::isAdmin(Auth::user()), 403);

        $row = DB::table('borrowing_records_table')
            ->where('borrowing_record_id', $record)
            ->first();

        if (! $row) {
            return back()->with('error', 'Borrowing record not found.');
        }

        $validated = $request->validate([
            'action' => 'required|in:paid,waived',
            'or_number' => 'nullable|string|max:60',
            'notes' => 'nullable|string|max:255',
        ]);

        $action = $validated['action'];
        $orNo = trim((string) ($validated['or_number'] ?? ''));
        $notes = trim((string) ($validated['notes'] ?? ''));

        if ($action === 'paid' && $orNo === '') {
            return back()->with('error', 'Please enter the Cashier Official Receipt (OR#) number.');
        }

        if ($action === 'waived' && mb_strlen($notes) < 3) {
            return back()->with('error', 'Please enter a justification reason before waiving a borrowing fine.');
        }

        $slipNo = trim((string) ($row->borrowing_transaction_no ?? ''));
        $statusVal = $action === 'paid' ? 'Paid' : 'Waived';
        $now = now();

        DB::table('borrowing_records_table')
            ->when(
                $slipNo !== '' && Schema::hasColumn('borrowing_records_table', 'borrowing_transaction_no'),
                fn ($q) => $q->where('borrowing_transaction_no', $slipNo),
                fn ($q) => $q->where('borrowing_record_id', $record)
            )
            ->where(function ($q) {
                $q->where('borrowing_late_fee', '>', 0)
                    ->orWhere('borrowing_damage_fee', '>', 0);
            })
            ->where(function ($q) {
                $q->whereNull('borrowing_fee_status')
                    ->orWhere('borrowing_fee_status', 'Unpaid')
                    ->orWhere('borrowing_fee_status', '');
            })
            ->update([
                'borrowing_fee_status' => $statusVal,
                'borrowing_fee_or_number' => $action === 'paid' ? $orNo : null,
                'borrowing_fee_paid_at' => $now,
                'borrowing_fee_recorded_by' => Auth::id(),
                'borrowing_fee_settlement_notes' => $notes !== '' ? $notes : null,
            ]);

        $borrowerName = trim((string) ($row->borrowing_borrower_name ?? 'Borrower'));
        $summaryDesc = $action === 'paid'
            ? 'Borrowing fine settled for '.$borrowerName.' ('.($slipNo ?: '#'.$record).') under OR# '.$orNo.($notes !== '' ? ' · '.$notes : '').'.'
            : 'Borrowing fine waived for '.$borrowerName.' ('.($slipNo ?: '#'.$record).')'.($notes !== '' ? ' · '.$notes : '').'.';

        $this->logActivity(
            $action === 'paid' ? 'Settled borrowing fine' : 'Waived borrowing fine',
            'Borrowing',
            'borrowing_records_table',
            $record,
            $summaryDesc
        );

        if ($slipNo !== '' && class_exists(\App\Support\BorrowingDecisionMail::class)) {
            \App\Support\BorrowingDecisionMail::sendReturned($slipNo, $summaryDesc, [
                'email_type' => 'fee_update',
                'fee_action' => $action,
            ]);
        }

        return back()->with('success', $summaryDesc);
    }

    /**
     * Automatically log a Pending Maintenance Report when borrowed equipment is returned Damaged
     * so Maintenance Personnel can inspect, repair, or send it to Replacement Requests.
     */
    private function autoCreateDamagedBorrowReport(
        int $equipmentId,
        int $roomId,
        object $record,
        string $equipmentName,
        string $borrowerName
    ): void {
        if ($equipmentId < 1 || ! Schema::hasTable('reports_table')) {
            return;
        }

        $hasOpen = BorrowReportConflicts::hasOpenReport($equipmentId)
            || DB::table('reports_table')
                ->where('report_equipment_id', $equipmentId)
                ->where('report_current_status', 'For Replacement')
                ->exists();
        if ($hasOpen) {
            return;
        }

        $slipNo = trim((string) ($record->borrowing_transaction_no ?? ('BRW-'.$record->borrowing_record_id)));
        $desc = 'Returned damaged from borrow slip '.$slipNo.' (borrower: '.$borrowerName.'). Assess for repair or replacement.';

        $payload = [
            'report_equipment_id' => $equipmentId,
            'report_room_id' => $roomId > 0 ? $roomId : null,
            'report_suggested_issue' => 'Damaged on borrow return',
            'report_problem_description' => $desc,
            'report_urgency_level' => 'Urgent',
            'report_current_status' => 'Pending',
            'report_is_archived' => false,
            'report_submitted_at' => now(),
        ];
        if (Schema::hasColumn('reports_table', 'report_reporter_employee_id')) {
            $payload['report_reporter_employee_id'] = (string) ($record->borrowing_borrower_employee_id ?? Auth::user()?->user_employee_id ?? 'ADMIN');
        }
        $payload = collect($payload)
            ->filter(fn ($v, $k) => Schema::hasColumn('reports_table', (string) $k))
            ->all();

        $reportId = (int) DB::table('reports_table')->insertGetId($payload);
        if ($reportId > 0) {
            ReportItems::createForReport($reportId, [[
                'equipment_id' => $equipmentId,
                'room_id' => $roomId > 0 ? $roomId : null,
                'suggested_issue' => 'Damaged on borrow return',
                'problem_description' => $desc,
            ]]);

            WorkflowNotifier::toRole(
                WorkflowNotifier::ROLE_MAINTENANCE,
                'Damaged Borrow Return',
                $equipmentName.' ('.$slipNo.') was returned damaged by '.$borrowerName.' and queued for inspection.',
                'damaged_borrow_return',
                'REPORT',
                $reportId,
                '/maintenance/reports/all'
            );
        }
    }

    private function resolveEquipmentUnitCost(?object $equipment): float
    {
        if (! $equipment) {
            return 0.0;
        }
        $rrItemId = (int) ($equipment->equipment_receiving_report_item_id ?? 0);
        $acqSource = strtolower(trim((string) ($equipment->equipment_acquisition_source ?? '')));
        $isProcurement = $rrItemId > 0 || $acqSource === 'procurement';

        $rrPriceCol = Schema::hasTable('receiving_report_items_table')
            ? (Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_unit_price')
                ? 'receiving_report_item_unit_price'
                : (Schema::hasColumn('receiving_report_items_table', 'unit_cost') ? 'unit_cost' : null))
            : null;

        if (! $isProcurement) {
            $eqId = (int) ($equipment->equipment_id ?? 0);
            if (
                $eqId > 0
                && $rrPriceCol !== null
                && Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_equipment_id')
            ) {
                $rrEqCost = DB::table('receiving_report_items_table')
                    ->where('receiving_report_item_equipment_id', $eqId)
                    ->orderByDesc('receiving_report_item_id')
                    ->value($rrPriceCol);
                if ($rrEqCost !== null && (float) $rrEqCost > 0) {
                    return round((float) $rrEqCost, 2);
                }
            }

            return 0.0;
        }

        $cost = (float) ($equipment->equipment_purchase_cost ?? 0);
        if ($cost > 0) {
            return round($cost, 2);
        }
        if ($rrItemId > 0 && $rrPriceCol !== null) {
            $rrCost = DB::table('receiving_report_items_table')
                ->where('receiving_report_item_id', $rrItemId)
                ->value($rrPriceCol);
            if ($rrCost !== null && (float) $rrCost > 0) {
                return round((float) $rrCost, 2);
            }
        }
        $eqId = (int) ($equipment->equipment_id ?? 0);
        if (
            $eqId > 0
            && Schema::hasTable('receiving_report_items_table')
            && Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_equipment_id')
        ) {
            $rrEqCost = DB::table('receiving_report_items_table')
                ->where('receiving_report_item_equipment_id', $eqId)
                ->orderByDesc('receiving_report_item_id')
                ->value('unit_cost');
            if ($rrEqCost !== null && (float) $rrEqCost > 0) {
                return round((float) $rrEqCost, 2);
            }
        }

        return 0.0;
    }

    /**
     * Mark one open borrow line returned and send its equipment back to the chosen destination.
     *
     * @param  array{days:int,late_fee:float,damage_fee:float}  $fees
     */
    private function returnBorrowedLine(
        Request $request,
        object $record,
        ?object $equipment,
        ?object $targetRoom,
        ?object $damagedTargetRoom,
        int $damageTake,
        int $missingTake,
        float $unitCost,
        array $fees,
        string $returnCondition
    ): void {
        $lineQty = max(1, (int) ($record->borrowing_quantity ?? 1));
        $goodTake = max(0, $lineQty - $damageTake - $missingTake);
        $sync = $this->syncEquipmentAfterReturn(
            $request,
            $record,
            $equipment,
            $targetRoom,
            $damagedTargetRoom,
            $goodTake,
            $damageTake,
            $missingTake,
            $unitCost,
            $returnCondition,
            0
        );

        $overrideId = $missingTake > 0
            ? ($sync['missing_equipment_id'] ?? null)
            : ($damageTake > 0 ? ($sync['damaged_equipment_id'] ?? null) : null);

        $extraNote = $missingTake > 0
            ? 'Missing '.$missingTake.' unit(s) · Borrower fine: '.BorrowingFees::money(round($unitCost * $missingTake, 2))
            : null;

        $returnedRoomId = $returnCondition === 'Missing'
            ? null
            : ($returnCondition === 'Damaged'
                ? ($sync['damaged_room_id'] ?? $sync['room_id'])
                : $sync['room_id']);

        $this->markBorrowLineReturned(
            $request,
            (int) $record->borrowing_record_id,
            $returnCondition,
            $fees,
            $returnedRoomId,
            $overrideId,
            $extraNote
        );
    }

    /**
     * Return part of a line and leave the rest out. Mixed Good / Damaged / Missing conditions are stored as separate returned rows.
     */
    private function returnPartialQuantity(
        Request $request,
        object $record,
        ?object $equipment,
        ?object $goodTargetRoom,
        ?object $damagedTargetRoom,
        int $goodTake,
        int $damageTake,
        int $missingTake,
        float $unitCost,
        int $lateDays,
        float $latePerUnit,
        float $damagePerUnit
    ): void {
        $lineQty = max(1, (int) ($record->borrowing_quantity ?? 1));
        $take = $goodTake + $damageTake + $missingTake;
        $stillOut = max(0, $lineQty - $take);

        if ($stillOut > 0) {
            DB::table('borrowing_records_table')
                ->where('borrowing_record_id', $record->borrowing_record_id)
                ->update(['borrowing_quantity' => $stillOut]);
        }

        $primaryCondition = $missingTake > 0 ? 'Missing' : ($damageTake > 0 ? 'Damaged' : 'Good');
        $sync = $this->syncEquipmentAfterReturn(
            $request,
            $record,
            $equipment,
            $goodTargetRoom,
            $damagedTargetRoom,
            $goodTake,
            $damageTake,
            $missingTake,
            $unitCost,
            $primaryCondition,
            $stillOut
        );

        $goodReturnedRoomId = $sync['room_id'];
        $damagedReturnedRoomId = $sync['damaged_room_id'] ?? ($damagedTargetRoom->room_id ?? $sync['room_id']);
        $damagedEquipmentId = $sync['damaged_equipment_id'];
        $missingEquipmentId = $sync['missing_equipment_id'];

        $usedExisting = $stillOut > 0;
        $writeReturned = function (int $qty, string $condition, float $chargeFee, mixed $destRoomId, ?int $overrideEquipmentId = null, ?string $extraNote = null) use (
            $request,
            $record,
            $lateDays,
            $latePerUnit,
            &$usedExisting
        ) {
            if ($qty <= 0) {
                return;
            }
            $fees = [
                'days' => $lateDays,
                'late_fee' => round($latePerUnit * $qty, 2),
                'damage_fee' => $chargeFee,
            ];
            if (! $usedExisting) {
                $usedExisting = true;
                DB::table('borrowing_records_table')
                    ->where('borrowing_record_id', $record->borrowing_record_id)
                    ->update(['borrowing_quantity' => $qty]);
                $this->markBorrowLineReturned(
                    $request,
                    (int) $record->borrowing_record_id,
                    $condition,
                    $fees,
                    $destRoomId,
                    $overrideEquipmentId,
                    $extraNote
                );

                return;
            }
            $this->insertReturnedCopy($request, $record, $qty, $condition, $fees, $destRoomId, $overrideEquipmentId, $extraNote);
        };

        $missingNote = $missingTake > 0
            ? 'Missing '.$missingTake.' unit(s) · Borrower fine: '.BorrowingFees::money(round($unitCost * $missingTake, 2))
            : null;
        $writeReturned($missingTake, 'Missing', round($unitCost * $missingTake, 2), null, $missingEquipmentId, $missingNote);
        $writeReturned($damageTake, 'Damaged', round($damagePerUnit * $damageTake, 2), $damagedReturnedRoomId, $damagedEquipmentId);
        $writeReturned($goodTake, 'Good', 0, $goodReturnedRoomId);
    }

    /**
     * @param  array{days:int,late_fee:float,damage_fee:float}  $fees
     */
    private function markBorrowLineReturned(
        Request $request,
        int $recordId,
        string $returnCondition,
        array $fees,
        mixed $returnedToRoomId,
        ?int $overrideEquipmentId = null,
        ?string $extraRemarks = null
    ): void {
        $baseRemarks = trim((string) $request->input('remarks', ''));
        $mergedRemarks = implode(' · ', array_filter([$baseRemarks, $extraRemarks]));
        $borrowReturn = [
            'borrowing_status' => 'Returned',
            'borrowing_actual_return_date' => now(),
            'borrowing_return_condition' => $returnCondition,
            'borrowing_return_remarks' => $mergedRemarks !== '' ? $mergedRemarks : null,
            'borrowing_returned_by' => Auth::id(),
            'borrowing_returned_to_room_id' => $returnedToRoomId,
        ];
        if ($overrideEquipmentId && $overrideEquipmentId > 0) {
            $borrowReturn['borrowing_equipment_id'] = $overrideEquipmentId;
        }
        if (Schema::hasColumn('borrowing_records_table', 'borrowing_late_days')) {
            $borrowReturn['borrowing_late_days'] = $fees['days'];
        }
        if (Schema::hasColumn('borrowing_records_table', 'borrowing_late_fee')) {
            $borrowReturn['borrowing_late_fee'] = $fees['late_fee'];
        }
        if (Schema::hasColumn('borrowing_records_table', 'borrowing_damage_fee')) {
            $borrowReturn['borrowing_damage_fee'] = $fees['damage_fee'];
        }
        if (Schema::hasColumn('borrowing_records_table', 'borrowing_fee_status')) {
            $borrowReturn['borrowing_fee_status'] = (($fees['late_fee'] ?? 0) + ($fees['damage_fee'] ?? 0)) > 0 ? 'Unpaid' : null;
        }

        DB::table('borrowing_records_table')
            ->where('borrowing_record_id', $recordId)
            ->update($borrowReturn);
    }

    /**
     * @param  array{days:int,late_fee:float,damage_fee:float}  $fees
     */
    private function insertReturnedCopy(
        Request $request,
        object $record,
        int $qty,
        string $returnCondition,
        array $fees,
        mixed $returnedToRoomId,
        ?int $overrideEquipmentId = null,
        ?string $extraRemarks = null
    ): void {
        $baseRemarks = trim((string) $request->input('remarks', ''));
        $mergedRemarks = implode(' · ', array_filter([$baseRemarks, $extraRemarks]));
        $copy = (array) $record;
        unset($copy['borrowing_record_id']);
        if ($overrideEquipmentId && $overrideEquipmentId > 0) {
            $copy['borrowing_equipment_id'] = $overrideEquipmentId;
        }
        $copy['borrowing_quantity'] = $qty;
        $copy['borrowing_status'] = 'Returned';
        $copy['borrowing_actual_return_date'] = now();
        $copy['borrowing_return_condition'] = $returnCondition;
        $copy['borrowing_return_remarks'] = $mergedRemarks !== '' ? $mergedRemarks : null;
        $copy['borrowing_returned_by'] = Auth::id();
        $copy['borrowing_returned_to_room_id'] = $returnedToRoomId;
        if (array_key_exists('borrowing_late_days', $copy)) {
            $copy['borrowing_late_days'] = $fees['days'];
        }
        if (array_key_exists('borrowing_late_fee', $copy)) {
            $copy['borrowing_late_fee'] = $fees['late_fee'];
        }
        if (array_key_exists('borrowing_damage_fee', $copy)) {
            $copy['borrowing_damage_fee'] = $fees['damage_fee'];
        }
        if (array_key_exists('borrowing_fee_status', $copy)) {
            $copy['borrowing_fee_status'] = (($fees['late_fee'] ?? 0) + ($fees['damage_fee'] ?? 0)) > 0 ? 'Unpaid' : null;
        }

        DB::table('borrowing_records_table')->insert($copy);
    }

    /**
     * Put returned equipment back in stock (Storage Room or borrowed room).
     * Splits partial Damaged units (Damaged + Under Maintenance in Storage) and Missing units (For Replacement, no return room)
     * so good units remain accurately tracked.
     *
     * @return array{room_id: mixed, damaged_room_id: mixed, damaged_equipment_id: ?int, missing_equipment_id: ?int}
     */
    private function syncEquipmentAfterReturn(
        Request $request,
        object $record,
        ?object $equipment,
        ?object $targetRoom,
        ?object $damagedTargetRoom,
        int $goodTake,
        int $damageTake,
        int $missingTake,
        float $unitCost,
        string $returnCondition,
        int $stillOnThisLine
    ): array {
        $returnedToRoomId = $equipment->equipment_room_id ?? null;
        $damagedDestRoomId = ($damagedTargetRoom && (int) $damagedTargetRoom->room_id > 0)
            ? (int) $damagedTargetRoom->room_id
            : (($targetRoom && (int) $targetRoom->room_id > 0)
                ? (int) $targetRoom->room_id
                : (int) ($equipment->equipment_room_id ?? 0));

        if (! $equipment) {
            return [
                'room_id' => $returnedToRoomId,
                'damaged_room_id' => $damagedDestRoomId ?: $returnedToRoomId,
                'damaged_equipment_id' => null,
                'missing_equipment_id' => null,
            ];
        }

        $stock = max(1, (int) ($equipment->equipment_quantity ?? 1));
        $remainingOnLoan = (int) DB::table('borrowing_records_table')
            ->where('borrowing_equipment_id', $record->borrowing_equipment_id)
            ->where('borrowing_record_id', '!=', $record->borrowing_record_id)
            ->whereIn('borrowing_status', ['Borrowed', 'Overdue'])
            ->sum('borrowing_quantity')
            + max(0, $stillOnThisLine);

        $currentRoom = DB::table('rooms_table')->where('room_id', $equipment->equipment_room_id)->first();
        $isSingle = ($equipment->equipment_tracking_mode ?? 'Individual') !== 'Bulk' || $stock <= 1;
        $wholeRowWasOut = ($equipment->equipment_inventory_status ?? '') === 'Borrowed';
        $destRoomId = $damagedDestRoomId;
        $damagedEquipmentId = null;
        $missingEquipmentId = null;
        $borrowerName = (string) ($record->borrowing_borrower_name ?? 'borrower');

        $splitOffUnits = function (int $qty, string $condition, string $invStatus, int $roomId, string $ledgerRemark) use ($equipment, $record): int {
            $copy = (array) $equipment;
            $insert = [];
            foreach ($copy as $key => $value) {
                if (! is_string($key) || ! str_starts_with($key, 'equipment_') || $key === 'equipment_id') {
                    continue;
                }
                $insert[$key] = $value;
            }
            $insert['equipment_quantity'] = $qty;
            $insert['equipment_tracking_mode'] = $qty > 1 ? EquipmentTrackingModes::BULK : EquipmentTrackingModes::INDIVIDUAL;
            $insert['equipment_condition_status'] = $condition;
            $insert['equipment_inventory_status'] = $invStatus;
            $insert['equipment_room_id'] = $roomId ?: $equipment->equipment_room_id;
            $insert['equipment_placement_zone'] = 'Holding';
            $insert['equipment_current_location'] = 'Holding';
            $insert['equipment_position_x'] = 50;
            $insert['equipment_position_y'] = 90;
            $insert['equipment_created_at'] = now();

            foreach (['workstation_slot_id', 'workstation_id', 'workstation_template_slot_id'] as $slotCol) {
                if (Schema::hasColumn('equipment_table', $slotCol)) {
                    $insert[$slotCol] = null;
                }
            }
            foreach (['equipment_asset_tag', 'equipment_qr_code', 'equipment_serial_number'] as $uniqueCol) {
                if (array_key_exists($uniqueCol, $insert)) {
                    $insert[$uniqueCol] = null;
                }
            }
            $insert = collect($insert)
                ->filter(fn ($value, $key) => Schema::hasColumn('equipment_table', (string) $key))
                ->all();

            $newId = (int) DB::table('equipment_table')->insertGetId($insert);

            if (EquipmentStockLedger::enabled()) {
                EquipmentStockLedger::post((int) $record->borrowing_equipment_id, EquipmentStockLedger::ADJUSTMENT, -$qty, [
                    'room_id' => (int) ($equipment->equipment_room_id ?? 0) ?: null,
                    'reference_type' => 'borrowing_record',
                    'reference_id' => (int) $record->borrowing_record_id,
                    'remarks' => $ledgerRemark.' (split into #'.$newId.')',
                ]);
                EquipmentStockLedger::post($newId, EquipmentStockLedger::ADJUSTMENT, $qty, [
                    'room_id' => $roomId ?: null,
                    'reference_type' => 'borrowing_record',
                    'reference_id' => (int) $record->borrowing_record_id,
                    'remarks' => 'Split from equipment #'.$record->borrowing_equipment_id.' — '.$ledgerRemark,
                ]);
            }

            return $newId;
        };

        $specialTotal = $damageTake + $missingTake;
        if ($specialTotal > 0 && ! $isSingle && $specialTotal < $stock) {
            $remainingGoodStock = max(1, $stock - $specialTotal);
            $sourceStatus = $remainingOnLoan >= $remainingGoodStock
                ? EquipmentInventoryStatuses::BORROWED
                : EquipmentInventoryStatuses::ACTIVE;

            DB::table('equipment_table')
                ->where('equipment_id', $record->borrowing_equipment_id)
                ->update([
                    'equipment_quantity' => $remainingGoodStock,
                    'equipment_inventory_status' => $sourceStatus,
                ]);

            if ($damageTake > 0) {
                $damagedEquipmentId = $splitOffUnits(
                    $damageTake,
                    'Damaged',
                    EquipmentInventoryStatuses::UNDER_MAINTENANCE,
                    $destRoomId,
                    $damageTake.' unit(s) returned damaged by '.$borrowerName
                );
                EquipmentConditionHistory::record(
                    $damagedEquipmentId,
                    $equipment->equipment_condition_status ?? 'Good',
                    'Damaged',
                    'borrow_return',
                    $damageTake.' unit(s) returned damaged by '.$borrowerName
                );
                $this->logActivity(
                    'Returned damaged equipment',
                    'Equipment',
                    'equipment_table',
                    (int) $record->borrowing_equipment_id,
                    'Split '.$damageTake.' damaged unit(s) from '.$equipment->equipment_name.' on borrow return.'
                );
                $this->autoCreateDamagedBorrowReport($damagedEquipmentId, $destRoomId, $record, (string) $equipment->equipment_name, $borrowerName);
            }

            if ($missingTake > 0) {
                $fineStr = BorrowingFees::money(round($unitCost * $missingTake, 2));
                $missingEquipmentId = $splitOffUnits(
                    $missingTake,
                    'Missing',
                    EquipmentInventoryStatuses::MISSING,
                    (int) ($equipment->equipment_room_id ?? 0),
                    $missingTake.' unit(s) marked missing by '.$borrowerName.' (fine '.$fineStr.')'
                );
                EquipmentConditionHistory::record(
                    $missingEquipmentId,
                    $equipment->equipment_condition_status ?? 'Good',
                    'Missing',
                    'borrow_return',
                    $missingTake.' unit(s) marked missing by '.$borrowerName
                );
                $this->logActivity(
                    'Marked borrowed equipment missing',
                    'Equipment',
                    'equipment_table',
                    $missingEquipmentId,
                    $missingTake.' × '.$equipment->equipment_name.' marked missing on return from '.$borrowerName.'. Fine obligated: '.$fineStr.'.'
                );
            }
        } elseif (! $isSingle && $damageTake > 0 && $missingTake > 0 && $specialTotal >= $stock) {
            // All units returned as a mix of Damaged and Missing:
            // Keep the damaged portion on the source row (Under Maintenance) and split off the missing portion (For Replacement).
            DB::table('equipment_table')
                ->where('equipment_id', $record->borrowing_equipment_id)
                ->update([
                    'equipment_quantity' => max(1, $damageTake),
                    'equipment_condition_status' => 'Damaged',
                    'equipment_inventory_status' => EquipmentInventoryStatuses::UNDER_MAINTENANCE,
                ]);
            EquipmentConditionHistory::record(
                (int) $record->borrowing_equipment_id,
                $equipment->equipment_condition_status ?? 'Good',
                'Damaged',
                'borrow_return',
                $damageTake.' unit(s) returned damaged by '.$borrowerName
            );
            $damagedEquipmentId = (int) $record->borrowing_equipment_id;
            $this->logActivity(
                'Returned damaged equipment',
                'Equipment',
                'equipment_table',
                $damagedEquipmentId,
                $damageTake.' unit(s) of '.$equipment->equipment_name.' returned damaged by '.$borrowerName.'.'
            );
            $this->autoCreateDamagedBorrowReport($damagedEquipmentId, $destRoomId, $record, (string) $equipment->equipment_name, $borrowerName);

            $fineStr = BorrowingFees::money(round($unitCost * $missingTake, 2));
            $missingEquipmentId = $splitOffUnits(
                $missingTake,
                'Missing',
                EquipmentInventoryStatuses::MISSING,
                (int) ($equipment->equipment_room_id ?? 0),
                $missingTake.' unit(s) marked missing by '.$borrowerName.' (fine '.$fineStr.')'
            );
            EquipmentConditionHistory::record(
                $missingEquipmentId,
                $equipment->equipment_condition_status ?? 'Good',
                'Missing',
                'borrow_return',
                $missingTake.' unit(s) marked missing by '.$borrowerName
            );
            $this->logActivity(
                'Marked borrowed equipment missing',
                'Equipment',
                'equipment_table',
                $missingEquipmentId,
                $missingTake.' × '.$equipment->equipment_name.' marked missing on return from '.$borrowerName.'. Fine obligated: '.$fineStr.'.'
            );
        } elseif ($missingTake > 0 && $damageTake === 0) {
            $fineStr = BorrowingFees::money(round($unitCost * $missingTake, 2));
            $nextMissingStatus = $remainingOnLoan >= $stock
                ? EquipmentInventoryStatuses::BORROWED
                : EquipmentInventoryStatuses::MISSING;
            $missingUpdate = [
                'equipment_inventory_status' => $nextMissingStatus,
            ];
            if ($nextMissingStatus === EquipmentInventoryStatuses::MISSING) {
                $missingUpdate['equipment_condition_status'] = 'Missing';
            }
            DB::table('equipment_table')
                ->where('equipment_id', $record->borrowing_equipment_id)
                ->update($missingUpdate);
            if ($nextMissingStatus === EquipmentInventoryStatuses::MISSING) {
                EquipmentConditionHistory::record(
                    (int) $record->borrowing_equipment_id,
                    $equipment->equipment_condition_status ?? 'Good',
                    'Missing',
                    'borrow_return',
                    $equipment->equipment_name.' marked missing on return from '.$borrowerName
                );
            }
            $this->logActivity(
                'Marked borrowed equipment missing',
                'Equipment',
                'equipment_table',
                (int) $record->borrowing_equipment_id,
                $equipment->equipment_name.' marked missing on return from '.$borrowerName.' and set to Missing. Fine obligated: '.$fineStr.'.'
            );

            // Missing items do not physically return to storage or any room.
            return [
                'room_id' => null,
                'damaged_room_id' => null,
                'damaged_equipment_id' => null,
                'missing_equipment_id' => (int) $record->borrowing_equipment_id,
            ];
        } else {
            $allDamaged = $damageTake > 0;
            $nextStatus = $remainingOnLoan >= $stock
                ? EquipmentInventoryStatuses::BORROWED
                : ($allDamaged ? EquipmentInventoryStatuses::UNDER_MAINTENANCE : EquipmentInventoryStatuses::ACTIVE);
            $heldForReport = $nextStatus === EquipmentInventoryStatuses::ACTIVE
                && BorrowReportConflicts::hasOpenReport((int) $record->borrowing_equipment_id);
            if ($heldForReport) {
                $nextStatus = EquipmentInventoryStatuses::UNDER_MAINTENANCE;
            }

            $equipmentUpdate = [
                'equipment_inventory_status' => $nextStatus,
            ];
            if ($allDamaged) {
                $equipmentUpdate['equipment_condition_status'] = 'Damaged';
            } elseif ($heldForReport) {
                $equipmentUpdate['equipment_condition_status'] = EquipmentConditions::UNDER_MAINTENANCE;
            }
            DB::table('equipment_table')
                ->where('equipment_id', $record->borrowing_equipment_id)
                ->update($equipmentUpdate);

            if ($allDamaged) {
                EquipmentConditionHistory::record(
                    (int) $record->borrowing_equipment_id,
                    $equipment->equipment_condition_status ?? null,
                    'Damaged',
                    'borrow_return',
                    'Damage found when the borrowed item was returned by '.$borrowerName
                );
                $this->logActivity(
                    'Returned damaged equipment',
                    'Equipment',
                    'equipment_table',
                    (int) $record->borrowing_equipment_id,
                    $equipment->equipment_name.' was returned damaged by '.$borrowerName.' and set to Under Maintenance.'
                );
                $this->autoCreateDamagedBorrowReport((int) $record->borrowing_equipment_id, $destRoomId, $record, (string) $equipment->equipment_name, $borrowerName);
            } else {
                $this->logActivity(
                    'Returned borrowed equipment',
                    'Equipment',
                    'equipment_table',
                    (int) $record->borrowing_equipment_id,
                    $equipment->equipment_name.' was returned in good condition by '.$borrowerName.'.'
                        .($heldForReport ? ' Kept Under Maintenance because it has an open maintenance report.' : '')
                );
            }
        }

        // Move the returned item to its physical destination:
        // - Damaged items always route to Storage Room ($damagedTargetRoom)
        // - Good items route to the chosen Return To destination ($targetRoom: borrowed-from room or Storage Room)
        $moveDestination = ($damageTake > 0 && $goodTake === 0)
            ? ($damagedTargetRoom ?? $targetRoom)
            : $targetRoom;

        $needsRoomMove = $moveDestination
            && (int) $moveDestination->room_id !== (int) ($equipment->equipment_room_id ?? 0)
            && $remainingOnLoan === 0
            && ($isSingle || $wholeRowWasOut);

        if ($needsRoomMove) {
            if (RoomCategories::isStorageType($moveDestination->room_type ?? null)) {
                $assignment = PropertyAssignments::current((int) $record->borrowing_equipment_id);
                if ($assignment) {
                    PropertyAssignments::returnAssignment(
                        (int) $assignment->assignment_id,
                        $returnCondition === 'Good' ? 'Good' : 'Damaged',
                        'Returned to storage after borrowing.'
                    );
                }

                DB::table('equipment_table')
                    ->where('equipment_id', $record->borrowing_equipment_id)
                    ->update([
                        'workstation_slot_id' => null,
                        'workstation_id' => null,
                        'workstation_template_slot_id' => null,
                    ]);
            }

            $this->recordInventoryTransfer(
                $request,
                DB::table('equipment_table')->where('equipment_id', $record->borrowing_equipment_id)->first(),
                $currentRoom,
                $moveDestination,
                ['type' => null, 'department_id' => null, 'custodian_id' => null, 'label' => null, 'error' => null],
                false,
                'Returned from borrowing by '.$borrowerName.'.',
                Auth::id(),
                Auth::id()
            );

            return [
                'room_id' => $moveDestination->room_id,
                'damaged_room_id' => $damagedDestRoomId ?: $moveDestination->room_id,
                'damaged_equipment_id' => $damagedEquipmentId,
                'missing_equipment_id' => $missingEquipmentId,
            ];
        }

        return [
            'room_id' => $moveDestination ? $moveDestination->room_id : $returnedToRoomId,
            'damaged_room_id' => $damagedDestRoomId ?: $returnedToRoomId,
            'damaged_equipment_id' => $damagedEquipmentId,
            'missing_equipment_id' => $missingEquipmentId,
        ];
    }

    public function archiveBorrowing(Request $request, int $id)
    {
        if (! Schema::hasColumn('borrowing_records_table', 'borrowing_is_archived')) {
            return back()->with('error', 'Archive is not available yet. Please run migrations.');
        }

        $record = DB::table('borrowing_records_table')
            ->where('borrowing_record_id', $id)
            ->first();

        if (! $record) {
            return back()->with('error', 'Borrowing record not found.');
        }

        if (! in_array(($record->borrowing_status ?? ''), ['Returned', 'Denied'], true)) {
            return back()->with('error', 'Only returned or denied borrowing records can be archived.');
        }

        if (! empty($record->borrowing_is_archived)) {
            return back()->with('info', 'This record is already archived.');
        }

        DB::table('borrowing_records_table')
            ->where('borrowing_record_id', $id)
            ->update(['borrowing_is_archived' => true]);

        DB::table('audit_logs_table')->insert([
            'audit_log_user_id' => Auth::id(),
            'audit_log_action' => 'Archived borrowing record',
            'audit_log_module' => 'Borrowing',
            'audit_log_table_name' => 'borrowing_records_table',
            'audit_log_reference_id' => $id,
            'audit_log_description' => 'Archived returned borrowing record #'.$id
                .' for '.($record->borrowing_borrower_name ?? 'borrower').'.',
            'audit_log_ip_address' => $request->ip(),
            'audit_log_created_at' => now(),
        ]);

        return back()->with('success', 'Borrowing record archived.');
    }

    public function unarchiveBorrowing(Request $request, int $id)
    {
        if (! Schema::hasColumn('borrowing_records_table', 'borrowing_is_archived')) {
            return back()->with('error', 'Archive is not available yet. Please run migrations.');
        }

        $record = DB::table('borrowing_records_table')
            ->where('borrowing_record_id', $id)
            ->first();

        if (! $record) {
            return back()->with('error', 'Borrowing record not found.');
        }

        if (empty($record->borrowing_is_archived)) {
            return back()->with('info', 'This record is not archived.');
        }

        DB::table('borrowing_records_table')
            ->where('borrowing_record_id', $id)
            ->update(['borrowing_is_archived' => false]);

        DB::table('audit_logs_table')->insert([
            'audit_log_user_id' => Auth::id(),
            'audit_log_action' => 'Unarchived borrowing record',
            'audit_log_module' => 'Borrowing',
            'audit_log_table_name' => 'borrowing_records_table',
            'audit_log_reference_id' => $id,
            'audit_log_description' => 'Restored borrowing record #'.$id
                .' for '.($record->borrowing_borrower_name ?? 'borrower').' from archive.',
            'audit_log_ip_address' => $request->ip(),
            'audit_log_created_at' => now(),
        ]);

        return back()->with('success', 'Borrowing record restored from archive.');
    }

    /**
     * Destination room picked on the return form (Storage Room or the room it was borrowed from),
     * falling back to the first active storage room.
     */
    private function borrowReturnTargetRoom(int $roomId, int $originRoomId = 0): ?object
    {
        if ($roomId > 0) {
            $picked = DB::table('rooms_table')
                ->where('room_id', $roomId)
                ->when(
                    Schema::hasColumn('rooms_table', 'room_is_archived'),
                    fn ($query) => $query->where(fn ($q) => $q->whereNull('room_is_archived')->orWhere('room_is_archived', false))
                )
                ->first();
            if (
                $picked
                && (
                    RoomCategories::isStorageType($picked->room_type ?? null)
                    || ($originRoomId > 0 && (int) $picked->room_id === $originRoomId)
                )
            ) {
                return $picked;
            }
        }

        return $this->borrowReturnStorageRoom(0);
    }

    /**
     * Storage room picked on the return form, or the first active storage room.
     */
    private function borrowReturnStorageRoom(int $roomId): ?object
    {
        $rooms = DB::table('rooms_table')
            ->where('room_type', RoomCategories::STORAGE_TYPE)
            ->when(
                Schema::hasColumn('rooms_table', 'room_is_archived'),
                fn ($query) => $query->where(fn ($q) => $q->whereNull('room_is_archived')->orWhere('room_is_archived', false))
            )
            ->orderBy('room_name')
            ->get();

        return ($roomId > 0 ? $rooms->firstWhere('room_id', $roomId) : null) ?? $rooms->first();
    }


    /*
    |--------------------------------------------------------------------------
    | INFRASTRUCTURE - 3
    

    public function infrastructure()
    {
        $buildings = DB::table('buildings_table')

            ->orderBy(
                'building_name'
            )

            ->get();

        $floors = DB::table('floors_table')

            ->leftJoin(
                'buildings_table',
                'floors_table.floor_building_id',
                '=',
                'buildings_table.building_id'
            )

            ->select(
                'floors_table.*',
                'buildings_table.building_name'
            )

            ->get();

        $rooms = DB::table('rooms_table')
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

        ->leftJoin(
            'equipment_table',
            'rooms_table.room_id',
            '=',
            'equipment_table.equipment_room_id'
        )

        ->groupBy(
            'rooms_table.room_id'
        )

        ->select(
            'rooms_table.*',
            'floors_table.floor_level',
            'buildings_table.building_name',
            DB::raw(
                'COUNT(equipment_table.equipment_id)
                as equipment_count'
            )
        )

        ->get();

        $totalBuildings = $buildings->count();

        $totalFloors = $floors->count();

        $totalRooms = $rooms->count();

        return view(
            'maintenance-personnel.buildings.index',
            compact(
                'buildings',
                'floors',
                'rooms',
                'totalBuildings',
                'totalFloors',
                'totalRooms'
            )
        );
    }

    public function storeBuilding(Request $request)
    {
        DB::table('buildings_table')

            ->insert([

                'building_name'
                    => $request->building_name

            ]);

        return back()
            ->with(
                'success',
                'Building added successfully.'
            );
    }

    public function updateBuilding(
        Request $request,
        $id
    )
    {
        DB::table(
            'buildings_table'
        )

        ->where(
            'building_id',
            $id
        )

        ->update([

            'building_name'
                =>
                $request->building_name

        ]);

        return back();
    }

    public function deleteBuilding($id)
    {
        DB::table(
            'buildings_table'
        )

        ->where(
            'building_id',
            $id
        )

        ->delete();

        return back();
    }

    public function storeFloor(Request $request)
    {
        DB::table('floors_table')

            ->insert([

                'floor_building_id'
                    => $request->building_id,

                'floor_level'
                    => $request->floor_level

            ]);

        return back()
            ->with(
                'success',
                'Floor added successfully.'
            );
    }

    public function updateFloor(
        Request $request,
        $id
    )
    {
        DB::table(
            'floors_table'
        )

        ->where(
            'floor_id',
            $id
        )

        ->update([

            'floor_building_id'
                =>
                $request->building_id,

            'floor_level'
                =>
                $request->floor_level

        ]);

        return back();
    }

    public function deleteFloor($id)
    {
        DB::table(
            'floors_table'
        )

        ->where(
            'floor_id',
            $id
        )

        ->delete();

        return back();
    }

    public function storeRoom(Request $request)
    {
        DB::table('rooms_table')

            ->insert([

                'room_floor_id'
                    => $request->floor_id,

                'room_name'
                    => $request->room_name

            ]);

        return back()
            ->with(
                'success',
                'Room added successfully.'
            );
    }

    public function updateRoom(
        Request $request,
        $id
    )
    {
        DB::table(
            'rooms_table'
        )

        ->where(
            'room_id',
            $id
        )

        ->update([

            'room_floor_id'
                =>
                $request->floor_id,

            'room_name'
                =>
                $request->room_name

        ]);

        return back();
    }

    public function deleteRoom($id)
    {
        DB::table(
            'rooms_table'
        )

        ->where(
            'room_id',
            $id
        )

        ->delete();

        return back();
    } */





    public function roomDetails($id)
    {
        $room = DB::table('rooms_table')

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

            ->where(
                'room_id',
                $id
            )

            ->first();

        $equipment = DB::table('equipment_table')

            ->where(
                'equipment_room_id',
                $id
            )

            ->get();

        return view(
            'admin.rooms.room-details',
            compact(
                'room',
                'equipment'
            )
        );
    }

    /*
    |--------------------------------------------------------------------------
    | MAINTENANCE SCHEDULES - 4
    |--------------------------------------------------------------------------
    */

    public function updateLifespanBroadcast(Request $request, int $equipment)
    {
        if (! Schema::hasColumn('equipment_table', 'equipment_useful_life_years')) {
            abort(404);
        }

        $validated = $request->validate([
            'equipment_useful_life_years' => 'required|integer|min:1|max:50',
        ]);

        $row = DB::table('equipment_table')->where('equipment_id', $equipment)->first();
        if (! $row) {
            abort(404);
        }

        $years = (int) $validated['equipment_useful_life_years'];
        $previous = $row->equipment_useful_life_years;
        $previousYears = $previous === null || $previous === ''
            ? \App\Support\EquipmentLifecycle::DEFAULT_USEFUL_LIFE_YEARS
            : (int) $previous;

        if ($years === $previousYears) {
            return back()->withErrors([
                'equipment_useful_life_years' => 'This equipment already has a lifespan of '.$years.' '.($years === 1 ? 'year' : 'years').'. Change the number before saving.',
            ]);
        }

        DB::table('equipment_table')
            ->where('equipment_id', $equipment)
            ->update(['equipment_useful_life_years' => $years]);

        if (Schema::hasTable('audit_logs_table')) {
            DB::table('audit_logs_table')->insert([
                'audit_log_user_id' => Auth::id(),
                'audit_log_action' => 'Edited useful lifespan',
                'audit_log_module' => 'Equipment Lifecycle',
                'audit_log_table_name' => 'equipment_table',
                'audit_log_reference_id' => $equipment,
                'audit_log_description' => 'Changed useful lifespan for "'.($row->equipment_name ?? 'equipment').'" from '.$previousYears.' years to '.$years.' years.',
                'audit_log_ip_address' => $request->ip(),
                'audit_log_created_at' => now(),
            ]);
        }

        return back()->with('success', 'Useful lifespan updated to '.$years.' years.');
    }

    public function lifespanBroadcasts(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $filter = (string) $request->query('filter', 'all');
        $roomId = (int) $request->query('room', 0);
        $setId = (string) $request->query('set', 'all');
        if (! in_array($filter, ['all', 'due', 'year', 'later'], true)) {
            $filter = 'all';
        }

        $catalog = \App\Support\EquipmentLifecycle::catalog();
        $membership = \App\Support\ComputerSets::membershipMapForEquipmentIds(
            $catalog->pluck('equipment_id')->map(fn ($id) => (int) $id)->all()
        );
        $catalog = $catalog->map(function ($row) use ($membership) {
            $set = $membership[(int) $row->equipment_id] ?? null;
            $row->computer_set_id = isset($set->computer_set_id) ? (int) $set->computer_set_id : null;
            $row->computer_set_tag = $set->computer_set_tag ?? null;
            $row->computer_set_name = $set->computer_set_name ?? null;

            return $row;
        });
        $rooms = $catalog
            ->filter(fn ($row) => (int) ($row->equipment_room_id ?? 0) > 0 && filled($row->room_name ?? null))
            ->unique(fn ($row) => (int) $row->equipment_room_id)
            ->sortBy(fn ($row) => mb_strtolower((string) $row->room_name))
            ->map(fn ($row) => ['id' => (int) $row->equipment_room_id, 'name' => (string) $row->room_name])
            ->values();
        $computerSets = $catalog
            ->filter(fn ($row) => (int) ($row->computer_set_id ?? 0) > 0)
            ->unique(fn ($row) => (int) $row->computer_set_id)
            ->sortBy(fn ($row) => (string) ($row->computer_set_tag ?: $row->computer_set_name))
            ->map(fn ($row) => [
                'id' => (int) $row->computer_set_id,
                'label' => trim((string) ($row->computer_set_tag ?: $row->computer_set_name)),
            ])
            ->values();

        $rows = $catalog->filter(function ($row) use ($search, $filter, $roomId, $setId) {
            $yearsLeft = (int) ($row->years_remaining ?? 0);
            $status = strtolower(trim((string) ($row->equipment_inventory_status ?? '')));
            $marked = in_array($status, ['for replacement', 'replaced'], true);
            $matchesFilter = match ($filter) {
                'due' => $yearsLeft < 0 || $marked,
                'year' => $yearsLeft === 0 && ! $marked,
                'later' => $yearsLeft > 0 && ! $marked,
                default => true,
            };
            if (! $matchesFilter) {
                return false;
            }
            if ($roomId > 0 && (int) ($row->equipment_room_id ?? 0) !== $roomId) {
                return false;
            }
            if ($setId === 'none' && (int) ($row->computer_set_id ?? 0) > 0) {
                return false;
            }
            if ($setId !== 'all' && $setId !== 'none' && (int) ($row->computer_set_id ?? 0) !== (int) $setId) {
                return false;
            }
            if ($search === '') {
                return true;
            }
            $haystack = mb_strtolower(implode(' ', array_filter([
                $row->equipment_name ?? '',
                $row->room_name ?? '',
                $row->computer_set_tag ?? '',
                $row->computer_set_name ?? '',
                \App\Support\EquipmentIdentity::label($row),
            ])));

            return str_contains($haystack, mb_strtolower($search));
        });

        $rows = \App\Support\EquipmentLifecycle::nearestFirst($rows);

        $focusEquipmentId = (int) $request->query('equipment', 0);
        if ($focusEquipmentId > 0) {
            $rows = $rows->filter(fn ($row) => (int) $row->equipment_id === $focusEquipmentId)->values();
        }

        $page = max(1, (int) $request->query('page', 1));
        $perPage = 12;
        $broadcasts = new \Illuminate\Pagination\LengthAwarePaginator(
            $rows->slice(($page - 1) * $perPage, $perPage)->values(),
            $rows->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('maintenance-personnel.lifespan-broadcasts.index', [
            'broadcasts' => $broadcasts,
            'search' => $search,
            'filter' => $filter,
            'roomId' => $roomId,
            'setId' => $setId,
            'rooms' => $rooms,
            'computerSets' => $computerSets,
            'reachedLife' => \App\Support\AdminDashboardLists::reachedUsefulLife($catalog, ! $request->is('admin/*')),
            'inAdmin' => $request->is('admin/*'),
        ]);
    }

    public function allSchedules(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $rows = collect();

        if (Schema::hasTable('maintenance_schedules_table')) {
            $equipment = DB::table('maintenance_schedules_table as s')
                ->leftJoin('equipment_table as e', 'e.equipment_id', '=', 's.maintenance_schedule_equipment_id')
                ->leftJoin('rooms_table as r', 'r.room_id', '=', 'e.equipment_room_id')
                ->whereNotNull('s.maintenance_schedule_next_date')
                ->orderBy('s.maintenance_schedule_next_date')
                ->get(array_merge([
                    's.maintenance_schedule_title',
                    's.maintenance_schedule_next_date',
                    's.maintenance_schedule_status',
                    's.maintenance_schedule_frequency',
                    'e.equipment_name',
                    'r.room_name',
                ], \App\Support\EquipmentIdentity::columns('e')));

            foreach ($equipment as $row) {
                $when = \Carbon\Carbon::parse($row->maintenance_schedule_next_date)->startOfDay();
                $status = (string) ($row->maintenance_schedule_status ?: 'Active');
                if (strcasecmp($status, 'Completed') !== 0 && $when->lt(today())) {
                    $status = 'Overdue';
                }
                $rows->push([
                    'type' => 'Equipment maintenance',
                    'tone' => 'equipment',
                    'title' => $row->maintenance_schedule_title ?: ($row->equipment_name ?: 'Equipment maintenance'),
                    'detail' => collect([$row->equipment_name, $row->room_name, $row->maintenance_schedule_frequency])->filter()->implode(' · '),
                    'identity' => \App\Support\EquipmentIdentity::label($row),
                    'date' => $when->toDateString(),
                    'date_label' => $when->format('M j, Y'),
                    'status' => $status,
                    'href' => \App\Support\SchedulePortal::schedulesUrl(),
                ]);
            }
        }

        if (\App\Support\RoomInspections::ready()) {
            $rooms = DB::table(\App\Support\RoomInspections::SCHEDULES.' as s')
                ->leftJoin('rooms_table as r', 'r.room_id', '=', 's.room_inspection_schedule_room_id')
                ->whereNotNull('s.room_inspection_schedule_next_date')
                ->orderBy('s.room_inspection_schedule_next_date')
                ->get([
                    's.room_inspection_schedule_title',
                    's.room_inspection_schedule_next_date',
                    's.room_inspection_schedule_status',
                    's.room_inspection_schedule_frequency',
                    'r.room_name',
                ]);

            foreach ($rooms as $row) {
                $when = \Carbon\Carbon::parse($row->room_inspection_schedule_next_date)->startOfDay();
                $status = (string) ($row->room_inspection_schedule_status ?: 'Active');
                if (strcasecmp($status, 'Completed') !== 0 && $when->lt(today())) {
                    $status = 'Overdue';
                }
                $rows->push([
                    'type' => 'Room inspection',
                    'tone' => 'room',
                    'title' => $row->room_inspection_schedule_title ?: 'Room inspection',
                    'detail' => collect([$row->room_name, $row->room_inspection_schedule_frequency])->filter()->implode(' · '),
                    'identity' => '',
                    'date' => $when->toDateString(),
                    'date_label' => $when->format('M j, Y'),
                    'status' => $status,
                    'href' => \App\Support\SchedulePortal::schedulesUrl('/rooms'),
                ]);
            }
        }

        if (Schema::hasTable('semester_inspection_campaigns_table')) {
            $campaigns = DB::table('semester_inspection_campaigns_table')
                ->whereNotNull('campaign_due_date')
                ->whereNotIn('campaign_status', ['Cancelled', 'Archived'])
                ->orderBy('campaign_due_date')
                ->get([
                    'campaign_id',
                    'campaign_title',
                    'campaign_academic_year',
                    'campaign_semester',
                    'campaign_due_date',
                    'campaign_status',
                ]);

            foreach ($campaigns as $row) {
                $when = \Carbon\Carbon::parse($row->campaign_due_date)->startOfDay();
                $status = (string) ($row->campaign_status ?: 'Active');
                if (! in_array($status, ['Completed', 'Cancelled', 'Archived'], true) && $when->lt(today())) {
                    $status = 'Overdue';
                }
                $rows->push([
                    'type' => 'Semestral inspection',
                    'tone' => 'semestral',
                    'title' => $row->campaign_title ?: 'Semestral inspection',
                    'detail' => collect([$row->campaign_semester, $row->campaign_academic_year])->filter()->implode(' · '),
                    'identity' => '',
                    'date' => $when->toDateString(),
                    'date_label' => $when->format('M j, Y'),
                    'status' => $status,
                    'href' => \App\Support\SchedulePortal::semesterUrl('/'.$row->campaign_id),
                ]);
            }
        }

        $rows = $rows->sortBy('date')->values();
        if ($search !== '') {
            $needle = mb_strtolower($search);
            $rows = $rows->filter(function (array $row) use ($needle) {
                $haystack = mb_strtolower(implode(' ', [
                    $row['title'] ?? '',
                    $row['detail'] ?? '',
                    $row['identity'] ?? '',
                    $row['type'] ?? '',
                ]));

                return str_contains($haystack, $needle);
            })->values();
        }

        $calendarSchedulesData = collect();
        if (Schema::hasTable('maintenance_schedules_table')) {
            $calendarSchedulesData = DB::table('maintenance_schedules_table')
                ->leftJoin('equipment_table', 'maintenance_schedules_table.maintenance_schedule_equipment_id', '=', 'equipment_table.equipment_id')
                ->leftJoin('rooms_table', 'equipment_table.equipment_room_id', '=', 'rooms_table.room_id')
                ->leftJoin('equipment_categories_table', 'equipment_table.equipment_category_id', '=', 'equipment_categories_table.equipment_category_id')
                ->select(array_values(array_filter([
                    'maintenance_schedules_table.*',
                    'equipment_table.equipment_name',
                    'equipment_table.equipment_qr_code',
                    'equipment_table.equipment_asset_tag',
                    'equipment_table.equipment_serial_number',
                    Schema::hasColumn('equipment_table', 'equipment_tracking_mode') ? 'equipment_table.equipment_tracking_mode' : null,
                    Schema::hasColumn('equipment_table', 'equipment_quantity') ? 'equipment_table.equipment_quantity' : null,
                    'equipment_table.equipment_brand_name',
                    'equipment_table.equipment_model',
                    'equipment_table.equipment_inventory_status',
                    'equipment_table.equipment_condition_status',
                    'equipment_categories_table.equipment_category_name',
                    'rooms_table.room_name',
                ])))
                ->orderBy('maintenance_schedules_table.maintenance_schedule_next_date')
                ->get();
        }

        return view('maintenance-personnel.maintenance-schedules.all', [
            'rows' => $rows,
            'search' => $search,
            'calendarSchedulesData' => $calendarSchedulesData,
        ]);
    }

    public function schedules(Request $request)
    {
        EquipmentSchedules::healStuckCompletedCycles();

        // =====================================================
        // UPDATE EXPIRED ACTIVE SCHEDULES TO OVERDUE
        // =====================================================

        DB::table('maintenance_schedules_table')

            ->where(
                'maintenance_schedule_status',
                'Active'
            )

            ->whereNotNull(
                'maintenance_schedule_next_date'
            )

            ->whereDate(
                'maintenance_schedule_next_date',
                '<',
                today()
            )

            ->update([

                'maintenance_schedule_status' => 'Overdue',

            ]);


        // =====================================================
        // BASE MAINTENANCE SCHEDULE QUERY
        // USED BY TABLE AND CALENDAR
        // =====================================================

        $schedulesQuery = DB::table('maintenance_schedules_table')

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

            ->leftJoin(
                'equipment_categories_table',
                'equipment_table.equipment_category_id',
                '=',
                'equipment_categories_table.equipment_category_id'
            )

            ->select(
                'maintenance_schedules_table.*',
                'equipment_table.equipment_name',
                'equipment_table.equipment_qr_code',
                'equipment_table.equipment_asset_tag',
                'equipment_table.equipment_serial_number',
                'equipment_table.equipment_room_id',
                'equipment_table.equipment_brand_name',
                'equipment_table.equipment_model',
                'equipment_table.equipment_inventory_status',
                'equipment_table.equipment_condition_status',
                'equipment_categories_table.equipment_category_name',
                'rooms_table.room_name'
            );


        // =====================================================
        // ALL SCHEDULES FOR CALENDAR
        // DO NOT PAGINATE THIS
        // =====================================================

        $calendarSchedulesData = (clone $schedulesQuery)

            ->orderBy(
                'maintenance_schedules_table.maintenance_schedule_next_date',
                'asc'
            )

            ->get();


        // =====================================================
        // BUILD TABLE QUERY
        // FILTERS APPLY ONLY TO THE SCHEDULE LIST
        // CALENDAR DATA REMAINS COMPLETE
        // =====================================================

        $tableSchedulesQuery = clone $schedulesQuery;

        $recordId = max(0, (int) $request->query('record', 0));

        if ($recordId > 0) {
            $record = (clone $schedulesQuery)->where('maintenance_schedules_table.maintenance_schedule_id', $recordId)->first();
            $tableSchedulesQuery->where('maintenance_schedules_table.maintenance_schedule_id', $recordId);
            foreach (['search', 'frequency', 'room', 'status'] as $filter) {
                $request->query->remove($filter);
            }
            $attentionFocus = \App\Support\RecordFocus::make(
                $record ? ($record->maintenance_schedule_title ?: $record->equipment_name ?: 'Schedule #'.$recordId) : 'Schedule #'.$recordId,
                \App\Support\SchedulePortal::schedulesUrl(),
                'schedule'
            );
        } else {
            $attentionFocus = $this->reminderFocus($request, 'schedules', ['status']);

            if ($attentionFocus) {
                MaintenanceAttentionSummary::scopeOverdueSchedules($tableSchedulesQuery);
            }
        }


        // =====================================================
        // SEARCH FILTER
        // =====================================================

        if ($request->filled('search')) {

            $tableSchedulesQuery->where(function ($query) use ($request) {

                $query->where(
                    'equipment_table.equipment_name',
                    'LIKE',
                    '%' . $request->search . '%'
                )

                ->orWhere(
                    'rooms_table.room_name',
                    'LIKE',
                    '%' . $request->search . '%'
                )

                ->orWhere(
                    'maintenance_schedules_table.maintenance_schedule_title',
                    'LIKE',
                    '%' . $request->search . '%'
                )

                ->orWhere(
                    'maintenance_schedules_table.maintenance_schedule_description',
                    'LIKE',
                    '%' . $request->search . '%'
                )

                ->orWhere(
                    'equipment_table.equipment_asset_tag',
                    'LIKE',
                    '%' . $request->search . '%'
                )

                ->orWhere(
                    'equipment_table.equipment_serial_number',
                    'LIKE',
                    '%' . $request->search . '%'
                );

            });

        }


        // =====================================================
        // FREQUENCY FILTER
        // =====================================================

        if ($request->filled('frequency')) {

            $tableSchedulesQuery->where(
                'maintenance_schedules_table.maintenance_schedule_frequency',
                $request->frequency
            );

        }


        // =====================================================
        // ROOM FILTER
        // =====================================================

        if ($request->filled('room')) {

            $tableSchedulesQuery->where(
                'equipment_table.equipment_room_id',
                $request->room
            );

        }


        // =====================================================
        // STATUS FILTER
        // =====================================================

        if ($request->filled('status')) {

            $tableSchedulesQuery->where(
                'maintenance_schedules_table.maintenance_schedule_status',
                $request->status
            );

        }


        // =====================================================
        // PAGINATE FILTERED SCHEDULES
        // =====================================================

        $schedules = $tableSchedulesQuery

            ->orderBy(
                'maintenance_schedules_table.maintenance_schedule_next_date',
                'asc'
            )

            ->paginate(8)

            ->withQueryString();


        // =====================================================
        // GET ACTIVE EQUIPMENT FOR CREATE SCHEDULE MODAL
        // ONLY EQUIPMENT WITH A GENERATED QR CODE
        // =====================================================

        $equipment = DB::table('equipment_table')

            ->leftJoin(
                'rooms_table',
                'equipment_table.equipment_room_id',
                '=',
                'rooms_table.room_id'
            )

            ->where(
                'equipment_inventory_status',
                'Active'
            )

            ->whereNotNull('equipment_table.equipment_qr_code')

            ->where('equipment_table.equipment_qr_code', '!=', '')

            // Hybrid rule: exclude idle (non-borrowable) spare stock in Storage;
            // allow deployed equipment and borrowable Storage pool units.
            ->where(function ($q) {
                $q->whereNull('rooms_table.room_type')
                    ->orWhere('rooms_table.room_type', '!=', RoomCategories::STORAGE_TYPE);
                if (Schema::hasColumn('equipment_table', 'equipment_is_borrowable')) {
                    $q->orWhere('equipment_table.equipment_is_borrowable', 1);
                }
            })

            ->select(
                'equipment_table.*',
                'rooms_table.room_name',
                'rooms_table.room_type'
            )

            ->orderBy(
                'equipment_name'
            )

            ->get();

        $scheduleEquipmentJson = $equipment->map(fn ($item) => [
            'id' => (int) $item->equipment_id,
            'name' => (string) $item->equipment_name,
            'room' => (string) ($item->room_name ?? ''),
            'qr' => (string) ($item->equipment_qr_code ?? ''),
            'assetTag' => (string) ($item->equipment_asset_tag ?? ''),
            'serialNumber' => (string) ($item->equipment_serial_number ?? ''),
        ])->values();


        $rooms = DB::table('rooms_table')
            ->orderBy('room_name')
            ->get(['room_id', 'room_name']);


        // =====================================================
        // ADD SCHEDULE DASHBOARD DATA HERE
        // =====================================================


        // =====================================================
        // TOTAL SCHEDULES
        // =====================================================

        $totalSchedules =
            DB::table('maintenance_schedules_table')
                ->count();


        // =====================================================
        // UPCOMING MAINTENANCE
        //
        // ACTIVE SCHEDULES DUE AFTER TODAY
        // =====================================================

        $upcomingMaintenance =
            DB::table('maintenance_schedules_table')

                ->where(
                    'maintenance_schedule_status',
                    'Active'
                )

                ->whereNotNull(
                    'maintenance_schedule_next_date'
                )

                ->whereDate(
                    'maintenance_schedule_next_date',
                    '>',
                    today()
                )

                ->count();


        // =====================================================
        // COMPLETED MAINTENANCE
        // =====================================================

        $completedMaintenance =
            DB::table('maintenance_schedules_table')

                ->where(
                    'maintenance_schedule_status',
                    'Completed'
                )

                ->count();


        // =====================================================
        // OVERDUE MAINTENANCE
        // =====================================================

        $overdueMaintenance =
            DB::table('maintenance_schedules_table')

                ->where(
                    'maintenance_schedule_status',
                    'Overdue'
                )

                ->count();


        // =====================================================
        // OUTSTANDING SCHEDULES
        //
        // ACTIVE + OVERDUE
        // =====================================================

        $outstandingSchedules =
            DB::table('maintenance_schedules_table')

                ->whereIn(
                    'maintenance_schedule_status',
                    [
                        'Active',
                        'Overdue',
                    ]
                )

                ->count();


        // =====================================================
        // CURRENT MONTH CREATED SCHEDULES
        // =====================================================

        $currentMonthSchedules =
            DB::table('maintenance_schedules_table')

                ->whereBetween(
                    'maintenance_schedule_created_at',
                    [
                        now()->copy()->startOfMonth(),
                        now()->copy()->endOfMonth(),
                    ]
                )

                ->count();


        // =====================================================
        // PREVIOUS MONTH CREATED SCHEDULES
        // =====================================================

        $previousMonthSchedules =
            DB::table('maintenance_schedules_table')

                ->whereBetween(
                    'maintenance_schedule_created_at',
                    [
                        now()
                            ->copy()
                            ->subMonthNoOverflow()
                            ->startOfMonth(),

                        now()
                            ->copy()
                            ->subMonthNoOverflow()
                            ->endOfMonth(),
                    ]
                )

                ->count();


        // =====================================================
        // MONTHLY PERCENTAGE CHANGE
        // =====================================================

        if ($previousMonthSchedules > 0) {

            $scheduleMonthlyPercentage =
                (
                    (
                        $currentMonthSchedules
                        - $previousMonthSchedules
                    )
                    / $previousMonthSchedules
                )
                * 100;

        } elseif ($currentMonthSchedules > 0) {

            $scheduleMonthlyPercentage = null;

        } else {

            $scheduleMonthlyPercentage = 0;

        }


        // =====================================================
        // UPCOMING PERCENTAGE
        // =====================================================

        $upcomingMaintenancePercentage =
            $outstandingSchedules > 0

                ? (
                    $upcomingMaintenance
                    / $outstandingSchedules
                ) * 100

                : 0;


        // =====================================================
        // COMPLETED PERCENTAGE
        // =====================================================

        $completedMaintenancePercentage =
            $totalSchedules > 0

                ? (
                    $completedMaintenance
                    / $totalSchedules
                ) * 100

                : 0;


        // =====================================================
        // OVERDUE PERCENTAGE
        // =====================================================

        $overdueMaintenancePercentage =
            $outstandingSchedules > 0

                ? (
                    $overdueMaintenance
                    / $outstandingSchedules
                ) * 100

                : 0;


        // =====================================================
        // SCHEDULES CREATED PER MONTH
        // LAST 12 MONTHS
        // =====================================================

        $monthlyScheduleRows =
            DB::table('maintenance_schedules_table')

                ->selectRaw(
                    '
                    YEAR(maintenance_schedule_created_at)
                        AS schedule_year,

                    MONTH(maintenance_schedule_created_at)
                        AS schedule_month,

                    COUNT(*)
                        AS schedule_count
                    '
                )

                ->where(
                    'maintenance_schedule_created_at',
                    '>=',
                    now()
                        ->copy()
                        ->subMonths(11)
                        ->startOfMonth()
                )

                ->groupByRaw(
                    '
                    YEAR(maintenance_schedule_created_at),
                    MONTH(maintenance_schedule_created_at)
                    '
                )

                ->orderByRaw(
                    '
                    YEAR(maintenance_schedule_created_at),
                    MONTH(maintenance_schedule_created_at)
                    '
                )

                ->get()

                ->keyBy(function ($row) {

                    return
                        $row->schedule_year
                        . '-'
                        . str_pad(
                            $row->schedule_month,
                            2,
                            '0',
                            STR_PAD_LEFT
                        );

                });


        // =====================================================
        // BUILD COMPLETE 12 MONTH TREND
        // =====================================================

        $scheduleMonthlyTrend = collect();


        for ($i = 11; $i >= 0; $i--) {

            $month = now()
                ->copy()
                ->subMonths($i)
                ->startOfMonth();


            $key = $month->format('Y-m');


            $scheduleMonthlyTrend->push([

                'month' =>
                    $month->format('M'),

                'count' =>
                    (int) (
                        $monthlyScheduleRows
                            ->get($key)
                            ->schedule_count
                        ?? 0
                    ),

            ]);

        }


        // =====================================================
        // RETURN VIEW
        // =====================================================

        return view(
            'maintenance-personnel.maintenance-schedules.index',

            compact(
                'schedules',
                'equipment',
                'scheduleEquipmentJson',
                'rooms',

                // =================================================
                // SCHEDULE DASHBOARD VARIABLES
                // =================================================
                'calendarSchedulesData',

                'totalSchedules',
                'currentMonthSchedules',
                'previousMonthSchedules',
                'scheduleMonthlyPercentage',

                'upcomingMaintenance',
                'upcomingMaintenancePercentage',

                'completedMaintenance',
                'completedMaintenancePercentage',

                'overdueMaintenance',
                'overdueMaintenancePercentage',

                'outstandingSchedules',

                'scheduleMonthlyTrend',

                'attentionFocus'
            )
        );
    }

    // =====================================================
    // TODAY'S MAINTENANCE SCHEDULES
    // =====================================================

    public function todaySchedules()
    {
        // =====================================================
        // GET SCHEDULES DUE TODAY
        // =====================================================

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

            ->whereDate(
                'maintenance_schedules_table.maintenance_schedule_next_date',
                today()
            )

            ->select(

                'maintenance_schedules_table.*',

                'equipment_table.equipment_name',

                'equipment_table.equipment_inventory_status',

                'rooms_table.room_name'

            )

            ->orderBy(
                'maintenance_schedules_table.maintenance_schedule_next_date',
                'asc'
            )

            ->get();


        // =====================================================
        // RETURN TODAY'S SCHEDULE PAGE
        // =====================================================

        return view(
            'maintenance-personnel.schedules.today',
            compact('schedules')
        );
    }

    /*
    |--------------------------------------------------------------------------
    | STORE SCHEDULE
    |--------------------------------------------------------------------------
    */

    public function storeSchedule(Request $request)
    {
        $hasPerEquipment = is_array($request->input('schedules')) && count($request->input('schedules')) > 0;

        if ($hasPerEquipment) {
            $validated = $request->validate([
                'schedules' => ['required', 'array', 'min:1', 'max:100'],
                'schedules.*.equipment_id' => ['required', 'integer', 'distinct', 'exists:equipment_table,equipment_id'],
                'schedules.*.title' => ['required', 'string', 'max:255'],
                'schedules.*.description' => ['nullable', 'string'],
                'schedules.*.frequency' => ['required', 'string', 'max:100'],
                'schedules.*.next_date' => ['required', 'date', 'after_or_equal:today'],
            ], [
                'schedules.*.title.required' => 'Each selected equipment must have a schedule name.',
                'schedules.*.frequency.required' => 'Each selected equipment must have a frequency.',
                'schedules.*.next_date.required' => 'Each selected equipment must have a next maintenance date.',
                'schedules.*.next_date.after_or_equal' => 'Maintenance date cannot be in the past. Please choose today or a future date.',
            ]);

            $entries = array_values($validated['schedules']);
            $equipmentIds = array_values(array_unique(array_map(fn ($e) => (int) $e['equipment_id'], $entries)));
        } else {
            $legacySingle = $request->filled('equipment_id') && ! $request->filled('equipment_ids');

            $validated = $request->validate([
                'equipment_id' => $legacySingle
                    ? ['required', 'integer', 'exists:equipment_table,equipment_id']
                    : ['nullable', 'integer', 'exists:equipment_table,equipment_id'],
                'equipment_ids' => $legacySingle ? ['nullable', 'array'] : ['required', 'array', 'min:1', 'max:100'],
                'equipment_ids.*' => ['required', 'integer', 'exists:equipment_table,equipment_id'],
                'title' => ['required', 'string', 'max:255'],
                'description' => ['nullable', 'string'],
                'frequency' => ['required', 'string', 'max:100'],
                'next_date' => ['required', 'date', 'after_or_equal:today'],
            ], [
                'next_date.after_or_equal' => 'Maintenance date cannot be in the past. Please choose today or a future date.',
            ]);

            $equipmentIds = $legacySingle
                ? [(int) $validated['equipment_id']]
                : array_values(array_unique(array_map('intval', $validated['equipment_ids'])));

            $entries = array_map(fn (int $id) => [
                'equipment_id' => $id,
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'frequency' => $validated['frequency'],
                'next_date' => $validated['next_date'],
            ], $equipmentIds);
        }

        $equipmentRows = DB::table('equipment_table')
            ->leftJoin('rooms_table', 'equipment_table.equipment_room_id', '=', 'rooms_table.room_id')
            ->whereIn('equipment_table.equipment_id', $equipmentIds)
            ->select('equipment_table.*', 'rooms_table.room_type')
            ->get()
            ->keyBy('equipment_id');

        foreach ($entries as $entry) {
            $equipmentId = (int) $entry['equipment_id'];
            $equipment = $equipmentRows->get($equipmentId);
            $schedError = $equipment
                ? EquipmentSchedules::schedulabilityError($equipment, $equipment->room_type ?? null)
                : 'Selected equipment could not be found.';
            if ($schedError !== null) {
                return back()
                    ->withErrors([
                        'equipment_ids' => $schedError,
                    ])
                    ->withInput();
            }

            $dupError = EquipmentSchedules::duplicateScheduleError(
                $equipmentId,
                (string) $entry['title'],
                (string) $entry['frequency'],
                (string) $entry['next_date']
            );
            if ($dupError !== null) {
                $equipName = trim((string) ($equipment->equipment_name ?? ''));
                $prefix = count($entries) > 1 && $equipName !== '' ? "{$equipName}: " : '';
                return back()
                    ->withErrors([
                        'equipment_ids' => $prefix.$dupError,
                    ])
                    ->withInput();
            }
        }

        $createdIds = [];
        $names = [];
        $titles = [];

        DB::transaction(function () use (
            $request,
            $entries,
            $equipmentRows,
            &$createdIds,
            &$names,
            &$titles
        ) {
            foreach ($entries as $entry) {
                $equipmentId = (int) $entry['equipment_id'];
                $equipment = $equipmentRows->get($equipmentId);
                $title = trim((string) $entry['title']);

                $scheduleId = DB::table('maintenance_schedules_table')->insertGetId([
                    'maintenance_schedule_equipment_id' => $equipmentId,
                    'maintenance_schedule_title' => $title,
                    'maintenance_schedule_description' => filled($entry['description'] ?? null) ? trim((string) $entry['description']) : null,
                    'maintenance_schedule_frequency' => $entry['frequency'],
                    'maintenance_schedule_next_date' => $entry['next_date'],
                    'maintenance_schedule_status' => 'Active',
                ]);

                $createdIds[] = $scheduleId;
                $names[] = $equipment->equipment_name ?? 'equipment';
                $titles[] = $title;
            }

            $count = count($createdIds);
            $lastId = (int) end($createdIds);
            $uniqueTitles = array_values(array_unique($titles));

            DB::table('audit_logs_table')->insert([
                'audit_log_user_id' => Auth::id(),
                'audit_log_action' => 'Created maintenance schedule',
                'audit_log_module' => 'Schedules',
                'audit_log_table_name' => 'maintenance_schedules_table',
                'audit_log_reference_id' => $lastId,
                'audit_log_description' => $count > 1
                    ? (count($uniqueTitles) === 1
                        ? ('Created "'.$uniqueTitles[0].'" schedule for '.$count.' equipment: '.implode(', ', $names).'.')
                        : ('Created '.$count.' maintenance schedules for: '.implode(', ', $names).'.'))
                    : ('Created maintenance schedule "'.$titles[0].'" for '.$names[0].'.'),
                'audit_log_ip_address' => $request->ip(),
                'audit_log_created_at' => now(),
            ]);
        });

        $count = count($createdIds);

        return redirect()
            ->back()
            ->with(
                'success',
                $count > 1
                    ? "Created {$count} maintenance schedules."
                    : 'Maintenance schedule created.'
            );
    }

    /*
    |--------------------------------------------------------------------------
    | COMPLETE SCHEDULE
    |--------------------------------------------------------------------------
    */

    public function completeSchedule(Request $request)
    {
        // =====================================================
        // VALIDATE REQUEST
        // =====================================================

        $request->validate([

            'schedule_id' => [
                'required',
                'integer',
                'exists:maintenance_schedules_table,maintenance_schedule_id'
            ],

            'findings' => [
                'required',
                'string'
            ],

            'repair_action' => [
                'required',
                'string'
            ],

            'maintenance_status' => [
                'required',
                'string',
                'max:100'
            ],

            'proof_image' => [
                'nullable',
                'image',
                'max:4096'
            ],

            'parts_used' => ['nullable', 'string', 'max:500'],
            'repair_cost' => ['nullable', 'numeric', 'min:0', 'max:'.\App\Support\InputLimits::COST],
            'downtime_hours' => ['nullable', 'numeric', 'min:0', 'max:'.\App\Support\InputLimits::HOURS],

        ]);


        // =====================================================
        // GET MAINTENANCE SCHEDULE
        // =====================================================

        $schedule = DB::table('maintenance_schedules_table')

            ->where(
                'maintenance_schedule_id',
                $request->schedule_id
            )

            ->first();

        if (! $schedule) {
            return redirect()
                ->back()
                ->with('error', 'Maintenance schedule not found.');
        }

        // =====================================================
        // ONLY WITHIN 7 DAYS OF NEXT DATE (OR OVERDUE)
        // =====================================================

        $blockedReason = EquipmentSchedules::cannotMarkCompleteReason($schedule);
        if ($blockedReason !== null) {
            return redirect()
                ->back()
                ->with('error', $blockedReason);
        }


        // =====================================================
        // GET EQUIPMENT INFORMATION
        //
        // USED FOR RECENT ACTIVITY DESCRIPTION
        // =====================================================

        $equipment = DB::table('equipment_table')

            ->where(
                'equipment_id',
                $schedule->maintenance_schedule_equipment_id
            )

            ->first();


        // =====================================================
        // HANDLE PROOF IMAGE
        // =====================================================

        $proofImage = null;

        if ($request->hasFile('proof_image')) {

            $proofImage = $request
                ->file('proof_image')
                ->store(
                    'maintenance-proofs',
                    'public'
                );
        }


        // =====================================================
        // START TRANSACTION
        // =====================================================

        DB::transaction(function () use (
            $request,
            $schedule,
            $equipment,
            $proofImage
        ) {

            // =================================================
            // CREATE MAINTENANCE HISTORY RECORD
            // =================================================

            $maintenanceHistoryId = DB::table(
                'equipment_maintenance_history_table'
            )

            ->insertGetId(array_filter([

                'equipment_maintenance_equipment_id'
                    => $schedule->maintenance_schedule_equipment_id,

                'equipment_maintenance_personnel_id'
                    => Auth::check()
                        ? Auth::id()
                        : null,

                'equipment_maintenance_findings'
                    => $request->findings,

                'equipment_maintenance_repair_action'
                    => $request->repair_action,

                'equipment_maintenance_status'
                    => $request->maintenance_status,

                'equipment_maintenance_parts_used'
                    => Schema::hasColumn('equipment_maintenance_history_table', 'equipment_maintenance_parts_used')
                        ? $request->input('parts_used')
                        : null,

                'equipment_maintenance_repair_cost'
                    => Schema::hasColumn('equipment_maintenance_history_table', 'equipment_maintenance_repair_cost')
                        ? $request->input('repair_cost')
                        : null,

                'equipment_maintenance_downtime_hours'
                    => Schema::hasColumn('equipment_maintenance_history_table', 'equipment_maintenance_downtime_hours')
                        && $request->filled('downtime_hours')
                        ? round((float) $request->input('downtime_hours'), 2)
                        : null,

                'equipment_maintenance_completed_at'
                    => now(),

                'equipment_maintenance_created_at'
                    => now(),

                'equipment_maintenance_proof_image'
                    => $proofImage,

            ], fn ($value) => $value !== null));


            // =================================================
            // COMPLETE THIS CYCLE → ADVANCE NEXT DATE (RECURRING)
            // =================================================

            DB::table('maintenance_schedules_table')
                ->where(
                    'maintenance_schedule_id',
                    $schedule->maintenance_schedule_id
                )
                ->update(EquipmentSchedules::completionUpdatePayload($schedule));

            if (
                $equipment
                && (string) ($equipment->equipment_inventory_status ?? '') === EquipmentInventoryStatuses::UNDER_MAINTENANCE
                && ! in_array((string) $request->maintenance_status, ['For Replacement', 'Needs Replacement', 'Damaged', 'Critical', 'Condemned'], true)
            ) {
                $hasOpenReport = Schema::hasTable('reports_table') && DB::table('reports_table')
                    ->where('report_equipment_id', $equipment->equipment_id)
                    ->whereIn('report_current_status', ReportGrouping::openStatuses())
                    ->exists();
                if (! $hasOpenReport) {
                    DB::table('equipment_table')
                        ->where('equipment_id', $equipment->equipment_id)
                        ->update([
                            'equipment_inventory_status' => EquipmentInventoryStatuses::ACTIVE,
                            'equipment_condition_status' => EquipmentConditions::GOOD,
                        ]);
                    EquipmentConditionHistory::record(
                        (int) $equipment->equipment_id,
                        $equipment->equipment_condition_status ?? null,
                        EquipmentConditions::GOOD,
                        'maintenance_schedule',
                        'Preventive maintenance schedule #'.$schedule->maintenance_schedule_id.' completed'
                    );
                }
            }


            // =================================================
            // RECENT ACTIVITY
            //
            // THIS WILL APPEAR ON THE DASHBOARD
            // =================================================

            DB::table('audit_logs_table')->insert([

                'audit_log_user_id'
                    => Auth::id(),

                'audit_log_action'
                    => 'Completed maintenance',

                'audit_log_module'
                    => 'Maintenance',

                'audit_log_table_name'
                    => 'equipment_maintenance_history_table',

                'audit_log_reference_id'
                    => $maintenanceHistoryId,

                'audit_log_description'
                    => 'Completed maintenance "'
                    . ($schedule->maintenance_schedule_title ?? 'Maintenance')
                    . '" for '
                    . ($equipment->equipment_name ?? 'equipment')
                    . '.',

                'audit_log_ip_address'
                    => $request->ip(),

                'audit_log_created_at'
                    => now(),

            ]);

        });


        // =====================================================
        // SUCCESS
        // =====================================================

        return redirect()
            ->back()
            ->with(
                'success',
                'Maintenance completed successfully.'
            );
    }

    /*
    |--------------------------------------------------------------------------
    | RESCHEDULE MAINTENANCE
    |--------------------------------------------------------------------------
    */

    public function rescheduleSchedule(Request $request)
    {
        $request->validate([
            'schedule_id' => ['required', 'integer', 'exists:maintenance_schedules_table,maintenance_schedule_id'],
            'new_date' => ['required', 'date', 'after_or_equal:today'],
            'reason' => ['required', 'string'],
        ], [
            'new_date.after_or_equal' => 'New maintenance date cannot be in the past. Please choose today or a future date.',
        ]);

        $schedule = DB::table(
            'maintenance_schedules_table'
        )

        ->where(
            'maintenance_schedule_id',
            $request->schedule_id
        )

        ->first();

        $newDateCarbon = Carbon::parse($request->new_date)->startOfDay();
        $reschedulePayload = [
            'maintenance_schedule_next_date' => $request->new_date,
            'maintenance_schedule_description' => $schedule->maintenance_schedule_description . "\n\nReschedule Reason:\n" . $request->reason,
        ];
        if (
            in_array((string) ($schedule->maintenance_schedule_status ?? ''), ['Overdue', 'Pending'], true)
            && $newDateCarbon->greaterThanOrEqualTo(now()->startOfDay())
        ) {
            $reschedulePayload['maintenance_schedule_status'] = 'Active';
        }

        DB::table('maintenance_schedules_table')
            ->where('maintenance_schedule_id', $request->schedule_id)
            ->update($reschedulePayload);

        return back()->with(
            'success',
            'Schedule rescheduled successfully.'
        );
    }


    /*
    |--------------------------------------------------------------------------
    | DELETE SCHEDULE
    |--------------------------------------------------------------------------
    */

    public function deleteSchedule(Request $request)
    {
        $request->validate([
            'schedule_id' => ['required', 'integer', 'exists:maintenance_schedules_table,maintenance_schedule_id'],
        ]);

        DB::table(
            'maintenance_schedules_table'
        )

        ->where(
            'maintenance_schedule_id',
            $request->schedule_id
        )

        ->delete();

        return back()->with(
            'success',
            'Schedule deleted successfully.'
        );
    }


    /*
    |--------------------------------------------------------------------------
    | DISPOSAL LIST
    |--------------------------------------------------------------------------
    */

    public function disposal(Request $request)
    {
        ReportGrouping::ensureDisposedAppearInDisposalModule();

        // =====================================================
        // BUILD DISPOSAL RECORDS QUERY
        // SEARCH AND FILTERS APPLY BEFORE PAGINATION
        // =====================================================

        $showArchive = $request->is('admin/*')
            && ($request->query('archive') == 1 || $request->query('view') === 'archive');
        $hasArchiveColumn = Schema::hasColumn('disposal_records_table', 'disposal_is_archived');

        // School Administrator sees finalized disposals only, archived or not
        $disposedOnly = $request->is('school-admin/*');

        $query = DB::table('disposal_records_table')

            ->leftJoin(
                'equipment_table',
                'disposal_records_table.disposal_equipment_id',
                '=',
                'equipment_table.equipment_id'
            )

            ->leftJoin(
                'equipment_categories_table',
                'equipment_table.equipment_category_id',
                '=',
                'equipment_categories_table.equipment_category_id'
            )

            ->leftJoin('rooms_table', 'equipment_table.equipment_room_id', '=', 'rooms_table.room_id')
            ->leftJoin('departments_table', 'equipment_table.equipment_department_id', '=', 'departments_table.department_id')
            ->leftJoin('users_table as disposal_users', 'disposal_records_table.disposal_approved_by', '=', 'disposal_users.user_id')

            ->select(
                'disposal_records_table.*',
                'equipment_table.equipment_name',
                'equipment_table.equipment_condition_status',
                'equipment_table.equipment_inventory_status',
                'equipment_table.equipment_asset_tag',
                'equipment_table.equipment_serial_number',
                'equipment_table.equipment_brand_name',
                'equipment_table.equipment_model',
                'equipment_table.equipment_qr_code',
                'equipment_table.equipment_image',
                'equipment_table.equipment_quantity',
                'equipment_table.equipment_purchase_date',
                'equipment_table.equipment_purchase_cost',
                'equipment_table.equipment_acquired_date',
                'equipment_table.equipment_warranty_expiration',
                'equipment_table.equipment_useful_life_years',
                'equipment_table.equipment_acquisition_source',
                'equipment_table.equipment_supplier_name',
                'equipment_table.equipment_reference_number',
                'equipment_table.equipment_current_location',
                'equipment_categories_table.equipment_category_name',
                'rooms_table.room_name',
                'departments_table.department_name',
                'disposal_users.user_full_name as disposed_by_name'
            )

            ->when(
                $hasArchiveColumn && ! $disposedOnly,
                function ($q) use ($showArchive) {
                    $q->where(
                        'disposal_records_table.disposal_is_archived',
                        $showArchive ? 1 : 0
                    );
                }
            )

            ->when(
                $disposedOnly,
                fn ($q) => $q->where('equipment_table.equipment_condition_status', 'Disposed')
            );


        // =====================================================
        // SEARCH FILTER
        // SEARCHES THE ENTIRE DISPOSAL RECORDS TABLE
        // =====================================================

        if ($request->filled('search')) {

            $query->where(function ($q) use ($request) {

                $q->where(
                    'equipment_table.equipment_name',
                    'LIKE',
                    '%' . $request->search . '%'
                )

                ->orWhere(
                    'equipment_categories_table.equipment_category_name',
                    'LIKE',
                    '%' . $request->search . '%'
                )

                ->orWhere(
                    'disposal_records_table.disposal_reason',
                    'LIKE',
                    '%' . $request->search . '%'
                )

                ->orWhere(
                    'disposal_records_table.disposal_area_location',
                    'LIKE',
                    '%' . $request->search . '%'
                )

                ->orWhere('equipment_table.equipment_asset_tag', 'LIKE', '%' . $request->search . '%')
                ->orWhere('equipment_table.equipment_serial_number', 'LIKE', '%' . $request->search . '%')
                ->orWhere('equipment_table.equipment_brand_name', 'LIKE', '%' . $request->search . '%')
                ->orWhere('equipment_table.equipment_model', 'LIKE', '%' . $request->search . '%');

            });

        }


        // =====================================================
        // CATEGORY FILTER
        // =====================================================

        if ($request->filled('category')) {

            $query->where(
                'equipment_table.equipment_category_id',
                $request->category
            );

        }


        // =====================================================
        // CONDITION FILTER
        // =====================================================

        if ($request->filled('condition')) {

            $query->where(
                'equipment_table.equipment_condition_status',
                $request->condition
            );

        }


        // =====================================================
        // REASON FILTER
        // =====================================================

        if ($request->filled('reason')) {

            $query->where(
                'disposal_records_table.disposal_reason',
                $request->reason
            );

        }


        // =====================================================
        // PAGINATE FILTERED DISPOSAL RECORDS
        // =====================================================

        $disposals = $query

            ->orderBy(
                'disposal_records_table.disposal_disposed_at',
                'desc'
            )

            ->paginate(8)

            ->withQueryString();

        // =====================================================
        // GET CATEGORIES FOR CATEGORY FILTER
        // =====================================================

        $categories = DB::table('equipment_categories_table')

            ->orderBy(
                'equipment_category_name',
                'asc'
            )

            ->get();


        // =====================================================
        // GET EQUIPMENT AVAILABLE FOR DISPOSAL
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

            ->whereIn(
                'equipment_table.equipment_condition_status',
                EquipmentConditions::DISPOSABLE
            )

            ->where(
                'equipment_table.equipment_inventory_status',
                '!=',
                EquipmentInventoryStatuses::DISPOSED
            )

            ->select(
                'equipment_table.*',
                'equipment_categories_table.equipment_category_name',
                'rooms_table.room_name as equipment_room_label'
            )

            ->orderBy(
                'equipment_name'
            )

            ->get();


        // =====================================================
        // ADD DISPOSAL DASHBOARD DATA HERE
        // =====================================================


        // =====================================================
        // TOTAL DISPOSAL RECORDS
        // =====================================================

        $totalDisposalRecords =
            DB::table('disposal_records_table')
                ->when(
                    $hasArchiveColumn,
                    fn ($q) => $q->where('disposal_is_archived', 0)
                )
                ->count();


        // =====================================================
        // DAMAGED DISPOSALS
        //
        // DISPOSAL RECORDS WHOSE EQUIPMENT CONDITION
        // IS CURRENTLY DAMAGED
        // =====================================================

        $damagedDisposals =
            DB::table('disposal_records_table')

                ->join(
                    'equipment_table',
                    'disposal_records_table.disposal_equipment_id',
                    '=',
                    'equipment_table.equipment_id'
                )

                ->where(
                    'equipment_table.equipment_condition_status',
                    'Damaged'
                )

                ->when(
                    $hasArchiveColumn,
                    fn ($q) => $q->where('disposal_records_table.disposal_is_archived', 0)
                )

                ->count();


        // =====================================================
        // CURRENTLY DISPOSED EQUIPMENT
        // =====================================================

        $disposedEquipment =
            DB::table('equipment_table')

                ->where(
                    'equipment_inventory_status',
                    'Disposed'
                )

                ->count();


        // =====================================================
        // TOTAL EQUIPMENT
        // =====================================================

        $totalEquipment =
            DB::table('equipment_table')
                ->count();


        // =====================================================
        // CURRENT MONTH DISPOSALS
        // =====================================================

        $currentMonthDisposals =
            DB::table('disposal_records_table')

                ->whereBetween(
                    'disposal_disposed_at',
                    [
                        now()->copy()->startOfMonth(),
                        now()->copy()->endOfMonth(),
                    ]
                )

                ->count();


        // =====================================================
        // PREVIOUS MONTH DISPOSALS
        // =====================================================

        $previousMonthDisposals =
            DB::table('disposal_records_table')

                ->whereBetween(
                    'disposal_disposed_at',
                    [
                        now()
                            ->copy()
                            ->subMonthNoOverflow()
                            ->startOfMonth(),

                        now()
                            ->copy()
                            ->subMonthNoOverflow()
                            ->endOfMonth(),
                    ]
                )

                ->count();


        // =====================================================
        // MONTHLY PERCENTAGE CHANGE
        // =====================================================

        if ($previousMonthDisposals > 0) {

            $disposalMonthlyPercentage =
                (
                    (
                        $currentMonthDisposals
                        - $previousMonthDisposals
                    )
                    / $previousMonthDisposals
                )
                * 100;

        } elseif ($currentMonthDisposals > 0) {

            $disposalMonthlyPercentage = null;

        } else {

            $disposalMonthlyPercentage = 0;

        }


        // =====================================================
        // DAMAGED DISPOSAL PERCENTAGE
        // =====================================================

        $damagedDisposalsPercentage =
            $totalDisposalRecords > 0

                ? (
                    $damagedDisposals
                    / $totalDisposalRecords
                ) * 100

                : 0;


        // =====================================================
        // DISPOSED EQUIPMENT PERCENTAGE
        // =====================================================

        $disposedEquipmentPercentage =
            $totalEquipment > 0

                ? (
                    $disposedEquipment
                    / $totalEquipment
                ) * 100

                : 0;


        // =====================================================
        // DISPOSALS PER MONTH
        // LAST 12 MONTHS
        // =====================================================

        $monthlyDisposalRows =
            DB::table('disposal_records_table')

                ->selectRaw(
                    '
                    YEAR(disposal_disposed_at) AS disposal_year,
                    MONTH(disposal_disposed_at) AS disposal_month,
                    COUNT(*) AS disposal_count
                    '
                )

                ->where(
                    'disposal_disposed_at',
                    '>=',
                    now()
                        ->copy()
                        ->subMonths(11)
                        ->startOfMonth()
                )

                ->groupByRaw(
                    '
                    YEAR(disposal_disposed_at),
                    MONTH(disposal_disposed_at)
                    '
                )

                ->orderByRaw(
                    '
                    YEAR(disposal_disposed_at),
                    MONTH(disposal_disposed_at)
                    '
                )

                ->get()

                ->keyBy(function ($row) {

                    return
                        $row->disposal_year
                        . '-'
                        . str_pad(
                            $row->disposal_month,
                            2,
                            '0',
                            STR_PAD_LEFT
                        );

                });


        // =====================================================
        // BUILD COMPLETE 12 MONTH TREND
        // =====================================================

        $disposalMonthlyTrend = collect();


        for ($i = 11; $i >= 0; $i--) {

            $month = now()
                ->copy()
                ->subMonths($i)
                ->startOfMonth();


            $key = $month->format('Y-m');


            $disposalMonthlyTrend->push([

                'month' =>
                    $month->format('M'),

                'count' =>
                    (int) (
                        $monthlyDisposalRows
                            ->get($key)
                            ->disposal_count
                        ?? 0
                    ),

            ]);

        }


        $disposalRooms = DB::table('rooms_table')
            ->when(
                Schema::hasColumn('rooms_table', 'room_is_archived'),
                fn ($query) => $query->where('room_is_archived', false)
            )
            ->orderByRaw(
                'CASE WHEN room_type = ? THEN 0 ELSE 1 END',
                [RoomCategories::STORAGE_TYPE]
            )
            ->orderBy('room_name')
            ->get();

        $disposedOnlyStats = null;

        if ($disposedOnly) {
            $finalized = DB::table('disposal_records_table')
                ->join('equipment_table', 'disposal_records_table.disposal_equipment_id', '=', 'equipment_table.equipment_id')
                ->where('equipment_table.equipment_condition_status', 'Disposed');

            $disposedOnlyStats = [
                'total' => (clone $finalized)->count(),
                'thisMonth' => (clone $finalized)
                    ->whereBetween('disposal_records_table.disposal_disposed_at', [now()->startOfMonth(), now()->endOfMonth()])
                    ->count(),
                'writtenOff' => (float) (clone $finalized)->sum('equipment_table.equipment_purchase_cost'),
            ];
        }

        // =====================================================
        // RETURN DISPOSAL PAGE
        // =====================================================

        return view(
            'maintenance-personnel.disposal.index',

            compact(
                'disposals',
                'equipment',
                'categories',
                'showArchive',
                'disposedOnly',
                'disposedOnlyStats',

                // =================================================
                // DISPOSAL DASHBOARD VARIABLES
                // =================================================

                'totalDisposalRecords',

                'damagedDisposals',
                'damagedDisposalsPercentage',

                'disposedEquipment',
                'totalEquipment',
                'disposedEquipmentPercentage',

                'currentMonthDisposals',
                'previousMonthDisposals',
                'disposalMonthlyPercentage',

                'disposalMonthlyTrend',
                'disposalRooms'
            )
        );
    }

    /*
    |--------------------------------------------------------------------------
    | DISPOSE EQUIPMENT
    |--------------------------------------------------------------------------
    */

    /**
     * @return string Human-readable list of changed fields for audit logs.
     */
    private function equipmentEditChangeNotes(
        object $equipment,
        Request $request,
        string $newCondition,
        bool $imageChanged
    ): string {
        $notes = [];
        $fields = [
            'equipment_name' => 'Name',
            'equipment_asset_tag' => 'Asset tag',
            'equipment_serial_number' => 'Serial',
            'equipment_warranty_expiration' => 'Warranty',
            'equipment_useful_life_years' => 'Useful life',
        ];

        foreach ($fields as $key => $label) {
            $before = trim((string) ($equipment->{$key} ?? ''));
            $after = trim((string) ($request->input($key) ?? ''));
            if ($key === 'equipment_useful_life_years') {
                $before = (string) ($equipment->{$key} ?? '');
                $after = $request->filled($key) ? (string) (int) $request->input($key) : '';
            }
            if ($after !== '' && $before !== $after) {
                $notes[] = $label;
            }
        }

        $oldCondition = (string) ($equipment->equipment_condition_status ?? '');
        if ($newCondition !== '' && $oldCondition !== $newCondition) {
            $notes[] = 'Condition';
        }

        $oldStatus = (string) ($equipment->equipment_inventory_status ?? '');
        $newStatus = $this->keptInventoryStatus($oldStatus, (string) $request->input('equipment_inventory_status', $oldStatus));
        if ($newStatus !== $oldStatus && in_array($oldStatus, EquipmentInventoryStatuses::MANUAL, true)) {
            $notes[] = 'Inventory status';
        }

        if ($imageChanged) {
            $notes[] = 'Photo';
        }

        return $notes === [] ? '' : implode(', ', $notes);
    }

    /**
     * Borrowed, replacement, and disposal statuses stay with the record that set them.
     */
    private function keptInventoryStatus(string $current, string $requested): string
    {
        if (! in_array($current, EquipmentInventoryStatuses::MANUAL, true)) {
            return $current;
        }

        return in_array($requested, EquipmentInventoryStatuses::MANUAL, true)
            ? $requested
            : $current;
    }

    public function postStockMovement(Request $request)
    {
        $validated = $request->validate([
            'equipment_id' => 'required|integer|min:1',
            'kind' => 'required|in:adjustment,spoilage,issue',
            'quantity' => 'required|integer|min:0|max:'.\App\Support\InputLimits::QTY,
            'reason' => 'required|string|max:1000',
        ]);

        if (! EquipmentStockLedger::enabled()) {
            return back()->with('error', 'The stock ledger is not available yet.');
        }

        $equipment = DB::table('equipment_table')->where('equipment_id', (int) $validated['equipment_id'])->first();
        if (! $equipment) {
            return back()->with('error', 'Equipment not found.');
        }

        if (! EquipmentTrackingModes::isStores(
            $equipment->equipment_tracking_mode ?? null,
            isset($equipment->equipment_category_id) ? (int) $equipment->equipment_category_id : null
        )) {
            return back()->with('error', 'Issue, spoilage, and count adjustments are for bulk stock. Serialized units use disposal.');
        }

        $kind = $validated['kind'];
        $quantity = (int) $validated['quantity'];
        $reason = trim($validated['reason']);
        $onHand = EquipmentStockLedger::balance((int) $equipment->equipment_id);

        try {
            if ($kind === 'adjustment') {
                $delta = $quantity - $onHand;
                if ($delta === 0) {
                    return back()->with('success', 'Counted quantity already matches the book. Nothing was posted.');
                }
                EquipmentStockLedger::post((int) $equipment->equipment_id, EquipmentStockLedger::ADJUSTMENT, $delta, [
                    'room_id' => $equipment->equipment_room_id ?: null,
                    'reference_type' => 'stock_adjustment',
                    'remarks' => 'Count adjustment. Book '.$onHand.', counted '.$quantity.'. '.$reason,
                ]);
                $message = 'Stock adjusted from '.$onHand.' to '.$quantity.'.';
            } else {
                if ($quantity < 1) {
                    return back()->with('error', 'Enter a quantity of at least 1.')->withInput();
                }
                $type = $kind === 'issue' ? EquipmentStockLedger::ISSUE : EquipmentStockLedger::SPOILAGE;
                EquipmentStockLedger::post((int) $equipment->equipment_id, $type, -$quantity, [
                    'room_id' => $equipment->equipment_room_id ?: null,
                    'reference_type' => $kind === 'issue' ? 'stock_issue' : 'stock_spoilage',
                    'remarks' => $reason,
                ]);
                $message = ($kind === 'issue' ? 'Issued ' : 'Wrote off ').$quantity.' from '.($equipment->equipment_name ?? 'stock').'.';
            }
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        $this->logActivity(
            $kind === 'adjustment' ? 'Adjusted stock' : ($kind === 'issue' ? 'Issued stock' : 'Wrote off spoilage'),
            'Equipment',
            'equipment_table',
            (int) $equipment->equipment_id,
            $message.' Reason: '.$reason
        );

        return back()->with('success', $message);
    }

    public function storeDisposal(Request $request)
    {
        $validated = $request->validate([
            'equipment_id' => 'nullable|integer|required_without:equipment_ids',
            'equipment_ids' => 'nullable|array|min:1|max:200|required_without:equipment_id',
            'equipment_ids.*' => 'integer',
            'reason' => 'required|string|max:1000',
            'room_id' => 'required|integer|min:1',
            'method' => 'nullable|string|max:80',
            'residual_value' => 'nullable|numeric|min:0|max:'.\App\Support\InputLimits::COST,
        ]);

        $room = $this->disposalDestinationRoom((int) $validated['room_id']);
        if (! $room) {
            return back()->with('error', 'Choose a room from the rooms list. That room is not available.')->withInput();
        }

        $ids = collect($validated['equipment_ids'] ?? [])
            ->push($validated['equipment_id'] ?? null)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        $details = [
            'reason' => $validated['reason'],
            'method' => $validated['method'] ?? null,
            'room_id' => (int) $room->room_id,
            'location' => (string) $room->room_name,
            'residual_value' => $validated['residual_value'] ?? null,
        ];

        if (DisposalRequests::requiresApproval()) {
            return $this->submitDisposalRequest($ids, $details);
        }

        $result = $this->runDisposals($ids, $details);

        return back()->with($result['disposed'] > 0 ? 'success' : 'error', $result['message']);
    }

    private function disposalDestinationRoom(int $roomId): ?object
    {
        if ($roomId < 1) {
            return null;
        }

        return DB::table('rooms_table')
            ->when(
                Schema::hasColumn('rooms_table', 'room_is_archived'),
                fn ($query) => $query->where('room_is_archived', false)
            )
            ->where('room_id', $roomId)
            ->first();
    }

    /**
     * Room chosen on the dispose form, including rooms saved on an approval request.
     *
     * @param  array{room_id?: mixed, location?: mixed}  $details
     */
    private function resolveDisposalRoom(array $details): ?object
    {
        $room = $this->disposalDestinationRoom((int) ($details['room_id'] ?? 0));
        if ($room) {
            return $room;
        }

        $name = trim((string) ($details['location'] ?? ''));
        if ($name === '') {
            return null;
        }

        return DB::table('rooms_table')
            ->when(
                Schema::hasColumn('rooms_table', 'room_is_archived'),
                fn ($query) => $query->where('room_is_archived', false)
            )
            ->where('room_name', $name)
            ->orderBy('room_id')
            ->first();
    }

    /**
     * Why this equipment cannot be disposed right now, or null when it can.
     * Only Defective or Damaged units may enter Equipment Disposal.
     */
    private function disposalBlocker(?object $equipment, $openLoans): ?string
    {
        if (! $equipment) {
            return 'Equipment not found.';
        }

        $name = $equipment->equipment_name ?? 'This equipment';

        $inventoryStatus = (string) ($equipment->equipment_inventory_status ?? '');
        if ($inventoryStatus === EquipmentInventoryStatuses::DISPOSED) {
            return $name.' is already disposed.';
        }
        if ($inventoryStatus === EquipmentInventoryStatuses::PENDING_DISPOSAL) {
            return $name.' is already in Equipment Disposal.';
        }

        if (EquipmentTrackingModes::isStores(
            $equipment->equipment_tracking_mode ?? null,
            isset($equipment->equipment_category_id) ? (int) $equipment->equipment_category_id : null
        )) {
            return $name.' is bulk stock. Reduce it with Issue or Spoilage instead of equipment disposal.';
        }

        if (! EquipmentConditions::isDisposable($equipment->equipment_condition_status ?? null)) {
            return $name.' can only be disposed when its condition is Defective or Damaged.';
        }

        if ($openLoans->has((int) $equipment->equipment_id)) {
            return $name.' is still on loan. Record the return before disposing it.';
        }

        return null;
    }

    /**
     * Close a For Replacement unit with no successor so it can be disposed as Replaced.
     */
    public function markEquipmentReplacedNoSuccessor(Request $request)
    {
        $validated = $request->validate([
            'equipment_id' => 'required|integer|min:1',
            'reason' => 'required|string|max:1000',
        ]);

        $equipmentId = (int) $validated['equipment_id'];
        $reason = trim($validated['reason']);

        $equipment = DB::table('equipment_table')->where('equipment_id', $equipmentId)->first();
        if (! $equipment) {
            return back()->with('error', 'Equipment not found.');
        }

        $status = (string) ($equipment->equipment_inventory_status ?? '');
        if ($status === EquipmentInventoryStatuses::REPLACED) {
            return back()->with('success', ($equipment->equipment_name ?? 'Equipment').' is already marked Replaced.');
        }

        if ($status !== EquipmentInventoryStatuses::FOR_REPLACEMENT) {
            return back()->with(
                'error',
                ($equipment->equipment_name ?? 'This equipment').' must be For Replacement before it can be marked Replaced with no successor.'
            );
        }

        if (TransferLocks::openLoans([$equipmentId])->has($equipmentId)) {
            return back()->with(
                'error',
                ($equipment->equipment_name ?? 'This equipment').' is still on loan. Record the return first.'
            );
        }

        DB::table('equipment_table')
            ->where('equipment_id', $equipmentId)
            ->update([
                'equipment_inventory_status' => EquipmentInventoryStatuses::REPLACED,
            ]);

        ReplacementStock::logNoSuccessor($equipment, $reason);

        return back()->with(
            'success',
            ($equipment->equipment_name ?? 'Equipment').' marked Replaced with no successor. Dispose it from Equipment Disposal if its condition is Defective or Damaged. Reason: '.$reason
        );
    }

    /**
     * Move each piece of equipment into Disposal. Items that cannot be disposed are skipped.
     *
     * @return array{disposed: int, message: string}
     */
    private function runDisposals(array $equipmentIds, array $details, ?int $requestedBy = null): array
    {
        $rows = DB::table('equipment_table')->whereIn('equipment_id', $equipmentIds)->get()->keyBy('equipment_id');
        $openLoans = TransferLocks::openLoans($equipmentIds);

        $disposed = [];
        $skipped = [];

        foreach ($equipmentIds as $equipmentId) {
            $equipment = $rows->get($equipmentId);
            $blocker = $this->disposalBlocker($equipment, $openLoans);

            if ($blocker) {
                $skipped[] = $blocker;
                continue;
            }

            $this->disposeEquipmentRecord($equipment, $details, $requestedBy);
            $disposed[] = $equipment->equipment_name ?? 'Equipment';
        }

        if ($disposed === []) {
            return [
                'disposed' => 0,
                'message' => count($skipped) === 1 ? $skipped[0] : 'None of the selected equipment could be disposed. '.($skipped[0] ?? ''),
            ];
        }

        $message = count($disposed) === 1
            ? 'Equipment moved to Disposal. It can still be restored until you finalize with Dispose.'
            : count($disposed).' items moved to Disposal. They can still be restored until you finalize with Dispose.';

        if ($skipped !== []) {
            $message .= ' '.count($skipped).' skipped: '.implode(' ', array_slice($skipped, 0, 3))
                .(count($skipped) > 3 ? ' …' : '');
        }

        return ['disposed' => count($disposed), 'message' => $message];
    }

    private function submitDisposalRequest(array $equipmentIds, array $details)
    {
        $pending = DisposalRequests::pendingEquipmentIds();
        $pendingTransfers = TransferRequests::pendingEquipmentIds();
        $rows = DB::table('equipment_table')->whereIn('equipment_id', $equipmentIds)->get()->keyBy('equipment_id');
        $openLoans = TransferLocks::openLoans($equipmentIds);

        $free = [];
        $skipped = [];
        foreach ($equipmentIds as $equipmentId) {
            $equipment = $rows->get($equipmentId);
            if (isset($pending[$equipmentId])) {
                $skipped[] = ($equipment->equipment_name ?? 'This equipment').' already has a disposal waiting for approval.';
                continue;
            }
            if (isset($pendingTransfers[$equipmentId])) {
                $skipped[] = ($equipment->equipment_name ?? 'This equipment').' has a transfer waiting for approval.';
                continue;
            }
            $blocker = $this->disposalBlocker($equipment, $openLoans);
            if ($blocker) {
                $skipped[] = $blocker;
                continue;
            }
            $free[] = $equipmentId;
        }

        if ($free === []) {
            return back()->with('error', count($skipped) === 1 ? $skipped[0] : 'None of the selected equipment can be sent for disposal. '.($skipped[0] ?? ''));
        }

        $requestId = DisposalRequests::create($free, $details);

        WorkflowNotifier::toRole(
            WorkflowNotifier::ROLE_ADMIN,
            'Equipment disposal needs approval',
            (Auth::user()->user_full_name ?? 'Maintenance').' asked to dispose '
                .DisposalRequests::itemsLabel($free).'. Reason: '.trim((string) $details['reason']),
            'equipment_disposal_request',
            'equipment_disposal_request',
            $requestId,
            '/admin/disposal/requests'
        );

        $message = 'Disposal request sent to the Administrator for approval. The equipment stays where it is until it is approved.';
        if ($skipped !== []) {
            $message .= ' '.count($skipped).' item'.(count($skipped) === 1 ? ' was' : 's were').' left out: '
                .implode(' ', array_slice($skipped, 0, 3)).(count($skipped) > 3 ? ' …' : '');
        }

        return back()->with('success', $message);
    }

    /*
    |--------------------------------------------------------------------------
    | DISPOSAL REQUESTS (non-administrators need the Administrator's approval)
    |--------------------------------------------------------------------------
    */

    public function disposalRequests(Request $request)
    {
        $requested = (string) $request->query('status', DisposalRequests::PENDING);
        $status = in_array($requested, DisposalRequests::STATUSES, true) ? $requested : null;

        return view('maintenance-personnel.disposal.requests', [
            'requests' => DisposalRequests::list($status),
            'counts' => DisposalRequests::statusCounts(),
            'status' => $status,
            'isAdminPortal' => $request->is('admin/*'),
        ]);
    }

    public function approveDisposalRequest(Request $request, $id)
    {
        $outcome = DB::transaction(function () use ($request, $id) {
            $row = DisposalRequests::find((int) $id, true);
            if (! $row || $row->disposal_request_status !== DisposalRequests::PENDING) {
                return ['ok' => false, 'handled' => true, 'message' => 'This request was already handled.'];
            }

            $requestedBy = $row->disposal_request_requested_by ? (int) $row->disposal_request_requested_by : null;
            $result = $this->runDisposals(DisposalRequests::equipmentIds($row), DisposalRequests::details($row), $requestedBy);

            if ($result['disposed'] === 0) {
                return ['ok' => false, 'message' => $result['message']];
            }

            DisposalRequests::close((int) $row->disposal_request_id, DisposalRequests::APPROVED, $request->input('note'), $result['message']);
            $this->notifyDisposalRequester($row, 'Disposal approved', 'Your disposal request was approved. '.$result['message'], 'equipment_disposal_approved');

            return ['ok' => true, 'message' => 'Disposal approved. '.$result['message']];
        });

        if ($outcome['ok'] || ! empty($outcome['handled'])) {
            return back()->with($outcome['ok'] ? 'success' : 'error', $outcome['message']);
        }

        return back()->with('error', 'Could not approve: '.$outcome['message'].' Reject the request if it is no longer valid.');
    }

    public function rejectDisposalRequest(Request $request, $id)
    {
        $validated = $request->validate([
            'note' => 'required|string|max:1000',
        ], [
            'note.required' => 'Give a reason so the requester knows why the disposal was rejected.',
        ]);

        $row = DisposalRequests::find((int) $id);
        if (! $row || $row->disposal_request_status !== DisposalRequests::PENDING) {
            return back()->with('error', 'This request was already handled.');
        }

        DisposalRequests::close((int) $row->disposal_request_id, DisposalRequests::REJECTED, $validated['note']);
        $this->notifyDisposalRequester(
            $row,
            'Disposal rejected',
            'Your request to dispose '.DisposalRequests::itemsLabel(DisposalRequests::equipmentIds($row))
                .' was rejected. Reason: '.trim($validated['note']),
            'equipment_disposal_rejected'
        );

        return back()->with('success', 'Disposal request rejected. The equipment was not disposed.');
    }

    public function cancelDisposalRequest($id)
    {
        $row = DisposalRequests::find((int) $id);
        if (! $row || $row->disposal_request_status !== DisposalRequests::PENDING) {
            return back()->with('error', 'This request was already handled.');
        }
        if ((int) $row->disposal_request_requested_by !== (int) Auth::id()) {
            return back()->with('error', 'Only the person who sent the request can cancel it.');
        }

        DisposalRequests::close((int) $row->disposal_request_id, DisposalRequests::CANCELLED);

        return back()->with('success', 'Disposal request cancelled.');
    }

    private function notifyDisposalRequester(object $row, string $title, string $message, string $type): void
    {
        if (empty($row->disposal_request_requested_by)) {
            return;
        }

        WorkflowNotifier::toUser(
            (int) $row->disposal_request_requested_by,
            WorkflowNotifier::ROLE_MAINTENANCE,
            $title,
            $message,
            $type,
            'equipment_disposal_request',
            (int) $row->disposal_request_id,
            '/maintenance/disposal/requests?status=all'
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function disposalEquipmentUpdate(object $equipment, ?object $destinationRoom): array
    {
        $update = [
            'equipment_inventory_status' => EquipmentInventoryStatuses::PENDING_DISPOSAL,
            'equipment_condition_status' => $equipment->equipment_condition_status ?: EquipmentConditions::DAMAGED,
        ];

        if (! $destinationRoom || (int) $destinationRoom->room_id === (int) ($equipment->equipment_room_id ?? 0)) {
            return $update;
        }

        $update['equipment_room_id'] = (int) $destinationRoom->room_id;
        $update['equipment_placement_zone'] = 'Holding';
        $update['equipment_current_location'] = 'Holding';
        $update['equipment_position_x'] = 50;
        $update['equipment_position_y'] = 90;

        return $update;
    }

    private function recordDisposalRoomTransfer(object $equipment, ?object $destinationRoom, array $details, ?int $requestedBy): void
    {
        if (
            ! $destinationRoom
            || (int) $destinationRoom->room_id === (int) ($equipment->equipment_room_id ?? 0)
            || ! Schema::hasTable('equipment_transfer_history_table')
        ) {
            return;
        }

        $history = [
            'equipment_id' => $equipment->equipment_id,
            'from_room_id' => $equipment->equipment_room_id ?: null,
            'to_room_id' => (int) $destinationRoom->room_id,
            'transferred_by' => $requestedBy ?: Auth::id(),
            'remarks' => 'Transferred to '.$destinationRoom->room_name.' for disposal.'
                .($details['reason'] ?? '' ? ' Reason: '.$details['reason'].'.' : ''),
            'created_at' => now(),
        ];
        if (Schema::hasColumn('equipment_transfer_history_table', 'approved_by')) {
            $history['approved_by'] = Auth::id();
        }

        DB::table('equipment_transfer_history_table')->insert($history);
    }

    private function disposeEquipmentRecord(object $equipment, array $details, ?int $requestedBy = null): void
    {
        $method = filled($details['method'] ?? null) ? $details['method'] : null;
        $residual = ($details['residual_value'] ?? null) !== null && $details['residual_value'] !== ''
            ? $details['residual_value']
            : null;
        $destinationRoom = $this->resolveDisposalRoom($details);
        if ($destinationRoom) {
            $details['room_id'] = (int) $destinationRoom->room_id;
            $details['location'] = (string) $destinationRoom->room_name;
        }

        DB::transaction(function () use (
            $equipment,
            $details,
            $method,
            $residual,
            $requestedBy,
            $destinationRoom
        ) {
            // Close active custodian assignments & detach from Computer Sets on disposal
            if (Schema::hasTable('property_assignments_table')) {
                DB::table('property_assignments_table')
                    ->where('equipment_id', $equipment->equipment_id)
                    ->where('assignment_status', 'Active')
                    ->update([
                        'assignment_status' => 'Returned',
                        'returned_at' => now(),
                    ]);
            }
            if (Schema::hasTable('computer_set_members_table')) {
                DB::table('computer_set_members_table')
                    ->where('equipment_id', $equipment->equipment_id)
                    ->whereNull('detached_at')
                    ->update(['detached_at' => now()]);
            }

            $existingDisposal = DB::table('disposal_records_table')
                ->where('disposal_equipment_id', $equipment->equipment_id)
                ->when(
                    Schema::hasColumn('disposal_records_table', 'disposal_is_archived'),
                    fn ($q) => $q->where('disposal_is_archived', 0)
                )
                ->orderByDesc('disposal_record_id')
                ->first();

            $conditionBefore = (string) ($equipment->equipment_condition_status ?? '');

            if ($existingDisposal) {
                $disposalId = (int) $existingDisposal->disposal_record_id;

                $update = [
                    'disposal_reason' => $details['reason'],
                    'disposal_area_location' => $details['location'] ?? null,
                    'disposal_approved_by' => Auth::id(),
                    'disposal_disposed_at' => now(),
                ];
                if (Schema::hasColumn('disposal_records_table', 'disposal_condition_before')) {
                    $update['disposal_condition_before'] = $conditionBefore !== '' ? $conditionBefore : null;
                }
                if (Schema::hasColumn('disposal_records_table', 'disposal_method')) {
                    $update['disposal_method'] = $method;
                }
                if (Schema::hasColumn('disposal_records_table', 'disposal_residual_value')) {
                    $update['disposal_residual_value'] = $residual;
                }

                DB::table('disposal_records_table')
                    ->where('disposal_record_id', $disposalId)
                    ->update($update);
            } else {
                $insert = [
                    'disposal_equipment_id' => $equipment->equipment_id,
                    'disposal_reason' => $details['reason'],
                    'disposal_area_location' => $details['location'] ?? null,
                    'disposal_approved_by' => Auth::id(),
                    'disposal_disposed_at' => now(),
                ];
                if (Schema::hasColumn('disposal_records_table', 'disposal_condition_before')) {
                    $insert['disposal_condition_before'] = $conditionBefore !== '' ? $conditionBefore : null;
                }
                if (Schema::hasColumn('disposal_records_table', 'disposal_method')) {
                    $insert['disposal_method'] = $method;
                }
                if (Schema::hasColumn('disposal_records_table', 'disposal_residual_value')) {
                    $insert['disposal_residual_value'] = $residual;
                }

                $disposalId = DB::table('disposal_records_table')->insertGetId($insert);
            }


            // =================================================
            // UPDATE EQUIPMENT STATUS
            // =================================================

            DB::table('equipment_table')

                ->where(
                    'equipment_id',
                    $equipment->equipment_id
                )

                ->update($this->disposalEquipmentUpdate($equipment, $destinationRoom));

            $this->recordDisposalRoomTransfer($equipment, $destinationRoom, $details, $requestedBy);


            // =================================================
            // RECENT ACTIVITY
            // =================================================

            $this->logActivity(

                'Disposed equipment',

                'Equipment',

                'disposal_records_table',

                $disposalId,

                'Disposed '
                . ($equipment->equipment_name ?? 'equipment')
                . ($destinationRoom ? ' and transferred it to '.$destinationRoom->room_name : '')
                . '. Reason: '
                . ($details['reason'] ?: 'No reason provided')
                . '.'
                . ($requestedBy ? ' Requested by '.WorkflowNotifier::recipientName($requestedBy, 'Maintenance').'.' : '')

            );

        });
    }

    public function restoreDisposal(Request $request)
    {
        $record = DB::table('disposal_records_table')
            ->where('disposal_record_id', $request->disposal_id)
            ->first();

        if (! $record) {
            return back()->with('error', 'Disposal record not found.');
        }

        $equipment = DB::table('equipment_table')
            ->where('equipment_id', $record->disposal_equipment_id)
            ->first();

        if (
            $equipment
            && ($equipment->equipment_condition_status ?? '') === 'Disposed'
        ) {
            return back()->with(
                'error',
                'This equipment has been finally disposed and cannot be restored.'
            );
        }

        $restoredCondition = EquipmentConditions::DAMAGED;
        if (
            Schema::hasColumn('disposal_records_table', 'disposal_condition_before')
            && filled($record->disposal_condition_before ?? null)
            && in_array($record->disposal_condition_before, EquipmentConditions::ASSIGNABLE, true)
        ) {
            $restoredCondition = (string) $record->disposal_condition_before;
        } elseif (
            $equipment
            && in_array($equipment->equipment_condition_status ?? '', EquipmentConditions::DISPOSABLE, true)
        ) {
            $restoredCondition = (string) $equipment->equipment_condition_status;
        }

        DB::table('equipment_table')
            ->where('equipment_id', $record->disposal_equipment_id)
            ->update([
                'equipment_inventory_status' => 'Active',
                'equipment_condition_status' => $restoredCondition,
            ]);

        DB::table('disposal_records_table')
            ->where('disposal_record_id', $request->disposal_id)
            ->delete();

        return back()->with('success', 'Equipment restored to Inventory.');
    }

    public function confirmDisposal(Request $request)
    {
        return DB::transaction(function () use ($request) {
            $record = DB::table('disposal_records_table')
                ->where('disposal_record_id', $request->disposal_id)
                ->lockForUpdate()
                ->first();

            if (! $record) {
                return back()->with('error', 'Disposal record not found.');
            }

            $equipment = DB::table('equipment_table')
                ->where('equipment_id', $record->disposal_equipment_id)
                ->lockForUpdate()
                ->first();

            if (! $equipment) {
                return back()->with('error', 'Linked equipment record not found.');
            }
            if (($equipment->equipment_inventory_status ?? '') === EquipmentInventoryStatuses::DISPOSED) {
                return back()->with('error', 'This equipment is already permanently disposed.');
            }

            $fromCondition = $equipment->equipment_condition_status ?? null;

            DB::table('equipment_table')
                ->where('equipment_id', $record->disposal_equipment_id)
                ->update([
                    'equipment_inventory_status' => 'Disposed',
                    'equipment_condition_status' => 'Disposed',
                ]);

            DB::table('disposal_records_table')
                ->where('disposal_record_id', $request->disposal_id)
                ->update([
                    'disposal_disposed_at' => now(),
                ]);

            EquipmentConditionHistory::record(
                (int) $record->disposal_equipment_id,
                $fromCondition,
                'Disposed',
                'disposal',
                'Final disposal confirmed'
            );

            $this->logActivity(
                'equipment_disposed',
                'Confirmed final disposal for '.($equipment->equipment_name ?? 'Equipment #'.$record->disposal_equipment_id)
            );

            return back()->with(
                'success',
                'Equipment marked as finally disposed. It will remain in Disposal and cannot be restored.'
            );
        });
    }

    /*
    |--------------------------------------------------------------------------
    | ARCHIVE / UNARCHIVE DISPOSAL RECORD
    | Finalized disposals only — keeps audit trail, hides from active list.
    |--------------------------------------------------------------------------
    */

    public function archiveDisposal(Request $request)
    {
        if (! Schema::hasColumn('disposal_records_table', 'disposal_is_archived')) {
            return back()->with('error', 'Archive is not available yet.');
        }

        $record = DB::table('disposal_records_table')
            ->where('disposal_record_id', $request->disposal_id)
            ->first();

        if (! $record) {
            return back()->with('error', 'Disposal record not found.');
        }

        $equipment = DB::table('equipment_table')
            ->where('equipment_id', $record->disposal_equipment_id)
            ->first();

        if (($equipment->equipment_condition_status ?? '') !== 'Disposed') {
            return back()->with(
                'error',
                'Only finalized disposals can be archived. Restore or finalize the item first.'
            );
        }

        DB::table('disposal_records_table')
            ->where('disposal_record_id', $request->disposal_id)
            ->update(['disposal_is_archived' => 1]);

        return back()->with('success', 'Disposal record archived.');
    }

    public function unarchiveDisposal(Request $request)
    {
        if (! Schema::hasColumn('disposal_records_table', 'disposal_is_archived')) {
            return back()->with('error', 'Archive is not available yet.');
        }

        $updated = DB::table('disposal_records_table')
            ->where('disposal_record_id', $request->disposal_id)
            ->update(['disposal_is_archived' => 0]);

        if (! $updated) {
            return back()->with('error', 'Disposal record not found.');
        }

        return back()->with('success', 'Disposal record restored from archive.');
    }



    /*
    |--------------------------------------------------------------------------
    | REPORTERS MODULE E - 5
    |--------------------------------------------------------------------------
    */


    // =====================================================
    // REUSABLE REPORTER DASHBOARD DATA
    // ADD DIRECTLY ABOVE reporters()
    // =====================================================

    private function reporterDashboardData()
    {
        // =====================================================
        // TOTAL REPORTERS
        // =====================================================

        $totalReporters = DB::table('reporters_table')
            ->count();


        // =====================================================
        // REPORTERS WITH EMAIL
        // =====================================================

        $reportersWithEmail = DB::table('reporters_table')

            ->whereNotNull(
                'reporter_email_address'
            )

            ->where(
                'reporter_email_address',
                '!=',
                ''
            )

            ->count();


        // =====================================================
        // REPORTERS WITH CONTACT
        // =====================================================

        $reportersWithContact = DB::table('reporters_table')

            ->whereNotNull(
                'reporter_contact_number'
            )

            ->where(
                'reporter_contact_number',
                '!=',
                ''
            )

            ->count();


        // =====================================================
        // CURRENT MONTH REPORTERS
        // =====================================================

        $currentMonthReporters = DB::table('reporters_table')

            ->whereBetween(
                'reporter_created_at',
                [
                    now()->copy()->startOfMonth(),
                    now()->copy()->endOfMonth(),
                ]
            )

            ->count();


        // =====================================================
        // PREVIOUS MONTH REPORTERS
        // =====================================================

        $previousMonthReporters = DB::table('reporters_table')

            ->whereBetween(
                'reporter_created_at',
                [
                    now()
                        ->copy()
                        ->subMonthNoOverflow()
                        ->startOfMonth(),

                    now()
                        ->copy()
                        ->subMonthNoOverflow()
                        ->endOfMonth(),
                ]
            )

            ->count();


        // =====================================================
        // MONTHLY PERCENTAGE CHANGE
        // =====================================================

        if ($previousMonthReporters > 0) {

            $reporterMonthlyPercentage =
                (
                    (
                        $currentMonthReporters
                        - $previousMonthReporters
                    )
                    / $previousMonthReporters
                )
                * 100;

        } elseif ($currentMonthReporters > 0) {

            $reporterMonthlyPercentage = null;

        } else {

            $reporterMonthlyPercentage = 0;

        }


        // =====================================================
        // EMAIL COVERAGE PERCENTAGE
        // =====================================================

        $emailCoveragePercentage =
            $totalReporters > 0
                ? ($reportersWithEmail / $totalReporters) * 100
                : 0;


        // =====================================================
        // CONTACT COVERAGE PERCENTAGE
        // =====================================================

        $contactCoveragePercentage =
            $totalReporters > 0
                ? ($reportersWithContact / $totalReporters) * 100
                : 0;


        // =====================================================
        // REPORTERS PER MONTH
        // LAST 12 MONTHS
        // =====================================================

        $monthlyReporterRows = DB::table('reporters_table')

            ->selectRaw(
                '
                YEAR(reporter_created_at) AS reporter_year,
                MONTH(reporter_created_at) AS reporter_month,
                COUNT(*) AS reporter_count
                '
            )

            ->where(
                'reporter_created_at',
                '>=',
                now()
                    ->copy()
                    ->subMonths(11)
                    ->startOfMonth()
            )

            ->groupByRaw(
                '
                YEAR(reporter_created_at),
                MONTH(reporter_created_at)
                '
            )

            ->orderByRaw(
                '
                YEAR(reporter_created_at),
                MONTH(reporter_created_at)
                '
            )

            ->get()

            ->keyBy(function ($row) {

                return
                    $row->reporter_year
                    . '-'
                    . str_pad(
                        $row->reporter_month,
                        2,
                        '0',
                        STR_PAD_LEFT
                    );

            });


        // =====================================================
        // BUILD COMPLETE 12 MONTH TREND
        // =====================================================

        $reporterMonthlyTrend = collect();


        for ($i = 11; $i >= 0; $i--) {

            $month = now()
                ->copy()
                ->subMonths($i)
                ->startOfMonth();


            $key = $month->format('Y-m');


            $reporterMonthlyTrend->push([

                'month' =>
                    $month->format('M'),

                'count' =>
                    (int) (
                        $monthlyReporterRows
                            ->get($key)
                            ->reporter_count
                        ?? 0
                    ),

            ]);

        }


        // =====================================================
        // RETURN ALL REPORTER DASHBOARD VARIABLES
        // =====================================================

        $pinsReady = ReporterPins::ready();
        $activeReportersWithoutPin = $pinsReady
            ? DB::table('reporters_table')
                ->where('reporter_status', 'Active')
                ->where(fn ($q) => $q->whereNull('reporter_pin_hash')->orWhere('reporter_pin_hash', ''))
                ->count()
            : 0;

        return compact(
            'totalReporters',
            'reportersWithEmail',
            'reportersWithContact',
            'currentMonthReporters',
            'previousMonthReporters',
            'reporterMonthlyPercentage',
            'emailCoveragePercentage',
            'contactCoveragePercentage',
            'reporterMonthlyTrend',
            'pinsReady',
            'activeReportersWithoutPin'
        );
    }

    // =====================================================
    // REPORTER PIN
    // GENERATE OR SET A 6-DIGIT PIN; THE PLAIN PIN IS SHOWN ONCE
    // =====================================================

    public function setReporterPin(Request $request, $id)
    {
        $request->validate([
            'mode' => 'required|in:generate,manual',
            'pin' => 'nullable|required_if:mode,manual|digits:'.ReporterPins::LENGTH,
            'send_email' => 'nullable|boolean',
        ], [
            'pin.required_if' => 'Enter the 6-digit PIN you want to set.',
            'pin.digits' => 'PIN must be exactly '.ReporterPins::LENGTH.' digits.',
        ]);

        if (! ReporterPins::ready()) {
            return back()->with('error', 'Reporter PINs are not set up yet. Run the database migration first.');
        }

        $reporter = ReporterPins::findReporterById((int) $id);

        if (! $reporter) {
            return back()->with('error', 'Reporter not found.');
        }

        if ($request->mode === 'manual' && ($reason = ReporterPins::weaknessReason((string) $request->pin))) {
            return back()->with('error', $reason);
        }

        $hadPin = ReporterPins::hasPin($reporter);
        $pin = ReporterPins::assign((int) $reporter->reporter_id, $request->mode === 'manual' ? (string) $request->pin : null);
        $emailed = $request->boolean('send_email') && ReporterPins::emailPin($reporter, $pin, ! $hadPin);

        return back()
            ->with('success', $hadPin ? 'Reporter PIN changed.' : 'Reporter PIN created.')
            ->with('reporter_pin_result', $this->reporterPinResult($reporter, $pin, $emailed));
    }

    public function generateMissingReporterPins()
    {
        if (! ReporterPins::ready()) {
            return back()->with('error', 'Reporter PINs are not set up yet. Run the database migration first.');
        }

        set_time_limit(0);

        $reporters = DB::table('reporters_table')
            ->where('reporter_status', 'Active')
            ->where(fn ($q) => $q->whereNull('reporter_pin_hash')->orWhere('reporter_pin_hash', ''))
            ->orderBy('reporter_full_name')
            ->get();

        if ($reporters->isEmpty()) {
            return back()->with('success', 'Every active reporter already has a PIN.');
        }

        $emailed = 0;
        $handOver = [];

        foreach ($reporters as $reporter) {
            $pin = ReporterPins::assign((int) $reporter->reporter_id);

            if (ReporterPins::emailPin($reporter, $pin)) {
                $emailed++;
            } else {
                $handOver[] = $this->reporterPinResult($reporter, $pin, false);
            }
        }

        return back()
            ->with('success', 'Created PINs for '.$reporters->count().' '.\Illuminate\Support\Str::plural('reporter', $reporters->count()).'.')
            ->with('reporter_pin_bulk_result', [
                'total' => $reporters->count(),
                'emailed' => $emailed,
                'hand_over' => $handOver,
            ]);
    }

    private function reporterPinResult(object $reporter, string $pin, bool $emailed): array
    {
        return [
            'name' => $reporter->reporter_full_name,
            'employee_id' => $reporter->reporter_employee_id,
            'email' => $reporter->reporter_email_address,
            'pin' => $pin,
            'emailed' => $emailed,
        ];
    }

    /**
     * Gives a newly added reporter a PIN and emails it; the result is flashed so it can be shown once.
     */
    private function issuePinForNewReporter(int $reporterId): ?array
    {
        if (! ReporterPins::ready()) {
            return null;
        }

        $reporter = ReporterPins::findReporterById($reporterId);

        if (! $reporter) {
            return null;
        }

        $pin = ReporterPins::assign($reporterId);

        return $this->reporterPinResult($reporter, $pin, ReporterPins::emailPin($reporter, $pin));
    }


    public function reporters(Request $request)
    {
        // =====================================================
        // REPORTER HISTORY MODE VARIABLES
        // =====================================================

        $historyReporter = null;

        $reportHistory = null;


        // =====================================================
        // CHECK IF REPORTER HISTORY MODE IS ACTIVE
        // =====================================================

        if ($request->filled('history')) {

            // =================================================
            // GET SELECTED REPORTER
            // =================================================

            $historyReporter = DB::table('reporters_table as r')
                ->when(ReporterImport::hasDepartmentColumn() && Departments::tableReady(), function ($query) {
                    $query->leftJoin('departments_table as d', 'd.department_id', '=', 'r.reporter_department_id');
                })
                ->where('r.reporter_id', $request->history)
                ->select('r.*')
                ->when(ReporterImport::hasDepartmentColumn() && Departments::tableReady(), fn ($query) => $query->addSelect('d.department_name as reporter_department_name'))
                ->first();

            if ($historyReporter && empty($historyReporter->reporter_department_name) && empty($historyReporter->department_name)) {
                $historyReporter->reporter_department_name = $this->resolveReporterDepartmentName($historyReporter);
                $historyReporter->department_name = $historyReporter->reporter_department_name;
            }


            // =================================================
            // REPORTER NOT FOUND
            // =================================================

            if (!$historyReporter) {

                return redirect()

                    ->route('admin.reporters.index')

                    ->with(
                        'error',
                        'Reporter not found.'
                    );

            }


            // =================================================
            // BUILD REPORTER HISTORY QUERY
            // =================================================

            $historyQuery = DB::table('reports_table')

                ->leftJoin(
                    'equipment_table',
                    'reports_table.report_equipment_id',
                    '=',
                    'equipment_table.equipment_id'
                )

                ->leftJoin(
                    'rooms_table',
                    'reports_table.report_room_id',
                    '=',
                    'rooms_table.room_id'
                )

                ->where(
                    'reports_table.report_reporter_employee_id',
                    $historyReporter->reporter_employee_id
                )

                ->select(

                    'reports_table.*',

                    'equipment_table.equipment_name',

                    'rooms_table.room_name'

                );


            // =================================================
            // REPORTER HISTORY SEARCH
            // =================================================

            if ($request->filled('history_search')) {

                $historySearch = trim(
                    $request->history_search
                );


                $historyQuery->where(

                    function ($query) use ($historySearch) {

                        $query

                            // =================================
                            // REPORT ID
                            // =================================

                            ->whereRaw(
                                'CAST(reports_table.report_id AS CHAR) LIKE ?',
                                ['%' . $historySearch . '%']
                            )


                            // =================================
                            // EQUIPMENT NAME
                            // =================================

                            ->orWhere(
                                'equipment_table.equipment_name',
                                'LIKE',
                                '%' . $historySearch . '%'
                            )


                            // =================================
                            // UNLISTED EQUIPMENT NAME
                            // =================================

                            ->orWhere(
                                'reports_table.report_unlisted_equipment_name',
                                'LIKE',
                                '%' . $historySearch . '%'
                            )


                            // =================================
                            // SUGGESTED ISSUE
                            // =================================

                            ->orWhere(
                                'reports_table.report_suggested_issue',
                                'LIKE',
                                '%' . $historySearch . '%'
                            )


                            // =================================
                            // PROBLEM DESCRIPTION
                            // =================================

                            ->orWhere(
                                'reports_table.report_problem_description',
                                'LIKE',
                                '%' . $historySearch . '%'
                            )


                            // =================================
                            // ROOM NAME
                            // =================================

                            ->orWhere(
                                'rooms_table.room_name',
                                'LIKE',
                                '%' . $historySearch . '%'
                            );

                    }

                );

            }


            // =================================================
            // REPORTER HISTORY STATUS FILTER
            // =================================================

            if (
                $request->filled('history_status')

                && in_array(

                    $request->history_status,

                    [
                        'Pending',
                        'Processing',
                        'Resolved',
                        'For Replacement',
                        'Rejected',
                    ],

                    true

                )
            ) {

                $historyQuery->where(

                    'reports_table.report_current_status',

                    $request->history_status

                );

            }


            // =================================================
            // PAGINATE REPORTER HISTORY
            //
            // USE A DIFFERENT PAGE PARAMETER FROM REPORTERS
            // =================================================

            $reportHistory = $historyQuery

                ->orderBy(
                    'reports_table.report_submitted_at',
                    'desc'
                )

                ->paginate(
                    8,
                    ['*'],
                    'history_page'
                )

                ->withQueryString();


            // =================================================
            // DO NOT RUN REPORTER DIRECTORY SEARCH OR PAGINATION
            //
            // HISTORY MODE ONLY NEEDS REPORTER HISTORY DATA
            // =================================================

            $reporters = null;

        } else {

            // =====================================================
            // NORMAL REPORTER DIRECTORY QUERY
            // =====================================================

            $query = DB::table('reporters_table');

            if (ReporterImport::hasDepartmentColumn() && Departments::tableReady()) {
                $query
                    ->leftJoin('departments_table as reporter_dept', 'reporter_dept.department_id', '=', 'reporters_table.reporter_department_id')
                    ->select('reporters_table.*', 'reporter_dept.department_name as reporter_department_name');
            }


            // =====================================================
            // REPORTER SEARCH
            // =====================================================

            if ($request->filled('search')) {

                $search = trim(
                    $request->search
                );


                $query->where(

                    function ($q) use ($search) {

                        $q

                            ->where(
                                'reporter_employee_id',
                                'LIKE',
                                '%' . $search . '%'
                            )

                            ->orWhere(
                                'reporter_full_name',
                                'LIKE',
                                '%' . $search . '%'
                            )

                            ->orWhere(
                                'reporter_email_address',
                                'LIKE',
                                '%' . $search . '%'
                            )

                            ->orWhere(
                                'reporter_contact_number',
                                'LIKE',
                                '%' . $search . '%'
                            );

                    }

                );

            }


            // =====================================================
            // REPORTER STATUS FILTER
            // =====================================================

            if (
                $request->filled('status')

                && in_array(

                    $request->status,

                    [
                        'Active',
                        'Inactive',
                    ],

                    true

                )
            ) {

                $query->where(

                    'reporter_status',

                    $request->status

                );

            }


            // =====================================================
            // TYPE FILTER (Faculty / Staff)
            // =====================================================

            if (
                ReporterImport::hasTypeColumn()
                && $request->filled('type')
                && in_array((string) $request->type, ['Faculty', 'Staff'], true)
            ) {
                $query->where('reporter_employment_type', $request->type);
            }


            // =====================================================
            // DEPARTMENT FILTER
            // =====================================================

            if (
                ReporterImport::hasDepartmentColumn()
                && $request->filled('department')
                && (int) $request->department > 0
            ) {
                $query->where('reporters_table.reporter_department_id', (int) $request->department);
            }


            // =====================================================
            // PAGINATE REPORTERS
            // =====================================================

            // add a subquery that counts total reports per reporter (by employee id)
            $reportCountSub = DB::table('reports_table')
                ->selectRaw('COUNT(*)')
                ->whereColumn('reports_table.report_reporter_employee_id', 'reporters_table.reporter_employee_id');

            // Unresolved = Pending/Processing only (For Replacement is already actioned)
            $openReportCountSub = DB::table('reports_table')
                ->selectRaw('COUNT(*)')
                ->whereColumn('reports_table.report_reporter_employee_id', 'reporters_table.reporter_employee_id')
                ->whereIn('report_current_status', ['Pending', 'Processing']);

            if (Schema::hasColumn('reports_table', 'report_is_archived')) {
                $openReportCountSub->where('report_is_archived', false);
            }

            $query->selectSub($reportCountSub, 'report_count');
            $query->selectSub($openReportCountSub, 'open_report_count');

            // Reporters with unresolved reports first, then any reports, then newest (LIFO)
            $reporters = $query
                ->orderByDesc('open_report_count')
                ->orderByDesc('report_count')
                ->orderByDesc('reporters_table.reporter_created_at')
                ->orderByDesc('reporters_table.reporter_id')
                ->paginate(
                    8,
                    ['*'],
                    'page'
                )
                ->withQueryString();

        }


        // =====================================================
        // RETURN SAME REPORTERS PAGE
        // =====================================================

        return view(

            'admin.reporters.index',

            array_merge(

                [
                    'reporters' => $reporters,

                    'historyReporter' => $historyReporter,

                    'reportHistory' => $reportHistory,

                    'departments' => $this->reporterDepartmentOptions(),
                ],

                $this->reporterDashboardData()

            )

        );
    }

    /**
     * PDF of reporters directory matching current search/status filters.
     */
    public function exportReportersPdf(Request $request)
    {
        $query = DB::table('reporters_table');

        if (ReporterImport::hasDepartmentColumn() && Departments::tableReady()) {
            $query
                ->leftJoin('departments_table as reporter_dept', 'reporter_dept.department_id', '=', 'reporters_table.reporter_department_id')
                ->select('reporters_table.*', 'reporter_dept.department_name as reporter_department_name');
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('reporter_employee_id', 'LIKE', '%'.$search.'%')
                    ->orWhere('reporter_full_name', 'LIKE', '%'.$search.'%')
                    ->orWhere('reporter_email_address', 'LIKE', '%'.$search.'%')
                    ->orWhere('reporter_contact_number', 'LIKE', '%'.$search.'%');
            });
        }

        if ($request->filled('status') && in_array((string) $request->status, ['Active', 'Inactive'], true)) {
            $query->where('reporter_status', $request->status);
        }

        if (
            ReporterImport::hasTypeColumn()
            && $request->filled('type')
            && in_array((string) $request->type, ['Faculty', 'Staff'], true)
        ) {
            $query->where('reporter_employment_type', $request->type);
        }

        if (
            ReporterImport::hasDepartmentColumn()
            && $request->filled('department')
            && (int) $request->department > 0
        ) {
            $query->where('reporters_table.reporter_department_id', (int) $request->department);
        }

        $rows = $query
            ->orderBy('reporter_full_name')
            ->limit(2000)
            ->get()
            ->map(fn ($reporter) => [
                (string) ($reporter->reporter_full_name ?? '—'),
                (string) ($reporter->reporter_employee_id ?: '—'),
                (string) ($reporter->reporter_employment_type ?: '—'),
                (string) ($reporter->reporter_department_name ?: '—'),
                (string) ($reporter->reporter_email_address ?: '—'),
                \App\Support\PhoneNumber::formatForDisplay($reporter->reporter_contact_number) ?: '—',
                (string) ($reporter->reporter_status ?: '—'),
            ])
            ->all();

        $filterBits = array_filter([
            $request->filled('search') ? 'search' : null,
            $request->filled('status') ? 'status '.$request->status : null,
            $request->filled('type') ? (string) $request->type : null,
            $request->filled('department') ? 'department' : null,
        ]);

        $pdf = Pdf::loadView('maintenance-personnel.equipment.table-export-pdf', [
            'title' => 'Reporters Directory',
            'headers' => ['Name', 'Employee ID', 'Type', 'Department', 'Email', 'Contact', 'Status'],
            'rows' => $rows,
            'generatedAt' => now()->format('M j, Y g:i A'),
            'filterNote' => $filterBits === [] ? 'All reporters' : 'Filtered by '.implode(', ', $filterBits),
        ])->setPaper('a4', 'landscape');

        // Stream inline so Chrome opens from http://localhost (avoids file:// ERR_FAILED)
        return $pdf->stream('reporters-directory-'.now()->format('Ymd-His').'.pdf');
    }

    public function exportReporterAuditPack(int $id)
    {
        return ReporterAuditPack::download($id);
    }

    // =====================================================
    // DEACTIVATE REPORTER
    // =====================================================

    public function deactivateReporter($id)
    {
        // =====================================================
        // FIND REPORTER
        // =====================================================

        $reporter = DB::table('reporters_table')
            ->where('reporter_id', $id)
            ->first();


        if (!$reporter) {

            return back()->with(
                'error',
                'Reporter not found.'
            );

        }


        // =====================================================
        // PREVENT UNNECESSARY UPDATE
        // =====================================================

        if ($reporter->reporter_status === 'Inactive') {

            return back()->with(
                'error',
                'Reporter is already inactive.'
            );

        }


        // =====================================================
        // DEACTIVATE REPORTER
        // RECORD REMAINS IN DATABASE
        // =====================================================

        DB::table('reporters_table')

            ->where('reporter_id', $id)

            ->update([

                'reporter_status' => 'Inactive',

            ]);


        return back()->with(
            'success',
            'Reporter deactivated successfully.'
        );
    }


    // =====================================================
    // REACTIVATE REPORTER
    // =====================================================

    public function reactivateReporter($id)
    {
        // =====================================================
        // FIND REPORTER
        // =====================================================

        $reporter = DB::table('reporters_table')
            ->where('reporter_id', $id)
            ->first();


        if (!$reporter) {

            return back()->with(
                'error',
                'Reporter not found.'
            );

        }


        // =====================================================
        // PREVENT UNNECESSARY UPDATE
        // =====================================================

        if ($reporter->reporter_status === 'Active') {

            return back()->with(
                'error',
                'Reporter is already active.'
            );

        }


        // =====================================================
        // REACTIVATE REPORTER
        // =====================================================

        DB::table('reporters_table')

            ->where('reporter_id', $id)

            ->update([

                'reporter_status' => 'Active',

            ]);


        return back()->with(
            'success',
            'Reporter reactivated successfully.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | LOG WALK-IN REPORT
    |--------------------------------------------------------------------------
    */

    public function createWalkInReport()
    {
        $walkInReports = ReportGrouping::hasLoggedByColumn()
            ? $this->walkInReportsQuery()->paginate(8)->withQueryString()
            : collect();

        if ($walkInReports instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator) {
            ReportItems::attachToReports($walkInReports->getCollection());
        }

        return view('maintenance-personnel.reports.log-report', [
            'rooms' => $this->roomsForWalkInReport(),
            'walkInReports' => $walkInReports,
        ]);
    }

    private function walkInReportsQuery()
    {
        return DB::table('reports_table')
            ->whereNotNull('reports_table.report_logged_by')
            ->leftJoin(
                'rooms_table',
                'reports_table.report_room_id',
                '=',
                'rooms_table.room_id'
            )
            ->leftJoin(
                'floors_table',
                'rooms_table.room_floor_id',
                '=',
                'floors_table.floor_id'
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
                'users_table as logged_by_user',
                'reports_table.report_logged_by',
                '=',
                'logged_by_user.user_id'
            )
            ->select(
                'reports_table.*',
                'rooms_table.room_name',
                'floors_table.floor_level',
                'equipment_table.equipment_name',
                'reporters_table.reporter_full_name',
                'logged_by_user.user_full_name as report_logged_by_name'
            )
            ->orderByDesc('reports_table.report_submitted_at');
    }

    private function roomsForWalkInReport()
    {
        $equipmentCountSub = ReportGrouping::applyReporterEquipmentFilters(
            DB::table('equipment_table')
                ->select('equipment_room_id', DB::raw('COUNT(*) as equipment_count'))
                ->whereNotNull('equipment_room_id')
                ->groupBy('equipment_room_id')
        );

        return DB::table('rooms_table')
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
    }

    /*
    |--------------------------------------------------------------------------
    | STORE WALK-IN REPORT
    |--------------------------------------------------------------------------
    */

    public function storeReport(Request $request, ReportSubmissionService $reports)
    {
        $result = $reports->submit($request, (int) Auth::id());

        if (! ($result['success'] ?? false)) {
            return back()
                ->withErrors($result['errors'] ?? ['general' => $result['message'] ?? 'Unable to log report.'])
                ->withInput();
        }

        $reportId = (int) ($result['report_id'] ?? 0);

        if ($reportId > 0) {
            $this->logActivity(
                'Logged walk-in report',
                'Reports',
                'reports_table',
                $reportId,
                'Logged walk-in Report #' . $reportId . ' on behalf of ' . $request->report_reporter_employee_id . '.'
            );
        }

        return redirect()
            ->route('maintenance.reports.log')
            ->with('success', (string) ($result['message'] ?? 'Report logged successfully.')
                .(!empty($result['severity']) ? ' Priority: '.$result['severity'].'.' : ''));
    }

    /*
    |--------------------------------------------------------------------------
    | UPDATE REPORTER
    |--------------------------------------------------------------------------
    */

    public function updateReporter(Request $request)
    {
        PersonNames::cleanRequest($request, ['first_name', 'middle_name', 'last_name']);

        $request->validate([
            'reporter_id' => 'required',
            'employee_id' => ['required', 'string', 'regex:/^OMC[0-9]{5}[FS]$/'],
            'first_name' => PersonNames::rules(),
            'middle_name' => PersonNames::rules(false),
            'last_name' => PersonNames::rules(),
            'type' => 'required|in:Faculty,Staff',
            'employment_basis' => ['nullable', Rule::in(['Full time', 'Part time'])],
            'department_id' => $this->reporterDepartmentRules(),
            'email' => 'required|email|max:255',
            'contact' => \App\Support\PhoneNumber::rules(),
        ], [
            'employee_id.regex' => 'Employee ID must look like OMC00127F (Faculty) or OMC00127S (Staff).',
        ]);

        $employeeId = strtoupper(trim($request->employee_id));
        $expectedSuffix = $request->type === 'Staff' ? 'S' : 'F';

        if (! str_ends_with($employeeId, $expectedSuffix)) {
            return back()->withErrors([
                'employee_id' => $request->type === 'Staff'
                    ? 'Staff employee IDs must end with S (example: OMC00127S).'
                    : 'Faculty employee IDs must end with F (example: OMC00127F).',
            ])->withInput();
        }

        $taken = ReporterApprovals::registeredByEmployeeNumber($employeeId);

        if ($taken && (string) $taken->reporter_id !== (string) $request->reporter_id) {
            return back()->with(
                'error',
                'That employee number is already used by another reporter (Faculty or Staff).'
            );
        }

        if ($emailTaken = $this->holdReporterForTakenEmail($request, (int) $request->reporter_id)) {
            return $emailTaken;
        }

        $first = trim($request->first_name);
        $middle = trim((string) $request->middle_name);
        $last = trim($request->last_name);

        if ($duplicate = $this->holdReporterForDuplicateName($request, $first, $last, (int) $request->reporter_id)) {
            return $duplicate;
        }

        $payload = [
            'reporter_employee_id' => $employeeId,
            'reporter_full_name' => ReporterImport::composeFullName($first, $middle, $last),
            'reporter_email_address' => $request->email ? trim($request->email) : null,
            'reporter_contact_number' => \App\Support\PhoneNumber::normalizeForStorage($request->contact),
        ];

        if (ReporterImport::hasNameColumns()) {
            $payload['reporter_first_name'] = $first;
            $payload['reporter_middle_name'] = $middle !== '' ? $middle : null;
            $payload['reporter_last_name'] = $last;
        }

        if (ReporterImport::hasTypeColumn()) {
            $payload['reporter_employment_type'] = $request->filled('type') ? trim($request->type) : null;
        }

        if (ReporterImport::hasBasisColumn()) {
            $payload['reporter_employment_basis'] = $request->filled('employment_basis') ? trim((string) $request->employment_basis) : null;
        }

        if (ReporterImport::hasDepartmentColumn()) {
            $payload['reporter_department_id'] = $request->filled('department_id') ? (int) $request->department_id : null;
        }

        DB::table('reporters_table')
            ->where('reporter_id', $request->reporter_id)
            ->update($payload);

        return back()->with(
            'success',
            'Reporter updated successfully.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | DELETE REPORTER
    |--------------------------------------------------------------------------
    */

    public function deleteReporter(Request $request)
    {
        $validated = $request->validate([
            'reporter_id' => ['required', 'integer', 'exists:reporters_table,reporter_id'],
        ]);

        $reporter = DB::table('reporters_table')
            ->where('reporter_id', (int) $validated['reporter_id'])
            ->first();
        if (! $reporter) {
            return back()->with('error', 'Reporter not found.');
        }

        $empId = (string) ($reporter->reporter_employee_id ?? '');
        $hasReports = $empId !== '' && Schema::hasTable('reports_table')
            && DB::table('reports_table')->where('report_reporter_employee_id', $empId)->exists();
        $hasBorrows = $empId !== '' && Schema::hasTable('borrowing_records_table')
            && Schema::hasColumn('borrowing_records_table', 'borrowing_borrower_employee_id')
            && DB::table('borrowing_records_table')->where('borrowing_borrower_employee_id', $empId)->exists();
        $hasCustodian = Schema::hasTable('custodians_table')
            && Schema::hasColumn('custodians_table', 'custodian_reporter_id')
            && DB::table('custodians_table')->where('custodian_reporter_id', (int) $reporter->reporter_id)->exists();

        if ($hasReports || $hasBorrows || $hasCustodian) {
            return back()->with('error', 'This reporter has existing reports, borrowing records, or custodian links and cannot be deleted. Set their status to Inactive instead.');
        }

        DB::table('reporters_table')
            ->where('reporter_id', (int) $reporter->reporter_id)
            ->delete();

        return back()->with(
            'success',
            'Reporter deleted successfully.'
        );
    }


    // =====================================================
    // ALERTS AND ACTIVITY CENTER
    // =====================================================

    // =====================================================
    // ALERTS AND ACTIVITY CENTER
    // =====================================================

    public function notifications(Request $request)
    {
        // =====================================================
        // CURRENT USER
        // =====================================================

        $userId = Auth::id();


        // =====================================================
        // FILTER VALUES
        // =====================================================

        $period =
            $request->get('period', 'today');

        $category =
            $request->get('category', 'all');

        // =====================================================
        // CUSTOM CALENDAR FILTER
        // =====================================================

        $date = $request->get('date');

        $weekDate = $request->get('week_date');

        $month = $request->get('month');

        $year = $request->get('year');


        // =====================================================
        // ALLOWED FILTERS
        // =====================================================

        $allowedPeriods = [
            'today',
            'week',
            'month',
            'year',
        ];

        $allowedCategories = [
            'all',
            'Reports',
            'Maintenance',
            'Equipment',
            'Inspection',
        ];


        if (!in_array($period, $allowedPeriods, true)) {
            $period = 'today';
        }


        if (!in_array($category, $allowedCategories, true)) {
            $category = 'all';
        }


        // =====================================================
        // REUSABLE BASE QUERY
        // =====================================================

        $notificationQuery = function () use ($userId) {

            // =====================================================
            // BASE QUERY
            // =====================================================

            $query = DB::table('notifications_table')


                // =====================================================
                // CURRENT USER READ RECEIPT
                // =====================================================

                ->leftJoin(
                    'notification_reads_table',
                    function ($join) use ($userId) {

                        $join->on(
                            'notifications_table.notification_id',
                            '=',
                            'notification_reads_table.notification_id'
                        );

                        $join->where(
                            'notification_reads_table.user_id',
                            '=',
                            $userId
                        );

                    }
                );


            // =====================================================
            // APPLY ACCESS RULES
            // =====================================================

            return $this->applyMaintenanceNotificationAccess(
                $query,
                $userId
            );
        };


        // =====================================================
        // MAIN QUERY
        // =====================================================

        $query = $notificationQuery();


        // =====================================================
        // DATE / PERIOD FILTER
        // =====================================================


        // =====================================================
        // SPECIFIC DATE
        // Example: July 24, 2026
        // =====================================================

        if ($date) {

            $query->whereDate(
                'notifications_table.notification_created_at',
                $date
            );
        }


        // =====================================================
        // SPECIFIC WEEK
        // Uses the selected date and gets its entire week
        // =====================================================

        elseif ($weekDate) {

            $selectedWeek =
                \Carbon\Carbon::parse($weekDate);

            $query->whereBetween(
                'notifications_table.notification_created_at',
                [
                    $selectedWeek->copy()->startOfWeek(),
                    $selectedWeek->copy()->endOfWeek(),
                ]
            );
        }


        // =====================================================
        // SPECIFIC MONTH
        // Example: July 2026
        // =====================================================

        elseif ($month) {

            $selectedMonth =
                \Carbon\Carbon::createFromFormat(
                    'Y-m',
                    $month
                );

            $query
                ->whereYear(
                    'notifications_table.notification_created_at',
                    $selectedMonth->year
                )

                ->whereMonth(
                    'notifications_table.notification_created_at',
                    $selectedMonth->month
                );
        }


        // =====================================================
        // SPECIFIC YEAR
        // Example: 2025
        // =====================================================

        elseif ($year) {

            $query->whereYear(
                'notifications_table.notification_created_at',
                $year
            );
        }


        // =====================================================
        // NO CUSTOM DATE SELECTED
        // USE QUICK FILTERS
        // =====================================================

        else {

            switch ($period) {

                // =================================================
                // CURRENT WEEK
                // =================================================

                case 'week':

                    $query->whereBetween(
                        'notifications_table.notification_created_at',
                        [
                            now()->startOfWeek(),
                            now()->endOfWeek(),
                        ]
                    );

                    break;


                // =================================================
                // CURRENT MONTH
                // =================================================

                case 'month':

                    $query
                        ->whereYear(
                            'notifications_table.notification_created_at',
                            now()->year
                        )

                        ->whereMonth(
                            'notifications_table.notification_created_at',
                            now()->month
                        );

                    break;


                // =================================================
                // CURRENT YEAR
                // =================================================

                case 'year':

                    $query->whereYear(
                        'notifications_table.notification_created_at',
                        now()->year
                    );

                    break;


                // =================================================
                // TODAY
                // =================================================

                default:

                    $query->whereDate(
                        'notifications_table.notification_created_at',
                        today()
                    );

                    break;
            }
        }


        // =====================================================
        // CATEGORY FILTER
        // =====================================================

        if ($category !== 'all') {

            $query->where(
                'notifications_table.notification_category',
                $category
            );

        }


        // =====================================================
        // GET NOTIFICATIONS
        //
        // is_read = 1 IF CURRENT USER HAS A READ RECORD
        // =====================================================

        $notifications = $query

            ->select(
                'notifications_table.*'
            )

            ->selectRaw(
                'CASE
                    WHEN notification_reads_table.notification_read_id IS NULL
                    THEN 0
                    ELSE 1
                END AS is_read'
            )

            ->orderByDesc(
                'notifications_table.notification_created_at'
            )

            ->paginate(8)

            ->withQueryString();


        // =====================================================
        // COUNT QUERY WITHOUT JOIN
        // =====================================================

        $countQuery = function () use ($userId) {

            // =====================================================
            // BASE QUERY
            // =====================================================

            $query =
                DB::table('notifications_table');


            // =====================================================
            // APPLY ACCESS RULES
            // =====================================================

            return $this->applyMaintenanceNotificationAccess(
                $query,
                $userId
            );
        };


        // =====================================================
        // PERIOD COUNTS
        // =====================================================

        $todayCount = $countQuery()

            ->whereDate(
                'notification_created_at',
                today()
            )

            ->count();


        $weekCount = $countQuery()

            ->whereBetween(
                'notification_created_at',
                [
                    now()->startOfWeek(),
                    now()->endOfWeek(),
                ]
            )

            ->count();


        $monthCount = $countQuery()

            ->whereYear(
                'notification_created_at',
                now()->year
            )

            ->whereMonth(
                'notification_created_at',
                now()->month
            )

            ->count();


        $yearCount = $countQuery()

            ->whereYear(
                'notification_created_at',
                now()->year
            )

            ->count();


        // =====================================================
        // UNREAD COUNT FOR CURRENT USER
        // =====================================================

        $unreadCount = $countQuery()

            ->whereNotExists(function ($query) use ($userId) {

                $query
                    ->select(DB::raw(1))

                    ->from('notification_reads_table')

                    ->whereColumn(
                        'notification_reads_table.notification_id',
                        'notifications_table.notification_id'
                    )

                    ->where(
                        'notification_reads_table.user_id',
                        $userId
                    );

            })

            ->count();

        // =====================================================
        // DASHBOARD SUMMARY CARDS
        // =====================================================


        // =====================================================
        // URGENT REPORTS
        // REPORTS THAT STILL REQUIRE ATTENTION
        // =====================================================

        $urgentReports = DB::table('reports_table')

            ->where(
                'report_urgency_level',
                'Urgent'
            )

            ->whereIn(
                'report_current_status',
                [
                    'Pending',
                    'Processing',
                ]
            )

            ->where(
                'report_is_archived',
                false
            )

            ->count();


        // =====================================================
        // MAINTENANCE DUE TODAY
        // =====================================================

        $dueToday = DB::table('maintenance_schedules_table')

            ->whereDate(
                'maintenance_schedule_next_date',
                today()
            )

            ->where(
                'maintenance_schedule_status',
                'Active'
            )

            ->count();


        // =====================================================
        // OVERDUE MAINTENANCE
        // DATE HAS ALREADY PASSED BUT SCHEDULE IS STILL ACTIVE
        // =====================================================

        $overdueMaintenance = DB::table('maintenance_schedules_table')

            ->whereDate(
                'maintenance_schedule_next_date',
                '<',
                today()
            )

            ->where(
                'maintenance_schedule_status',
                'Active'
            )

            ->count();


        // =====================================================
        // RETURN PAGE
        // =====================================================

        return view(
            'maintenance-personnel.notifications.index',
            compact(
                'notifications',
                'period',
                'category',

                // =============================================
                // CUSTOM DATE FILTERS
                // =============================================

                'date',
                'weekDate',
                'month',
                'year',

                // =============================================
                // PERIOD COUNTS
                // =============================================

                'todayCount',
                'weekCount',
                'monthCount',
                'yearCount',
                'unreadCount',

                // =============================================
                // SUMMARY CARDS
                // =============================================

                'urgentReports',
                'dueToday',
                'overdueMaintenance'
            )
        );
    }

    // =====================================================
    // OPEN NOTIFICATION
    // =====================================================

    // =====================================================
    // OPEN NOTIFICATION
    // =====================================================

    // =====================================================
    // OPEN NOTIFICATION
    // =====================================================

    public function openNotification($id)
    {
        // =====================================================
        // CURRENT USER
        // =====================================================

        $userId = Auth::id();


        // =====================================================
        // STOP IF USER IS NOT AUTHENTICATED
        // =====================================================

        if (!$userId) {
            abort(401);
        }


        // =====================================================
        // BASE NOTIFICATION QUERY
        // =====================================================

        $query = DB::table('notifications_table')

            ->where(
                'notifications_table.notification_id',
                $id
            );


        // =====================================================
        // APPLY MAINTENANCE NOTIFICATION ACCESS RULES
        // =====================================================

        $notification =
            $this->applyMaintenanceNotificationAccess(
                $query,
                $userId
            )
            ->first();


        // =====================================================
        // NOTIFICATION DOES NOT EXIST
        // OR USER CANNOT ACCESS IT
        // =====================================================

        if (!$notification) {
            abort(404);
        }


        // =====================================================
        // CREATE READ RECEIPT
        //
        // UNIQUE CONSTRAINT ON:
        // notification_id + user_id
        //
        // PREVENTS DUPLICATE READ RECEIPTS
        // =====================================================

        DB::table('notification_reads_table')

            ->insertOrIgnore([

                'notification_id' =>
                    $notification->notification_id,

                'user_id' =>
                    $userId,

                'notification_read_at' =>
                    now(),

            ]);


        // =====================================================
        // GET DESTINATION URL
        // =====================================================

        $destination =
            \App\Support\NotificationLinks::resolve($notification);


        // =====================================================
        // NO DESTINATION URL
        // RETURN TO NOTIFICATIONS PAGE
        // =====================================================

        if (!$destination) {

            return redirect(
                '/maintenance/notifications'
            );

        }


        // =====================================================
        // SECURITY CHECK
        //
        // ONLY ALLOW INTERNAL MAINTENANCE ROUTES
        // =====================================================

        if (!str_starts_with(
            $destination,
            '/maintenance/'
        )) {

            return redirect(
                '/maintenance/notifications'
            );

        }


        // =====================================================
        // REDIRECT TO RELATED RECORD
        // =====================================================

        return redirect($destination);
    }


    // =====================================================
    // MARK ALL ACCESSIBLE NOTIFICATIONS AS READ
    // =====================================================

    public function markAllNotificationsAsRead()
    {
        // =====================================================
        // CURRENT USER
        // =====================================================

        $userId = Auth::id();


        // =====================================================
        // STOP IF USER IS NOT AUTHENTICATED
        // =====================================================

        if (!$userId) {
            abort(401);
        }


        // =====================================================
        // BASE NOTIFICATION QUERY
        // =====================================================

        $query =
            DB::table('notifications_table');


        // =====================================================
        // APPLY SAME ACCESS RULES USED BY:
        //
        // notifications()
        // openNotification()
        // =====================================================

        $query =
            $this->applyMaintenanceNotificationAccess(
                $query,
                $userId
            );


        // =====================================================
        // GET ONLY ACCESSIBLE UNREAD NOTIFICATION IDS
        // =====================================================

        $notificationIds = $query

            ->whereNotExists(function ($query) use ($userId) {

                // =====================================================
                // CHECK IF CURRENT USER ALREADY HAS READ RECEIPT
                // =====================================================

                $query
                    ->select(DB::raw(1))

                    ->from('notification_reads_table')

                    ->whereColumn(
                        'notification_reads_table.notification_id',
                        'notifications_table.notification_id'
                    )

                    ->where(
                        'notification_reads_table.user_id',
                        $userId
                    );

            })


            // =====================================================
            // GET NOTIFICATION IDS ONLY
            // =====================================================

            ->pluck(
                'notifications_table.notification_id'
            );


        // =====================================================
        // NOTHING TO MARK AS READ
        // =====================================================

        if ($notificationIds->isEmpty()) {

            return back()->with(
                'success',
                'All notifications are already read.'
            );

        }


        // =====================================================
        // CURRENT TIMESTAMP
        // =====================================================

        $now = now();


        // =====================================================
        // BUILD READ RECEIPT ROWS
        // =====================================================

        $readRows = $notificationIds

            ->map(function ($notificationId) use (
                $userId,
                $now
            ) {

                return [

                    'notification_id' =>
                        $notificationId,

                    'user_id' =>
                        $userId,

                    'notification_read_at' =>
                        $now,

                ];

            })

            ->all();


        // =====================================================
        // INSERT READ RECEIPTS
        //
        // insertOrIgnore() IS AN EXTRA SAFETY CHECK
        // IF THE UNIQUE CONSTRAINT ALREADY EXISTS
        // =====================================================

        DB::table('notification_reads_table')

            ->insertOrIgnore($readRows);


        // =====================================================
        // RETURN TO NOTIFICATIONS PAGE
        // =====================================================

        return back()->with(
            'success',
            'All notifications marked as read.'
        );
    }

    private function applyMaintenanceNotificationAccess(
        $query,
        $userId
    )
    {
        return $query->where(function ($query) use ($userId) {

            // =====================================================
            // PERSONAL NOTIFICATION
            // =====================================================

            $query->where(
                'notifications_table.notification_user_id',
                $userId
            )


            // =====================================================
            // OR MAINTENANCE PERSONNEL BROADCAST
            // =====================================================

            ->orWhere(function ($query) {

                $query
                    ->whereNull(
                        'notifications_table.notification_user_id'
                    )

                    ->where(
                        'notifications_table.notification_target_role',
                        'Maintenance Personnel'
                    );

            });

        });
    }

    // =====================================================
    // RECORD MAINTENANCE ACTIVITY
    // =====================================================

    private function logActivity(
        string $action,
        string $module,
        string $tableName,
        ?int $referenceId,
        string $description
    ): void
    {
        // =====================================================
        // GET CURRENT LOGGED IN USER
        // =====================================================

        $user = Auth::user();

        // =====================================================
        // CREATE AUDIT / ACTIVITY LOG
        // =====================================================

        DB::table('audit_logs_table')->insert([
            'audit_log_user_id' => $user?->user_id,

            'audit_log_action' => $action,

            'audit_log_module' => $module,

            'audit_log_table_name' => $tableName,

            'audit_log_reference_id' => $referenceId,

            'audit_log_description' => $description,

            'audit_log_ip_address' => request()->ip(),

            'audit_log_created_at' => now(),
        ]);
    }

    // =====================================================
    // MAINTENANCE ACTIVITY HISTORY
    // =====================================================

    public function activities(Request $request)
    {
        // =====================================================
        // START ACTIVITY QUERY
        // ONLY SHOW THE LOGGED IN USER'S ACTIVITIES
        // =====================================================

        $query = DB::table('audit_logs_table')

            ->where(
                'audit_log_user_id',
                Auth::id()
            )

            ->whereNotNull(
                'audit_log_module'
            );


        // =====================================================
        // SEARCH
        //
        // SEARCHES ACTION AND DESCRIPTION
        // =====================================================

        if ($request->filled('search')) {

            $search = trim(
                $request->input('search')
            );

            $query->where(function ($q) use ($search) {

                $q->where(
                    'audit_log_action',
                    'like',
                    '%' . $search . '%'
                )

                ->orWhere(
                    'audit_log_description',
                    'like',
                    '%' . $search . '%'
                );

            });
        }


        // =====================================================
        // MODULE FILTER
        //
        // EG: REPORTS, EQUIPMENT, SCHEDULES
        // =====================================================

        if ($request->filled('module')) {

            $query->where(
                'audit_log_module',
                $request->input('module')
            );
        }


        // =====================================================
        // DATE FROM
        // =====================================================

        if ($request->filled('date_from')) {

            $query->whereDate(
                'audit_log_created_at',
                '>=',
                $request->input('date_from')
            );
        }


        // =====================================================
        // DATE TO
        // =====================================================

        if ($request->filled('date_to')) {

            $query->whereDate(
                'audit_log_created_at',
                '<=',
                $request->input('date_to')
            );
        }


        // =====================================================
        // GET AVAILABLE MODULES
        //
        // THIS MAKES THE FILTER AUTOMATIC.
        // IF WE ADD A NEW MODULE LATER, IT CAN APPEAR HERE.
        // =====================================================

        $activityModules = DB::table('audit_logs_table')

            ->where(
                'audit_log_user_id',
                Auth::id()
            )

            ->whereNotNull(
                'audit_log_module'
            )

            ->distinct()

            ->orderBy(
                'audit_log_module'
            )

            ->pluck(
                'audit_log_module'
            );


        // =====================================================
        // GET PAGINATED ACTIVITIES
        // =====================================================

        $activities = $query

            ->orderByDesc(
                'audit_log_created_at'
            )

            ->paginate(8)

            ->withQueryString();


        // =====================================================
        // ADD DISPLAY INFORMATION
        // =====================================================

        $activityReports = ReportGrouping::reportsForTicketRewrite($activities->getCollection());

        $activities->getCollection()
            ->transform(function ($activity) use ($activityReports) {

                // =================================================
                // ICON
                // =================================================

                $activity->icon = match (
                    $activity->audit_log_module
                ) {

                    'Reports' =>
                        'clipboard-list',

                    'Equipment' =>
                        'monitor',

                    'Schedules' =>
                        'calendar',

                    'Borrowing' =>
                        'package',

                    'Infrastructure' =>
                        'building-2',

                    default =>
                        'activity',
                };

                $activity->audit_log_description = ReportGrouping::rewriteReportHashes(
                    $activity->audit_log_description ?? 'Activity recorded.',
                    $activityReports
                );

                $activity->ticket_label = null;
                if (($activity->audit_log_table_name ?? '') === 'reports_table'
                    && filled($activity->audit_log_reference_id ?? null)) {
                    $refId = (int) $activity->audit_log_reference_id;
                    $activity->ticket_label = $refId > 0
                        ? ReportGrouping::ticketCode($activityReports->get($refId) ?? $refId)
                        : '-';
                }


                // =================================================
                // DESTINATION
                // =================================================

                $activity->url = match (
                    $activity->audit_log_table_name
                ) {

                    'reports_table' =>
                        $activity->audit_log_reference_id
                            ? url(
                                '/maintenance/reports/details/'
                                . $activity->audit_log_reference_id
                            )
                            : null,

                    'equipment_table' =>
                        $activity->audit_log_reference_id
                            ? url(
                                '/maintenance/equipment/view/'
                                . $activity->audit_log_reference_id
                            )
                            : null,

                    'maintenance_schedules_table' =>
                        url('/maintenance/schedules/all'),

                    'borrowing_records_table' =>
                        RoleAccess::isAdmin(auth()->user()) ? url('/admin/borrowing') : null,

                    'rooms_table' =>
                        $activity->audit_log_reference_id
                            ? url('/maintenance/property-assignments/rooms/'.$activity->audit_log_reference_id)
                            : null,

                    default =>
                        null,
                };


                return $activity;
            });


        // =====================================================
        // RETURN PAGE
        // =====================================================

        return view(
            'maintenance-personnel.activities.index',
            compact(
                'activities',
                'activityModules'
            )
        );
    }


    // =====================================================
    // PROCESS MAINTENANCE SCHEDULE ALERTS
    //
    // CALLED AUTOMATICALLY BY LARAVEL SCHEDULER
    // =====================================================

    public function processMaintenanceScheduleAlerts(): void
    {
        // KEEP ALL THE MAINTENANCE ALERT LOGIC
        // WE JUST CREATED INSIDE HERE.

        $today = now()->startOfDay();

        $dueSoonLimit = now()
            ->startOfDay()
            ->addDays(3);

        $schedules = DB::table('maintenance_schedules_table')

            ->leftJoin(
                'equipment_table',
                'maintenance_schedules_table.maintenance_schedule_equipment_id',
                '=',
                'equipment_table.equipment_id'
            )

            ->whereNotNull(
                'maintenance_schedules_table.maintenance_schedule_next_date'
            )

            ->where(
                'maintenance_schedules_table.maintenance_schedule_status',
                '!=',
                'Completed'
            )

            ->select(
                'maintenance_schedules_table.*',
                'equipment_table.equipment_name'
            )

            ->get();


        foreach ($schedules as $schedule) {

            $scheduleDate = \Carbon\Carbon::parse(
                $schedule->maintenance_schedule_next_date
            )->startOfDay();

            $equipmentName =
                $schedule->equipment_name
                ?? 'Equipment';


            // =================================================
            // OVERDUE
            // =================================================

            if ($scheduleDate->lt($today)) {

                if (
                    $schedule->maintenance_schedule_status
                    !== 'Overdue'
                ) {

                    DB::table('maintenance_schedules_table')

                        ->where(
                            'maintenance_schedule_id',
                            $schedule->maintenance_schedule_id
                        )

                        ->update([
                            'maintenance_schedule_status'
                                => 'Overdue',
                        ]);
                }


                DB::table('notifications_table')
                    ->insertOrIgnore([

                        'notification_user_id'
                            => null,

                        'notification_target_role'
                            => 'Maintenance Personnel',

                        'notification_title'
                            => 'Maintenance Overdue',

                        'notification_message'
                            => $equipmentName
                            . ' has an overdue maintenance schedule.',

                        'notification_type'
                            => 'maintenance_overdue',

                        'notification_category'
                            => 'Maintenance',

                        'notification_reference_type'
                            => 'maintenance_schedule',

                        'notification_reference_id'
                            => $schedule->maintenance_schedule_id,

                        'notification_url'
                            => '/maintenance/schedules/all',

                        'notification_event_key'
                            => 'maintenance_overdue_'
                            . $schedule->maintenance_schedule_id,

                        'notification_created_at'
                            => now(),

                    ]);

                continue;
            }


            // =================================================
            // DUE TODAY
            // =================================================

            if (
                $scheduleDate->isSameDay($today)
                &&
                $schedule->maintenance_schedule_status === 'Active'
            ) {

                DB::table('notifications_table')
                    ->insertOrIgnore([

                        'notification_user_id'
                            => null,

                        'notification_target_role'
                            => 'Maintenance Personnel',

                        'notification_title'
                            => 'Maintenance Due Today',

                        'notification_message'
                            => $equipmentName
                            . ' is scheduled for maintenance today.',

                        'notification_type'
                            => 'maintenance_due_today',

                        'notification_category'
                            => 'Maintenance',

                        'notification_reference_type'
                            => 'maintenance_schedule',

                        'notification_reference_id'
                            => $schedule->maintenance_schedule_id,

                        'notification_url'
                            => '/maintenance/schedules/all',

                        'notification_event_key'
                            => 'maintenance_due_today_'
                            . $schedule->maintenance_schedule_id,

                        'notification_created_at'
                            => now(),

                    ]);

                continue;
            }


            // =================================================
            // DUE SOON
            // =================================================

            if (
                $scheduleDate->gt($today)
                &&
                $scheduleDate->lte($dueSoonLimit)
                &&
                $schedule->maintenance_schedule_status === 'Active'
            ) {

                DB::table('notifications_table')
                    ->insertOrIgnore([

                        'notification_user_id'
                            => null,

                        'notification_target_role'
                            => 'Maintenance Personnel',

                        'notification_title'
                            => 'Maintenance Due Soon',

                        'notification_message'
                            => $equipmentName
                            . ' is scheduled for maintenance on '
                            . $scheduleDate->format('M d, Y')
                            . '.',

                        'notification_type'
                            => 'maintenance_upcoming',

                        'notification_category'
                            => 'Maintenance',

                        'notification_reference_type'
                            => 'maintenance_schedule',

                        'notification_reference_id'
                            => $schedule->maintenance_schedule_id,

                        'notification_url'
                            => '/maintenance/schedules/all',

                        'notification_event_key'
                            => 'maintenance_upcoming_'
                            . $schedule->maintenance_schedule_id,

                        'notification_created_at'
                            => now(),

                    ]);
            }
        }
    }

    private function resolveReporterDepartmentName(object $reporter): ?string
    {
        if (! ReporterImport::hasDepartmentColumn() || ! Departments::tableReady()) {
            return null;
        }

        $employeeId = trim((string) ($reporter->reporter_employee_id ?? ''));
        $reporterId = (int) ($reporter->reporter_id ?? 0);

        if ($reporterId <= 0 && $employeeId === '') {
            return null;
        }

        $linked = DB::table('custodians_table as person')
            ->leftJoin('departments_table as dept', 'dept.department_id', '=', 'person.custodian_department_id')
            ->where(function ($query) use ($reporterId, $employeeId) {
                if ($reporterId > 0) {
                    $query->orWhere('person.custodian_reporter_id', $reporterId);
                }
                if ($employeeId !== '') {
                    $query->orWhere('person.custodian_employee_id', $employeeId);
                }
            })
            ->orderByRaw('person.custodian_reporter_id = ? DESC', [$reporterId])
            ->value('dept.department_name');

        return $linked !== null && $linked !== '' ? (string) $linked : null;
    }

    private function reporterDepartmentRules(): array
    {
        return Departments::tableReady()
            ? ['nullable', 'integer', Rule::exists('departments_table', 'department_id')]
            : ['nullable'];
    }

    private function reporterDepartmentOptions()
    {
        return Departments::tableReady()
            ? DB::table('departments_table')->orderBy('department_name')->get(['department_id', 'department_name', 'department_is_archived'])
            : collect();
    }

    /**
     * Same first + last name as another reporter: send the form back with the matches until confirmed.
     */
    private function holdReporterForDuplicateName(Request $request, string $first, string $last, ?int $reporterId = null)
    {
        if ($request->boolean('confirm_duplicate') || ! ReporterImport::hasNameColumns()) {
            return null;
        }

        $key = fn ($f, $l) => PersonNames::matchKey($f).'|'.PersonNames::matchKey($l);
        if ($reporterId) {
            $current = DB::table('reporters_table')->where('reporter_id', $reporterId)->first(['reporter_first_name', 'reporter_last_name']);
            if ($current && $key($current->reporter_first_name, $current->reporter_last_name) === $key($first, $last)) {
                return null;
            }
        }

        $matches = PersonNames::duplicates(
            'reporters_table', 'reporter_first_name', 'reporter_last_name',
            $first, $last, 'reporter_id', $reporterId ?: null
        )->map(fn ($reporter) => [
            'name' => $reporter->reporter_full_name,
            'employee_id' => $reporter->reporter_employee_id,
            'type' => $reporter->reporter_employment_type ?? null,
            'status' => $reporter->reporter_status,
            'url' => route('admin.reporters.index', ['search' => $reporter->reporter_employee_id]),
        ])->all();

        return $matches === []
            ? null
            : back()->withInput()->with('reporter_duplicates', $matches)->with('reporter_duplicate_mode', $reporterId ? 'edit' : 'create');
    }

    /**
     * Send the form back when another reporter already uses this email (case-insensitive).
     */
    private function holdReporterForTakenEmail(Request $request, ?int $reporterId = null)
    {
        $email = strtolower(trim((string) $request->email));
        if ($email === '') {
            return null;
        }

        if ($reporterId) {
            $current = strtolower(trim((string) DB::table('reporters_table')->where('reporter_id', $reporterId)->value('reporter_email_address')));
            if ($current === $email) {
                return null;
            }
        }

        $owner = DB::table('reporters_table')
            ->whereRaw('LOWER(TRIM(reporter_email_address)) = ?', [$email])
            ->when($reporterId, fn ($q) => $q->where('reporter_id', '!=', $reporterId))
            ->first(['reporter_full_name', 'reporter_employee_id']);

        if (! $owner) {
            return null;
        }

        return back()
            ->withInput()
            ->withErrors([
                'email' => 'This email is already used by '.($owner->reporter_full_name ?: 'another reporter')
                    .($owner->reporter_employee_id ? ' ('.$owner->reporter_employee_id.')' : '')
                    .'. Every reporter needs a different email.',
            ])
            ->with('reporter_form_mode', $reporterId ? 'edit' : 'create');
    }

    public function storeReporter(Request $request)
    {
        PersonNames::cleanRequest($request, ['first_name', 'middle_name', 'last_name']);

        // Prefer campus Persons master when provided.
        if ($request->filled('person_id') && \App\Support\Persons::tableReady()) {
            $person = \App\Support\Persons::find((int) $request->input('person_id'));
            if ($person) {
                $request->merge([
                    'employee_id' => $person->person_employee_id,
                    'first_name' => $person->person_first_name ?: $request->input('first_name'),
                    'middle_name' => $person->person_middle_name,
                    'last_name' => $person->person_last_name ?: $request->input('last_name'),
                    'type' => $person->person_employment_type ?: $request->input('type'),
                    'employment_basis' => $person->person_employment_basis ?: $request->input('employment_basis'),
                    'department_id' => $person->person_department_id ?: $request->input('department_id'),
                    'email' => $person->person_email_address ?: $request->input('email'),
                    'contact' => $person->person_contact_number ?: $request->input('contact'),
                ]);
            }
        }

        $request->validate([
            'person_id' => ['nullable', 'integer', 'min:1'],
            // Employee ID
            // Required: OMC + 5 digits + F/S; unique by 5-digit number (F/S variants share one number)
            'employee_id' => [
                'required',
                'string',
                'regex:/^OMC[0-9]{5}[FS]$/',
            ],

            // First Name
            // Required
            'first_name' => PersonNames::rules(),

            // Middle Name
            // Optional
            'middle_name' => PersonNames::rules(false),

            // Last Name
            // Required
            'last_name' => PersonNames::rules(),

            // Employment Type
            // Required
            'type' => [
                'required',
                'in:Faculty,Staff',
            ],

            // Employment Basis
            // Optional, if present must be Full time or Part time
            'employment_basis' => ['nullable', Rule::in(['Full time', 'Part time'])],

            // Department
            // Optional
            'department_id' => $this->reporterDepartmentRules(),

            // Email
            // Required; the reporter's PIN is sent here
            'email' => [
                'required',
                'email',
                'max:255',
            ],

            // Contact Number — country-aware (PH mobile or international E.164)
            'contact' => \App\Support\PhoneNumber::rules(),
        ], [
            'employee_id.regex' => 'Employee ID must look like OMC00127F (Faculty) or OMC00127S (Staff).',
        ]);

        $employeeId = strtoupper(trim($request->employee_id));
        $expectedSuffix = $request->type === 'Staff' ? 'S' : 'F';

        if (! str_ends_with($employeeId, $expectedSuffix)) {
            return back()->withErrors([
                'employee_id' => $request->type === 'Staff'
                    ? 'Staff employee IDs must end with S (example: OMC00127S).'
                    : 'Faculty employee IDs must end with F (example: OMC00127F).',
            ])->withInput();
        }

        if (ReporterApprovals::registeredByEmployeeNumber($employeeId)) {
            return back()->with(
                'error',
                'That employee number is already in the reporters list (Faculty or Staff).'
            );
        }

        if ($emailTaken = $this->holdReporterForTakenEmail($request)) {
            return $emailTaken;
        }

        $first = trim($request->first_name);
        $middle = trim((string) $request->middle_name);
        $last = trim($request->last_name);

        if ($duplicate = $this->holdReporterForDuplicateName($request, $first, $last)) {
            return $duplicate;
        }

        $fullName = ReporterImport::composeFullName($first, $middle, $last);

        $payload = [
            'reporter_employee_id' => $employeeId,
            'reporter_full_name' => $fullName,
            'reporter_email_address' => $request->email ? trim($request->email) : null,
            'reporter_contact_number' => \App\Support\PhoneNumber::normalizeForStorage($request->contact),
            'reporter_status' => 'Active',
            'reporter_created_at' => now(),
        ];

        if (ReporterImport::hasNameColumns()) {
            $payload['reporter_first_name'] = $first;
            $payload['reporter_middle_name'] = $middle !== '' ? $middle : null;
            $payload['reporter_last_name'] = $last;
        }

        if (ReporterImport::hasTypeColumn() && $request->filled('type')) {
            $payload['reporter_employment_type'] = trim($request->type);
        }

        if (ReporterImport::hasBasisColumn() && $request->filled('employment_basis')) {
            $payload['reporter_employment_basis'] = trim((string) $request->employment_basis);
        }

        if (ReporterImport::hasDepartmentColumn()) {
            $payload['reporter_department_id'] = $request->filled('department_id') ? (int) $request->department_id : null;
        }

        // If a custodian exists with this employee ID, enforce exact match
        // rather than silently altering data. This prevents divergent
        // records for the same employee ID across modules.
        if (Schema::hasTable('custodians_table')) {
            $custodian = DB::table('custodians_table')
                ->where('custodian_employee_id', $employeeId)
                ->first();

            if ($custodian) {
                $errors = [];
                $custName = trim((string) $custodian->custodian_full_name);
                if ($custName !== '' && $custName !== $fullName) {
                    $errors['employee_id'] = 'Employee ID already exists in the people directory with a different name ('.$custName.'). Reconcile details first.';
                }

                $custEmail = trim((string) ($custodian->custodian_email_address ?? ''));
                if ($custEmail !== '' && $custEmail !== ($payload['reporter_email_address'] ?? '')) {
                    $errors['email'] = 'Email differs from the people directory ('.$custEmail.'). Reconcile details first.';
                }

                $custContact = trim((string) ($custodian->custodian_contact_number ?? ''));
                if ($custContact !== '' && $custContact !== ($payload['reporter_contact_number'] ?? '')) {
                    $errors['contact'] = 'Contact number differs from the people directory ('.$custContact.'). Reconcile details first.';
                }

                $custDept = ! empty($custodian->custodian_department_id) ? (int) $custodian->custodian_department_id : null;
                $reqDept = ReporterImport::hasDepartmentColumn() ? ($request->filled('department_id') ? (int) $request->department_id : null) : null;
                if ($custDept !== null && $reqDept !== null && $custDept !== $reqDept) {
                    $errors['department_id'] = 'Department differs from the people directory. Reconcile details first.';
                }

                if ($errors !== []) {
                    // Offer a force-sync option in the UI: include custodian data in session
                    session()->flash('mismatch_force_data', [
                        'type' => 'custodian',
                        'custodian' => [
                            'custodian_full_name' => $custodian->custodian_full_name ?? null,
                            'custodian_first_name' => $custodian->custodian_first_name ?? null,
                            'custodian_middle_name' => $custodian->custodian_middle_name ?? null,
                            'custodian_last_name' => $custodian->custodian_last_name ?? null,
                            'custodian_email_address' => $custodian->custodian_email_address ?? null,
                            'custodian_contact_number' => $custodian->custodian_contact_number ?? null,
                            'custodian_department_id' => $custodian->custodian_department_id ?? null,
                        ],
                    ]);

                    // If the user explicitly asked to force sync, perform the auto-sync instead
                    if ($request->filled('force_sync')) {

                        // Overwrite payload fields with custodian's authoritative values
                        $payload['reporter_full_name'] = $custodian->custodian_full_name ?? $payload['reporter_full_name'];
                        if (ReporterImport::hasNameColumns()) {
                            $payload['reporter_first_name'] = $custodian->custodian_first_name ?? $payload['reporter_first_name'] ?? null;
                            $payload['reporter_middle_name'] = $custodian->custodian_middle_name ?? $payload['reporter_middle_name'] ?? null;
                            $payload['reporter_last_name'] = $custodian->custodian_last_name ?? $payload['reporter_last_name'] ?? null;
                        }
                        $payload['reporter_email_address'] = $custodian->custodian_email_address ?: $payload['reporter_email_address'] ?? null;
                        $payload['reporter_contact_number'] = $custodian->custodian_contact_number ?: $payload['reporter_contact_number'] ?? null;
                        if (ReporterImport::hasDepartmentColumn() && ! empty($custodian->custodian_department_id)) {
                            $payload['reporter_department_id'] = (int) $custodian->custodian_department_id;
                        }

                        // Employment type/status mapping where applicable
                        if (ReporterImport::hasTypeColumn() && ! empty($custodian->custodian_position)) {
                            $pos = trim((string) $custodian->custodian_position);
                            if (stripos($pos, 'staff') !== false) {
                                $payload['reporter_employment_type'] = 'Staff';
                            } elseif (stripos($pos, 'faculty') !== false) {
                                $payload['reporter_employment_type'] = 'Faculty';
                            }
                        }

                        // Map custodian status to reporter_status when available
                        if (! empty($custodian->custodian_status)) {
                            $payload['reporter_status'] = $custodian->custodian_status === 'Inactive' ? 'Inactive' : 'Active';
                        }

                        $reporterId = DB::table('reporters_table')->insertGetId($payload, 'reporter_id');

                        // Link the custodian to the newly created reporter
                        DB::table('custodians_table')
                            ->where('custodian_id', $custodian->custodian_id)
                            ->update(['custodian_reporter_id' => (int) $reporterId]);

                        return back()
                            ->with('success', 'Reporter added successfully (forced sync).')
                            ->with('reporter_pin_result', $this->issuePinForNewReporter((int) $reporterId));
                    }

                    return back()->withInput()->withErrors($errors)->with('reporter_form_mode', 'create');
                }
            }
        }

        if (\App\Support\Persons::tableReady() && Schema::hasColumn('reporters_table', 'person_id')) {
            try {
                $personId = $request->filled('person_id')
                    ? (int) $request->input('person_id')
                    : \App\Support\Persons::ensureFromIdentity([
                        'employee_id' => $employeeId,
                        'type' => $request->type,
                        'first_name' => $first,
                        'middle_name' => $middle,
                        'last_name' => $last,
                        'employment_basis' => $request->input('employment_basis'),
                        'department_id' => $request->input('department_id'),
                        'email' => $request->input('email'),
                        'contact' => $request->input('contact'),
                    ]);
                $payload['person_id'] = $personId;
            } catch (\Throwable $e) {
                // Keep reporter create resilient if person sync fails.
            }
        }

        $reporterId = DB::table('reporters_table')->insertGetId($payload, 'reporter_id');

        // If reporter is created and a custodian exists, link the two records
        // so future lookups are consistent.
        if (isset($custodian) && $custodian && Schema::hasTable('custodians_table')) {
            DB::table('custodians_table')
                ->where('custodian_id', $custodian->custodian_id)
                ->update(['custodian_reporter_id' => (int) $reporterId]);
        }

        return back()
            ->with('success', 'Reporter added successfully.')
            ->with('reporter_pin_result', $this->issuePinForNewReporter((int) $reporterId));
    }

    public function downloadReporterTemplate()
    {
        $filename = 'reporter-import-template.csv';
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ];

        $callback = function () {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, array_values(ReporterImport::FIELDS));
            fputcsv($handle, ['Faculty', 'OMC00130F', 'John', 'Michael', 'Smith', 'Academic Affairs', 'john.smith@ormoc.sti.edu.ph', "\t09171234567"]);
            fputcsv($handle, ['Staff', 'OMC00131S', 'Sarah', '', 'Connor', 'Registrar', 'sarah.connor@ormoc.sti.edu.ph', "\t09179876543"]);
            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function previewReporterImport(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt,xlsx|max:5120',
        ]);

        $file = $request->file('file');
        $rows = ReporterImport::parseFile($file->getRealPath(), $file->getClientOriginalName());

        if (count($rows) < 2) {
            return response()->json([
                'ok' => false,
                'message' => 'The file needs a header row and at least one reporter.',
            ], 422);
        }

        $mapping = ReporterImport::suggestMapping($rows[0]);
        $missing = collect(['employee_id', 'first_name', 'last_name'])
            ->filter(fn ($field) => ($mapping[$field] ?? '') === '')
            ->map(fn ($field) => ReporterImport::FIELDS[$field])
            ->values();

        if ($missing->isNotEmpty()) {
            return response()->json([
                'ok' => false,
                'message' => 'Missing column(s): '.$missing->implode(', ').'. Download the sample file to see the expected headers.',
            ], 422);
        }

        $plan = ReporterImport::plan($rows, $mapping);

        return response()->json([
            'ok' => true,
            'mapping' => $mapping,
            'people' => collect($plan['rows'])->sortBy(fn ($row) => $row['error'] === null ? 1 : 0)->take(50)->values()->all(),
            'total' => count($plan['rows']),
            'ready' => $plan['ready'],
            'skipped' => $plan['skipped'],
            'unknown_departments' => $plan['unknown_departments'],
        ]);
    }

    public function importReporters(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt,xlsx|max:5120',
            'mapping' => 'required|string',
        ]);

        $mapping = json_decode($request->mapping, true);

        if (! is_array($mapping)) {
            return back()->with('error', 'Column mapping is invalid.');
        }

        $file = $request->file('file');
        $rows = ReporterImport::parseFile($file->getRealPath(), $file->getClientOriginalName());

        if (count($rows) < 2) {
            return back()->with('error', 'The file needs a header row and at least one reporter.');
        }

        $plan = ReporterImport::plan($rows, $mapping);
        $hasType = ReporterImport::hasTypeColumn();
        $hasNames = ReporterImport::hasNameColumns();
        $hasDepartment = ReporterImport::hasDepartmentColumn();
        $now = now();

        $autoLinked = 0;

        $payloads = collect($plan['rows'])
            ->whereNull('error')
            ->map(function (array $row) use ($hasType, $hasNames, $hasDepartment, $now, &$autoLinked) {
                $payload = [
                    'reporter_employee_id' => $row['employee_id'],
                    'reporter_full_name' => ReporterImport::composeFullName($row['first_name'], $row['middle_name'], $row['last_name']),
                    'reporter_email_address' => $row['email_address'] !== '' ? $row['email_address'] : null,
                    'reporter_contact_number' => $row['contact_number'] !== '' ? $row['contact_number'] : null,
                    'reporter_status' => 'Active',
                    'reporter_created_at' => $now,
                ];

                if ($hasType) {
                    $payload['reporter_employment_type'] = $row['type'];
                }

                if ($hasNames) {
                    $payload['reporter_first_name'] = $row['first_name'];
                    $payload['reporter_middle_name'] = $row['middle_name'] !== '' ? $row['middle_name'] : null;
                    $payload['reporter_last_name'] = $row['last_name'];
                }

                if ($hasDepartment) {
                    $deptId = $row['department_id'] ?? null;

                    // If department is not provided in the CSV, attempt to infer it from existing custodian
                    // linked to this employee ID. This helps auto-link reporters when the person already
                    // exists in the directory with a department assignment.
                    if ($deptId === null && trim((string) $row['employee_id']) !== '') {
                        try {
                            $custodianId = Custodians::idForEmployee($row['employee_id']);
                        } catch (\Throwable $e) {
                            $custodianId = null;
                        }

                        if ($custodianId) {
                            $cust = Custodians::find((int) $custodianId);
                            if ($cust && ! empty($cust->custodian_department_id)) {
                                $deptId = (int) $cust->custodian_department_id;
                                $autoLinked++;
                            }
                        }
                    }

                    $payload['reporter_department_id'] = $deptId;
                }

                return $payload;
            })
            ->values();

        DB::transaction(function () use ($payloads) {
            foreach ($payloads->chunk(200) as $chunk) {
                DB::table('reporters_table')->insert($chunk->values()->all());
            }
        });

        $errors = collect($plan['rows'])
            ->whereNotNull('error')
            ->map(fn ($row) => 'Row '.$row['line'].': '.$row['error'])
            ->values()
            ->all();

        return back()->with('import_result', [
            'created' => $payloads->count(),
            'skipped' => $plan['skipped'],
            'errors' => array_slice($errors, 0, 20),
            'unknown_departments' => $plan['unknown_departments'],
            'auto_linked' => $autoLinked,
        ]);
    }

    /**
     * Admin report listing reporter ↔ custodian conflicts by employee ID.
     */
    public function reporterCustodianConflicts()
    {
        if (! Schema::hasTable('reporters_table') || ! Schema::hasTable('custodians_table')) {
            $conflicts = collect();
        } else {
            $conflicts = DB::table('reporters_table as r')
                ->join('custodians_table as c', function ($join) {
                    $join->on('r.reporter_employee_id', '=', 'c.custodian_employee_id');
                })
                ->select(
                    'r.reporter_employee_id as employee_id',
                    'r.reporter_full_name as reporter_name',
                    'c.custodian_full_name as custodian_name',
                    'r.reporter_email_address as reporter_email',
                    'c.custodian_email_address as custodian_email',
                    'r.reporter_contact_number as reporter_contact',
                    'c.custodian_contact_number as custodian_contact'
                )
                ->where(function ($q) {
                    $q->whereRaw('COALESCE(NULLIF(TRIM(r.reporter_full_name), \'\'), \'__NULL__\') != COALESCE(NULLIF(TRIM(c.custodian_full_name), \'\'), \'__NULL__\')')
                      ->orWhereRaw('COALESCE(NULLIF(TRIM(r.reporter_email_address), \'\'), \'__NULL__\') != COALESCE(NULLIF(TRIM(c.custodian_email_address), \'\'), \'__NULL__\')')
                      ->orWhereRaw('COALESCE(NULLIF(TRIM(r.reporter_contact_number), \'\'), \'__NULL__\') != COALESCE(NULLIF(TRIM(c.custodian_contact_number), \'\'), \'__NULL__\')');
                })
                ->orderBy('r.reporter_employee_id')
                ->get();
        }

        return view('admin.reporters.conflicts', ['conflicts' => $conflicts]);
    }
}
