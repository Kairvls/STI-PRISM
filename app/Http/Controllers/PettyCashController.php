<?php

namespace App\Http\Controllers;

use App\Support\InputLimits;
use App\Support\PettyCashSettings;
use App\Support\UserSignatureLibrary;
use App\Support\WorkflowNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class PettyCashController extends Controller
{
    public const EXPENSE_CATEGORIES = [
        'Office Supplies',
        'Hardware & Maintenance',
        'Janitorial & Cleaning',
        'Transportation & Errands',
        'Meals & Refreshments',
        'Utilities & Emergency',
        'School / Lab Supplies',
        'Other Petty Expense',
    ];

    /* =========================================================================
     * PURCHASER PORTAL
     * ========================================================================= */

    public function index(Request $request)
    {
        $archiveView = $request->get('tab') === 'archive';
        $typeFilter = (string) $request->get('type', 'all');
        $statusFilter = (string) $request->get('status', 'all');
        $dateFilter = trim((string) $request->get('date', ''));
        $search = trim((string) $request->get('search', ''));

        $query = DB::table('petty_cash_requests_table as pc')
            ->where('pc.petty_cash_is_archived', $archiveView ? 1 : 0);

        if (in_array($typeFilter, ['advance', 'reimbursement'], true)) {
            $query->where('pc.petty_cash_type', $typeFilter);
        }

        if ($statusFilter !== '' && $statusFilter !== 'all') {
            $query->where('pc.petty_cash_status', $statusFilter);
        }

        if ($dateFilter !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFilter)) {
            $query->whereDate('pc.petty_cash_date_needed', $dateFilter);
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($q) use ($like) {
                $q->where('pc.petty_cash_form_number', 'like', $like)
                    ->orWhere('pc.petty_cash_purpose', 'like', $like)
                    ->orWhere('pc.petty_cash_supplier_name', 'like', $like)
                    ->orWhere('pc.petty_cash_or_number', 'like', $like)
                    ->orWhere('pc.petty_cash_liquidation_or_number', 'like', $like);
            });
        }

        $requests = $this->hydrateRequests(
            $query->orderByDesc('pc.petty_cash_id')->get()
        );

        $activeCount = (int) DB::table('petty_cash_requests_table')->where('petty_cash_is_archived', 0)->count();
        $archiveCount = (int) DB::table('petty_cash_requests_table')->where('petty_cash_is_archived', 1)->count();
        $pendingLiquidationCount = (int) DB::table('petty_cash_requests_table')
            ->where('petty_cash_is_archived', 0)
            ->whereIn('petty_cash_status', ['Released', 'Liquidation Revision'])
            ->count();

        $uoms = $this->availableUoms();
        $aveCategoryId = null;
        if (Schema::hasTable('equipment_categories_table')) {
            $aveCat = DB::table('equipment_categories_table')
                ->where(function ($q) {
                    $q->whereRaw('LOWER(equipment_category_name) LIKE ?', ['%audio visual%'])
                        ->orWhereRaw('LOWER(equipment_category_name) LIKE ?', ['%audio-visual%'])
                        ->orWhereRaw('LOWER(equipment_category_name) = ?', ['ave'])
                        ->orWhereRaw('LOWER(equipment_category_name) LIKE ?', ['%(ave)%']);
                })
                ->first(['equipment_category_id']);
            if ($aveCat) {
                $aveCategoryId = (int) $aveCat->equipment_category_id;
            }
        }

        $aveItems = [];
        if (Schema::hasTable('items_table')) {
            $itemQ = DB::table('items_table')->where('item_status', 'Active');
            if ($aveCategoryId && Schema::hasColumn('items_table', 'item_category_id')) {
                $tagged = (clone $itemQ)
                    ->where('item_category_id', $aveCategoryId)
                    ->orderByRaw('LOWER(item_name) ASC')
                    ->get(['item_id', 'item_name']);
                $aveItems = ($tagged->isNotEmpty()
                    ? $tagged
                    : $itemQ->orderByRaw('LOWER(item_name) ASC')->get(['item_id', 'item_name'])
                )->map(fn ($it) => ['id' => (string) $it->item_id, 'name' => (string) $it->item_name])->values()->all();
            } else {
                $aveItems = $itemQ->orderByRaw('LOWER(item_name) ASC')
                    ->get(['item_id', 'item_name'])
                    ->map(fn ($it) => ['id' => (string) $it->item_id, 'name' => (string) $it->item_name])
                    ->values()
                    ->all();
            }
        }
        $savedSignatures = UserSignatureLibrary::forUser((int) auth()->id());

        return view('purchaser.petty-cash.index', [
            'requests' => $requests,
            'archiveView' => $archiveView,
            'typeFilter' => $typeFilter,
            'statusFilter' => $statusFilter,
            'dateFilter' => $dateFilter,
            'search' => $search,
            'activeCount' => $activeCount,
            'archiveCount' => $archiveCount,
            'pendingLiquidationCount' => $pendingLiquidationCount,
            'limit' => PettyCashSettings::limit(),
            'fundName' => PettyCashSettings::fundName(),
            'custodianName' => PettyCashSettings::custodianName(),
            'categories' => self::EXPENSE_CATEGORIES,
            'uoms' => $uoms,
            'aveItems' => $aveItems,
            'aveCategoryId' => $aveCategoryId,
            'savedSignatures' => $savedSignatures,
        ]);
    }

    public function store(Request $request)
    {
        $limit = PettyCashSettings::limit();
        $action = $request->input('action', 'submit') === 'draft' ? 'draft' : 'submit';

        $validated = $request->validate([
            'request_type' => 'required|in:advance,reimbursement',
            'expense_category' => 'nullable|string|max:80',
            'purpose' => 'required|string|max:'.InputLimits::NOTES,
            'payee_name' => 'required|string|max:120',
            'expense_date' => 'required|date|after_or_equal:today',
            'petty_cash_fund_name' => 'nullable|string|max:120',
            'petty_cash_custodian_name' => 'nullable|string|max:120',
            'or_number' => 'nullable|string|max:40',
            'requested_amount' => 'nullable|numeric|min:0.01|max:'.$limit,
            'requester_signature' => 'nullable|string',
            'purchase_request_id' => 'nullable|integer|min:1',
            'items' => 'required|array|min:1',
            'items.*.item_description' => 'required|string|max:150',
            'items.*.unit' => 'required|string|max:30',
            'items.*.quantity' => 'required|numeric|min:1|max:999999',
            'items.*.unit_cost' => 'nullable|numeric|min:0|max:'.InputLimits::COST,
            'attachments' => 'nullable|array|max:10',
            'attachments.*' => 'file|max:5120|mimes:jpg,jpeg,png,webp,pdf',
        ]);

        $items = $this->normalizeItems($validated['items'], (string) ($validated['expense_category'] ?? ''));

        if ($validated['request_type'] === 'reimbursement') {
            foreach ($items as $it) {
                if ((float) ($it['unit_cost'] ?? 0) <= 0) {
                    return back()->withInput()->with('error', 'Please enter a valid Unit Cost for every item in a Reimbursement request.');
                }
            }
        }

        $purchaseRequestId = (int) ($validated['purchase_request_id'] ?? 0) ?: null;
        if ($purchaseRequestId && Schema::hasTable('purchase_requests_table') && Schema::hasTable('purchase_request_items_table')) {
            $prRec = DB::table('purchase_requests_table')
                ->where('pr_id', $purchaseRequestId)
                ->where('pr_status', 'Approved')
                ->first(['pr_id', 'pr_number']);
            if ($prRec) {
                $prItems = DB::table('purchase_request_items_table')
                    ->where('pr_id', $purchaseRequestId)
                    ->orderBy('pr_item_id')
                    ->get(['item_name', 'unit', 'quantity'])
                    ->filter(fn ($row) => trim((string) ($row->item_name ?? '')) !== '')
                    ->values();
                if ($prItems->isNotEmpty()) {
                    if (count($items) !== $prItems->count()) {
                        return back()->withInput()->with('error', 'Items cannot be added or removed when linked to approved Purchase Request '.$prRec->pr_number.'.');
                    }
                    foreach ($prItems as $idx => $prItem) {
                        $qty = max(1, (int) ($prItem->quantity ?? 1));
                        $unitCost = (float) ($items[$idx]['unit_cost'] ?? 0);
                        $items[$idx]['item_name'] = mb_substr(trim((string) $prItem->item_name), 0, 150);
                        $items[$idx]['unit'] = mb_substr(trim((string) ($prItem->unit ?? '')) ?: 'pcs', 0, 30);
                        $items[$idx]['quantity'] = $qty;
                        $items[$idx]['line_total'] = round($qty * $unitCost, 2);
                    }
                }
            }
        }

        $itemsSum = round(array_sum(array_column($items, 'line_total')), 2);
        $totalAmount = $validated['request_type'] === 'advance'
            ? round((float) ($validated['requested_amount'] ?? $itemsSum), 2)
            : $itemsSum;

        if ($totalAmount <= 0) {
            return back()->withInput()->with('error', 'Total petty cash amount must be greater than ₱0.00.');
        }

        if ($totalAmount > $limit) {
            return back()->withInput()->with(
                'error',
                'Total amount (₱'.number_format($totalAmount, 2).') exceeds the petty cash limit of ₱'.number_format($limit, 2).'. Purchases above ₱'.number_format($limit, 2).' must go through Purchase Canvass.'
            );
        }

        $hasUploads = $request->hasFile('attachments') && count((array) $request->file('attachments')) > 0;
        if ($action === 'submit' && $validated['request_type'] === 'reimbursement') {
            if (trim((string) ($validated['or_number'] ?? '')) === '') {
                return back()->withInput()->with('error', 'Official Receipt (OR) No. is required when submitting a Reimbursement request.');
            }
            if (! $hasUploads) {
                return back()->withInput()->with('error', 'Please upload at least one Official Receipt image or PDF for Reimbursement.');
            }
        }

        $now = now();
        $userId = (int) auth()->id();
        $userName = (string) (auth()->user()->user_full_name ?? 'Purchaser');
        $formNumber = $this->nextFormNumber();
        $status = $action === 'submit' ? 'Submitted' : 'Draft';

        $pcId = DB::transaction(function () use ($validated, $items, $totalAmount, $now, $userId, $userName, $formNumber, $status, $action, $purchaseRequestId) {
            $id = (int) DB::table('petty_cash_requests_table')->insertGetId([
                'petty_cash_form_number' => $formNumber,
                'petty_cash_type' => $validated['request_type'],
                'petty_cash_status' => $status,
                'petty_cash_fund_name' => trim((string) ($validated['petty_cash_fund_name'] ?? '')) ?: PettyCashSettings::fundName(),
                'petty_cash_custodian_name' => trim((string) ($validated['petty_cash_custodian_name'] ?? '')) ?: PettyCashSettings::custodianName(),
                'petty_cash_purpose' => trim($validated['purpose']),
                'petty_cash_total_amount' => $totalAmount,
                'petty_cash_supplier_name' => trim($validated['payee_name']),
                'petty_cash_or_number' => trim((string) ($validated['or_number'] ?? '')) ?: null,
                'petty_cash_date_needed' => $validated['expense_date'],
                'petty_cash_requested_by' => $userId,
                'petty_cash_requested_by_name' => $userName,
                'petty_cash_requested_by_signature' => $this->cleanSignature($validated['requester_signature'] ?? null),
                'petty_cash_submitted_at' => $action === 'submit' ? $now : null,
                'petty_cash_is_archived' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($items as $item) {
                DB::table('petty_cash_request_items_table')->insert([
                    'petty_cash_id' => $id,
                    'item_name' => $item['item_name'],
                    'quantity' => $item['quantity'],
                    'unit' => $item['unit'],
                    'unit_cost' => $item['unit_cost'],
                    'line_total' => $item['line_total'],
                    'expense_description' => $item['expense_description'],
                ]);
            }

            if ($purchaseRequestId && Schema::hasTable('purchase_requests_table')) {
                $prUpdate = [
                    'pr_status' => 'Petty Cash',
                    'updated_at' => $now,
                ];
                if (Schema::hasColumn('purchase_requests_table', 'pr_petty_cash_id')) {
                    $prUpdate['pr_petty_cash_id'] = $id;
                }
                DB::table('purchase_requests_table')
                    ->where('pr_id', $purchaseRequestId)
                    ->where('pr_status', 'Approved')
                    ->update($prUpdate);
            }

            return $id;
        });

        $this->storeAttachments($request, $pcId, 'request', 'attachments');

        if ($action === 'submit') {
            $typeLabel = $validated['request_type'] === 'reimbursement' ? 'Petty Cash Reimbursement' : 'Petty Cash Request';
            WorkflowNotifier::toRole(
                WorkflowNotifier::ROLE_PETTY_CASH_OFFICER,
                $typeLabel.' Submitted',
                $formNumber.' (₱'.number_format($totalAmount, 2).') submitted by '.$userName.' for review and fund release.',
                'petty_cash',
                'petty_cash',
                $pcId,
                '/petty-cash?view_pc='.$pcId,
                'Procurement'
            );
        }

        return redirect()
            ->route('purchaser.pc.index')
            ->with('success', $action === 'submit'
                ? $formNumber.' submitted to Petty Cash Officer.'
                : $formNumber.' saved as draft.');
    }

    public function update(Request $request, int $id)
    {
        $record = DB::table('petty_cash_requests_table')->where('petty_cash_id', $id)->first();
        if (! $record) {
            return back()->with('error', 'Petty cash request not found.');
        }

        if (! in_array($record->petty_cash_status, ['Draft', 'Minor Revision'], true)) {
            return back()->with('error', 'Only Draft or Minor Revision requests can be edited.');
        }

        $limit = PettyCashSettings::limit();
        $action = $request->input('action', 'submit') === 'draft' ? 'draft' : 'submit';

        $validated = $request->validate([
            'request_type' => 'required|in:advance,reimbursement',
            'expense_category' => 'nullable|string|max:80',
            'purpose' => 'required|string|max:'.InputLimits::NOTES,
            'payee_name' => 'required|string|max:120',
            'expense_date' => 'required|date|after_or_equal:today',
            'petty_cash_fund_name' => 'nullable|string|max:120',
            'petty_cash_custodian_name' => 'nullable|string|max:120',
            'or_number' => 'nullable|string|max:40',
            'requested_amount' => 'nullable|numeric|min:0.01|max:'.$limit,
            'requester_signature' => 'nullable|string',
            'purchase_request_id' => 'nullable|integer|min:1',
            'items' => 'required|array|min:1',
            'items.*.item_description' => 'required|string|max:150',
            'items.*.unit' => 'required|string|max:30',
            'items.*.quantity' => 'required|numeric|min:1|max:999999',
            'items.*.unit_cost' => 'nullable|numeric|min:0|max:'.InputLimits::COST,
            'attachments' => 'nullable|array|max:10',
            'attachments.*' => 'file|max:5120|mimes:jpg,jpeg,png,webp,pdf',
            'delete_attachments' => 'nullable|array',
            'delete_attachments.*' => 'integer',
        ]);

        $items = $this->normalizeItems($validated['items'], (string) ($validated['expense_category'] ?? ''));
        if ($validated['request_type'] === 'reimbursement') {
            foreach ($items as $it) {
                if ((float) ($it['unit_cost'] ?? 0) <= 0) {
                    return back()->withInput()->with('error', 'Please enter a valid Unit Cost for every item in a Reimbursement request.');
                }
            }
        }
        $itemsSum = round(array_sum(array_column($items, 'line_total')), 2);
        $totalAmount = $validated['request_type'] === 'advance'
            ? round((float) ($validated['requested_amount'] ?? $itemsSum), 2)
            : $itemsSum;

        if ($totalAmount <= 0) {
            return back()->withInput()->with('error', 'Total petty cash amount must be greater than ₱0.00.');
        }

        if ($totalAmount > $limit) {
            return back()->withInput()->with(
                'error',
                'Total amount (₱'.number_format($totalAmount, 2).') exceeds the petty cash limit of ₱'.number_format($limit, 2).'.'
            );
        }

        $deleteIds = array_map('intval', (array) ($validated['delete_attachments'] ?? []));
        $remainingExisting = (int) DB::table('petty_cash_attachments_table')
            ->where('petty_cash_id', $id)
            ->where('attachment_kind', 'request')
            ->when(count($deleteIds) > 0, fn ($q) => $q->whereNotIn('petty_cash_attachment_id', $deleteIds))
            ->count();
        $newUploadsCount = $request->hasFile('attachments') ? count((array) $request->file('attachments')) : 0;

        if ($action === 'submit' && $validated['request_type'] === 'reimbursement') {
            if (trim((string) ($validated['or_number'] ?? '')) === '') {
                return back()->withInput()->with('error', 'Official Receipt (OR) No. is required when submitting a Reimbursement request.');
            }
            if (($remainingExisting + $newUploadsCount) < 1) {
                return back()->withInput()->with('error', 'Please upload at least one Official Receipt image or PDF for Reimbursement.');
            }
        }

        $now = now();
        $status = $action === 'submit' ? 'Submitted' : $record->petty_cash_status;

        DB::transaction(function () use ($id, $record, $validated, $items, $totalAmount, $now, $status, $action) {
            DB::table('petty_cash_requests_table')
                ->where('petty_cash_id', $id)
                ->update([
                    'petty_cash_type' => $validated['request_type'],
                    'petty_cash_status' => $status,
                    'petty_cash_fund_name' => trim((string) ($validated['petty_cash_fund_name'] ?? '')) ?: PettyCashSettings::fundName(),
                    'petty_cash_custodian_name' => trim((string) ($validated['petty_cash_custodian_name'] ?? '')) ?: PettyCashSettings::custodianName(),
                    'petty_cash_purpose' => trim($validated['purpose']),
                    'petty_cash_total_amount' => $totalAmount,
                    'petty_cash_supplier_name' => trim($validated['payee_name']),
                    'petty_cash_or_number' => trim((string) ($validated['or_number'] ?? '')) ?: null,
                    'petty_cash_date_needed' => $validated['expense_date'],
                    'petty_cash_requested_by_signature' => $this->cleanSignature($validated['requester_signature'] ?? null) ?: $record->petty_cash_requested_by_signature,
                    'petty_cash_submitted_at' => $action === 'submit' ? $now : $record->petty_cash_submitted_at,
                    'updated_at' => $now,
                ]);

            DB::table('petty_cash_request_items_table')->where('petty_cash_id', $id)->delete();
            foreach ($items as $item) {
                DB::table('petty_cash_request_items_table')->insert([
                    'petty_cash_id' => $id,
                    'item_name' => $item['item_name'],
                    'quantity' => $item['quantity'],
                    'unit' => $item['unit'],
                    'unit_cost' => $item['unit_cost'],
                    'line_total' => $item['line_total'],
                    'expense_description' => $item['expense_description'],
                ]);
            }
        });

        $this->deleteAttachmentsByIds($id, $deleteIds);
        $this->storeAttachments($request, $id, 'request', 'attachments');

        if ($action === 'submit') {
            $typeLabel = $validated['request_type'] === 'reimbursement' ? 'Petty Cash Reimbursement' : 'Petty Cash Request';
            WorkflowNotifier::toRole(
                WorkflowNotifier::ROLE_PETTY_CASH_OFFICER,
                $typeLabel.' Submitted',
                $record->petty_cash_form_number.' (₱'.number_format($totalAmount, 2).') submitted by '.(auth()->user()->user_full_name ?? 'Purchaser').' for review and fund release.',
                'petty_cash',
                'petty_cash',
                $id,
                '/petty-cash?view_pc='.$id,
                'Procurement'
            );
        }

        return redirect()
            ->route('purchaser.pc.index')
            ->with('success', $action === 'submit'
                ? $record->petty_cash_form_number.' submitted to Petty Cash Officer.'
                : $record->petty_cash_form_number.' updated.');
    }

    public function submitLiquidation(Request $request, int $id)
    {
        $record = DB::table('petty_cash_requests_table')->where('petty_cash_id', $id)->first();
        if (! $record) {
            return back()->with('error', 'Petty cash record not found.');
        }

        $rr = (\App\Support\PettyCashWorkflowSync::rrSupportsPettyCash())
            ? DB::table('receiving_reports_table')
                ->where('receiving_report_petty_cash_id', $id)
                ->where(function ($q) {
                    $q->whereNull('receiving_report_is_archived')->orWhere('receiving_report_is_archived', 0);
                })
                ->orderByDesc('receiving_report_id')
                ->first()
            : null;

        if (! $rr || ! in_array($rr->receiving_report_status, ['Completed', 'Accepted'], true)) {
            return redirect()
                ->to('/purchaser/receiving-reports?selected_pc='.$id)
                ->with('error', 'Please submit a Receiving Report and have it verified by the Receiving Officer before filing a Liquidation Report.');
        }

        return redirect()
            ->to('/purchaser/liquidation-reports?selected_rr='.(int) $rr->receiving_report_id)
            ->with('info', 'Petty Cash Liquidations are now submitted through Liquidation Reports for Accounting approval.');
    }

    public function archive(int $id)
    {
        $record = DB::table('petty_cash_requests_table')->where('petty_cash_id', $id)->first();
        if (! $record) {
            return back()->with('error', 'Petty cash record not found.');
        }

        $rrDone = false;
        if ($record->petty_cash_status === 'Released' && Schema::hasTable('receiving_reports_table')) {
            $rrDone = DB::table('receiving_reports_table')
                ->where('receiving_report_petty_cash_id', $id)
                ->whereIn('receiving_report_status', ['Completed', 'Accepted'])
                ->exists();
        }
        if ($record->petty_cash_status !== 'Completed' && ! $rrDone) {
            return back()->with('error', 'Only completed petty cash records can be archived.');
        }

        DB::table('petty_cash_requests_table')
            ->where('petty_cash_id', $id)
            ->update(['petty_cash_is_archived' => 1, 'updated_at' => now()]);

        return back()->with('success', $record->petty_cash_form_number.' moved to archive.');
    }

    public function restore(int $id)
    {
        $record = DB::table('petty_cash_requests_table')->where('petty_cash_id', $id)->first();
        if (! $record) {
            return back()->with('error', 'Petty cash record not found.');
        }

        DB::table('petty_cash_requests_table')
            ->where('petty_cash_id', $id)
            ->update(['petty_cash_is_archived' => 0, 'updated_at' => now()]);

        return back()->with('success', $record->petty_cash_form_number.' restored.');
    }

    /* =========================================================================
     * SCHOOL ADMINISTRATOR PORTAL
     * ========================================================================= */

    public function adminIndex(Request $request)
    {
        $tab = (string) $request->get('tab', 'pending');
        $search = trim((string) $request->get('search', ''));

        $base = DB::table('petty_cash_requests_table as pc')->where('pc.petty_cash_is_archived', 0);

        $counts = [
            'pending' => (int) (clone $base)->where('pc.petty_cash_status', 'Submitted')->count(),
            'approved' => (int) (clone $base)->whereIn('pc.petty_cash_status', ['Approved', 'Ready for Release', 'Released', 'Liquidation Submitted', 'Liquidation Revision', 'Completed'])->count(),
            'returned' => (int) (clone $base)->whereIn('pc.petty_cash_status', ['Minor Revision', 'Rejected'])->count(),
        ];

        $query = clone $base;
        if ($tab === 'approved') {
            $query->whereIn('pc.petty_cash_status', ['Approved', 'Ready for Release', 'Released', 'Liquidation Submitted', 'Liquidation Revision', 'Completed']);
        } elseif ($tab === 'returned') {
            $query->whereIn('pc.petty_cash_status', ['Minor Revision', 'Rejected']);
        } else {
            $tab = 'pending';
            $query->where('pc.petty_cash_status', 'Submitted');
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($q) use ($like) {
                $q->where('pc.petty_cash_form_number', 'like', $like)
                    ->orWhere('pc.petty_cash_purpose', 'like', $like)
                    ->orWhere('pc.petty_cash_supplier_name', 'like', $like);
            });
        }

        $requests = $this->hydrateRequests($query->orderByDesc('pc.petty_cash_id')->get());
        $savedSignatures = UserSignatureLibrary::forUser((int) auth()->id());

        return view('school-admin.petty-cash.index', [
            'requests' => $requests,
            'tab' => $tab,
            'search' => $search,
            'counts' => $counts,
            'limit' => PettyCashSettings::limit(),
            'savedSignatures' => $savedSignatures,
        ]);
    }

    public function approve(Request $request, int $id)
    {
        $record = DB::table('petty_cash_requests_table')->where('petty_cash_id', $id)->first();
        if (! $record || $record->petty_cash_status !== 'Submitted') {
            return back()->with('error', 'This petty cash request is not awaiting approval.');
        }

        $validated = $request->validate([
            'review_notes' => 'nullable|string|max:'.InputLimits::NOTES,
            'approver_signature' => 'nullable|string',
        ]);

        $now = now();
        $approverName = (string) (auth()->user()->user_full_name ?? 'School Administrator');

        DB::table('petty_cash_requests_table')
            ->where('petty_cash_id', $id)
            ->update([
                'petty_cash_status' => 'Approved',
                'petty_cash_approved_by' => (int) auth()->id(),
                'petty_cash_approved_by_name' => $approverName,
                'petty_cash_approved_at' => $now,
                'petty_cash_approved_by_signature' => $this->cleanSignature($validated['approver_signature'] ?? null),
                'petty_cash_revision_notes' => trim((string) ($validated['review_notes'] ?? '')) ?: null,
                'updated_at' => $now,
            ]);

        $typeLabel = $record->petty_cash_type === 'reimbursement' ? 'Petty Cash Reimbursement' : 'Petty Cash Request';

        WorkflowNotifier::toRole(
            WorkflowNotifier::ROLE_PETTY_CASH_OFFICER,
            'Approved '.$typeLabel.' Ready for Release',
            $record->petty_cash_form_number.' (₱'.number_format((float) $record->petty_cash_total_amount, 2).') has been approved by School Administrator and is ready for fund release.',
            'petty_cash_approved',
            'petty_cash',
            $id,
            '/petty-cash?tab=release&view_pc='.$id,
            'Procurement'
        );

        WorkflowNotifier::toUser(
            $record->petty_cash_requested_by,
            WorkflowNotifier::ROLE_PURCHASER,
            $typeLabel.' Approved',
            $record->petty_cash_form_number.' was approved by School Administrator and forwarded to Petty Cash Officer for fund release.',
            'petty_cash_approved',
            'petty_cash',
            $id,
            '/purchaser/petty-cash?view_pc='.$id,
            'Procurement'
        );

        return redirect()
            ->route('school-admin.pc.index')
            ->with('success', $record->petty_cash_form_number.' approved and sent to Petty Cash Officer for fund release.');
    }

    public function returnForRevision(Request $request, int $id)
    {
        $record = DB::table('petty_cash_requests_table')->where('petty_cash_id', $id)->first();
        if (! $record || $record->petty_cash_status !== 'Submitted') {
            return back()->with('error', 'This petty cash request cannot be returned.');
        }

        $validated = $request->validate([
            'review_notes' => 'required|string|max:'.InputLimits::NOTES,
        ]);

        DB::table('petty_cash_requests_table')
            ->where('petty_cash_id', $id)
            ->update([
                'petty_cash_status' => 'Minor Revision',
                'petty_cash_revision_notes' => trim($validated['review_notes']),
                'updated_at' => now(),
            ]);

        WorkflowNotifier::toUser(
            $record->petty_cash_requested_by,
            WorkflowNotifier::ROLE_PURCHASER,
            'Petty Cash Returned for Revision',
            $record->petty_cash_form_number.' was returned by Petty Cash Officer: '.trim($validated['review_notes']),
            'petty_cash_returned',
            'petty_cash',
            $id,
            '/purchaser/petty-cash?view_pc='.$id,
            'Procurement'
        );

        return redirect()
            ->route('petty-cash.index')
            ->with('success', $record->petty_cash_form_number.' returned to Purchaser for revision.');
    }

    public function reject(Request $request, int $id)
    {
        $record = DB::table('petty_cash_requests_table')->where('petty_cash_id', $id)->first();
        if (! $record || $record->petty_cash_status !== 'Submitted') {
            return back()->with('error', 'This petty cash request cannot be rejected.');
        }

        $validated = $request->validate([
            'review_notes' => 'required|string|max:'.InputLimits::NOTES,
        ]);

        DB::table('petty_cash_requests_table')
            ->where('petty_cash_id', $id)
            ->update([
                'petty_cash_status' => 'Rejected',
                'petty_cash_revision_notes' => trim($validated['review_notes']),
                'updated_at' => now(),
            ]);

        WorkflowNotifier::toUser(
            $record->petty_cash_requested_by,
            WorkflowNotifier::ROLE_PURCHASER,
            'Petty Cash Request Rejected',
            $record->petty_cash_form_number.' was rejected by Petty Cash Officer: '.trim($validated['review_notes']),
            'petty_cash_rejected',
            'petty_cash',
            $id,
            '/purchaser/petty-cash?view_pc='.$id,
            'Procurement'
        );

        return redirect()
            ->route('petty-cash.index')
            ->with('success', $record->petty_cash_form_number.' rejected.');
    }

    /* =========================================================================
     * PETTY CASH OFFICER PORTAL
     * ========================================================================= */

    public function officerDashboard()
    {
        $base = DB::table('petty_cash_requests_table as pc')
            ->where(function ($q) {
                $q->where('pc.petty_cash_is_archived', 0)
                    ->orWhereIn('pc.petty_cash_status', ['Released', 'Liquidation Submitted', 'Liquidation Revision']);
            })
            ->whereNotIn('pc.petty_cash_status', ['Draft', 'Minor Revision', 'Rejected']);

        $allRows = (clone $base)->orderByDesc('pc.petty_cash_id')->get();
        $hydrated = $this->hydrateRequests($allRows);

        $awaitingRelease = $hydrated->filter(fn ($r) => in_array($r->status, ['Submitted', 'Approved', 'Ready for Release'], true))->values();
        $inProgress = $hydrated->filter(fn ($r) => in_array($r->status, ['Released', 'Liquidation Submitted', 'Liquidation Revision'], true))->values();
        $completed = $hydrated->filter(fn ($r) => $r->status === 'Completed')->values();

        $monthStart = now()->startOfMonth();
        $completedThisMonth = $completed->filter(function ($r) use ($monthStart) {
            $ts = $r->verified_at ?? $r->released_at ?? null;
            return $ts && \Illuminate\Support\Carbon::parse($ts)->gte($monthStart);
        })->values();

        $advances = $hydrated->filter(fn ($r) => $r->request_type === 'advance');
        $reimbursements = $hydrated->filter(fn ($r) => $r->request_type === 'reimbursement');

        $releasedTotal = $hydrated
            ->filter(fn ($r) => in_array($r->status, ['Released', 'Liquidation Submitted', 'Liquidation Revision', 'Completed'], true))
            ->sum(fn ($r) => (float) ($r->released_amount ?? $r->total_amount));

        $changeReturnedTotal = $hydrated->sum(fn ($r) => (float) ($r->change_returned ?? 0));

        $awaitingRrCount = $inProgress->filter(fn ($r) => empty($r->rr_id) || ! in_array($r->rr_status, ['Completed', 'Accepted'], true))->count();
        $awaitingLiqCount = $inProgress->filter(fn ($r) => ! empty($r->rr_id) && in_array($r->rr_status, ['Completed', 'Accepted'], true) && empty($r->liq_id))->count();
        $accountingReviewCount = $inProgress->filter(fn ($r) => $r->status === 'Liquidation Submitted')->count();

        return view('petty-cash-officer.dashboard', [
            'stats' => [
                'awaiting_release_count' => $awaitingRelease->count(),
                'awaiting_release_amount' => round((float) $awaitingRelease->sum('total_amount'), 2),
                'in_progress_count' => $inProgress->count(),
                'in_progress_amount' => round((float) $inProgress->sum(fn ($r) => (float) ($r->released_amount ?? $r->total_amount)), 2),
                'completed_month_count' => $completedThisMonth->count(),
                'completed_month_amount' => round((float) $completedThisMonth->sum(fn ($r) => (float) ($r->actual_spent ?? $r->released_amount ?? $r->total_amount)), 2),
                'completed_total_count' => $completed->count(),
                'released_total_amount' => round((float) $releasedTotal, 2),
                'change_returned_total' => round((float) $changeReturnedTotal, 2),
                'advance_count' => $advances->count(),
                'advance_amount' => round((float) $advances->sum('total_amount'), 2),
                'reimbursement_count' => $reimbursements->count(),
                'reimbursement_amount' => round((float) $reimbursements->sum('total_amount'), 2),
                'total_count' => $hydrated->count(),
                'awaiting_rr_count' => $awaitingRrCount,
                'awaiting_liq_count' => $awaitingLiqCount,
                'accounting_review_count' => $accountingReviewCount,
            ],
            'releaseQueue' => $awaitingRelease->take(6),
            'recentRecords' => $hydrated->take(6),
            'limit' => PettyCashSettings::limit(),
            'fundName' => PettyCashSettings::fundName(),
            'custodianName' => PettyCashSettings::custodianName(),
        ]);
    }

    public function officerIndex(Request $request)
    {
        $requestedTab = trim((string) $request->query('tab', ''));
        $typeFilter = (string) $request->get('type', 'all');
        $statusFilter = (string) $request->get('status', 'all');
        $dateFilter = trim((string) $request->get('date', ''));
        $search = trim((string) $request->get('search', ''));

        $base = DB::table('petty_cash_requests_table as pc')
            ->where(function ($q) {
                $q->where('pc.petty_cash_is_archived', 0)
                    ->orWhereIn('pc.petty_cash_status', ['Released', 'Liquidation Submitted', 'Liquidation Revision']);
            })
            ->where('pc.petty_cash_status', '!=', 'Draft');

        $counts = [
            'release' => (int) (clone $base)->whereIn('pc.petty_cash_status', ['Submitted', 'Approved', 'Ready for Release'])->count(),
            'liquidation' => (int) (clone $base)->whereIn('pc.petty_cash_status', ['Released', 'Liquidation Submitted', 'Liquidation Revision'])->count(),
            'pending_verify' => (int) (clone $base)->where('pc.petty_cash_status', 'Liquidation Submitted')->count(),
            'completed' => (int) (clone $base)->where('pc.petty_cash_status', 'Completed')->count(),
            'all' => (int) (clone $base)->count(),
        ];

        $tab = $requestedTab !== ''
            ? $requestedTab
            : ($counts['release'] > 0 ? 'release' : ($counts['liquidation'] > 0 ? 'liquidation' : 'all'));

        $query = clone $base;
        if ($tab === 'completed') {
            $query->where('pc.petty_cash_status', 'Completed');
        } elseif ($tab === 'liquidation') {
            $query->whereIn('pc.petty_cash_status', ['Released', 'Liquidation Submitted', 'Liquidation Revision']);
        } elseif ($tab === 'all') {
            $tab = 'all';
        } else {
            $tab = 'release';
            $query->whereIn('pc.petty_cash_status', ['Submitted', 'Approved', 'Ready for Release']);
        }

        if (in_array($typeFilter, ['advance', 'reimbursement'], true)) {
            $query->where('pc.petty_cash_type', $typeFilter);
        }

        if ($statusFilter !== '' && $statusFilter !== 'all') {
            $query->where('pc.petty_cash_status', $statusFilter);
        }

        if ($dateFilter !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFilter)) {
            $query->whereDate('pc.petty_cash_date_needed', $dateFilter);
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($q) use ($like) {
                $q->where('pc.petty_cash_form_number', 'like', $like)
                    ->orWhere('pc.petty_cash_purpose', 'like', $like)
                    ->orWhere('pc.petty_cash_supplier_name', 'like', $like)
                    ->orWhere('pc.petty_cash_or_number', 'like', $like)
                    ->orWhere('pc.petty_cash_liquidation_or_number', 'like', $like);
            });
        }

        $requests = $this->hydrateRequests($query->orderByDesc('pc.petty_cash_id')->get());
        $savedSignatures = UserSignatureLibrary::forUser((int) auth()->id());

        return view('petty-cash-officer.index', [
            'requests' => $requests,
            'tab' => $tab,
            'typeFilter' => $typeFilter,
            'statusFilter' => $statusFilter,
            'dateFilter' => $dateFilter,
            'search' => $search,
            'counts' => $counts,
            'limit' => PettyCashSettings::limit(),
            'fundName' => PettyCashSettings::fundName(),
            'custodianName' => PettyCashSettings::custodianName(),
            'settingLogs' => PettyCashSettings::recentLogs(30),
            'savedSignatures' => $savedSignatures,
        ]);
    }

    public function markReady(Request $request, int $id)
    {
        $record = DB::table('petty_cash_requests_table')->where('petty_cash_id', $id)->first();
        if (! $record || ! in_array($record->petty_cash_status, ['Submitted', 'Approved'], true)) {
            return back()->with('error', 'Only pending requests can be marked ready for release.');
        }

        DB::table('petty_cash_requests_table')
            ->where('petty_cash_id', $id)
            ->update([
                'petty_cash_status' => 'Ready for Release',
                'petty_cash_ready_by' => (int) auth()->id(),
                'petty_cash_ready_at' => now(),
                'updated_at' => now(),
            ]);

        WorkflowNotifier::toUser(
            $record->petty_cash_requested_by,
            WorkflowNotifier::ROLE_PURCHASER,
            'Petty Cash Ready for Release',
            $record->petty_cash_form_number.' (₱'.number_format((float) $record->petty_cash_total_amount, 2).') is ready for pickup at the Petty Cash Officer.',
            'petty_cash_ready',
            'petty_cash',
            $id,
            '/purchaser/petty-cash?view_pc='.$id,
            'Procurement'
        );

        return back()->with('success', $record->petty_cash_form_number.' marked Ready for Release.');
    }

    public function markReleased(Request $request, int $id)
    {
        $record = DB::table('petty_cash_requests_table')->where('petty_cash_id', $id)->first();
        if (! $record || ! in_array($record->petty_cash_status, ['Submitted', 'Approved', 'Ready for Release'], true)) {
            return back()->with('error', 'This petty cash request is not ready for fund release.');
        }

        $maxRelease = min((float) $record->petty_cash_total_amount, PettyCashSettings::limit());

        $validated = $request->validate([
            'released_amount' => 'nullable|numeric|min:0.01|max:'.$maxRelease,
            'release_notes' => 'nullable|string|max:'.InputLimits::NOTES,
            'releaser_signature' => 'nullable|string',
        ]);

        $releasedAmount = round((float) ($validated['released_amount'] ?? $record->petty_cash_total_amount), 2);
        $now = now();
        $releaserName = (string) (auth()->user()->user_full_name ?? 'Petty Cash Officer');

        DB::table('petty_cash_requests_table')
            ->where('petty_cash_id', $id)
            ->update([
                'petty_cash_status' => 'Released',
                'petty_cash_released_amount' => $releasedAmount,
                'petty_cash_released_by' => (int) auth()->id(),
                'petty_cash_released_by_name' => $releaserName,
                'petty_cash_released_at' => $now,
                'petty_cash_ready_at' => $record->petty_cash_ready_at ?? $now,
                'petty_cash_released_by_signature' => $this->cleanSignature($validated['releaser_signature'] ?? null),
                'petty_cash_release_remarks' => trim((string) ($validated['release_notes'] ?? '')) ?: null,
                'updated_at' => $now,
            ]);

        WorkflowNotifier::toUser(
            $record->petty_cash_requested_by,
            WorkflowNotifier::ROLE_PURCHASER,
            'Petty Cash Funds Released — Receiving Report Required',
            $record->petty_cash_form_number.' (₱'.number_format($releasedAmount, 2).') has been released. After purchasing, submit a Receiving Report for Receiving Officer verification, then file your Liquidation Report to Accounting.',
            'petty_cash_released',
            'petty_cash',
            $id,
            '/purchaser/receiving-reports?selected_pc='.$id,
            'Procurement'
        );

        return back()->with('success', $record->petty_cash_form_number.' marked as Funds Released (₱'.number_format($releasedAmount, 2).'). Awaiting Purchaser Receiving Report & Accounting Liquidation.');
    }

    public function officerSubmitLiquidation(Request $request, int $id)
    {
        $record = DB::table('petty_cash_requests_table')->where('petty_cash_id', $id)->first();
        if (! $record || ! in_array($record->petty_cash_status, ['Released', 'Liquidation Revision'], true)) {
            return back()->with('error', 'This petty cash record is not eligible for liquidation submission.');
        }

        // Resolve linked Receiving Report (must be accepted/completed before liquidating)
        $rr = null;
        if (Schema::hasTable('receiving_reports_table')) {
            $rrId = (int) ($record->petty_cash_receiving_report_id ?? 0);
            if ($rrId > 0) {
                $rr = DB::table('receiving_reports_table')->where('receiving_report_id', $rrId)->first();
            } elseif (Schema::hasColumn('receiving_reports_table', 'receiving_report_petty_cash_id')) {
                $rr = DB::table('receiving_reports_table')
                    ->where('receiving_report_petty_cash_id', $id)
                    ->orderByDesc('receiving_report_id')
                    ->first();
            }
        }

        $rrStatus = (string) ($rr->receiving_report_status ?? '');
        if (! $rr || ! in_array($rrStatus, ['Completed', 'Accepted'], true)) {
            return back()->with('error', 'Receiving Report must be accepted by the Receiving Officer before submitting Liquidation to Accounting.');
        }
        if (Schema::hasColumn('receiving_reports_table', 'receiving_report_petty_cash_id')
            && (int) ($rr->receiving_report_petty_cash_id ?? 0) !== $id
        ) {
            return back()->with('error', 'The linked Receiving Report belongs to a different Petty Cash request.');
        }
        if (\App\Support\BackOrders::supported()
            && ($openBackOrders = (int) (\App\Support\BackOrders::unresolvedCounts([(int) $rr->receiving_report_id])[(int) $rr->receiving_report_id] ?? 0)) > 0
        ) {
            return back()->with('error', 'The Receiving Report still has '.$openBackOrders.' unresolved back order'.($openBackOrders === 1 ? '' : 's').'. Resolve them before submitting Liquidation to Accounting.');
        }

        $releasedAmount = round((float) ($record->petty_cash_released_amount ?? $record->petty_cash_total_amount), 2);

        $validated = $request->validate([
            'or_number' => 'nullable|string|max:60',
            'actual_spent' => 'nullable|numeric|min:0.01|max:'.$releasedAmount,
            'item_unit_costs' => 'nullable|array',
            'item_unit_costs.*' => 'nullable|numeric|min:0|max:'.InputLimits::COST,
            'change_or_number' => 'nullable|string|max:60',
            'liquidation_purpose' => 'nullable|string|max:500',
            'charge_to_account' => 'nullable|string|max:120',
            'activity_end_date' => 'nullable|date',
            'submitted_by_signature' => 'nullable|string|max:2000000',
            'liquidation_notes' => 'nullable|string|max:'.InputLimits::NOTES,
            'receipt_files' => 'nullable|array|max:10',
            'receipt_files.*' => 'file|max:5120|mimes:jpg,jpeg,png,webp,pdf',
        ]);

        $orNumber = trim((string) ($validated['or_number'] ?? ''));
        if ($orNumber === '' && $record->petty_cash_type === 'reimbursement') {
            $orNumber = trim((string) ($record->petty_cash_or_number ?? ''));
        }
        if ($orNumber === '' && ! empty($rr->receiving_report_or_number)) {
            $orNumber = trim((string) $rr->receiving_report_or_number);
        }
        if ($orNumber === '') {
            return back()->withInput()->with('error', 'Official Receipt (OR) No. is required before submitting Liquidation to Accounting.');
        }

        $existingPcAtts = DB::table('petty_cash_attachments_table')
            ->where('petty_cash_id', $id)
            ->orderBy('petty_cash_attachment_id')
            ->get();
        $hasRrOrFile = ! empty($rr->receiving_report_or_attachment_path);
        $hasNewFiles = $request->hasFile('receipt_files') && count((array) $request->file('receipt_files')) > 0;
        if (! $hasNewFiles && $existingPcAtts->isEmpty() && ! $hasRrOrFile) {
            return back()->withInput()->with('error', 'Please upload at least one Official Receipt image or PDF.');
        }

        $pcItems = DB::table('petty_cash_request_items_table')
            ->where('petty_cash_id', $id)
            ->orderBy('petty_cash_item_id')
            ->get();

        $incomingCosts = is_array($validated['item_unit_costs'] ?? null) ? $validated['item_unit_costs'] : [];
        $computedSpent = 0.0;
        $updatedItemRows = [];
        foreach ($pcItems as $it) {
            $itId = (int) $it->petty_cash_item_id;
            $qty = max(1, (float) ($it->quantity ?? 1));
            $unitCost = array_key_exists($itId, $incomingCosts)
                ? round((float) $incomingCosts[$itId], 2)
                : (array_key_exists((string) $itId, $incomingCosts)
                    ? round((float) $incomingCosts[(string) $itId], 2)
                    : round((float) ($it->unit_cost ?? 0), 2));
            $lineTotal = round($qty * $unitCost, 2);
            $computedSpent += $lineTotal;
            $updatedItemRows[] = [
                'id' => $itId,
                'item_name' => (string) $it->item_name,
                'unit' => (string) ($it->unit ?? 'pcs'),
                'quantity' => $qty,
                'unit_cost' => $unitCost,
                'line_total' => $lineTotal,
            ];
        }
        $computedSpent = round($computedSpent, 2);

        $actualSpent = $computedSpent > 0
            ? $computedSpent
            : round((float) ($validated['actual_spent'] ?? $releasedAmount), 2);

        if ($actualSpent <= 0 || $actualSpent > $releasedAmount + 0.009) {
            return back()->withInput()->with('error', 'Actual spent (₱'.number_format($actualSpent, 2).') must be between ₱0.01 and the released amount (₱'.number_format($releasedAmount, 2).').');
        }
        if ($record->petty_cash_type === 'reimbursement' && abs($actualSpent - $releasedAmount) > 0.009) {
            return back()->withInput()->with('error', 'Reimbursement liquidation must equal the reimbursed amount of ₱'.number_format($releasedAmount, 2).' (actual spent is ₱'.number_format($actualSpent, 2).').');
        }

        $changeReturned = round(max(0, $releasedAmount - $actualSpent), 2);
        $changeOrNo = trim((string) ($validated['change_or_number'] ?? '')) ?: null;
        if ($changeReturned > 0.009 && $changeOrNo === null) {
            return back()->withInput()->with('error', 'Unused cash is ₱'.number_format($changeReturned, 2).'. Enter Change Return OR / Ref No. before submitting to Accounting.');
        }
        $chargeToAccount = trim((string) ($validated['charge_to_account'] ?? '')) ?: null;
        $activityEndDate = trim((string) ($validated['activity_end_date'] ?? '')) ?: null;
        $submittedSig = $this->cleanSignature($validated['submitted_by_signature'] ?? null);
        if (! \App\Support\RisWorkflow::isDrawnSignature((string) $submittedSig)) {
            return back()->withInput()->with('error', 'Please add your signature (draw, upload, or select a saved signature) before submitting Liquidation to Accounting.');
        }
        $notes = trim((string) ($validated['liquidation_notes'] ?? '')) ?: null;
        $now = now();
        $officerName = (string) (auth()->user()->user_full_name ?? 'Petty Cash Officer');
        $customPurpose = trim((string) ($validated['liquidation_purpose'] ?? ''));

        $liqInfo = DB::transaction(function () use (
            $request, $record, $rr, $id, $updatedItemRows, $releasedAmount, $actualSpent, $changeReturned,
            $orNumber, $changeOrNo, $chargeToAccount, $activityEndDate, $submittedSig, $notes, $now, $officerName,
            $customPurpose
        ) {
            foreach ($updatedItemRows as $uRow) {
                DB::table('petty_cash_request_items_table')
                    ->where('petty_cash_item_id', $uRow['id'])
                    ->update([
                        'unit_cost' => $uRow['unit_cost'],
                        'line_total' => $uRow['line_total'],
                    ]);
            }

            if ($request->hasFile('receipt_files')) {
                $this->storeAttachments($request, $id, 'liquidation', 'receipt_files');
            }

            $existingLiqId = (int) ($record->petty_cash_liquidation_report_id ?? 0);
            $existingLiq = $existingLiqId > 0
                ? DB::table('liquidation_reports_table')->where('liquidation_report_id', $existingLiqId)->first()
                : DB::table('liquidation_reports_table')
                    ->where('liquidation_report_receiving_report_id', (int) $rr->receiving_report_id)
                    ->where('liquidation_report_is_archived', 0)
                    ->first();

            $formNo = \App\Support\LrFormNumber::allocateOnSubmit($existingLiq?->liquidation_report_form_number ?? null);
            $purposeLine = $customPurpose !== ''
                ? $customPurpose
                : ($record->petty_cash_form_number.' — '.trim((string) ($record->petty_cash_purpose ?? '')));
            $dateReleased = $record->petty_cash_released_at
                ? \Carbon\Carbon::parse($record->petty_cash_released_at)->toDateString()
                : $now->toDateString();

            $deadlineDate = \Carbon\Carbon::parse($activityEndDate ?: $dateReleased)
                ->addDays(\App\Support\LiquidationDeadline::DAYS)
                ->toDateString();
            $daysLapsed = \App\Support\LiquidationDeadline::daysLapsed($deadlineDate, $now->toDateString());

            $liqPayload = [
                'liquidation_report_receiving_report_id' => (int) $rr->receiving_report_id,
                'liquidation_report_employee_name' => (string) ($record->petty_cash_requested_by_name ?? 'Purchaser'),
                'liquidation_report_cheque_number' => (string) $record->petty_cash_form_number,
                'liquidation_report_purpose' => $purposeLine,
                'liquidation_report_amount_advance' => $releasedAmount,
                'liquidation_report_date_released' => $dateReleased,
                'liquidation_report_date_submitted' => $now->toDateString(),
                'liquidation_report_cash_returned_or_no' => $changeOrNo,
                'liquidation_report_submitted_by_signature' => $submittedSig ?: $officerName,
                'liquidation_report_submitted_by_date' => $now->toDateString(),
                'liquidation_report_status' => 'Submitted',
                'liquidation_report_review_stage' => 'accounting',
                'liquidation_report_submitted_by' => (int) auth()->id(),
                'liquidation_report_submitted_at' => $now,
                'liquidation_report_summary_amt_advanced' => $releasedAmount,
                'liquidation_report_summary_actual_expense' => $actualSpent,
                'liquidation_report_summary_balance' => $changeReturned,
                'liquidation_report_is_archived' => 0,
                'liquidation_report_updated_at' => $now,
            ];
            if ($chargeToAccount !== null && Schema::hasColumn('liquidation_reports_table', 'liquidation_report_charge_to_account')) {
                $liqPayload['liquidation_report_charge_to_account'] = $chargeToAccount;
            }
            if ($activityEndDate !== null && Schema::hasColumn('liquidation_reports_table', 'liquidation_report_activity_end_date')) {
                $liqPayload['liquidation_report_activity_end_date'] = $activityEndDate;
            }
            if (Schema::hasColumn('liquidation_reports_table', 'liquidation_report_submission_deadline')) {
                $liqPayload['liquidation_report_submission_deadline'] = $deadlineDate;
            }
            if (Schema::hasColumn('liquidation_reports_table', 'liquidation_report_days_lapse')) {
                $liqPayload['liquidation_report_days_lapse'] = $daysLapsed;
            }
            if (Schema::hasColumn('liquidation_reports_table', 'liquidation_report_form_number')) {
                $liqPayload['liquidation_report_form_number'] = $formNo;
            }
            if (Schema::hasColumn('liquidation_reports_table', 'liquidation_report_request_no')) {
                $liqPayload['liquidation_report_request_no'] = (string) $record->petty_cash_form_number;
            }
            if (Schema::hasColumn('liquidation_reports_table', 'liquidation_report_revision_notes')) {
                $liqPayload['liquidation_report_revision_notes'] = null;
            }

            if ($existingLiq) {
                $liqId = (int) $existingLiq->liquidation_report_id;
                DB::table('liquidation_reports_table')
                    ->where('liquidation_report_id', $liqId)
                    ->update($liqPayload);
            } else {
                $liqPayload['liquidation_report_created_by'] = (int) auth()->id();
                $liqPayload['liquidation_report_created_at'] = $now;
                $liqId = (int) DB::table('liquidation_reports_table')->insertGetId($liqPayload);
            }

            // Populate liquidation_report_items_table (reconcile Advance Allocation & Variance to Released Amount)
            DB::table('liquidation_report_items_table')->where('liquidation_report_id', $liqId)->delete();
            $liqItemRows = [];
            $itemCount = count($updatedItemRows);
            $totalActualLines = array_reduce($updatedItemRows, function ($carry, $r) use ($itemCount, $actualSpent) {
                $la = $r['line_total'] > 0 ? $r['line_total'] : ($itemCount === 1 ? $actualSpent : 0);

                return $carry + $la;
            }, 0.0);
            $allocatedAdv = 0.0;
            foreach ($updatedItemRows as $idx => $uRow) {
                $lineActual = $uRow['line_total'] > 0 ? $uRow['line_total'] : ($itemCount === 1 ? $actualSpent : 0);
                if ($itemCount === 1) {
                    $lineAdvance = $releasedAmount;
                } elseif ($idx === $itemCount - 1) {
                    $lineAdvance = round($releasedAmount - $allocatedAdv, 2);
                } elseif ($totalActualLines > 0) {
                    $lineAdvance = round($releasedAmount * ($lineActual / $totalActualLines), 2);
                } else {
                    $lineAdvance = round($releasedAmount / $itemCount, 2);
                }
                $allocatedAdv = round($allocatedAdv + $lineAdvance, 2);
                $lineVariance = round($lineActual - $lineAdvance, 2);
                $liqItemRows[] = [
                    'liquidation_report_id' => $liqId,
                    'liquidation_item_particulars' => $uRow['quantity'].' '.$uRow['unit'].' '.$uRow['item_name'],
                    'liquidation_item_particulars_amount' => $lineAdvance,
                    'liquidation_item_actual_breakdown_amount' => $lineActual,
                    'liquidation_item_actual_total_amount' => $lineActual,
                    'liquidation_item_variance' => $lineVariance,
                    'liquidation_item_ref_no' => $orNumber,
                ];
            }
            if ($liqItemRows !== []) {
                DB::table('liquidation_report_items_table')->insert($liqItemRows);
            }

            // Copy all Petty Cash attachments (including auto-fetched Reimbursement OR files) into Liquidation attachments
            if (Schema::hasTable('liquidation_report_attachments_table')) {
                $allPcAtts = DB::table('petty_cash_attachments_table')
                    ->where('petty_cash_id', $id)
                    ->orderBy('petty_cash_attachment_id')
                    ->get();
                $existingLiqAttNames = DB::table('liquidation_report_attachments_table')
                    ->where('liquidation_report_id', $liqId)
                    ->pluck('liquidation_attachment_original_name')
                    ->map(fn ($n) => mb_strtolower((string) $n))
                    ->all();

                foreach ($allPcAtts as $att) {
                    $origName = (string) $att->original_name;
                    if (in_array(mb_strtolower($origName), $existingLiqAttNames, true)) {
                        continue;
                    }
                    $srcPath = (string) $att->file_path;
                    $destPath = $srcPath;
                    if ($srcPath !== '' && Storage::disk('public')->exists($srcPath)) {
                        $ext = pathinfo($origName, PATHINFO_EXTENSION);
                        $newPath = 'liquidation/'.$liqId.'/'.uniqid('pc_or_', true).($ext ? '.'.$ext : '');
                        if (Storage::disk('public')->copy($srcPath, $newPath)) {
                            $destPath = $newPath;
                        }
                    }
                    DB::table('liquidation_report_attachments_table')->insert([
                        'liquidation_report_id' => $liqId,
                        'liquidation_attachment_original_name' => $origName,
                        'liquidation_attachment_path' => $destPath,
                        'liquidation_attachment_mime_type' => $att->mime_type,
                        'liquidation_attachment_size' => (int) ($att->file_size ?? 0),
                        'liquidation_attachment_uploaded_by' => (int) auth()->id(),
                        'liquidation_attachment_created_at' => $now,
                    ]);
                }

                // Also auto-fetch & copy the linked Receiving Report's Official Receipt attachment (if present)
                $rrOrPath = trim((string) ($rr->receiving_report_or_attachment_path ?? ''));
                if ($rrOrPath !== '') {
                    $rrOrName = trim((string) ($rr->receiving_report_or_attachment_name ?? '')) ?: basename($rrOrPath);
                    if (! in_array(mb_strtolower($rrOrName), $existingLiqAttNames, true)) {
                        $destPath = $rrOrPath;
                        if (Storage::disk('public')->exists($rrOrPath)) {
                            $ext = pathinfo($rrOrName, PATHINFO_EXTENSION);
                            $newPath = 'liquidation/'.$liqId.'/'.uniqid('rr_or_', true).($ext ? '.'.$ext : '');
                            if (Storage::disk('public')->copy($rrOrPath, $newPath)) {
                                $destPath = $newPath;
                            }
                        }
                        DB::table('liquidation_report_attachments_table')->insert([
                            'liquidation_report_id' => $liqId,
                            'liquidation_attachment_original_name' => $rrOrName,
                            'liquidation_attachment_path' => $destPath,
                            'liquidation_attachment_mime_type' => $rr->receiving_report_or_attachment_mime ?? null,
                            'liquidation_attachment_size' => Storage::disk('public')->exists($rrOrPath) ? (int) Storage::disk('public')->size($rrOrPath) : 0,
                            'liquidation_attachment_uploaded_by' => (int) auth()->id(),
                            'liquidation_attachment_created_at' => $now,
                        ]);
                    }
                }
            }

            $pcUpdate = [
                'petty_cash_status' => 'Liquidation Submitted',
                'petty_cash_liquidation_or_number' => $orNumber,
                'petty_cash_actual_spent' => $actualSpent,
                'petty_cash_change_amount' => $changeReturned,
                'petty_cash_change_or_number' => $changeOrNo,
                'petty_cash_liquidation_remarks' => $notes,
                'petty_cash_liquidated_at' => $now,
                'petty_cash_liquidation_revision_notes' => null,
                'updated_at' => $now,
            ];
            if (Schema::hasColumn('petty_cash_requests_table', 'petty_cash_liquidation_report_id')) {
                $pcUpdate['petty_cash_liquidation_report_id'] = $liqId;
            }
            DB::table('petty_cash_requests_table')
                ->where('petty_cash_id', $id)
                ->update($pcUpdate);

            return ['liq_id' => $liqId, 'form_no' => $formNo];
        });

        $ref = $liqInfo['form_no'] ?: ('LIQ #'.$liqInfo['liq_id']);
        WorkflowNotifier::toRole(
            WorkflowNotifier::ROLE_ACCOUNTING,
            'Petty Cash Liquidation Submitted for Verification',
            $ref.' ('.$record->petty_cash_form_number.', ₱'.number_format($actualSpent, 2).') was submitted by '.$officerName.' for verification.',
            'liquidation_submitted',
            'liquidation_report',
            $liqInfo['liq_id'],
            '/accounting/liquidation-reports',
            'Accounting'
        );

        return redirect()
            ->route('petty-cash.index', ['tab' => 'liquidation'])
            ->with('success', $ref.' submitted to Accounting for verification.');
    }

    /**
     * True while the Liquidation Report linked to this PCV is still in Accounting's review queue.
     */
    public static function liquidationWithAccounting(object $record): bool
    {
        $liqId = (int) ($record->petty_cash_liquidation_report_id ?? 0);
        if ($liqId < 1 || ! Schema::hasTable('liquidation_reports_table')) {
            return false;
        }

        return DB::table('liquidation_reports_table')
            ->where('liquidation_report_id', $liqId)
            ->whereIn('liquidation_report_status', \App\Support\AccountingAttentionSummary::LIQ_INCOMING)
            ->where(function ($q) {
                $q->whereNull('liquidation_report_review_stage')->orWhere('liquidation_report_review_stage', 'accounting');
            })
            ->where(function ($q) {
                $q->whereNull('liquidation_report_is_archived')->orWhere('liquidation_report_is_archived', 0);
            })
            ->exists();
    }

    public function verifyLiquidation(Request $request, int $id)
    {
        $record = DB::table('petty_cash_requests_table')->where('petty_cash_id', $id)->first();
        if (! $record || $record->petty_cash_status !== 'Liquidation Submitted') {
            return back()->with('error', 'This record does not have a pending liquidation to verify.');
        }
        if (self::liquidationWithAccounting($record)) {
            return back()->with('error', 'This liquidation is still with Accounting. Verify it after Accounting finishes the review.');
        }

        $validated = $request->validate([
            'verification_notes' => 'nullable|string|max:'.InputLimits::NOTES,
            'verifier_signature' => 'nullable|string',
        ]);

        $now = now();
        $verifierName = (string) (auth()->user()->user_full_name ?? 'Petty Cash Officer');

        DB::table('petty_cash_requests_table')
            ->where('petty_cash_id', $id)
            ->update([
                'petty_cash_status' => 'Completed',
                'petty_cash_verified_by' => (int) auth()->id(),
                'petty_cash_verified_by_name' => $verifierName,
                'petty_cash_verified_at' => $now,
                'petty_cash_verified_by_signature' => $this->cleanSignature($validated['verifier_signature'] ?? null),
                'petty_cash_liquidation_revision_notes' => trim((string) ($validated['verification_notes'] ?? '')) ?: null,
                'updated_at' => $now,
            ]);

        WorkflowNotifier::toUser(
            $record->petty_cash_requested_by,
            WorkflowNotifier::ROLE_PURCHASER,
            'Petty Cash Liquidation Completed',
            $record->petty_cash_form_number.' liquidation has been verified and closed by the Petty Cash Officer.',
            'petty_cash_completed',
            'petty_cash',
            $id,
            '/purchaser/petty-cash?view_pc='.$id,
            'Procurement'
        );

        return back()->with('success', $record->petty_cash_form_number.' liquidation verified and marked Completed.');
    }

    public function returnLiquidation(Request $request, int $id)
    {
        $record = DB::table('petty_cash_requests_table')->where('petty_cash_id', $id)->first();
        if (! $record || $record->petty_cash_status !== 'Liquidation Submitted') {
            return back()->with('error', 'This liquidation cannot be returned.');
        }
        if (self::liquidationWithAccounting($record)) {
            return back()->with('error', 'This liquidation is still with Accounting. Return it after Accounting finishes the review.');
        }

        $validated = $request->validate([
            'verification_notes' => 'required|string|max:'.InputLimits::NOTES,
        ]);

        DB::table('petty_cash_requests_table')
            ->where('petty_cash_id', $id)
            ->update([
                'petty_cash_status' => 'Liquidation Revision',
                'petty_cash_liquidation_revision_notes' => trim($validated['verification_notes']),
                'updated_at' => now(),
            ]);

        WorkflowNotifier::toUser(
            $record->petty_cash_requested_by,
            WorkflowNotifier::ROLE_PURCHASER,
            'Petty Cash Liquidation Returned',
            $record->petty_cash_form_number.' liquidation was returned by Petty Cash Officer: '.trim($validated['verification_notes']),
            'petty_cash_liquidation_returned',
            'petty_cash',
            $id,
            '/purchaser/petty-cash?view_pc='.$id,
            'Procurement'
        );

        return back()->with('success', $record->petty_cash_form_number.' liquidation returned to Purchaser for revision.');
    }

    public function updateSettings(Request $request)
    {
        $oldLimit = PettyCashSettings::limit();

        $validated = $request->validate([
            'petty_cash_limit' => 'required|numeric|min:1|max:'.InputLimits::COST,
            'petty_cash_fund_name' => 'required|string|max:120',
            'petty_cash_custodian_name' => 'nullable|string|max:120',
            'reason' => 'nullable|string|max:'.InputLimits::NOTES,
        ]);

        $newLimit = round((float) $validated['petty_cash_limit'], 2);
        $reason = trim((string) ($validated['reason'] ?? ''));

        if (abs($newLimit - $oldLimit) > 0.001 && $reason === '') {
            return back()->with('error', 'Please provide a reason when changing the Petty Cash limit.');
        }

        $userId = (int) auth()->id();
        PettyCashSettings::save(
            $newLimit,
            $validated['petty_cash_fund_name'],
            $validated['petty_cash_custodian_name'] ?? null,
            $userId
        );

        if (abs($newLimit - $oldLimit) > 0.001) {
            PettyCashSettings::recordChange($oldLimit, $newLimit, $reason, $userId);
        }

        return back()->with('success', 'Petty cash settings updated (Limit: ₱'.number_format($newLimit, 2).').');
    }

    /* =========================================================================
     * SHARED ATTACHMENT PREVIEW / DOWNLOAD
     * ========================================================================= */

    public function downloadAttachment(int $id, int $attachmentId)
    {
        $att = DB::table('petty_cash_attachments_table')
            ->where('petty_cash_id', $id)
            ->where('petty_cash_attachment_id', $attachmentId)
            ->first();

        if (! $att || ! Storage::disk('public')->exists($att->file_path)) {
            abort(404, 'Attachment not found.');
        }

        $safeName = preg_replace('/[^\w.\- ()]/', '_', (string) $att->original_name) ?: 'attachment';
        $fullPath = Storage::disk('public')->path($att->file_path);

        return response()->file($fullPath, [
            'Content-Type' => $att->mime_type ?: 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="'.$safeName.'"',
        ]);
    }

    /* =========================================================================
     * INTERNAL HELPERS
     * ========================================================================= */

    private function nextFormNumber(): string
    {
        $prefix = 'PCV-'.now()->format('Ym').'-';
        $last = DB::table('petty_cash_requests_table')
            ->where('petty_cash_form_number', 'like', $prefix.'%')
            ->orderByDesc('petty_cash_id')
            ->value('petty_cash_form_number');

        $seq = 1;
        if (is_string($last) && str_starts_with($last, $prefix)) {
            $num = (int) substr($last, strlen($prefix));
            if ($num > 0) {
                $seq = $num + 1;
            }
        }

        return $prefix.str_pad((string) $seq, 5, '0', STR_PAD_LEFT);
    }

    private function normalizeItems(array $rawItems, string $category): array
    {
        $items = [];
        foreach ($rawItems as $row) {
            $qty = max(1, (int) round((float) ($row['quantity'] ?? 1)));
            $cost = round((float) ($row['unit_cost'] ?? 0), 2);
            $items[] = [
                'item_name' => mb_substr(trim((string) ($row['item_description'] ?? '')), 0, 150),
                'unit' => mb_substr(trim((string) ($row['unit'] ?? 'pcs')), 0, 30),
                'quantity' => $qty,
                'unit_cost' => $cost,
                'line_total' => round($qty * $cost, 2),
                'expense_description' => mb_substr(trim($category), 0, 255),
            ];
        }

        return $items;
    }

    private function cleanSignature(?string $sig): ?string
    {
        $sig = trim((string) $sig);
        if ($sig === '' || ! str_starts_with($sig, 'data:image/')) {
            return null;
        }

        return $sig;
    }

    private function storeAttachments(Request $request, int $pcId, string $kind, string $field): void
    {
        if (! $request->hasFile($field)) {
            return;
        }

        $files = $request->file($field);
        if (! is_array($files)) {
            $files = [$files];
        }

        $now = now();
        $userId = (int) auth()->id();

        foreach ($files as $file) {
            if (! $file || ! $file->isValid()) {
                continue;
            }
            $path = $file->store('petty-cash/'.$pcId, 'public');
            DB::table('petty_cash_attachments_table')->insert([
                'petty_cash_id' => $pcId,
                'attachment_kind' => $kind,
                'original_name' => $file->getClientOriginalName(),
                'file_path' => $path,
                'mime_type' => $file->getClientMimeType(),
                'file_size' => (int) $file->getSize(),
                'uploaded_by' => $userId,
                'created_at' => $now,
            ]);
        }
    }

    private function deleteAttachmentsByIds(int $pcId, array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $rows = DB::table('petty_cash_attachments_table')
            ->where('petty_cash_id', $pcId)
            ->whereIn('petty_cash_attachment_id', $ids)
            ->get();

        foreach ($rows as $row) {
            if ($row->file_path && Storage::disk('public')->exists($row->file_path)) {
                Storage::disk('public')->delete($row->file_path);
            }
        }

        DB::table('petty_cash_attachments_table')
            ->where('petty_cash_id', $pcId)
            ->whereIn('petty_cash_attachment_id', $ids)
            ->delete();
    }

    private function hydrateRequests($rows)
    {
        $rows = collect($rows);
        if ($rows->isEmpty()) {
            return $rows;
        }

        $ids = $rows->pluck('petty_cash_id')->all();

        $itemsByPc = DB::table('petty_cash_request_items_table')
            ->whereIn('petty_cash_id', $ids)
            ->orderBy('petty_cash_item_id')
            ->get()
            ->groupBy('petty_cash_id');

        $attsByPc = DB::table('petty_cash_attachments_table')
            ->whereIn('petty_cash_id', $ids)
            ->orderBy('petty_cash_attachment_id')
            ->get()
            ->groupBy('petty_cash_id');

        $rrByPc = collect();
        $rrItemsByRr = collect();
        $liqByRr = collect();
        if (\App\Support\PettyCashWorkflowSync::rrSupportsPettyCash()) {
            $rrSelect = ['receiving_report_id', 'receiving_report_petty_cash_id', 'receiving_report_form_number', 'receiving_report_status'];
            foreach ([
                'receiving_report_received_from',
                'receiving_report_or_number',
                'receiving_report_or_amount',
                'receiving_report_check_amount',
                'receiving_report_change_amount',
                'receiving_report_or_attachment_path',
                'receiving_report_or_attachment_name',
            ] as $optCol) {
                if (Schema::hasColumn('receiving_reports_table', $optCol)) {
                    $rrSelect[] = $optCol;
                }
            }
            $rrRows = DB::table('receiving_reports_table')
                ->whereIn('receiving_report_petty_cash_id', $ids)
                ->where(function ($q) {
                    $q->whereNull('receiving_report_is_archived')->orWhere('receiving_report_is_archived', 0);
                })
                ->orderByDesc('receiving_report_id')
                ->get($rrSelect);

            foreach ($rrRows as $rrRow) {
                $pid = (int) $rrRow->receiving_report_petty_cash_id;
                if (! $rrByPc->has($pid)) {
                    $rrByPc->put($pid, $rrRow);
                }
            }

            $rrIds = $rrByPc->pluck('receiving_report_id')->filter()->values();
            if ($rrIds->isNotEmpty() && Schema::hasTable('receiving_report_items_table')) {
                $rrItemCols = ['receiving_report_item_id', 'receiving_report_id', 'receiving_report_item_article', 'receiving_report_item_unit', 'receiving_report_item_quantity'];
                foreach ([
                    'receiving_report_item_unit_price',
                    'receiving_report_item_brand',
                    'receiving_report_item_supplier_name',
                    'receiving_report_item_serial_number',
                ] as $optItemCol) {
                    if (Schema::hasColumn('receiving_report_items_table', $optItemCol)) {
                        $rrItemCols[] = $optItemCol;
                    }
                }
                $rrItemsByRr = DB::table('receiving_report_items_table')
                    ->whereIn('receiving_report_id', $rrIds->all())
                    ->orderBy('receiving_report_item_id')
                    ->get($rrItemCols)
                    ->groupBy('receiving_report_id');
            }
            if ($rrIds->isNotEmpty() && Schema::hasTable('liquidation_reports_table')) {
                $liqRows = DB::table('liquidation_reports_table')
                    ->whereIn('liquidation_report_receiving_report_id', $rrIds->all())
                    ->where(function ($q) {
                        $q->whereNull('liquidation_report_is_archived')->orWhere('liquidation_report_is_archived', 0);
                    })
                    ->orderByDesc('liquidation_report_id')
                    ->get(['liquidation_report_id', 'liquidation_report_receiving_report_id', 'liquidation_report_form_number', 'liquidation_report_status', 'liquidation_report_review_stage']);

                foreach ($liqRows as $liqRow) {
                    $rid = (int) $liqRow->liquidation_report_receiving_report_id;
                    if (! $liqByRr->has($rid)) {
                        $liqByRr->put($rid, $liqRow);
                    }
                }
            }
        }

        return $rows->map(function ($r) use ($itemsByPc, $attsByPc, $rrByPc, $rrItemsByRr, $liqByRr) {
            $linkedRr = $rrByPc->get((int) $r->petty_cash_id);
            $linkedLiq = $linkedRr ? $liqByRr->get((int) $linkedRr->receiving_report_id) : null;
            $rrItemList = $linkedRr ? $rrItemsByRr->get((int) $linkedRr->receiving_report_id, collect())->values() : collect();
            $rrFallbackSupplier = $linkedRr ? trim((string) ($linkedRr->receiving_report_received_from ?? '')) : '';
            $rawItems = $itemsByPc->get($r->petty_cash_id, collect())->values();
            $items = $rawItems->map(function ($it, $idx) use ($rrItemList, $rrFallbackSupplier) {
                $itemKey = mb_strtolower(trim((string) $it->item_name));
                $matchedRrItem = $rrItemList->first(fn ($ri) => mb_strtolower(trim((string) ($ri->receiving_report_item_article ?? ''))) === $itemKey)
                    ?? $rrItemList->get($idx);
                $qty = (float) $it->quantity;
                $unitCost = (float) $it->unit_cost;
                if ($unitCost <= 0 && $matchedRrItem && isset($matchedRrItem->receiving_report_item_unit_price) && (float) $matchedRrItem->receiving_report_item_unit_price > 0) {
                    $unitCost = round((float) $matchedRrItem->receiving_report_item_unit_price, 2);
                }
                $subtotal = $unitCost > 0 ? round($qty * $unitCost, 2) : (float) $it->line_total;
                $brand = $matchedRrItem ? trim((string) ($matchedRrItem->receiving_report_item_brand ?? '')) : '';
                $supplierName = $matchedRrItem ? trim((string) ($matchedRrItem->receiving_report_item_supplier_name ?? '')) : '';
                if ($supplierName === '') {
                    $supplierName = $rrFallbackSupplier;
                }
                $serialNumber = $matchedRrItem ? trim((string) ($matchedRrItem->receiving_report_item_serial_number ?? '')) : '';

                return (object) [
                    'item_id' => (int) $it->petty_cash_item_id,
                    'item_description' => (string) $it->item_name,
                    'unit' => (string) $it->unit,
                    'quantity' => $qty,
                    'unit_cost' => $unitCost,
                    'subtotal' => $subtotal,
                    'brand' => $brand,
                    'supplier_name' => $supplierName,
                    'serial_number' => $serialNumber,
                    'expense_description' => (string) ($it->expense_description ?? ''),
                ];
            })->values();

            $allAtts = $attsByPc->get($r->petty_cash_id, collect())->map(fn ($att) => (object) [
                'attachment_id' => (int) $att->petty_cash_attachment_id,
                'attachment_kind' => (string) $att->attachment_kind,
                'original_name' => (string) $att->original_name,
                'file_path' => (string) $att->file_path,
                'mime_type' => (string) ($att->mime_type ?? ''),
                'file_size' => (int) ($att->file_size ?? 0),
            ])->values();

            $category = (string) (optional($items->first())->expense_description ?: 'Other Petty Expense');

            return (object) [
                'pc_id' => (int) $r->petty_cash_id,
                'pc_form_number' => (string) $r->petty_cash_form_number,
                'request_type' => (string) $r->petty_cash_type,
                'status' => (string) $r->petty_cash_status,
                'petty_cash_fund_name' => (string) ($r->petty_cash_fund_name ?? ''),
                'petty_cash_custodian_name' => (string) ($r->petty_cash_custodian_name ?? ''),
                'expense_category' => $category,
                'purpose' => (string) ($r->petty_cash_purpose ?? ''),
                'payee_name' => (string) ($r->petty_cash_supplier_name ?? $r->petty_cash_requested_by_name ?? ''),
                'expense_date' => $r->petty_cash_date_needed,
                'total_amount' => (float) $r->petty_cash_total_amount,
                'released_amount' => $r->petty_cash_released_amount !== null ? (float) $r->petty_cash_released_amount : null,
                'actual_spent' => $r->petty_cash_actual_spent !== null ? (float) $r->petty_cash_actual_spent : null,
                'change_returned' => $r->petty_cash_change_amount !== null ? (float) $r->petty_cash_change_amount : null,
                'or_number' => (string) ($r->petty_cash_liquidation_or_number ?: ($r->petty_cash_or_number ?: ($linkedRr->receiving_report_or_number ?? ''))),
                'change_or_number' => (string) ($r->petty_cash_change_or_number ?? ''),
                'review_notes' => (string) ($r->petty_cash_revision_notes ?? ''),
                'release_notes' => (string) ($r->petty_cash_release_remarks ?? ''),
                'liquidation_notes' => (string) ($r->petty_cash_liquidation_remarks ?? ''),
                'verification_notes' => (string) ($r->petty_cash_liquidation_revision_notes ?? ''),
                'requester_name' => (string) ($r->petty_cash_requested_by_name ?? 'Purchaser'),
                'approver_name' => $r->petty_cash_approved_by_name,
                'releaser_name' => $r->petty_cash_released_by_name,
                'liquidator_name' => $r->petty_cash_requested_by_name,
                'verifier_name' => $r->petty_cash_verified_by_name,
                'submitted_at' => $r->petty_cash_submitted_at,
                'approved_at' => $r->petty_cash_approved_at,
                'ready_at' => $r->petty_cash_ready_at,
                'released_at' => $r->petty_cash_released_at,
                'liquidated_at' => $r->petty_cash_liquidated_at,
                'verified_at' => $r->petty_cash_verified_at,
                'items' => $items,
                'rr_id' => $linkedRr ? (int) $linkedRr->receiving_report_id : null,
                'rr_form_number' => $linkedRr ? (string) ($linkedRr->receiving_report_form_number ?: ('RR #'.$linkedRr->receiving_report_id)) : null,
                'rr_status' => $linkedRr ? (string) ($linkedRr->receiving_report_status ?? '') : null,
                'rr_or_number' => $linkedRr ? trim((string) ($linkedRr->receiving_report_or_number ?? '')) : '',
                'rr_or_attachment_name' => ($linkedRr && ! empty($linkedRr->receiving_report_or_attachment_path))
                    ? (trim((string) ($linkedRr->receiving_report_or_attachment_name ?? '')) ?: basename((string) $linkedRr->receiving_report_or_attachment_path))
                    : '',
                'rr_or_attachment_url' => ($linkedRr && ! empty($linkedRr->receiving_report_or_attachment_path))
                    ? Storage::url((string) $linkedRr->receiving_report_or_attachment_path)
                    : '',
                'liq_id' => $linkedLiq ? (int) $linkedLiq->liquidation_report_id : null,
                'liq_form_number' => $linkedLiq ? (string) ($linkedLiq->liquidation_report_form_number ?: ('LIQ #'.$linkedLiq->liquidation_report_id)) : null,
                'liq_status' => $linkedLiq ? (string) ($linkedLiq->liquidation_report_status ?? '') : null,
                'liq_with_accounting' => $linkedLiq
                    && in_array((string) ($linkedLiq->liquidation_report_status ?? ''), \App\Support\AccountingAttentionSummary::LIQ_INCOMING, true)
                    && in_array($linkedLiq->liquidation_report_review_stage ?? null, [null, '', 'accounting'], true),
                'request_attachments' => $allAtts->where('attachment_kind', 'request')->values(),
                'liquidation_attachments' => $allAtts->where('attachment_kind', 'liquidation')->values(),
                'all_attachments' => $allAtts,
            ];
        });
    }

    private function availableUoms(): array
    {
        try {
            if (Schema::hasTable('uoms_table')) {
                $col = Schema::hasColumn('uoms_table', 'uom_name') ? 'uom_name' : 'name';
                $list = DB::table('uoms_table')->orderBy($col)->pluck($col)->filter()->values()->all();
                if ($list !== []) {
                    return $list;
                }
            }
        } catch (\Throwable $e) {
            // fallback below
        }

        return ['pcs', 'box', 'pack', 'set', 'bottle', 'roll', 'ream', 'unit', 'kg', 'liter', 'meter'];
    }
}
