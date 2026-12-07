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
        $search = trim((string) $request->get('search', ''));

        $query = DB::table('petty_cash_requests_table as pc')
            ->where('pc.petty_cash_is_archived', $archiveView ? 1 : 0);

        if (in_array($typeFilter, ['advance', 'reimbursement'], true)) {
            $query->where('pc.petty_cash_type', $typeFilter);
        }

        if ($statusFilter !== '' && $statusFilter !== 'all') {
            $query->where('pc.petty_cash_status', $statusFilter);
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
        $savedSignatures = UserSignatureLibrary::forUser((int) auth()->id());

        return view('purchaser.petty-cash.index', [
            'requests' => $requests,
            'archiveView' => $archiveView,
            'typeFilter' => $typeFilter,
            'statusFilter' => $statusFilter,
            'search' => $search,
            'activeCount' => $activeCount,
            'archiveCount' => $archiveCount,
            'pendingLiquidationCount' => $pendingLiquidationCount,
            'limit' => PettyCashSettings::limit(),
            'fundName' => PettyCashSettings::fundName(),
            'custodianName' => PettyCashSettings::custodianName(),
            'categories' => self::EXPENSE_CATEGORIES,
            'uoms' => $uoms,
            'savedSignatures' => $savedSignatures,
        ]);
    }

    public function store(Request $request)
    {
        $limit = PettyCashSettings::limit();
        $action = $request->input('action', 'submit') === 'draft' ? 'draft' : 'submit';

        $validated = $request->validate([
            'request_type' => 'required|in:advance,reimbursement',
            'expense_category' => 'required|string|max:80',
            'purpose' => 'required|string|max:'.InputLimits::NOTES,
            'payee_name' => 'required|string|max:120',
            'expense_date' => 'required|date',
            'petty_cash_fund_name' => 'nullable|string|max:120',
            'petty_cash_custodian_name' => 'nullable|string|max:120',
            'or_number' => 'nullable|string|max:40',
            'requester_signature' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.item_description' => 'required|string|max:150',
            'items.*.unit' => 'required|string|max:30',
            'items.*.quantity' => 'required|numeric|min:1|max:999999',
            'items.*.unit_cost' => 'required|numeric|min:0.01|max:'.InputLimits::COST,
            'attachments' => 'nullable|array|max:10',
            'attachments.*' => 'file|max:5120|mimes:jpg,jpeg,png,webp,pdf',
        ]);

        $items = $this->normalizeItems($validated['items'], $validated['expense_category']);
        $totalAmount = round(array_sum(array_column($items, 'line_total')), 2);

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

        $pcId = DB::transaction(function () use ($validated, $items, $totalAmount, $now, $userId, $userName, $formNumber, $status, $action) {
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

            return $id;
        });

        $this->storeAttachments($request, $pcId, 'request', 'attachments');

        if ($action === 'submit') {
            $typeLabel = $validated['request_type'] === 'reimbursement' ? 'Petty Cash Reimbursement' : 'Petty Cash Request';
            WorkflowNotifier::toRole(
                WorkflowNotifier::ROLE_SCHOOL_ADMIN,
                $typeLabel.' for Approval',
                $formNumber.' (₱'.number_format($totalAmount, 2).') submitted by '.$userName.' for your approval.',
                'petty_cash',
                'petty_cash',
                $pcId,
                '/school-admin/petty-cash?view_pc='.$pcId,
                'Procurement'
            );
        }

        return redirect()
            ->route('purchaser.pc.index')
            ->with('success', $action === 'submit'
                ? $formNumber.' submitted to School Administrator for approval.'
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
            'expense_category' => 'required|string|max:80',
            'purpose' => 'required|string|max:'.InputLimits::NOTES,
            'payee_name' => 'required|string|max:120',
            'expense_date' => 'required|date',
            'petty_cash_fund_name' => 'nullable|string|max:120',
            'petty_cash_custodian_name' => 'nullable|string|max:120',
            'or_number' => 'nullable|string|max:40',
            'requester_signature' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.item_description' => 'required|string|max:150',
            'items.*.unit' => 'required|string|max:30',
            'items.*.quantity' => 'required|numeric|min:1|max:999999',
            'items.*.unit_cost' => 'required|numeric|min:0.01|max:'.InputLimits::COST,
            'attachments' => 'nullable|array|max:10',
            'attachments.*' => 'file|max:5120|mimes:jpg,jpeg,png,webp,pdf',
            'delete_attachments' => 'nullable|array',
            'delete_attachments.*' => 'integer',
        ]);

        $items = $this->normalizeItems($validated['items'], $validated['expense_category']);
        $totalAmount = round(array_sum(array_column($items, 'line_total')), 2);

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
                WorkflowNotifier::ROLE_SCHOOL_ADMIN,
                $typeLabel.' for Approval',
                $record->petty_cash_form_number.' (₱'.number_format($totalAmount, 2).') submitted by '.(auth()->user()->user_full_name ?? 'Purchaser').' for your approval.',
                'petty_cash',
                'petty_cash',
                $id,
                '/school-admin/petty-cash?view_pc='.$id,
                'Procurement'
            );
        }

        return redirect()
            ->route('purchaser.pc.index')
            ->with('success', $action === 'submit'
                ? $record->petty_cash_form_number.' submitted to School Administrator for approval.'
                : $record->petty_cash_form_number.' updated.');
    }

    public function submitLiquidation(Request $request, int $id)
    {
        $record = DB::table('petty_cash_requests_table')->where('petty_cash_id', $id)->first();
        if (! $record) {
            return back()->with('error', 'Petty cash record not found.');
        }

        if (! in_array($record->petty_cash_status, ['Released', 'Liquidation Revision'], true)) {
            return back()->with('error', 'Liquidation can only be submitted after funds have been released.');
        }

        $releasedAmount = (float) ($record->petty_cash_released_amount ?? $record->petty_cash_total_amount);

        $validated = $request->validate([
            'actual_spent' => 'required|numeric|min:0.01|max:'.$releasedAmount,
            'or_number' => 'required|string|max:40',
            'change_or_number' => 'nullable|string|max:40',
            'liquidation_notes' => 'nullable|string|max:'.InputLimits::NOTES,
            'liquidation_attachments' => 'nullable|array|max:10',
            'liquidation_attachments.*' => 'file|max:5120|mimes:jpg,jpeg,png,webp,pdf',
            'delete_attachments' => 'nullable|array',
            'delete_attachments.*' => 'integer',
        ]);

        $deleteIds = array_map('intval', (array) ($validated['delete_attachments'] ?? []));
        $existingOrCount = (int) DB::table('petty_cash_attachments_table')
            ->where('petty_cash_id', $id)
            ->when(count($deleteIds) > 0, fn ($q) => $q->whereNotIn('petty_cash_attachment_id', $deleteIds))
            ->count();
        $newOrCount = $request->hasFile('liquidation_attachments') ? count((array) $request->file('liquidation_attachments')) : 0;

        if (($existingOrCount + $newOrCount) < 1) {
            return back()->withInput()->with('error', 'Official Receipt attachment is required to submit a Petty Cash Liquidation.');
        }

        $actualSpent = round((float) $validated['actual_spent'], 2);
        $changeReturned = round(max(0, $releasedAmount - $actualSpent), 2);
        $now = now();

        DB::table('petty_cash_requests_table')
            ->where('petty_cash_id', $id)
            ->update([
                'petty_cash_status' => 'Liquidation Submitted',
                'petty_cash_actual_spent' => $actualSpent,
                'petty_cash_change_amount' => $changeReturned,
                'petty_cash_liquidation_or_number' => trim($validated['or_number']),
                'petty_cash_change_or_number' => $changeReturned > 0 ? (trim((string) ($validated['change_or_number'] ?? '')) ?: null) : null,
                'petty_cash_liquidation_remarks' => trim((string) ($validated['liquidation_notes'] ?? '')) ?: null,
                'petty_cash_liquidated_at' => $now,
                'updated_at' => $now,
            ]);

        $this->deleteAttachmentsByIds($id, $deleteIds);
        $this->storeAttachments($request, $id, 'liquidation', 'liquidation_attachments');

        $changeMsg = $changeReturned > 0
            ? ' Change to return: ₱'.number_format($changeReturned, 2).'.'
            : ' No change to return (exact amount spent).';

        WorkflowNotifier::toRole(
            WorkflowNotifier::ROLE_PETTY_CASH_OFFICER,
            'Petty Cash Liquidation Submitted',
            $record->petty_cash_form_number.' liquidation submitted (Actual spent: ₱'.number_format($actualSpent, 2).').'.$changeMsg,
            'petty_cash_liquidation',
            'petty_cash',
            $id,
            '/petty-cash?tab=liquidation&view_pc='.$id,
            'Procurement'
        );

        return redirect()
            ->route('purchaser.pc.index')
            ->with('success', $record->petty_cash_form_number.' liquidation submitted to Petty Cash Officer for verification.');
    }

    public function archive(int $id)
    {
        $record = DB::table('petty_cash_requests_table')->where('petty_cash_id', $id)->first();
        if (! $record) {
            return back()->with('error', 'Petty cash record not found.');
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
            $record->petty_cash_form_number.' was returned by School Administrator: '.trim($validated['review_notes']),
            'petty_cash_returned',
            'petty_cash',
            $id,
            '/purchaser/petty-cash?view_pc='.$id,
            'Procurement'
        );

        return redirect()
            ->route('school-admin.pc.index')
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
            $record->petty_cash_form_number.' was rejected by School Administrator: '.trim($validated['review_notes']),
            'petty_cash_rejected',
            'petty_cash',
            $id,
            '/purchaser/petty-cash?view_pc='.$id,
            'Procurement'
        );

        return redirect()
            ->route('school-admin.pc.index')
            ->with('success', $record->petty_cash_form_number.' rejected.');
    }

    /* =========================================================================
     * PETTY CASH OFFICER PORTAL
     * ========================================================================= */

    public function officerIndex(Request $request)
    {
        $tab = (string) $request->get('tab', 'release');
        $search = trim((string) $request->get('search', ''));

        $base = DB::table('petty_cash_requests_table as pc')
            ->where('pc.petty_cash_is_archived', 0)
            ->whereNotIn('pc.petty_cash_status', ['Draft', 'Submitted', 'Minor Revision', 'Rejected']);

        $counts = [
            'release' => (int) (clone $base)->whereIn('pc.petty_cash_status', ['Approved', 'Ready for Release'])->count(),
            'liquidation' => (int) (clone $base)->whereIn('pc.petty_cash_status', ['Released', 'Liquidation Submitted', 'Liquidation Revision'])->count(),
            'pending_verify' => (int) (clone $base)->where('pc.petty_cash_status', 'Liquidation Submitted')->count(),
            'completed' => (int) (clone $base)->where('pc.petty_cash_status', 'Completed')->count(),
            'all' => (int) (clone $base)->count(),
        ];

        $query = clone $base;
        if ($tab === 'liquidation') {
            $query->whereIn('pc.petty_cash_status', ['Released', 'Liquidation Submitted', 'Liquidation Revision']);
        } elseif ($tab === 'completed') {
            $query->where('pc.petty_cash_status', 'Completed');
        } elseif ($tab === 'all') {
            // show all post-approval records
        } else {
            $tab = 'release';
            $query->whereIn('pc.petty_cash_status', ['Approved', 'Ready for Release']);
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
        if (! $record || $record->petty_cash_status !== 'Approved') {
            return back()->with('error', 'Only Approved requests can be marked ready for release.');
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
        if (! $record || ! in_array($record->petty_cash_status, ['Approved', 'Ready for Release'], true)) {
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
            'Petty Cash Funds Released — Liquidation Required',
            $record->petty_cash_form_number.' (₱'.number_format($releasedAmount, 2).') has been released. Please upload the Official Receipt and submit your Petty Cash Liquidation Report.',
            'petty_cash_released',
            'petty_cash',
            $id,
            '/purchaser/petty-cash?view_pc='.$id,
            'Procurement'
        );

        return back()->with('success', $record->petty_cash_form_number.' marked as Funds Released (₱'.number_format($releasedAmount, 2).'). Awaiting Purchaser liquidation.');
    }

    public function verifyLiquidation(Request $request, int $id)
    {
        $record = DB::table('petty_cash_requests_table')->where('petty_cash_id', $id)->first();
        if (! $record || $record->petty_cash_status !== 'Liquidation Submitted') {
            return back()->with('error', 'This record does not have a pending liquidation to verify.');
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

        return $rows->map(function ($r) use ($itemsByPc, $attsByPc) {
            $rawItems = $itemsByPc->get($r->petty_cash_id, collect());
            $items = $rawItems->map(fn ($it) => (object) [
                'item_id' => (int) $it->petty_cash_item_id,
                'item_description' => (string) $it->item_name,
                'unit' => (string) $it->unit,
                'quantity' => (float) $it->quantity,
                'unit_cost' => (float) $it->unit_cost,
                'subtotal' => (float) $it->line_total,
                'expense_description' => (string) ($it->expense_description ?? ''),
            ])->values();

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
                'or_number' => (string) ($r->petty_cash_liquidation_or_number ?: ($r->petty_cash_or_number ?? '')),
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
