<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Support\ProcurementPaymentPath;
use App\Support\ProcurementPrTracker;
use App\Support\WorkflowNotifier;
use App\Support\ReceivingAttentionSummary;
use App\Support\ReceivingDashboard;
use App\Support\ReviewerAssignment;
use App\Support\RisWorkflow;
use App\Support\UserSignatureLibrary;
use App\Support\DocumentRevisionNotes;
use App\Support\DocumentUrgency;
use App\Support\RisRevisionImages;
use App\Support\BackOrders;
use App\Support\ReplacementDeliveries;
use App\Exceptions\RevisionImageUploadException;
use Illuminate\Http\RedirectResponse;

class ReceivingController extends Controller
{
    private ?string $queryError = null;

    public function dashboard(): View
    {
        return view('receiving-officer.dashboard', [
            'user' => Auth::user(),
            'dashboard' => ReceivingDashboard::build(),
        ]);
    }

    public function dashboardPreviewRr(int $id)
    {
        abort_unless(Schema::hasTable('receiving_reports_table'), 404);
        $rr = DB::table('receiving_reports_table')->where('receiving_report_id', $id)->first();
        abort_if(! $rr, 404);

        $rows = Schema::hasTable('receiving_report_items_table')
            ? DB::table('receiving_report_items_table')->where('receiving_report_id', $id)->orderBy('receiving_report_item_id')->get()
            : collect();

        return view('receiving-officer.receiving-reports.print', [
            'rr' => $rr,
            'rows' => $rows,
            'officerName' => $rr->receiving_report_second_count_by ?? 'Receiving Officer',
            'paymentPath' => $this->resolveRrPaymentPath($rr),
        ]);
    }

    public function dashboardPreviewRfc(int $id)
    {
        abort_unless(Schema::hasTable('request_check_table'), 404);

        $linked = false;
        if (Schema::hasTable('receiving_reports_table') && Schema::hasColumn('receiving_reports_table', 'receiving_report_request_check_id')) {
            $linked = DB::table('receiving_reports_table')->where('receiving_report_request_check_id', $id)->exists();
        }
        if (! $linked && Schema::hasTable('back_orders_table') && Schema::hasColumn('back_orders_table', 'back_order_request_check_id')) {
            $linked = DB::table('back_orders_table')->where('back_order_request_check_id', $id)->exists();
        }
        abort_unless($linked, 404);

        $rfc = DB::table('request_check_table')->where('request_check_id', $id)->first();
        abort_if(! $rfc, 404);

        return view('receiving-officer.dashboard-preview', [
            'kind' => 'rfc',
            'title' => $rfc->request_check_form_number ?: 'Request for check',
            'rfc' => $rfc,
        ]);
    }

    public function notifications(): View
    {
        $items = collect();
        try {
            $items = WorkflowNotifier::scopeVisibleTo(DB::table('notifications_table'), Auth::id(), 'Receiving Officer')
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

        return view('receiving-officer.notifications.index', compact('items'));
    }

    public function quickAccessContent(string $section)
    {
        $views = [
            'pending' => 'receiving-officer.quick-access._pending',
            'delivered' => 'receiving-officer.quick-access._delivered',
            'suppliers' => 'receiving-officer.quick-access._suppliers',
            'history' => 'receiving-officer.quick-access._history',
            'logs' => 'receiving-officer.quick-access._logs',
        ];

        abort_unless(isset($views[$section]), 404);

        $data = match ($section) {
            'pending' => ['rows' => $this->pendingRows()->take(40)],
            'delivered' => ['rows' => $this->acceptedRows()->take(40)],
            'suppliers' => ['rows' => $this->supplierRows()->sortByDesc('delivery_count')->take(40)->values()],
            'history' => ['rows' => $this->acceptedRows()->merge($this->returnedRows())->sortByDesc(fn ($row) => $row->received_at ?? $row->authority_purchase_id)->take(40)->values()],
            'logs' => ['rows' => $this->logRows(40)],
            default => ['rows' => collect()],
        };

        return view($views[$section], $this->withQueryError($data));
    }

    private const RR_STATUS_DROPDOWN = [
        'second_count' => ['Pending', 'Submitted', 'Resubmitted', 'Under Review'],
        'partial' => ['Incomplete'],
        'completed' => ['Completed'],
    ];

    public function reports(Request $request)
    {
        $hasExplicitStatus = $request->query->has('status') && trim((string) $request->query('status', '')) !== '';
        $filter = $hasExplicitStatus ? (string) $request->query('status') : 'queue';
        $focusKey = (string) $request->query('focus', '');
        $focusOption = ReceivingAttentionSummary::focusOptions()[$focusKey] ?? null;
        if ($focusOption) {
            $filter = $focusOption['status'];
        } else {
            $focusKey = '';
        }
        $rrStatusFilter = (string) $request->query('rr_status', '');
        if (! isset(self::RR_STATUS_DROPDOWN[$rrStatusFilter])) {
            $rrStatusFilter = '';
        }
        $paymentFilter = ProcurementPaymentPath::normalize(is_string($request->query('payment')) ? $request->query('payment') : null);
        $paymentOptions = ProcurementPaymentPath::labels(true);
        $empty = $this->emptyRrPager($request);

        if (!Schema::hasTable('receiving_reports_table')) {
            return view('receiving-officer.receiving-reports.index', [
                'rrStatusFilter' => $rrStatusFilter,
                'paymentFilter' => $paymentFilter,
                'paymentOptions' => $paymentOptions,
                'reports' => $empty,
                'items' => collect(),
                'filter' => 'all',
                'counts' => ['all' => 0, 'queue' => 0, 'completed' => 0, 'returned' => 0],
                'dateFilter' => trim((string) $request->query('date', '')),
                'savedSignatures' => UserSignatureLibrary::forUser((int) Auth::id()),
                'attentionFocus' => null,
            ]);
        }

        $counts = [
            'all' => $this->countReceivingReports('all'),
            'queue' => $this->countReceivingReports('queue'),
            'completed' => $this->countReceivingReports('completed'),
            'returned' => $this->countReceivingReports('returned'),
        ];

        $recordRrId = max(0, (int) $request->query('rr', 0));
        if (! $hasExplicitStatus && ! $focusOption && $recordRrId === 0) {
            $filter = $counts['queue'] > 0 ? 'queue' : 'all';
        }
        $query = $this->receivingReviewQuery();
        $this->applyRrActiveScope($query);
        if ($recordRrId > 0) {
            $query->where('receiving_reports_table.receiving_report_id', $recordRrId);
            $focusKey = '';
            $focusOption = null;
        } elseif ($focusKey !== '') {
            ReceivingAttentionSummary::applyFocus($query, $focusKey);
        } else {
            $this->applyRrStatusFilter($query, $filter);
            $this->applyRrDateFilter($query, $request);
            if ($filter === 'all' && isset(self::RR_STATUS_DROPDOWN[$rrStatusFilter])) {
                $query->whereIn('receiving_reports_table.receiving_report_status', self::RR_STATUS_DROPDOWN[$rrStatusFilter]);
            }
            $this->applyRrPaymentFilter($query, $paymentFilter);
        }
        if ($recordRrId === 0) {
            $this->applyRrSearch($query, $request);
        }

        $sortColumn = 'receiving_reports_table.receiving_report_id';
        foreach (['receiving_report_submitted_at', 'receiving_report_created_at', 'receiving_report_date'] as $column) {
            if (Schema::hasColumn('receiving_reports_table', $column)) {
                $sortColumn = 'receiving_reports_table.'.$column;
                break;
            }
        }

        DocumentUrgency::select($query, 'RR');
        if ($filter === 'queue') {
            DocumentUrgency::orderUrgentFirst($query, 'RR');
            // Urgent first, then newest waiting (LIFO / stack).
            try {
                $reports = $query
                    ->orderByDesc($sortColumn)
                    ->orderByDesc('receiving_reports_table.receiving_report_id')
                    ->paginate(8)
                    ->withQueryString();
            } catch (\Throwable $e) {
                $reports = $empty;
            }
        } elseif ($filter === 'all') {
            $query->orderByRaw(
                "CASE WHEN receiving_reports_table.receiving_report_status IN ('Pending','Submitted','Resubmitted','Under Review') THEN 0 "
                ."WHEN receiving_reports_table.receiving_report_status = 'Incomplete' THEN 1 "
                ."ELSE 2 END ASC"
            );
            DocumentUrgency::orderUrgentFirst($query, 'RR');
            try {
                $reports = $query
                    ->orderByDesc($sortColumn)
                    ->orderByDesc('receiving_reports_table.receiving_report_id')
                    ->paginate(8)
                    ->withQueryString();
            } catch (\Throwable $e) {
                $reports = $empty;
            }
        } else {
            try {
                $reports = $query
                    ->orderByDesc($sortColumn)
                    ->orderByDesc('receiving_reports_table.receiving_report_id')
                    ->paginate(8)
                    ->withQueryString();
            } catch (\Throwable $e) {
                $reports = $empty;
            }
        }

        if ($filter === 'queue' && $focusKey === '' && $recordRrId === 0) {
            $reports->setCollection($this->withQueuePrSiblings($reports->getCollection()));
        }

        $ids = $reports->getCollection()->pluck('receiving_report_id');
        $items = collect();
        if ($ids->isNotEmpty() && Schema::hasTable('receiving_report_items_table')) {
            $itemsQuery = DB::table('receiving_report_items_table')->whereIn('receiving_report_id', $ids);
            if (Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_id')) {
                $itemsQuery->orderBy('receiving_report_item_id');
            }
            $items = $itemsQuery->get()->groupBy('receiving_report_id');
        }

        $rrLiqStatus = [];
        if (
            $ids->isNotEmpty()
            && Schema::hasTable('liquidation_reports_table')
            && Schema::hasColumn('liquidation_reports_table', 'liquidation_report_receiving_report_id')
        ) {
            $liqRows = DB::table('liquidation_reports_table')
                ->whereIn('liquidation_report_receiving_report_id', $ids)
                ->when(
                    Schema::hasColumn('liquidation_reports_table', 'liquidation_report_is_archived'),
                    fn ($q) => $q->where(fn ($inner) => $inner->whereNull('liquidation_report_is_archived')->orWhere('liquidation_report_is_archived', 0))
                )
                ->orderBy('liquidation_report_id')
                ->get(['liquidation_report_receiving_report_id', 'liquidation_report_status']);
            foreach ($liqRows as $lr) {
                $rrLiqStatus[(int) $lr->liquidation_report_receiving_report_id] = (string) ($lr->liquidation_report_status ?? '');
            }
        }
        foreach ($reports->getCollection() as $rep) {
            $rid = (int) $rep->receiving_report_id;
            $rep->has_liq = array_key_exists($rid, $rrLiqStatus);
            $rep->liq_status = $rrLiqStatus[$rid] ?? null;
        }

        $dateFilter = $focusKey !== '' ? '' : trim((string) $request->query('date', ''));
        $savedSignatures = UserSignatureLibrary::forUser((int) Auth::id());
        $attentionFocus = $focusOption ? [
            'key' => $focusKey,
            'label' => $focusOption['label'],
            'description' => $focusOption['description'],
            'clear_url' => route('receiving.rr.index', ['status' => $filter]),
            'scope' => $focusOption['scope'],
        ] : null;
        if ($recordRrId > 0) {
            $attentionFocus = \App\Support\RecordFocus::receivingReport($recordRrId, route('receiving.rr.index'));
        }

        $prSummaries = ProcurementPrTracker::summariesForRequestNos(
            $reports->getCollection()
                ->pluck('receiving_report_request_no')
                ->filter()
                ->all()
        );

        return view('receiving-officer.receiving-reports.index', compact(
            'reports',
            'items',
            'prSummaries',
            'filter',
            'counts',
            'dateFilter',
            'rrStatusFilter',
            'paymentFilter',
            'paymentOptions',
            'savedSignatures',
            'attentionFocus'
        ));
    }

    private function emptyRrPager(Request $request): LengthAwarePaginator
    {
        return new LengthAwarePaginator([], 0, 10, max(1, (int) $request->query('page', 1)), [
            'path' => $request->url(),
            'query' => $request->query(),
        ]);
    }

    private function receivingReviewQuery()
    {
        $query = DB::table('receiving_reports_table');

        if (
            Schema::hasColumn('receiving_reports_table', 'receiving_report_request_check_id')
            && Schema::hasTable('request_check_table')
        ) {
            $query->leftJoin(
                'request_check_table',
                'receiving_reports_table.receiving_report_request_check_id',
                '=',
                'request_check_table.request_check_id'
            );

            $select = ['receiving_reports_table.*'];
            foreach ([
                'request_check_form_number',
                'request_check_payee',
                'request_check_request_no',
                'request_check_funding_type',
            ] as $column) {
                if (Schema::hasColumn('request_check_table', $column)) {
                    $select[] = 'request_check_table.'.$column;
                }
            }
            if (
                Schema::hasTable('authority_to_purchase_table')
                && Schema::hasColumn('authority_to_purchase_table', 'authority_purchase_payment_path')
            ) {
                $query->leftJoin('authority_to_purchase_table', function ($join) {
                    if (Schema::hasColumn('receiving_reports_table', 'receiving_report_atp_id')) {
                        $join->on(
                            'authority_to_purchase_table.authority_purchase_id',
                            '=',
                            DB::raw('COALESCE(receiving_reports_table.receiving_report_atp_id, request_check_table.request_check_authority_purchase_id)')
                        );
                    } else {
                        $join->on(
                            'authority_to_purchase_table.authority_purchase_id',
                            '=',
                            'request_check_table.request_check_authority_purchase_id'
                        );
                    }
                });
                $select[] = 'authority_to_purchase_table.authority_purchase_payment_path';
            }
            if (
                Schema::hasColumn('receiving_reports_table', 'receiving_report_petty_cash_id')
                && Schema::hasTable('petty_cash_requests_table')
            ) {
                $query->leftJoin(
                    'petty_cash_requests_table',
                    'receiving_reports_table.receiving_report_petty_cash_id',
                    '=',
                    'petty_cash_requests_table.petty_cash_id'
                );
                $select[] = 'petty_cash_requests_table.petty_cash_form_number';
                $select[] = 'petty_cash_requests_table.petty_cash_type';
                if (Schema::hasColumn('petty_cash_requests_table', 'petty_cash_status')) {
                    $select[] = 'petty_cash_requests_table.petty_cash_status';
                }
            }
            $query->select($select);
        }

        ReceivingAttentionSummary::scopeReviewer($query);

        return $query;
    }

    private function applyRrPaymentFilter($query, ?string $paymentFilter): void
    {
        if ($paymentFilter === null || ! Schema::hasTable('request_check_table')) {
            return;
        }

        $values = ProcurementPaymentPath::storedValuesForFilter($paymentFilter);
        $hasAtp = Schema::hasTable('authority_to_purchase_table')
            && Schema::hasColumn('authority_to_purchase_table', 'authority_purchase_payment_path');
        $hasPettyCash = Schema::hasColumn('receiving_reports_table', 'receiving_report_petty_cash_id');

        $query->where(function ($q) use ($values, $hasAtp, $hasPettyCash, $paymentFilter) {
            if ($hasAtp) {
                $q->whereIn('authority_to_purchase_table.authority_purchase_payment_path', $values)
                    ->orWhere(function ($fallback) use ($values) {
                        $fallback->whereNull('authority_to_purchase_table.authority_purchase_payment_path')
                            ->whereIn('request_check_table.request_check_funding_type', $values);
                    });
            } else {
                $q->whereIn('request_check_table.request_check_funding_type', $values);
            }
            if ($hasPettyCash && $paymentFilter === ProcurementPaymentPath::CASH_ADVANCE) {
                $q->orWhereNotNull('receiving_reports_table.receiving_report_petty_cash_id');
            }
        });
    }

    private function applyRrActiveScope($query): void
    {
        ReceivingAttentionSummary::scopeActive($query);
    }

    /**
     * Keep a purchase-request collapse on For Second Count while any report in it
     * still needs a second count. Finished siblings stay inside that collapse.
     */
    private function withQueuePrSiblings($rows)
    {
        $requestNos = $rows->map(function ($row) {
            return trim((string) ($row->receiving_report_request_no ?? $row->request_check_request_no ?? ''));
        })->filter(fn ($no) => $no !== '')->unique()->values();

        if ($requestNos->isEmpty()) {
            return $rows;
        }

        $existingIds = $rows->pluck('receiving_report_id')->map(fn ($id) => (int) $id)->all();
        $query = $this->receivingReviewQuery();
        $this->applyRrActiveScope($query);
        $query->where(function ($inner) use ($requestNos) {
            $nos = $requestNos->all();
            $matched = false;
            if (Schema::hasColumn('receiving_reports_table', 'receiving_report_request_no')) {
                $inner->whereIn('receiving_reports_table.receiving_report_request_no', $nos);
                $matched = true;
            }
            if (
                Schema::hasTable('request_check_table')
                && Schema::hasColumn('request_check_table', 'request_check_request_no')
            ) {
                if ($matched) {
                    $inner->orWhereIn('request_check_table.request_check_request_no', $nos);
                } else {
                    $inner->whereIn('request_check_table.request_check_request_no', $nos);
                }
            }
        });
        if ($existingIds !== []) {
            $query->whereNotIn('receiving_reports_table.receiving_report_id', $existingIds);
        }

        try {
            DocumentUrgency::select($query, 'RR');
            $siblings = $query->get();
        } catch (\Throwable $e) {
            return $rows;
        }

        if ($siblings->isEmpty()) {
            return $rows;
        }

        return $rows->concat($siblings)->values();
    }

    private function applyRrStatusFilter($query, string $filter): void
    {
        if ($filter === 'all') {
            $query->whereIn(
                'receiving_reports_table.receiving_report_status',
                array_merge(ReceivingAttentionSummary::QUEUE_STATUSES, ['Completed', 'Incomplete'])
            );
            return;
        }

        if ($filter === 'completed') {
            $query->whereIn('receiving_reports_table.receiving_report_status', ['Completed', 'Incomplete']);
            return;
        }

        if ($filter === 'returned') {
            ReceivingAttentionSummary::scopeReturned($query);
            return;
        }

        ReceivingAttentionSummary::scopeQueue($query);
    }

    private function applyRrSearch($query, Request $request): void
    {
        $search = trim((string) $request->query('search', ''));
        if ($search === '') {
            return;
        }

        $like = '%'.$search.'%';
        $query->where(function ($q) use ($like) {
            if (Schema::hasColumn('receiving_reports_table', 'receiving_report_form_number')) {
                $q->orWhere('receiving_reports_table.receiving_report_form_number', 'like', $like);
            }
            if (Schema::hasColumn('receiving_reports_table', 'receiving_report_request_no')) {
                $q->orWhere('receiving_reports_table.receiving_report_request_no', 'like', $like);
            }
            if (Schema::hasColumn('receiving_reports_table', 'receiving_report_received_from')) {
                $q->orWhere('receiving_reports_table.receiving_report_received_from', 'like', $like);
            }
            if (
                Schema::hasColumn('receiving_reports_table', 'receiving_report_request_check_id')
                && Schema::hasTable('request_check_table')
                && Schema::hasColumn('request_check_table', 'request_check_form_number')
            ) {
                $q->orWhere('request_check_table.request_check_form_number', 'like', $like);
            }
            if (
                Schema::hasColumn('receiving_reports_table', 'receiving_report_request_check_id')
                && Schema::hasTable('request_check_table')
                && Schema::hasColumn('request_check_table', 'request_check_request_no')
            ) {
                $q->orWhere('request_check_table.request_check_request_no', 'like', $like);
            }
        });
    }

    private function applyRrDateFilter($query, Request $request): void
    {
        $date = trim((string) $request->query('date', ''));
        if ($date === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return;
        }

        $dateColumns = array_values(array_filter([
            Schema::hasColumn('receiving_reports_table', 'receiving_report_submitted_at') ? 'receiving_reports_table.receiving_report_submitted_at' : null,
            Schema::hasColumn('receiving_reports_table', 'receiving_report_created_at') ? 'receiving_reports_table.receiving_report_created_at' : null,
            Schema::hasColumn('receiving_reports_table', 'receiving_report_date') ? 'receiving_reports_table.receiving_report_date' : null,
            Schema::hasColumn('receiving_reports_table', 'receiving_report_second_count_at') ? 'receiving_reports_table.receiving_report_second_count_at' : null,
        ]));

        if ($dateColumns === []) {
            return;
        }

        $query->where(function ($q) use ($date, $dateColumns) {
            foreach ($dateColumns as $column) {
                $q->orWhereDate($column, $date);
            }
        });
    }

    private function receivingReference(object $row): string
    {
        foreach (['receiving_report_form_number', 'ris_form_number', 'authority_purchase_form_number'] as $field) {
            $value = trim((string) ($row->{$field} ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        $id = $row->receiving_report_id ?? $row->authority_purchase_id ?? null;

        return $id ? 'RR-'.$id : '—';
    }

    private function countReceivingReports(string $filter): int
    {
        $query = $this->receivingReviewQuery();
        $this->applyRrActiveScope($query);
        $this->applyRrStatusFilter($query, $filter);

        try {
            return (int) $query->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public function startRrReview($id)
    {
        return DB::transaction(function () use ($id) {
            $rr = $this->lockQueueRr($id);
            if (!is_object($rr)) {
                return $rr;
            }

            if (
                Auth::id()
                && ! empty($rr->receiving_report_submitted_by)
                && (int) $rr->receiving_report_submitted_by === (int) Auth::id()
            ) {
                $msg = 'Second Count verification must be performed by a different user than the person who submitted Step 1.';
                if (request()->expectsJson() || request()->ajax()) {
                    return response()->json(['message' => $msg], 403);
                }

                return back()->with('error', $msg);
            }

            if (in_array($rr->receiving_report_status, ['Submitted', 'Resubmitted'], true)) {
                DB::table('receiving_reports_table')->where('receiving_report_id', $id)->update($this->onlyExisting('receiving_reports_table', [
                    'receiving_report_status' => 'Under Review',
                    'receiving_report_updated_at' => now(),
                ]));
            }

            if (request()->expectsJson() || request()->ajax()) {
                return response()->json(['status' => 'Under Review']);
            }

            return back();
        });
    }

    public function secondCount(Request $request, $id)
    {
        $request->validate([
            'second_count_by' => ['nullable', 'string', 'max:255'],
            'signature_image' => ['nullable', 'string', 'max:2000000'],
            'signature_file' => ['nullable', 'image', 'max:2048'],
            'signature_data' => ['nullable', 'string', 'max:2000000'],
            'verification_photos' => ['nullable', 'array', 'max:3'],
            'verification_photos.*' => ['nullable', 'image', 'max:5120'],
            'received' => ['nullable', 'array'],
            'received.*' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'damaged' => ['nullable', 'array'],
            'damaged.*' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'damaged_remarks' => ['nullable', 'array'],
            'damaged_remarks.*' => ['nullable', 'string', 'max:500'],
            'serial_numbers' => ['nullable', 'array'],
            'serial_numbers.*' => ['nullable', 'string', 'max:2000'],
            'brands' => ['nullable', 'array'],
            'brands.*' => ['nullable', 'string', 'max:120'],
            'sc_invoice_no' => ['nullable', 'array'],
            'sc_invoice_no.*' => ['nullable', 'string', 'max:'.\App\Support\InputLimits::DOC_REF_NO],
            'sc_dr_no' => ['nullable', 'array'],
            'sc_dr_no.*' => ['nullable', 'string', 'max:'.\App\Support\InputLimits::DOC_REF_NO],
        ]);

        return DB::transaction(function () use ($request, $id) {
            $rr = $this->lockQueueRr($id);
            if (!is_object($rr)) {
                return $rr;
            }

            if (
                Auth::id()
                && ! empty($rr->receiving_report_submitted_by)
                && (int) $rr->receiving_report_submitted_by === (int) Auth::id()
            ) {
                return back()->with('error', 'Second Count verification must be performed by a different user than the person who submitted Step 1.');
            }

            $inspection = $this->inspectUnverifiedRows($request, (int) $id);
            if (is_string($inspection)) {
                return back()->with('error', $inspection);
            }

            $name = trim((string) $request->input('second_count_by', ''));
            if ($name === '') {
                $name = Auth::user()->user_full_name ?? 'Receiving Officer';
            }

            $signature = $this->resolveSecondCountSignature($request, $name);
            if (!RisWorkflow::isDrawnSignature($signature)) {
                return back()->with('error', 'Please draw, upload, or select a saved signature before confirming Second Count.');
            }
            $photoPaths = $this->storeVerificationPhotos($request, (int) $id);

            $this->markRowsVerified($inspection);
            $newBackOrders = BackOrders::syncForRr($rr, true);
            $finalStatus = BackOrders::rrStatusAfterCount((int) $id);
            $openBackOrders = (int) (BackOrders::unresolvedCounts([(int) $id])[(int) $id] ?? 0);

            $update = [
                'receiving_report_status' => $finalStatus,
                'receiving_report_second_count_by' => $name,
                'receiving_report_second_count_by_user_id' => Auth::id(),
                'receiving_report_second_count_at' => now(),
                'receiving_report_second_count_signature' => $signature,
                'receiving_report_return_reason' => null,
                'receiving_report_updated_at' => now(),
            ];

            if ($photoPaths !== []) {
                $existing = [];
                if (!empty($rr->receiving_report_verification_photos)) {
                    $decoded = json_decode((string) $rr->receiving_report_verification_photos, true);
                    $existing = is_array($decoded) ? $decoded : [];
                }
                $update['receiving_report_verification_photos'] = json_encode(array_values(array_merge($existing, $photoPaths)));
            }

            $scInv = preg_replace('/[^A-Za-z0-9\/\-]/', '', trim((string) data_get($request->input('sc_invoice_no', []), (int) $id, '')));
            if ($scInv !== '' && trim((string) ($rr->receiving_report_invoice_no ?? '')) === '') {
                $update['receiving_report_invoice_no'] = mb_substr($scInv, 0, \App\Support\InputLimits::DOC_REF_NO);
            }
            $scDr = preg_replace('/[^A-Za-z0-9\/\-]/', '', trim((string) data_get($request->input('sc_dr_no', []), (int) $id, '')));
            if ($scDr !== '' && trim((string) ($rr->receiving_report_dr_no ?? '')) === '') {
                $update['receiving_report_dr_no'] = mb_substr($scDr, 0, \App\Support\InputLimits::DOC_REF_NO);
            }

            DB::table('receiving_reports_table')->where('receiving_report_id', $id)->update($this->onlyExisting('receiving_reports_table', $update));

            $rr = DB::table('receiving_reports_table')->where('receiving_report_id', $id)->first() ?? $rr;
            $this->fillRisReceivedBy($rr, $name);
            $countedItemIds = Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_damaged_qty')
                ? array_keys($inspection)
                : null;
            $replacementNotified = ReplacementDeliveries::notifyDelivered($rr, $countedItemIds, $finalStatus === 'Incomplete');
            // Stock is created by Maintenance from completed RR lines (Add to stock),
            // so inventory stays tied to what was actually received — not free-form adds.
            $pendingLines = $this->queueReceivingLinesForMaintenanceStock($rr, Auth::id(), ! $replacementNotified);
            $atpId = !empty($rr->receiving_report_atp_id) ? (int) $rr->receiving_report_atp_id : null;
            $this->writeLog(
                (int) $rr->receiving_report_id,
                $atpId,
                'Second count completed',
                ($finalStatus === 'Incomplete' ? 'Items verified; RR is still Incomplete. ' : 'Items delivered. ')
                    .($pendingLines > 0
                        ? $pendingLines.' line'.($pendingLines === 1 ? '' : 's').' queued for the Administrator to add to inventory.'
                        : 'No new lines to add to inventory.'),
                Auth::id(),
                $finalStatus === 'Incomplete' ? 'Incomplete' : 'Delivered'
            );

            if ($newBackOrders > 0) {
                $this->writeLog(
                    (int) $rr->receiving_report_id,
                    $atpId,
                    'Back order recorded',
                    $newBackOrders.' more line'.($newBackOrders === 1 ? ' was' : 's were').' found missing or damaged at second count.',
                    Auth::id(),
                    'Incomplete'
                );
            }

            $needsLiq = false;
            if ($finalStatus === 'Incomplete') {
                $this->notifyPurchaserRr(
                    $rr,
                    'Receiving Report incomplete',
                    $openBackOrders.' back order'.($openBackOrders === 1 ? '' : 's').' still need delivery. Record a replacement or refund on the Back Orders page.',
                    'rr_back_order',
                    '/purchaser/back-orders'
                );
            } else {
                \App\Support\ProcurementCompletion::syncFromRr($rr);
                $isPettyCashRr = ! empty($rr->receiving_report_petty_cash_id);
                if ($isPettyCashRr) {
                    \App\Support\PettyCashWorkflowSync::syncFromRr((int) $rr->receiving_report_id, (int) $rr->receiving_report_petty_cash_id);
                    $needsLiq = false;
                } else {
                    $rrPath = null;
                    if (! empty($rr->receiving_report_atp_id) && Schema::hasTable('authority_to_purchase_table')) {
                        $rrPath = DB::table('authority_to_purchase_table')
                            ->where('authority_purchase_id', $rr->receiving_report_atp_id)
                            ->value('authority_purchase_payment_path');
                    }
                    if (! $rrPath && ! empty($rr->receiving_report_request_check_id) && Schema::hasTable('request_check_table')) {
                        $rrPath = DB::table('request_check_table')
                            ->where('request_check_id', $rr->receiving_report_request_check_id)
                            ->value('request_check_funding_type');
                    }
                    $needsLiq = \App\Support\ProcurementPaymentPath::requiresLiquidation(\App\Support\ProcurementPaymentPath::normalize($rrPath));
                }
                $this->notifyPurchaserRr(
                    $rr,
                    'Receiving completed',
                    $isPettyCashRr
                        ? 'All items were delivered and verified. Petty Cash Officer will handle liquidation.'
                        : ($needsLiq
                            ? 'All items were delivered. You may create a Liquidation Report.'
                            : 'All items were delivered and verified.'),
                    'rr_completed',
                    $needsLiq ? '/purchaser/liquidation-reports?selected_rr='.(int) $rr->receiving_report_id : '/purchaser/receiving-reports'
                );
            }

            $purchaserName = WorkflowNotifier::recipientName($rr->receiving_report_submitted_by ?? null, 'the Purchaser');
            $sentTo = $finalStatus === 'Incomplete'
                ? 'Verified and sent to '.$purchaserName.' as Incomplete ('.$openBackOrders.' back order'.($openBackOrders === 1 ? '' : 's').' open).'
                : ($needsLiq
                    ? 'Successfully verified and sent to '.$purchaserName.' for Liquidation.'
                    : 'Receiving Report verified and completed.');

            return $this->redirectToCurrentTab($request)->with(
                'success',
                $pendingLines > 0
                    ? $sentTo.' The Administrator can now Add to inventory from this RR.'
                    : $sentTo
            );
        });
    }

    private function redirectToCurrentTab(Request $request): RedirectResponse
    {
        $returnUrl = trim((string) $request->input('return_url', ''));
        if ($returnUrl !== '') {
            $parsed = parse_url($returnUrl);
            $path = (string) ($parsed['path'] ?? '');
            $host = $parsed['host'] ?? null;
            $sameHost = $host === null || strcasecmp((string) $host, (string) $request->getHost()) === 0;
            if ($sameHost && str_starts_with($path, '/receiving/reports')) {
                $target = $path.(isset($parsed['query']) && $parsed['query'] !== '' ? '?'.$parsed['query'] : '');
                return redirect()->to($target);
            }
        }

        return back();
    }

    public function batchSecondCount(Request $request)
    {
        $validated = $request->validate([
            'rr_ids' => ['required', 'array', 'min:1'],
            'rr_ids.*' => ['integer', 'min:1'],
            'second_count_by' => ['nullable', 'string', 'max:255'],
            'signature_image' => ['nullable', 'string', 'max:2000000'],
            'signature_file' => ['nullable', 'image', 'max:2048'],
            'signature_data' => ['nullable', 'string', 'max:2000000'],
            'verification_photos_by_rr' => ['nullable', 'array'],
            'verification_photos_by_rr.*' => ['nullable', 'array', 'max:3'],
            'verification_photos_by_rr.*.*' => ['nullable', 'image', 'max:5120'],
            'received' => ['nullable', 'array'],
            'received.*' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'damaged' => ['nullable', 'array'],
            'damaged.*' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'damaged_remarks' => ['nullable', 'array'],
            'damaged_remarks.*' => ['nullable', 'string', 'max:500'],
            'serial_numbers' => ['nullable', 'array'],
            'serial_numbers.*' => ['nullable', 'string', 'max:2000'],
            'brands' => ['nullable', 'array'],
            'brands.*' => ['nullable', 'string', 'max:120'],
            'sc_invoice_no' => ['nullable', 'array'],
            'sc_invoice_no.*' => ['nullable', 'string', 'max:'.\App\Support\InputLimits::DOC_REF_NO],
            'sc_dr_no' => ['nullable', 'array'],
            'sc_dr_no.*' => ['nullable', 'string', 'max:'.\App\Support\InputLimits::DOC_REF_NO],
        ]);

        $ids = collect($validated['rr_ids'])->map(fn ($v) => (int) $v)->unique()->values();
        $name = trim((string) $request->input('second_count_by', ''));
        if ($name === '') {
            $name = Auth::user()->user_full_name ?? 'Receiving Officer';
        }
        $signature = $this->resolveSecondCountSignature($request, $name);
        if (!RisWorkflow::isDrawnSignature($signature)) {
            return back()->with('error', 'Please draw, upload, or select a saved signature before confirming Second Count.');
        }

        $confirmed = 0;
        $incomplete = 0;
        $totalPendingLines = 0;
        $skipped = [];

        DB::transaction(function () use ($request, $ids, $name, $signature, &$confirmed, &$incomplete, &$totalPendingLines, &$skipped) {
            foreach ($ids as $id) {
                $rr = DB::table('receiving_reports_table')
                    ->where('receiving_report_id', $id)
                    ->whereIn('receiving_report_status', ['Pending', 'Submitted', 'Resubmitted', 'Under Review'])
                    ->when(
                        Schema::hasColumn('receiving_reports_table', 'receiving_report_is_archived'),
                        fn ($q) => $q->where(fn ($inner) => $inner->whereNull('receiving_report_is_archived')->orWhere('receiving_report_is_archived', 0))
                    )
                    ->lockForUpdate()
                    ->first();
                if (!$rr) {
                    $skipped[] = 'RR #'.$id;
                    continue;
                }
                if (
                    Auth::id()
                    && ! empty($rr->receiving_report_submitted_by)
                    && (int) $rr->receiving_report_submitted_by === (int) Auth::id()
                ) {
                    $skipped[] = ($rr->receiving_report_form_number ?: 'RR #'.$id).': cannot self-verify own Step 1 submission';
                    continue;
                }
                if (
                    Schema::hasColumn('receiving_reports_table', 'receiving_report_assigned_reviewer_id')
                    && ! \App\Support\ReviewerAssignment::isAssignedToCurrentUser(
                        isset($rr->receiving_report_assigned_reviewer_id) ? (int) $rr->receiving_report_assigned_reviewer_id : null
                    )
                ) {
                    $skipped[] = ($rr->receiving_report_form_number ?: 'RR #'.$id).': assigned to another receiving officer';
                    continue;
                }

                $inspection = $this->inspectUnverifiedRows($request, (int) $id);
                if (is_string($inspection)) {
                    $skipped[] = ($rr->receiving_report_form_number ?: 'RR #'.$id).': '.$inspection;
                    continue;
                }

                $this->markRowsVerified($inspection);
                $newBackOrders = BackOrders::syncForRr($rr, true);
                $finalStatus = BackOrders::rrStatusAfterCount((int) $id);
                $openBackOrders = (int) (BackOrders::unresolvedCounts([(int) $id])[(int) $id] ?? 0);

                $photoPaths = [];
                $rrPhotos = $request->file('verification_photos_by_rr.'.$id, []);
                if (is_array($rrPhotos) && $rrPhotos !== []) {
                    foreach (array_slice($rrPhotos, 0, 3) as $photoFile) {
                        if ($photoFile && $photoFile->isValid()) {
                            $storedPath = $photoFile->store('receiving-verification-photos', 'public');
                            if ($storedPath) {
                                $photoPaths[] = $storedPath;
                            }
                        }
                    }
                }

                $update = [
                    'receiving_report_status' => $finalStatus,
                    'receiving_report_second_count_by' => $name,
                    'receiving_report_second_count_by_user_id' => Auth::id(),
                    'receiving_report_second_count_at' => now(),
                    'receiving_report_second_count_signature' => $signature,
                    'receiving_report_return_reason' => null,
                    'receiving_report_updated_at' => now(),
                ];

                if ($photoPaths !== []) {
                    $existing = [];
                    if (!empty($rr->receiving_report_verification_photos)) {
                        $decoded = json_decode((string) $rr->receiving_report_verification_photos, true);
                        $existing = is_array($decoded) ? $decoded : [];
                    }
                    $update['receiving_report_verification_photos'] = json_encode(array_values(array_merge($existing, $photoPaths)));
                }

                $scInv = preg_replace('/[^A-Za-z0-9\/\-]/', '', trim((string) data_get($request->input('sc_invoice_no', []), (int) $id, '')));
                if ($scInv !== '' && trim((string) ($rr->receiving_report_invoice_no ?? '')) === '') {
                    $update['receiving_report_invoice_no'] = mb_substr($scInv, 0, \App\Support\InputLimits::DOC_REF_NO);
                }
                $scDr = preg_replace('/[^A-Za-z0-9\/\-]/', '', trim((string) data_get($request->input('sc_dr_no', []), (int) $id, '')));
                if ($scDr !== '' && trim((string) ($rr->receiving_report_dr_no ?? '')) === '') {
                    $update['receiving_report_dr_no'] = mb_substr($scDr, 0, \App\Support\InputLimits::DOC_REF_NO);
                }

                DB::table('receiving_reports_table')->where('receiving_report_id', $id)->update($this->onlyExisting('receiving_reports_table', $update));

                $rr = DB::table('receiving_reports_table')->where('receiving_report_id', $id)->first() ?? $rr;
                $this->fillRisReceivedBy($rr, $name);
                $countedItemIds = Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_damaged_qty')
                    ? array_keys($inspection)
                    : null;
                $replacementNotified = ReplacementDeliveries::notifyDelivered($rr, $countedItemIds, $finalStatus === 'Incomplete');
                $pendingLines = $this->queueReceivingLinesForMaintenanceStock($rr, Auth::id(), ! $replacementNotified);
                $totalPendingLines += $pendingLines;

                $atpId = !empty($rr->receiving_report_atp_id) ? (int) $rr->receiving_report_atp_id : null;
                $this->writeLog(
                    (int) $rr->receiving_report_id,
                    $atpId,
                    'Second count completed',
                    ($finalStatus === 'Incomplete' ? 'Items verified; RR is still Incomplete. ' : 'Items delivered. ')
                        .($pendingLines > 0
                            ? $pendingLines.' line'.($pendingLines === 1 ? '' : 's').' queued for the Administrator to add to inventory.'
                            : 'No new lines to add to inventory.'),
                    Auth::id(),
                    $finalStatus === 'Incomplete' ? 'Incomplete' : 'Delivered'
                );

                if ($newBackOrders > 0) {
                    $this->writeLog(
                        (int) $rr->receiving_report_id,
                        $atpId,
                        'Back order recorded',
                        $newBackOrders.' more line'.($newBackOrders === 1 ? ' was' : 's were').' found missing or damaged at second count.',
                        Auth::id(),
                        'Incomplete'
                    );
                }

                $needsLiq = false;
            if ($finalStatus === 'Incomplete') {
                    $incomplete++;
                    $this->notifyPurchaserRr(
                        $rr,
                        'Receiving Report incomplete',
                        $openBackOrders.' back order'.($openBackOrders === 1 ? '' : 's').' still need delivery. Record a replacement or refund on the Back Orders page.',
                        'rr_back_order',
                        '/purchaser/back-orders'
                    );
                } else {
                    \App\Support\ProcurementCompletion::syncFromRr($rr);
                    $isPettyCashRr = ! empty($rr->receiving_report_petty_cash_id);
                    if ($isPettyCashRr) {
                        \App\Support\PettyCashWorkflowSync::syncFromRr((int) $rr->receiving_report_id, (int) $rr->receiving_report_petty_cash_id);
                    } else {
                        $rrPath = null;
                        if (! empty($rr->receiving_report_atp_id) && Schema::hasTable('authority_to_purchase_table')) {
                            $rrPath = DB::table('authority_to_purchase_table')
                                ->where('authority_purchase_id', $rr->receiving_report_atp_id)
                                ->value('authority_purchase_payment_path');
                        }
                        if (! $rrPath && ! empty($rr->receiving_report_request_check_id) && Schema::hasTable('request_check_table')) {
                            $rrPath = DB::table('request_check_table')
                                ->where('request_check_id', $rr->receiving_report_request_check_id)
                                ->value('request_check_funding_type');
                        }
                        $needsLiq = \App\Support\ProcurementPaymentPath::requiresLiquidation(\App\Support\ProcurementPaymentPath::normalize($rrPath));
                    }
                    $this->notifyPurchaserRr(
                        $rr,
                        'Receiving completed',
                        $isPettyCashRr
                            ? 'All items were delivered and verified. Petty Cash Officer will handle liquidation.'
                            : ($needsLiq
                                ? 'All items were delivered. You may create a Liquidation Report.'
                                : 'All items were delivered and verified.'),
                        'rr_completed',
                        $needsLiq ? '/purchaser/liquidation-reports?selected_rr='.(int) $rr->receiving_report_id : '/purchaser/receiving-reports'
                    );
                }

                $confirmed++;
            }
        });

        if ($confirmed === 0) {
            return back()->with('error', $skipped !== [] ? implode(' · ', $skipped) : 'No Receiving Reports were confirmed.');
        }

        $msg = 'Confirmed Second Count for '.$confirmed.' '.($confirmed === 1 ? 'Receiving Report' : 'Receiving Reports').'.';
        if ($incomplete > 0) {
            $msg .= ' '.$incomplete.' marked Partial Receive (Back Order open).';
        }
        if ($totalPendingLines > 0) {
            $msg .= ' '.$totalPendingLines.' '.($totalPendingLines === 1 ? 'line' : 'lines').' queued for Inventory.';
        }
        if ($skipped !== []) {
            $msg .= ' Skipped: '.implode(' · ', $skipped);
        }

        return $this->redirectToCurrentTab($request)->with('success', $msg);
    }

    public function returnRr(Request $request, $id)
    {
        $request->validate(['remarks' => ['required', 'string', 'max:5000']]);
        if ($imageError = RisRevisionImages::validationError($request)) {
            return $this->revisionImageError($request, $imageError);
        }

        try {
            return DB::transaction(function () use ($request, $id) {
                $rr = $this->lockQueueRr($id);
                if (!is_object($rr)) {
                    return $rr;
                }

                $remarks = (string) $request->input('remarks');

                return DocumentRevisionNotes::record($request, 'RR', (int) $id, $remarks, DocumentRevisionNotes::KIND_RETURN, function (array $images) use ($rr, $id, $remarks) {
                    // A replacement round only sends back the new rows; the verified delivery stays on the RR.
                    $replacementRound = BackOrders::hasVerifiedRows((int) $id);
                    DB::table('receiving_reports_table')->where('receiving_report_id', $id)->update($this->onlyExisting('receiving_reports_table', [
                        'receiving_report_status' => $replacementRound ? 'Incomplete' : 'Returned',
                        'receiving_report_return_reason' => $remarks,
                        'receiving_report_updated_at' => now(),
                    ]));
                    if ($replacementRound) {
                        BackOrders::rejectUnverifiedRows((int) $id);
                    } else {
                        BackOrders::discardForRr((int) $id);
                    }

                    $suffix = DocumentRevisionNotes::imagesSuffix($images);
                    $this->notifyPurchaserRr(
                        $rr,
                        $replacementRound ? 'Replacement items returned' : 'Receiving returned',
                        $remarks.$suffix,
                        $replacementRound ? 'rr_back_order' : 'rr_returned',
                        $replacementRound ? '/purchaser/back-orders' : '/purchaser/receiving-reports'
                    );
                    $this->writeLog(
                        (int) $rr->receiving_report_id,
                        !empty($rr->receiving_report_atp_id) ? (int) $rr->receiving_report_atp_id : null,
                        $replacementRound ? 'Replacement items returned' : 'Returned for correction',
                        $remarks,
                        Auth::id(),
                        $replacementRound ? 'Incomplete' : 'Returned'
                    );

                    return back()->with('success', ($replacementRound ? 'Replacement items returned to ' : 'Successfully returned to ').WorkflowNotifier::recipientName($rr->receiving_report_submitted_by ?? null, 'the Purchaser').$suffix.'.');
                });
            });
        } catch (RevisionImageUploadException $e) {
            return $this->revisionImageError($request, $e->getMessage());
        }
    }

    private function revisionImageError(Request $request, string $message): RedirectResponse
    {
        return back()->withInput($request->except(RisRevisionImages::FIELD))->with('error', $message);
    }

    public function reviseRr(Request $request, $id)
    {
        $request->validate(['remarks' => ['required', 'string', 'max:5000']]);
        if ($imageError = RisRevisionImages::validationError($request)) {
            return $this->revisionImageError($request, $imageError);
        }

        try {
            return DB::transaction(function () use ($request, $id) {
                $rr = $this->lockQueueRr($id);
                if (!is_object($rr)) {
                    return $rr;
                }

                $remarks = (string) $request->input('remarks');

                return DocumentRevisionNotes::record($request, 'RR', (int) $id, $remarks, DocumentRevisionNotes::KIND_REVISION, function (array $images) use ($rr, $id, $remarks) {
                    DB::table('receiving_reports_table')->where('receiving_report_id', $id)->update([
                        'receiving_report_status' => 'Minor Revision',
                        'receiving_report_revision_notes' => $remarks,
                        'receiving_report_updated_at' => now(),
                    ]);

                    $suffix = DocumentRevisionNotes::imagesSuffix($images);
                    $this->notifyPurchaserRr($rr, 'Receiving revision required', $remarks.$suffix, 'rr_revision');
                    $this->writeLog(
                        (int) $rr->receiving_report_id,
                        !empty($rr->receiving_report_atp_id) ? (int) $rr->receiving_report_atp_id : null,
                        'Returned for revision',
                        $remarks,
                        Auth::id(),
                        'Minor Revision'
                    );

                    return back()->with('success', 'Receiving Report returned to '.WorkflowNotifier::recipientName($rr->receiving_report_submitted_by ?? null, 'the Purchaser').' for revision'.$suffix.'.');
                });
            });
        } catch (RevisionImageUploadException $e) {
            return $this->revisionImageError($request, $e->getMessage());
        }
    }

    public function deliveredItems(Request $request): View
    {
        $rows = $this->acceptedRows();
        $lineItems = collect();
        $ids = $rows->pluck('receiving_report_id')->filter()->values();
        if ($ids->isNotEmpty() && Schema::hasTable('receiving_report_items_table')) {
            $itemsQuery = DB::table('receiving_report_items_table')->whereIn('receiving_report_id', $ids);
            if (Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_id')) {
                $itemsQuery->orderBy('receiving_report_item_id');
            }
            $lineItems = $itemsQuery->get()->groupBy('receiving_report_id');
        }

        return view('receiving-officer.receiving-reports.delivered-items', $this->withQueryError([
            'rows' => $rows,
            'lineItems' => $lineItems,
        ]));
    }

    public function inventoryUpdate(Request $request): View
    {
        return view('receiving-officer.receiving-reports.inventory-update', $this->withQueryError([
            'items' => $this->inventoryItems(),
        ]));
    }

    public function officialReceipts(Request $request): View
    {
        return view('receiving-officer.receiving-reports.official-receipts', $this->withQueryError([
            'rows' => $this->acceptedRows()->filter(fn ($row) => ! empty($row->official_receipt)
                || ! empty($row->receiving_report_or_number)
                || ! empty($row->receiving_report_or_attachment_path))->values(),
        ]));
    }

    public function supplierRecords(Request $request): View
    {
        return view('receiving-officer.receiving-reports.supplier-records', $this->withQueryError([
            'suppliers' => $this->supplierRows(),
        ]));
    }

    public function history(Request $request): View|RedirectResponse
    {
        // History filters client-side without the reviewer queue rule, so the reminder item lives on the RR list.
        if ($request->query('focus') === 'returned') {
            return redirect()->route('receiving.rr.index', ['focus' => 'returned']);
        }

        $accepted = $this->acceptedRows();
        $returned = $this->returnedRows();
        $rows = $accepted->merge($returned)->sortByDesc(fn ($row) => $row->received_at ?? $row->authority_purchase_id)->values();

        return view('receiving-officer.receiving-reports.receiving-history', $this->withQueryError([
            'rows' => $rows,
            'filter' => 'all',
            'acceptedCount' => $accepted->count(),
            'returnedCount' => $returned->count(),
            'allCount' => $accepted->count() + $returned->count(),
        ]));
    }

    public function receivingLogs(Request $request): View
    {
        $logs = $this->logRows(200);

        return view('receiving-officer.receiving-reports.receiving-logs', $this->withQueryError([
            'logs' => $logs,
            'acceptedCount' => $logs->filter(fn ($log) => $this->logFilterBucket($log) === 'accepted')->count(),
            'returnedCount' => $logs->filter(fn ($log) => $this->logFilterBucket($log) === 'returned')->count(),
            'allCount' => $logs->count(),
        ]));
    }

    public function printReport(int $reportId)
    {
        abort_unless(Schema::hasTable('receiving_reports_table'), 404);

        // Load by id regardless of queue status (Completed, Returned, Minor Revision, etc.).
        $row = null;
        try {
            $row = $this->reportBaseQuery()
                ->where('receiving_reports_table.receiving_report_id', $reportId)
                ->first();
        } catch (\Throwable $e) {
            $row = null;
        }

        $full = DB::table('receiving_reports_table')
            ->where('receiving_report_id', $reportId)
            ->first();

        if (! $row) {
            // Fallback when reportBaseQuery excludes archived / join edge cases.
            $row = $full;
        } elseif ($full) {
            // List query selects only a few columns. The paper reads the rest.
            foreach (get_object_vars($full) as $key => $value) {
                if (! property_exists($row, $key) || $row->{$key} === null) {
                    $row->{$key} = $value;
                }
            }
        }

        abort_if(!$row, 404, 'Receiving report not found.');

        $items = collect();
        if (Schema::hasTable('receiving_report_items_table')) {
            $items = DB::table('receiving_report_items_table')
                ->where('receiving_report_id', $reportId)
                ->orderBy('receiving_report_item_id')
                ->get();
        }
        if ($items->isEmpty() && ! empty($row->authority_purchase_id)) {
            $items = $this->atpItems((int) $row->authority_purchase_id)->map(function ($item) {
                return (object) [
                    'receiving_report_item_quantity' => $item->atp_quantity ?? null,
                    'receiving_report_item_ordered_qty' => $item->atp_quantity ?? null,
                    'receiving_report_item_unit' => $item->atp_unit ?? null,
                    'receiving_report_item_article' => $item->atp_description ?? null,
                    'receiving_report_item_unit_price' => $item->atp_unit_price ?? null,
                    'receiving_report_item_condition' => 'ok',
                    'receiving_report_item_condition_remarks' => null,
                    'receiving_report_item_supplier_id' => null,
                    'receiving_report_item_supplier_name' => null,
                ];
            });
        }

        // Prefer purchaser "Received from" / address; fall back to joined supplier label when blank.
        if (blank($row->receiving_report_received_from ?? null) && ! blank($row->supplier_name ?? null)) {
            $row->receiving_report_received_from = $row->supplier_name;
        }

        $officerSig = (string) ($row->officer_signature ?? $row->receiving_report_second_count_signature ?? '');
        $officerName = $row->officer_name
            ?? $row->receiving_report_second_count_by
            ?? (! RisWorkflow::isDrawnSignature($officerSig) ? trim($officerSig) : '')
            ?: 'Receiving Officer';

        if (
            blank($row->receiving_report_second_count_signature ?? null)
            && RisWorkflow::isDrawnSignature($officerSig)
        ) {
            $row->receiving_report_second_count_signature = $officerSig;
        }

        $paymentPath = $this->resolveRrPaymentPath($row);
        $stamp = (string) ($row->updated_at ?? $row->receiving_report_status ?? $reportId);
        $html = \App\Support\CachedFormPreview::html('rr-print:v2:'.$reportId.':'.(int) Auth::id().':'.$stamp, function () use ($row, $items, $officerName, $paymentPath) {
            return view('receiving-officer.receiving-reports.print', [
                'rr' => $row,
                'rows' => $items->values(),
                'officerName' => $officerName,
                'paymentPath' => $paymentPath,
            ])->render();
        });

        return response($html)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    public function printRis($risId)
    {
        $ris = DB::table('requisition_issue_slip_table')->where('ris_id', $risId)->first();
        abort_if(!$ris, 404, 'RIS not found.');

        $risItems = DB::table('requisition_issue_slip_items_table')
            ->where('ris_id', $risId)
            ->orderBy('ris_item_id')
            ->get()
            ->pad(8, null);

        $stamp = (string) ($ris->ris_updated_at ?? $ris->ris_status ?? $risId);
        $html = \App\Support\CachedFormPreview::html('receiving-ris-print:'.$risId.':'.$stamp.':v7', function () use ($ris, $risItems) {
            return view('admin.ris.print', [
                'ris' => $ris,
                'risItems' => $risItems,
                'presidentName' => null,
            ])->render();
        });

        return response($html)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'private, max-age=300');
    }

    public function exportTablePdf(Request $request)
    {
        $section = strtolower((string) $request->query('section', 'reports'));
        $allowed = ['reports', 'history', 'delivered', 'logs', 'suppliers', 'receipts', 'inventory'];
        if (!in_array($section, $allowed, true)) {
            $section = 'reports';
        }

        $pack = match ($section) {
            'reports' => $this->receivingExportPack(
                'Pending Receiving Reports',
                ['Receiving Report', 'Items', 'Supplier', 'Status', 'Value'],
                $this->pendingRows()->map(fn ($row) => [
                    $this->receivingReference($row),
                    $row->item_names ?: '—',
                    $row->supplier_name ?: '—',
                    (($row->receiving_report_status ?? null) === 'Returned') ? 'Returned' : 'Pending',
                    'PHP '.number_format((float) ($row->total_amount ?? 0), 2),
                ]),
                'pending-receiving-reports.pdf'
            ),
            'history' => $this->receivingExportPack(
                'Delivery History',
                ['Date', 'RR / RIS', 'Supplier', 'Result', 'Officer'],
                $this->acceptedRows()->merge($this->returnedRows())->sortByDesc(fn ($row) => $row->received_at ?? $row->authority_purchase_id)->values()->map(fn ($row) => [
                    !empty($row->received_at) ? \Carbon\Carbon::parse($row->received_at)->format('M j, Y') : '—',
                    $this->receivingReference($row),
                    $row->supplier_name ?: '—',
                    match ($row->receiving_report_status) {
                        'Accepted', 'Completed' => 'Delivered',
                        'Incomplete' => 'Incomplete',
                        default => 'Returned',
                    },
                    $row->officer_name ?: '—',
                ]),
                'delivery-history.pdf'
            ),
            'delivered' => $this->receivingExportPack(
                'Delivered Items',
                ['RR / RIS', 'Items', 'Supplier', 'Received', 'Officer'],
                $this->acceptedRows()->map(fn ($row) => [
                    $this->receivingReference($row),
                    $row->item_names ?: '—',
                    $row->supplier_name ?: '—',
                    !empty($row->received_at) ? \Carbon\Carbon::parse($row->received_at)->format('M j, Y') : '—',
                    $row->officer_name ?: 'Receiving Officer',
                ]),
                'delivered-items.pdf'
            ),
            'logs' => $this->receivingExportPack(
                'Receiving Logs',
                ['Timestamp', 'Action', 'Status', 'Reference', 'Officer', 'Remarks'],
                $this->logRows(500)->map(fn ($log) => [
                    !empty($log->receiving_log_created_at) ? \Carbon\Carbon::parse($log->receiving_log_created_at)->format('M j, Y g:i A') : '—',
                    $log->receiving_log_action ?: '—',
                    $this->logStatusLabel($log),
                    $this->receivingReference($log),
                    $log->officer_name ?: 'Receiving Officer',
                    $log->receiving_log_remarks ?: '—',
                ]),
                'receiving-logs.pdf'
            ),
            'suppliers' => $this->receivingExportPack(
                'Supplier Lookup',
                ['Supplier', 'Type', 'Contact', 'Telephone number', 'Delivered'],
                $this->supplierRows()->map(fn ($supplier) => [
                    $supplier->supplier_name ?: '—',
                    $supplier->supplier_store_type ?: '—',
                    $supplier->contact_person ?: '—',
                    '—',
                    (string) ($supplier->delivery_count ?? 0),
                ]),
                'supplier-lookup.pdf'
            ),
            'receipts' => $this->receivingExportPack(
                'Official Receipts',
                ['OR', 'RR / RIS', 'Supplier', 'Date'],
                $this->acceptedRows()->filter(fn ($row) => !empty($row->official_receipt))->values()->map(fn ($row) => [
                    $row->official_receipt,
                    $this->receivingReference($row),
                    $row->supplier_name ?: '—',
                    !empty($row->received_at) ? \Carbon\Carbon::parse($row->received_at)->format('M j, Y') : '—',
                ]),
                'official-receipts.pdf'
            ),
            'inventory' => $this->receivingExportPack(
                'Inventory Update',
                ['Item', 'Qty added', 'Date'],
                $this->inventoryItems()->map(fn ($item) => [
                    $item->receiving_report_item_article ?? $item->receiving_item_description ?? '—',
                    (string) ($item->receiving_report_item_quantity ?? $item->receiving_item_quantity ?? '—'),
                    \Carbon\Carbon::parse($item->receiving_report_date ?? $item->receiving_report_created_at)->format('M j, Y'),
                ]),
                'inventory-update.pdf'
            ),
        };

        $pdf = Pdf::loadView('receiving-officer.receiving-reports.table-export-pdf', [
            'title' => $pack['title'],
            'headers' => $pack['headers'],
            'rows' => $pack['rows'],
            'generatedAt' => now()->format('M j, Y g:i A'),
        ])->setPaper('a4', 'landscape');

        return $pdf->download($pack['filename']);
    }

    private function receivingExportPack(string $title, array $headers, $rows, string $filename): array
    {
        return [
            'title' => $title,
            'headers' => $headers,
            'rows' => $rows->values()->all(),
            'filename' => $filename,
        ];
    }

    private function reportBaseQuery()
    {
        $itemsSub = Schema::hasTable('receiving_report_items_table')
            ? DB::table('receiving_report_items_table')
                ->select(
                    'receiving_report_id',
                    DB::raw('GROUP_CONCAT(receiving_report_item_article SEPARATOR ", ") as item_names'),
                    DB::raw('SUM(receiving_report_item_quantity) as total_qty'),
                    DB::raw('SUM(receiving_report_item_amount) as total_amount')
                )
                ->groupBy('receiving_report_id')
            : null;

        $query = DB::table('receiving_reports_table');

        $joinedAtp = false;
        $joinedRis = false;
        $joinedPhysical = false;
        $joinedOnline = false;

        // Prefer direct ATP FK; otherwise RR → Request Check → ATP.
        if (Schema::hasTable('authority_to_purchase_table')) {
            if (Schema::hasColumn('receiving_reports_table', 'receiving_report_atp_id')) {
                $query->leftJoin(
                    'authority_to_purchase_table',
                    'authority_to_purchase_table.authority_purchase_id',
                    '=',
                    'receiving_reports_table.receiving_report_atp_id'
                );
                $joinedAtp = true;
            } elseif (
                Schema::hasColumn('receiving_reports_table', 'receiving_report_request_check_id')
                && Schema::hasTable('request_check_table')
                && Schema::hasColumn('request_check_table', 'request_check_authority_purchase_id')
            ) {
                $query->leftJoin(
                    'request_check_table',
                    'request_check_table.request_check_id',
                    '=',
                    'receiving_reports_table.receiving_report_request_check_id'
                );
                $query->leftJoin(
                    'authority_to_purchase_table',
                    'authority_to_purchase_table.authority_purchase_id',
                    '=',
                    'request_check_table.request_check_authority_purchase_id'
                );
                $joinedAtp = true;
            }
        }

        if (Schema::hasTable('requisition_issue_slip_table')) {
            if (Schema::hasColumn('receiving_reports_table', 'receiving_report_ris_id')) {
                $query->leftJoin(
                    'requisition_issue_slip_table',
                    'requisition_issue_slip_table.ris_id',
                    '=',
                    'receiving_reports_table.receiving_report_ris_id'
                );
                $joinedRis = true;
            } elseif ($joinedAtp && Schema::hasColumn('authority_to_purchase_table', 'authority_purchase_ris_id')) {
                $query->leftJoin(
                    'requisition_issue_slip_table',
                    'requisition_issue_slip_table.ris_id',
                    '=',
                    'authority_to_purchase_table.authority_purchase_ris_id'
                );
                $joinedRis = true;
            }
        }

        if (Schema::hasColumn('receiving_reports_table', 'receiving_report_supplier_id')) {
            if (Schema::hasTable('physical_suppliers_table')) {
                $query->leftJoin('physical_suppliers_table', 'physical_suppliers_table.supplier_id', '=', 'receiving_reports_table.receiving_report_supplier_id');
                $joinedPhysical = true;
            }
            if (Schema::hasTable('online_suppliers_table')) {
                $query->leftJoin('online_suppliers_table', 'online_suppliers_table.supplier_id', '=', 'receiving_reports_table.receiving_report_supplier_id');
                $joinedOnline = true;
            }
        } elseif ($joinedAtp && Schema::hasColumn('authority_to_purchase_table', 'authority_purchase_supplier_id')) {
            if (Schema::hasTable('physical_suppliers_table')) {
                $query->leftJoin('physical_suppliers_table', 'physical_suppliers_table.supplier_id', '=', 'authority_to_purchase_table.authority_purchase_supplier_id');
                $joinedPhysical = true;
            }
            if (Schema::hasTable('online_suppliers_table')) {
                $query->leftJoin('online_suppliers_table', 'online_suppliers_table.supplier_id', '=', 'authority_to_purchase_table.authority_purchase_supplier_id');
                $joinedOnline = true;
            }
        }

        if ($itemsSub) {
            $query->leftJoinSub($itemsSub, 'rr_items', function ($join) {
                $join->on('rr_items.receiving_report_id', '=', 'receiving_reports_table.receiving_report_id');
            });
        }

        if (Schema::hasColumn('receiving_reports_table', 'receiving_report_is_archived')) {
            $query->where(function ($q) {
                $q->whereNull('receiving_reports_table.receiving_report_is_archived')
                    ->orWhere('receiving_reports_table.receiving_report_is_archived', 0);
            });
        }

        $select = [
            'receiving_reports_table.receiving_report_id',
            'receiving_reports_table.receiving_report_status',
        ];

        $select[] = Schema::hasColumn('receiving_reports_table', 'receiving_report_form_number')
            ? 'receiving_reports_table.receiving_report_form_number'
            : DB::raw('NULL as receiving_report_form_number');

        if ($joinedAtp) {
            $select[] = 'authority_to_purchase_table.authority_purchase_id';
            $select[] = 'authority_to_purchase_table.authority_purchase_form_number';
            $select[] = 'authority_to_purchase_table.authority_purchase_ris_id';
            $select[] = Schema::hasColumn('authority_to_purchase_table', 'authority_purchase_reference_po_no')
                ? 'authority_to_purchase_table.authority_purchase_reference_po_no'
                : DB::raw('NULL as authority_purchase_reference_po_no');
        } else {
            $select[] = DB::raw('NULL as authority_purchase_id');
            $select[] = DB::raw('NULL as authority_purchase_form_number');
            $select[] = DB::raw('NULL as authority_purchase_ris_id');
            $select[] = DB::raw('NULL as authority_purchase_reference_po_no');
        }

        if ($joinedRis) {
            $select[] = 'requisition_issue_slip_table.ris_id';
            $select[] = 'requisition_issue_slip_table.ris_form_number';
        } else {
            $select[] = DB::raw('NULL as ris_id');
            $select[] = DB::raw('NULL as ris_form_number');
        }

        $supplierParts = ["'Unnamed supplier'"];
        if (Schema::hasColumn('receiving_reports_table', 'receiving_report_received_from')) {
            array_unshift($supplierParts, 'receiving_reports_table.receiving_report_received_from');
        }
        if ($joinedOnline) {
            array_unshift($supplierParts, 'online_suppliers_table.shop_name');
        }
        if ($joinedPhysical) {
            array_unshift($supplierParts, 'physical_suppliers_table.company_name');
        }
        $select[] = DB::raw('COALESCE('.implode(', ', $supplierParts).') as supplier_name');

        if ($itemsSub) {
            $select[] = 'rr_items.item_names';
            $select[] = 'rr_items.total_qty';
            $select[] = 'rr_items.total_amount';
        } else {
            $select[] = DB::raw('NULL as item_names');
            $select[] = DB::raw('NULL as total_qty');
            $select[] = DB::raw('0 as total_amount');
        }

        if (Schema::hasColumn('receiving_reports_table', 'receiving_report_invoice_no')) {
            $select[] = DB::raw('receiving_reports_table.receiving_report_invoice_no as official_receipt');
        } else {
            $select[] = DB::raw('NULL as official_receipt');
        }

        foreach ([
            'receiving_report_or_number',
            'receiving_report_or_amount',
            'receiving_report_check_amount',
            'receiving_report_change_amount',
            'receiving_report_or_attachment_path',
            'receiving_report_or_attachment_name',
            'receiving_report_or_attachment_mime',
            'receiving_report_or_attachments',
            'receiving_report_remarks',
        ] as $orCol) {
            if (Schema::hasColumn('receiving_reports_table', $orCol)) {
                $select[] = 'receiving_reports_table.'.$orCol;
            }
        }

        if (Schema::hasColumn('receiving_reports_table', 'receiving_report_second_count_at')) {
            $select[] = DB::raw('receiving_reports_table.receiving_report_second_count_at as received_at');
        } elseif (Schema::hasColumn('receiving_reports_table', 'receiving_report_accepted_at')) {
            $select[] = DB::raw('receiving_reports_table.receiving_report_accepted_at as received_at');
        } elseif (Schema::hasColumn('receiving_reports_table', 'receiving_report_date')) {
            $select[] = DB::raw('receiving_reports_table.receiving_report_date as received_at');
        } else {
            $select[] = DB::raw('receiving_reports_table.receiving_report_created_at as received_at');
        }

        if (Schema::hasColumn('receiving_reports_table', 'receiving_report_second_count_by')) {
            $select[] = DB::raw('receiving_reports_table.receiving_report_second_count_by as officer_name');
        } elseif (Schema::hasColumn('receiving_reports_table', 'receiving_report_received_by_signature')) {
            $select[] = DB::raw('receiving_reports_table.receiving_report_received_by_signature as officer_name');
        } else {
            $select[] = DB::raw("'Receiving Officer' as officer_name");
        }

        if (Schema::hasColumn('receiving_reports_table', 'receiving_report_created_at')) {
            $select[] = 'receiving_reports_table.receiving_report_created_at';
        }
        if (Schema::hasColumn('receiving_reports_table', 'receiving_report_submitted_at')) {
            $select[] = 'receiving_reports_table.receiving_report_submitted_at';
        }
        if (Schema::hasColumn('receiving_reports_table', 'receiving_report_date')) {
            $select[] = 'receiving_reports_table.receiving_report_date';
        }
        if (Schema::hasColumn('receiving_reports_table', 'receiving_report_verification_photos')) {
            $select[] = 'receiving_reports_table.receiving_report_verification_photos';
        }

        if ($joinedPhysical) {
            $select[] = 'physical_suppliers_table.company_address as store_location';
        } else {
            $select[] = DB::raw('NULL as store_location');
        }

        return $query->select($select);
    }

    private function pendingRows()
    {
        if (!Schema::hasTable('receiving_reports_table')) {
            return collect();
        }

        return $this->safeQuery(function () {
            return $this->reportBaseQuery()
                ->whereIn('receiving_reports_table.receiving_report_status', [
                    'Pending',
                    'Submitted',
                    'Resubmitted',
                    'Under Review',
                    'Returned',
                ])
                ->orderByDesc('receiving_reports_table.receiving_report_id')
                ->get();
        });
    }

    private function acceptedRows()
    {
        if (!Schema::hasTable('receiving_reports_table')) {
            return collect();
        }

        return $this->safeQuery(function () {
            return $this->reportBaseQuery()
                ->whereIn('receiving_reports_table.receiving_report_status', BackOrders::RECEIVED_RR_STATUSES)
                ->orderByDesc('receiving_reports_table.receiving_report_id')
                ->get();
        });
    }

    private function returnedRows()
    {
        if (!Schema::hasTable('receiving_reports_table')) {
            return collect();
        }

        return $this->safeQuery(function () {
            return $this->reportBaseQuery()
                ->where('receiving_reports_table.receiving_report_status', 'Returned')
                ->orderByDesc('receiving_reports_table.receiving_report_id')
                ->get();
        });
    }

    private function logRows(int $limit)
    {
        if (!Schema::hasTable('receiving_logs_table')) {
            return collect();
        }

        return $this->safeQuery(function () use ($limit) {
            $select = [
                'receiving_logs_table.*',
                'users_table.user_full_name as officer_name',
                'receiving_reports_table.receiving_report_form_number',
                'receiving_reports_table.receiving_report_status',
                'authority_to_purchase_table.authority_purchase_form_number',
                'requisition_issue_slip_table.ris_form_number',
            ];

            return DB::table('receiving_logs_table')
                ->leftJoin('users_table', 'users_table.user_id', '=', 'receiving_logs_table.receiving_log_officer_id')
                ->leftJoin('receiving_reports_table', 'receiving_reports_table.receiving_report_id', '=', 'receiving_logs_table.receiving_report_id')
                ->leftJoin('authority_to_purchase_table', 'authority_to_purchase_table.authority_purchase_id', '=', 'receiving_logs_table.receiving_log_atp_id')
                ->leftJoin('requisition_issue_slip_table', 'requisition_issue_slip_table.ris_id', '=', 'authority_to_purchase_table.authority_purchase_ris_id')
                ->select($select)
                ->orderByDesc('receiving_logs_table.receiving_log_id')
                ->limit($limit)
                ->get();
        });
    }

    private function supplierRows()
    {
        if (!Schema::hasTable('suppliers_table')) {
            return collect();
        }

        return $this->safeQuery(function () {
            $hasReports = Schema::hasTable('receiving_reports_table')
                && Schema::hasColumn('receiving_reports_table', 'receiving_report_supplier_id');

            $query = DB::table('suppliers_table')
                ->leftJoin('physical_suppliers_table', 'physical_suppliers_table.supplier_id', '=', 'suppliers_table.supplier_id')
                ->leftJoin('online_suppliers_table', 'online_suppliers_table.supplier_id', '=', 'suppliers_table.supplier_id');

            if ($hasReports) {
                $query->leftJoin('receiving_reports_table', function ($join) {
                    $join->on('receiving_reports_table.receiving_report_supplier_id', '=', 'suppliers_table.supplier_id')
                        ->whereIn('receiving_reports_table.receiving_report_status', BackOrders::RECEIVED_RR_STATUSES);
                });
            }

            return $query
                ->select(
                    'suppliers_table.supplier_id',
                    'suppliers_table.supplier_store_type',
                    'physical_suppliers_table.company_name',
                    'physical_suppliers_table.contact_person',
                    'physical_suppliers_table.company_address',
                    'online_suppliers_table.shop_name',
                    DB::raw("COALESCE(physical_suppliers_table.company_name, online_suppliers_table.shop_name, 'Unnamed supplier') as supplier_name"),
                    DB::raw($hasReports ? 'COUNT(DISTINCT receiving_reports_table.receiving_report_id) as delivery_count' : '0 as delivery_count'),
                    DB::raw($hasReports ? 'MAX(receiving_reports_table.receiving_report_created_at) as last_delivery' : 'NULL as last_delivery')
                )
                ->groupBy(
                    'suppliers_table.supplier_id',
                    'suppliers_table.supplier_store_type',
                    'physical_suppliers_table.company_name',
                    'physical_suppliers_table.contact_person',
                    'physical_suppliers_table.company_address',
                    'online_suppliers_table.shop_name'
                )
                ->orderBy('supplier_name')
                ->get();
        });
    }

    private function inventoryItems()
    {
        if (!Schema::hasTable('receiving_report_items_table')) {
            return collect();
        }

        return $this->safeQuery(function () {
            return DB::table('receiving_report_items_table')
                ->join('receiving_reports_table', 'receiving_reports_table.receiving_report_id', '=', 'receiving_report_items_table.receiving_report_id')
                ->whereIn('receiving_reports_table.receiving_report_status', BackOrders::RECEIVED_RR_STATUSES)
                ->when(
                    Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_verified'),
                    fn ($q) => $q->where('receiving_report_items_table.receiving_report_item_verified', 1)
                )
                ->select('receiving_report_items_table.*', 'receiving_reports_table.receiving_report_created_at', 'receiving_reports_table.receiving_report_date')
                ->orderByDesc('receiving_report_items_table.receiving_report_id')
                ->get();
        });
    }

    private function atpItems(int $atpId)
    {
        if (!Schema::hasTable('authority_to_purchase_items_table')) {
            return collect();
        }

        return DB::table('authority_to_purchase_items_table')
            ->where('authority_purchase_id', $atpId)
            ->orderBy('atp_item_id')
            ->get();
    }

    /**
     * Queue accepted RR lines for Maintenance "Add to stock" (no auto-insert).
     * Returns how many lines still need inventory.
     */
    private function queueReceivingLinesForMaintenanceStock(object $rr, $officerId, bool $notifyAdmin = true): int
    {
        if (! Schema::hasTable('receiving_report_items_table')) {
            return 0;
        }

        $pendingQuery = DB::table('receiving_report_items_table')
            ->where('receiving_report_id', $rr->receiving_report_id)
            ->where(function ($q) {
                $q->whereNull('receiving_report_item_equipment_id')
                    ->orWhere('receiving_report_item_equipment_id', 0);
            })
            ->where('receiving_report_item_quantity', '>', 0);

        if (Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_condition')) {
            $pendingQuery->where(function ($q) {
                $q->whereNull('receiving_report_item_condition')
                    ->orWhereNotIn('receiving_report_item_condition', ['bad_order', 'bad']);
            });
        }
        if (Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_damaged_qty')) {
            $pendingQuery->whereRaw('receiving_report_item_quantity > COALESCE(receiving_report_item_damaged_qty, 0)');
        }
        if (Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_verified')) {
            $pendingQuery->where('receiving_report_item_verified', 1);
        }

        $pending = (int) $pendingQuery->count();

        if ($pending > 0) {
            $this->writeLog(
                (int) $rr->receiving_report_id,
                ! empty($rr->receiving_report_atp_id) ? (int) $rr->receiving_report_atp_id : null,
                'Inventory queued',
                $pending.' received line'.($pending === 1 ? '' : 's').' ready for the Administrator to add to inventory.',
                $officerId,
                'Delivered'
            );
            if ($notifyAdmin) {
                $this->notifyAdminPendingStock($rr, $pending);
            }
        }

        return $pending;
    }

    /**
     * @deprecated Inventory is stocked by Maintenance from RR; kept for older call sites.
     */
    private function stockFromReceivingReport(object $rr, $now, $officerId): void
    {
        $this->queueReceivingLinesForMaintenanceStock($rr, $officerId);
    }

    private function insertEquipment($source, $item, $now): ?int
    {
        if (!Schema::hasTable('equipment_table')) {
            return null;
        }

        $name = (string) ($item->receiving_report_item_article
            ?? $item->atp_description
            ?? 'Received item');
        $qty = max(1, (int) ($item->receiving_report_item_quantity ?? $item->atp_quantity ?? 1));
        $firstId = null;

        $resolvedRoomId = ! empty($source->equipment_room_id)
            ? (int) $source->equipment_room_id
            : null;
        if (! $resolvedRoomId && Schema::hasTable('rooms_table')) {
            $storageRoomQuery = DB::table('rooms_table')
                ->where('room_type', \App\Support\RoomCategories::STORAGE_TYPE);
            if (Schema::hasColumn('rooms_table', 'room_is_archived')) {
                $storageRoomQuery->where(function ($q) {
                    $q->whereNull('room_is_archived')->orWhere('room_is_archived', false);
                });
            }
            $fallbackRoomId = $storageRoomQuery->orderBy('room_id')->value('room_id');
            if ($fallbackRoomId) {
                $resolvedRoomId = (int) $fallbackRoomId;
            }
        }

        for ($i = 0; $i < $qty; $i++) {
            $equipment = [
                'equipment_name' => $name,
                'equipment_quantity' => 1,
            ];
            foreach ([
                'equipment_supplier_id' => $source->receiving_report_supplier_id
                    ?? $source->authority_purchase_supplier_id
                    ?? null,
                'equipment_tracking_mode' => 'Individual',
                'equipment_asset_tag' => \App\Support\EquipmentIdentity::nextAssetTag($name, null),
                'equipment_condition_status' => 'Good',
                'equipment_inventory_status' => 'Active',
                'equipment_purchase_date' => $source->receiving_report_date
                    ?? $source->authority_purchase_date
                    ?? $now->toDateString(),
                'equipment_purchase_cost' => $item->receiving_report_item_amount ?? $item->atp_amount ?? null,
                'equipment_acquired_date' => $now->toDateString(),
                'equipment_room_id' => $resolvedRoomId,
                'equipment_created_at' => $now,
            ] as $column => $value) {
                if ($column === 'equipment_room_id' && empty($value)) {
                    continue;
                }
                if (Schema::hasColumn('equipment_table', $column)) {
                    $equipment[$column] = $value;
                }
            }

            $insertedId = (int) DB::table('equipment_table')->insertGetId($equipment);
            \App\Support\EquipmentQrCodes::assignIfEligible($insertedId);
            if ($firstId === null) {
                $firstId = $insertedId;
            }
        }

        return $firstId;
    }

    private function onlyExisting(string $table, array $payload): array
    {
        if (!Schema::hasTable($table)) {
            return [];
        }

        return collect($payload)->filter(fn ($value, $column) => Schema::hasColumn($table, $column))->all();
    }

    private function storeVerificationPhotos(Request $request, int $reportId): array
    {
        if (!$request->hasFile('verification_photos')) {
            return [];
        }

        $paths = [];
        foreach ((array) $request->file('verification_photos') as $file) {
            if (!$file || !$file->isValid()) {
                continue;
            }
            $mime = (string) $file->getMimeType();
            if (!str_starts_with($mime, 'image/')) {
                continue;
            }
            $paths[] = $file->store('receiving-verifications/'.$reportId, 'public');
        }

        return array_values(array_filter($paths));
    }

    /**
     * Prefer uploaded/drawn signature image; otherwise store the typed officer name.
     */
    private function resolveSecondCountSignature(Request $request, string $typedName): string
    {
        $dataUrl = trim((string) $request->input('signature_image', ''));
        if (
            $dataUrl !== ''
            && str_starts_with($dataUrl, 'data:image/')
            && strlen($dataUrl) <= 2000000
        ) {
            return $dataUrl;
        }

        // Legacy pad draw still supported if present.
        $legacy = RisWorkflow::drawnOrName($request->input('signature_data'), '');
        if ($legacy !== '' && RisWorkflow::isDrawnSignature($legacy)) {
            return $legacy;
        }

        if ($request->hasFile('signature_file')) {
            $file = $request->file('signature_file');
            if ($file && $file->isValid()) {
                $mime = (string) $file->getMimeType();
                if (str_starts_with($mime, 'image/')) {
                    $binary = @file_get_contents($file->getRealPath());
                    if ($binary !== false && strlen($binary) <= 1500000) {
                        return 'data:'.$mime.';base64,'.base64_encode($binary);
                    }
                }
            }
        }

        return $typedName;
    }

    private function writeLog(?int $reportId, ?int $atpId, string $action, ?string $remarks, $officerId, ?string $status = null): void
    {
        if (!Schema::hasTable('receiving_logs_table')) {
            return;
        }

        DB::table('receiving_logs_table')->insert($this->onlyExisting('receiving_logs_table', [
            'receiving_report_id' => $reportId,
            'receiving_log_atp_id' => $atpId,
            'receiving_log_action' => $action,
            'receiving_log_status' => $status,
            'receiving_log_remarks' => $remarks,
            'receiving_log_officer_id' => $officerId,
            'receiving_log_created_at' => now(),
        ]));
    }

    /**
     * Filter bucket used by Receiving Logs Delivered / Returned cards.
     */
    private function logFilterBucket(object $log): string
    {
        $status = strtolower(trim((string) ($log->receiving_log_status ?? '')));
        $action = strtolower(trim((string) ($log->receiving_log_action ?? '')));
        $rrStatus = strtolower(trim((string) ($log->receiving_report_status ?? '')));

        if (
            $status === 'returned'
            || str_contains($action, 'return')
            || $rrStatus === 'returned'
        ) {
            return 'returned';
        }

        if (
            in_array($status, ['delivered', 'completed', 'accepted'], true)
            || str_contains($action, 'second count')
            || str_contains($action, 'deliver')
            || str_contains($action, 'accept')
            || str_contains($action, 'inventory')
            || in_array($rrStatus, ['completed', 'accepted'], true)
        ) {
            return 'accepted';
        }

        return 'all';
    }

    private function logStatusLabel(object $log): string
    {
        $status = trim((string) ($log->receiving_log_status ?? ''));
        if ($status !== '') {
            return $status === 'Completed' ? 'Delivered' : $status;
        }

        $bucket = $this->logFilterBucket($log);
        if ($bucket === 'accepted') {
            return 'Delivered';
        }
        if ($bucket === 'returned') {
            return 'Returned';
        }

        $rrStatus = trim((string) ($log->receiving_report_status ?? ''));
        if ($rrStatus === 'Completed' || $rrStatus === 'Accepted') {
            return 'Delivered';
        }

        return $rrStatus !== '' ? $rrStatus : '—';
    }

    private function safeQuery(callable $callback)
    {
        try {
            return $callback();
        } catch (\Throwable $e) {
            Log::error('Receiving query failed: '.$e->getMessage(), [
                'exception' => $e,
            ]);
            $this->queryError = config('app.debug')
                ? $e->getMessage()
                : 'Receiving records could not be loaded. Check the application log.';

            return collect();
        }
    }

    private function withQueryError(array $data): array
    {
        $data['queryError'] = $this->queryError;

        return $data;
    }

    private function filterInput(Request $request): array
    {
        return [
            'q' => trim((string) $request->query('q', '')),
            'from' => (string) $request->query('from', ''),
            'to' => (string) $request->query('to', ''),
        ];
    }

    private function filterRows($rows, Request $request, array $textFields, ?string $dateField)
    {
        $filters = $this->filterInput($request);
        $needle = mb_strtolower($filters['q']);

        return $rows->filter(function ($row) use ($needle, $filters, $textFields, $dateField) {
            if ($needle !== '') {
                $haystack = '';
                foreach ($textFields as $field) {
                    $haystack .= ' '.mb_strtolower((string) ($row->{$field} ?? ''));
                }
                if (!str_contains($haystack, $needle)) {
                    return false;
                }
            }

            if ($dateField && ($filters['from'] !== '' || $filters['to'] !== '')) {
                $raw = $row->{$dateField} ?? null;
                if (!$raw) {
                    return false;
                }
                try {
                    $date = \Carbon\Carbon::parse($raw)->toDateString();
                } catch (\Throwable $e) {
                    return false;
                }
                if ($filters['from'] !== '' && $date < $filters['from']) {
                    return false;
                }
                if ($filters['to'] !== '' && $date > $filters['to']) {
                    return false;
                }
            }

            return true;
        })->values();
    }

    private function fillRisReceivedBy(object $rr, string $officerName): void
    {
        if (!Schema::hasColumn('requisition_issue_slip_table', 'ris_received_by_signature')) {
            return;
        }

        $risId = (int) ($rr->receiving_report_ris_id ?? 0);
        if ($risId < 1 && !empty($rr->receiving_report_request_check_id)) {
            $linked = DB::table('request_check_table')
                ->leftJoin(
                    'authority_to_purchase_table',
                    'request_check_table.request_check_authority_purchase_id',
                    '=',
                    'authority_to_purchase_table.authority_purchase_id'
                )
                ->where('request_check_table.request_check_id', $rr->receiving_report_request_check_id)
                ->select('authority_to_purchase_table.authority_purchase_ris_id')
                ->first();
            $risId = (int) ($linked->authority_purchase_ris_id ?? 0);
        }

        if ($risId < 1) {
            return;
        }

        $payload = [
            'ris_received_by_signature' => $officerName,
        ];
        if (Schema::hasColumn('requisition_issue_slip_table', 'ris_received_by_date')) {
            $payload['ris_received_by_date'] = now()->toDateString();
        }

        DB::table('requisition_issue_slip_table')
            ->where('ris_id', $risId)
            ->where(function ($q) {
                $q->whereNull('ris_received_by_signature')->orWhere('ris_received_by_signature', '');
            })
            ->update($payload);
    }

    private function lockQueueRr($id)
    {
        $rr = DB::table('receiving_reports_table')
            ->where('receiving_report_id', $id)
            ->lockForUpdate()
            ->first();

        if (!$rr) {
            return back()->with('error', 'Receiving Report not found.');
        }

        if ((int) ($rr->receiving_report_is_archived ?? 0) === 1) {
            return back()->with('error', 'Archived Receiving Reports cannot be reviewed.');
        }

        if (!in_array($rr->receiving_report_status, ['Pending', 'Submitted', 'Resubmitted', 'Under Review'], true)) {
            return back()->with('error', 'Only submitted Receiving Reports can be reviewed.');
        }

        ReviewerAssignment::assertCanAct(
            isset($rr->receiving_report_assigned_reviewer_id)
                ? (int) $rr->receiving_report_assigned_reviewer_id
                : null,
            'Receiving Report'
        );

        return $rr;
    }

    private function notifyPurchaserRr($rr, string $title, string $message, string $type, ?string $link = '/purchaser/receiving-reports'): void
    {
        $ref = $rr->receiving_report_form_number ?? ('RR #' . $rr->receiving_report_id);
        WorkflowNotifier::toUser(
            $rr->receiving_report_submitted_by ?? null,
            WorkflowNotifier::ROLE_PURCHASER,
            $title,
            $ref . ': ' . $message,
            $type,
            'RR',
            (int) $rr->receiving_report_id,
            $link ?: '/purchaser/receiving-reports'
        );
    }

    /**
     * Second verification of the rows not yet counted: the Receiving Officer may correct the Purchaser's
     * received and damaged figures. Returns an error message, or the row updates to apply.
     *
     * @return string|array<int, array<string, mixed>>
     */
    private function inspectUnverifiedRows(Request $request, int $rrId)
    {
        $table = 'receiving_report_items_table';
        if (!Schema::hasColumn($table, 'receiving_report_item_damaged_qty')) {
            return [];
        }

        $hasVerified = Schema::hasColumn($table, 'receiving_report_item_verified');
        $hasConditionRemarks = Schema::hasColumn($table, 'receiving_report_item_condition_remarks');
        $hasSerialColumn = Schema::hasColumn($table, 'receiving_report_item_serial_number');
        $hasBrandColumn = Schema::hasColumn($table, 'receiving_report_item_brand');
        $received = (array) $request->input('received', []);
        $damaged = (array) $request->input('damaged', []);
        $damagedUnits = (array) $request->input('damaged_units', []);
        $remarks = (array) $request->input('damaged_remarks', []);
        $serialNumbers = (array) $request->input('serial_numbers', []);
        $brands = (array) $request->input('brands', []);
        $items = DB::table($table)->where('receiving_report_id', $rrId)->orderBy('receiving_report_item_id')->get();
        $parentQty = BackOrders::supported()
            ? DB::table(BackOrders::TABLE)
                ->whereIn('back_order_id', $items->pluck('receiving_report_item_back_order_id')->filter()->all())
                ->pluck('back_order_quantity', 'back_order_id')
            : collect();

        $seenSerials = [];
        if ($hasSerialColumn) {
            foreach ($items as $existingItem) {
                if ($hasVerified && !empty($existingItem->receiving_report_item_verified)) {
                    foreach (preg_split('/[\r\n,;]+/', (string) ($existingItem->receiving_report_item_serial_number ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
                        $k = mb_strtoupper(trim($part));
                        if ($k !== '') {
                            $seenSerials[$k] = trim($part);
                        }
                    }
                }
            }
        }
        $submittedSerials = [];

        $formPostedRows = $items->contains(fn ($it) => !($hasVerified && !empty($it->receiving_report_item_verified))
            && array_key_exists((int) $it->receiving_report_item_id, $received));

        $updates = [];
        foreach ($items->values() as $index => $item) {
            if ($hasVerified && !empty($item->receiving_report_item_verified)) {
                continue;
            }
            $itemId = (int) $item->receiving_report_item_id;
            $line = 'Item '.($index + 1);
            if ($formPostedRows && !array_key_exists($itemId, $received)) {
                return $line.' ('.trim((string) ($item->receiving_report_item_article ?? '')).') was added after this page was opened. Reload and count it before confirming.';
            }
            $ordered = $item->receiving_report_item_ordered_qty !== null ? (int) $item->receiving_report_item_ordered_qty : null;
            $limit = $parentQty->get((int) ($item->receiving_report_item_back_order_id ?? 0)) ?? $ordered;

            $qty = array_key_exists($itemId, $received) && $received[$itemId] !== null && $received[$itemId] !== ''
                ? max(0, (int) $received[$itemId])
                : max(0, (int) ($item->receiving_report_item_quantity ?? 0));
            if ($limit !== null && $qty > (int) $limit) {
                return $line.': received cannot exceed the '.(int) $limit.' ordered.';
            }
            $count = array_key_exists($itemId, $damaged) && $damaged[$itemId] !== null && $damaged[$itemId] !== ''
                ? max(0, (int) $damaged[$itemId])
                : BackOrders::damagedQty($item);
            if ($count > $qty) {
                return $line.': damaged quantity cannot exceed the '.$qty.' received.';
            }
            $note = array_key_exists($itemId, $remarks)
                ? trim((string) $remarks[$itemId])
                : trim((string) ($item->receiving_report_item_damage_remarks ?? ''));

            $row = [
                'receiving_report_item_quantity' => $qty,
                'receiving_report_item_damaged_qty' => $count,
                'receiving_report_item_damage_remarks' => $count > 0 && $note !== '' ? mb_substr($note, 0, 500) : null,
            ];
            if ($hasSerialColumn && array_key_exists($itemId, $serialNumbers)) {
                $rawSerial = (string) ($serialNumbers[$itemId] ?? '');
                $cleanSerials = [];
                foreach (preg_split('/[\r\n,;]+/', $rawSerial, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
                    $trimmed = mb_substr(trim($part), 0, 20);
                    if ($trimmed === '') {
                        continue;
                    }
                    $upper = mb_strtoupper($trimmed);
                    if (isset($seenSerials[$upper])) {
                        return $line.': duplicate serial number "'.$trimmed.'" in this Receiving Report.';
                    }
                    $seenSerials[$upper] = $trimmed;
                    $submittedSerials[$upper] = $trimmed;
                    $cleanSerials[] = $trimmed;
                }
                if ($qty === 0) {
                    $cleanSerials = [];
                } elseif (count($cleanSerials) > $qty) {
                    $cleanSerials = array_slice($cleanSerials, 0, $qty);
                }
                $row['receiving_report_item_serial_number'] = $cleanSerials !== [] ? implode("\n", $cleanSerials) : null;
            }
            if (
                $hasBrandColumn
                && trim((string) ($item->receiving_report_item_brand ?? '')) === ''
                && array_key_exists($itemId, $brands)
            ) {
                $brandVal = trim((string) ($brands[$itemId] ?? ''));
                if ($brandVal !== '') {
                    $row['receiving_report_item_brand'] = mb_substr($brandVal, 0, 120);
                }
            }
            if (Schema::hasColumn($table, 'receiving_report_item_condition')) {
                $row['receiving_report_item_condition'] = $limit !== null && $qty < (int) $limit ? 'short' : 'ok';
            }
            if ($hasConditionRemarks) {
                if ($count === 0) {
                    $row['receiving_report_item_condition_remarks'] = null;
                } elseif (array_key_exists($itemId, $damagedUnits)) {
                    $rawUnits = $damagedUnits[$itemId];
                    $unitNums = is_array($rawUnits)
                        ? $rawUnits
                        : preg_split('/[\s,;]+/', (string) $rawUnits, -1, PREG_SPLIT_NO_EMPTY);
                    $unitNums = collect($unitNums ?: [])
                        ->map(fn ($v) => (int) preg_replace('/[^\d]/', '', (string) $v))
                        ->filter(fn ($n) => $n >= 1 && $n <= $qty)
                        ->unique()
                        ->sort()
                        ->values()
                        ->all();
                    $row['receiving_report_item_condition_remarks'] = $unitNums !== []
                        ? ('Damaged units: '.implode(', ', array_map(fn ($n) => '#'.$n, $unitNums)))
                        : null;
                } else {
                    // Reconcile existing #N tags if damaged count changed without explicit unit toggles
                    $existingRemarks = (string) ($item->receiving_report_item_condition_remarks ?? '');
                    $existingNums = [];
                    if (preg_match_all('/#(\d+)/', $existingRemarks, $m)) {
                        $existingNums = collect($m[1])
                            ->map(fn ($n) => (int) $n)
                            ->filter(fn ($n) => $n >= 1 && $n <= $qty)
                            ->unique()
                            ->sort()
                            ->values()
                            ->all();
                    }
                    if (count($existingNums) !== $count) {
                        if (count($existingNums) > $count) {
                            $existingNums = array_slice($existingNums, 0, $count);
                        } else {
                            for ($u = 1; $u <= $qty && count($existingNums) < $count; $u++) {
                                if (! in_array($u, $existingNums, true)) {
                                    $existingNums[] = $u;
                                }
                            }
                            sort($existingNums);
                        }
                    }
                    $row['receiving_report_item_condition_remarks'] = $existingNums !== []
                        ? ('Damaged units: '.implode(', ', array_map(fn ($n) => '#'.$n, $existingNums)))
                        : null;
                }
            }
            if ($hasVerified) {
                $row['receiving_report_item_verified'] = 1;
            }
            $updates[$itemId] = $row;
        }

        if ($hasSerialColumn && $submittedSerials !== []) {
            $otherRows = DB::table('receiving_report_items_table as rri')
                ->join('receiving_reports_table as rr', 'rr.receiving_report_id', '=', 'rri.receiving_report_id')
                ->where('rri.receiving_report_id', '!=', $rrId)
                ->whereNotNull('rri.receiving_report_item_serial_number')
                ->where('rri.receiving_report_item_serial_number', '!=', '')
                ->whereNotIn('rr.receiving_report_status', ['Rejected', 'Voided', 'Cancelled', 'Returned'])
                ->when(
                    Schema::hasColumn('receiving_reports_table', 'receiving_report_is_archived'),
                    fn ($q) => $q->where(fn ($w) => $w->whereNull('rr.receiving_report_is_archived')->orWhere('rr.receiving_report_is_archived', 0))
                )
                ->get(['rri.receiving_report_item_serial_number', 'rr.receiving_report_form_number', 'rr.receiving_report_id']);
            foreach ($otherRows as $other) {
                foreach (preg_split('/[\r\n,;]+/', (string) $other->receiving_report_item_serial_number, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
                    $k = mb_strtoupper(trim($part));
                    if ($k !== '' && isset($submittedSerials[$k])) {
                        $label = $other->receiving_report_form_number ?: ('RR #'.$other->receiving_report_id);
                        return 'Duplicate serial number "'.$submittedSerials[$k].'" — already exists on '.$label.'.';
                    }
                }
            }
        }

        return $updates;
    }

    private function resolveRrPaymentPath(object $rr): ?string
    {
        if (! empty($rr->receiving_report_petty_cash_id)) {
            return ProcurementPaymentPath::CASH_ADVANCE;
        }

        $raw = $rr->authority_purchase_payment_path ?? ($rr->request_check_funding_type ?? null);
        if (! $raw && ! empty($rr->receiving_report_atp_id) && Schema::hasTable('authority_to_purchase_table')) {
            $raw = DB::table('authority_to_purchase_table')
                ->where('authority_purchase_id', $rr->receiving_report_atp_id)
                ->value('authority_purchase_payment_path');
        }
        if (! $raw && ! empty($rr->receiving_report_request_check_id) && Schema::hasTable('request_check_table')) {
            $raw = DB::table('request_check_table')
                ->where('request_check_id', $rr->receiving_report_request_check_id)
                ->value('request_check_funding_type');
        }

        return ProcurementPaymentPath::normalize($raw);
    }

    /**
     * @param  array<int, array<string, mixed>>  $updates
     */
    private function markRowsVerified(array $updates): void
    {
        foreach ($updates as $itemId => $row) {
            DB::table('receiving_report_items_table')->where('receiving_report_item_id', $itemId)->update($row);
        }
    }

    private function replacementRoomId(object $rr, $atp): ?int
    {
        if (!Schema::hasTable('reports_table') || !Schema::hasColumn('reports_table', 'report_room_id')) {
            return null;
        }

        $risId = $rr->receiving_report_ris_id ?? null;
        if (!$risId && $atp && !empty($atp->authority_purchase_ris_id)) {
            $risId = $atp->authority_purchase_ris_id;
        }
        if (!$risId && !empty($rr->receiving_report_atp_id) && Schema::hasTable('authority_to_purchase_table')) {
            $risId = DB::table('authority_to_purchase_table')
                ->where('authority_purchase_id', $rr->receiving_report_atp_id)
                ->value('authority_purchase_ris_id');
        }
        if (!$risId || !Schema::hasTable('requisition_issue_slip_table')) {
            return null;
        }

        $procurementRequestId = DB::table('requisition_issue_slip_table')
            ->where('ris_id', $risId)
            ->value('ris_procurement_request_id');
        if (!$procurementRequestId || !Schema::hasTable('procurement_requests_table')) {
            return null;
        }

        $reportId = DB::table('procurement_requests_table')
            ->where('procurement_request_id', $procurementRequestId)
            ->value('procurement_request_report_id');
        if (!$reportId) {
            return null;
        }

        $roomId = DB::table('reports_table')->where('report_id', $reportId)->value('report_room_id');
        if (!$roomId) {
            return null;
        }

        if (Schema::hasTable('rooms_table') && Schema::hasColumn('rooms_table', 'room_id')) {
            $exists = DB::table('rooms_table')->where('room_id', $roomId)->exists();
            if (!$exists) {
                return null;
            }
        }

        return (int) $roomId;
    }

    private function notifyAdminPendingStock(object $rr, int $pendingLines): void
    {
        $ref = $rr->receiving_report_form_number ?? ('RR #'.$rr->receiving_report_id);
        WorkflowNotifier::toRole(
            WorkflowNotifier::ROLE_ADMIN,
            'Received items ready to Add to inventory',
            $ref.' has '.$pendingLines.' accepted line'.($pendingLines === 1 ? '' : 's')
                .'. Open Inventory → Add to inventory, tick the RR lines to add, then tag/QR as needed.',
            'rr_stock_pending',
            'RR',
            (int) $rr->receiving_report_id,
            '/admin/inventory'
        );
    }

    private function notifyMaintenanceUntaggedStock(object $rr, int $created): void
    {
        $this->notifyAdminPendingStock($rr, $created);
    }

    public function storeSavedSignature(Request $request)
    {
        $validated = $request->validate([
            'signature_label' => ['nullable', 'string', 'max:120'],
            'signature_image' => ['nullable', 'string', 'max:2000000'],
            'signature_file' => ['nullable', 'image', 'max:2048'],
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
}
