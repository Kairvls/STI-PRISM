<?php

namespace App\Http\Controllers;

use App\Support\CanvassWorkflow;
use App\Support\ProcurementPortal;
use App\Support\ProcurementRequestNumber;
use App\Support\ReplacementRequestBasket;
use App\Support\RisWorkflow;
use App\Support\RoleAccess;
use App\Support\SupplierDeliveryInsights;
use App\Support\UserSignatureLibrary;
use App\Support\WorkflowNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class CanvassController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(CanvassWorkflow::tablesExist(), 503, 'Canvass tables are not migrated yet. Please run php artisan migrate.');

        $archiveView = $request->query('view') === 'archive';
        $statusFilter = trim((string) $request->query('status', ''));
        $search = trim((string) $request->query('search', ''));

        $baseQuery = DB::table('canvass_table as c')
            ->leftJoin('users_table as owner', 'owner.user_id', '=', 'c.canvass_owner_user_id')
            ->leftJoin('requisition_issue_slip_table as ris', 'ris.ris_id', '=', 'c.canvass_ris_id')
            ->where('c.canvass_is_archived', $archiveView ? 1 : 0);

        if (! RoleAccess::isAdmin()) {
            $userId = (int) Auth::id();
            $baseQuery->where(function ($q) use ($userId) {
                $q->where('c.canvass_owner_user_id', $userId)
                    ->orWhereNull('c.canvass_owner_user_id');
            });
        }

        if ($statusFilter !== '' && in_array($statusFilter, CanvassWorkflow::statuses(), true)) {
            $baseQuery->where('c.canvass_status', $statusFilter);
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $baseQuery->where(function ($q) use ($like) {
                $q->where('c.canvass_number', 'like', $like)
                    ->orWhere('c.canvass_request_no', 'like', $like)
                    ->orWhere('c.canvass_purpose', 'like', $like)
                    ->orWhere('ris.ris_form_number', 'like', $like)
                    ->orWhereExists(function ($sub) use ($like) {
                        $sub->select(DB::raw(1))
                            ->from('canvass_items_table as ci')
                            ->whereColumn('ci.canvass_id', 'c.canvass_id')
                            ->where('ci.canvass_item_name', 'like', $like);
                    });
            });
        }

        $canvasses = $baseQuery
            ->select([
                'c.*',
                'owner.user_full_name as owner_name',
                'ris.ris_form_number as linked_ris_number',
                'ris.ris_status as linked_ris_status',
            ])
            ->orderByRaw('CASE WHEN c.canvass_status = ? THEN 0 ELSE 1 END', [CanvassWorkflow::STATUS_RETURNED])
            ->orderByDesc('c.canvass_submitted_at')
            ->orderByDesc('c.canvass_updated_at')
            ->orderByDesc('c.canvass_id')
            ->paginate(8)
            ->withQueryString();

        $canvassIds = $canvasses->getCollection()->pluck('canvass_id')->all();
        $itemCounts = [];
        $supplierCounts = [];
        $lowestSums = [];
        $firstItemNames = [];

        if ($canvassIds !== []) {
            $items = DB::table('canvass_items_table')
                ->whereIn('canvass_id', $canvassIds)
                ->orderBy('canvass_item_sort_order')
                ->orderBy('canvass_item_id')
                ->get(['canvass_item_id', 'canvass_id', 'canvass_item_name', 'canvass_item_quantity']);

            $itemIds = $items->pluck('canvass_item_id')->all();
            $suppliers = $itemIds === []
                ? collect()
                : DB::table('canvass_suppliers_table')
                    ->whereIn('canvass_item_id', $itemIds)
                    ->get(['canvass_supplier_id', 'canvass_item_id', 'supplier_id']);

            $supRowIds = $suppliers->pluck('canvass_supplier_id')->all();
            $offers = $supRowIds === []
                ? collect()
                : DB::table('canvass_offers_table')
                    ->whereIn('canvass_supplier_id', $supRowIds)
                    ->get(['canvass_supplier_id', 'offer_units_per_pack', 'offer_unit_price']);

            $offersBySup = $offers->groupBy('canvass_supplier_id');
            $supsByItem = $suppliers->groupBy('canvass_item_id');

            foreach ($items->groupBy('canvass_id') as $cid => $cItems) {
                $itemCounts[(int) $cid] = $cItems->count();
                $firstItemNames[(int) $cid] = (string) ($cItems->first()->canvass_item_name ?? '');
                $distinctSuppliers = [];
                $sum = 0.0;

                foreach ($cItems as $ci) {
                    $qty = max(1, (int) $ci->canvass_item_quantity);
                    $minOffer = null;
                    foreach ($supsByItem->get($ci->canvass_item_id, collect()) as $s) {
                        $distinctSuppliers[(int) $s->supplier_id] = true;
                        foreach ($offersBySup->get($s->canvass_supplier_id, collect()) as $o) {
                            $tot = CanvassWorkflow::computeOfferTotal(
                                $qty,
                                (float) ($o->offer_units_per_pack ?? 1),
                                (float) ($o->offer_unit_price ?? 0)
                            );
                            if ($minOffer === null || $tot < $minOffer) {
                                $minOffer = $tot;
                            }
                        }
                    }
                    if ($minOffer !== null) {
                        $sum += $minOffer;
                    }
                }

                $supplierCounts[(int) $cid] = count($distinctSuppliers);
                $lowestSums[(int) $cid] = round($sum, 2);
            }
        }

        foreach ($canvasses as $row) {
            $cid = (int) $row->canvass_id;
            $row->item_count = $itemCounts[$cid] ?? 0;
            $row->supplier_count = $supplierCounts[$cid] ?? 0;
            $row->lowest_total_sum = $lowestSums[$cid] ?? 0.0;
            $row->first_item_name = $firstItemNames[$cid] ?? '';
        }

        $summaryBase = DB::table('canvass_table')->where('canvass_is_archived', 0);
        if (! RoleAccess::isAdmin()) {
            $userId = (int) Auth::id();
            $summaryBase->where(function ($q) use ($userId) {
                $q->where('canvass_owner_user_id', $userId)->orWhereNull('canvass_owner_user_id');
            });
        }
        $countsByStatus = $summaryBase
            ->select('canvass_status', DB::raw('COUNT(*) as total'))
            ->groupBy('canvass_status')
            ->pluck('total', 'canvass_status')
            ->all();

        $activeCount = array_sum($countsByStatus);
        $archiveCount = (int) DB::table('canvass_table')
            ->where('canvass_is_archived', 1)
            ->when(! RoleAccess::isAdmin(), function ($q) {
                $uid = (int) Auth::id();
                $q->where(fn ($sub) => $sub->where('canvass_owner_user_id', $uid)->orWhereNull('canvass_owner_user_id'));
            })
            ->count();

        $visibleCanvassIds = $canvasses->getCollection()
            ->pluck('canvass_id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->values()
            ->all();
        $canvassItemsByCanvass = collect();
        if ($visibleCanvassIds !== [] && Schema::hasTable('canvass_items_table')) {
            $canvassItemsByCanvass = DB::table('canvass_items_table as ci')
                ->leftJoin('items_table as it', 'it.item_id', '=', 'ci.item_id')
                ->leftJoin('uom_table as u', 'u.uom_id', '=', 'ci.uom_id')
                ->whereIn('ci.canvass_id', $visibleCanvassIds)
                ->orderBy('ci.canvass_item_sort_order')
                ->orderBy('ci.canvass_item_id')
                ->select(
                    'ci.canvass_id',
                    'ci.canvass_item_name',
                    'it.item_name as catalog_item_name',
                    'ci.canvass_item_quantity',
                    'u.uom_name'
                )
                ->get()
                ->groupBy('canvass_id');
        }
        $hasSupCheckName = Schema::hasColumn('suppliers_table', 'supplier_check_name');
        $supNameSql = $hasSupCheckName
            ? 'COALESCE(NULLIF(TRIM(s.supplier_check_name), ""), ps.company_name, os.shop_name, CONCAT("Supplier #", s.supplier_id))'
            : 'COALESCE(ps.company_name, os.shop_name, CONCAT("Supplier #", s.supplier_id))';

        $canvassSuppliersByCanvass = collect();
        if ($visibleCanvassIds !== [] && Schema::hasTable('canvass_suppliers_table') && Schema::hasTable('suppliers_table')) {
            $canvassSuppliersByCanvass = DB::table('canvass_suppliers_table as cs')
                ->join('canvass_items_table as ci', 'ci.canvass_item_id', '=', 'cs.canvass_item_id')
                ->join('suppliers_table as s', 's.supplier_id', '=', 'cs.supplier_id')
                ->leftJoin('physical_suppliers_table as ps', 'ps.supplier_id', '=', 's.supplier_id')
                ->leftJoin('online_suppliers_table as os', 'os.supplier_id', '=', 's.supplier_id')
                ->whereIn('ci.canvass_id', $visibleCanvassIds)
                ->orderBy('ci.canvass_item_sort_order')
                ->orderBy('cs.canvass_supplier_id')
                ->select(
                    'ci.canvass_id',
                    'cs.supplier_id',
                    DB::raw($supNameSql.' as supplier_name'),
                    'ci.canvass_item_id'
                )
                ->get()
                ->groupBy('canvass_id')
                ->map(function ($rows) {
                    return $rows->groupBy('supplier_id')->map(function ($sRows) {
                        $first = $sRows->first();
                        return (object) [
                            'supplier_id' => (int) $first->supplier_id,
                            'supplier_name' => trim((string) ($first->supplier_name ?? 'Supplier')),
                            'item_count' => $sRows->pluck('canvass_item_id')->unique()->count(),
                        ];
                    })->values();
                });
        }
        foreach ($canvasses->getCollection() as $cRow) {
            $cRow->canvass_items_preview = $canvassItemsByCanvass->get((int) $cRow->canvass_id, collect())->values();
            $supList = $canvassSuppliersByCanvass->get((int) $cRow->canvass_id, collect())->values();
            $cRow->canvass_suppliers_preview = $supList;
            $cRow->first_supplier_name = (string) ($supList->first()->supplier_name ?? '');
        }

        $linkedRisIds = $canvasses->getCollection()
            ->pluck('canvass_ris_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $linkedRisSheets = [];
        if ($linkedRisIds !== [] && Schema::hasTable('requisition_issue_slip_table')) {
            $risRows = DB::table('requisition_issue_slip_table')
                ->whereIn('ris_id', $linkedRisIds)
                ->get()
                ->keyBy('ris_id');
            $risItemsMap = RisWorkflow::sheetItemsByRisIds($linkedRisIds);
            $linkedAtpsMap = CanvassWorkflow::linkedAtpsByRisIds($linkedRisIds);

            $allAtpIds = $linkedAtpsMap->flatten(1)->pluck('authority_purchase_id')->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
            $rfcsByAtpId = collect();
            if ($allAtpIds !== [] && Schema::hasTable('request_check_table')) {
                $rfcsByAtpId = DB::table('request_check_table')
                    ->whereIn('request_check_authority_purchase_id', $allAtpIds)
                    ->where('request_check_is_archived', 0)
                    ->orderBy('request_check_id')
                    ->get()
                    ->groupBy('request_check_authority_purchase_id');
            }

            $canvassIdByRisId = $canvasses->getCollection()
                ->filter(fn ($c) => ! empty($c->canvass_ris_id))
                ->mapWithKeys(fn ($c) => [(int) $c->canvass_ris_id => (int) $c->canvass_id])
                ->all();

            foreach ($risRows as $rid => $risRow) {
                $atpsForRis = $linkedAtpsMap->get($rid, collect())->values();
                $rfcsForRis = $atpsForRis
                    ->flatMap(fn ($atp) => $rfcsByAtpId->get((int) $atp->authority_purchase_id, collect()))
                    ->unique('request_check_id')
                    ->values();
                $cidForRis = $canvassIdByRisId[(int) $rid] ?? 0;
                $canvassFull = $cidForRis > 0 ? CanvassWorkflow::loadFull($cidForRis) : null;

                $linkedRisSheets[(int) $rid] = [
                    'ris' => $risRow,
                    'items' => $risItemsMap->get($rid, collect())->values(),
                    'atps' => $atpsForRis,
                    'rfcs' => $rfcsForRis,
                    'canvassFull' => $canvassFull,
                ];
            }
        }

        return view('purchaser.canvass.index', compact(
            'canvasses',
            'archiveView',
            'statusFilter',
            'search',
            'countsByStatus',
            'activeCount',
            'archiveCount',
            'linkedRisSheets'
        ));
    }

    public function create(Request $request)
    {
        abort_unless(CanvassWorkflow::tablesExist(), 503, 'Canvass tables are not migrated yet. Please run php artisan migrate.');

        $catalogs = $this->loadFormCatalogs();
        $replacementRequestId = (int) $request->query('replacement_request', 0);
        $purchaseRequestId = (int) $request->query('purchase_request', 0);

        $initialItems = [];
        $initialPurpose = '';
        $initialUrgency = RisWorkflow::URGENCY_NON_URGENT;
        $selectedPrId = null;
        $selectedPurchaseRequestId = null;
        $selectedPurchaseRequestNumber = null;
        $selectedPurchaseRequestNotes = null;

        if ($purchaseRequestId > 0 && Schema::hasTable('purchase_requests_table')) {
            $prRec = DB::table('purchase_requests_table')
                ->where('pr_id', $purchaseRequestId)
                ->where('pr_is_archived', 0)
                ->where('pr_status', 'Approved')
                ->first();
            if ($prRec) {
                $selectedPurchaseRequestId = (int) $prRec->pr_id;
                $selectedPurchaseRequestNumber = (string) $prRec->pr_number;
                $selectedPurchaseRequestNotes = trim((string) ($prRec->pr_review_notes ?? '')) ?: null;
                $initialPurpose = (string) ($prRec->pr_purpose ?? '');
                $initialUrgency = RisWorkflow::normalizeUrgency($prRec->pr_urgency ?? null);

                $prItems = DB::table('purchase_request_items_table')
                    ->where('pr_id', $selectedPurchaseRequestId)
                    ->orderBy('pr_item_id')
                    ->get();
                foreach ($prItems as $prItem) {
                    $name = trim((string) ($prItem->item_name ?? ''));
                    if ($name === '') {
                        continue;
                    }
                    $matchedItem = $this->ensureCatalogItem($name, $catalogs);
                    $unitRaw = trim((string) ($prItem->unit ?? '')) ?: 'pcs';
                    $matchedUom = $this->ensureCatalogUom($unitRaw, $catalogs);
                    $initialItems[] = [
                        'item_id' => $matchedItem ? (string) $matchedItem->item_id : '',
                        'item_name' => $matchedItem ? (string) $matchedItem->item_name : $name,
                        'uom_id' => $matchedUom ? (string) $matchedUom->uom_id : '',
                        'quantity' => max(1, (int) ($prItem->quantity ?? 1)),
                        'collapsed' => false,
                        'suppliers' => [
                            ['supplier_id' => '', 'payment_method' => '', 'offers' => [['brand_id' => '', 'offer_uom_id' => '', 'units_per_pack' => '1', 'unit_price' => '']]],
                            ['supplier_id' => '', 'payment_method' => '', 'offers' => [['brand_id' => '', 'offer_uom_id' => '', 'units_per_pack' => '1', 'unit_price' => '']]],
                        ],
                    ];
                }
            }
        }

        if ($initialItems === [] && $replacementRequestId > 0) {
            $pr = $catalogs['replacementRequests']->firstWhere('procurement_request_id', $replacementRequestId);
            if ($pr) {
                $selectedPrId = (int) $pr->procurement_request_id;
                $initialPurpose = RisWorkflow::replacementPurpose($pr);
                $initialUrgency = RisWorkflow::normalizeUrgency($pr->report_urgency_level ?? null);
                $lines = ReplacementRequestBasket::risPrefillLines($pr);
                foreach ($lines as $line) {
                    $name = trim((string) ($line['name'] ?? ''));
                    $matchedItem = $catalogs['items']->first(
                        fn ($it) => mb_strtolower(trim((string) $it->item_name)) === mb_strtolower($name)
                    );
                    $initialItems[] = [
                        'item_id' => $matchedItem ? (string) $matchedItem->item_id : '',
                        'item_name' => $name,
                        'uom_id' => '',
                        'quantity' => max(1, (int) ($line['quantity'] ?? 1)),
                        'collapsed' => false,
                        'suppliers' => [
                            ['supplier_id' => '', 'payment_method' => '', 'offers' => [['brand_id' => '', 'offer_uom_id' => '', 'units_per_pack' => '1', 'unit_price' => '']]],
                            ['supplier_id' => '', 'payment_method' => '', 'offers' => [['brand_id' => '', 'offer_uom_id' => '', 'units_per_pack' => '1', 'unit_price' => '']]],
                        ],
                    ];
                }
            }
        }

        if ($initialItems === []) {
            $initialItems[] = $this->blankItemSeed();
        }

        $savedSignatures = UserSignatureLibrary::forUser((int) Auth::id());
        $defaultSig = (string) (optional($savedSignatures->first())->preview_url ?? '');
        $oldItems = $this->hydrateOldItems(old('items'));

        return view('purchaser.canvass.form', array_merge($catalogs, [
            'mode' => 'create',
            'canvass' => null,
            'attachments' => collect(),
            'savedSignatures' => $savedSignatures,
            'pettyCashLimit' => \App\Support\PettyCashSettings::limit(),
            'linkedPurchaseRequestId' => (int) old('canvass_purchase_request_id', $selectedPurchaseRequestId ?? 0) ?: null,
            'linkedPurchaseRequestNumber' => $selectedPurchaseRequestNumber,
            'linkedPurchaseRequestNotes' => $selectedPurchaseRequestNotes,
            'initialState' => [
                'procurement_request_id' => (string) old('canvass_procurement_request_id', $selectedPrId ? (string) $selectedPrId : ''),
                'purpose' => (string) old('canvass_purpose', $initialPurpose),
                'urgency' => RisWorkflow::normalizeUrgency(old('canvass_urgency', $initialUrgency)),
                'purchaser_signature' => (string) old('canvass_purchaser_signature', $defaultSig),
                'items' => $oldItems ?? $initialItems,
            ],
        ]));
    }

    public function store(Request $request)
    {
        abort_unless(CanvassWorkflow::tablesExist(), 503, 'Canvass tables are not migrated yet.');

        $action = $request->input('save_action') === 'draft' ? 'draft' : 'submit';
        $payload = $this->validateAndNormalize($request, $action === 'submit', 0, 0);

        $purchaseRequestId = (int) $request->input('canvass_purchase_request_id', 0) ?: null;
        if ($purchaseRequestId) {
            $payload = $this->enforcePurchaseRequestScope($purchaseRequestId, $payload);
        }

        $canvassId = DB::transaction(function () use ($payload, $action, $request) {
            $now = now();
            $isSubmit = $action === 'submit';

            $purchaseRequestId = (int) $request->input('canvass_purchase_request_id', 0) ?: null;
            $requestNo = null;
            if ($purchaseRequestId && Schema::hasTable('purchase_requests_table')) {
                $prNo = DB::table('purchase_requests_table')
                    ->where('pr_id', $purchaseRequestId)
                    ->value('pr_number');
                if ($prNo) {
                    $requestNo = (string) $prNo;
                }
            }
            if (! $requestNo && ! empty($payload['procurement_request_id']) && Schema::hasColumn('procurement_requests_table', 'procurement_request_number')) {
                $requestNo = DB::table('procurement_requests_table')
                    ->where('procurement_request_id', $payload['procurement_request_id'])
                    ->value('procurement_request_number');
            }
            if (! $requestNo) {
                $requestNo = ProcurementRequestNumber::allocate();
            }

            $canvassNumber = $isSubmit ? CanvassWorkflow::allocateNumber() : null;

            $insertPayload = [
                'canvass_number' => $canvassNumber,
                'canvass_request_no' => $requestNo,
                'canvass_procurement_request_id' => $payload['procurement_request_id'],
                'canvass_purpose' => $payload['purpose'],
                'canvass_urgency' => $payload['urgency'],
                'canvass_status' => $isSubmit ? CanvassWorkflow::STATUS_AWAITING : CanvassWorkflow::STATUS_DRAFT,
                'canvass_owner_user_id' => (int) Auth::id(),
                'canvass_purchaser_signature' => $payload['signature'],
                'canvass_submitted_by' => $isSubmit ? (int) Auth::id() : null,
                'canvass_submitted_at' => $isSubmit ? $now : null,
                'canvass_is_archived' => false,
                'canvass_created_at' => $now,
                'canvass_updated_at' => $now,
            ];
            if ($purchaseRequestId && Schema::hasColumn('canvass_table', 'canvass_purchase_request_id')) {
                $insertPayload['canvass_purchase_request_id'] = $purchaseRequestId;
            }

            $id = DB::table('canvass_table')->insertGetId($insertPayload);

            if ($purchaseRequestId && Schema::hasTable('purchase_requests_table')) {
                DB::table('purchase_requests_table')
                    ->where('pr_id', $purchaseRequestId)
                    ->update([
                        'pr_canvass_id' => (int) $id,
                        'pr_status' => 'Canvassed',
                        'updated_at' => $now,
                    ]);
            }

            $this->persistItems((int) $id, $payload['items'], $now);
            $this->storeAttachments((int) $id, $request->file('canvass_attachments', []));

            if ($isSubmit) {
                WorkflowNotifier::toRole(
                    WorkflowNotifier::ROLE_SCHOOL_ADMIN,
                    'New Purchase Canvass awaiting review',
                    ($canvassNumber ?: 'Canvass #'.$id).' has '.count($payload['items']).' item(s) awaiting your supplier & brand approval.',
                    'canvass_submitted',
                    'Canvass',
                    (int) $id,
                    '/school-admin/canvass-review/'.$id
                );
            }

            return (int) $id;
        });

        $msg = $action === 'submit'
            ? 'Canvass submitted to School Administrator (Awaiting for review).'
            : 'Canvass saved as draft.';

        return redirect()
            ->route(ProcurementPortal::routeName('canvass.show'), $canvassId)
            ->with('success', $msg);
    }

    public function show(int $canvassId)
    {
        $loaded = CanvassWorkflow::loadFull($canvassId);
        abort_if(! $loaded, 404);

        $this->authorizeOwner($loaded['canvass']);

        $linkedRis = null;
        $linkedRisItems = collect();
        $risId = (int) ($loaded['canvass']->canvass_ris_id ?? 0);
        if ($risId > 0 && Schema::hasTable('requisition_issue_slip_table')) {
            $linkedRis = DB::table('requisition_issue_slip_table')->where('ris_id', $risId)->first();
            if ($linkedRis) {
                $linkedRisItems = RisWorkflow::sheetItemsByRisIds([$risId])->get($risId, collect())->values();
            }
        }

        return view('purchaser.canvass.show', [
            'canvass' => $loaded['canvass'],
            'items' => $loaded['items'],
            'attachments' => $loaded['attachments'],
            'lowestTotalSum' => $loaded['lowest_total_sum'],
            'approvedTotalSum' => $loaded['approved_total_sum'],
            'linkedRis' => $linkedRis,
            'linkedRisItems' => $linkedRisItems,
        ]);
    }

    public function edit(int $canvassId)
    {
        $loaded = CanvassWorkflow::loadFull($canvassId);
        abort_if(! $loaded, 404);

        $canvass = $loaded['canvass'];
        $this->authorizeOwner($canvass);

        if (! CanvassWorkflow::canEdit($canvass)) {
            return redirect()
                ->route(ProcurementPortal::routeName('canvass.show'), $canvassId)
                ->with('error', 'This canvass is locked because review has already started or completed.');
        }

        $catalogs = $this->loadFormCatalogs();

        $hasReturnedItems = $loaded['items']->contains(
            fn ($it) => (string) ($it->canvass_item_status ?? '') === CanvassWorkflow::ITEM_RETURNED
        );

        $initialItems = $loaded['items']->map(function ($item) use ($hasReturnedItems) {
            $suppliers = $item->suppliers->map(function ($sup) {
                $offers = $sup->offers->map(fn ($o) => [
                    'brand_id' => (string) $o->brand_id,
                    'offer_uom_id' => (string) $o->offer_uom_id,
                    'units_per_pack' => rtrim(rtrim(number_format((float) $o->offer_units_per_pack, 2, '.', ''), '0'), '.') ?: '1',
                    'unit_price' => number_format((float) $o->offer_unit_price, 2, '.', ''),
                ])->values()->all();

                return [
                    'supplier_id' => (string) $sup->supplier_id,
                    'payment_method' => \App\Support\ProcurementPaymentPath::normalize($sup->canvass_supplier_payment_method ?? null)
                        ?? \App\Support\ProcurementPaymentPath::DIRECT_PAYMENT,
                    'offers' => $offers !== [] ? $offers : [['brand_id' => '', 'offer_uom_id' => '', 'units_per_pack' => '1', 'unit_price' => '']],
                ];
            })->values()->all();

            $isSoleSource = ! empty($item->canvass_item_is_sole_source);
            $minSups = $isSoleSource ? 1 : 2;
            while (count($suppliers) < $minSups) {
                $suppliers[] = [
                    'supplier_id' => '',
                    'payment_method' => \App\Support\ProcurementPaymentPath::DIRECT_PAYMENT,
                    'offers' => [['brand_id' => '', 'offer_uom_id' => '', 'units_per_pack' => '1', 'unit_price' => '']],
                ];
            }

            $itemStatus = (string) ($item->canvass_item_status ?? CanvassWorkflow::ITEM_PENDING);

            return [
                'item_id' => $item->item_id ? (string) $item->item_id : '',
                'item_name' => (string) ($item->canvass_item_name ?: $item->catalog_item_name),
                'uom_id' => $item->uom_id ? (string) $item->uom_id : '',
                'quantity' => max(1, (int) $item->canvass_item_quantity),
                'is_sole_source' => $isSoleSource,
                'sole_source_reason' => (string) ($item->canvass_item_sole_source_reason ?? ''),
                'review_note' => (string) ($item->canvass_item_review_note ?? ''),
                'item_status' => $itemStatus,
                'locked' => $hasReturnedItems && $itemStatus !== CanvassWorkflow::ITEM_RETURNED,
                'collapsed' => false,
                'suppliers' => $suppliers,
            ];
        })->values()->all();

        if ($initialItems === []) {
            $initialItems[] = $this->blankItemSeed();
        }

        $savedSignatures = UserSignatureLibrary::forUser((int) Auth::id());
        $oldItems = $this->hydrateOldItems(old('items'));
        if ($oldItems !== null && $hasReturnedItems) {
            $metaByName = [];
            foreach ($initialItems as $seed) {
                $k = mb_strtolower(trim((string) ($seed['item_name'] ?? '')));
                if ($k !== '' && ! isset($metaByName[$k])) {
                    $metaByName[$k] = $seed;
                }
            }
            foreach ($oldItems as $idx => &$oldItem) {
                $k = mb_strtolower(trim((string) ($oldItem['item_name'] ?? '')));
                $matched = ($k !== '' && isset($metaByName[$k]))
                    ? $metaByName[$k]
                    : ($initialItems[$idx] ?? null);
                if ($matched) {
                    $oldItem['item_status'] = $matched['item_status'];
                    $oldItem['review_note'] = $matched['review_note'];
                    $oldItem['locked'] = $matched['locked'];
                }
            }
            unset($oldItem);
        }

        $editPrId = (int) old('canvass_purchase_request_id', (int) ($canvass->canvass_purchase_request_id ?? 0)) ?: null;
        $editPrNumber = null;
        $editPrNotes = null;
        if ($editPrId && Schema::hasTable('purchase_requests_table')) {
            $editPrRow = DB::table('purchase_requests_table')
                ->where('pr_id', $editPrId)
                ->first(['pr_number', 'pr_review_notes']);
            if ($editPrRow) {
                $editPrNumber = (string) ($editPrRow->pr_number ?? '');
                $editPrNotes = trim((string) ($editPrRow->pr_review_notes ?? '')) ?: null;
            }
        }

        return view('purchaser.canvass.form', array_merge($catalogs, [
            'mode' => 'edit',
            'canvass' => $canvass,
            'attachments' => $loaded['attachments'],
            'savedSignatures' => $savedSignatures,
            'pettyCashLimit' => \App\Support\PettyCashSettings::limit(),
            'linkedPurchaseRequestId' => $editPrId,
            'linkedPurchaseRequestNumber' => $editPrNumber,
            'linkedPurchaseRequestNotes' => $editPrNotes,
            'initialState' => [
                'procurement_request_id' => (string) old(
                    'canvass_procurement_request_id',
                    $canvass->canvass_procurement_request_id ? (string) $canvass->canvass_procurement_request_id : ''
                ),
                'purpose' => (string) old('canvass_purpose', (string) ($canvass->canvass_purpose ?? '')),
                'urgency' => RisWorkflow::normalizeUrgency(old('canvass_urgency', $canvass->canvass_urgency ?? null)),
                'purchaser_signature' => (string) old('canvass_purchaser_signature', $canvass->canvass_purchaser_signature ?? ''),
                'items' => $oldItems ?? $initialItems,
            ],
        ]));
    }

    public function update(Request $request, int $canvassId)
    {
        abort_unless(CanvassWorkflow::tablesExist(), 503);

        $canvass = DB::table('canvass_table')->where('canvass_id', $canvassId)->first();
        abort_if(! $canvass, 404);
        $this->authorizeOwner($canvass);

        if (! CanvassWorkflow::canEdit($canvass)) {
            return redirect()
                ->route(ProcurementPortal::routeName('canvass.show'), $canvassId)
                ->with('error', 'This canvass is locked and can no longer be edited.');
        }

        $existingAttCount = Schema::hasTable('canvass_attachments_table')
            ? (int) DB::table('canvass_attachments_table')->where('canvass_id', $canvassId)->count()
            : 0;
        $existingAttBytes = Schema::hasTable('canvass_attachments_table')
            ? (int) DB::table('canvass_attachments_table')->where('canvass_id', $canvassId)->sum('canvass_attachment_size')
            : 0;

        $action = $request->input('save_action') === 'draft' ? 'draft' : 'submit';
        $payload = $this->validateAndNormalize($request, $action === 'submit', $existingAttCount, $existingAttBytes);

        $linkedPrId = (int) ($canvass->canvass_purchase_request_id ?? 0);
        if ($linkedPrId > 0) {
            $payload = $this->enforcePurchaseRequestScope($linkedPrId, $payload);
        }

        if ($action === 'submit'
            && (string) $canvass->canvass_status === CanvassWorkflow::STATUS_RETURNED
            && ! $request->hasFile('canvass_attachments')
            && $request->input('attachments_modified') !== '1'
        ) {
            $existingFull = CanvassWorkflow::loadFull($canvassId);
            if ($existingFull && $this->revisionFingerprintFromLoaded($existingFull) === $this->revisionFingerprintFromPayload($payload)) {
                return back()
                    ->withInput()
                    ->withErrors(['revision' => 'No changes detected. Please make at least one modification before resubmitting for review.']);
            }
        }

        DB::transaction(function () use ($canvass, $canvassId, $payload, $action, $request) {
            $now = now();
            $isSubmit = $action === 'submit';
            $wasReturned = (string) $canvass->canvass_status === CanvassWorkflow::STATUS_RETURNED;

            $canvassNumber = $canvass->canvass_number;
            if ($isSubmit && empty($canvassNumber)) {
                $canvassNumber = CanvassWorkflow::allocateNumber();
            }

            $nextStatus = $isSubmit
                ? CanvassWorkflow::STATUS_AWAITING
                : ($wasReturned ? CanvassWorkflow::STATUS_RETURNED : CanvassWorkflow::STATUS_DRAFT);

            DB::table('canvass_table')
                ->where('canvass_id', $canvassId)
                ->update([
                    'canvass_number' => $canvassNumber,
                    'canvass_procurement_request_id' => $payload['procurement_request_id'],
                    'canvass_purpose' => $payload['purpose'],
                    'canvass_urgency' => $payload['urgency'],
                    'canvass_status' => $nextStatus,
                    'canvass_review_note' => $isSubmit ? null : $canvass->canvass_review_note,
                    'canvass_purchaser_signature' => $payload['signature'] ?: $canvass->canvass_purchaser_signature,
                    'canvass_submitted_by' => $isSubmit ? (int) Auth::id() : $canvass->canvass_submitted_by,
                    'canvass_submitted_at' => $isSubmit ? $now : $canvass->canvass_submitted_at,
                    'canvass_updated_at' => $now,
                ]);

            $preservedReviewMeta = [];
            $preservedApprovedIdsByKey = [];
            if ($wasReturned && ! $isSubmit) {
                $oldItemRows = DB::table('canvass_items_table')
                    ->where('canvass_id', $canvassId)
                    ->orderBy('canvass_item_sort_order')
                    ->get(['canvass_item_id', 'canvass_item_name', 'canvass_item_status', 'canvass_item_review_note']);
                foreach ($oldItemRows as $oldRow) {
                    $k = mb_strtolower(trim((string) $oldRow->canvass_item_name));
                    $st = (string) ($oldRow->canvass_item_status ?: CanvassWorkflow::ITEM_PENDING);
                    if ($k !== '' && $st === CanvassWorkflow::ITEM_APPROVED && ! isset($preservedApprovedIdsByKey[$k])) {
                        $preservedApprovedIdsByKey[$k] = (int) $oldRow->canvass_item_id;
                    } elseif ($k !== '' && ! isset($preservedReviewMeta[$k])) {
                        $preservedReviewMeta[$k] = [
                            'status' => $st,
                            'review_note' => $oldRow->canvass_item_review_note,
                        ];
                    }
                }
            }

            if ($preservedApprovedIdsByKey !== []) {
                DB::table('canvass_items_table')
                    ->where('canvass_id', $canvassId)
                    ->whereNotIn('canvass_item_id', array_values($preservedApprovedIdsByKey))
                    ->delete();
            } else {
                DB::table('canvass_items_table')->where('canvass_id', $canvassId)->delete();
            }
            $this->persistItems($canvassId, $payload['items'], $now, $preservedReviewMeta, $preservedApprovedIdsByKey);
            $this->storeAttachments($canvassId, $request->file('canvass_attachments', []));

            if ($isSubmit) {
                $title = $wasReturned ? 'Canvass resubmitted for review' : 'Purchase Canvass updated';
                WorkflowNotifier::toRole(
                    WorkflowNotifier::ROLE_SCHOOL_ADMIN,
                    $title,
                    ($canvassNumber ?: 'Canvass #'.$canvassId).' is awaiting School Administrator review.',
                    'canvass_submitted',
                    'Canvass',
                    $canvassId,
                    '/school-admin/canvass-review/'.$canvassId
                );
            }
        });

        $msg = $action === 'submit'
            ? 'Canvass submitted to School Administrator (Awaiting for review).'
            : 'Canvass changes saved.';

        return redirect()
            ->route(ProcurementPortal::routeName('canvass.show'), $canvassId)
            ->with('success', $msg);
    }

    public function archive(int $canvassId)
    {
        $canvass = DB::table('canvass_table')->where('canvass_id', $canvassId)->first();
        abort_if(! $canvass, 404);
        $this->authorizeOwner($canvass);

        $lockedStatuses = [
            CanvassWorkflow::STATUS_AWAITING,
            CanvassWorkflow::STATUS_REVIEWING,
            CanvassWorkflow::STATUS_REVIEWED_AWAITING,
            CanvassWorkflow::STATUS_FORWARDED_PRESIDENT,
        ];
        if (in_array((string) $canvass->canvass_status, $lockedStatuses, true)) {
            return redirect()
                ->route(ProcurementPortal::routeName('canvass.index'))
                ->with('error', 'Canvasses currently under review cannot be archived.');
        }

        DB::table('canvass_table')
            ->where('canvass_id', $canvassId)
            ->update([
                'canvass_is_archived' => true,
                'canvass_archived_at' => now(),
                'canvass_updated_at' => now(),
            ]);

        return redirect()
            ->route(ProcurementPortal::routeName('canvass.index'))
            ->with('success', 'Canvass archived.');
    }

    public function restore(int $canvassId)
    {
        $canvass = DB::table('canvass_table')->where('canvass_id', $canvassId)->first();
        abort_if(! $canvass, 404);
        $this->authorizeOwner($canvass);

        DB::table('canvass_table')
            ->where('canvass_id', $canvassId)
            ->update([
                'canvass_is_archived' => false,
                'canvass_archived_at' => null,
                'canvass_updated_at' => now(),
            ]);

        return redirect()
            ->route(ProcurementPortal::routeName('canvass.index'))
            ->with('success', 'Canvass restored.');
    }

    public function destroy(int $canvassId)
    {
        $canvass = DB::table('canvass_table')->where('canvass_id', $canvassId)->first();
        abort_if(! $canvass, 404);
        $this->authorizeOwner($canvass);

        if ((string) $canvass->canvass_status !== CanvassWorkflow::STATUS_DRAFT) {
            return redirect()
                ->route(ProcurementPortal::routeName('canvass.index'))
                ->with('error', 'Only Draft canvasses can be permanently deleted.');
        }

        $attPaths = DB::table('canvass_attachments_table')
            ->where('canvass_id', $canvassId)
            ->pluck('canvass_attachment_stored_path');
        foreach ($attPaths as $attPath) {
            if (filled($attPath)) {
                Storage::disk('local')->delete((string) $attPath);
            }
        }

        DB::table('canvass_table')->where('canvass_id', $canvassId)->delete();

        return redirect()
            ->route(ProcurementPortal::routeName('canvass.index'))
            ->with('success', 'Draft canvass deleted.');
    }

    private function authorizeAttachmentView(object $att): void
    {
        $canvass = DB::table('canvass_table')->where('canvass_id', $att->canvass_id)->first();
        abort_if(! $canvass, 404);

        if (RoleAccess::hasAnyRole([RoleAccess::ADMIN, RoleAccess::SCHOOL_ADMIN, RoleAccess::PRESIDENT, RoleAccess::ACCOUNTING])) {
            return;
        }

        $this->authorizeOwner($canvass);
    }

    public function previewAttachment(int $attachmentId)
    {
        $att = DB::table('canvass_attachments_table')
            ->where('canvass_attachment_id', $attachmentId)
            ->first();
        abort_if(! $att, 404);
        $this->authorizeAttachmentView($att);

        $path = (string) $att->canvass_attachment_stored_path;
        $name = (string) $att->canvass_attachment_original_name;

        $disk = Storage::disk('local')->exists($path)
            ? 'local'
            : (Storage::disk('public')->exists($path) ? 'public' : null);

        abort_if(! $disk, 404, 'File not found.');

        return app(RisController::class)->previewStoredFile($path, $name, null, $disk);
    }

    public function downloadAttachment(int $attachmentId)
    {
        $att = DB::table('canvass_attachments_table')
            ->where('canvass_attachment_id', $attachmentId)
            ->first();
        abort_if(! $att, 404);
        $this->authorizeAttachmentView($att);

        $path = (string) $att->canvass_attachment_stored_path;
        $disk = Storage::disk('local')->exists($path)
            ? 'local'
            : (Storage::disk('public')->exists($path) ? 'public' : null);

        abort_if(! $disk, 404, 'File not found.');

        return Storage::disk($disk)->download(
            $path,
            $att->canvass_attachment_original_name
        );
    }

    public function destroyAttachment(Request $request, int $attachmentId)
    {
        $att = DB::table('canvass_attachments_table')
            ->where('canvass_attachment_id', $attachmentId)
            ->first();
        abort_if(! $att, 404);

        $canvass = DB::table('canvass_table')->where('canvass_id', $att->canvass_id)->first();
        abort_if(! $canvass, 404);
        $this->authorizeOwner($canvass);

        if (! CanvassWorkflow::canEdit($canvass)) {
            abort(403, 'Attachments can only be removed while the canvass is editable.');
        }

        Storage::disk('local')->delete($att->canvass_attachment_stored_path);
        DB::table('canvass_attachments_table')
            ->where('canvass_attachment_id', $attachmentId)
            ->delete();

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => 'Attachment removed.']);
        }

        return back()->with('success', 'Attachment removed.');
    }

    private function authorizeOwner(object $canvass): void
    {
        if (RoleAccess::isAdmin()) {
            return;
        }
        $ownerId = (int) ($canvass->canvass_owner_user_id ?? 0);
        if ($ownerId > 0 && $ownerId !== (int) Auth::id()) {
            abort(403, 'You do not have access to this canvass.');
        }
    }

    private function ensureCatalogItem(string $rawName, ?array &$catalogs = null): ?object
    {
        $name = trim(preg_replace('/\s+/u', ' ', $rawName) ?? '');
        if ($name === '' || ! Schema::hasTable('items_table')) {
            return null;
        }
        $lower = mb_strtolower($name);
        if ($catalogs !== null && isset($catalogs['items'])) {
            $found = $catalogs['items']->first(
                fn ($it) => mb_strtolower(trim((string) $it->item_name)) === $lower
            );
            if ($found) {
                return $found;
            }
        }

        $existing = DB::table('items_table')
            ->whereRaw('LOWER(item_name) = ?', [$lower])
            ->first(['item_id', 'item_name', 'item_status']);

        $now = now();
        if ($existing) {
            if (($existing->item_status ?? '') !== 'Active') {
                DB::table('items_table')
                    ->where('item_id', $existing->item_id)
                    ->update(['item_status' => 'Active', 'item_updated_at' => $now]);
            }
            $entry = (object) ['item_id' => (int) $existing->item_id, 'item_name' => (string) $existing->item_name];
        } else {
            $id = DB::table('items_table')->insertGetId([
                'item_name' => $name,
                'item_status' => 'Active',
                'item_created_at' => $now,
                'item_updated_at' => $now,
            ]);
            $entry = (object) ['item_id' => (int) $id, 'item_name' => $name];
        }

        if ($catalogs !== null && isset($catalogs['items'])) {
            $catalogs['items']->push($entry);
            $catalogs['items'] = $catalogs['items']
                ->sortBy(fn ($it) => mb_strtolower((string) $it->item_name))
                ->values();
        }

        return $entry;
    }

    private function ensureCatalogUom(string $rawName, ?array &$catalogs = null): ?object
    {
        $name = trim(preg_replace('/\s+/u', ' ', $rawName) ?? '');
        if ($name === '' || ! Schema::hasTable('uom_table')) {
            return null;
        }
        $lower = mb_strtolower($name);
        if ($catalogs !== null && isset($catalogs['uoms'])) {
            $found = $catalogs['uoms']->first(
                fn ($u) => mb_strtolower(trim((string) $u->uom_name)) === $lower
            );
            if ($found) {
                return $found;
            }
        }

        $existing = DB::table('uom_table')
            ->whereRaw('LOWER(uom_name) = ?', [$lower])
            ->first(['uom_id', 'uom_name']);

        if ($existing) {
            $entry = (object) ['uom_id' => (int) $existing->uom_id, 'uom_name' => (string) $existing->uom_name];
        } else {
            $now = now();
            $insert = ['uom_name' => $name];
            if (Schema::hasColumn('uom_table', 'uom_created_at')) {
                $insert['uom_created_at'] = $now;
            }
            if (Schema::hasColumn('uom_table', 'uom_updated_at')) {
                $insert['uom_updated_at'] = $now;
            }
            $id = DB::table('uom_table')->insertGetId($insert);
            $entry = (object) ['uom_id' => (int) $id, 'uom_name' => $name];
        }

        if ($catalogs !== null && isset($catalogs['uoms'])) {
            $catalogs['uoms']->push($entry);
            $catalogs['uoms'] = $catalogs['uoms']
                ->sortBy(fn ($u) => mb_strtolower((string) $u->uom_name))
                ->values();
        }

        return $entry;
    }

    private function enforcePurchaseRequestScope(int $purchaseRequestId, array $payload): array
    {
        if (! Schema::hasTable('purchase_requests_table') || ! Schema::hasTable('purchase_request_items_table')) {
            return $payload;
        }

        $prRec = DB::table('purchase_requests_table')
            ->where('pr_id', $purchaseRequestId)
            ->first(['pr_id', 'pr_number', 'pr_urgency']);

        if (! $prRec) {
            return $payload;
        }

        $prItems = DB::table('purchase_request_items_table')
            ->where('pr_id', $purchaseRequestId)
            ->orderBy('pr_item_id')
            ->get(['pr_item_id', 'item_name', 'unit', 'quantity'])
            ->filter(fn ($row) => trim((string) ($row->item_name ?? '')) !== '')
            ->values();

        if ($prItems->isEmpty()) {
            return $payload;
        }

        if (count($payload['items'] ?? []) !== $prItems->count()) {
            throw ValidationException::withMessages([
                'items' => 'Items cannot be added or removed on a canvass linked to approved Purchase Request '.$prRec->pr_number.'.',
            ]);
        }

        $payload['urgency'] = RisWorkflow::normalizeUrgency($prRec->pr_urgency ?? null);

        $dummyCatalogs = null;
        foreach ($prItems as $idx => $prItem) {
            $name = trim((string) $prItem->item_name);
            $unit = trim((string) ($prItem->unit ?? '')) ?: 'pcs';
            $catItem = $this->ensureCatalogItem($name, $dummyCatalogs);
            $catUom = $this->ensureCatalogUom($unit, $dummyCatalogs);

            $payload['items'][$idx]['item_id'] = $catItem ? (int) $catItem->item_id : ($payload['items'][$idx]['item_id'] ?? null);
            $payload['items'][$idx]['item_name'] = $catItem ? (string) $catItem->item_name : $name;
            $payload['items'][$idx]['uom_id'] = $catUom ? (int) $catUom->uom_id : ($payload['items'][$idx]['uom_id'] ?? null);
            $payload['items'][$idx]['quantity'] = max(1, (int) ($prItem->quantity ?? 1));
        }

        return $payload;
    }

    private function blankItemSeed(): array
    {
        return [
            'item_id' => '',
            'item_name' => '',
            'uom_id' => '',
            'quantity' => '',
            'collapsed' => false,
            'suppliers' => [
                ['supplier_id' => '', 'payment_method' => '', 'offers' => [['brand_id' => '', 'offer_uom_id' => '', 'units_per_pack' => '1', 'unit_price' => '']]],
                ['supplier_id' => '', 'payment_method' => '', 'offers' => [['brand_id' => '', 'offer_uom_id' => '', 'units_per_pack' => '1', 'unit_price' => '']]],
            ],
        ];
    }

    private function loadFormCatalogs(): array
    {
        $items = Schema::hasTable('items_table')
            ? DB::table('items_table')
                ->where('item_status', 'Active')
                ->orderByRaw('LOWER(item_name) ASC')
                ->get(['item_id', 'item_name'])
            : collect();

        $uoms = Schema::hasTable('uom_table')
            ? DB::table('uom_table')
                ->orderByRaw('LOWER(uom_name) ASC')
                ->get(['uom_id', 'uom_name'])
            : collect();

        $brands = Schema::hasTable('brands_table')
            ? DB::table('brands_table')
                ->where('brand_status', 'Active')
                ->orderByRaw('LOWER(brand_name) ASC')
                ->get(['brand_id', 'brand_name'])
            : collect();

        $hasSupCheckName = Schema::hasColumn('suppliers_table', 'supplier_check_name');
        $supDisplaySql = $hasSupCheckName
            ? 'COALESCE(NULLIF(TRIM(s.supplier_check_name), ""), ps.company_name, os.shop_name, CONCAT("Supplier #", s.supplier_id))'
            : 'COALESCE(ps.company_name, os.shop_name, CONCAT("Supplier #", s.supplier_id))';
        $supOrderSql = $hasSupCheckName
            ? 'LOWER(COALESCE(NULLIF(TRIM(s.supplier_check_name), ""), ps.company_name, os.shop_name, "")) ASC'
            : 'LOWER(COALESCE(ps.company_name, os.shop_name, "")) ASC';

        $suppliers = DB::table('suppliers_table as s')
            ->leftJoin('physical_suppliers_table as ps', 'ps.supplier_id', '=', 's.supplier_id')
            ->leftJoin('online_suppliers_table as os', 'os.supplier_id', '=', 's.supplier_id')
            ->where('s.supplier_is_active', 1)
            ->select([
                's.supplier_id',
                's.supplier_store_type',
                's.supplier_is_blacklisted',
                's.supplier_blacklist_reason',
                DB::raw($supDisplaySql.' as display_name'),
                DB::raw('COALESCE(ps.contact_person, os.contact_person) as contact_person'),
            ])
            ->orderByRaw($supOrderSql)
            ->orderBy('s.supplier_id')
            ->get();

        // Disambiguate duplicate supplier names with their contact person (e.g. "AP Electronics · ALVARO C. VEGA")
        $nameCounts = $suppliers
            ->map(fn ($s) => mb_strtolower(trim((string) $s->display_name)))
            ->countBy();
        foreach ($suppliers as $s) {
            $base = trim((string) $s->display_name);
            $contact = trim((string) ($s->contact_person ?? ''));
            $s->option_label = (($nameCounts[mb_strtolower($base)] ?? 0) > 1 && $contact !== '')
                ? $base.' · '.$contact
                : $base;
        }

        $supplierInsights = [];
        try {
            $supplierInsights = SupplierDeliveryInsights::bySupplierId(24);
        } catch (\Throwable) {
            $supplierInsights = [];
        }

        $supplierWarnings = $suppliers->mapWithKeys(function ($s) use ($supplierInsights) {
            $id = (int) $s->supplier_id;
            $ins = $supplierInsights[$id] ?? null;
            $blacklisted = (bool) ($s->supplier_is_blacklisted ?? false);
            $risk = $ins->risk ?? null;
            if (! $blacklisted && ! $risk) {
                return [];
            }

            return [
                (string) $id => [
                    'blacklisted' => $blacklisted,
                    'reason' => (string) ($s->supplier_blacklist_reason ?? ''),
                    'risk' => $risk,
                    'issues' => (int) ($ins->issue_count ?? 0),
                ],
            ];
        })->all();

        $replacementRequests = collect();
        if (Schema::hasTable('procurement_requests_table')) {
            $replacementRequests = DB::table('procurement_requests_table as pr')
                ->leftJoin('reports_table as r', 'r.report_id', '=', 'pr.procurement_request_report_id')
                ->leftJoin('equipment_table as e', 'e.equipment_id', '=', 'r.report_equipment_id')
                ->leftJoin('rooms_table as rm', 'rm.room_id', '=', 'r.report_room_id')
                ->where('pr.procurement_request_status', 'Approved')
                ->when(
                    Schema::hasColumn('procurement_requests_table', 'procurement_request_is_archived'),
                    fn ($q) => $q->where(fn ($sub) => $sub->whereNull('pr.procurement_request_is_archived')->orWhere('pr.procurement_request_is_archived', 0))
                )
                ->orderByDesc('pr.procurement_request_id')
                ->limit(100)
                ->select([
                    'pr.*',
                    'r.report_urgency_level',
                    'e.equipment_name',
                    'rm.room_name',
                ])
                ->get();

            ReplacementRequestBasket::attachToRequests($replacementRequests->all());
        }

        $paymentMethods = [];
        foreach (\App\Support\ProcurementPaymentPath::records(true) as $code => $rec) {
            $paymentMethods[] = [
                'code' => (string) $code,
                'label' => (string) ($rec->payment_method_name ?? ucwords(str_replace('_', ' ', (string) $code))),
                'payeeIsPurchaser' => ! empty($rec->payment_method_payee_is_purchaser),
                'requiresLiquidation' => ! empty($rec->payment_method_requires_liquidation),
            ];
        }

        return [
            'items' => $items,
            'uoms' => $uoms,
            'brands' => $brands,
            'suppliers' => $suppliers,
            'supplierWarnings' => $supplierWarnings,
            'replacementRequests' => $replacementRequests,
            'paymentMethods' => $paymentMethods,
        ];
    }

    /**
     * @return array{procurement_request_id: ?int, purpose: ?string, urgency: string, signature: ?string, items: list<array<string, mixed>>}
     */
    private function validateAndNormalize(Request $request, bool $strict, int $existingAttCount, int $existingAttBytes): array
    {
        $request->validate([
            'canvass_procurement_request_id' => ['nullable', 'integer'],
            'canvass_purpose' => ['nullable', 'string', 'max:2000'],
            'canvass_urgency' => ['nullable', 'in:'.implode(',', RisWorkflow::urgencyOptions())],
            'canvass_purchaser_signature' => ['nullable', 'string', 'max:2500000'],
            'canvass_signature_file' => ['nullable', 'image', 'max:2048'],
            'canvass_attachments' => ['nullable', 'array', 'max:'.CanvassWorkflow::MAX_ATTACHMENTS],
            'canvass_attachments.*' => [
                'nullable',
                'file',
                'max:'.CanvassWorkflow::MAX_ATTACHMENT_KB,
                'mimes:pdf,doc,docx,jpg,jpeg,png,gif,webp,bmp,tiff,avif,heic',
            ],
            'items' => ['required', 'array', 'min:1', 'max:'.CanvassWorkflow::MAX_ITEMS],
        ]);

        $errors = [];

        if ($strict && trim((string) $request->input('canvass_purpose', '')) === '') {
            $errors['canvass_purpose'] = 'Purpose is required before submitting.';
        }

        // Validate total attachment count & combined size (at least 1 file on submit)
        $uploadedFiles = array_values(array_filter($request->file('canvass_attachments', []), fn ($f) => $f && $f->isValid()));
        if ($strict && ($existingAttCount + count($uploadedFiles)) < 1) {
            $errors['canvass_attachments'] = 'Please attach at least 1 supporting quotation file before submitting.';
        }
        if (($existingAttCount + count($uploadedFiles)) > CanvassWorkflow::MAX_ATTACHMENTS) {
            $errors['canvass_attachments'] = 'You can attach up to '.CanvassWorkflow::MAX_ATTACHMENTS.' supporting files per canvass.';
        }
        $totalBytes = $existingAttBytes;
        foreach ($uploadedFiles as $f) {
            $totalBytes += (int) $f->getSize();
        }
        if ($totalBytes > CanvassWorkflow::MAX_ATTACHMENTS_TOTAL_BYTES) {
            $errors['canvass_attachments'] = 'Combined supporting files size cannot exceed 50 MB total.';
        }

        // Resolve purchaser signature (drawn data URL or uploaded image file)
        $signatureData = trim((string) $request->input('canvass_purchaser_signature', ''));
        if ($request->hasFile('canvass_signature_file') && $request->file('canvass_signature_file')->isValid()) {
            $sigFile = $request->file('canvass_signature_file');
            $mime = $sigFile->getMimeType() ?: 'image/png';
            $bin = file_get_contents($sigFile->getRealPath());
            if ($bin !== false) {
                $signatureData = 'data:'.$mime.';base64,'.base64_encode($bin);
            }
        }
        if ($signatureData !== '' && ! str_starts_with($signatureData, 'data:image/')) {
            $signatureData = '';
        }
        if ($signatureData !== '') {
            $signatureData = RisWorkflow::normalizeDrawnSignature($signatureData) ?? $signatureData;
        }
        if ($strict && $signatureData === '') {
            $errors['canvass_purchaser_signature'] = 'Purchaser signature is required before submitting.';
        }

        $rawItems = $request->input('items', []);
        $itemCatalogNames = Schema::hasTable('items_table')
            ? DB::table('items_table')->pluck('item_name', 'item_id')->all()
            : [];

        $normalizedItems = [];
        $seenItemKeys = [];

        foreach (array_values($rawItems) as $iIdx => $rawItem) {
            $label = 'Item '.($iIdx + 1);
            $itemId = ! empty($rawItem['item_id']) ? (int) $rawItem['item_id'] : null;
            $itemName = trim((string) ($rawItem['item_name'] ?? ''));
            if ($itemId && isset($itemCatalogNames[$itemId])) {
                $itemName = trim((string) $itemCatalogNames[$itemId]);
            }
            $uomId = ! empty($rawItem['uom_id']) ? (int) $rawItem['uom_id'] : null;
            $qty = isset($rawItem['quantity']) && $rawItem['quantity'] !== '' ? (int) $rawItem['quantity'] : 0;

            if ($itemName === '') {
                if ($strict) {
                    $errors["items.{$iIdx}.item_id"] = "{$label}: Please select an item.";
                } else {
                    continue;
                }
            } else {
                $itemKey = $itemId
                    ? ('id:'.$itemId)
                    : ('name:'.mb_strtolower(trim(preg_replace('/\s+/u', ' ', $itemName) ?? $itemName)));
                if (isset($seenItemKeys[$itemKey])) {
                    if ($strict) {
                        $errors["items.{$iIdx}.item_id"] = "{$label}: This item is already added in Item {$seenItemKeys[$itemKey]}.";
                    }
                    continue;
                }
                $seenItemKeys[$itemKey] = $iIdx + 1;
            }

            if ($strict && ! $uomId) {
                $errors["items.{$iIdx}.uom_id"] = "{$label}: Please select a unit (Unit).";
            }
            if ($strict && $qty < 1) {
                $errors["items.{$iIdx}.quantity"] = "{$label}: Requested quantity must be at least 1.";
            }

            $rawSuppliers = is_array($rawItem['suppliers'] ?? null) ? array_values($rawItem['suppliers']) : [];
            $normalizedSuppliers = [];
            $seenSuppliers = [];

            foreach ($rawSuppliers as $sIdx => $rawSup) {
                $supplierId = ! empty($rawSup['supplier_id']) ? (int) $rawSup['supplier_id'] : 0;
                $rawOffers = is_array($rawSup['offers'] ?? null) ? array_values($rawSup['offers']) : [];

                if ($supplierId <= 0) {
                    if ($strict) {
                        $errors["items.{$iIdx}.suppliers.{$sIdx}.supplier_id"] = "{$label}, Supplier ".($sIdx + 1).': Please select a supplier.';
                    }
                    continue;
                }

                if (isset($seenSuppliers[$supplierId])) {
                    $errors["items.{$iIdx}.suppliers.{$sIdx}.supplier_id"] = "{$label}: Each supplier can only be added once per item.";
                    continue;
                }
                $seenSuppliers[$supplierId] = true;

                $normalizedOffers = [];
                $seenBrandUom = [];

                foreach ($rawOffers as $oIdx => $rawOffer) {
                    $brandId = ! empty($rawOffer['brand_id']) ? (int) $rawOffer['brand_id'] : 0;
                    $offerUomId = ! empty($rawOffer['offer_uom_id']) ? (int) $rawOffer['offer_uom_id'] : ($uomId ?: 0);
                    $rawPack = str_replace(',', '', (string) ($rawOffer['units_per_pack'] ?? ''));
                    $rawPrice = str_replace(',', '', (string) ($rawOffer['unit_price'] ?? ''));
                    $unitsPerPack = $rawPack !== ''
                        ? (float) $rawPack
                        : 1.0;
                    $unitPrice = $rawPrice !== ''
                        ? (float) $rawPrice
                        : -1.0;

                    if ($brandId <= 0 && $unitPrice < 0 && ! $strict) {
                        continue;
                    }

                    if ($strict && $brandId <= 0) {
                        $errors["items.{$iIdx}.suppliers.{$sIdx}.offers.{$oIdx}.brand_id"] = "{$label}, Supplier ".($sIdx + 1).', Brand offer '.($oIdx + 1).': Select a brand.';
                        continue;
                    }
                    if ($strict && $offerUomId <= 0) {
                        $errors["items.{$iIdx}.suppliers.{$sIdx}.offers.{$oIdx}.offer_uom_id"] = "{$label}, Supplier ".($sIdx + 1).', Brand offer '.($oIdx + 1).': Select a "Sold as" unit.';
                        continue;
                    }
                    if ($strict && $unitsPerPack <= 0) {
                        $errors["items.{$iIdx}.suppliers.{$sIdx}.offers.{$oIdx}.units_per_pack"] = "{$label}, Supplier ".($sIdx + 1).', Brand offer '.($oIdx + 1).': Units per offer unit must be greater than 0.';
                        continue;
                    }
                    if ($strict && $unitPrice <= 0) {
                        $errors["items.{$iIdx}.suppliers.{$sIdx}.offers.{$oIdx}.unit_price"] = "{$label}, Supplier ".($sIdx + 1).', Brand offer '.($oIdx + 1).': Price must be greater than ₱0.00.';
                        continue;
                    }

                    if ($brandId > 0 && $offerUomId > 0) {
                        $pairKey = $brandId.':'.$offerUomId;
                        if (isset($seenBrandUom[$pairKey])) {
                            $errors["items.{$iIdx}.suppliers.{$sIdx}.offers.{$oIdx}.brand_id"] = "{$label}, Supplier ".($sIdx + 1).': A brand and unit combination can only be listed once per supplier.';
                            continue;
                        }
                        $seenBrandUom[$pairKey] = true;

                        $normalizedOffers[] = [
                            'brand_id' => $brandId,
                            'offer_uom_id' => $offerUomId,
                            'units_per_pack' => max(0.01, round($unitsPerPack, 2)),
                            'unit_price' => max(0.0, round($unitPrice, 2)),
                        ];
                    }
                }

                if ($strict && count($normalizedOffers) < 1) {
                    $errors["items.{$iIdx}.suppliers.{$sIdx}.offers"] = "{$label}, Supplier ".($sIdx + 1).': Add at least 1 brand offer.';
                }
                if (count($normalizedOffers) > CanvassWorkflow::MAX_OFFERS_PER_SUPPLIER) {
                    $errors["items.{$iIdx}.suppliers.{$sIdx}.offers"] = "{$label}, Supplier ".($sIdx + 1).': Maximum '.CanvassWorkflow::MAX_OFFERS_PER_SUPPLIER.' brand offers per supplier.';
                }

                $rawPaymentMethod = \App\Support\ProcurementPaymentPath::normalize($rawSup['payment_method'] ?? null);
                $validPaymentMethod = ($rawPaymentMethod && in_array($rawPaymentMethod, \App\Support\ProcurementPaymentPath::choices(), true))
                    ? $rawPaymentMethod
                    : null;
                if ($strict && $validPaymentMethod === null) {
                    $errors["items.{$iIdx}.suppliers.{$sIdx}.payment_method"] = "{$label}, Supplier ".($sIdx + 1).': Please select a payment method.';
                }

                $normalizedSuppliers[] = [
                    'supplier_id' => $supplierId,
                    'payment_method' => $validPaymentMethod,
                    'offers' => $normalizedOffers,
                ];
            }

            $isSoleSource = filter_var($rawItem['is_sole_source'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $soleSourceReason = trim((string) ($rawItem['sole_source_reason'] ?? ''));
            if ($strict && $isSoleSource && $soleSourceReason === '') {
                $errors["items.{$iIdx}.sole_source_reason"] = "{$label}: Please enter a justification note for Sole Source.";
            }

            $minSuppliers = $isSoleSource ? 1 : CanvassWorkflow::MIN_SUPPLIERS_PER_ITEM;
            if ($strict && count($normalizedSuppliers) < $minSuppliers) {
                $errors["items.{$iIdx}.suppliers"] = $isSoleSource
                    ? "{$label}: Add at least 1 supplier for this Sole Source item before submitting."
                    : "{$label}: Add at least ".CanvassWorkflow::MIN_SUPPLIERS_PER_ITEM.' distinct suppliers before submitting.';
            }
            $maxSuppliers = $isSoleSource ? 1 : CanvassWorkflow::MAX_SUPPLIERS_PER_ITEM;
            if (count($normalizedSuppliers) > $maxSuppliers) {
                $errors["items.{$iIdx}.suppliers"] = $isSoleSource
                    ? "{$label}: Sole Source items can only have 1 supplier."
                    : "{$label}: Maximum ".CanvassWorkflow::MAX_SUPPLIERS_PER_ITEM.' suppliers per item.';
            }

            $normalizedItems[] = [
                'item_id' => $itemId,
                'item_name' => $itemName,
                'uom_id' => $uomId,
                'quantity' => max(1, $qty),
                'is_sole_source' => $isSoleSource,
                'sole_source_reason' => $isSoleSource && $soleSourceReason !== '' ? mb_substr($soleSourceReason, 0, 1000) : null,
                'suppliers' => $normalizedSuppliers,
            ];
        }

        if ($normalizedItems === []) {
            $errors['items'] = 'Add at least one item to the canvass.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $prId = $request->filled('canvass_procurement_request_id')
            ? (int) $request->input('canvass_procurement_request_id')
            : null;

        return [
            'procurement_request_id' => $prId ?: null,
            'purpose' => trim((string) $request->input('canvass_purpose', '')) ?: null,
            'urgency' => RisWorkflow::normalizeUrgency($request->input('canvass_urgency')),
            'signature' => $signatureData !== '' ? $signatureData : null,
            'items' => $normalizedItems,
        ];
    }

    private function persistItems(int $canvassId, array $items, $now, array $preservedReviewMeta = [], array $preservedApprovedIdsByKey = []): void
    {
        $hasSoleSource = Schema::hasColumn('canvass_items_table', 'canvass_item_is_sole_source');
        $hasSoleReason = Schema::hasColumn('canvass_items_table', 'canvass_item_sole_source_reason');
        $hasSupPaymentMethod = Schema::hasColumn('canvass_suppliers_table', 'canvass_supplier_payment_method');

        foreach ($items as $iIdx => $item) {
            $metaKey = mb_strtolower(trim((string) ($item['item_name'] ?? '')));
            if ($metaKey !== '' && isset($preservedApprovedIdsByKey[$metaKey])) {
                DB::table('canvass_items_table')
                    ->where('canvass_item_id', $preservedApprovedIdsByKey[$metaKey])
                    ->update([
                        'canvass_item_sort_order' => $iIdx,
                        'canvass_item_updated_at' => $now,
                    ]);
                continue;
            }
            $prevMeta = $preservedReviewMeta[$metaKey] ?? null;
            $itemPayload = [
                'canvass_id' => $canvassId,
                'item_id' => $item['item_id'],
                'canvass_item_name' => $item['item_name'],
                'uom_id' => $item['uom_id'],
                'canvass_item_quantity' => $item['quantity'],
                'canvass_item_status' => $prevMeta['status'] ?? CanvassWorkflow::ITEM_PENDING,
                'canvass_item_review_note' => $prevMeta['review_note'] ?? null,
                'canvass_item_selected_offer_id' => null,
                'canvass_item_sort_order' => $iIdx,
                'canvass_item_created_at' => $now,
                'canvass_item_updated_at' => $now,
            ];
            if ($hasSoleSource) {
                $itemPayload['canvass_item_is_sole_source'] = ! empty($item['is_sole_source']) ? 1 : 0;
            }
            if ($hasSoleReason) {
                $itemPayload['canvass_item_sole_source_reason'] = $item['sole_source_reason'] ?? null;
            }
            $itemRowId = DB::table('canvass_items_table')->insertGetId($itemPayload);

            foreach ($item['suppliers'] as $sIdx => $sup) {
                $supPayload = [
                    'canvass_item_id' => $itemRowId,
                    'supplier_id' => $sup['supplier_id'],
                    'canvass_supplier_sort_order' => $sIdx,
                    'canvass_supplier_created_at' => $now,
                    'canvass_supplier_updated_at' => $now,
                ];
                if ($hasSupPaymentMethod) {
                    $supPayload['canvass_supplier_payment_method'] = $sup['payment_method'] ?? \App\Support\ProcurementPaymentPath::DIRECT_PAYMENT;
                }
                $supRowId = DB::table('canvass_suppliers_table')->insertGetId($supPayload);

                foreach ($sup['offers'] as $oIdx => $offer) {
                    DB::table('canvass_offers_table')->insert([
                        'canvass_supplier_id' => $supRowId,
                        'brand_id' => $offer['brand_id'],
                        'offer_uom_id' => $offer['offer_uom_id'],
                        'offer_units_per_pack' => $offer['units_per_pack'],
                        'offer_unit_price' => $offer['unit_price'],
                        'offer_sort_order' => $oIdx,
                        'offer_created_at' => $now,
                        'offer_updated_at' => $now,
                    ]);
                }
            }
        }
    }

    private function storeAttachments(int $canvassId, array $files): void
    {
        if (! Schema::hasTable('canvass_attachments_table')) {
            return;
        }

        foreach ($files as $file) {
            if (! $file || ! $file->isValid()) {
                continue;
            }
            $storedPath = $file->store('canvass_attachments/'.$canvassId, 'local');
            DB::table('canvass_attachments_table')->insert([
                'canvass_id' => $canvassId,
                'canvass_attachment_original_name' => $file->getClientOriginalName(),
                'canvass_attachment_stored_path' => $storedPath,
                'canvass_attachment_mime_type' => $file->getClientMimeType(),
                'canvass_attachment_size' => (int) $file->getSize(),
                'canvass_attachment_uploaded_by' => (int) Auth::id(),
                'canvass_attachment_created_at' => now(),
            ]);
        }
    }

    /**
     * Rebuild initial items structure from Laravel old('items') after validation redirect.
     *
     * @return list<array<string, mixed>>|null
     */
    private function hydrateOldItems(mixed $oldItems): ?array
    {
        if (! is_array($oldItems) || $oldItems === []) {
            return null;
        }

        $hydrated = [];
        foreach (array_values($oldItems) as $rawItem) {
            if (! is_array($rawItem)) {
                continue;
            }
            $uomId = (string) ($rawItem['uom_id'] ?? '');
            $rawSuppliers = is_array($rawItem['suppliers'] ?? null) ? array_values($rawItem['suppliers']) : [];
            $suppliers = [];

            foreach ($rawSuppliers as $rawSup) {
                if (! is_array($rawSup)) {
                    continue;
                }
                $rawOffers = is_array($rawSup['offers'] ?? null) ? array_values($rawSup['offers']) : [];
                $offers = [];
                foreach ($rawOffers as $rawOffer) {
                    if (! is_array($rawOffer)) {
                        continue;
                    }
                    $offers[] = [
                        'brand_id' => (string) ($rawOffer['brand_id'] ?? ''),
                        'offer_uom_id' => (string) ($rawOffer['offer_uom_id'] ?? $uomId),
                        'units_per_pack' => (string) ($rawOffer['units_per_pack'] ?? '1'),
                        'unit_price' => (string) ($rawOffer['unit_price'] ?? ''),
                    ];
                }
                if ($offers === []) {
                    $offers[] = ['brand_id' => '', 'offer_uom_id' => $uomId, 'units_per_pack' => '1', 'unit_price' => ''];
                }
                $suppliers[] = [
                    'supplier_id' => (string) ($rawSup['supplier_id'] ?? ''),
                    'payment_method' => (string) (\App\Support\ProcurementPaymentPath::normalize($rawSup['payment_method'] ?? null) ?? ''),
                    'offers' => $offers,
                ];
            }

            $isSoleSource = filter_var($rawItem['is_sole_source'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $minSups = $isSoleSource ? 1 : 2;
            while (count($suppliers) < $minSups) {
                $suppliers[] = [
                    'supplier_id' => '',
                    'payment_method' => '',
                    'offers' => [['brand_id' => '', 'offer_uom_id' => $uomId, 'units_per_pack' => '1', 'unit_price' => '']],
                ];
            }

            $hydrated[] = [
                'item_id' => (string) ($rawItem['item_id'] ?? ''),
                'item_name' => (string) ($rawItem['item_name'] ?? ''),
                'uom_id' => $uomId,
                'quantity' => (string) ($rawItem['quantity'] ?? ''),
                'is_sole_source' => $isSoleSource,
                'sole_source_reason' => (string) ($rawItem['sole_source_reason'] ?? ''),
                'collapsed' => false,
                'suppliers' => $suppliers,
            ];
        }

        return $hydrated !== [] ? $hydrated : null;
    }

    private function revisionFingerprintFromLoaded(array $loaded): string
    {
        $canvass = $loaded['canvass'];

        return json_encode([
            'procurement_request_id' => (int) ($canvass->canvass_procurement_request_id ?? 0),
            'purpose' => trim((string) ($canvass->canvass_purpose ?? '')),
            'urgency' => RisWorkflow::normalizeUrgency($canvass->canvass_urgency ?? null),
            'items' => $loaded['items']->map(function ($it) {
                return [
                    'item_id' => (int) ($it->item_id ?? 0),
                    'item_name' => trim((string) ($it->canvass_item_name ?: $it->catalog_item_name)),
                    'uom_id' => (int) ($it->uom_id ?? 0),
                    'quantity' => max(1, (int) ($it->canvass_item_quantity ?? 1)),
                    'is_sole_source' => ! empty($it->canvass_item_is_sole_source),
                    'sole_source_reason' => trim((string) ($it->canvass_item_sole_source_reason ?? '')),
                    'suppliers' => $it->suppliers->map(function ($sup) {
                        return [
                            'supplier_id' => (int) ($sup->supplier_id ?? 0),
                            'payment_method' => \App\Support\ProcurementPaymentPath::normalize($sup->canvass_supplier_payment_method ?? null)
                                ?? \App\Support\ProcurementPaymentPath::DIRECT_PAYMENT,
                            'offers' => $sup->offers->map(fn ($o) => [
                                'brand_id' => (int) ($o->brand_id ?? 0),
                                'offer_uom_id' => (int) ($o->offer_uom_id ?? 0),
                                'units_per_pack' => round((float) ($o->offer_units_per_pack ?? 1), 4),
                                'unit_price' => round((float) ($o->offer_unit_price ?? 0), 2),
                            ])->values()->all(),
                        ];
                    })->values()->all(),
                ];
            })->values()->all(),
        ]) ?: '';
    }

    private function revisionFingerprintFromPayload(array $payload): string
    {
        return json_encode([
            'procurement_request_id' => (int) ($payload['procurement_request_id'] ?? 0),
            'purpose' => trim((string) ($payload['purpose'] ?? '')),
            'urgency' => RisWorkflow::normalizeUrgency($payload['urgency'] ?? null),
            'items' => array_values(array_map(function (array $it) {
                return [
                    'item_id' => (int) ($it['item_id'] ?? 0),
                    'item_name' => trim((string) ($it['item_name'] ?? '')),
                    'uom_id' => (int) ($it['uom_id'] ?? 0),
                    'quantity' => max(1, (int) ($it['quantity'] ?? 1)),
                    'is_sole_source' => ! empty($it['is_sole_source']),
                    'sole_source_reason' => trim((string) ($it['sole_source_reason'] ?? '')),
                    'suppliers' => array_values(array_map(function (array $sup) {
                        return [
                            'supplier_id' => (int) ($sup['supplier_id'] ?? 0),
                            'payment_method' => \App\Support\ProcurementPaymentPath::normalize($sup['payment_method'] ?? null)
                                ?? \App\Support\ProcurementPaymentPath::DIRECT_PAYMENT,
                            'offers' => array_values(array_map(fn (array $o) => [
                                'brand_id' => (int) ($o['brand_id'] ?? 0),
                                'offer_uom_id' => (int) ($o['offer_uom_id'] ?? 0),
                                'units_per_pack' => round((float) ($o['units_per_pack'] ?? 1), 4),
                                'unit_price' => round((float) ($o['unit_price'] ?? 0), 2),
                            ], $sup['offers'] ?? [])),
                        ];
                    }, $it['suppliers'] ?? [])),
                ];
            }, $payload['items'] ?? [])),
        ]) ?: '';
    }
}
