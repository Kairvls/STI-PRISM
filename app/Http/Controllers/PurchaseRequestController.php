<?php

namespace App\Http\Controllers;

use App\Support\InputLimits;
use App\Support\ProcurementRequestNumber;
use App\Support\RisWorkflow;
use App\Support\RoleAccess;
use App\Support\WorkflowNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PurchaseRequestController extends Controller
{
    /* =========================================================================
     * PURCHASER PORTAL
     * ========================================================================= */

    public function index(Request $request)
    {
        $archiveView = $request->get('tab') === 'archive';
        $statusFilter = trim((string) $request->get('status', ''));
        $urgencyFilter = trim((string) $request->get('urgency', ''));
        $dateFilter = trim((string) $request->get('date', ''));
        $search = trim((string) $request->get('search', ''));

        $query = DB::table('purchase_requests_table as pr')
            ->where('pr.pr_is_archived', $archiveView ? 1 : 0);

        if (! RoleAccess::isAdmin()) {
            $query->where('pr.pr_requested_by', (int) Auth::id());
        }

        if ($statusFilter !== '' && $statusFilter !== 'all') {
            $query->where('pr.pr_status', $statusFilter);
        }

        if (in_array($urgencyFilter, RisWorkflow::urgencyOptions(), true)) {
            $query->where('pr.pr_urgency', $urgencyFilter);
        }

        if ($dateFilter !== '') {
            $query->whereDate('pr.created_at', $dateFilter);
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($q) use ($like) {
                $q->where('pr.pr_number', 'like', $like)
                    ->orWhere('pr.pr_purpose', 'like', $like)
                    ->orWhere('pr.pr_department', 'like', $like)
                    ->orWhere('pr.pr_requested_by_name', 'like', $like)
                    ->orWhereExists(function ($sub) use ($like) {
                        $sub->select(DB::raw(1))
                            ->from('purchase_request_items_table as pri')
                            ->whereColumn('pri.pr_id', 'pr.pr_id')
                            ->where(function ($iq) use ($like) {
                                $iq->where('pri.item_name', 'like', $like)
                                    ->orWhere('pri.specifications', 'like', $like);
                            });
                    });
            });
        }

        // Importance + Urgency + STACK (newest first)
        $query->orderByRaw("CASE
            WHEN pr.pr_status IN ('Minor Revision', 'Draft') THEN 0
            WHEN pr.pr_status = 'Approved' THEN 1
            WHEN pr.pr_status = 'Submitted' THEN 2
            WHEN pr.pr_status = 'Canvassed' THEN 3
            ELSE 4
        END ASC")
            ->orderByRaw("CASE WHEN pr.pr_urgency = 'Urgent' THEN 0 ELSE 1 END ASC")
            ->orderByDesc('pr.pr_id');

        $requests = $this->hydrateRequests($query->get());

        $countBase = DB::table('purchase_requests_table');
        if (! RoleAccess::isAdmin()) {
            $countBase->where('pr_requested_by', (int) Auth::id());
        }
        $activeCount = (int) (clone $countBase)->where('pr_is_archived', 0)->count();
        $archiveCount = (int) (clone $countBase)->where('pr_is_archived', 1)->count();
        $readyToCanvassCount = (int) (clone $countBase)->where('pr_is_archived', 0)->where('pr_status', 'Approved')->count();

        return view('purchaser.purchase-requests.index', [
            'requests' => $requests,
            'archiveView' => $archiveView,
            'statusFilter' => $statusFilter,
            'urgencyFilter' => $urgencyFilter,
            'dateFilter' => $dateFilter,
            'search' => $search,
            'activeCount' => $activeCount,
            'archiveCount' => $archiveCount,
            'readyToCanvassCount' => $readyToCanvassCount,
            'uoms' => $this->availableUoms(),
            'departments' => $this->availableDepartments(),
            'catalogItems' => $this->availableItems(),
        ]);
    }

    public function store(Request $request)
    {
        $action = $request->input('action', 'submit') === 'draft' ? 'draft' : 'submit';

        $validated = $request->validate([
            'department' => 'nullable|string|max:120',
            'urgency' => 'required|in:Urgent,Non-Urgent',
            'date_needed' => 'nullable|date|after_or_equal:today',
            'purpose' => 'required|string|max:'.InputLimits::NOTES,
            'items' => 'required|array|min:1',
            'items.*.item_name' => 'required|string|max:150',
            'items.*.unit' => 'required|string|max:30',
            'items.*.quantity' => 'required|integer|min:1|max:9999',
            'items.*.specifications' => 'nullable|string|max:255',
        ]);

        $now = now();
        $userId = (int) Auth::id();
        $userName = (string) (Auth::user()->user_full_name ?? 'Purchaser');
        $prNumber = ProcurementRequestNumber::allocate();
        $status = $action === 'submit' ? 'Submitted' : 'Draft';

        $prId = DB::transaction(function () use ($validated, $now, $userId, $userName, $prNumber, $status, $action) {
            $id = (int) DB::table('purchase_requests_table')->insertGetId([
                'pr_number' => $prNumber,
                'pr_status' => $status,
                'pr_department' => trim((string) ($validated['department'] ?? '')) ?: null,
                'pr_purpose' => trim($validated['purpose']),
                'pr_urgency' => $validated['urgency'],
                'pr_date_needed' => $validated['date_needed'] ?? null,
                'pr_requested_by' => $userId,
                'pr_requested_by_name' => $userName,
                'pr_submitted_at' => $action === 'submit' ? $now : null,
                'pr_is_archived' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($validated['items'] as $row) {
                DB::table('purchase_request_items_table')->insert([
                    'pr_id' => $id,
                    'item_name' => mb_substr(trim((string) $row['item_name']), 0, 150),
                    'unit' => mb_substr(trim((string) $row['unit']), 0, 30) ?: 'pcs',
                    'quantity' => max(1, (int) $row['quantity']),
                    'specifications' => filled($row['specifications'] ?? null)
                        ? mb_substr(trim((string) $row['specifications']), 0, 255)
                        : null,
                ]);
            }

            return $id;
        });

        if ($action === 'submit') {
            WorkflowNotifier::toRole(
                WorkflowNotifier::ROLE_SCHOOL_ADMIN,
                'Purchase Request for Approval',
                $prNumber.' ('.count($validated['items']).' item(s)) submitted by '.$userName.' for pre-canvass approval.',
                'purchase_request',
                'purchase_request',
                $prId,
                '/school-admin/purchase-requests?view_pr='.$prId,
                'Procurement'
            );
        }

        return redirect()
            ->route('purchaser.pr.index')
            ->with('success', $action === 'submit'
                ? $prNumber.' submitted to School Administrator for approval before canvassing.'
                : $prNumber.' saved as draft.');
    }

    public function update(Request $request, int $id)
    {
        $record = DB::table('purchase_requests_table')->where('pr_id', $id)->first();
        if (! $record) {
            return back()->with('error', 'Purchase request not found.');
        }

        if (! in_array($record->pr_status, ['Draft', 'Minor Revision'], true)) {
            return back()->with('error', 'Only Draft or Minor Revision purchase requests can be edited.');
        }

        $action = $request->input('action', 'submit') === 'draft' ? 'draft' : 'submit';

        $validated = $request->validate([
            'department' => 'nullable|string|max:120',
            'urgency' => 'required|in:Urgent,Non-Urgent',
            'date_needed' => 'nullable|date',
            'purpose' => 'required|string|max:'.InputLimits::NOTES,
            'items' => 'required|array|min:1',
            'items.*.item_name' => 'required|string|max:150',
            'items.*.unit' => 'required|string|max:30',
            'items.*.quantity' => 'required|integer|min:1|max:9999',
            'items.*.specifications' => 'nullable|string|max:255',
        ]);

        $now = now();
        $status = $action === 'submit' ? 'Submitted' : $record->pr_status;

        DB::transaction(function () use ($id, $record, $validated, $now, $status, $action) {
            DB::table('purchase_requests_table')
                ->where('pr_id', $id)
                ->update([
                    'pr_status' => $status,
                    'pr_department' => trim((string) ($validated['department'] ?? '')) ?: null,
                    'pr_purpose' => trim($validated['purpose']),
                    'pr_urgency' => $validated['urgency'],
                    'pr_date_needed' => $validated['date_needed'] ?? null,
                    'pr_submitted_at' => $action === 'submit' ? $now : $record->pr_submitted_at,
                    'updated_at' => $now,
                ]);

            DB::table('purchase_request_items_table')->where('pr_id', $id)->delete();
            foreach ($validated['items'] as $row) {
                DB::table('purchase_request_items_table')->insert([
                    'pr_id' => $id,
                    'item_name' => mb_substr(trim((string) $row['item_name']), 0, 150),
                    'unit' => mb_substr(trim((string) $row['unit']), 0, 30) ?: 'pcs',
                    'quantity' => max(1, (int) $row['quantity']),
                    'specifications' => filled($row['specifications'] ?? null)
                        ? mb_substr(trim((string) $row['specifications']), 0, 255)
                        : null,
                ]);
            }
        });

        if ($action === 'submit') {
            WorkflowNotifier::toRole(
                WorkflowNotifier::ROLE_SCHOOL_ADMIN,
                'Purchase Request for Approval',
                $record->pr_number.' ('.count($validated['items']).' item(s)) submitted by '.(Auth::user()->user_full_name ?? 'Purchaser').' for pre-canvass approval.',
                'purchase_request',
                'purchase_request',
                $id,
                '/school-admin/purchase-requests?view_pr='.$id,
                'Procurement'
            );
        }

        return redirect()
            ->route('purchaser.pr.index')
            ->with('success', $action === 'submit'
                ? $record->pr_number.' submitted to School Administrator for approval.'
                : $record->pr_number.' updated.');
    }

    public function archive(int $id)
    {
        $record = DB::table('purchase_requests_table')->where('pr_id', $id)->first();
        if (! $record) {
            return back()->with('error', 'Purchase request not found.');
        }

        DB::table('purchase_requests_table')
            ->where('pr_id', $id)
            ->update(['pr_is_archived' => 1, 'updated_at' => now()]);

        return back()->with('success', $record->pr_number.' moved to archive.');
    }

    public function restore(int $id)
    {
        $record = DB::table('purchase_requests_table')->where('pr_id', $id)->first();
        if (! $record) {
            return back()->with('error', 'Purchase request not found.');
        }

        DB::table('purchase_requests_table')
            ->where('pr_id', $id)
            ->update(['pr_is_archived' => 0, 'updated_at' => now()]);

        return back()->with('success', $record->pr_number.' restored.');
    }

    /* =========================================================================
     * SCHOOL ADMINISTRATOR PORTAL
     * ========================================================================= */

    public function adminIndex(Request $request)
    {
        $requestedTab = trim((string) $request->query('tab', ''));
        $search = trim((string) $request->get('search', ''));

        $base = DB::table('purchase_requests_table as pr')
            ->where('pr.pr_is_archived', 0)
            ->where('pr.pr_status', '!=', 'Draft');

        $counts = [
            'all' => (int) (clone $base)->count(),
            'pending' => (int) (clone $base)->where('pr.pr_status', 'Submitted')->count(),
            'approved' => (int) (clone $base)->whereIn('pr.pr_status', ['Approved', 'Canvassed', 'Petty Cash'])->count(),
            'returned' => (int) (clone $base)->whereIn('pr.pr_status', ['Minor Revision', 'Rejected'])->count(),
        ];

        if ($requestedTab === '') {
            $tab = $counts['pending'] > 0 ? 'pending' : 'all';
        } elseif (in_array($requestedTab, ['all', 'pending', 'approved', 'returned'], true)) {
            $tab = $requestedTab;
        } else {
            $tab = $counts['pending'] > 0 ? 'pending' : 'all';
        }

        $query = clone $base;
        if ($tab === 'approved') {
            $query->whereIn('pr.pr_status', ['Approved', 'Canvassed', 'Petty Cash']);
        } elseif ($tab === 'returned') {
            $query->whereIn('pr.pr_status', ['Minor Revision', 'Rejected']);
        } elseif ($tab === 'pending') {
            $query->where('pr.pr_status', 'Submitted');
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($q) use ($like) {
                $q->where('pr.pr_number', 'like', $like)
                    ->orWhere('pr.pr_purpose', 'like', $like)
                    ->orWhere('pr.pr_department', 'like', $like)
                    ->orWhere('pr.pr_requested_by_name', 'like', $like);
            });
        }

        $requests = $this->hydrateRequests(
            $query->orderByRaw("CASE WHEN pr.pr_status = 'Submitted' THEN 0 ELSE 1 END ASC")
                ->orderByRaw("CASE WHEN pr.pr_urgency = 'Urgent' THEN 0 ELSE 1 END ASC")
                ->orderByDesc('pr.pr_id')
                ->get()
        );

        return view('school-admin.purchase-requests.index', [
            'requests' => $requests,
            'tab' => $tab,
            'search' => $search,
            'counts' => $counts,
        ]);
    }

    public function approve(Request $request, int $id)
    {
        $record = DB::table('purchase_requests_table')->where('pr_id', $id)->first();
        if (! $record || $record->pr_status !== 'Submitted') {
            return back()->with('error', 'This purchase request is not awaiting approval.');
        }

        $validated = $request->validate([
            'review_notes' => 'nullable|string|max:'.InputLimits::NOTES,
            'item_quantities' => 'nullable|array',
            'item_quantities.*' => 'required|integer|min:1|max:9999',
        ]);

        $now = now();
        $reviewerName = (string) (Auth::user()->user_full_name ?? 'School Administrator');
        $incomingQuantities = is_array($validated['item_quantities'] ?? null) ? $validated['item_quantities'] : [];
        $baseNotes = trim((string) ($validated['review_notes'] ?? ''));

        $existingItems = $incomingQuantities !== []
            ? DB::table('purchase_request_items_table')
                ->where('pr_id', $id)
                ->get(['pr_item_id', 'item_name', 'quantity'])
            : collect();

        $pendingUpdates = [];
        $adjustments = [];
        foreach ($existingItems as $item) {
            $itemId = (int) $item->pr_item_id;
            if (! array_key_exists($itemId, $incomingQuantities) && ! array_key_exists((string) $itemId, $incomingQuantities)) {
                continue;
            }
            $newQty = max(1, min(9999, (int) ($incomingQuantities[$itemId] ?? $incomingQuantities[(string) $itemId])));
            $oldQty = (int) $item->quantity;
            if ($newQty !== $oldQty) {
                $pendingUpdates[$itemId] = $newQty;
                $adjustments[] = $item->item_name.' ('.$oldQty.' → '.$newQty.')';
            }
        }

        if ($adjustments !== [] && $baseNotes === '') {
            return back()->with('error', 'Please provide review notes explaining the quantity adjustment before approving.');
        }

        DB::transaction(function () use ($id, $pendingUpdates, $adjustments, $baseNotes, $reviewerName, $now) {
            foreach ($pendingUpdates as $itemId => $newQty) {
                DB::table('purchase_request_items_table')
                    ->where('pr_item_id', $itemId)
                    ->where('pr_id', $id)
                    ->update([
                        'quantity' => $newQty,
                        'updated_at' => $now,
                    ]);
            }

            if ($adjustments !== []) {
                $adjLine = 'Quantity adjusted by School Admin: '.implode(', ', $adjustments);
                $finalNotes = $baseNotes !== '' ? ($baseNotes."\n".$adjLine) : $adjLine;
            } else {
                $finalNotes = $baseNotes !== '' ? $baseNotes : null;
            }

            DB::table('purchase_requests_table')
                ->where('pr_id', $id)
                ->update([
                    'pr_status' => 'Approved',
                    'pr_reviewed_by' => (int) Auth::id(),
                    'pr_reviewed_by_name' => $reviewerName,
                    'pr_reviewed_at' => $now,
                    'pr_review_notes' => $finalNotes,
                    'updated_at' => $now,
                ]);
        });

        $notifyBody = $record->pr_number.' was approved by School Administrator. You may now start canvassing suppliers.';
        if ($adjustments !== []) {
            $notifyBody .= ' Adjusted quantities: '.implode(', ', $adjustments).'.';
        }

        WorkflowNotifier::toUser(
            $record->pr_requested_by,
            WorkflowNotifier::ROLE_PURCHASER,
            'Purchase Request Approved — Ready to Canvass',
            $notifyBody,
            'purchase_request_approved',
            'purchase_request',
            $id,
            '/purchaser/purchase-requests?view_pr='.$id,
            'Procurement'
        );

        return redirect()
            ->route('school-admin.pr.index')
            ->with('success', $record->pr_number.' approved. Purchaser can now proceed to Canvass.');
    }

    public function returnForRevision(Request $request, int $id)
    {
        $record = DB::table('purchase_requests_table')->where('pr_id', $id)->first();
        if (! $record || $record->pr_status !== 'Submitted') {
            return back()->with('error', 'This purchase request cannot be returned.');
        }

        $validated = $request->validate([
            'review_notes' => 'required|string|max:'.InputLimits::NOTES,
        ]);

        DB::table('purchase_requests_table')
            ->where('pr_id', $id)
            ->update([
                'pr_status' => 'Minor Revision',
                'pr_reviewed_by' => (int) Auth::id(),
                'pr_reviewed_by_name' => (string) (Auth::user()->user_full_name ?? 'School Administrator'),
                'pr_reviewed_at' => now(),
                'pr_review_notes' => trim($validated['review_notes']),
                'updated_at' => now(),
            ]);

        WorkflowNotifier::toUser(
            $record->pr_requested_by,
            WorkflowNotifier::ROLE_PURCHASER,
            'Purchase Request Returned for Revision',
            $record->pr_number.' was returned by School Administrator: '.trim($validated['review_notes']),
            'purchase_request_returned',
            'purchase_request',
            $id,
            '/purchaser/purchase-requests?view_pr='.$id,
            'Procurement'
        );

        return redirect()
            ->route('school-admin.pr.index')
            ->with('success', $record->pr_number.' returned to Purchaser for revision.');
    }

    public function reject(Request $request, int $id)
    {
        $record = DB::table('purchase_requests_table')->where('pr_id', $id)->first();
        if (! $record || $record->pr_status !== 'Submitted') {
            return back()->with('error', 'This purchase request cannot be rejected.');
        }

        $validated = $request->validate([
            'review_notes' => 'required|string|max:'.InputLimits::NOTES,
        ]);

        DB::table('purchase_requests_table')
            ->where('pr_id', $id)
            ->update([
                'pr_status' => 'Rejected',
                'pr_reviewed_by' => (int) Auth::id(),
                'pr_reviewed_by_name' => (string) (Auth::user()->user_full_name ?? 'School Administrator'),
                'pr_reviewed_at' => now(),
                'pr_review_notes' => trim($validated['review_notes']),
                'updated_at' => now(),
            ]);

        WorkflowNotifier::toUser(
            $record->pr_requested_by,
            WorkflowNotifier::ROLE_PURCHASER,
            'Purchase Request Rejected',
            $record->pr_number.' was rejected by School Administrator: '.trim($validated['review_notes']),
            'purchase_request_rejected',
            'purchase_request',
            $id,
            '/purchaser/purchase-requests?view_pr='.$id,
            'Procurement'
        );

        return redirect()
            ->route('school-admin.pr.index')
            ->with('success', $record->pr_number.' rejected.');
    }

    /* =========================================================================
     * INTERNAL HELPERS
     * ========================================================================= */

    private function hydrateRequests($rows)
    {
        $rows = collect($rows);
        if ($rows->isEmpty()) {
            return $rows;
        }

        $ids = $rows->pluck('pr_id')->all();

        $itemsByPr = DB::table('purchase_request_items_table')
            ->whereIn('pr_id', $ids)
            ->orderBy('pr_item_id')
            ->get()
            ->groupBy('pr_id');

        $canvassIds = $rows->pluck('pr_canvass_id')->filter()->unique()->values();
        $canvassesById = ($canvassIds->isNotEmpty() && Schema::hasTable('canvass_table'))
            ? DB::table('canvass_table')
                ->whereIn('canvass_id', $canvassIds->all())
                ->get(['canvass_id', 'canvass_number', 'canvass_status'])
                ->keyBy('canvass_id')
            : collect();

        $pettyCashIds = $rows->pluck('pr_petty_cash_id')->filter()->unique()->values();
        $pettyCashesById = ($pettyCashIds->isNotEmpty() && Schema::hasTable('petty_cash_requests_table'))
            ? DB::table('petty_cash_requests_table')
                ->whereIn('petty_cash_id', $pettyCashIds->all())
                ->get(['petty_cash_id', 'petty_cash_form_number', 'petty_cash_status'])
                ->keyBy('petty_cash_id')
            : collect();

        return $rows->map(function ($r) use ($itemsByPr, $canvassesById, $pettyCashesById) {
            $items = $itemsByPr->get($r->pr_id, collect())->map(fn ($it) => (object) [
                'pr_item_id' => (int) $it->pr_item_id,
                'item_name' => (string) $it->item_name,
                'unit' => (string) $it->unit,
                'quantity' => (int) $it->quantity,
                'specifications' => (string) ($it->specifications ?? ''),
            ])->values();

            $canvass = ! empty($r->pr_canvass_id) ? $canvassesById->get((int) $r->pr_canvass_id) : null;
            $pettyCash = ! empty($r->pr_petty_cash_id) ? $pettyCashesById->get((int) $r->pr_petty_cash_id) : null;

            return (object) [
                'pr_id' => (int) $r->pr_id,
                'pr_number' => (string) $r->pr_number,
                'status' => (string) $r->pr_status,
                'department' => (string) ($r->pr_department ?? ''),
                'purpose' => (string) ($r->pr_purpose ?? ''),
                'urgency' => (string) ($r->pr_urgency ?? 'Non-Urgent'),
                'petty_cash_id' => ! empty($r->pr_petty_cash_id) ? (int) $r->pr_petty_cash_id : null,
                'petty_cash_number' => $pettyCash ? (string) ($pettyCash->petty_cash_form_number ?? '') : null,
                'date_needed' => $r->pr_date_needed,
                'requester_name' => (string) ($r->pr_requested_by_name ?? 'Purchaser'),
                'submitted_at' => $r->pr_submitted_at,
                'reviewer_name' => $r->pr_reviewed_by_name,
                'reviewed_at' => $r->pr_reviewed_at,
                'review_notes' => (string) ($r->pr_review_notes ?? ''),
                'canvass_id' => $canvass ? (int) $canvass->canvass_id : ($r->pr_canvass_id ? (int) $r->pr_canvass_id : null),
                'canvass_number' => $canvass ? (string) ($canvass->canvass_number ?: ('Canvass #'.$canvass->canvass_id)) : null,
                'canvass_status' => $canvass ? (string) ($canvass->canvass_status ?? '') : null,
                'created_at' => $r->created_at,
                'items' => $items,
            ];
        });
    }

    private function availableUoms(): array
    {
        try {
            if (Schema::hasTable('uom_table')) {
                $list = DB::table('uom_table')->orderBy('uom_name')->pluck('uom_name')->filter()->values()->all();
                if ($list !== []) {
                    return $list;
                }
            }
        } catch (\Throwable $e) {
        }

        return ['pcs', 'box', 'pack', 'set', 'unit', 'bottle', 'roll', 'ream', 'kg', 'liter', 'meter'];
    }

    private function availableDepartments(): array
    {
        try {
            if (Schema::hasTable('departments_table')) {
                $col = Schema::hasColumn('departments_table', 'department_name') ? 'department_name' : 'name';
                $list = DB::table('departments_table')->orderBy($col)->pluck($col)->filter()->values()->all();
                if ($list !== []) {
                    return $list;
                }
            }
        } catch (\Throwable $e) {
        }

        return ['Administration', 'Maintenance & Facilities', 'IT / Computer Lab', 'Academic', 'Library', 'Finance / Accounting', 'Registrar'];
    }

    private function availableItems(): array
    {
        try {
            if (Schema::hasTable('items_table')) {
                $q = DB::table('items_table')->orderByRaw('LOWER(item_name) ASC');
                if (Schema::hasColumn('items_table', 'item_status')) {
                    $q->where('item_status', 'Active');
                }

                return $q->get(['item_id', 'item_name'])
                    ->map(fn ($r) => [
                        'id' => (string) $r->item_id,
                        'name' => (string) $r->item_name,
                    ])
                    ->values()
                    ->all();
            }
        } catch (\Throwable $e) {
        }

        return [];
    }
}
