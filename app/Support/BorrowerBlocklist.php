<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Throwable;

class BorrowerBlocklist
{
    public const DEFAULT_PASS_MINUTES = 60;

    public static function tablesReady(): bool
    {
        return Schema::hasTable('borrower_blocklist_table')
            && Schema::hasTable('borrower_override_requests_table');
    }

    public static function keyFor(?string $employeeId, ?string $name): string
    {
        $emp = strtoupper(trim((string) $employeeId));
        if ($emp !== '') {
            return 'emp:'.$emp;
        }

        $cleanName = mb_strtolower(trim((string) $name));

        return 'name:'.$cleanName;
    }

    public static function activeBlockFor(?string $employeeId, ?string $name, ?int $custodianId = null): ?object
    {
        if (! self::tablesReady()) {
            return null;
        }

        $emp = strtoupper(trim((string) $employeeId));
        $cleanName = mb_strtolower(trim((string) $name));
        $key = self::keyFor($emp, $cleanName);

        return DB::table('borrower_blocklist_table')
            ->where('is_active', true)
            ->where(function ($q) use ($key, $emp, $cleanName, $custodianId) {
                $q->where('borrower_key', $key);
                if ($emp !== '') {
                    $q->orWhereRaw('UPPER(TRIM(COALESCE(borrower_employee_id, ""))) = ?', [$emp]);
                }
                if ($custodianId && $custodianId > 0) {
                    $q->orWhere('borrower_custodian_id', $custodianId);
                }
                if ($cleanName !== '') {
                    $q->orWhereRaw('LOWER(TRIM(borrower_name)) = ?', [$cleanName]);
                }
            })
            ->orderByDesc('block_id')
            ->first();
    }

    /**
     * Batch lookup map keyed by lowercase borrower name and uppercase employee ID.
     *
     * @return array{by_name: array<string, object>, by_emp: array<string, object>, by_custodian: array<int, object>}
     */
    public static function activeBlockLookup(): array
    {
        $empty = ['by_name' => [], 'by_emp' => [], 'by_custodian' => []];
        if (! self::tablesReady()) {
            return $empty;
        }

        $rows = DB::table('borrower_blocklist_table')
            ->where('is_active', true)
            ->orderByDesc('block_id')
            ->get();

        foreach ($rows as $row) {
            $nameKey = mb_strtolower(trim((string) ($row->borrower_name ?? '')));
            if ($nameKey !== '' && ! isset($empty['by_name'][$nameKey])) {
                $empty['by_name'][$nameKey] = $row;
            }
            $empKey = strtoupper(trim((string) ($row->borrower_employee_id ?? '')));
            if ($empKey !== '' && ! isset($empty['by_emp'][$empKey])) {
                $empty['by_emp'][$empKey] = $row;
            }
            $cid = (int) ($row->borrower_custodian_id ?? 0);
            if ($cid > 0 && ! isset($empty['by_custodian'][$cid])) {
                $empty['by_custodian'][$cid] = $row;
            }
        }

        return $empty;
    }

    public static function activePassFor(object $block, ?string $employeeId = null, ?string $name = null): ?object
    {
        if (! self::tablesReady()) {
            return null;
        }

        $emp = strtoupper(trim((string) ($employeeId ?: ($block->borrower_employee_id ?? ''))));
        $cleanName = mb_strtolower(trim((string) ($name ?: ($block->borrower_name ?? ''))));

        return DB::table('borrower_override_requests_table')
            ->where('status', 'Approved')
            ->whereNotNull('pass_expires_at')
            ->where('pass_expires_at', '>', now())
            ->where(function ($q) use ($block, $emp, $cleanName) {
                $q->where('block_id', (int) $block->block_id)
                    ->orWhere('borrower_key', $block->borrower_key);
                if ($emp !== '') {
                    $q->orWhereRaw('UPPER(TRIM(COALESCE(borrower_employee_id, ""))) = ?', [$emp]);
                }
                if ($cleanName !== '') {
                    $q->orWhereRaw('LOWER(TRIM(borrower_name)) = ?', [$cleanName]);
                }
            })
            ->orderByDesc('pass_expires_at')
            ->first();
    }

    public static function pendingOverrideFor(object $block, ?string $employeeId = null, ?string $name = null): ?object
    {
        if (! self::tablesReady()) {
            return null;
        }

        $emp = strtoupper(trim((string) ($employeeId ?: ($block->borrower_employee_id ?? ''))));
        $cleanName = mb_strtolower(trim((string) ($name ?: ($block->borrower_name ?? ''))));

        return DB::table('borrower_override_requests_table')
            ->where('status', 'Pending')
            ->where(function ($q) use ($block, $emp, $cleanName) {
                $q->where('block_id', (int) $block->block_id)
                    ->orWhere('borrower_key', $block->borrower_key);
                if ($emp !== '') {
                    $q->orWhereRaw('UPPER(TRIM(COALESCE(borrower_employee_id, ""))) = ?', [$emp]);
                }
                if ($cleanName !== '') {
                    $q->orWhereRaw('LOWER(TRIM(borrower_name)) = ?', [$cleanName]);
                }
            })
            ->orderByDesc('override_id')
            ->first();
    }

    public static function statusForReporter(object $reporter): array
    {
        $emp = trim((string) ($reporter->reporter_employee_id ?? ''));
        $name = trim((string) ($reporter->reporter_full_name ?? ''));
        $block = self::activeBlockFor($emp, $name);

        if (! $block) {
            return [
                'blocked' => false,
                'has_active_pass' => false,
                'pass_override_id' => null,
            ];
        }

        $activePass = self::activePassFor($block, $emp, $name);
        $pending = $activePass ? null : self::pendingOverrideFor($block, $emp, $name);
        $latestRejected = null;
        if (! $activePass && ! $pending) {
            $rej = DB::table('borrower_override_requests_table')
                ->where('block_id', (int) $block->block_id)
                ->where('status', 'Rejected')
                ->orderByDesc('override_id')
                ->first();
            if ($rej) {
                $latestRejected = [
                    'review_remarks' => trim((string) ($rej->review_remarks ?? '')),
                    'reviewed_at' => $rej->reviewed_at ? Carbon::parse($rej->reviewed_at)->format('M j, Y g:i A') : '',
                ];
            }
        }

        $expiresAt = $activePass && $activePass->pass_expires_at
            ? Carbon::parse($activePass->pass_expires_at)
            : null;
        $remainingSeconds = $expiresAt ? max(0, (int) now()->diffInSeconds($expiresAt, false)) : 0;
        $remainingMinutes = $expiresAt ? max(1, (int) ceil($remainingSeconds / 60)) : 0;

        return [
            'blocked' => true,
            'block_id' => (int) $block->block_id,
            'reason' => trim((string) $block->block_reason),
            'blocked_at' => $block->blocked_at ? Carbon::parse($block->blocked_at)->format('M j, Y g:i A') : '',
            'has_active_pass' => $activePass !== null,
            'pass_override_id' => $activePass ? (int) $activePass->override_id : null,
            'pass_expires_at' => $expiresAt ? $expiresAt->format('M j, Y g:i A') : null,
            'pass_expires_at_iso' => $expiresAt ? $expiresAt->toIso8601String() : null,
            'pass_expires_time' => $expiresAt ? $expiresAt->format('g:i A') : null,
            'pass_remaining_seconds' => $remainingSeconds,
            'pass_remaining_minutes' => $remainingMinutes,
            'pending_request' => $pending ? [
                'override_id' => (int) $pending->override_id,
                'urgent_purpose' => (string) $pending->urgent_purpose,
                'created_at' => $pending->created_at ? Carbon::parse($pending->created_at)->format('M j, Y g:i A') : '',
            ] : null,
            'latest_rejected' => $latestRejected,
        ];
    }

    public static function violationCountFor(string $name, ?int $custodianId = null): int
    {
        if (! Schema::hasTable('borrowing_records_table')) {
            return 0;
        }

        $cleanName = mb_strtolower(trim($name));
        if ($cleanName === '' && (! $custodianId || $custodianId < 1)) {
            return 0;
        }

        $query = DB::table('borrowing_records_table')
            ->where(function ($q) use ($cleanName, $custodianId) {
                if ($cleanName !== '') {
                    $q->whereRaw('LOWER(TRIM(COALESCE(borrowing_borrower_name, ""))) = ?', [$cleanName]);
                }
                if ($custodianId && $custodianId > 0) {
                    $q->orWhere('borrowing_borrower_custodian_id', $custodianId);
                }
            })
            ->where(function ($q) {
                $q->where('borrowing_status', 'Overdue');
                if (Schema::hasColumn('borrowing_records_table', 'borrowing_return_condition')) {
                    $q->orWhereIn('borrowing_return_condition', ['Damaged', 'Missing']);
                }
                if (Schema::hasColumn('borrowing_records_table', 'borrowing_late_fee')) {
                    $q->orWhere('borrowing_late_fee', '>', 0);
                }
                if (Schema::hasColumn('borrowing_records_table', 'borrowing_damage_fee')) {
                    $q->orWhere('borrowing_damage_fee', '>', 0);
                }
            });

        return (int) $query->count();
    }

    public static function blockBorrower(
        string $name,
        string $reason,
        ?string $employeeId = null,
        ?int $custodianId = null,
        ?int $blockedBy = null
    ): int {
        $name = trim($name);
        $reason = trim($reason);
        $emp = strtoupper(trim((string) $employeeId));

        if ($emp === '' && $custodianId && $custodianId > 0 && Schema::hasTable('custodians_table')) {
            $emp = strtoupper(trim((string) DB::table('custodians_table')->where('custodian_id', $custodianId)->value('custodian_employee_id')));
        }
        $reporterId = null;
        if (Schema::hasTable('reporters_table')) {
            $rep = $emp !== ''
                ? DB::table('reporters_table')->whereRaw('UPPER(TRIM(reporter_employee_id)) = ?', [$emp])->first()
                : DB::table('reporters_table')->whereRaw('LOWER(TRIM(reporter_full_name)) = ?', [mb_strtolower($name)])->first();
            if ($rep) {
                $reporterId = (int) $rep->reporter_id;
                if ($emp === '' && ! empty($rep->reporter_employee_id)) {
                    $emp = strtoupper(trim((string) $rep->reporter_employee_id));
                }
            }
        }

        $key = self::keyFor($emp, $name);

        // Deactivate any prior active block for the same borrower before inserting the fresh one.
        DB::table('borrower_blocklist_table')
            ->where('is_active', true)
            ->where(function ($q) use ($key, $name, $emp, $custodianId) {
                $q->where('borrower_key', $key)
                    ->orWhereRaw('LOWER(TRIM(borrower_name)) = ?', [mb_strtolower($name)]);
                if ($emp !== '') {
                    $q->orWhereRaw('UPPER(TRIM(COALESCE(borrower_employee_id, ""))) = ?', [$emp]);
                }
                if ($custodianId && $custodianId > 0) {
                    $q->orWhere('borrower_custodian_id', $custodianId);
                }
            })
            ->update([
                'is_active' => false,
                'unblocked_by' => $blockedBy,
                'unblocked_at' => now(),
                'updated_at' => now(),
            ]);

        return (int) DB::table('borrower_blocklist_table')->insertGetId([
            'borrower_key' => $key,
            'borrower_name' => $name,
            'borrower_employee_id' => $emp !== '' ? $emp : null,
            'borrower_custodian_id' => $custodianId ?: null,
            'borrower_reporter_id' => $reporterId,
            'block_reason' => $reason,
            'is_active' => true,
            'blocked_by' => $blockedBy,
            'blocked_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public static function unblockBorrower(int $blockId, ?int $unblockedBy = null, ?string $remarks = null): bool
    {
        if (! self::tablesReady() || $blockId < 1) {
            return false;
        }

        $updated = DB::table('borrower_blocklist_table')
            ->where('block_id', $blockId)
            ->where('is_active', true)
            ->update([
                'is_active' => false,
                'unblocked_by' => $unblockedBy,
                'unblocked_at' => now(),
                'unblock_remarks' => $remarks ? trim($remarks) : null,
                'updated_at' => now(),
            ]);

        return $updated > 0;
    }

    public static function submitUrgentRequest(object $reporter, string $purpose): object
    {
        $emp = strtoupper(trim((string) ($reporter->reporter_employee_id ?? '')));
        $name = trim((string) ($reporter->reporter_full_name ?? 'Borrower'));
        $email = trim((string) ($reporter->reporter_email_address ?? ''));
        $block = self::activeBlockFor($emp, $name);

        if (! $block) {
            throw new \RuntimeException('Your account is not currently restricted from borrowing.');
        }

        $existingPending = self::pendingOverrideFor($block, $emp, $name);
        if ($existingPending) {
            throw new \RuntimeException('You already have a pending urgent borrow request awaiting System Administrator review.');
        }

        $id = (int) DB::table('borrower_override_requests_table')->insertGetId([
            'block_id' => (int) $block->block_id,
            'borrower_key' => $block->borrower_key,
            'borrower_name' => $name,
            'borrower_employee_id' => $emp !== '' ? $emp : null,
            'borrower_email' => $email !== '' ? $email : null,
            'urgent_purpose' => trim($purpose),
            'status' => 'Pending',
            'duration_minutes' => self::DEFAULT_PASS_MINUTES,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if (Schema::hasTable('notifications_table')) {
            try {
                DB::table('notifications_table')->insert([
                    'notification_user_id' => null,
                    'notification_target_role' => 'System Administrator',
                    'notification_title' => 'Urgent Borrow Override Request',
                    'notification_message' => $name.($emp !== '' ? ' ('.$emp.')' : '').' requested a temporary borrow pass while restricted.',
                    'notification_type' => 'borrow_override_request',
                    'notification_category' => 'Borrowing',
                    'notification_reference_type' => 'borrower_override',
                    'notification_reference_id' => $id,
                    'notification_url' => '/admin/borrowing?view=urgent',
                    'notification_created_at' => now(),
                ]);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return DB::table('borrower_override_requests_table')->where('override_id', $id)->first();
    }

    public static function pendingOverrides(): Collection
    {
        if (! self::tablesReady()) {
            return collect();
        }

        return DB::table('borrower_override_requests_table as o')
            ->leftJoin('borrower_blocklist_table as b', 'b.block_id', '=', 'o.block_id')
            ->where('o.status', 'Pending')
            ->orderByDesc('o.created_at')
            ->get([
                'o.*',
                'b.block_reason',
            ]);
    }

    /**
     * Currently active approved urgent passes (not yet expired), with any equipment
     * borrowed during each pass attached as ->borrowed_items.
     */
    public static function activeApprovedPasses(): Collection
    {
        if (! self::tablesReady()) {
            return collect();
        }

        $passes = DB::table('borrower_override_requests_table as o')
            ->leftJoin('borrower_blocklist_table as b', 'b.block_id', '=', 'o.block_id')
            ->where('o.status', 'Approved')
            ->whereNotNull('o.pass_expires_at')
            ->where('o.pass_expires_at', '>', now())
            ->orderBy('o.pass_expires_at')
            ->get([
                'o.*',
                'b.block_reason',
            ]);

        if ($passes->isEmpty()) {
            return collect();
        }

        $itemsByOverride = collect();
        if (
            Schema::hasTable('borrowing_records_table')
            && Schema::hasColumn('borrowing_records_table', 'borrowing_override_request_id')
        ) {
            $overrideIds = $passes->pluck('override_id')->map(fn ($id) => (int) $id)->all();
            $itemsByOverride = DB::table('borrowing_records_table as br')
                ->leftJoin('equipment_table as e', 'e.equipment_id', '=', 'br.borrowing_equipment_id')
                ->leftJoin('rooms_table as r', 'r.room_id', '=', 'e.equipment_room_id')
                ->whereIn('br.borrowing_override_request_id', $overrideIds)
                ->orderByDesc('br.borrowing_created_at')
                ->get([
                    'br.borrowing_record_id',
                    'br.borrowing_override_request_id',
                    'br.borrowing_transaction_no',
                    'br.borrowing_status',
                    'br.borrowing_quantity',
                    'br.borrowing_date',
                    'br.borrowing_expected_return_date',
                    'br.borrowing_purpose',
                    'e.equipment_id',
                    'e.equipment_name',
                    'e.equipment_asset_tag',
                    'e.equipment_serial_number',
                    'r.room_name',
                ])
                ->groupBy('borrowing_override_request_id');
        }

        return $passes->map(function ($pass) use ($itemsByOverride) {
            $pass->borrowed_items = $itemsByOverride->get((int) $pass->override_id, collect())->values();

            return $pass;
        });
    }

    /**
     * Active borrows flagged as Watched (borrowed under an urgent override pass).
     */
    public static function watchedBorrows(): Collection
    {
        if (
            ! Schema::hasTable('borrowing_records_table')
            || ! Schema::hasColumn('borrowing_records_table', 'borrowing_is_watched')
        ) {
            return collect();
        }

        $query = DB::table('borrowing_records_table as br')
            ->leftJoin('equipment_table as e', 'e.equipment_id', '=', 'br.borrowing_equipment_id')
            ->leftJoin('rooms_table as r', 'r.room_id', '=', 'e.equipment_room_id')
            ->where('br.borrowing_is_watched', true)
            ->whereIn('br.borrowing_status', ['Pending', 'Ready for Pickup', 'Borrowed', 'Overdue'])
            ->orderBy('br.borrowing_expected_return_date');

        $select = [
            'br.borrowing_record_id',
            'br.borrowing_transaction_no',
            'br.borrowing_borrower_name',
            'br.borrowing_borrower_department',
            'br.borrowing_status',
            'br.borrowing_quantity',
            'br.borrowing_date',
            'br.borrowing_expected_return_date',
            'br.borrowing_purpose',
            'e.equipment_id',
            'e.equipment_name',
            'e.equipment_asset_tag',
            'e.equipment_serial_number',
            'r.room_name',
        ];

        if (self::tablesReady() && Schema::hasColumn('borrowing_records_table', 'borrowing_override_request_id')) {
            $query->leftJoin('borrower_override_requests_table as o', 'o.override_id', '=', 'br.borrowing_override_request_id');
            $select[] = 'o.pass_expires_at';
            $select[] = 'o.urgent_purpose';
            $select[] = 'o.borrower_employee_id';
        }

        return $query->get($select);
    }

    public static function approveOverride(int $overrideId, int $durationMinutes = 60, ?string $remarks = null, ?int $reviewerId = null): ?object
    {
        if (! self::tablesReady()) {
            return null;
        }

        $row = DB::table('borrower_override_requests_table')->where('override_id', $overrideId)->first();
        if (! $row || $row->status !== 'Pending') {
            return null;
        }

        $minutes = max(15, min(480, $durationMinutes));
        $startsAt = now();
        $expiresAt = now()->addMinutes($minutes);

        DB::table('borrower_override_requests_table')
            ->where('override_id', $overrideId)
            ->update([
                'status' => 'Approved',
                'duration_minutes' => $minutes,
                'reviewed_by' => $reviewerId,
                'reviewed_at' => $startsAt,
                'review_remarks' => $remarks ? trim($remarks) : null,
                'pass_starts_at' => $startsAt,
                'pass_expires_at' => $expiresAt,
                'updated_at' => now(),
            ]);

        $updated = DB::table('borrower_override_requests_table')->where('override_id', $overrideId)->first();
        self::sendDecisionEmail($updated, true);

        return $updated;
    }

    public static function rejectOverride(int $overrideId, ?string $remarks = null, ?int $reviewerId = null): ?object
    {
        if (! self::tablesReady()) {
            return null;
        }

        $row = DB::table('borrower_override_requests_table')->where('override_id', $overrideId)->first();
        if (! $row || $row->status !== 'Pending') {
            return null;
        }

        DB::table('borrower_override_requests_table')
            ->where('override_id', $overrideId)
            ->update([
                'status' => 'Rejected',
                'reviewed_by' => $reviewerId,
                'reviewed_at' => now(),
                'review_remarks' => $remarks ? trim($remarks) : null,
                'updated_at' => now(),
            ]);

        $updated = DB::table('borrower_override_requests_table')->where('override_id', $overrideId)->first();
        self::sendDecisionEmail($updated, false);

        return $updated;
    }

    private static function sendDecisionEmail(?object $override, bool $approved): void
    {
        if (! $override) {
            return;
        }

        $email = trim((string) ($override->borrower_email ?? ''));
        if ($email === '' && ! empty($override->borrower_employee_id) && Schema::hasTable('reporters_table')) {
            $email = trim((string) DB::table('reporters_table')
                ->whereRaw('UPPER(TRIM(reporter_employee_id)) = ?', [strtoupper(trim((string) $override->borrower_employee_id))])
                ->value('reporter_email_address'));
        }
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $expiresLabel = $override->pass_expires_at
            ? Carbon::parse($override->pass_expires_at)->format('M j, Y g:i A')
            : '';

        $subject = $approved
            ? 'PaAyo — Urgent Borrow Pass Approved (Valid until '.$expiresLabel.')'
            : 'PaAyo — Urgent Borrow Request Not Approved';

        try {
            Mail::send('emails.borrower-override-decision', [
                'name' => $override->borrower_name,
                'employeeId' => $override->borrower_employee_id ?: '—',
                'approved' => $approved,
                'durationMinutes' => (int) ($override->duration_minutes ?? 60),
                'expiresAt' => $expiresLabel,
                'purpose' => (string) ($override->urgent_purpose ?? ''),
                'remarks' => trim((string) ($override->review_remarks ?? '')),
                'appUrl' => rtrim((string) config('app.url'), '/'),
            ], function ($message) use ($email, $subject) {
                $message->to($email)->subject($subject);
            });
        } catch (Throwable $e) {
            report($e);
        }
    }
}
