<?php

namespace App\Http\Controllers;

use App\Support\DocumentUrgency;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Support\BackOrders;
use App\Support\ProcurementDraftLabel;
use App\Support\ProcurementPaymentPath;
use App\Support\ProcurementPrTracker;
use App\Support\PurchaserAttentionSummary;
use App\Support\PurchaserDocumentAccess;
use App\Support\ReviewerAssignment;
use App\Support\RfcAtpLinks;
use App\Support\RisWorkflow;
use App\Support\RrFormNumber;
use App\Support\UserSignatureLibrary;
use App\Support\WorkflowNotifier;
use App\Services\DocumentWorkflowService;
use App\Services\ReceivingReportFormExporter;
use App\Support\ProcurementPortal;
use App\Support\PettyCashWorkflowSync;

class ReceivingReportController extends Controller
{
    private const ACTIVE_STATUSES = [
        'Draft',
        'Submitted',
        'Under Review',
        'Minor Revision',
        'Resubmitted',
    ];

    // Missing or damaged items are delivered as replacement rows on the same RR, never on a second RR.
    private const TAKEN_STATUSES = [
        ...self::ACTIVE_STATUSES,
        'Completed',
        'Accepted',
        'Incomplete',
    ];

    public function index(Request $request)
    {
        $archiveView = $request->query('view') === 'archive';
        $query = $this->rrBaseQuery();
        PurchaserDocumentAccess::scopeOwned($query, 'rr', 'receiving_reports_table');

        DocumentWorkflowService::applyArchiveFilter(
            $query,
            'receiving_reports_table.receiving_report_is_archived',
            $archiveView
        );

        if ($request->filled('search')) {
            $search = '%' . $request->search . '%';
            $query->where(function ($sub) use ($search) {
                $sub->where('receiving_reports_table.receiving_report_form_number', 'LIKE', $search)
                    ->orWhere('receiving_reports_table.receiving_report_received_from', 'LIKE', $search)
                    ->orWhere('request_check_table.request_check_form_number', 'LIKE', $search)
                    ->orWhere('receiving_reports_table.receiving_report_invoice_no', 'LIKE', $search);
            });
        }

        $attentionFocus = $archiveView
            ? null
            : PurchaserAttentionSummary::focusFor($request, PurchaserAttentionSummary::FOCUS_RR_READY_FOR_LIQ);
        if ($attentionFocus) {
            PurchaserAttentionSummary::scopeRrReadyForLiq($query);
        } elseif ($request->filled('status')) {
            $this->applyStatusFilter($query, $request->status);
        }

        if ($request->filled('date')) {
            $query->whereDate('receiving_reports_table.receiving_report_date', $request->date);
        }

        $paymentFilter = ProcurementPaymentPath::normalize(is_string($request->query('payment')) ? $request->query('payment') : null);
        if ($paymentFilter !== null) {
            $query->where(function ($q) use ($paymentFilter) {
                $q->where('authority_to_purchase_table.authority_purchase_payment_path', $paymentFilter)
                    ->orWhere(function ($fallback) use ($paymentFilter) {
                        $fallback->whereNull('authority_to_purchase_table.authority_purchase_payment_path')
                            ->where('request_check_table.request_check_funding_type', $paymentFilter);
                    });
            });
        }

        $completeness = in_array($request->query('completeness'), ['complete', 'incomplete'], true) ? $request->query('completeness') : null;
        if (!$attentionFocus) {
            $this->applyBackOrderFilters($query, $completeness, $request->boolean('replacement'), $request->boolean('new_supplier'));
        }

        DocumentUrgency::select($query, 'RR');
        $spotlightQuery = clone $query;
        $query->orderByRaw("CASE
            WHEN receiving_reports_table.receiving_report_status IN ('Draft', 'Returned', 'For revision', 'Minor Revision') THEN 0
            WHEN receiving_reports_table.receiving_report_status IN ('Pending', 'Submitted', 'For Verification', 'Partially Received', 'Incomplete') THEN 1
            WHEN receiving_reports_table.receiving_report_status IN ('Completed', 'Verified', 'Approved') THEN 2
            ELSE 3
        END ASC");
        DocumentUrgency::orderUrgentFirst($query, 'RR');
        $reports = $query
            ->orderByDesc('receiving_reports_table.receiving_report_created_at')
            ->orderByDesc('receiving_reports_table.receiving_report_id')
            ->paginate(8)
            ->withQueryString();

        $viewRrId = (int) ($request->query('view_rr') ?: 0);
        $editRrId = (int) ($request->query('edit_rr') ?: 0);
        $spotlightId = $editRrId ?: $viewRrId;
        if (
            $spotlightId
            && !$reports->getCollection()->contains(fn ($row) => (int) $row->receiving_report_id === $spotlightId)
        ) {
            $spotlight = $spotlightQuery
                ->where('receiving_reports_table.receiving_report_id', $spotlightId)
                ->first();
            if ($spotlight) {
                $reports->setCollection($reports->getCollection()->prepend($spotlight));
            }
        }

        $summary = $this->rrStatusSummary();

        $eligibleRfcs = $this->eligibleFundingTargets();
        $rfcPrefill = $this->buildRfcPrefill($eligibleRfcs);
        $selectedRfcId = (int) $request->query('selected_rfc', 0);
        $selectedPcId = (int) $request->query('selected_pc', 0);
        $selectedFundingKey = trim((string) $request->query('selected_key', ''));
        $batchRfcIds = collect(explode(',', (string) $request->query('batch_rfcs', '')))
            ->map(fn ($v) => (int) trim($v))
            ->filter(fn ($v) => $v > 0)
            ->unique()
            ->values();
        $batchRrQueue = [];
        if ($batchRfcIds->isNotEmpty()) {
            foreach ($batchRfcIds as $bRfcId) {
                $matched = $eligibleRfcs->where('request_check_id', $bRfcId)->values();
                foreach ($matched as $target) {
                    $fk = (string) ($target->funding_key ?? '');
                    if ($fk === '') {
                        continue;
                    }
                    $prefillRow = $rfcPrefill[$fk] ?? [];
                    $batchRrQueue[] = [
                        'funding_key' => $fk,
                        'rfc_id' => (int) $target->request_check_id,
                        'rfc_number' => (string) ($target->request_check_form_number ?? ('RFC #'.$target->request_check_id)),
                        'atp_number' => (string) ($target->authority_purchase_form_number ?? ''),
                        'request_no' => (string) ($target->request_check_request_no ?? ''),
                        'payment_label' => (string) (ProcurementPaymentPath::label(
                            $target->authority_purchase_payment_path ?? ($target->request_check_funding_type ?? null)
                        ) ?: 'Direct Payment'),
                        'supplier_name' => (string) ($prefillRow['received_from'] ?? ($target->request_check_payee ?? 'Supplier')),
                    ];
                }
            }
        }
        if ($selectedFundingKey === '' && $batchRrQueue !== []) {
            $selectedFundingKey = (string) $batchRrQueue[0]['funding_key'];
        }
        if ($selectedFundingKey === '' && $selectedRfcId > 0) {
            $selectedFundingKey = (string) ($eligibleRfcs->firstWhere('request_check_id', $selectedRfcId)->funding_key ?? '');
        }
        if ($selectedFundingKey === '' && $selectedPcId > 0) {
            $selectedFundingKey = (string) ($eligibleRfcs->firstWhere('funding_key', 'pc:'.$selectedPcId)->funding_key ?? '');
        }
        $suppliers = $this->activeSuppliersForRr();
        $rrIds = $reports->getCollection()->pluck('receiving_report_id');
        $items = $this->itemsFor($rrIds);

        $rrLiqStatus = [];
        if ($rrIds->isNotEmpty() && Schema::hasTable('liquidation_reports_table')) {
            $liqRows = DB::table('liquidation_reports_table')
                ->whereIn('liquidation_report_receiving_report_id', $rrIds)
                ->where(function ($q) {
                    $q->whereNull('liquidation_report_is_archived')
                        ->orWhere('liquidation_report_is_archived', 0);
                })
                ->where('liquidation_report_status', '!=', 'Rejected')
                ->orderByDesc('liquidation_report_id')
                ->get(['liquidation_report_receiving_report_id', 'liquidation_report_status']);

            foreach ($liqRows as $lr) {
                $rid = (int) $lr->liquidation_report_receiving_report_id;
                if (!isset($rrLiqStatus[$rid])) {
                    $rrLiqStatus[$rid] = (string) ($lr->liquidation_report_status ?? '');
                }
            }
        }

        $unresolvedBackOrders = BackOrders::unresolvedCounts($rrIds->all());
        $receivingBackOrders = (BackOrders::supported() && $rrIds->isNotEmpty())
            ? DB::table(BackOrders::TABLE)
                ->select('back_order_root_receiving_report_id', DB::raw('COUNT(*) as aggregate'))
                ->whereIn('back_order_root_receiving_report_id', $rrIds->all())
                ->where('back_order_status', BackOrders::STATUS_RECEIVING)
                ->groupBy('back_order_root_receiving_report_id')
                ->pluck('aggregate', 'back_order_root_receiving_report_id')
                ->map(fn ($v) => (int) $v)
                ->all()
            : [];
        foreach ($reports as $rr) {
            $rid = (int) $rr->receiving_report_id;
            $rr->has_liq = array_key_exists($rid, $rrLiqStatus);
            $rr->liq_status = $rrLiqStatus[$rid] ?? null;
            $isPettyCash = ! empty($rr->receiving_report_petty_cash_id);
            $rr->is_petty_cash = $isPettyCash;
            if ($isPettyCash) {
                $rr->payment_path = ProcurementPaymentPath::CASH_ADVANCE;
                $rr->funding_type_label = PettyCashWorkflowSync::labelForType($rr->petty_cash_type ?? null);
                $rr->requires_liquidation = true;
                $rr->requires_purchaser_liquidation = false;
            } else {
                $path = ProcurementPaymentPath::normalize(
                    $rr->authority_purchase_payment_path
                        ?? ($rr->request_check_funding_type ?? null)
                );
                $rr->payment_path = $path;
                $rr->funding_type_label = $path ? ProcurementPaymentPath::label($path) : null;
                $rr->requires_liquidation = ProcurementPaymentPath::requiresLiquidation($path);
                $rr->requires_purchaser_liquidation = $rr->requires_liquidation;
            }
            $rr->open_back_orders = (int) ($unresolvedBackOrders[(int) $rr->receiving_report_id] ?? 0);
            $rr->receiving_back_orders = (int) ($receivingBackOrders[(int) $rr->receiving_report_id] ?? 0);
            $rrRows = $items->get($rr->receiving_report_id, collect());
            $rr->replacement_rows = $rrRows->filter(fn ($row) => !empty($row->receiving_report_item_back_order_id))->count();
            $rr->is_incomplete = $rr->receiving_report_status === 'Incomplete' || $rr->open_back_orders > 0;
        }

        $prSummaries = ProcurementPrTracker::summariesForRequestNos(
            $reports->getCollection()
                ->pluck('receiving_report_request_no')
                ->filter()
                ->all()
        );

        $existingSerialsMap = $this->existingSerialsLookup();

        $docRefSelect = ['receiving_report_id', 'receiving_report_form_number', 'receiving_report_received_from', 'receiving_report_invoice_no', 'receiving_report_dr_no'];
        $hasOrNumCol = Schema::hasColumn('receiving_reports_table', 'receiving_report_or_number');
        if ($hasOrNumCol) {
            $docRefSelect[] = 'receiving_report_or_number';
        }
        $existingDocRefs = DB::table('receiving_reports_table')
            ->where(function ($q) {
                $q->whereNull('receiving_report_is_archived')->orWhere('receiving_report_is_archived', 0);
            })
            ->whereNotIn('receiving_report_status', ['Rejected', 'Voided', 'Cancelled', 'Returned'])
            ->orderByDesc('receiving_report_id')
            ->limit(500)
            ->get($docRefSelect)
            ->map(fn ($r) => [
                'id' => (int) $r->receiving_report_id,
                'rr_no' => (string) ($r->receiving_report_form_number ?: ('RR #'.$r->receiving_report_id)),
                'supplier' => trim((string) ($r->receiving_report_received_from ?? '')),
                'invoice_no' => trim((string) ($r->receiving_report_invoice_no ?? '')),
                'dr_no' => trim((string) ($r->receiving_report_dr_no ?? '')),
                'or_no' => $hasOrNumCol ? trim((string) ($r->receiving_report_or_number ?? '')) : '',
            ])
            ->values()
            ->all();

        return view('purchaser.receiving-reports.index', [
            'attentionFocus' => $attentionFocus,
            'reports' => $reports,
            'archiveView' => $archiveView,
            'summary' => $summary,
            'eligibleRfcs' => $eligibleRfcs,
            'rfcPrefill' => $rfcPrefill,
            'suppliers' => $suppliers,
            'items' => $items,
            'prSummaries' => $prSummaries,
            'existingSerialsMap' => $existingSerialsMap,
            'existingDocRefs' => $existingDocRefs,
            'selectedRfcId' => $selectedRfcId ?: null,
            'selectedFundingKey' => $selectedFundingKey !== '' ? $selectedFundingKey : null,
            'batchRrQueue' => $batchRrQueue,
            'viewRrId' => $viewRrId ?: null,
            'editRrId' => $editRrId ?: null,
            'completeness' => $completeness,
            'savedSignatures' => UserSignatureLibrary::forUser((int) auth()->id()),
            'suggestedRrFormNumber' => RrFormNumber::next(),
        ]);
    }

    public function store(Request $request)
    {
        $isDraft = $request->input('save_action', 'draft') === 'draft';
        $validated = $this->validateRr($request, $isDraft);
        $receivedName = trim((string) ($validated['receiving_report_received_by_name'] ?? ''));
        $receivedSig = RisWorkflow::normalizeDrawnSignature($validated['receiving_report_received_by_signature'] ?? null);
        if (!$isDraft && ($receivedName === '' || !$receivedSig)) {
            throw ValidationException::withMessages([
                'receiving_report_received_by_signature' => 'Printed name and a drawn/uploaded signature are required before submitting.',
            ]);
        }

        [$rfcId, $atpId, $pettyCashId] = $this->resolveRrTarget($validated);

        // Real RR records always link a funds-released RFC or Released Petty Cash — blank paper is Print Empty only.
        if ($error = $this->rrEligibilityError($rfcId, $atpId, null, true, $pettyCashId)) {
            return back()->withInput()->with('error', $error);
        }

        if (!$isDraft && ($itemError = $this->rrItemRowsError($validated['items'] ?? [], $atpId, null, [], $pettyCashId))) {
            return back()->withInput()->with('error', $itemError);
        }

        if (!$isDraft && ($itemError = $this->validateRrItemsForFunding($rfcId, $atpId, $validated['items'] ?? []))) {
            return back()->withInput()->with('error', $itemError);
        }

        $validated = $this->lockReimbursementOr($validated, $pettyCashId);
        $orMoney = $this->resolveOrMoneyFields($validated, $rfcId, $pettyCashId, $atpId, $isDraft);
        $orFile = $this->storeOrAttachment($request, null, $pettyCashId);
        $this->assertOfficialReceiptForCashAdvance($isDraft, $rfcId, $atpId, $validated, $orFile, null, $pettyCashId, $orMoney);

        return DB::transaction(function () use ($request, $validated, $isDraft, $receivedName, $receivedSig, $rfcId, $atpId, $pettyCashId, $orMoney, $orFile) {
            if ($rfcId) {
                DB::table('request_check_table')->where('request_check_id', $rfcId)->lockForUpdate()->first();
                if ($this->hasBlockingRr($rfcId, $atpId)) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'receiving_report_request_check_id' => 'A Receiving Report already exists for this Request for Check and ATP.',
                    ]);
                }
            } elseif ($pettyCashId) {
                DB::table('petty_cash_requests_table')->where('petty_cash_id', $pettyCashId)->lockForUpdate()->first();
                if ($this->hasBlockingPettyCashRr($pettyCashId)) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'receiving_report_funding_key' => 'A Receiving Report already exists for this Petty Cash request.',
                    ]);
                }
            }
            $now = now();
            $user = auth()->user();
            $reviewerId = $isDraft
                ? null
                : ReviewerAssignment::resolve(request(), WorkflowNotifier::ROLE_RECEIVING);
            $formNumber = $isDraft
                ? null
                : (filled($validated['receiving_report_form_number'] ?? null)
                    ? (string) $validated['receiving_report_form_number']
                    : RrFormNumber::next());

            $payload = [
                'receiving_report_request_check_id' => $rfcId,
                'receiving_report_form_number' => $formNumber,
                'receiving_report_date' => $validated['receiving_report_date'] ?? null,
                'receiving_report_received_from' => $validated['receiving_report_received_from'] ?? null,
                'receiving_report_supplier_address_override' => $validated['receiving_report_supplier_address_override'] ?? null,
                'receiving_report_invoice_no' => $validated['receiving_report_invoice_no'] ?? null,
                'receiving_report_dr_no' => $validated['receiving_report_dr_no'] ?? null,
                'receiving_report_delivery_date' => $validated['receiving_report_delivery_date'] ?? null,
                'receiving_report_received_by_signature' => $receivedSig ?: ($receivedName !== '' ? $receivedName : ($user->user_full_name ?? null)),
                'receiving_report_status' => $isDraft ? 'Draft' : 'Submitted',
                'receiving_report_created_by' => auth()->id(),
                'receiving_report_submitted_by' => $isDraft ? null : auth()->id(),
                'receiving_report_submitted_at' => $isDraft ? null : $now,
                'receiving_report_is_archived' => 0,
                'receiving_report_created_at' => $now,
                'receiving_report_updated_at' => $now,
            ];
            if (PettyCashWorkflowSync::rrSupportsPettyCash()) {
                $payload['receiving_report_petty_cash_id'] = $pettyCashId;
            }
            if (Schema::hasColumn('receiving_reports_table', 'receiving_report_or_number')) {
                $payload['receiving_report_or_number'] = $validated['receiving_report_or_number'] ?? null;
            }
            if (Schema::hasColumn('receiving_reports_table', 'receiving_report_remarks')) {
                $payload['receiving_report_remarks'] = filled($validated['receiving_report_remarks'] ?? null)
                    ? trim((string) $validated['receiving_report_remarks'])
                    : null;
            }
            if (Schema::hasColumn('receiving_reports_table', 'receiving_report_or_amount')) {
                $payload['receiving_report_or_amount'] = $orMoney['orAmount'];
                $payload['receiving_report_check_amount'] = $orMoney['checkAmount'];
                $payload['receiving_report_change_amount'] = $orMoney['changeAmount'];
            }
            if (Schema::hasColumn('receiving_reports_table', 'receiving_report_or_attachment_path')) {
                $payload['receiving_report_or_attachment_path'] = $orFile['path'];
                $payload['receiving_report_or_attachment_name'] = $orFile['name'];
                $payload['receiving_report_or_attachment_mime'] = $orFile['mime'];
            }
            if (Schema::hasColumn('receiving_reports_table', 'receiving_report_or_attachments')) {
                $payload['receiving_report_or_attachments'] = ! empty($orFile['files'])
                    ? json_encode($orFile['files'])
                    : null;
            }
            if (Schema::hasColumn('receiving_reports_table', 'receiving_report_received_by_name')) {
                $payload['receiving_report_received_by_name'] = $receivedName !== '' ? $receivedName : null;
            }
            if (! $isDraft && Schema::hasColumn('receiving_reports_table', 'receiving_report_assigned_reviewer_id')) {
                $payload['receiving_report_assigned_reviewer_id'] = $reviewerId;
            }
            if (Schema::hasColumn('receiving_reports_table', 'receiving_report_request_no') && $rfcId) {
                $requestNo = \App\Support\ProcurementRequestNumber::resolveFromRfc((int) $rfcId);
                if ($requestNo) {
                    $payload['receiving_report_request_no'] = $requestNo;
                }
            }

            $id = DB::table('receiving_reports_table')->insertGetId($payload);

            $this->replaceItems($id, $validated['items'] ?? [], $request);
            if (!$isDraft && !$this->hasCompleteRrItem($id)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'items' => 'Add at least one item with quantity of 1 or more before submitting.',
                ]);
            }
            $this->linkRfc($rfcId, $id);
            if ($pettyCashId) {
                PettyCashWorkflowSync::syncFromRr((int) $id, $pettyCashId);
            }
            $this->attachRelatedDocuments($id, $rfcId, $atpId);

            $backOrders = 0;
            if (!$isDraft) {
                $this->notifyReceiving($id, $reviewerId);
                $this->syncOrAmountToDv((int) $id, $rfcId, $orMoney['orAmount'], $orMoney['changeAmount']);
            } elseif ($orMoney['orAmount'] !== null) {
                $this->syncOrAmountToDv((int) $id, $rfcId, $orMoney['orAmount'], $orMoney['changeAmount']);
            }

            $batchSelectedRaw = trim((string) $request->input('batch_selected_rfcs', ''));
            if (!$isDraft && $batchSelectedRaw !== '') {
                $selectedOtherIds = collect(explode(',', $batchSelectedRaw))
                    ->map(fn ($v) => (int) trim($v))
                    ->filter(fn ($v) => $v > 0 && $v !== $rfcId)
                    ->unique()
                    ->values()
                    ->all();

                $extraSubmitted = 0;
                $submittedRfcIds = $rfcId ? [(int) $rfcId] : [];
                $needOrRfcs = [];
                $skippedReasons = [];
                $batchUsedOrs = [];
                $mainOrNo = trim((string) ($validated['receiving_report_or_number'] ?? ''));
                if ($mainOrNo !== '') {
                    $batchUsedOrs[self::normalizeOrRef($mainOrNo).'|'.self::normalizeOrSupplier((string) ($validated['receiving_report_received_from'] ?? ''))] = true;
                }
                $batchUsedSerials = [];
                foreach ($this->extractNormalizedSerials($validated['items'] ?? []) as $normSn => $origSn) {
                    $batchUsedSerials[$normSn] = $origSn;
                }

                if ($selectedOtherIds !== []) {
                    $batchDraftsMap = json_decode((string) $request->input('batch_drafts_json', '{}'), true);
                    if (!is_array($batchDraftsMap)) {
                        $batchDraftsMap = [];
                    }
                    $otherTargets = $this->eligibleFundingTargets()
                        ->whereIn('request_check_id', $selectedOtherIds)
                        ->values();
                    $otherPrefills = $this->buildRfcPrefill($otherTargets);

                    $batchOrUploads = (array) $request->file('batch_or_attachments', []);
                    $hasOrPathCol = Schema::hasColumn('receiving_reports_table', 'receiving_report_or_attachment_path');
                    $hasRemarksCol = Schema::hasColumn('receiving_reports_table', 'receiving_report_remarks');

                    foreach ($otherTargets as $target) {
                        $tRfcId = (int) $target->request_check_id;
                        $tAtpId = !empty($target->authority_purchase_id) ? (int) $target->authority_purchase_id : null;
                        $tFk = (string) ($target->funding_key ?? '');
                        $tPrefill = $otherPrefills[$tFk] ?? [];
                        $tDraft = is_array($batchDraftsMap[$tFk] ?? null) ? $batchDraftsMap[$tFk] : null;
                        $tOrFile = $batchOrUploads[$tFk] ?? null;

                        if ($hasOrPathCol && (! $tOrFile || ! $tOrFile->isValid())) {
                            $needOrRfcs[] = $tRfcId;
                            continue;
                        }

                        $tIsCashAdvance = $this->requiresOfficialReceipt($tRfcId, $tAtpId);
                        $tOrNo = trim((string) ($tDraft['receiving_report_or_number'] ?? ''));
                        $tOrAmtRaw = $tDraft['receiving_report_or_amount'] ?? null;
                        if ($tIsCashAdvance && ($tOrNo === '' || $tOrAmtRaw === null || trim((string) $tOrAmtRaw) === '')) {
                            $needOrRfcs[] = $tRfcId;
                            continue;
                        }
                        $tLabel = (string) ($target->request_check_form_number ?? ('RFC #'.$tRfcId));

                        DB::table('request_check_table')->where('request_check_id', $tRfcId)->lockForUpdate()->first();
                        if ($tEligError = $this->rrEligibilityError($tRfcId, $tAtpId, null, true)) {
                            $skippedReasons[] = $tLabel.': '.$tEligError;
                            continue;
                        }
                        if ($this->hasBlockingRr($tRfcId, $tAtpId)) {
                            $skippedReasons[] = $tLabel.': a Receiving Report already exists.';
                            continue;
                        }

                        $sourceItems = ($tDraft && !empty($tDraft['items']) && is_array($tDraft['items']))
                            ? $tDraft['items']
                            : ($tPrefill['items'] ?? []);

                        $tItems = collect($sourceItems)
                            ->map(fn ($it) => [
                                'ordered_qty' => $it['ordered_qty'] ?? ($it['quantity'] ?? 1),
                                'quantity' => ($it['quantity'] !== '' && $it['quantity'] !== null) ? (int) $it['quantity'] : 0,
                                'damaged_qty' => ($it['damaged_qty'] ?? '') !== '' ? (int) $it['damaged_qty'] : 0,
                                'unit' => $it['unit'] ?? 'pcs',
                                'article' => $it['article'] ?? '',
                                'brand' => $it['brand'] ?? '',
                                'serial_number' => $it['serial_number'] ?? '',
                                'condition' => $it['condition'] ?? 'ok',
                                'condition_remarks' => $it['condition_remarks'] ?? '',
                                'unit_price' => ($it['unit_price'] ?? '') !== '' ? (float) str_replace(',', '', (string) $it['unit_price']) : null,
                                'supplier_id' => ($it['supplier_id'] ?? '') !== '' ? $it['supplier_id'] : null,
                                'supplier_name' => $it['supplier_name'] ?? '',
                            ])
                            ->filter(fn ($it) => trim((string) $it['article']) !== '')
                            ->values()
                            ->all();

                        if ($tItems === []) {
                            $skippedReasons[] = $tLabel.': add at least one item.';
                            continue;
                        }
                        $tInv = trim((string) ($tDraft['receiving_report_invoice_no'] ?? ''));
                        $tDr = trim((string) ($tDraft['receiving_report_dr_no'] ?? ''));
                        if ($tInv === '' && $tDr === '') {
                            $skippedReasons[] = $tLabel.': enter an Invoice No. or D.R. No.';
                            continue;
                        }
                        if ($tRowError = $this->rrItemRowsError($tItems, $tAtpId, null, $batchUsedSerials)) {
                            $skippedReasons[] = $tLabel.': '.$tRowError;
                            continue;
                        }
                        if ($tFundError = $this->validateRrItemsForFunding($tRfcId, $tAtpId, $tItems)) {
                            $skippedReasons[] = $tLabel.': '.$tFundError;
                            continue;
                        }

                        $tReceivedFrom = !empty($tDraft['receiving_report_received_from']) ? (string) $tDraft['receiving_report_received_from'] : (string) ($tPrefill['received_from'] ?? ($target->request_check_payee ?? ''));
                        $tOrAmtVal = ($tOrAmtRaw !== null && trim((string) $tOrAmtRaw) !== '' && is_numeric(str_replace(',', '', (string) $tOrAmtRaw)))
                            ? round((float) str_replace(',', '', (string) $tOrAmtRaw), 2)
                            : null;
                        $tChkAmtVal = $this->fundsAmountFor($tRfcId);
                        if ($tIsCashAdvance) {
                            if ($tMoneyError = $this->orAmountFundsError($tOrAmtVal, $tChkAmtVal, true)) {
                                $skippedReasons[] = $tLabel.': '.$tMoneyError;
                                continue;
                            }
                            $tItemsTotal = round(collect($tItems)->sum(fn ($it) => (float) ($it['quantity'] ?? 0) * (float) ($it['unit_price'] ?? 0)), 2);
                            $tCap = $tChkAmtVal !== null ? min($tOrAmtVal, $tChkAmtVal) : $tOrAmtVal;
                            if ($tItemsTotal > $tCap + 0.009) {
                                $skippedReasons[] = $tLabel.': items total ₱'.number_format($tItemsTotal, 2).' exceeds ₱'.number_format($tCap, 2).'.';
                                continue;
                            }
                            $tOrKey = self::normalizeOrRef($tOrNo).'|'.self::normalizeOrSupplier($tReceivedFrom);
                            $tDupLabel = null;
                            if (isset($batchUsedOrs[$tOrKey]) || ($tDupLabel = $this->duplicateOrRrLabel($tOrNo, $tReceivedFrom)) !== null) {
                                $skippedReasons[] = $tLabel.': Official Receipt No. "'.$tOrNo.'" is already recorded'.(! empty($tDupLabel) ? ' in '.$tDupLabel : ' in this batch').'.';
                                continue;
                            }
                            $batchUsedOrs[$tOrKey] = true;
                        }

                        $tPayload = [
                            'receiving_report_form_number' => RrFormNumber::allocateOnSubmit(null),
                            'receiving_report_request_check_id' => $tRfcId,
                            'receiving_report_atp_id' => $tAtpId,
                            'receiving_report_date' => !empty($tDraft['receiving_report_date']) ? $tDraft['receiving_report_date'] : ($validated['receiving_report_date'] ?? now()->toDateString()),
                            'receiving_report_received_from' => $tReceivedFrom,
                            'receiving_report_supplier_address_override' => isset($tDraft['receiving_report_supplier_address_override']) ? (string) $tDraft['receiving_report_supplier_address_override'] : (string) ($tPrefill['address'] ?? ''),
                            'receiving_report_invoice_no' => !empty($tDraft['receiving_report_invoice_no']) ? (string) $tDraft['receiving_report_invoice_no'] : null,
                            'receiving_report_dr_no' => !empty($tDraft['receiving_report_dr_no']) ? (string) $tDraft['receiving_report_dr_no'] : null,
                            'receiving_report_delivery_date' => !empty($tDraft['receiving_report_delivery_date']) ? $tDraft['receiving_report_delivery_date'] : ($validated['receiving_report_delivery_date'] ?? now()->toDateString()),
                            'receiving_report_received_by_signature' => $payload['receiving_report_received_by_signature'] ?? null,
                            'receiving_report_status' => 'Submitted',
                            'receiving_report_created_by' => auth()->id(),
                            'receiving_report_submitted_by' => auth()->id(),
                            'receiving_report_submitted_at' => now(),
                            'receiving_report_created_at' => now(),
                            'receiving_report_updated_at' => now(),
                        ];
                        if ($hasRemarksCol) {
                            $tRemarks = trim((string) ($tDraft['receiving_report_remarks'] ?? ''));
                            $tPayload['receiving_report_remarks'] = $tRemarks !== '' ? mb_substr($tRemarks, 0, 2000) : null;
                        }
                        if ($hasOrPathCol && $tOrFile && $tOrFile->isValid()) {
                            $storedOrPath = $tOrFile->store('receiving-reports/or', 'public');
                            $tPayload['receiving_report_or_attachment_path'] = $storedOrPath;
                            $tPayload['receiving_report_or_attachment_name'] = $tOrFile->getClientOriginalName();
                            $tPayload['receiving_report_or_attachment_mime'] = $tOrFile->getClientMimeType();
                        }
                        $tChangeVal = ($tChkAmtVal !== null && $tOrAmtVal !== null)
                            ? max(0.0, round($tChkAmtVal - $tOrAmtVal, 2))
                            : null;
                        if (Schema::hasColumn('receiving_reports_table', 'receiving_report_or_number') && $tOrNo !== '') {
                            $tPayload['receiving_report_or_number'] = mb_substr($tOrNo, 0, 100);
                        }
                        if (Schema::hasColumn('receiving_reports_table', 'receiving_report_or_amount')) {
                            $tPayload['receiving_report_or_amount'] = $tOrAmtVal;
                        }
                        if (Schema::hasColumn('receiving_reports_table', 'receiving_report_check_amount')) {
                            $tPayload['receiving_report_check_amount'] = $tChkAmtVal;
                        }
                        if (Schema::hasColumn('receiving_reports_table', 'receiving_report_change_amount')) {
                            $tPayload['receiving_report_change_amount'] = $tChangeVal;
                        }
                        if (Schema::hasColumn('receiving_reports_table', 'receiving_report_received_by_name')) {
                            $tPayload['receiving_report_received_by_name'] = $payload['receiving_report_received_by_name'] ?? null;
                        }
                        if (Schema::hasColumn('receiving_reports_table', 'receiving_report_assigned_reviewer_id')) {
                            $tPayload['receiving_report_assigned_reviewer_id'] = $reviewerId;
                        }
                        if (Schema::hasColumn('receiving_reports_table', 'receiving_report_supplier_id') && !empty($tPrefill['supplier_id'])) {
                            $tPayload['receiving_report_supplier_id'] = (int) $tPrefill['supplier_id'];
                        }
                        if (Schema::hasColumn('receiving_reports_table', 'receiving_report_request_no') && $tRfcId) {
                            $tRequestNo = \App\Support\ProcurementRequestNumber::resolveFromRfc($tRfcId);
                            if ($tRequestNo) {
                                $tPayload['receiving_report_request_no'] = $tRequestNo;
                            }
                        }

                        $tId = DB::table('receiving_reports_table')->insertGetId($tPayload);
                        $this->replaceItems($tId, $tItems, null);
                        $this->storeBatchItemPhotos($request, (int) $tId, $tFk);
                        $this->linkRfc($tRfcId, $tId);
                        $this->attachRelatedDocuments($tId, $tRfcId, $tAtpId);
                        $this->notifyReceiving($tId, $reviewerId);
                        if ($tOrAmtVal !== null) {
                            $this->syncOrAmountToDv((int) $tId, $tRfcId, $tOrAmtVal, $tChangeVal);
                        }
                        foreach ($this->extractNormalizedSerials($tItems) as $normSn => $origSn) {
                            $batchUsedSerials[$normSn] = $origSn;
                        }
                        $submittedRfcIds[] = $tRfcId;
                        $extraSubmitted++;
                    }
                }

                $totalSubmitted = 1 + $extraSubmitted;
                $batchMsg = 'Submitted '.$totalSubmitted.' '.($totalSubmitted === 1 ? 'Receiving Report' : 'Receiving Reports').' for Second Count.';
                if ($backOrders > 0) {
                    $batchMsg .= ' '.$backOrders.' back '.($backOrders === 1 ? 'order' : 'orders').' recorded.';
                }
                if ($skippedReasons !== []) {
                    $batchMsg .= ' Not submitted — '.implode(' ', array_slice($skippedReasons, 0, 5));
                }

                $remainingAfterBatch = collect(explode(',', (string) $request->input('batch_rfcs', '')))
                    ->map(fn ($v) => (int) trim($v))
                    ->merge($needOrRfcs)
                    ->filter(fn ($v) => $v > 0 && ! in_array($v, $submittedRfcIds, true))
                    ->unique()
                    ->values()
                    ->all();

                if ($remainingAfterBatch !== []) {
                    $remCount = count($remainingAfterBatch);

                    return ProcurementPortal::redirect('rr.index', ['batch_rfcs' => implode(',', $remainingAfterBatch)])
                        ->with('success', $batchMsg.' '.$remCount.' '.($remCount === 1 ? 'RR' : 'RRs').' remaining — continue completing below.');
                }

                return ProcurementPortal::redirect('rr.index')->with('success', $batchMsg);
            }

            $remainingBatchRfcs = collect(explode(',', (string) $request->input('batch_rfcs', '')))
                ->map(fn ($v) => (int) trim($v))
                ->filter(fn ($v) => $v > 0 && $v !== $rfcId)
                ->unique()
                ->values()
                ->all();

            $baseMsg = $isDraft
                ? ProcurementDraftLabel::flashSaved('Receiving Report')
                : $this->submittedMessage($backOrders);

            if ($remainingBatchRfcs !== []) {
                $remCount = count($remainingBatchRfcs);

                return ProcurementPortal::redirect('rr.index', ['batch_rfcs' => implode(',', $remainingBatchRfcs)])
                    ->with('success', $baseMsg.' '.$remCount.' '.($remCount === 1 ? 'RR' : 'RRs').' remaining in batch.');
            }

            return ProcurementPortal::redirect('rr.index')->with('success', $baseMsg);
        });
    }

    public function update(Request $request, $id)
    {
        $rr = $this->findRr($id);
        if (!$rr || !$this->isEditable($rr)) {
            return back()->with('error', ProcurementDraftLabel::onlyEditableError('Receiving Reports'));
        }

        $isDraft = $request->input('save_action', 'draft') === 'draft';
        $validated = $this->validateRr($request, $isDraft, $id);
        [$rfcId, $atpId, $pettyCashId] = $this->resolveRrTarget($validated, $rr);
        $receivedName = trim((string) ($validated['receiving_report_received_by_name'] ?? ($rr->receiving_report_received_by_name ?? '')));
        $receivedSig = RisWorkflow::normalizeDrawnSignature($validated['receiving_report_received_by_signature'] ?? null)
            ?? (RisWorkflow::isDrawnSignature((string) ($rr->receiving_report_received_by_signature ?? ''))
                ? (string) $rr->receiving_report_received_by_signature
                : null);
        if (!$isDraft && ($receivedName === '' || !$receivedSig)) {
            throw ValidationException::withMessages([
                'receiving_report_received_by_signature' => 'Printed name and a drawn/uploaded signature are required before submitting.',
            ]);
        }

        if ($error = $this->rrEligibilityError($rfcId, $atpId, $id, true, $pettyCashId)) {
            return back()->withInput()->with('error', $error);
        }

        $orFile = $this->storeOrAttachment($request, $rr, $pettyCashId);
        $this->persistOrAttachment((int) $id, $orFile);

        if (!$isDraft && ($itemError = $this->rrItemRowsError($validated['items'] ?? [], $atpId, (int) $id, [], $pettyCashId))) {
            return back()->withInput()->with('error', $itemError);
        }

        if (!$isDraft && ($itemError = $this->validateRrItemsForFunding($rfcId, $atpId, $validated['items'] ?? [], (int) $id))) {
            return back()->withInput()->with('error', $itemError);
        }

        $validated = $this->lockReimbursementOr($validated, $pettyCashId);
        $orMoney = $this->resolveOrMoneyFields($validated, $rfcId, $pettyCashId, $atpId, $isDraft);
        $this->assertOfficialReceiptForCashAdvance($isDraft, $rfcId, $atpId, $validated, $orFile, $rr, $pettyCashId, $orMoney);

        return DB::transaction(function () use ($request, $validated, $rr, $isDraft, $id, $rfcId, $atpId, $pettyCashId, $receivedName, $receivedSig, $orMoney, $orFile) {
            $now = now();
            $reviewerId = $isDraft
                ? null
                : ReviewerAssignment::resolve(request(), WorkflowNotifier::ROLE_RECEIVING);
            $wasRevision = $rr->receiving_report_status === 'Minor Revision';
            $status = $isDraft
                ? ($wasRevision ? 'Minor Revision' : 'Draft')
                : ($wasRevision ? 'Resubmitted' : 'Submitted');

            $formNumber = $isDraft
                ? ($wasRevision ? ($rr->receiving_report_form_number ?? null) : null)
                : (filled($validated['receiving_report_form_number'] ?? null)
                    ? (string) $validated['receiving_report_form_number']
                    : RrFormNumber::allocateOnSubmit($rr->receiving_report_form_number ?? null));

            $payload = [
                'receiving_report_request_check_id' => $rfcId,
                'receiving_report_form_number' => $formNumber,
                'receiving_report_date' => $validated['receiving_report_date'] ?? null,
                'receiving_report_received_from' => $validated['receiving_report_received_from'] ?? null,
                'receiving_report_supplier_address_override' => $validated['receiving_report_supplier_address_override'] ?? null,
                'receiving_report_invoice_no' => $validated['receiving_report_invoice_no'] ?? null,
                'receiving_report_dr_no' => $validated['receiving_report_dr_no'] ?? null,
                'receiving_report_delivery_date' => $validated['receiving_report_delivery_date'] ?? null,
                'receiving_report_received_by_signature' => $receivedSig ?: ($receivedName !== '' ? $receivedName : $rr->receiving_report_received_by_signature),
                'receiving_report_status' => $status,
                'receiving_report_submitted_by' => $isDraft ? $rr->receiving_report_submitted_by : auth()->id(),
                'receiving_report_submitted_at' => $isDraft ? $rr->receiving_report_submitted_at : $now,
                'receiving_report_updated_at' => $now,
            ];
            if (PettyCashWorkflowSync::rrSupportsPettyCash()) {
                $payload['receiving_report_petty_cash_id'] = $pettyCashId;
            }
            if (Schema::hasColumn('receiving_reports_table', 'receiving_report_or_number')) {
                $payload['receiving_report_or_number'] = $validated['receiving_report_or_number'] ?? null;
            }
            if (Schema::hasColumn('receiving_reports_table', 'receiving_report_remarks')) {
                $payload['receiving_report_remarks'] = filled($validated['receiving_report_remarks'] ?? null)
                    ? trim((string) $validated['receiving_report_remarks'])
                    : null;
            }
            if (Schema::hasColumn('receiving_reports_table', 'receiving_report_or_amount')) {
                $payload['receiving_report_or_amount'] = $orMoney['orAmount'];
                $payload['receiving_report_check_amount'] = $orMoney['checkAmount'];
                $payload['receiving_report_change_amount'] = $orMoney['changeAmount'];
            }
            if (Schema::hasColumn('receiving_reports_table', 'receiving_report_or_attachment_path')) {
                $payload['receiving_report_or_attachment_path'] = $orFile['path'];
                $payload['receiving_report_or_attachment_name'] = $orFile['name'];
                $payload['receiving_report_or_attachment_mime'] = $orFile['mime'];
            }
            if (Schema::hasColumn('receiving_reports_table', 'receiving_report_or_attachments')) {
                $payload['receiving_report_or_attachments'] = ! empty($orFile['files'])
                    ? json_encode($orFile['files'])
                    : null;
            }
            if (Schema::hasColumn('receiving_reports_table', 'receiving_report_received_by_name')) {
                $payload['receiving_report_received_by_name'] = $receivedName !== '' ? $receivedName : null;
            }
            if (! $isDraft && Schema::hasColumn('receiving_reports_table', 'receiving_report_assigned_reviewer_id')) {
                $payload['receiving_report_assigned_reviewer_id'] = $reviewerId;
            }

            DB::table('receiving_reports_table')->where('receiving_report_id', $id)->update($payload);

            $this->replaceItems($id, $validated['items'] ?? [], $request);
            if (!$isDraft && !$this->hasCompleteRrItem($id)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'items' => 'Add at least one item with quantity of 1 or more before submitting.',
                ]);
            }
            $this->linkRfc($rfcId, $id);
            if ($pettyCashId) {
                PettyCashWorkflowSync::syncFromRr((int) $id, $pettyCashId);
            }
            $this->attachRelatedDocuments($id, $rfcId, $atpId);

            $backOrders = 0;
            if (! $isDraft) {
                $this->notifyReceiving($id, $reviewerId);
            }
            if ($orMoney['orAmount'] !== null) {
                $this->syncOrAmountToDv((int) $id, $rfcId, $orMoney['orAmount'], $orMoney['changeAmount']);
            }

            return ProcurementPortal::redirect('rr.index')->with(
                'success',
                $isDraft ? 'Receiving Report updated.' : $this->submittedMessage($backOrders)
            );
        });
    }

    public function submit($id)
    {
        $reviewerId = ReviewerAssignment::resolve(request(), WorkflowNotifier::ROLE_RECEIVING);

        return DB::transaction(function () use ($id, $reviewerId) {
            $rr = DB::table('receiving_reports_table')->where('receiving_report_id', $id)->lockForUpdate()->first();
            if (!$rr || !$this->isEditable($rr)) {
                return back()->with('error', 'This Receiving Report cannot be submitted.');
            }
            PurchaserDocumentAccess::assertOwns($rr, 'rr');

            [$rfcId, $atpId, $pettyCashId] = $this->resolveRrTarget([], $rr);
            if ($error = $this->rrEligibilityError($rfcId, $atpId, $id, true, $pettyCashId)) {
                return back()->with('error', $error);
            }

            if (!$this->hasCompleteRrItem($id)) {
                return back()->with('error', 'Add at least one item with quantity of 1 or more before submitting.');
            }

            $storedRows = $this->storedRrItemRows((int) $id);
            if ($itemError = $this->rrItemRowsError($storedRows, $atpId, (int) $id)) {
                return back()->with('error', $itemError);
            }
            if ($fundingError = $this->validateRrItemsForFunding($rfcId, $atpId, $storedRows, (int) $id)) {
                return back()->with('error', $fundingError);
            }

            $receivedName = trim((string) ($rr->receiving_report_received_by_name ?? ''));
            if ($receivedName === '' && !RisWorkflow::isDrawnSignature((string) ($rr->receiving_report_received_by_signature ?? ''))) {
                $receivedName = trim((string) ($rr->receiving_report_received_by_signature ?? ''));
            }
            if ($receivedName === '' || !RisWorkflow::isDrawnSignature((string) ($rr->receiving_report_received_by_signature ?? ''))) {
                return back()->with('error', 'Printed name and a drawn/uploaded signature are required before submitting.');
            }

            if (blank($rr->receiving_report_date)) {
                return back()->with('error', 'Date is required before submitting.');
            }
            if (blank($rr->receiving_report_invoice_no ?? null) && blank($rr->receiving_report_dr_no ?? null)) {
                return back()->with('error', 'Enter at least a Refer Invoice No. or a D.R. No. before submitting. Open Edit to enter it.');
            }

            $rfcIdForOr = (int) ($rr->receiving_report_request_check_id ?? $rfcId ?? 0) ?: null;
            $atpIdForOr = (int) ($rr->receiving_report_atp_id ?? $atpId ?? 0) ?: null;
            $pcIdForOr = (int) ($rr->receiving_report_petty_cash_id ?? $pettyCashId ?? 0) ?: null;
            if ($this->requiresOfficialReceipt($rfcIdForOr, $atpIdForOr, $pcIdForOr)) {
                if (
                    Schema::hasColumn('receiving_reports_table', 'receiving_report_or_number')
                    && blank($rr->receiving_report_or_number ?? null)
                ) {
                    return back()->with('error', 'Official Receipt (OR) number is required for Cash Advance Receiving Reports. Open Edit and enter the OR details.');
                }
                if (
                    Schema::hasColumn('receiving_reports_table', 'receiving_report_or_amount')
                    && ($rr->receiving_report_or_amount === null || $rr->receiving_report_or_amount === '')
                ) {
                    return back()->with('error', 'OR amount is required for Cash Advance Receiving Reports. Open Edit and enter the amount from the Official Receipt.');
                }
                if ($moneyError = $this->storedRrMoneyError($rr, $rfcIdForOr, $pcIdForOr)) {
                    return back()->with('error', $moneyError.' Open Edit to correct it.');
                }
            }
            if (
                Schema::hasColumn('receiving_reports_table', 'receiving_report_or_attachment_path')
                && blank($rr->receiving_report_or_attachment_path ?? null)
            ) {
                return back()->with('error', 'Upload a photo or PDF of the Official Receipt before submitting. Open Edit to attach it.');
            }

            $wasRevision = $rr->receiving_report_status === 'Minor Revision';
            $update = [
                'receiving_report_status' => $wasRevision ? 'Resubmitted' : 'Submitted',
                'receiving_report_form_number' => RrFormNumber::allocateOnSubmit($rr->receiving_report_form_number ?? null),
                'receiving_report_submitted_by' => auth()->id(),
                'receiving_report_submitted_at' => now(),
                'receiving_report_updated_at' => now(),
            ];
            if (Schema::hasColumn('receiving_reports_table', 'receiving_report_assigned_reviewer_id')) {
                $update['receiving_report_assigned_reviewer_id'] = $reviewerId;
            }
            DB::table('receiving_reports_table')->where('receiving_report_id', $id)->update($update);
            $this->linkRfc($rfcId, $id);
            if ($pettyCashId) {
                PettyCashWorkflowSync::syncFromRr((int) $id, $pettyCashId);
            }
            $this->attachRelatedDocuments($id, $rfcId, $atpId);
            $backOrders = 0;
            $this->notifyReceiving($id, $reviewerId);
            $this->syncOrAmountToDv(
                (int) $id,
                $rfcId,
                isset($rr->receiving_report_or_amount) ? (float) $rr->receiving_report_or_amount : null,
                isset($rr->receiving_report_change_amount) ? (float) $rr->receiving_report_change_amount : null
            );

            return back()->with('success', $this->submittedMessage($backOrders));
        });
    }

    public function batchSubmit(Request $request)
    {
        $validated = $request->validate([
            'rr_ids' => 'required|array|min:1',
            'rr_ids.*' => 'integer|min:1',
        ]);

        $ids = collect($validated['rr_ids'])->map(fn ($v) => (int) $v)->unique()->values();
        $reviewerId = ReviewerAssignment::resolve($request, WorkflowNotifier::ROLE_RECEIVING);

        $submittedCount = 0;
        $totalBackOrders = 0;
        $skipped = [];

        DB::transaction(function () use ($ids, $reviewerId, &$submittedCount, &$totalBackOrders, &$skipped) {
            foreach ($ids as $id) {
                $rr = DB::table('receiving_reports_table')->where('receiving_report_id', $id)->lockForUpdate()->first();
                if (!$rr || !$this->isEditable($rr)) {
                    $skipped[] = 'RR #'.$id.': not editable';
                    continue;
                }
                PurchaserDocumentAccess::assertOwns($rr, 'rr');
                $label = trim((string) ($rr->receiving_report_form_number ?? '')) ?: ('RR #'.$id);

                [$rfcId, $atpId, $pettyCashId] = $this->resolveRrTarget([], $rr);
                if ($error = $this->rrEligibilityError($rfcId, $atpId, $id, true, $pettyCashId)) {
                    $skipped[] = $label.': '.$error;
                    continue;
                }
                if (!$this->hasCompleteRrItem($id)) {
                    $skipped[] = $label.': add at least one item with quantity of 1 or more';
                    continue;
                }
                $storedRows = $this->storedRrItemRows((int) $id);
                if ($itemError = $this->rrItemRowsError($storedRows, $atpId, (int) $id)) {
                    $skipped[] = $label.': '.$itemError;
                    continue;
                }
                if ($fundingError = $this->validateRrItemsForFunding($rfcId, $atpId, $storedRows, (int) $id)) {
                    $skipped[] = $label.': '.$fundingError;
                    continue;
                }

                $receivedName = trim((string) ($rr->receiving_report_received_by_name ?? ''));
                if ($receivedName === '' && !RisWorkflow::isDrawnSignature((string) ($rr->receiving_report_received_by_signature ?? ''))) {
                    $receivedName = trim((string) ($rr->receiving_report_received_by_signature ?? ''));
                }
                if ($receivedName === '' || !RisWorkflow::isDrawnSignature((string) ($rr->receiving_report_received_by_signature ?? ''))) {
                    $skipped[] = $label.': missing printed name or signature';
                    continue;
                }
                if (blank($rr->receiving_report_date)) {
                    $skipped[] = $label.': missing date';
                    continue;
                }
                if (blank($rr->receiving_report_invoice_no ?? null) && blank($rr->receiving_report_dr_no ?? null)) {
                    $skipped[] = $label.': missing Refer Invoice No. and D.R. No.';
                    continue;
                }

                $rfcIdForOr = (int) ($rr->receiving_report_request_check_id ?? $rfcId ?? 0) ?: null;
                $atpIdForOr = (int) ($rr->receiving_report_atp_id ?? $atpId ?? 0) ?: null;
                $pcIdForOr = (int) ($rr->receiving_report_petty_cash_id ?? $pettyCashId ?? 0) ?: null;
                if ($this->requiresOfficialReceipt($rfcIdForOr, $atpIdForOr, $pcIdForOr)) {
                    if (
                        (Schema::hasColumn('receiving_reports_table', 'receiving_report_or_number') && blank($rr->receiving_report_or_number ?? null))
                        || (Schema::hasColumn('receiving_reports_table', 'receiving_report_or_amount') && ($rr->receiving_report_or_amount === null || $rr->receiving_report_or_amount === ''))
                    ) {
                        $skipped[] = $label.': missing Cash Advance Official Receipt details';
                        continue;
                    }
                    if ($moneyError = $this->storedRrMoneyError($rr, $rfcIdForOr, $pcIdForOr)) {
                        $skipped[] = $label.': '.$moneyError;
                        continue;
                    }
                    if (($dupLabel = $this->duplicateOrRrLabel((string) $rr->receiving_report_or_number, (string) ($rr->receiving_report_received_from ?? ''), (int) $id)) !== null) {
                        $skipped[] = $label.': Official Receipt No. "'.$rr->receiving_report_or_number.'" is already recorded in '.$dupLabel;
                        continue;
                    }
                }
                if (
                    Schema::hasColumn('receiving_reports_table', 'receiving_report_or_attachment_path')
                    && blank($rr->receiving_report_or_attachment_path ?? null)
                ) {
                    $skipped[] = $label.': missing Official Receipt attachment';
                    continue;
                }

                $wasRevision = $rr->receiving_report_status === 'Minor Revision';
                $update = [
                    'receiving_report_status' => $wasRevision ? 'Resubmitted' : 'Submitted',
                    'receiving_report_form_number' => RrFormNumber::allocateOnSubmit($rr->receiving_report_form_number ?? null),
                    'receiving_report_submitted_by' => auth()->id(),
                    'receiving_report_submitted_at' => now(),
                    'receiving_report_updated_at' => now(),
                ];
                if (Schema::hasColumn('receiving_reports_table', 'receiving_report_assigned_reviewer_id')) {
                    $update['receiving_report_assigned_reviewer_id'] = $reviewerId;
                }
                DB::table('receiving_reports_table')->where('receiving_report_id', $id)->update($update);
                $this->linkRfc($rfcId, $id);
            if ($pettyCashId) {
                PettyCashWorkflowSync::syncFromRr((int) $id, $pettyCashId);
            }
                $this->attachRelatedDocuments($id, $rfcId, $atpId);
                $this->notifyReceiving($id, $reviewerId);
                $this->syncOrAmountToDv(
                    (int) $id,
                    $rfcId,
                    isset($rr->receiving_report_or_amount) ? (float) $rr->receiving_report_or_amount : null,
                    isset($rr->receiving_report_change_amount) ? (float) $rr->receiving_report_change_amount : null
                );
                $submittedCount++;
            }
        });

        if ($submittedCount === 0) {
            return back()->with('error', $skipped !== [] ? implode(' · ', $skipped) : 'No Receiving Reports were submitted.');
        }

        $msg = 'Submitted '.$submittedCount.' '.($submittedCount === 1 ? 'Receiving Report' : 'Receiving Reports').' for Second Count.';
        if ($totalBackOrders > 0) {
            $msg .= ' '.$totalBackOrders.' back '.($totalBackOrders === 1 ? 'order' : 'orders').' recorded.';
        }
        if ($skipped !== []) {
            $msg .= ' Skipped: '.implode(' · ', $skipped);
        }

        return back()->with('success', $msg);
    }

    public function archive($id)
    {
        $rr = $this->findRr($id);
        if (!$rr || !in_array($rr->receiving_report_status, ['Completed', 'Returned'], true)) {
            return back()->with('error', 'Only completed or returned Receiving Reports can be archived.');
        }

        if ($rr->receiving_report_status === 'Completed') {
            $path = null;
            $rfcId = (int) ($rr->receiving_report_request_check_id ?? 0);
            $atpId = (int) ($rr->receiving_report_atp_id ?? 0);
            if ($rfcId > 0 && Schema::hasTable('request_check_table')) {
                $rfc = DB::table('request_check_table')->where('request_check_id', $rfcId)->first();
                $path = $rfc->request_check_funding_type ?? null;
                if ($atpId < 1) {
                    $atpId = (int) ($rfc->request_check_authority_purchase_id ?? 0);
                }
            }
            if ($atpId > 0 && Schema::hasTable('authority_to_purchase_table')) {
                $atpPath = DB::table('authority_to_purchase_table')
                    ->where('authority_purchase_id', $atpId)
                    ->value('authority_purchase_payment_path');
                $path = $atpPath ?: $path;
            }
            if (ProcurementPaymentPath::requiresLiquidation($path)) {
                $hasLiq = Schema::hasTable('liquidation_reports_table')
                    && DB::table('liquidation_reports_table')
                        ->where('liquidation_report_receiving_report_id', $id)
                        ->where(function ($q) {
                            $q->whereNull('liquidation_report_is_archived')
                                ->orWhere('liquidation_report_is_archived', 0);
                        })
                        ->where('liquidation_report_status', '!=', 'Rejected')
                        ->exists();
                if (! $hasLiq) {
                    return back()->with('error', 'Create the Liquidation Report before archiving this Receiving Report.');
                }
            }
        }

        DocumentWorkflowService::setArchived(
            'receiving_reports_table',
            'receiving_report_id',
            $id,
            'receiving_report_is_archived',
            'receiving_report_updated_at',
            true
        );

        return back()->with('success', 'Receiving Report archived.');
    }

    public function restore($id)
    {
        $rr = $this->findRr($id);
        if (!$rr) {
            return back()->with('error', 'Receiving Report not found.');
        }

        DocumentWorkflowService::setArchived(
            'receiving_reports_table',
            'receiving_report_id',
            $id,
            'receiving_report_is_archived',
            'receiving_report_updated_at',
            false
        );

        return back()->with('success', 'Receiving Report restored.');
    }

    public static function reviewBaseQuery()
    {
        return DB::table('receiving_reports_table')
            ->leftJoin(
                'request_check_table',
                'receiving_reports_table.receiving_report_request_check_id',
                '=',
                'request_check_table.request_check_id'
            )
            ->select(
                'receiving_reports_table.*',
                'request_check_table.request_check_form_number',
                'request_check_table.request_check_payee'
            );
    }

    private function validateRr(Request $request, bool $isDraft, $ignoreRrId = null): array
    {
        $validated = $request->validate([
            'save_action' => ['required', 'in:draft,submit'],
            'receiving_report_request_check_id' => [
                'nullable',
                'integer',
                'exists:request_check_table,request_check_id',
            ],
            'receiving_report_petty_cash_id' => [
                'nullable',
                'integer',
                'exists:petty_cash_requests_table,petty_cash_id',
            ],
            'receiving_report_funding_key' => ['nullable', 'string', 'regex:/^(?:\d+:\d+|pc:\d+)$/'],
            'receiving_report_form_number' => $this->rrFormNumberRules(false, $ignoreRrId),
            'receiving_report_date' => [$isDraft ? 'nullable' : 'required', 'date', 'after_or_equal:today'],
            'receiving_report_received_from' => [$isDraft ? 'nullable' : 'required', 'string', 'max:255'],
            'receiving_report_supplier_address_override' => ['nullable', 'string', 'max:100'],
            'receiving_report_invoice_no' => \App\Support\InputLimits::docRefRules(false),
            'receiving_report_dr_no' => \App\Support\InputLimits::docRefRules(false),
            // Official Receipt fields are required only for Cash Advance (enforced after funding resolve).
            'receiving_report_or_number' => Schema::hasColumn('receiving_reports_table', 'receiving_report_or_number')
                ? \App\Support\InputLimits::docRefRules(false)
                : ['nullable', 'string', 'max:'.\App\Support\InputLimits::DOC_REF_NO],
            'receiving_report_or_amount' => [
                'nullable',
                'numeric',
                'min:0',
                'max:'.\App\Support\InputLimits::COST,
                'regex:/^\d{1,'.\App\Support\InputLimits::MONEY_WHOLE_DIGITS.'}(\.\d{1,'.\App\Support\InputLimits::MONEY_DECIMAL_DIGITS.'})?$/',
            ],
            'receiving_report_check_amount' => [
                'nullable',
                'numeric',
                'min:0',
                'max:'.\App\Support\InputLimits::COST,
                'regex:/^\d{1,'.\App\Support\InputLimits::MONEY_WHOLE_DIGITS.'}(\.\d{1,'.\App\Support\InputLimits::MONEY_DECIMAL_DIGITS.'})?$/',
            ],
            'receiving_report_change_amount' => [
                'nullable',
                'numeric',
                'min:0',
                'max:'.\App\Support\InputLimits::COST,
            ],
            'or_attachment' => [
                $isDraft ? 'nullable' : 'nullable',
                'file',
                'max:10240',
                'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx',
            ],
            'or_attachments' => ['nullable', 'array', 'max:10'],
            'or_attachments.*' => [
                'nullable',
                'file',
                'max:10240',
                'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx',
            ],
            'kept_or_attachments' => ['nullable', 'array', 'max:10'],
            'kept_or_attachments.*' => ['nullable', 'string', 'max:500'],
            'pc_or_attachment_id' => ['nullable', 'integer'],
            'pc_or_attachment_ids' => ['nullable', 'array', 'max:10'],
            'pc_or_attachment_ids.*' => ['nullable', 'integer'],
            'batch_or_attachments' => ['nullable', 'array'],
            'batch_or_attachments.*' => [
                'nullable',
                'file',
                'max:10240',
                'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx',
            ],
            'receiving_report_delivery_date' => ['nullable', 'date', 'after_or_equal:today'],
            'receiving_report_received_by_name' => [$isDraft ? 'nullable' : 'required', 'string', 'max:255'],
            'receiving_report_received_by_signature' => [$isDraft ? 'nullable' : 'required', 'string', 'max:2000000'],
            'receiving_report_remarks' => ['nullable', 'string', 'max:'.\App\Support\InputLimits::NOTES],
            'items' => ['nullable', 'array', 'max:50'],
            'items.*.quantity' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'items.*.ordered_qty' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'items.*.condition' => ['nullable', 'in:ok,short,bad_order'],
            'items.*.condition_remarks' => ['nullable', 'string', 'max:500'],
            'items.*.unit' => ['nullable', 'string', 'max:50'],
            'items.*.article' => ['nullable', 'string', 'max:2000'],
            'items.*.serial_number' => [
                'nullable',
                'string',
                'max:1000',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $raw = trim((string) ($value ?? ''));
                    if ($raw === '') {
                        return;
                    }
                    $seen = [];
                    foreach (preg_split('/[\r\n,;]+/', $raw) ?: [] as $part) {
                        $sn = trim($part);
                        if ($sn === '') {
                            continue;
                        }
                        if (mb_strlen($sn) > 20) {
                            $fail('Each serial number must not exceed 20 characters.');
                            return;
                        }
                        $key = mb_strtoupper($sn);
                        if (isset($seen[$key])) {
                            $fail('Duplicate serial number "' . $sn . '". Each unit must have a unique serial number.');
                            return;
                        }
                        $seen[$key] = true;
                    }
                },
            ],
            'items.*.brand' => ['nullable', 'string', 'max:150'],
            'items.*.equipment_id' => ['nullable', 'integer', 'exists:equipment_table,equipment_id'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:'.\App\Support\InputLimits::COST],
            'items.*.supplier_id' => ['nullable', 'integer', 'exists:suppliers_table,supplier_id'],
            'items.*.supplier_name' => ['nullable', 'string', 'max:255'],
            'items.*.back_order_id' => ['nullable', 'integer'],
            'items.*.item_id' => ['nullable', 'integer'],
            'items.*.damaged_qty' => ['nullable', 'integer', 'min:0', 'max:9999999', 'lte:items.*.quantity'],
            'items.*.damage_remarks' => ['nullable', 'string', 'max:500'],
            'items.*.photo' => ['nullable', 'image', 'max:5120', 'mimes:jpg,jpeg,png,webp'],
            'batch_item_photos' => ['nullable', 'array'],
            'batch_item_photos.*' => ['nullable', 'array'],
            'batch_item_photos.*.*' => ['nullable', 'array'],
            'batch_item_photos.*.*.photo' => ['nullable', 'image', 'max:5120', 'mimes:jpg,jpeg,png,webp'],
            'batch_item_photos.*.*.unit_photos' => ['nullable', 'array', 'max:50'],
            'batch_item_photos.*.*.unit_photos.*' => ['nullable', 'image', 'max:5120', 'mimes:jpg,jpeg,png,webp'],
            'items.*.clear_photo' => ['nullable', 'boolean'],
            'items.*.unit_photos' => ['nullable', 'array', 'max:50'],
            'items.*.unit_photos.*' => ['nullable', 'image', 'max:5120', 'mimes:jpg,jpeg,png,webp'],
            'items.*.clear_unit_photos' => ['nullable', 'array', 'max:50'],
            'items.*.clear_unit_photos.*' => ['nullable', 'integer', 'min:0', 'max:49'],
        ], [
            'items.*.damaged_qty.lte' => 'Damaged units cannot be more than the quantity received.',
            'receiving_report_form_number.required' => 'Receiving Report number is required before submitting.',
            'receiving_report_form_number.regex' => 'Receiving Report number must follow the format RR-YYYYMMDD-0000001.',
            'receiving_report_form_number.unique' => 'This Receiving Report number is already in use.',
            'receiving_report_or_number.required' => 'Official Receipt (OR) number is required before submitting.',
            'receiving_report_or_amount.required' => 'OR amount from the Official Receipt is required before submitting.',
            'receiving_report_invoice_no.regex' => 'Refer Invoice No. may only use letters, numbers, hyphens, and slashes (max 16).',
            'receiving_report_dr_no.regex' => 'D.R. No. may only use letters, numbers, hyphens, and slashes (max 16).',
            'receiving_report_or_number.regex' => 'OR number may only use letters, numbers, hyphens, and slashes (max 16).',
            'receiving_report_invoice_no.max' => 'Refer Invoice No. may be at most 16 characters.',
            'receiving_report_dr_no.max' => 'D.R. No. may be at most 16 characters.',
            'receiving_report_or_number.max' => 'OR number may be at most 16 characters.',
        ]);

        if (! $isDraft) {
            $invVal = trim((string) ($validated['receiving_report_invoice_no'] ?? ''));
            $drVal = trim((string) ($validated['receiving_report_dr_no'] ?? ''));
            if ($invVal === '' && $drVal === '') {
                throw ValidationException::withMessages([
                    'receiving_report_invoice_no' => 'Please enter at least a Refer Invoice No. or a D.R. No. before submitting.',
                ]);
            }
        }

        return $validated;
    }

    /**
     * Persist one or more OR photos/PDFs (up to 10 files) and return primary + full file list.
     *
     * @return array{path: ?string, name: ?string, mime: ?string, files: array<int, array{path: string, name: string, mime: string, locked: bool}>}
     */
    /**
     * Save the OR files on the RR even when the rest of the form is rejected, so the upload isn't lost.
     */
    private function persistOrAttachment(int $rrId, array $orFile): void
    {
        $update = [];
        if (Schema::hasColumn('receiving_reports_table', 'receiving_report_or_attachment_path')) {
            $update['receiving_report_or_attachment_path'] = $orFile['path'] ?? null;
            $update['receiving_report_or_attachment_name'] = $orFile['name'] ?? null;
            $update['receiving_report_or_attachment_mime'] = $orFile['mime'] ?? null;
        }
        if (Schema::hasColumn('receiving_reports_table', 'receiving_report_or_attachments')) {
            $update['receiving_report_or_attachments'] = ! empty($orFile['files']) ? json_encode($orFile['files']) : null;
        }
        if ($update !== []) {
            DB::table('receiving_reports_table')->where('receiving_report_id', $rrId)->update($update);
        }
    }

    private function storeOrAttachment(Request $request, ?object $existing = null, ?int $pettyCashId = null): array
    {
        $maxFiles = 10;
        $existingFiles = [];
        if ($existing) {
            $rawJson = $existing->receiving_report_or_attachments ?? null;
            if (is_string($rawJson) && trim($rawJson) !== '') {
                $decoded = json_decode($rawJson, true);
                if (is_array($decoded)) {
                    foreach ($decoded as $item) {
                        if (is_array($item) && filled($item['path'] ?? null)) {
                            $existingFiles[] = [
                                'path' => (string) $item['path'],
                                'name' => (string) ($item['name'] ?? basename((string) $item['path'])),
                                'mime' => (string) ($item['mime'] ?? 'application/octet-stream'),
                                'locked' => (bool) ($item['locked'] ?? false),
                            ];
                        }
                    }
                }
            }
            if ($existingFiles === [] && filled($existing->receiving_report_or_attachment_path ?? null)) {
                $existingFiles[] = [
                    'path' => (string) $existing->receiving_report_or_attachment_path,
                    'name' => (string) ($existing->receiving_report_or_attachment_name ?: basename((string) $existing->receiving_report_or_attachment_path)),
                    'mime' => (string) ($existing->receiving_report_or_attachment_mime ?: 'application/octet-stream'),
                    'locked' => false,
                ];
            }
        }

        $isReimbursementPc = $pettyCashId
            && Schema::hasTable('petty_cash_requests_table')
            && DB::table('petty_cash_requests_table')
                ->where('petty_cash_id', $pettyCashId)
                ->where('petty_cash_type', 'reimbursement')
                ->exists();

        $clear = $request->boolean('clear_or_attachment') && ! $isReimbursementPc;
        $hasKeptField = $request->has('kept_or_attachments_present');
        $keptPaths = array_flip(array_map('strval', (array) $request->input('kept_or_attachments', [])));

        $files = [];
        foreach ($existingFiles as $ef) {
            $isLocked = $ef['locked'] || $isReimbursementPc;
            $shouldKeep = $isLocked
                || (! $clear && (! $hasKeptField || isset($keptPaths[$ef['path']])));
            if ($shouldKeep) {
                $ef['locked'] = $isLocked;
                $files[] = $ef;
            } else {
                try {
                    Storage::disk('public')->delete($ef['path']);
                } catch (\Throwable $e) {
                    // ignore missing old file
                }
            }
        }

        // Auto-inherit Official Receipt attachment(s) from Petty Cash Reimbursement on initial creation
        if ($files === [] && $pettyCashId && $isReimbursementPc && Schema::hasTable('petty_cash_attachments_table')) {
            $pcAttIds = array_values(array_filter(array_map('intval', (array) $request->input('pc_or_attachment_ids', []))));
            $singlePcAttId = (int) $request->input('pc_or_attachment_id', 0);
            if ($pcAttIds === [] && $singlePcAttId > 0) {
                $pcAttIds = [$singlePcAttId];
            }

            $attQuery = DB::table('petty_cash_attachments_table')
                ->where('petty_cash_id', $pettyCashId);
            if ($pcAttIds !== []) {
                $attQuery->whereIn('petty_cash_attachment_id', $pcAttIds);
            }
            $pcAtts = $attQuery
                ->orderByRaw("CASE WHEN attachment_kind = 'request' THEN 0 ELSE 1 END")
                ->orderBy('petty_cash_attachment_id')
                ->limit($maxFiles)
                ->get();

            foreach ($pcAtts as $pcAtt) {
                if (count($files) >= $maxFiles) {
                    break;
                }
                if ($pcAtt && filled($pcAtt->file_path) && Storage::disk('public')->exists($pcAtt->file_path)) {
                    $ext = pathinfo((string) $pcAtt->file_path, PATHINFO_EXTENSION)
                        ?: pathinfo((string) ($pcAtt->original_name ?? ''), PATHINFO_EXTENSION);
                    $destPath = 'receiving-reports/or/pc-reimb-'.$pettyCashId.'-'.uniqid('', true).($ext ? '.'.$ext : '');
                    if (Storage::disk('public')->copy($pcAtt->file_path, $destPath)) {
                        $files[] = [
                            'path' => $destPath,
                            'name' => (string) ($pcAtt->original_name ?: basename($destPath)),
                            'mime' => (string) ($pcAtt->mime_type ?: 'application/octet-stream'),
                            'locked' => true,
                        ];
                    }
                }
            }
        }

        // Collect newly uploaded files from or_attachments[] and legacy single or_attachment
        $incomingUploads = [];
        $multiUploads = $request->file('or_attachments');
        if (is_array($multiUploads)) {
            foreach ($multiUploads as $u) {
                if ($u && $u->isValid()) {
                    $incomingUploads[] = $u;
                }
            }
        }
        $singleUpload = $request->file('or_attachment');
        if ($singleUpload && $singleUpload->isValid()) {
            $incomingUploads[] = $singleUpload;
        }

        foreach ($incomingUploads as $file) {
            if (count($files) >= $maxFiles) {
                break;
            }
            $stored = $file->store('receiving-reports/or', 'public');
            if ($stored) {
                $files[] = [
                    'path' => $stored,
                    'name' => (string) $file->getClientOriginalName(),
                    'mime' => (string) ($file->getClientMimeType() ?: 'application/octet-stream'),
                    'locked' => false,
                ];
            }
        }

        $primary = $files[0] ?? null;

        return [
            'path' => $primary['path'] ?? null,
            'name' => $primary['name'] ?? null,
            'mime' => $primary['mime'] ?? null,
            'files' => $files,
        ];
    }

    private function fundingPathForTarget(?int $rfcId, ?int $atpId = null): ?string
    {
        $path = null;
        if ($rfcId && Schema::hasTable('request_check_table')) {
            $path = DB::table('request_check_table')
                ->where('request_check_id', $rfcId)
                ->value('request_check_funding_type');
        }
        if ((! $path || $path === '') && $atpId && Schema::hasTable('authority_to_purchase_table')) {
            $path = DB::table('authority_to_purchase_table')
                ->where('authority_purchase_id', $atpId)
                ->value('authority_purchase_payment_path');
        }
        if ((! $path || $path === '') && $rfcId && Schema::hasTable('authority_to_purchase_table')) {
            $atpFromRfc = (int) (DB::table('request_check_table')
                ->where('request_check_id', $rfcId)
                ->value('request_check_authority_purchase_id') ?? 0);
            if ($atpFromRfc > 0) {
                $path = DB::table('authority_to_purchase_table')
                    ->where('authority_purchase_id', $atpFromRfc)
                    ->value('authority_purchase_payment_path');
            }
        }

        return ProcurementPaymentPath::normalize(is_string($path) ? $path : null);
    }

    private function requiresOfficialReceipt(?int $rfcId, ?int $atpId = null, ?int $pettyCashId = null): bool
    {
        if ($pettyCashId) {
            return true;
        }

        return ProcurementPaymentPath::requiresLiquidation($this->fundingPathForTarget($rfcId, $atpId));
    }

    private function assertOfficialReceiptForCashAdvance(
        bool $isDraft,
        ?int $rfcId,
        ?int $atpId,
        array $validated,
        array $orFile,
        ?object $existingRr = null,
        ?int $pettyCashId = null,
        ?array $orMoney = null
    ): void {
        if ($isDraft) {
            return;
        }

        $messages = [];
        $isCashAdvance = $this->requiresOfficialReceipt($rfcId, $atpId, $pettyCashId);

        if ($isCashAdvance) {
            $orNoRaw = trim((string) ($validated['receiving_report_or_number'] ?? ''));
            if (Schema::hasColumn('receiving_reports_table', 'receiving_report_or_number')
                && $orNoRaw === ''
            ) {
                $messages['receiving_report_or_number'] = 'Official Receipt (OR) number is required for Cash Advance Receiving Reports.';
            } elseif (Schema::hasColumn('receiving_reports_table', 'receiving_report_or_number') && $orNoRaw !== '') {
                $supplierRaw = (string) ($validated['receiving_report_received_from'] ?? '');
                $dupLabel = $this->duplicateOrRrLabel(
                    $orNoRaw,
                    $supplierRaw,
                    ($existingRr && ! empty($existingRr->receiving_report_id)) ? (int) $existingRr->receiving_report_id : null
                );
                if ($dupLabel !== null) {
                    $messages['receiving_report_or_number'] = 'Official Receipt No. "'.$orNoRaw.'" for '.trim($supplierRaw).' is already recorded in '.$dupLabel.'. Each Official Receipt can only be claimed once.';
                }
            }
            if (Schema::hasColumn('receiving_reports_table', 'receiving_report_or_amount')) {
                $savedOrAmount = $orMoney !== null
                    ? $orMoney['orAmount']
                    : ((isset($validated['receiving_report_or_amount']) && $validated['receiving_report_or_amount'] !== '')
                        ? round((float) $validated['receiving_report_or_amount'], 2)
                        : null);
                if ($savedOrAmount === null) {
                    $messages['receiving_report_or_amount'] = 'OR amount from the Official Receipt is required for Cash Advance Receiving Reports.';
                } elseif ($fundsError = $this->orAmountFundsError($savedOrAmount, $orMoney['checkAmount'] ?? null, true)) {
                    $messages['receiving_report_or_amount'] = $fundsError;
                }
            }
        }

        $hasAttachment = ! empty($orFile['path']);
        if (Schema::hasColumn('receiving_reports_table', 'receiving_report_or_attachment_path') && ! $hasAttachment) {
            $messages['or_attachment'] = 'Upload a photo or PDF of the Official Receipt before submitting.';
        }

        if ($messages !== []) {
            throw ValidationException::withMessages($messages);
        }
    }

    private static function normalizeOrRef(string $v): string
    {
        return preg_replace('/[\s\-_\/]+/', '', mb_strtoupper(trim($v))) ?? '';
    }

    private static function normalizeOrSupplier(string $v): string
    {
        return preg_replace('/\s+/', ' ', mb_strtolower(trim($v))) ?? '';
    }

    /**
     * Form number of another live RR that already claims this OR number from the same supplier.
     */
    private function duplicateOrRrLabel(string $orNo, string $supplier, ?int $excludeRrId = null): ?string
    {
        $targetOr = self::normalizeOrRef($orNo);
        $targetSup = self::normalizeOrSupplier($supplier);
        if ($targetOr === '' || $targetSup === '' || ! Schema::hasColumn('receiving_reports_table', 'receiving_report_or_number')) {
            return null;
        }

        $dupCandidates = DB::table('receiving_reports_table')
            ->where(function ($q) {
                $q->whereNull('receiving_report_is_archived')->orWhere('receiving_report_is_archived', 0);
            })
            ->whereNotIn('receiving_report_status', ['Rejected', 'Voided', 'Cancelled', 'Returned'])
            ->when($excludeRrId, fn ($q) => $q->where('receiving_report_id', '!=', $excludeRrId))
            ->whereNotNull('receiving_report_or_number')
            ->where('receiving_report_or_number', '!=', '')
            ->get(['receiving_report_id', 'receiving_report_form_number', 'receiving_report_received_from', 'receiving_report_or_number']);

        foreach ($dupCandidates as $cand) {
            if (self::normalizeOrRef((string) $cand->receiving_report_or_number) === $targetOr
                && self::normalizeOrSupplier((string) ($cand->receiving_report_received_from ?? '')) === $targetSup
            ) {
                return (string) ($cand->receiving_report_form_number ?: ('RR #'.$cand->receiving_report_id));
            }
        }

        return null;
    }

    /**
     * Released funds for the RR target: the RFC check amount, or the Petty Cash released (else total) amount.
     */
    private function fundsAmountFor(?int $rfcId, ?int $pettyCashId = null): ?float
    {
        if ($rfcId && Schema::hasTable('request_check_table')) {
            $fromRfc = DB::table('request_check_table')
                ->where('request_check_id', $rfcId)
                ->value('request_check_amount_figures');

            return $fromRfc !== null ? round((float) $fromRfc, 2) : null;
        }
        if ($pettyCashId && Schema::hasTable('petty_cash_requests_table')) {
            $pcRow = DB::table('petty_cash_requests_table')
                ->where('petty_cash_id', $pettyCashId)
                ->first(['petty_cash_released_amount', 'petty_cash_total_amount']);
            $rawAmt = $pcRow ? ($pcRow->petty_cash_released_amount ?? $pcRow->petty_cash_total_amount) : null;

            return $rawAmt !== null ? round((float) $rawAmt, 2) : null;
        }

        return null;
    }

    /**
     * Petty Cash Reimbursement: the OR was already verified on the PCV, so its number and amount win over the form.
     */
    private function lockReimbursementOr(array $validated, ?int $pettyCashId): array
    {
        if (! $pettyCashId || ! Schema::hasTable('petty_cash_requests_table')) {
            return $validated;
        }
        $pc = DB::table('petty_cash_requests_table')->where('petty_cash_id', $pettyCashId)->first();
        if (! $pc || ($pc->petty_cash_type ?? '') !== 'reimbursement') {
            return $validated;
        }

        $pcOrNo = trim((string) ($pc->petty_cash_or_number ?? ''));
        if ($pcOrNo !== '') {
            $validated['receiving_report_or_number'] = $pcOrNo;
        }
        $funds = $this->fundsAmountFor(null, $pettyCashId);
        if ($funds !== null) {
            $validated['receiving_report_or_amount'] = $funds;
        }

        return $validated;
    }

    /**
     * Cash Advance / Petty Cash: OR amount must be above zero and within the released funds.
     */
    private function orAmountFundsError(?float $orAmount, ?float $checkAmount, bool $requireAmount): ?string
    {
        if ($orAmount === null || $orAmount <= 0) {
            return $requireAmount ? 'OR amount must be more than ₱0.00 for Cash Advance Receiving Reports.' : null;
        }
        if ($checkAmount !== null && $orAmount > $checkAmount + 0.009) {
            return 'OR amount (₱'.number_format($orAmount, 2).') cannot exceed the released funds of ₱'.number_format($checkAmount, 2).'.';
        }

        return null;
    }

    /**
     * Saved Cash Advance RR money: OR within released funds, and stored item totals within min(OR, funds).
     */
    private function storedRrMoneyError(object $rr, ?int $rfcId, ?int $pettyCashId): ?string
    {
        $orAmount = isset($rr->receiving_report_or_amount) && $rr->receiving_report_or_amount !== null && $rr->receiving_report_or_amount !== ''
            ? round((float) $rr->receiving_report_or_amount, 2)
            : null;
        $checkAmount = $this->fundsAmountFor($rfcId, $pettyCashId);
        if ($fundsError = $this->orAmountFundsError($orAmount, $checkAmount, true)) {
            return $fundsError;
        }

        if (! Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_unit_price')) {
            return null;
        }
        $itemsTotal = round((float) DB::table('receiving_report_items_table')
            ->where('receiving_report_id', (int) $rr->receiving_report_id)
            ->selectRaw('COALESCE(SUM(COALESCE(receiving_report_item_quantity, 0) * COALESCE(receiving_report_item_unit_price, 0)), 0) AS t')
            ->value('t'), 2);
        $cap = $checkAmount !== null ? min((float) $orAmount, $checkAmount) : (float) $orAmount;
        if ($itemsTotal > $cap + 0.009) {
            return 'Items total (₱'.number_format($itemsTotal, 2).') exceeds the Official Receipt / released funds limit of ₱'.number_format($cap, 2).'.';
        }

        return null;
    }

    private function resolveOrMoneyFields(array $validated, ?int $rfcId, ?int $pettyCashId = null, ?int $atpId = null, bool $isDraft = false): array
    {
        $orAmount = isset($validated['receiving_report_or_amount']) && $validated['receiving_report_or_amount'] !== ''
            ? round((float) $validated['receiving_report_or_amount'], 2)
            : null;

        $checkAmount = $this->fundsAmountFor($rfcId, $pettyCashId);

        if (! $isDraft
            && $this->requiresOfficialReceipt($rfcId, $atpId, $pettyCashId)
            && ($fundsError = $this->orAmountFundsError($orAmount, $checkAmount, false))
        ) {
            throw ValidationException::withMessages(['receiving_report_or_amount' => $fundsError]);
        }

        $itemsTotal = 0.0;
        foreach ((array) ($validated['items'] ?? []) as $it) {
            if (! is_array($it)) {
                continue;
            }
            $q = max(0, (float) ($it['quantity'] ?? 0));
            $p = max(0, (float) str_replace(',', '', (string) ($it['unit_price'] ?? 0)));
            if ($q > 0 && $p > 0) {
                $itemsTotal += ($q * $p);
            }
        }
        $itemsTotal = round($itemsTotal, 2);

        if (! $isDraft && $itemsTotal > 0 && ($pettyCashId || $checkAmount !== null)) {
            $masterCap = ($orAmount !== null && $orAmount > 0)
                ? ($checkAmount !== null ? min($orAmount, $checkAmount) : $orAmount)
                : $checkAmount;
            $capLabel = ($orAmount !== null && $orAmount > 0) ? 'OR Amount' : 'released funds';
            if ($masterCap !== null && $itemsTotal > $masterCap + 0.009) {
                throw ValidationException::withMessages([
                    'receiving_report_or_amount' => 'Items total (₱'.number_format($itemsTotal, 2).') exceeds the '.$capLabel.' of ₱'.number_format($masterCap, 2).'. Please adjust the unit cost(s).',
                ]);
            }
        }

        $changeAmount = null;
        if ($checkAmount !== null && $orAmount !== null) {
            $changeAmount = round(max(0, $checkAmount - $orAmount), 2);
        } elseif (isset($validated['receiving_report_change_amount']) && $validated['receiving_report_change_amount'] !== '') {
            $changeAmount = round((float) $validated['receiving_report_change_amount'], 2);
        }

        return compact('orAmount', 'checkAmount', 'changeAmount');
    }

    /**
     * Push OR amount onto the linked Disbursement Voucher as the final settled amount.
     */
    private function syncOrAmountToDv(int $rrId, ?int $rfcId, ?float $orAmount, ?float $changeAmount): void
    {
        if (! $rfcId || $orAmount === null || ! Schema::hasTable('disbursement_vouchers_table')) {
            return;
        }

        if (! Schema::hasColumn('disbursement_vouchers_table', 'dv_or_amount')) {
            return;
        }

        $payload = [
            'dv_or_amount' => $orAmount,
        ];
        if (Schema::hasColumn('disbursement_vouchers_table', 'dv_change_amount')) {
            $payload['dv_change_amount'] = $changeAmount;
        }
        if (Schema::hasColumn('disbursement_vouchers_table', 'dv_or_synced_from_rr_id')) {
            $payload['dv_or_synced_from_rr_id'] = $rrId;
        }
        if (Schema::hasColumn('disbursement_vouchers_table', 'updated_at')) {
            $payload['updated_at'] = now();
        }

        DB::table('disbursement_vouchers_table')
            ->where('dv_request_check_id', $rfcId)
            ->where(function ($q) {
                $q->whereNull('dv_is_archived')->orWhere('dv_is_archived', 0);
            })
            ->update($payload);
    }

    private function rrFormNumberRules(bool $required, $ignoreRrId = null): array
    {
        $unique = Rule::unique('receiving_reports_table', 'receiving_report_form_number');
        if ($ignoreRrId) {
            $unique->ignore($ignoreRrId, 'receiving_report_id');
        }

        return [
            $required ? 'required' : 'nullable',
            'regex:'.RrFormNumber::FORM_NUMBER_REGEX,
            $unique,
        ];
    }

    /**
     * Save item photos uploaded for a supplier that was not the form on screen.
     * Each funding key keeps its own bulk and per-unit files.
     */
    private function storeBatchItemPhotos(Request $request, int $rrId, string $fundingKey): void
    {
        $all = $request->file('batch_item_photos');
        $packs = is_array($all) ? ($all[$fundingKey] ?? []) : [];
        if (! is_array($packs) || $packs === []) {
            return;
        }

        $table = 'receiving_report_items_table';
        $hasPhoto = Schema::hasColumn($table, 'receiving_report_item_photo_path');
        $hasPhotoName = Schema::hasColumn($table, 'receiving_report_item_photo_name');
        $hasUnits = Schema::hasColumn($table, 'receiving_report_item_unit_photos');
        if (! $hasPhoto && ! $hasUnits) {
            return;
        }

        $rows = DB::table($table)
            ->where('receiving_report_id', $rrId)
            ->orderBy('receiving_report_item_id')
            ->get()
            ->values();

        foreach ($rows as $index => $row) {
            $pack = $packs[$index] ?? $packs[(string) $index] ?? null;
            if (! is_array($pack)) {
                continue;
            }

            $update = [];
            $photo = $pack['photo'] ?? null;
            if ($hasPhoto && $photo instanceof \Illuminate\Http\UploadedFile && $photo->isValid()) {
                $stored = $photo->store('receiving-reports/items', 'public');
                if ($stored) {
                    $update['receiving_report_item_photo_path'] = $stored;
                    if ($hasPhotoName) {
                        $update['receiving_report_item_photo_name'] = $photo->getClientOriginalName();
                    }
                }
            }

            if ($hasUnits) {
                $unitFiles = $pack['unit_photos'] ?? [];
                if (! is_array($unitFiles)) {
                    $unitFiles = [];
                }
                $limit = min(50, max(0, (int) ($row->receiving_report_item_quantity ?? 0)));
                $encoded = [];
                for ($u = 0; $u < $limit; $u++) {
                    $unitFile = $unitFiles[$u] ?? $unitFiles[(string) $u] ?? null;
                    if (! $unitFile instanceof \Illuminate\Http\UploadedFile || ! $unitFile->isValid()) {
                        continue;
                    }
                    $stored = $unitFile->store('receiving-reports/items/units', 'public');
                    if (! $stored) {
                        continue;
                    }
                    $encoded[] = [
                        'index' => $u,
                        'path' => $stored,
                        'name' => $unitFile->getClientOriginalName(),
                    ];
                }
                if ($encoded !== []) {
                    $update['receiving_report_item_unit_photos'] = json_encode($encoded);
                }
            }

            if ($update !== []) {
                DB::table($table)->where('receiving_report_item_id', $row->receiving_report_item_id)->update($update);
            }
        }
    }

    /**
     * Rows already verified at second count are kept untouched; the rest are re-inserted in form order
     * and their back order links move to the new row ids. Item photos are carried over unless replaced or cleared.
     */
    private function replaceItems($rrId, array $items, ?Request $request = null): void
    {
        $table = 'receiving_report_items_table';
        $hasVerified = Schema::hasColumn($table, 'receiving_report_item_verified');
        $hasPhotoPath = Schema::hasColumn($table, 'receiving_report_item_photo_path');
        $hasUnitPhotos = Schema::hasColumn($table, 'receiving_report_item_unit_photos');
        $existing = DB::table($table)->where('receiving_report_id', $rrId)->orderBy('receiving_report_item_id')->get();
        [$verifiedRows, $oldRows] = $existing->partition(fn ($row) => $hasVerified && !empty($row->receiving_report_item_verified));
        $verifiedIds = $verifiedRows->pluck('receiving_report_item_id')->map(fn ($itemId) => (int) $itemId)->all();
        $oldIds = $oldRows->pluck('receiving_report_item_id')->map(fn ($itemId) => (int) $itemId)->values()->all();

        $oldPhotos = [];
        $oldUnitPhotos = [];
        foreach ($oldRows as $old) {
            $oldId = (int) $old->receiving_report_item_id;
            if ($hasPhotoPath && ! empty($old->receiving_report_item_photo_path)) {
                $oldPhotos[$oldId] = [
                    'path' => $old->receiving_report_item_photo_path,
                    'name' => $old->receiving_report_item_photo_name ?? null,
                ];
            }
            if ($hasUnitPhotos) {
                $decoded = $this->decodeUnitPhotos($old->receiving_report_item_unit_photos ?? null);
                if ($decoded !== []) {
                    $oldUnitPhotos[$oldId] = $decoded;
                }
            }
        }

        DB::table($table)->where('receiving_report_id', $rrId)
            ->when($verifiedIds !== [], fn ($q) => $q->whereNotIn('receiving_report_item_id', $verifiedIds))
            ->delete();

        $allowedBackOrders = BackOrders::supported()
            ? DB::table(BackOrders::TABLE)
                ->where('back_order_root_receiving_report_id', $rrId)
                ->whereIn('back_order_status', array_merge(BackOrders::REPLACEABLE, [BackOrders::STATUS_RECEIVING]))
                ->get()
                ->keyBy(fn ($bo) => (int) $bo->back_order_id)
            : collect();
        $usedBackOrderIds = [];
        $rrIsPettyCash = PettyCashWorkflowSync::rrSupportsPettyCash()
            && DB::table('receiving_reports_table')->where('receiving_report_id', $rrId)->whereNotNull('receiving_report_petty_cash_id')->exists();
        $hasBackOrderColumn = Schema::hasColumn($table, 'receiving_report_item_back_order_id');
        $hasDamagedColumn = Schema::hasColumn($table, 'receiving_report_item_damaged_qty');
        $hasSerialColumn = Schema::hasColumn($table, 'receiving_report_item_serial_number');
        $hasBrandColumn = Schema::hasColumn($table, 'receiving_report_item_brand');

        $newIds = [];
        $keptPhotoPaths = [];
        foreach (array_slice($items, 0, 50, true) as $key => $row) {
            if (in_array((int) ($row['item_id'] ?? 0), $verifiedIds, true)) {
                continue;
            }
            $qty = $row['quantity'] ?? null;
            $unit = $row['unit'] ?? null;
            $brandVal = filled($row['brand'] ?? null) ? mb_substr(trim((string) $row['brand']), 0, 150) : null;
            $article = isset($row['article']) && $row['article'] !== null
                ? \App\Support\EquipmentBrands::stripTrailingBrand((string) $row['article'], $brandVal)
                : null;
            if ($qty === null && blank($unit) && blank($article)) {
                continue;
            }

            $itemRow = [
                'receiving_report_id' => $rrId,
                'receiving_report_item_quantity' => ($qty !== null && $qty !== '') ? (int) $qty : null,
                'receiving_report_item_unit' => $unit,
                'receiving_report_item_article' => $article,
            ];
            if (Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_units_per_pack')) {
                $itemRow['receiving_report_item_units_per_pack'] = \App\Support\UomPack::extractPackSize(
                    is_string($unit) ? $unit : null,
                    isset($row['units_per_pack']) && $row['units_per_pack'] !== '' ? (float) $row['units_per_pack'] : null
                );
            }
            if ($hasSerialColumn) {
                $itemRow['receiving_report_item_serial_number'] = filled($row['serial_number'] ?? null)
                    ? mb_substr(trim((string) $row['serial_number']), 0, 1000)
                    : null;
            }
            if ($hasBrandColumn) {
                $itemRow['receiving_report_item_brand'] = filled($row['brand'] ?? null)
                    ? mb_substr(trim((string) $row['brand']), 0, 150)
                    : null;
            }

            if (
                Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_equipment_id')
                && ! empty($row['equipment_id'])
            ) {
                $equipmentId = (int) $row['equipment_id'];
                $itemRow['receiving_report_item_equipment_id'] = $equipmentId > 0
                    && DB::table('equipment_table')->where('equipment_id', $equipmentId)->exists()
                    ? $equipmentId
                    : null;
            }
            if (Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_unit_price')) {
                $itemRow['receiving_report_item_unit_price'] = isset($row['unit_price']) && $row['unit_price'] !== ''
                    ? (float) $row['unit_price']
                    : null;
            }
            if (Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_supplier_id')) {
                $itemRow['receiving_report_item_supplier_id'] = $row['supplier_id'] ?? null;
            }
            if (Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_supplier_name')) {
                $itemRow['receiving_report_item_supplier_name'] = $row['supplier_name'] ?? null;
            }
            if (Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_ordered_qty')) {
                $ordered = $row['ordered_qty'] ?? null;
                $itemRow['receiving_report_item_ordered_qty'] = ($ordered !== null && $ordered !== '')
                    ? (int) $ordered
                    : null;
            }
            if (Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_condition')) {
                $condition = strtolower(trim((string) ($row['condition'] ?? 'ok')));
                if (! in_array($condition, ['ok', 'short', 'bad_order'], true)) {
                    $condition = 'ok';
                }
                $orderedQty = (int) ($itemRow['receiving_report_item_ordered_qty'] ?? 0);
                $receivedQty = (int) ($qty ?: 0);
                if ($condition === 'ok' && $orderedQty > 0 && $receivedQty < $orderedQty) {
                    $condition = 'short';
                }
                $itemRow['receiving_report_item_condition'] = $condition;
            }
            if (Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_condition_remarks')) {
                $itemRow['receiving_report_item_condition_remarks'] = filled($row['condition_remarks'] ?? null)
                    ? trim((string) $row['condition_remarks'])
                    : null;
            }
            if ($hasBackOrderColumn) {
                $backOrderId = (int) ($row['back_order_id'] ?? 0);
                $linkedBo = ($backOrderId > 0 && ! isset($usedBackOrderIds[$backOrderId])) ? $allowedBackOrders->get($backOrderId) : null;
                $itemRow['receiving_report_item_back_order_id'] = $linkedBo ? $backOrderId : null;
                if ($linkedBo) {
                    $usedBackOrderIds[$backOrderId] = true;
                    if (! $rrIsPettyCash && ! ProcurementPaymentPath::allowsMultiSupplier($linkedBo->back_order_payment_path ?? null)) {
                        if (array_key_exists('receiving_report_item_unit_price', $itemRow) && $linkedBo->back_order_unit_price !== null) {
                            $itemRow['receiving_report_item_unit_price'] = (float) $linkedBo->back_order_unit_price;
                        }
                        if (array_key_exists('receiving_report_item_supplier_id', $itemRow)) {
                            $itemRow['receiving_report_item_supplier_id'] = $linkedBo->back_order_supplier_id ?: null;
                        }
                        if (array_key_exists('receiving_report_item_supplier_name', $itemRow)) {
                            $itemRow['receiving_report_item_supplier_name'] = $linkedBo->back_order_supplier_name ?? null;
                        }
                    }
                }
            }
            if ($hasDamagedColumn) {
                $damaged = min((int) ($qty ?: 0), max(0, (int) ($row['damaged_qty'] ?? 0)));
                $itemRow['receiving_report_item_damaged_qty'] = $damaged;
                $damageRemarks = $row['damage_remarks'] ?? $row['condition_remarks'] ?? null;
                $itemRow['receiving_report_item_damage_remarks'] = $damaged > 0 && filled($damageRemarks)
                    ? mb_substr(trim((string) $damageRemarks), 0, 500)
                    : null;
            }

            $postedId = (int) ($row['item_id'] ?? 0);
            if ($hasPhotoPath) {
                $clearPhoto = filter_var($row['clear_photo'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $file = $request?->file('items.'.$key.'.photo');
                if ($file && $file->isValid()) {
                    $stored = $file->store('receiving-reports/items', 'public');
                    if ($stored) {
                        $itemRow['receiving_report_item_photo_path'] = $stored;
                        $itemRow['receiving_report_item_photo_name'] = $file->getClientOriginalName();
                        $keptPhotoPaths[] = $stored;
                    }
                } elseif (! $clearPhoto && isset($oldPhotos[$postedId])) {
                    $itemRow['receiving_report_item_photo_path'] = $oldPhotos[$postedId]['path'];
                    $itemRow['receiving_report_item_photo_name'] = $oldPhotos[$postedId]['name'];
                    $keptPhotoPaths[] = $oldPhotos[$postedId]['path'];
                } else {
                    $itemRow['receiving_report_item_photo_path'] = null;
                    $itemRow['receiving_report_item_photo_name'] = null;
                }
            }

            if ($hasUnitPhotos) {
                $unitLimit = min(50, max(0, (int) ($qty ?: 0)));
                $carried = $oldUnitPhotos[$postedId] ?? [];
                $clearUnitIndexes = collect($row['clear_unit_photos'] ?? [])
                    ->map(fn ($idx) => (int) $idx)
                    ->filter(fn ($idx) => $idx >= 0 && $idx < 50)
                    ->unique()
                    ->all();
                $unitFiles = $request?->file('items.'.$key.'.unit_photos') ?? [];
                if (! is_array($unitFiles)) {
                    $unitFiles = [];
                }

                $unitPhotos = [];
                for ($u = 0; $u < $unitLimit; $u++) {
                    $clearUnit = in_array($u, $clearUnitIndexes, true);
                    $unitFile = $unitFiles[$u] ?? null;
                    if ($unitFile && $unitFile->isValid()) {
                        $stored = $unitFile->store('receiving-reports/items/units', 'public');
                        if ($stored) {
                            $unitPhotos[$u] = [
                                'path' => $stored,
                                'name' => $unitFile->getClientOriginalName(),
                            ];
                            $keptPhotoPaths[] = $stored;
                        }
                    } elseif (! $clearUnit && isset($carried[$u]['path'])) {
                        $unitPhotos[$u] = [
                            'path' => $carried[$u]['path'],
                            'name' => $carried[$u]['name'] ?? null,
                        ];
                        $keptPhotoPaths[] = $carried[$u]['path'];
                    }
                }

                if ($unitPhotos === []) {
                    $itemRow['receiving_report_item_unit_photos'] = null;
                } else {
                    $encoded = [];
                    foreach ($unitPhotos as $idx => $entry) {
                        $encoded[] = [
                            'index' => (int) $idx,
                            'path' => $entry['path'],
                            'name' => $entry['name'] ?? null,
                        ];
                    }
                    $itemRow['receiving_report_item_unit_photos'] = json_encode($encoded);
                }
            }

            $newId = (int) DB::table($table)->insertGetId($itemRow, 'receiving_report_item_id');
            if (in_array($postedId, $oldIds, true)) {
                $newIds[$postedId] = $newId;
            }
        }

        $orphanPaths = [];
        foreach ($oldPhotos as $info) {
            $path = $info['path'] ?? null;
            if ($path && ! in_array($path, $keptPhotoPaths, true)) {
                $orphanPaths[] = $path;
            }
        }
        foreach ($oldUnitPhotos as $units) {
            foreach ($units as $info) {
                $path = $info['path'] ?? null;
                if ($path && ! in_array($path, $keptPhotoPaths, true)) {
                    $orphanPaths[] = $path;
                }
            }
        }
        foreach (array_unique($orphanPaths) as $path) {
            try {
                Storage::disk('public')->delete($path);
            } catch (\Throwable $e) {
                // ignore missing old file
            }
        }

        $this->relinkBackOrders($rrId, $oldIds, $newIds);
    }

    /**
     * @return array<int, array{path: string, name: ?string}>
     */
    private function decodeUnitPhotos(mixed $raw): array
    {
        if (blank($raw)) {
            return [];
        }
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
        } elseif (is_array($raw)) {
            $decoded = $raw;
        } else {
            return [];
        }
        if (! is_array($decoded)) {
            return [];
        }

        $out = [];
        foreach ($decoded as $entry) {
            if (! is_array($entry) || empty($entry['path'])) {
                continue;
            }
            $index = isset($entry['index']) ? (int) $entry['index'] : count($out);
            if ($index < 0 || $index >= 50) {
                continue;
            }
            $out[$index] = [
                'path' => (string) $entry['path'],
                'name' => isset($entry['name']) ? (string) $entry['name'] : null,
            ];
        }

        return $out;
    }

    /**
     * Point back orders at the re-inserted rows; back orders of removed rows are dropped
     * (or, for a removed replacement row, reopened).
     *
     * @param  array<int, int>  $oldIds
     * @param  array<int, int>  $newIds  old row id => new row id
     */
    private function relinkBackOrders($rrId, array $oldIds, array $newIds): void
    {
        if ($oldIds === [] || !BackOrders::supported()) {
            return;
        }

        $table = BackOrders::TABLE;
        foreach ($newIds as $oldId => $newId) {
            DB::table($table)->where('back_order_receiving_report_item_id', $oldId)->update(['back_order_receiving_report_item_id' => $newId]);
            DB::table($table)->where('back_order_replacement_item_id', $oldId)->update(['back_order_replacement_item_id' => $newId]);
        }

        $removedIds = array_values(array_diff($oldIds, array_keys($newIds)));
        if ($removedIds === []) {
            return;
        }

        foreach (DB::table($table)->whereIn('back_order_replacement_item_id', $removedIds)->get() as $bo) {
            BackOrders::clearReplacement($bo);
        }
        BackOrders::deleteBackOrders(DB::table($table)->whereIn('back_order_receiving_report_item_id', $removedIds)->get());
    }

    /**
     * Row checks applied on submit: ordered and received are both required, received cannot exceed
     * ordered, article and unit are required, and ordered must match the ATP line (or back order).
     */
    private function rrItemRowsError(array $items, ?int $atpId, ?int $rrId = null, array $extraUsedSerials = [], ?int $pettyCashId = null): ?string
    {
        $filled = fn ($value) => $value !== null && trim((string) $value) !== '';
        $normalize = fn ($text) => mb_strtolower(preg_replace('/\s+/', ' ', trim((string) $text)));

        if ($pettyCashId === null && $rrId && Schema::hasColumn('receiving_reports_table', 'receiving_report_petty_cash_id')) {
            $pcVal = DB::table('receiving_reports_table')
                ->where('receiving_report_id', $rrId)
                ->value('receiving_report_petty_cash_id');
            if ($pcVal) {
                $pettyCashId = (int) $pcVal;
            }
        }

        $pcLines = (! $atpId && $pettyCashId && Schema::hasTable('petty_cash_request_items_table'))
            ? DB::table('petty_cash_request_items_table')
                ->where('petty_cash_id', $pettyCashId)
                ->orderBy('petty_cash_item_id')
                ->get(['item_name', 'quantity'])
                ->map(function ($line) use ($normalize) {
                    $rawDesc = trim((string) ($line->item_name ?? ''));
                    return [
                        'description' => $normalize($rawDesc),
                        'quantity' => max(1, (int) ($line->quantity ?? 1)),
                    ];
                })
                ->all()
            : [];

        $atpLines = $atpId
            ? DB::table('authority_to_purchase_items_table')
                ->where('authority_purchase_id', $atpId)
                ->orderBy('atp_item_id')
                ->get(['atp_description', 'atp_quantity'])
                ->map(function ($line) use ($normalize) {
                    $rawDesc = trim((string) ($line->atp_description ?? ''));
                    $baseDesc = preg_replace('/\s*\([^()]{2,60}\)\s*$/u', '', $rawDesc);

                    return [
                        'description' => $normalize($rawDesc),
                        'base_description' => $normalize($baseDesc !== '' ? $baseDesc : $rawDesc),
                        'quantity' => (int) $line->atp_quantity,
                    ];
                })
                ->all()
            : [];
        $backOrders = $rrId && BackOrders::supported()
            ? BackOrders::forRoot($rrId)->keyBy('back_order_id')
            : collect();

        foreach (array_values(array_slice($items, 0, 50)) as $index => $row) {
            $line = 'Item '.($index + 1);
            $ordered = $row['ordered_qty'] ?? null;
            $received = $row['quantity'] ?? null;
            $article = $row['article'] ?? null;
            $unit = $row['unit'] ?? null;
            $hasData = $filled($ordered) || $filled($received) || (int) ($row['damaged_qty'] ?? 0) > 0
                || $filled($article) || $filled($unit);
            if (!$hasData) {
                continue;
            }

            if (!$filled($ordered)) {
                return $line.': enter the ordered quantity.';
            }
            if (!$filled($received)) {
                return $line.': enter the received quantity (0 if nothing arrived).';
            }
            if ((int) $received > (int) $ordered) {
                return $line.': received ('.(int) $received.') cannot be more than ordered ('.(int) $ordered.').';
            }
            if (!$filled($article) || !$filled($unit)) {
                return $line.': article and unit are required.';
            }

            $backOrder = $backOrders->get((int) ($row['back_order_id'] ?? 0));
            if ($backOrder) {
                $expected = (int) $backOrder->back_order_quantity;
                if ((int) $ordered !== $expected) {
                    return $line.': ordered must match the back order quantity ('.$expected.').';
                }
                continue;
            }

            $key = $normalize($article);
            $baseKey = $normalize(\App\Support\EquipmentBrands::stripTrailingBrand((string) $article, $row['brand'] ?? null));
            $matchedAtpLine = false;
            foreach ($atpLines as $atpIndex => $atpLine) {
                $matchesDesc = $atpLine['description'] === $key
                    || $atpLine['base_description'] === $key
                    || $atpLine['base_description'] === $baseKey;
                if (! $matchesDesc) {
                    continue;
                }
                unset($atpLines[$atpIndex]);
                $matchedAtpLine = true;
                if ((int) $ordered !== $atpLine['quantity']) {
                    return $line.': ordered must match the ATP quantity ('.$atpLine['quantity'].').';
                }
                break;
            }
            if ($atpId && !$matchedAtpLine) {
                return $line.': "'.trim((string) $article).'" is not on the approved Authority to Purchase.';
            }

            if (! $atpId && $pettyCashId && $pcLines !== []) {
                $matchedPcLine = false;
                foreach ($pcLines as $pcIndex => $pcLine) {
                    if ($pcLine['description'] !== $key && $pcLine['description'] !== $baseKey) {
                        continue;
                    }
                    unset($pcLines[$pcIndex]);
                    $matchedPcLine = true;
                    if ((int) $ordered > $pcLine['quantity']) {
                        return $line.': ordered ('.(int) $ordered.') cannot exceed approved Petty Cash quantity ('.$pcLine['quantity'].').';
                    }
                    break;
                }
                if (! $matchedPcLine) {
                    return $line.': "'.trim((string) $article).'" is not on the approved Petty Cash request.';
                }
            }
        }

        if ($atpId && $atpLines !== []) {
            return 'All items from the approved Authority to Purchase must be included on the Receiving Report.';
        }

        if ($serialErr = $this->serialUniquenessError($items, $rrId, $extraUsedSerials)) {
            return $serialErr;
        }

        return null;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, string>  map of UPPERCASE => original serial
     */
    private function extractNormalizedSerials(array $items): array
    {
        $map = [];
        foreach (array_slice($items, 0, 50) as $row) {
            $raw = trim((string) ($row['serial_number'] ?? ''));
            if ($raw === '') {
                continue;
            }
            foreach (preg_split('/[\r\n,;]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
                $clean = trim($part);
                if ($clean === '') {
                    continue;
                }
                $map[mb_strtoupper($clean)] = $clean;
            }
        }

        return $map;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, string>  $extraUsedSerials
     */
    private function serialUniquenessError(array $items, ?int $excludeRrId = null, array $extraUsedSerials = []): ?string
    {
        $seen = [];
        foreach (array_values(array_slice($items, 0, 50)) as $row) {
            $raw = trim((string) ($row['serial_number'] ?? ''));
            if ($raw === '') {
                continue;
            }
            foreach (preg_split('/[\r\n,;]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
                $clean = trim($part);
                if ($clean === '') {
                    continue;
                }
                $norm = mb_strtoupper($clean);
                if (isset($seen[$norm])) {
                    return 'Duplicate serial number '.$clean.' — each unit must have a unique serial number.';
                }
                if (isset($extraUsedSerials[$norm])) {
                    return 'Duplicate serial number '.$clean.' — already used on another Receiving Report in this batch.';
                }
                $seen[$norm] = $clean;
            }
        }

        if ($seen === []) {
            return null;
        }

        // Check against other active Receiving Reports
        if (Schema::hasTable('receiving_report_items_table') && Schema::hasTable('receiving_reports_table')) {
            $q = DB::table('receiving_report_items_table as rri')
                ->join('receiving_reports_table as rr', 'rr.receiving_report_id', '=', 'rri.receiving_report_id')
                ->whereNotNull('rri.receiving_report_item_serial_number')
                ->where('rri.receiving_report_item_serial_number', '!=', '')
                ->whereNotIn('rr.receiving_report_status', ['Rejected', 'Cancelled', 'Returned']);
            if (Schema::hasColumn('receiving_reports_table', 'receiving_report_is_archived')) {
                $q->where(function ($inner) {
                    $inner->whereNull('rr.receiving_report_is_archived')->orWhere('rr.receiving_report_is_archived', 0);
                });
            }
            if ($excludeRrId) {
                $q->where('rr.receiving_report_id', '!=', $excludeRrId);
            }
            foreach ($q->get(['rri.receiving_report_item_serial_number', 'rr.receiving_report_form_number', 'rr.receiving_report_id']) as $existing) {
                foreach (preg_split('/[\r\n,;]+/', (string) $existing->receiving_report_item_serial_number, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
                    $norm = mb_strtoupper(trim($part));
                    if ($norm !== '' && isset($seen[$norm])) {
                        $rrLabel = trim((string) ($existing->receiving_report_form_number ?? '')) ?: ('RR #'.$existing->receiving_report_id);

                        return 'Serial number '.$seen[$norm].' is already recorded on '.$rrLabel.'.';
                    }
                }
            }
        }

        // Check against existing equipment inventory
        if (Schema::hasTable('equipment_table') && Schema::hasColumn('equipment_table', 'equipment_serial_number')) {
            $upperKeys = array_keys($seen);
            $match = DB::table('equipment_table')
                ->whereNotNull('equipment_serial_number')
                ->where('equipment_serial_number', '!=', '')
                ->whereIn(DB::raw('UPPER(TRIM(equipment_serial_number))'), $upperKeys)
                ->value('equipment_serial_number');
            if ($match !== null && trim((string) $match) !== '') {
                return 'Serial number '.trim((string) $match).' already exists in Equipment inventory.';
            }
        }

        return null;
    }

    /**
     * Build UPPERCASE serial => ['label' => ..., 'rr_id' => int|null] map
     * for live client-side duplicate detection against saved RRs and Equipment inventory.
     *
     * @return array<string, array{label: string, rr_id: int|null}>
     */
    private function existingSerialsLookup(): array
    {
        $map = [];

        if (Schema::hasTable('receiving_report_items_table') && Schema::hasTable('receiving_reports_table')) {
            $q = DB::table('receiving_report_items_table as rri')
                ->join('receiving_reports_table as rr', 'rr.receiving_report_id', '=', 'rri.receiving_report_id')
                ->whereNotNull('rri.receiving_report_item_serial_number')
                ->where('rri.receiving_report_item_serial_number', '!=', '')
                ->whereNotIn('rr.receiving_report_status', ['Rejected', 'Cancelled', 'Returned']);
            if (Schema::hasColumn('receiving_reports_table', 'receiving_report_is_archived')) {
                $q->where(function ($inner) {
                    $inner->whereNull('rr.receiving_report_is_archived')->orWhere('rr.receiving_report_is_archived', 0);
                });
            }
            foreach ($q->get(['rri.receiving_report_item_serial_number', 'rr.receiving_report_form_number', 'rr.receiving_report_id']) as $row) {
                $rrId = (int) $row->receiving_report_id;
                $label = trim((string) ($row->receiving_report_form_number ?? '')) ?: ('RR #'.$rrId);
                foreach (preg_split('/[\r\n,;]+/', (string) $row->receiving_report_item_serial_number, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
                    $norm = mb_strtoupper(trim($part));
                    if ($norm !== '' && ! isset($map[$norm])) {
                        $map[$norm] = ['label' => $label, 'rr_id' => $rrId];
                    }
                }
            }
        }

        if (Schema::hasTable('equipment_table') && Schema::hasColumn('equipment_table', 'equipment_serial_number')) {
            $eqSerials = DB::table('equipment_table')
                ->whereNotNull('equipment_serial_number')
                ->where('equipment_serial_number', '!=', '')
                ->pluck('equipment_serial_number');
            foreach ($eqSerials as $sn) {
                $norm = mb_strtoupper(trim((string) $sn));
                if ($norm !== '' && ! isset($map[$norm])) {
                    $map[$norm] = ['label' => 'Equipment inventory', 'rr_id' => null];
                }
            }
        }

        return $map;
    }

    /**
     * Stored rows in the same shape as the submitted form, skipping rows already verified at second count.
     */
    private function storedRrItemRows(int $rrId): array
    {
        $table = 'receiving_report_items_table';
        $hasVerified = Schema::hasColumn($table, 'receiving_report_item_verified');

        return DB::table($table)
            ->where('receiving_report_id', $rrId)
            ->orderBy('receiving_report_item_id')
            ->get()
            ->map(fn ($item) => ($hasVerified && !empty($item->receiving_report_item_verified)) ? [] : [
                'ordered_qty' => $item->receiving_report_item_ordered_qty ?? null,
                'quantity' => $item->receiving_report_item_quantity ?? null,
                'damaged_qty' => $item->receiving_report_item_damaged_qty ?? 0,
                'serial_number' => $item->receiving_report_item_serial_number ?? null,
                'brand' => $item->receiving_report_item_brand ?? null,
                'article' => $item->receiving_report_item_article ?? null,
                'unit' => $item->receiving_report_item_unit ?? null,
                'back_order_id' => $item->receiving_report_item_back_order_id ?? null,
            ])
            ->all();
    }

    private function validateRrItemsForFunding($rfcId, $atpId, array $items, ?int $rrId = null): ?string
    {
        if (!$rfcId) {
            return null;
        }

        $rfc = DB::table('request_check_table')->where('request_check_id', $rfcId)->first();
        if (!$rfc) {
            return 'Selected funding request was not found.';
        }

        $atpId = (int) ($atpId ?: $rfc->request_check_authority_purchase_id);
        $atp = DB::table('authority_to_purchase_table')->where('authority_purchase_id', $atpId)->first();
        $rfc->authority_purchase_payment_path = $atp->authority_purchase_payment_path ?? null;
        $rfc->authority_purchase_supplier_id = $atp->authority_purchase_supplier_id ?? null;

        $path = ProcurementPaymentPath::normalize(
            $rfc->authority_purchase_payment_path
                ?? ($rfc->request_check_funding_type ?? null)
        ) ?? ProcurementPaymentPath::DIRECT_PAYMENT;

        $atpItems = DB::table('authority_to_purchase_items_table')
            ->where('authority_purchase_id', $atpId)
            ->orderBy('atp_item_id')
            ->get();

        if (ProcurementPaymentPath::endsAtReceivingReport($path)) {
            $atpByIndex = $atpItems->values();
            $origIdx = 0;
            foreach ($items as $idx => $row) {
                if (!empty($row['supplier_id']) && (int) $row['supplier_id'] !== (int) $rfc->authority_purchase_supplier_id) {
                    return ProcurementPaymentPath::label($path).' requires all items from the ATP supplier only.';
                }
                if (!empty($row['back_order_id'])) {
                    continue;
                }
                $expectedAtp = $atpByIndex[$origIdx++] ?? null;
                if ($expectedAtp && isset($row['unit_price']) && $row['unit_price'] !== '') {
                    $atpPrice = (float) ($expectedAtp->atp_unit_price ?? 0);
                    $rrPrice = (float) $row['unit_price'];
                    if ($atpPrice > 0 && abs($rrPrice - $atpPrice) > 0.01) {
                        return 'Item '.($idx + 1).' unit cost must match the approved ATP price of ₱'.number_format($atpPrice, 2).'.';
                    }
                }
            }
        }

        $backOrders = $rrId && BackOrders::supported()
            ? BackOrders::forRoot((int) $rrId)->keyBy('back_order_id')
            : collect();
        $rows = array_values(array_slice($items, 0, 50));
        $seenBackOrderIds = [];
        foreach ($rows as $index => $row) {
            $qty = (int) ($row['quantity'] ?? 0);
            $rowBoId = (int) ($row['back_order_id'] ?? 0);
            if ($rowBoId > 0) {
                if (isset($seenBackOrderIds[$rowBoId])) {
                    return 'Item '.($index + 1).' repeats a back order that already has a replacement row.';
                }
                $seenBackOrderIds[$rowBoId] = true;
            }
            $backOrder = $backOrders->get($rowBoId);
            if ($backOrder && $qty > (int) $backOrder->back_order_quantity) {
                return 'Item ' . ($index + 1) . ' cannot receive more than the ' . (int) $backOrder->back_order_quantity . ' on back order.';
            }
        }

        if ($path === ProcurementPaymentPath::CASH_ADVANCE) {
            $budgetByIndex = $atpItems->values();
            $originalIndex = 0;
            foreach ($rows as $index => $row) {
                if ($backOrders->has((int) ($row['back_order_id'] ?? 0))) {
                    continue;
                }
                $budgetItem = $budgetByIndex[$originalIndex++] ?? null;
                if (!$budgetItem) {
                    continue;
                }
                $unitPrice = isset($row['unit_price']) && $row['unit_price'] !== '' ? (float) $row['unit_price'] : null;
                $maxPrice = (float) ($budgetItem->atp_unit_price ?? 0);
                if ($unitPrice !== null && $maxPrice > 0 && $unitPrice > $maxPrice) {
                    return 'Item ' . ($index + 1) . ' unit price cannot exceed the approved budget of ₱' . number_format($maxPrice, 2) . '.';
                }
            }
        }

        return null;
    }

    private function activeSuppliersForRr()
    {
        return DB::table('suppliers_table')
            ->leftJoin('physical_suppliers_table', 'suppliers_table.supplier_id', '=', 'physical_suppliers_table.supplier_id')
            ->leftJoin('online_suppliers_table', 'suppliers_table.supplier_id', '=', 'online_suppliers_table.supplier_id')
            ->where('suppliers_table.supplier_is_active', 1)
            ->select(
                'suppliers_table.supplier_id',
                'suppliers_table.supplier_store_type',
                'physical_suppliers_table.company_name',
                'online_suppliers_table.shop_name'
            )
            ->orderByRaw("LOWER(COALESCE(physical_suppliers_table.company_name, online_suppliers_table.shop_name, '')) ASC")
            ->orderBy('suppliers_table.supplier_id')
            ->get();
    }

    private function linkRfc($rfcId, $rrId): void
    {
        if (!$rfcId || !Schema::hasColumn('request_check_table', 'request_check_receiving_report_id')) {
            return;
        }

        DB::table('request_check_table')
            ->where('request_check_id', $rfcId)
            ->update(['request_check_receiving_report_id' => $rrId]);
    }

    private function rrBaseQuery()
    {
        $query = DB::table('receiving_reports_table')
            ->leftJoin(
                'request_check_table',
                'receiving_reports_table.receiving_report_request_check_id',
                '=',
                'request_check_table.request_check_id'
            );

        if ($this->rrHasAtpColumn()) {
            $query->leftJoin('authority_to_purchase_table', function ($join) {
                $join->on(
                    'authority_to_purchase_table.authority_purchase_id',
                    '=',
                    DB::raw('COALESCE(receiving_reports_table.receiving_report_atp_id, request_check_table.request_check_authority_purchase_id)')
                );
            });
        } else {
            $query->leftJoin(
                'authority_to_purchase_table',
                'request_check_table.request_check_authority_purchase_id',
                '=',
                'authority_to_purchase_table.authority_purchase_id'
            );
        }

        $select = [
            'receiving_reports_table.*',
            'request_check_table.request_check_form_number',
            'request_check_table.request_check_payee',
            'request_check_table.request_check_funding_type',
            'authority_to_purchase_table.authority_purchase_form_number',
            'authority_to_purchase_table.authority_purchase_payment_path',
        ];

        if (PettyCashWorkflowSync::rrSupportsPettyCash()) {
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
            $select[] = 'petty_cash_requests_table.petty_cash_total_amount';
            $select[] = 'petty_cash_requests_table.petty_cash_released_amount';
            $select[] = 'petty_cash_requests_table.petty_cash_purpose';
            $select[] = 'petty_cash_requests_table.petty_cash_or_number';
        }

        return $query->select($select);
    }

    private function rrHasAtpColumn(): bool
    {
        return Schema::hasColumn('receiving_reports_table', 'receiving_report_atp_id');
    }

    /**
     * Released checks appear only for the purchaser who started that flow
     * (RIS, otherwise ATP, otherwise the RFC itself).
     */
    private function scopeReleasedRfcToActingPurchaser($query): void
    {
        if (! PurchaserDocumentAccess::isProcurementActor()) {
            return;
        }

        $userId = (int) auth()->id();
        $query->where(function ($owned) use ($userId) {
            $owned->where('request_check_table.request_check_submitted_by', $userId)
                ->orWhere('request_check_table.request_check_requested_by_user_id', $userId);

            if (! Schema::hasTable('authority_to_purchase_table')) {
                return;
            }

            $owned->orWhereExists(function ($atp) use ($userId) {
                $atp->select(DB::raw(1))
                    ->from('authority_to_purchase_table as flow_atp')
                    ->whereColumn(
                        'flow_atp.authority_purchase_id',
                        'request_check_table.request_check_authority_purchase_id'
                    )
                    ->where(function ($who) use ($userId) {
                        $who->where('flow_atp.authority_purchase_created_by', $userId)
                            ->orWhere('flow_atp.authority_purchase_submitted_by', $userId);

                        if (! Schema::hasTable('requisition_issue_slip_table')) {
                            return;
                        }

                        $who->orWhereExists(function ($ris) use ($userId) {
                            $ris->select(DB::raw(1))
                                ->from('requisition_issue_slip_table as flow_ris')
                                ->whereColumn('flow_ris.ris_id', 'flow_atp.authority_purchase_ris_id')
                                ->where(function ($risWho) use ($userId) {
                                    $risWho->where('flow_ris.ris_created_by', $userId)
                                        ->orWhere('flow_ris.ris_submitted_by', $userId);
                                });
                        });
                    });
            });
        });
    }

    /**
     * One row per (funding request, ATP) pair that still needs a Receiving Report.
     * A funding request covering several ATPs (Purchase Order) yields one row per ATP.
     */
    private function eligibleFundingTargets()
    {
        $query = DB::table('request_check_table')
            ->where('request_check_table.request_check_status', 'Approved')
            ->where(function ($q) {
                $q->whereNull('request_check_table.request_check_is_archived')
                    ->orWhere('request_check_table.request_check_is_archived', 0);
            });

        if (Schema::hasColumn('request_check_table', 'request_check_funds_released_at')) {
            $query->whereNotNull('request_check_table.request_check_funds_released_at');
        }

        $this->scopeReleasedRfcToActingPurchaser($query);

        $rfcs = $query
            ->select(
                'request_check_table.request_check_id',
                'request_check_table.request_check_form_number',
                'request_check_table.request_check_payee',
                'request_check_table.request_check_funding_type',
                'request_check_table.request_check_amount_figures',
                'request_check_table.request_check_authority_purchase_id'
            )
            ->orderByDesc('request_check_table.request_check_id')
            ->limit(300)
            ->get();

        $targets = collect();

        if ($rfcs->isNotEmpty()) {
            $primaryByRfc = $rfcs->mapWithKeys(fn ($rfc) => [
                (int) $rfc->request_check_id => (int) ($rfc->request_check_authority_purchase_id ?? 0) ?: null,
            ])->all();
            $linkMap = RfcAtpLinks::atpIdsForMany($primaryByRfc);
            $atpIds = collect($linkMap)->flatten()->unique()->values();

            if ($atpIds->isNotEmpty()) {
                $atps = DB::table('authority_to_purchase_table')
                    ->leftJoin('suppliers_table', 'authority_to_purchase_table.authority_purchase_supplier_id', '=', 'suppliers_table.supplier_id')
                    ->leftJoin('physical_suppliers_table', 'suppliers_table.supplier_id', '=', 'physical_suppliers_table.supplier_id')
                    ->leftJoin('online_suppliers_table', 'suppliers_table.supplier_id', '=', 'online_suppliers_table.supplier_id')
                    ->whereIn('authority_to_purchase_table.authority_purchase_id', $atpIds)
                    ->select(
                        'authority_to_purchase_table.authority_purchase_id',
                        'authority_to_purchase_table.authority_purchase_form_number',
                        'authority_to_purchase_table.authority_purchase_payment_path',
                        'authority_to_purchase_table.authority_purchase_supplier_id',
                        'authority_to_purchase_table.authority_purchase_ris_id',
                        'physical_suppliers_table.company_name',
                        'physical_suppliers_table.company_address',
                        'online_suppliers_table.shop_name',
                        'suppliers_table.supplier_store_type'
                    )
                    ->get()
                    ->keyBy('authority_purchase_id');

                $taken = [];
                $activeRrs = DB::table('receiving_reports_table')
                    ->whereIn('receiving_report_request_check_id', $rfcs->pluck('request_check_id'))
                    ->where(function ($inner) {
                        $inner->whereIn('receiving_report_status', ['Completed', 'Accepted', 'Delivered'])
                            ->orWhere(function ($q) {
                                $q->whereIn('receiving_report_status', self::TAKEN_STATUSES)
                                    ->where(function ($arch) {
                                        $arch->whereNull('receiving_report_is_archived')
                                            ->orWhere('receiving_report_is_archived', 0);
                                    });
                            });
                    })
                    ->get($this->rrHasAtpColumn()
                        ? ['receiving_report_request_check_id', 'receiving_report_atp_id']
                        : ['receiving_report_request_check_id']);
                foreach ($activeRrs as $row) {
                    $rfcId = (int) $row->receiving_report_request_check_id;
                    $atpId = (int) ($row->receiving_report_atp_id ?? 0) ?: (int) ($primaryByRfc[$rfcId] ?? 0);
                    $taken[$rfcId.':'.$atpId] = true;
                }

                foreach ($rfcs as $rfc) {
                    $rfcAtpIds = $linkMap[(int) $rfc->request_check_id] ?? [];
                    foreach ($rfcAtpIds as $atpId) {
                        $key = $rfc->request_check_id.':'.$atpId;
                        $atp = $atps->get($atpId);
                        if (isset($taken[$key]) || !$atp) {
                            continue;
                        }
                        $targets->push((object) array_merge((array) $atp, [
                            'funding_key' => $key,
                            'petty_cash_id' => null,
                            'request_check_id' => (int) $rfc->request_check_id,
                            'request_check_form_number' => $rfc->request_check_form_number,
                            'request_check_payee' => $rfc->request_check_payee,
                            'request_check_funding_type' => $rfc->request_check_funding_type,
                            'request_check_amount_figures' => $rfc->request_check_amount_figures ?? null,
                            'is_multi_atp' => count($rfcAtpIds) > 1,
                        ]));
                    }
                }
            }
        }

        // Also include Released Petty Cash / Reimbursement requests awaiting a Receiving Report
        if (PettyCashWorkflowSync::rrSupportsPettyCash()) {
            $pcQuery = DB::table('petty_cash_requests_table')
                ->where('petty_cash_status', 'Released')
                ->where('petty_cash_is_archived', 0);

            if (PurchaserDocumentAccess::isProcurementActor()) {
                $pcQuery->where('petty_cash_requested_by', (int) auth()->id());
            }

            $releasedPcs = $pcQuery->orderByDesc('petty_cash_id')->limit(200)->get();
            if ($releasedPcs->isNotEmpty()) {
                $takenPcIds = DB::table('receiving_reports_table')
                    ->whereIn('receiving_report_petty_cash_id', $releasedPcs->pluck('petty_cash_id'))
                    ->where(function ($inner) {
                        $inner->whereIn('receiving_report_status', ['Completed', 'Accepted', 'Delivered'])
                            ->orWhere(function ($q) {
                                $q->whereIn('receiving_report_status', self::TAKEN_STATUSES)
                                    ->where(function ($arch) {
                                        $arch->whereNull('receiving_report_is_archived')
                                            ->orWhere('receiving_report_is_archived', 0);
                                    });
                            });
                    })
                    ->pluck('receiving_report_petty_cash_id')
                    ->map(fn ($v) => (int) $v)
                    ->flip()
                    ->all();

                foreach ($releasedPcs as $pc) {
                    $pcId = (int) $pc->petty_cash_id;
                    if (isset($takenPcIds[$pcId])) {
                        continue;
                    }
                    $targets->push((object) [
                        'funding_key' => 'pc:'.$pcId,
                        'petty_cash_id' => $pcId,
                        'petty_cash_type' => $pc->petty_cash_type,
                        'petty_cash_purpose' => $pc->petty_cash_purpose,
                        'petty_cash_or_number' => $pc->petty_cash_or_number,
                        'request_check_id' => null,
                        'request_check_form_number' => $pc->petty_cash_form_number,
                        'request_check_payee' => $pc->petty_cash_supplier_name ?: $pc->petty_cash_requested_by_name,
                        'request_check_funding_type' => ProcurementPaymentPath::CASH_ADVANCE,
                        'request_check_amount_figures' => $pc->petty_cash_released_amount ?? $pc->petty_cash_total_amount,
                        'authority_purchase_id' => null,
                        'authority_purchase_form_number' => PettyCashWorkflowSync::labelForType($pc->petty_cash_type),
                        'authority_purchase_payment_path' => ProcurementPaymentPath::CASH_ADVANCE,
                        'authority_purchase_supplier_id' => null,
                        'authority_purchase_ris_id' => null,
                        'company_name' => null,
                        'company_address' => '',
                        'shop_name' => null,
                        'supplier_store_type' => null,
                        'is_multi_atp' => false,
                    ]);
                }
            }
        }

        return $targets;
    }

    /**
     * @return array{0: ?int, 1: ?int, 2: ?int} [rfcId, atpId, pettyCashId]
     */
    private function resolveRrTarget(array $validated, ?object $rr = null): array
    {
        $key = trim((string) ($validated['receiving_report_funding_key'] ?? ''));
        if (preg_match('/^pc:(\d+)$/', $key, $m)) {
            return [null, null, (int) $m[1]];
        }
        if (preg_match('/^(\d+):(\d+)$/', $key, $m)) {
            return [(int) $m[1], (int) $m[2], null];
        }

        $pcId = (int) ($validated['receiving_report_petty_cash_id'] ?? ($rr->receiving_report_petty_cash_id ?? 0));
        if ($pcId > 0) {
            return [null, null, $pcId];
        }

        $rfcId = (int) ($validated['receiving_report_request_check_id'] ?? ($rr->receiving_report_request_check_id ?? 0));
        if ($rfcId < 1) {
            return [null, null, null];
        }

        if ($rr && (int) $rr->receiving_report_request_check_id === $rfcId && !empty($rr->receiving_report_atp_id)) {
            return [$rfcId, (int) $rr->receiving_report_atp_id, null];
        }

        $primary = DB::table('request_check_table')->where('request_check_id', $rfcId)->value('request_check_authority_purchase_id');
        $atpIds = RfcAtpLinks::atpIdsFor($rfcId, $primary ? (int) $primary : null);

        return [$rfcId, count($atpIds) === 1 ? $atpIds[0] : null, null];
    }

    private function buildRfcPrefill($eligibleRfcs): array
    {
        $prefill = [];
        $atpIds = collect($eligibleRfcs)->pluck('authority_purchase_id')->filter();
        $risIds = collect($eligibleRfcs)->pluck('authority_purchase_ris_id')->filter()->unique()->values();
        $risMetaById = collect();
        if (Schema::hasTable('requisition_issue_slip_table') && $risIds->isNotEmpty()) {
            $risColsMeta = ['ris_id', 'ris_form_number'];
            if (Schema::hasColumn('requisition_issue_slip_table', 'ris_request_no')) {
                $risColsMeta[] = 'ris_request_no';
            }
            $risMetaById = DB::table('requisition_issue_slip_table')
                ->whereIn('ris_id', $risIds->all())
                ->get($risColsMeta)
                ->keyBy('ris_id');
        }

        $canvases = collect();
        if (Schema::hasTable('ris_attachments_table') && $risIds->isNotEmpty()) {
            $canvases = DB::table('ris_attachments_table')
                ->whereIn('ris_id', $risIds)
                ->orderBy('ris_attachment_id')
                ->get(['ris_attachment_id', 'ris_id', 'ris_attachment_original_name'])
                ->groupBy('ris_id');
        }

        $atpItems = DB::table('authority_to_purchase_items_table')
            ->whereIn('authority_purchase_id', $atpIds)
            ->orderBy('atp_item_id')
            ->get()
            ->groupBy('authority_purchase_id');

        $risBrandsByRis = collect();
        if (
            $risIds->isNotEmpty()
            && Schema::hasTable('requisition_issue_slip_items_table')
            && Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_brand_id')
            && Schema::hasTable('brands_table')
        ) {
            $brandNames = DB::table('brands_table')
                ->pluck('brand_name', 'brand_id')
                ->mapWithKeys(fn ($name, $id) => [(int) $id => trim((string) $name)]);
            $hasBrandSplits = Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_brand_ids');
            $risCols = ['i.ris_id', 'i.ris_item_name_description', 'i.ris_item_brand_id', 'b.brand_name'];
            if ($hasBrandSplits) {
                $risCols[] = 'i.ris_item_brand_ids';
            }
            $risBrandsByRis = DB::table('requisition_issue_slip_items_table as i')
                ->leftJoin('brands_table as b', 'b.brand_id', '=', 'i.ris_item_brand_id')
                ->whereIn('i.ris_id', $risIds->all())
                ->get($risCols)
                ->groupBy(fn ($r) => (int) $r->ris_id)
                ->map(function ($group) use ($brandNames, $hasBrandSplits) {
                    $map = [];
                    foreach ($group as $r) {
                        $label = mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) ($r->ris_item_name_description ?? '')) ?? ''));
                        if ($label === '') {
                            continue;
                        }
                        $resolved = trim((string) ($r->brand_name ?? ''));
                        if ($resolved === '' && ! empty($r->ris_item_brand_id)) {
                            $resolved = (string) ($brandNames[(int) $r->ris_item_brand_id] ?? '');
                        }
                        if ($resolved === '' && $hasBrandSplits && ! empty($r->ris_item_brand_ids)) {
                            $ids = json_decode((string) $r->ris_item_brand_ids, true);
                            if (is_array($ids)) {
                                $parts = [];
                                foreach ($ids as $bid) {
                                    $bn = trim((string) ($brandNames[(int) $bid] ?? ''));
                                    if ($bn !== '' && ! in_array($bn, $parts, true)) {
                                        $parts[] = $bn;
                                    }
                                }
                                $resolved = implode(', ', $parts);
                            }
                        }
                        if ($resolved !== '' && ! isset($map[$label])) {
                            $map[$label] = $resolved;
                        }
                    }

                    return $map;
                });
        }

        $equipmentByName = collect();
        if (Schema::hasTable('equipment_table') && Schema::hasColumn('equipment_table', 'equipment_name')) {
            $equipmentByName = DB::table('equipment_table')
                ->orderBy('equipment_id')
                ->get(['equipment_id', 'equipment_name'])
                ->mapWithKeys(function ($row) {
                    $name = mb_strtolower(trim((string) $row->equipment_name));

                    return $name !== '' ? [$name => (int) $row->equipment_id] : [];
                });
        }

        $pcIds = collect($eligibleRfcs)->pluck('petty_cash_id')->filter()->values();
        $pcItemsByPc = ($pcIds->isNotEmpty() && Schema::hasTable('petty_cash_request_items_table'))
            ? DB::table('petty_cash_request_items_table')
                ->whereIn('petty_cash_id', $pcIds->all())
                ->orderBy('petty_cash_item_id')
                ->get()
                ->groupBy('petty_cash_id')
            : collect();
        $pcAttachmentsByPc = ($pcIds->isNotEmpty() && Schema::hasTable('petty_cash_attachments_table'))
            ? DB::table('petty_cash_attachments_table')
                ->whereIn('petty_cash_id', $pcIds->all())
                ->orderByRaw("CASE WHEN attachment_kind = 'request' THEN 0 ELSE 1 END")
                ->orderBy('petty_cash_attachment_id')
                ->get()
                ->groupBy('petty_cash_id')
            : collect();

        foreach ($eligibleRfcs as $rfc) {
            if (! empty($rfc->petty_cash_id)) {
                $pcId = (int) $rfc->petty_cash_id;
                $isReimb = strtolower((string) ($rfc->petty_cash_type ?? '')) === 'reimbursement';
                $pcOrAttachments = [];
                if ($isReimb) {
                    foreach ($pcAttachmentsByPc->get($pcId, collect())->take(10) as $att) {
                        if ($att && filled($att->file_path)) {
                            $pcOrAttachments[] = [
                                'id' => (int) $att->petty_cash_attachment_id,
                                'name' => (string) ($att->original_name ?: basename((string) $att->file_path)),
                                'url' => asset('storage/'.$att->file_path),
                                'mime' => (string) ($att->mime_type ?? ''),
                                'locked' => true,
                            ];
                        }
                    }
                }
                $pcOrAttachment = $pcOrAttachments[0] ?? null;
                $rows = [];
                foreach (($pcItemsByPc->get($pcId, collect()))->take(50) as $pcItem) {
                    $rows[] = [
                        'quantity' => (int) ($pcItem->quantity ?? 1),
                        'ordered_qty' => (int) ($pcItem->quantity ?? 1),
                        'condition' => 'ok',
                        'condition_remarks' => '',
                        'serial_number' => '',
                        'brand' => '',
                        'unit' => (string) ($pcItem->unit ?? 'pcs'),
                        'article' => (string) ($pcItem->item_name ?? ''),
                        'unit_price' => (float) ($pcItem->unit_cost ?? 0),
                        'equipment_id' => null,
                        'supplier_id' => null,
                        'supplier_name' => '',
                    ];
                }
                $checkAmtVal = isset($rfc->request_check_amount_figures)
                    ? (float) $rfc->request_check_amount_figures
                    : null;
                $prefill[(string) $rfc->funding_key] = [
                    'request_no' => null,
                    'request_url' => null,
                    'received_from' => '',
                    'address' => '',
                    'payment_path' => ProcurementPaymentPath::CASH_ADVANCE,
                    'payment_label' => PettyCashWorkflowSync::labelForType($rfc->petty_cash_type ?? null),
                    'check_amount' => $checkAmtVal,
                    'or_amount' => ($isReimb && $checkAmtVal !== null && $checkAmtVal > 0) ? $checkAmtVal : null,
                    'or_number' => (string) ($rfc->petty_cash_or_number ?? ''),
                    'or_attachment' => $pcOrAttachment,
                    'or_attachments' => $pcOrAttachments,
                    'is_petty_cash' => true,
                    'petty_cash_type' => (string) ($rfc->petty_cash_type ?? ''),
                    'petty_cash_id' => $pcId,
                    'items' => $rows,
                    'references' => [[
                        'label' => (string) ($rfc->request_check_form_number ?: ('PCV #'.$pcId)),
                        'url' => '/purchaser/petty-cash?view_pc='.$pcId,
                    ]],
                ];
                continue;
            }

            $from = $rfc->supplier_store_type === 'Physical Store'
                ? ($rfc->company_name ?? $rfc->request_check_payee)
                : ($rfc->shop_name ?? $rfc->request_check_payee);
            $path = ProcurementPaymentPath::normalize(
                $rfc->authority_purchase_payment_path
                    ?? ($rfc->request_check_funding_type ?? null)
            ) ?? ProcurementPaymentPath::DIRECT_PAYMENT;
            $risIdForBrands = (int) ($rfc->authority_purchase_ris_id ?? 0);
            $risBrandMap = $risBrandsByRis->get($risIdForBrands, []);
            $rows = [];
            foreach (($atpItems[$rfc->authority_purchase_id] ?? collect())->take(50) as $index => $item) {
                $article = trim((string) ($item->atp_description ?? ''));
                $normArticle = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $article) ?? $article));
                $brand = (string) ($risBrandMap[$normArticle] ?? '');
                if ($brand === '' && preg_match('/^(.+?)\s*\(([^()]{2,60})\)\s*$/u', $article, $m)) {
                    $brand = trim($m[2]);
                }
                $cleanArticle = \App\Support\EquipmentBrands::stripTrailingBrand($article, $brand);
                $rows[] = [
                    'quantity' => $item->atp_quantity,
                    'ordered_qty' => $item->atp_quantity,
                    'condition' => 'ok',
                    'condition_remarks' => '',
                    'serial_number' => '',
                    'brand' => $brand,
                    'unit' => $item->atp_unit,
                    'article' => $cleanArticle,
                    'unit_price' => $item->atp_unit_price,
                    'equipment_id' => null,
                    'supplier_id' => $rfc->authority_purchase_supplier_id,
                    'supplier_name' => $from,
                ];
            }
            $references = [];
            $risId = (int) ($rfc->authority_purchase_ris_id ?? 0);
            $risMeta = $risId > 0 ? $risMetaById->get($risId) : null;
            $reqNo = trim((string) ($rfc->request_check_request_no ?? ($risMeta->ris_request_no ?? '')));
            $reqUrl = null;
            if ($reqNo !== '') {
                try {
                    $reqUrl = \App\Support\RequestExplorer::showUrl($reqNo);
                } catch (\Throwable) {
                    $reqUrl = null;
                }
            }
            $files = $canvases->get($risId, $canvases->get((string) $risId, collect()));
            foreach ($files as $file) {
                $name = trim((string) ($file->ris_attachment_original_name ?? ''));
                $references[] = [
                    'label' => $name !== '' ? 'Canvass: '.$name : 'Canvass',
                    'url' => \App\Support\ProcurementPortal::route('ris.attachments.preview', $file->ris_attachment_id),
                ];
            }
            if ($risId > 0) {
                $risNum = trim((string) ($risMeta->ris_form_number ?? ''));
                $references[] = [
                    'label' => $risNum !== '' ? $risNum : ('RIS #'.$risId),
                    'url' => route('procurement.documents.preview', ['type' => 'ris', 'id' => $risId]),
                ];
            }
            if (! empty($rfc->authority_purchase_id)) {
                $atpNum = trim((string) ($rfc->authority_purchase_form_number ?? ''));
                $references[] = [
                    'label' => $atpNum !== '' ? $atpNum : ('ATP #'.$rfc->authority_purchase_id),
                    'url' => route('procurement.documents.preview', ['type' => 'atp', 'id' => (int) $rfc->authority_purchase_id]),
                ];
            }
            $rfcNum = trim((string) ($rfc->request_check_form_number ?? ''));
            $references[] = [
                'label' => $rfcNum !== '' ? $rfcNum : ('RFC #'.$rfc->request_check_id),
                'url' => route('procurement.documents.preview', ['type' => 'rfc', 'id' => (int) $rfc->request_check_id]),
            ];
            $prefill[(string) $rfc->funding_key] = [
                'request_no' => $reqNo !== '' ? $reqNo : null,
                'request_url' => $reqUrl,
                'received_from' => $from,
                'address' => $rfc->company_address ?? '',
                'payment_path' => $path,
                'payment_label' => ProcurementPaymentPath::label($path),
                'check_amount' => isset($rfc->request_check_amount_figures)
                    ? (float) $rfc->request_check_amount_figures
                    : null,
                'items' => $rows,
                'references' => $references,
            ];
        }

        return $prefill;
    }

    private function rrStatusSummary(): array
    {
        $counts = DB::table('receiving_reports_table')
            ->select('receiving_report_status', 'receiving_report_is_archived', DB::raw('COUNT(*) as aggregate'))
            ->groupBy('receiving_report_status', 'receiving_report_is_archived')
            ->get();

        $summary = [
            'total' => 0,
            'draft' => 0,
            'submitted' => 0,
            'completed' => 0,
            'incomplete' => 0,
            'returned' => 0,
            'archived' => 0,
        ];
        $submitted = ['Submitted', 'Under Review', 'Resubmitted'];

        foreach ($counts as $row) {
            $count = (int) $row->aggregate;
            if ((int) $row->receiving_report_is_archived === 1) {
                $summary['archived'] += $count;
                continue;
            }
            $summary['total'] += $count;
            if ($row->receiving_report_status === 'Draft') {
                $summary['draft'] += $count;
            } elseif (in_array($row->receiving_report_status, $submitted, true)) {
                $summary['submitted'] += $count;
            } elseif ($row->receiving_report_status === 'Completed') {
                $summary['completed'] += $count;
            } elseif ($row->receiving_report_status === 'Incomplete') {
                $summary['incomplete'] += $count;
            } elseif ($row->receiving_report_status === 'Returned') {
                $summary['returned'] += $count;
            }
        }

        return $summary;
    }

    private function rrEligibilityError($rfcId, $atpId, $ignoreId, bool $required, $pettyCashId = null): ?string
    {
        if ($pettyCashId) {
            if (! PettyCashWorkflowSync::rrSupportsPettyCash()) {
                return 'Petty Cash Receiving Reports are not enabled yet.';
            }

            $pc = DB::table('petty_cash_requests_table')->where('petty_cash_id', (int) $pettyCashId)->first();
            if (! $pc || ! empty($pc->petty_cash_is_archived)) {
                return 'Selected Petty Cash request was not found.';
            }

            if ($pc->petty_cash_status !== 'Released') {
                return 'Petty Cash funds must be released by the Petty Cash Officer before creating a Receiving Report.';
            }

            if (PurchaserDocumentAccess::isProcurementActor()
                && (int) ($pc->petty_cash_requested_by ?? 0) !== (int) auth()->id()
            ) {
                return 'This Petty Cash request belongs to another purchaser.';
            }

            if ($this->hasBlockingPettyCashRr((int) $pettyCashId, $ignoreId)) {
                return 'A Receiving Report already exists for this Petty Cash request.';
            }

            return null;
        }

        if (!$rfcId) {
            return $required
                ? 'Select an approved Request for Check or Released Petty Cash request before creating a Receiving Report.'
                : null;
        }

        if (PurchaserDocumentAccess::isProcurementActor()) {
            $ownedQuery = DB::table('request_check_table')->where('request_check_table.request_check_id', $rfcId);
            $this->scopeReleasedRfcToActingPurchaser($ownedQuery);
            if (! $ownedQuery->exists()) {
                return 'This Request for Check belongs to another purchaser.';
            }
        }

        $primary = DB::table('request_check_table')->where('request_check_id', $rfcId)->value('request_check_authority_purchase_id');
        $coveredAtpIds = RfcAtpLinks::atpIdsFor((int) $rfcId, $primary ? (int) $primary : null);

        if (!$atpId) {
            return $required && count($coveredAtpIds) > 1
                ? 'This funding request covers several ATPs. Choose which ATP this Receiving Report is for.'
                : null;
        }

        if ($coveredAtpIds !== [] && !in_array((int) $atpId, $coveredAtpIds, true)) {
            return 'That ATP is not covered by the selected funding request.';
        }

        if ($this->hasBlockingRr($rfcId, $atpId, $ignoreId)) {
            return count($coveredAtpIds) > 1
                ? 'A Receiving Report already exists for this ATP on the selected funding request.'
                : 'A Receiving Report already exists for the selected Request for Check.';
        }

        if (!$this->rfcReadyForReceivingReport($rfcId)) {
            return 'Funds must be released by Accounting before a Receiving Report can be created.';
        }

        return null;
    }

    private function hasCompleteRrItem($rrId): bool
    {
        return DB::table('receiving_report_items_table')
            ->where('receiving_report_id', $rrId)
            ->where('receiving_report_item_quantity', '>=', 1)
            ->exists();
    }

    private function hasBlockingPettyCashRr(int $pettyCashId, $ignoreId = null): bool
    {
        if ($pettyCashId < 1 || ! PettyCashWorkflowSync::rrSupportsPettyCash()) {
            return false;
        }

        $query = DB::table('receiving_reports_table')
            ->where('receiving_report_petty_cash_id', $pettyCashId)
            ->where(function ($outer) {
                $outer->whereIn('receiving_report_status', ['Completed', 'Accepted', 'Delivered'])
                    ->orWhere(function ($q) {
                        $q->whereIn('receiving_report_status', self::TAKEN_STATUSES)
                            ->where(function ($arch) {
                                $arch->whereNull('receiving_report_is_archived')
                                    ->orWhere('receiving_report_is_archived', 0);
                            });
                    });
            });

        if ($ignoreId) {
            $query->where('receiving_report_id', '!=', $ignoreId);
        }

        return $query->exists();
    }

    private function hasBlockingRr($rfcId, $atpId = null, $ignoreId = null): bool
    {
        if (!$rfcId) {
            return false;
        }

        $query = DB::table('receiving_reports_table')
            ->where('receiving_report_request_check_id', $rfcId)
            ->where(function ($outer) {
                $outer->whereIn('receiving_report_status', ['Completed', 'Accepted', 'Delivered'])
                    ->orWhere(function ($q) {
                        $q->whereIn('receiving_report_status', self::TAKEN_STATUSES)
                            ->where(function ($arch) {
                                $arch->whereNull('receiving_report_is_archived')
                                    ->orWhere('receiving_report_is_archived', 0);
                            });
                    });
            });

        if ($atpId && $this->rrHasAtpColumn()) {
            $primary = (int) DB::table('request_check_table')->where('request_check_id', $rfcId)->value('request_check_authority_purchase_id');
            $query->where(function ($q) use ($atpId, $primary) {
                $q->where('receiving_report_atp_id', $atpId);
                if ($primary === (int) $atpId) {
                    $q->orWhereNull('receiving_report_atp_id');
                }
            });
        }

        if ($ignoreId) {
            $query->where('receiving_report_id', '!=', $ignoreId);
        }

        return $query->exists();
    }

    /**
     * Purchaser's verdict at submission (first check) creates the back orders.
     */
    private function syncBackOrders($rrId): int
    {
        $rr = DB::table('receiving_reports_table')->where('receiving_report_id', $rrId)->first();

        return $rr ? BackOrders::syncForRr($rr) : 0;
    }

    private function submittedMessage(int $newBackOrders): string
    {
        return $newBackOrders > 0
            ? 'Receiving Report submitted to Receiving as Incomplete. ' . $newBackOrders . ' missing/damaged line' . ($newBackOrders === 1 ? ' was' : 's were') . ' added to Back Orders.'
            : 'Receiving Report submitted to Receiving.';
    }

    private function applyBackOrderFilters($query, ?string $completeness, bool $replacementOnly, bool $newSupplierOnly): void
    {
        $unresolved = function ($q) {
            $q->select(DB::raw(1))
                ->from(BackOrders::TABLE)
                ->whereColumn('back_order_root_receiving_report_id', 'receiving_reports_table.receiving_report_id')
                ->whereIn('back_order_status', BackOrders::UNRESOLVED);
        };
        $supported = BackOrders::supported();

        if ($completeness === 'incomplete') {
            $query->where(function ($q) use ($unresolved, $supported) {
                $q->where('receiving_reports_table.receiving_report_status', 'Incomplete');
                if ($supported) {
                    $q->orWhereExists($unresolved);
                }
            });
        } elseif ($completeness === 'complete') {
            $query->whereIn('receiving_reports_table.receiving_report_status', ['Completed', 'Accepted']);
            if ($supported) {
                $query->whereNotExists($unresolved);
            }
        }

        if (($replacementOnly || $newSupplierOnly) && $supported) {
            $query->whereExists(function ($q) use ($newSupplierOnly) {
                $q->select(DB::raw(1))
                    ->from(BackOrders::TABLE)
                    ->whereColumn('back_order_root_receiving_report_id', 'receiving_reports_table.receiving_report_id')
                    ->whereNotNull('back_order_replacement_item_id');
                if ($newSupplierOnly) {
                    $q->whereNotNull('back_order_replacement_supplier_name');
                }
            });
        }
    }

    private function rfcReadyForReceivingReport($rfcId): bool
    {
        if (!$rfcId) {
            return false;
        }

        $rfc = DB::table('request_check_table')->where('request_check_id', $rfcId)->first();
        if (!$rfc || $rfc->request_check_status !== 'Approved') {
            return false;
        }

        if (
            Schema::hasColumn('request_check_table', 'request_check_funds_released_at')
            && empty($rfc->request_check_funds_released_at)
        ) {
            return false;
        }

        return true;
    }

    private function applyStatusFilter($query, string $status): void
    {
        if ($status === 'Submitted') {
            $query->whereIn('receiving_reports_table.receiving_report_status', ['Submitted', 'Under Review', 'Resubmitted']);
            return;
        }
        $query->where('receiving_reports_table.receiving_report_status', $status);
    }

    private function itemsFor($ids)
    {
        if ($ids->isEmpty()) {
            return collect();
        }

        return DB::table('receiving_report_items_table')
            ->whereIn('receiving_report_id', $ids)
            ->orderBy('receiving_report_item_id')
            ->get()
            ->groupBy('receiving_report_id');
    }

    private function findRr($id)
    {
        $rr = DB::table('receiving_reports_table')->where('receiving_report_id', $id)->first();
        if ($rr) {
            PurchaserDocumentAccess::assertOwns($rr, 'rr');
        }

        return $rr;
    }

    public function exportBlankExcel(ReceivingReportFormExporter $exporter)
    {
        return $exporter->downloadExcel();
    }

    public function exportBlankWord(ReceivingReportFormExporter $exporter)
    {
        return $exporter->downloadWord();
    }

    public function exportExcel($id, ReceivingReportFormExporter $exporter)
    {
        $rr = $this->findRr($id);
        abort_if(!$rr, 404);
        $items = DB::table('receiving_report_items_table')
            ->where('receiving_report_id', $id)
            ->orderBy('receiving_report_item_id')
            ->get();

        return $exporter->downloadExcel($rr, $items);
    }

    public function exportWord($id, ReceivingReportFormExporter $exporter)
    {
        $rr = $this->findRr($id);
        abort_if(!$rr, 404);
        $items = DB::table('receiving_report_items_table')
            ->where('receiving_report_id', $id)
            ->orderBy('receiving_report_item_id')
            ->get();

        return $exporter->downloadWord($rr, $items);
    }

    private function notifyReceiving($id, ?int $reviewerId = null): void
    {
        $rr = DB::table('receiving_reports_table')->where('receiving_report_id', $id)->first();
        $ref = $rr->receiving_report_form_number ?? ('RR #' . $id);
        DocumentWorkflowService::notifySubmitted(
            WorkflowNotifier::ROLE_RECEIVING,
            'Receiving Report submitted',
            $ref . ' is waiting for inspection.',
            'rr_submitted',
            'RR',
            (int) $id,
            '/receiving/reports',
            $reviewerId
        );
    }

    private function attachRelatedDocuments($rrId, $rfcId, $atpId = null): void
    {
        $risId = null;
        $procurementId = 0;

        if ($rfcId) {
            $atpId = (int) ($atpId ?: DB::table('request_check_table')
                ->where('request_check_id', $rfcId)
                ->value('request_check_authority_purchase_id'));
        } elseif (
            Schema::hasColumn('receiving_reports_table', 'receiving_report_petty_cash_id')
            && Schema::hasTable('petty_cash_requests_table')
        ) {
            $pcId = (int) DB::table('receiving_reports_table')
                ->where('receiving_report_id', $rrId)
                ->value('receiving_report_petty_cash_id');
            if ($pcId > 0) {
                $pcRow = DB::table('petty_cash_requests_table')
                    ->where('petty_cash_id', $pcId)
                    ->first();
                if ($pcRow) {
                    $atpId = (int) ($atpId ?: ($pcRow->petty_cash_atp_id ?? $pcRow->petty_cash_authority_purchase_id ?? 0));
                    $risId = (int) ($pcRow->petty_cash_ris_id ?? 0) ?: null;
                    $procurementId = (int) ($pcRow->petty_cash_procurement_request_id ?? 0);
                }
            }
        }

        if ($atpId > 0 && empty($risId)) {
            $risId = DB::table('authority_to_purchase_table')
                ->where('authority_purchase_id', $atpId)
                ->value('authority_purchase_ris_id');
        }

        if ($atpId < 1 && empty($risId) && $procurementId < 1) {
            return;
        }

        $payload = [];
        if ($atpId > 0 && $this->rrHasAtpColumn()) {
            $payload['receiving_report_atp_id'] = $atpId;
        }
        if (Schema::hasColumn('receiving_reports_table', 'receiving_report_ris_id') && !empty($risId)) {
            $payload['receiving_report_ris_id'] = $risId;
        }
        if (
            Schema::hasColumn('receiving_reports_table', 'receiving_report_procurement_request_id')
            && $procurementId < 1
            && ! empty($risId)
            && Schema::hasColumn('requisition_issue_slip_table', 'ris_procurement_request_id')
        ) {
            $procurementId = (int) DB::table('requisition_issue_slip_table')
                ->where('ris_id', $risId)
                ->value('ris_procurement_request_id');
        }
        if (Schema::hasColumn('receiving_reports_table', 'receiving_report_procurement_request_id') && $procurementId > 0) {
            $payload['receiving_report_procurement_request_id'] = $procurementId;
        }

        if ($payload !== []) {
            DB::table('receiving_reports_table')->where('receiving_report_id', $rrId)->update($payload);
        }
    }

    private function isEditable($rr): bool
    {
        return DocumentWorkflowService::isEditable(
            $rr,
            'receiving_report_status',
            ['Draft', 'Minor Revision'],
            'receiving_report_is_archived'
        );
    }
}
