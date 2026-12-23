<?php

namespace App\Http\Controllers;

use App\Support\AccountingAttentionSummary;
use App\Support\AdminAttentionSummary;
use App\Support\AdminPipeline;
use App\Support\AdminPortal;
use App\Support\BorrowingFees;
use App\Support\ReviewerAssignment;
use App\Support\RoleHolderLabel;
use App\Support\WorkflowNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

/**
 * School Administrator portal: RIS approval/signing plus read-mostly campus monitors.
 */
class SchoolAdminController extends Controller
{
    public function dashboard(): View
    {
        $attention = ['pendingRis' => 0, 'awaitingCosign' => 0, 'amendRis' => 0, 'attentionTotal' => 0];
        try {
            $attention = AdminAttentionSummary::counts();
        } catch (\Throwable $e) {
            // Keep zeros if schema/query fails.
        }

        $stats = [
            'pending_ris' => (int) $attention['pendingRis'],
            'awaiting_issued_by' => 0,
            'amend_ris' => (int) $attention['amendRis'],
            'open_ris' => 0,
            'overdue_borrows' => 0,
            'overdue_schedules' => 0,
        ];

        $hasRis = Schema::hasTable('requisition_issue_slip_table');
        $itemsSum = DB::raw('(SELECT ris_id, SUM(COALESCE(ris_total_amount, 0)) as ris_calculated_total FROM requisition_issue_slip_items_table GROUP BY ris_id) as ris_items_sum');

        try {
            if ($hasRis) {
                $stats['open_ris'] = DB::table('requisition_issue_slip_table')
                    ->whereNotIn('ris_status', ['Completed', 'Rejected', 'Cancelled', 'Archived'])
                    ->count();
            }
        } catch (\Throwable $e) {
            // ignore
        }

        try {
            if (Schema::hasTable('borrowing_records_table')) {
                $stats['overdue_borrows'] = $this->overdueBorrowsQuery()->count();
            }
        } catch (\Throwable $e) {
            // ignore
        }

        try {
            if (Schema::hasTable('maintenance_schedules_table')) {
                $stats['overdue_schedules'] = $this->overdueSchedulesQuery()->count();
            }
        } catch (\Throwable $e) {
            // ignore
        }

        $pendingRisList = collect();
        try {
            if ($hasRis) {
                $query = DB::table('requisition_issue_slip_table')
                    ->leftJoin($itemsSum, 'requisition_issue_slip_table.ris_id', '=', 'ris_items_sum.ris_id')
                    ->select(
                        'requisition_issue_slip_table.ris_id',
                        'requisition_issue_slip_table.ris_form_number',
                        'requisition_issue_slip_table.ris_status',
                        'requisition_issue_slip_table.ris_purpose_description',
                        'requisition_issue_slip_table.ris_requested_by_date',
                        'ris_items_sum.ris_calculated_total'
                    );
                $this->applyReviewerQueue($query);
                if (Schema::hasColumn('requisition_issue_slip_table', 'ris_assigned_reviewer_id')) {
                    $query->leftJoin(
                        'users_table as ris_reviewers',
                        'requisition_issue_slip_table.ris_assigned_reviewer_id',
                        '=',
                        'ris_reviewers.user_id'
                    )->addSelect('ris_reviewers.user_full_name as assigned_reviewer_name');
                }
                $pendingRisList = AdminAttentionSummary::scopePendingRis($query, 'requisition_issue_slip_table.')
                    ->orderBy('requisition_issue_slip_table.ris_requested_by_date')
                    ->limit(5)
                    ->get();
            }
        } catch (\Throwable $e) {
            $pendingRisList = collect();
        }

        $awaitingSignList = collect();
        try {
            if ($hasRis) {
                $issuedByQuery = AdminAttentionSummary::scopeAwaitingIssuedBy(
                    DB::table('requisition_issue_slip_table'),
                    'requisition_issue_slip_table.'
                );
                $stats['awaiting_issued_by'] = (clone $issuedByQuery)->count();

                $awaitingSignList = $issuedByQuery
                    ->leftJoin($itemsSum, 'requisition_issue_slip_table.ris_id', '=', 'ris_items_sum.ris_id')
                    ->select(
                        'requisition_issue_slip_table.ris_id',
                        'requisition_issue_slip_table.ris_form_number',
                        'requisition_issue_slip_table.ris_status',
                        'requisition_issue_slip_table.ris_purpose_description',
                        'requisition_issue_slip_table.ris_approved_by_date',
                        'ris_items_sum.ris_calculated_total'
                    );
                if (Schema::hasColumn('requisition_issue_slip_table', 'ris_approved_by')) {
                    $issuedByQuery->addSelect('requisition_issue_slip_table.ris_approved_by');
                }
                $awaitingSignList = $issuedByQuery
                    ->orderBy('requisition_issue_slip_table.ris_approved_by_date')
                    ->limit(5)
                    ->get();
                $this->attachPresidentNames($awaitingSignList);
            }
        } catch (\Throwable $e) {
            $awaitingSignList = collect();
        }

        $latestProcurements = collect();
        try {
            if ($hasRis) {
                $latestQuery = DB::table('requisition_issue_slip_table')
                    ->leftJoin($itemsSum, 'requisition_issue_slip_table.ris_id', '=', 'ris_items_sum.ris_id')
                    ->whereNotNull('requisition_issue_slip_table.ris_requested_by_date')
                    ->whereNotIn('requisition_issue_slip_table.ris_status', ['Draft', 'Completed', 'Rejected', 'Cancelled', 'Archived'])
                    ->select(
                        'requisition_issue_slip_table.ris_id',
                        'requisition_issue_slip_table.ris_form_number',
                        'requisition_issue_slip_table.ris_status',
                        'requisition_issue_slip_table.ris_purpose_description',
                        'requisition_issue_slip_table.ris_requested_by_date',
                        'ris_items_sum.ris_calculated_total'
                    )
                    ->orderByRaw('COALESCE(requisition_issue_slip_table.ris_updated_at, requisition_issue_slip_table.ris_submitted_at, requisition_issue_slip_table.ris_created_at) DESC')
                    ->orderByDesc('requisition_issue_slip_table.ris_id')
                    ->limit(3);

                if (Schema::hasColumn('requisition_issue_slip_table', 'ris_request_no')) {
                    $latestQuery->addSelect('requisition_issue_slip_table.ris_request_no');
                }

                if (Schema::hasColumn('requisition_issue_slip_table', 'ris_is_archived')) {
                    $latestQuery->where(function ($q) {
                        $q->whereNull('requisition_issue_slip_table.ris_is_archived')
                            ->orWhere('requisition_issue_slip_table.ris_is_archived', 0);
                    });
                }

                $latestProcurements = $latestQuery->get();
                AdminPipeline::attachSummaries($latestProcurements);
            }
        } catch (\Throwable $e) {
            $latestProcurements = collect();
        }

        $overdueBorrows = collect();
        try {
            if (Schema::hasTable('borrowing_records_table')) {
                $overdueBorrows = $this->overdueBorrowsQuery()
                    ->leftJoin('equipment_table', 'equipment_table.equipment_id', '=', 'borrowing_records_table.borrowing_equipment_id')
                    ->select(
                        'borrowing_records_table.borrowing_record_id',
                        'borrowing_records_table.borrowing_borrower_name',
                        'borrowing_records_table.borrowing_expected_return_date',
                        'equipment_table.equipment_name',
                        'equipment_table.equipment_asset_tag'
                    )
                    ->orderBy('borrowing_records_table.borrowing_expected_return_date')
                    ->limit(4)
                    ->get();
            }
        } catch (\Throwable $e) {
            $overdueBorrows = collect();
        }

        $overdueSchedules = collect();
        try {
            if (Schema::hasTable('maintenance_schedules_table')) {
                $overdueSchedules = $this->overdueSchedulesQuery()
                    ->leftJoin('equipment_table', 'equipment_table.equipment_id', '=', 'maintenance_schedules_table.maintenance_schedule_equipment_id')
                    ->leftJoin('rooms_table', 'rooms_table.room_id', '=', 'equipment_table.equipment_room_id')
                    ->whereNotNull('maintenance_schedules_table.maintenance_schedule_next_date')
                    ->select(
                        'maintenance_schedules_table.maintenance_schedule_id',
                        'maintenance_schedules_table.maintenance_schedule_title',
                        'maintenance_schedules_table.maintenance_schedule_next_date',
                        'equipment_table.equipment_name',
                        'equipment_table.equipment_asset_tag',
                        'rooms_table.room_name'
                    )
                    ->orderBy('maintenance_schedules_table.maintenance_schedule_next_date')
                    ->limit(4)
                    ->get();
            }
        } catch (\Throwable $e) {
            $overdueSchedules = collect();
        }

        return view('school-admin.dashboard', [
            'stats' => $stats,
            'pendingRisList' => $pendingRisList,
            'awaitingSignList' => $awaitingSignList,
            'latestProcurements' => $latestProcurements,
            'overdueBorrows' => $overdueBorrows,
            'overdueSchedules' => $overdueSchedules,
            'approvalQueues' => $this->approvalQueues(),
        ]);
    }

    /**
     * ATP, RFC, and DV records waiting for the School Administrator.
     *
     * @return list<array<string, mixed>>
     */
    private function approvalQueues(): array
    {
        $queues = [
            $this->atpApprovalQueue(),
        ];

        // When Purchaser owns ATP, RFC needs-review is approved with the ATP package.
        if (! \App\Support\ProcurementPortal::PURCHASER_OWNS_ATP) {
            $queues[] = $this->rfcApprovalQueue();
        }

        return $queues;
    }

    /**
     * @return array<string, mixed>
     */
    private function atpApprovalQueue(): array
    {
        $empty = [
            'title' => \App\Support\ProcurementPortal::PURCHASER_OWNS_ATP
                ? 'ATP + RFC — Pending approval'
                : 'ATP — Pending approval',
            'url' => route('school-admin.atp.index', ['status' => 'incoming']),
            'total' => 0,
            'empty' => \App\Support\ProcurementPortal::PURCHASER_OWNS_ATP
                ? 'No ATP + RFC packages waiting for approval.'
                : 'No Authority to Purchase waiting for approval.',
            'rows' => collect(),
        ];

        if (! Schema::hasTable('authority_to_purchase_table')) {
            return $empty;
        }

        try {
            $query = AccountingAttentionSummary::queue('authority_to_purchase_table')
                ->leftJoin('suppliers_table', 'authority_to_purchase_table.authority_purchase_supplier_id', '=', 'suppliers_table.supplier_id')
                ->leftJoin('physical_suppliers_table', 'suppliers_table.supplier_id', '=', 'physical_suppliers_table.supplier_id')
                ->leftJoin('online_suppliers_table', 'suppliers_table.supplier_id', '=', 'online_suppliers_table.supplier_id');
            AccountingAttentionSummary::scopeAtpIncoming($query);

            if (Schema::hasTable('authority_to_purchase_items_table')) {
                $totals = DB::table('authority_to_purchase_items_table')
                    ->select('authority_purchase_id', DB::raw('SUM(atp_amount) as atp_total'))
                    ->groupBy('authority_purchase_id');
                $query->leftJoinSub($totals, 'atp_totals', function ($join) {
                    $join->on('atp_totals.authority_purchase_id', '=', 'authority_to_purchase_table.authority_purchase_id');
                });
            }

            $empty['total'] = (clone $query)->count();
            $select = [
                'authority_to_purchase_table.authority_purchase_id',
                'authority_to_purchase_table.authority_purchase_form_number',
                'authority_to_purchase_table.authority_purchase_submitted_at',
                'physical_suppliers_table.company_name',
                'online_suppliers_table.shop_name',
            ];
            if (Schema::hasColumn('authority_to_purchase_table', 'authority_purchase_request_no')) {
                $select[] = 'authority_to_purchase_table.authority_purchase_request_no';
            }
            $select[] = Schema::hasTable('authority_to_purchase_items_table')
                ? DB::raw('COALESCE(atp_totals.atp_total, 0) as amount')
                : DB::raw('0 as amount');
            if (Schema::hasColumn('authority_to_purchase_table', 'authority_purchase_assigned_reviewer_id')) {
                $query->leftJoin(
                    'users_table as atp_reviewers',
                    'atp_reviewers.user_id',
                    '=',
                    'authority_to_purchase_table.authority_purchase_assigned_reviewer_id'
                );
                $select[] = 'atp_reviewers.user_full_name as assigned_reviewer_name';
            }

            $empty['rows'] = (clone $query)
                ->select($select)
                ->orderBy('authority_to_purchase_table.authority_purchase_submitted_at')
                ->limit(5)
                ->get()
                ->map(function ($row) {
                    $supplier = trim((string) ($row->company_name ?: $row->shop_name ?: ''));

                    return (object) [
                        'type' => 'atp',
                        'id' => (int) $row->authority_purchase_id,
                        'label' => $row->authority_purchase_form_number ?: 'ATP #'.$row->authority_purchase_id,
                        'request_no' => $row->authority_purchase_request_no ?? null,
                        'detail' => $supplier !== '' ? $supplier : 'Authority to Purchase',
                        'amount' => (float) ($row->amount ?? 0),
                        'date' => $row->authority_purchase_submitted_at,
                        'status' => $this->pendingApprovalLabel($row->assigned_reviewer_name ?? null),
                        'url' => route('school-admin.atp.show', $row->authority_purchase_id),
                        'continue_label' => 'Open Pending Approval',
                    ];
                });
        } catch (\Throwable $e) {
            return $empty;
        }

        return $empty;
    }

    /**
     * @return array<string, mixed>
     */
    private function rfcApprovalQueue(): array
    {
        $empty = [
            'title' => 'ATP + RFC — Pending approval',
            'url' => route('school-admin.atp.index', ['status' => 'incoming']),
            'total' => 0,
            'empty' => 'No ATP + RFC packages waiting for approval.',
            'rows' => collect(),
        ];

        if (! Schema::hasTable('request_check_table')) {
            return $empty;
        }

        try {
            $query = AccountingAttentionSummary::queue('request_check_table');
            AccountingAttentionSummary::scopeRfcIncoming($query);
            $empty['total'] = (clone $query)->count();

            $select = [
                'request_check_id',
                'request_check_form_number',
                'request_check_payee',
                'request_check_status',
                'request_check_amount_figures',
            ];
            if (Schema::hasColumn('request_check_table', 'request_check_request_no')) {
                $select[] = 'request_check_request_no';
            }
            if (Schema::hasColumn('request_check_table', 'request_check_submitted_at')) {
                $select[] = 'request_check_submitted_at';
            }
            if (Schema::hasColumn('request_check_table', 'request_check_assigned_reviewer_id')) {
                $query->leftJoin(
                    'users_table as rfc_reviewers',
                    'rfc_reviewers.user_id',
                    '=',
                    'request_check_table.request_check_assigned_reviewer_id'
                );
                $select[] = 'rfc_reviewers.user_full_name as assigned_reviewer_name';
            }

            $empty['rows'] = (clone $query)
                ->select($select)
                ->orderByDesc('request_check_id')
                ->limit(5)
                ->get()
                ->map(function ($row) {
                    return (object) [
                        'type' => 'rfc',
                        'id' => (int) $row->request_check_id,
                        'label' => $row->request_check_form_number ?: 'RFC #'.$row->request_check_id,
                        'request_no' => $row->request_check_request_no ?? null,
                        'detail' => trim((string) ($row->request_check_payee ?? '')) ?: 'Request for Check',
                        'amount' => (float) ($row->request_check_amount_figures ?? 0),
                        'date' => $row->request_check_submitted_at ?? null,
                        'status' => $this->pendingApprovalLabel(
                            $row->assigned_reviewer_name ?? null,
                            trim((string) ($row->request_check_status ?: 'Pending approval'))
                        ),
                        'url' => route('school-admin.rfc.show', $row->request_check_id),
                        'continue_label' => 'Open Pending Approval',
                    ];
                });
        } catch (\Throwable $e) {
            return $empty;
        }

        return $empty;
    }

    /**
     * @return array<string, mixed>
     */
    private function dvApprovalQueue(): array
    {
        $empty = [
            'title' => 'DV — Pending approval',
            'url' => '/school-admin/dashboard',
            'total' => 0,
            'empty' => 'No Disbursement Voucher waiting for approval.',
            'rows' => collect(),
        ];

        if (! Schema::hasTable('disbursement_vouchers_table')) {
            return $empty;
        }

        try {
            $query = DB::table('disbursement_vouchers_table')
                ->where('dv_status', 'Pending')
                ->where(function ($q) {
                    $q->whereNull('dv_is_archived')->orWhere('dv_is_archived', 0);
                });
            if (Schema::hasColumn('disbursement_vouchers_table', 'dv_assigned_reviewer_id')) {
                ReviewerAssignment::applyQueueFilter($query, 'dv_assigned_reviewer_id');
            }

            $empty['total'] = (clone $query)->count();
            if (Schema::hasColumn('disbursement_vouchers_table', 'dv_assigned_reviewer_id')) {
                $query->leftJoin(
                    'users_table as dv_reviewers',
                    'dv_reviewers.user_id',
                    '=',
                    'disbursement_vouchers_table.dv_assigned_reviewer_id'
                )->select(
                    'disbursement_vouchers_table.*',
                    'dv_reviewers.user_full_name as assigned_reviewer_name'
                );
            }
            $empty['rows'] = (clone $query)
                ->orderBy('dv_submitted_at')
                ->orderBy('dv_id')
                ->limit(5)
                ->get()
                ->map(function ($row) {
                    return (object) [
                        'type' => 'dv',
                        'id' => (int) $row->dv_id,
                        'label' => $row->dv_form_number ?: 'DV #'.$row->dv_id,
                        'request_no' => $row->dv_request_no ?? null,
                        'detail' => trim((string) ($row->dv_payee ?? '')) ?: 'Disbursement Voucher',
                        'amount' => (float) ($row->dv_amount ?? 0),
                        'date' => $row->dv_submitted_at ?? null,
                        'status' => $this->pendingApprovalLabel($row->assigned_reviewer_name ?? null),
                        'url' => '/school-admin/dashboard',
                        'continue_label' => 'Open Pending Approval',
                    ];
                });
        } catch (\Throwable $e) {
            return $empty;
        }

        return $empty;
    }

    public function notifications(): View
    {
        $items = collect();
        try {
            $items = WorkflowNotifier::scopeVisibleTo(DB::table('notifications_table'), Auth::id(), WorkflowNotifier::ROLE_SCHOOL_ADMIN)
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

    private function pendingApprovalLabel(?string $reviewerName, string $fallback = 'Pending approval'): string
    {
        $generic = ['', 'pending', 'pending approval', 'under review'];
        if (! in_array(strtolower($fallback), $generic, true)) {
            return $fallback;
        }

        $line = RoleHolderLabel::line(
            WorkflowNotifier::ROLE_SCHOOL_ADMIN,
            $reviewerName,
            $fallback !== '' ? $fallback : 'Pending approval',
            'Pending approval by %s'
        );

        $currentName = trim((string) (Auth::user()->user_full_name ?? ''));
        $namedReviewer = trim((string) $reviewerName);
        $isYou = ($currentName !== '' && $namedReviewer !== '' && strcasecmp($namedReviewer, $currentName) === 0)
            || ($namedReviewer === '' && ! RoleHolderLabel::multiple(WorkflowNotifier::ROLE_SCHOOL_ADMIN));
        if ($isYou) {
            return 'Under review by you';
        }

        return $line;
    }

    private function applyReviewerQueue($query): void
    {
        if (Schema::hasColumn('requisition_issue_slip_table', 'ris_assigned_reviewer_id')) {
            ReviewerAssignment::applyQueueFilter($query, 'requisition_issue_slip_table.ris_assigned_reviewer_id');
        }
    }

    /**
     * The President who approved each RIS. The signed name is not stored on the RIS;
     * the approval log keeps the user who approved.
     */
    private function attachPresidentNames($rows): void
    {
        if ($rows->isEmpty() || ! Schema::hasTable('approval_logs_table')) {
            return;
        }

        $names = DB::table('approval_logs_table')
            ->leftJoin('users_table', 'users_table.user_id', '=', 'approval_logs_table.approval_log_approved_by')
            ->where('approval_logs_table.approval_log_reference_type', 'RIS')
            ->where('approval_logs_table.approval_log_level', 'President')
            ->where('approval_logs_table.approval_log_approval_status', 'Approved')
            ->whereIn('approval_logs_table.approval_log_reference_id', $rows->pluck('ris_id'))
            ->orderByDesc('approval_logs_table.approval_log_id')
            ->get([
                'approval_logs_table.approval_log_reference_id',
                'users_table.user_full_name',
            ]);

        $byRis = [];
        foreach ($names as $log) {
            $risId = (int) $log->approval_log_reference_id;
            $name = trim((string) ($log->user_full_name ?? ''));
            if (! isset($byRis[$risId]) && $name !== '') {
                $byRis[$risId] = $name;
            }
        }

        foreach ($rows as $row) {
            $row->president_name = $byRis[(int) $row->ris_id] ?? null;
        }
    }

    private function overdueBorrowsQuery()
    {
        return DB::table('borrowing_records_table')
            ->where(function ($q) {
                $q->where('borrowing_records_table.borrowing_status', 'Overdue')
                    ->orWhere(function ($q2) {
                        $q2->where('borrowing_records_table.borrowing_status', 'Borrowed')
                            ->whereNotNull('borrowing_records_table.borrowing_expected_return_date')
                            ->whereDate('borrowing_records_table.borrowing_expected_return_date', '<', today());
                    });
            });
    }

    private function overdueSchedulesQuery()
    {
        return DB::table('maintenance_schedules_table')
            ->where(function ($q) {
                $q->where('maintenance_schedules_table.maintenance_schedule_status', 'Overdue')
                    ->orWhere(function ($q2) {
                        $q2->where('maintenance_schedules_table.maintenance_schedule_status', 'Active')
                            ->whereDate('maintenance_schedules_table.maintenance_schedule_next_date', '<', now()->toDateString());
                    });
            });
    }

    public function borrowFees(): View
    {
        return view('admin.settings.borrow-fees', [
            'rates' => BorrowingFees::rates(),
            'lastUpdatedAt' => BorrowingFees::lastUpdatedAt(),
            'history' => BorrowingFees::history(15),
            'postRoute' => route('school-admin.borrowing-fees.update'),
        ]);
    }

    public function updateBorrowFees(Request $request): RedirectResponse
    {
        $cleanMoney = fn ($v) => is_string($v) ? str_replace([',', '₱', ' '], '', $v) : $v;
        $request->merge([
            'late_fee_per_day' => $cleanMoney($request->input('late_fee_per_day')),
            'damage_fee' => $cleanMoney($request->input('damage_fee')),
            'missing_fee' => $cleanMoney($request->input('missing_fee')),
        ]);

        $validated = $request->validate([
            'late_fee_per_day' => ['required', 'numeric', 'min:0', 'max:999999.99'],
            'damage_fee' => ['required', 'numeric', 'min:0', 'max:999999.99'],
            'missing_fee' => ['required', 'numeric', 'min:0', 'max:999999.99'],
            'change_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $changed = BorrowingFees::saveRates(
            (float) $validated['late_fee_per_day'],
            (float) $validated['damage_fee'],
            (float) $validated['missing_fee'],
            Auth::user(),
            $validated['change_reason'] ?? null,
            AdminPortal::SCHOOL_ADMIN
        );

        if (! $changed) {
            return back()->with('info', 'No changes were made to the borrowing fines.');
        }

        return back()->with('success', 'Borrowing fines updated and recorded in history.');
    }
}
