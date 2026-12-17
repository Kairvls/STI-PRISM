<?php

namespace App\Http\Controllers;

use App\Services\MaintenanceReportService;
use App\Support\AdminAttentionSummary;
use App\Support\AdminPipeline;
use App\Support\AdminPortal;
use App\Support\BuildingLayout3D;
use App\Support\DocumentLineage;
use App\Support\RoomStatusPalette;
use App\Support\EquipmentConditionHistory;
use App\Support\EquipmentNextMaintenance;
use App\Support\EquipmentTimeline;
use App\Support\EquipmentViewReturn;
use App\Support\ProcurementPaymentPath;
use App\Support\PropertyAssignments;
use App\Support\RisWorkflow;
use App\Support\RoomCategories;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

/**
 * True-admin monitoring + override actions (equipment, schedules, reports, procurement).
 */
class AdminOperationsController extends Controller
{
    private const DEFAULT_USEFUL_LIFE_YEARS = 5;

    private const DOC_TYPES = ['ris', 'atp', 'rfc', 'dv', 'rr', 'liq'];

    public function __construct(
        private readonly MaintenanceReportService $reportService
    ) {}

    public function overview(): View
    {
        $stats = [
            'equipment_total' => 0,
            'needs_maintenance' => 0,
            'for_replacement' => 0,
            'open_reports' => 0,
            'overdue_schedules' => 0,
            'lifecycle_alerts' => 0,
            'open_ris' => 0,
            'overdue_borrows' => 0,
            'transfers_30d' => 0,
            'disposals_total' => 0,
            'urgent_reports' => 0,
            'awaiting_admin_ris' => 0,
            'awaiting_cosign' => 0,
        ];

        try {
            if (Schema::hasTable('equipment_table')) {
                $stats['equipment_total'] = DB::table('equipment_table')->count();
                $stats['needs_maintenance'] = DB::table('equipment_table')
                    ->where(function ($q) {
                        $q->where('equipment_condition_status', 'Under Maintenance')
                            ->orWhere('equipment_inventory_status', 'Under Maintenance');
                    })
                    ->count();
                $stats['for_replacement'] = DB::table('equipment_table')
                    ->where('equipment_inventory_status', 'For Replacement')
                    ->count();
            }
        } catch (\Throwable $e) {
            // ignore
        }

        try {
            if (Schema::hasTable('reports_table')) {
                $stats['open_reports'] = DB::table('reports_table')
                    ->whereIn('report_current_status', ['Pending', 'Processing'])
                    ->where(function ($q) {
                        if (Schema::hasColumn('reports_table', 'report_is_archived')) {
                            $q->where('report_is_archived', 0)->orWhereNull('report_is_archived');
                        }
                    })
                    ->count();
                $stats['urgent_reports'] = DB::table('reports_table')
                    ->where('report_urgency_level', 'Urgent')
                    ->whereIn('report_current_status', ['Pending', 'Processing', 'For Replacement'])
                    ->where(function ($q) {
                        if (Schema::hasColumn('reports_table', 'report_is_archived')) {
                            $q->where('report_is_archived', 0)->orWhereNull('report_is_archived');
                        }
                    })
                    ->count();
            }
        } catch (\Throwable $e) {
            // ignore
        }

        try {
            if (Schema::hasTable('maintenance_schedules_table')) {
                $stats['overdue_schedules'] = DB::table('maintenance_schedules_table')
                    ->where(function ($q) {
                        $q->where('maintenance_schedule_status', 'Overdue')
                            ->orWhere(function ($q2) {
                                $q2->where('maintenance_schedule_status', 'Active')
                                    ->whereDate('maintenance_schedule_next_date', '<', now()->toDateString());
                            });
                    })
                    ->count();
            }
        } catch (\Throwable $e) {
            // ignore
        }

        try {
            $stats['lifecycle_alerts'] = $this->lifecycleAlertsQuery()->count();
        } catch (\Throwable $e) {
            // ignore
        }

        try {
            if (Schema::hasTable('requisition_issue_slip_table')) {
                $stats['open_ris'] = DB::table('requisition_issue_slip_table')
                    ->whereNotIn('ris_status', ['Completed', 'Rejected', 'Cancelled', 'Archived'])
                    ->count();
            }
        } catch (\Throwable $e) {
            // ignore
        }

        try {
            if (Schema::hasTable('borrowing_records_table')) {
                DB::table('borrowing_records_table')
                    ->where('borrowing_status', 'Borrowed')
                    ->whereNotNull('borrowing_expected_return_date')
                    ->where('borrowing_expected_return_date', '<', now())
                    ->update(['borrowing_status' => 'Overdue']);

                $stats['overdue_borrows'] = DB::table('borrowing_records_table')
                    ->where('borrowing_status', 'Overdue')
                    ->count();
            }
        } catch (\Throwable $e) {
            // ignore
        }

        try {
            if (Schema::hasTable('equipment_transfer_history_table')) {
                $stats['transfers_30d'] = DB::table('equipment_transfer_history_table')
                    ->where('created_at', '>=', now()->subDays(30))
                    ->count();
            }
        } catch (\Throwable $e) {
            // ignore
        }

        try {
            if (Schema::hasTable('disposal_records_table')) {
                $stats['disposals_total'] = DB::table('disposal_records_table')->count();
            }
        } catch (\Throwable $e) {
            // ignore
        }

        $attention = AdminAttentionSummary::counts();
        $stats['awaiting_admin_ris'] = $attention['pendingRis'] ?? 0;
        $stats['awaiting_cosign'] = $attention['awaitingCosign'] ?? 0;
        $stats['open_ris_amount'] = 0.0;
        $stats['pending_admin_ris_amount'] = 0.0;

        $itemsJoin = DB::raw('(SELECT ris_id, SUM(COALESCE(ris_total_amount, 0)) as ris_calculated_total FROM requisition_issue_slip_items_table GROUP BY ris_id) as ris_items_sum');

        try {
            if (Schema::hasTable('requisition_issue_slip_table')) {
                $stats['open_ris_amount'] = (float) DB::table('requisition_issue_slip_table')
                    ->leftJoin($itemsJoin, 'requisition_issue_slip_table.ris_id', '=', 'ris_items_sum.ris_id')
                    ->whereNotIn('ris_status', ['Completed', 'Rejected', 'Cancelled', 'Archived'])
                    ->sum('ris_items_sum.ris_calculated_total');

                $stats['pending_admin_ris_amount'] = (float) DB::table('requisition_issue_slip_table')
                    ->leftJoin($itemsJoin, 'requisition_issue_slip_table.ris_id', '=', 'ris_items_sum.ris_id')
                    ->whereNotNull('ris_requested_by_date')
                    ->whereIn('ris_status', ['Submitted', 'Under Review', 'Resubmitted', 'Pending'])
                    ->sum('ris_items_sum.ris_calculated_total');
            }
        } catch (\Throwable $e) {
            $stats['open_ris_amount'] = 0.0;
            $stats['pending_admin_ris_amount'] = 0.0;
        }

        $exceptions = [
            [
                'label' => 'Pending Administrator Review — RIS accept',
                'count' => $stats['awaiting_admin_ris'],
                'url' => url('/admin/procurement-review?filter=pending'),
                'tone' => 'sky',
            ],
            [
                'label' => 'Pending Administrator Review — cosign / decision',
                'count' => $stats['awaiting_cosign'],
                'url' => url('/admin/canvass-review'),
                'tone' => 'indigo',
            ],
            [
                'label' => 'Overdue maintenance schedules',
                'count' => $stats['overdue_schedules'],
                'url' => route('admin.operations.schedules', ['filter' => 'overdue']),
                'tone' => 'amber',
            ],
            [
                'label' => 'Overdue equipment borrows',
                'count' => $stats['overdue_borrows'],
                'url' => route('admin.borrowing.index', ['status' => 'Overdue']),
                'tone' => 'rose',
            ],
            [
                'label' => 'Urgent open reports',
                'count' => $stats['urgent_reports'],
                'url' => route('admin.operations.reports', ['filter' => 'urgent']),
                'tone' => 'violet',
            ],
            [
                'label' => 'Lifecycle replacement horizon',
                'count' => $stats['lifecycle_alerts'],
                'url' => route('admin.operations.equipment', ['filter' => 'lifecycle']),
                'tone' => 'amber',
            ],
        ];

        $overdueSchedulesPreview = collect();
        try {
            if (Schema::hasTable('maintenance_schedules_table')) {
                $overdueSchedulesPreview = DB::table('maintenance_schedules_table')
                    ->leftJoin(
                        'equipment_table',
                        'equipment_table.equipment_id',
                        '=',
                        'maintenance_schedules_table.maintenance_schedule_equipment_id'
                    )
                    ->leftJoin('rooms_table', 'rooms_table.room_id', '=', 'equipment_table.equipment_room_id')
                    ->where(function ($q) {
                        $q->where('maintenance_schedule_status', 'Overdue')
                            ->orWhere(function ($q2) {
                                $q2->where('maintenance_schedule_status', 'Active')
                                    ->whereDate('maintenance_schedule_next_date', '<', now()->toDateString());
                            });
                    })
                    ->whereNotNull('maintenance_schedule_next_date')
                    ->select(
                        'maintenance_schedules_table.maintenance_schedule_id',
                        'maintenance_schedules_table.maintenance_schedule_title',
                        'maintenance_schedules_table.maintenance_schedule_next_date',
                        'equipment_table.equipment_name',
                        'rooms_table.room_name'
                    )
                    ->orderBy('maintenance_schedule_next_date')
                    ->limit(3)
                    ->get();
            }
        } catch (\Throwable $e) {
            $overdueSchedulesPreview = collect();
        }

        $overdueBorrowsPreview = collect();
        try {
            if (Schema::hasTable('borrowing_records_table')) {
                $overdueBorrowsPreview = DB::table('borrowing_records_table')
                    ->leftJoin(
                        'equipment_table',
                        'equipment_table.equipment_id',
                        '=',
                        'borrowing_records_table.borrowing_equipment_id'
                    )
                    ->where('borrowing_records_table.borrowing_status', 'Overdue')
                    ->select(
                        'borrowing_records_table.borrowing_record_id',
                        'borrowing_records_table.borrowing_borrower_name',
                        'borrowing_records_table.borrowing_expected_return_date',
                        'equipment_table.equipment_name'
                    )
                    ->orderBy('borrowing_records_table.borrowing_expected_return_date')
                    ->limit(3)
                    ->get();
            }
        } catch (\Throwable $e) {
            $overdueBorrowsPreview = collect();
        }

        $urgentReportsPreview = collect();
        try {
            if (Schema::hasTable('reports_table')) {
                $urgentReportsPreview = DB::table('reports_table')
                    ->leftJoin('equipment_table', 'equipment_table.equipment_id', '=', 'reports_table.report_equipment_id')
                    ->leftJoin('rooms_table', 'rooms_table.room_id', '=', 'reports_table.report_room_id')
                    ->where('reports_table.report_urgency_level', 'Urgent')
                    ->whereIn('reports_table.report_current_status', ['Pending', 'Processing', 'For Replacement'])
                    ->where(function ($q) {
                        if (Schema::hasColumn('reports_table', 'report_is_archived')) {
                            $q->where('reports_table.report_is_archived', 0)
                                ->orWhereNull('reports_table.report_is_archived');
                        }
                    })
                    ->select(
                        'reports_table.report_id',
                        'reports_table.report_current_status',
                        'reports_table.report_suggested_issue',
                        'reports_table.report_unlisted_equipment_name',
                        'reports_table.report_submitted_at',
                        'equipment_table.equipment_name',
                        'rooms_table.room_name'
                    )
                    ->orderByDesc('reports_table.report_submitted_at')
                    ->limit(3)
                    ->get();
            }
        } catch (\Throwable $e) {
            $urgentReportsPreview = collect();
        }

        $lifecyclePreview = collect();
        try {
            $lifecyclePreview = $this->lifecycleAlertsQuery()
                ->orderBy('years_remaining')
                ->limit(3)
                ->get();
        } catch (\Throwable $e) {
            $lifecyclePreview = collect();
        }

        $latestProcurement = collect();
        try {
            if (Schema::hasTable('requisition_issue_slip_table')) {
                $query = DB::table('requisition_issue_slip_table as ris')
                    ->leftJoin(
                        DB::raw('(SELECT ris_id, SUM(COALESCE(ris_total_amount, 0)) as ris_calculated_total FROM requisition_issue_slip_items_table GROUP BY ris_id) as ris_items_sum'),
                        'ris.ris_id',
                        '=',
                        'ris_items_sum.ris_id'
                    )
                    ->select(
                        'ris.ris_id',
                        'ris.ris_form_number',
                        'ris.ris_status',
                        'ris.ris_purpose_description',
                        'ris.ris_created_at',
                        'ris.ris_requested_by_date',
                        'ris_items_sum.ris_calculated_total'
                    );

                if (Schema::hasTable('procurement_requests_table')) {
                    $query->leftJoin(
                        'procurement_requests_table',
                        'ris.ris_procurement_request_id',
                        '=',
                        'procurement_requests_table.procurement_request_id'
                    )->leftJoin(
                        'users_table as creators',
                        'creators.user_id',
                        '=',
                        'procurement_requests_table.procurement_request_created_by'
                    )->addSelect('creators.user_full_name as created_by_name');
                }

                $latestProcurement = $query
                    ->orderByDesc('ris.ris_id')
                    ->limit(3)
                    ->get()
                    ->map(function ($row) {
                        $row->pipeline = $this->buildAdminPipeline((int) $row->ris_id);

                        return $row;
                    });
            }
        } catch (\Throwable $e) {
            $latestProcurement = collect();
        }

        return view('admin.operations.overview', [
            'stats' => $stats,
            'exceptions' => $exceptions,
            'overdueSchedulesPreview' => $overdueSchedulesPreview,
            'overdueBorrowsPreview' => $overdueBorrowsPreview,
            'urgentReportsPreview' => $urgentReportsPreview,
            'lifecyclePreview' => $lifecyclePreview,
            'latestProcurement' => $latestProcurement,
        ]);
    }

    public function equipment(Request $request): View
    {
        $filter = (string) $request->query('filter', 'all');
        $q = trim((string) $request->query('q', ''));
        $rows = $this->emptyPager($request);
        $lifecycleAlerts = collect();

        if (Schema::hasTable('equipment_table')) {
            $query = DB::table('equipment_table')
                ->leftJoin('rooms_table', 'rooms_table.room_id', '=', 'equipment_table.equipment_room_id')
                ->leftJoin('equipment_categories_table', 'equipment_categories_table.equipment_category_id', '=', 'equipment_table.equipment_category_id')
                ->select(
                    'equipment_table.*',
                    'rooms_table.room_name',
                    'rooms_table.room_type',
                    'equipment_categories_table.equipment_category_name'
                );

            EquipmentNextMaintenance::apply($query);

            if ($filter === 'stock') {
                $query->where('equipment_table.equipment_inventory_status', '!=', 'Disposed')
                    ->where('rooms_table.room_type', RoomCategories::STORAGE_TYPE);
            } elseif ($filter === 'deployed') {
                $query->whereNotNull('equipment_table.equipment_room_id')
                    ->where('equipment_table.equipment_inventory_status', '!=', 'Disposed')
                    ->where(function ($builder) {
                        $builder->whereNull('rooms_table.room_type')
                            ->orWhere('rooms_table.room_type', '!=', RoomCategories::STORAGE_TYPE);
                    });
            } elseif ($filter === 'disposed') {
                $query->where('equipment_table.equipment_inventory_status', 'Disposed');
            } elseif ($filter === 'maintenance') {
                $query->where(function ($builder) {
                    $builder->where('equipment_condition_status', 'Under Maintenance')
                        ->orWhere('equipment_inventory_status', 'Under Maintenance');
                });
            } elseif ($filter === 'replacement') {
                $query->where('equipment_inventory_status', 'For Replacement');
            } elseif ($filter === 'damaged') {
                $query->where('equipment_condition_status', 'Damaged');
            } elseif ($filter === 'lifecycle') {
                $ids = $this->lifecycleAlertsQuery()->pluck('equipment_id');
                $query->whereIn('equipment_table.equipment_id', $ids->isEmpty() ? [0] : $ids->all());
            }

            if ($q !== '') {
                $needle = '%'.$q.'%';
                $query->where(function ($builder) use ($needle) {
                    $builder->where('equipment_table.equipment_name', 'like', $needle)
                        ->orWhere('equipment_table.equipment_asset_tag', 'like', $needle)
                        ->orWhere('equipment_table.equipment_serial_number', 'like', $needle)
                        ->orWhere('equipment_table.equipment_placement_zone', 'like', $needle)
                        ->orWhere('rooms_table.room_name', 'like', $needle);
                });
            }

            $rows = $query->orderBy('equipment_table.equipment_name')->paginate(8)->withQueryString();

            $lifecycleAlerts = $this->lifecycleAlertsQuery()
                ->orderBy('years_remaining')
                ->limit(12)
                ->get();
        }

        return view('admin.operations.equipment', [
            'rows' => $rows,
            'filter' => $filter,
            'q' => $q,
            'lifecycleAlerts' => $lifecycleAlerts,
            'usefulLifeYears' => self::DEFAULT_USEFUL_LIFE_YEARS,
        ]);
    }

    public function showEquipment(int $id): View|RedirectResponse
    {
        if (! Schema::hasTable('equipment_table')) {
            return redirect()
                ->to(AdminPortal::route('operations.equipment'))
                ->with('error', 'Equipment not found.');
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
            ->select(
                'equipment_table.*',
                'equipment_categories_table.equipment_category_name',
                'rooms_table.room_name'
            )
            ->where('equipment_table.equipment_id', $id)
            ->first();

        if (! $equipment) {
            return redirect()
                ->to(AdminPortal::route('operations.equipment'))
                ->with('error', 'Equipment not found.');
        }

        $lifecycle = EquipmentTimeline::forEquipment($id);

        $repairCostTotal = 0.0;
        if (Schema::hasTable('equipment_maintenance_history_table')
            && Schema::hasColumn('equipment_maintenance_history_table', 'equipment_maintenance_repair_cost')) {
            $repairCostTotal = (float) DB::table('equipment_maintenance_history_table')
                ->where('equipment_maintenance_equipment_id', $id)
                ->sum('equipment_maintenance_repair_cost');
        }

        $latestBorrowIncident = null;
        if (Schema::hasTable('borrowing_records_table')) {
            $latestBorrowIncident = DB::table('borrowing_records_table')
                ->where('borrowing_equipment_id', $id)
                ->whereIn('borrowing_return_condition', ['Damaged', 'Missing'])
                ->orderByDesc('borrowing_actual_return_date')
                ->orderByDesc('borrowing_record_id')
                ->first();
        }

        return view('admin.operations.equipment-show', [
            'equipment' => $equipment,
            'usefulLifeYears' => self::DEFAULT_USEFUL_LIFE_YEARS,
            'lifecycleProfile' => $lifecycle['equipment'] ?? null,
            'lifecycleEvents' => collect($lifecycle['events'] ?? []),
            'lifecycleCounts' => $lifecycle['counts'] ?? [],
            'reportSummary' => $lifecycle['report_summary'] ?? null,
            'conditionHistory' => EquipmentConditionHistory::forEquipment($id, 20),
            'repairCostTotal' => $repairCostTotal,
            'propertyAssignment' => PropertyAssignments::current($id),
            'assignmentHistory' => PropertyAssignments::history($id),
            'equipmentBack' => EquipmentViewReturn::resolveForMonitor(request()),
            'latestBorrowIncident' => $latestBorrowIncident,
        ]);
    }

    public function markEquipmentFound(int $id): RedirectResponse
    {
        $eq = DB::table('equipment_table')->where('equipment_id', $id)->first();
        if (! $eq) {
            return back()->with('error', 'Equipment not found.');
        }
        if (($eq->equipment_inventory_status ?? '') !== \App\Support\EquipmentInventoryStatuses::MISSING) {
            return back()->with('error', 'Only Missing equipment can be marked as found.');
        }

        DB::table('equipment_table')
            ->where('equipment_id', $id)
            ->update([
                'equipment_inventory_status' => \App\Support\EquipmentInventoryStatuses::ACTIVE,
                'equipment_condition_status' => 'Good',
            ]);

        EquipmentConditionHistory::record(
            $id,
            $eq->equipment_condition_status ?? 'Missing',
            'Good',
            'manual_restore',
            'Marked found and restored to Available by '.(auth()->user()?->user_full_name ?? 'Admin')
        );

        return back()->with('success', ($eq->equipment_name ?? 'Equipment').' marked as found and restored to Available.');
    }

    public function requestEquipmentReplacement(Request $request, int $id): RedirectResponse
    {
        $eq = DB::table('equipment_table')->where('equipment_id', $id)->first();
        if (! $eq) {
            return back()->with('error', 'Equipment not found.');
        }

        $status = (string) ($eq->equipment_inventory_status ?? '');
        if (! in_array($status, [
            \App\Support\EquipmentInventoryStatuses::MISSING,
            \App\Support\EquipmentInventoryStatuses::UNDER_MAINTENANCE,
        ], true)) {
            return back()->with('error', 'Only Missing or Under Maintenance equipment can be sent for replacement here.');
        }

        $notes = trim((string) $request->input('notes', ''));
        $incident = Schema::hasTable('borrowing_records_table')
            ? DB::table('borrowing_records_table')
                ->where('borrowing_equipment_id', $id)
                ->whereIn('borrowing_return_condition', ['Damaged', 'Missing'])
                ->orderByDesc('borrowing_actual_return_date')
                ->orderByDesc('borrowing_record_id')
                ->first()
            : null;

        $incidentContext = '';
        if ($incident) {
            $slip = trim((string) ($incident->borrowing_transaction_no ?? ('BRW-'.$incident->borrowing_record_id)));
            $feeSt = (string) ($incident->borrowing_fee_status ?? 'Unpaid');
            $feeOr = trim((string) ($incident->borrowing_fee_or_number ?? ''));
            $incidentContext = 'Borrow slip '.$slip.' ('.($incident->borrowing_return_condition ?? $status).' · Borrower: '.($incident->borrowing_borrower_name ?? 'Unknown').' · Fine: '.$feeSt.($feeOr !== '' ? ' OR# '.$feeOr : '').').';
        }

        $fullNotes = trim(implode(' ', array_filter([
            $status === \App\Support\EquipmentInventoryStatuses::MISSING ? 'Replacement requested for missing borrowed equipment.' : 'Replacement requested for damaged borrowed equipment.',
            $incidentContext,
            $notes,
        ])));

        DB::transaction(function () use ($eq, $id, $status, $fullNotes) {
            $existingOpenReport = DB::table('reports_table')
                ->where('report_equipment_id', $id)
                ->whereIn('report_current_status', \App\Support\ReportGrouping::openStatuses())
                ->orderByDesc('report_id')
                ->first();

            if ($existingOpenReport) {
                $reportId = (int) $existingOpenReport->report_id;
                DB::table('reports_table')
                    ->where('report_id', $reportId)
                    ->update(collect([
                        'report_current_status' => 'For Replacement',
                        'report_replacement_notes' => $fullNotes,
                        'report_updated_at' => now(),
                    ])->filter(fn ($v, $k) => Schema::hasColumn('reports_table', (string) $k))->all());
                if (\App\Support\ReportItems::tableExists()) {
                    DB::table('report_items_table')
                        ->where('report_id', $reportId)
                        ->whereIn('report_item_status', \App\Support\ReportGrouping::openStatuses())
                        ->update([
                            'report_item_status' => 'For Replacement',
                            'report_item_replacement_notes' => $fullNotes,
                            'report_item_updated_at' => now(),
                        ]);
                }
            } else {
                $reportPayload = [
                    'report_equipment_id' => $id,
                    'report_room_id' => $eq->equipment_room_id ?? null,
                    'report_suggested_issue' => $status === \App\Support\EquipmentInventoryStatuses::MISSING ? 'Missing borrowed equipment' : 'Damaged borrowed equipment',
                    'report_problem_description' => $fullNotes,
                    'report_replacement_notes' => $fullNotes,
                    'report_urgency_level' => 'Urgent',
                    'report_current_status' => 'For Replacement',
                    'report_submitted_at' => now(),
                ];
                if (Schema::hasColumn('reports_table', 'report_reporter_employee_id')) {
                    $reportPayload['report_reporter_employee_id'] = (string) (auth()->user()?->user_employee_id ?? 'ADMIN');
                }
                $reportPayload = collect($reportPayload)
                    ->filter(fn ($v, $k) => Schema::hasColumn('reports_table', (string) $k))
                    ->all();
                $reportId = (int) DB::table('reports_table')->insertGetId($reportPayload);
            }

            $prPayload = [
                'procurement_request_report_id' => $reportId,
                'procurement_request_status' => 'Pending',
                'procurement_request_created_by' => auth()->id(),
                'procurement_request_created_at' => now(),
                'procurement_request_is_archived' => 0,
            ];
            $prPayload = collect($prPayload)
                ->filter(fn ($v, $k) => Schema::hasColumn('procurement_requests_table', (string) $k))
                ->all();
            $prId = (int) DB::table('procurement_requests_table')->insertGetId($prPayload);

            DB::table('equipment_table')
                ->where('equipment_id', $id)
                ->update([
                    'equipment_inventory_status' => \App\Support\EquipmentInventoryStatuses::FOR_REPLACEMENT,
                ]);

            \App\Support\WorkflowNotifier::toRole(
                \App\Support\WorkflowNotifier::ROLE_PURCHASER,
                'New Replacement Request',
                ($eq->equipment_name ?? 'Equipment').' was sent to Replacement Requests. '.$fullNotes,
                'replacement_request',
                'PROCUREMENT_REQUEST',
                $prId,
                '/purchaser/procurement/replacement-requests'
            );
        });

        return back()->with('success', ($eq->equipment_name ?? 'Equipment').' sent to Purchaser Replacement Requests.');
    }

    public function writeOffEquipment(Request $request, int $id): RedirectResponse
    {
        $eq = DB::table('equipment_table')->where('equipment_id', $id)->first();
        if (! $eq) {
            return back()->with('error', 'Equipment not found.');
        }

        $status = (string) ($eq->equipment_inventory_status ?? '');
        if (! in_array($status, [
            \App\Support\EquipmentInventoryStatuses::MISSING,
            \App\Support\EquipmentInventoryStatuses::UNDER_MAINTENANCE,
        ], true)) {
            return back()->with('error', 'Only Missing or Under Maintenance equipment can be written off here.');
        }

        $reason = trim((string) $request->input('reason', ''));
        $note = $reason !== ''
            ? $reason
            : ($status === \App\Support\EquipmentInventoryStatuses::MISSING
                ? 'Written off (Missing — no replacement requested).'
                : 'Written off (Damaged — no replacement requested).');

        DB::table('equipment_table')
            ->where('equipment_id', $id)
            ->update([
                'equipment_inventory_status' => \App\Support\EquipmentInventoryStatuses::DISPOSED,
                'equipment_condition_status' => 'Disposed',
            ]);

        if (Schema::hasTable('reports_table')) {
            DB::table('reports_table')
                ->where('report_equipment_id', $id)
                ->whereIn('report_current_status', \App\Support\ReportGrouping::openStatuses())
                ->update([
                    'report_current_status' => \App\Support\ReportStatuses::CLOSED_CANCELLED,
                    'report_rejection_notes' => $note,
                    'report_updated_at' => now(),
                ]);
        }

        EquipmentConditionHistory::record(
            $id,
            $eq->equipment_condition_status ?? $status,
            'Disposed',
            'write_off',
            $note
        );

        return back()->with('success', ($eq->equipment_name ?? 'Equipment').' written off as Disposed (no replacement request created).');
    }

    public function buildingLayout(): View
    {
        $floors = BuildingLayout3D::floors();
        $roomsByFloor = BuildingLayout3D::rooms()->groupBy('floor_id');

        return view('admin.operations.building-layout', compact('floors', 'roomsByFloor'));
    }

    public function buildingLayoutStatus(Request $request): JsonResponse
    {
        $period = [
            'preset' => (string) $request->query('preset', 'today'),
            'from' => (string) $request->query('from', ''),
            'to' => (string) $request->query('to', ''),
        ];

        [$from, $to, $preset] = BuildingLayout3D::resolvePeriod($period);

        return response()->json([
            'rooms' => BuildingLayout3D::statusSnapshot([
                'preset' => $preset,
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ]),
            'period' => [
                'preset' => $preset,
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ],
            'palette' => RoomStatusPalette::colors(),
        ]);
    }

    public function buildingLayoutRoomDetail(Request $request, int $room): JsonResponse
    {
        $period = [
            'preset' => (string) $request->query('preset', 'today'),
            'from' => (string) $request->query('from', ''),
            'to' => (string) $request->query('to', ''),
        ];

        [$from, $to, $preset] = BuildingLayout3D::resolvePeriod($period);

        return response()->json(BuildingLayout3D::roomDetail($room, [
            'preset' => $preset,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
        ]));
    }

    public function schedules(Request $request): View
    {
        $overdueOnly = \App\Support\AdminPortal::isSchoolAdmin();
        $filter = $overdueOnly ? 'overdue' : (string) $request->query('filter', 'all');
        $q = trim((string) $request->query('q', ''));
        $recordId = max(0, (int) $request->query('record', 0));
        $rows = $this->emptyPager($request);

        if (Schema::hasTable('maintenance_schedules_table')) {
            $query = DB::table('maintenance_schedules_table')
                ->leftJoin(
                    'equipment_table',
                    'equipment_table.equipment_id',
                    '=',
                    'maintenance_schedules_table.maintenance_schedule_equipment_id'
                )
                ->leftJoin('rooms_table', 'rooms_table.room_id', '=', 'equipment_table.equipment_room_id')
                ->select(
                    'maintenance_schedules_table.*',
                    'equipment_table.equipment_name',
                    'equipment_table.equipment_qr_code',
                    'equipment_table.equipment_placement_zone',
                    'equipment_table.equipment_current_location',
                    'rooms_table.room_name'
                );

            if ($recordId > 0) {
                $query->where('maintenance_schedules_table.maintenance_schedule_id', $recordId);
                if ($overdueOnly) {
                    $query->where(function ($builder) {
                        $builder->where('maintenance_schedule_status', 'Overdue')
                            ->orWhere(function ($q2) {
                                $q2->where('maintenance_schedule_status', 'Active')
                                    ->whereDate('maintenance_schedule_next_date', '<', now()->toDateString());
                            });
                    });
                }
            } elseif ($filter === 'overdue') {
                $query->where(function ($builder) {
                    $builder->where('maintenance_schedule_status', 'Overdue')
                        ->orWhere(function ($q2) {
                            $q2->where('maintenance_schedule_status', 'Active')
                                ->whereDate('maintenance_schedule_next_date', '<', now()->toDateString());
                        });
                });
            } elseif ($filter === 'upcoming') {
                $query->where('maintenance_schedule_status', 'Active')
                    ->whereDate('maintenance_schedule_next_date', '>=', now()->toDateString())
                    ->whereDate('maintenance_schedule_next_date', '<=', now()->addDays(14)->toDateString());
            } elseif ($filter === 'active') {
                $query->where('maintenance_schedule_status', 'Active');
            } elseif ($filter === 'completed') {
                $query->where('maintenance_schedule_status', 'Completed');
            }

            if ($q !== '' && $recordId === 0) {
                $needle = '%'.$q.'%';
                $query->where(function ($builder) use ($needle) {
                    $builder->where('maintenance_schedules_table.maintenance_schedule_title', 'like', $needle)
                        ->orWhere('equipment_table.equipment_name', 'like', $needle)
                        ->orWhere('equipment_table.equipment_placement_zone', 'like', $needle)
                        ->orWhere('rooms_table.room_name', 'like', $needle);
                });
            }

            $rows = $query
                ->orderByRaw("CASE WHEN maintenance_schedule_status = 'Overdue' THEN 0 WHEN maintenance_schedule_next_date < CURDATE() THEN 1 ELSE 2 END")
                ->orderBy('maintenance_schedule_next_date')
                ->paginate(8)
                ->withQueryString();
        }

        return view('admin.operations.schedules', compact('rows', 'filter', 'q', 'recordId', 'overdueOnly'));
    }

    public function reports(Request $request): View
    {
        $filter = (string) $request->query('filter', 'open');
        $q = trim((string) $request->query('q', ''));
        $rows = $this->emptyPager($request);

        if (Schema::hasTable('reports_table')) {
            $query = DB::table('reports_table')
                ->leftJoin('equipment_table', 'equipment_table.equipment_id', '=', 'reports_table.report_equipment_id')
                ->leftJoin('rooms_table', 'rooms_table.room_id', '=', 'reports_table.report_room_id')
                ->leftJoin('users_table as assignees', 'assignees.user_id', '=', 'reports_table.report_assigned_personnel_id')
                ->leftJoin('users_table as purchasers', 'purchasers.user_id', '=', 'reports_table.report_assigned_purchaser_id')
                ->leftJoin('reporters_table', 'reporters_table.reporter_employee_id', '=', 'reports_table.report_reporter_employee_id')
                ->select(
                    'reports_table.*',
                    'equipment_table.equipment_name',
                    'rooms_table.room_name',
                    'assignees.user_full_name as assignee_name',
                    'purchasers.user_full_name as purchaser_name',
                    'reporters_table.reporter_full_name as reporter_name'
                );

            if (Schema::hasColumn('reports_table', 'report_is_archived')) {
                $query->where(function ($builder) {
                    $builder->where('reports_table.report_is_archived', 0)
                        ->orWhereNull('reports_table.report_is_archived');
                });
            }

            if ($filter === 'open') {
                $query->whereIn('report_current_status', ['Pending', 'Processing']);
            } elseif ($filter === 'pending') {
                $query->where('report_current_status', 'Pending');
            } elseif ($filter === 'processing') {
                $query->where('report_current_status', 'Processing');
            } elseif ($filter === 'replacement') {
                $query->where('report_current_status', 'For Replacement');
            } elseif ($filter === 'resolved') {
                $query->where('report_current_status', 'Resolved');
            } elseif ($filter === 'rejected') {
                $query->where('report_current_status', 'Rejected');
            } elseif ($filter === 'urgent') {
                $query->where('report_urgency_level', 'Urgent');
            }

            if ($q !== '') {
                $needle = '%'.$q.'%';
                $query->where(function ($builder) use ($needle) {
                    $builder->where('equipment_table.equipment_name', 'like', $needle)
                        ->orWhere('reports_table.report_unlisted_equipment_name', 'like', $needle)
                        ->orWhere('reports_table.report_suggested_issue', 'like', $needle)
                        ->orWhere('rooms_table.room_name', 'like', $needle)
                        ->orWhere('assignees.user_full_name', 'like', $needle);
                });
            }

            $rows = $query->orderByDesc('reports_table.report_submitted_at')->paginate(8)->withQueryString();
        }

        return view('admin.operations.reports', compact('rows', 'filter', 'q'));
    }

    public function updateReport(Request $request, int $reportId): RedirectResponse
    {
        $status = (string) $request->input('status', '');
        $remarks = trim((string) $request->input('remarks', ''));
        $adminId = (int) Auth::id();

        $result = $this->reportService->updateStatus(
            $reportId,
            $adminId,
            [
                'status' => $status,
                'remarks' => $remarks,
            ],
            null,
            true
        );

        if (! ($result['success'] ?? false)) {
            return back()->with('error', $result['message'] ?? 'Unable to update report.');
        }

        $this->logAdminOverride(
            'equipment_report',
            $reportId,
            AdminPortal::label().' override: set status to '.$status,
            $remarks
        );

        return back()->with('success', ($result['message'] ?? 'Report updated.').' ('.AdminPortal::label().' override)');
    }

    public function procurement(Request $request): View
    {
        $filter = (string) $request->query('filter', 'all');
        $q = trim((string) $request->query('q', ''));
        $rows = $this->emptyPager($request);
        $stageCounts = [
            'ris' => 0,
            'atp' => 0,
            'rfc' => 0,
            'receiving' => 0,
            'liquidation' => 0,
        ];

        if (Schema::hasTable('requisition_issue_slip_table')) {
            try {
                $query = DB::table('requisition_issue_slip_table as ris')
                    ->leftJoin(
                        'procurement_requests_table',
                        'ris.ris_procurement_request_id',
                        '=',
                        'procurement_requests_table.procurement_request_id'
                    )
                    ->leftJoin(
                        'reports_table',
                        'procurement_requests_table.procurement_request_report_id',
                        '=',
                        'reports_table.report_id'
                    )
                    ->leftJoin(
                        'users_table as creators',
                        'creators.user_id',
                        '=',
                        'procurement_requests_table.procurement_request_created_by'
                    )
                    ->leftJoin(
                        DB::raw('(SELECT ris_id, SUM(COALESCE(ris_total_amount, 0)) as ris_calculated_total FROM requisition_issue_slip_items_table GROUP BY ris_id) as ris_items_sum'),
                        'ris.ris_id',
                        '=',
                        'ris_items_sum.ris_id'
                    )
                    ->select(
                        'ris.ris_id',
                        'ris.ris_form_number',
                        'ris.ris_status',
                        'ris.ris_purpose_description',
                        'ris.ris_created_at',
                        'ris.ris_requested_by_date',
                        'ris_items_sum.ris_calculated_total',
                        'creators.user_full_name as created_by_name',
                        'procurement_requests_table.procurement_request_id',
                        'reports_table.report_id',
                        'reports_table.report_suggested_issue'
                    );

                if (Schema::hasColumn('requisition_issue_slip_table', 'ris_request_no')) {
                    $query->addSelect('ris.ris_request_no');
                }

                if ($filter === 'awaiting_admin') {
                    $query->whereIn('ris.ris_status', ['Submitted', 'Under Review', 'Resubmitted', 'Pending']);
                } elseif ($filter === 'open') {
                    $query->whereNotIn('ris.ris_status', ['Completed', 'Rejected', 'Cancelled', 'Archived']);
                } elseif ($filter !== 'all' && in_array($filter, ['ris', 'atp', 'rfc', 'dv', 'rr', 'liq'], true)) {
                    // Stage filter applied after pipeline enrichment
                } elseif ($filter !== 'all' && Schema::hasColumn('requisition_issue_slip_table', 'ris_status')) {
                    $query->where('ris.ris_status', $filter);
                }

                if ($q !== '') {
                    $needle = '%'.$q.'%';
                    $query->where(function ($builder) use ($needle) {
                        $builder->where('ris.ris_form_number', 'like', $needle)
                            ->orWhere('ris.ris_purpose_description', 'like', $needle)
                            ->orWhere('ris.ris_status', 'like', $needle)
                            ->orWhere('creators.user_full_name', 'like', $needle);
                        if (Schema::hasColumn('requisition_issue_slip_table', 'ris_request_no')) {
                            $builder->orWhere('ris.ris_request_no', 'like', $needle);
                        }
                    });
                }

                if (in_array($filter, ['atp', 'rfc', 'dv', 'rr', 'liq'], true)) {
                    // Load a larger set then filter by current stage (pipeline is per-row)
                    $candidates = $query->orderByDesc('ris.ris_id')->limit(200)->get();
                    $matched = $candidates->filter(function ($row) use ($filter) {
                        $pipeline = $this->buildAdminPipeline((int) $row->ris_id);

                        return ($pipeline['current_stage'] ?? '') === $filter;
                    })->values();

                    $page = max(1, (int) $request->query('page', 1));
                    $perPage = 15;
                    $slice = $matched->slice(($page - 1) * $perPage, $perPage)->values();
                    foreach ($slice as $row) {
                        $row->pipeline = $this->buildAdminPipeline((int) $row->ris_id);
                    }
                    $rows = new LengthAwarePaginator($slice, $matched->count(), $perPage, $page, [
                        'path' => $request->url(),
                        'query' => $request->query(),
                    ]);
                } else {
                    $rows = $query->orderByDesc('ris.ris_id')->paginate(8)->withQueryString();
                    $rows->getCollection()->transform(function ($row) {
                        $row->pipeline = $this->buildAdminPipeline((int) $row->ris_id);

                        return $row;
                    });
                }

                $stageCounts['ris'] = DB::table('requisition_issue_slip_table')->count();
            } catch (\Throwable $e) {
                $rows = $this->emptyPager($request);
            }
        }

        foreach ([
            'atp' => 'authority_to_purchase_table',
            'rfc' => 'request_check_table',
            'receiving' => 'receiving_reports_table',
            'liquidation' => 'liquidation_reports_table',
        ] as $key => $table) {
            try {
                if (Schema::hasTable($table)) {
                    $stageCounts[$key] = DB::table($table)->count();
                }
            } catch (\Throwable $e) {
                // ignore
            }
        }

        $filterCounts = $this->procurementFilterCounts();

        return view('admin.operations.procurement', [
            'rows' => $rows,
            'filter' => $filter,
            'q' => $q,
            'stageCounts' => $stageCounts,
            'filterCounts' => $filterCounts,
        ]);
    }

    /**
     * Counts for the Procurement Monitor filter dropdown (global, not search-scoped).
     *
     * @return array<string, int>
     */
    private function procurementFilterCounts(): array
    {
        $counts = [
            'all' => 0,
            'open' => 0,
            'awaiting_admin' => 0,
            'atp' => 0,
            'rfc' => 0,
            'dv' => 0,
            'rr' => 0,
            'liq' => 0,
        ];

        if (! Schema::hasTable('requisition_issue_slip_table')) {
            return $counts;
        }

        try {
            $counts['all'] = (int) DB::table('requisition_issue_slip_table')->count();

            if (Schema::hasColumn('requisition_issue_slip_table', 'ris_status')) {
                $counts['open'] = (int) DB::table('requisition_issue_slip_table')
                    ->whereNotIn('ris_status', ['Completed', 'Rejected', 'Cancelled', 'Archived'])
                    ->count();

                $counts['awaiting_admin'] = (int) DB::table('requisition_issue_slip_table')
                    ->whereIn('ris_status', ['Submitted', 'Under Review', 'Resubmitted', 'Pending'])
                    ->count();
            } else {
                $counts['open'] = $counts['all'];
            }

            $risIds = DB::table('requisition_issue_slip_table')
                ->orderByDesc('ris_id')
                ->limit(500)
                ->pluck('ris_id');

            foreach ($risIds as $risId) {
                $stage = $this->buildAdminPipeline((int) $risId)['current_stage'] ?? 'ris';
                if (isset($counts[$stage]) && in_array($stage, ['atp', 'rfc', 'dv', 'rr', 'liq'], true)) {
                    $counts[$stage]++;
                }
            }
        } catch (\Throwable $e) {
            // keep zeros
        }

        return $counts;
    }

    public function procurementPipeline(int $risId): JsonResponse
    {
        abort_unless(Schema::hasTable('requisition_issue_slip_table'), 404);
        $ris = DB::table('requisition_issue_slip_table')->where('ris_id', $risId)->first();
        abort_if(! $ris, 404);

        return response()->json($this->buildAdminPipeline($risId, true));
    }

    public function viewDocument(string $type, int $id)
    {
        $type = strtolower($type);
        abort_unless(in_array($type, self::DOC_TYPES, true), 404);

        $payload = $this->loadDocumentViewPayload($type, $id);
        $payload['type'] = $type;
        $row = $payload['ris'] ?? $payload['atp'] ?? $payload['rfc'] ?? $payload['dv'] ?? $payload['rr'] ?? $payload['liq'] ?? null;
        $stamp = is_object($row)
            ? (string) ($row->updated_at ?? $row->ris_updated_at ?? $row->authority_purchase_updated_at ?? $row->request_check_updated_at ?? $row->dv_updated_at ?? $id)
            : (string) $id;
        $html = \App\Support\CachedFormPreview::html('ops-doc:'.$type.':'.$id.':'.$stamp, function () use ($payload) {
            return view('procurement-records.document-view', $payload)->render();
        });

        return response($html)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'private, max-age=300');
    }

    public function movements(Request $request): View|RedirectResponse
    {
        $tab = (string) $request->query('tab', 'transfers');

        if ($tab === 'borrowing') {
            $legacyFilter = (string) $request->query('filter', 'active');

            return redirect(AdminPortal::route('operations.borrowing', array_filter([
                'filter' => $legacyFilter === 'Borrowed' ? 'active' : $legacyFilter,
                'q' => $request->query('q'),
            ])));
        }

        if (! in_array($tab, ['transfers', 'disposal'], true)) {
            $tab = 'transfers';
        }

        $filter = (string) $request->query('filter', 'all');
        $q = trim((string) $request->query('q', ''));
        $rows = $this->emptyPager($request);
        $counts = [
            'transfers' => 0,
            'disposal' => 0,
        ];

        try {
            if (Schema::hasTable('equipment_transfer_history_table')) {
                $counts['transfers'] = DB::table('equipment_transfer_history_table')->count();
            }
        } catch (\Throwable $e) {
            // ignore
        }

        try {
            if (Schema::hasTable('disposal_records_table')) {
                $counts['disposal'] = DB::table('disposal_records_table')->count();
            }
        } catch (\Throwable $e) {
            // ignore
        }

        if ($tab === 'transfers' && Schema::hasTable('equipment_transfer_history_table')) {
            $query = DB::table('equipment_transfer_history_table')
                ->leftJoin('equipment_table', 'equipment_table.equipment_id', '=', 'equipment_transfer_history_table.equipment_id')
                ->leftJoin('rooms_table as from_room', 'from_room.room_id', '=', 'equipment_transfer_history_table.from_room_id')
                ->leftJoin('rooms_table as to_room', 'to_room.room_id', '=', 'equipment_transfer_history_table.to_room_id')
                ->select(
                    'equipment_transfer_history_table.*',
                    'equipment_table.equipment_name',
                    'equipment_table.equipment_asset_tag',
                    'from_room.room_name as from_room_name',
                    'to_room.room_name as to_room_name'
                );

            if ($filter === 'recent') {
                $query->where('equipment_transfer_history_table.created_at', '>=', now()->subDays(30));
            }

            if ($q !== '') {
                $needle = '%'.$q.'%';
                $query->where(function ($builder) use ($needle) {
                    $builder->where('equipment_table.equipment_name', 'like', $needle)
                        ->orWhere('equipment_table.equipment_asset_tag', 'like', $needle)
                        ->orWhere('from_room.room_name', 'like', $needle)
                        ->orWhere('to_room.room_name', 'like', $needle)
                        ->orWhere('equipment_transfer_history_table.remarks', 'like', $needle);
                });
            }

            $rows = $query->orderByDesc('equipment_transfer_history_table.created_at')->paginate(8)->withQueryString();
        } elseif ($tab === 'disposal' && Schema::hasTable('disposal_records_table')) {
            $query = DB::table('disposal_records_table')
                ->leftJoin('equipment_table', 'equipment_table.equipment_id', '=', 'disposal_records_table.disposal_equipment_id')
                ->leftJoin('equipment_categories_table', 'equipment_categories_table.equipment_category_id', '=', 'equipment_table.equipment_category_id')
                ->select(
                    'disposal_records_table.*',
                    'equipment_table.equipment_name',
                    'equipment_table.equipment_asset_tag',
                    'equipment_table.equipment_inventory_status',
                    'equipment_categories_table.equipment_category_name'
                );

            if ($q !== '') {
                $needle = '%'.$q.'%';
                $query->where(function ($builder) use ($needle) {
                    $builder->where('equipment_table.equipment_name', 'like', $needle)
                        ->orWhere('disposal_records_table.disposal_reason', 'like', $needle)
                        ->orWhere('disposal_records_table.disposal_area_location', 'like', $needle)
                        ->orWhere('equipment_categories_table.equipment_category_name', 'like', $needle);
                });
            }

            $rows = $query->orderByDesc('disposal_records_table.disposal_record_id')->paginate(8)->withQueryString();
        }

        return view('admin.operations.movements', [
            'tab' => $tab,
            'filter' => $filter,
            'q' => $q,
            'rows' => $rows,
            'counts' => $counts,
        ]);
    }

    public function borrowing(Request $request): View|RedirectResponse
    {
        if (! AdminPortal::isSchoolAdmin()) {
            $filter = (string) $request->query('filter', '');

            return redirect()->route('admin.borrowing.index', array_filter([
                'status' => in_array($filter, ['Overdue', 'Returned'], true) ? $filter : null,
                'search' => $request->query('q'),
                'record' => $request->query('record'),
            ]));
        }

        $filters = ['active', 'Overdue', 'due_week', 'Returned', 'all'];
        $filter = (string) $request->query('filter', 'active');
        if (! in_array($filter, $filters, true)) {
            $filter = 'active';
        }

        $q = trim((string) $request->query('q', ''));
        $recordId = max(0, (int) $request->query('record', 0));
        $rows = $this->emptyPager($request);
        $counts = [
            'active' => 0,
            'overdue' => 0,
            'due_week' => 0,
            'returned_30d' => 0,
        ];

        if (Schema::hasTable('borrowing_records_table')) {
            try {
                DB::table('borrowing_records_table')
                    ->where('borrowing_status', 'Borrowed')
                    ->whereNotNull('borrowing_expected_return_date')
                    ->where('borrowing_expected_return_date', '<', now())
                    ->update(['borrowing_status' => 'Overdue']);

                $base = DB::table('borrowing_records_table');
                $counts['active'] = (clone $base)->whereIn('borrowing_status', ['Borrowed', 'Overdue'])->count();
                $counts['overdue'] = (clone $base)->where('borrowing_status', 'Overdue')->count();
                $counts['due_week'] = (clone $base)
                    ->where('borrowing_status', 'Borrowed')
                    ->whereBetween('borrowing_expected_return_date', [today()->toDateString(), today()->addDays(7)->toDateString()])
                    ->count();
                $counts['returned_30d'] = (clone $base)
                    ->where('borrowing_status', 'Returned')
                    ->whereDate('borrowing_actual_return_date', '>=', today()->subDays(30))
                    ->count();

                $hasDecidedByCol = Schema::hasColumn('borrowing_records_table', 'borrowing_decided_by');
                $hasReleasedByCol = Schema::hasColumn('borrowing_records_table', 'borrowing_released_by');

                $query = DB::table('borrowing_records_table')
                    ->leftJoin('equipment_table', 'equipment_table.equipment_id', '=', 'borrowing_records_table.borrowing_equipment_id')
                    ->leftJoin('rooms_table as borrow_from_room', 'borrow_from_room.room_id', '=', 'borrowing_records_table.borrowing_from_room_id')
                    ->leftJoin('rooms_table as borrow_return_room', 'borrow_return_room.room_id', '=', 'borrowing_records_table.borrowing_returned_to_room_id')
                    ->leftJoin('users_table as borrow_returned_by', 'borrow_returned_by.user_id', '=', 'borrowing_records_table.borrowing_returned_by')
                    ->when($hasDecidedByCol, function ($q) {
                        $q->leftJoin('users_table as borrow_decided_by', 'borrow_decided_by.user_id', '=', 'borrowing_records_table.borrowing_decided_by');
                    })
                    ->when($hasReleasedByCol, function ($q) {
                        $q->leftJoin('users_table as borrow_released_by', 'borrow_released_by.user_id', '=', 'borrowing_records_table.borrowing_released_by');
                    })
                    ->select(array_filter([
                        'borrowing_records_table.*',
                        'equipment_table.equipment_name',
                        'equipment_table.equipment_asset_tag',
                        'equipment_table.equipment_serial_number',
                        'borrow_from_room.room_name as borrowed_from_room_name',
                        'borrow_return_room.room_name as returned_to_room_name',
                        'borrow_returned_by.user_full_name as returned_by_name',
                        $hasDecidedByCol ? 'borrow_decided_by.user_full_name as decided_by_name' : null,
                        $hasReleasedByCol ? 'borrow_released_by.user_full_name as released_by_name' : null,
                    ]));

                if ($recordId > 0) {
                    $query->where('borrowing_records_table.borrowing_record_id', $recordId);
                } else {
                    match ($filter) {
                        'active' => $query->whereIn('borrowing_records_table.borrowing_status', ['Borrowed', 'Overdue']),
                        'Overdue', 'Returned' => $query->where('borrowing_records_table.borrowing_status', $filter),
                        'due_week' => $query->where('borrowing_records_table.borrowing_status', 'Borrowed')
                            ->whereBetween('borrowing_records_table.borrowing_expected_return_date', [today()->toDateString(), today()->addDays(7)->toDateString()]),
                        default => null,
                    };
                }

                if ($q !== '' && $recordId === 0) {
                    $needle = '%'.$q.'%';
                    $query->where(function ($builder) use ($needle) {
                        $builder->where('equipment_table.equipment_name', 'like', $needle)
                            ->orWhere('equipment_table.equipment_asset_tag', 'like', $needle)
                            ->orWhere('borrowing_records_table.borrowing_borrower_name', 'like', $needle)
                            ->orWhere('borrowing_records_table.borrowing_borrower_department', 'like', $needle)
                            ->orWhere('borrowing_records_table.borrowing_authorized_by', 'like', $needle)
                            ->orWhere('borrowing_records_table.borrowing_purpose', 'like', $needle)
                            ->orWhere('borrowing_records_table.borrowing_destination_location', 'like', $needle);
                    });
                }

                // Stack order: newest borrow on top.
                $rows = $query
                    ->orderByDesc('borrowing_records_table.borrowing_created_at')
                    ->orderByDesc('borrowing_records_table.borrowing_record_id')
                    ->paginate(8)
                    ->withQueryString();
            } catch (\Throwable $e) {
                // keep empty pager
            }
        }

        return view('admin.operations.borrowing', [
            'filter' => $filter,
            'q' => $q,
            'recordId' => $recordId,
            'rows' => $rows,
            'counts' => $counts,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildAdminPipeline(int $risId, bool $withLogs = false): array
    {
        return AdminPipeline::build($risId, $withLogs);
    }

    /**
     * @return array<string, mixed>
     */
    public function loadDocumentViewPayload(string $type, int $docId): array
    {
        return match ($type) {
            'ris' => $this->loadRisViewPayload($docId),
            'atp' => $this->loadAtpViewPayload($docId),
            'rfc' => $this->loadRfcViewPayload($docId),
            'dv' => $this->loadDvViewPayload($docId),
            'rr' => $this->loadRrViewPayload($docId),
            'liq' => $this->loadLiqViewPayload($docId),
            default => abort(404),
        };
    }

    private function loadDvViewPayload(int $dvId): array
    {
        abort_unless(Schema::hasTable('disbursement_vouchers_table'), 404);
        $dv = DB::table('disbursement_vouchers_table')->where('dv_id', $dvId)->first();
        abort_if(! $dv, 404);

        return [
            'title' => $dv->dv_form_number ?: ('DV #'.$dvId),
            'dv' => $dv,
        ];
    }

    private function loadRisViewPayload(int $risId): array
    {
        $ris = DB::table('requisition_issue_slip_table')->where('ris_id', $risId)->first();
        abort_if(! $ris, 404);

        $risItems = $this->risItemsWithLookups($risId);

        $presidentName = 'President';
        if (
            Schema::hasTable('approval_logs_table')
            && ! empty($ris->ris_approved_by_signature)
            && str_starts_with((string) $ris->ris_approved_by_signature, 'data:image')
        ) {
            try {
                $presidentApproval = DB::table('approval_logs_table')
                    ->leftJoin('users_table', 'approval_logs_table.approval_log_approved_by', '=', 'users_table.user_id')
                    ->where('approval_logs_table.approval_log_reference_type', 'RIS')
                    ->where('approval_logs_table.approval_log_reference_id', $risId)
                    ->where('approval_logs_table.approval_log_level', 'President')
                    ->where('approval_logs_table.approval_log_approval_status', 'Approved')
                    ->select('users_table.user_full_name')
                    ->first();
                $presidentName = $presidentApproval->user_full_name ?? 'President';
            } catch (\Throwable $e) {
                // keep default
            }
        }

        return [
            'title' => RisWorkflow::formNumber($ris),
            'ris' => $ris,
            'risItems' => $risItems,
            'presidentName' => $presidentName,
        ];
    }

    private function loadAtpViewPayload(int $atpId): array
    {
        $atp = DB::table('authority_to_purchase_table')
            ->leftJoin('suppliers_table', 'authority_to_purchase_table.authority_purchase_supplier_id', '=', 'suppliers_table.supplier_id')
            ->leftJoin('physical_suppliers_table', 'suppliers_table.supplier_id', '=', 'physical_suppliers_table.supplier_id')
            ->leftJoin('online_suppliers_table', 'suppliers_table.supplier_id', '=', 'online_suppliers_table.supplier_id')
            ->where('authority_to_purchase_table.authority_purchase_id', $atpId)
            ->select(
                'authority_to_purchase_table.*',
                'suppliers_table.supplier_store_type',
                'physical_suppliers_table.company_name',
                'online_suppliers_table.shop_name'
            )
            ->first();
        abort_if(! $atp, 404);

        $items = collect();
        if (Schema::hasTable('authority_to_purchase_items_table')) {
            $items = DB::table('authority_to_purchase_items_table')
                ->where('authority_purchase_id', $atpId)
                ->orderBy('atp_item_id')
                ->get();
        }

        return [
            'title' => 'ATP '.($atp->authority_purchase_form_number ?? $atpId),
            'atp' => $atp,
            'items' => $items,
        ];
    }

    private function loadRfcViewPayload(int $rfcId): array
    {
        $rfc = DB::table('request_check_table')->where('request_check_id', $rfcId)->first();
        abort_if(! $rfc, 404);

        return [
            'title' => ($rfc->request_check_form_number ?? 'RFC #'.$rfcId),
            'rfc' => $rfc,
        ];
    }

    private function loadRrViewPayload(int $rrId): array
    {
        $rr = DB::table('receiving_reports_table')->where('receiving_report_id', $rrId)->first();
        abort_if(! $rr, 404);

        $rows = collect();
        if (Schema::hasTable('receiving_report_items_table')) {
            $rows = DB::table('receiving_report_items_table')
                ->where('receiving_report_id', $rrId)
                ->orderBy('receiving_report_item_id')
                ->get();
        }

        $paymentPath = null;
        if (! empty($rr->receiving_report_request_check_id) && Schema::hasTable('request_check_table')) {
            $rfc = DB::table('request_check_table')
                ->where('request_check_id', $rr->receiving_report_request_check_id)
                ->first();
            $paymentPath = $rfc->request_check_funding_type ?? null;
            if (! $paymentPath && ! empty($rfc->request_check_authority_purchase_id)) {
                $atp = DB::table('authority_to_purchase_table')
                    ->where('authority_purchase_id', $rfc->request_check_authority_purchase_id)
                    ->first();
                $paymentPath = $atp->authority_purchase_payment_path ?? null;
            }
        }

        return [
            'title' => 'RR '.($rr->receiving_report_form_number ?? $rrId),
            'rr' => $rr,
            'rows' => $rows,
            'allowMultiSupplier' => ProcurementPaymentPath::allowsMultiSupplier($paymentPath),
        ];
    }

    private function loadLiqViewPayload(int $liqId): array
    {
        $liq = DB::table('liquidation_reports_table')->where('liquidation_report_id', $liqId)->first();
        abort_if(! $liq, 404);

        $items = collect();
        if (Schema::hasTable('liquidation_report_items_table')) {
            $items = DB::table('liquidation_report_items_table')
                ->where('liquidation_report_id', $liqId)
                ->orderBy('liquidation_item_id')
                ->get();
        }

        return [
            'title' => 'Liquidation '.($liq->liquidation_report_form_number ?? $liqId),
            'liq' => $liq,
            'items' => $items,
        ];
    }

    private function risItemsWithLookups(int $risId)
    {
        $query = DB::table('requisition_issue_slip_items_table')
            ->where('requisition_issue_slip_items_table.ris_id', $risId)
            ->orderBy('ris_item_id');

        $select = ['requisition_issue_slip_items_table.*'];

        if (Schema::hasTable('uom_table') && Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_uom_id')) {
            $query->leftJoin('uom_table', 'uom_table.uom_id', '=', 'requisition_issue_slip_items_table.ris_item_uom_id');
            $select[] = 'uom_table.uom_name';
        }

        if (Schema::hasTable('brands_table') && Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_brand_id')) {
            $query->leftJoin('brands_table', 'brands_table.brand_id', '=', 'requisition_issue_slip_items_table.ris_item_brand_id');
            $select[] = 'brands_table.brand_name';
        }

        if (Schema::hasTable('suppliers_table') && Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_supplier_id')) {
            $query
                ->leftJoin('suppliers_table', 'suppliers_table.supplier_id', '=', 'requisition_issue_slip_items_table.ris_item_supplier_id')
                ->leftJoin('physical_suppliers_table', 'physical_suppliers_table.supplier_id', '=', 'suppliers_table.supplier_id')
                ->leftJoin('online_suppliers_table', 'online_suppliers_table.supplier_id', '=', 'suppliers_table.supplier_id');

            $select[] = DB::raw(
                "CASE
                    WHEN suppliers_table.supplier_store_type = 'Online Store'
                        THEN COALESCE(online_suppliers_table.shop_name, CONCAT('Online supplier #', suppliers_table.supplier_id))
                    ELSE COALESCE(physical_suppliers_table.company_name, CONCAT('Physical supplier #', suppliers_table.supplier_id))
                END as supplier_display_name"
            );
        }

        return $query->select($select)->get();
    }

    private function lifecycleAlertsQuery()
    {
        $defaultYears = self::DEFAULT_USEFUL_LIFE_YEARS;
        $lifeExpr = Schema::hasColumn('equipment_table', 'equipment_useful_life_years')
            ? "COALESCE(equipment_useful_life_years, {$defaultYears})"
            : (string) $defaultYears;

        return DB::table('equipment_table')
            ->leftJoin('rooms_table', 'rooms_table.room_id', '=', 'equipment_table.equipment_room_id')
            ->whereNotNull(DB::raw('COALESCE(equipment_purchase_date, equipment_acquired_date, equipment_created_at)'))
            ->where(function ($q) {
                $q->whereNull('equipment_inventory_status')
                    ->orWhereNotIn('equipment_inventory_status', ['Disposed']);
            })
            ->select(
                'equipment_table.equipment_id',
                'equipment_table.equipment_name',
                'equipment_table.equipment_inventory_status',
                'equipment_table.equipment_warranty_expiration',
                'rooms_table.room_name',
                DB::raw('COALESCE(equipment_purchase_date, equipment_acquired_date, DATE(equipment_created_at)) as start_date'),
                DB::raw("{$lifeExpr} as useful_life_years"),
                DB::raw("TIMESTAMPDIFF(YEAR, COALESCE(equipment_purchase_date, equipment_acquired_date, equipment_created_at), CURDATE()) as age_years"),
                DB::raw("({$lifeExpr} - TIMESTAMPDIFF(YEAR, COALESCE(equipment_purchase_date, equipment_acquired_date, equipment_created_at), CURDATE())) as years_remaining")
            )
            ->havingRaw('years_remaining <= 1');
    }

    private function emptyPager(Request $request): LengthAwarePaginator
    {
        return new LengthAwarePaginator([], 0, 15, max(1, (int) $request->query('page', 1)), [
            'path' => $request->url(),
            'query' => $request->query(),
        ]);
    }

    private function logAdminOverride(string $refType, int $refId, string $status, string $remarks = ''): void
    {
        if (! Schema::hasTable('approval_logs_table')) {
            return;
        }

        try {
            $payload = [
                'approval_log_reference_type' => $refType,
                'approval_log_reference_id' => $refId,
                'approval_log_approval_status' => $status,
                'approval_log_approval_remarks' => $remarks !== '' ? $remarks : AdminPortal::label().' override',
                'approval_log_approved_by' => Auth::id(),
                'approval_log_approved_at' => now(),
            ];
            if (Schema::hasColumn('approval_logs_table', 'approval_log_level')) {
                $payload['approval_log_level'] = 'Admin Override';
            }
            DB::table('approval_logs_table')->insert($payload);
        } catch (\Throwable $e) {
            // ignore
        }
    }
}
