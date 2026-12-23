<?php

namespace App\Http\Controllers;

use App\Support\AdminPortal;
use App\Support\CanvassWorkflow;
use App\Support\UserSignatureLibrary;
use App\Support\WorkflowNotifier;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class CanvassReviewController extends Controller
{
    private function isPresidentPortal(Request $request): bool
    {
        return $request->is('president/*')
            || str_starts_with((string) optional($request->route())->getName(), 'president.');
    }

    private function canActOnCanvass(Request $request): bool
    {
        if ($this->isPresidentPortal($request)) {
            return \App\Support\RoleAccess::hasRole(\App\Support\RoleAccess::PRESIDENT);
        }

        return AdminPortal::canActOnRis();
    }

    public function index(Request $request)
    {
        abort_unless(CanvassWorkflow::tablesExist(), 503, 'Canvass tables are not migrated yet. Please run php artisan migrate.');

        $isPresidentPortal = $this->isPresidentPortal($request);
        $portalPrefix = $isPresidentPortal ? 'president' : AdminPortal::prefix();
        $risBudgetLimit = \App\Support\RisApprovalBudget::limit();

        $pendingCountNow = $isPresidentPortal
            ? CanvassWorkflow::presidentPendingReviewCount()
            : CanvassWorkflow::pendingReviewCount();
        $filter = trim((string) $request->query('filter', $pendingCountNow > 0 ? 'pending' : 'all'));
        if (! in_array($filter, ['pending', 'approved', 'returned', 'rejected', 'all'], true)) {
            $filter = $pendingCountNow > 0 ? 'pending' : 'all';
        }
        if ($filter === 'pending' && $pendingCountNow === 0) {
            $filter = 'all';
        }
        $search = trim((string) $request->query('search', ''));
        $urgency = trim((string) $request->query('urgency', ''));
        if (! in_array($urgency, ['Urgent', 'Non-Urgent'], true)) {
            $urgency = '';
        }
        $approvalType = $isPresidentPortal ? '' : trim((string) $request->query('approval_type', ''));
        if (! in_array($approvalType, ['direct', 'president'], true)) {
            $approvalType = '';
        }
        $statusFilter = trim((string) $request->query('status_filter', ''));
        $statusFilterMap = [
            'pending' => CanvassWorkflow::STATUS_AWAITING,
            'reviewing' => CanvassWorkflow::STATUS_REVIEWING,
            'forwarded' => CanvassWorkflow::STATUS_FORWARDED_PRESIDENT,
            'approved_sa' => CanvassWorkflow::STATUS_APPROVED_SCHOOL_ADMIN,
            'approved_president' => CanvassWorkflow::STATUS_APPROVED_PRESIDENT,
            'returned' => CanvassWorkflow::STATUS_RETURNED,
            'rejected' => CanvassWorkflow::STATUS_REJECTED,
        ];
        if (! array_key_exists($statusFilter, $statusFilterMap)) {
            $statusFilter = '';
        }
        $dateWindow = $this->resolveDateWindow($request);
        $period = $dateWindow['period'];
        $dateFrom = $dateWindow['dateFrom'];
        $dateTo = $dateWindow['dateTo'];
        $submitted = $dateWindow['submitted'];
        $dateRangeLabel = $dateWindow['label'];
        $openCanvassId = (int) $request->query('open', 0);

        $query = DB::table('canvass_table as c')
            ->leftJoin('users_table as owner', 'owner.user_id', '=', 'c.canvass_owner_user_id')
            ->leftJoin('users_table as reviewer', 'reviewer.user_id', '=', 'c.canvass_reviewed_by')
            ->leftJoin('requisition_issue_slip_table as ris', 'ris.ris_id', '=', 'c.canvass_ris_id')
            ->where('c.canvass_is_archived', 0)
            ->where('c.canvass_status', '!=', CanvassWorkflow::STATUS_DRAFT);

        if ($isPresidentPortal) {
            if ($filter === 'pending') {
                $query->where('c.canvass_status', CanvassWorkflow::STATUS_FORWARDED_PRESIDENT)
                    ->whereNull('c.canvass_ris_id');
            } elseif ($filter === 'approved') {
                $query->whereIn('c.canvass_status', [
                    CanvassWorkflow::STATUS_APPROVED_PRESIDENT,
                    CanvassWorkflow::STATUS_APPROVED,
                    CanvassWorkflow::STATUS_CONVERTED,
                ]);
            } elseif ($filter === 'returned') {
                $query->where('c.canvass_status', CanvassWorkflow::STATUS_RETURNED);
            } elseif ($filter === 'rejected') {
                $query->where('c.canvass_status', CanvassWorkflow::STATUS_REJECTED);
            } else {
                $query->where(function ($sub) {
                    $sub->where('c.canvass_status', CanvassWorkflow::STATUS_FORWARDED_PRESIDENT)
                        ->orWhere('c.canvass_status', CanvassWorkflow::STATUS_APPROVED_PRESIDENT)
                        ->orWhereIn('c.canvass_status', [CanvassWorkflow::STATUS_RETURNED, CanvassWorkflow::STATUS_REJECTED]);
                });
            }
        } elseif ($filter === 'pending') {
            $query->whereIn('c.canvass_status', CanvassWorkflow::pendingReviewStatuses());
        } elseif ($filter === 'approved') {
            $query->whereIn('c.canvass_status', CanvassWorkflow::completedReviewStatuses());
        } elseif ($filter === 'returned') {
            $query->where('c.canvass_status', CanvassWorkflow::STATUS_RETURNED);
        } elseif ($filter === 'rejected') {
            $query->where('c.canvass_status', CanvassWorkflow::STATUS_REJECTED);
        }

        if ($urgency !== '') {
            $query->where('c.canvass_urgency', $urgency);
        }

        if ($statusFilter !== '') {
            $query->where('c.canvass_status', $statusFilterMap[$statusFilter]);
        }

        if ($dateWindow['start'] && $dateWindow['end']) {
            $query->whereBetween('c.canvass_submitted_at', [$dateWindow['start'], $dateWindow['end']]);
        } elseif ($dateWindow['start']) {
            $query->where('c.canvass_submitted_at', '>=', $dateWindow['start']);
        } elseif ($dateWindow['end']) {
            $query->where('c.canvass_submitted_at', '<=', $dateWindow['end']);
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($q) use ($like) {
                $q->where('c.canvass_number', 'like', $like)
                    ->orWhere('c.canvass_request_no', 'like', $like)
                    ->orWhere('c.canvass_purpose', 'like', $like)
                    ->orWhere('owner.user_full_name', 'like', $like);
            });
        }

        $preloadedWorkspaces = [];
        if ($approvalType !== '' && ! $isPresidentPortal) {
            $candidateIds = (clone $query)->pluck('c.canvass_id')->map(fn ($id) => (int) $id)->all();
            $matchedIds = [];
            foreach ($candidateIds as $cid) {
                $full = CanvassWorkflow::loadFull($cid);
                if (! $full) {
                    continue;
                }
                $preloadedWorkspaces[$cid] = $full;
                $est = CanvassWorkflow::estimatedLowestTotal($full);
                $needsPres = \App\Support\RisApprovalBudget::requiresPresident($est, $risBudgetLimit);
                if (($approvalType === 'president' && $needsPres) || ($approvalType === 'direct' && ! $needsPres)) {
                    $matchedIds[] = $cid;
                }
            }
            if ($matchedIds === []) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('c.canvass_id', $matchedIds);
            }
        }

        $canvasses = $query
            ->select([
                'c.*',
                'owner.user_full_name as owner_name',
                'reviewer.user_full_name as reviewer_name',
                'ris.ris_form_number as linked_ris_number',
                'ris.ris_status as linked_ris_status',
            ])
            ->orderByRaw("CASE WHEN c.canvass_status IN ('Awaiting for review','Reviewing - Awaiting for approval') THEN 0 ELSE 1 END")
            ->orderByDesc('c.canvass_submitted_at')
            ->orderByDesc('c.canvass_id')
            ->paginate(8)
            ->withQueryString();

        $workspaces = [];
        foreach ($canvasses as $row) {
            $cid = (int) $row->canvass_id;
            $full = $preloadedWorkspaces[$cid] ?? CanvassWorkflow::loadFull($cid);
            if ($full) {
                $workspaces[$cid] = $full;
                $row->item_count = $full['items']->count();
                $row->approved_item_count = $full['items']->where('canvass_item_status', CanvassWorkflow::ITEM_APPROVED)->count();
                $row->estimated_lowest_total = CanvassWorkflow::estimatedLowestTotal($full);
                $row->exceeds_budget_limit = \App\Support\RisApprovalBudget::requiresPresident($row->estimated_lowest_total, $risBudgetLimit);
            } else {
                $row->item_count = 0;
                $row->approved_item_count = 0;
                $row->estimated_lowest_total = 0.0;
                $row->exceeds_budget_limit = false;
            }
        }

        if ($isPresidentPortal) {
            $counts = [
                'pending' => CanvassWorkflow::presidentPendingReviewCount(),
                'approved' => (int) DB::table('canvass_table')
                    ->where('canvass_is_archived', 0)
                    ->whereIn('canvass_status', [CanvassWorkflow::STATUS_APPROVED_PRESIDENT, CanvassWorkflow::STATUS_APPROVED, CanvassWorkflow::STATUS_CONVERTED])
                    ->count(),
                'returned' => (int) DB::table('canvass_table')
                    ->where('canvass_is_archived', 0)
                    ->where('canvass_status', CanvassWorkflow::STATUS_RETURNED)
                    ->count(),
                'rejected' => (int) DB::table('canvass_table')
                    ->where('canvass_is_archived', 0)
                    ->where('canvass_status', CanvassWorkflow::STATUS_REJECTED)
                    ->count(),
                'all' => (int) DB::table('canvass_table')
                    ->where('canvass_is_archived', 0)
                    ->where(function ($sub) {
                        $sub->where('canvass_status', CanvassWorkflow::STATUS_FORWARDED_PRESIDENT)
                            ->orWhere('canvass_status', CanvassWorkflow::STATUS_APPROVED_PRESIDENT)
                            ->orWhereIn('canvass_status', [CanvassWorkflow::STATUS_RETURNED, CanvassWorkflow::STATUS_REJECTED]);
                    })
                    ->count(),
            ];
        } else {
            $counts = [
                'pending' => (int) DB::table('canvass_table')
                    ->where('canvass_is_archived', 0)
                    ->whereIn('canvass_status', CanvassWorkflow::pendingReviewStatuses())
                    ->count(),
                'approved' => (int) DB::table('canvass_table')
                    ->where('canvass_is_archived', 0)
                    ->whereIn('canvass_status', CanvassWorkflow::completedReviewStatuses())
                    ->count(),
                'returned' => (int) DB::table('canvass_table')
                    ->where('canvass_is_archived', 0)
                    ->where('canvass_status', CanvassWorkflow::STATUS_RETURNED)
                    ->count(),
                'rejected' => (int) DB::table('canvass_table')
                    ->where('canvass_is_archived', 0)
                    ->where('canvass_status', CanvassWorkflow::STATUS_REJECTED)
                    ->count(),
                'all' => (int) DB::table('canvass_table')
                    ->where('canvass_is_archived', 0)
                    ->where('canvass_status', '!=', CanvassWorkflow::STATUS_DRAFT)
                    ->count(),
            ];
        }

        $canAct = $this->canActOnCanvass($request);
        $activeOic = \App\Support\OicSession::active();
        if (! $canAct) {
            $savedSignatures = collect();
        } elseif ($activeOic) {
            $oicSig = trim((string) ($activeOic->oic_saved_signature ?? ''));
            $savedSignatures = $oicSig !== ''
                ? collect([(object) [
                    'signature_id' => 'oic-'.$activeOic->oic_id,
                    'user_signature_id' => 'oic-'.$activeOic->oic_id,
                    'label' => $activeOic->oic_full_name.' (OIC)',
                    'user_signature_label' => $activeOic->oic_full_name.' (OIC)',
                    'preview_url' => $oicSig,
                    'is_default' => true,
                ]])
                : collect();
        } else {
            $savedSignatures = UserSignatureLibrary::forUser((int) Auth::id());
        }

        $pendingAcceptCount = (int) $counts['pending'];
        $readyToSignCount = 0;
        $awaitingIssuedCount = 0;

        $summaryReport = $this->buildApprovalSummaryReport($dateWindow['start'], $dateWindow['end']);

        $risBudgetExcess = \App\Support\RisApprovalBudget::excessLimit();
        $thresholdLogs = \App\Support\RisApprovalBudget::recentLogs(25);

        return view('admin.canvass-review.index', compact(
            'canvasses',
            'workspaces',
            'filter',
            'search',
            'urgency',
            'approvalType',
            'statusFilter',
            'submitted',
            'period',
            'dateFrom',
            'dateTo',
            'dateRangeLabel',
            'summaryReport',
            'counts',
            'canAct',
            'isPresidentPortal',
            'portalPrefix',
            'risBudgetLimit',
            'risBudgetExcess',
            'thresholdLogs',
            'savedSignatures',
            'openCanvassId',
            'pendingAcceptCount',
            'readyToSignCount',
            'awaitingIssuedCount'
        ));
    }

    /**
     * @return array{period:string,dateFrom:string,dateTo:string,submitted:string,start:?Carbon,end:?Carbon,label:string}
     */
    private function resolveDateWindow(Request $request): array
    {
        $period = trim((string) $request->query('period', ''));
        if (! in_array($period, ['today', 'week', 'month', 'year', 'custom'], true)) {
            $period = '';
        }

        $dateFrom = trim((string) $request->query('date_from', ''));
        $dateTo = trim((string) $request->query('date_to', ''));
        $submitted = trim((string) $request->query('submitted', ''));

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $dateFrom = '';
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $dateTo = '';
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $submitted)) {
            $submitted = '';
        }

        if ($submitted !== '' && $dateFrom === '' && $dateTo === '') {
            $dateFrom = $submitted;
            $dateTo = $submitted;
            $period = 'custom';
        } elseif ($dateFrom !== '' || $dateTo !== '') {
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
            'submitted' => $submitted,
            'start' => $start,
            'end' => $end,
            'label' => $label,
        ];
    }

    /**
     * @return array<string, array{label:string,sub:string,submitted:int,approved:int,pending:int,returned_rejected:int}>
     */
    private function buildApprovalSummaryReport(?Carbon $customStart, ?Carbon $customEnd): array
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

        $pendingStatuses = CanvassWorkflow::pendingReviewStatuses();
        $approvedStatuses = CanvassWorkflow::completedReviewStatuses();
        $rejectedOrReturned = [CanvassWorkflow::STATUS_RETURNED, CanvassWorkflow::STATUS_REJECTED];

        $compute = function (Carbon $start, Carbon $end) use ($pendingStatuses, $approvedStatuses, $rejectedOrReturned): array {
            $base = DB::table('canvass_table')
                ->where('canvass_is_archived', 0)
                ->where('canvass_status', '!=', CanvassWorkflow::STATUS_DRAFT);

            $submittedCount = (int) (clone $base)
                ->whereBetween('canvass_submitted_at', [$start, $end])
                ->count();

            $approvedCount = (int) (clone $base)
                ->whereIn('canvass_status', $approvedStatuses)
                ->where(function ($q) use ($start, $end) {
                    $q->whereBetween('canvass_reviewed_at', [$start, $end])
                        ->orWhere(function ($fallback) use ($start, $end) {
                            $fallback->whereNull('canvass_reviewed_at')
                                ->whereBetween('canvass_submitted_at', [$start, $end]);
                        });
                })
                ->count();

            $pendingCount = (int) (clone $base)
                ->whereIn('canvass_status', $pendingStatuses)
                ->whereBetween('canvass_submitted_at', [$start, $end])
                ->count();

            $retRejCount = (int) (clone $base)
                ->whereIn('canvass_status', $rejectedOrReturned)
                ->whereBetween('canvass_submitted_at', [$start, $end])
                ->count();

            return [
                'submitted' => $submittedCount,
                'approved' => $approvedCount,
                'pending' => $pendingCount,
                'returned_rejected' => $retRejCount,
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

    public function show(Request $request, int $canvassId)
    {
        $routeName = $this->isPresidentPortal($request)
            ? 'president.canvass-review.index'
            : AdminPortal::prefix().'.canvass-review.index';

        return redirect()->route($routeName, ['open' => $canvassId]);
    }

    public function summaryReport(Request $request)
    {
        abort_unless(CanvassWorkflow::tablesExist(), 503, 'Canvass tables are not migrated yet. Please run php artisan migrate.');

        $dateWindow = $this->resolveDateWindow($request);
        $period = $dateWindow['period'];
        $dateFrom = $dateWindow['dateFrom'];
        $dateTo = $dateWindow['dateTo'];
        $dateRangeLabel = $dateWindow['label'];

        $statusFilter = trim((string) $request->query('status', 'all'));
        if (! in_array($statusFilter, ['all', 'approved', 'pending', 'returned', 'rejected'], true)) {
            $statusFilter = 'all';
        }
        $search = trim((string) $request->query('search', ''));

        $summaryReport = $this->buildApprovalSummaryReport($dateWindow['start'], $dateWindow['end']);

        $query = DB::table('canvass_table as c')
            ->leftJoin('users_table as owner', 'owner.user_id', '=', 'c.canvass_owner_user_id')
            ->leftJoin('users_table as reviewer', 'reviewer.user_id', '=', 'c.canvass_reviewed_by')
            ->leftJoin('requisition_issue_slip_table as ris', 'ris.ris_id', '=', 'c.canvass_ris_id')
            ->where('c.canvass_is_archived', 0)
            ->where('c.canvass_status', '!=', CanvassWorkflow::STATUS_DRAFT);

        if ($dateWindow['start'] && $dateWindow['end']) {
            $query->whereBetween('c.canvass_submitted_at', [$dateWindow['start'], $dateWindow['end']]);
        } elseif ($dateWindow['start']) {
            $query->where('c.canvass_submitted_at', '>=', $dateWindow['start']);
        } elseif ($dateWindow['end']) {
            $query->where('c.canvass_submitted_at', '<=', $dateWindow['end']);
        }

        if ($statusFilter === 'approved') {
            $query->whereIn('c.canvass_status', CanvassWorkflow::completedReviewStatuses());
        } elseif ($statusFilter === 'pending') {
            $query->whereIn('c.canvass_status', CanvassWorkflow::pendingReviewStatuses());
        } elseif ($statusFilter === 'returned') {
            $query->where('c.canvass_status', CanvassWorkflow::STATUS_RETURNED);
        } elseif ($statusFilter === 'rejected') {
            $query->where('c.canvass_status', CanvassWorkflow::STATUS_REJECTED);
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($q) use ($like) {
                $q->where('c.canvass_number', 'like', $like)
                    ->orWhere('c.canvass_request_no', 'like', $like)
                    ->orWhere('c.canvass_purpose', 'like', $like)
                    ->orWhere('owner.user_full_name', 'like', $like)
                    ->orWhere('reviewer.user_full_name', 'like', $like);
            });
        }

        $records = $query
            ->select([
                'c.*',
                'owner.user_full_name as owner_name',
                'reviewer.user_full_name as reviewer_name',
                'ris.ris_form_number as linked_ris_number',
                'ris.ris_status as linked_ris_status',
            ])
            ->orderByDesc('c.canvass_submitted_at')
            ->orderByDesc('c.canvass_id')
            ->paginate(8)
            ->withQueryString();

        $activeSummary = $period !== '' && isset($summaryReport[$period])
            ? $summaryReport[$period]
            : null;

        return view('admin.canvass-review.summary', compact(
            'summaryReport',
            'activeSummary',
            'records',
            'period',
            'dateFrom',
            'dateTo',
            'dateRangeLabel',
            'statusFilter',
            'search'
        ));
    }

    public function exportSummaryPdf(Request $request)
    {
        abort_unless(CanvassWorkflow::tablesExist(), 503, 'Canvass tables are not migrated yet.');

        $dateWindow = $this->resolveDateWindow($request);
        $statusFilter = trim((string) $request->query('status', 'all'));
        $search = trim((string) $request->query('search', ''));

        $query = DB::table('canvass_table as c')
            ->leftJoin('users_table as owner', 'owner.user_id', '=', 'c.canvass_owner_user_id')
            ->leftJoin('users_table as reviewer', 'reviewer.user_id', '=', 'c.canvass_reviewed_by')
            ->leftJoin('requisition_issue_slip_table as ris', 'ris.ris_id', '=', 'c.canvass_ris_id')
            ->where('c.canvass_is_archived', 0)
            ->where('c.canvass_status', '!=', CanvassWorkflow::STATUS_DRAFT);

        if ($dateWindow['start'] && $dateWindow['end']) {
            $query->whereBetween('c.canvass_submitted_at', [$dateWindow['start'], $dateWindow['end']]);
        } elseif ($dateWindow['start']) {
            $query->where('c.canvass_submitted_at', '>=', $dateWindow['start']);
        } elseif ($dateWindow['end']) {
            $query->where('c.canvass_submitted_at', '<=', $dateWindow['end']);
        }

        if ($statusFilter === 'approved') {
            $query->whereIn('c.canvass_status', CanvassWorkflow::completedReviewStatuses());
        } elseif ($statusFilter === 'pending') {
            $query->whereIn('c.canvass_status', CanvassWorkflow::pendingReviewStatuses());
        } elseif ($statusFilter === 'returned') {
            $query->where('c.canvass_status', CanvassWorkflow::STATUS_RETURNED);
        } elseif ($statusFilter === 'rejected') {
            $query->where('c.canvass_status', CanvassWorkflow::STATUS_REJECTED);
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($q) use ($like) {
                $q->where('c.canvass_number', 'like', $like)
                    ->orWhere('c.canvass_request_no', 'like', $like)
                    ->orWhere('c.canvass_purpose', 'like', $like)
                    ->orWhere('owner.user_full_name', 'like', $like);
            });
        }

        $rows = $query
            ->select([
                'c.canvass_id',
                'c.canvass_number',
                'c.canvass_request_no',
                'c.canvass_purpose',
                'c.canvass_status',
                'c.canvass_submitted_at',
                'c.canvass_reviewed_at',
                'owner.user_full_name as owner_name',
                'reviewer.user_full_name as reviewer_name',
                'ris.ris_status as linked_ris_status',
            ])
            ->orderByDesc('c.canvass_submitted_at')
            ->limit(1000)
            ->get()
            ->map(function ($row) {
                return [
                    CanvassWorkflow::displayNumber($row),
                    (string) ($row->canvass_request_no ?: '—'),
                    (string) ($row->canvass_purpose ?: '—'),
                    (string) ($row->owner_name ?: '—'),
                    \App\Support\TablePdfExport::date($row->canvass_submitted_at),
                    $row->canvass_reviewed_at ? \App\Support\TablePdfExport::date($row->canvass_reviewed_at) : '—',
                    CanvassWorkflow::resolveDisplayStatus((string) $row->canvass_status, $row->linked_ris_status ?? null),
                ];
            })
            ->all();

        $subtitle = $dateWindow['label'] !== '' ? $dateWindow['label'] : 'All Time';

        return \App\Support\TablePdfExport::download(
            'Approval Summary Report — '.$subtitle,
            ['Canvass No.', 'Request No.', 'Purpose', 'Requested By', 'Submitted', 'Reviewed', 'Status'],
            $rows,
            'approval-summary-'.now()->format('Ymd-His').'.pdf'
        );
    }

    public function exportPdf(Request $request)
    {
        abort_unless(CanvassWorkflow::tablesExist(), 503);

        $filter = trim((string) $request->query('filter', 'all'));
        if (! in_array($filter, ['pending', 'approved', 'returned', 'rejected', 'all'], true)) {
            $filter = 'all';
        }
        $search = trim((string) $request->query('search', ''));
        $urgency = trim((string) $request->query('urgency', ''));
        if (! in_array($urgency, ['Urgent', 'Non-Urgent'], true)) {
            $urgency = '';
        }
        $isPresident = $this->isPresidentPortal($request);
        $approvalType = $isPresident ? '' : trim((string) $request->query('approval_type', ''));
        if (! in_array($approvalType, ['direct', 'president'], true)) {
            $approvalType = '';
        }
        $statusFilter = trim((string) $request->query('status_filter', ''));
        $statusFilterMap = [
            'pending' => CanvassWorkflow::STATUS_AWAITING,
            'reviewing' => CanvassWorkflow::STATUS_REVIEWING,
            'forwarded' => CanvassWorkflow::STATUS_FORWARDED_PRESIDENT,
            'approved_sa' => CanvassWorkflow::STATUS_APPROVED_SCHOOL_ADMIN,
            'approved_president' => CanvassWorkflow::STATUS_APPROVED_PRESIDENT,
            'returned' => CanvassWorkflow::STATUS_RETURNED,
            'rejected' => CanvassWorkflow::STATUS_REJECTED,
        ];
        if (! array_key_exists($statusFilter, $statusFilterMap)) {
            $statusFilter = '';
        }
        $submitted = trim((string) $request->query('submitted', ''));
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $submitted)) {
            $submitted = '';
        }

        $query = DB::table('canvass_table as c')
            ->leftJoin('users_table as owner', 'owner.user_id', '=', 'c.canvass_owner_user_id')
            ->leftJoin('requisition_issue_slip_table as ris', 'ris.ris_id', '=', 'c.canvass_ris_id')
            ->where('c.canvass_is_archived', 0)
            ->where('c.canvass_status', '!=', CanvassWorkflow::STATUS_DRAFT);

        if ($isPresident) {
            if ($filter === 'pending') {
                $query->where('c.canvass_status', CanvassWorkflow::STATUS_FORWARDED_PRESIDENT);
            } elseif ($filter === 'approved') {
                $query->whereIn('c.canvass_status', [
                    CanvassWorkflow::STATUS_APPROVED,
                    CanvassWorkflow::STATUS_APPROVED_PRESIDENT,
                    CanvassWorkflow::STATUS_CONVERTED,
                ]);
            } elseif ($filter === 'returned') {
                $query->where('c.canvass_status', CanvassWorkflow::STATUS_RETURNED);
            } elseif ($filter === 'rejected') {
                $query->where('c.canvass_status', CanvassWorkflow::STATUS_REJECTED);
            } else {
                $query->whereIn('c.canvass_status', [
                    CanvassWorkflow::STATUS_FORWARDED_PRESIDENT,
                    CanvassWorkflow::STATUS_APPROVED,
                    CanvassWorkflow::STATUS_APPROVED_PRESIDENT,
                    CanvassWorkflow::STATUS_CONVERTED,
                    CanvassWorkflow::STATUS_RETURNED,
                    CanvassWorkflow::STATUS_REJECTED,
                ]);
            }
        } elseif ($filter === 'pending') {
            $query->whereIn('c.canvass_status', CanvassWorkflow::pendingReviewStatuses());
        } elseif ($filter === 'approved') {
            $query->whereIn('c.canvass_status', CanvassWorkflow::completedReviewStatuses());
        } elseif ($filter === 'returned') {
            $query->where('c.canvass_status', CanvassWorkflow::STATUS_RETURNED);
        } elseif ($filter === 'rejected') {
            $query->where('c.canvass_status', CanvassWorkflow::STATUS_REJECTED);
        }

        $dateWindow = $this->resolveDateWindow($request);
        if ($urgency !== '') {
            $query->where('c.canvass_urgency', $urgency);
        }

        if ($statusFilter !== '') {
            $query->where('c.canvass_status', $statusFilterMap[$statusFilter]);
        }
        if ($dateWindow['start'] && $dateWindow['end']) {
            $query->whereBetween('c.canvass_submitted_at', [$dateWindow['start'], $dateWindow['end']]);
        } elseif ($dateWindow['start']) {
            $query->where('c.canvass_submitted_at', '>=', $dateWindow['start']);
        } elseif ($dateWindow['end']) {
            $query->where('c.canvass_submitted_at', '<=', $dateWindow['end']);
        }
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($q) use ($like) {
                $q->where('c.canvass_number', 'like', $like)
                    ->orWhere('c.canvass_request_no', 'like', $like)
                    ->orWhere('c.canvass_purpose', 'like', $like)
                    ->orWhere('owner.user_full_name', 'like', $like);
            });
        }

        $rows = $query
            ->select([
                'c.canvass_id',
                'c.canvass_number',
                'c.canvass_request_no',
                'c.canvass_urgency',
                'c.canvass_purpose',
                'c.canvass_status',
                'c.canvass_submitted_at',
                'owner.user_full_name as owner_name',
                'ris.ris_form_number as linked_ris_number',
                'ris.ris_status as linked_ris_status',
            ])
            ->orderByDesc('c.canvass_submitted_at')
            ->orderByDesc('c.canvass_id')
            ->limit(1000)
            ->get()
            ->map(function ($row) {
                $status = CanvassWorkflow::resolveDisplayStatus((string) $row->canvass_status, $row->linked_ris_status ?? null);

                return [
                    CanvassWorkflow::displayNumber($row),
                    (string) ($row->canvass_request_no ?: '—'),
                    (string) ($row->canvass_purpose ?: '—'),
                    (string) ($row->owner_name ?: '—'),
                    \App\Support\TablePdfExport::date($row->canvass_submitted_at),
                    $status,
                ];
            })
            ->all();

        $titleSuffix = match ($filter) {
            'pending' => 'Pending Review',
            'approved' => 'Approved',
            'returned' => 'Returned',
            'rejected' => 'Rejected',
            default => 'All',
        };

        return \App\Support\TablePdfExport::download(
            'Canvass Requests — '.$titleSuffix,
            ['Canvass No.', 'Request No.', 'Purpose', 'Requested By', 'Submitted', 'Status'],
            $rows,
            'canvass-requests-'.$filter.'-'.now()->format('Ymd-His').'.pdf'
        );
    }

    public function forwardToPresident(Request $request, int $canvassId)
    {
        abort_unless(AdminPortal::canActOnRis(), 403, 'Only the School Administrator can forward a canvass to the President.');

        $loaded = CanvassWorkflow::loadFull($canvassId);
        abort_if(! $loaded, 404);

        $canvass = $loaded['canvass'];
        if (! CanvassWorkflow::canReview($canvass) || ! empty($canvass->canvass_ris_id)) {
            return response()->json(['ok' => false, 'message' => 'This canvass is no longer open for forwarding.'], 422);
        }

        $rawItems = $request->input('items');
        if (! is_array($rawItems) || $rawItems === []) {
            return response()->json([
                'ok' => false,
                'message' => 'Please select at least one supplier option and enter a justification before forwarding to the President.',
            ], 422);
        }

        $itemsById = $loaded['items']->keyBy('canvass_item_id');
        $validatedForwardBatch = [];
        $computedSelectedTotal = 0.0;

        foreach ($rawItems as $entry) {
            $itemId = (int) ($entry['item_id'] ?? 0);
            $item = $itemsById->get($itemId);
            if (! $item) {
                continue;
            }
            if (in_array((string) $item->canvass_item_status, [CanvassWorkflow::ITEM_APPROVED, CanvassWorkflow::ITEM_REJECTED], true)) {
                continue;
            }

            $itemName = (string) ($item->canvass_item_name ?: $item->catalog_item_name ?: 'Item #'.$itemId);
            $requestedQty = max(1, (int) ($item->canvass_item_quantity ?? 1));
            $offersById = $item->comparison_offers->keyBy('canvass_offer_id');
            $allocInput = $entry['allocations'] ?? [];
            if (! is_array($allocInput) || $allocInput === []) {
                return response()->json([
                    'ok' => false,
                    'message' => "{$itemName}: Please check at least one supplier offer and enter an approved quantity.",
                ], 422);
            }

            $cleanAllocs = [];
            $allocatedUnits = 0.0;
            $minCheckedPack = null;
            foreach ($allocInput as $row) {
                $offerId = (int) ($row['offer_id'] ?? 0);
                $offerUnits = (int) ($row['approved_offer_units'] ?? $row['qty'] ?? 0);
                if ($offerId <= 0 || $offerUnits <= 0 || ! $offersById->has($offerId)) {
                    continue;
                }
                $offer = $offersById->get($offerId);
                $pack = max(0.01, (float) ($offer->offer_units_per_pack ?? 1));
                $unitPrice = max(0.0, (float) ($offer->offer_unit_price ?? 0));
                $direction = \App\Support\UomPack::direction(
                    $item->uom_name ?? $item->canvass_item_unit ?? null,
                    $offer->offer_uom_name ?? $offer->offer_unit ?? null
                );
                if ($direction === 'req_to_pack') {
                    $covered = round($offerUnits * $pack, 2);
                    $stepPack = $pack;
                } elseif ($direction === 'pack_to_base') {
                    $covered = round($offerUnits / $pack, 4);
                    $stepPack = 1.0;
                } else {
                    $covered = round((float) $offerUnits, 2);
                    $stepPack = 1.0;
                }
                $amount = round($offerUnits * $unitPrice, 2);
                $allocatedUnits += $covered;
                $computedSelectedTotal += $amount;
                $minCheckedPack = $minCheckedPack === null ? $stepPack : min($minCheckedPack, $stepPack);
                $cleanAllocs[] = [
                    'canvass_item_id' => $itemId,
                    'canvass_offer_id' => $offerId,
                    'approved_offer_units' => $offerUnits,
                    'approved_requested_units' => $covered,
                    'approved_unit_cost' => $unitPrice,
                    'approved_amount' => $amount,
                ];
            }

            if ($cleanAllocs === []) {
                return response()->json([
                    'ok' => false,
                    'message' => "{$itemName}: Please check at least one supplier offer and enter an approved quantity.",
                ], 422);
            }

            $effectivePack = (float) ($minCheckedPack ?? 1.0);
            $exceedsAllowed = $effectivePack > 1.0
                ? ($allocatedUnits - $effectivePack) >= ($requestedQty - 0.0001)
                : $allocatedUnits > ($requestedQty + 0.0001);
            if ($exceedsAllowed) {
                return response()->json([
                    'ok' => false,
                    'message' => "{$itemName}: Allocated quantity ({$allocatedUnits}) exceeds the minimum pack coverage needed for the requested quantity ({$requestedQty}).",
                ], 422);
            }

            $justification = trim((string) ($entry['non_lowest_justification'] ?? $entry['justification'] ?? ''));
            if (mb_strlen($justification) < 5) {
                return response()->json([
                    'ok' => false,
                    'message' => "{$itemName}: Please enter a justification (at least 5 characters) explaining why you chose this option.",
                ], 422);
            }

            $validatedForwardBatch[] = [
                'item_id' => $itemId,
                'allocations' => $cleanAllocs,
                'justification' => $justification,
            ];
        }

        if ($validatedForwardBatch === []) {
            return response()->json([
                'ok' => false,
                'message' => 'Please select at least one pending item option and enter a justification before forwarding to the President.',
            ], 422);
        }

        $budgetLimit = \App\Support\RisApprovalBudget::limit();
        $lowestTotal = CanvassWorkflow::estimatedLowestTotal($loaded);
        $selectedTotal = max($computedSelectedTotal, max(0.0, (float) $request->input('selected_total', 0)));
        $budgetExcess = \App\Support\RisApprovalBudget::excessLimit();
        $ceiling = \App\Support\RisApprovalBudget::maxDirectLimit($budgetLimit, $budgetExcess);
        $effectiveTotal = max($lowestTotal, $selectedTotal);

        if (
            ! \App\Support\RisApprovalBudget::requiresPresident($effectiveTotal, $budgetLimit, $budgetExcess)
            && ! \App\Support\RisApprovalBudget::isWithinExcess($effectiveTotal, $budgetLimit, $budgetExcess)
        ) {
            return response()->json([
                'ok' => false,
                'message' => 'This canvass ('.\App\Support\RisApprovalBudget::formatPeso($effectiveTotal).') is within the '.\App\Support\RisApprovalBudget::formatPeso($budgetLimit).' direct-approval limit and does not need to be forwarded to the President.',
            ], 422);
        }

        $remarks = trim((string) $request->input('remarks', ''));
        $now = now();
        $adminId = (int) Auth::id();
        $number = CanvassWorkflow::displayNumber($canvass);
        if ($remarks !== '') {
            $note = $remarks;
        } elseif (\App\Support\RisApprovalBudget::requiresPresident($effectiveTotal, $budgetLimit, $budgetExcess)) {
            $note = 'Approved & endorsed by School Administrator; forwarded to the President for final approval (estimated total '.\App\Support\RisApprovalBudget::formatPeso($effectiveTotal).' exceeds '.\App\Support\RisApprovalBudget::formatPeso($ceiling).' budget ceiling).';
        } elseif (\App\Support\RisApprovalBudget::isWithinExcess($effectiveTotal, $budgetLimit, $budgetExcess)) {
            $note = 'Approved & endorsed by School Administrator; forwarded to the President for final approval (estimated total '.\App\Support\RisApprovalBudget::formatPeso($effectiveTotal).' is within the excess allowance above '.\App\Support\RisApprovalBudget::formatPeso($budgetLimit).').';
        } else {
            $note = 'Approved & endorsed by School Administrator; escalated to the President (estimated total '.\App\Support\RisApprovalBudget::formatPeso($effectiveTotal).').';
        }

        $forwardUpdate = [
            'canvass_status' => CanvassWorkflow::STATUS_FORWARDED_PRESIDENT,
            'canvass_reviewed_by' => $adminId,
            'canvass_reviewed_at' => $now,
            'canvass_review_note' => $note,
            'canvass_updated_at' => $now,
        ];
        $this->attachOicReviewAudit($forwardUpdate);

        DB::transaction(function () use ($canvassId, $validatedForwardBatch, $forwardUpdate, $now) {
            $hasAllocTable = Schema::hasTable('canvass_item_allocations_table');
            $hasJustCol = Schema::hasColumn('canvass_items_table', 'canvass_item_non_lowest_justification');

            foreach ($validatedForwardBatch as $batch) {
                $itemId = $batch['item_id'];
                $cleanAllocs = $batch['allocations'];

                if ($hasAllocTable) {
                    DB::table('canvass_item_allocations_table')->where('canvass_item_id', $itemId)->delete();
                    $insertRows = array_map(fn ($r) => array_merge($r, [
                        'allocation_created_at' => $now,
                        'allocation_updated_at' => $now,
                    ]), $cleanAllocs);
                    DB::table('canvass_item_allocations_table')->insert($insertRows);
                }

                $itemPatch = [
                    'canvass_item_selected_offer_id' => $cleanAllocs[0]['canvass_offer_id'],
                    'canvass_item_updated_at' => $now,
                ];
                if ($hasJustCol) {
                    $itemPatch['canvass_item_non_lowest_justification'] = $batch['justification'];
                } else {
                    $itemPatch['canvass_item_review_note'] = 'School Admin justification: '.$batch['justification'];
                }
                DB::table('canvass_items_table')
                    ->where('canvass_item_id', $itemId)
                    ->update($itemPatch);
            }

            DB::table('canvass_table')
                ->where('canvass_id', $canvassId)
                ->update($forwardUpdate);
        });

        $this->writeCanvassApprovalLog(
            'Canvass',
            $canvassId,
            'School Administrator',
            $adminId,
            'Forwarded to President',
            $note,
            $now,
            \App\Support\OicSession::actorNameOrAuth('School Administrator'),
            \App\Support\OicSession::activeId()
        );

        WorkflowNotifier::toRole(
            WorkflowNotifier::ROLE_PRESIDENT,
            'Canvass forwarded for your decision',
            "{$number} (".\App\Support\RisApprovalBudget::formatPeso($effectiveTotal).") was forwarded by the School Administrator for your supplier quotation selection.",
            'canvass_forwarded_president',
            'Canvass',
            $canvassId,
            '/president/canvass-review?open='.$canvassId
        );

        if (! empty($canvass->canvass_owner_user_id)) {
            WorkflowNotifier::toUser(
                (int) $canvass->canvass_owner_user_id,
                WorkflowNotifier::ROLE_PURCHASER,
                'Canvass forwarded to President',
                "{$number} was forwarded to the President for final supplier quotation selection.",
                'canvass_forwarded_president',
                'Canvass',
                $canvassId,
                '/purchaser/canvass/'.$canvassId
            );
        }

        $msg = "{$number} forwarded to the President for supplier quotation decision.";
        session()->flash('success', $msg);

        return response()->json([
            'ok' => true,
            'canvass_status' => CanvassWorkflow::STATUS_FORWARDED_PRESIDENT,
            'redirect_url' => route(AdminPortal::prefix().'.canvass-review.index', [
                'filter' => CanvassWorkflow::pendingReviewCount() > 0 ? 'pending' : 'all',
            ]),
            'message' => $msg,
        ]);
    }

    public function startReview(Request $request, int $canvassId)
    {
        abort_unless($this->canActOnCanvass($request), 403);
        $isPresident = $this->isPresidentPortal($request);

        $canvass = DB::table('canvass_table')->where('canvass_id', $canvassId)->first();
        abort_if(! $canvass, 404);

        if (! $isPresident && (string) $canvass->canvass_status === CanvassWorkflow::STATUS_AWAITING) {
            DB::table('canvass_table')
                ->where('canvass_id', $canvassId)
                ->where('canvass_status', CanvassWorkflow::STATUS_AWAITING)
                ->update([
                    'canvass_status' => CanvassWorkflow::STATUS_REVIEWING,
                    'canvass_review_started_by' => (int) Auth::id(),
                    'canvass_review_started_at' => now(),
                    'canvass_updated_at' => now(),
                ]);
        }

        return response()->json([
            'ok' => true,
            'status' => $isPresident ? (string) $canvass->canvass_status : CanvassWorkflow::STATUS_REVIEWING,
        ]);
    }

    public function approveItem(Request $request, int $canvassId, int $itemId)
    {
        abort_unless($this->canActOnCanvass($request), 403, 'You are not authorized to approve canvass items.');
        $isPresident = $this->isPresidentPortal($request);

        $loaded = CanvassWorkflow::loadFull($canvassId);
        abort_if(! $loaded, 404);

        $canvass = $loaded['canvass'];
        if (! CanvassWorkflow::canReviewForPortal($canvass, $isPresident)) {
            return response()->json(['ok' => false, 'message' => 'This canvass is no longer open for review.'], 422);
        }
        if (! $isPresident) {
            $budgetLimit = \App\Support\RisApprovalBudget::limit();
            $lowestTotal = CanvassWorkflow::estimatedLowestTotal($loaded);
            if (\App\Support\RisApprovalBudget::requiresPresident($lowestTotal, $budgetLimit)) {
                return response()->json([
                    'ok' => false,
                    'message' => 'This canvass exceeds the '.\App\Support\RisApprovalBudget::formatPeso($budgetLimit).' direct-approval budget limit. Forward it to the President to select and approve offers.',
                ], 422);
            }
        }

        $item = $loaded['items']->firstWhere('canvass_item_id', $itemId);
        abort_if(! $item, 404);

        $sig = trim((string) $request->input('admin_signature', ''));
        if ($sig === '' && ! empty($canvass->canvass_admin_signature)) {
            $sig = (string) $canvass->canvass_admin_signature;
        }
        if ($sig === '' || ! str_starts_with($sig, 'data:image/')) {
            return response()->json([
                'ok' => false,
                'message' => 'Admin authorization signature is required to approve an item.',
            ], 422);
        }
        $sig = \App\Support\RisWorkflow::normalizeDrawnSignature($sig) ?? $sig;

        $rawAllocs = $request->input('allocations', []);
        if (! is_array($rawAllocs) || $rawAllocs === []) {
            return response()->json([
                'ok' => false,
                'message' => 'Select at least one supplier offer and enter an approved quantity.',
            ], 422);
        }

        $offersById = $item->comparison_offers->keyBy('canvass_offer_id');
        $requestedQty = max(1, (int) $item->canvass_item_quantity);

        $cleanAllocs = [];
        $allocatedRequestedUnits = 0.0;
        $minCheckedPack = null;

        foreach ($rawAllocs as $alloc) {
            $offerId = (int) ($alloc['offer_id'] ?? 0);
            $offerUnits = (int) ($alloc['qty'] ?? 0);
            if ($offerId <= 0 || $offerUnits < 1 || ! $offersById->has($offerId)) {
                continue;
            }
            $offer = $offersById->get($offerId);
            $pack = max(0.01, (float) ($offer->offer_units_per_pack ?? 1));
            $unitPrice = max(0.0, (float) ($offer->offer_unit_price ?? 0));
            $direction = \App\Support\UomPack::direction(
                $item->uom_name ?? $item->canvass_item_unit ?? null,
                $offer->offer_uom_name ?? $offer->offer_unit ?? null
            );
            if ($direction === 'req_to_pack') {
                $covered = round($offerUnits * $pack, 2);
                $stepPack = $pack;
            } elseif ($direction === 'pack_to_base') {
                $covered = round($offerUnits / $pack, 4);
                $stepPack = 1.0;
            } else {
                $covered = round((float) $offerUnits, 2);
                $stepPack = 1.0;
            }
            $amount = round($offerUnits * $unitPrice, 2);

            $allocatedRequestedUnits += $covered;
            $minCheckedPack = $minCheckedPack === null ? $stepPack : min($minCheckedPack, $stepPack);
            $cleanAllocs[] = [
                'canvass_item_id' => $itemId,
                'canvass_offer_id' => $offerId,
                'approved_offer_units' => $offerUnits,
                'approved_requested_units' => $covered,
                'approved_unit_cost' => $unitPrice,
                'approved_amount' => $amount,
            ];
        }

        if ($cleanAllocs === []) {
            return response()->json([
                'ok' => false,
                'message' => 'Enter a valid whole offer-unit quantity (>= 1) for at least one checked offer.',
            ], 422);
        }

        // Allow minimum whole-pack coverage when supplier sells in packs > 1 (e.g. 1 box of 12 for 10 pcs),
        // while rejecting extra unnecessary packs (allocated - smallestCheckedPack >= requestedQty).
        $effectivePack = (float) ($minCheckedPack ?? 1.0);
        $exceedsAllowed = $effectivePack > 1.0
            ? ($allocatedRequestedUnits - $effectivePack) >= ($requestedQty - 0.0001)
            : $allocatedRequestedUnits > ($requestedQty + 0.0001);
        if ($exceedsAllowed) {
            return response()->json([
                'ok' => false,
                'message' => "Allocated quantity ({$allocatedRequestedUnits}) exceeds the minimum pack coverage needed for the requested quantity ({$requestedQty}).",
            ], 422);
        }

        $needsJustification = ! $isPresident || $this->requiresNonLowestJustification($item, $cleanAllocs);
        $existingJustification = trim((string) ($item->canvass_item_non_lowest_justification ?? ''));
        $nonLowestJustification = trim((string) $request->input('non_lowest_justification', ''));
        if ($nonLowestJustification === '' && $isPresident && $existingJustification !== '') {
            $nonLowestJustification = $existingJustification;
        }
        if ($needsJustification && mb_strlen($nonLowestJustification) < 5) {
            return response()->json([
                'ok' => false,
                'message' => ! $isPresident
                    ? 'Please enter a justification (at least 5 characters) explaining why you chose this option.'
                    : 'Justification is required when selecting a supplier other than the lowest-priced quotation.',
            ], 422);
        }

        if (! $isPresident) {
            $budgetLimit = \App\Support\RisApprovalBudget::limit();
            $thisItemTotal = 0.0;
            foreach ($cleanAllocs as $allocRow) {
                $thisItemTotal += (float) ($allocRow['approved_amount'] ?? 0);
            }
            $cumulativeTotal = $this->computeCumulativeApprovedTotal($loaded, [$itemId], $thisItemTotal);
            if (\App\Support\RisApprovalBudget::requiresPresident($cumulativeTotal, $budgetLimit)) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Total approved offers ('.\App\Support\RisApprovalBudget::formatPeso($cumulativeTotal).') exceed the '.\App\Support\RisApprovalBudget::formatPeso($budgetLimit).' direct-approval budget limit. Forward this canvass to the President instead.',
                ], 422);
            }
        }

        $result = DB::transaction(function () use ($canvassId, $itemId, $canvass, $cleanAllocs, $sig, $isPresident, $nonLowestJustification) {
            $now = now();
            $adminId = (int) Auth::id();

            if (Schema::hasTable('canvass_item_allocations_table')) {
                DB::table('canvass_item_allocations_table')
                    ->where('canvass_item_id', $itemId)
                    ->delete();

                $insertRows = array_map(fn ($r) => array_merge($r, [
                    'allocation_created_at' => $now,
                    'allocation_updated_at' => $now,
                ]), $cleanAllocs);

                DB::table('canvass_item_allocations_table')->insert($insertRows);
            }

            $itemPatch = [
                'canvass_item_status' => CanvassWorkflow::ITEM_APPROVED,
                'canvass_item_selected_offer_id' => $cleanAllocs[0]['canvass_offer_id'],
                'canvass_item_review_note' => null,
                'canvass_item_updated_at' => $now,
            ];
            if (Schema::hasColumn('canvass_items_table', 'canvass_item_non_lowest_justification')) {
                if ($nonLowestJustification !== '') {
                    $itemPatch['canvass_item_non_lowest_justification'] = $nonLowestJustification;
                }
            } elseif ($nonLowestJustification !== '') {
                $itemPatch['canvass_item_review_note'] = 'School Admin justification: '.$nonLowestJustification;
            }
            DB::table('canvass_items_table')
                ->where('canvass_item_id', $itemId)
                ->update($itemPatch);

            $canvassUpdate = [
                'canvass_status' => $isPresident ? CanvassWorkflow::STATUS_FORWARDED_PRESIDENT : CanvassWorkflow::STATUS_REVIEWING,
                'canvass_reviewed_by' => $adminId,
                'canvass_updated_at' => $now,
            ];
            $this->attachOicReviewAudit($canvassUpdate);
            if (\App\Support\OicSession::isActive() && $sig !== '') {
                \App\Support\OicSession::saveSignature($sig);
            }
            if (Schema::hasColumn('canvass_table', 'canvass_admin_signature')) {
                $canvassUpdate['canvass_admin_signature'] = $sig;
            }
            if (empty($canvass->canvass_review_started_at)) {
                $canvassUpdate['canvass_review_started_by'] = $adminId;
                $canvassUpdate['canvass_review_started_at'] = $now;
            }

            DB::table('canvass_table')
                ->where('canvass_id', $canvassId)
                ->update($canvassUpdate);

            return $this->finalizeCanvassIfComplete($canvassId, $canvass, $adminId, $now, null, $isPresident, $sig);
        });

        $msg = $result['all_approved']
            ? ($isPresident
                ? 'Approved by President — '.$result['generated']['ris_number'].', ATP(s), and RFC(s) sent directly to Accounting.'
                : 'Directly approved — '.$result['generated']['ris_number'].', '.count($result['generated']['atp_ids'] ?? []).' ATP(s), and RFC(s) sent directly to Accounting.')
            : 'Item approved.';
        $nextFilter = ($isPresident ? CanvassWorkflow::presidentPendingReviewCount() : CanvassWorkflow::pendingReviewCount()) > 0
            ? 'pending'
            : 'all';
        $redirectUrl = $result['all_approved']
            ? ($isPresident
                ? route('president.canvass-review.index', ['filter' => $nextFilter])
                : route(AdminPortal::prefix().'.canvass-review.index', ['filter' => $nextFilter]))
            : null;
        if ($redirectUrl) {
            session()->flash('success', $msg);
        }

        return response()->json([
            'ok' => true,
            'finalized' => $result['finalized'],
            'all_approved' => $result['all_approved'],
            'canvass_status' => $result['canvass_status'],
            'ris_number' => $result['generated']['ris_number'] ?? null,
            'atp_count' => isset($result['generated']['atp_ids']) ? count($result['generated']['atp_ids']) : 0,
            'redirect_url' => $redirectUrl,
            'message' => $msg,
        ]);
    }

    public function returnItem(Request $request, int $canvassId, int $itemId)
    {
        abort_unless($this->canActOnCanvass($request), 403);
        $isPresident = $this->isPresidentPortal($request);

        $note = trim((string) $request->input('note', ''));
        if ($note === '') {
            return response()->json(['ok' => false, 'message' => 'Please enter a reason for returning this item.'], 422);
        }

        $canvass = DB::table('canvass_table')->where('canvass_id', $canvassId)->first();
        abort_if(! $canvass, 404);

        if (! CanvassWorkflow::canReviewForPortal($canvass, $isPresident)) {
            return response()->json(['ok' => false, 'message' => 'This canvass is no longer open for review.'], 422);
        }

        $reviewImages = $this->storeReviewImages($request, $canvassId);
        if (isset($reviewImages['error'])) {
            return response()->json(['ok' => false, 'message' => $reviewImages['error']], 422);
        }
        $reviewImagesJson = $reviewImages !== [] ? json_encode($reviewImages) : null;

        DB::transaction(function () use ($canvassId, $itemId, $canvass, $note, $isPresident, $reviewImagesJson) {
            $now = now();
            if (Schema::hasTable('canvass_item_allocations_table')) {
                DB::table('canvass_item_allocations_table')->where('canvass_item_id', $itemId)->delete();
            }
            $itemUpdate = [
                'canvass_item_status' => CanvassWorkflow::ITEM_RETURNED,
                'canvass_item_selected_offer_id' => null,
                'canvass_item_review_note' => $note,
                'canvass_item_updated_at' => $now,
            ];
            if (Schema::hasColumn('canvass_items_table', 'canvass_item_review_images')) {
                $itemUpdate['canvass_item_review_images'] = $reviewImagesJson;
            }
            DB::table('canvass_items_table')
                ->where('canvass_id', $canvassId)
                ->where('canvass_item_id', $itemId)
                ->update($itemUpdate);

            $retUpdate = [
                'canvass_status' => CanvassWorkflow::STATUS_RETURNED,
                'canvass_reviewed_by' => (int) Auth::id(),
                'canvass_reviewed_at' => $now,
                'canvass_review_note' => $note,
                'canvass_updated_at' => $now,
            ];
            if (Schema::hasColumn('canvass_table', 'canvass_review_images')) {
                $retUpdate['canvass_review_images'] = $reviewImagesJson;
            }
            $this->attachOicReviewAudit($retUpdate);
            DB::table('canvass_table')
                ->where('canvass_id', $canvassId)
                ->update($retUpdate);

            $this->writeCanvassApprovalLog(
                'Canvass',
                $canvassId,
                $isPresident ? 'President' : 'School Administrator',
                (int) Auth::id(),
                'Returned',
                $note,
                $now,
                \App\Support\OicSession::actorNameOrAuth($isPresident ? 'President' : 'School Administrator'),
                \App\Support\OicSession::activeId()
            );

            $this->notifyPurchaserReturned($canvass, $canvassId, $note, $isPresident);
        });

        return response()->json([
            'ok' => true,
            'canvass_status' => CanvassWorkflow::STATUS_RETURNED,
            'message' => 'Item returned to Purchaser for revision.',
        ]);
    }

    public function rejectItem(Request $request, int $canvassId, int $itemId)
    {
        abort_unless($this->canActOnCanvass($request), 403, 'You are not authorized to reject canvass items.');
        $isPresident = $this->isPresidentPortal($request);

        $note = trim((string) $request->input('note', ''));
        if ($note === '') {
            return response()->json(['ok' => false, 'message' => 'Please enter a reason for rejecting this item.'], 422);
        }

        $canvass = DB::table('canvass_table')->where('canvass_id', $canvassId)->first();
        abort_if(! $canvass, 404);

        if (! CanvassWorkflow::canReviewForPortal($canvass, $isPresident)) {
            return response()->json(['ok' => false, 'message' => 'This canvass is no longer open for review.'], 422);
        }

        $result = DB::transaction(function () use ($canvassId, $itemId, $canvass, $note, $isPresident) {
            $now = now();
            $adminId = (int) Auth::id();

            if (Schema::hasTable('canvass_item_allocations_table')) {
                DB::table('canvass_item_allocations_table')->where('canvass_item_id', $itemId)->delete();
            }

            DB::table('canvass_items_table')
                ->where('canvass_id', $canvassId)
                ->where('canvass_item_id', $itemId)
                ->update([
                    'canvass_item_status' => CanvassWorkflow::ITEM_REJECTED,
                    'canvass_item_selected_offer_id' => null,
                    'canvass_item_review_note' => $note,
                    'canvass_item_updated_at' => $now,
                ]);

            $rejUpdate = [
                'canvass_status' => $isPresident ? CanvassWorkflow::STATUS_FORWARDED_PRESIDENT : CanvassWorkflow::STATUS_REVIEWING,
                'canvass_reviewed_by' => $adminId,
                'canvass_review_note' => $note,
                'canvass_updated_at' => $now,
            ];
            $this->attachOicReviewAudit($rejUpdate);
            DB::table('canvass_table')
                ->where('canvass_id', $canvassId)
                ->update($rejUpdate);

            $this->writeCanvassApprovalLog(
                'Canvass',
                $canvassId,
                $isPresident ? 'President' : 'School Administrator',
                $adminId,
                'Rejected Item',
                $note,
                $now,
                \App\Support\OicSession::actorNameOrAuth($isPresident ? 'President' : 'School Administrator'),
                \App\Support\OicSession::activeId()
            );

            return $this->finalizeCanvassIfComplete($canvassId, $canvass, $adminId, $now, $note, $isPresident, $canvass->canvass_admin_signature ?? null);
        });

        $msg = 'Item rejected.';
        if ($result['all_rejected']) {
            $msg = 'All items rejected. Canvass marked as Rejected (no RIS or ATP generated).';
        } elseif ($result['all_approved']) {
            $msg = 'Item rejected and remaining approved items finalized — '.$result['generated']['ris_number'].', '.count($result['generated']['atp_ids'] ?? []).' ATP(s), and RFC(s) sent to Accounting.';
        }

        $nextFilter = ($isPresident ? CanvassWorkflow::presidentPendingReviewCount() : CanvassWorkflow::pendingReviewCount()) > 0
            ? 'pending'
            : 'all';
        $redirectUrl = ($result['all_approved'] || $result['all_rejected'])
            ? ($isPresident
                ? route('president.canvass-review.index', ['filter' => $nextFilter])
                : route(AdminPortal::prefix().'.canvass-review.index', ['filter' => $nextFilter]))
            : null;
        if ($redirectUrl) {
            session()->flash('success', $msg);
        }

        return response()->json([
            'ok' => true,
            'finalized' => $result['finalized'],
            'all_approved' => $result['all_approved'],
            'all_rejected' => $result['all_rejected'],
            'canvass_status' => $result['canvass_status'],
            'ris_number' => $result['generated']['ris_number'] ?? null,
            'atp_count' => isset($result['generated']['atp_ids']) ? count($result['generated']['atp_ids']) : 0,
            'redirect_url' => $redirectUrl,
            'message' => $msg,
        ]);
    }

    public function bulkApprove(Request $request, int $canvassId)
    {
        abort_unless($this->canActOnCanvass($request), 403, 'You are not authorized to approve canvass items.');
        $isPresident = $this->isPresidentPortal($request);

        $loaded = CanvassWorkflow::loadFull($canvassId);
        abort_if(! $loaded, 404);

        $canvass = $loaded['canvass'];
        if (! CanvassWorkflow::canReviewForPortal($canvass, $isPresident)) {
            return response()->json(['ok' => false, 'message' => 'This canvass is no longer open for review.'], 422);
        }
        if (! $isPresident) {
            $budgetLimit = \App\Support\RisApprovalBudget::limit();
            $lowestTotal = CanvassWorkflow::estimatedLowestTotal($loaded);
            if (\App\Support\RisApprovalBudget::requiresPresident($lowestTotal, $budgetLimit)) {
                return response()->json([
                    'ok' => false,
                    'message' => 'This canvass exceeds the '.\App\Support\RisApprovalBudget::formatPeso($budgetLimit).' direct-approval budget limit. Forward it to the President to select and approve offers.',
                ], 422);
            }
        }

        $sig = trim((string) $request->input('admin_signature', ''));
        if ($sig === '' && ! empty($canvass->canvass_admin_signature)) {
            $sig = (string) $canvass->canvass_admin_signature;
        }
        if ($sig === '' || ! str_starts_with($sig, 'data:image/')) {
            return response()->json([
                'ok' => false,
                'message' => 'Admin authorization signature is required to approve items.',
            ], 422);
        }
        $sig = \App\Support\RisWorkflow::normalizeDrawnSignature($sig) ?? $sig;

        $rawItems = $request->input('items', []);
        if (! is_array($rawItems) || $rawItems === []) {
            return response()->json([
                'ok' => false,
                'message' => 'Select at least one pending item to approve.',
            ], 422);
        }

        $itemsById = $loaded['items']->keyBy('canvass_item_id');
        $validatedBatch = [];

        foreach ($rawItems as $entry) {
            $itemId = (int) ($entry['item_id'] ?? 0);
            if ($itemId <= 0 || ! $itemsById->has($itemId)) {
                continue;
            }
            $item = $itemsById->get($itemId);
            $itemName = (string) ($item->canvass_item_name ?: $item->catalog_item_name ?: ('Item #'.$itemId));
            $offersById = $item->comparison_offers->keyBy('canvass_offer_id');
            $requestedQty = max(1, (int) $item->canvass_item_quantity);

            $rawAllocs = is_array($entry['allocations'] ?? null) ? $entry['allocations'] : [];
            $cleanAllocs = [];
            $allocatedUnits = 0.0;
            $minCheckedPack = null;

            foreach ($rawAllocs as $alloc) {
                $offerId = (int) ($alloc['offer_id'] ?? 0);
                $offerUnits = (int) ($alloc['qty'] ?? 0);
                if ($offerId <= 0 || $offerUnits < 1 || ! $offersById->has($offerId)) {
                    continue;
                }
                $offer = $offersById->get($offerId);
                $pack = max(0.01, (float) ($offer->offer_units_per_pack ?? 1));
                $unitPrice = max(0.0, (float) ($offer->offer_unit_price ?? 0));
                $direction = \App\Support\UomPack::direction(
                    $item->uom_name ?? $item->canvass_item_unit ?? null,
                    $offer->offer_uom_name ?? $offer->offer_unit ?? null
                );
                if ($direction === 'req_to_pack') {
                    $covered = round($offerUnits * $pack, 2);
                    $stepPack = $pack;
                } elseif ($direction === 'pack_to_base') {
                    $covered = round($offerUnits / $pack, 4);
                    $stepPack = 1.0;
                } else {
                    $covered = round((float) $offerUnits, 2);
                    $stepPack = 1.0;
                }
                $amount = round($offerUnits * $unitPrice, 2);

                $allocatedUnits += $covered;
                $minCheckedPack = $minCheckedPack === null ? $stepPack : min($minCheckedPack, $stepPack);
                $cleanAllocs[] = [
                    'canvass_item_id' => $itemId,
                    'canvass_offer_id' => $offerId,
                    'approved_offer_units' => $offerUnits,
                    'approved_requested_units' => $covered,
                    'approved_unit_cost' => $unitPrice,
                    'approved_amount' => $amount,
                ];
            }

            if ($cleanAllocs === []) {
                return response()->json([
                    'ok' => false,
                    'message' => "{$itemName}: Please check at least one supplier offer and enter an approved quantity.",
                ], 422);
            }
            $effectivePack = (float) ($minCheckedPack ?? 1.0);
            $exceedsAllowed = $effectivePack > 1.0
                ? ($allocatedUnits - $effectivePack) >= ($requestedQty - 0.0001)
                : $allocatedUnits > ($requestedQty + 0.0001);
            if ($exceedsAllowed) {
                return response()->json([
                    'ok' => false,
                    'message' => "{$itemName}: Allocated quantity ({$allocatedUnits}) exceeds the minimum pack coverage needed for the requested quantity ({$requestedQty}).",
                ], 422);
            }

            $needsNonLowestReason = ! $isPresident || $this->requiresNonLowestJustification($item, $cleanAllocs);
            $existingJustification = trim((string) ($item->canvass_item_non_lowest_justification ?? ''));
            $nonLowestJustification = trim((string) ($entry['non_lowest_justification'] ?? $request->input('non_lowest_justification', '')));
            if ($nonLowestJustification === '' && $isPresident && $existingJustification !== '') {
                $nonLowestJustification = $existingJustification;
            }
            if ($needsNonLowestReason && mb_strlen($nonLowestJustification) < 5) {
                return response()->json([
                    'ok' => false,
                    'message' => ! $isPresident
                        ? "{$itemName}: Please enter a justification (at least 5 characters) explaining why you chose this option."
                        : "{$itemName}: Justification is required when selecting a supplier other than the lowest-priced quotation.",
                ], 422);
            }

            $validatedBatch[] = [
                'item_id' => $itemId,
                'allocations' => $cleanAllocs,
                'needs_non_lowest_reason' => $needsNonLowestReason,
                'non_lowest_justification' => $nonLowestJustification,
            ];
        }

        if ($validatedBatch === []) {
            return response()->json(['ok' => false, 'message' => 'No valid items were provided for approval.'], 422);
        }

        if (! $isPresident) {
            $budgetLimit = \App\Support\RisApprovalBudget::limit();
            $selectedTotal = 0.0;
            $batchItemIds = [];
            foreach ($validatedBatch as $batch) {
                $batchItemIds[] = (int) $batch['item_id'];
                foreach ($batch['allocations'] as $allocRow) {
                    $selectedTotal += (float) ($allocRow['approved_amount'] ?? 0);
                }
            }
            $cumulativeTotal = $this->computeCumulativeApprovedTotal($loaded, $batchItemIds, $selectedTotal);
            if (\App\Support\RisApprovalBudget::requiresPresident($cumulativeTotal, $budgetLimit)) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Total approved offers ('.\App\Support\RisApprovalBudget::formatPeso($cumulativeTotal).') exceed the '.\App\Support\RisApprovalBudget::formatPeso($budgetLimit).' direct-approval budget limit. Forward this canvass to the President instead.',
                ], 422);
            }
        }

        $rejectUnselected = (bool) $request->input('reject_unselected', false);
        $unselectedNote = trim((string) $request->input('unselected_note', ''));
        $approvedIds = array_column($validatedBatch, 'item_id');

        $result = DB::transaction(function () use ($canvassId, $canvass, $validatedBatch, $approvedIds, $sig, $rejectUnselected, $unselectedNote, $isPresident) {
            $now = now();
            $adminId = (int) Auth::id();
            $hasAllocTable = Schema::hasTable('canvass_item_allocations_table');

            foreach ($validatedBatch as $batch) {
                $itemId = $batch['item_id'];
                $cleanAllocs = $batch['allocations'];

                if ($hasAllocTable) {
                    DB::table('canvass_item_allocations_table')->where('canvass_item_id', $itemId)->delete();
                    $insertRows = array_map(fn ($r) => array_merge($r, [
                        'allocation_created_at' => $now,
                        'allocation_updated_at' => $now,
                    ]), $cleanAllocs);
                    DB::table('canvass_item_allocations_table')->insert($insertRows);
                }

                $itemPatch = [
                    'canvass_item_status' => CanvassWorkflow::ITEM_APPROVED,
                    'canvass_item_selected_offer_id' => $cleanAllocs[0]['canvass_offer_id'],
                    'canvass_item_review_note' => null,
                    'canvass_item_updated_at' => $now,
                ];
                if (Schema::hasColumn('canvass_items_table', 'canvass_item_non_lowest_justification')) {
                    if (! empty($batch['non_lowest_justification'])) {
                        $itemPatch['canvass_item_non_lowest_justification'] = (string) $batch['non_lowest_justification'];
                    }
                } elseif (! empty($batch['non_lowest_justification'])) {
                    $itemPatch['canvass_item_review_note'] = 'School Admin justification: '.$batch['non_lowest_justification'];
                }
                DB::table('canvass_items_table')
                    ->where('canvass_item_id', $itemId)
                    ->update($itemPatch);
            }

            $rejectedIds = [];
            if ($rejectUnselected) {
                $rejectedIds = DB::table('canvass_items_table')
                    ->where('canvass_id', $canvassId)
                    ->whereNotIn('canvass_item_id', $approvedIds)
                    ->whereNotIn('canvass_item_status', [CanvassWorkflow::ITEM_APPROVED, CanvassWorkflow::ITEM_REJECTED])
                    ->pluck('canvass_item_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();

                if ($rejectedIds !== []) {
                    if ($hasAllocTable) {
                        DB::table('canvass_item_allocations_table')->whereIn('canvass_item_id', $rejectedIds)->delete();
                    }
                    DB::table('canvass_items_table')
                        ->where('canvass_id', $canvassId)
                        ->whereIn('canvass_item_id', $rejectedIds)
                        ->update([
                            'canvass_item_status' => CanvassWorkflow::ITEM_REJECTED,
                            'canvass_item_selected_offer_id' => null,
                            'canvass_item_review_note' => $unselectedNote !== '' ? $unselectedNote : 'Not selected during School Administrator approval.',
                            'canvass_item_updated_at' => $now,
                        ]);
                }
            }

            $canvassUpdate = [
                'canvass_status' => $isPresident ? CanvassWorkflow::STATUS_FORWARDED_PRESIDENT : CanvassWorkflow::STATUS_REVIEWING,
                'canvass_reviewed_by' => $adminId,
                'canvass_updated_at' => $now,
            ];
            $this->attachOicReviewAudit($canvassUpdate);
            if (\App\Support\OicSession::isActive() && $sig !== '') {
                \App\Support\OicSession::saveSignature($sig);
            }
            if (Schema::hasColumn('canvass_table', 'canvass_admin_signature')) {
                $canvassUpdate['canvass_admin_signature'] = $sig;
            }
            if (empty($canvass->canvass_review_started_at)) {
                $canvassUpdate['canvass_review_started_by'] = $adminId;
                $canvassUpdate['canvass_review_started_at'] = $now;
            }
            DB::table('canvass_table')->where('canvass_id', $canvassId)->update($canvassUpdate);

            $fin = $this->finalizeCanvassIfComplete($canvassId, $canvass, $adminId, $now, null, $isPresident, $sig);
            $fin['rejected_item_ids'] = $rejectedIds;

            return $fin;
        });

        $rejectedCount = count($result['rejected_item_ids'] ?? []);
        $msg = $result['all_approved']
            ? ($isPresident
                ? count($approvedIds).' item(s) approved by President'
                    .($rejectedCount > 0 ? " ({$rejectedCount} rejected)" : '')
                    .' — '.$result['generated']['ris_number'].', ATP(s), and RFC(s) sent to Accounting.'
                : 'Directly approved '.count($approvedIds).' item(s)'
                    .($rejectedCount > 0 ? " ({$rejectedCount} rejected)" : '')
                    .' — '.$result['generated']['ris_number'].', '.count($result['generated']['atp_ids'] ?? []).' ATP(s), and RFC(s) sent to Accounting.')
            : count($approvedIds).' selected item(s) approved.';
        $nextFilter = ($isPresident ? CanvassWorkflow::presidentPendingReviewCount() : CanvassWorkflow::pendingReviewCount()) > 0
            ? 'pending'
            : 'all';
        $redirectUrl = $result['all_approved']
            ? ($isPresident
                ? route('president.canvass-review.index', ['filter' => $nextFilter])
                : route(AdminPortal::prefix().'.canvass-review.index', ['filter' => $nextFilter]))
            : null;
        if ($redirectUrl) {
            session()->flash('success', $msg);
        }

        return response()->json([
            'ok' => true,
            'approved_item_ids' => $approvedIds,
            'rejected_item_ids' => $result['rejected_item_ids'] ?? [],
            'finalized' => $result['finalized'],
            'all_approved' => $result['all_approved'],
            'canvass_status' => $result['canvass_status'],
            'ris_number' => $result['generated']['ris_number'] ?? null,
            'atp_count' => isset($result['generated']['atp_ids']) ? count($result['generated']['atp_ids']) : 0,
            'redirect_url' => $redirectUrl,
            'message' => $msg,
        ]);
    }

    public function bulkReturn(Request $request, int $canvassId)
    {
        abort_unless($this->canActOnCanvass($request), 403);
        $isPresident = $this->isPresidentPortal($request);

        $note = trim((string) $request->input('note', ''));
        if ($note === '') {
            return response()->json(['ok' => false, 'message' => 'Please enter a reason for returning for revision.'], 422);
        }

        $canvass = DB::table('canvass_table')->where('canvass_id', $canvassId)->first();
        abort_if(! $canvass, 404);

        if (! CanvassWorkflow::canReviewForPortal($canvass, $isPresident)) {
            return response()->json(['ok' => false, 'message' => 'This canvass is no longer open for review.'], 422);
        }

        $reviewImages = $this->storeReviewImages($request, $canvassId);
        if (isset($reviewImages['error'])) {
            return response()->json(['ok' => false, 'message' => $reviewImages['error']], 422);
        }
        $reviewImagesJson = $reviewImages !== [] ? json_encode($reviewImages) : null;

        $itemIds = array_values(array_filter(array_map('intval', (array) $request->input('item_ids', []))));
        $returnAll = (bool) $request->input('all', false) || $itemIds === [];

        $returnedIds = DB::transaction(function () use ($canvassId, $canvass, $itemIds, $returnAll, $note, $isPresident, $reviewImagesJson) {
            $now = now();
            $q = DB::table('canvass_items_table')->where('canvass_id', $canvassId);
            if (! $returnAll) {
                $q->whereIn('canvass_item_id', $itemIds);
            }
            $targetIds = $q->pluck('canvass_item_id')->map(fn ($id) => (int) $id)->all();

            if ($targetIds !== []) {
                if (Schema::hasTable('canvass_item_allocations_table')) {
                    DB::table('canvass_item_allocations_table')->whereIn('canvass_item_id', $targetIds)->delete();
                }
                $itemUpdate = [
                    'canvass_item_status' => CanvassWorkflow::ITEM_RETURNED,
                    'canvass_item_selected_offer_id' => null,
                    'canvass_item_review_note' => $note,
                    'canvass_item_updated_at' => $now,
                ];
                if (Schema::hasColumn('canvass_items_table', 'canvass_item_review_images')) {
                    $itemUpdate['canvass_item_review_images'] = $reviewImagesJson;
                }
                DB::table('canvass_items_table')
                    ->where('canvass_id', $canvassId)
                    ->whereIn('canvass_item_id', $targetIds)
                    ->update($itemUpdate);
            }

            $bulkRetUpdate = [
                'canvass_status' => CanvassWorkflow::STATUS_RETURNED,
                'canvass_reviewed_by' => (int) Auth::id(),
                'canvass_reviewed_at' => $now,
                'canvass_review_note' => $note,
                'canvass_updated_at' => $now,
            ];
            if (Schema::hasColumn('canvass_table', 'canvass_review_images')) {
                $bulkRetUpdate['canvass_review_images'] = $reviewImagesJson;
            }
            $this->attachOicReviewAudit($bulkRetUpdate);
            DB::table('canvass_table')
                ->where('canvass_id', $canvassId)
                ->update($bulkRetUpdate);

            $this->notifyPurchaserReturned($canvass, $canvassId, $note, $isPresident);

            return $targetIds;
        });

        return response()->json([
            'ok' => true,
            'returned_item_ids' => $returnedIds,
            'canvass_status' => CanvassWorkflow::STATUS_RETURNED,
            'message' => $returnAll
                ? 'Entire canvass returned to Purchaser for revision.'
                : count($returnedIds).' selected item(s) returned to Purchaser for revision.',
        ]);
    }

    public function bulkReject(Request $request, int $canvassId)
    {
        abort_unless($this->canActOnCanvass($request), 403);
        $isPresident = $this->isPresidentPortal($request);

        $note = trim((string) $request->input('note', ''));
        if ($note === '') {
            return response()->json(['ok' => false, 'message' => 'Please enter a reason for rejecting.'], 422);
        }

        $canvass = DB::table('canvass_table')->where('canvass_id', $canvassId)->first();
        abort_if(! $canvass, 404);

        if (! CanvassWorkflow::canReviewForPortal($canvass, $isPresident)) {
            return response()->json(['ok' => false, 'message' => 'This canvass is no longer open for review.'], 422);
        }

        $itemIds = array_values(array_filter(array_map('intval', (array) $request->input('item_ids', []))));
        $rejectAll = (bool) $request->input('all', false) || $itemIds === [];

        $reviewImages = $this->storeReviewImages($request, $canvassId);
        if (isset($reviewImages['error'])) {
            return response()->json(['ok' => false, 'message' => $reviewImages['error']], 422);
        }
        $reviewImagesJson = $reviewImages !== [] ? json_encode($reviewImages) : null;

        $out = DB::transaction(function () use ($canvassId, $canvass, $itemIds, $rejectAll, $note, $isPresident, $reviewImagesJson) {
            $now = now();
            $adminId = (int) Auth::id();

            $q = DB::table('canvass_items_table')->where('canvass_id', $canvassId);
            if (! $rejectAll) {
                $q->whereIn('canvass_item_id', $itemIds);
            }
            $targetIds = $q->pluck('canvass_item_id')->map(fn ($id) => (int) $id)->all();

            if ($targetIds !== []) {
                if (Schema::hasTable('canvass_item_allocations_table')) {
                    DB::table('canvass_item_allocations_table')->whereIn('canvass_item_id', $targetIds)->delete();
                }

                $itemUpdate = [
                    'canvass_item_status' => CanvassWorkflow::ITEM_REJECTED,
                    'canvass_item_selected_offer_id' => null,
                    'canvass_item_review_note' => $note,
                    'canvass_item_updated_at' => $now,
                ];
                if (Schema::hasColumn('canvass_items_table', 'canvass_item_review_images')) {
                    $itemUpdate['canvass_item_review_images'] = $reviewImagesJson;
                }
                DB::table('canvass_items_table')
                    ->where('canvass_id', $canvassId)
                    ->whereIn('canvass_item_id', $targetIds)
                    ->update($itemUpdate);
            }

            $rejUpdate = [
                'canvass_status' => $isPresident ? CanvassWorkflow::STATUS_FORWARDED_PRESIDENT : CanvassWorkflow::STATUS_REVIEWING,
                'canvass_reviewed_by' => $adminId,
                'canvass_review_note' => $note,
                'canvass_updated_at' => $now,
            ];
            if (Schema::hasColumn('canvass_table', 'canvass_review_images')) {
                $rejUpdate['canvass_review_images'] = $reviewImagesJson;
            }
            $this->attachOicReviewAudit($rejUpdate);
            DB::table('canvass_table')
                ->where('canvass_id', $canvassId)
                ->update($rejUpdate);

            $fin = $this->finalizeCanvassIfComplete($canvassId, $canvass, $adminId, $now, $note, $isPresident, $canvass->canvass_admin_signature ?? null);
            $fin['rejected_item_ids'] = $targetIds;

            return $fin;
        });

        $msg = count($out['rejected_item_ids']).' item(s) rejected.';
        if ($out['all_rejected']) {
            $msg = 'Canvass rejected. No RIS or ATP was generated.';
        } elseif ($out['all_approved']) {
            $msg = 'Selected item(s) rejected and approved items finalized — '.$out['generated']['ris_number'].', '.count($out['generated']['atp_ids'] ?? []).' ATP(s), and RFC(s) sent to Accounting.';
        }

        $nextFilter = ($isPresident ? CanvassWorkflow::presidentPendingReviewCount() : CanvassWorkflow::pendingReviewCount()) > 0
            ? 'pending'
            : 'all';
        $redirectUrl = ($out['all_approved'] || $out['all_rejected'])
            ? ($isPresident
                ? route('president.canvass-review.index', ['filter' => $nextFilter])
                : route(AdminPortal::prefix().'.canvass-review.index', ['filter' => $nextFilter]))
            : null;
        if ($redirectUrl) {
            session()->flash('success', $msg);
        }

        return response()->json([
            'ok' => true,
            'rejected_item_ids' => $out['rejected_item_ids'],
            'finalized' => $out['finalized'],
            'all_approved' => $out['all_approved'],
            'all_rejected' => $out['all_rejected'],
            'canvass_status' => $out['canvass_status'],
            'ris_number' => $out['generated']['ris_number'] ?? null,
            'atp_count' => isset($out['generated']['atp_ids']) ? count($out['generated']['atp_ids']) : 0,
            'redirect_url' => $redirectUrl,
            'message' => $msg,
        ]);
    }

    /**
     * Finalize the canvass once every item is either Approved or Rejected.
     *
     * @return array{finalized: bool, all_approved: bool, all_rejected: bool, canvass_status: string, generated: ?array}
     */
    private function finalizeCanvassIfComplete(int $canvassId, object $canvass, int $adminId, $now, ?string $note = null, bool $isPresident = false, ?string $sig = null): array
    {
        $pendingOrReturned = (int) DB::table('canvass_items_table')
            ->where('canvass_id', $canvassId)
            ->whereNotIn('canvass_item_status', [CanvassWorkflow::ITEM_APPROVED, CanvassWorkflow::ITEM_REJECTED])
            ->count();

        if ($pendingOrReturned > 0) {
            return [
                'finalized' => false,
                'all_approved' => false,
                'all_rejected' => false,
                'canvass_status' => $isPresident ? CanvassWorkflow::STATUS_FORWARDED_PRESIDENT : CanvassWorkflow::STATUS_REVIEWING,
                'generated' => null,
            ];
        }

        $approvedCount = (int) DB::table('canvass_items_table')
            ->where('canvass_id', $canvassId)
            ->where('canvass_item_status', CanvassWorkflow::ITEM_APPROVED)
            ->count();

        $number = CanvassWorkflow::displayNumber($canvass);

        if ($approvedCount > 0) {
            $finalCanvassStatus = $isPresident
                ? CanvassWorkflow::STATUS_APPROVED_PRESIDENT
                : CanvassWorkflow::STATUS_APPROVED_SCHOOL_ADMIN;

            DB::table('canvass_table')
                ->where('canvass_id', $canvassId)
                ->update([
                    'canvass_status' => $finalCanvassStatus,
                    'canvass_reviewed_at' => $now,
                    'canvass_updated_at' => $now,
                ]);

            $generated = CanvassWorkflow::createRisAndAtpsFromApprovedCanvass($canvassId, $adminId);
            $risId = (int) ($generated['ris_id'] ?? 0);
            $today = $now->toDateString();
            $oicId = \App\Support\OicSession::activeId();
            $signerName = \App\Support\OicSession::actorNameOrAuth($isPresident ? 'President' : 'School Administrator');

            $canvassAudit = ['canvass_updated_at' => $now];
            $this->attachOicReviewAudit($canvassAudit);
            if (count($canvassAudit) > 1) {
                DB::table('canvass_table')->where('canvass_id', $canvassId)->update($canvassAudit);
            }

            if ($risId > 0) {
                if ($isPresident) {
                    $risUpdate = [
                        'ris_status' => \App\Support\RisWorkflow::PRESIDENT_APPROVED,
                        'ris_approved_by_date' => $today,
                        'ris_updated_at' => $now,
                    ];
                    if ($oicId && Schema::hasColumn('requisition_issue_slip_table', 'ris_oic_delegation_id')) {
                        $risUpdate['ris_oic_delegation_id'] = $oicId;
                    }
                    if (Schema::hasColumn('requisition_issue_slip_table', 'ris_approved_by')) {
                        $risUpdate['ris_approved_by'] = $adminId;
                    }
                    if ($sig && Schema::hasColumn('requisition_issue_slip_table', 'ris_approved_by_signature')) {
                        $risUpdate['ris_approved_by_signature'] = $sig;
                    }
                    if (Schema::hasColumn('requisition_issue_slip_table', 'ris_approved_by_name')) {
                        $risUpdate['ris_approved_by_name'] = $signerName;
                    }
                    if ($sig && Schema::hasColumn('requisition_issue_slip_table', 'ris_issued_by_signature')) {
                        $risUpdate['ris_issued_by_signature'] = $sig;
                        $risUpdate['ris_issued_by_date'] = $today;
                    }
                    if (Schema::hasColumn('requisition_issue_slip_table', 'ris_issued_by_name')) {
                        $risUpdate['ris_issued_by_name'] = $signerName;
                    }
                    if (Schema::hasColumn('requisition_issue_slip_table', 'ris_president_decision_at')) {
                        $risUpdate['ris_president_decision_at'] = $now;
                    }
                    DB::table('requisition_issue_slip_table')
                        ->where('ris_id', $risId)
                        ->update($risUpdate);

                    $approvedAtpIds = CanvassWorkflow::approveLinkedAtpsForRis($risId, $sig, $signerName, $adminId, 'President');
                    $generated['rfc_ids'] = CanvassWorkflow::createAndApproveRfcsForCanvass($canvassId, $risId, $approvedAtpIds, $sig, $signerName, $adminId);

                    DB::table('canvass_table')
                        ->where('canvass_id', $canvassId)
                        ->update([
                            'canvass_status' => CanvassWorkflow::STATUS_APPROVED_PRESIDENT,
                            'canvass_updated_at' => $now,
                        ]);

                    $presRemarks = "Approved by President ({$signerName}) during Canvass Review.";
                    $this->writeCanvassApprovalLog('RIS', $risId, 'President', $adminId, 'Approved', $presRemarks, $now, $signerName, $oicId);
                    $this->writeCanvassApprovalLog('Canvass', $canvassId, 'President', $adminId, 'Approved', $presRemarks, $now, $signerName, $oicId);

                    WorkflowNotifier::toRole(
                        WorkflowNotifier::ROLE_SCHOOL_ADMIN,
                        'President approved forwarded canvass',
                        "{$number} was approved by {$signerName}. RIS {$generated['ris_number']}, linked ATP(s), and approved RFC(s) were sent directly to Accounting.",
                        'canvass_approved',
                        'Canvass',
                        $canvassId,
                        '/school-admin/canvass-review?filter=approved'
                    );
                } else {
                    $directReason = $oicId
                        ? "Directly approved within budget limit during Canvass Review by {$signerName}."
                        : 'Directly approved within budget limit during Canvass Review.';
                    $risUpdate = [
                        'ris_status' => \App\Support\RisWorkflow::DIRECTLY_APPROVED,
                        'ris_approved_by_date' => $today,
                        'ris_issued_by_date' => $today,
                        'ris_updated_at' => $now,
                    ];
                    if ($oicId && Schema::hasColumn('requisition_issue_slip_table', 'ris_oic_delegation_id')) {
                        $risUpdate['ris_oic_delegation_id'] = $oicId;
                    }
                    if (Schema::hasColumn('requisition_issue_slip_table', 'ris_approved_by')) {
                        $risUpdate['ris_approved_by'] = $adminId;
                    }
                    if ($sig && Schema::hasColumn('requisition_issue_slip_table', 'ris_approved_by_signature')) {
                        $risUpdate['ris_approved_by_signature'] = $sig;
                    }
                    if (Schema::hasColumn('requisition_issue_slip_table', 'ris_approved_by_name')) {
                        $risUpdate['ris_approved_by_name'] = $signerName;
                    }
                    if ($sig && Schema::hasColumn('requisition_issue_slip_table', 'ris_issued_by_signature')) {
                        $risUpdate['ris_issued_by_signature'] = $sig;
                    }
                    if (Schema::hasColumn('requisition_issue_slip_table', 'ris_issued_by_name')) {
                        $risUpdate['ris_issued_by_name'] = $signerName;
                    }
                    if (Schema::hasColumn('requisition_issue_slip_table', 'ris_direct_approval_reason')) {
                        $risUpdate['ris_direct_approval_reason'] = $directReason;
                    }
                    if (Schema::hasColumn('requisition_issue_slip_table', 'ris_direct_approval_at')) {
                        $risUpdate['ris_direct_approval_at'] = $now;
                    }
                    if (Schema::hasColumn('requisition_issue_slip_table', 'ris_direct_approval_by')) {
                        $risUpdate['ris_direct_approval_by'] = $adminId;
                    }
                    DB::table('requisition_issue_slip_table')
                        ->where('ris_id', $risId)
                        ->update($risUpdate);

                    $approvedAtpIds = CanvassWorkflow::approveLinkedAtpsForRis($risId, $sig, $signerName, $adminId);
                    $generated['rfc_ids'] = CanvassWorkflow::createAndApproveRfcsForCanvass($canvassId, $risId, $approvedAtpIds, $sig, $signerName, $adminId);

                    DB::table('canvass_table')
                        ->where('canvass_id', $canvassId)
                        ->update([
                            'canvass_status' => CanvassWorkflow::STATUS_APPROVED_SCHOOL_ADMIN,
                            'canvass_updated_at' => $now,
                        ]);

                    try {
                        $logRow = [
                            'approval_log_reference_type' => 'RIS',
                            'approval_log_reference_id' => $risId,
                            'approval_log_level' => 'Admin',
                            'approval_log_approved_by' => $adminId,
                            'approval_log_approval_status' => 'Directly Approved',
                            'approval_log_approval_remarks' => $directReason,
                            'approval_log_approved_at' => $now,
                        ];
                        if ($oicId && Schema::hasColumn('approval_logs_table', 'approval_log_oic_delegation_id')) {
                            $logRow['approval_log_oic_delegation_id'] = $oicId;
                        }
                        if (Schema::hasColumn('approval_logs_table', 'approval_log_actor_name')) {
                            $logRow['approval_log_actor_name'] = $signerName;
                        }
                        DB::table('approval_logs_table')->insert($logRow);
                    } catch (\Throwable $e) {
                        // ignore logging failures
                    }

                    $this->writeCanvassApprovalLog('Canvass', $canvassId, 'School Administrator', $adminId, 'Directly Approved', $directReason, $now, $signerName, $oicId);

                    WorkflowNotifier::toRole(
                        WorkflowNotifier::ROLE_PRESIDENT,
                        AdminPortal::label().' direct approval recorded',
                        "{$generated['ris_number']} ({$number}) was directly approved by {$signerName} within the budget limit.",
                        'ris_direct_approved',
                        'RIS',
                        $risId,
                        '/president/direct-approvals'
                    );
                }
            }

            $atpCount = count($generated['atp_ids'] ?? []);
            $rfcCount = count($generated['rfc_ids'] ?? []);
            $msg = $isPresident
                ? "{$number} was approved by the President. RIS {$generated['ris_number']}, {$atpCount} ATP(s), and {$rfcCount} approved RFC(s) were sent directly to Accounting."
                : "{$number} was directly approved by the School Administrator. RIS {$generated['ris_number']}, {$atpCount} ATP(s), and {$rfcCount} approved RFC(s) were sent directly to Accounting.";
            $purchaserLink = $rfcCount > 0 ? '/purchaser/request-check' : ($atpCount > 0 ? '/purchaser/authority-to-purchase' : ('/purchaser/ris?view_ris='.$risId));

            if (! empty($canvass->canvass_owner_user_id)) {
                WorkflowNotifier::toUser(
                    (int) $canvass->canvass_owner_user_id,
                    WorkflowNotifier::ROLE_PURCHASER,
                    $isPresident ? 'Canvass approved by President — Sent to Accounting' : 'Canvass directly approved — Sent to Accounting',
                    $msg,
                    'canvass_approved',
                    'Canvass',
                    $canvassId,
                    $purchaserLink
                );
            } else {
                WorkflowNotifier::toRole(
                    WorkflowNotifier::ROLE_PURCHASER,
                    $isPresident ? 'Canvass approved by President — ATP ready' : 'Canvass directly approved — ATP ready',
                    $msg,
                    'canvass_approved',
                    'Canvass',
                    $canvassId,
                    $purchaserLink
                );
            }

            return [
                'finalized' => true,
                'all_approved' => true,
                'all_rejected' => false,
                'canvass_status' => $finalCanvassStatus,
                'generated' => $generated,
            ];
        }

        // All items rejected
        DB::table('canvass_table')
            ->where('canvass_id', $canvassId)
            ->update([
                'canvass_status' => CanvassWorkflow::STATUS_REJECTED,
                'canvass_reviewed_by' => $adminId,
                'canvass_reviewed_at' => $now,
                'canvass_review_note' => $note ?: ($canvass->canvass_review_note ?? null),
                'canvass_updated_at' => $now,
            ]);

        $reasonSuffix = $note ? ": {$note}" : '.';
        $actorLabel = $isPresident ? 'President' : 'School Administrator';
        if (! empty($canvass->canvass_owner_user_id)) {
            WorkflowNotifier::toUser(
                (int) $canvass->canvass_owner_user_id,
                WorkflowNotifier::ROLE_PURCHASER,
                'Canvass rejected',
                "{$number} was rejected by the {$actorLabel}{$reasonSuffix}",
                'canvass_rejected',
                'Canvass',
                $canvassId,
                '/purchaser/canvass/'.$canvassId
            );
        }

        return [
            'finalized' => true,
            'all_approved' => false,
            'all_rejected' => true,
            'canvass_status' => CanvassWorkflow::STATUS_REJECTED,
            'generated' => null,
        ];
    }

    /**
     * Sum already-approved items on this canvass (excluding items being updated in this batch)
     * plus the new batch total so sequential approvals cannot bypass the direct-approval budget.
     *
     * @param  array<string, mixed>  $loaded
     * @param  list<int>  $replacingItemIds
     */
    private function computeCumulativeApprovedTotal(array $loaded, array $replacingItemIds, float $newBatchTotal): float
    {
        $skip = array_flip(array_map('intval', $replacingItemIds));
        $total = $newBatchTotal;

        foreach ($loaded['items'] ?? [] as $it) {
            $id = (int) ($it->canvass_item_id ?? 0);
            if (isset($skip[$id])) {
                continue;
            }
            if ((string) ($it->canvass_item_status ?? '') !== CanvassWorkflow::ITEM_APPROVED) {
                continue;
            }
            foreach ($it->selected_offers ?? [] as $sel) {
                $amt = isset($sel->approved_amount)
                    ? (float) $sel->approved_amount
                    : ((float) ($sel->approved_offer_units ?? $sel->computed_offer_units ?? 0) * (float) ($sel->offer_unit_price ?? 0));
                $total += $amt;
            }
        }

        return round($total, 2);
    }

    private function attachOicReviewAudit(array &$update): void
    {
        $oic = \App\Support\OicSession::active();
        if (! $oic) {
            return;
        }

        if (Schema::hasColumn('canvass_table', 'canvass_reviewed_by_oic_id')) {
            $update['canvass_reviewed_by_oic_id'] = (int) $oic->oic_id;
        }
        if (Schema::hasColumn('canvass_table', 'canvass_reviewed_by_name')) {
            $update['canvass_reviewed_by_name'] = \App\Support\OicSession::signerDisplayName($oic);
        }
    }

    private function notifyPurchaserReturned(object $canvass, int $canvassId, string $note, bool $isPresident = false): void
    {
        $number = CanvassWorkflow::displayNumber($canvass);
        $actorLabel = \App\Support\OicSession::isActive()
            ? \App\Support\OicSession::signerDisplayName()
            : ($isPresident ? 'the President' : 'the School Administrator');
        if (! empty($canvass->canvass_owner_user_id)) {
            WorkflowNotifier::toUser(
                (int) $canvass->canvass_owner_user_id,
                WorkflowNotifier::ROLE_PURCHASER,
                'Canvass returned for revision',
                "{$number} was returned by {$actorLabel}: {$note}",
                'canvass_returned',
                'Canvass',
                $canvassId,
                '/purchaser/canvass/'.$canvassId.'/edit'
            );
        }
    }

    /**
     * Validate and store up to 3 optional review/rejection images on the public disk.
     *
     * @return list<array{path: string, name: string}>|array{error: string}
     */
    private function storeReviewImages(Request $request, int $canvassId): array
    {
        $files = $request->file('images', []);
        if (! is_array($files)) {
            $files = $files ? [$files] : [];
        }
        $files = array_values(array_filter($files));
        if ($files === []) {
            return [];
        }

        if (count($files) > 3) {
            return ['error' => 'You can upload up to 3 images only.'];
        }

        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        $maxBytes = 5 * 1024 * 1024;
        $stored = [];

        foreach ($files as $file) {
            if (! $file->isValid()) {
                return ['error' => 'One of the uploaded images is invalid. Please try again.'];
            }
            $mime = strtolower((string) $file->getMimeType());
            if (! in_array($mime, $allowedMimes, true)) {
                return ['error' => 'Only JPG, PNG, WEBP, or GIF images are allowed.'];
            }
            if ((int) $file->getSize() > $maxBytes) {
                return ['error' => 'Each image must be 5 MB or smaller.'];
            }
        }

        foreach ($files as $file) {
            $path = $file->store('canvass-review-images/'.$canvassId, 'public');
            if ($path) {
                $stored[] = [
                    'path' => $path,
                    'name' => $file->getClientOriginalName() ?: basename($path),
                ];
            }
        }

        return $stored;
    }

    /**
     * Check whether any selected offer for an item with multiple competing quotations is not the lowest-priced offer.
     *
     * @param  list<array<string, mixed>>  $cleanAllocs
     */
    private function requiresNonLowestJustification(object $item, array $cleanAllocs): bool
    {
        $offers = $item->comparison_offers ?? collect();
        if ($offers->count() <= 1 || $cleanAllocs === []) {
            return false;
        }
        $offersById = $offers->keyBy('canvass_offer_id');
        foreach ($cleanAllocs as $alloc) {
            $offer = $offersById->get((int) ($alloc['canvass_offer_id'] ?? 0));
            if ($offer && ! ($offer->is_lowest ?? false)) {
                return true;
            }
        }

        return false;
    }

    private function writeCanvassApprovalLog(
        string $refType,
        int $refId,
        string $level,
        int $actorId,
        string $status,
        string $remarks,
        mixed $at,
        ?string $actorName = null,
        ?int $oicId = null
    ): void {
        if (! Schema::hasTable('approval_logs_table') || $refId <= 0 || $actorId <= 0) {
            return;
        }
        try {
            $row = [
                'approval_log_reference_type' => $refType,
                'approval_log_reference_id' => $refId,
                'approval_log_level' => $level,
                'approval_log_approved_by' => $actorId,
                'approval_log_approval_status' => $status,
                'approval_log_approval_remarks' => $remarks,
                'approval_log_approved_at' => $at,
            ];
            if ($oicId && Schema::hasColumn('approval_logs_table', 'approval_log_oic_delegation_id')) {
                $row['approval_log_oic_delegation_id'] = $oicId;
            }
            if ($actorName !== null && trim($actorName) !== '' && Schema::hasColumn('approval_logs_table', 'approval_log_actor_name')) {
                $row['approval_log_actor_name'] = trim($actorName);
            }
            DB::table('approval_logs_table')->insert($row);
        } catch (\Throwable $e) {
            // ignore logging failures
        }
    }

    public function print(int $canvassId)
    {
        $loaded = CanvassWorkflow::loadFull($canvassId);
        abort_if(! $loaded, 404);

        return view('admin.canvass-review.print', [
            'canvass' => $loaded['canvass'],
            'items' => $loaded['items'],
            'attachments' => $loaded['attachments'],
        ]);
    }
}
