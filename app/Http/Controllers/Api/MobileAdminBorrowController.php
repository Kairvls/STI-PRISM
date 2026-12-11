<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\BorrowingSubmissionService;
use App\Support\BorrowingDecisionMail;
use App\Support\EquipmentInventoryStatuses;
use App\Support\RoleAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * System Administrator (role_id == 1) mobile QR release & bulk return API.
 */
class MobileAdminBorrowController extends Controller
{
    private function ensureAdmin(Request $request): ?JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        if (! RoleAccess::isAdmin($user)) {
            return response()->json([
                'success' => false,
                'message' => 'Only System Administrators can release or return borrowed equipment.',
            ], 403);
        }

        return null;
    }

    private function normalizeQr(string $rawQr): string
    {
        $qr = trim(urldecode($rawQr));
        if (str_contains($qr, '/')) {
            $qr = basename(parse_url($qr, PHP_URL_PATH) ?: $qr);
        }

        return trim($qr);
    }

    /**
     * GET /api/admin/borrowing/queue
     * Returns `to_release` (Ready for Pickup) and `to_return` (Borrowed / Overdue) slips.
     */
    public function queue(Request $request, BorrowingSubmissionService $borrowing): JsonResponse
    {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        if (! Schema::hasTable('borrowing_records_table') || ! Schema::hasColumn('borrowing_records_table', 'borrowing_transaction_no')) {
            return response()->json([
                'success' => true,
                'to_release' => [],
                'to_return' => [],
            ]);
        }

        $catalog = $borrowing->borrowableCatalog();
        $availByPool = [];
        foreach ($catalog as $c) {
            $poolKey = mb_strtolower(trim((string) ($c['name'] ?? ''))).'|'.((int) ($c['roomId'] ?? 0));
            $availByPool[$poolKey] = ($availByPool[$poolKey] ?? 0) + max(0, (int) ($c['available'] ?? 0));
        }

        $rows = DB::table('borrowing_records_table as b')
            ->leftJoin('equipment_table as e', 'b.borrowing_equipment_id', '=', 'e.equipment_id')
            ->leftJoin('rooms_table as r', function ($join) {
                $join->on('r.room_id', '=', DB::raw('COALESCE(b.borrowing_from_room_id, e.equipment_room_id)'));
            })
            ->whereIn('b.borrowing_status', ['Ready for Pickup', 'Borrowed', 'Overdue'])
            ->whereNotNull('b.borrowing_transaction_no')
            ->where('b.borrowing_transaction_no', '<>', '')
            ->orderBy('b.borrowing_date')
            ->orderBy('b.borrowing_record_id')
            ->get([
                'b.borrowing_record_id',
                'b.borrowing_transaction_no',
                'b.borrowing_equipment_id',
                'b.borrowing_from_room_id',
                'b.borrowing_borrower_name',
                'b.borrowing_quantity',
                'b.borrowing_status',
                'b.borrowing_date',
                'b.borrowing_expected_return_date',
                'b.borrowing_purpose',
                Schema::hasColumn('borrowing_records_table', 'borrowing_event_location')
                    ? 'b.borrowing_event_location'
                    : DB::raw("'' as borrowing_event_location"),
                'e.equipment_name',
                'e.equipment_asset_tag',
                'e.equipment_qr_code',
                'e.equipment_serial_number',
                'e.equipment_room_id',
                'r.room_name',
            ]);

        $releaseSlips = [];
        $returnSlips = [];

        foreach ($rows as $row) {
            $slipNo = trim((string) ($row->borrowing_transaction_no ?? ''));
            if ($slipNo === '') {
                continue;
            }
            $status = (string) ($row->borrowing_status ?? '');
            $roomId = (int) ($row->borrowing_from_room_id ?: ($row->equipment_room_id ?? 0));
            $roomName = trim((string) ($row->room_name ?? ''));
            $eqName = trim((string) ($row->equipment_name ?? '')) ?: 'Equipment';
            $qty = max(1, (int) ($row->borrowing_quantity ?? 1));

            if ($status === 'Ready for Pickup') {
                if (! isset($releaseSlips[$slipNo])) {
                    $releaseSlips[$slipNo] = [
                        'slip_no' => $slipNo,
                        'status' => $status,
                        'status_label' => BorrowingSubmissionService::teacherStatusLabel($status),
                        'borrower_name' => trim((string) ($row->borrowing_borrower_name ?? '')),
                        'borrower_employee_id' => '',
                        'borrow_from' => BorrowingSubmissionService::formatPublicDateTime($row->borrowing_date ?? null),
                        'expected_return' => BorrowingSubmissionService::formatPublicDateTime($row->borrowing_expected_return_date ?? null),
                        'location' => trim((string) ($row->borrowing_event_location ?? '')),
                        'purpose' => trim((string) ($row->borrowing_purpose ?? '')),
                        'lines' => [],
                        'released_units' => [],
                    ];
                }

                $lineKey = mb_strtolower($eqName).'|'.$roomId;
                if (! isset($releaseSlips[$slipNo]['lines'][$lineKey])) {
                    $releaseSlips[$slipNo]['lines'][$lineKey] = [
                        'line_id' => (int) $row->borrowing_record_id,
                        'equipment_name' => $eqName,
                        'room_id' => $roomId,
                        'room_name' => $roomName,
                        'requested_qty' => 0,
                        'available_units' => (int) ($availByPool[$lineKey] ?? 0),
                        'scanned_units' => [],
                    ];
                }
                $releaseSlips[$slipNo]['lines'][$lineKey]['requested_qty'] += $qty;
                // Add reserved ready-for-pickup unit into admin-visible available pool.
                $releaseSlips[$slipNo]['lines'][$lineKey]['available_units'] += $qty;
            } else {
                if (! isset($returnSlips[$slipNo])) {
                    $returnSlips[$slipNo] = [
                        'slip_no' => $slipNo,
                        'status' => $status,
                        'status_label' => BorrowingSubmissionService::teacherStatusLabel($status),
                        'borrower_name' => trim((string) ($row->borrowing_borrower_name ?? '')),
                        'borrower_employee_id' => '',
                        'borrow_from' => BorrowingSubmissionService::formatPublicDateTime($row->borrowing_date ?? null),
                        'expected_return' => BorrowingSubmissionService::formatPublicDateTime($row->borrowing_expected_return_date ?? null),
                        'location' => trim((string) ($row->borrowing_event_location ?? '')),
                        'purpose' => trim((string) ($row->borrowing_purpose ?? '')),
                        'lines' => [],
                        'released_units' => [],
                    ];
                } elseif ($status === 'Overdue') {
                    $returnSlips[$slipNo]['status'] = 'Overdue';
                    $returnSlips[$slipNo]['status_label'] = BorrowingSubmissionService::teacherStatusLabel('Overdue');
                }

                $lineKey = mb_strtolower($eqName).'|'.$roomId;
                if (! isset($returnSlips[$slipNo]['lines'][$lineKey])) {
                    $returnSlips[$slipNo]['lines'][$lineKey] = [
                        'line_id' => (int) $row->borrowing_record_id,
                        'equipment_name' => $eqName,
                        'room_id' => $roomId,
                        'room_name' => $roomName,
                        'requested_qty' => 0,
                        'available_units' => 0,
                        'scanned_units' => [],
                    ];
                }
                $returnSlips[$slipNo]['lines'][$lineKey]['requested_qty'] += $qty;

                $returnSlips[$slipNo]['released_units'][] = [
                    'equipment_id' => (int) ($row->borrowing_equipment_id ?? 0),
                    'asset_tag' => trim((string) ($row->equipment_asset_tag ?? '')),
                    'qr_id' => trim((string) ($row->equipment_qr_code ?? '')),
                    'name' => $eqName,
                    'serial' => trim((string) ($row->equipment_serial_number ?? '')),
                    'room' => $roomName,
                ];
            }
        }

        $formatSlips = static function (array $map): array {
            $out = [];
            foreach ($map as $slip) {
                $slip['lines'] = array_values($slip['lines']);
                $out[] = $slip;
            }

            return $out;
        };

        return response()->json([
            'success' => true,
            'to_release' => $formatSlips($releaseSlips),
            'to_return' => $formatSlips($returnSlips),
        ]);
    }

    /**
     * POST /api/admin/borrowing/{slipNo}/release/scan
     */
    public function verifyReleaseQr(Request $request, string $slipNo): JsonResponse
    {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        $qr = $this->normalizeQr((string) $request->input('qr', ''));
        if ($qr === '') {
            return response()->json([
                'success' => false,
                'message' => 'No QR code detected.',
            ], 422);
        }

        $equipment = DB::table('equipment_table as e')
            ->leftJoin('rooms_table as r', 'e.equipment_room_id', '=', 'r.room_id')
            ->where(function ($q) use ($qr) {
                $lower = mb_strtolower($qr);
                $q->whereRaw('LOWER(e.equipment_qr_code) = ?', [$lower]);
                if (Schema::hasColumn('equipment_table', 'equipment_asset_tag')) {
                    $q->orWhereRaw('LOWER(e.equipment_asset_tag) = ?', [$lower]);
                }
            })
            ->first([
                'e.equipment_id',
                'e.equipment_name',
                'e.equipment_asset_tag',
                'e.equipment_qr_code',
                'e.equipment_serial_number',
                'e.equipment_room_id',
                'e.equipment_inventory_status',
                'e.equipment_condition_status',
                'r.room_name',
            ]);

        if (! $equipment) {
            return response()->json([
                'success' => false,
                'message' => 'No equipment matches this QR code.',
            ], 404);
        }

        $inv = (string) ($equipment->equipment_inventory_status ?? '');
        if (! in_array($inv, [EquipmentInventoryStatuses::ACTIVE, 'Ready for Pickup'], true)) {
            return response()->json([
                'success' => false,
                'message' => ($equipment->equipment_name ?? 'Equipment')." cannot be released (status: {$inv}).",
            ], 422);
        }

        $slipLines = DB::table('borrowing_records_table as b')
            ->leftJoin('equipment_table as e', 'b.borrowing_equipment_id', '=', 'e.equipment_id')
            ->where('b.borrowing_transaction_no', trim($slipNo))
            ->where('b.borrowing_status', 'Ready for Pickup')
            ->orderBy('b.borrowing_record_id')
            ->get([
                'b.borrowing_record_id',
                'b.borrowing_from_room_id',
                'e.equipment_name',
                'e.equipment_room_id',
            ]);

        if ($slipLines->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'This borrow slip is no longer Ready for Pickup.',
            ], 409);
        }

        $eqNameLower = mb_strtolower(trim((string) ($equipment->equipment_name ?? '')));
        $eqRoomId = (int) ($equipment->equipment_room_id ?? 0);

        $matchedLineId = null;
        foreach ($slipLines as $line) {
            $lineName = mb_strtolower(trim((string) ($line->equipment_name ?? '')));
            $lineRoom = (int) ($line->borrowing_from_room_id ?: ($line->equipment_room_id ?? 0));
            if ($lineName === $eqNameLower && ($lineRoom === 0 || $lineRoom === $eqRoomId)) {
                $matchedLineId = (int) $line->borrowing_record_id;
                break;
            }
        }

        if ($matchedLineId === null) {
            return response()->json([
                'success' => false,
                'message' => ($equipment->equipment_name ?? 'This item').' does not match any requested item on '.$slipNo.'.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'line_id' => $matchedLineId,
            'unit' => [
                'equipment_id' => (int) $equipment->equipment_id,
                'asset_tag' => trim((string) ($equipment->equipment_asset_tag ?? '')),
                'qr_id' => trim((string) ($equipment->equipment_qr_code ?? '')),
                'name' => trim((string) ($equipment->equipment_name ?? 'Equipment')),
                'serial' => trim((string) ($equipment->equipment_serial_number ?? '')),
                'room' => trim((string) ($equipment->room_name ?? '')),
            ],
        ]);
    }

    /**
     * POST /api/admin/borrowing/{slipNo}/release/complete
     * Supports full and partial release of scanned individual equipment IDs.
     */
    public function completeRelease(Request $request, string $slipNo): JsonResponse
    {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        $slipNo = trim($slipNo);
        $rawIds = $request->input('equipment_ids', []);
        $equipmentIds = array_values(array_unique(array_filter(array_map('intval', is_array($rawIds) ? $rawIds : []))));
        if ($equipmentIds === []) {
            return response()->json([
                'success' => false,
                'message' => 'Scan at least one item QR code before completing release.',
            ], 422);
        }

        $actorId = $request->user()?->getKey();
        $releasedCount = 0;
        $requestedCount = 0;

        try {
            DB::transaction(function () use ($slipNo, $equipmentIds, $actorId, $request, &$releasedCount, &$requestedCount) {
                $lines = DB::table('borrowing_records_table')
                    ->where('borrowing_transaction_no', $slipNo)
                    ->where('borrowing_status', 'Ready for Pickup')
                    ->orderBy('borrowing_record_id')
                    ->lockForUpdate()
                    ->get();

                if ($lines->isEmpty()) {
                    throw new RuntimeException('No Ready for Pickup borrow slip found for '.$slipNo.'.', 409);
                }

                $requestedCount = $lines->count();
                $oldReservedIds = $lines->pluck('borrowing_equipment_id')->map(fn ($v) => (int) $v)->all();

                // Assign scanned individual equipment IDs to the slip's lines (up to available lines).
                $remainingLines = $lines->values()->all();
                $usedIds = [];

                foreach ($equipmentIds as $eid) {
                    if (empty($remainingLines)) {
                        break;
                    }
                    $eq = DB::table('equipment_table')
                        ->where('equipment_id', $eid)
                        ->lockForUpdate()
                        ->first();
                    if (! $eq) {
                        throw new RuntimeException("Equipment #{$eid} no longer exists.", 422);
                    }
                    $inv = (string) ($eq->equipment_inventory_status ?? '');
                    if (! in_array($inv, [EquipmentInventoryStatuses::ACTIVE, 'Ready for Pickup'], true)) {
                        throw new RuntimeException(($eq->equipment_name ?? 'Equipment')." cannot be released (status: {$inv}).", 422);
                    }

                    $line = array_shift($remainingLines);
                    $patch = [
                        'borrowing_equipment_id' => $eid,
                        'borrowing_status' => 'Borrowed',
                    ];
                    if (Schema::hasColumn('borrowing_records_table', 'borrowing_released_at')) {
                        $patch['borrowing_released_at'] = now();
                    }
                    if (Schema::hasColumn('borrowing_records_table', 'borrowing_released_by')) {
                        $patch['borrowing_released_by'] = $actorId;
                    }

                    DB::table('borrowing_records_table')
                        ->where('borrowing_record_id', $line->borrowing_record_id)
                        ->update($patch);

                    DB::table('equipment_table')
                        ->where('equipment_id', $eid)
                        ->update(['equipment_inventory_status' => 'Borrowed']);

                    $usedIds[] = $eid;
                    $releasedCount++;
                }

                // Partial release: cancel unfilled lines cleanly.
                if (! empty($remainingLines)) {
                    $unfilledIds = array_map(fn ($l) => (int) $l->borrowing_record_id, $remainingLines);
                    $cancelPatch = ['borrowing_status' => 'Cancelled'];
                    if (Schema::hasColumn('borrowing_records_table', 'borrowing_rejection_reason')) {
                        $cancelPatch['borrowing_rejection_reason'] = 'Not released (partial release)';
                    }
                    if (Schema::hasColumn('borrowing_records_table', 'borrowing_decided_at')) {
                        $cancelPatch['borrowing_decided_at'] = now();
                    }
                    DB::table('borrowing_records_table')
                        ->whereIn('borrowing_record_id', $unfilledIds)
                        ->update($cancelPatch);
                }

                // Return any previously reserved Ready-for-Pickup units that weren't actually released back to Active.
                $unusedReserved = array_values(array_diff($oldReservedIds, $usedIds));
                if (! empty($unusedReserved)) {
                    DB::table('equipment_table')
                        ->whereIn('equipment_id', $unusedReserved)
                        ->where('equipment_inventory_status', 'Ready for Pickup')
                        ->update(['equipment_inventory_status' => EquipmentInventoryStatuses::ACTIVE]);
                }

                if (Schema::hasTable('audit_logs_table')) {
                    DB::table('audit_logs_table')->insert([
                        'audit_log_user_id' => $actorId,
                        'audit_log_action' => 'Released borrowed equipment (QR)',
                        'audit_log_module' => 'Borrowing',
                        'audit_log_table_name' => 'borrowing_records_table',
                        'audit_log_reference_id' => (int) $lines->first()->borrowing_record_id,
                        'audit_log_description' => "Released {$releasedCount} of {$requestedCount} item(s) for {$slipNo} via mobile QR scan.",
                        'audit_log_ip_address' => (string) $request->ip(),
                        'audit_log_created_at' => now(),
                    ]);
                }
            });
        } catch (RuntimeException $e) {
            $code = (int) $e->getCode();

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], in_array($code, [404, 409, 422], true) ? $code : 422);
        }

        BorrowingDecisionMail::sendReleased($slipNo);

        $msg = $releasedCount < $requestedCount
            ? "Partially released {$releasedCount} of {$requestedCount} items for {$slipNo}."
            : "Released all {$releasedCount} items for {$slipNo}.";

        return response()->json([
            'success' => true,
            'message' => $msg,
            'released_count' => $releasedCount,
            'requested_count' => $requestedCount,
        ]);
    }

    /**
     * POST /api/admin/borrowing/{slipNo}/return/scan
     */
    public function verifyReturnQr(Request $request, string $slipNo): JsonResponse
    {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        $qr = $this->normalizeQr((string) $request->input('qr', ''));
        if ($qr === '') {
            return response()->json([
                'success' => false,
                'message' => 'No QR code detected.',
            ], 422);
        }

        $lower = mb_strtolower($qr);
        $row = DB::table('borrowing_records_table as b')
            ->join('equipment_table as e', 'b.borrowing_equipment_id', '=', 'e.equipment_id')
            ->leftJoin('rooms_table as r', 'e.equipment_room_id', '=', 'r.room_id')
            ->where('b.borrowing_transaction_no', trim($slipNo))
            ->whereIn('b.borrowing_status', ['Borrowed', 'Overdue'])
            ->where(function ($q) use ($lower) {
                $q->whereRaw('LOWER(e.equipment_qr_code) = ?', [$lower]);
                if (Schema::hasColumn('equipment_table', 'equipment_asset_tag')) {
                    $q->orWhereRaw('LOWER(e.equipment_asset_tag) = ?', [$lower]);
                }
            })
            ->first([
                'e.equipment_id',
                'e.equipment_name',
                'e.equipment_asset_tag',
                'e.equipment_qr_code',
                'e.equipment_serial_number',
                'r.room_name',
            ]);

        if (! $row) {
            return response()->json([
                'success' => false,
                'message' => 'This QR code does not belong to an open borrowed unit on '.$slipNo.'.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'unit' => [
                'equipment_id' => (int) $row->equipment_id,
                'asset_tag' => trim((string) ($row->equipment_asset_tag ?? '')),
                'qr_id' => trim((string) ($row->equipment_qr_code ?? '')),
                'name' => trim((string) ($row->equipment_name ?? 'Equipment')),
                'serial' => trim((string) ($row->equipment_serial_number ?? '')),
                'room' => trim((string) ($row->room_name ?? '')),
            ],
        ]);
    }

    /**
     * POST /api/admin/borrowing/{slipNo}/return/complete
     * Processes per-unit return statuses: good, damaged, missing.
     */
    public function completeBulkReturn(Request $request, string $slipNo): JsonResponse
    {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        $slipNo = trim($slipNo);
        $rawItems = $request->input('items', []);
        if (! is_array($rawItems) || $rawItems === []) {
            return response()->json([
                'success' => false,
                'message' => 'No return items provided.',
            ], 422);
        }

        $statusById = [];
        foreach ($rawItems as $item) {
            if (! is_array($item)) {
                continue;
            }
            $eid = (int) ($item['equipment_id'] ?? 0);
            if ($eid <= 0) {
                continue;
            }
            $st = strtolower(trim((string) ($item['status'] ?? 'missing')));
            if (! in_array($st, ['good', 'damaged', 'missing'], true)) {
                $st = 'missing';
            }
            $remarks = trim((string) ($item['remarks'] ?? ''));
            $statusById[$eid] = [
                'status' => $st,
                'remarks' => $remarks !== '' ? $remarks : null,
            ];
        }

        $actorId = $request->user()?->getKey();
        $goodCount = 0;
        $damagedCount = 0;
        $missingCount = 0;

        try {
            DB::transaction(function () use (
                $slipNo,
                $statusById,
                $actorId,
                $request,
                &$goodCount,
                &$damagedCount,
                &$missingCount
            ) {
                $lines = DB::table('borrowing_records_table')
                    ->where('borrowing_transaction_no', $slipNo)
                    ->whereIn('borrowing_status', ['Borrowed', 'Overdue'])
                    ->orderBy('borrowing_record_id')
                    ->lockForUpdate()
                    ->get();

                if ($lines->isEmpty()) {
                    throw new RuntimeException('No open borrowed items found for '.$slipNo.'.', 409);
                }

                foreach ($lines as $line) {
                    $eid = (int) $line->borrowing_equipment_id;
                    $rec = $statusById[$eid] ?? ['status' => 'missing', 'remarks' => null];
                    $st = $rec['status'];
                    $remarks = $rec['remarks'];

                    if ($st === 'good') {
                        $goodCount++;
                        $conditionLabel = 'Good';
                        $eqPatch = [
                            'equipment_inventory_status' => EquipmentInventoryStatuses::ACTIVE,
                            'equipment_condition_status' => 'Good',
                        ];
                    } elseif ($st === 'damaged') {
                        $damagedCount++;
                        $conditionLabel = 'Damaged';
                        $eqPatch = [
                            'equipment_inventory_status' => 'Under Maintenance',
                            'equipment_condition_status' => 'Damaged',
                        ];
                    } else {
                        $missingCount++;
                        $conditionLabel = 'Missing';
                        $eqPatch = [
                            'equipment_inventory_status' => 'Missing',
                            'equipment_condition_status' => 'Missing',
                        ];
                    }

                    $borrowPatch = ['borrowing_status' => 'Returned'];
                    if (Schema::hasColumn('borrowing_records_table', 'borrowing_actual_return_date')) {
                        $borrowPatch['borrowing_actual_return_date'] = now();
                    } elseif (Schema::hasColumn('borrowing_records_table', 'borrowing_return_date')) {
                        $borrowPatch['borrowing_return_date'] = now();
                    }
                    if (Schema::hasColumn('borrowing_records_table', 'borrowing_return_condition')) {
                        $borrowPatch['borrowing_return_condition'] = $conditionLabel;
                    }
                    if (Schema::hasColumn('borrowing_records_table', 'borrowing_return_remarks') && $remarks !== null) {
                        $borrowPatch['borrowing_return_remarks'] = $remarks;
                    }
                    if (Schema::hasColumn('borrowing_records_table', 'borrowing_returned_by')) {
                        $borrowPatch['borrowing_returned_by'] = $actorId;
                    }
                    if (Schema::hasColumn('borrowing_records_table', 'borrowing_returned_to_room_id') && ! empty($line->borrowing_from_room_id)) {
                        $borrowPatch['borrowing_returned_to_room_id'] = (int) $line->borrowing_from_room_id;
                    }

                    DB::table('borrowing_records_table')
                        ->where('borrowing_record_id', $line->borrowing_record_id)
                        ->update($borrowPatch);

                    DB::table('equipment_table')
                        ->where('equipment_id', $eid)
                        ->update($eqPatch);
                }

                if (Schema::hasTable('audit_logs_table')) {
                    DB::table('audit_logs_table')->insert([
                        'audit_log_user_id' => $actorId,
                        'audit_log_action' => 'Returned borrowed equipment (QR)',
                        'audit_log_module' => 'Borrowing',
                        'audit_log_table_name' => 'borrowing_records_table',
                        'audit_log_reference_id' => (int) $lines->first()->borrowing_record_id,
                        'audit_log_description' => "Bulk return for {$slipNo}: {$goodCount} good, {$damagedCount} damaged, {$missingCount} missing.",
                        'audit_log_ip_address' => (string) $request->ip(),
                        'audit_log_created_at' => now(),
                    ]);
                }
            });
        } catch (RuntimeException $e) {
            $code = (int) $e->getCode();

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], in_array($code, [404, 409, 422], true) ? $code : 422);
        }

        $summaryText = "Processed return for {$slipNo}: {$goodCount} good, {$damagedCount} damaged, {$missingCount} missing.";
        BorrowingDecisionMail::sendReturned($slipNo, $summaryText, [
            'damaged_count' => $damagedCount,
            'missing_count' => $missingCount,
        ]);

        return response()->json([
            'success' => true,
            'message' => $summaryText,
            'good_count' => $goodCount,
            'damaged_count' => $damagedCount,
            'missing_count' => $missingCount,
        ]);
    }
}
