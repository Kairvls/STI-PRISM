<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use App\Models\CampusSetupSetting;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use App\Support\AdminAttentionSummary;
use App\Support\BorrowingFees;
use App\Support\RoleAccess;
use App\Support\AdminPortal;
use App\Support\BackOrders;
use App\Support\PersonNames;
use App\Support\RisWorkflow;
use App\Support\ReviewerAssignment;
use App\Support\UserSignatureLibrary;
use App\Support\RisForwardAttachments;
use App\Support\RisRevisionImages;
use App\Support\WorkflowNotifier;
use App\Support\ComputerSets;
use App\Support\EquipmentIdentity;
use App\Support\EquipmentInventoryStatuses;
use App\Support\EquipmentLifecycle;
use App\Support\ReplacementStock;
use App\Support\RoomCategories;
use App\Support\SemesterInspections;

class AdminController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Dashboard
    |--------------------------------------------------------------------------
    */

    public function dashboard(Request $request): View
    {
        // Slim dashboard: only data used by admin/dashboard.blade.php.
        $budgetProposalYear = (int) now()->format('Y');
        $requestedBudgetYear = (int) $request->query('budget_year', $budgetProposalYear);
        if ($requestedBudgetYear >= 2000 && $requestedBudgetYear <= ((int) now()->format('Y') + 1)) {
            $budgetProposalYear = $requestedBudgetYear;
        }

        $itemsJoin = DB::raw('(SELECT ris_id, SUM(COALESCE(ris_total_amount, 0)) as ris_calculated_total FROM requisition_issue_slip_items_table GROUP BY ris_id) as ris_items_sum');
        $budgetProposalTotal = 0.0;
        $budgetProposalYears = collect([(int) now()->format('Y'), $budgetProposalYear])->unique()->sortDesc()->values();
        $budgetUsage = [];

        try {
            $budgetProposalTotal = (float) DB::table('requisition_issue_slip_table')
                ->leftJoin($itemsJoin, 'requisition_issue_slip_table.ris_id', '=', 'ris_items_sum.ris_id')
                ->whereNotNull('ris_requested_by_date')
                ->whereYear('ris_requested_by_date', $budgetProposalYear)
                ->sum('ris_items_sum.ris_calculated_total');
        } catch (\Throwable $e) {
            $budgetProposalTotal = 0.0;
        }

        try {
            $yearsFromRis = DB::table('requisition_issue_slip_table')
                ->whereNotNull('ris_requested_by_date')
                ->selectRaw('DISTINCT YEAR(ris_requested_by_date) as budget_year')
                ->orderByDesc('budget_year')
                ->pluck('budget_year')
                ->map(fn ($year) => (int) $year)
                ->filter(fn ($year) => $year >= 2000)
                ->values();
            $budgetProposalYears = $yearsFromRis
                ->push((int) now()->format('Y'))
                ->push($budgetProposalYear)
                ->unique()
                ->sortDesc()
                ->values();
        } catch (\Throwable $e) {
            // keep defaults
        }

        try {
            $releasedByYear = \App\Support\AdminDashboardInsights::releasedByYear([$budgetProposalYear]);
            $usageBase = fn () => DB::table('requisition_issue_slip_table')
                ->leftJoin($itemsJoin, 'requisition_issue_slip_table.ris_id', '=', 'ris_items_sum.ris_id')
                ->whereNotNull('ris_requested_by_date')
                ->whereYear('ris_requested_by_date', $budgetProposalYear);

            $budgetUsage[$budgetProposalYear] = [
                'year' => $budgetProposalYear,
                'proposed' => (float) $usageBase()->sum('ris_items_sum.ris_calculated_total'),
                'approved' => (float) $this->applyRisAdminApprovedScope($usageBase())->sum('ris_items_sum.ris_calculated_total')
                    + (float) $this->applyRisPresidentApprovedScope($usageBase())->sum('ris_items_sum.ris_calculated_total'),
                'released' => (float) ($releasedByYear[$budgetProposalYear] ?? 0),
            ];
        } catch (\Throwable $e) {
            report($e);
            $budgetUsage = [];
        }

        $overview = [
            'urgent_reports' => 0,
            'overdue_schedules' => 0,
            'overdue_borrows' => 0,
            'open_back_orders' => 0,
        ];

        try {
            if (Schema::hasTable('reports_table')) {
                $overview['urgent_reports'] = DB::table('reports_table')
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
                $overview['overdue_schedules'] = DB::table('maintenance_schedules_table')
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
            if (Schema::hasTable('borrowing_records_table')) {
                $overview['overdue_borrows'] = DB::table('borrowing_records_table')
                    ->where(function ($q) {
                        $q->where('borrowing_status', 'Overdue')
                            ->orWhere(function ($late) {
                                $late->where('borrowing_status', 'Borrowed')
                                    ->whereNotNull('borrowing_expected_return_date')
                                    ->whereDate('borrowing_expected_return_date', '<', today());
                            });
                    })
                    ->count();
            }
        } catch (\Throwable $e) {
            // ignore
        }

        try {
            $overview['open_back_orders'] = (int) (\App\Support\AdminReceivingSummary::build(1)['open'] ?? 0);
        } catch (\Throwable $e) {
            $overview['open_back_orders'] = 0;
        }

        $system = [
            'equipment_total' => 0,
            'equipment_storage' => 0,
            'equipment_deployed' => 0,
            'for_replacement' => 0,
            'replaced' => 0,
            'disposed' => 0,
            'computer_sets' => 0,
            'rooms' => 0,
            'departments' => 0,
            'users' => 0,
            'stock_swaps' => 0,
            'procurement_replacements' => 0,
        ];

        try {
            if (Schema::hasTable('equipment_table')) {
                $system['equipment_total'] = (int) DB::table('equipment_table')->count();
                $system['for_replacement'] = (int) DB::table('equipment_table')
                    ->where('equipment_inventory_status', EquipmentInventoryStatuses::FOR_REPLACEMENT)
                    ->count();
                $system['replaced'] = (int) DB::table('equipment_table')
                    ->where('equipment_inventory_status', EquipmentInventoryStatuses::REPLACED)
                    ->count();
                $system['disposed'] = (int) DB::table('equipment_table')
                    ->where('equipment_inventory_status', EquipmentInventoryStatuses::DISPOSED)
                    ->count();

                if (Schema::hasTable('rooms_table')) {
                    $system['equipment_storage'] = (int) DB::table('equipment_table as e')
                        ->join('rooms_table as r', 'r.room_id', '=', 'e.equipment_room_id')
                        ->where('r.room_type', RoomCategories::STORAGE_TYPE)
                        ->where('e.equipment_inventory_status', '!=', EquipmentInventoryStatuses::DISPOSED)
                        ->count();
                    $system['equipment_deployed'] = (int) DB::table('equipment_table as e')
                        ->leftJoin('rooms_table as r', 'r.room_id', '=', 'e.equipment_room_id')
                        ->where(function ($q) {
                            $q->whereNull('r.room_type')
                                ->orWhere('r.room_type', '!=', RoomCategories::STORAGE_TYPE);
                        })
                        ->whereNotIn('e.equipment_inventory_status', [
                            EquipmentInventoryStatuses::DISPOSED,
                            EquipmentInventoryStatuses::REPLACED,
                        ])
                        ->count();
                }
            }
        } catch (\Throwable $e) {
            // ignore
        }

        try {
            if (ComputerSets::tablesReady()) {
                $system['computer_sets'] = (int) (ComputerSets::stats()['sets'] ?? 0);
            }
        } catch (\Throwable $e) {
            // ignore
        }

        try {
            if (Schema::hasTable('rooms_table')) {
                $system['rooms'] = (int) DB::table('rooms_table')
                    ->when(
                        Schema::hasColumn('rooms_table', 'room_is_archived'),
                        fn ($q) => $q->where(fn ($w) => $w->whereNull('room_is_archived')->orWhere('room_is_archived', false))
                    )
                    ->count();
            }
        } catch (\Throwable $e) {
            // ignore
        }

        try {
            if (Schema::hasTable('departments_table')) {
                $system['departments'] = (int) DB::table('departments_table')->count();
            }
        } catch (\Throwable $e) {
            // ignore
        }

        try {
            if (Schema::hasTable('users_table')) {
                $system['users'] = (int) DB::table('users_table')->count();
            }
        } catch (\Throwable $e) {
            // ignore
        }

        try {
            if (ReplacementStock::tableReady()) {
                $system['stock_swaps'] = (int) DB::table(ReplacementStock::TABLE)
                    ->where('replacement_log_fulfillment_type', ReplacementStock::STOCK_SWAP)
                    ->count();
                $system['procurement_replacements'] = (int) DB::table(ReplacementStock::TABLE)
                    ->where('replacement_log_fulfillment_type', ReplacementStock::PROCUREMENT)
                    ->count();
            }
        } catch (\Throwable $e) {
            // ignore
        }

        $lists = \App\Support\AdminDashboardLists::build();

        return view('admin.dashboard', compact(
            'budgetProposalYear',
            'budgetProposalTotal',
            'budgetProposalYears',
            'budgetUsage',
            'overview',
            'system',
            'lists',
        ));
    }

    public function dashboardPreview(string $type, int $id): View
    {
        [$title, $fields] = match ($type) {
            'report' => $this->previewReport($id),
            'borrow' => $this->previewBorrow($id),
            'schedule' => $this->previewSchedule($id),
            'equipment' => $this->previewEquipment($id),
            'inspection' => $this->previewInspection($id),
            default => abort(404),
        };

        return view('admin.dashboard-preview', [
            'title' => $title,
            'fields' => $fields,
        ]);
    }

    /**
     * @return array{0: string, 1: list<array{label: string, value: string}>}
     */
    private function previewReport(int $id): array
    {
        abort_unless(Schema::hasTable('reports_table'), 404);

        $row = DB::table('reports_table')
            ->leftJoin('equipment_table', 'equipment_table.equipment_id', '=', 'reports_table.report_equipment_id')
            ->leftJoin('rooms_table', 'rooms_table.room_id', '=', 'reports_table.report_room_id')
            ->leftJoin('users_table as assignees', 'assignees.user_id', '=', 'reports_table.report_assigned_personnel_id')
            ->leftJoin('reporters_table', 'reporters_table.reporter_employee_id', '=', 'reports_table.report_reporter_employee_id')
            ->where('reports_table.report_id', $id)
            ->select(array_merge([
                'reports_table.*',
                'equipment_table.equipment_name',
                'rooms_table.room_name',
                'assignees.user_full_name as assignee_name',
                'reporters_table.reporter_full_name as reporter_name',
            ], EquipmentIdentity::columns()))
            ->first();
        abort_if(! $row, 404);

        $name = $row->equipment_name ?: ($row->report_unlisted_equipment_name ?? null) ?: 'Urgent report';

        return [$name, array_values(array_filter([
            ['label' => 'Equipment', 'value' => $name],
            $this->uniquenessField($row),
            ['label' => 'Room', 'value' => $row->room_name ?: '—'],
            ['label' => 'Status', 'value' => $row->report_current_status ?: '—'],
            ['label' => 'Urgency', 'value' => $row->report_urgency_level ?: '—'],
            ['label' => 'Issue', 'value' => $row->report_suggested_issue ?: '—'],
            ['label' => 'Reporter', 'value' => $row->reporter_name ?: '—'],
            ['label' => 'Assigned to', 'value' => $row->assignee_name ?: '—'],
            ['label' => 'Submitted', 'value' => $this->previewDate($row->report_submitted_at ?? null, 'M j, Y g:i A')],
            filled($row->report_remarks ?? null) ? ['label' => 'Remarks', 'value' => (string) $row->report_remarks] : null,
        ]))];
    }

    /**
     * @return array{0: string, 1: list<array{label: string, value: string}>}
     */
    private function previewBorrow(int $id): array
    {
        abort_unless(Schema::hasTable('borrowing_records_table'), 404);

        $row = DB::table('borrowing_records_table')
            ->leftJoin('equipment_table', 'equipment_table.equipment_id', '=', 'borrowing_records_table.borrowing_equipment_id')
            ->leftJoin('rooms_table', 'rooms_table.room_id', '=', 'equipment_table.equipment_room_id')
            ->where('borrowing_records_table.borrowing_record_id', $id)
            ->select(array_merge([
                'borrowing_records_table.*',
                'equipment_table.equipment_name',
                'rooms_table.room_name',
            ], EquipmentIdentity::columns()))
            ->first();
        abort_if(! $row, 404);

        $name = $row->equipment_name ?: 'Borrow';

        return [$name, [
            ['label' => 'Equipment', 'value' => $name],
            $this->uniquenessField($row) ?? ['label' => 'Uniqueness', 'value' => '—'],
            ['label' => 'Room', 'value' => $row->room_name ?: '—'],
            ['label' => 'Borrower', 'value' => $row->borrowing_borrower_name ?: '—'],
            ['label' => 'Department', 'value' => $row->borrowing_borrower_department ?: '—'],
            ['label' => 'Quantity', 'value' => (string) ($row->borrowing_quantity ?: '—')],
            ['label' => 'Status', 'value' => $row->borrowing_status ?: '—'],
            ['label' => 'Borrowed', 'value' => $this->previewDate($row->borrowing_date ?? null)],
            ['label' => 'Expected return', 'value' => $this->previewDate($row->borrowing_expected_return_date ?? null)],
            ['label' => 'Purpose', 'value' => $row->borrowing_purpose ?: '—'],
            ['label' => 'Destination', 'value' => $row->borrowing_destination_location ?: '—'],
            ['label' => 'Condition out', 'value' => $row->borrowing_equipment_condition ?: '—'],
        ]];
    }

    /**
     * @return array{0: string, 1: list<array{label: string, value: string}>}
     */
    private function previewSchedule(int $id): array
    {
        abort_unless(Schema::hasTable('maintenance_schedules_table'), 404);

        $row = DB::table('maintenance_schedules_table')
            ->leftJoin('equipment_table', 'equipment_table.equipment_id', '=', 'maintenance_schedules_table.maintenance_schedule_equipment_id')
            ->leftJoin('rooms_table', 'rooms_table.room_id', '=', 'equipment_table.equipment_room_id')
            ->where('maintenance_schedules_table.maintenance_schedule_id', $id)
            ->select(array_merge([
                'maintenance_schedules_table.*',
                'equipment_table.equipment_name',
                'rooms_table.room_name',
            ], EquipmentIdentity::columns()))
            ->first();
        abort_if(! $row, 404);

        $name = $row->equipment_name ?: ($row->maintenance_schedule_title ?: 'Schedule');
        $status = $row->maintenance_schedule_status ?: 'Scheduled';
        if ($row->maintenance_schedule_next_date && \Carbon\Carbon::parse($row->maintenance_schedule_next_date)->startOfDay()->lt(now()->startOfDay())) {
            $status = 'Overdue';
        }

        return [$name, array_values(array_filter([
            ['label' => 'Schedule', 'value' => $row->maintenance_schedule_title ?: '—'],
            ['label' => 'Equipment', 'value' => $row->equipment_name ?: '—'],
            $this->uniquenessField($row),
            ['label' => 'Room', 'value' => $row->room_name ?: '—'],
            ['label' => 'Next date', 'value' => $this->previewDate($row->maintenance_schedule_next_date ?? null)],
            ['label' => 'Frequency', 'value' => $row->maintenance_schedule_frequency ?: '—'],
            ['label' => 'Status', 'value' => $status],
            filled($row->maintenance_schedule_description ?? null) ? ['label' => 'Details', 'value' => (string) $row->maintenance_schedule_description] : null,
        ]))];
    }

    /**
     * @return array{0: string, 1: list<array{label: string, value: string}>}
     */
    private function previewEquipment(int $id): array
    {
        abort_unless(Schema::hasTable('equipment_table'), 404);

        $row = DB::table('equipment_table as e')
            ->leftJoin('rooms_table as r', 'r.room_id', '=', 'e.equipment_room_id')
            ->leftJoin('equipment_categories_table as c', 'c.equipment_category_id', '=', 'e.equipment_category_id')
            ->where('e.equipment_id', $id)
            ->first(array_merge([
                'e.equipment_name',
                'e.equipment_brand_name',
                'e.equipment_condition_status',
                'e.equipment_inventory_status',
                'e.equipment_warranty_expiration',
                'r.room_name',
                'c.equipment_category_name',
            ], EquipmentIdentity::columns('e')));
        abort_if(! $row, 404);

        $name = $row->equipment_name ?: 'Equipment';

        return [$name, [
            ['label' => 'Equipment', 'value' => $name],
            $this->uniquenessField($row) ?? ['label' => 'Uniqueness', 'value' => '—'],
            ['label' => 'Category', 'value' => $row->equipment_category_name ?: '—'],
            ['label' => 'Brand', 'value' => $row->equipment_brand_name ?: '—'],
            ['label' => 'Room', 'value' => $row->room_name ?: '—'],
            ['label' => 'Condition', 'value' => $row->equipment_condition_status ?: '—'],
            ['label' => 'Inventory', 'value' => $row->equipment_inventory_status ?: '—'],
            ['label' => 'Warranty ends', 'value' => $this->previewDate($row->equipment_warranty_expiration ?? null)],
        ]];
    }

    /**
     * @return array{0: string, 1: list<array{label: string, value: string}>}
     */
    private function previewInspection(int $id): array
    {
        abort_unless(Schema::hasTable('semester_inspection_campaigns_table'), 404);

        $row = DB::table('semester_inspection_campaigns_table')->where('campaign_id', $id)->first();
        abort_if(! $row, 404);

        $progress = SemesterInspections::campaignProgress($id);
        $name = $row->campaign_title ?: 'Semester inspection';

        return [$name, [
            ['label' => 'Inspection', 'value' => $name],
            ['label' => 'Semester', 'value' => trim(($row->campaign_semester ?? '').' '.($row->campaign_academic_year ?? '')) ?: '—'],
            ['label' => 'Scope', 'value' => SemesterInspections::scopeLabel($row)],
            ['label' => 'Due', 'value' => $this->previewDate($row->campaign_due_date ?? null)],
            ['label' => 'Status', 'value' => $row->campaign_status ?: '—'],
            ['label' => 'Progress', 'value' => $progress['inspected'].' of '.$progress['total'].' inspected'],
        ]];
    }

    private function uniquenessField(object $row): ?array
    {
        $value = EquipmentIdentity::label($row);

        return $value !== '' ? ['label' => 'Uniqueness', 'value' => $value] : null;
    }

    private function previewDate(mixed $value, string $format = 'M j, Y'): string
    {
        if (blank($value)) {
            return '—';
        }

        try {
            return \Carbon\Carbon::parse($value)->format($format);
        } catch (\Throwable) {
            return '—';
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Procurement Review
    |--------------------------------------------------------------------------
    */

    public function procurementReview(Request $request)
{
    // =====================================================
    // PROCUREMENT REVIEW
    // =====================================================

    $hasExplicitFilter = $request->query->has('filter');
    $filter = strtolower(trim((string) $request->query('filter', '')));
    $search = trim($request->query('search', ''));
    $submittedDate = $this->normalizeRisSubmittedDateQuery($request);
    $urgencyFilter = RisWorkflow::urgencyFilter($request->query('urgency'));

    // Accepted work lives on Accepted RIS (Ready to Sign) — send old links there.
    if ($filter === 'accepted') {
        return redirect()->to(AdminPortal::route('digital-signatures.sign-ris', [
            'filter' => 'for_decision',
        ]));
    }

    if (! in_array($filter, ['pending', 'revision', 'all'], true)) {
        $filter = '';
        $hasExplicitFilter = false;
    }

    // Daily reminder focus overrides the status tab so the list matches the reminder count.
    $focus = (string) $request->query('focus', '');
    $focusMeta = in_array($focus, [AdminAttentionSummary::FOCUS_PENDING_REVIEW, AdminAttentionSummary::FOCUS_AMENDMENTS], true)
        ? AdminAttentionSummary::focusMeta($focus)
        : null;
    if ($focusMeta === null) {
        $focus = '';
    } elseif ($focus === AdminAttentionSummary::FOCUS_AMENDMENTS) {
        $filter = 'revision';
        $hasExplicitFilter = true;
    } elseif ($focus === AdminAttentionSummary::FOCUS_PENDING_REVIEW) {
        $filter = 'pending';
        $hasExplicitFilter = true;
    }
    $recordRisId = max(0, (int) $request->query('ris', 0));


    // =====================================================
    // STATS BASE (lean — no equipment / item-name joins)
    // =====================================================

    $statsBase = $this->procurementReviewStatsBaseQuery();
    $pendingRis = $this->countDistinctRis($this->applyProcurementReviewStatusFilter(clone $statsBase, 'pending'));
    $revisionRis = $this->countDistinctRis($this->applyProcurementReviewStatusFilter(clone $statsBase, 'revision'));
    $allRis = $this->countDistinctRis($this->applyProcurementReviewStatusFilter(clone $statsBase, 'all'));
    $pendingRisAmount = $this->sumRisAmountLean($this->applyProcurementReviewStatusFilter(clone $statsBase, 'pending'));
    $revisionRisAmount = $this->sumRisAmountLean($this->applyProcurementReviewStatusFilter(clone $statsBase, 'revision'));
    $allRisAmount = $this->sumRisAmountLean($this->applyProcurementReviewStatusFilter(clone $statsBase, 'all'));
    $amendRis = $revisionRis;

    // Landing default: Pending Accept → Returned for Revision → All
    if ($filter === '' && $focus === '' && $recordRisId === 0 && ! $hasExplicitFilter) {
        if ($pendingRis > 0) {
            $filter = 'pending';
        } elseif ($revisionRis > 0) {
            $filter = 'revision';
        } else {
            $filter = 'all';
        }
    } elseif ($filter === '') {
        $filter = 'pending';
    }


    // =====================================================
    // TABLE QUERY (index-safe columns; no signature blobs)
    // =====================================================

    $query = $this->procurementReviewIndexQuery();


    // =====================================================
    // STATUS FILTER
    // =====================================================

    if ($recordRisId > 0) {
        $query->where('requisition_issue_slip_table.ris_id', $recordRisId);
    } elseif ($focus === AdminAttentionSummary::FOCUS_PENDING_REVIEW) {
        AdminAttentionSummary::scopePendingRis($query, 'requisition_issue_slip_table.');
    } elseif ($focus === AdminAttentionSummary::FOCUS_AMENDMENTS) {
        AdminAttentionSummary::scopeAmendRis($query, 'requisition_issue_slip_table.');
    } else {
        $this->applyProcurementReviewStatusFilter($query, $filter);
    }


    // =====================================================
    // SEARCH
    // =====================================================

    if ($search !== '' && $recordRisId === 0) {
        $nameIds = RisWorkflow::userIdsMatchingName($search);

        $query->where(function ($searchQuery) use ($search, $nameIds) {

            $searchQuery

                // Search RIS number.
                ->where(
                    'requisition_issue_slip_table.ris_form_number',
                    'like',
                    '%' . $search . '%'
                )

                // Search requester account (avoid LIKE on signature longtext).
                ->orWhereIn('requisition_issue_slip_table.ris_created_by', $nameIds)
                ->orWhereIn('requisition_issue_slip_table.ris_submitted_by', $nameIds)

                // Search equipment from equipment table.
                ->orWhere(
                    'equipment_table.equipment_name',
                    'like',
                    '%' . $search . '%'
                )

                // Search manually entered/unlisted equipment.
                ->orWhere(
                    'reports_table.report_unlisted_equipment_name',
                    'like',
                    '%' . $search . '%'
                )

                // Search status / title.
                ->orWhere(
                    'requisition_issue_slip_table.ris_status',
                    'like',
                    '%' . $search . '%'
                )
                ->orWhere(
                    'requisition_issue_slip_table.ris_manual_title',
                    'like',
                    '%' . $search . '%'
                );

            if (Schema::hasColumn('requisition_issue_slip_table', 'ris_request_no')) {
                $searchQuery->orWhere(
                    'requisition_issue_slip_table.ris_request_no',
                    'like',
                    '%' . $search . '%'
                );
            }

        });
    }

    if ($recordRisId === 0) {
        $this->applyRisSubmittedDateFilter($query, $submittedDate);
        RisWorkflow::applyUrgencyFilter($query, $urgencyFilter);
    }


    // =====================================================
    // SORTING — urgent first; pending = newest-on-top stack; else latest activity
    // =====================================================

    $useStackOrder = $filter === 'pending'
        || $focus === AdminAttentionSummary::FOCUS_PENDING_REVIEW;

    $risRecords = RisWorkflow::orderUrgentFirst($query);
    $risRecords = $useStackOrder
        ? $this->applyRisStackOrder($risRecords)
        : $this->applyRisLatestActivityOrder($risRecords);

    $risRecords = $risRecords
        // Exactly 10 RIS requests per page.
        ->paginate(8)

        // Preserve filter and search when changing pages.
        ->appends(array_filter([
            'filter' => $focus === '' ? $filter : null,
            'focus' => $focus !== '' ? $focus : null,
            'search' => $search,
            'submitted' => $submittedDate !== '' ? $submittedDate : null,
            'urgency' => $urgencyFilter,
            'ris' => $recordRisId ?: null,
        ], fn ($value) => $value !== null && $value !== ''));

    $this->attachRisSupportingDocuments($risRecords);
    $this->attachRisEquipmentItems($risRecords);

    $attentionFocus = null;
    if ($recordRisId > 0) {
        $attentionFocus = \App\Support\RecordFocus::ris($recordRisId, AdminPortal::route('procurement-review'));
        $filter = 'focus';
    } elseif ($focusMeta !== null) {
        $attentionFocus = $focusMeta + [
            'key' => $focus,
            'clear_url' => AdminPortal::route('procurement-review', array_filter(['search' => $search])),
        ];
        // No status tab produced this list; keep every tab unselected.
        $filter = 'focus';
    }


    // =====================================================
    // RETURN VIEW
    // =====================================================

    // AJAX requests return only the content partial
    // so the page does not fully reload.
    if ($request->ajax() || $request->header('X-Requested-With') === 'XMLHttpRequest') {

        if ($request->boolean('table_only')) {
            return view(
                'admin.procurement-review._quick-access',
                compact('risRecords', 'filter', 'search')
            );
        }

        return view(
            'admin.procurement-review._content',
            compact(
                'risRecords',
                'filter',
                'search',
                'submittedDate',
                'urgencyFilter',
                'pendingRis',
                'revisionRis',
                'allRis',
                'pendingRisAmount',
                'revisionRisAmount',
                'allRisAmount',
                'attentionFocus'
            )

        );

    }

    return view(
        'admin.procurement-review.index',
        compact(
            'risRecords',
            'filter',
            'search',
            'submittedDate',
            'urgencyFilter',
            'pendingRis',
            'revisionRis',
            'allRis',
            'pendingRisAmount',
            'revisionRisAmount',
            'allRisAmount',
            'attentionFocus'
        )
    );
}

    public function exportProcurementRisPdf(Request $request)
    {
        $filter = strtolower((string) $request->query('filter', 'pending'));
        $search = trim((string) $request->query('search', ''));
        $submittedDate = $this->normalizeRisSubmittedDateQuery($request);
        $urgencyFilter = RisWorkflow::urgencyFilter($request->query('urgency'));

        if ($filter === 'accepted') {
            $filter = 'all';
        }

        if (! in_array($filter, ['pending', 'revision', 'all'], true)) {
            $filter = 'pending';
        }

        $query = $this->procurementReviewIndexQuery();
        $this->applyProcurementReviewStatusFilter($query, $filter);
        RisWorkflow::applyUrgencyFilter($query, $urgencyFilter);

        if ($search !== '') {
            $nameIds = RisWorkflow::userIdsMatchingName($search);
            $query->where(function ($searchQuery) use ($search, $nameIds) {
                $searchQuery
                    ->where('requisition_issue_slip_table.ris_form_number', 'like', '%'.$search.'%')
                    ->orWhereIn('requisition_issue_slip_table.ris_created_by', $nameIds)
                    ->orWhereIn('requisition_issue_slip_table.ris_submitted_by', $nameIds)
                    ->orWhere('equipment_table.equipment_name', 'like', '%'.$search.'%')
                    ->orWhere('reports_table.report_unlisted_equipment_name', 'like', '%'.$search.'%')
                    ->orWhere('requisition_issue_slip_table.ris_status', 'like', '%'.$search.'%')
                    ->orWhere('requisition_issue_slip_table.ris_manual_title', 'like', '%'.$search.'%');

                if (Schema::hasColumn('requisition_issue_slip_table', 'ris_request_no')) {
                    $searchQuery->orWhere('requisition_issue_slip_table.ris_request_no', 'like', '%'.$search.'%');
                }
            });
        }

        $this->applyRisSubmittedDateFilter($query, $submittedDate);

        $query = RisWorkflow::orderUrgentFirst($query);
        $query = $filter === 'pending'
            ? $this->applyRisStackOrder($query)
            : $this->applyRisLatestActivityOrder($query);

        $rows = $query->limit(1000)->get()->map(function ($ris) {
            $purpose = trim((string) ($ris->ris_purpose_description ?? ''));
            if ($purpose === '') {
                $purpose = trim((string) ($ris->ris_manual_description ?? ''));
            }
            if ($purpose === '') {
                $purpose = RisWorkflow::requestTypeLabel($ris);
            }

            $rawDate = $ris->ris_submitted_at ?? $ris->ris_requested_by_date ?? null;
            $status = (string) ($ris->ris_status ?? '');
            if (in_array($status, RisWorkflow::incomingStatuses(), true)) {
                $status = 'Pending';
            }

            return [
                'reference' => RisWorkflow::formNumber($ris),
                'purpose' => $purpose,
                'equipment' => RisWorkflow::sourceLabel($ris),
                'requested_by' => RisWorkflow::requesterName($ris),
                'date' => $rawDate ? \Carbon\Carbon::parse($rawDate)->format('M j, Y') : '—',
                'status' => $status !== '' ? $status : '—',
                'amount' => number_format((float) ($ris->ris_calculated_total ?? 0), 2),
            ];
        })->all();

        $title = match ($filter) {
            'all' => 'RIS — All',
            'revision' => 'RIS — Returned for Revision',
            default => 'RIS — Pending Accept',
        };

        return $this->downloadAdminRisTablePdf(
            $title,
            $rows,
            'ris-'.$filter.'-'.now()->format('Ymd-His').'.pdf'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Digital Signatures
    |--------------------------------------------------------------------------
    */

    public function signRis(Request $request)
{
    // Retired: Canvass Review now handles both one-step Direct Approval (within budget)
    // and Forward to President (above budget). Redirect cleanly so old links/bookmarks never 404.
    return redirect()->to(AdminPortal::route('canvass-review.index'));

    // Accepted RIS (Forward / Direct Approve / Return) plus
    // President-approved (Issued by) and President-rejected (return for revision).

    $hasExplicitFilter = $request->query->has('filter');
    $filter = strtolower(trim((string) $request->query('filter', '')));
    $search = trim($request->query('search', ''));
    $submittedDate = $this->normalizeRisSubmittedDateQuery($request);
    $urgencyFilter = RisWorkflow::urgencyFilter($request->query('urgency'));

    // Legacy "pending" tab removed from UI — keep as combined-action alias for reminders.
    if (! in_array($filter, ['all', 'pending', 'for_decision', 'for_cosign', 'cosigned', 'president_rejected'], true)) {
        $filter = '';
        $hasExplicitFilter = false;
    }

    // Daily reminder focus: combined Needs decision + Awaiting Issued by.
    $focus = (string) $request->query('focus', '');
    $focusMeta = $focus === AdminAttentionSummary::FOCUS_AWAITING_COSIGN
        ? AdminAttentionSummary::focusMeta($focus)
        : null;
    if ($focusMeta === null) {
        $focus = '';
    } else {
        $filter = 'pending';
        $hasExplicitFilter = true;
    }

        $releasedJoin = DB::raw('(
        SELECT DISTINCT approval_log_reference_id AS released_ris_id
        FROM approval_logs_table
        WHERE approval_log_reference_type = "RIS"
          AND (
                approval_log_approval_status = "Co-signed"
             OR approval_log_level = "Admin Co-sign"
          )
    ) as ris_released');

    $baseQuery = DB::table('requisition_issue_slip_table')
        ->leftJoin(
            'procurement_requests_table',
            'requisition_issue_slip_table.ris_procurement_request_id',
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
            'equipment_table',
            'reports_table.report_equipment_id',
            '=',
            'equipment_table.equipment_id'
        )
        ->leftJoin(
            DB::raw('(SELECT ris_id, SUM(CASE WHEN COALESCE(ris_total_amount, 0) > 0 THEN ris_total_amount ELSE COALESCE(ris_quantity_requested, 0) * COALESCE(ris_unit_cost, 0) END) as ris_calculated_total FROM requisition_issue_slip_items_table GROUP BY ris_id) as ris_items_sum'),
            'requisition_issue_slip_table.ris_id',
            '=',
            'ris_items_sum.ris_id'
        )
        ->leftJoin(
            DB::raw('(SELECT ris_id, GROUP_CONCAT(COALESCE(ris_item_name_description, "N/A") SEPARATOR ", ") as ris_item_names FROM requisition_issue_slip_items_table GROUP BY ris_id) as ris_items_names'),
            'requisition_issue_slip_table.ris_id',
            '=',
            'ris_items_names.ris_id'
        )
        ->leftJoin($releasedJoin, 'requisition_issue_slip_table.ris_id', '=', 'ris_released.released_ris_id')
        ->select(
            'requisition_issue_slip_table.*',
            'procurement_requests_table.procurement_request_id',
            'reports_table.report_id',
            'reports_table.report_unlisted_equipment_name',
            'equipment_table.equipment_name',
            'ris_items_sum.ris_calculated_total',
            'ris_items_names.ris_item_names',
            'ris_released.released_ris_id'
        )
        ->where(function ($q) {
            $q->where('requisition_issue_slip_table.ris_status', 'Accepted')
            ->orWhere('requisition_issue_slip_table.ris_status', RisWorkflow::FORWARDED)
            ->orWhere('requisition_issue_slip_table.ris_status', RisWorkflow::DIRECTLY_APPROVED)
            ->orWhere(function ($approved) {
                $approved->where('requisition_issue_slip_table.ris_status', 'Approved by the President')
                    ->whereNotNull('requisition_issue_slip_table.ris_approved_by_signature')
                    ->whereRaw('TRIM(requisition_issue_slip_table.ris_approved_by_signature) != ""');
            })
            ->orWhere(function ($legacy) {
                $legacy->where('requisition_issue_slip_table.ris_status', 'Approved')
                    ->whereNotNull('requisition_issue_slip_table.ris_approved_by_signature')
                    ->where('requisition_issue_slip_table.ris_approved_by_signature', 'like', 'data:image%');
            })
            ->orWhereIn('requisition_issue_slip_table.ris_status', [
                'Rejected by President',
                'Rejected by the President',
                RisWorkflow::RETURNED_BY_PRESIDENT,
                RisWorkflow::PRESIDENT_REVISION,
            ]);
        });

    $acceptedQuery = function ($query) {
        $query->where('requisition_issue_slip_table.ris_status', 'Accepted');
    };

    $presidentApprovedQuery = function ($query) {
        $query->where(function ($approved) {
            $approved->where('requisition_issue_slip_table.ris_status', 'Approved by the President')
                ->whereNotNull('requisition_issue_slip_table.ris_approved_by_signature')
                ->whereRaw('TRIM(requisition_issue_slip_table.ris_approved_by_signature) != ""');
        })->orWhere(function ($legacy) {
            $legacy->where('requisition_issue_slip_table.ris_status', 'Approved')
                ->whereNotNull('requisition_issue_slip_table.ris_approved_by_signature')
                ->where('requisition_issue_slip_table.ris_approved_by_signature', 'like', 'data:image%');
        });
    };

    $awaitingQuery = function ($query) use ($presidentApprovedQuery) {
        $query->where($presidentApprovedQuery)
            ->where(function ($unsigned) {
                $unsigned->whereNull('requisition_issue_slip_table.ris_issued_by_signature')
                    ->orWhereRaw('TRIM(requisition_issue_slip_table.ris_issued_by_signature) = ""');
            });
    };

    $pendingActionQuery = function ($query) {
        AdminAttentionSummary::scopeAwaitingCosign($query, 'requisition_issue_slip_table.');
    };

    $returnedQuery = function ($query) use ($presidentApprovedQuery) {
        $query->where($presidentApprovedQuery)
            ->whereNotNull('requisition_issue_slip_table.ris_issued_by_signature')
            ->whereRaw('TRIM(requisition_issue_slip_table.ris_issued_by_signature) != ""');
    };

    $presidentRejectedQuery = function ($query) {
        $query->whereIn('requisition_issue_slip_table.ris_status', [
            'Rejected by President',
            'Rejected by the President',
            RisWorkflow::RETURNED_BY_PRESIDENT,
            RisWorkflow::PRESIDENT_REVISION,
        ]);
    };

    $forDecisionCount = (clone $baseQuery)->where($acceptedQuery)->count();
    $forCosignCount = (clone $baseQuery)->where($awaitingQuery)->count();
    $pendingActionCount = $forDecisionCount + $forCosignCount;
    $cosignedCount = (clone $baseQuery)->where($returnedQuery)->count();
    $presidentRejectedCount = (clone $baseQuery)->where($presidentRejectedQuery)->count();
    $allCount = (clone $baseQuery)->count();

    $forDecisionAmount = (clone $baseQuery)->where($acceptedQuery)->sum('ris_items_sum.ris_calculated_total');
    $forCosignAmount = (clone $baseQuery)->where($awaitingQuery)->sum('ris_items_sum.ris_calculated_total');
    $pendingActionAmount = (float) $forDecisionAmount + (float) $forCosignAmount;
    $cosignedAmount = (clone $baseQuery)->where($returnedQuery)->sum('ris_items_sum.ris_calculated_total');
    $presidentRejectedAmount = (clone $baseQuery)->where($presidentRejectedQuery)->sum('ris_items_sum.ris_calculated_total');
    $allAmount = (clone $baseQuery)->sum('ris_items_sum.ris_calculated_total');

    // Landing default stays on Reviewed RIS. Awaiting Issued by is its own phase tab.
    // Legacy filter=pending without focus also uses this cascade.
    if (
        $focus === ''
        && (
            ! $hasExplicitFilter
            || $filter === ''
            || $filter === 'pending'
        )
    ) {
        $filter = $forDecisionCount > 0 ? 'for_decision' : 'all';
    } elseif ($filter === '') {
        $filter = 'for_decision';
    }

    $query = clone $baseQuery;
    $recordRisId = max(0, (int) $request->query('ris', 0));

    if ($recordRisId > 0) {
        if (!(clone $baseQuery)->where('requisition_issue_slip_table.ris_id', $recordRisId)->exists()) {
            return redirect(AdminPortal::route('procurement-review', ['ris' => $recordRisId]));
        }
        $query->where('requisition_issue_slip_table.ris_id', $recordRisId);
        $search = '';
    } elseif ($filter === 'pending') {
        $query->where($pendingActionQuery);
    } elseif ($filter === 'for_decision') {
        $query->where($acceptedQuery);
    } elseif ($filter === 'for_cosign') {
        $query->where($awaitingQuery);
    } elseif ($filter === 'cosigned') {
        $query->where($returnedQuery);
    } elseif ($filter === 'president_rejected') {
        $query->where($presidentRejectedQuery);
    }


    // =====================================================
    // SEARCH
    // =====================================================

    if ($search !== '') {

        $query->where(function ($searchQuery) use ($search) {

            $searchQuery

                ->where(
                    'requisition_issue_slip_table.ris_form_number',
                    'like',
                    '%' . $search . '%'
                )
                ->orWhere(
                    'requisition_issue_slip_table.ris_requested_by_signature',
                    'like',
                    '%' . $search . '%'
                )
                ->orWhereIn('requisition_issue_slip_table.ris_created_by', RisWorkflow::userIdsMatchingName($search))
                ->orWhere(
                    'requisition_issue_slip_table.ris_manual_title',
                    'like',
                    '%' . $search . '%'
                )
                ->orWhere(
                    'equipment_table.equipment_name',
                    'like',
                    '%' . $search . '%'
                )
                ->orWhere(
                    'reports_table.report_unlisted_equipment_name',
                    'like',
                    '%' . $search . '%'
                )
                ->orWhere(
                    'requisition_issue_slip_table.ris_purpose_description',
                    'like',
                    '%' . $search . '%'
                );

            if (Schema::hasColumn('requisition_issue_slip_table', 'ris_request_no')) {
                $searchQuery->orWhere(
                    'requisition_issue_slip_table.ris_request_no',
                    'like',
                    '%' . $search . '%'
                );
            }

        });
    }

    if ($recordRisId === 0) {
        $this->applyRisSubmittedDateFilter($query, $submittedDate);
        RisWorkflow::applyUrgencyFilter($query, $urgencyFilter);
    }


    // =====================================================
    // SORTING — urgent first; pending signature queue = oldest waiting
    // =====================================================

    $signableRisRecords = RisWorkflow::orderUrgentFirst($query);
    $signableRisRecords = ($filter === 'pending' || $focus === AdminAttentionSummary::FOCUS_AWAITING_COSIGN)
        ? $this->applyRisOldestWaitingOrder($signableRisRecords)
        : $this->applyRisLatestActivityOrder($signableRisRecords);

    $signableRisRecords = $signableRisRecords
        ->paginate(8)

        ->appends(array_filter([
            'filter' => $filter,
            'focus' => $focus,
            'search' => $search,
            'submitted' => $submittedDate,
            'urgency' => $urgencyFilter,
            'ris' => $recordRisId ?: '',
        ], fn ($value) => $value !== null && $value !== ''));

    $this->attachRisSupportingDocuments($signableRisRecords);
    $this->attachRisEquipmentItems($signableRisRecords);
    $this->attachRisPresidentRemarks($signableRisRecords);

    $visibleRisIds = $signableRisRecords->getCollection()->pluck('ris_id')->all();
    foreach ($signableRisRecords->getCollection() as $rec) {
        if (RisWorkflow::needsSignDecision($rec) || RisWorkflow::needsAdminIssuedBy($rec)) {
            \App\Support\CanvassWorkflow::ensureAtpDraftsForApprovedRis((int) $rec->ris_id);
        }
    }
    $sheetItemsByRis = RisWorkflow::sheetItemsByRisIds($visibleRisIds);
    $linkedAtpsByRis = \App\Support\CanvassWorkflow::linkedAtpsByRisIds($visibleRisIds);
    $linkedCanvassByRis = (Schema::hasTable('canvass_table') && $visibleRisIds !== [])
        ? DB::table('canvass_table')
            ->whereIn('canvass_ris_id', $visibleRisIds)
            ->get(['canvass_id', 'canvass_number', 'canvass_ris_id'])
            ->keyBy('canvass_ris_id')
        : collect();
    foreach ($signableRisRecords->getCollection() as $rec) {
        $rec->risItems = $sheetItemsByRis->get((int) $rec->ris_id, collect())->values();
        $rec->linkedAtps = $linkedAtpsByRis->get((int) $rec->ris_id, collect())->values();
        $rec->linkedCanvass = $linkedCanvassByRis->get((int) $rec->ris_id);
    }

    if ($recordRisId > 0) {
        $attentionFocus = \App\Support\RecordFocus::ris($recordRisId, AdminPortal::route('digital-signatures.sign-ris'));
        $filter = 'focus';
    } else {
        $attentionFocus = $focusMeta === null ? null : $focusMeta + [
            'key' => $focus,
            'clear_url' => AdminPortal::route('digital-signatures.sign-ris', array_filter(['filter' => $filter, 'search' => $search, 'urgency' => $urgencyFilter])),
        ];
    }


    // =====================================================
    // RETURN VIEW
    // =====================================================

    if ($request->ajax() || $request->header('X-Requested-With') === 'XMLHttpRequest') {

        if ($request->boolean('table_only')) {
            return view(
                'admin.digital-signatures._sign-ris-quick-access',
                compact('signableRisRecords', 'filter', 'search')
            );
        }

        return view(
            'admin.digital-signatures._sign-ris-content',
            compact(
                'signableRisRecords',
                'filter',
                'search',
                'submittedDate',
                'urgencyFilter',
                'pendingActionCount',
                'forDecisionCount',
                'forCosignCount',
                'cosignedCount',
                'presidentRejectedCount',
                'allCount',
                'pendingActionAmount',
                'forDecisionAmount',
                'forCosignAmount',
                'cosignedAmount',
                'presidentRejectedAmount',
                'allAmount',
                'attentionFocus'
            )

        );

    }

    return view(
        'admin.digital-signatures.sign-ris',
        compact(
            'signableRisRecords',
            'filter',
            'search',
            'submittedDate',
            'urgencyFilter',
            'pendingActionCount',
            'forDecisionCount',
            'forCosignCount',
            'cosignedCount',
            'presidentRejectedCount',
            'allCount',
            'pendingActionAmount',
            'forDecisionAmount',
            'forCosignAmount',
            'cosignedAmount',
            'presidentRejectedAmount',
            'allAmount',
            'attentionFocus'
        )
    );
}

    public function signatureHistory(Request $request): View
    {
        // =====================================================
        // SIGNATURE HISTORY
        // Log of identifiable RIS forms, including incomplete
        // and still-in-progress records. Use the filter chips
        // to narrow by outcome.
        // =====================================================

        // Get search value (default empty).
        $search = trim($request->query('search', ''));
        $filter = strtolower($request->query('filter', 'all'));
        $document = strtolower($request->query('doc', 'ris'));
        $submittedDate = $this->normalizeRisSubmittedDateQuery($request);

        if (! in_array($document, ['ris', 'atp', 'rfc'], true)) {
            $document = 'ris';
        }

        if (!in_array($filter, ['all', 'direct_approved', 'president_approved', 'president_rejected', 'amend'], true)) {
            $filter = 'all';
        }

        if ($document !== 'ris') {
            return $this->signatureDocumentHistory($request, $document, $search, $submittedDate);
        }


        // =====================================================
        // BASE QUERY - Identifiable RIS forms
        // =====================================================

        $baseQuery = DB::table('requisition_issue_slip_table')

            ->leftJoin(
                'procurement_requests_table',
                'requisition_issue_slip_table.ris_procurement_request_id',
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
                'equipment_table',
                'reports_table.report_equipment_id',
                '=',
                'equipment_table.equipment_id'
            )

            // LEFT JOIN RIS ITEMS SUBQUERY - computed total
            ->leftJoin(
                DB::raw('(SELECT ris_id, SUM(COALESCE(ris_total_amount, 0)) as ris_calculated_total FROM requisition_issue_slip_items_table GROUP BY ris_id) as ris_items_sum'),
                'requisition_issue_slip_table.ris_id',
                '=',
                'ris_items_sum.ris_id'
            )

            // LEFT JOIN RIS ITEMS SUBQUERY - concatenated item names
            ->leftJoin(
                DB::raw('(SELECT ris_id, GROUP_CONCAT(COALESCE(ris_item_name_description, "N/A") SEPARATOR ", ") as ris_item_names FROM requisition_issue_slip_items_table GROUP BY ris_id) as ris_items_names'),
                'requisition_issue_slip_table.ris_id',
                '=',
                'ris_items_names.ris_id'
            )
            ->leftJoin($this->risReleasedJoin(), 'requisition_issue_slip_table.ris_id', '=', 'ris_released.released_ris_id')

            ->select(
                'requisition_issue_slip_table.*',
                'procurement_requests_table.procurement_request_id',
                'reports_table.report_id',
                'reports_table.report_unlisted_equipment_name',
                'equipment_table.equipment_name',
                'ris_items_sum.ris_calculated_total',
                'ris_items_names.ris_item_names',
                'ris_released.released_ris_id'
            )

            // Only RIS forms that have been submitted
            ->whereNotNull(
                'requisition_issue_slip_table.ris_requested_by_date'
            )

            ->whereNotIn(
                'requisition_issue_slip_table.ris_status',
                array_merge(['Draft'], $this->adminReviewableStatuses())
            );


        // Card counts use the same scopes as the filter chips.
        $allCount = (clone $baseQuery)->count();
        $directApprovedCount = $this->applyRisAdminApprovedScope(clone $baseQuery)->count();
        $presidentApprovedCount = $this->applyRisPresidentApprovedScope(clone $baseQuery)->count();
        $presidentRejectedCount = $this->applyRisPresidentRejectedScope(clone $baseQuery)->count();
        $amendedCount = (clone $baseQuery)
            ->whereIn('requisition_issue_slip_table.ris_status', [
                RisWorkflow::MINOR_REVISION,
                RisWorkflow::PRESIDENT_REVISION,
                'Rejected',
            ])
            ->count();


        // =====================================================
        // TABLE QUERY
        // =====================================================

        $query = clone $baseQuery;

        if ($filter === 'direct_approved') {
            $this->applyRisAdminApprovedScope($query);
        } elseif ($filter === 'president_approved') {
            $this->applyRisPresidentApprovedScope($query);
        } elseif ($filter === 'president_rejected') {
            $this->applyRisPresidentRejectedScope($query);
        } elseif ($filter === 'amend') {
            $query->whereIn('requisition_issue_slip_table.ris_status', [
                RisWorkflow::MINOR_REVISION,
                RisWorkflow::PRESIDENT_REVISION,
                'Rejected',
            ]);
        }

        $this->applyRisSubmittedDateFilter($query, $submittedDate);

        // =====================================================
        // SEARCH
        // =====================================================

        if ($search !== '') {

            $query->where(function ($searchQuery) use ($search) {

                $searchQuery
                    ->where(
                        'requisition_issue_slip_table.ris_form_number',
                        'like',
                        '%' . $search . '%'
                    )
                    ->orWhere(
                        'requisition_issue_slip_table.ris_requested_by_signature',
                        'like',
                        '%' . $search . '%'
                    )
                    ->orWhereIn('requisition_issue_slip_table.ris_created_by', RisWorkflow::userIdsMatchingName($search))
                    ->orWhere(
                        'requisition_issue_slip_table.ris_manual_title',
                        'like',
                        '%' . $search . '%'
                    )
                    ->orWhere(
                        'equipment_table.equipment_name',
                        'like',
                        '%' . $search . '%'
                    )
                    ->orWhere(
                        'reports_table.report_unlisted_equipment_name',
                        'like',
                        '%' . $search . '%'
                    )
                    ->orWhere(
                        'requisition_issue_slip_table.ris_issued_by_signature',
                        'like',
                        '%' . $search . '%'
                    )
                    ->orWhere(
                        'requisition_issue_slip_table.ris_purpose_description',
                        'like',
                        '%' . $search . '%'
                    );

                if (Schema::hasColumn('requisition_issue_slip_table', 'ris_request_no')) {
                    $searchQuery->orWhere(
                        'requisition_issue_slip_table.ris_request_no',
                        'like',
                        '%' . $search . '%'
                    );
                }

            });
        }


        // =====================================================
        // SORTING — latest activity / date first (LIFO)
        // =====================================================

        $signatureHistory = $this->applyRisLatestActivityOrder($query)

            ->paginate(8)

            ->appends(array_filter([
                'search' => $search,
                'filter' => $filter,
                'submitted' => $submittedDate !== '' ? $submittedDate : null,
            ]));

        $this->attachRisSupportingDocuments($signatureHistory);
        $this->attachRisEquipmentItems($signatureHistory);

        // =====================================================
        // RETURN VIEW
        // =====================================================

        // AJAX requests return only the content partial
        if ($request->ajax() || $request->header('X-Requested-With') === 'XMLHttpRequest') {

            if ($request->boolean('table_only')) {
                return view(
                    'admin.digital-signatures._signature-history-quick-access',
                    compact('signatureHistory', 'search', 'filter', 'submittedDate')
                );
            }

            return view(
                'admin.digital-signatures._signature-history-content',
                compact(
                    'signatureHistory',
                    'search',
                    'filter',
                    'document',
                    'submittedDate',
                    'allCount',
                    'directApprovedCount',
                    'presidentApprovedCount',
                    'presidentRejectedCount',
                    'amendedCount'
                )
            );

        }

        return view(
            'admin.digital-signatures.signature-history',
            compact(
                'signatureHistory',
                'search',
                'filter',
                'document',
                'submittedDate',
                'allCount',
                'directApprovedCount',
                'presidentApprovedCount',
                'presidentRejectedCount',
                'amendedCount'
            )
        );
    }

    /**
     * Signed or decided ATP, RFC, and DV records for Signature History.
     */
    private function signatureDocumentHistory(Request $request, string $document, string $search, string $submittedDate = ''): View
    {
        $records = match ($document) {
            'atp' => $this->signatureAtpHistory($search, $submittedDate),
            'rfc' => $this->signatureRfcHistory($search, $submittedDate),
            default => $this->signatureDvHistory($search, $submittedDate),
        };

        $page = max(1, (int) $request->query('page', 1));
        $slice = $records->slice(($page - 1) * 10, 10)->values();
        $signatureHistory = new \Illuminate\Pagination\LengthAwarePaginator(
            $slice,
            $records->count(),
            10,
            $page,
            ['path' => $request->url(), 'query' => array_filter([
                'doc' => $document,
                'search' => $search !== '' ? $search : null,
                'submitted' => $submittedDate !== '' ? $submittedDate : null,
            ])]
        );

        $view = ($request->ajax() || $request->header('X-Requested-With') === 'XMLHttpRequest')
            ? 'admin.digital-signatures._signature-history-content'
            : 'admin.digital-signatures.signature-history';

        return view($view, [
            'signatureHistory' => $signatureHistory,
            'search' => $search,
            'filter' => 'all',
            'document' => $document,
            'submittedDate' => $submittedDate,
            'documentRows' => true,
        ]);
    }

    private function signatureAtpHistory(string $search, string $submittedDate = ''): \Illuminate\Support\Collection
    {
        if (! Schema::hasTable('authority_to_purchase_table')) {
            return collect();
        }

        $query = DB::table('authority_to_purchase_table')
            ->leftJoin('suppliers_table', 'authority_to_purchase_table.authority_purchase_supplier_id', '=', 'suppliers_table.supplier_id')
            ->leftJoin('physical_suppliers_table', 'suppliers_table.supplier_id', '=', 'physical_suppliers_table.supplier_id')
            ->leftJoin('online_suppliers_table', 'suppliers_table.supplier_id', '=', 'online_suppliers_table.supplier_id')
            ->when(Schema::hasColumn('authority_to_purchase_table', 'authority_purchase_is_archived'), function ($query) {
                $query->where(function ($q) {
                    $q->whereNull('authority_to_purchase_table.authority_purchase_is_archived')
                        ->orWhere('authority_to_purchase_table.authority_purchase_is_archived', 0);
                });
            })
            ->where(function ($q) {
                $q->where('authority_to_purchase_table.authority_purchase_status', 'Approved')
                    ->orWhere(function ($sentBack) {
                        $sentBack->whereNotNull('authority_to_purchase_table.authority_purchase_rejection_reason')
                            ->where('authority_to_purchase_table.authority_purchase_rejection_reason', '!=', '');
                    });
            });

        if (Schema::hasTable('authority_to_purchase_items_table')) {
            $totals = DB::table('authority_to_purchase_items_table')
                ->select('authority_purchase_id', DB::raw('SUM(atp_amount) as atp_total'))
                ->groupBy('authority_purchase_id');
            $query->leftJoinSub($totals, 'atp_totals', function ($join) {
                $join->on('atp_totals.authority_purchase_id', '=', 'authority_to_purchase_table.authority_purchase_id');
            });
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($q) use ($like) {
                $q->where('authority_to_purchase_table.authority_purchase_form_number', 'like', $like)
                    ->orWhere('physical_suppliers_table.company_name', 'like', $like)
                    ->orWhere('online_suppliers_table.shop_name', 'like', $like);
                if (Schema::hasColumn('authority_to_purchase_table', 'authority_purchase_request_no')) {
                    $q->orWhere('authority_to_purchase_table.authority_purchase_request_no', 'like', $like);
                }
            });
        }

        if ($submittedDate !== '' && Schema::hasColumn('authority_to_purchase_table', 'authority_purchase_submitted_at')) {
            $query->whereDate('authority_to_purchase_table.authority_purchase_submitted_at', $submittedDate);
        } elseif ($submittedDate !== '') {
            $query->whereDate('authority_to_purchase_table.authority_purchase_updated_at', $submittedDate);
        }

        return $query
            ->orderByDesc('authority_to_purchase_table.authority_purchase_updated_at')
            ->orderByDesc('authority_to_purchase_table.authority_purchase_id')
            ->get()
            ->map(function ($row) {
                $supplier = trim((string) ($row->company_name ?: $row->shop_name ?: ''));
                $sentBack = trim((string) ($row->authority_purchase_rejection_reason ?? '')) !== ''
                    && ($row->authority_purchase_status ?? '') !== 'Approved';

                return (object) [
                    'number' => $row->authority_purchase_form_number ?: 'ATP #'.$row->authority_purchase_id,
                    'request_no' => $row->authority_purchase_request_no ?? null,
                    'detail' => $supplier !== '' ? $supplier : 'Authority to Purchase',
                    'status' => $sentBack ? 'Sent back' : 'Approved',
                    'amount' => (float) ($row->atp_total ?? 0),
                    'decided_at' => $row->authority_purchase_updated_at,
                    'url' => \App\Support\AdminPortal::has('atp.show')
                        ? \App\Support\AdminPortal::route('atp.show', $row->authority_purchase_id)
                        : null,
                ];
            });
    }

    private function signatureRfcHistory(string $search, string $submittedDate = ''): \Illuminate\Support\Collection
    {
        if (! Schema::hasTable('request_check_table')) {
            return collect();
        }

        $query = DB::table('request_check_table')
            ->where(function ($q) {
                $q->whereNotNull('request_check_approved_at')
                    ->orWhereIn('request_check_status', ['Approved', 'Rejected', 'Minor Revision']);
            });

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($q) use ($like) {
                $q->where('request_check_form_number', 'like', $like)
                    ->orWhere('request_check_payee', 'like', $like);
                if (Schema::hasColumn('request_check_table', 'request_check_request_no')) {
                    $q->orWhere('request_check_request_no', 'like', $like);
                }
            });
        }

        if ($submittedDate !== '') {
            if (Schema::hasColumn('request_check_table', 'request_check_submitted_at')
                && Schema::hasColumn('request_check_table', 'request_check_date')) {
                $query->whereRaw(
                    'DATE(COALESCE(request_check_submitted_at, request_check_date)) = ?',
                    [$submittedDate]
                );
            } elseif (Schema::hasColumn('request_check_table', 'request_check_submitted_at')) {
                $query->whereDate('request_check_submitted_at', $submittedDate);
            } elseif (Schema::hasColumn('request_check_table', 'request_check_date')) {
                $query->whereDate('request_check_date', $submittedDate);
            } else {
                $query->whereDate('request_check_updated_at', $submittedDate);
            }
        }

        return $query
            ->orderByDesc('request_check_updated_at')
            ->orderByDesc('request_check_id')
            ->get()
            ->map(function ($row) {
                return (object) [
                    'number' => $row->request_check_form_number ?: 'RFC #'.$row->request_check_id,
                    'request_no' => $row->request_check_request_no ?? null,
                    'detail' => trim((string) ($row->request_check_payee ?? '')) ?: 'Request for Check',
                    'status' => (string) ($row->request_check_status ?? ''),
                    'amount' => (float) ($row->request_check_amount_figures ?? 0),
                    'decided_at' => $row->request_check_approved_at ?: $row->request_check_updated_at,
                    'url' => \App\Support\AdminPortal::has('rfc.show')
                        ? \App\Support\AdminPortal::route('rfc.show', $row->request_check_id)
                        : null,
                ];
            });
    }

    private function signatureDvHistory(string $search, string $submittedDate = ''): \Illuminate\Support\Collection
    {
        if (! Schema::hasTable('disbursement_vouchers_table')) {
            return collect();
        }

        $query = DB::table('disbursement_vouchers_table')
            ->whereIn('dv_status', ['Approved', 'With President', 'President Approved', 'Check Released', 'Check Collected', 'Revision']);

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($q) use ($like) {
                $q->where('dv_form_number', 'like', $like)
                    ->orWhere('dv_payee', 'like', $like);
                if (Schema::hasColumn('disbursement_vouchers_table', 'dv_request_no')) {
                    $q->orWhere('dv_request_no', 'like', $like);
                }
            });
        }

        if ($submittedDate !== '' && Schema::hasColumn('disbursement_vouchers_table', 'dv_submitted_at')) {
            $query->whereDate('dv_submitted_at', $submittedDate);
        } elseif ($submittedDate !== '' && Schema::hasColumn('disbursement_vouchers_table', 'dv_updated_at')) {
            $query->whereDate('dv_updated_at', $submittedDate);
        }

        return $query
            ->orderByDesc('updated_at')
            ->orderByDesc('dv_id')
            ->get()
            ->map(function ($row) {
                return (object) [
                    'number' => $row->dv_form_number ?: 'DV #'.$row->dv_id,
                    'request_no' => $row->dv_request_no ?? null,
                    'detail' => trim((string) ($row->dv_payee ?? '')) ?: 'Disbursement Voucher',
                    'status' => (string) ($row->dv_status ?? ''),
                    'amount' => (float) ($row->dv_amount ?? 0),
                    'decided_at' => $row->dv_approved_at ?: $row->updated_at,
                    'url' => \App\Support\AdminPortal::has('dv.show')
                        ? \App\Support\AdminPortal::route('dv.show', $row->dv_id)
                        : null,
                ];
            });
    }

    // =====================================================
    // ADMIN RIS CO-SIGN WITH DIGITAL SIGNATURE
    // =====================================================

    public function decideRis(Request $request)
    {
        $targetId = $request->input('target_id');
        $decision = $request->input('decision', 'Approved');
        $adminName = $request->input('admin_name', $request->input('ris_issued_by'));
        $adminDate = $request->input('admin_date', $request->input('ris_issued_by_date'));

        // Basic validation
        if (empty($targetId) || !in_array($decision, ['Approved', 'Rejected'], true)) {
            return back()->with('error', 'Invalid RIS decision payload.');
        }

        // Validate admin name and date
        if (empty(trim($adminName ?? ''))) {
            return back()->with('error', 'Please provide your name to co-sign the RIS.');
        }

        if (empty($adminDate)) {
            return back()->with('error', 'Please provide the date to co-sign the RIS.');
        }

        $target = DB::table('requisition_issue_slip_table')
            ->where('ris_id', $targetId)
            ->first();

        if (!$target) {
            return back()->with('error', 'RIS not found.');
        }

        if (!RisWorkflow::isPresidentApproved($target)) {
            return back()->with('error', 'Only RIS records approved by the President can be signed (Issued by) by Administrator.');
        }

        if (RisWorkflow::hasIssuedBy($target)) {
            return back()->with('error', 'This RIS has already been signed by Administrator.');
        }

        $issuedDate = $this->parseFlexibleDate((string) $adminDate) ?: $adminDate;

        $updateValues = [
            'ris_status' => 'Approved by the President',
        ];

        if ($decision === 'Approved') {
            $issuedSignature = $this->resolveIssuedBySignature($request, trim($adminName));
            if (!RisWorkflow::isDrawnSignature($issuedSignature)) {
                return back()->with('error', 'Please add your Issued by signature before continuing.');
            }

            $updateValues['ris_issued_by_signature'] = $issuedSignature;
            $updateValues['ris_issued_by_date'] = $issuedDate;
        } else {
            return back()->with('error', 'Only signing Issued by is supported here.');
        }

        DB::table('requisition_issue_slip_table')
            ->where('ris_id', $targetId)
            ->update($updateValues);

        // Log the activity to approval logs
        try {
            DB::table('approval_logs_table')->insert([
                'approval_log_reference_type' => 'RIS',
                'approval_log_reference_id' => (int) $targetId,
                'approval_log_level' => 'Admin Co-sign',
                'approval_log_approved_by' => Auth::id(),
                'approval_log_approval_status' => 'Co-signed',
                'approval_log_approval_remarks' => 'RIS signed (Issued by) by ' . trim($adminName) . ' after President approval and returned to Purchaser.',
                'approval_log_approved_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // ignore logging failures
        }

        $ownerPurchaserId = RisWorkflow::ownerPurchaserId($target);
        if (
            $ownerPurchaserId > 0
            && Schema::hasColumn('requisition_issue_slip_table', 'ris_submitted_by')
            && (int) ($target->ris_submitted_by ?? 0) !== $ownerPurchaserId
        ) {
            DB::table('requisition_issue_slip_table')
                ->where('ris_id', $targetId)
                ->update(['ris_submitted_by' => $ownerPurchaserId]);
        }

        $atpSignerName = trim((string) $request->input('atp_authorized_by_name', '')) ?: trim($adminName);
        $autoAtpIds = \App\Support\CanvassWorkflow::approveLinkedAtpsForRis(
            (int) $targetId,
            $issuedSignature ?? null,
            $atpSignerName,
            (int) Auth::id()
        );
        \App\Support\CanvassWorkflow::syncStatusFromRis((int) $targetId, RisWorkflow::PRESIDENT_APPROVED);

        if ($ownerPurchaserId > 0) {
            $atpSuffix = count($autoAtpIds) > 0
                ? ' '.count($autoAtpIds).' approved ATP(s) are ready for Payment Method & RFC.'
                : ' You may create an ATP.';
            WorkflowNotifier::toUser(
                $ownerPurchaserId,
                WorkflowNotifier::ROLE_PURCHASER,
                'RIS approved',
                RisWorkflow::formNumber($target).' was approved.'.$atpSuffix,
                'ris_approved',
                'RIS',
                (int) $targetId,
                count($autoAtpIds) > 0 ? '/purchaser/authority-to-purchase' : '/purchaser/ris'
            );
        }

        return redirect()
            ->to(AdminPortal::route('digital-signatures.sign-ris'))
            ->with('success', 'Successfully sent to ' . WorkflowNotifier::recipientName($ownerPurchaserId, 'the Purchaser') . '.');
    }

    public function reopenRisCanvass(Request $request, $risId)
    {
        abort_unless(AdminPortal::canActOnRis(), 403, 'Only the School Administrator can reopen a canvass.');

        $risId = (int) $risId;
        $ris = DB::table('requisition_issue_slip_table')->where('ris_id', $risId)->first();
        if (! $ris) {
            return back()->with('error', 'RIS not found.');
        }

        if (trim((string) ($ris->ris_status ?? '')) !== RisWorkflow::ACCEPTED) {
            return back()->with('error', 'Only reviewed RIS records awaiting approval (not yet directly approved or forwarded to the President) can be reopened to Canvass.');
        }

        if (! Schema::hasTable('canvass_table')) {
            return back()->with('error', 'Canvass module is unavailable.');
        }

        $canvass = DB::table('canvass_table')->where('canvass_ris_id', $risId)->first();
        if (! $canvass) {
            return back()->with('error', 'No linked canvass found for this RIS.');
        }

        $atpIds = Schema::hasTable('authority_to_purchase_table')
            ? DB::table('authority_to_purchase_table')
                ->where('authority_purchase_ris_id', $risId)
                ->pluck('authority_purchase_id')
                ->map(fn ($id) => (int) $id)
                ->all()
            : [];

        if ($atpIds !== [] && \App\Support\RfcAtpLinks::fundedAtpIds($atpIds) !== []) {
            return back()->with('error', 'Cannot reopen this canvass because a Request for Check has already been created.');
        }

        $canvassId = (int) $canvass->canvass_id;
        $canvassLabel = \App\Support\CanvassWorkflow::displayNumber($canvass);

        DB::transaction(function () use ($risId, $canvassId, $atpIds) {
            $now = now();

            if ($atpIds !== []) {
                if (Schema::hasTable('authority_to_purchase_items_table')) {
                    DB::table('authority_to_purchase_items_table')
                        ->whereIn('authority_purchase_id', $atpIds)
                        ->delete();
                }
                DB::table('authority_to_purchase_table')
                    ->whereIn('authority_purchase_id', $atpIds)
                    ->delete();
            }

            if (Schema::hasTable('ris_attachments_table')) {
                DB::table('ris_attachments_table')->where('ris_id', $risId)->delete();
            }

            if (Schema::hasTable('requisition_issue_slip_items_table')) {
                DB::table('requisition_issue_slip_items_table')->where('ris_id', $risId)->delete();
            }

            DB::table('canvass_table')
                ->where('canvass_id', $canvassId)
                ->update([
                    'canvass_ris_id' => null,
                    'canvass_status' => \App\Support\CanvassWorkflow::STATUS_REVIEWING,
                    'canvass_updated_at' => $now,
                ]);

            DB::table('canvass_items_table')
                ->where('canvass_id', $canvassId)
                ->update([
                    'canvass_item_status' => \App\Support\CanvassWorkflow::ITEM_PENDING,
                    'canvass_item_updated_at' => $now,
                ]);

            DB::table('requisition_issue_slip_table')->where('ris_id', $risId)->delete();
        });

        return redirect()
            ->to(AdminPortal::route('canvass-review.show', ['canvassId' => $canvassId]))
            ->with('success', $canvassLabel.' reopened for editing. Your previous offer selections are pre-filled.');
    }

    public function returnRisToPurchaser($risId)
    {
        $ris = DB::table('requisition_issue_slip_table')
            ->where('ris_id', $risId)
            ->first();

        abort_if(!$ris, 404);

        if (RisWorkflow::hasIssuedBy($ris) && RisWorkflow::isPresidentApproved($ris)) {
            return back()->with('success', 'This RIS is already signed (Issued by) and available to the Purchaser.');
        }

        return back()->with(
            'error',
            'Sign Issued by under Awaiting Issued by to return this document to the Purchaser. ATP cannot start without that signature.'
        );
    }

    public function returnRisForRevision(Request $request, $risId)
    {
        $remarks = trim((string) $request->input('remarks', ''));
        if ($remarks === '') {
            return back()->with('error', 'Please provide remarks so the Purchaser knows what to revise.');
        }

        $reassign = $request->boolean('reassign_purchaser');
        $reassignReason = trim((string) $request->input('reassign_reason', ''));
        $assignedPurchaserId = (int) $request->input('assigned_purchaser_id', 0);

        return $this->withRevisionImages($request, function (callable $storeImages) use (
            $risId,
            $remarks,
            $reassign,
            $reassignReason,
            $assignedPurchaserId
        ) {
            return $this->returnRisForRevisionWithImages(
                $risId,
                $remarks,
                $storeImages,
                $reassign,
                $reassignReason,
                $assignedPurchaserId
            );
        });
    }

    private function returnRisForRevisionWithImages(
        $risId,
        string $remarks,
        callable $storeImages,
        bool $reassign = false,
        string $reassignReason = '',
        int $assignedPurchaserId = 0
    ) {
        return DB::transaction(function () use (
            $risId,
            $remarks,
            $storeImages,
            $reassign,
            $reassignReason,
            $assignedPurchaserId
        ) {
            $ris = DB::table('requisition_issue_slip_table')
                ->where('ris_id', $risId)
                ->lockForUpdate()
                ->first();

            abort_if(!$ris, 404);

            if (! RisWorkflow::canReturnForRevision($ris)) {
                return back()->with('error', 'Only President-returned or rejected RIS records can be returned for revision.');
            }

            $ownerPurchaserId = RisWorkflow::ownerPurchaserId($ris);
            if ($ownerPurchaserId < 1) {
                return back()->with('error', 'This RIS has no Purchaser owner to return it to.');
            }

            $allowedPurchasers = WorkflowNotifier::userIdsForRole(WorkflowNotifier::ROLE_PURCHASER);
            $notifyPurchaserId = $ownerPurchaserId;
            $reassignmentNote = '';

            if ($reassign) {
                if ($reassignReason === '') {
                    return back()->with('error', 'Provide a short reason when reassigning to another Purchaser.');
                }
                if ($assignedPurchaserId < 1 || ! in_array($assignedPurchaserId, $allowedPurchasers, true)) {
                    return back()->with('error', 'Choose a valid covering Purchaser.');
                }
                if ($assignedPurchaserId === $ownerPurchaserId) {
                    return back()->with('error', 'Pick a different Purchaser when reassigning, or leave reassignment off.');
                }

                $notifyPurchaserId = $assignedPurchaserId;
                $reassignmentNote = ' Reassigned from '
                    .WorkflowNotifier::recipientName($ownerPurchaserId, 'original Purchaser')
                    .' to '
                    .WorkflowNotifier::recipientName($notifyPurchaserId, 'covering Purchaser')
                    .' ('.$reassignReason.').';
            }

            $images = $storeImages((int) $risId);
            $logRemarks = $remarks.$reassignmentNote;

            // Preserve presidential origin: SA is only relaying a President return/reject.
            // Purchaser should see "For revision by President", not a normal SA Minor Revision.
            // Issued by is not signed on soft-return — clear any leftover signature fields.
            $revisionStatus = RisWorkflow::PRESIDENT_REVISION;

            $update = [
                'ris_status' => $revisionStatus,
                'ris_rejection_reason' => $logRemarks,
                'ris_approved_by_signature' => null,
                'ris_approved_by_date' => null,
                'ris_issued_by_signature' => null,
                'ris_issued_by_date' => null,
                'ris_updated_at' => now(),
            ];
            if ($notifyPurchaserId > 0 && Schema::hasColumn('requisition_issue_slip_table', 'ris_submitted_by')) {
                $update['ris_submitted_by'] = $notifyPurchaserId;
            }

            DB::table('requisition_issue_slip_table')
                ->where('ris_id', $risId)
                ->update($update);

            \App\Support\CanvassWorkflow::syncStatusFromRis((int) $risId, $revisionStatus);
            \App\Support\CanvassWorkflow::cleanupPendingAtpsForRis((int) $risId);

            try {
                // Carry forward President proof images when SA relays without uploading new ones.
                $encodedImages = $images !== []
                    ? RisRevisionImages::encode($images)
                    : null;
                if (
                    $encodedImages === null
                    && Schema::hasColumn('ris_revision_notes_table', 'ris_revision_images')
                ) {
                    $priorImages = DB::table('ris_revision_notes_table')
                        ->where('ris_id', (int) $risId)
                        ->whereIn('ris_revision_type', [
                            RisWorkflow::PRESIDENT_REVISION,
                            RisWorkflow::RETURNED_BY_PRESIDENT,
                        ])
                        ->whereNotNull('ris_revision_images')
                        ->where('ris_revision_images', '!=', '')
                        ->orderByDesc('ris_revision_created_at')
                        ->value('ris_revision_images');
                    if (is_string($priorImages) && trim($priorImages) !== '') {
                        $encodedImages = $priorImages;
                    }
                }

                $note = [
                    'ris_id' => (int) $risId,
                    'ris_revision_requested_by' => Auth::id(),
                    'ris_revision_type' => $revisionStatus,
                    'ris_revision_note' => $logRemarks,
                    'ris_revision_created_at' => now(),
                ];
                if ($encodedImages !== null) {
                    $note['ris_revision_images'] = $encodedImages;
                }
                DB::table('ris_revision_notes_table')->insert($note);
            } catch (\Throwable $e) {
                if ($images !== []) {
                    throw $e;
                }
            }

            try {
                DB::table('approval_logs_table')->insert([
                    'approval_log_reference_type' => 'RIS',
                    'approval_log_reference_id' => (int) $risId,
                    'approval_log_level' => 'Admin',
                    'approval_log_approved_by' => Auth::id(),
                    'approval_log_approval_status' => $revisionStatus,
                    'approval_log_approval_remarks' => $logRemarks,
                    'approval_log_approved_at' => now(),
                ]);
            } catch (\Throwable $e) {
                // ignore
            }

            if ($notifyPurchaserId > 0) {
                WorkflowNotifier::toUser(
                    $notifyPurchaserId,
                    WorkflowNotifier::ROLE_PURCHASER,
                    $reassign ? 'RIS revision reassigned to you' : 'RIS revision required',
                    RisWorkflow::formNumber($ris) . ': ' . $logRemarks . $this->revisionImagesSuffix($images),
                    'ris_revision',
                    'RIS',
                    (int) $risId,
                    '/purchaser/ris'
                );
            }

            $success = 'Successfully sent to ' . WorkflowNotifier::recipientName($notifyPurchaserId, 'the Purchaser')
                . ' for revision' . $this->revisionImagesSuffix($images) . '.';
            if ($reassign) {
                $success .= ' Coverage reassignment recorded.';
            }

            return back()->with('success', $success);
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Notifications
    |--------------------------------------------------------------------------
    */

    public function notifications(): View
    {
        $items = collect();
        try {
            $items = WorkflowNotifier::scopeVisibleTo(DB::table('notifications_table'), Auth::id(), 'Admin')
                ->orderByDesc('notification_created_at')
                ->limit(40)
                ->get([
                    'notifications_table.notification_id',
                    'notifications_table.notification_title',
                    'notifications_table.notification_message',
                    'notifications_table.notification_created_at',
                ]);
        } catch (\Throwable $e) {
        }

        return view('admin.notifications.index', compact('items'));
    }

    public function createNotification(): View
    {
        return view('admin.notifications.create');
    }

    public function viewNotification(): View
    {
        return view('admin.notifications.view');
    }

    public function sentNotificationHistory(): View
    {
        return view('admin.notifications.sent-history');
    }

    /*
    |--------------------------------------------------------------------------
    | Users
    |--------------------------------------------------------------------------
    */

    public function users(): View
    {
        $query = DB::table('users_table')
            ->leftJoin('roles_table', 'users_table.user_role_id', '=', 'roles_table.role_id')
            ->select(
                'users_table.user_id',
                'users_table.user_employee_id',
                'users_table.user_username',
                'users_table.user_full_name',
                'users_table.user_email_address',
                'users_table.user_contact_number',
                'users_table.user_role_id',
                'roles_table.role_name'
            )
            // Dormant portals (e.g. School Supply Officer) are not shown as system users.
            ->whereNotIn('users_table.user_role_id', \App\Support\RoleAccess::dormantRoleIds());

        $roleOrder = \App\Support\RoleAccess::usersListRoleSortWeights();
        $fieldIds = array_keys($roleOrder);
        if ($fieldIds !== []) {
            $query->orderByRaw(
                'FIELD(users_table.user_role_id, '.implode(',', array_map('intval', $fieldIds)).')'
            );
        }
        $query->orderBy('users_table.user_full_name');

        if (Schema::hasColumn('users_table', 'user_profile_picture')) {
            $query->addSelect('users_table.user_profile_picture');
        }

        if (Schema::hasColumn('users_table', 'user_can_procurement')) {
            $query->addSelect('users_table.user_can_procurement');
        }

        if (Schema::hasColumn('users_table', 'user_status')) {
            $query->addSelect('users_table.user_status');
        }

        if (Schema::hasColumn('users_table', 'last_active_at')) {
            $query->addSelect('users_table.last_active_at');
        }

        if (Schema::hasColumn('users_table', 'person_id') && \App\Support\Persons::tableReady()) {
            $query->leftJoin('persons_table as person_for_user', 'person_for_user.person_id', '=', 'users_table.person_id');
            $query->addSelect(
                'users_table.person_id',
                'person_for_user.person_employment_type',
                'person_for_user.person_department_id'
            );
            if (Schema::hasTable('departments_table')) {
                $query->leftJoin(
                    'departments_table as dept_for_user',
                    'dept_for_user.department_id',
                    '=',
                    'person_for_user.person_department_id'
                );
                $query->addSelect('dept_for_user.department_name as person_department_name');
            }
        }

        $users = $query->get();
        $roles = Schema::hasTable('roles_table')
            ? \App\Support\RoleAccess::sortRolesForAssignment(
                DB::table('roles_table')
                    ->whereNotIn('role_id', \App\Support\RoleAccess::dormantRoleIds())
                    ->orderBy('role_id')
                    ->get()
            )
            : collect();

        $extraRolesByUser = [];
        if (Schema::hasTable('user_roles_table') && $users->isNotEmpty()) {
            $pivot = DB::table('user_roles_table')
                ->leftJoin('roles_table', 'roles_table.role_id', '=', 'user_roles_table.role_id')
                ->whereIn('user_roles_table.user_id', $users->pluck('user_id')->all())
                ->select(
                    'user_roles_table.user_id',
                    'user_roles_table.role_id',
                    'roles_table.role_name'
                )
                ->get()
                ->groupBy('user_id');

            foreach ($users as $user) {
                $primaryId = (int) $user->user_role_id;
                $rows = $pivot->get($user->user_id, collect());
                $extra = $rows
                    ->filter(fn ($row) => (int) $row->role_id !== $primaryId)
                    ->values();
                $allIds = $rows->pluck('role_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
                if (! in_array($primaryId, $allIds, true) && $primaryId > 0) {
                    $allIds[] = $primaryId;
                }
                $extraRolesByUser[$user->user_id] = [
                    'extra' => $extra,
                    'all_ids' => $allIds,
                    'extra_names' => $extra->pluck('role_name')->filter()->values()->all(),
                ];
            }
        }

        $activeCount = 0;
        if (Schema::hasColumn('users_table', 'last_active_at')) {
            $activeCount = $users->filter(function ($user) {
                return ! empty($user->last_active_at)
                    && \Carbon\Carbon::parse($user->last_active_at)->gte(now()->subDays(30));
            })->count();
        } elseif (Schema::hasTable('sessions')) {
            $activeIds = DB::table('sessions')->whereNotNull('user_id')->pluck('user_id')->unique();
            $activeCount = $users->whereIn('user_id', $activeIds)->count();
        }

        $departments = collect();
        if (Schema::hasTable('departments_table')) {
            $departmentsQuery = DB::table('departments_table')->orderBy('department_name');
            if (Schema::hasColumn('departments_table', 'department_is_archived')) {
                $departmentsQuery->where(function ($q) {
                    $q->whereNull('department_is_archived')->orWhere('department_is_archived', 0);
                });
            }
            $departments = $departmentsQuery->get(['department_id', 'department_name']);
        }

        return view('admin.users.index', [
            'users' => $users,
            'roles' => $roles,
            'departments' => $departments,
            'extraRolesByUser' => $extraRolesByUser,
            'totalUsers' => $users->count(),
            'activeUsers' => $activeCount,
            'roleCount' => $users->pluck('role_name')->filter()->unique()->count(),
        ]);
    }

    public function createUser()
    {
        return redirect('/admin/users');
    }

    public function editUser()
    {
        return redirect('/admin/users');
    }

    public function viewUser()
    {
        return redirect('/admin/users');
    }

    public function resetPassword()
    {
        return redirect('/admin/users');
    }

    public function userActivityLogs(Request $request): View
    {
        $perPage = 20;
        $page = max(1, (int) $request->query('page', 1));
        $userId = max(0, (int) $request->query('user', 0));
        $filterUser = null;

        if ($userId > 0) {
            $filterUser = DB::table('users_table')
                ->where('user_id', $userId)
                ->first([
                    'user_id',
                    'user_full_name',
                    'user_employee_id',
                    'user_username',
                ]);
            if (! $filterUser) {
                $userId = 0;
            }
        }

        $entries = collect();
        $push = function ($rows) use (&$entries) {
            $entries = $entries->concat($rows);
        };

        // Approvals (President / Accounting / procurement workflow)
        try {
            if (Schema::hasTable('approval_logs_table')) {
                $approvalRows = DB::table('approval_logs_table')
                    ->leftJoin('users_table', 'approval_logs_table.approval_log_approved_by', '=', 'users_table.user_id')
                    ->when($userId > 0, fn ($q) => $q->where('approval_logs_table.approval_log_approved_by', $userId))
                    ->orderByDesc('approval_logs_table.approval_log_approved_at')
                    ->limit(200)
                    ->get([
                        'users_table.user_full_name as who',
                        'approval_logs_table.approval_log_approval_status as action',
                        'approval_logs_table.approval_log_approved_at as happened_at',
                        'approval_logs_table.approval_log_approval_remarks as details',
                        'approval_logs_table.approval_log_reference_type as ref_type',
                        'approval_logs_table.approval_log_reference_id as ref_id',
                        'approval_logs_table.approval_log_level as level',
                    ]);

                $risById = collect();
                $risIds = $approvalRows
                    ->filter(fn ($row) => strcasecmp((string) ($row->ref_type ?? ''), 'RIS') === 0)
                    ->pluck('ref_id')
                    ->map(fn ($id) => (int) $id)
                    ->filter(fn ($id) => $id > 0)
                    ->unique()
                    ->values();

                if ($risIds->isNotEmpty() && Schema::hasTable('requisition_issue_slip_table')) {
                    $risSelect = ['ris_id'];
                    if (Schema::hasColumn('requisition_issue_slip_table', 'ris_form_number')) {
                        $risSelect[] = 'ris_form_number';
                    }
                    if (Schema::hasColumn('requisition_issue_slip_table', 'ris_created_at')) {
                        $risSelect[] = 'ris_created_at';
                    }
                    if (Schema::hasColumn('requisition_issue_slip_table', 'ris_status')) {
                        $risSelect[] = 'ris_status';
                    }
                    $risById = DB::table('requisition_issue_slip_table')
                        ->whereIn('ris_id', $risIds->all())
                        ->get($risSelect)
                        ->keyBy('ris_id');
                }

                $rows = $approvalRows->map(function ($row) use ($risById) {
                    $refLabel = '-';
                    $type = strtoupper(trim((string) ($row->ref_type ?? '')));
                    $refId = (int) ($row->ref_id ?? 0);

                    if ($type === 'RIS' && $refId > 0) {
                        $ris = $risById->get($refId);
                        $formNumber = \App\Support\RisWorkflow::formNumber(
                            $ris,
                            $refId,
                            $ris->ris_created_at ?? null
                        );
                        $refLabel = $formNumber !== '' ? $formNumber : '-';
                    } elseif ($type !== '' && $refId > 0) {
                        // Prefer human codes only; never show raw "#id"
                        $refLabel = '-';
                    }

                    $details = trim((string) ($row->details ?? ''));
                    if ($refLabel !== '-') {
                        $details = $details !== '' ? ($refLabel.' — '.$details) : $refLabel;
                    }
                    if (! empty($row->level)) {
                        $details = trim(($details !== '' ? $details.' ' : '').'('.$row->level.')');
                    }

                    return (object) [
                        'who' => $row->who ?: 'System',
                        'action' => $row->action ?: 'Approval update',
                        'module' => 'Approvals',
                        'happened_at' => $row->happened_at,
                        'details' => $details !== '' ? $details : '-',
                        'source' => 'approval',
                    ];
                });
                $push($rows);
            }
        } catch (\Throwable $e) {
            // ignore
        }

        // Role-based audit trail (maintenance / purchaser / admin actions)
        try {
            if (Schema::hasTable('audit_logs_table')) {
                $rows = DB::table('audit_logs_table')
                    ->leftJoin('users_table', 'audit_logs_table.audit_log_user_id', '=', 'users_table.user_id')
                    ->when($userId > 0, fn ($q) => $q->where('audit_logs_table.audit_log_user_id', $userId))
                    ->orderByDesc('audit_logs_table.audit_log_created_at')
                    ->limit(300)
                    ->get([
                        'users_table.user_full_name as who',
                        'audit_logs_table.audit_log_action',
                        'audit_logs_table.audit_log_module',
                        'audit_logs_table.audit_log_description',
                        'audit_logs_table.audit_log_table_name',
                        'audit_logs_table.audit_log_reference_id',
                        'audit_logs_table.audit_log_created_at',
                    ])
                    ->map(function ($row) {
                        $module = trim((string) ($row->audit_log_module ?: 'System'));
                        $details = trim((string) ($row->audit_log_description ?? ''));

                        return (object) [
                            'who' => $row->who ?: 'System',
                            'action' => $row->audit_log_action ?: 'Activity',
                            'module' => $module !== '' ? $module : 'System',
                            'happened_at' => $row->audit_log_created_at,
                            'details' => $details !== '' ? $details : '-',
                            'source' => 'audit',
                        ];
                    });
                $push($rows);
            }
        } catch (\Throwable $e) {
            // ignore
        }

        // Receiving officer actions
        try {
            if (Schema::hasTable('receiving_logs_table')) {
                $rows = DB::table('receiving_logs_table')
                    ->leftJoin('users_table', 'users_table.user_id', '=', 'receiving_logs_table.receiving_log_officer_id')
                    ->when($userId > 0, fn ($q) => $q->where('receiving_logs_table.receiving_log_officer_id', $userId))
                    ->orderByDesc('receiving_logs_table.receiving_log_created_at')
                    ->limit(200)
                    ->get([
                        'users_table.user_full_name as who',
                        'receiving_logs_table.receiving_log_action',
                        'receiving_logs_table.receiving_log_status',
                        'receiving_logs_table.receiving_log_remarks',
                        'receiving_logs_table.receiving_report_id',
                        'receiving_logs_table.receiving_log_atp_id',
                        'receiving_logs_table.receiving_log_created_at',
                    ])
                    ->map(function ($row) {
                        $details = trim((string) ($row->receiving_log_remarks ?? ''));
                        if (! empty($row->receiving_log_status)) {
                            $statusBit = 'Status: '.$row->receiving_log_status;
                            $details = $details !== '' ? ($statusBit.' — '.$details) : $statusBit;
                        }

                        return (object) [
                            'who' => $row->who ?: 'Receiving officer',
                            'action' => $row->receiving_log_action ?: 'Receiving update',
                            'module' => 'Receiving',
                            'happened_at' => $row->receiving_log_created_at,
                            'details' => $details !== '' ? $details : '-',
                            'source' => 'receiving',
                        ];
                    });
                $push($rows);
            }
        } catch (\Throwable $e) {
            // ignore
        }

        // Room / campus monitoring activity
        try {
            if (Schema::hasTable('room_activity_logs_table')) {
                $rows = DB::table('room_activity_logs_table')
                    ->leftJoin('users_table', 'users_table.user_id', '=', 'room_activity_logs_table.user_id')
                    ->leftJoin('rooms_table', 'rooms_table.room_id', '=', 'room_activity_logs_table.room_id')
                    ->when($userId > 0, fn ($q) => $q->where('room_activity_logs_table.user_id', $userId))
                    ->orderByDesc('room_activity_logs_table.created_at')
                    ->limit(200)
                    ->get([
                        'users_table.user_full_name as who',
                        'room_activity_logs_table.activity_type',
                        'room_activity_logs_table.activity_title',
                        'room_activity_logs_table.activity_description',
                        'rooms_table.room_name',
                        'room_activity_logs_table.created_at',
                    ])
                    ->map(function ($row) {
                        $action = trim((string) ($row->activity_title ?: $row->activity_type ?: 'Room activity'));
                        $details = trim((string) ($row->activity_description ?? ''));
                        if (! empty($row->room_name)) {
                            $details = $details !== ''
                                ? ($row->room_name.' — '.$details)
                                : (string) $row->room_name;
                        }

                        return (object) [
                            'who' => $row->who ?: 'System',
                            'action' => $action,
                            'module' => 'Campus / Rooms',
                            'happened_at' => $row->created_at,
                            'details' => $details !== '' ? $details : '-',
                            'source' => 'room',
                        ];
                    });
                $push($rows);
            }
        } catch (\Throwable $e) {
            // ignore
        }

        // Equipment replacements (maintenance / procurement fulfillment)
        try {
            if (Schema::hasTable('equipment_replacement_logs_table')) {
                $replacementRows = DB::table('equipment_replacement_logs_table')
                    ->leftJoin('users_table', 'users_table.user_id', '=', 'equipment_replacement_logs_table.replacement_log_performed_by')
                    ->when($userId > 0, fn ($q) => $q->where('equipment_replacement_logs_table.replacement_log_performed_by', $userId))
                    ->orderByDesc('equipment_replacement_logs_table.replacement_log_performed_at')
                    ->limit(200)
                    ->get([
                        'users_table.user_full_name as who',
                        'equipment_replacement_logs_table.replacement_log_fulfillment_type',
                        'equipment_replacement_logs_table.replacement_log_replaced_label',
                        'equipment_replacement_logs_table.replacement_log_replacement_label',
                        'equipment_replacement_logs_table.replacement_log_notes',
                        'equipment_replacement_logs_table.replacement_log_report_id',
                        'equipment_replacement_logs_table.replacement_log_performed_at',
                    ]);

                $reportIds = $replacementRows
                    ->pluck('replacement_log_report_id')
                    ->map(fn ($id) => (int) $id)
                    ->filter(fn ($id) => $id > 0)
                    ->unique()
                    ->values();
                $reportsById = collect();
                if ($reportIds->isNotEmpty() && Schema::hasTable('reports_table')) {
                    $reportsById = DB::table('reports_table')
                        ->whereIn('report_id', $reportIds->all())
                        ->get(['report_id', 'report_submitted_at'])
                        ->keyBy('report_id');
                }

                $rows = $replacementRows->map(function ($row) use ($reportsById) {
                    $from = trim((string) ($row->replacement_log_replaced_label ?? ''));
                    $to = trim((string) ($row->replacement_log_replacement_label ?? ''));
                    $parts = [];
                    if ($from !== '' || $to !== '') {
                        $parts[] = ($from !== '' ? $from : '-').' → '.($to !== '' ? $to : '-');
                    }
                    $reportId = (int) ($row->replacement_log_report_id ?? 0);
                    if ($reportId > 0) {
                        $report = $reportsById->get($reportId);
                        $ticket = $report
                            ? \App\Support\ReportGrouping::ticketCode($report)
                            : \App\Support\ReportGrouping::ticketCode($reportId);
                        $parts[] = $ticket !== '' ? $ticket : '-';
                    }
                    $notes = trim((string) ($row->replacement_log_notes ?? ''));
                    if ($notes !== '') {
                        $parts[] = $notes;
                    }

                    return (object) [
                        'who' => $row->who ?: 'System',
                        'action' => $row->replacement_log_fulfillment_type
                            ? 'Replacement ('.$row->replacement_log_fulfillment_type.')'
                            : 'Equipment replacement',
                        'module' => 'Equipment',
                        'happened_at' => $row->replacement_log_performed_at,
                        'details' => $parts !== [] ? implode(' · ', $parts) : '-',
                        'source' => 'replacement',
                    ];
                });
                $push($rows);
            }
        } catch (\Throwable $e) {
            // ignore
        }

        // Room inspections
        try {
            if (Schema::hasTable('room_inspection_logs_table')) {
                $rows = DB::table('room_inspection_logs_table')
                    ->leftJoin('users_table', 'users_table.user_id', '=', 'room_inspection_logs_table.room_inspection_log_inspected_by')
                    ->leftJoin('rooms_table', 'rooms_table.room_id', '=', 'room_inspection_logs_table.room_inspection_log_room_id')
                    ->when($userId > 0, fn ($q) => $q->where('room_inspection_logs_table.room_inspection_log_inspected_by', $userId))
                    ->orderByDesc('room_inspection_logs_table.room_inspection_log_inspected_at')
                    ->limit(200)
                    ->get([
                        'users_table.user_full_name as who',
                        'room_inspection_logs_table.room_inspection_log_title',
                        'room_inspection_logs_table.room_inspection_log_result',
                        'room_inspection_logs_table.room_inspection_log_findings',
                        'room_inspection_logs_table.room_inspection_log_action_taken',
                        'rooms_table.room_name',
                        'room_inspection_logs_table.room_inspection_log_inspected_at',
                    ])
                    ->map(function ($row) {
                        $action = trim((string) ($row->room_inspection_log_title ?: 'Room inspection'));
                        if (! empty($row->room_inspection_log_result)) {
                            $action .= ' · '.$row->room_inspection_log_result;
                        }
                        $details = trim(implode(' — ', array_filter([
                            $row->room_name ?: null,
                            $row->room_inspection_log_findings ?: null,
                            $row->room_inspection_log_action_taken ? 'Action: '.$row->room_inspection_log_action_taken : null,
                        ])));

                        return (object) [
                            'who' => $row->who ?: 'System',
                            'action' => $action,
                            'module' => 'Inspections',
                            'happened_at' => $row->room_inspection_log_inspected_at,
                            'details' => $details !== '' ? $details : '-',
                            'source' => 'inspection',
                        ];
                    });
                $push($rows);
            }
        } catch (\Throwable $e) {
            // ignore
        }

        // Sign-ins
        try {
            if (Schema::hasTable('sessions')) {
                $rows = DB::table('sessions')
                    ->leftJoin('users_table', 'sessions.user_id', '=', 'users_table.user_id')
                    ->whereNotNull('sessions.user_id')
                    ->when($userId > 0, fn ($q) => $q->where('sessions.user_id', $userId))
                    ->orderByDesc('sessions.last_activity')
                    ->limit(100)
                    ->get([
                        'users_table.user_full_name as who',
                        'sessions.ip_address',
                        'sessions.last_activity',
                    ])
                    ->map(function ($row) {
                        return (object) [
                            'who' => $row->who ?: 'Unknown user',
                            'action' => 'Signed in',
                            'module' => 'Login',
                            'happened_at' => ! empty($row->last_activity)
                                ? date('Y-m-d H:i:s', (int) $row->last_activity)
                                : null,
                            'details' => 'Session from '.($row->ip_address ?: 'unknown IP'),
                            'source' => 'login',
                        ];
                    });
                $push($rows);
            }
        } catch (\Throwable $e) {
            // ignore
        }

        $sorted = $entries
            ->sortByDesc(fn ($row) => (string) ($row->happened_at ?? ''))
            ->values();

        $logs = new LengthAwarePaginator(
            $sorted->forPage($page, $perPage)->values(),
            $sorted->count(),
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        return view('admin.users.activity-logs', [
            'logs' => $logs,
            'filterUser' => $filterUser,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Store User
    |--------------------------------------------------------------------------
    */

    public function storeUser(Request $request)
    {
        if ($request->filled('person_id') && \App\Support\Persons::tableReady()) {
            $person = \App\Support\Persons::find((int) $request->input('person_id'));
            if ($person) {
                $request->merge([
                    'user_type' => $person->person_employment_type ?: $request->input('user_type'),
                    'employee_id' => $person->person_employee_id,
                    'first_name' => $person->person_first_name,
                    'middle_name' => $person->person_middle_name,
                    'last_name' => $person->person_last_name,
                    'email' => $person->person_email_address ?: $request->input('email'),
                    'contact_number' => $person->person_contact_number ?: $request->input('contact_number'),
                ]);
            }
        }

        PersonNames::cleanRequest($request, ['first_name', 'middle_name', 'last_name']);

        $request->validate([
            'person_id' => 'nullable|integer|min:1',
            'user_type' => 'required|in:Faculty,Staff',
            'employee_id' => ['required', 'string', 'max:50', 'regex:/^OMC[0-9]{5}[FS]$/i'],
            'first_name' => PersonNames::rules(),
            'middle_name' => PersonNames::rules(false),
            'last_name' => PersonNames::rules(),
            'email' => 'required|email|max:255',
            'contact_number' => \App\Support\PhoneNumber::rules(),
            'primary_role' => 'nullable|integer',
            'role' => 'nullable|integer',
            'department_id' => 'nullable|integer|min:1',
            'additional_roles' => 'nullable|array',
            'additional_roles.*' => 'integer',
        ], [
            'user_type.required' => 'Please select Faculty or Staff.',
            'employee_id.regex' => 'Employee ID must look like OMC00127F (Faculty) or OMC00127S (Staff).',
        ]);

        $employeeId = strtoupper(preg_replace('/\s+/', '', (string) $request->employee_id));
        $expectedSuffix = $request->user_type === 'Staff' ? 'S' : 'F';

        if (! str_ends_with($employeeId, $expectedSuffix)) {
            return redirect('/admin/users')
                ->withErrors([
                    'employee_id' => $request->user_type === 'Staff'
                        ? 'Staff employee IDs must end with S (example: OMC00127S).'
                        : 'Faculty employee IDs must end with F (example: OMC00127F).',
                ])
                ->withInput();
        }

        $normalizedEmail = mb_strtolower(trim((string) $request->email));
        if (DB::table('users_table')->whereRaw('LOWER(user_email_address) = ?', [$normalizedEmail])->exists()) {
            return redirect('/admin/users')
                ->withErrors(['email' => 'That email address is already registered to another user.'])
                ->withInput();
        }
        if (DB::table('users_table')->whereRaw('UPPER(user_employee_id) = ?', [$employeeId])->exists()) {
            return redirect('/admin/users')
                ->withErrors(['employee_id' => 'That employee ID is already registered to another user.'])
                ->withInput();
        }
        if (
            $request->filled('person_id')
            && Schema::hasColumn('users_table', 'user_person_id')
            && DB::table('users_table')->where('user_person_id', (int) $request->input('person_id'))->exists()
        ) {
            return redirect('/admin/users')
                ->withErrors(['person_id' => 'That person already has an existing user account.'])
                ->withInput();
        }

        $primaryRoleId = (int) $request->input('primary_role', $request->input('role'));
        if ($primaryRoleId <= 0) {
            return redirect('/admin/users')->with('error', 'Please select a valid primary role.');
        }
        if (\App\Support\RoleAccess::singletonRoleTaken($primaryRoleId)) {
            return redirect('/admin/users')
                ->with('error', \App\Support\RoleAccess::singletonRoleMessage($primaryRoleId))
                ->withInput();
        }
        if (! \App\Support\RoleAccess::isAssignableRoleId($primaryRoleId)) {
            return redirect('/admin/users')->with('error', 'That role is not available for new accounts right now.');
        }

        $person = null;
        if ($request->filled('person_id') && \App\Support\Persons::tableReady()) {
            $person = \App\Support\Persons::find((int) $request->input('person_id'));
        }

        $departmentId = (int) $request->input('department_id', 0);
        $isStaff = \App\Support\RoleAccess::isStaffEmploymentType((string) $request->user_type);
        $isItDepartment = false;
        if ($departmentId > 0 && Schema::hasTable('departments_table')) {
            $deptName = DB::table('departments_table')
                ->where('department_id', $departmentId)
                ->value('department_name');
            $isItDepartment = \App\Support\RoleAccess::isItDepartmentName(is_string($deptName) ? $deptName : null);
        } elseif ($person) {
            $isItDepartment = \App\Support\RoleAccess::personIsItDepartment($person);
        }
        $additionalRoles = \App\Support\RoleAccess::filterAllowedAdditionalRoles(
            $primaryRoleId,
            (array) $request->input('additional_roles', []),
            $isStaff,
            $isItDepartment
        );

        $allRoles = collect($additionalRoles)->push($primaryRoleId)->unique()->values()->all();
        $hasPurchaser = in_array(\App\Support\RoleAccess::PURCHASER, $allRoles, true);

        $first = trim((string) $request->first_name);
        $middle = trim((string) $request->middle_name);
        $last = trim((string) $request->last_name);
        $fullName = trim(preg_replace('/\s+/', ' ', $first.' '.$middle.' '.$last));

        $usernameSource = trim((string) ($request->input('username') ?: Str::before((string) $request->input('email', ''), '@')));
        $username = preg_replace('/[^A-Za-z0-9._-]+/', '', $usernameSource) ?: Str::slug($fullName, '');
        $username = trim((string) $username, '.-_');
        if ($username === '') {
            $username = 'user'.now()->format('YmdHis');
        }

        $payload = [
            'user_role_id' => $primaryRoleId,
            'user_employee_id' => $employeeId,
            'user_username' => $username,
            'user_full_name' => $fullName,
            'user_email_address' => $request->email,
            'user_contact_number' => \App\Support\PhoneNumber::normalizeForStorage($request->contact_number),
            // Login is Office 365; store an unusable local hash (not shown to admins).
            'user_password' => Hash::make(Str::password(32)),
        ];

        if (Schema::hasColumn('users_table', 'user_can_procurement')) {
            $payload['user_can_procurement'] = $hasPurchaser;
        }

        if (Schema::hasColumn('users_table', 'user_status')) {
            $payload['user_status'] = 'Active';
        }

        if (Schema::hasColumn('users_table', 'person_id') && \App\Support\Persons::tableReady()) {
            try {
                $identity = [
                    'employee_id' => $employeeId,
                    'type' => $request->user_type,
                    'first_name' => $first,
                    'middle_name' => $middle,
                    'last_name' => $last,
                    'email' => $request->email,
                    'contact' => $request->contact_number,
                    'department_id' => $departmentId > 0 ? $departmentId : null,
                ];
                if ($request->filled('person_id')) {
                    $personId = (int) $request->input('person_id');
                    if ($departmentId > 0) {
                        \App\Support\Persons::update($personId, ['department_id' => $departmentId]);
                    }
                    $payload['person_id'] = $personId;
                } else {
                    $payload['person_id'] = \App\Support\Persons::ensureFromIdentity($identity);
                }
            } catch (\Throwable $e) {
                // Continue without person link if ensure fails.
            }
        }

        $user = User::create($payload);
        \App\Support\RoleAccess::syncRoles((int) $user->user_id, $primaryRoleId, $allRoles);

        return redirect('/admin/users')->with('success', 'User account created successfully.');
    }

    public function updateUserRoles(Request $request, int $userId)
    {
        $user = User::query()->findOrFail($userId);
        $targetIsAdmin = (int) $user->user_role_id === 1 || \App\Support\RoleAccess::isAdmin($user);

        $primaryRoleId = (int) $request->input('primary_role');
        $currentPrimaryRoleId = (int) ($user->user_role_id ?? 0);
        $primaryLocked = $targetIsAdmin || in_array($currentPrimaryRoleId, [
            \App\Support\RoleAccess::MAINTENANCE,
            \App\Support\RoleAccess::PURCHASER,
        ], true);

        // Admin / Maintenance / Purchaser keep primary fixed; additional roles may be cleared or updated.
        if ($primaryLocked) {
            $primaryRoleId = $currentPrimaryRoleId > 0
                ? $currentPrimaryRoleId
                : ($targetIsAdmin ? \App\Support\RoleAccess::ADMIN : $primaryRoleId);
        } elseif ($primaryRoleId <= 0 || $primaryRoleId === 1) {
            return redirect('/admin/users')->with('error', 'Please select a valid primary role.');
        } elseif (
            \App\Support\RoleAccess::singletonRoleTaken($primaryRoleId, (int) $user->user_id)
            && $primaryRoleId !== $currentPrimaryRoleId
        ) {
            return redirect('/admin/users')
                ->with('error', \App\Support\RoleAccess::singletonRoleMessage($primaryRoleId));
        } elseif (! \App\Support\RoleAccess::isAssignableRoleId($primaryRoleId, $currentPrimaryRoleId)) {
            return redirect('/admin/users')->with('error', 'That role is not available to assign right now.');
        }

        $requestedAdditional = collect((array) $request->input('additional_roles', []))
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0 && $id !== $primaryRoleId)
            ->unique()
            ->values()
            ->all();

        // Admin / Maintenance / Purchaser may add or remove Maintenance / Purchaser additional roles.
        if ($requestedAdditional === []) {
            $additionalRoles = [];
        } else {
            $additionalRoles = \App\Support\RoleAccess::filterAllowedAdditionalRoles(
                $primaryRoleId,
                $requestedAdditional,
                true,
                true
            );
        }

        $allRoles = collect($additionalRoles)->push($primaryRoleId)->unique()->values()->all();
        $hasPurchaser = in_array(\App\Support\RoleAccess::PURCHASER, $allRoles, true);

        $user->user_role_id = $primaryRoleId;
        if (Schema::hasColumn('users_table', 'user_can_procurement')) {
            $user->user_can_procurement = $hasPurchaser;
        }
        $user->save();

        \App\Support\RoleAccess::syncRoles((int) $user->user_id, $primaryRoleId, $allRoles);

        return redirect('/admin/users')->with(
            'success',
            'Roles updated for '.$user->user_full_name.'.'
        );
    }

    public function updateUserEmail(Request $request, int $userId)
    {
        $user = User::query()->findOrFail($userId);

        $validator = \Illuminate\Support\Facades\Validator::make(
            $request->all(),
            [
                'email' => [
                    'required',
                    'email',
                    'max:255',
                    function (string $attribute, mixed $value, \Closure $fail) use ($userId) {
                        $email = strtolower(trim((string) $value));
                        $exists = User::query()
                            ->whereRaw('LOWER(user_email_address) = ?', [$email])
                            ->where('user_id', '!=', $userId)
                            ->exists();

                        if ($exists) {
                            $fail('That email is already assigned to another PaAyo user.');
                        }
                    },
                ],
            ],
            [
                'email.required' => 'Email is required.',
                'email.email' => 'Enter a valid email address.',
            ]
        );

        if ($validator->fails()) {
            return redirect('/admin/users')
                ->withErrors($validator)
                ->withInput()
                ->with('edit_email_user_id', $userId)
                ->with('edit_email_full_name', $user->user_full_name);
        }

        $email = strtolower(trim((string) $validator->validated()['email']));
        $previous = (string) ($user->user_email_address ?? '');
        $user->user_email_address = $email;
        $user->save();

        return redirect('/admin/users')->with(
            'success',
            $previous === $email
                ? 'Email unchanged for '.$user->user_full_name.'.'
                : 'Office 365 email updated for '.$user->user_full_name.'. Sign-in must use this exact address.'
        );
    }

    public function updateUserProcurementAccess(Request $request, int $userId)
    {
        if (! Schema::hasColumn('users_table', 'user_can_procurement')) {
            return redirect('/admin/users')->with('error', 'Procurement access column is not available yet. Run migrations.');
        }

        $user = User::query()->findOrFail($userId);
        $hasMaintenance = \App\Support\RoleAccess::hasRole(2, $user)
            || (int) $user->user_role_id === 2;
        $hasAdmin = \App\Support\RoleAccess::isAdmin($user)
            || (int) $user->user_role_id === 1;

        // Decision A: Admin (or Maintenance) may receive Purchaser portal access to drive procurement docs.
        if (! $hasMaintenance && ! $hasAdmin) {
            return redirect('/admin/users')->with(
                'error',
                'Procurement access can only be toggled for Administrator or Maintenance Personnel.'
            );
        }

        $enabled = $request->boolean('user_can_procurement');
        $user->user_can_procurement = $enabled;
        $user->save();

        $roleIds = \App\Support\RoleAccess::roleIds($user);
        if ($enabled && ! in_array(3, $roleIds, true)) {
            $roleIds[] = 3;
        }
        if (! $enabled) {
            // Keep Purchaser only if it is the primary role.
            if ((int) $user->user_role_id !== 3) {
                $roleIds = array_values(array_filter($roleIds, fn ($id) => (int) $id !== 3));
            }
        }
        \App\Support\RoleAccess::syncRoles((int) $user->user_id, (int) $user->user_role_id, $roleIds);

        return redirect('/admin/users')->with(
            'success',
            $enabled
                ? 'Procurement access enabled for '.$user->user_full_name.'. Use the portal switcher to open Purchaser.'
                : 'Procurement access disabled for '.$user->user_full_name.'.'
        );
    }

    public function deactivateUser(int $userId)
    {
        if (! Schema::hasColumn('users_table', 'user_status')) {
            return redirect('/admin/users')->with('error', 'User status is not set up yet. Run migrations first.');
        }

        $user = User::query()->find($userId);
        if (! $user) {
            return redirect('/admin/users')->with('error', 'User account not found.');
        }

        if ((int) Auth::id() === (int) $user->user_id) {
            return redirect('/admin/users')->with('error', 'You cannot deactivate your own account.');
        }

        if (! $user->isAccountActive()) {
            return redirect('/admin/users')->with('error', 'Account is already inactive.');
        }

        $user->user_status = 'Inactive';
        $user->save();

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->user_id)->delete();
        }

        return redirect('/admin/users')->with(
            'success',
            $user->user_full_name.' has been deactivated and can no longer sign in.'
        );
    }

    public function reactivateUser(int $userId)
    {
        if (! Schema::hasColumn('users_table', 'user_status')) {
            return redirect('/admin/users')->with('error', 'User status is not set up yet. Run migrations first.');
        }

        $user = User::query()->find($userId);
        if (! $user) {
            return redirect('/admin/users')->with('error', 'User account not found.');
        }

        if ($user->isAccountActive()) {
            return redirect('/admin/users')->with('error', 'Account is already active.');
        }

        $user->user_status = 'Active';
        $user->save();

        return redirect('/admin/users')->with(
            'success',
            $user->user_full_name.' has been reactivated and can sign in again.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Reports
    |--------------------------------------------------------------------------
    */

    public function makeReport(Request $request): View
    {
        $user = Auth::user();
        $employeeId = strtoupper(preg_replace('/\s+/', '', (string) ($user->user_employee_id ?? '')));

        if ($employeeId !== '' && preg_match('/^OMC\d{5}[FS]$/', $employeeId)) {
            $this->ensureStaffReporterAccount($user, $employeeId);
        }

        $walkInReports = collect();
        if (\App\Support\ReportGrouping::hasLoggedByColumn()) {
            $walkInReports = $this->adminLoggedReportsQuery((int) $user->user_id)
                ->paginate(8)
                ->withQueryString();
            \App\Support\ReportItems::attachToReports($walkInReports->getCollection());
        }

        return view('maintenance-personnel.reports.log-report', [
            'rooms' => $this->roomsForCampusReport(),
            'walkInReports' => $walkInReports,
            'prefillEmployeeId' => $employeeId,
            'reportLayout' => 'layouts.admin-layout',
            'reportPageTitle' => 'Make Report',
            'reportStoreUrl' => route('admin.reports.make.store'),
            'reportSubmitLabel' => 'Submit report',
            'reportLogTitle' => 'Reports you logged',
            'reportLogIntro' => 'Maintenance reports submitted from this admin Make Report page.',
            'reportDetailsBase' => '/maintenance/reports/details/',
        ]);
    }

    public function storeMakeReport(Request $request, \App\Services\ReportSubmissionService $reports)
    {
        $result = $reports->submit($request, (int) Auth::id());

        if (! ($result['success'] ?? false)) {
            return back()
                ->withErrors($result['errors'] ?? ['general' => $result['message'] ?? 'Unable to submit report.'])
                ->withInput();
        }

        return redirect()
            ->route('admin.reports.make')
            ->with('success', (string) ($result['message'] ?? 'Report submitted successfully.')
                .(!empty($result['severity']) ? ' Priority: '.$result['severity'].'.' : ''));
    }

    private function adminLoggedReportsQuery(int $userId)
    {
        return DB::table('reports_table')
            ->where('reports_table.report_logged_by', $userId)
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

    /**
     * Ensure the signed-in staff account can submit campus reports without
     * registering separately as a reporter.
     */
    private function ensureStaffReporterAccount($user, string $employeeId): void
    {
        if (! Schema::hasTable('reporters_table')) {
            return;
        }

        $existing = DB::table('reporters_table')
            ->whereRaw('UPPER(TRIM(reporter_employee_id)) = ?', [$employeeId])
            ->first();

        $suffix = substr($employeeId, -1);
        $type = $suffix === 'S' ? 'Staff' : 'Faculty';
        $fullName = trim((string) ($user->user_full_name ?? 'Administrator'));
        $parts = preg_split('/\s+/', $fullName) ?: [];
        $first = $parts[0] ?? 'Administrator';
        $last = count($parts) > 1 ? (string) end($parts) : $first;
        $middle = count($parts) > 2
            ? trim(implode(' ', array_slice($parts, 1, -1)))
            : '';

        $email = trim((string) ($user->user_email_address ?? ''));
        if ($email !== '' && DB::table('reporters_table')
            ->whereRaw('LOWER(TRIM(reporter_email_address)) = ?', [strtolower($email)])
            ->when($existing, fn ($q) => $q->where('reporter_id', '!=', $existing->reporter_id))
            ->exists()) {
            $email = '';
        }

        $payload = [
            'reporter_employee_id' => $employeeId,
            'reporter_full_name' => $fullName !== '' ? $fullName : 'Administrator',
            'reporter_email_address' => $email !== '' ? $email : null,
            'reporter_contact_number' => $user->user_contact_number ?: null,
            'reporter_status' => 'Active',
        ];

        if (\App\Support\ReporterImport::hasNameColumns()) {
            $payload['reporter_first_name'] = $first;
            $payload['reporter_middle_name'] = $middle !== '' ? $middle : null;
            $payload['reporter_last_name'] = $last;
        }

        if (\App\Support\ReporterImport::hasTypeColumn()) {
            $payload['reporter_employment_type'] = $type;
        }

        if ($existing) {
            $update = [
                'reporter_status' => 'Active',
                'reporter_full_name' => $payload['reporter_full_name'],
            ];
            if (! empty($payload['reporter_email_address'])) {
                $update['reporter_email_address'] = $payload['reporter_email_address'];
            }
            if (! empty($payload['reporter_contact_number'])) {
                $update['reporter_contact_number'] = $payload['reporter_contact_number'];
            }
            if (\App\Support\ReporterImport::hasNameColumns()) {
                $update['reporter_first_name'] = $payload['reporter_first_name'];
                $update['reporter_middle_name'] = $payload['reporter_middle_name'];
                $update['reporter_last_name'] = $payload['reporter_last_name'];
            }
            if (\App\Support\ReporterImport::hasTypeColumn()) {
                $update['reporter_employment_type'] = $type;
            }

            DB::table('reporters_table')
                ->where('reporter_id', $existing->reporter_id)
                ->update($update);

            return;
        }

        if (Schema::hasColumn('reporters_table', 'reporter_created_at')) {
            $payload['reporter_created_at'] = now();
        }

        DB::table('reporters_table')->insert($payload);
    }

    private function roomsForCampusReport()
    {
        $equipmentCountSub = \App\Support\ReportGrouping::applyReporterEquipmentFilters(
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

    public function systemReports()
    {
        return redirect('/admin/reports/maintenance-history');
    }

    public function approvalLogs(Request $request): View
    {
        $filters = $this->systemReportFilters($request);
        $rows = $this->emptyReportPager($request);

        if (Schema::hasTable('approval_logs_table')) {
            $query = DB::table('approval_logs_table')
                ->leftJoin('users_table', 'users_table.user_id', '=', 'approval_logs_table.approval_log_approved_by');

            $select = [
                'approval_logs_table.approval_log_id',
                'approval_logs_table.approval_log_reference_type',
                'approval_logs_table.approval_log_reference_id',
                'approval_logs_table.approval_log_approval_status',
                'approval_logs_table.approval_log_approval_remarks',
                'approval_logs_table.approval_log_approved_at',
                'users_table.user_full_name as officer_name',
            ];
            if (Schema::hasColumn('approval_logs_table', 'approval_log_level')) {
                $select[] = 'approval_logs_table.approval_log_level';
            }
            $query->select($select);
            $this->applyDateFilter($query, 'approval_logs_table.approval_log_approved_at', $filters);

            if ($filters['q'] !== '') {
                $needle = '%'.$filters['q'].'%';
                $query->where(function ($q) use ($needle) {
                    $q->where('users_table.user_full_name', 'like', $needle)
                        ->orWhere('approval_logs_table.approval_log_approval_status', 'like', $needle)
                        ->orWhere('approval_logs_table.approval_log_approval_remarks', 'like', $needle)
                        ->orWhere('approval_logs_table.approval_log_reference_type', 'like', $needle);
                });
            }

            $rows = $query->orderByDesc('approval_logs_table.approval_log_approved_at')->paginate(8)->withQueryString();
        }

        return view('admin.reports.approval-logs', [
            'rows' => $rows,
            'filters' => $filters,
        ]);
    }

    public function auditLogs()
    {
        return redirect('/admin/reports/approval-logs');
    }

    public function maintenanceHistory(Request $request): View
    {
        $filters = $this->systemReportFilters($request);
        $rows = new LengthAwarePaginator([], 0, 10, max(1, (int) $request->query('page', 1)), [
            'path' => $request->url(),
            'query' => $request->query(),
        ]);
        $byStatus = collect();
        $repeatEquipment = collect();
        $avgCloseHours = null;

        if (Schema::hasTable('reports_table')) {
            $base = DB::table('reports_table')
                ->leftJoin('rooms_table', 'rooms_table.room_id', '=', 'reports_table.report_room_id')
                ->leftJoin('floors_table', 'rooms_table.room_floor_id', '=', 'floors_table.floor_id')
                ->leftJoin('buildings_table', 'floors_table.floor_building_id', '=', 'buildings_table.building_id')
                ->leftJoin('equipment_table', 'equipment_table.equipment_id', '=', 'reports_table.report_equipment_id')
                ->leftJoin('users_table as technicians', 'technicians.user_id', '=', 'reports_table.report_assigned_personnel_id')
                ->leftJoin('reporters_table', 'reporters_table.reporter_employee_id', '=', 'reports_table.report_reporter_employee_id');

            $this->applyDateFilter($base, 'reports_table.report_submitted_at', $filters);

            if ($filters['q'] !== '') {
                $needle = '%'.$filters['q'].'%';
                $base->where(function ($q) use ($needle) {
                    $q->where('equipment_table.equipment_name', 'like', $needle)
                        ->orWhere('reports_table.report_unlisted_equipment_name', 'like', $needle)
                        ->orWhere('reports_table.report_suggested_issue', 'like', $needle)
                        ->orWhere('reports_table.report_current_status', 'like', $needle)
                        ->orWhere('rooms_table.room_name', 'like', $needle)
                        ->orWhere('buildings_table.building_name', 'like', $needle)
                        ->orWhere('technicians.user_full_name', 'like', $needle);
                });
            }

            $byStatus = (clone $base)
                ->select('reports_table.report_current_status', DB::raw('COUNT(*) as total'))
                ->groupBy('reports_table.report_current_status')
                ->pluck('total', 'report_current_status');

            $closed = (clone $base)->whereIn('reports_table.report_current_status', ['Resolved', 'Rejected', 'For Replacement']);
            $avgCloseHours = (clone $closed)->avg(DB::raw('TIMESTAMPDIFF(HOUR, reports_table.report_submitted_at, reports_table.report_updated_at)'));

            $repeatEquipment = (clone $base)
                ->select(
                    DB::raw("COALESCE(equipment_table.equipment_name, reports_table.report_unlisted_equipment_name, 'Unlisted') as equipment_label"),
                    DB::raw('COUNT(*) as report_count')
                )
                ->groupBy('equipment_label')
                ->having('report_count', '>=', 2)
                ->orderByDesc('report_count')
                ->limit(8)
                ->get();

            $rows = (clone $base)
                ->select(
                    'reports_table.report_id',
                    'reports_table.report_current_status',
                    'reports_table.report_urgency_level',
                    'reports_table.report_submitted_at',
                    'reports_table.report_updated_at',
                    'reports_table.report_suggested_issue',
                    'reports_table.report_unlisted_equipment_name',
                    'equipment_table.equipment_name',
                    'rooms_table.room_name',
                    'buildings_table.building_name',
                    'technicians.user_full_name as technician_name'
                )
                ->orderByDesc('reports_table.report_submitted_at')
                ->paginate(8)
                ->withQueryString();
        }

        return view('admin.reports.maintenance-history', [
            'rows' => $rows,
            'filters' => $filters,
            'filed' => (int) $byStatus->sum(),
            'resolved' => (int) ($byStatus['Resolved'] ?? 0),
            'rejected' => (int) ($byStatus['Rejected'] ?? 0),
            'replacement' => (int) ($byStatus['For Replacement'] ?? 0),
            'pending' => (int) ($byStatus['Pending'] ?? 0),
            'processing' => (int) ($byStatus['Processing'] ?? 0),
            'avgCloseHours' => $avgCloseHours,
            'repeatEquipment' => $repeatEquipment,
        ]);
    }

    public function procurementHistory()
    {
        return redirect('/admin/reports/maintenance-history');
    }

    public function receivingSummary(Request $request): View
    {
        $filters = $this->systemReportFilters($request);
        $rows = $this->emptyReportPager($request);
        $accepted = 0;
        $returned = 0;
        $withOr = 0;
        $inventoryLines = 0;

        if (Schema::hasTable('receiving_reports_table')) {
            $query = DB::table('receiving_reports_table');
            $dateCol = Schema::hasColumn('receiving_reports_table', 'receiving_report_date')
                ? 'receiving_reports_table.receiving_report_date'
                : 'receiving_reports_table.receiving_report_created_at';
            $this->applyDateFilter($query, $dateCol, $filters);

            if (Schema::hasTable('physical_suppliers_table')) {
                $query->leftJoin('physical_suppliers_table', 'physical_suppliers_table.supplier_id', '=', 'receiving_reports_table.receiving_report_supplier_id');
            }
            if (Schema::hasTable('online_suppliers_table')) {
                $query->leftJoin('online_suppliers_table', 'online_suppliers_table.supplier_id', '=', 'receiving_reports_table.receiving_report_supplier_id');
            }

            $select = [
                'receiving_reports_table.receiving_report_id',
                'receiving_reports_table.receiving_report_status',
                'receiving_reports_table.receiving_report_invoice_no',
                'receiving_reports_table.receiving_report_date',
                'receiving_reports_table.receiving_report_created_at',
                'receiving_reports_table.receiving_report_received_by_signature',
            ];
            if (Schema::hasColumn('receiving_reports_table', 'receiving_report_received_by_name')) {
                $select[] = 'receiving_reports_table.receiving_report_received_by_name';
            }
            $supplierParts = [];
            if (Schema::hasTable('physical_suppliers_table')) {
                $supplierParts[] = 'physical_suppliers_table.company_name';
            }
            if (Schema::hasTable('online_suppliers_table')) {
                $supplierParts[] = 'online_suppliers_table.shop_name';
            }
            $select[] = DB::raw(($supplierParts ? 'COALESCE('.implode(', ', $supplierParts).', ' : '')."'—'".($supplierParts ? ')' : '').' as supplier_name');

            $query->select($select);

            if ($filters['q'] !== '') {
                $needle = '%'.$filters['q'].'%';
                $query->where(function ($q) use ($needle) {
                    $q->where('receiving_reports_table.receiving_report_invoice_no', 'like', $needle)
                        ->orWhere('receiving_reports_table.receiving_report_status', 'like', $needle)
                        ->orWhere('receiving_reports_table.receiving_report_received_by_signature', 'like', $needle);
                    if (Schema::hasColumn('receiving_reports_table', 'receiving_report_received_by_name')) {
                        $q->orWhere('receiving_reports_table.receiving_report_received_by_name', 'like', $needle);
                    }
                });
            }

            $accepted = (clone $query)->whereIn('receiving_reports_table.receiving_report_status', BackOrders::RECEIVED_RR_STATUSES)->count();
            $returned = (clone $query)->where('receiving_reports_table.receiving_report_status', 'Returned')->count();
            $withOr = (clone $query)->whereNotNull('receiving_reports_table.receiving_report_invoice_no')
                ->where('receiving_reports_table.receiving_report_invoice_no', '!=', '')
                ->count();
            $rows = $query->orderByDesc('receiving_reports_table.receiving_report_id')->paginate(8)->withQueryString();
        }

        if (Schema::hasTable('receiving_report_items_table') && Schema::hasTable('receiving_reports_table')) {
            $itemQuery = DB::table('receiving_report_items_table')
                ->join('receiving_reports_table', 'receiving_reports_table.receiving_report_id', '=', 'receiving_report_items_table.receiving_report_id')
                ->whereIn('receiving_reports_table.receiving_report_status', BackOrders::RECEIVED_RR_STATUSES);
            $dateCol = Schema::hasColumn('receiving_reports_table', 'receiving_report_date')
                ? 'receiving_reports_table.receiving_report_date'
                : 'receiving_reports_table.receiving_report_created_at';
            $this->applyDateFilter($itemQuery, $dateCol, $filters);
            $inventoryLines = $itemQuery->count();
        }

        return view('admin.reports.receiving-summary', [
            'rows' => $rows,
            'filters' => $filters,
            'accepted' => $accepted,
            'returned' => $returned,
            'withOr' => $withOr,
            'inventoryLines' => $inventoryLines,
        ]);
    }

    public function userLoginLogs(Request $request): View
    {
        $filters = $this->systemReportFilters($request);
        $users = $this->emptyReportPager($request);
        $sessions = $this->emptyReportPager($request, 'sessions_page');

        if (Schema::hasTable('users_table')) {
            $query = DB::table('users_table')
                ->leftJoin('roles_table', 'roles_table.role_id', '=', 'users_table.user_role_id');

            if (Schema::hasTable('sessions')) {
                $query->leftJoin('sessions', 'sessions.user_id', '=', 'users_table.user_id');
            }

            $select = [
                'users_table.user_id',
                'users_table.user_full_name',
                'users_table.user_username',
                'users_table.user_employee_id',
                'roles_table.role_name',
            ];
            if (Schema::hasTable('sessions')) {
                $select[] = DB::raw('MAX(sessions.last_activity) as last_activity');
                $select[] = DB::raw('MAX(sessions.ip_address) as last_ip');
            } else {
                $select[] = DB::raw('NULL as last_activity');
                $select[] = DB::raw('NULL as last_ip');
            }

            $query->select($select)->groupBy(
                'users_table.user_id',
                'users_table.user_full_name',
                'users_table.user_username',
                'users_table.user_employee_id',
                'roles_table.role_name'
            );

            if ($filters['q'] !== '') {
                $needle = '%'.$filters['q'].'%';
                $query->where(function ($q) use ($needle) {
                    $q->where('users_table.user_full_name', 'like', $needle)
                        ->orWhere('users_table.user_username', 'like', $needle)
                        ->orWhere('roles_table.role_name', 'like', $needle);
                });
            }

            $users = $query->orderBy('users_table.user_full_name')->paginate(8)->withQueryString();
        }

        if (Schema::hasTable('sessions')) {
            $sessionQuery = DB::table('sessions')
                ->leftJoin('users_table', 'users_table.user_id', '=', 'sessions.user_id')
                ->leftJoin('roles_table', 'roles_table.role_id', '=', 'users_table.user_role_id')
                ->select(
                    'sessions.id',
                    'sessions.ip_address',
                    'sessions.user_agent',
                    'sessions.last_activity',
                    'users_table.user_full_name',
                    'users_table.user_username',
                    'roles_table.role_name'
                )
                ->whereNotNull('sessions.user_id')
                ->orderByDesc('sessions.last_activity');

            if ($filters['from'] !== '') {
                $sessionQuery->where('sessions.last_activity', '>=', \Carbon\Carbon::parse($filters['from'])->startOfDay()->timestamp);
            }
            if ($filters['to'] !== '') {
                $sessionQuery->where('sessions.last_activity', '<=', \Carbon\Carbon::parse($filters['to'])->endOfDay()->timestamp);
            }

            $sessions = $sessionQuery->paginate(8, ['*'], 'sessions_page')->withQueryString();
        }

        return view('admin.reports.user-login-logs', [
            'users' => $users,
            'sessions' => $sessions,
            'filters' => $filters,
        ]);
    }

    private function systemReportFilters(Request $request): array
    {
        return [
            'q' => trim((string) $request->query('q', '')),
            'from' => (string) $request->query('from', ''),
            'to' => (string) $request->query('to', ''),
        ];
    }

    private function emptyReportPager(Request $request, string $pageName = 'page'): LengthAwarePaginator
    {
        return new LengthAwarePaginator([], 0, 10, max(1, (int) $request->query($pageName, 1)), [
            'path' => $request->url(),
            'query' => $request->query(),
            'pageName' => $pageName,
        ]);
    }

    private function applyDateFilter($query, string $column, array $filters): void
    {
        if ($filters['from'] !== '') {
            $query->whereDate($column, '>=', $filters['from']);
        }
        if ($filters['to'] !== '') {
            $query->whereDate($column, '<=', $filters['to']);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Settings
    |--------------------------------------------------------------------------
    */

    public function campusSetupPin(): View
    {
        $setting = CampusSetupSetting::query()->first();

        return view('admin.settings.campus-setup-pin', [
            'setting' => $setting,
        ]);
    }

    public function maintenanceSettings()
    {
        return redirect('/admin/settings/campus-setup-pin');
    }

    public function notificationSettings()
    {
        return redirect('/admin/settings/campus-setup-pin');
    }

    public function systemSettings()
    {
        return redirect('/admin/settings/campus-setup-pin');
    }

    public function borrowFees(): View
    {
        abort_unless(RoleAccess::isAdmin(), 403);

        return view('admin.settings.borrow-fees', [
            'rates' => BorrowingFees::rates(),
            'lastUpdatedAt' => BorrowingFees::lastUpdatedAt(),
            'history' => BorrowingFees::history(15),
            'postRoute' => route('admin.settings.borrow-fees.update'),
        ]);
    }

    public function updateBorrowFees(Request $request)
    {
        abort_unless(RoleAccess::isAdmin(), 403);

        $cleanMoney = fn ($v) => is_string($v) ? str_replace([',', '₱', ' '], '', $v) : $v;
        $request->merge([
            'late_fee_per_day' => $cleanMoney($request->input('late_fee_per_day')),
            'damage_fee' => $cleanMoney($request->input('damage_fee')),
            'missing_fee' => $cleanMoney($request->input('missing_fee')),
        ]);

        $validated = $request->validate([
            'late_fee_per_day' => ['required', 'numeric', 'min:0', 'max:999999.99'],
            'damage_fee' => ['required', 'numeric', 'min:0', 'max:999999.99'],
            'missing_fee' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'change_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $changed = BorrowingFees::saveRates(
            (float) $validated['late_fee_per_day'],
            (float) $validated['damage_fee'],
            (float) ($validated['missing_fee'] ?? 0),
            Auth::user(),
            $validated['change_reason'] ?? null,
            \App\Support\AdminPortal::ADMIN
        );

        if (! $changed) {
            return back()->with('info', 'No changes were made to the borrowing fines.');
        }

        return back()->with('success', 'Borrowing fines updated and recorded in history.');
    }

    public function updateReportSla(Request $request)
    {
        abort_unless(RoleAccess::isAdmin(), 403);

        $validated = $request->validate([
            'sla' => ['required', 'array'],
            'sla.Critical.response_hours' => ['required', 'integer', 'min:1', 'max:720'],
            'sla.Critical.resolution_hours' => ['required', 'integer', 'min:1', 'max:2160'],
            'sla.High.response_hours' => ['required', 'integer', 'min:1', 'max:720'],
            'sla.High.resolution_hours' => ['required', 'integer', 'min:1', 'max:2160'],
            'sla.Medium.response_hours' => ['required', 'integer', 'min:1', 'max:720'],
            'sla.Medium.resolution_hours' => ['required', 'integer', 'min:1', 'max:2160'],
            'sla.Low.response_hours' => ['required', 'integer', 'min:1', 'max:720'],
            'sla.Low.resolution_hours' => ['required', 'integer', 'min:1', 'max:2160'],
        ]);

        \App\Support\ReportSla::saveRules($validated['sla']);

        return back()->with('success', 'Report SLA timeframes updated.');
    }

    public function updateCampusSetupPin(Request $request)
    {
        $setting = CampusSetupSetting::query()->first() ?? new CampusSetupSetting();

        $rules = [
            'campus_setup_pin' => ['required', 'string', 'min:4', 'max:20', 'confirmed'],
        ];

        if (!empty($setting->campus_setup_pin_hash)) {
            $rules['current_campus_setup_pin'] = ['required', 'string', 'min:4', 'max:20'];
        }

        $validated = $request->validate($rules, [
            'current_campus_setup_pin.required' => 'Please enter the current PIN before saving a new one.',
            'campus_setup_pin.confirmed' => 'The new PIN confirmation does not match.',
        ]);

        if (!empty($setting->campus_setup_pin_hash)) {
            if (!Hash::check((string) $validated['current_campus_setup_pin'], (string) $setting->campus_setup_pin_hash)) {
                return back()
                    ->withErrors([
                        'current_campus_setup_pin' => 'The current PIN is incorrect.',
                    ])
                    ->withInput();
            }
        }

        $setting->campus_setup_pin_hash = Hash::make($validated['campus_setup_pin']);
        $setting->campus_setup_pin_updated_by = Auth::id();
        $setting->campus_setup_pin_updated_at = now();
        $setting->save();

        return back()->with('success', 'Campus setup PIN updated successfully.');
    }
    // =====================================================
    // ADDED RIS ADMIN APPROVAL: SHOW SUBMITTED RIS RECORDS
    // =====================================================


    public function risApprovals(Request $request)
    {
        return $this->procurementReview($request);
    }

    public function startRisReview($risId)
    {
        $ris = DB::table('requisition_issue_slip_table')
            ->where('ris_id', $risId)
            ->first();

        abort_if(!$ris, 404);

        $this->markRisUnderReview($ris);

        if (request()->expectsJson() || request()->ajax()) {
            return response()->json(['status' => 'Under Review']);
        }

        return back();
    }

    public function printRis($risId)
    {
        $ris = DB::table('requisition_issue_slip_table')
            ->where('ris_id', $risId)
            ->first();

        abort_if(!$ris, 404, 'RIS not found.');

        if (in_array((string) ($ris->ris_status ?? ''), [
            RisWorkflow::ACCEPTED,
            RisWorkflow::FORWARDED,
            RisWorkflow::PRESIDENT_APPROVED,
            RisWorkflow::DIRECTLY_APPROVED,
            RisWorkflow::APPROVED_LEGACY,
        ], true)) {
            $this->fillIssuedFromRequestedOnAccept((int) $risId);
        }

        $risItems = $this->loadRisItemsWithLookups((int) $risId)->pad(10, null);

        $presidentName = null;
        if (
            Schema::hasTable('approval_logs_table')
            && !empty($ris->ris_approved_by_signature)
            && str_starts_with((string) $ris->ris_approved_by_signature, 'data:image')
        ) {
            try {
                $presidentApproval = DB::table('approval_logs_table')
                    ->leftJoin('users_table', 'approval_logs_table.approval_log_approved_by', '=', 'users_table.user_id')
                    ->where('approval_logs_table.approval_log_reference_type', 'RIS')
                    ->where('approval_logs_table.approval_log_reference_id', (int) $risId)
                    ->where('approval_logs_table.approval_log_level', 'President')
                    ->where('approval_logs_table.approval_log_approval_status', 'Approved')
                    ->select('users_table.user_full_name')
                    ->first();

                $presidentName = $presidentApproval->user_full_name ?? null;
            } catch (\Throwable $e) {
                $presidentName = null;
            }
        }

        $stamp = (string) ($ris->ris_updated_at ?? $ris->ris_status ?? $risId);
        $html = \App\Support\CachedFormPreview::html('ris-print:'.$risId.':'.$stamp.':v9', function () use ($ris, $risItems, $presidentName) {
            return view('admin.ris.print', [
                'ris' => $ris,
                'risItems' => $risItems,
                'presidentName' => $presidentName,
            ])->render();
        });

        return response($html)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'private, max-age=300');
    }

    public function risDetails($risId)
    {
        $ris = DB::table('requisition_issue_slip_table')
            ->where('ris_id', $risId)
            ->first();

        abort_if(!$ris, 404);

        $attachments = collect();
        if (Schema::hasTable('ris_attachments_table')) {
            $attachments = DB::table('ris_attachments_table')
                ->where('ris_id', $risId)
                ->orderBy('ris_attachment_original_name')
                ->get()
                ->map(fn ($file) => [
                    'id' => $file->ris_attachment_id,
                    'name' => $file->ris_attachment_original_name,
                    'size' => $file->ris_attachment_size ?? null,
                    'url' => AdminPortal::route('ris.attachments.preview', $file->ris_attachment_id),
                ]);
        }

        return response()->json([
            'ris_id' => $ris->ris_id,
            'form_number' => RisWorkflow::formNumber($ris),
            'attachments' => $attachments,
        ]);
    }

    public function approveRis(Request $request, $risId)
    {
        try {
            return $this->forwardRisToPresident($request, $risId);
        } catch (\Illuminate\Validation\ValidationException $e) {
            // Admin layouts only toast session('error'), so surface the validation message there too.
            return back()
                ->withErrors($e->errors())
                ->withInput($request->except('forward_attachment'))
                ->with('error', collect($e->errors())->flatten()->first() ?: 'Please check the forward details.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    private function forwardRisToPresident(Request $request, $risId)
    {
        return DB::transaction(function () use ($request, $risId) {
            $validated = $request->validate([
                'forward_details' => ['nullable', 'string', 'max:2000'],
                'forward_attachment' => ['nullable', 'array', 'max:'.RisForwardAttachments::MAX_FILES],
                'forward_attachment.*' => [
                    'file',
                    'max:10240',
                    'mimes:jpg,jpeg,png,gif,webp,pdf,doc,docx',
                ],
                'keep_forward_attachment' => ['nullable', 'array'],
                'keep_forward_attachment.*' => ['string', 'max:40'],
            ], [], [
                'forward_details' => 'forward details',
                'forward_attachment' => 'attachments',
                'forward_attachment.*' => 'attachment',
            ]);

            $presidentId = ReviewerAssignment::resolve($request, WorkflowNotifier::ROLE_PRESIDENT);

            $ris = DB::table('requisition_issue_slip_table')
                ->where('ris_id', $risId)
                ->lockForUpdate()
                ->first();

            abort_if(!$ris, 404);

            if (!RisWorkflow::isAccepted($ris) || !$ris->ris_requested_by_date) {
                return back()->with('error', 'Only accepted RIS records can be forwarded to the President.');
            }

            $risTotal = \App\Support\RisApprovalBudget::risTotal((int) $risId);
            $budgetLimit = \App\Support\RisApprovalBudget::limit();
            if (! RisWorkflow::wasReturnedByPresidentForRevision($ris) && ! \App\Support\RisApprovalBudget::requiresPresident($risTotal, $budgetLimit)) {
                return back()->with(
                    'error',
                    'This RIS total ('.\App\Support\RisApprovalBudget::formatPeso($risTotal).') is within the '.\App\Support\RisApprovalBudget::formatPeso($budgetLimit).' direct-approval budget limit. Please use Approve Directly instead.'
                );
            }

            $adminName = Auth::user()->user_full_name ?? 'Administrator';
            $forwardDetails = trim((string) ($validated['forward_details'] ?? ''));

            $uploaded = $request->file('forward_attachment', []);
            if ($uploaded instanceof \Illuminate\Http\UploadedFile) {
                $uploaded = [$uploaded];
            }
            $uploaded = array_values(array_filter((array) $uploaded));
            $keepKeys = array_values(array_filter(array_map(
                'strval',
                (array) $request->input('keep_forward_attachment', [])
            )));
            if (count($keepKeys) + count($uploaded) > RisForwardAttachments::MAX_FILES) {
                throw ValidationException::withMessages([
                    'forward_attachment' => 'You can attach up to '.RisForwardAttachments::MAX_FILES.' supporting files.',
                ]);
            }

            // Forward only: Approved by stays empty for the President.
            // Issued by is signed later on Sign RIS after President approval.
            $forwardPayload = [
                'ris_status' => 'Forwarded to President',
                'ris_approved_by_signature' => null,
                'ris_approved_by_date' => null,
                'ris_issued_by_signature' => null,
                'ris_issued_by_date' => null,
            ];

            if (Schema::hasColumn('requisition_issue_slip_table', 'ris_assigned_president_id')) {
                $forwardPayload['ris_assigned_president_id'] = $presidentId;
            }
            if (Schema::hasColumn('requisition_issue_slip_table', 'ris_forward_details')) {
                $forwardPayload['ris_forward_details'] = $forwardDetails !== '' ? $forwardDetails : null;
            }

            try {
                DB::table('requisition_issue_slip_table')
                    ->where('ris_id', $risId)
                    ->update($forwardPayload);
            } catch (\Throwable $e) {
                return back()->with(
                    'error',
                    'Could not forward this RIS. Run database migrations so "Forwarded to President" is a valid status.'
                );
            }

            $attachmentNames = RisForwardAttachments::sync((int) $risId, $keepKeys, $uploaded);
            \App\Support\CanvassWorkflow::syncStatusFromRis((int) $risId, RisWorkflow::FORWARDED);

            $presidentName = WorkflowNotifier::recipientName($presidentId, 'the President');
            $logRemarks = 'RIS forwarded to '.$presidentName.' by ' . $adminName . '.';
            if ($forwardDetails !== '') {
                $logRemarks .= ' Details: ' . $forwardDetails;
            }
            if ($attachmentNames !== []) {
                $logRemarks .= ' Attachments: ' . implode(', ', $attachmentNames) . '.';
            }

            try {
                DB::table('approval_logs_table')->insert([
                    'approval_log_reference_type' => 'RIS',
                    'approval_log_reference_id' => (int) $risId,
                    'approval_log_level' => 'Admin',
                    'approval_log_approved_by' => Auth::id(),
                    'approval_log_approval_status' => 'Forwarded to President',
                    'approval_log_approval_remarks' => $logRemarks,
                    'approval_log_approved_at' => now(),
                ]);
            } catch (\Throwable $e) {
                // Ignore logging failures
            }

            $notifyMessage = RisWorkflow::formNumber($ris) . ' was forwarded by Administrator.';
            if ($forwardDetails !== '') {
                $notifyMessage .= ' ' . \Illuminate\Support\Str::limit($forwardDetails, 100);
            }

            WorkflowNotifier::toUser(
                $presidentId,
                WorkflowNotifier::ROLE_PRESIDENT,
                'RIS ready for presidential review',
                $notifyMessage,
                'ris_forwarded',
                'RIS',
                (int) $risId,
                '/president/canvass-review'
            );

            return redirect()
                ->to(AdminPortal::route('digital-signatures.sign-ris', ['filter' => 'for_decision']))
                ->with('success', 'Successfully sent to '.$presidentName.'.');
        });
    }

    public function acceptRis(Request $request, $risId)
    {
        try {
            $result = DB::transaction(function () use ($risId) {
                $result = $this->acceptProcurementRisById((int) $risId);

                if ($result !== true && $result !== 'not_found') {
                    // Throwing (not returning) rolls back anything written before the failure.
                    throw new \RuntimeException($result === 'not_reviewable'
                        ? 'Only submitted procurement requests can be accepted.'
                        : $result);
                }

                return $result;
            });
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        abort_if($result === 'not_found', 404);

        return redirect()
            ->to(AdminPortal::route('digital-signatures.sign-ris', ['filter' => 'for_decision']))
            ->with('success', 'RIS accepted. Continue on Ready to Sign.');
    }

    public function bulkAcceptRis(Request $request)
    {
        $validated = $request->validate([
            'ris_ids' => ['required', 'array', 'min:1'],
            'ris_ids.*' => ['required', 'integer', 'distinct'],
        ]);

        $ids = array_values(array_unique(array_map('intval', $validated['ris_ids'])));
        $accepted = 0;
        $skipped = 0;

        try {
            DB::transaction(function () use ($ids, &$accepted, &$skipped) {
                foreach ($ids as $risId) {
                    $result = $this->acceptProcurementRisById($risId);

                    if ($result === true) {
                        $accepted++;
                        continue;
                    }

                    if ($result === 'not_found' || $result === 'not_reviewable') {
                        $skipped++;
                        continue;
                    }

                    throw new \RuntimeException($result);
                }
            });
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        if ($accepted === 0) {
            return back()->with(
                'error',
                'No selected requests could be accepted. Only submitted procurement requests can be accepted.'
            );
        }

        $message = $accepted === 1
            ? '1 RIS accepted. Continue on Ready to Sign.'
            : $accepted . ' RIS accepted. Continue on Ready to Sign.';

        if ($skipped > 0) {
            $message .= ' ' . $skipped . ' selected item' . ($skipped === 1 ? ' was' : 's were') . ' skipped.';
        }

        return redirect()
            ->to(AdminPortal::route('digital-signatures.sign-ris', ['filter' => 'for_decision']))
            ->with('success', $message);
    }

    /**
     * Accept a single procurement RIS inside an open DB transaction.
     *
     * @return true|string true on success, or an error/skip code string
     */
    private function acceptProcurementRisById(int $risId)
    {
        $ris = DB::table('requisition_issue_slip_table')
            ->where('ris_id', $risId)
            ->lockForUpdate()
            ->first();

        if (!$ris) {
            return 'not_found';
        }

        ReviewerAssignment::assertCanAct(
            isset($ris->ris_assigned_reviewer_id) ? (int) $ris->ris_assigned_reviewer_id : null,
            'RIS'
        );

        if (!$this->isAdminReviewable($ris->ris_status) || !$ris->ris_requested_by_date) {
            return 'not_reviewable';
        }

        $adminName = Auth::user()->user_full_name ?? 'Administrator';

        try {
            DB::table('requisition_issue_slip_table')
                ->where('ris_id', $risId)
                ->update(array_filter([
                    'ris_status' => RisWorkflow::ACCEPTED,
                    'ris_updated_at' => Schema::hasColumn('requisition_issue_slip_table', 'ris_updated_at') ? now() : null,
                ], fn ($value) => $value !== null));
        } catch (\Throwable $e) {
            return 'Could not accept this RIS. Run database migrations so "Accepted" is a valid status.';
        }

        try {
            DB::table('approval_logs_table')->insert([
                'approval_log_reference_type' => 'RIS',
                'approval_log_reference_id' => $risId,
                'approval_log_level' => 'Admin',
                'approval_log_approved_by' => Auth::id(),
                'approval_log_approval_status' => 'Accepted',
                'approval_log_approval_remarks' => 'RIS accepted by ' . $adminName . '. Ready for Ready to Sign decision.',
                'approval_log_approved_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // Ignore logging failures
        }

        // Accept means the submitted lines are fine. The purchaser can only
        // enter Issued after a return for revision, so copy Requested into Issued.
        $this->fillIssuedFromRequestedOnAccept($risId);

        return true;
    }

    /**
     * On a first accept, Issued was never entered. Set it to Requested.
     * A resubmit after revision already has the purchaser's Issued values.
     */
    private function fillIssuedFromRequestedOnAccept(int $risId): void
    {
        if (! Schema::hasTable('requisition_issue_slip_items_table')
            || ! Schema::hasColumn('requisition_issue_slip_items_table', 'ris_quantity_issued')
            || ! Schema::hasColumn('requisition_issue_slip_items_table', 'ris_quantity_requested')) {
            return;
        }

        $returnedForRevision = Schema::hasTable('ris_revision_notes_table')
            && DB::table('ris_revision_notes_table')
                ->where('ris_id', $risId)
                ->whereIn('ris_revision_type', [
                    RisWorkflow::MINOR_REVISION,
                    RisWorkflow::PRESIDENT_REVISION,
                ])
                ->exists();

        if ($returnedForRevision) {
            return;
        }

        $items = DB::table('requisition_issue_slip_items_table')
            ->where('ris_id', $risId)
            ->get();

        foreach ($items as $item) {
            $requested = max(0, (int) ($item->ris_quantity_requested ?? 0));
            $update = ['ris_quantity_issued' => $requested];

            if (Schema::hasColumn('requisition_issue_slip_items_table', 'ris_total_amount')) {
                $unitCost = (float) ($item->ris_unit_cost ?? 0);
                $update['ris_total_amount'] = round($requested * $unitCost, 2);
            }

            DB::table('requisition_issue_slip_items_table')
                ->where('ris_item_id', $item->ris_item_id)
                ->update($update);
        }
    }

    public function updateRisBudgetLimit(Request $request)
    {
        abort_unless(\App\Support\AdminPortal::canActOnRis(), 403, 'Only the School Administrator can update the approval budget limit.');

        $cleanMoney = static function ($raw): string {
            return preg_replace('/[^0-9.]/', '', (string) ($raw ?? '')) ?? '';
        };

        $request->merge([
            'direct_approve_limit' => $cleanMoney($request->input('direct_approve_limit')),
            'direct_approve_excess_limit' => $cleanMoney($request->input('direct_approve_excess_limit', '0')) ?: '0',
        ]);

        $validated = $request->validate([
            'direct_approve_limit' => ['required', 'numeric', 'min:0', 'max:999999999.99'],
            'direct_approve_excess_limit' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
            'threshold_reason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'threshold_reason.required' => 'Please enter a reason for changing the approval threshold.',
        ]);

        $oldLimit = \App\Support\RisApprovalBudget::limit();
        $oldExcess = \App\Support\RisApprovalBudget::excessLimit();

        $limit = (float) $validated['direct_approve_limit'];
        $excess = (float) ($validated['direct_approve_excess_limit'] ?? 0);
        $reason = trim((string) ($validated['threshold_reason'] ?? ''));

        $saved = \App\Support\RisApprovalBudget::saveLimit($limit, (int) Auth::id(), $excess);
        $ceiling = \App\Support\RisApprovalBudget::maxDirectLimit($saved, $excess);

        $changed = abs($oldLimit - $saved) >= 0.005 || abs($oldExcess - $excess) >= 0.005;
        if ($changed || $reason !== '') {
            $actorName = trim((string) (Auth::user()->user_full_name ?? Auth::user()->name ?? 'School Administrator'));
            $logId = \App\Support\RisApprovalBudget::recordChange(
                $oldLimit,
                $saved,
                $oldExcess,
                $excess,
                (int) Auth::id(),
                $actorName,
                $reason
            );

            $notifBody = $actorName.' updated the Direct Approval Threshold from '
                .\App\Support\RisApprovalBudget::formatPeso($oldLimit)
                .' to '.\App\Support\RisApprovalBudget::formatPeso($saved)
                .($excess > 0 ? (' (+ '.\App\Support\RisApprovalBudget::formatPeso($excess).' excess)') : '')
                .($reason !== '' ? ('. Reason: '.$reason) : '.');

            \App\Support\WorkflowNotifier::toRole(
                \App\Support\WorkflowNotifier::ROLE_PRESIDENT,
                'Approval Threshold Updated',
                $notifBody,
                'approval_threshold_updated',
                'ApprovalThreshold',
                $logId,
                '/president/canvass-review'
            );
        }

        $msg = $excess > 0
            ? 'Approval threshold updated to '.\App\Support\RisApprovalBudget::formatPeso($saved).' (+ '.\App\Support\RisApprovalBudget::formatPeso($excess).' excess allowance, max '.\App\Support\RisApprovalBudget::formatPeso($ceiling).'). Above '.\App\Support\RisApprovalBudget::formatPeso($ceiling).' must be forwarded to the President.'
            : 'Approval threshold updated to '.\App\Support\RisApprovalBudget::formatPeso($saved).'. Requests above this amount must be forwarded to the President.';

        return back()->with('success', $msg);
    }

    public function directApproveForm(Request $request, $risId)
    {
        $mode = strtolower($request->query('mode', 'direct'));
        if ($mode === 'forward-back') {
            $mode = 'forward';
        }
        if (! in_array($mode, ['direct', 'forward', 'cosign'], true)) {
            $mode = 'direct';
        }

        $ris = DB::table('requisition_issue_slip_table')
            ->where('ris_id', $risId)
            ->first();

        abort_if(!$ris, 404);

        if ($mode === 'cosign') {
            if (!RisWorkflow::needsAdminIssuedBy($ris)) {
                abort(403, 'Only President-approved RIS records awaiting Issued by can be signed here.');
            }
        } elseif (!RisWorkflow::isAccepted($ris) || empty($ris->ris_requested_by_date)) {
            abort(403, 'Only accepted RIS records can be signed by Administrator on Sign RIS.');
        } elseif ($mode === 'direct' && ! RisWorkflow::allowsDirectApprove($ris)) {
            abort(403, 'This RIS was returned by the President. Forward it to the President again instead of approving directly.');
        }

        $risItems = $this->loadRisItemsWithLookups((int) $risId);

        $supportingDocuments = collect();
        if (Schema::hasTable('ris_attachments_table')) {
            $supportingDocuments = DB::table('ris_attachments_table')
                ->where('ris_id', $risId)
                ->orderBy('ris_attachment_original_name')
                ->get();
        }

        $savedSignatures = UserSignatureLibrary::forUser((int) Auth::id());
        $forwardAttachments = $mode === 'forward' ? RisForwardAttachments::listed($ris) : [];

        \App\Support\CanvassWorkflow::ensureAtpDraftsForApprovedRis((int) $risId);
        $linkedAtps = \App\Support\CanvassWorkflow::linkedAtpsByRisIds([(int) $risId])
            ->get((int) $risId, collect())
            ->values();

        return view('admin.procurement-review._direct-approve-form', [
            'ris' => $ris,
            'risItems' => $risItems,
            'linkedAtps' => $linkedAtps,
            'mode' => $mode,
            'supportingDocuments' => $supportingDocuments,
            'savedSignatures' => $savedSignatures,
            'forwardAttachments' => $forwardAttachments,
        ]);
    }

    public function storeSavedSignature(Request $request)
    {
        $validated = $request->validate([
            'signature_label' => ['nullable', 'string', 'max:120'],
            'signature_image' => ['nullable', 'string', 'max:2000000'],
            'signature_file' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ]);

        $userId = (int) Auth::id();
        $label = isset($validated['signature_label']) ? trim((string) $validated['signature_label']) : null;

        if (!UserSignatureLibrary::canSaveMore($userId)) {
            return response()->json([
                'ok' => false,
                'message' => 'You can save up to 4 signatures only. Remove one from your list first.',
                'max' => UserSignatureLibrary::MAX_PER_USER,
                'signatures' => UserSignatureLibrary::forUser($userId)->map(fn ($item) => [
                    'id' => (int) $item->user_signature_id,
                    'label' => (string) ($item->user_signature_label ?? 'Signature'),
                    'preview_url' => (string) ($item->preview_url ?? ''),
                ])->values(),
            ], 422);
        }

        $row = null;

        if ($request->hasFile('signature_file')) {
            $row = UserSignatureLibrary::storeFromUpload($userId, $request->file('signature_file'), $label);
        } else {
            $row = UserSignatureLibrary::storeFromDataUrl(
                $userId,
                (string) ($validated['signature_image'] ?? ''),
                $label
            );
        }

        if (!$row) {
            return response()->json([
                'ok' => false,
                'message' => 'Could not save that signature. Use a PNG/JPG under 2 MB.',
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'signature' => [
                'id' => (int) $row->user_signature_id,
                'label' => (string) ($row->user_signature_label ?? 'Signature'),
                'preview_url' => (string) ($row->preview_url ?? ''),
            ],
            'max' => UserSignatureLibrary::MAX_PER_USER,
            'signatures' => UserSignatureLibrary::forUser($userId)->map(fn ($item) => [
                'id' => (int) $item->user_signature_id,
                'label' => (string) ($item->user_signature_label ?? 'Signature'),
                'preview_url' => (string) ($item->preview_url ?? ''),
            ])->values(),
        ]);
    }

    public function destroySavedSignature(Request $request, $signatureId)
    {
        $deleted = UserSignatureLibrary::deleteForUser((int) Auth::id(), (int) $signatureId);
        if (!$deleted) {
            return response()->json([
                'ok' => false,
                'message' => 'Signature not found.',
            ], 404);
        }

        return response()->json([
            'ok' => true,
            'signatures' => UserSignatureLibrary::forUser((int) Auth::id())->map(fn ($item) => [
                'id' => (int) $item->user_signature_id,
                'label' => (string) ($item->user_signature_label ?? 'Signature'),
                'preview_url' => (string) ($item->preview_url ?? ''),
            ])->values(),
        ]);
    }

    public function directApproveRis(Request $request, $risId)
    {
        return DB::transaction(function () use ($request, $risId) {

            // =====================================================
            // VALIDATE INPUT — Checked by, Issued by, reason, proof
            // =====================================================

            $validated = $request->validate([
                'ris_checked_by' => ['required', 'string', 'max:255'],
                'ris_checked_by_date' => ['required', 'string', 'max:20'],
                'ris_checked_by_signature_image' => ['nullable', 'string', 'max:2000000'],
                'ris_checked_by_signature_file' => ['nullable', 'image', 'max:2048'],
                'ris_issued_by' => ['required', 'string', 'max:255'],
                'ris_issued_by_date' => ['required', 'string', 'max:20'],
                'ris_issued_by_signature_image' => ['nullable', 'string', 'max:2000000'],
                'ris_issued_by_signature_file' => ['nullable', 'image', 'max:2048'],
                'direct_approval_reason' => ['required', 'string', 'max:2000'],
                'direct_approval_proof' => [
                    'nullable',
                    'file',
                    'max:10240',
                    'mimes:jpg,jpeg,png,gif,webp,pdf,doc,docx',
                ],
            ]);

            $checkedDate = $this->parseFlexibleDate($validated['ris_checked_by_date']);
            if (!$checkedDate) {
                return back()->with(
                    'error',
                    'Checked by date must be a valid date (mm/dd/yyyy).'
                );
            }

            $issuedDate = $this->parseFlexibleDate($validated['ris_issued_by_date']);
            if (!$issuedDate) {
                return back()->with(
                    'error',
                    'Issued by date must be a valid date (mm/dd/yyyy).'
                );
            }

            $reason = trim($validated['direct_approval_reason']);
            if ($reason === '') {
                return back()->with(
                    'error',
                    'Please provide a reason for this direct approval.'
                );
            }

            // =====================================================
            // GET AND LOCK RIS
            // =====================================================

            $ris = DB::table('requisition_issue_slip_table')
                ->where('ris_id', $risId)
                ->lockForUpdate()
                ->first();

            abort_if(!$ris, 404);

            // =====================================================
            // VALIDATE RIS
            // Only Accepted RIS can be directly approved on Sign RIS
            // =====================================================

            if (!RisWorkflow::isAccepted($ris) || empty($ris->ris_requested_by_date)) {
                return back()->with(
                    'error',
                    'Only accepted RIS records can be directly approved on Sign RIS.'
                );
            }

            if (! RisWorkflow::allowsDirectApprove($ris)) {
                return back()->with(
                    'error',
                    'This RIS was returned by the President. Forward it to the President again — Approve Directly is only for fresh RIS records.'
                );
            }

            $risTotal = \App\Support\RisApprovalBudget::risTotal((int) $risId);
            $budgetLimit = \App\Support\RisApprovalBudget::limit();
            if (\App\Support\RisApprovalBudget::requiresPresident($risTotal, $budgetLimit)) {
                return back()->with(
                    'error',
                    'This RIS total ('.\App\Support\RisApprovalBudget::formatPeso($risTotal).') exceeds the '.\App\Support\RisApprovalBudget::formatPeso($budgetLimit).' direct-approval budget limit and must be forwarded to the President.'
                );
            }

            // =====================================================
            // DIRECTLY APPROVE RIS
            //
            // Admin fills Checked by + Issued by (bypasses President signing).
            // Reason/proof are recorded for President viewing.
            // Status = Directly Approved. Returned to Purchaser.
            // =====================================================

            $checkedSignature = $this->resolveSignatureFromRequest(
                $request,
                trim($validated['ris_checked_by']),
                'ris_checked_by_signature_image',
                'ris_checked_by_signature_file'
            );
            $issuedSignature = $this->resolveIssuedBySignature($request, trim($validated['ris_issued_by']));

            if (!RisWorkflow::isDrawnSignature($checkedSignature) || !RisWorkflow::isDrawnSignature($issuedSignature)) {
                return back()->with('error', 'Please add your signature for Checked by and Issued by before approving this RIS.');
            }

            $issuedError = RisWorkflow::assertPurchaserIssuedComplete((int) $risId);
            if ($issuedError) {
                return back()->withInput()->with('error', $issuedError);
            }

            $proofPath = null;
            $proofName = null;
            if ($request->hasFile('direct_approval_proof')) {
                $proof = $request->file('direct_approval_proof');
                $proofPath = $proof->store('ris-direct-approval-proofs/' . $risId, 'public');
                $proofName = $proof->getClientOriginalName();
            }

            $updatePayload = [
                'ris_status' => 'Directly Approved',
                'ris_approved_by_signature' => $checkedSignature,
                'ris_approved_by_date' => $checkedDate,
                'ris_issued_by_signature' => $issuedSignature,
                'ris_issued_by_date' => $issuedDate,
            ];

            if (Schema::hasColumn('requisition_issue_slip_table', 'ris_direct_approval_reason')) {
                $updatePayload['ris_direct_approval_reason'] = $reason;
            }
            if (Schema::hasColumn('requisition_issue_slip_table', 'ris_direct_approval_proof_path')) {
                $updatePayload['ris_direct_approval_proof_path'] = $proofPath;
            }
            if (Schema::hasColumn('requisition_issue_slip_table', 'ris_direct_approval_proof_name')) {
                $updatePayload['ris_direct_approval_proof_name'] = $proofName;
            }
            if (Schema::hasColumn('requisition_issue_slip_table', 'ris_direct_approval_at')) {
                $updatePayload['ris_direct_approval_at'] = now();
            }
            if (Schema::hasColumn('requisition_issue_slip_table', 'ris_direct_approval_by')) {
                $updatePayload['ris_direct_approval_by'] = Auth::id();
            }

            DB::table('requisition_issue_slip_table')
                ->where('ris_id', $risId)
                ->update($updatePayload);

            // Always return to the purchaser who owns this RIS (submitter, else creator).
            $ownerPurchaserId = RisWorkflow::ownerPurchaserId($ris);
            if (
                $ownerPurchaserId > 0
                && Schema::hasColumn('requisition_issue_slip_table', 'ris_submitted_by')
                && (int) ($ris->ris_submitted_by ?? 0) !== $ownerPurchaserId
            ) {
                DB::table('requisition_issue_slip_table')
                    ->where('ris_id', $risId)
                    ->update(['ris_submitted_by' => $ownerPurchaserId]);
            }

            $atpSignerName = trim((string) $request->input('atp_authorized_by_name', ''))
                ?: trim((string) ($request->input('ris_issued_by_name') ?: ($request->input('ris_checked_by_name') ?: (Auth::user()->user_full_name ?? 'School Administrator'))));
            $autoAtpIds = \App\Support\CanvassWorkflow::approveLinkedAtpsForRis(
                (int) $risId,
                $issuedSignature,
                $atpSignerName,
                (int) Auth::id()
            );
            \App\Support\CanvassWorkflow::syncStatusFromRis((int) $risId, RisWorkflow::DIRECTLY_APPROVED);

            if ($ownerPurchaserId > 0) {
                $atpSuffix = count($autoAtpIds) > 0
                    ? ' '.count($autoAtpIds).' approved ATP(s) are ready for Payment Method & RFC.'
                    : ' You may create an ATP.';
                WorkflowNotifier::toUser(
                    $ownerPurchaserId,
                    WorkflowNotifier::ROLE_PURCHASER,
                    'RIS approved by Administrator',
                    RisWorkflow::formNumber($ris).' was approved.'.$atpSuffix,
                    'ris_approved',
                    'RIS',
                    (int) $risId,
                    count($autoAtpIds) > 0 ? '/purchaser/authority-to-purchase' : '/purchaser/ris'
                );
            }

            WorkflowNotifier::toRole(
                WorkflowNotifier::ROLE_PRESIDENT,
                AdminPortal::label() . ' direct approval recorded',
                RisWorkflow::formNumber($ris)
                    . ' was directly approved by the ' . AdminPortal::label() . '. Reason: '
                    . \Illuminate\Support\Str::limit($reason, 120),
                'ris_direct_approved',
                'RIS',
                (int) $risId,
                '/president/direct-approvals'
            );

            // =====================================================
            // APPROVAL LOG
            // Keep a record that this was a Direct Approval
            // =====================================================

            try {
                DB::table('approval_logs_table')->insert([
                    'approval_log_reference_type' => 'RIS',
                    'approval_log_reference_id' => (int) $risId,
                    'approval_log_level' => 'Admin Approval',
                    'approval_log_approved_by' => Auth::id(),
                    'approval_log_approval_status' => 'Admin Approved',
                    'approval_log_approval_remarks' => 'RIS admin approved (Checked by: '
                        . trim($validated['ris_checked_by'])
                        . '; Issued by: '
                        . trim($validated['ris_issued_by'])
                        . '). Reason: '
                        . $reason
                        . ($proofName ? (' Proof: ' . $proofName . '.') : '')
                        . ' Returned to Purchaser and recorded for President.',
                    'approval_log_approved_at' => now(),
                ]);
            } catch (\Throwable $e) {
                // Approval must still succeed even if logging fails.
            }

            return redirect()
                ->to(AdminPortal::route('digital-signatures.sign-ris', [
                    'filter' => 'for_decision',
                ]))
                ->with(
                    'success',
                    'Directly approved and sent to '
                        . WorkflowNotifier::recipientName($ownerPurchaserId, 'the Purchaser')
                        . '. A copy stays in Signature History and is recorded for the President.'
                );
        });
    }

    public function downloadDirectApprovalProof(Request $request, $risId)
    {
        abort_unless(
            Schema::hasColumn('requisition_issue_slip_table', 'ris_direct_approval_proof_path'),
            404
        );

        $record = DB::table('requisition_issue_slip_table')
            ->where('ris_id', $risId)
            ->where('ris_status', RisWorkflow::DIRECTLY_APPROVED)
            ->first();

        abort_if(!$record, 404);

        $path = trim((string) ($record->ris_direct_approval_proof_path ?? ''));
        abort_if($path === '' || !Storage::disk('public')->exists($path), 404);

        $downloadName = trim((string) ($record->ris_direct_approval_proof_name ?? ''))
            ?: basename($path);

        if ($request->boolean('download')) {
            return Storage::disk('public')->download($path, $downloadName);
        }

        return app(RisController::class)->previewStoredFile(
            $path,
            $downloadName,
            \App\Support\AdminPortal::route('procurement-review.ris.direct-approval-proof', ['ris' => $risId, 'download' => 1])
        );
    }

    public function downloadForwardAttachment($risId)
    {
        abort_unless(
            Schema::hasColumn('requisition_issue_slip_table', 'ris_forward_attachment_path'),
            404
        );

        $record = DB::table('requisition_issue_slip_table')
            ->where('ris_id', $risId)
            ->first();

        abort_if(!$record, 404);

        $path = trim((string) ($record->ris_forward_attachment_path ?? ''));
        abort_if($path === '' || !Storage::disk('public')->exists($path), 404);

        $downloadName = trim((string) ($record->ris_forward_attachment_name ?? ''))
            ?: basename($path);

        return Storage::disk('public')->response($path, $downloadName);
    }

    public function downloadForwardAttachmentFile($risId, $attachment)
    {
        $file = RisForwardAttachments::find((int) $risId, (string) $attachment);
        abort_if(! $file || ! Storage::disk('public')->exists($file['path']), 404);

        return Storage::disk('public')->response($file['path'], $file['name']);
    }

    // =====================================================
    // ADDED RIS ADMIN APPROVAL: REJECT RIS
    // =====================================================

public function rejectRis(Request $request, $risId)
    {
        return $this->withRevisionImages($request, function (callable $storeImages) use ($request, $risId) {
            return $this->rejectRisWithImages($request, $risId, $storeImages);
        });
    }

    /**
     * Runs a "return for revision" action with optional proof images.
     * Images are stored inside the action (after its checks pass) and removed again
     * if the revision note was not committed.
     */
    private function withRevisionImages(Request $request, callable $action)
    {
        if ($imageError = RisRevisionImages::validationError($request)) {
            return back()->withInput($request->except(RisRevisionImages::FIELD))->with('error', $imageError);
        }

        $images = [];
        $committed = false;
        $storeImages = function (int $risId) use ($request, &$images): array {
            if (!RisRevisionImages::supported()) {
                return [];
            }
            $images = RisRevisionImages::store(RisRevisionImages::uploadedFiles($request), $risId);

            return $images;
        };

        try {
            $result = $action($storeImages);
            // The action returned normally, so its transaction committed (early error returns happen before any image is stored).
            $committed = true;

            return $result;
        } catch (\App\Exceptions\RevisionImageUploadException $e) {
            return back()->withInput($request->except(RisRevisionImages::FIELD))->with('error', $e->getMessage());
        } finally {
            if (!$committed) {
                RisRevisionImages::delete($images);
            }
        }
    }

    private function rejectRisWithImages(Request $request, $risId, callable $storeImages)
    {
        try {
            $purchaserId = ReviewerAssignment::resolve(
                $request,
                WorkflowNotifier::ROLE_PURCHASER,
                'assigned_purchaser_id'
            );
        } catch (ValidationException $e) {
            return back()->with('error', $e->getMessage());
        }

        return DB::transaction(function () use ($request, $risId, $storeImages, $purchaserId) {
            $ris = DB::table('requisition_issue_slip_table')
                ->where('ris_id', $risId)
                ->lockForUpdate()
                ->first();

            abort_if(!$ris, 404);

            if (
                (!$this->isAdminReviewable($ris->ris_status) && !RisWorkflow::isAccepted($ris))
                || !$ris->ris_requested_by_date
            ) {
                return back()->with(
                    'error',
                    'Only pending or accepted RIS records can be returned for revision.'
                );
            }

            $remarks = trim((string) $request->input('remarks', ''));
            if ($remarks === '') {
                return back()->with('error', 'Please provide amendment remarks to inform the Purchaser what needs to be revised.');
            }

            if ($this->isAdminReviewable($ris->ris_status)) {
                $this->markRisUnderReview($ris);
            }

            $images = $storeImages((int) $risId);
            $notifyPurchaserId = $purchaserId > 0
                ? $purchaserId
                : (int) ($ris->ris_submitted_by ?: ($ris->ris_created_by ?? 0));

            $update = [
                'ris_status' => RisWorkflow::MINOR_REVISION,
                'ris_rejection_reason' => $remarks,
                'ris_approved_by_signature' => null,
                'ris_approved_by_date' => null,
                'ris_issued_by_signature' => null,
                'ris_issued_by_date' => null,
            ];
            if ($notifyPurchaserId > 0 && Schema::hasColumn('requisition_issue_slip_table', 'ris_submitted_by')) {
                $update['ris_submitted_by'] = $notifyPurchaserId;
            }

            DB::table('requisition_issue_slip_table')
                ->where('ris_id', $risId)
                ->update($update);

            \App\Support\CanvassWorkflow::syncStatusFromRis((int) $risId, $revisionStatus);
            \App\Support\CanvassWorkflow::cleanupPendingAtpsForRis((int) $risId);

            $note = [
                'ris_id' => (int) $risId,
                'ris_revision_requested_by' => Auth::id(),
                'ris_revision_type' => RisWorkflow::MINOR_REVISION,
                'ris_revision_note' => $remarks,
                'ris_revision_created_at' => now(),
            ];
            if ($images !== []) {
                $note['ris_revision_images'] = RisRevisionImages::encode($images);
            }
            DB::table('ris_revision_notes_table')->insert($note);

            try {
                DB::table('approval_logs_table')->insert([
                    'approval_log_reference_type' => 'RIS',
                    'approval_log_reference_id' => (int) $risId,
                    'approval_log_level' => 'Admin',
                    'approval_log_approved_by' => Auth::id(),
                    'approval_log_approval_status' => RisWorkflow::MINOR_REVISION,
                    'approval_log_approval_remarks' => $remarks,
                    'approval_log_approved_at' => now(),
                ]);
            } catch (\Throwable $e) {
                // Ignore logging failures
            }

            if ($notifyPurchaserId > 0) {
                WorkflowNotifier::toUser(
                    $notifyPurchaserId,
                    WorkflowNotifier::ROLE_PURCHASER,
                    'RIS revision required',
                    RisWorkflow::formNumber($ris) . ': ' . $remarks . $this->revisionImagesSuffix($images),
                    'ris_revision',
                    'RIS',
                    (int) $risId,
                    '/purchaser/ris'
                );
            }

            \App\Support\CanvassWorkflow::syncStatusFromRis((int) $risId, RisWorkflow::MINOR_REVISION);
            \App\Support\CanvassWorkflow::cleanupPendingAtpsForRis((int) $risId);

            return back()->with(
                'success',
                'Successfully sent to ' . WorkflowNotifier::recipientName($notifyPurchaserId, 'the Purchaser')
                    . ' for amendment' . $this->revisionImagesSuffix($images) . '.'
            );
        });
    }

    public function finalRejectRis(Request $request, $risId)
    {
        $remarks = trim((string) $request->input('remarks', $request->input('rejection_reason', '')));
        if ($remarks === '') {
            return back()->with('error', 'Please provide rejection remarks.');
        }

        return $this->withRevisionImages($request, function (callable $storeImages) use ($request, $risId, $remarks) {
            return $this->finalRejectRisWithImages($request, $risId, $remarks, $storeImages);
        });
    }

    private function finalRejectRisWithImages(Request $request, $risId, string $remarks, callable $storeImages)
    {
        return DB::transaction(function () use ($risId, $remarks, $storeImages) {
            $ris = DB::table('requisition_issue_slip_table')
                ->where('ris_id', $risId)
                ->lockForUpdate()
                ->first();

            abort_if(!$ris, 404);

            if (
                (! $this->isAdminReviewable($ris->ris_status) && ! RisWorkflow::isAccepted($ris))
                || ! $ris->ris_requested_by_date
            ) {
                return back()->with('error', 'Only pending or accepted RIS records can be rejected.');
            }

            if ($this->isAdminReviewable($ris->ris_status)) {
                $this->markRisUnderReview($ris);
            }

            $images = $storeImages((int) $risId);
            $notifyPurchaserId = (int) ($ris->ris_submitted_by ?: ($ris->ris_created_by ?? 0));

            DB::table('requisition_issue_slip_table')
                ->where('ris_id', $risId)
                ->update([
                    'ris_status' => 'Rejected',
                    'ris_rejection_reason' => $remarks,
                ]);

            try {
                $note = [
                    'ris_id' => (int) $risId,
                    'ris_revision_requested_by' => Auth::id(),
                    'ris_revision_type' => 'Rejected',
                    'ris_revision_note' => $remarks,
                    'ris_revision_created_at' => now(),
                ];
                if ($images !== []) {
                    $note['ris_revision_images'] = RisRevisionImages::encode($images);
                }
                DB::table('ris_revision_notes_table')->insert($note);
            } catch (\Throwable $e) {
                if ($images !== []) {
                    throw $e;
                }
            }

            try {
                DB::table('approval_logs_table')->insert([
                    'approval_log_reference_type' => 'RIS',
                    'approval_log_reference_id' => (int) $risId,
                    'approval_log_level' => 'Admin',
                    'approval_log_approved_by' => Auth::id(),
                    'approval_log_approval_status' => 'Rejected',
                    'approval_log_approval_remarks' => $remarks,
                    'approval_log_approved_at' => now(),
                ]);
            } catch (\Throwable $e) {
                // Ignore logging failures
            }

            if ($notifyPurchaserId > 0) {
                WorkflowNotifier::toUser(
                    $notifyPurchaserId,
                    WorkflowNotifier::ROLE_PURCHASER,
                    'RIS rejected by Administrator',
                    RisWorkflow::formNumber($ris) . ': ' . $remarks . $this->revisionImagesSuffix($images),
                    'ris_rejected',
                    'RIS',
                    (int) $risId,
                    '/purchaser/ris'
                );
            }

            \App\Support\CanvassWorkflow::syncStatusFromRis((int) $risId, 'Rejected');
            \App\Support\CanvassWorkflow::cleanupPendingAtpsForRis((int) $risId);

            return back()->with(
                'success',
                'RIS rejected. ' . WorkflowNotifier::recipientName($notifyPurchaserId, 'The Purchaser')
                    . ' has been notified' . $this->revisionImagesSuffix($images) . '.'
            );
        });
    }

    private function adminReviewableStatuses(): array
    {
        return ['Submitted', 'Resubmitted', 'Under Review', 'Pending'];
    }

    private function isAdminReviewable(?string $status): bool
    {
        return in_array($status, $this->adminReviewableStatuses(), true);
    }

    private function revisionImagesSuffix(array $images): string
    {
        $count = count($images);

        return $count === 0 ? '' : ' (' . $count . ' image' . ($count === 1 ? '' : 's') . ' attached)';
    }

    private function markRisUnderReview(object $ris): void
    {
        if (!in_array($ris->ris_status, ['Submitted', 'Resubmitted'], true)) {
            return;
        }

        DB::table('requisition_issue_slip_table')
            ->where('ris_id', $ris->ris_id)
            ->update([
                'ris_status' => 'Under Review',
            ]);

        $ris->ris_status = 'Under Review';
    }

    public function requestCheck(Request $request)
    {
        return $this->redirectMoneyDocsAway();
        $filter = $request->query('status', 'pending');
        $empty = $this->emptyReportPager($request);

        if (!Schema::hasTable('request_check_table')) {
            return view('admin.request-check.index', [
                'rfcs' => $empty,
                'attachments' => collect(),
                'filter' => $filter,
                'counts' => ['pending' => 0, 'approved' => 0, 'rejected' => 0],
            ]);
        }

        $query = RequestForCheckController::reviewBaseQuery();
        $this->applyRfcActiveScope($query);

        if ($filter === 'pending') {
            $this->applyRfcPendingAdminScope($query);
        } elseif ($filter === 'approved') {
            $query->where('request_check_table.request_check_status', 'Approved');
        } elseif ($filter === 'rejected') {
            $query->where('request_check_table.request_check_status', 'Rejected');
        }

        $sortColumn = 'request_check_table.request_check_id';
        foreach ([
            'request_check_accounting_verified_at',
            'request_check_submitted_at',
            'request_check_created_at',
            'request_check_date',
        ] as $column) {
            if (Schema::hasColumn('request_check_table', $column)) {
                $sortColumn = 'request_check_table.'.$column;
                break;
            }
        }

        try {
            $rfcs = $query
                ->orderByDesc($sortColumn)
                ->orderByDesc('request_check_table.request_check_id')
                ->paginate(8)
                ->withQueryString();
        } catch (\Throwable $e) {
            $rfcs = $empty;
        }

        $rfcIds = $rfcs->getCollection()->pluck('request_check_id');
        $attachments = collect();
        if ($rfcIds->isNotEmpty() && Schema::hasTable('request_check_attachments_table')) {
            $attachments = DB::table('request_check_attachments_table')
                ->whereIn('request_check_id', $rfcIds)
                ->get()
                ->groupBy('request_check_id');
        }

        $counts = [
            'pending' => $this->countAdminRfcs('pending'),
            'approved' => $this->countAdminRfcs('approved'),
            'rejected' => $this->countAdminRfcs('rejected'),
        ];

        return view('admin.request-check.index', compact('rfcs', 'attachments', 'filter', 'counts'));
    }

    private function applyRfcActiveScope($query): void
    {
        if (!Schema::hasColumn('request_check_table', 'request_check_is_archived')) {
            return;
        }

        $query->where(function ($q) {
            $q->whereNull('request_check_table.request_check_is_archived')
                ->orWhere('request_check_table.request_check_is_archived', 0);
        });
    }

    private function applyRfcPendingAdminScope($query): void
    {
        $query->where(function ($q) {
            $q->whereIn('request_check_table.request_check_status', [
                'Pending',
                'Submitted',
                'Resubmitted',
                'Pending Admin Approval',
                'Under Review',
            ]);

            if (Schema::hasColumn('request_check_table', 'request_check_review_stage')) {
                $q->orWhere(function ($inner) {
                    $inner->where('request_check_table.request_check_status', 'Under Review')
                        ->where('request_check_table.request_check_review_stage', 'admin');
                });
            }
        });
    }

    private function countAdminRfcs(string $filter): int
    {
        try {
            $query = RequestForCheckController::reviewBaseQuery();
            $this->applyRfcActiveScope($query);
            if ($filter === 'pending') {
                $this->applyRfcPendingAdminScope($query);
            } elseif ($filter === 'approved') {
                $query->where('request_check_table.request_check_status', 'Approved');
            } else {
                $query->where('request_check_table.request_check_status', 'Rejected');
            }

            return (int) $query->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public function startRfcReview($id)
    {
        return $this->redirectMoneyDocsAway();
        return DB::transaction(function () use ($id) {
            $rfc = $this->lockAdminRfc($id);
            if (!is_object($rfc)) {
                return $rfc;
            }

            if ($rfc->request_check_status === 'Pending Admin Approval') {
                DB::table('request_check_table')->where('request_check_id', $id)->update([
                    'request_check_status' => 'Under Review',
                    'request_check_review_stage' => 'admin',
                    'request_check_updated_at' => now(),
                ]);
            }

            if (request()->expectsJson() || request()->ajax()) {
                return response()->json(['status' => 'Under Review']);
            }

            return back();
        });
    }

    public function approveRfc($id)
    {
        return $this->redirectMoneyDocsAway();
        return DB::transaction(function () use ($id) {
            $rfc = $this->lockAdminRfc($id);
            if (!is_object($rfc)) {
                return $rfc;
            }

            $adminName = Auth::user()->user_full_name ?? 'Administrator';

            DB::table('request_check_table')->where('request_check_id', $id)->update([
                'request_check_status' => 'Approved',
                'request_check_review_stage' => 'admin',
                'request_check_approved_by_user_id' => Auth::id(),
                'request_check_approved_at' => now(),
                'request_check_approved_by_signature' => $adminName,
                'request_check_approved_by_admin' => $adminName,
                'request_check_rejection_reason' => null,
                'request_check_updated_at' => now(),
            ]);

            return back()->with('success', 'Request for Check approved.');
        });
    }

    public function rejectRfc(Request $request, $id)
    {
        return $this->redirectMoneyDocsAway();
        $request->validate(['remarks' => ['required', 'string', 'max:5000']]);

        return DB::transaction(function () use ($request, $id) {
            $rfc = $this->lockAdminRfc($id);
            if (!is_object($rfc)) {
                return $rfc;
            }

            DB::table('request_check_table')->where('request_check_id', $id)->update([
                'request_check_status' => 'Rejected',
                'request_check_rejection_reason' => $request->input('remarks'),
                'request_check_updated_at' => now(),
            ]);

            return back()->with('success', 'Request for Check rejected.');
        });
    }

    public function reviseRfc(Request $request, $id)
    {
        return $this->redirectMoneyDocsAway();
        $request->validate(['remarks' => ['required', 'string', 'max:5000']]);

        return DB::transaction(function () use ($request, $id) {
            $rfc = $this->lockAdminRfc($id);
            if (!is_object($rfc)) {
                return $rfc;
            }

            DB::table('request_check_table')->where('request_check_id', $id)->update([
                'request_check_status' => 'Minor Revision',
                'request_check_review_stage' => null,
                'request_check_revision_notes' => $request->input('remarks'),
                'request_check_updated_at' => now(),
            ]);

            return back()->with('success', 'Request for Check returned to Purchaser for revision.');
        });
    }

    private function lockAdminRfc($id)
    {
        $rfc = DB::table('request_check_table')
            ->where('request_check_id', $id)
            ->lockForUpdate()
            ->first();

        if (!$rfc) {
            return back()->with('error', 'Request for Check not found.');
        }

        if ((int) ($rfc->request_check_is_archived ?? 0) === 1) {
            return back()->with('error', 'Archived Request for Check cannot be reviewed.');
        }

        $reviewable = $rfc->request_check_status === 'Pending Admin Approval'
            || ($rfc->request_check_status === 'Under Review' && $rfc->request_check_review_stage === 'admin');

        if (!$reviewable) {
            return back()->with('error', 'Only Request for Check records pending Administrator approval can be reviewed.');
        }

        return $rfc;
    }

    public function liquidationReports(Request $request)
    {
        return $this->redirectMoneyDocsAway();
        $filter = $request->query('status', 'pending');
        $empty = $this->emptyReportPager($request);

        if (!Schema::hasTable('liquidation_reports_table')) {
            return view('admin.liquidation-reports.index', [
                'reports' => $empty,
                'items' => collect(),
                'filter' => $filter,
                'counts' => ['pending' => 0, 'approved' => 0, 'rejected' => 0],
            ]);
        }

        $query = $this->adminLiqBaseQuery();
        $this->applyLiqActiveScope($query);
        $this->applyLiqStatusFilter($query, $filter);

        try {
            $reports = $query
                ->orderByDesc('liquidation_reports_table.liquidation_report_id')
                ->paginate(8)
                ->withQueryString();
        } catch (\Throwable $e) {
            $reports = $empty;
        }

        $ids = $reports->getCollection()->pluck('liquidation_report_id');
        $items = collect();
        if ($ids->isNotEmpty() && Schema::hasTable('liquidation_report_items_table')) {
            $itemsQuery = DB::table('liquidation_report_items_table')->whereIn('liquidation_report_id', $ids);
            if (Schema::hasColumn('liquidation_report_items_table', 'liquidation_item_id')) {
                $itemsQuery->orderBy('liquidation_item_id');
            }
            $items = $itemsQuery->get()->groupBy('liquidation_report_id');
        }

        $counts = [
            'pending' => $this->countAdminLiqs('pending'),
            'approved' => $this->countAdminLiqs('approved'),
            'rejected' => $this->countAdminLiqs('rejected'),
        ];

        return view('admin.liquidation-reports.index', compact('reports', 'items', 'filter', 'counts'));
    }

    private function adminLiqBaseQuery()
    {
        $query = DB::table('liquidation_reports_table');

        if (
            Schema::hasColumn('liquidation_reports_table', 'liquidation_report_receiving_report_id')
            && Schema::hasTable('receiving_reports_table')
        ) {
            $query->leftJoin(
                'receiving_reports_table',
                'liquidation_reports_table.liquidation_report_receiving_report_id',
                '=',
                'receiving_reports_table.receiving_report_id'
            );

            $select = ['liquidation_reports_table.*'];
            if (Schema::hasColumn('receiving_reports_table', 'receiving_report_form_number')) {
                $select[] = 'receiving_reports_table.receiving_report_form_number';
            }
            $query->select($select);
        }

        return $query;
    }

    private function applyLiqActiveScope($query): void
    {
        if (!Schema::hasColumn('liquidation_reports_table', 'liquidation_report_is_archived')) {
            return;
        }

        $query->where(function ($q) {
            $q->whereNull('liquidation_reports_table.liquidation_report_is_archived')
                ->orWhere('liquidation_reports_table.liquidation_report_is_archived', 0);
        });
    }

    private function applyLiqStatusFilter($query, string $filter): void
    {
        $statusCol = 'liquidation_reports_table.liquidation_report_status';
        $hasReviewStage = Schema::hasColumn('liquidation_reports_table', 'liquidation_report_review_stage');

        if ($filter === 'approved') {
            $query->where($statusCol, 'Approved');
            return;
        }

        if ($filter === 'rejected') {
            $query->where($statusCol, 'Rejected');
            return;
        }

        $query->where(function ($q) use ($statusCol, $hasReviewStage) {
            $q->whereIn($statusCol, ['Pending', 'Pending Admin Approval', 'Submitted', 'Resubmitted']);
            if ($hasReviewStage) {
                $q->orWhere(function ($inner) use ($statusCol) {
                    $inner->where($statusCol, 'Under Review')
                        ->where('liquidation_reports_table.liquidation_report_review_stage', 'admin');
                });
            } else {
                $q->orWhere($statusCol, 'Under Review');
            }
        });
    }

    private function countAdminLiqs(string $filter): int
    {
        $query = $this->adminLiqBaseQuery();
        $this->applyLiqActiveScope($query);
        $this->applyLiqStatusFilter($query, $filter);

        try {
            return (int) $query->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public function startLiqReview($id)
    {
        return $this->redirectMoneyDocsAway();
        return DB::transaction(function () use ($id) {
            $liq = $this->lockAdminLiq($id);
            if (!is_object($liq)) return $liq;
            if ($liq->liquidation_report_status === 'Pending Admin Approval') {
                DB::table('liquidation_reports_table')->where('liquidation_report_id', $id)->update([
                    'liquidation_report_status' => 'Under Review',
                    'liquidation_report_review_stage' => 'admin',
                    'liquidation_report_updated_at' => now(),
                ]);
            }
            if (request()->expectsJson() || request()->ajax()) {
                return response()->json(['status' => 'Under Review']);
            }
            return back();
        });
    }

    public function approveLiq($id)
    {
        return $this->redirectMoneyDocsAway();
        return DB::transaction(function () use ($id) {
            $liq = $this->lockAdminLiq($id);
            if (!is_object($liq)) return $liq;
            $name = Auth::user()->user_full_name ?? 'Administrator';
            DB::table('liquidation_reports_table')->where('liquidation_report_id', $id)->update([
                'liquidation_report_status' => 'Approved',
                'liquidation_report_review_stage' => 'admin',
                'liquidation_report_indorsed_by_supervisor' => $name,
                'liquidation_report_indorsed_by_date' => now()->toDateString(),
                'liquidation_report_recommending_approval' => $name,
                'liquidation_report_updated_at' => now(),
            ]);
            return back()->with('success', 'Liquidation Report endorsed and approved.');
        });
    }

    public function rejectLiq(Request $request, $id)
    {
        return $this->redirectMoneyDocsAway();
        $request->validate(['remarks' => ['required', 'string', 'max:5000']]);
        return DB::transaction(function () use ($request, $id) {
            $liq = $this->lockAdminLiq($id);
            if (!is_object($liq)) return $liq;
            DB::table('liquidation_reports_table')->where('liquidation_report_id', $id)->update([
                'liquidation_report_status' => 'Rejected',
                'liquidation_report_rejection_reason' => $request->input('remarks'),
                'liquidation_report_updated_at' => now(),
            ]);
            return back()->with('success', 'Liquidation Report rejected.');
        });
    }

    public function reviseLiq(Request $request, $id)
    {
        return $this->redirectMoneyDocsAway();
        $request->validate(['remarks' => ['required', 'string', 'max:5000']]);
        return DB::transaction(function () use ($request, $id) {
            $liq = $this->lockAdminLiq($id);
            if (!is_object($liq)) return $liq;
            DB::table('liquidation_reports_table')->where('liquidation_report_id', $id)->update([
                'liquidation_report_status' => 'Minor Revision',
                'liquidation_report_review_stage' => null,
                'liquidation_report_revision_notes' => $request->input('remarks'),
                'liquidation_report_updated_at' => now(),
            ]);
            return back()->with('success', 'Liquidation Report returned to Purchaser for revision.');
        });
    }

    private function risColumn(string $column, string $table = 'requisition_issue_slip_table'): string
    {
        return $table === '' ? $column : $table . '.' . $column;
    }

    private function risReleasedJoin()
    {
        return DB::raw('(
            SELECT DISTINCT approval_log_reference_id AS released_ris_id
            FROM approval_logs_table
            WHERE approval_log_reference_type = "RIS"
              AND (
                    approval_log_approval_status = "Co-signed"
                 OR approval_log_level = "Admin Co-sign"
              )
        ) as ris_released');
    }

    /**
     * Lean RIS queue for filter card counts (no equipment / item-name joins).
     */
    private function procurementReviewStatsBaseQuery()
    {
        $query = DB::table('requisition_issue_slip_table');
        $this->applyProcurementReviewActivityScope($query);

        if (Schema::hasColumn('requisition_issue_slip_table', 'ris_assigned_reviewer_id')) {
            ReviewerAssignment::applyQueueFilter($query, 'requisition_issue_slip_table.ris_assigned_reviewer_id');
        }

        return $query;
    }

    /**
     * Index/list RIS query: slim columns, one items aggregate, no signature blobs.
     */
    private function procurementReviewIndexQuery()
    {
        $query = DB::table('requisition_issue_slip_table')
            ->leftJoin(
                'procurement_requests_table',
                'requisition_issue_slip_table.ris_procurement_request_id',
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
                'equipment_table',
                'reports_table.report_equipment_id',
                '=',
                'equipment_table.equipment_id'
            );

        if (Schema::hasTable('requisition_issue_slip_items_table')) {
            $query->leftJoin(
                DB::raw('(
                    SELECT
                        ris_id,
                        SUM(COALESCE(ris_total_amount, 0)) AS ris_calculated_total,
                        GROUP_CONCAT(COALESCE(ris_item_name_description, "N/A") SEPARATOR ", ") AS ris_item_names
                    FROM requisition_issue_slip_items_table
                    GROUP BY ris_id
                ) AS ris_items_agg'),
                'requisition_issue_slip_table.ris_id',
                '=',
                'ris_items_agg.ris_id'
            );
        }

        $select = $this->procurementReviewIndexSelectColumns();
        if (Schema::hasTable('requisition_issue_slip_items_table')) {
            $select[] = 'ris_items_agg.ris_calculated_total';
            $select[] = 'ris_items_agg.ris_item_names';
        } else {
            $select[] = DB::raw('0 as ris_calculated_total');
            $select[] = DB::raw('NULL as ris_item_names');
        }
        $select[] = 'reports_table.report_unlisted_equipment_name';
        $select[] = 'equipment_table.equipment_name';

        // Badge helpers without shipping signature longtext blobs.
        if (Schema::hasColumn('requisition_issue_slip_table', 'ris_approved_by_signature')) {
            $select[] = DB::raw(
                "(CASE WHEN requisition_issue_slip_table.ris_approved_by_signature LIKE 'data:image%' THEN 1 ELSE 0 END) AS ris_president_sig_image"
            );
        }
        if (Schema::hasColumn('requisition_issue_slip_table', 'ris_issued_by_signature')) {
            $select[] = DB::raw(
                "(CASE WHEN NULLIF(TRIM(requisition_issue_slip_table.ris_issued_by_signature), '') IS NOT NULL THEN 1 ELSE 0 END) AS ris_has_issued_by"
            );
        }

        $query->select($select);
        $this->applyProcurementReviewActivityScope($query);

        if (Schema::hasColumn('requisition_issue_slip_table', 'ris_assigned_reviewer_id')) {
            ReviewerAssignment::applyQueueFilter($query, 'requisition_issue_slip_table.ris_assigned_reviewer_id');
        }

        return $query;
    }

    /**
     * @return list<string|\Illuminate\Database\Query\Expression>
     */
    private function procurementReviewIndexSelectColumns(): array
    {
        $wanted = [
            'ris_id',
            'ris_form_number',
            'ris_request_no',
            'ris_request_type',
            'ris_status',
            'ris_urgency',
            'ris_manual_title',
            'ris_purpose_description',
            'ris_manual_description',
            'ris_created_by',
            'ris_submitted_by',
            'ris_requested_by_signature',
            'ris_requested_by_date',
            'ris_submitted_at',
            'ris_approved_by_date',
            'ris_created_at',
            'ris_updated_at',
            'ris_is_archived',
            'ris_assigned_reviewer_id',
            'ris_procurement_request_id',
        ];

        $columns = [];
        foreach ($wanted as $column) {
            if (Schema::hasColumn('requisition_issue_slip_table', $column)) {
                $columns[] = 'requisition_issue_slip_table.'.$column;
            }
        }

        return $columns !== []
            ? $columns
            : ['requisition_issue_slip_table.ris_id'];
    }

    private function applyProcurementReviewActivityScope($query): void
    {
        $query->where(function ($q) {
            $added = false;
            foreach (['ris_requested_by_date', 'ris_form_number', 'ris_submitted_at', 'ris_approved_by_date'] as $column) {
                if (! Schema::hasColumn('requisition_issue_slip_table', $column)) {
                    continue;
                }
                $method = $added ? 'orWhereNotNull' : 'whereNotNull';
                $q->{$method}('requisition_issue_slip_table.'.$column);
                $added = true;
            }
            if (! $added) {
                $q->whereNotNull('requisition_issue_slip_table.ris_id');
            }
        });
    }

    private function sumRisAmountLean($query): float
    {
        if (! Schema::hasTable('requisition_issue_slip_items_table')) {
            return 0.0;
        }

        try {
            $clone = clone $query;
            $this->clearQueryPresentation($clone);
            $clone->leftJoin(
                DB::raw('(SELECT ris_id, SUM(COALESCE(ris_total_amount, 0)) as ris_calculated_total FROM requisition_issue_slip_items_table GROUP BY ris_id) as ris_items_sum'),
                'requisition_issue_slip_table.ris_id',
                '=',
                'ris_items_sum.ris_id'
            );

            return (float) $clone->sum('ris_items_sum.ris_calculated_total');
        } catch (\Throwable $e) {
            return 0.0;
        }
    }

    private function risReleasedExistsCallback(string $risIdColumn)
    {
        return function ($sub) use ($risIdColumn) {
            $sub->select(DB::raw(1))
                ->from('approval_logs_table as log')
                ->whereColumn('log.approval_log_reference_id', $risIdColumn)
                ->where('log.approval_log_reference_type', 'RIS')
                ->where(function ($released) {
                    $released->where('log.approval_log_approval_status', 'Co-signed')
                        ->orWhere('log.approval_log_level', 'Admin Co-sign');
                });
        };
    }

    private function countDistinctRis($query): int
    {
        try {
            $clone = clone $query;
            $this->clearQueryPresentation($clone);
            $clone->selectRaw('COUNT(DISTINCT requisition_issue_slip_table.ris_id) as ris_count');

            return (int) $clone->value('ris_count');
        } catch (\Throwable $e) {
            return 0;
        }
    }

    private function sumRisAmount($query): float
    {
        try {
            $clone = clone $query;
            $this->clearQueryPresentation($clone);

            return (float) $clone->sum('ris_items_sum.ris_calculated_total');
        } catch (\Throwable $e) {
            return 0.0;
        }
    }

    /**
     * DB::table() returns Query\Builder; Eloquent returns Eloquent\Builder.
     * Only Eloquent has getQuery() — Query\Builder stores orders/columns on itself.
     */
    private function clearQueryPresentation($query): void
    {
        $base = $query instanceof \Illuminate\Database\Eloquent\Builder
            ? $query->getQuery()
            : $query;

        $base->orders = null;
        $base->columns = null;
        $base->groups = null;
        $base->havings = null;
        $base->limit = null;
        $base->offset = null;
    }

    private function normalizeRisSubmittedDateQuery(Request $request): string
    {
        $raw = trim((string) $request->query('submitted', $request->query('date', '')));
        if ($raw === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            return '';
        }

        try {
            return \Carbon\Carbon::createFromFormat('Y-m-d', $raw)->format('Y-m-d');
        } catch (\Throwable $e) {
            return '';
        }
    }

    private function applyRisSubmittedDateFilter($query, string $submittedDate, string $table = 'requisition_issue_slip_table')
    {
        if ($submittedDate === '') {
            return $query;
        }

        $hasSubmittedAt = Schema::hasColumn('requisition_issue_slip_table', 'ris_submitted_at');
        $hasRequestedBy = Schema::hasColumn('requisition_issue_slip_table', 'ris_requested_by_date');

        if ($hasSubmittedAt && $hasRequestedBy) {
            return $query->whereRaw(
                'DATE(COALESCE('.$table.'.ris_submitted_at, '.$table.'.ris_requested_by_date)) = ?',
                [$submittedDate]
            );
        }

        if ($hasSubmittedAt) {
            return $query->whereDate($table.'.ris_submitted_at', $submittedDate);
        }

        if ($hasRequestedBy) {
            return $query->whereDate($table.'.ris_requested_by_date', $submittedDate);
        }

        return $query;
    }

    private function applyProcurementReviewStatusFilter($query, string $filter)
    {
        if ($filter === 'pending') {
            return $query->whereIn(
                'requisition_issue_slip_table.ris_status',
                RisWorkflow::incomingStatuses()
            );
        }

        if ($filter === 'accepted') {
            return $query->where(
                'requisition_issue_slip_table.ris_status',
                RisWorkflow::ACCEPTED
            );
        }

        if ($filter === 'revision' || $filter === 'amend') {
            return AdminAttentionSummary::scopeAmendRis($query, 'requisition_issue_slip_table.');
        }

        if ($filter === 'forwarded') {
            return $this->applyRisForwardedScope($query);
        }

        // "all" — every tracked RIS (exclude unfinished drafts)
        return $query->where(function ($q) {
            $q->whereNull('requisition_issue_slip_table.ris_status')
                ->orWhere('requisition_issue_slip_table.ris_status', '!=', 'Draft');
        });
    }

    private function applyRisForwardedScope($query, string $table = 'requisition_issue_slip_table')
    {
        $status = $this->risColumn('ris_status', $table);
        $sig = $this->risColumn('ris_approved_by_signature', $table);

        return $query->where(function ($q) use ($status, $sig) {
            $q->where($status, 'Forwarded to President')
                ->orWhere(function ($legacy) use ($status, $sig) {
                    $legacy->where($status, 'Approved')
                        ->where(function ($empty) use ($sig) {
                            $empty->whereNull($sig)->orWhere($sig, '');
                        });
                });
        });
    }

    private function applyRisAdminApprovedScope($query, string $table = 'requisition_issue_slip_table')
    {
        return $query->where($this->risColumn('ris_status', $table), 'Directly Approved');
    }

    private function applyRisPresidentApprovedScope($query, string $table = 'requisition_issue_slip_table')
    {
        $sig = $this->risColumn('ris_approved_by_signature', $table);

        return $query->where(function ($q) use ($table, $sig) {
            $status = $this->risColumn('ris_status', $table);
            $q->where($status, 'Approved by the President')
                ->orWhere(function ($legacy) use ($status, $sig) {
                    // Legacy Approved only counts when President left a digital signature image.
                    // Plain-text names on Approved were wrongly used for Admin forward.
                    $legacy->where($status, 'Approved')
                        ->whereNotNull($sig)
                        ->where($sig, '!=', '')
                        ->where($sig, 'like', 'data:image%');
                });
        });
    }

    private function applyRisPresidentRejectedScope($query, string $table = 'requisition_issue_slip_table')
    {
        return $query->whereIn($this->risColumn('ris_status', $table), [
            'Rejected by the President',
            'Rejected by President',
            RisWorkflow::RETURNED_BY_PRESIDENT,
            RisWorkflow::PRESIDENT_REVISION,
        ]);
    }

    private function applyRisCosignedScope($query, string $table = 'requisition_issue_slip_table')
    {
        $issued = $this->risColumn('ris_issued_by_signature', $table);

        return $this->applyRisPresidentApprovedScope($query, $table)
            ->whereNotNull($issued)
            ->where($issued, '!=', '');
    }

    private function applyRisAwaitingAdminActionScope($query, string $table = 'ris')
    {
        $issued = $this->risColumn('ris_issued_by_signature', $table);

        return $this->applyRisPresidentApprovedScope($query, $table)
            ->where(function ($unsigned) use ($issued) {
                $unsigned->whereNull($issued)->orWhere($issued, '');
            });
    }

    private function formatAdminRisStatusLabel(object $ris): string
    {
        return RisWorkflow::statusLabel($ris);
    }

    private function parseFlexibleDate(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        // Prefer month-first (mm/dd/yyyy); keep day-first as legacy fallback.
        foreach (['m/d/Y', 'n/j/Y', 'Y-m-d', 'm-d-Y', 'Y/m/d', 'd/m/Y', 'j/n/Y', 'd-m-Y'] as $format) {
            try {
                $parsed = \Carbon\Carbon::createFromFormat($format, $value);
                if ($parsed !== false) {
                    return $parsed->format('Y-m-d');
                }
            } catch (\Throwable $e) {
                // try next format
            }
        }

        try {
            return \Carbon\Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function downloadAdminRisTablePdf(string $title, $rows, string $filename)
    {
        $pdf = Pdf::loadView('admin.ris.table-export-pdf', [
            'title' => $title,
            'rows' => $rows,
            'generatedAt' => now()->format('M j, Y g:i A'),
        ])->setPaper('a4', 'landscape');

        return $pdf->download($filename);
    }

    private function adminProcurementCalendarEvents()
    {
        $events = collect();
        if (!Schema::hasTable('requisition_issue_slip_table')) {
            return $events;
        }

        try {
            $rows = DB::table('requisition_issue_slip_table')
                ->select(
                    'ris_id',
                    'ris_form_number',
                    'ris_status',
                    'ris_submitted_at',
                    'ris_requested_by_date',
                    'ris_issued_by_date',
                    'ris_approved_by_date'
                )
                ->orderByDesc('ris_id')
                ->limit(250)
                ->get();
        } catch (\Throwable $e) {
            return $events;
        }

        foreach ($rows as $ris) {
            $ref = RisWorkflow::formNumber($ris);
            $status = (string) ($ris->ris_status ?? '');
            $url = '/admin/procurement-review';
            $this->pushCalendarEvent($events, $ris->ris_submitted_at ?? $ris->ris_requested_by_date, $ref.' · Submitted', $ris->ris_id, $url);
            if (stripos($status, 'Forwarded') !== false) {
                $this->pushCalendarEvent($events, $ris->ris_submitted_at ?? $ris->ris_requested_by_date, $ref.' · Forwarded to President', $ris->ris_id, $url);
            }
            $this->pushCalendarEvent($events, $ris->ris_approved_by_date, $ref.' · Approved by President', $ris->ris_id, $url);
            $this->pushCalendarEvent($events, $ris->ris_issued_by_date, $ref.' · Issued by Administrator', $ris->ris_id, $url);
        }

        return $events->sortBy('event_date')->values();
    }

    private function pushCalendarEvent($events, $rawDate, string $name, $risId = null, ?string $url = null): void
    {
        $date = $this->calendarEventDate($rawDate);
        if (!$date) {
            return;
        }
        $events->push((object) [
            'event_date' => $date,
            'event_name' => $name,
            'ris_id' => $risId,
            'url' => $url ?: ($risId ? '/admin/procurement-review' : null),
        ]);
    }

    /**
     * Newest activity first: greatest of updated/signed/submitted dates, then ris_id.
     */
    private function applyRisLatestActivityOrder($query)
    {
        $table = 'requisition_issue_slip_table';
        $parts = [];

        foreach ([
            'ris_updated_at',
            'ris_issued_by_date',
            'ris_approved_by_date',
            'ris_submitted_at',
            'ris_requested_by_date',
            'ris_created_at',
        ] as $column) {
            if (Schema::hasColumn($table, $column)) {
                $parts[] = "IFNULL({$table}.{$column}, '1970-01-01 00:00:00')";
            }
        }

        if (count($parts) === 1) {
            $query->orderByRaw($parts[0] . ' DESC');
        } elseif (count($parts) > 1) {
            $query->orderByRaw('GREATEST(' . implode(', ', $parts) . ') DESC');
        }

        return $query->orderByDesc($table . '.ris_id');
    }

    /**
     * Newest submitted on top, after the urgency sort. Same columns as the waiting queue, reversed.
     */
    private function applyRisStackOrder($query)
    {
        $table = 'requisition_issue_slip_table';

        foreach (['ris_submitted_at', 'ris_requested_by_date', 'ris_created_at'] as $column) {
            if (Schema::hasColumn($table, $column)) {
                return $query
                    ->orderByRaw("IFNULL({$table}.{$column}, '1970-01-01 00:00:00') DESC")
                    ->orderByDesc($table.'.ris_id');
            }
        }

        return $query->orderByDesc($table.'.ris_id');
    }

    /**
     * Review queue fairness: oldest submitted / requested first, then ris_id.
     */
    private function applyRisOldestWaitingOrder($query)
    {
        $table = 'requisition_issue_slip_table';

        foreach (['ris_submitted_at', 'ris_requested_by_date', 'ris_created_at'] as $column) {
            if (Schema::hasColumn($table, $column)) {
                return $query
                    ->orderByRaw("IFNULL({$table}.{$column}, '1970-01-01 00:00:00') ASC")
                    ->orderBy($table.'.ris_id');
            }
        }

        return $query->orderBy($table.'.ris_id');
    }

    private function resolveIssuedBySignature(Request $request, string $typedName): string
    {
        return $this->resolveSignatureFromRequest(
            $request,
            $typedName,
            'ris_issued_by_signature_image',
            'ris_issued_by_signature_file'
        );
    }

    private function resolveSignatureFromRequest(
        Request $request,
        string $typedName,
        string $imageKey,
        string $fileKey
    ): string {
        $dataUrl = trim((string) $request->input($imageKey, ''));
        if (
            $dataUrl !== ''
            && str_starts_with($dataUrl, 'data:image/')
            && strlen($dataUrl) <= 2000000
        ) {
            return $dataUrl;
        }

        if ($request->hasFile($fileKey)) {
            $file = $request->file($fileKey);
            if ($file && $file->isValid()) {
                $mime = (string) $file->getMimeType();
                if (str_starts_with($mime, 'image/')) {
                    $binary = @file_get_contents($file->getRealPath());
                    if ($binary !== false && strlen($binary) <= 1500000) {
                        return 'data:' . $mime . ';base64,' . base64_encode($binary);
                    }
                }
            }
        }

        return $typedName;
    }

    /**
     * Load RIS line items with supplier + Unit labels (same newest form Purchaser uses).
     */
    private function loadRisItemsWithLookups(int $risId)
    {
        if (!Schema::hasTable('requisition_issue_slip_items_table')) {
            return collect();
        }

        $query = DB::table('requisition_issue_slip_items_table')
            ->where('requisition_issue_slip_items_table.ris_id', $risId)
            ->orderBy('requisition_issue_slip_items_table.ris_item_id');

        $select = ['requisition_issue_slip_items_table.*'];

        if (
            Schema::hasTable('uom_table')
            && Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_uom_id')
        ) {
            $query->leftJoin(
                'uom_table',
                'uom_table.uom_id',
                '=',
                'requisition_issue_slip_items_table.ris_item_uom_id'
            );
            $select[] = 'uom_table.uom_name';
        }

        if (
            Schema::hasTable('brands_table')
            && Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_brand_id')
        ) {
            $query->leftJoin(
                'brands_table',
                'brands_table.brand_id',
                '=',
                'requisition_issue_slip_items_table.ris_item_brand_id'
            );
            $select[] = 'brands_table.brand_name';
        }

        if (
            Schema::hasTable('suppliers_table')
            && Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_supplier_id')
        ) {
            $query
                ->leftJoin(
                    'suppliers_table',
                    'suppliers_table.supplier_id',
                    '=',
                    'requisition_issue_slip_items_table.ris_item_supplier_id'
                )
                ->leftJoin(
                    'physical_suppliers_table',
                    'physical_suppliers_table.supplier_id',
                    '=',
                    'suppliers_table.supplier_id'
                )
                ->leftJoin(
                    'online_suppliers_table',
                    'online_suppliers_table.supplier_id',
                    '=',
                    'suppliers_table.supplier_id'
                );

            $select[] = DB::raw(
                "CASE
                    WHEN suppliers_table.supplier_store_type = 'Online Store'
                        THEN COALESCE(online_suppliers_table.shop_name, CONCAT('Online supplier #', suppliers_table.supplier_id))
                    ELSE COALESCE(physical_suppliers_table.company_name, CONCAT('Physical supplier #', suppliers_table.supplier_id))
                END as supplier_display_name"
            );
        } else {
            $select[] = DB::raw('NULL as supplier_display_name');
        }

        return $query->select($select)->get();
    }

    private function calendarEventDate($raw): ?string
    {
        if (empty($raw)) {
            return null;
        }
        try {
            return \Carbon\Carbon::parse($raw)->format('Y-m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function lockAdminLiq($id)
    {
        $liq = DB::table('liquidation_reports_table')->where('liquidation_report_id', $id)->lockForUpdate()->first();
        if (!$liq) {
            return back()->with('error', 'Liquidation Report not found.');
        }
        if ((int) ($liq->liquidation_report_is_archived ?? 0) === 1) {
            return back()->with('error', 'Archived Liquidation Reports cannot be reviewed.');
        }
        $reviewable = $liq->liquidation_report_status === 'Pending Admin Approval'
            || ($liq->liquidation_report_status === 'Under Review' && $liq->liquidation_report_review_stage === 'admin');
        if (!$reviewable) {
            return back()->with('error', 'Only Liquidation Reports pending Administrator approval can be reviewed.');
        }
        return $liq;
    }

    public function quickAccessProcurementContent(Request $request)
    {
        $request->merge([
            'table_only' => true,
            'filter' => $request->query('filter', 'all'),
        ]);

        try {
            return $this->procurementReview($request);
        } catch (\Throwable $e) {
            return view('admin.procurement-review._quick-access', [
                'risRecords' => $this->emptyReportPager($request),
                'filter' => 'all',
                'search' => '',
            ]);
        }
    }

    public function quickAccessSignRisContent(Request $request)
    {
        $request->merge(['table_only' => true]);

        try {
            return $this->signRis($request);
        } catch (\Throwable $e) {
            return view('admin.digital-signatures._sign-ris-quick-access', [
                'signableRisRecords' => $this->emptyReportPager($request),
                'filter' => 'pending',
                'search' => '',
            ]);
        }
    }

    public function quickAccessHistoryContent(Request $request)
    {
        $request->merge(['table_only' => true]);

        try {
            return $this->signatureHistory($request);
        } catch (\Throwable $e) {
            return view('admin.digital-signatures._signature-history-quick-access', [
                'signatureHistory' => $this->emptyReportPager($request),
                'search' => '',
                'filter' => 'all',
            ]);
        }
    }

    public function quickAccessUsersContent(Request $request)
    {
        try {
            $query = DB::table('users_table');
            if (Schema::hasTable('roles_table') && Schema::hasColumn('users_table', 'user_role_id')) {
                $query->leftJoin('roles_table', 'users_table.user_role_id', '=', 'roles_table.role_id');
            }

            $select = ['users_table.user_id'];
            foreach (['user_employee_id', 'user_username', 'user_full_name'] as $column) {
                if (Schema::hasColumn('users_table', $column)) {
                    $select[] = 'users_table.'.$column;
                }
            }
            if (Schema::hasTable('roles_table') && Schema::hasColumn('roles_table', 'role_name')) {
                $select[] = 'roles_table.role_name';
            }
            if (Schema::hasColumn('users_table', 'last_active_at')) {
                $select[] = 'users_table.last_active_at';
            } else {
                $select[] = DB::raw('NULL as last_active_at');
            }

            $users = $query->select($select)->orderBy('users_table.user_id')->paginate(8);
        } catch (\Throwable $e) {
            $users = $this->emptyReportPager($request);
        }

        return view('admin.users._quick-access', compact('users'));
    }

    public function quickAccessReportsContent(Request $request)
    {
        try {
            return view('admin.reports._quick-access', [
                'maintenance' => $this->maintenanceHistory($request)->getData(),
                'receiving' => $this->receivingSummary($request)->getData(),
                'approvals' => $this->approvalLogs($request)->getData(),
                'access' => $this->userLoginLogs($request)->getData(),
            ]);
        } catch (\Throwable $e) {
            return view('admin.reports._quick-access', [
                'maintenance' => [],
                'receiving' => [],
                'approvals' => [],
                'access' => [],
            ]);
        }
    }

    public function quickAccessSettingsContent()
    {
        return view('admin.settings._quick-access', [
            'setting' => CampusSetupSetting::query()->first(),
        ]);
    }

    private function redirectMoneyDocsAway()
    {
        return redirect()
            ->route('admin.procurement-review')
            ->with('success', 'Request for Check and Liquidation Reports are reviewed by Accounting. In Administrator you only review and sign RIS. To create procurement documents, switch to the Purchaser portal (Decision A).');
    }

    private function attachRisSupportingDocuments($records): void
    {
        if (!Schema::hasTable('ris_attachments_table')) {
            foreach ($records as $ris) {
                $ris->risAttachments = collect();
            }
            return;
        }

        $ids = $this->risRecordIds($records);
        $files = $ids->isEmpty()
            ? collect()
            : DB::table('ris_attachments_table')
                ->whereIn('ris_id', $ids)
                ->orderBy('ris_attachment_original_name')
                ->get()
                ->groupBy('ris_id');

        foreach ($records as $ris) {
            $ris->risAttachments = $files->get($ris->ris_id, collect());
        }
    }

    /**
     * Line items for Equipment column "+N more" hover (paginated rows only).
     */
    private function attachRisEquipmentItems($records): void
    {
        $ids = $this->risRecordIds($records);

        if ($ids->isEmpty() || ! Schema::hasTable('requisition_issue_slip_items_table')) {
            foreach ($records as $ris) {
                $ris->risEquipmentItems = collect();
            }

            return;
        }

        $select = [
            'ris_id',
            'ris_item_id',
            'ris_item_name_description',
        ];
        if (Schema::hasColumn('requisition_issue_slip_items_table', 'ris_quantity_requested')) {
            $select[] = 'ris_quantity_requested';
        }
        if (Schema::hasColumn('requisition_issue_slip_items_table', 'ris_unit_cost')) {
            $select[] = 'ris_unit_cost';
        }
        if (Schema::hasColumn('requisition_issue_slip_items_table', 'ris_total_amount')) {
            $select[] = 'ris_total_amount';
        }

        $items = DB::table('requisition_issue_slip_items_table')
            ->whereIn('ris_id', $ids)
            ->orderBy('ris_item_id')
            ->get($select)
            ->groupBy('ris_id');

        foreach ($records as $ris) {
            $ris->risEquipmentItems = $items->get($ris->ris_id, collect())->values();
        }
    }

    /**
     * Latest President approve/reject decision per RIS as $ris->presidentDecision
     * (decision, remarks, by, at), or null when the President has not decided.
     */
    private function risRecordIds($records)
    {
        // collect() on a paginator yields its toArray() shape, not the rows.
        $rows = $records instanceof \Illuminate\Pagination\AbstractPaginator
            ? $records->getCollection()
            : collect($records);

        return $rows->pluck('ris_id')->filter()->unique()->values();
    }

    private function attachRisPresidentRemarks($records): void
    {
        $ids = $this->risRecordIds($records);

        $decisions = $ids->isEmpty()
            ? collect()
            : DB::table('approval_logs_table as log')
                ->leftJoin('users_table as president', 'president.user_id', '=', 'log.approval_log_approved_by')
                ->where('log.approval_log_reference_type', 'RIS')
                ->where('log.approval_log_level', 'President')
                ->whereIn('log.approval_log_reference_id', $ids)
                ->whereIn('log.approval_log_approval_status', ['Approved', 'Rejected'])
                // "Notify Admin" is logged at the same level with a fixed note — not a President remark.
                ->where(function ($query) {
                    $query->whereNull('log.approval_log_approval_remarks')
                        ->orWhereNotIn('log.approval_log_approval_remarks', [
                            'Notified Administrator for co-sign',
                            'Notified Admin for co-sign',
                            'Forwarded to Admin for co-sign',
                        ]);
                })
                ->orderByDesc('log.approval_log_approved_at')
                ->orderByDesc('log.approval_log_id')
                ->get([
                    'log.approval_log_reference_id',
                    'log.approval_log_approval_status',
                    'log.approval_log_approval_remarks',
                    'log.approval_log_approved_at',
                    'president.user_full_name',
                ])
                ->unique('approval_log_reference_id')
                ->keyBy('approval_log_reference_id');

        $presidentDecidedStatuses = [
            RisWorkflow::PRESIDENT_APPROVED,
            RisWorkflow::APPROVED_LEGACY,
            RisWorkflow::PRESIDENT_REJECTED,
            RisWorkflow::PRESIDENT_REJECTED_LEGACY,
        ];

        foreach ($records as $ris) {
            // A resubmitted RIS keeps old President logs; only show them while that decision is current.
            $log = in_array((string) ($ris->ris_status ?? ''), $presidentDecidedStatuses, true)
                ? $decisions->get($ris->ris_id)
                : null;
            $ris->presidentDecision = $log ? [
                'decision' => $log->approval_log_approval_status === 'Rejected' ? 'Rejected' : 'Approved',
                'remarks' => trim((string) ($log->approval_log_approval_remarks ?? '')),
                'by' => $log->user_full_name ?: 'President',
                'at' => $log->approval_log_approved_at
                    ? \Carbon\Carbon::parse($log->approval_log_approved_at)->format('M d, Y g:i A')
                    : '',
            ] : null;
        }
    }
}

