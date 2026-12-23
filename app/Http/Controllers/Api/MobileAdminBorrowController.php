<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\BorrowingSubmissionService;
use App\Support\BorrowingDecisionMail;
use App\Support\BorrowingFees;
use App\Support\EquipmentInventoryStatuses;
use App\Support\RoleAccess;
use App\Support\WorkflowNotifier;
use Carbon\Carbon;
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

        $borrowing->syncOverdueBorrows();
        $feeRates = BorrowingFees::rates();
        $lateFeePerDay = (float) ($feeRates['late_fee_per_day'] ?? 0.0);

        $catalog = $borrowing->borrowableCatalog();
        $availByPool = [];
        foreach ($catalog as $c) {
            $poolKey = mb_strtolower(trim((string) ($c['name'] ?? ''))).'|'.((int) ($c['roomId'] ?? 0));
            $availByPool[$poolKey] = ($availByPool[$poolKey] ?? 0) + max(0, (int) ($c['available'] ?? 0));
        }

        $hasCustodians = Schema::hasTable('custodians_table')
            && Schema::hasColumn('borrowing_records_table', 'borrowing_borrower_custodian_id')
            && Schema::hasColumn('custodians_table', 'custodian_employee_id');
        $hasReleasedBy = Schema::hasTable('users_table')
            && Schema::hasColumn('borrowing_records_table', 'borrowing_released_by')
            && Schema::hasColumn('users_table', 'user_full_name');
        $hasReleasedAt = Schema::hasColumn('borrowing_records_table', 'borrowing_released_at');

        $rowsQuery = DB::table('borrowing_records_table as b')
            ->leftJoin('equipment_table as e', 'b.borrowing_equipment_id', '=', 'e.equipment_id')
            ->leftJoin('rooms_table as r', function ($join) {
                $join->on('r.room_id', '=', DB::raw('COALESCE(b.borrowing_from_room_id, e.equipment_room_id)'));
            })
            ->when($hasCustodians, function ($q) {
                $q->leftJoin('custodians_table as c', 'c.custodian_id', '=', 'b.borrowing_borrower_custodian_id');
            })
            ->when($hasReleasedBy, function ($q) {
                $q->leftJoin('users_table as rel_u', 'rel_u.user_id', '=', 'b.borrowing_released_by');
            })
            ->whereIn('b.borrowing_status', ['Ready for Pickup', 'Borrowed', 'Overdue'])
            ->whereNotNull('b.borrowing_transaction_no')
            ->where('b.borrowing_transaction_no', '<>', '')
            ->orderBy('b.borrowing_date')
            ->orderBy('b.borrowing_record_id');

        $rows = $rowsQuery->get([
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
            $hasReleasedAt ? 'b.borrowing_released_at' : DB::raw('NULL as borrowing_released_at'),
            $hasReleasedBy ? 'rel_u.user_full_name as released_by_name' : DB::raw("'' as released_by_name"),
            Schema::hasColumn('borrowing_records_table', 'borrowing_event_location')
                ? 'b.borrowing_event_location'
                : DB::raw("'' as borrowing_event_location"),
            $hasCustodians
                ? 'c.custodian_employee_id as borrower_employee_id'
                : DB::raw("'' as borrower_employee_id"),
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
                    $fromIso = null;
                    if (! empty($row->borrowing_date)) {
                        try {
                            $fromIso = Carbon::parse($row->borrowing_date)->format('Y-m-d\TH:i:s');
                        } catch (\Throwable) {
                            $fromIso = null;
                        }
                    }
                    $retIso = null;
                    if (! empty($row->borrowing_expected_return_date)) {
                        try {
                            $retIso = Carbon::parse($row->borrowing_expected_return_date)->format('Y-m-d\TH:i:s');
                        } catch (\Throwable) {
                            $retIso = null;
                        }
                    }
                    $releaseSlips[$slipNo] = [
                        'slip_no' => $slipNo,
                        'status' => $status,
                        'status_label' => BorrowingSubmissionService::teacherStatusLabel($status),
                        'borrower_name' => trim((string) ($row->borrowing_borrower_name ?? '')),
                        'borrower_employee_id' => trim((string) ($row->borrower_employee_id ?? '')),
                        'borrow_from' => BorrowingSubmissionService::formatPublicDateTime($row->borrowing_date ?? null),
                        'borrow_from_iso' => $fromIso,
                        'expected_return' => BorrowingSubmissionService::formatPublicDateTime($row->borrowing_expected_return_date ?? null),
                        'expected_return_iso' => $retIso,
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
                    $fromIso = null;
                    if (! empty($row->borrowing_date)) {
                        try {
                            $fromIso = Carbon::parse($row->borrowing_date)->format('Y-m-d\TH:i:s');
                        } catch (\Throwable) {
                            $fromIso = null;
                        }
                    }
                    $retIso = null;
                    if (! empty($row->borrowing_expected_return_date)) {
                        try {
                            $retIso = Carbon::parse($row->borrowing_expected_return_date)->format('Y-m-d\TH:i:s');
                        } catch (\Throwable) {
                            $retIso = null;
                        }
                    }
                    $returnSlips[$slipNo] = [
                        'slip_no' => $slipNo,
                        'status' => $status,
                        'status_label' => BorrowingSubmissionService::teacherStatusLabel($status),
                        'borrower_name' => trim((string) ($row->borrowing_borrower_name ?? '')),
                        'borrower_employee_id' => trim((string) ($row->borrower_employee_id ?? '')),
                        'borrow_from' => BorrowingSubmissionService::formatPublicDateTime($row->borrowing_date ?? null),
                        'borrow_from_iso' => $fromIso,
                        'expected_return' => BorrowingSubmissionService::formatPublicDateTime($row->borrowing_expected_return_date ?? null),
                        'expected_return_iso' => $retIso,
                        'released_at' => BorrowingSubmissionService::formatPublicDateTime($row->borrowing_released_at ?? null),
                        'released_by_name' => trim((string) ($row->released_by_name ?? '')) ?: null,
                        'days_overdue' => 0,
                        'estimated_late_fee' => 0.0,
                        'late_fee_per_day' => $lateFeePerDay,
                        'location' => trim((string) ($row->borrowing_event_location ?? '')),
                        'purpose' => trim((string) ($row->borrowing_purpose ?? '')),
                        'lines' => [],
                        'released_units' => [],
                    ];
                } elseif ($status === 'Overdue') {
                    $returnSlips[$slipNo]['status'] = 'Overdue';
                    $returnSlips[$slipNo]['status_label'] = BorrowingSubmissionService::teacherStatusLabel('Overdue');
                }
                if ($status === 'Overdue') {
                    $rowDaysLate = BorrowingFees::daysLate($row->borrowing_expected_return_date ?? null);
                    $returnSlips[$slipNo]['days_overdue'] = max((int) $returnSlips[$slipNo]['days_overdue'], $rowDaysLate);
                    $returnSlips[$slipNo]['estimated_late_fee'] = round(
                        ((float) $returnSlips[$slipNo]['estimated_late_fee']) + ($rowDaysLate * $lateFeePerDay * $qty),
                        2
                    );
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

        $toRelease = $formatSlips($releaseSlips);
        usort($toRelease, static function (array $a, array $b): int {
            $ta = (string) ($a['borrow_from_iso'] ?? '');
            $tb = (string) ($b['borrow_from_iso'] ?? '');

            return $ta !== $tb ? strcmp($ta, $tb) : strcmp((string) $a['slip_no'], (string) $b['slip_no']);
        });

        $toReturn = $formatSlips($returnSlips);
        usort($toReturn, static function (array $a, array $b): int {
            $oa = (($a['status'] ?? '') === 'Overdue') ? 0 : 1;
            $ob = (($b['status'] ?? '') === 'Overdue') ? 0 : 1;
            if ($oa !== $ob) {
                return $oa <=> $ob;
            }
            $ta = (string) ($a['expected_return_iso'] ?? '');
            $tb = (string) ($b['expected_return_iso'] ?? '');

            return $ta !== $tb ? strcmp($ta, $tb) : strcmp((string) $a['slip_no'], (string) $b['slip_no']);
        });

        return response()->json([
            'success' => true,
            'to_release' => $toRelease,
            'to_return' => $toReturn,
        ]);
    }

    /**
     * POST /api/admin/borrowing/{slipNo}/release/scan
     */
    public function verifyReleaseQr(Request $request, string $slipNo, BorrowingSubmissionService $borrowing): JsonResponse
    {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        $result = $borrowing->verifyAdminReleaseQr($slipNo, (string) $request->input('qr', ''));
        if (! ($result['success'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Could not verify QR code.',
            ], (int) ($result['status'] ?? 422));
        }

        return response()->json([
            'success' => true,
            'line_id' => $result['line_id'] ?? null,
            'unit' => $result['unit'] ?? null,
        ]);
    }

    /**
     * POST /api/admin/borrowing/{slipNo}/release/complete
     * Supports full and partial release of scanned individual equipment IDs.
     */
    public function completeRelease(Request $request, string $slipNo, BorrowingSubmissionService $borrowing): JsonResponse
    {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        $rawIds = $request->input('equipment_ids', []);
        $equipmentIds = is_array($rawIds) ? $rawIds : [];
        $partialReason = trim((string) $request->input('partial_release_reason', ''));

        try {
            $result = $borrowing->completeAdminQrRelease(
                $slipNo,
                $equipmentIds,
                $request->user()?->getKey(),
                (string) $request->ip(),
                'mobile',
                $partialReason !== '' ? $partialReason : null
            );
        } catch (RuntimeException $e) {
            $code = (int) $e->getCode();

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], in_array($code, [404, 409, 422], true) ? $code : 422);
        }

        return response()->json([
            'success' => true,
            'message' => $result['message'],
            'released_count' => $result['released_count'],
            'requested_count' => $result['requested_count'],
            'released_at' => $result['released_at'] ?? null,
            'released_by_name' => $result['released_by_name'] ?? null,
            'released_units' => $result['released_units'] ?? [],
        ]);
    }

    /**
     * POST /api/admin/borrowing/{slipNo}/return/scan
     */
    public function verifyReturnQr(Request $request, string $slipNo, BorrowingSubmissionService $borrowing): JsonResponse
    {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        $result = $borrowing->verifyAdminReturnQr($slipNo, (string) $request->input('qr', ''));
        if (! ($result['success'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Could not verify return QR.',
            ], (int) ($result['status'] ?? 422));
        }

        return response()->json([
            'success' => true,
            'unit' => $result['unit'] ?? null,
        ]);
    }

    /**
     * POST /api/admin/borrowing/{slipNo}/return/complete
     * Processes per-unit return statuses: good, damaged, missing.
     */
    public function completeBulkReturn(Request $request, string $slipNo, BorrowingSubmissionService $borrowing): JsonResponse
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
        $actorEmployeeId = $request->user()?->user_employee_id ?? null;
        $partialReturn = filter_var($request->input('partial_return', false), FILTER_VALIDATE_BOOL);
        $goodCount = 0;
        $damagedCount = 0;
        $missingCount = 0;
        $remainingOutCount = 0;
        $maxLateDays = 0;
        $totalLateFee = 0.0;
        $totalDamageFee = 0.0;
        $totalMissingFee = 0.0;
        $damagedReportsToCreate = [];
        $returnedGoodIds = [];

        $feeRates = BorrowingFees::rates();
        $hasLateFeeCol = Schema::hasColumn('borrowing_records_table', 'borrowing_late_fee');
        $hasDamageFeeCol = Schema::hasColumn('borrowing_records_table', 'borrowing_damage_fee');
        $hasFeeStatusCol = Schema::hasColumn('borrowing_records_table', 'borrowing_fee_status');
        $primaryRecordId = 0;
        $primaryEquipmentName = 'Equipment';
        $borrowerName = 'Borrower';

        try {
            DB::transaction(function () use (
                $slipNo,
                $statusById,
                $actorId,
                $partialReturn,
                $request,
                $feeRates,
                $hasLateFeeCol,
                $hasDamageFeeCol,
                $hasFeeStatusCol,
                &$goodCount,
                &$damagedCount,
                &$missingCount,
                &$remainingOutCount,
                &$maxLateDays,
                &$totalLateFee,
                &$totalDamageFee,
                &$totalMissingFee,
                &$damagedReportsToCreate,
                &$returnedGoodIds,
                &$primaryRecordId,
                &$primaryEquipmentName,
                &$borrowerName
            ) {
                $lines = DB::table('borrowing_records_table as b')
                    ->leftJoin('equipment_table as e', 'b.borrowing_equipment_id', '=', 'e.equipment_id')
                    ->where('b.borrowing_transaction_no', $slipNo)
                    ->whereIn('b.borrowing_status', ['Borrowed', 'Overdue'])
                    ->orderBy('b.borrowing_record_id')
                    ->lockForUpdate()
                    ->get([
                        'b.*',
                        'e.equipment_name',
                        'e.equipment_room_id',
                        'e.equipment_purchase_cost',
                    ]);

                if ($lines->isEmpty()) {
                    throw new RuntimeException('No open borrowed items found for '.$slipNo.'.', 409);
                }

                $firstLine = $lines->first();
                $primaryRecordId = (int) ($firstLine->borrowing_record_id ?? 0);
                $primaryEquipmentName = trim((string) ($firstLine->equipment_name ?? '')) ?: 'Equipment';
                $borrowerName = trim((string) ($firstLine->borrowing_borrower_name ?? '')) ?: 'Borrower';

                $hasLateDaysCol = Schema::hasColumn('borrowing_records_table', 'borrowing_late_days');

                foreach ($lines as $line) {
                    $eid = (int) $line->borrowing_equipment_id;
                    if ($partialReturn && ! isset($statusById[$eid])) {
                        $remainingOutCount++;
                        continue;
                    }
                    $rec = $statusById[$eid] ?? ['status' => 'missing', 'remarks' => null];
                    $st = $rec['status'];
                    $remarks = $rec['remarks'];

                    // Per-unit late fee parity with Web returnEquipment: rate × days × qty.
                    $lineQty = max(1, (int) ($line->borrowing_quantity ?? 1));
                    $daysLate = BorrowingFees::daysLate($line->borrowing_expected_return_date ?? null);
                    $lateFee = round($daysLate * $feeRates['late_fee_per_day'] * $lineQty, 2);
                    $maxLateDays = max($maxLateDays, $daysLate);
                    $totalLateFee = round($totalLateFee + $lateFee, 2);

                    $damageOrMissingFee = 0.0;

                    if ($st === 'good') {
                        $goodCount++;
                        if ($eid > 0) {
                            $returnedGoodIds[] = $eid;
                        }
                        $conditionLabel = 'Good';
                        $eqPatch = [
                            'equipment_inventory_status' => EquipmentInventoryStatuses::ACTIVE,
                            'equipment_condition_status' => 'Good',
                        ];
                    } elseif ($st === 'damaged') {
                        $damagedCount++;
                        $conditionLabel = 'Damaged';
                        $damageOrMissingFee = $feeRates['damage_fee'];
                        $totalDamageFee = round($totalDamageFee + $damageOrMissingFee, 2);
                        $eqPatch = [
                            'equipment_inventory_status' => 'Under Maintenance',
                            'equipment_condition_status' => 'Damaged',
                        ];
                        $damagedReportsToCreate[] = [
                            'equipment_id' => $eid,
                            'room_id' => (int) ($line->borrowing_from_room_id ?: ($line->equipment_room_id ?? 0)),
                            'record' => $line,
                            'equipment_name' => trim((string) ($line->equipment_name ?? 'Equipment')) ?: 'Equipment',
                            'borrower_name' => trim((string) ($line->borrowing_borrower_name ?? 'Borrower')) ?: 'Borrower',
                        ];
                    } else {
                        $missingCount++;
                        $conditionLabel = 'Missing';
                        $unitCost = (float) ($line->equipment_purchase_cost ?? 0);
                        $damageOrMissingFee = $unitCost > 0 ? round($unitCost, 2) : $feeRates['missing_fee'];
                        $totalMissingFee = round($totalMissingFee + $damageOrMissingFee, 2);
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
                    if (
                        $st !== 'missing'
                        && Schema::hasColumn('borrowing_records_table', 'borrowing_returned_to_room_id')
                        && ! empty($line->borrowing_from_room_id)
                    ) {
                        $borrowPatch['borrowing_returned_to_room_id'] = (int) $line->borrowing_from_room_id;
                    }
                    if ($hasLateDaysCol) {
                        $borrowPatch['borrowing_late_days'] = $daysLate;
                    }
                    if ($hasLateFeeCol) {
                        $borrowPatch['borrowing_late_fee'] = $lateFee;
                    }
                    if ($hasDamageFeeCol) {
                        $borrowPatch['borrowing_damage_fee'] = $damageOrMissingFee;
                    }
                    if ($hasFeeStatusCol && ($lateFee + $damageOrMissingFee) > 0) {
                        $borrowPatch['borrowing_fee_status'] = 'Unpaid';
                    }

                    DB::table('borrowing_records_table')
                        ->where('borrowing_record_id', $line->borrowing_record_id)
                        ->update($borrowPatch);

                    DB::table('equipment_table')
                        ->where('equipment_id', $eid)
                        ->update($eqPatch);
                }

                if ($partialReturn && ($goodCount + $damagedCount) === 0) {
                    throw new RuntimeException('Scan at least one returned unit before submitting a partial return.', 422);
                }

                if (Schema::hasTable('audit_logs_table')) {
                    $isPartialLog = $partialReturn && $remainingOutCount > 0;
                    $returnedCount = $goodCount + $damagedCount;
                    DB::table('audit_logs_table')->insert([
                        'audit_log_user_id' => $actorId,
                        'audit_log_action' => $isPartialLog
                            ? 'Partially returned borrowed equipment (QR)'
                            : 'Returned borrowed equipment (QR)',
                        'audit_log_module' => 'Borrowing',
                        'audit_log_table_name' => 'borrowing_records_table',
                        'audit_log_reference_id' => (int) $lines->first()->borrowing_record_id,
                        'audit_log_description' => $isPartialLog
                            ? "Partial return for {$slipNo}: {$returnedCount} returned ({$goodCount} good, {$damagedCount} damaged), {$remainingOutCount} still out."
                            : "Bulk return for {$slipNo}: {$goodCount} good, {$damagedCount} damaged, {$missingCount} missing.",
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

        foreach ($damagedReportsToCreate as $dmg) {
            try {
                $borrowing->autoCreateDamagedBorrowReport(
                    $dmg['equipment_id'],
                    $dmg['room_id'],
                    $dmg['record'],
                    $dmg['equipment_name'],
                    $dmg['borrower_name'],
                    $actorEmployeeId ? (string) $actorEmployeeId : null
                );
            } catch (\Throwable) {
                // Non-fatal: return already committed.
            }
        }

        $totalFee = round($totalLateFee + $totalDamageFee + $totalMissingFee, 2);

        $isPartialDone = $partialReturn && $remainingOutCount > 0;
        $summaryText = $isPartialDone
            ? "Partially returned ".($goodCount + $damagedCount)." item(s) for {$slipNo}: {$goodCount} good, {$damagedCount} damaged ({$remainingOutCount} still out)."
            : "Processed return for {$slipNo}: {$goodCount} good, {$damagedCount} damaged, {$missingCount} missing.";
        if ($totalFee > 0) {
            $summaryText .= ' Total amount due: '.BorrowingFees::money($totalFee).'.';
            $fineParts = [];
            if ($totalLateFee > 0) {
                $fineParts[] = 'late fee';
            }
            if ($damagedCount > 0 && $totalDamageFee > 0) {
                $fineParts[] = $damagedCount.' damaged';
            }
            if ($missingCount > 0 && $totalMissingFee > 0) {
                $fineParts[] = $missingCount.' missing';
            }
            WorkflowNotifier::toRole(
                WorkflowNotifier::ROLE_ACCOUNTING,
                'Borrowing Fine Due',
                $borrowerName.' owes '.BorrowingFees::money($totalFee).' for '.$primaryEquipmentName
                    .($fineParts !== [] ? ' ('.implode(', ', $fineParts).')' : '')
                    .'. Collect payment and issue an Official Receipt.',
                'borrowing_fine_due',
                'BORROW',
                $primaryRecordId > 0 ? $primaryRecordId : null,
                '/accounting/dashboard'
            );
        }

        BorrowingDecisionMail::sendReturned($slipNo, $summaryText, [
            'damaged_count' => $damagedCount,
            'missing_count' => $missingCount,
            'late_days' => $maxLateDays,
            'late_fee_total' => round($totalLateFee, 2),
            'damage_fine_total' => round($totalDamageFee, 2),
            'missing_fine_total' => round($totalMissingFee, 2),
            'fee_total' => $totalFee,
        ]);

        $queuedReservations = $returnedGoodIds !== []
            ? $borrowing->queuedReservationsForEquipment($returnedGoodIds)
            : [];

        return response()->json([
            'success' => true,
            'message' => $summaryText,
            'partial_return' => $isPartialDone,
            'remaining_count' => $remainingOutCount,
            'good_count' => $goodCount,
            'damaged_count' => $damagedCount,
            'missing_count' => $missingCount,
            'late_days' => $maxLateDays,
            'late_fee' => $totalLateFee,
            'damage_fee' => $totalDamageFee,
            'missing_fee' => $totalMissingFee,
            'total_fee' => $totalFee,
            'fee_status' => $totalFee > 0 ? 'Unpaid' : null,
            'queued_reservations' => $queuedReservations,
        ]);
    }
}
