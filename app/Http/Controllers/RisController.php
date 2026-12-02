<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Support\AtpRisSuppliers;
use App\Support\DocumentLineage;
use App\Support\PurchaserAttentionSummary;
use App\Support\PurchaserDocumentAccess;
use App\Support\ReplacementRequestBasket;
use App\Support\ReviewerAssignment;
use App\Support\RisRevisionImages;
use App\Support\RisWorkflow;
use App\Support\UserSignatureLibrary;
use App\Support\WorkflowNotifier;
use App\Services\DocumentWorkflowService;
use App\Services\RisFormExporter;
use App\Support\ProcurementDraftLabel;
use App\Support\ProcurementPortal;
use App\Support\SupplyHandoff;

/**
 * Requisition Slip (RIS) workflow for the purchaser role.
 */
class RisController extends Controller
{
    private ?bool $risItemsHaveUomColumn = null;

    private ?bool $risItemsHaveSupplierColumn = null;

    private ?bool $risItemsHaveBrandColumn = null;

    private ?bool $risItemsHaveBrandIdsColumn = null;

    private ?bool $risItemsHaveBrandQuantitiesColumn = null;

    private ?bool $risItemsHaveSupplierIdsColumn = null;

    private $validUomIds = null;

    private $validSupplierIds = null;

    private $validBrandIds = null;

    public function index(Request $request)
    {
        $archiveView = $request->query('view') === 'archive';

        $risQuery = DB::table('requisition_issue_slip_table')
            ->leftJoin('procurement_requests_table', 'requisition_issue_slip_table.ris_procurement_request_id', '=', 'procurement_requests_table.procurement_request_id')
            ->leftJoin('reports_table', 'procurement_requests_table.procurement_request_report_id', '=', 'reports_table.report_id')
            ->leftJoin('equipment_table', 'reports_table.report_equipment_id', '=', 'equipment_table.equipment_id')
            ->leftJoin('rooms_table', 'reports_table.report_room_id', '=', 'rooms_table.room_id')
            ->select(
                'requisition_issue_slip_table.ris_id',
                'requisition_issue_slip_table.ris_form_number',
                'requisition_issue_slip_table.ris_procurement_request_id',
                'requisition_issue_slip_table.ris_status',
                'requisition_issue_slip_table.ris_request_type',
                'requisition_issue_slip_table.ris_manual_title',
                'requisition_issue_slip_table.ris_purpose_description',
                'requisition_issue_slip_table.ris_supplier_id',
                'requisition_issue_slip_table.ris_requested_by_signature',
                'requisition_issue_slip_table.ris_requested_by_date',
                'requisition_issue_slip_table.ris_approved_by_signature',
                'requisition_issue_slip_table.ris_issued_by_signature',
                'requisition_issue_slip_table.ris_received_by_signature',
                'requisition_issue_slip_table.ris_approved_by_date',
                'requisition_issue_slip_table.ris_issued_by_date',
                'requisition_issue_slip_table.ris_received_by_date',
                'requisition_issue_slip_table.ris_submitted_at',
                'requisition_issue_slip_table.ris_submitted_by',
                'requisition_issue_slip_table.ris_created_by',
                'requisition_issue_slip_table.ris_created_at',
                'requisition_issue_slip_table.ris_updated_at',
                DB::raw('CASE WHEN requisition_issue_slip_table.ris_issued_by_signature IS NOT NULL AND TRIM(requisition_issue_slip_table.ris_issued_by_signature) != "" THEN 1 ELSE 0 END as has_issued_by_signature'),
                DB::raw('CASE WHEN requisition_issue_slip_table.ris_approved_by_signature IS NOT NULL AND TRIM(requisition_issue_slip_table.ris_approved_by_signature) != "" THEN 1 ELSE 0 END as has_approved_by_signature'),
                DB::raw('CASE WHEN requisition_issue_slip_table.ris_received_by_signature IS NOT NULL AND TRIM(requisition_issue_slip_table.ris_received_by_signature) != "" THEN 1 ELSE 0 END as has_received_by_signature'),
                DB::raw("(CASE WHEN requisition_issue_slip_table.ris_approved_by_signature LIKE 'data:image%' THEN 1 ELSE 0 END) AS ris_president_sig_image"),
                DB::raw("(CASE WHEN NULLIF(TRIM(requisition_issue_slip_table.ris_issued_by_signature), '') IS NOT NULL THEN 1 ELSE 0 END) AS ris_has_issued_by"),
                'procurement_requests_table.procurement_request_id',
                'procurement_requests_table.procurement_request_status',
                'reports_table.report_id',
                'reports_table.report_unlisted_equipment_name',
                'equipment_table.equipment_name',
                'equipment_table.equipment_asset_tag',
                'rooms_table.room_name',
            );

        if (Schema::hasColumn('requisition_issue_slip_table', 'ris_urgency')) {
            $risQuery->addSelect('requisition_issue_slip_table.ris_urgency');
        }

        if (Schema::hasColumn('requisition_issue_slip_table', 'ris_request_no')) {
            $risQuery->addSelect('requisition_issue_slip_table.ris_request_no');
        }

        if (Schema::hasColumn('requisition_issue_slip_table', 'ris_direct_approval_by')) {
            $risQuery->addSelect('requisition_issue_slip_table.ris_direct_approval_by');
        }

        if (Schema::hasColumn('requisition_issue_slip_table', 'ris_sent_to_supply_at')) {
            $risQuery->addSelect(
                'requisition_issue_slip_table.ris_sent_to_supply_at',
                'requisition_issue_slip_table.ris_sent_to_supply_by',
                'requisition_issue_slip_table.ris_supply_officer_user_id',
            );
        }

        if (Schema::hasColumn('requisition_issue_slip_table', 'ris_is_archived')) {
            $risQuery->addSelect('requisition_issue_slip_table.ris_is_archived');
            DocumentWorkflowService::applyArchiveFilter(
                $risQuery,
                'requisition_issue_slip_table.ris_is_archived',
                $archiveView
            );
        } elseif ($archiveView) {
            $risQuery->whereRaw('0 = 1');
        }

        PurchaserDocumentAccess::scopeOwned($risQuery, 'ris', 'requisition_issue_slip_table');

        // Search filter
        if ($request->filled('search')) {
            $risQuery->where(function ($query) use ($request) {
                $query
                    ->where('requisition_issue_slip_table.ris_form_number', 'LIKE', '%' . $request->search . '%')
                    ->orWhere('procurement_requests_table.procurement_request_id', 'LIKE', '%' . $request->search . '%')
                    ->orWhere('equipment_table.equipment_name', 'LIKE', '%' . $request->search . '%')
                    ->orWhere('reports_table.report_unlisted_equipment_name', 'LIKE', '%' . $request->search . '%');
                if (Schema::hasColumn('requisition_issue_slip_table', 'ris_request_no')) {
                    $query->orWhere('requisition_issue_slip_table.ris_request_no', 'LIKE', '%'.$request->search.'%');
                }
            });
        }

        $attentionFocus = $archiveView
            ? null
            : PurchaserAttentionSummary::focusFor($request, PurchaserAttentionSummary::FOCUS_RIS_READY_FOR_ATP);

        // Status filter (Approved / Rejected / In Review match risStatusSummary groups)
        if ($attentionFocus) {
            PurchaserAttentionSummary::scopeRisReadyForAtp($risQuery);
        } elseif ($request->filled('status')) {
            $statusGroups = $this->risStatusGroups();
            $groupKey = match ($request->status) {
                'In Review', 'With School Administrator' => 'with_school_administrator',
                'For revision' => 'revision',
                'Approved' => 'approved',
                'Rejected' => 'rejected',
                default => null,
            };

            if ($groupKey !== null) {
                $risQuery->whereIn(
                    'requisition_issue_slip_table.ris_status',
                    $statusGroups[$groupKey]
                );
            } else {
                $risQuery->where(
                    'requisition_issue_slip_table.ris_status',
                    $request->status
                );
            }
        }

        // Urgency filter (Urgent / Non-Urgent) — always keep In preparation (Draft) visible
        if (
            $request->filled('urgency')
            && Schema::hasColumn('requisition_issue_slip_table', 'ris_urgency')
        ) {
            $urgency = RisWorkflow::normalizeUrgency($request->input('urgency'));
            if (in_array((string) $request->input('urgency'), RisWorkflow::urgencyOptions(), true)) {
                DocumentWorkflowService::whereFilterOrDraft(
                    $risQuery,
                    'requisition_issue_slip_table.ris_status',
                    fn ($q) => $q->where('requisition_issue_slip_table.ris_urgency', $urgency)
                );
            }
        }

        // Single-day date filter (created date)
        $filterDate = trim((string) $request->input('date', $request->input('date_from', '')));
        if ($filterDate !== '') {
            $risQuery->whereDate('requisition_issue_slip_table.ris_created_at', $filterDate);
        }

        // Paginated RIS list — Returned/Draft → Active Review (Pending/Reviewed/Forwarded) → Approved → Rejected; Urgent first within each tier
        $spotlightQuery = clone $risQuery;
        $risQuery->orderByRaw("CASE
            WHEN requisition_issue_slip_table.ris_status IN ('Draft', 'Minor Revision', 'For revision', 'Returned', 'Returned for Revision', 'Returned by President') THEN 0
            WHEN requisition_issue_slip_table.ris_status IN ('Pending', 'Accepted', 'In Review', 'Forwarded to President') THEN 1
            WHEN requisition_issue_slip_table.ris_status IN ('Approved', 'Directly Approved', 'Approved by the President') THEN 2
            ELSE 3
        END ASC");
        $risRecords = RisWorkflow::orderUrgentFirst($risQuery)
            ->orderByDesc('requisition_issue_slip_table.ris_created_at')
            ->orderByDesc('requisition_issue_slip_table.ris_id')
            ->paginate(10)
            ->withQueryString();

        $viewRisId = (int) ($request->query('view_ris') ?: $request->query('ris_id') ?: 0);
        if (
            $viewRisId
            && !$risRecords->getCollection()->contains(fn ($row) => (int) $row->ris_id === $viewRisId)
        ) {
            $spotlight = $spotlightQuery
                ->where('requisition_issue_slip_table.ris_id', $viewRisId)
                ->first();
            if ($spotlight) {
                $risRecords->setCollection($risRecords->getCollection()->prepend($spotlight));
            }
        }

        // Supporting documents for list downloads
        $risIds = $risRecords->getCollection()->pluck('ris_id');

        $attachmentsByRis = $this->canvasAttachmentsByRis($risIds);

        $itemsByRis = $this->risItemsWithLookups($risIds)
            ->groupBy('ris_id');

        // RIS ids that already have at least one ATP (kept for the index view payload).
        $risHasAtp = ($risIds->isNotEmpty() && Schema::hasTable('authority_to_purchase_table'))
            ? DB::table('authority_to_purchase_table')
                ->whereIn('authority_purchase_ris_id', $risIds)
                ->pluck('authority_purchase_ris_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all()
            : [];

        // Progress for every listed RIS (not only those that already have an ATP row).
        $atpProgress = AtpRisSuppliers::progress($risIds);
        $atpSupplierBreakdown = AtpRisSuppliers::breakdown($risIds);

        $releasedRisIds = DB::table('approval_logs_table')
            ->where('approval_log_reference_type', 'RIS')
            ->whereIn('approval_log_reference_id', $risIds)
            ->where(function ($q) {
                $q->where('approval_log_approval_remarks', 'like', '%returned to Purchaser%')
                    ->orWhere('approval_log_approval_status', 'Co-signed')
                    ->orWhereIn('approval_log_level', ['Admin Return', 'Admin Co-sign']);
            })
            ->pluck('approval_log_reference_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        // Revision history (Minor Revision notes from Admin)
        $risRevisions = DB::table('ris_revision_notes_table as revisions')
            ->leftJoin('users_table as users', 'users.user_id', '=', 'revisions.ris_revision_requested_by')
            ->whereIn('revisions.ris_id', $risIds)
            ->select(
                'revisions.*',
                'users.user_full_name as revision_requested_by_name'
            )
            ->orderBy('revisions.ris_revision_created_at', 'desc')
            ->get()
            ->groupBy('ris_id');

        // Attach items, attachments, revisions, and ATP status to each RIS
        foreach ($risRecords as $ris) {
            $ris->risItems = $itemsByRis->get($ris->ris_id, collect());
            $ris->risAttachments = $attachmentsByRis->get($ris->ris_id, collect());
            $ris->risRevisions = $risRevisions->get($ris->ris_id, collect());
            $progress = $atpProgress[(int) $ris->ris_id] ?? null;
            $ris->has_atp = $progress !== null && $progress['open'] === 0;
            $ris->atp_suppliers_total = $progress['total'] ?? 0;
            $ris->atp_suppliers_open = $progress['open'] ?? 0;
            $ris->atp_supplier_breakdown = $atpSupplierBreakdown[(int) $ris->ris_id] ?? [];
            $ris->released_to_purchaser = in_array((int) $ris->ris_id, $releasedRisIds, true);
            $ris->sent_to_supply = \App\Support\SupplyHandoff::risIsSentToSupply($ris);

            $purchaserOwnsAtp = \App\Support\ProcurementPortal::PURCHASER_OWNS_ATP;
            $eligibleForAtp = empty($ris->ris_is_archived)
                && \App\Support\RisWorkflow::isEligibleForAtp($ris);

            // Active path: Purchaser creates ATP directly — no Supply handoff.
            // Legacy path: Purchaser sends approved RIS to Supply Officer first.
            $ris->can_send_to_supply = ! $purchaserOwnsAtp
                && empty($ris->has_atp)
                && $eligibleForAtp
                && \App\Support\SupplyHandoff::purchaserCanSendRis($ris);

            $ris->can_create_atp = $purchaserOwnsAtp
                && $eligibleForAtp
                && empty($ris->has_atp);
        }

        // Dashboard counts
        $risSummary = $this->risStatusSummary();
        $isAjax = $request->ajax();
        $editRisId = (int) $request->session()->get('edit_ris', 0);
        // Load create/edit form catalogs on the active RIS index so Create RIS
        // can open as a modal without a full-page ?create=1 reload.
        $loadFormDatasets = ! $isAjax && (
            ! $archiveView
            || $request->boolean('create')
            || $request->filled('replacement_request')
            || $request->filled('copy_from')
            || $request->filled('from_canvass')
            || $editRisId > 0
            || $request->session()->hasOldInput()
        );

        $availableReplacementRequests = collect();
        $replacementSourceError = null;
        if ($loadFormDatasets) {
            $availableReplacementRequests = $this->availableReplacementRequests();
            $requestedReplacementId = (int) $request->query('replacement_request', 0);
            if ($requestedReplacementId > 0) {
                $alreadyListed = $availableReplacementRequests->contains(
                    'procurement_request_id',
                    $requestedReplacementId
                );
                if (!$alreadyListed) {
                    $requested = $this->replacementSourceQuery()
                        ->where('procurement_requests_table.procurement_request_id', $requestedReplacementId)
                        ->where('procurement_requests_table.procurement_request_status', 'Approved')
                        ->whereNotExists(function ($query) {
                            $query->select(DB::raw(1))
                                ->from('requisition_issue_slip_table')
                                ->whereColumn(
                                    'requisition_issue_slip_table.ris_procurement_request_id',
                                    'procurement_requests_table.procurement_request_id'
                                );
                        })
                        ->first();

                    if ($requested) {
                        ReplacementRequestBasket::attachToRequests([$requested]);
                        $availableReplacementRequests = $availableReplacementRequests->prepend($requested);
                    } else {
                        $replacementSourceError = $this->replacementRequestUnavailableMessage($requestedReplacementId);
                    }
                }
            }
        }

        $activeSuppliers = $loadFormDatasets ? $this->activeSuppliersForRis() : collect();
        $uoms = ($loadFormDatasets && $this->uomTableExists())
            ? DB::table('uom_table')->orderByRaw('LOWER(uom_name) ASC')->orderBy('uom_name')->get()
            : collect();
        $brands = ($loadFormDatasets && $this->brandsTableExists())
            ? DB::table('brands_table')
                ->where('brand_status', 'Active')
                ->orderByRaw('LOWER(brand_name) ASC')
                ->orderBy('brand_name')
                ->get()
            : collect();
        $itemCatalog = ($loadFormDatasets && Schema::hasTable('items_table'))
            ? DB::table('items_table')
                ->where('item_status', 'Active')
                ->orderByRaw('LOWER(item_name) ASC')
                ->orderBy('item_name')
                ->get(['item_id', 'item_name'])
            : collect();
        $itemHints = $loadFormDatasets ? $this->itemBrandUnitHints() : [];

        $supplierIdsOnPage = $risRecords->getCollection()->pluck('ris_supplier_id')->filter()->unique()->values();
        $supplierNames = $this->supplierOptionsForRis(false, $supplierIdsOnPage)->keyBy('supplier_id');
        foreach ($risRecords as $ris) {
            $ris->supplier_display_name = optional($supplierNames->get($ris->ris_supplier_id ?? null))->display_name;
        }

        $risCopyPrefill = $loadFormDatasets ? $this->risCopyPrefillFromRequest($request) : null;
        $canvassPrefill = ($loadFormDatasets && $request->filled('from_canvass'))
            ? \App\Support\CanvassWorkflow::risPrefillPayload((int) $request->query('from_canvass', 0))
            : null;
        $defaultRequestedBy = $loadFormDatasets
            ? (trim((string) (Auth::user()->user_full_name ?? '')) ?: ($risCopyPrefill['requested_by'] ?? ''))
            : null;
        $defaultRequestedByDate = $loadFormDatasets
            ? ($risCopyPrefill['requested_by_date'] ?? now()->format('m/d/Y'))
            : null;
        // Always load the purchaser's signature library on full page views so
        // Create/Edit can show and auto-wire saved signatures without ?create=1.
        $savedSignatures = ! $isAjax
            ? UserSignatureLibrary::forUser((int) Auth::id())
            : collect();

        $risLineages = [];
        if ($viewRisId > 0) {
            $risLineages[$viewRisId] = DocumentLineage::forRis($viewRisId);
        }

        // Signature image blobs only for the open/edit spotlight (list paper uses typed/drawn overlays already on row).
        if (
            ($viewRisId > 0 || $editRisId > 0)
            && Schema::hasColumn('requisition_issue_slip_table', 'ris_requested_by_signature_image')
        ) {
            $spotlightIds = array_values(array_unique(array_filter([(int) $viewRisId, (int) $editRisId])));
            $images = DB::table('requisition_issue_slip_table')
                ->whereIn('ris_id', $spotlightIds)
                ->get(['ris_id', 'ris_requested_by_signature_image'])
                ->keyBy('ris_id');
            foreach ($risRecords as $ris) {
                $img = $images->get((int) $ris->ris_id);
                if ($img) {
                    $ris->ris_requested_by_signature_image = $img->ris_requested_by_signature_image;
                }
            }
        }

        return view('purchaser.ris.index', compact(
            'attentionFocus',
            'risRecords',
            'risSummary',
            'attachmentsByRis',
            'itemsByRis',
            'risHasAtp',
            'availableReplacementRequests',
            'replacementSourceError',
            'activeSuppliers',
            'uoms',
            'brands',
            'itemCatalog',
            'itemHints',
            'risCopyPrefill',
            'canvassPrefill',
            'defaultRequestedBy',
            'defaultRequestedByDate',
            'savedSignatures',
            'archiveView',
            'risLineages',
            'loadFormDatasets'
        ));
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

// =====================================================
// RIS MODULE: CREATE RIS AS DRAFT OR SUBMITTED
// =====================================================
    public function store(Request $request)
    {
        // =====================================================
        // 1. DETERMINE ACTION
        // draft = save without sending to Admin
        // submit = validate everything and send to Admin
        // =====================================================
        $saveAction = $request->input('save_action', 'draft');
        $isDraft = $saveAction === 'draft';

        $this->prefillRisFromReplacement($request);
        $this->prepareRisItemsRequest($request);


        // =====================================================
        // 2. VALIDATE BASIC RIS DATA
        // Drafts are allowed to be incomplete.
        // Submission requires the important RIS information.
        // =====================================================
        $validated = $request->validate([
            'save_action' => [
                'required',
                'in:draft,submit',
            ],

            'ris_procurement_request_id' => [
                'nullable',
                'integer',
                'exists:procurement_requests_table,procurement_request_id',
            ],

            // Form number is assigned server-side on submit — never required from the client.
            'ris_form_number' => $this->risFormNumberRules(false),

            'copied_from_ris_id' => [
                'nullable',
                'integer',
            ],

            'ris_canvass_id' => [
                'nullable',
                'integer',
            ],

            'ris_urgency' => [
                $isDraft ? 'nullable' : 'required',
                'in:'.implode(',', RisWorkflow::urgencyOptions()),
            ],

            'ris_supplier_id' => $this->activeSupplierRule(),

            'ris_purpose_description' => [
                $isDraft ? 'nullable' : 'required',
                'string',
                'max:'.\App\Support\InputLimits::PURPOSE,
            ],

            // =============================================
            // RIS ITEMS
            // =============================================
            'ris_items' => [
                'nullable',
                'array',
                'max:'.RisWorkflow::MAX_ITEMS,
            ],

            'ris_items.*.name_description' => [
                'nullable',
                'string',
                'max:'.\App\Support\InputLimits::NAME,
            ],

            'ris_items.*.supplier_id' => $this->activeSupplierRule(),

            'ris_items.*.brand_id' => array_values(array_filter([
                'nullable',
                'integer',
                Schema::hasTable('brands_table') ? 'exists:brands_table,brand_id' : null,
            ])),

            'ris_items.*.brand_ids' => ['nullable', 'array', 'max:20'],

            'ris_items.*.brand_ids.*' => array_values(array_filter([
                'integer',
                Schema::hasTable('brands_table') ? 'exists:brands_table,brand_id' : null,
            ])),

            'ris_items.*.brand_qtys' => ['nullable', 'array', 'max:20'],

            'ris_items.*.brand_qtys.*' => [
                'integer',
                'min:1',
                'max:9999999',
            ],

            'ris_items.*.supplier_ids' => ['nullable', 'array', 'max:20'],

            'ris_items.*.supplier_ids.*' => $this->activeSupplierRule(),

            'ris_items.*.uom_id' => array_values(array_filter([
                'nullable',
                'integer',
                Schema::hasTable('uom_table') ? 'exists:uom_table,uom_id' : null,
            ])),

            'ris_items.*.quantity_requested' => [
                'nullable',
                'integer',
                'min:1',
                'max:9999999',
            ],

            'ris_items.*.quantity_issued' => [
                'nullable',
                'integer',
                'min:0',
                'max:9999999',
            ],

            'ris_items.*.unit_cost' => [
                'nullable',
                'numeric',
                'min:0',
                'max:'.\App\Support\InputLimits::COST,
            ],

            // We still accept the field from the form,
            // but we DO NOT trust its value.
            // The server calculates the amount itself.
            'ris_items.*.total_amount' => [
                'nullable',
                'numeric',
                'min:0',
            ],

            // =============================================
            // REQUESTED BY
            // =============================================
            'ris_requested_by' => [
                $isDraft ? 'nullable' : 'required',
                'string',
                'max:255',
            ],

            // Browser calendar removed.
            // User enters: mm/dd/yyyy
            'ris_requested_by_date' => [
                $isDraft ? 'nullable' : 'required',
                'date_format:m/d/Y',
            ],

            'signature_data' => [
                'required',
                'string',
                'max:2000000',
            ],

            // =============================================
            // THESE ARE NOT ENTERED BY PURCHASER
            // They are completed later in the workflow.
            // =============================================
            'ris_approved_by' => [
                'nullable',
                'string',
                'max:255',
            ],

            'ris_approved_by_date' => [
                'nullable',
            ],

            'ris_issued_by' => [
                'nullable',
                'string',
                'max:255',
            ],

            'ris_issued_by_date' => [
                'nullable',
            ],

            'ris_received_by' => [
                'nullable',
                'string',
                'max:255',
            ],

            'ris_received_by_date' => [
                'nullable',
            ],

            // =============================================
            // SUPPORTING DOCUMENTS
            // Word, Excel, or PDF
            // Maximum 10 MB each
            // =============================================
            'ris_attachments' => [
                'nullable',
                'array',
                'max:10',
            ],

            'ris_attachments.*' => [
                'file',
                'mimes:doc,docx,xls,xlsx,pdf',
                'max:10240',
            ],
        ], [
            // =============================================
            // FRIENDLIER VALIDATION MESSAGES
            // =============================================
            'ris_form_number.required' =>
                'RIS number is required before submitting.',

            'ris_form_number.regex' =>
                'RIS number must follow the format RIS-YYYYMMDD-0000000.',

            'ris_form_number.unique' =>
                'This RIS number is already in use. Choose another or leave blank to assign on submit.',

            'ris_urgency.required' =>
                'Please choose whether this procurement is Urgent or Non-Urgent.',

            'ris_urgency.in' =>
                'Urgency must be Urgent or Non-Urgent.',

            'ris_purpose_description.required' =>
                'Purpose is required before submitting.',

            'ris_requested_by.required' =>
                'Requested By is required before submitting.',

            'ris_requested_by_date.required' =>
                'Requested By date is required before submitting.',

            'ris_requested_by_date.date_format' =>
                'Requested By date must use mm/dd/yyyy format.',

            'signature_data.required' =>
                'Please sign the RIS before saving.',

            'ris_items.*.quantity_requested.integer' =>
                'Quantity Requested must be a whole number.',

            'ris_items.*.quantity_requested.min' =>
                'Quantity Requested must be at least 1.',

            'ris_items.*.quantity_issued.integer' =>
                'Quantity Issued must be a whole number.',

            'ris_items.*.quantity_issued.min' =>
                'Quantity Issued cannot be negative.',

            'ris_items.*.unit_cost.numeric' =>
                'Unit Cost must be a valid number.',

            'ris_items.*.unit_cost.min' =>
                'Unit Cost cannot be negative.',

            'ris_items.*.quantity_requested.max' =>
                'Quantity Requested can be up to 7 digits only.',

            'ris_items.*.quantity_issued.max' =>
                'Quantity Issued can be up to 7 digits only.',

            'ris_items.*.unit_cost.max' =>
                'Unit Cost can be up to 7 digits only.',

            'ris_attachments.max' =>
                'You may upload up to 10 Canvass files per RIS.',

            'ris_attachments.*.mimes' =>
                'Supporting documents must be a Word, Excel, or PDF file.',

            'ris_attachments.*.max' =>
                'Each supporting document must not exceed 10 MB.',
        ]);


        // =====================================================
        // 3. REMOVE COMPLETELY EMPTY ITEM ROWS
        // =====================================================
        $items = collect($validated['ris_items'] ?? [])
            ->filter(function ($item) {

                return filled($item['name_description'] ?? null)
                    || filled($item['quantity_requested'] ?? null)
                    || filled($item['quantity_issued'] ?? null)
                    || filled($item['unit_cost'] ?? null)
                    || filled($item['uom_id'] ?? null)
                    || filled($item['brand_id'] ?? null)
                    || ! empty($item['brand_ids'] ?? null)
                    || filled($item['supplier_id'] ?? null)
                    || ! empty($item['supplier_ids'] ?? null);

            })
            ->values();

        $splitOverflow = $this->risItemSplitOverflowMessage($items);
        if ($splitOverflow) {
            return back()->withInput()->with('error', $splitOverflow);
        }

        $duplicateSupplier = $this->risDuplicateSupplierMessage($items);
        if ($duplicateSupplier) {
            return back()->withInput()->with('error', $duplicateSupplier);
        }


        // =====================================================
        // 4. STRICT ITEM VALIDATION WHEN SUBMITTING
        // =====================================================
        if (!$isDraft) {

            if ($items->isEmpty()) {
                return back()
                    ->withInput()
                    ->with(
                        'error',
                        'Please add at least one RIS item before submitting.'
                    );
            }

            // First process: Issued qty is locked until revision.
            $submitError = $this->validateRisItemsForSubmit($items, false);
            if ($submitError) {
                return back()->withInput()->with('error', $submitError);
            }

            if (! $this->risHasSupportingDocument(0, $request->file('ris_attachments', []))) {
                return back()
                    ->withInput()
                    ->with('error', 'Please attach a supporting document (Word, Excel, or PDF) before submitting to Administrator.');
            }
        }

        // Purchaser cannot set Issued on create — only during revision.
        $items = $items->map(function ($item) {
            $item['quantity_issued'] = null;

            return $item;
        })->values();


        // =====================================================
        // 5. CONVERT mm/dd/yyyy TO MYSQL DATE
        //
        // Example:
        // 07/25/2026 becomes 2026-07-25
        // =====================================================
        $requestedByDate = null;

        if (!empty($validated['ris_requested_by_date'])) {

            $requestedByDate = \Carbon\Carbon::createFromFormat(
                'm/d/Y',
                $validated['ris_requested_by_date']
            )->format('Y-m-d');
        }

        $requestedByImage = RisWorkflow::normalizeDrawnSignature($validated['signature_data'] ?? null);
        if (!$requestedByImage) {
            return back()
                ->withInput()
                ->with('error', 'Please sign the RIS before saving.');
        }


        // =====================================================
        // 6. VALIDATE REPLACEMENT REQUEST SOURCE
        // =====================================================
        $procurementRequestId =
            $validated['ris_procurement_request_id'] ?? null;

        if ($procurementRequestId) {

            $replacementRequest =
                DB::table('procurement_requests_table')
                    ->where(
                        'procurement_request_id',
                        $procurementRequestId
                    )
                    ->first();

            if (
                !$replacementRequest
                || $replacementRequest->procurement_request_status
                    !== 'Approved'
            ) {

                return back()
                    ->withInput()
                    ->with(
                        'error',
                        'Only approved replacement requests can be used to create an RIS.'
                    );
            }


            // Prevent duplicate RIS from the same replacement request
            $existingRis =
                DB::table('requisition_issue_slip_table')
                    ->where(
                        'ris_procurement_request_id',
                        $procurementRequestId
                    )
                    ->exists();

            if ($existingRis) {

                return back()
                    ->withInput()
                    ->with(
                        'error',
                        'This replacement request already has an RIS.'
                    );
            }
        }


        // =====================================================
        // 7. SAVE RIS
        // =====================================================
        return DB::transaction(function () use (
            $request,
            $validated,
            $items,
            $isDraft,
            $procurementRequestId,
            $requestedByDate,
            $requestedByImage
        ) {

            $source = $procurementRequestId
                ? $this->replacementSourceForRis($procurementRequestId)
                : null;

            $firstItem = $items->first();
            $manualTitle = $source
                ? RisWorkflow::equipmentLabel($source)
                : trim((string) (($firstItem['name_description'] ?? '') ?: ($validated['ris_purpose_description'] ?? '')));
            if ($manualTitle !== '') {
                $manualTitle = mb_substr($manualTitle, 0, 255);
            } else {
                $manualTitle = null;
            }

            // System-assigned on submit only — ignore any client-posted No. (multi-purchaser safe).
            $formNumber = $isDraft ? null : RisWorkflow::allocateFormNumberOnSubmit();
            $copiedFromRisId = $this->resolveOwnedDraftCopiedFromId(
                isset($validated['copied_from_ris_id']) ? (int) $validated['copied_from_ris_id'] : null
            );

            $risPayload = [
                'ris_procurement_request_id' => $procurementRequestId,
                'ris_form_number' => $formNumber,
                'ris_supplier_id' => null,
                'ris_purpose_description' => $validated['ris_purpose_description'] ?? null,
                'ris_status' => $isDraft ? 'Draft' : 'Submitted',
                'ris_requested_by_signature' => RisWorkflow::resolvePrintedRequesterName(
                    $validated['ris_requested_by'] ?? null
                ) ?: null,
                'ris_requested_by_date' => $requestedByDate,
                'ris_approved_by_signature' => null,
                'ris_approved_by_date' => null,
                'ris_issued_by_signature' => null,
                'ris_issued_by_date' => null,
                'ris_received_by_signature' => null,
                'ris_received_by_date' => null,
                'ris_submitted_by' => $isDraft ? null : Auth::id(),
                'ris_submitted_at' => $isDraft ? null : now(),
                'ris_created_at' => now(),
                'ris_updated_at' => now(),
            ];

            if (Schema::hasColumn('requisition_issue_slip_table', 'ris_request_type')) {
                $risPayload['ris_request_type'] = RisWorkflow::requestType(
                    $procurementRequestId ? (int) $procurementRequestId : null
                );
            }

            if (Schema::hasColumn('requisition_issue_slip_table', 'ris_urgency')) {
                $risPayload['ris_urgency'] = RisWorkflow::normalizeUrgency(
                    $validated['ris_urgency'] ?? RisWorkflow::URGENCY_NON_URGENT
                );
            }

            if (Schema::hasColumn('requisition_issue_slip_table', 'ris_manual_title')) {
                $risPayload['ris_manual_title'] = $manualTitle;
            }

            if (Schema::hasColumn('requisition_issue_slip_table', 'ris_created_by')) {
                $risPayload['ris_created_by'] = Auth::id();
            }

            if (Schema::hasColumn('requisition_issue_slip_table', 'ris_requested_by_signature_image')) {
                $risPayload['ris_requested_by_signature_image'] = $requestedByImage;
            }

            if (
                $copiedFromRisId
                && Schema::hasColumn('requisition_issue_slip_table', 'ris_copied_from_id')
            ) {
                $risPayload['ris_copied_from_id'] = $copiedFromRisId;
            }

            if (Schema::hasColumn('requisition_issue_slip_table', 'ris_request_no')) {
                $risPayload['ris_request_no'] = \App\Support\ProcurementRequestNumber::allocate();
            }

            $sourceCanvassId = ! empty($validated['ris_canvass_id']) ? (int) $validated['ris_canvass_id'] : null;
            if ($sourceCanvassId && Schema::hasColumn('requisition_issue_slip_table', 'ris_canvass_id')) {
                $risPayload['ris_canvass_id'] = $sourceCanvassId;
            }

            $risId = DB::table('requisition_issue_slip_table')->insertGetId($risPayload);

            // Link & lock source Canvass as Converted to RIS and carry over supporting files.
            if ($sourceCanvassId && \App\Support\CanvassWorkflow::tablesExist()) {
                DB::table('canvass_table')
                    ->where('canvass_id', $sourceCanvassId)
                    ->whereNull('canvass_ris_id')
                    ->update([
                        'canvass_ris_id' => (int) $risId,
                        'canvass_status' => \App\Support\CanvassWorkflow::STATUS_CONVERTED,
                        'canvass_updated_at' => now(),
                    ]);

                if (
                    Schema::hasTable('canvass_attachments_table')
                    && Schema::hasTable('ris_attachments_table')
                ) {
                    $canvassFiles = DB::table('canvass_attachments_table')
                        ->where('canvass_id', $sourceCanvassId)
                        ->get();
                    foreach ($canvassFiles as $cf) {
                        DB::table('ris_attachments_table')->insert([
                            'ris_id' => (int) $risId,
                            'ris_attachment_original_name' => $cf->canvass_attachment_original_name,
                            'ris_attachment_path' => $cf->canvass_attachment_stored_path,
                            'ris_attachment_mime_type' => $cf->canvass_attachment_mime_type,
                            'ris_attachment_size' => (int) ($cf->canvass_attachment_size ?? 0),
                            'ris_attachment_uploaded_by' => $cf->canvass_attachment_uploaded_by ?? Auth::id(),
                            'ris_attachment_created_at' => now(),
                        ]);
                    }
                }
            }

            RisWorkflow::storeRequestedBySignature((int) $risId, (string) $requestedByImage);


            // =====================================================
            // 8. SAVE RIS ITEMS
            // =====================================================
            $itemRows = [];
            foreach ($items as $item) {
                $itemRows[] = $this->risItemPayload($risId, $item);
            }
            if ($itemRows !== []) {
                DB::table('requisition_issue_slip_items_table')->insert($itemRows);
            }


            // =====================================================
            // 9. SAVE SUPPORTING DOCUMENTS
            // =====================================================
            $this->storeCanvasAttachments(
                (int) $risId,
                $request->file('ris_attachments', [])
            );


            if ($isDraft) {
                $this->notifyPurchaserDraft((int) $risId);
            } else {
                $reviewerId = ReviewerAssignment::resolve($request, WorkflowNotifier::ROLE_SCHOOL_ADMIN);
                if (Schema::hasColumn('requisition_issue_slip_table', 'ris_assigned_reviewer_id')) {
                    DB::table('requisition_issue_slip_table')
                        ->where('ris_id', $risId)
                        ->update(['ris_assigned_reviewer_id' => $reviewerId]);
                }

                $savedRis = (object) [
                    'ris_id' => (int) $risId,
                    'ris_copied_from_id' => $copiedFromRisId,
                    'ris_form_number' => $formNumber,
                ];
                $this->deleteCopiedSourceDraftIfNeeded($savedRis);

                DocumentWorkflowService::notifySubmitted(
                    WorkflowNotifier::ROLE_SCHOOL_ADMIN,
                    'New RIS submitted',
                    RisWorkflow::formNumber($formNumber) . ' was submitted for School Administrator review.',
                    'ris_submitted',
                    'RIS',
                    (int) $risId,
                    '/school-admin/procurement-review',
                    $reviewerId
                );
            }

            $success = $isDraft
                ? ProcurementDraftLabel::flashSaved('RIS')
                : 'RIS submitted to Administrator successfully.';
            if ($procurementRequestId) {
                $success = $isDraft
                    ? 'RIS created (in preparation) from replacement request #' . $procurementRequestId . '.'
                    : 'RIS from replacement request #' . $procurementRequestId . ' was submitted to Administrator.';
            }

            return redirect()
                ->route(ProcurementPortal::routeName('ris.index'))
                ->with('success', $success);
        });
    }

// =====================================================
    // RIS PRINT / PREVIEW
    // Used by Purchaser, Admin, and President
    // =====================================================

    public function print($risId)
    {
        // =====================================================
        // GET RIS RECORD
        // =====================================================

        $ris = DB::table('requisition_issue_slip_table')
            ->where('ris_id', $risId)
            ->first();

        abort_if(!$ris, 404, 'RIS not found.');
        PurchaserDocumentAccess::assertOwns($ris, 'ris');

        $presidentName = null;

        if (
            !empty($ris->ris_approved_by_signature) &&
            strpos($ris->ris_approved_by_signature, 'data:image') === 0
        ) {
            // Try to get President name from approval logs
            try {
                $presidentApproval = DB::table('approval_logs_table')
                    ->leftJoin('users_table', 'approval_logs_table.approval_log_approved_by', '=', 'users_table.user_id')
                    ->where('approval_logs_table.approval_log_reference_type', 'RIS')
                    ->where('approval_logs_table.approval_log_reference_id', (int) $risId)
                    ->where('approval_logs_table.approval_log_level', 'President')
                    ->where('approval_logs_table.approval_log_approval_status', 'Approved')
                    ->select('users_table.user_full_name')
                    ->first();

                if ($presidentApproval && !empty($presidentApproval->user_full_name)) {
                    $presidentName = $presidentApproval->user_full_name;
                }
            } catch (\Throwable $e) {
                $presidentName = null;
            }
        }


        // =====================================================
        // RETURN RIS PRINT VIEW
        // =====================================================

        $risItems = $this->risItemsWithLookups([$risId])->values();

        return view('purchaser.ris.print', [
            'ris' => $ris,
            'risItems' => $risItems,
            'presidentName' => $presidentName,
        ]);
    }

    public function exportBlankExcel(RisFormExporter $exporter)
    {
        return $exporter->downloadExcel();
    }

    public function exportBlankWord(RisFormExporter $exporter)
    {
        return $exporter->downloadWord();
    }

    public function exportExcel($risId, RisFormExporter $exporter)
    {
        $ris = DB::table('requisition_issue_slip_table')->where('ris_id', $risId)->first();
        abort_if(!$ris, 404);
        PurchaserDocumentAccess::assertOwns($ris, 'ris');
        $items = $this->risItemsWithLookups([$risId])->values();

        return $exporter->downloadExcel($ris, $items);
    }

    public function exportWord($risId, RisFormExporter $exporter)
    {
        $ris = DB::table('requisition_issue_slip_table')->where('ris_id', $risId)->first();
        abort_if(!$ris, 404);
        PurchaserDocumentAccess::assertOwns($ris, 'ris');
        $items = $this->risItemsWithLookups([$risId])->values();

        return $exporter->downloadWord($ris, $items);
    }
// =====================================================
// RIS MODULE: UPDATE DRAFT OR MINOR REVISION RIS
// =====================================================
public function update(Request $request, $risId)
{
    $ris = DB::table('requisition_issue_slip_table')
        ->where('ris_id', $risId)
        ->first();

    abort_if(!$ris, 404);
    PurchaserDocumentAccess::assertOwns($ris, 'ris');


    // =====================================================
    // ONLY DRAFT / FOR-REVISION STATUSES CAN BE EDITED
    // =====================================================
    if (! RisWorkflow::isPurchaserEditable($ris)) {
        return back()->with(
            'error',
            'This RIS can no longer be edited.'
        );
    }


    // =====================================================
    // DETERMINE ACTION
    // =====================================================
    $saveAction =
        $request->input('save_action', 'save');

    $isSaveOnly =
        $saveAction === 'save';

    $this->lockReplacementLines(
        $request,
        $this->replacementSourceForRis($ris->ris_procurement_request_id ?? null)
    );
    $this->prepareRisItemsRequest($request);


    // =====================================================
    // VALIDATE
    // =====================================================
    try {
        $validated = $request->validate([

        'save_action' => [
            'required',
            'in:save,submit,resubmit',
        ],

        'ris_form_number' => $this->risFormNumberRules(false, $risId),

        'ris_urgency' => [
            $isSaveOnly ? 'nullable' : 'required',
            'in:'.implode(',', RisWorkflow::urgencyOptions()),
        ],

        'ris_supplier_id' => $this->activeSupplierRule(),

        'ris_purpose_description' => [
            $isSaveOnly ? 'nullable' : 'required',
            'string',
            'max:'.\App\Support\InputLimits::PURPOSE,
        ],


        // =============================================
        // ITEMS
        // =============================================
        'ris_items' => [
            'nullable',
            'array',
            'max:'.RisWorkflow::MAX_ITEMS,
        ],

        'ris_items.*.name_description' => [
            'nullable',
            'string',
            'max:'.\App\Support\InputLimits::NAME,
        ],

        'ris_items.*.supplier_id' => $this->activeSupplierRule(),

        'ris_items.*.brand_id' => array_values(array_filter([
            'nullable',
            'integer',
            Schema::hasTable('brands_table') ? 'exists:brands_table,brand_id' : null,
        ])),

        'ris_items.*.brand_ids' => ['nullable', 'array', 'max:20'],

        'ris_items.*.brand_ids.*' => array_values(array_filter([
            'integer',
            Schema::hasTable('brands_table') ? 'exists:brands_table,brand_id' : null,
        ])),

        'ris_items.*.brand_qtys' => ['nullable', 'array', 'max:20'],

        'ris_items.*.brand_qtys.*' => [
            'integer',
            'min:1',
            'max:9999999',
        ],

        'ris_items.*.supplier_ids' => ['nullable', 'array', 'max:20'],

        'ris_items.*.supplier_ids.*' => $this->activeSupplierRule(),

        'ris_items.*.uom_id' => array_values(array_filter([
            'nullable',
            'integer',
            Schema::hasTable('uom_table') ? 'exists:uom_table,uom_id' : null,
        ])),

        'ris_items.*.ris_item_id' => [
            'nullable',
            'integer',
        ],

        'ris_items.*.quantity_requested' => [
            'nullable',
            'integer',
            'min:1',
            'max:9999999',
        ],

        'ris_items.*.quantity_issued' => [
            'nullable',
            'integer',
            'min:0',
            'max:9999999',
        ],

        'ris_items.*.unit_cost' => [
            'nullable',
            'numeric',
            'min:0',
            'max:'.\App\Support\InputLimits::COST,
        ],

        'ris_items.*.total_amount' => [
            'nullable',
            'numeric',
            'min:0',
        ],


        // =============================================
        // REQUESTED BY
        // =============================================
        'ris_requested_by' => [
            $isSaveOnly ? 'nullable' : 'required',
            'string',
            'max:255',
        ],

        'ris_requested_by_date' => [
            $isSaveOnly ? 'nullable' : 'required',
            'date_format:m/d/Y',
        ],

        'signature_data' => [
            'nullable',
            'string',
            'max:2000000',
        ],


        // =============================================
        // ATTACHMENTS
        // =============================================
        'ris_attachments' => [
            'nullable',
            'array',
            'max:10',
        ],

        'ris_attachments.*' => [
            'file',
            'mimes:doc,docx,xls,xlsx,pdf',
            'max:10240',
        ],

    ], [

        'ris_form_number.required' =>
            'RIS number is required before submitting.',

        'ris_form_number.regex' =>
            'RIS number must follow the format RIS-YYYYMMDD-0000000.',

        'ris_form_number.unique' =>
            'This RIS number is already in use. Choose another or leave blank to assign on submit.',

        'ris_urgency.required' =>
            'Please choose whether this procurement is Urgent or Non-Urgent.',

        'ris_urgency.in' =>
            'Urgency must be Urgent or Non-Urgent.',

        'ris_purpose_description.required' =>
            'Purpose is required before submitting.',

        'ris_requested_by.required' =>
            'Requested By is required before submitting.',

        'ris_requested_by_date.required' =>
            'Requested By date is required before submitting.',

        'ris_requested_by_date.date_format' =>
            'Requested By date must use mm/dd/yyyy format.',

        'ris_items.*.quantity_requested.min' =>
            'Quantity Requested must be at least 1.',

        'ris_items.*.quantity_issued.min' =>
            'Quantity Issued cannot be negative.',

        'ris_items.*.unit_cost.min' =>
            'Unit Cost cannot be negative.',

        'ris_items.*.quantity_requested.max' =>
            'Quantity Requested can be up to 7 digits only.',

        'ris_items.*.quantity_issued.max' =>
            'Quantity Issued can be up to 7 digits only.',

        'ris_items.*.unit_cost.max' =>
            'Unit Cost can be up to 7 digits only.',

        'ris_attachments.max' =>
            'You may upload up to 10 Canvass files per RIS.',

        'ris_attachments.*.mimes' =>
            'Supporting documents must be a Word, Excel, or PDF file.',

        'ris_attachments.*.max' =>
            'Each supporting document must not exceed 10 MB.',
    ]);
    } catch (ValidationException $e) {
        session()->flash('edit_ris', (int) $risId);
        throw $e;
    }


    // =====================================================
    // REMOVE COMPLETELY EMPTY ITEM ROWS
    // =====================================================
    $items = collect($validated['ris_items'] ?? [])
        ->filter(function ($item) {

            return filled($item['name_description'] ?? null)
                || filled($item['quantity_requested'] ?? null)
                || filled($item['quantity_issued'] ?? null)
                || filled($item['unit_cost'] ?? null)
                || filled($item['uom_id'] ?? null)
                || filled($item['brand_id'] ?? null)
                || ! empty($item['brand_ids'] ?? null)
                || filled($item['supplier_id'] ?? null)
                || ! empty($item['supplier_ids'] ?? null);

        })
            ->values();

        if (in_array((string) ($ris->ris_status ?? ''), [
            RisWorkflow::MINOR_REVISION,
            RisWorkflow::PRESIDENT_REVISION,
        ], true)) {
            $items = $this->restoreRevisionLockedFields((int) $risId, $items);
        }

        $splitOverflow = $this->risItemSplitOverflowMessage($items);
    if ($splitOverflow) {
        return $this->backWithEditRisError($risId, $splitOverflow);
    }

    $duplicateSupplier = $this->risDuplicateSupplierMessage($items);
    if ($duplicateSupplier) {
        return $this->backWithEditRisError($risId, $duplicateSupplier);
    }


    // =====================================================
    // STRICT VALIDATION WHEN SUBMITTING / RESUBMITTING
    // =====================================================
    $isRevisionEdit = in_array((string) ($ris->ris_status ?? ''), [
        RisWorkflow::MINOR_REVISION,
        RisWorkflow::PRESIDENT_REVISION,
    ], true);

    // First process (Draft): Issued stays empty. Revision may set Issued.
    if (! $isRevisionEdit) {
        $items = $items->map(function ($item) {
            $item['quantity_issued'] = null;

            return $item;
        })->values();
    }

    $blockedSubmitMessage = null;
    if (!$isSaveOnly) {

        if ($items->isEmpty()) {
            $blockedSubmitMessage = 'Please add at least one RIS item before submitting.';
        } else {
            $submitError = $this->validateRisItemsForSubmit($items, $isRevisionEdit);
            if ($submitError) {
                $blockedSubmitMessage = $submitError;
            }
        }

        if (! $blockedSubmitMessage) {
            $incomingSignature = RisWorkflow::normalizeDrawnSignature($validated['signature_data'] ?? null);
            if (! $incomingSignature && ! $this->risHasRequestedBySignature($ris)) {
                $blockedSubmitMessage = 'Please sign the RIS before submitting to Administrator.';
            }
        }

        if (! $blockedSubmitMessage && ! $this->risHasSupportingDocument((int) $risId, $request->file('ris_attachments', []))) {
            $blockedSubmitMessage = 'Please attach a supporting document (Word, Excel, or PDF) before submitting to Administrator.';
        }

        // Keep the purchaser's edits (brand, unit, etc.) even when submit is blocked.
        if ($blockedSubmitMessage) {
            $saveAction = 'save';
            $isSaveOnly = true;
        }
    }


    // =====================================================
    // MAKE SURE ACTION MATCHES CURRENT STATUS
    // =====================================================
    if (
        $saveAction === 'submit'
        && $ris->ris_status !== 'Draft'
    ) {
        return back()->with(
            'error',
            'Only an RIS in preparation can be submitted.'
        );
    }


    if (
        $saveAction === 'resubmit'
        && ! in_array($ris->ris_status, [RisWorkflow::MINOR_REVISION, RisWorkflow::PRESIDENT_REVISION], true)
    ) {
        return back()->with(
            'error',
            'Only an RIS under For revision can be resubmitted.'
        );
    }


    // =====================================================
    // CONVERT REQUESTED DATE
    // =====================================================
    $requestedByDate = null;

    if (!empty($validated['ris_requested_by_date'])) {

        $requestedByDate =
            \Carbon\Carbon::createFromFormat(
                'm/d/Y',
                $validated['ris_requested_by_date']
            )->format('Y-m-d');
    }


    // =====================================================
    // UPDATE
    // =====================================================
    return DB::transaction(function () use (
        $request,
        $validated,
        $items,
        $ris,
        $risId,
        $saveAction,
        $requestedByDate,
        $blockedSubmitMessage
    ) {

        $newStatus =
            $ris->ris_status;


        if ($saveAction === 'submit') {

            $newStatus = 'Submitted';

        } elseif ($saveAction === 'resubmit') {

            $newStatus = 'Resubmitted';
        }


        // =================================================
        // IMPORTANT:
        // Approved By, Issued By and Received By are
        // intentionally NOT updated here.
        //
        // Existing values stay untouched.
        // =================================================
        // System-assigned on submit only — drafts stay null; resubmit keeps existing No.
        $formNumber = $ris->ris_form_number;
        if ($saveAction === 'save' && RisWorkflow::isPurchaserEditable($ris)) {
            $formNumber = null;
        } elseif ($saveAction === 'submit') {
            $formNumber = RisWorkflow::allocateFormNumberOnSubmit();
        } elseif ($saveAction === 'resubmit') {
            $formNumber = $ris->ris_form_number ?: RisWorkflow::allocateFormNumberOnSubmit();
        }

        $updateData = [

            'ris_form_number' =>
                $formNumber,

            'ris_supplier_id' => null,

            'ris_purpose_description' =>
                $validated['ris_purpose_description'] ?? null,

            'ris_status' =>
                $newStatus,

            'ris_requested_by_signature' => RisWorkflow::resolvePrintedRequesterName(
                $validated['ris_requested_by'] ?? null
            ) ?: null,

            'ris_requested_by_date' =>
                $requestedByDate,

            'ris_updated_at' =>
                now(),
        ];

        if (Schema::hasColumn('requisition_issue_slip_table', 'ris_urgency')) {
            $updateData['ris_urgency'] = RisWorkflow::normalizeUrgency(
                $validated['ris_urgency'] ?? RisWorkflow::URGENCY_NON_URGENT
            );
        }
        $requestedByImage = RisWorkflow::normalizeDrawnSignature($validated['signature_data'] ?? null);
        if ($requestedByImage && Schema::hasColumn('requisition_issue_slip_table', 'ris_requested_by_signature_image')) {
            $updateData['ris_requested_by_signature_image'] = $requestedByImage;
        }


        // =================================================
        // SUBMISSION TRACKING
        // =================================================
        $reviewerId = null;
        if (
            in_array(
                $saveAction,
                ['submit', 'resubmit'],
                true
            )
        ) {

            $updateData['ris_submitted_by'] =
                Auth::id();

            $updateData['ris_submitted_at'] =
                now();

            try {
                $reviewerId = ReviewerAssignment::resolve($request, WorkflowNotifier::ROLE_SCHOOL_ADMIN);
            } catch (ValidationException $e) {
                return $this->backWithEditRisError(
                    $risId,
                    'Please select a School Administrator before submitting.'
                );
            }
            if (Schema::hasColumn('requisition_issue_slip_table', 'ris_assigned_reviewer_id')) {
                $updateData['ris_assigned_reviewer_id'] = $reviewerId;
            }
        }


        DB::table('requisition_issue_slip_table')
            ->where('ris_id', $risId)
            ->update($updateData);

        if ($requestedByImage) {
            RisWorkflow::storeRequestedBySignature((int) $risId, $requestedByImage);
        }


        // =================================================
        // REPLACE CURRENT ITEMS
        // =================================================
        DB::table('requisition_issue_slip_items_table')
            ->where('ris_id', $risId)
            ->delete();


        $itemRows = [];
        foreach ($items as $item) {
            $itemRows[] = $this->risItemPayload($risId, $item);
        }
        if ($itemRows !== []) {
            DB::table('requisition_issue_slip_items_table')->insert($itemRows);
        }


        // Append new Canvass files; existing attachments stay on the RIS.
        $this->storeCanvasAttachments(
            (int) $risId,
            $request->file('ris_attachments', [])
        );


        $message = match ($saveAction) {

            'submit' =>
                'RIS updated and submitted to Administrator.',

            'resubmit' =>
                'RIS corrections saved and resubmitted to Administrator.',

            default =>
                'RIS changes saved successfully.',
        };

        if ($saveAction === 'save' && $newStatus === 'Draft') {
            $this->notifyPurchaserDraft((int) $risId);
        }

        if (in_array($saveAction, ['submit', 'resubmit'], true)) {
            if ($saveAction === 'submit') {
                $ris->ris_form_number = $formNumber;
                $this->deleteCopiedSourceDraftIfNeeded($ris);
            }

            DocumentWorkflowService::notifySubmitted(
                WorkflowNotifier::ROLE_SCHOOL_ADMIN,
                $saveAction === 'resubmit' ? 'RIS resubmitted' : 'New RIS submitted',
                RisWorkflow::formNumber($formNumber ?: $ris) . ' was submitted for School Administrator review.',
                'ris_submitted',
                'RIS',
                (int) $risId,
                '/school-admin/procurement-review',
                $reviewerId
            );
        }

        if ($blockedSubmitMessage) {
            return $this->backWithEditRisError($risId, $blockedSubmitMessage);
        }

        return redirect()
            ->route(ProcurementPortal::routeName('ris.index'))
            ->with('success', $message);
    });
}

// =====================================================
// RIS MODULE: SUBMIT DRAFT / RESUBMIT MINOR REVISION TO ADMIN
// =====================================================
public function submit($risId)
{
    return $this->submitOrResubmit($risId, 'submit');
}

public function resubmit($risId)
{
    return $this->submitOrResubmit($risId, 'resubmit');
}

protected function submitOrResubmit($risId, string $mode = 'submit')
{
    $isResubmit = $mode === 'resubmit';
    $reviewerId = ReviewerAssignment::resolve(request(), WorkflowNotifier::ROLE_SCHOOL_ADMIN);

    return DB::transaction(function () use ($risId, $reviewerId, $isResubmit) {

        // =================================================
        // GET AND LOCK RIS
        // =================================================
        $ris = DB::table('requisition_issue_slip_table')
            ->where('ris_id', $risId)
            ->lockForUpdate()
            ->first();

        abort_if(!$ris, 404);
        PurchaserDocumentAccess::assertOwns($ris, 'ris');


        // =================================================
        // STATUS GATE
        // =================================================
        if ($isResubmit) {
            if (! in_array($ris->ris_status, [RisWorkflow::MINOR_REVISION, RisWorkflow::PRESIDENT_REVISION], true)) {
                return back()->with(
                    'error',
                    'Only an RIS under For revision can be resubmitted.'
                );
            }
        } elseif ($ris->ris_status !== 'Draft') {
            return back()->with(
                'error',
                'Only RIS records in preparation can be submitted.'
            );
        }


        // =================================================
        // PURPOSE REQUIRED
        // =================================================
        if (blank($ris->ris_purpose_description)) {
            return $this->backWithEditRisError(
                $risId,
                'RIS purpose is required before ' . ($isResubmit ? 'resubmitting.' : 'submitting.')
            );
        }


        // =================================================
        // REQUESTED BY NAME + SIGNATURE REQUIRED
        // =================================================
        $requestedByName = trim((string) ($ris->ris_requested_by_signature ?? ''));
        if ($requestedByName === '' || str_starts_with($requestedByName, 'data:image')) {
            return $this->backWithEditRisError(
                $risId,
                'Requested By is required before ' . ($isResubmit ? 'resubmitting.' : 'submitting.')
            );
        }

        $incomingSignature = RisWorkflow::normalizeDrawnSignature((string) request()->input('signature_data', ''));
        if ($incomingSignature) {
            if (Schema::hasColumn('requisition_issue_slip_table', 'ris_requested_by_signature_image')) {
                DB::table('requisition_issue_slip_table')
                    ->where('ris_id', $risId)
                    ->update(['ris_requested_by_signature_image' => $incomingSignature]);
                $ris->ris_requested_by_signature_image = $incomingSignature;
            }
            RisWorkflow::storeRequestedBySignature((int) $risId, $incomingSignature);
        }

        if (! $this->risHasRequestedBySignature($ris)) {
            return back()->with(
                'error',
                'Please sign the RIS before ' . ($isResubmit ? 'resubmitting to Administrator.' : 'submitting to Administrator.')
            );
        }


        // =================================================
        // REQUESTED DATE REQUIRED
        // =================================================
        if (blank($ris->ris_requested_by_date)) {
            return $this->backWithEditRisError(
                $risId,
                'Requested By date is required before ' . ($isResubmit ? 'resubmitting.' : 'submitting.')
            );
        }


        // =================================================
        // GET ALL RIS ITEMS
        // =================================================
        $items = DB::table(
            'requisition_issue_slip_items_table'
        )
            ->where('ris_id', $risId)
            ->orderBy('ris_item_id')
            ->get();


        // =================================================
        // AT LEAST ONE ITEM REQUIRED
        // =================================================
        if ($items->isEmpty()) {
            return $this->backWithEditRisError(
                $risId,
                'Please add at least one RIS item before ' . ($isResubmit ? 'resubmitting.' : 'submitting.')
            );
        }

        $duplicateSupplier = $this->risDuplicateSupplierMessage($items);
        if ($duplicateSupplier) {
            return $this->backWithEditRisError($risId, $duplicateSupplier);
        }

        $submitError = $this->validateRisItemsForSubmit($items, $isResubmit);
        if ($submitError) {
            return $this->backWithEditRisError($risId, $submitError);
        }

        if (! $this->risHasSupportingDocument((int) $risId)) {
            return $this->backWithEditRisError(
                $risId,
                'Please attach a supporting document (Word, Excel, or PDF) before ' . ($isResubmit ? 'resubmitting to Administrator.' : 'submitting to Administrator.')
            );
        }


        // =================================================
        // VALIDATE EVERY ITEM AMOUNT + RECALCULATE
        // =================================================
        foreach ($items as $index => $item) {

            $rowNumber = $index + 1;

            // =============================================
            // QUANTITY ISSUED CANNOT BE NEGATIVE
            // =============================================
            if (
                $item->ris_quantity_issued !== null
                && (int) $item->ris_quantity_issued < 0
            ) {
                return $this->backWithEditRisError(
                    $risId,
                    "Item {$rowNumber} has an invalid Quantity Issued."
                );
            }


            // =============================================
            // UNIT COST CANNOT BE NEGATIVE
            // =============================================
            if (
                $item->ris_unit_cost !== null
                && (float) $item->ris_unit_cost < 0
            ) {
                return $this->backWithEditRisError(
                    $risId,
                    "Item {$rowNumber} has an invalid Unit Cost."
                );
            }


            // =============================================
            // RECALCULATE AMOUNT
            // Never trust a manually supplied amount.
            // Before Admin fills Quantity Issued, amount is
            // based on Quantity Requested (same as risItemPayload).
            // =============================================
            $quantityIssued = (int) ($item->ris_quantity_issued ?? 0);
            $quantityRequested = (int) ($item->ris_quantity_requested ?? 0);
            $unitCost = (float) ($item->ris_unit_cost ?? 0);
            $amountBasis = $quantityIssued > 0 ? $quantityIssued : $quantityRequested;
            $correctAmount = round($amountBasis * $unitCost, 2);

            DB::table('requisition_issue_slip_items_table')
                ->where('ris_item_id', $item->ris_item_id)
                ->update([
                    'ris_total_amount' => $correctAmount,
                ]);
        }


        // =================================================
        // EVERYTHING IS VALID — SEND TO ADMIN
        // =================================================
        if ($isResubmit) {
            $formNumber = $ris->ris_form_number ?: RisWorkflow::allocateFormNumberOnSubmit();
            $newStatus = 'Resubmitted';
            $notifyTitle = 'RIS resubmitted';
            $notifyBody = RisWorkflow::formNumber($formNumber) . ' was resubmitted for Administrator review.';
            $successMessage = 'RIS corrections resubmitted to Administrator successfully.';
        } else {
            $formNumber = RisWorkflow::allocateFormNumberOnSubmit();
            $newStatus = 'Submitted';
            $notifyTitle = 'New RIS submitted';
            $notifyBody = RisWorkflow::formNumber($formNumber) . ' was submitted for School Administrator review.';
            $successMessage = 'RIS submitted to Administrator successfully.';
        }

        $risSubmitUpdate = [
            'ris_status' => $newStatus,
            'ris_form_number' => $formNumber,
            'ris_submitted_by' => Auth::id(),
            'ris_submitted_at' => now(),
            'ris_updated_at' => now(),
        ];
        if (Schema::hasColumn('requisition_issue_slip_table', 'ris_assigned_reviewer_id')) {
            $risSubmitUpdate['ris_assigned_reviewer_id'] = $reviewerId;
        }

        DB::table('requisition_issue_slip_table')
            ->where('ris_id', $risId)
            ->update($risSubmitUpdate);

        $ris->ris_form_number = $formNumber;
        if (! $isResubmit) {
            $this->deleteCopiedSourceDraftIfNeeded($ris);
        }

        DocumentWorkflowService::notifySubmitted(
            WorkflowNotifier::ROLE_SCHOOL_ADMIN,
            $notifyTitle,
            $notifyBody,
            $isResubmit ? 'ris_resubmitted' : 'ris_submitted',
            'RIS',
            (int) $risId,
            '/school-admin/procurement-review',
            $reviewerId
        );

        if ($isResubmit) {
            \App\Support\CanvassWorkflow::cleanupPendingAtpsForRis((int) $risId);
            \App\Support\CanvassWorkflow::syncStatusFromRis((int) $risId, 'Resubmitted');
        }

        return redirect()
            ->route(ProcurementPortal::routeName('ris.index'))
            ->with(
                'success',
                $successMessage
            );
    });
}

    public function destroy($risId)
    {
        $ris = DB::table('requisition_issue_slip_table')
            ->where('ris_id', $risId)
            ->first();

        abort_if(!$ris, 404);
        PurchaserDocumentAccess::assertOwns($ris, 'ris');

        if ((string) ($ris->ris_status ?? '') !== 'Draft') {
            return back()->with('error', 'Only RIS records in preparation can be deleted.');
        }

        DB::transaction(function () use ($risId) {
            $this->deleteDraftRis((int) $risId);
        });

        return redirect()
            ->route(ProcurementPortal::routeName('ris.index'))
            ->with('success', ProcurementDraftLabel::flashDeleted('RIS'));
    }

    public function sendToSupply(Request $request, $risId)
    {
        if (ProcurementPortal::PURCHASER_OWNS_ATP) {
            return back()->with(
                'error',
                'Supply Officer handoff is disabled. Create the Authority to Purchase from this approved RIS instead.'
            );
        }

        $ris = DB::table('requisition_issue_slip_table')
            ->where('ris_id', $risId)
            ->first();

        if (! $ris) {
            return back()->with('error', 'RIS not found.');
        }

        PurchaserDocumentAccess::assertOwns($ris, 'ris');

        try {
            $officerId = \App\Support\ReviewerAssignment::resolve(
                $request,
                \App\Support\WorkflowNotifier::ROLE_SUPPLY_OFFICER
            );

            \App\Support\SupplyHandoff::sendRisToSupply($ris, $officerId, (int) Auth::id());
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first()
                ?: 'Please select a School Supply / Material Officer.';

            return back()->with('error', $message);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with(
            'success',
            RisWorkflow::formNumber($ris).' was sent to the School Supply / Material Officer for ATP.'
        );
    }

    public function archive($risId)
    {
        $ris = DB::table('requisition_issue_slip_table')
            ->where('ris_id', $risId)
            ->first();

        if (!$ris) {
            return back()->with('error', 'RIS not found.');
        }

        PurchaserDocumentAccess::assertOwns($ris, 'ris');

        if (!Schema::hasColumn('requisition_issue_slip_table', 'ris_is_archived')) {
            return back()->with('error', 'Archive is not available yet. Please run migrations.');
        }

        $groups = $this->risStatusGroups();
        $status = (string) ($ris->ris_status ?? '');
        $isRejected = in_array($status, $groups['rejected'], true);
        $isApproved = in_array($status, $groups['approved'], true);
        if (! $isRejected && ! $isApproved) {
            return back()->with('error', 'Only approved or rejected RIS records can be archived.');
        }

        if ($isApproved) {
            if (! ProcurementPortal::PURCHASER_OWNS_ATP && SupplyHandoff::purchaserCanSendRis($ris)) {
                return back()->with('error', 'Send this RIS to the Supply Officer before archiving.');
            }
            $progress = AtpRisSuppliers::progress([(int) $risId])[(int) $risId] ?? null;
            $hasAtp = $progress !== null && (int) ($progress['open'] ?? 1) === 0;
            if (! $hasAtp) {
                return back()->with(
                    'error',
                    ProcurementPortal::PURCHASER_OWNS_ATP
                        ? 'Create the Authority to Purchase for this RIS before archiving.'
                        : 'Wait until an ATP has been created before archiving this RIS.'
                );
            }
        }

        DocumentWorkflowService::setArchived(
            'requisition_issue_slip_table',
            'ris_id',
            $risId,
            'ris_is_archived',
            'ris_updated_at',
            true
        );

        return back()->with('success', 'RIS archived.');
    }

    public function restore($risId)
    {
        $ris = DB::table('requisition_issue_slip_table')
            ->where('ris_id', $risId)
            ->first();

        if (!$ris) {
            return back()->with('error', 'RIS not found.');
        }

        PurchaserDocumentAccess::assertOwns($ris, 'ris');

        if (!Schema::hasColumn('requisition_issue_slip_table', 'ris_is_archived')) {
            return back()->with('error', 'Archive is not available yet. Please run migrations.');
        }

        DocumentWorkflowService::setArchived(
            'requisition_issue_slip_table',
            'ris_id',
            $risId,
            'ris_is_archived',
            'ris_updated_at',
            false
        );

        return back()->with('success', 'RIS restored from archive.');
    }

    // RIS MODULE: DOWNLOAD SUPPORTING DOCUMENT
    public function downloadAttachment($attachmentId)
    {
        [$attachment] = $this->canvasAttachmentForRequest($attachmentId, requireFile: false);

        if (! Storage::disk('public')->exists($attachment->ris_attachment_path)) {
            return response(
                $this->canvasMissingFileHtml((string) $attachment->ris_attachment_original_name),
                404,
                ['Content-Type' => 'text/html; charset=UTF-8']
            );
        }

        return Storage::disk('public')->download(
            $attachment->ris_attachment_path,
            $attachment->ris_attachment_original_name
        );
    }

    public function previewAttachment($attachmentId)
    {
        [$attachment] = $this->canvasAttachmentForRequest($attachmentId, requireFile: false);

        if (! Storage::disk('public')->exists($attachment->ris_attachment_path)) {
            return response(
                $this->canvasMissingFileHtml((string) $attachment->ris_attachment_original_name),
                404,
                ['Content-Type' => 'text/html; charset=UTF-8']
            );
        }

        return $this->previewStoredFile(
            (string) $attachment->ris_attachment_path,
            (string) $attachment->ris_attachment_original_name,
            ProcurementPortal::route('ris.attachments.download', $attachment->ris_attachment_id)
        );
    }

    /**
     * Open a stored proof or canvas file in the browser.
     * Images and PDF display directly. Word and Excel render as a page.
     */
    public function previewStoredFile(string $relativePath, string $name, ?string $downloadUrl = null, string $disk = 'public')
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $absolute = Storage::disk($disk)->path($relativePath);
        $inlineTypes = [
            'pdf' => 'application/pdf',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'bmp' => 'image/bmp',
            'avif' => 'image/avif',
        ];

        if (isset($inlineTypes[$ext])) {
            return Storage::disk($disk)->response($relativePath, $name, [
                'Content-Type' => $inlineTypes[$ext],
            ], 'inline');
        }

        try {
            $html = match ($ext) {
                'xls', 'xlsx' => $this->spreadsheetPreviewHtml($absolute, $name),
                'doc', 'docx' => $this->wordPreviewHtml($absolute, $name),
                default => throw new \RuntimeException('This file type cannot be previewed.'),
            };
        } catch (\Throwable $e) {
            $html = $this->canvasPreviewFallbackHtml($name, $downloadUrl ?: '#');
        }

        return response($this->sanitizePreviewHtml($html), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src data: blob:; font-src data:;",
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
        ]);
    }

    public function destroyAttachment($attachmentId)
    {
        [$attachment, $ris] = $this->canvasAttachmentForRequest($attachmentId);

        if (! RisWorkflow::isPurchaserEditable($ris)) {
            return back()->with('error', 'This Canvass file can no longer be removed.');
        }

        $this->deleteCanvasAttachmentRow($attachment);

        return back()
            ->with('edit_ris', (int) $ris->ris_id)
            ->with('success', 'Canvass file removed.');
    }

    public function revisionImage($revisionId, $index)
    {
        abort_unless(RisRevisionImages::supported(), 404);

        $revision = DB::table('ris_revision_notes_table')
            ->where('ris_revision_id', $revisionId)
            ->first();
        abort_if(!$revision, 404);

        $ris = DB::table('requisition_issue_slip_table')
            ->where('ris_id', $revision->ris_id)
            ->first();
        abort_if(!$ris, 404);
        // Admin routes sit behind the admin middleware; multi-role admins would otherwise hit the purchaser owner check.
        if (!request()->routeIs('admin.*')) {
            PurchaserDocumentAccess::assertOwns($ris, 'ris');
        }

        $image = RisRevisionImages::decode($revision)[(int) $index] ?? null;
        abort_if(!$image || !Storage::disk('public')->exists($image['path']), 404);

        return Storage::disk('public')->response($image['path'], $image['name'] ?: basename($image['path']));
    }

    private function activeSuppliersForRis()
    {
        return $this->supplierOptionsForRis(true);
    }

    private function supplierOptionsForRis(bool $activeOnly = false, $limitIds = null)
    {
        $select = [
            'suppliers_table.supplier_id',
            'suppliers_table.supplier_store_type',
            'suppliers_table.supplier_is_active',
            'suppliers_table.supplier_is_blacklisted',
            'suppliers_table.supplier_blacklist_reason',
            'physical_suppliers_table.company_name',
            'online_suppliers_table.shop_name',
            DB::raw('COALESCE(physical_suppliers_table.contact_person, online_suppliers_table.contact_person) as contact_person'),
        ];
        if (Schema::hasColumn('suppliers_table', 'supplier_code')) {
            $select[] = 'suppliers_table.supplier_code';
        }

        $query = DB::table('suppliers_table')
            ->leftJoin('physical_suppliers_table', 'suppliers_table.supplier_id', '=', 'physical_suppliers_table.supplier_id')
            ->leftJoin('online_suppliers_table', 'suppliers_table.supplier_id', '=', 'online_suppliers_table.supplier_id')
            ->select($select);

        if ($activeOnly) {
            $query->where('suppliers_table.supplier_is_active', 1);
        }

        if ($limitIds !== null) {
            $ids = collect($limitIds)->filter()->values();
            if ($ids->isEmpty()) {
                return collect();
            }
            $query->whereIn('suppliers_table.supplier_id', $ids);
        }

        $rows = $query
            ->orderBy('suppliers_table.supplier_id')
            ->get()
            ->map(function ($supplier) {
                $baseName = $supplier->supplier_store_type === 'Online Store'
                    ? ($supplier->shop_name ?: 'Online supplier #' . $supplier->supplier_id)
                    : ($supplier->company_name ?: 'Physical supplier #' . $supplier->supplier_id);

                $supplier->base_name = $baseName;
                $supplier->is_blacklisted = (int) ($supplier->supplier_is_blacklisted ?? 0) === 1;

                return $supplier;
            });

        $duplicateKeys = $rows
            ->groupBy(fn ($s) => mb_strtolower((string) $s->base_name))
            ->filter(fn ($group) => $group->count() > 1)
            ->keys()
            ->all();

        return $rows->map(function ($supplier) use ($duplicateKeys) {
            $label = $supplier->base_name;
            if (in_array(mb_strtolower((string) $label), $duplicateKeys, true)) {
                $contact = trim((string) ($supplier->contact_person ?? ''));
                $code = trim((string) ($supplier->supplier_code ?? ''));
                if ($contact !== '') {
                    $label .= ' · '.$contact;
                } elseif ($code !== '') {
                    $label .= ' · '.$code;
                } else {
                    $label .= ' · #'.$supplier->supplier_id;
                }
            }

            $supplier->display_name = $supplier->is_blacklisted
                ? $label.' (Blacklisted)'
                : $label;

            return $supplier;
        })->sortBy(fn ($supplier) => mb_strtolower((string) ($supplier->display_name ?? '')), SORT_NATURAL)
            ->values();
    }

    /**
     * On a return for revision, brand, unit, supplier, and requested stay as submitted.
     * Issued quantity and unit cost still come from the form.
     */
    private function restoreRevisionLockedFields(int $risId, $items)
    {
        $saved = $this->risItemsWithLookups([$risId])->keyBy(
            fn ($row) => (string) ($row->ris_item_id ?? '')
        );

        return $items->map(function ($item) use ($saved) {
            $row = $saved->get((string) ($item['ris_item_id'] ?? ''));
            if (! $row) {
                return $item;
            }

            $brandIds = $this->decodeStoredBrandIds($row);
            $supplierIds = $this->decodeStoredSupplierIds($row);
            $brandId = $brandIds[0] ?? (string) ($row->ris_item_brand_id ?? '');
            $supplierId = $supplierIds[0] ?? (string) ($row->ris_item_supplier_id ?? '');

            $item['name_description'] = $row->ris_item_name_description ?? ($item['name_description'] ?? '');
            $item['uom_id'] = (string) ($row->ris_item_uom_id ?? '');
            $item['brand_id'] = (string) $brandId;
            $item['brand_ids'] = $brandIds !== [] ? $brandIds : ($brandId !== '' ? [(string) $brandId] : []);
            $item['brand_qtys'] = $this->decodeStoredBrandQuantities($row);
            $item['supplier_id'] = (string) $supplierId;
            $item['supplier_ids'] = $supplierIds !== [] ? $supplierIds : ($supplierId !== '' ? [(string) $supplierId] : []);
            $item['quantity_requested'] = $row->ris_quantity_requested;

            return $item;
        })->values();
    }

    private function risItemPayload($risId, array $item): array
    {
        $quantityIssued = (int) ($item['quantity_issued'] ?? 0);
        $quantityRequested = (int) ($item['quantity_requested'] ?? 0);
        $unitCost = (float) ($item['unit_cost'] ?? 0);
        $amountBasis = $quantityIssued > 0 ? $quantityIssued : $quantityRequested;

        $payload = [
            'ris_id' => $risId,
            'ris_item_name_description' => $item['name_description'] ?? null,
            'ris_quantity_requested' => $item['quantity_requested'] ?? null,
            'ris_quantity_issued' => $quantityIssued,
            'ris_unit_cost' => $item['unit_cost'] ?? null,
            'ris_total_amount' => round($amountBasis * $unitCost, 2),
        ];

        if ($this->risItemsHaveUomColumn()) {
            $payload['ris_item_uom_id'] = $this->resolveRisUomId($item['uom_id'] ?? null);
        }

        if ($this->risItemsHaveBrandColumn()) {
            $brandIds = $this->resolveRisBrandIds($item);
            $brandQtys = $this->resolveRisBrandQuantities($item, $brandIds);
            $qtyFromBrands = array_sum($brandQtys);
            if ($qtyFromBrands > 0) {
                $payload['ris_quantity_requested'] = $qtyFromBrands;
                $quantityRequested = $qtyFromBrands;
                $amountBasis = $quantityIssued > 0 ? $quantityIssued : $quantityRequested;
                $payload['ris_total_amount'] = round($amountBasis * $unitCost, 2);
            }
            $payload['ris_item_brand_id'] = $brandIds[0] ?? null;
            if ($this->risItemsHaveBrandIdsColumn()) {
                $payload['ris_item_brand_ids'] = $brandIds === []
                    ? null
                    : json_encode(array_map('intval', $brandIds));
            }
            if ($this->risItemsHaveBrandQuantitiesColumn()) {
                $payload['ris_item_brand_quantities'] = $brandQtys === []
                    ? null
                    : json_encode($brandQtys);
            }
        }

        if ($this->risItemsHaveSupplierColumn()) {
            $supplierIds = $this->resolveRisSupplierIds($item);
            $payload['ris_item_supplier_id'] = $supplierIds[0] ?? null;
            if ($this->risItemsHaveSupplierIdsColumn()) {
                $payload['ris_item_supplier_ids'] = $supplierIds === []
                    ? null
                    : json_encode(array_map('intval', $supplierIds));
            }
        }

        return $payload;
    }

    private function resolveRisUomId($uomId): ?int
    {
        if (!filled($uomId) || !$this->uomTableExists()) {
            return null;
        }

        if ($this->validUomIds === null) {
            $this->validUomIds = DB::table('uom_table')->pluck('uom_id')->flip();
        }

        return isset($this->validUomIds[(int) $uomId]) ? (int) $uomId : null;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return list<int>
     */
    private function resolveRisBrandIds(array $item): array
    {
        $ids = [];
        foreach ($this->normalizeIncomingBrandIds($item) as $brandId) {
            $resolved = $this->resolveRisBrandId($brandId);
            if ($resolved !== null) {
                $ids[] = $resolved;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  array<string, mixed>  $item
     * @return list<string>
     */
    private function normalizeIncomingBrandIds(array $item): array
    {
        $raw = $item['brand_ids'] ?? null;
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : (preg_split('/\s*,\s*/', $raw) ?: []);
        }
        if (! is_array($raw) || $raw === []) {
            $single = $item['brand_id'] ?? null;
            $raw = filled($single) ? [$single] : [];
        }

        return array_values(array_filter(array_map(
            static fn ($id) => trim((string) $id),
            $raw
        ), static fn ($id) => $id !== ''));
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  list<int>  $brandIds
     * @return array<string, int>
     */
    private function resolveRisBrandQuantities(array $item, array $brandIds): array
    {
        $raw = $item['brand_qtys'] ?? null;
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : null;
        }
        if (! is_array($raw)) {
            $raw = [];
        }

        $qtys = [];
        foreach ($brandIds as $brandId) {
            $key = (string) $brandId;
            $qty = (int) ($raw[$key] ?? $raw[$brandId] ?? 0);
            $qtys[$key] = max(1, $qty);
        }

        return $qtys;
    }

    /**
     * @return array<string, int>
     */
    private function decodeStoredBrandQuantities(object $item): array
    {
        $raw = $item->ris_item_brand_quantities ?? ($item->brand_qtys ?? null);
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : null;
        }
        if (! is_array($raw)) {
            return [];
        }

        $qtys = [];
        foreach ($raw as $id => $qty) {
            $key = trim((string) $id);
            if ($key === '') {
                continue;
            }
            $qtys[$key] = max(1, (int) $qty);
        }

        return $qtys;
    }

    /**
     * @return list<string>
     */
    private function decodeStoredBrandIds(object $item): array
    {
        $raw = $item->ris_item_brand_ids ?? ($item->brand_ids ?? null);
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : null;
        }
        if (is_array($raw) && $raw !== []) {
            return array_values(array_filter(array_map(
                static fn ($id) => trim((string) $id),
                $raw
            ), static fn ($id) => $id !== ''));
        }

        $single = $item->ris_item_brand_id ?? ($item->brand_id ?? null);

        return filled($single) ? [(string) $single] : [];
    }

    private function resolveRisBrandId($brandId): ?int
    {
        if (!filled($brandId) || !$this->brandsTableExists()) {
            return null;
        }

        if ($this->validBrandIds === null) {
            $this->validBrandIds = DB::table('brands_table')->pluck('brand_id')->flip();
        }

        return isset($this->validBrandIds[(int) $brandId]) ? (int) $brandId : null;
    }

    private function resolveRisSupplierId($supplierId): ?int
    {
        if (!filled($supplierId)) {
            return null;
        }

        if ($this->validSupplierIds === null) {
            $this->validSupplierIds = DB::table('suppliers_table')
                ->where('supplier_is_active', 1)
                ->pluck('supplier_id')
                ->flip();
        }

        return isset($this->validSupplierIds[(int) $supplierId]) ? (int) $supplierId : null;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return list<int>
     */
    private function resolveRisSupplierIds(array $item): array
    {
        $ids = [];
        foreach ($this->normalizeIncomingSupplierIds($item) as $supplierId) {
            $resolved = $this->resolveRisSupplierId($supplierId);
            if ($resolved !== null) {
                $ids[] = $resolved;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  array<string, mixed>  $item
     * @return list<string>
     */
    private function normalizeIncomingSupplierIds(array $item): array
    {
        $raw = $item['supplier_ids'] ?? null;
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : (preg_split('/\s*,\s*/', $raw) ?: []);
        }
        if (! is_array($raw) || $raw === []) {
            $single = $item['supplier_id'] ?? null;
            $raw = filled($single) ? [$single] : [];
        }

        return array_values(array_filter(array_map(
            static fn ($id) => trim((string) $id),
            $raw
        ), static fn ($id) => $id !== ''));
    }

    /**
     * @return list<string>
     */
    private function decodeStoredSupplierIds(object $item): array
    {
        $raw = $item->ris_item_supplier_ids ?? ($item->supplier_ids ?? null);
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : null;
        }
        if (is_array($raw) && $raw !== []) {
            return array_values(array_filter(array_map(
                static fn ($id) => trim((string) $id),
                $raw
            ), static fn ($id) => $id !== ''));
        }

        $single = $item->ris_item_supplier_id ?? ($item->supplier_id ?? null);

        return filled($single) ? [(string) $single] : [];
    }

    private function activeSupplierRule(): array
    {
        return [
            'nullable',
            'integer',
            Rule::exists('suppliers_table', 'supplier_id')->where(fn ($q) => $q->where('supplier_is_active', 1)),
        ];
    }

    private function risFormNumberRules(bool $required, $ignoreRisId = null): array
    {
        $unique = Rule::unique('requisition_issue_slip_table', 'ris_form_number');
        if ($ignoreRisId) {
            $unique->ignore($ignoreRisId, 'ris_id');
        }

        return [
            $required ? 'required' : 'nullable',
            'string',
            'max:100',
            'regex:'.RisWorkflow::FORM_NUMBER_REGEX,
            $unique,
        ];
    }

    /**
     * Prefill create-modal boot data when ?copy_from={draftId}.
     *
     * @return array{
     *     copied_from_ris_id: int,
     *     purpose: string,
     *     urgency: string,
     *     requested_by: ?string,
     *     requested_by_date: ?string,
     *     items: list<array<string, mixed>>
     * }|null
     */
    private function risCopyPrefillFromRequest(Request $request): ?array
    {
        $copyFromId = (int) $request->query('copy_from', 0);
        if ($copyFromId < 1) {
            return null;
        }

        $source = DB::table('requisition_issue_slip_table')
            ->where('ris_id', $copyFromId)
            ->where('ris_status', 'Draft')
            ->first();

        if (!$source || !PurchaserDocumentAccess::owns($source, 'ris')) {
            return null;
        }

        $items = $this->risItemsWithLookups([$copyFromId])->map(function ($item) {
            $brandIds = $this->decodeStoredBrandIds($item);
            $brandQtys = $this->decodeStoredBrandQuantities($item);
            if ($brandQtys === [] && $brandIds !== []) {
                $seed = max(1, (int) ($item->ris_quantity_requested ?? 1));
                $brandQtys = [(string) $brandIds[0] => $seed];
                foreach (array_slice($brandIds, 1) as $extraId) {
                    $brandQtys[(string) $extraId] = 1;
                }
            }
            $requested = array_sum($brandQtys);

            $supplierIds = $this->decodeStoredSupplierIds($item);

            return [
                'name_description' => (string) ($item->ris_item_name_description ?? ''),
                'brand_ids' => $brandIds,
                'brand_qtys' => $brandQtys,
                'brand_id' => $brandIds[0] ?? (string) ($item->ris_item_brand_id ?? ''),
                'supplier_ids' => $supplierIds,
                'supplier_id' => $supplierIds[0] ?? (string) ($item->ris_item_supplier_id ?? ''),
                'uom_id' => (string) ($item->ris_item_uom_id ?? ''),
                'quantity_requested' => $requested > 0 ? $requested : ($item->ris_quantity_requested ?? ''),
                'quantity_issued' => $item->ris_quantity_issued ?? '',
                'unit_cost' => $item->ris_unit_cost ?? '',
            ];
        })->values()->all();

        $requestedByDate = null;
        if (!empty($source->ris_requested_by_date)) {
            try {
                $requestedByDate = \Carbon\Carbon::parse($source->ris_requested_by_date)->format('m/d/Y');
            } catch (\Throwable $e) {
                $requestedByDate = null;
            }
        }

        return [
            'copied_from_ris_id' => (int) $source->ris_id,
            'purpose' => (string) ($source->ris_purpose_description ?? ''),
            'urgency' => RisWorkflow::normalizeUrgency($source->ris_urgency ?? null),
            'requested_by' => filled($source->ris_requested_by_signature ?? null)
                ? (string) $source->ris_requested_by_signature
                : null,
            'requested_by_date' => $requestedByDate,
            'items' => $items,
        ];
    }

    private function resolveOwnedDraftCopiedFromId(?int $copiedFromRisId): ?int
    {
        if (!$copiedFromRisId || $copiedFromRisId < 1) {
            return null;
        }

        if (!Schema::hasColumn('requisition_issue_slip_table', 'ris_copied_from_id')) {
            return null;
        }

        $source = DB::table('requisition_issue_slip_table')
            ->where('ris_id', $copiedFromRisId)
            ->where('ris_status', 'Draft')
            ->first();

        if (!$source || !PurchaserDocumentAccess::owns($source, 'ris')) {
            return null;
        }

        return (int) $source->ris_id;
    }

    private function deleteCopiedSourceDraftIfNeeded(object $ris): void
    {
        if (!Schema::hasColumn('requisition_issue_slip_table', 'ris_copied_from_id')) {
            return;
        }

        $sourceId = (int) ($ris->ris_copied_from_id ?? 0);
        if ($sourceId < 1) {
            return;
        }

        $source = DB::table('requisition_issue_slip_table')
            ->where('ris_id', $sourceId)
            ->first();

        if (
            !$source
            || (string) ($source->ris_status ?? '') !== 'Draft'
            || !PurchaserDocumentAccess::owns($source, 'ris')
        ) {
            return;
        }

        $this->deleteDraftRis($sourceId);
    }

    private function deleteDraftRis(int $risId): void
    {
        $attachments = DB::table('ris_attachments_table')
            ->where('ris_id', $risId)
            ->get();

        foreach ($attachments as $attachment) {
            $path = (string) ($attachment->ris_attachment_path ?? '');
            if ($path !== '' && Storage::disk('public')->exists($path)) {
                Storage::disk('public')->delete($path);
            }
        }

        DB::table('ris_attachments_table')->where('ris_id', $risId)->delete();
        DB::table('requisition_issue_slip_items_table')->where('ris_id', $risId)->delete();

        $signaturePath = RisWorkflow::requestedBySignatureDiskPath($risId);
        if (Storage::disk('public')->exists($signaturePath)) {
            Storage::disk('public')->delete($signaturePath);
        }

        if (Schema::hasColumn('requisition_issue_slip_table', 'ris_copied_from_id')) {
            DB::table('requisition_issue_slip_table')
                ->where('ris_copied_from_id', $risId)
                ->update([
                    'ris_copied_from_id' => null,
                    'ris_updated_at' => now(),
                ]);
        }

        DB::table('requisition_issue_slip_table')->where('ris_id', $risId)->delete();
    }

    private function notifyPurchaserDraft(int $risId): void
    {
        WorkflowNotifier::toUser(
            Auth::id(),
            WorkflowNotifier::ROLE_PURCHASER,
            ProcurementDraftLabel::flashSaved('RIS'),
            'You have an RIS in preparation waiting to be completed and submitted to Administrator.',
            'ris_draft',
            'RIS',
            $risId,
            route(ProcurementPortal::routeName('ris.index'), ['view_ris' => $risId, 'status' => 'Draft'])
        );
    }

    /**
     * @return array{submitted: list<string>, approved: list<string>, rejected: list<string>}
     */
    private function risStatusGroups(): array
    {
        return [
            'submitted' => ['Submitted', 'Under Review', 'Resubmitted'],
            'with_school_administrator' => ['Pending', 'Submitted', 'Under Review', 'Resubmitted', 'Accepted'],
            'revision' => ['Minor Revision', 'President Revision', 'Returned by the President'],
            'approved' => ['Approved', 'Approved by the President', 'Directly Approved'],
            'rejected' => ['Rejected', 'Rejected by President', 'Rejected by the President'],
        ];
    }

    private function risStatusSummary(): array
    {
        $hasArchived = Schema::hasColumn('requisition_issue_slip_table', 'ris_is_archived');

        $query = DB::table('requisition_issue_slip_table')
            ->select(
                'ris_status',
                DB::raw('COUNT(*) as aggregate')
            );

        PurchaserDocumentAccess::scopeOwned($query, 'ris', 'requisition_issue_slip_table');

        if ($hasArchived) {
            $query->addSelect('ris_is_archived')
                ->groupBy('ris_status', 'ris_is_archived');
        } else {
            $query->groupBy('ris_status');
        }

        $rows = $query->get();
        $groups = $this->risStatusGroups();

        $summary = [
            'total' => 0,
            'draft' => 0,
            'submitted' => 0,
            'approved' => 0,
            'rejected' => 0,
            'archived' => 0,
        ];

        foreach ($rows as $row) {
            $count = (int) $row->aggregate;
            if ($hasArchived && (int) ($row->ris_is_archived ?? 0) === 1) {
                $summary['archived'] += $count;
                continue;
            }

            $summary['total'] += $count;
            $status = (string) ($row->ris_status ?? '');
            if ($status === 'Draft') {
                $summary['draft'] += $count;
            } elseif (in_array($status, $groups['submitted'], true)) {
                $summary['submitted'] += $count;
            } elseif (in_array($status, $groups['approved'], true)) {
                $summary['approved'] += $count;
            } elseif (in_array($status, $groups['rejected'], true)) {
                $summary['rejected'] += $count;
            }
        }

        return $summary;
    }

    /**
     * Brands, units, and suppliers already on file for an item name.
     * Exact equipment history ranks first; same-classification peers expand
     * suggestions (e.g. Desktop Computer → Monitor/Keyboard brands). Weak
     * RIS-only pairs that do not fit the item's classification are dropped
     * (e.g. Door Knob + Acer).
     *
     * @return array<string, array{brand_ids: list<string>, uom_ids: list<string>, supplier_ids: list<string>, brand_id: string, uom_id: string, supplier_id: string}>
     */
    private function itemBrandUnitHints(): array
    {
        $exact = [];
        $equipmentBacked = [];
        $addExact = function (string $name, string $kind, string $id, int $weight, bool $fromEquipment = false) use (&$exact, &$equipmentBacked): void {
            $key = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name) ?? ''));
            if ($key === '' || $id === '' || $weight < 1) {
                return;
            }
            $exact[$key][$kind][$id] = ($exact[$key][$kind][$id] ?? 0) + $weight;
            if ($fromEquipment) {
                $equipmentBacked[$key][$kind][$id] = true;
            }
        };

        $brandIds = [];
        if ($this->brandsTableExists()) {
            foreach (DB::table('brands_table')->where('brand_status', 'Active')->get(['brand_id', 'brand_name']) as $brand) {
                $brandIds[mb_strtolower(trim((string) $brand->brand_name))] = (string) $brand->brand_id;
            }
        }

        if (
            Schema::hasTable('equipment_table')
            && Schema::hasColumn('equipment_table', 'equipment_brand_name')
            && $brandIds !== []
        ) {
            $equipmentBrands = DB::table('equipment_table')
                ->select('equipment_name', 'equipment_brand_name', DB::raw('COUNT(*) as uses'))
                ->whereNotNull('equipment_name')
                ->whereNotNull('equipment_brand_name')
                ->where('equipment_brand_name', '!=', '')
                ->groupBy('equipment_name', 'equipment_brand_name')
                ->get();

            foreach ($equipmentBrands as $row) {
                $brandId = $brandIds[mb_strtolower(trim((string) $row->equipment_brand_name))] ?? null;
                if ($brandId) {
                    $addExact((string) $row->equipment_name, 'brands', $brandId, ((int) $row->uses) * 100, true);
                }
            }
        }

        $activeSupplierIds = Schema::hasTable('suppliers_table')
            ? DB::table('suppliers_table')
                ->where('supplier_is_active', 1)
                ->pluck('supplier_id')
                ->mapWithKeys(fn ($id) => [(string) $id => true])
                ->all()
            : [];

        if (Schema::hasTable('equipment_table') && $activeSupplierIds !== []) {
            if (Schema::hasColumn('equipment_table', 'equipment_supplier_id')) {
                $equipmentSuppliers = DB::table('equipment_table')
                    ->select('equipment_name', 'equipment_supplier_id', DB::raw('COUNT(*) as uses'))
                    ->whereNotNull('equipment_name')
                    ->whereNotNull('equipment_supplier_id')
                    ->groupBy('equipment_name', 'equipment_supplier_id')
                    ->get();
                foreach ($equipmentSuppliers as $row) {
                    $supplierId = (string) $row->equipment_supplier_id;
                    if (isset($activeSupplierIds[$supplierId])) {
                        $addExact((string) $row->equipment_name, 'suppliers', $supplierId, ((int) $row->uses) * 100, true);
                    }
                }
            }

            if (Schema::hasColumn('equipment_table', 'equipment_supplier_name')) {
                $supplierNames = [];
                foreach ($this->supplierOptionsForRis(true) as $supplier) {
                    $label = mb_strtolower(trim((string) ($supplier->display_name ?? '')));
                    $label = trim(str_ireplace('(blacklisted)', '', $label));
                    if ($label !== '') {
                        $supplierNames[$label] = (string) $supplier->supplier_id;
                    }
                }
                $namedSuppliers = DB::table('equipment_table')
                    ->select('equipment_name', 'equipment_supplier_name', DB::raw('COUNT(*) as uses'))
                    ->whereNotNull('equipment_name')
                    ->whereNotNull('equipment_supplier_name')
                    ->where('equipment_supplier_name', '!=', '')
                    ->groupBy('equipment_name', 'equipment_supplier_name')
                    ->get();
                foreach ($namedSuppliers as $row) {
                    $supplierId = $supplierNames[mb_strtolower(trim((string) $row->equipment_supplier_name))] ?? null;
                    if ($supplierId) {
                        $addExact((string) $row->equipment_name, 'suppliers', $supplierId, ((int) $row->uses) * 100, true);
                    }
                }
            }
        }

        $risBrandScores = [];
        $risSupplierScores = [];
        if (Schema::hasTable('requisition_issue_slip_items_table')) {
            if ($this->risItemsHaveBrandColumn()) {
                $pastBrands = DB::table('requisition_issue_slip_items_table')
                    ->select('ris_item_name_description', 'ris_item_brand_id', DB::raw('COUNT(*) as uses'))
                    ->whereNotNull('ris_item_name_description')
                    ->whereNotNull('ris_item_brand_id')
                    ->groupBy('ris_item_name_description', 'ris_item_brand_id')
                    ->get();
                foreach ($pastBrands as $row) {
                    $key = mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $row->ris_item_name_description) ?? ''));
                    $brandId = (string) $row->ris_item_brand_id;
                    if ($key === '' || $brandId === '') {
                        continue;
                    }
                    $risBrandScores[$key][$brandId] = ($risBrandScores[$key][$brandId] ?? 0) + (int) $row->uses;
                    $addExact((string) $row->ris_item_name_description, 'brands', $brandId, (int) $row->uses, false);
                }
            }

            if ($this->risItemsHaveUomColumn()) {
                $pastUnits = DB::table('requisition_issue_slip_items_table')
                    ->select('ris_item_name_description', 'ris_item_uom_id', DB::raw('COUNT(*) as uses'))
                    ->whereNotNull('ris_item_name_description')
                    ->whereNotNull('ris_item_uom_id')
                    ->groupBy('ris_item_name_description', 'ris_item_uom_id')
                    ->get();
                foreach ($pastUnits as $row) {
                    $addExact((string) $row->ris_item_name_description, 'uoms', (string) $row->ris_item_uom_id, (int) $row->uses, false);
                }
            }

            if ($this->risItemsHaveSupplierColumn()) {
                $pastSuppliers = DB::table('requisition_issue_slip_items_table')
                    ->select('ris_item_name_description', 'ris_item_supplier_id', DB::raw('COUNT(*) as uses'))
                    ->whereNotNull('ris_item_name_description')
                    ->whereNotNull('ris_item_supplier_id')
                    ->groupBy('ris_item_name_description', 'ris_item_supplier_id')
                    ->get();
                foreach ($pastSuppliers as $row) {
                    $supplierId = (string) $row->ris_item_supplier_id;
                    if (! isset($activeSupplierIds[$supplierId])) {
                        continue;
                    }
                    $key = mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $row->ris_item_name_description) ?? ''));
                    if ($key === '') {
                        continue;
                    }
                    $risSupplierScores[$key][$supplierId] = ($risSupplierScores[$key][$supplierId] ?? 0) + (int) $row->uses;
                    $addExact((string) $row->ris_item_name_description, 'suppliers', $supplierId, (int) $row->uses, false);
                }
            }
        }

        $itemCategory = [];
        $categoryItems = [];
        $allKeys = array_values(array_unique(array_merge(
            array_keys($exact),
            array_keys($risBrandScores),
            array_keys($risSupplierScores)
        )));

        // Include catalog / classification names so new computer items still get
        // Ormocnet-style shop suggestions before they have RIS history.
        if (Schema::hasTable('items_table')) {
            foreach (DB::table('items_table')->pluck('item_name') as $itemName) {
                $key = mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $itemName) ?? ''));
                if ($key !== '') {
                    $allKeys[] = $key;
                }
            }
        }
        if (\App\Support\EquipmentCategoryTypes::tableReady()) {
            foreach (\App\Support\EquipmentCategoryTypes::options() as $type) {
                $key = mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $type->type_name) ?? ''));
                if ($key !== '') {
                    $allKeys[] = $key;
                }
            }
        }
        $allKeys = array_values(array_unique($allKeys));

        foreach ($allKeys as $key) {
            $categoryId = $this->risHintCategoryId($key);
            if ($categoryId === null) {
                continue;
            }
            $itemCategory[$key] = $categoryId;
            $categoryItems[$categoryId][] = $key;
        }

        $categoryEquipmentBrands = [];
        $categoryEquipmentSuppliers = [];
        $supplierCategoryUses = [];
        foreach ($itemCategory as $key => $categoryId) {
            // Trust inventory only for classification-wide filtering so a bad
            // RIS pair (Door Knob + Acer) cannot poison the whole category.
            foreach (array_keys($equipmentBacked[$key]['brands'] ?? []) as $brandId) {
                $categoryEquipmentBrands[$categoryId][$brandId] = true;
            }
            foreach (array_keys($equipmentBacked[$key]['suppliers'] ?? []) as $supplierId) {
                $categoryEquipmentSuppliers[$categoryId][$supplierId] = true;
                $supplierCategoryUses[$supplierId][$categoryId] = ($supplierCategoryUses[$supplierId][$categoryId] ?? 0) + 20;
            }
            foreach ($risSupplierScores[$key] ?? [] as $supplierId => $uses) {
                $supplierId = (string) $supplierId;
                $supplierCategoryUses[$supplierId][$categoryId] = ($supplierCategoryUses[$supplierId][$categoryId] ?? 0) + (int) $uses;
            }
        }

        $supplierPrimaryCategory = [];
        foreach ($supplierCategoryUses as $supplierId => $byCategory) {
            arsort($byCategory);
            $supplierPrimaryCategory[$supplierId] = (int) array_key_first($byCategory);
        }

        $hints = [];
        foreach ($allKeys as $key) {
            $data = $exact[$key] ?? [];
            $categoryId = $itemCategory[$key] ?? null;
            $trustedBrandIds = $categoryId !== null
                ? ($categoryEquipmentBrands[$categoryId] ?? [])
                : ($equipmentBacked[$key]['brands'] ?? []);
            $trustedSupplierIds = $categoryId !== null
                ? ($categoryEquipmentSuppliers[$categoryId] ?? [])
                : ($equipmentBacked[$key]['suppliers'] ?? []);

            $brands = [];
            $hasExactEquipmentBrand = ($equipmentBacked[$key]['brands'] ?? []) !== [];
            $hasTrustedCategoryBrands = $trustedBrandIds !== [];

            // Peer brands from the same classification (Desktop → Monitor ASUS, etc.).
            if ($categoryId !== null) {
                foreach ($categoryItems[$categoryId] ?? [] as $peerKey) {
                    if ($peerKey === $key) {
                        continue;
                    }
                    foreach (array_keys($equipmentBacked[$peerKey]['brands'] ?? []) as $brandId) {
                        $brands[$brandId] = ($brands[$brandId] ?? 0) + 40;
                    }
                    // Strong peer RIS history (Monitor × ASUS) expands suggestions
                    // for siblings like Desktop Computer without trusting polluted
                    // one-off pairs from other items.
                    foreach ($risBrandScores[$peerKey] ?? [] as $brandId => $uses) {
                        if ((int) $uses >= 2) {
                            $brands[(string) $brandId] = ($brands[(string) $brandId] ?? 0) + max(8, (int) $uses);
                        }
                    }
                }
            }

            if ($hasExactEquipmentBrand || $hasTrustedCategoryBrands || $brands !== []) {
                foreach (($data['brands'] ?? []) as $brandId => $weight) {
                    $brandId = (string) $brandId;
                    $isEquipment = isset($equipmentBacked[$key]['brands'][$brandId]);
                    // Keep equipment-backed or category-trusted brands only.
                    if (! $isEquipment && ! isset($trustedBrandIds[$brandId]) && ! isset($brands[$brandId])) {
                        continue;
                    }
                    $brands[$brandId] = ($brands[$brandId] ?? 0) + (int) $weight + ($isEquipment ? 1000 : 0);
                }
            }

            // Keep this item's own strong RIS brand history (e.g. Monitor × ASUS),
            // but ignore weak one-off mismatches (Door Knob × Acer at low count).
            foreach ($risBrandScores[$key] ?? [] as $brandId => $uses) {
                $uses = (int) $uses;
                if ($uses >= 3 || ($uses >= 2 && isset($trustedBrandIds[(string) $brandId]))) {
                    $brands[(string) $brandId] = ($brands[(string) $brandId] ?? 0) + $uses;
                }
            }

            $suppliers = [];

            // 1) This item's own inventory + RIS suppliers always win.
            foreach (array_keys($equipmentBacked[$key]['suppliers'] ?? []) as $supplierId) {
                $suppliers[$supplierId] = ($suppliers[$supplierId] ?? 0) + 1000;
            }
            foreach ($risSupplierScores[$key] ?? [] as $supplierId => $uses) {
                $suppliers[(string) $supplierId] = ($suppliers[(string) $supplierId] ?? 0) + ((int) $uses * 50);
            }

            // 2) Same-classification peers (Keyboard/Monitor → Ormocnet for Desktop).
            if ($categoryId !== null) {
                foreach ($categoryItems[$categoryId] ?? [] as $peerKey) {
                    if ($peerKey === $key) {
                        continue;
                    }
                    foreach (array_keys($equipmentBacked[$peerKey]['suppliers'] ?? []) as $supplierId) {
                        $supplierId = (string) $supplierId;
                        if (isset($suppliers[$supplierId])) {
                            $suppliers[$supplierId] += 40;
                            continue;
                        }
                        if ($this->risSupplierFitsCategory($supplierId, $categoryId, $supplierCategoryUses, $supplierPrimaryCategory)
                            && ! $this->risSupplierNameConflictsCategory($supplierId, $categoryId)) {
                            $suppliers[$supplierId] = ($suppliers[$supplierId] ?? 0) + 40;
                        }
                    }
                    foreach ($risSupplierScores[$peerKey] ?? [] as $supplierId => $uses) {
                        $supplierId = (string) $supplierId;
                        if ((int) $uses < 2) {
                            continue;
                        }
                        if (isset($suppliers[$supplierId])) {
                            $suppliers[$supplierId] += max(10, (int) $uses);
                            continue;
                        }
                        if ($this->risSupplierFitsCategory($supplierId, $categoryId, $supplierCategoryUses, $supplierPrimaryCategory)
                            && ! $this->risSupplierNameConflictsCategory($supplierId, $categoryId)) {
                            $suppliers[$supplierId] = ($suppliers[$supplierId] ?? 0) + max(10, (int) $uses);
                        }
                    }
                }

                // 3) Active computer/electronics shops for Computer Equipment even
                // before they appear on this exact item (Ormocnet, EasyPC, …).
                foreach ($this->risCategoryShopSupplierIds($categoryId, $activeSupplierIds) as $supplierId => $boost) {
                    $suppliers[$supplierId] = ($suppliers[$supplierId] ?? 0) + $boost;
                }
            }

            $uoms = $data['uoms'] ?? [];
            arsort($brands);
            arsort($uoms);
            arsort($suppliers);

            // Auto-pick only when exactly one suggestion exists — otherwise
            // leave blank so the purchaser chooses from the filtered list.
            $defaultBrand = count($brands) === 1 ? (string) array_key_first($brands) : '';
            $defaultSupplier = count($suppliers) === 1 ? (string) array_key_first($suppliers) : '';

            $hints[$key] = [
                'brand_ids' => array_map('strval', array_keys($brands)),
                'uom_ids' => array_map('strval', array_keys($uoms)),
                'supplier_ids' => array_map('strval', array_keys($suppliers)),
                'brand_id' => $defaultBrand,
                'uom_id' => (string) (array_key_first($uoms) ?? ''),
                'supplier_id' => $defaultSupplier,
            ];
        }

        return $hints;
    }

    /**
     * True when a supplier belongs with this classification (or has no
     * conflicting primary category — e.g. keep Ormocnet on computers, drop
     * furniture-primary shops from computer suggestions).
     *
     * @param  array<string, array<int, int>>  $supplierCategoryUses
     * @param  array<string, int>  $supplierPrimaryCategory
     */
    private function risSupplierFitsCategory(
        string $supplierId,
        int $categoryId,
        array $supplierCategoryUses,
        array $supplierPrimaryCategory
    ): bool {
        if ($supplierId === '') {
            return false;
        }

        $usesHere = (int) ($supplierCategoryUses[$supplierId][$categoryId] ?? 0);
        if ($usesHere > 0) {
            return true;
        }

        $primary = $supplierPrimaryCategory[$supplierId] ?? null;
        if ($primary === null) {
            return true;
        }

        return $primary === $categoryId;
    }

    /**
     * Active suppliers whose names look like shops for this classification
     * (computer/electronics shops for Computer Equipment, hardware for furniture).
     *
     * @param  array<string, true>  $activeSupplierIds
     * @return array<string, int> supplier_id => boost
     */
    private function risCategoryShopSupplierIds(int $categoryId, array $activeSupplierIds): array
    {
        $needles = $this->risCategoryShopNeedles($categoryId);
        if ($needles === [] || ! Schema::hasTable('suppliers_table')) {
            return [];
        }

        $boosts = [];
        foreach ($this->supplierOptionsForRis(true) as $supplier) {
            $id = (string) ($supplier->supplier_id ?? '');
            if ($id === '' || ! isset($activeSupplierIds[$id])) {
                continue;
            }
            if ($this->risSupplierNameConflictsCategory($id, $categoryId)) {
                continue;
            }
            $label = $this->risSupplierHintLabel($id, $supplier);
            foreach ($needles as $needle) {
                if ($needle !== '' && str_contains($label, $needle)) {
                    $boosts[$id] = 35;
                    break;
                }
            }
        }

        return $boosts;
    }

    /**
     * @return list<string>
     */
    private function risCategoryShopNeedles(int $categoryId): array
    {
        static $categoryKeywords = null;
        if ($categoryKeywords === null) {
            $categoryKeywords = [];
            foreach (\App\Support\EquipmentCategoryTypes::options() as $type) {
                $cid = (int) $type->equipment_category_id;
                $categoryName = mb_strtolower((string) $type->equipment_category_name);
                if (str_contains($categoryName, 'computer')) {
                    $categoryKeywords[$cid] = ['computer', 'pc', 'tech', 'laptop', 'gadget', 'electronics', 'octagon', 'greenware', 'ormocnet', 'easypc'];
                } elseif (str_contains($categoryName, 'furniture')) {
                    $categoryKeywords[$cid] = ['furniture', 'depot', 'foam', 'home', 'wilcon', 'hardware'];
                } elseif (str_contains($categoryName, 'audio') || str_contains($categoryName, 'visual')) {
                    $categoryKeywords[$cid] = ['electronics', 'appliance', 'av', 'tech'];
                }
            }
        }

        return $categoryKeywords[$categoryId] ?? [];
    }

    /**
     * Furniture-named shops should not headline Computer Equipment suggestions
     * (and the reverse), unless they already appear on this exact item.
     */
    private function risSupplierNameConflictsCategory(string $supplierId, int $categoryId): bool
    {
        $label = $this->risSupplierHintLabel($supplierId);
        if ($label === '') {
            return false;
        }

        $categoryName = '';
        foreach (\App\Support\EquipmentCategoryTypes::options() as $type) {
            if ((int) $type->equipment_category_id === $categoryId) {
                $categoryName = mb_strtolower((string) $type->equipment_category_name);
                break;
            }
        }

        if (str_contains($categoryName, 'computer')) {
            return str_contains($label, 'furniture')
                || str_contains($label, 'foam')
                || (str_contains($label, 'wilcon') && ! str_contains($label, 'computer'));
        }

        if (str_contains($categoryName, 'furniture')) {
            return str_contains($label, 'computer')
                || str_contains($label, 'ormocnet')
                || str_contains($label, 'easypc')
                || str_contains($label, 'octagon')
                || str_contains($label, 'greenware');
        }

        return false;
    }

    private function risSupplierHintLabel(string $supplierId, $supplierRow = null): string
    {
        static $labels = null;
        if ($labels === null) {
            $labels = [];
            foreach ($this->supplierOptionsForRis(true) as $row) {
                $id = (string) ($row->supplier_id ?? '');
                if ($id === '') {
                    continue;
                }
                $label = mb_strtolower(trim((string) ($row->base_name ?? $row->display_name ?? '')));
                $labels[$id] = trim(str_ireplace('(blacklisted)', '', $label));
            }
        }

        if ($supplierRow !== null) {
            $label = mb_strtolower(trim((string) ($supplierRow->base_name ?? $supplierRow->display_name ?? '')));
            $label = trim(str_ireplace('(blacklisted)', '', $label));
            if ($label !== '') {
                $labels[$supplierId] = $label;

                return $label;
            }
        }

        return $labels[$supplierId] ?? '';
    }

    /**
     * Classification id for RIS hint peers (Computer Equipment, Furniture, …).
     */
    private function risHintCategoryId(string $itemName): ?int
    {
        $name = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $itemName) ?? ''));
        if ($name === '') {
            return null;
        }

        $detected = \App\Support\EquipmentCategoryTypes::detectType($name);
        if ($detected) {
            return (int) $detected->equipment_category_id;
        }

        if (! \App\Support\EquipmentCategoryTypes::tableReady()) {
            return null;
        }

        static $needleMap = null;
        if ($needleMap === null) {
            $needleMap = [];
            $computerCategoryId = null;
            $furnitureCategoryId = null;
            foreach (\App\Support\EquipmentCategoryTypes::options() as $type) {
                $categoryId = (int) $type->equipment_category_id;
                $categoryName = mb_strtolower((string) $type->equipment_category_name);
                if (str_contains($categoryName, 'computer')) {
                    $computerCategoryId = $categoryId;
                }
                if (str_contains($categoryName, 'furniture')) {
                    $furnitureCategoryId = $categoryId;
                }
                foreach (\App\Support\EquipmentCategoryTypes::needlesFor((string) $type->type_name, $type->type_aliases ?? null) as $needle) {
                    if ($needle !== '') {
                        $needleMap[$needle] = $categoryId;
                    }
                }
            }
            foreach (['desktop', 'desktop computer', 'laptop', 'notebook', 'system unit', 'cpu', 'pc'] as $alias) {
                if ($computerCategoryId) {
                    $needleMap[$alias] = $computerCategoryId;
                }
            }
            foreach (['door knob', 'doorknob', 'knob', 'curtain', 'chair', 'table'] as $alias) {
                if ($furnitureCategoryId) {
                    $needleMap[$alias] = $furnitureCategoryId;
                }
            }
            uksort($needleMap, fn ($a, $b) => mb_strlen((string) $b) <=> mb_strlen((string) $a));
        }

        foreach ($needleMap as $needle => $categoryId) {
            if ($needle !== '' && str_contains($name, (string) $needle)) {
                return (int) $categoryId;
            }
        }

        return null;
    }

    private function uomTableExists(): bool
    {
        return Schema::hasTable('uom_table');
    }

    private function brandsTableExists(): bool
    {
        return Schema::hasTable('brands_table');
    }

    private function risItemsHaveUomColumn(): bool
    {
        return $this->risItemsHaveUomColumn ??= Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_uom_id');
    }

    private function risItemsHaveSupplierColumn(): bool
    {
        return $this->risItemsHaveSupplierColumn ??= Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_supplier_id');
    }

    private function risItemsHaveSupplierIdsColumn(): bool
    {
        return $this->risItemsHaveSupplierIdsColumn ??= Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_supplier_ids');
    }

    private function risItemsHaveBrandColumn(): bool
    {
        return $this->risItemsHaveBrandColumn ??= Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_brand_id');
    }

    private function risItemsHaveBrandIdsColumn(): bool
    {
        return $this->risItemsHaveBrandIdsColumn ??= Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_brand_ids');
    }

    private function risItemsHaveBrandQuantitiesColumn(): bool
    {
        return $this->risItemsHaveBrandQuantitiesColumn ??= Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_brand_quantities');
    }

    private function risItemsWithLookups($risIds)
    {
        $query = DB::table('requisition_issue_slip_items_table')
            ->whereIn('requisition_issue_slip_items_table.ris_id', $risIds)
            ->orderBy('ris_item_id');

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
        }

        $items = $query->select($select)->get();

        return $this->attachRisItemSupplierNames($this->attachRisItemBrandNames($items));
    }

    /**
     * Expand multi-brand JSON onto each item as brand_ids / brand_names / joined brand_name.
     */
    private function attachRisItemBrandNames($items)
    {
        if ($items->isEmpty() || ! Schema::hasTable('brands_table')) {
            return $items;
        }

        $allIds = [];
        foreach ($items as $item) {
            foreach ($this->decodeStoredBrandIds($item) as $id) {
                $allIds[(int) $id] = true;
            }
        }

        if ($allIds === []) {
            return $items;
        }

        $namesById = DB::table('brands_table')
            ->whereIn('brand_id', array_keys($allIds))
            ->pluck('brand_name', 'brand_id');

        foreach ($items as $item) {
            $ids = $this->decodeStoredBrandIds($item);
            $qtys = $this->decodeStoredBrandQuantities($item);
            $names = [];
            $labeled = [];
            foreach ($ids as $id) {
                $name = $namesById[(int) $id] ?? null;
                if ($name !== null && $name !== '') {
                    $names[] = (string) $name;
                    $qty = (int) ($qtys[(string) $id] ?? 0);
                    $labeled[] = $qty > 1 ? ((string) $name).' ×'.$qty : (string) $name;
                }
            }
            $item->brand_ids = $ids;
            $item->brand_qtys = $qtys;
            $item->brand_names = $names;
            if ($labeled !== []) {
                $item->brand_name = implode(', ', $labeled);
            } elseif ($names !== []) {
                $item->brand_name = implode(', ', $names);
            }
        }

        return $items;
    }

    /**
     * Expand multi-supplier JSON onto each item as supplier_ids / joined supplier_display_name.
     */
    private function attachRisItemSupplierNames($items)
    {
        if ($items->isEmpty() || ! Schema::hasTable('suppliers_table')) {
            return $items;
        }

        $allIds = [];
        foreach ($items as $item) {
            foreach ($this->decodeStoredSupplierIds($item) as $id) {
                $allIds[(int) $id] = true;
            }
        }

        if ($allIds === []) {
            return $items;
        }

        $namesById = $this->supplierOptionsForRis(false, array_keys($allIds))
            ->keyBy('supplier_id')
            ->map(fn ($row) => (string) ($row->display_name ?? ''));

        foreach ($items as $item) {
            $ids = $this->decodeStoredSupplierIds($item);
            $names = [];
            foreach ($ids as $id) {
                $name = $namesById[(int) $id] ?? null;
                if ($name !== null && $name !== '') {
                    $names[] = $name;
                }
            }
            $item->supplier_ids = $ids;
            $item->supplier_names = $names;
            if ($names !== []) {
                $item->supplier_display_name = implode(', ', $names);
            }
        }

        return $items;
    }

    private function risItemSplitOverflowMessage($items): ?string
    {
        // Each line is independent (same item name + different supplier = separate).
        // Do not pool issued qty across rows that share a name.
        foreach ($items as $index => $item) {
            $label = trim((string) ($item['name_description'] ?? ''));
            if ($label === '') {
                continue;
            }

            $asked = (int) ($item['quantity_requested'] ?? 0);
            if ($asked < 1) {
                continue;
            }

            $issued = (int) ($item['quantity_issued'] ?? 0);
            if ($issued > $asked) {
                $rowNumber = $index + 1;

                return "Item {$rowNumber} \"{$label}\" is over the requested amount ({$issued} issued of {$asked} requested).";
            }
        }

        return null;
    }

    /**
     * Same item may repeat when brand set or supplier set differs.
     * Block only when item + brand set + supplier set are all the same on another row.
     */
    private function risDuplicateSupplierMessage($items): ?string
    {
        $seen = [];

        foreach ($items as $index => $item) {
            $row = $this->normalizeRisItemForValidation($item);
            $label = $row['name_description'];
            $brandIds = array_values(array_filter(array_map(
                static fn ($id) => trim((string) $id),
                is_array($row['brand_ids'] ?? null) ? $row['brand_ids'] : []
            )));
            if ($brandIds === [] && filled($row['brand_id'] ?? null)) {
                $brandIds = [trim((string) $row['brand_id'])];
            }
            sort($brandIds);
            $brandKey = implode(',', $brandIds);
            $supplierIds = array_values(array_filter(array_map(
                static fn ($id) => trim((string) $id),
                is_array($row['supplier_ids'] ?? null) ? $row['supplier_ids'] : []
            )));
            if ($supplierIds === [] && filled($row['supplier_id'] ?? null)) {
                $supplierIds = [trim((string) $row['supplier_id'])];
            }
            sort($supplierIds);
            $supplierKey = implode(',', $supplierIds);
            if ($label === '' || $brandKey === '' || $supplierKey === '') {
                continue;
            }

            $key = mb_strtolower($label).'|'.$brandKey.'|'.$supplierKey;
            if (isset($seen[$key])) {
                $rowNumber = $index + 1;
                $otherRow = $seen[$key];

                return "Item {$rowNumber} \"{$label}\" with this brand and supplier already exists on item {$otherRow}. Use a different brand or supplier, or combine quantities into one row.";
            }

            $seen[$key] = $index + 1;
        }

        return null;
    }

    /**
     * All Canvass attachments for each RIS (kept for the full procurement record).
     */
    private function canvasAttachmentsByRis($risIds)
    {
        if (! Schema::hasTable('ris_attachments_table') || collect($risIds)->isEmpty()) {
            return collect();
        }

        return DB::table('ris_attachments_table')
            ->whereIn('ris_id', $risIds)
            ->orderBy('ris_attachment_id')
            ->get()
            ->groupBy('ris_id');
    }

    /**
     * Store one or more Canvass files on the RIS. New uploads append; existing files stay.
     */
    private function storeCanvasAttachments(int $risId, $incomingFiles): void
    {
        if (! Schema::hasTable('ris_attachments_table') || $risId < 1) {
            return;
        }

        $files = $incomingFiles;
        if ($files === null) {
            $files = [];
        } elseif (! is_array($files)) {
            $files = [$files];
        }

        $existingCount = (int) DB::table('ris_attachments_table')->where('ris_id', $risId)->count();
        $maxFiles = 10;
        $slotsLeft = max(0, $maxFiles - $existingCount);
        if ($slotsLeft < 1) {
            return;
        }

        $stored = 0;
        foreach ($files as $document) {
            if ($stored >= $slotsLeft) {
                break;
            }
            if (! $document || ! method_exists($document, 'isValid') || ! $document->isValid()) {
                continue;
            }

            $storedPath = $document->store('ris-supporting-documents/'.$risId, 'public');

            DB::table('ris_attachments_table')->insert([
                'ris_id' => $risId,
                'ris_attachment_original_name' => $document->getClientOriginalName(),
                'ris_attachment_path' => $storedPath,
                'ris_attachment_mime_type' => $document->getClientMimeType(),
                'ris_attachment_size' => $document->getSize(),
                'ris_attachment_uploaded_by' => Auth::id(),
                'ris_attachment_created_at' => now(),
            ]);
            $stored++;
        }
    }

    private function canvasAttachmentForRequest($attachmentId, bool $requireFile = true): array
    {
        $attachment = DB::table('ris_attachments_table')
            ->where('ris_attachment_id', $attachmentId)
            ->first();

        abort_if(! $attachment, 404);

        $ris = DB::table('requisition_issue_slip_table')
            ->where('ris_id', $attachment->ris_id)
            ->first();
        abort_if(! $ris, 404);

        // Admin / President / Supply Officer routes sit behind their own middleware;
        // multi-role users would otherwise hit the purchaser owner check.
        if (request()->routeIs('supply-officer.*')) {
            abort_unless(\App\Support\SupplyHandoff::risIsSentToSupply($ris), 403);
            $assigned = (int) ($ris->ris_supply_officer_user_id ?? 0);
            if ($assigned > 0 && $assigned !== (int) Auth::id()) {
                abort(403, 'This RIS was sent to another School Supply / Material Officer.');
            }
        } elseif (! request()->routeIs('admin.*', 'president.*')) {
            PurchaserDocumentAccess::assertOwns($ris, 'ris');
        }

        if ($requireFile) {
            abort_if(! Storage::disk('public')->exists($attachment->ris_attachment_path), 404);
        }

        return [$attachment, $ris];
    }

    private function spreadsheetPreviewHtml(string $absolutePath, string $name): string
    {
        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($absolutePath);
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Html($spreadsheet);
        $writer->writeAllSheets();
        $writer->setEmbedImages(true);
        $html = $writer->generateHtmlAll();
        $spreadsheet->disconnectWorksheets();

        $style = '<style>'
            .'body{margin:0;background:#e7edf4;color:#1c2430;font-family:Calibri,"Segoe UI",sans-serif}'
            .'table{border-collapse:collapse;background:#fff;margin:28px auto;box-shadow:0 10px 30px rgba(15,23,42,.08)}'
            .'td,th{border:1px solid #d5deea;padding:7px 10px;font-size:13px;vertical-align:top}'
            .'h1,h2{font-family:Calibri,"Segoe UI",sans-serif}'
            .'</style>';
        $html = preg_replace('/<title>.*?<\/title>/i', '<title>'.e($name).'</title>', $html, 1) ?? $html;

        return preg_replace('/<head>/i', '<head>'.$style, $html, 1) ?? $html;
    }

    private function wordPreviewHtml(string $absolutePath, string $name): string
    {
        if (str_ends_with(strtolower($absolutePath), '.docx')) {
            return $this->docxPaperHtml($absolutePath, $name);
        }

        $previous = libxml_use_internal_errors(true);
        try {
            $phpWord = \PhpOffice\PhpWord\IOFactory::load($absolutePath);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $target = tempnam(sys_get_temp_dir(), 'ris-canvas-');
        if ($target === false) {
            throw new \RuntimeException('Could not create a preview file.');
        }

        $htmlPath = $target.'.html';
        @unlink($target);

        try {
            $writer = \PhpOffice\PhpWord\IOFactory::createWriter($phpWord, 'HTML');
            $writer->save($htmlPath);
            $html = (string) file_get_contents($htmlPath);
        } finally {
            @unlink($htmlPath);
        }

        if (trim(strip_tags($html)) === '') {
            throw new \RuntimeException('The Word file has no preview.');
        }

        return $html;
    }

    private function docxPaperHtml(string $absolutePath, string $name): string
    {
        $zip = new \ZipArchive();
        if ($zip->open($absolutePath) !== true) {
            throw new \RuntimeException('Could not open the Word file.');
        }
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        if (! is_string($xml) || $xml === '') {
            throw new \RuntimeException('The Word file has no preview.');
        }

        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($xml);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (! $loaded) {
            throw new \RuntimeException('The Word file has no preview.');
        }

        $xp = new \DOMXPath($dom);
        $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $xp->registerNamespace('m', 'http://schemas.openxmlformats.org/officeDocument/2006/math');
        $body = $xp->query('/w:document/w:body')->item(0);
        if (! $body) {
            throw new \RuntimeException('The Word file has no preview.');
        }

        $parts = [];
        $list = [];
        $isFirst = true;
        $flushList = function () use (&$parts, &$list) {
            if ($list === []) {
                return;
            }
            $parts[] = $this->docxListHtml($list);
            $list = [];
        };

        foreach ($body->childNodes as $node) {
            if (! $node instanceof \DOMElement) {
                continue;
            }

            if ($node->localName === 'tbl') {
                $flushList();
                $parts[] = $this->docxTableHtml($xp, $node);
                continue;
            }

            if ($node->localName !== 'p') {
                continue;
            }

            $inner = $this->docxParagraphInnerHtml($xp, $node);
            $plain = trim(preg_replace('/\s+/', ' ', strip_tags($inner)) ?? '');
            if ($plain === '') {
                continue;
            }

            $level = $xp->query('./w:pPr/w:numPr/w:ilvl/@w:val', $node)->item(0);
            if ($level) {
                $list[] = ['level' => (int) $level->nodeValue, 'html' => $inner];
                $isFirst = false;
                continue;
            }

            $flushList();

            if ($isFirst) {
                $parts[] = $this->docxTitleHtml($inner, $plain);
                $isFirst = false;
                continue;
            }

            if ($this->docxIsFlowLine($plain)) {
                $parts[] = '<p class="flow">'.$inner.'</p>';
                continue;
            }

            if ($this->docxIsHeading($xp, $node, $plain)) {
                $parts[] = '<h2>'.preg_replace('#</?strong>#', '', $inner).'</h2>';
                continue;
            }

            $parts[] = '<p>'.$inner.'</p>';
        }
        $flushList();

        $bodyHtml = implode("\n", $parts);
        if (trim(strip_tags($bodyHtml)) === '') {
            throw new \RuntimeException('The Word file has no preview.');
        }

        $title = e($name);

        return '<!DOCTYPE html><html><head><meta charset="utf-8"><title>'.$title.'</title><style>'
            .'body{margin:0;background:#e7edf4;color:#1c2430;font-family:Calibri,"Segoe UI",sans-serif}'
            .'.page{width:min(860px,calc(100% - 40px));margin:28px auto 40px;background:#fff;padding:56px 64px 64px;border:1px solid #d5deea;box-shadow:0 12px 32px rgba(15,23,42,.08)}'
            .'h1{margin:0;font-size:22px;letter-spacing:.04em;text-transform:uppercase;font-weight:700}'
            .'.lede{margin:6px 0 0;font-size:16px;font-weight:700}'
            .'.flow{margin:18px 0 8px;padding:12px 14px;background:#f4f7fb;border-left:3px solid #0025cc;line-height:1.55;font-size:14px}'
            .'h2{margin:26px 0 8px;font-size:16px;line-height:1.35}'
            .'p{margin:0 0 8px;font-size:14.5px;line-height:1.55}'
            .'ul{margin:4px 0 12px;padding-left:1.25rem}li{margin:5px 0;font-size:14.5px;line-height:1.55}'
            .'li ul{margin:4px 0 2px}'
            .'table{width:100%;border-collapse:collapse;margin:12px 0 18px;font-size:14px}'
            .'th,td{border:1px solid #c5d0de;padding:8px 10px;text-align:left;vertical-align:top}'
            .'th{background:#f4f7fb;font-weight:700}'
            .'@media(max-width:720px){.page{padding:28px 20px}}'
            .'</style></head><body><article class="page">'.$bodyHtml.'</article></body></html>';
    }

    private function docxTitleHtml(string $inner, string $plain): string
    {
        if (! str_contains($inner, '</strong>') || ! preg_match('/^(.*?)<strong>(.*)<\/strong>\s*$/s', $inner, $match)) {
            return '<h1>'.$inner.'</h1>';
        }

        $lead = trim(preg_replace('/\s+/', ' ', preg_replace('#\s*<br\s*/?>\s*#i', ' ', $match[1]) ?? '') ?? '');
        $rest = trim(strip_tags($match[2]));
        if ($lead === '' || $rest === '' || mb_strlen($plain) > 140) {
            return '<h1>'.$inner.'</h1>';
        }

        return '<h1>'.$lead.'</h1><p class="lede">'.$match[2].'</p>';
    }

    private function docxIsFlowLine(string $plain): bool
    {
        return str_contains($plain, 'Phase 1') && str_contains($plain, 'Phase 2');
    }

    private function docxIsHeading(\DOMXPath $xp, \DOMElement $paragraph, string $plain): bool
    {
        if (mb_strlen($plain) > 90) {
            return false;
        }

        $runs = $xp->query('./w:r', $paragraph);
        $sawText = false;
        foreach ($runs ?: [] as $run) {
            $text = '';
            foreach ($xp->query('.//w:t', $run) as $node) {
                $text .= $node->textContent;
            }
            if (trim($text) === '') {
                continue;
            }
            $sawText = true;
            if (! $this->docxRunIsBold($xp, $run)) {
                return false;
            }
        }

        return $sawText;
    }

    private function docxListHtml(array $items): string
    {
        $html = '<ul>';
        $count = count($items);
        for ($i = 0; $i < $count; $i++) {
            if ((int) $items[$i]['level'] > 0) {
                $html .= '<li>'.$items[$i]['html'].'</li>';
                continue;
            }

            $html .= '<li>'.$items[$i]['html'];
            $nested = '';
            while ($i + 1 < $count && (int) $items[$i + 1]['level'] > 0) {
                $i++;
                $nested .= '<li>'.$items[$i]['html'].'</li>';
            }
            if ($nested !== '') {
                $html .= '<ul>'.$nested.'</ul>';
            }
            $html .= '</li>';
        }

        return $html.'</ul>';
    }

    private function docxTableHtml(\DOMXPath $xp, \DOMElement $table): string
    {
        $rows = [];
        foreach ($xp->query('./w:tr', $table) as $row) {
            $cells = [];
            foreach ($xp->query('./w:tc', $row) as $cell) {
                $bits = [];
                foreach ($xp->query('./w:p', $cell) as $paragraph) {
                    $inner = $this->docxParagraphInnerHtml($xp, $paragraph);
                    if (trim(strip_tags($inner)) !== '') {
                        $bits[] = $inner;
                    }
                }
                $cells[] = implode('<br>', $bits);
            }
            if ($cells !== []) {
                $rows[] = $cells;
            }
        }

        if ($rows === []) {
            return '';
        }

        $html = '<table>';
        foreach ($rows as $index => $cells) {
            $tag = $index === 0 ? 'th' : 'td';
            $html .= '<tr>';
            foreach ($cells as $cell) {
                $html .= '<'.$tag.'>'.$cell.'</'.$tag.'>';
            }
            $html .= '</tr>';
        }

        return $html.'</table>';
    }

    private function docxParagraphInnerHtml(\DOMXPath $xp, \DOMElement $paragraph): string
    {
        $html = '';
        foreach ($paragraph->childNodes as $child) {
            if (! $child instanceof \DOMElement) {
                continue;
            }
            if ($child->localName === 'hyperlink') {
                foreach ($xp->query('./w:r', $child) as $run) {
                    $html .= $this->docxRunHtml($xp, $run);
                }
                continue;
            }
            if ($child->localName === 'oMath' || $child->localName === 'oMathPara') {
                $text = '';
                foreach ($xp->query('.//m:t', $child) as $node) {
                    $text .= $node->textContent;
                }
                $html .= e($text);
                continue;
            }
            if ($child->localName === 'r') {
                $html .= $this->docxRunHtml($xp, $child);
            }
        }

        return $html;
    }

    private function docxRunHtml(\DOMXPath $xp, \DOMElement $run): string
    {
        $text = '';
        foreach ($run->childNodes as $child) {
            if (! $child instanceof \DOMElement) {
                continue;
            }
            if ($child->localName === 't') {
                $text .= $child->textContent;
            } elseif ($child->localName === 'tab') {
                $text .= "\t";
            } elseif ($child->localName === 'br' || $child->localName === 'cr') {
                $text .= "\n";
            }
        }

        if ($text === '') {
            return '';
        }

        $html = nl2br(e($text), false);
        if ($this->docxRunIsItalic($xp, $run)) {
            $html = '<em>'.$html.'</em>';
        }
        if ($this->docxRunIsBold($xp, $run)) {
            $html = '<strong>'.$html.'</strong>';
        }

        return $html;
    }

    private function docxRunIsBold(\DOMXPath $xp, \DOMElement $run): bool
    {
        return $this->docxToggle($xp, $run, 'b');
    }

    private function docxRunIsItalic(\DOMXPath $xp, \DOMElement $run): bool
    {
        return $this->docxToggle($xp, $run, 'i');
    }

    private function docxToggle(\DOMXPath $xp, \DOMElement $run, string $tag): bool
    {
        if ($xp->query('./w:rPr/w:'.$tag, $run)->length === 0) {
            return false;
        }

        $value = $xp->query('./w:rPr/w:'.$tag.'/@w:val', $run)->item(0);

        return ! $value || ! in_array(strtolower($value->nodeValue), ['0', 'false', 'off'], true);
    }

    private function canvasPreviewFallbackHtml(string $name, string $downloadUrl): string
    {
        $safeName = e($name);
        $safeUrl = e($downloadUrl);

        return '<!DOCTYPE html><html><head><meta charset="utf-8"><title>'.$safeName.'</title>'
            .'<style>body{margin:0;font-family:Segoe UI,sans-serif;background:#f8fafc;color:#0f172a}'
            .'.card{max-width:28rem;margin:4rem auto;padding:1.5rem;background:#fff;border:1px solid #e2e8f0;border-radius:12px}'
            .'a{color:#0025cc}</style></head><body><div class="card"><p>This file cannot be shown in the browser.</p>'
            .'<p><strong>'.$safeName.'</strong></p><p><a href="'.$safeUrl.'">Download the file</a></p></div></body></html>';
    }

    private function canvasMissingFileHtml(string $name): string
    {
        $safeName = e($name !== '' ? $name : 'Canvass file');

        return '<!DOCTYPE html><html><head><meta charset="utf-8"><title>File unavailable</title>'
            .'<style>body{margin:0;font-family:Segoe UI,sans-serif;background:#f8fafc;color:#0f172a}'
            .'.card{max-width:28rem;margin:4rem auto;padding:1.5rem;background:#fff;border:1px solid #e2e8f0;border-radius:12px}'
            .'p{margin:0 0 .75rem;line-height:1.45;color:#475569}'
            .'strong{color:#0f172a}</style></head><body><div class="card">'
            .'<p><strong>This Canvass file is no longer on the server.</strong></p>'
            .'<p>'.$safeName.'</p>'
            .'<p>The record is still linked, but the uploaded file is missing from storage. '
            .'Open the RIS in Edit and upload the Canvass file again.</p>'
            .'</div></body></html>';
    }

    private function sanitizePreviewHtml(string $html): string
    {
        $html = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $html) ?? $html;

        return preg_replace('/\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html) ?? $html;
    }

    private function deleteCanvasAttachmentRow(object $row): void
    {
        $path = (string) ($row->ris_attachment_path ?? '');
        if ($path !== '' && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }

        DB::table('ris_attachments_table')
            ->where('ris_attachment_id', $row->ris_attachment_id)
            ->delete();
    }

    private function risHasSupportingDocument(int $risId = 0, $incomingFiles = null): bool
    {
        $files = $incomingFiles;
        if ($files === null) {
            $files = [];
        } elseif (! is_array($files)) {
            $files = [$files];
        }

        foreach ($files as $file) {
            if ($file && method_exists($file, 'isValid') && $file->isValid()) {
                return true;
            }
        }

        if ($risId > 0 && Schema::hasTable('ris_attachments_table')) {
            return DB::table('ris_attachments_table')->where('ris_id', $risId)->exists();
        }

        return false;
    }

    private function validateRisItemsForSubmit($items, bool $requireIssued = false): ?string
    {
        foreach ($items as $index => $item) {
            $row = $this->normalizeRisItemForValidation($item);
            $rowNumber = $index + 1;
            $name = $row['name_description'];

            if ($name === '') {
                return "Item {$rowNumber} needs an item description.";
            }

            // Every supplier line is its own item — require qty/cost on each row.
            if (blank($row['quantity_requested'])) {
                return "Item {$rowNumber} needs a Quantity Requested.";
            }

            if ((int) $row['quantity_requested'] < 1) {
                return "Item {$rowNumber} Quantity Requested must be at least 1.";
            }

            if ($this->risItemsHaveBrandColumn()) {
                $brandIds = $row['brand_ids'] ?? [];
                if (! is_array($brandIds) || $brandIds === []) {
                    $brandIds = filled($row['brand_id'] ?? null) ? [$row['brand_id']] : [];
                }
                if ($brandIds === []) {
                    return "Item {$rowNumber} needs a brand.";
                }
            }

            if ($this->risItemsHaveUomColumn() && blank($row['uom_id'])) {
                return "Item {$rowNumber} needs a unit of measure.";
            }

            if ($this->risItemsHaveSupplierColumn()) {
                $supplierIds = $row['supplier_ids'] ?? [];
                if (! is_array($supplierIds) || $supplierIds === []) {
                    $supplierIds = filled($row['supplier_id'] ?? null) ? [$row['supplier_id']] : [];
                }
                if ($supplierIds === []) {
                    return "Item {$rowNumber} needs a supplier.";
                }
            }

            // Issued is filled on revision only. 0 is allowed when that line is not issued.
            $requestedQty = is_array($item)
                ? (int) ($item['quantity_requested'] ?? 0)
                : (int) ($item->ris_quantity_requested ?? 0);
            $issuedQty = is_array($item)
                ? (int) ($item['quantity_issued'] ?? 0)
                : (int) ($item->ris_quantity_issued ?? 0);

            if ($requireIssued) {
                if ($issuedQty < 0) {
                    return "Item {$rowNumber} needs an Issued quantity of 0 or more.";
                }
                if ($requestedQty > 0 && $issuedQty > $requestedQty) {
                    return "Item {$rowNumber} Issued quantity cannot be higher than requested.";
                }
            }

            $cost = $row['unit_cost'];
            $skipCost = $requireIssued && $issuedQty <= 0;
            if (! $skipCost && ($cost === null || $cost === '' || (float) $cost <= 0)) {
                return "Item {$rowNumber} needs a unit cost greater than 0.";
            }
        }

        return null;
    }

    /**
     * Drop blank padded rows before validation so empty qty/cost placeholders
     * do not fail min:1 / required-style rules during Save Changes.
     */
    private function prepareRisItemsRequest(Request $request): void
    {
        $items = collect($request->input('ris_items', []))
            ->filter(fn ($item) => is_array($item))
            ->map(function (array $item) {
                $name = trim((string) ($item['name_description'] ?? ''));
                $qty = $item['quantity_requested'] ?? null;
                if ($name === '' && ($qty === '' || $qty === null || (int) $qty === 0)) {
                    $item['quantity_requested'] = null;
                }

                // Currency inputs may post thousand separators (e.g. 2,222.00).
                foreach (['unit_cost', 'total_amount'] as $moneyKey) {
                    if (! array_key_exists($moneyKey, $item) || $item[$moneyKey] === null || $item[$moneyKey] === '') {
                        continue;
                    }
                    $item[$moneyKey] = str_replace(',', '', (string) $item[$moneyKey]);
                }

                $cost = $item['unit_cost'] ?? null;
                if ($name === '' && ($cost === '' || $cost === null || (float) $cost <= 0)) {
                    $item['unit_cost'] = null;
                }

                return $item;
            })
            ->filter(function (array $item) {
                return filled($item['name_description'] ?? null)
                    || (filled($item['quantity_requested'] ?? null) && (int) $item['quantity_requested'] > 0)
                    || (filled($item['unit_cost'] ?? null) && (float) $item['unit_cost'] > 0)
                    || filled($item['uom_id'] ?? null)
                    || filled($item['brand_id'] ?? null)
                    || ! empty($item['brand_ids'] ?? null)
                    || filled($item['supplier_id'] ?? null)
                    || ! empty($item['supplier_ids'] ?? null);
            })
            ->values()
            ->all();

        $request->merge(['ris_items' => $items]);
    }

    private function normalizeRisItemForValidation(array|object $item): array
    {
        if (is_array($item)) {
            $brandIds = $this->normalizeIncomingBrandIds($item);
            $resolvedIds = [];
            foreach ($brandIds as $brandId) {
                $resolved = $this->resolveRisBrandId($brandId);
                if ($resolved !== null) {
                    $resolvedIds[] = $resolved;
                }
            }
            $brandQtys = $this->resolveRisBrandQuantities($item, $resolvedIds);
            $qtyFromBrands = array_sum($brandQtys);
            $supplierIds = $this->normalizeIncomingSupplierIds($item);

            return [
                'name_description' => trim((string) ($item['name_description'] ?? '')),
                'brand_ids' => $brandIds,
                'brand_qtys' => $brandQtys,
                'brand_id' => $brandIds[0] ?? ($item['brand_id'] ?? null),
                'uom_id' => $item['uom_id'] ?? null,
                'supplier_ids' => $supplierIds,
                'supplier_id' => $supplierIds[0] ?? ($item['supplier_id'] ?? null),
                'quantity_requested' => $qtyFromBrands > 0 ? $qtyFromBrands : ($item['quantity_requested'] ?? null),
                'quantity_issued' => $item['quantity_issued'] ?? null,
                'unit_cost' => $item['unit_cost'] ?? null,
            ];
        }

        $brandIds = $this->decodeStoredBrandIds($item);
        $brandQtys = $this->decodeStoredBrandQuantities($item);
        $qtyFromBrands = array_sum($brandQtys);
        $supplierIds = $this->decodeStoredSupplierIds($item);

        return [
            'name_description' => trim((string) ($item->ris_item_name_description ?? '')),
            'brand_ids' => $brandIds,
            'brand_qtys' => $brandQtys,
            'brand_id' => $brandIds[0] ?? ($item->ris_item_brand_id ?? null),
            'uom_id' => $item->ris_item_uom_id ?? null,
            'supplier_ids' => $supplierIds,
            'supplier_id' => $supplierIds[0] ?? ($item->ris_item_supplier_id ?? null),
            'quantity_requested' => $qtyFromBrands > 0 ? $qtyFromBrands : ($item->ris_quantity_requested ?? null),
            'quantity_issued' => $item->ris_quantity_issued ?? null,
            'unit_cost' => $item->ris_unit_cost ?? null,
        ];
    }

    private function backWithEditRisError($risId, string $message, bool $openEdit = true, bool $withInput = true)
    {
        $response = back();
        if ($withInput) {
            $response = $response->withInput();
        }

        $response = $response->with('error', $message);

        if ($openEdit) {
            $response = $response->with('edit_ris', (int) $risId);
        }

        return $response;
    }

    private function risHasRequestedBySignature(object $ris): bool
    {
        if (Schema::hasColumn('requisition_issue_slip_table', 'ris_requested_by_signature_image')) {
            $image = RisWorkflow::normalizeDrawnSignature($ris->ris_requested_by_signature_image ?? null);
            if ($image) {
                return true;
            }
        }

        $path = RisWorkflow::requestedBySignatureDiskPath((int) $ris->ris_id);
        if (Storage::disk('public')->exists($path)) {
            return true;
        }

        // Legacy: signature column sometimes stored a data-url image.
        $legacy = trim((string) ($ris->ris_requested_by_signature ?? ''));

        return str_starts_with($legacy, 'data:image');
    }

    private function availableReplacementRequests()
    {
        $rows = $this->replacementSourceQuery()
            ->where('procurement_requests_table.procurement_request_status', 'Approved')
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('requisition_issue_slip_table')
                    ->whereColumn(
                        'requisition_issue_slip_table.ris_procurement_request_id',
                        'procurement_requests_table.procurement_request_id'
                    );
            })
            ->orderByDesc('procurement_requests_table.procurement_request_created_at')
            ->limit(50)
            ->get();

        ReplacementRequestBasket::attachToRequests($rows);

        return $rows;
    }

    private function replacementSourceQuery()
    {
        return DB::table('procurement_requests_table')
            ->join(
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
                'rooms_table',
                'reports_table.report_room_id',
                '=',
                'rooms_table.room_id'
            )
            ->select(
                'procurement_requests_table.procurement_request_id',
                'procurement_requests_table.procurement_request_status',
                'reports_table.report_id',
                'reports_table.report_problem_description',
                'reports_table.report_replacement_notes',
                'reports_table.report_unlisted_equipment_name',
                'reports_table.report_urgency_level',
                'equipment_table.equipment_name',
                'equipment_table.equipment_asset_tag',
                'rooms_table.room_name'
            );
    }

    private function replacementSourceForRis($procurementRequestId): ?object
    {
        if (!$procurementRequestId) {
            return null;
        }

        $source = $this->replacementSourceQuery()
            ->where('procurement_requests_table.procurement_request_id', $procurementRequestId)
            ->first();

        if ($source) {
            ReplacementRequestBasket::attachToRequests([$source]);
        }

        return $source;
    }

    private function prefillRisFromReplacement(Request $request): void
    {
        $source = $this->replacementSourceForRis($request->input('ris_procurement_request_id'));
        if (!$source) {
            return;
        }

        if (!$request->filled('ris_purpose_description')) {
            $request->merge([
                'ris_purpose_description' => RisWorkflow::replacementPurpose($source),
            ]);
        }

        if (!$request->filled('ris_urgency') && Schema::hasColumn('requisition_issue_slip_table', 'ris_urgency')) {
            $request->merge([
                'ris_urgency' => RisWorkflow::normalizeUrgency($source->report_urgency_level ?? null),
            ]);
        }

        $this->lockReplacementLines($request, $source);
    }

    /**
     * Rows copied from a replacement request cannot be renamed or removed:
     * the first N submitted rows always carry the request's item names.
     */
    private function lockReplacementLines(Request $request, ?object $source): void
    {
        if (!$source) {
            return;
        }

        $lines = ReplacementRequestBasket::risPrefillLines($source);
        if (empty($lines)) {
            return;
        }

        $items = array_values((array) $request->input('ris_items', []));
        foreach (array_slice($lines, 0, RisWorkflow::MAX_ITEMS) as $index => $line) {
            $row = is_array($items[$index] ?? null) ? $items[$index] : [];
            $row['name_description'] = $line['name'];
            if (!filled($row['quantity_requested'] ?? null)) {
                $row['quantity_requested'] = $line['quantity'] ?? 1;
            }
            $items[$index] = $row;
        }
        $request->merge(['ris_items' => $items]);
    }

    private function replacementRequestUnavailableMessage(int $requestId): string
    {
        $row = DB::table('procurement_requests_table')
            ->where('procurement_request_id', $requestId)
            ->first();

        if (!$row) {
            return 'That replacement request was not found.';
        }

        if (($row->procurement_request_status ?? '') !== 'Approved') {
            return 'Only approved replacement requests can start an RIS.';
        }

        $hasRis = DB::table('requisition_issue_slip_table')
            ->where('ris_procurement_request_id', $requestId)
            ->exists();
        if ($hasRis) {
            return 'This replacement request already has an RIS.';
        }

        return 'This replacement request is missing its maintenance report, so it cannot prefill an RIS.';
    }

}
