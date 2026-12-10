<?php

namespace App\Http\Controllers;

use App\Services\DocumentWorkflowService;
use App\Support\DocumentUrgency;
use App\Services\LiquidationReportExporter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use App\Support\BackOrders;
use App\Support\LrFormNumber;
use App\Support\ProcurementPaymentPath;
use App\Support\PurchaserDocumentAccess;
use App\Support\ReviewerAssignment;
use App\Support\RfcAtpLinks;
use App\Support\WorkflowNotifier;
use App\Support\LiquidationDeadline;
use App\Support\ProcurementDraftLabel;
use App\Support\ProcurementPortal;
use App\Support\PettyCashWorkflowSync;

class LiquidationReportController extends Controller
{
    private const ACTIVE_STATUSES = [
        'Draft', 'Submitted', 'Under Review', 'Minor Revision', 'Resubmitted', 'Pending Admin Approval', 'Approved',
    ];

    public function index(Request $request)
    {
        $archiveView = $request->query('view') === 'archive';
        $query = $this->liqBaseQuery();
        PurchaserDocumentAccess::scopeOwned($query, 'liq', 'liquidation_reports_table');

        DocumentWorkflowService::applyArchiveFilter(
            $query,
            'liquidation_reports_table.liquidation_report_is_archived',
            $archiveView
        );

        if ($request->filled('search')) {
            $search = '%' . $request->search . '%';
            $query->where(function ($sub) use ($search) {
                $sub->where('liquidation_reports_table.liquidation_report_form_number', 'LIKE', $search)
                    ->orWhere('liquidation_reports_table.liquidation_report_employee_name', 'LIKE', $search)
                    ->orWhere('liquidation_reports_table.liquidation_report_purpose', 'LIKE', $search)
                    ->orWhere('receiving_reports_table.receiving_report_form_number', 'LIKE', $search);
            });
        }

        if ($request->filled('status')) {
            if ($request->status === 'Submitted') {
                $query->whereIn('liquidation_reports_table.liquidation_report_status', ['Submitted', 'Under Review', 'Resubmitted', 'Pending Admin Approval']);
            } elseif ($request->status === 'Overdue') {
                // In preparation is never overdue; only returned revisions past the 15-day deadline.
                $query->where('liquidation_reports_table.liquidation_report_status', 'Minor Revision')
                    ->whereNotNull('liquidation_reports_table.liquidation_report_submission_deadline')
                    ->whereDate('liquidation_reports_table.liquidation_report_submission_deadline', '<', now()->toDateString());
            } else {
                $query->where('liquidation_reports_table.liquidation_report_status', $request->status);
            }
        }

        if ($request->filled('date')) {
            $query->whereDate('liquidation_reports_table.liquidation_report_date_submitted', $request->date);
        }

        DocumentUrgency::select($query, 'LIQ');
        $spotlightQuery = clone $query;
        $reports = DocumentWorkflowService::orderOwnUnfinishedFirst(
            $query,
            'liquidation_reports_table.liquidation_report_status'
        )
            ->orderByDesc('liquidation_reports_table.liquidation_report_created_at')
            ->paginate(8)
            ->withQueryString();

        $viewLiqId = (int) ($request->query('view_liq') ?: 0);
        if (
            $viewLiqId
            && !$reports->getCollection()->contains(fn ($row) => (int) $row->liquidation_report_id === $viewLiqId)
        ) {
            $spotlight = $spotlightQuery
                ->where('liquidation_reports_table.liquidation_report_id', $viewLiqId)
                ->first();
            if ($spotlight) {
                $reports->setCollection($reports->getCollection()->prepend($spotlight));
            }
        }

        $summary = $this->liqStatusSummary();

        $eligibleRrs = $this->eligibleRrQuery()->get();
        $rrPrefill = $this->buildRrPrefill($eligibleRrs);
        $items = $this->itemsFor($reports->getCollection()->pluck('liquidation_report_id'));
        $attachments = $this->attachmentsFor($reports->getCollection()->pluck('liquidation_report_id'));
        $savedSignatures = \App\Support\UserSignatureLibrary::forUser((int) auth()->id());

        $overdueBag = LiquidationDeadline::syncAndCollectForUser((int) auth()->id());
        LiquidationDeadline::ensureNotifications((int) auth()->id(), $overdueBag);

        // Refresh open rows on this page so deadline / days_lapse match what we just synced.
        $overdueIds = collect($overdueBag['liquidations'])->pluck('liquidation_report_id')->map(fn ($id) => (int) $id)->all();
        $reports->setCollection($reports->getCollection()->map(function ($row) use ($overdueBag) {
            foreach ($overdueBag['liquidations'] as $overdue) {
                if ((int) $overdue->liquidation_report_id === (int) $row->liquidation_report_id) {
                    $row->liquidation_report_submission_deadline = $overdue->liquidation_report_submission_deadline;
                    $row->liquidation_report_days_lapse = $overdue->liquidation_report_days_lapse;
                    break;
                }
            }

            return $row;
        }));

        return view('purchaser.liquidation-reports.index', compact(
            'reports', 'archiveView', 'summary', 'eligibleRrs', 'rrPrefill', 'items', 'attachments', 'savedSignatures'
        ) + [
            'selectedRrId' => $request->query('selected_rr'),
            'viewLiqId' => $viewLiqId ?: null,
            'overdueLiquidations' => $overdueBag['liquidations'],
            'overduePendingRrs' => $overdueBag['pending_rrs'],
            'overdueIds' => $overdueIds,
        ]);
    }

    public function store(Request $request)
    {
        $isDraft = $request->input('save_action', 'draft') === 'draft';
        $validated = $this->validateLiq($request, $isDraft);

        if ($error = $this->rrEligibilityError($validated['liquidation_report_receiving_report_id'] ?? null, null, !$isDraft)) {
            return back()->withInput()->with('error', $error);
        }
        $validated = $this->applyServerAdvance($validated, $validated['liquidation_report_receiving_report_id'] ?? null);

        return DB::transaction(function () use ($request, $validated, $isDraft) {
            $lockRrId = (int) ($validated['liquidation_report_receiving_report_id'] ?? 0);
            if ($lockRrId > 0) {
                DB::table('receiving_reports_table')->where('receiving_report_id', $lockRrId)->lockForUpdate()->first();
                if ($this->hasBlocking($lockRrId)) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'liquidation_report_receiving_report_id' => 'A Liquidation Report already exists for the selected Receiving Report.',
                    ]);
                }
            }
            $reviewerId = !$isDraft
                ? ReviewerAssignment::resolve($request, WorkflowNotifier::ROLE_ACCOUNTING)
                : null;
            $payload = $this->payloadFromValidated($validated, $isDraft, null);
            if ($reviewerId && Schema::hasColumn('liquidation_reports_table', 'liquidation_report_assigned_reviewer_id')) {
                $payload['liquidation_report_assigned_reviewer_id'] = $reviewerId;
            }
            $id = DB::table('liquidation_reports_table')->insertGetId($payload);
            $this->replaceItems($id, $validated['items'] ?? []);
            if (!$isDraft && !$this->hasCompleteLiqItem($id)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'items' => 'Add at least one expense line before submitting.',
                ]);
            }
            $this->recalcTotals($id, $validated['items'] ?? [], $validated['liquidation_report_amount_advance'] ?? null, $validated['liquidation_report_other_income'] ?? null);
            $this->storeAttachments($request, $id);

            if (!$isDraft) {
                $refError = $this->assertExpenseLineRefs($id);
                if ($refError) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'items' => $refError,
                    ]);
                }
                if ($moneyError = $this->assertLrMoneyMatchesRr($id, $validated['liquidation_report_receiving_report_id'] ?? null)) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'items' => $moneyError,
                    ]);
                }
                $orError = $this->assertHasSupportingReceipt($id, $validated['liquidation_report_receiving_report_id'] ?? null);
                if ($orError) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'attachments' => $orError,
                    ]);
                }
                $cashError = $this->assertCashReturnedWhenBalancePositive($id, $validated);
                if ($cashError) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'liquidation_report_cash_returned_or_no' => $cashError,
                    ]);
                }
                $this->notifyAccountingLiq($id, $reviewerId);
            }

            return ProcurementPortal::redirect('liq.index')->with(
                'success',
                $isDraft ? ProcurementDraftLabel::flashSaved('Liquidation Report') : 'Liquidation Report submitted to Accounting.'
            );
        });
    }

    public function update(Request $request, $id)
    {
        $liq = $this->find($id);
        if (!$liq || !$this->isEditable($liq)) {
            return back()->with('error', ProcurementDraftLabel::onlyEditableError('Liquidation Reports'));
        }

        $isDraft = $request->input('save_action', 'draft') === 'draft';
        $validated = $this->validateLiq($request, $isDraft);
        $rrId = $validated['liquidation_report_receiving_report_id'] ?? $liq->liquidation_report_receiving_report_id;

        if ($error = $this->rrEligibilityError($rrId, $id, !$isDraft)) {
            return back()->withInput()->with('error', $error);
        }
        $validated = $this->applyServerAdvance($validated, $rrId);

        return DB::transaction(function () use ($request, $validated, $liq, $isDraft, $id, $rrId) {
            $reviewerId = !$isDraft
                ? ReviewerAssignment::resolve($request, WorkflowNotifier::ROLE_ACCOUNTING)
                : null;
            $payload = $this->payloadFromValidated($validated, $isDraft, $liq);
            unset($payload['liquidation_report_created_at']);
            if (!$isDraft && Schema::hasColumn('liquidation_reports_table', 'liquidation_report_revision_notes')) {
                $payload['liquidation_report_revision_notes'] = null;
            }
            if ($reviewerId && Schema::hasColumn('liquidation_reports_table', 'liquidation_report_assigned_reviewer_id')) {
                $payload['liquidation_report_assigned_reviewer_id'] = $reviewerId;
            }
            DB::table('liquidation_reports_table')->where('liquidation_report_id', $id)->update($payload);
            $this->replaceItems($id, $validated['items'] ?? []);
            if (!$isDraft && !$this->hasCompleteLiqItem($id)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'items' => 'Add at least one expense line before submitting.',
                ]);
            }
            $this->recalcTotals($id, $validated['items'] ?? [], $validated['liquidation_report_amount_advance'] ?? null, $validated['liquidation_report_other_income'] ?? null);
            $this->deleteRequestedAttachments($request, $id);
            $this->storeAttachments($request, $id);

            if (!$isDraft) {
                $refError = $this->assertExpenseLineRefs($id);
                if ($refError) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'items' => $refError,
                    ]);
                }
                if ($moneyError = $this->assertLrMoneyMatchesRr($id, $rrId)) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'items' => $moneyError,
                    ]);
                }
                $orError = $this->assertHasSupportingReceipt($id, $validated['liquidation_report_receiving_report_id'] ?? $liq->liquidation_report_receiving_report_id);
                if ($orError) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'attachments' => $orError,
                    ]);
                }
                $cashError = $this->assertCashReturnedWhenBalancePositive($id, $validated);
                if ($cashError) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'liquidation_report_cash_returned_or_no' => $cashError,
                    ]);
                }
                $this->notifyAccountingLiq($id, $reviewerId);
            }

            return ProcurementPortal::redirect('liq.index')->with(
                'success',
                $isDraft ? 'Liquidation Report updated.' : 'Liquidation Report submitted to Accounting.'
            );
        });
    }

    public function submit($id)
    {
        $reviewerId = ReviewerAssignment::resolve(request(), WorkflowNotifier::ROLE_ACCOUNTING);

        return DB::transaction(function () use ($id, $reviewerId) {
            $liq = DB::table('liquidation_reports_table')->where('liquidation_report_id', $id)->lockForUpdate()->first();
            if (!$liq || !$this->isEditable($liq)) {
                return back()->with('error', 'This Liquidation Report cannot be submitted.');
            }
            PurchaserDocumentAccess::assertOwns($liq, 'liq');

            if (
                blank($liq->liquidation_report_employee_name)
                || blank($liq->liquidation_report_purpose)
                || $liq->liquidation_report_amount_advance === null
            ) {
                return back()->with('error', 'Complete employee, purpose, and amount advanced before submitting.');
            }

            if (blank($liq->liquidation_report_submitted_by_signature ?? null)) {
                return back()->with('error', 'Add your Purchaser signature before submitting this Liquidation Report.');
            }

            if ($error = $this->rrEligibilityError($liq->liquidation_report_receiving_report_id, $id, true)) {
                return back()->with('error', $error);
            }

            if (!$this->hasCompleteLiqItem($id)) {
                return back()->with('error', 'Add at least one expense line before submitting.');
            }

            if ($refError = $this->assertExpenseLineRefs($id)) {
                return back()->with('error', $refError);
            }

            if ($moneyError = $this->assertLrMoneyMatchesRr($id, $liq->liquidation_report_receiving_report_id)) {
                return back()->with('error', $moneyError.' Open Edit to correct it.');
            }

            if ($orError = $this->assertHasSupportingReceipt($id, $liq->liquidation_report_receiving_report_id)) {
                return back()->with('error', $orError);
            }

            $cashError = $this->assertCashReturnedWhenBalancePositive($id, [
                'liquidation_report_cash_returned_or_no' => $liq->liquidation_report_cash_returned_or_no ?? null,
            ]);
            if ($cashError) {
                return back()->with('error', $cashError);
            }

            $wasRevision = $liq->liquidation_report_status === 'Minor Revision';
            $update = [
                'liquidation_report_status' => $wasRevision ? 'Resubmitted' : 'Submitted',
                'liquidation_report_review_stage' => 'accounting',
                'liquidation_report_submitted_by' => auth()->id(),
                'liquidation_report_submitted_at' => now(),
                'liquidation_report_date_submitted' => now()->toDateString(),
                'liquidation_report_submitted_by_date' => now()->toDateString(),
                'liquidation_report_days_lapse' => LiquidationDeadline::daysLapsed(
                    $liq->liquidation_report_submission_deadline,
                    now()->toDateString()
                ),
                'liquidation_report_updated_at' => now(),
            ];
            if (Schema::hasColumn('liquidation_reports_table', 'liquidation_report_revision_notes')) {
                $update['liquidation_report_revision_notes'] = null;
            }
            if (Schema::hasColumn('liquidation_reports_table', 'liquidation_report_form_number')) {
                $update['liquidation_report_form_number'] = LrFormNumber::allocateOnSubmit($liq->liquidation_report_form_number ?? null);
            }
            if (Schema::hasColumn('liquidation_reports_table', 'liquidation_report_assigned_reviewer_id')) {
                $update['liquidation_report_assigned_reviewer_id'] = $reviewerId;
            }
            DB::table('liquidation_reports_table')->where('liquidation_report_id', $id)->update($update);

            $this->notifyAccountingLiq($id, $reviewerId);

            return back()->with('success', 'Liquidation Report submitted to Accounting.');
        });
    }

    public function archive($id)
    {
        $liq = $this->find($id);
        if (!$liq || !in_array($liq->liquidation_report_status, ['Approved', 'Rejected'], true)) {
            return back()->with('error', 'Only approved or rejected Liquidation Reports can be archived.');
        }
        DocumentWorkflowService::setArchived(
            'liquidation_reports_table',
            'liquidation_report_id',
            $id,
            'liquidation_report_is_archived',
            'liquidation_report_updated_at',
            true
        );
        return back()->with('success', 'Liquidation Report archived.');
    }

    public function restore($id)
    {
        $liq = $this->find($id);
        if (!$liq) {
            return back()->with('error', 'Liquidation Report not found.');
        }
        DocumentWorkflowService::setArchived(
            'liquidation_reports_table',
            'liquidation_report_id',
            $id,
            'liquidation_report_is_archived',
            'liquidation_report_updated_at',
            false
        );
        return back()->with('success', 'Liquidation Report restored.');
    }

    public function downloadAttachment($id, $attachmentId)
    {
        $liq = $this->find($id);
        abort_if(!$liq, 404);

        $attachment = DB::table('liquidation_report_attachments_table')
            ->where('liquidation_attachment_id', $attachmentId)
            ->where('liquidation_report_id', $id)
            ->first();
        abort_if(!$attachment, 404);
        $path = storage_path('app/public/' . $attachment->liquidation_attachment_path);
        abort_if(!is_file($path), 404);
        $safeName = str_replace(['"', "\r", "\n", '\\'], '', basename((string) ($attachment->liquidation_attachment_original_name ?: 'attachment')));
        return response()->file($path, [
            'Content-Disposition' => 'inline; filename="' . ($safeName !== '' ? $safeName : 'attachment') . '"',
        ]);
    }

    public function exportExcel($id, LiquidationReportExporter $exporter)
    {
        return $exporter->downloadExcel($this->loadForExport($id));
    }

    public function exportWord($id, LiquidationReportExporter $exporter)
    {
        return $exporter->downloadWord($this->loadForExport($id));
    }

    public function exportBlankExcel(LiquidationReportExporter $exporter)
    {
        return $exporter->downloadExcel();
    }

    public function exportBlankWord(LiquidationReportExporter $exporter)
    {
        return $exporter->downloadWord();
    }

    public static function reviewBaseQuery()
    {
        return DB::table('liquidation_reports_table')
            ->leftJoin(
                'receiving_reports_table',
                'liquidation_reports_table.liquidation_report_receiving_report_id',
                '=',
                'receiving_reports_table.receiving_report_id'
            )
            ->select(
                'liquidation_reports_table.*',
                'receiving_reports_table.receiving_report_form_number'
            );
    }

    private function loadForExport($id): array
    {
        $liq = $this->liqBaseQuery()->where('liquidation_reports_table.liquidation_report_id', $id)->first();
        abort_if(!$liq, 404);
        PurchaserDocumentAccess::assertOwns($liq, 'liq');
        $items = DB::table('liquidation_report_items_table')
            ->where('liquidation_report_id', $id)
            ->orderBy('liquidation_item_id')
            ->get();
        return compact('liq', 'items');
    }

    private function validateLiq(Request $request, bool $isDraft): array
    {
        return $request->validate([
            'save_action' => ['required', 'in:draft,submit'],
            'liquidation_report_receiving_report_id' => [$isDraft ? 'nullable' : 'required', 'integer', 'exists:receiving_reports_table,receiving_report_id'],
            'liquidation_report_employee_name' => [$isDraft ? 'nullable' : 'required', 'string', 'max:120'],
            'liquidation_report_cheque_number' => ['nullable', 'string', 'max:'.\App\Support\InputLimits::SHORT],
            'liquidation_report_purpose' => [$isDraft ? 'nullable' : 'required', 'string', 'max:'.\App\Support\InputLimits::NOTES],
            'liquidation_report_amount_advance' => [$isDraft ? 'nullable' : 'required', 'numeric', 'min:0', 'max:'.\App\Support\InputLimits::COST],
            'liquidation_report_date_released' => ['nullable', 'date'],
            'liquidation_report_charge_to_account' => ['nullable', 'string', 'max:'.\App\Support\InputLimits::SHORT],
            'liquidation_report_activity_end_date' => ['nullable', 'date'],
            'liquidation_report_submission_deadline' => ['nullable', 'date'],
            'liquidation_report_date_submitted' => ['nullable', 'date'],
            'liquidation_report_submitted_by_date' => ['nullable', 'date'],
            'liquidation_report_days_lapse' => ['nullable', 'integer', 'min:0', 'max:99999'],
            'liquidation_report_other_income' => ['nullable', 'numeric', 'min:0', 'max:'.\App\Support\InputLimits::COST],
            'liquidation_report_cash_returned_or_no' => ['nullable', 'string', 'max:100'],
            'liquidation_report_submitted_by_name' => [$isDraft ? 'nullable' : 'required', 'string', 'max:120'],
            'liquidation_report_submitted_by_signature' => [$isDraft ? 'nullable' : 'required', 'string', 'max:2000000'],
            'items' => ['nullable', 'array', 'max:20'],
            'items.*.particulars' => ['nullable', 'string', 'max:'.\App\Support\InputLimits::NOTES],
            'items.*.amount' => ['nullable', 'numeric', 'min:0', 'max:'.\App\Support\InputLimits::COST],
            'items.*.actual_amount' => ['nullable', 'numeric', 'min:0', 'max:'.\App\Support\InputLimits::COST],
            'items.*.actual_total' => ['nullable', 'numeric', 'min:0', 'max:'.\App\Support\InputLimits::COST],
            'items.*.ref_no' => ['nullable', 'string', 'max:'.\App\Support\InputLimits::SHORT],
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx', 'max:10240'],
            'delete_attachments' => ['nullable', 'array'],
            'delete_attachments.*' => ['integer'],
        ]);
    }

    private function payloadFromValidated(array $validated, bool $isDraft, $existing): array
    {
        $now = now();
        $wasRevision = $existing && $existing->liquidation_report_status === 'Minor Revision';
        $status = $isDraft
            ? ($wasRevision ? 'Minor Revision' : 'Draft')
            : ($wasRevision ? 'Resubmitted' : 'Submitted');
        $submittedDate = $isDraft
            ? ($existing?->liquidation_report_date_submitted ?? null)
            : $now->toDateString();
        $activityEnd = $validated['liquidation_report_activity_end_date'] ?? null;
        $dateReleased = $validated['liquidation_report_date_released'] ?? null;
        // In preparation: do not start the 15-day clock from create date — only from activity end / release.
        // Deadline and days lapse are system-computed; a deadline set on return stays in place.
        $deadline = $wasRevision && !empty($existing?->liquidation_report_submission_deadline)
            ? (string) $existing->liquidation_report_submission_deadline
            : LiquidationDeadline::resolveDeadline(
                $activityEnd,
                $dateReleased,
                null
            );
        $daysAsOf = $isDraft ? null : ($submittedDate ?: $now->toDateString());
        $manualDaysLapse = null;

        $row = [
            'liquidation_report_receiving_report_id' => $validated['liquidation_report_receiving_report_id'] ?? ($existing?->liquidation_report_receiving_report_id ?? null),
            'liquidation_report_employee_name' => $validated['liquidation_report_employee_name'] ?? null,
            'liquidation_report_cheque_number' => $validated['liquidation_report_cheque_number'] ?? null,
            'liquidation_report_purpose' => $validated['liquidation_report_purpose'] ?? null,
            'liquidation_report_amount_advance' => $validated['liquidation_report_amount_advance'] ?? null,
            'liquidation_report_date_released' => $dateReleased,
            'liquidation_report_charge_to_account' => $validated['liquidation_report_charge_to_account'] ?? null,
            'liquidation_report_activity_end_date' => $activityEnd,
            'liquidation_report_submission_deadline' => $deadline,
            'liquidation_report_date_submitted' => $submittedDate,
            'liquidation_report_days_lapse' => $manualDaysLapse !== null
                ? $manualDaysLapse
                : ($isDraft ? null : LiquidationDeadline::daysLapsed($deadline, $daysAsOf)),
            'liquidation_report_other_income' => $validated['liquidation_report_other_income'] ?? null,
            'liquidation_report_cash_returned_or_no' => $validated['liquidation_report_cash_returned_or_no'] ?? null,
            'liquidation_report_submitted_by_signature' => \App\Support\RisWorkflow::drawnOrName(
                $validated['liquidation_report_submitted_by_signature'] ?? null,
                trim((string) ($validated['liquidation_report_submitted_by_name'] ?? (auth()->user()->user_full_name ?? '')))
            ),
            'liquidation_report_submitted_by_date' => $validated['liquidation_report_submitted_by_date'] ?? $submittedDate,
            'liquidation_report_status' => $status,
            'liquidation_report_review_stage' => $isDraft ? ($existing?->liquidation_report_review_stage ?? null) : 'accounting',
            'liquidation_report_submitted_by' => $isDraft ? ($existing?->liquidation_report_submitted_by ?? null) : auth()->id(),
            'liquidation_report_submitted_at' => $isDraft ? ($existing?->liquidation_report_submitted_at ?? null) : $now,
            'liquidation_report_is_archived' => 0,
            'liquidation_report_updated_at' => $now,
        ];

        if (Schema::hasColumn('liquidation_reports_table', 'liquidation_report_form_number')) {
            $row['liquidation_report_form_number'] = $isDraft
                ? ($wasRevision ? ($existing?->liquidation_report_form_number ?? null) : null)
                : LrFormNumber::allocateOnSubmit($existing?->liquidation_report_form_number ?? null);
        }

        $rrId = (int) ($row['liquidation_report_receiving_report_id'] ?? 0);

        if (!$existing) {
            $row['liquidation_report_created_by'] = auth()->id();
            $row['liquidation_report_created_at'] = $now;
            if (Schema::hasColumn('liquidation_reports_table', 'liquidation_report_request_no')) {
                $rfcId = $rrId > 0
                    ? (int) DB::table('receiving_reports_table')->where('receiving_report_id', $rrId)->value('receiving_report_request_check_id')
                    : 0;
                $requestNo = $rfcId > 0
                    ? \App\Support\ProcurementRequestNumber::resolveFromRfc($rfcId)
                    : null;
                if ($requestNo) {
                    $row['liquidation_report_request_no'] = $requestNo;
                }
            }
        }

        if (
            Schema::hasColumn('liquidation_reports_table', 'liquidation_report_procurement_request_id')
            && $rrId > 0
            && empty($row['liquidation_report_procurement_request_id'] ?? null)
        ) {
            $procurementId = 0;
            if (Schema::hasColumn('receiving_reports_table', 'receiving_report_procurement_request_id')) {
                $procurementId = (int) DB::table('receiving_reports_table')
                    ->where('receiving_report_id', $rrId)
                    ->value('receiving_report_procurement_request_id');
            }
            if (
                $procurementId < 1
                && Schema::hasColumn('receiving_reports_table', 'receiving_report_ris_id')
                && Schema::hasColumn('requisition_issue_slip_table', 'ris_procurement_request_id')
            ) {
                $risId = (int) DB::table('receiving_reports_table')
                    ->where('receiving_report_id', $rrId)
                    ->value('receiving_report_ris_id');
                if ($risId > 0) {
                    $procurementId = (int) DB::table('requisition_issue_slip_table')
                        ->where('ris_id', $risId)
                        ->value('ris_procurement_request_id');
                }
            }
            if ($procurementId > 0) {
                $row['liquidation_report_procurement_request_id'] = $procurementId;
            }
        }

        return $row;
    }

    private function replaceItems($id, array $items): void
    {
        DB::table('liquidation_report_items_table')->where('liquidation_report_id', $id)->delete();
        $rows = [];
        foreach ($items as $row) {
            $particulars = $row['particulars'] ?? null;
            $amount = $row['amount'] ?? null;
            $actual = $row['actual_amount'] ?? null;
            $total = $row['actual_total'] ?? $actual;
            if (blank($particulars) && $amount === null && $actual === null) {
                continue;
            }
            $variance = round(((float) ($amount ?? 0)) - ((float) ($total ?? 0)), 2);
            $rows[] = [
                'liquidation_report_id' => $id,
                'liquidation_item_particulars' => $particulars,
                'liquidation_item_particulars_amount' => $amount,
                'liquidation_item_actual_breakdown_amount' => $actual,
                'liquidation_item_actual_total_amount' => $total,
                'liquidation_item_variance' => $variance,
                'liquidation_item_ref_no' => $row['ref_no'] ?? null,
            ];
        }
        if ($rows !== []) {
            DB::table('liquidation_report_items_table')->insert($rows);
        }
    }

    private function recalcTotals($id, array $items = [], $headerAdvance = null, $otherIncome = null): void
    {
        $advance = 0.0;
        $actual = 0.0;
        foreach ($items as $row) {
            $advance += (float) ($row['amount'] ?? 0);
            $actual += (float) ($row['actual_total'] ?? $row['actual_amount'] ?? 0);
        }
        $amtAdvanced = $headerAdvance !== null && $headerAdvance !== '' ? (float) $headerAdvance : $advance;
        $extra = $otherIncome !== null && $otherIncome !== '' ? (float) $otherIncome : 0.0;

        DB::table('liquidation_reports_table')->where('liquidation_report_id', $id)->update([
            'liquidation_report_summary_amt_advanced' => $amtAdvanced,
            'liquidation_report_summary_actual_expense' => $actual,
            'liquidation_report_summary_balance' => round(($amtAdvanced + $extra) - $actual, 2),
        ]);
    }

    /**
     * Require an OR / SI reference number on every expense line that has actual spend.
     */
    private function assertExpenseLineRefs($liqId): ?string
    {
        $missing = DB::table('liquidation_report_items_table')
            ->where('liquidation_report_id', (int) $liqId)
            ->where(function ($q) {
                $q->whereNotNull('liquidation_item_particulars')
                    ->where('liquidation_item_particulars', '!=', '');
            })
            ->where(function ($q) {
                $q->where('liquidation_item_actual_total_amount', '>', 0)
                    ->orWhere('liquidation_item_actual_breakdown_amount', '>', 0);
            })
            ->where(function ($q) {
                $q->whereNull('liquidation_item_ref_no')
                    ->orWhereRaw("TRIM(liquidation_item_ref_no) = ''");
            })
            ->count();

        if ($missing > 0) {
            return 'Enter the Official Receipt / Invoice REF. No. for every expense line ('.$missing.' '.($missing === 1 ? 'line is' : 'lines are').' missing a REF. No.).';
        }

        return null;
    }

    /**
     * Require at least one Official Receipt / supporting document (either attached on the LR or inherited from the RR).
     */
    private function assertHasSupportingReceipt($liqId, $rrId = null): ?string
    {
        $hasLiqAttachment = Schema::hasTable('liquidation_report_attachments_table')
            && DB::table('liquidation_report_attachments_table')
                ->where('liquidation_report_id', (int) $liqId)
                ->exists();
        if ($hasLiqAttachment) {
            return null;
        }

        if ($rrId && Schema::hasColumn('receiving_reports_table', 'receiving_report_or_attachment_path')) {
            $rrOrPath = trim((string) (DB::table('receiving_reports_table')
                ->where('receiving_report_id', (int) $rrId)
                ->value('receiving_report_or_attachment_path') ?? ''));
            if ($rrOrPath !== '') {
                return null;
            }
        }

        return 'Attach at least one Official Receipt (OR) or supporting invoice before submitting this Liquidation Report.';
    }

    /**
     * When unused cash remains after short/bad delivery, require OR# / cash-returned evidence.
     */
    private function assertCashReturnedWhenBalancePositive($id, array $validated): ?string
    {
        $liq = DB::table('liquidation_reports_table')->where('liquidation_report_id', $id)->first();
        if (! $liq) {
            return null;
        }

        $balance = (float) ($liq->liquidation_report_summary_balance ?? 0);
        if ($balance <= 0.009) {
            return null;
        }

        if (blank($validated['liquidation_report_cash_returned_or_no'] ?? null)
            && blank($liq->liquidation_report_cash_returned_or_no ?? null)
        ) {
            return 'Unused cash is ₱'.number_format($balance, 2).'. Enter Cash Returned Under OR# before submitting (short/bad order on the Receiving Report).';
        }

        return null;
    }

    private function storeAttachments(Request $request, $id): void
    {
        if (!$request->hasFile('attachments')) {
            return;
        }
        foreach ($request->file('attachments') as $file) {
            if (!$file) {
                continue;
            }
            $path = $file->store('liquidation/' . $id, 'public');
            DB::table('liquidation_report_attachments_table')->insert([
                'liquidation_report_id' => $id,
                'liquidation_attachment_original_name' => $file->getClientOriginalName(),
                'liquidation_attachment_path' => $path,
                'liquidation_attachment_mime_type' => $file->getClientMimeType(),
                'liquidation_attachment_size' => $file->getSize(),
                'liquidation_attachment_uploaded_by' => auth()->id(),
                'liquidation_attachment_created_at' => now(),
            ]);
        }
    }

    private function deleteRequestedAttachments(Request $request, $id): void
    {
        $ids = collect($request->input('delete_attachments', []))->filter();
        if ($ids->isEmpty()) {
            return;
        }
        $paths = DB::table('liquidation_report_attachments_table')
            ->where('liquidation_report_id', $id)
            ->whereIn('liquidation_attachment_id', $ids)
            ->pluck('liquidation_attachment_path')
            ->filter()
            ->values()
            ->all();

        DB::table('liquidation_report_attachments_table')
            ->where('liquidation_report_id', $id)
            ->whereIn('liquidation_attachment_id', $ids)
            ->delete();

        if ($paths !== []) {
            DB::afterCommit(function () use ($paths): void {
                foreach ($paths as $path) {
                    Storage::disk('public')->delete((string) $path);
                }
            });
        }
    }

    private function liqBaseQuery()
    {
        $query = DB::table('liquidation_reports_table')
            ->leftJoin(
                'receiving_reports_table',
                'liquidation_reports_table.liquidation_report_receiving_report_id',
                '=',
                'receiving_reports_table.receiving_report_id'
            );

        $select = [
            'liquidation_reports_table.*',
            'receiving_reports_table.receiving_report_form_number',
        ];

        if (PettyCashWorkflowSync::rrSupportsPettyCash()) {
            $query->leftJoin(
                'petty_cash_requests_table',
                'receiving_reports_table.receiving_report_petty_cash_id',
                '=',
                'petty_cash_requests_table.petty_cash_id'
            );
            $select[] = 'receiving_reports_table.receiving_report_petty_cash_id';
            $select[] = 'petty_cash_requests_table.petty_cash_form_number';
            $select[] = 'petty_cash_requests_table.petty_cash_type';
        }

        return $query->select($select);
    }

    /**
     * Join the ATP a Receiving Report belongs to: its own ATP (multi-ATP funding), else the funding request's ATP.
     */
    private function joinRrAtp($query)
    {
        if (Schema::hasColumn('receiving_reports_table', 'receiving_report_atp_id')) {
            return $query->leftJoin('authority_to_purchase_table', function ($join) {
                $join->on(
                    'authority_to_purchase_table.authority_purchase_id',
                    '=',
                    DB::raw('COALESCE(receiving_reports_table.receiving_report_atp_id, request_check_table.request_check_authority_purchase_id)')
                );
            });
        }

        return $query->leftJoin(
            'authority_to_purchase_table',
            'request_check_table.request_check_authority_purchase_id',
            '=',
            'authority_to_purchase_table.authority_purchase_id'
        );
    }

    private function eligibleRrQuery()
    {
        $liqCodes = ProcurementPaymentPath::liquidationCodes();

        return $this->rrPrefillQuery()
            ->whereIn('receiving_reports_table.receiving_report_status', ['Completed', 'Accepted'])
            ->where(function ($q) use ($liqCodes) {
                $q->whereIn('authority_to_purchase_table.authority_purchase_payment_path', $liqCodes)
                    ->orWhereIn('request_check_table.request_check_funding_type', $liqCodes);
            })
            ->when(PettyCashWorkflowSync::rrSupportsPettyCash(), function ($q) {
                $q->whereNull('receiving_reports_table.receiving_report_petty_cash_id');
            })
            ->where(function ($q) {
                $q->whereNull('receiving_reports_table.receiving_report_is_archived')
                    ->orWhere('receiving_reports_table.receiving_report_is_archived', 0);
            })
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('liquidation_reports_table')
                    ->whereColumn(
                        'liquidation_reports_table.liquidation_report_receiving_report_id',
                        'receiving_reports_table.receiving_report_id'
                    )
                    ->where(function ($inner) {
                        $inner->whereNull('liquidation_report_is_archived')->orWhere('liquidation_report_is_archived', 0);
                    })
                    ->whereIn('liquidation_report_status', self::ACTIVE_STATUSES);
            })
            ->when(BackOrders::supported(), function ($q) {
                $q->whereNotExists(function ($sub) {
                    $sub->select(DB::raw(1))
                        ->from(BackOrders::TABLE)
                        ->whereColumn(BackOrders::TABLE.'.back_order_root_receiving_report_id', 'receiving_reports_table.receiving_report_id')
                        ->whereIn(BackOrders::TABLE.'.back_order_status', BackOrders::UNRESOLVED);
                });
            })
            ->orderByDesc('receiving_reports_table.receiving_report_id')
            ->limit(300);
    }

    /**
     * Server-side Amount Advanced and RR-derived spend for one RR, built the same way as the form prefill.
     *
     * @return array{advance: ?float, spend: float}|null
     */
    private function rrMoneyExpectation($rrId): ?array
    {
        if (! $rrId) {
            return null;
        }
        $rr = $this->rrPrefillQuery()->where('receiving_reports_table.receiving_report_id', (int) $rrId)->first();
        if (! $rr) {
            return null;
        }
        $prefill = $this->buildRrPrefill([$rr])[(string) $rr->receiving_report_id] ?? null;
        if (! $prefill) {
            return null;
        }

        return [
            'advance' => is_numeric($prefill['amount']) ? round((float) $prefill['amount'], 2) : null,
            'spend' => round(array_sum(array_map(fn ($r) => (float) ($r['actual_total'] ?? 0), $prefill['items'] ?? [])), 2),
        ];
    }

    /**
     * Amount Advanced comes from the RR / RFC check (or released Petty Cash), never from the form.
     */
    private function applyServerAdvance(array $validated, $rrId): array
    {
        $expected = $this->rrMoneyExpectation($rrId);
        if ($expected && $expected['advance'] !== null) {
            $validated['liquidation_report_amount_advance'] = $expected['advance'];
        }

        return $validated;
    }

    private function assertLrMoneyMatchesRr($liqId, $rrId): ?string
    {
        $expected = $this->rrMoneyExpectation($rrId);
        if (! $expected) {
            return null;
        }
        $liq = DB::table('liquidation_reports_table')->where('liquidation_report_id', (int) $liqId)->first();
        if (! $liq) {
            return null;
        }

        $advanced = round((float) ($liq->liquidation_report_summary_amt_advanced ?? $liq->liquidation_report_amount_advance ?? 0), 2);
        if ($expected['advance'] !== null && abs($advanced - $expected['advance']) > 0.01) {
            return 'Amount Advanced must be ₱'.number_format($expected['advance'], 2).', the released check / funds on the Receiving Report.';
        }
        $actual = round((float) ($liq->liquidation_report_summary_actual_expense ?? 0), 2);
        if (abs($actual - $expected['spend']) > 0.01) {
            return 'Total actual expenses (₱'.number_format($actual, 2).') must match the ₱'.number_format($expected['spend'], 2).' received on the Receiving Report.';
        }

        return null;
    }

    private function rrPrefillQuery()
    {
        $query = DB::table('receiving_reports_table')
            ->leftJoin(
                'request_check_table',
                'receiving_reports_table.receiving_report_request_check_id',
                '=',
                'request_check_table.request_check_id'
            );

        $select = [
            'receiving_reports_table.receiving_report_id',
            'receiving_reports_table.receiving_report_form_number',
            'request_check_table.request_check_id',
            'request_check_table.request_check_form_number',
            'request_check_table.request_check_particulars_purpose',
            'request_check_table.request_check_amount_figures',
            'request_check_table.request_check_authority_purchase_id',
            'authority_to_purchase_table.authority_purchase_id',
            'authority_to_purchase_table.authority_purchase_form_number',
        ];
        foreach ([
            'receiving_report_or_number',
            'receiving_report_check_amount',
            'receiving_report_or_amount',
            'receiving_report_change_amount',
            'receiving_report_or_attachment_path',
            'receiving_report_or_attachment_name',
        ] as $orCol) {
            if (Schema::hasColumn('receiving_reports_table', $orCol)) {
                $select[] = 'receiving_reports_table.'.$orCol;
            }
        }

        $query = $this->joinRrAtp($query);
        if (PettyCashWorkflowSync::rrSupportsPettyCash()) {
            $query->leftJoin(
                'petty_cash_requests_table',
                'receiving_reports_table.receiving_report_petty_cash_id',
                '=',
                'petty_cash_requests_table.petty_cash_id'
            );
            $select[] = 'receiving_reports_table.receiving_report_petty_cash_id';
            $select[] = 'petty_cash_requests_table.petty_cash_id';
            $select[] = 'petty_cash_requests_table.petty_cash_form_number';
            $select[] = 'petty_cash_requests_table.petty_cash_type';
            $select[] = 'petty_cash_requests_table.petty_cash_purpose';
            $select[] = 'petty_cash_requests_table.petty_cash_released_amount';
            $select[] = 'petty_cash_requests_table.petty_cash_total_amount';
        }
        PurchaserDocumentAccess::scopeOwned($query, 'rr', 'receiving_reports_table');

        return $query->select($select);
    }

    private function buildRrPrefill($eligibleRrs): array
    {
        $prefill = [];
        $rrIds = collect($eligibleRrs)->pluck('receiving_report_id');
        $atpIds = collect($eligibleRrs)->pluck('authority_purchase_id')->filter();

        $rrItems = DB::table('receiving_report_items_table')
            ->whereIn('receiving_report_id', $rrIds)
            ->orderBy('receiving_report_item_id')
            ->get()
            ->groupBy('receiving_report_id');

        $atpItems = DB::table('authority_to_purchase_items_table')
            ->whereIn('authority_purchase_id', $atpIds)
            ->orderBy('atp_item_id')
            ->get()
            ->groupBy('authority_purchase_id');

        $rfcAtpCounts = collect(RfcAtpLinks::atpIdsForMany(
            collect($eligibleRrs)
                ->filter(fn ($rr) => !empty($rr->request_check_id))
                ->mapWithKeys(fn ($rr) => [(int) $rr->request_check_id => (int) ($rr->request_check_authority_purchase_id ?? 0) ?: null])
                ->all()
        ))->map(fn ($ids) => count($ids));

        foreach ($eligibleRrs as $rr) {
            $isShare = (int) ($rfcAtpCounts[(int) ($rr->request_check_id ?? 0)] ?? 0) > 1;
            $rows = [];
            // Replacement rows are folded into the original row they replace, so rows still line up with the ATP.
            $source = ($rrItems[$rr->receiving_report_id] ?? collect())
                ->filter(fn ($item) => empty($item->receiving_report_item_back_order_id));
            $atp = $atpItems[$rr->authority_purchase_id] ?? collect();
            $shortfall = 0.0;
            $notes = [];
            $lineTotals = BackOrders::lineTotals((int) $rr->receiving_report_id);

            foreach ($source->values() as $i => $item) {
                $atpRow = $atp[$i] ?? null;
                $orderedQty = (int) ($item->receiving_report_item_ordered_qty ?? $atpRow->atp_quantity ?? 0);
                $unitPrice = (float) ($item->receiving_report_item_unit_price ?? $atpRow->atp_unit_price ?? 0);
                $budgetAmount = $atpRow->atp_amount ?? ($orderedQty * $unitPrice);
                $article = $item->receiving_report_item_article ?: 'Item';

                // Only good units count as spent, including replacements from the same or a new supplier.
                $damagedQty = BackOrders::damagedQty($item);
                $line = $lineTotals[(int) $item->receiving_report_item_id] ?? null;
                $totalGood = (int) ($line['good'] ?? BackOrders::goodQty($item));
                $actualAmount = round((float) ($line['amount'] ?? BackOrders::goodQty($item) * $unitPrice), 2);

                if ($damagedQty > 0) {
                    $notes[] = $article.': '.$damagedQty.' damaged on arrival';
                }
                foreach ($line['notes'] ?? [] as $note) {
                    $notes[] = $article.': '.$note;
                }
                if (!empty($line['refund'])) {
                    $notes[] = $article.': supplier refunded ₱'.number_format((float) $line['refund'], 2);
                }
                if ($orderedQty > 0 && $totalGood < $orderedQty) {
                    $missing = $orderedQty - $totalGood;
                    $shortfall += $missing * $unitPrice;
                    $notes[] = $article.' short by '.$missing;
                }

                $article = $item->receiving_report_item_article;
                $rows[] = [
                    'particulars' => $article,
                    'amount' => $budgetAmount,
                    'actual_amount' => $actualAmount,
                    'actual_total' => $actualAmount,
                    'ref_no' => '',
                ];
            }

            $orNumber = trim((string) ($rr->receiving_report_or_number ?? ''));
            $checkFromOr = isset($rr->receiving_report_check_amount) && $rr->receiving_report_check_amount !== null
                ? round((float) $rr->receiving_report_check_amount, 2)
                : null;
            $orAmount = isset($rr->receiving_report_or_amount) && $rr->receiving_report_or_amount !== null
                ? round((float) $rr->receiving_report_or_amount, 2)
                : null;
            $changeFromOr = isset($rr->receiving_report_change_amount) && $rr->receiving_report_change_amount !== null
                ? round((float) $rr->receiving_report_change_amount, 2)
                : null;

            // Amount Advanced is the Check / Funds amount (or ATP share if multi-ATP RFC, or Released Petty Cash).
            $pcAmount = (! empty($rr->petty_cash_id))
                ? round((float) ($rr->petty_cash_released_amount ?? $rr->petty_cash_total_amount ?? 0), 2)
                : null;
            $amount = $checkFromOr !== null
                ? $checkFromOr
                : ($pcAmount !== null
                    ? $pcAmount
                    : ($isShare
                        ? round((float) $atp->sum(fn ($row) => (float) ($row->atp_amount ?? 0)), 2)
                        : (isset($rr->request_check_amount_figures) ? round((float) $rr->request_check_amount_figures, 2) : '')));

            if ($changeFromOr === null && $orAmount !== null && is_numeric($amount)) {
                $changeFromOr = max(0.0, round((float) $amount - $orAmount, 2));
            }

            // Prefill REF.No. from RR OR number and align item actuals with RR OR spend when recorded.
            if ($rows !== []) {
                if ($orNumber !== '') {
                    foreach ($rows as &$r) {
                        $r['ref_no'] = $orNumber;
                    }
                    unset($r);
                }
                // With back orders, lineTotals already carry refunds and replacement costs; the OR only covers the first delivery.
                $rrHasBackOrders = BackOrders::supported() && BackOrders::forRoot((int) $rr->receiving_report_id)->isNotEmpty();
                if ($orAmount !== null && ! $rrHasBackOrders) {
                    if (count($rows) === 1) {
                        $rows[0]['actual_amount'] = $orAmount;
                        $rows[0]['actual_total'] = $orAmount;
                    } else {
                        $rowActualSum = round(array_sum(array_map(fn ($r) => (float) ($r['actual_total'] ?? 0), $rows)), 2);
                        if ($rowActualSum > 0 && abs($rowActualSum - $orAmount) >= 0.01) {
                            $allocated = 0.0;
                            $lastIdx = count($rows) - 1;
                            foreach ($rows as $idx => &$r) {
                                if ($idx === $lastIdx) {
                                    $share = max(0.0, round($orAmount - $allocated, 2));
                                } else {
                                    $share = round($orAmount * ((float) ($r['actual_total'] ?? 0) / $rowActualSum), 2);
                                    $allocated += $share;
                                }
                                $r['actual_amount'] = $share;
                                $r['actual_total'] = $share;
                            }
                            unset($r);
                        }
                    }
                }
            }

            if ($changeFromOr !== null && $changeFromOr > 0) {
                $notes[] = 'Change returned to cashier ₱'.number_format($changeFromOr, 2).' (check vs OR)';
            }

            // Unused cash = advance minus what was actually received; this already includes OR change, refunds, and undelivered items.
            $spend = round(array_sum(array_map(fn ($r) => (float) ($r['actual_total'] ?? 0), $rows)), 2);
            if (is_numeric($amount)) {
                $shortfall = max(0.0, round((float) $amount - $spend, 2));
            } elseif ($changeFromOr !== null) {
                $shortfall += $changeFromOr;
            }

            $cashHint = '';
            if ($shortfall > 0 && $changeFromOr !== null && $changeFromOr > 0 && abs($shortfall - $changeFromOr) < 0.01 && $orAmount !== null && is_numeric($amount)) {
                $cashHint = 'Return unused cash ₱'.number_format($changeFromOr, 2).' (Check ₱'.number_format((float) $amount, 2).' vs OR ₱'.number_format($orAmount, 2).')';
            } elseif ($shortfall > 0) {
                $cashHint = 'Return unused cash ₱'.number_format($shortfall, 2).' (OR change, undelivered or refunded items)';
            }

            $orPath = trim((string) ($rr->receiving_report_or_attachment_path ?? ''));
            $orName = trim((string) ($rr->receiving_report_or_attachment_name ?? ''));
            $orSummary = ($orNumber !== '' || $orAmount !== null || $orPath !== '')
                ? [
                    'or_number' => $orNumber,
                    'check_amount' => is_numeric($amount) ? round((float) $amount, 2) : null,
                    'or_amount' => $orAmount,
                    'change_amount' => $changeFromOr,
                    'attachment_url' => $orPath !== '' ? asset('storage/'.$orPath) : null,
                    'attachment_name' => $orName !== '' ? $orName : ($orPath !== '' ? basename($orPath) : null),
                ]
                : null;

            $purpose = (string) ($rr->request_check_particulars_purpose ?? ($rr->petty_cash_purpose ?? ''));
            if ($isShare && filled($rr->authority_purchase_form_number ?? null)) {
                $purpose = $purpose !== ''
                    ? $rr->authority_purchase_form_number.' — '.$purpose
                    : (string) $rr->authority_purchase_form_number;
            } elseif (! empty($rr->petty_cash_form_number)) {
                $purpose = $purpose !== ''
                    ? $rr->petty_cash_form_number.' — '.$purpose
                    : (string) $rr->petty_cash_form_number;
            }

            $prefill[(string) $rr->receiving_report_id] = [
                'purpose' => $purpose,
                'amount' => $amount,
                'items' => $rows,
                'shortfall_amount' => round($shortfall, 2),
                'shortfall_notes' => $notes,
                'cash_returned_hint' => $cashHint,
                'or_summary' => $orSummary,
                'multi_atp_share' => $isShare
                    ? [
                        'atp_form_number' => (string) ($rr->authority_purchase_form_number ?? ''),
                        'rfc_form_number' => (string) ($rr->request_check_form_number ?? ''),
                        'share_amount' => is_numeric($amount) ? round((float) $amount, 2) : null,
                    ]
                    : null,
            ];
        }

        return $prefill;
    }

    private function liqStatusSummary(): array
    {
        $summaryQuery = DB::table('liquidation_reports_table');
        PurchaserDocumentAccess::scopeOwned($summaryQuery, 'liq', 'liquidation_reports_table');
        $counts = $summaryQuery
            ->select('liquidation_report_status', 'liquidation_report_is_archived', DB::raw('COUNT(*) as aggregate'))
            ->groupBy('liquidation_report_status', 'liquidation_report_is_archived')
            ->get();

        $summary = [
            'total' => 0,
            'draft' => 0,
            'submitted' => 0,
            'approved' => 0,
            'rejected' => 0,
            'archived' => 0,
        ];
        $submitted = ['Submitted', 'Under Review', 'Resubmitted', 'Pending Admin Approval'];

        foreach ($counts as $row) {
            $count = (int) $row->aggregate;
            if ((int) $row->liquidation_report_is_archived === 1) {
                $summary['archived'] += $count;
                continue;
            }
            $summary['total'] += $count;
            if ($row->liquidation_report_status === 'Draft') {
                $summary['draft'] += $count;
            } elseif (in_array($row->liquidation_report_status, $submitted, true)) {
                $summary['submitted'] += $count;
            } elseif ($row->liquidation_report_status === 'Approved') {
                $summary['approved'] += $count;
            } elseif ($row->liquidation_report_status === 'Rejected') {
                $summary['rejected'] += $count;
            }
        }

        return $summary;
    }

    private function rrEligibilityError($rrId, $ignoreId, bool $required): ?string
    {
        if (!$rrId) {
            return $required ? 'Select a completed Receiving Report before submitting.' : null;
        }

        $rrQuery = DB::table('receiving_reports_table')
            ->leftJoin(
                'request_check_table',
                'receiving_reports_table.receiving_report_request_check_id',
                '=',
                'request_check_table.request_check_id'
            );
        $rr = $this->joinRrAtp($rrQuery)
            ->where('receiving_reports_table.receiving_report_id', $rrId)
            ->select(
                'receiving_reports_table.*',
                'request_check_table.request_check_funding_type',
                'authority_to_purchase_table.authority_purchase_payment_path'
            )
            ->first();
        if (
            !$rr
            || !in_array($rr->receiving_report_status, ['Completed', 'Accepted'], true)
            || !empty($rr->receiving_report_is_archived)
        ) {
            return 'Only a completed Receiving Report can be used for a Liquidation Report.';
        }

        if (! empty($rr->receiving_report_petty_cash_id)) {
            return 'Petty Cash Receiving Reports are liquidated by the Petty Cash Officer, not through a purchaser Liquidation Report.';
        }
        $path = ProcurementPaymentPath::normalize(
            $rr->authority_purchase_payment_path
                ?? ($rr->request_check_funding_type ?? null)
        );
        if (! ProcurementPaymentPath::requiresLiquidation($path)) {
            return 'Liquidation Reports apply only to Cash Advance and Petty Cash workflows. Direct Payment and Cash Installment end after the Receiving Report.';
        }

        if ($required && ($open = BackOrders::unresolvedCounts([(int) $rrId])[(int) $rrId] ?? 0) > 0) {
            return 'This Receiving Report is still incomplete: '.$open.' back order'.($open === 1 ? ' needs' : 's need').' delivery before the liquidation can be submitted.';
        }

        if ($this->hasBlocking($rrId, $ignoreId)) {
            return 'A Liquidation Report already exists for the selected Receiving Report.';
        }

        return null;
    }

    private function hasCompleteLiqItem($id): bool
    {
        return DB::table('liquidation_report_items_table')
            ->where('liquidation_report_id', $id)
            ->where(function ($q) {
                $q->whereNotNull('liquidation_item_particulars')
                    ->where('liquidation_item_particulars', '!=', '');
            })
            ->exists();
    }

    private function hasBlocking($rrId, $ignoreId = null): bool
    {
        if (!$rrId) {
            return false;
        }
        $query = DB::table('liquidation_reports_table')
            ->where('liquidation_report_receiving_report_id', $rrId)
            ->whereIn('liquidation_report_status', self::ACTIVE_STATUSES)
            ->where(function ($q) {
                $q->whereNull('liquidation_report_is_archived')->orWhere('liquidation_report_is_archived', 0);
            });
        if ($ignoreId) {
            $query->where('liquidation_report_id', '!=', $ignoreId);
        }
        return $query->exists();
    }

    private function itemsFor($ids)
    {
        if ($ids->isEmpty()) {
            return collect();
        }
        return DB::table('liquidation_report_items_table')->whereIn('liquidation_report_id', $ids)->orderBy('liquidation_item_id')->get()->groupBy('liquidation_report_id');
    }

    private function attachmentsFor($ids)
    {
        if ($ids->isEmpty() || !Schema::hasTable('liquidation_report_attachments_table')) {
            return collect();
        }
        return DB::table('liquidation_report_attachments_table')->whereIn('liquidation_report_id', $ids)->get()->groupBy('liquidation_report_id');
    }

    private function find($id)
    {
        $liq = DB::table('liquidation_reports_table')->where('liquidation_report_id', $id)->first();
        if ($liq) {
            PurchaserDocumentAccess::assertOwns($liq, 'liq');
        }

        return $liq;
    }

    private function notifyAccountingLiq($id, ?int $reviewerId = null): void
    {
        $liq = DB::table('liquidation_reports_table')->where('liquidation_report_id', $id)->first();
        if ($liq) {
            PettyCashWorkflowSync::syncFromLiquidation($liq, 'submitted');
        }
        $ref = $liq->liquidation_report_form_number ?? ('LIQ #' . $id);
        DocumentWorkflowService::notifySubmitted(
            WorkflowNotifier::ROLE_ACCOUNTING,
            'Liquidation Report submitted',
            $ref . ' is waiting for Accounting review.',
            'liq_submitted',
            'LIQ',
            (int) $id,
            '/accounting/liquidation-reports/' . $id,
            $reviewerId
        );
    }

    private function isEditable($liq): bool
    {
        return DocumentWorkflowService::isEditable(
            $liq,
            'liquidation_report_status',
            ['Draft', 'Minor Revision'],
            'liquidation_report_is_archived'
        );
    }
}
