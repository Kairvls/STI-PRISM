<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Throwable;

class BorrowingDecisionMail
{
    /**
     * Email the teacher after an online borrow slip is accepted or denied.
     */
    public static function sendDecision(string $slipNo, string $decision, ?string $reason = null): bool
    {
        $slipNo = trim($slipNo);
        $decision = strtolower(trim($decision));
        if ($slipNo === '' || ! in_array($decision, ['accepted', 'denied'], true)) {
            return false;
        }

        $payload = self::payloadForSlip($slipNo);
        if (! $payload || ! ReporterPins::canEmail($payload['reporter'])) {
            return false;
        }

        $statusLabel = $decision === 'accepted' ? 'Approved — Ready for Pickup' : 'Denied';
        $subject = 'Re: PaAyo Borrow '.$slipNo;

        try {
            Mail::send('emails.borrow-decision', [
                'name' => $payload['reporter']->reporter_full_name,
                'employeeId' => $payload['reporter']->reporter_employee_id,
                'slipNo' => $slipNo,
                'decision' => $decision,
                'statusLabel' => $statusLabel,
                'reason' => $reason,
                'borrowFrom' => $payload['borrow_from'],
                'expectedReturn' => $payload['expected_return'],
                'items' => $payload['items'],
                'nextStep' => $payload['next_step'],
                'appUrl' => $payload['app_url'],
            ], function ($message) use ($payload, $subject, $slipNo) {
                $message->to($payload['reporter']->reporter_email_address)->subject($subject);
                self::applyThreadHeaders($message, $slipNo, false);
            });

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /**
     * Email the slip right after an online request is submitted.
     */
    public static function sendSubmitted(string $slipNo): bool
    {
        $slipNo = trim($slipNo);
        if ($slipNo === '') {
            return false;
        }

        $payload = self::payloadForSlip($slipNo);
        if (! $payload || ! ReporterPins::canEmail($payload['reporter'])) {
            return false;
        }

        $subject = 'PaAyo Borrow '.$slipNo;

        try {
            Mail::send('emails.borrow-decision', [
                'name' => $payload['reporter']->reporter_full_name,
                'employeeId' => $payload['reporter']->reporter_employee_id,
                'slipNo' => $slipNo,
                'decision' => 'submitted',
                'statusLabel' => 'Pending approval',
                'reason' => null,
                'borrowFrom' => $payload['borrow_from'],
                'expectedReturn' => $payload['expected_return'],
                'items' => $payload['items'],
                'nextStep' => 'Wait for the property custodian to review your request. You’ll receive an update in this email thread once it’s approved and ready for pickup.',
                'appUrl' => $payload['app_url'],
            ], function ($message) use ($payload, $subject, $slipNo) {
                $message->to($payload['reporter']->reporter_email_address)->subject($subject);
                self::applyThreadHeaders($message, $slipNo, true);
            });

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /**
     * Email the borrower when staff logs a walk-in / direct borrow.
     */
    public static function sendLogged(string $slipNo): bool
    {
        $slipNo = trim($slipNo);
        if ($slipNo === '') {
            return false;
        }

        $payload = self::payloadForSlip($slipNo, false);
        if (! $payload || ! ReporterPins::canEmail($payload['reporter'])) {
            return false;
        }

        $subject = 'PaAyo Borrow '.$slipNo;

        try {
            Mail::send('emails.borrow-decision', [
                'name' => $payload['reporter']->reporter_full_name,
                'employeeId' => $payload['reporter']->reporter_employee_id,
                'slipNo' => $slipNo,
                'decision' => 'logged',
                'statusLabel' => 'Borrowed',
                'reason' => null,
                'borrowFrom' => $payload['borrow_from'],
                'expectedReturn' => $payload['expected_return'],
                'items' => $payload['items'],
                'nextStep' => 'Please return the equipment to Property / Maintenance on or before the expected return date. Future status updates will appear in this email thread.',
                'appUrl' => $payload['app_url'],
            ], function ($message) use ($payload, $subject, $slipNo) {
                $message->to($payload['reporter']->reporter_email_address)->subject($subject);
                self::applyThreadHeaders($message, $slipNo, true);
            });

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /**
     * Email the borrower when a Ready for Pickup slip is physically released / picked up.
     */
    public static function sendReleased(string $slipNo): bool
    {
        $slipNo = trim($slipNo);
        if ($slipNo === '') {
            return false;
        }

        $payload = self::payloadForSlip($slipNo, false);
        if (! $payload || ! ReporterPins::canEmail($payload['reporter'])) {
            return false;
        }

        $subject = 'Re: PaAyo Borrow '.$slipNo;

        try {
            Mail::send('emails.borrow-decision', [
                'name' => $payload['reporter']->reporter_full_name,
                'employeeId' => $payload['reporter']->reporter_employee_id,
                'slipNo' => $slipNo,
                'decision' => 'released',
                'statusLabel' => 'Borrowed (Picked up)',
                'reason' => null,
                'borrowFrom' => $payload['borrow_from'],
                'expectedReturn' => $payload['expected_return'],
                'items' => $payload['items'],
                'nextStep' => 'Your equipment has been released. Please return it to Property / Maintenance on or before the expected return date.',
                'appUrl' => $payload['app_url'],
            ], function ($message) use ($payload, $subject, $slipNo) {
                $message->to($payload['reporter']->reporter_email_address)->subject($subject);
                self::applyThreadHeaders($message, $slipNo, false);
            });

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /**
     * Email the borrower when equipment on a borrow slip is returned (partially or in full).
     *
     * @param  array<string, mixed>  $returnSummary
     */
    public static function sendReturned(string $slipNo, ?string $summaryNote = null, array $returnSummary = []): bool
    {
        $slipNo = trim($slipNo);
        if ($slipNo === '') {
            return false;
        }

        $payload = self::payloadForSlip($slipNo, false);
        if (! $payload || ! ReporterPins::canEmail($payload['reporter'])) {
            return false;
        }

        $isFeeUpdate = ($returnSummary['email_type'] ?? null) === 'fee_update';
        $feeAction = (string) ($returnSummary['fee_action'] ?? '');

        $damagedCount = (int) ($returnSummary['damaged_count'] ?? 0);
        $missingCount = (int) ($returnSummary['missing_count'] ?? 0);
        $lateDays = (int) ($returnSummary['late_days'] ?? 0);
        $lateFee = round((float) ($returnSummary['late_fee_total'] ?? 0), 2);
        $damageFine = round((float) ($returnSummary['damage_fine_total'] ?? 0), 2);
        $missingFine = round((float) ($returnSummary['missing_fine_total'] ?? 0), 2);
        $feeTotal = round((float) ($returnSummary['fee_total'] ?? ($lateFee + $damageFine + $missingFine)), 2);

        $hasIncident = ! $isFeeUpdate && ($damagedCount > 0 || $missingCount > 0 || $feeTotal > 0);
        if ($isFeeUpdate) {
            $statusLabel = $feeAction === 'waived' ? 'Fine Waived' : 'Fine Settled';
        } elseif ($damagedCount > 0 && $missingCount > 0) {
            $statusLabel = 'Returned with Damage & Missing Items';
        } elseif ($missingCount > 0) {
            $statusLabel = 'Equipment Marked Missing';
        } elseif ($damagedCount > 0) {
            $statusLabel = 'Returned with Damage';
        } else {
            $statusLabel = 'Returned';
        }

        if ($isFeeUpdate) {
            $subject = 'Re: PaAyo Borrow '.$slipNo.' — '.$statusLabel;
        } else {
            $subject = $hasIncident
                ? 'Action Required — PaAyo Borrow '.$slipNo.' ('.$statusLabel.')'
                : 'Re: PaAyo Borrow '.$slipNo;
        }
        $cleanNote = trim((string) ($summaryNote ?? ''));

        if ($isFeeUpdate) {
            $nextStep = 'Your borrowing fine record has been updated. You can view your borrowing history anytime in PaAyo using your employee ID.';
        } else {
            $nextStep = $hasIncident
                ? 'Please coordinate with the Property Custodian / Accounting Office regarding the assessed fee'
                    .($missingCount > 0 ? ' and missing equipment' : ($damagedCount > 0 ? ' and damaged equipment' : ''))
                    .'. Settle any balance due at Accounting to receive an Official Receipt.'
                : 'Thank you for returning the equipment. You can view your borrowing history anytime in PaAyo using your employee ID.';
        }

        $actualReturnDisplay = $payload['actual_return'] ?? null;
        if (! $isFeeUpdate && (! $actualReturnDisplay || $actualReturnDisplay === '—')) {
            $actualReturnDisplay = now()->format('M j, Y g:i A');
        }

        try {
            Mail::send('emails.borrow-decision', [
                'name' => $payload['reporter']->reporter_full_name,
                'employeeId' => $payload['reporter']->reporter_employee_id,
                'slipNo' => $slipNo,
                'decision' => $isFeeUpdate ? 'fee_update' : 'returned',
                'statusLabel' => $statusLabel,
                'reason' => $cleanNote !== '' ? $cleanNote : null,
                'returnIncident' => $hasIncident ? [
                    'damaged_count' => $damagedCount,
                    'missing_count' => $missingCount,
                    'late_days' => $lateDays,
                    'late_fee' => $lateFee,
                    'damage_fine' => $damageFine,
                    'missing_fine' => $missingFine,
                    'fee_total' => $feeTotal,
                ] : null,
                'borrowFrom' => $payload['borrow_from'],
                'expectedReturn' => $payload['expected_return'],
                'returnedAt' => ($actualReturnDisplay && $actualReturnDisplay !== '—') ? $actualReturnDisplay : null,
                'items' => $payload['items'],
                'nextStep' => $nextStep,
                'appUrl' => $payload['app_url'],
            ], function ($message) use ($payload, $subject, $slipNo) {
                $message->to($payload['reporter']->reporter_email_address)->subject($subject);
                self::applyThreadHeaders($message, $slipNo, false);
            });

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /**
     * Email the borrower on the day a borrow is due (Due Today reminder).
     */
    public static function sendDueToday(string $slipNo): bool
    {
        return self::sendTieredReminder($slipNo, 'due_today');
    }

    /**
     * Email the borrower once a borrow becomes overdue (24h / past due).
     */
    public static function sendOverdue(string $slipNo): bool
    {
        return self::sendTieredReminder($slipNo, 'overdue_24h');
    }

    /**
     * Escalation email once a borrow is overdue by 7 or more days.
     */
    public static function sendOverdue7Days(string $slipNo): bool
    {
        return self::sendTieredReminder($slipNo, 'overdue_7d');
    }

    private static function sendTieredReminder(string $slipNo, string $tier): bool
    {
        $slipNo = trim($slipNo);
        if ($slipNo === '') {
            return false;
        }

        $payload = self::payloadForSlip($slipNo, false);
        if (! $payload || ! ReporterPins::canEmail($payload['reporter'])) {
            return false;
        }

        $meta = match ($tier) {
            'due_today' => [
                'subject' => 'Reminder (Due Today): PaAyo Borrow '.$slipNo,
                'headline' => 'Borrowed equipment is due today',
                'statusLabel' => 'Due Today',
                'dateLabel' => 'Due date',
                'intro' => 'is scheduled to be returned today. Please return it on time to avoid overdue penalties.',
                'nextStep' => 'Return the equipment to Property / Maintenance before the end of the day.',
                'tone' => 'amber',
            ],
            'overdue_7d' => [
                'subject' => 'URGENT (7 Days Overdue): PaAyo Borrow '.$slipNo,
                'headline' => 'Borrowed equipment is 7+ days overdue',
                'statusLabel' => 'Overdue (7+ Days)',
                'dateLabel' => 'Was due',
                'intro' => 'is now 7 or more days past its expected return date. This has been flagged for administrative follow-up.',
                'nextStep' => 'Return the equipment immediately to Property / Maintenance and settle any applicable late fees.',
                'tone' => 'red',
            ],
            default => [
                'subject' => 'Re: PaAyo Borrow '.$slipNo,
                'headline' => 'Borrowed equipment is overdue',
                'statusLabel' => 'Overdue',
                'dateLabel' => 'Was due',
                'intro' => 'has passed its expected return date and is now overdue.',
                'nextStep' => 'Return the equipment to Property / Maintenance as soon as possible. You can check your borrow details anytime in PaAyo using your employee ID.',
                'tone' => 'orange',
            ],
        };

        try {
            Mail::send('emails.borrow-overdue', [
                'name' => $payload['reporter']->reporter_full_name,
                'employeeId' => $payload['reporter']->reporter_employee_id,
                'slipNo' => $slipNo,
                'borrowFrom' => $payload['borrow_from'],
                'expectedReturn' => $payload['expected_return'],
                'items' => $payload['items'],
                'headline' => $meta['headline'],
                'statusLabel' => $meta['statusLabel'],
                'dateLabel' => $meta['dateLabel'],
                'introText' => $meta['intro'],
                'tone' => $meta['tone'],
                'nextStep' => $meta['nextStep'],
                'appUrl' => $payload['app_url'],
            ], function ($message) use ($payload, $meta, $slipNo) {
                $message->to($payload['reporter']->reporter_email_address)->subject($meta['subject']);
                self::applyThreadHeaders($message, $slipNo, false);
            });

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    private static function threadDomain(): string
    {
        $from = trim((string) config('mail.from.address', ''));
        if ($from !== '' && str_contains($from, '@')) {
            $fromHost = strtolower(trim(substr($from, strrpos($from, '@') + 1)));
            if ($fromHost !== '' && str_contains($fromHost, '.') && filter_var($fromHost, FILTER_VALIDATE_IP) === false) {
                return $fromHost;
            }
        }

        $appHost = strtolower(trim((string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: '')));
        if ($appHost !== '' && str_contains($appHost, '.') && filter_var($appHost, FILTER_VALIDATE_IP) === false) {
            return $appHost;
        }

        return 'paayo.local';
    }

    private static function threadMessageId(string $slipNo): string
    {
        $safe = preg_replace('/[^A-Za-z0-9._-]+/', '-', $slipNo) ?: 'borrow';

        return 'borrow-'.strtolower($safe).'@'.self::threadDomain();
    }

    private static function applyThreadHeaders(object $message, string $slipNo, bool $isInitial): void
    {
        try {
            $headers = $message->getHeaders();
            $rootId = self::threadMessageId($slipNo);
            if ($isInitial) {
                $headers->remove('Message-ID');
                $headers->addIdHeader('Message-ID', $rootId);
            } else {
                $headers->addIdHeader('In-Reply-To', $rootId);
                $headers->addIdHeader('References', $rootId);
            }
        } catch (Throwable $e) {
            // Best-effort email threading headers.
        }
    }

    /**
     * @return array{
     *     reporter: object,
     *     borrow_from: string,
     *     expected_return: string,
     *     items: list<array{name:string,qty:int}>,
     *     next_step: string,
     *     app_url: string
     * }|null
     */
    public static function payloadForSlip(string $slipNo, bool $onlineOnly = true): ?array
    {
        if (! Schema::hasTable('borrowing_records_table') || ! Schema::hasColumn('borrowing_records_table', 'borrowing_transaction_no')) {
            return null;
        }

        $lines = DB::table('borrowing_records_table')
            ->leftJoin('equipment_table', 'borrowing_records_table.borrowing_equipment_id', '=', 'equipment_table.equipment_id')
            ->leftJoin('rooms_table', function ($join) {
                $join->on('rooms_table.room_id', '=', DB::raw('COALESCE(borrowing_records_table.borrowing_from_room_id, equipment_table.equipment_room_id)'));
            })
            ->where('borrowing_records_table.borrowing_transaction_no', $slipNo)
            ->when(
                $onlineOnly && Schema::hasColumn('borrowing_records_table', 'borrowing_source'),
                fn ($q) => $q->where('borrowing_records_table.borrowing_source', 'online')
            )
            ->orderBy('borrowing_records_table.borrowing_record_id')
            ->get([
                'borrowing_records_table.*',
                'equipment_table.equipment_name',
                'equipment_table.equipment_asset_tag',
                'equipment_table.equipment_serial_number',
                'equipment_table.equipment_brand_name',
                'equipment_table.equipment_model',
                'rooms_table.room_name as source_room_name',
            ]);

        if ($lines->isEmpty()) {
            return null;
        }

        $first = $lines->first();
        $reporter = self::resolveReporter($first);
        if (! $reporter) {
            return null;
        }

        $status = (string) ($first->borrowing_status ?? '');
        $nextStep = match ($status) {
            'Ready for Pickup' => 'Your equipment is approved and ready for pickup. Visit Property / Maintenance and give your name, employee ID, or reference '.$slipNo.' to claim it.',
            'Borrowed' => 'Your equipment has been released. Please return it to Property / Maintenance by the expected return date.',
            'Pending' => 'Wait for the property custodian to review your request. You’ll be notified by email once it’s approved for pickup.',
            'Overdue' => 'Return the equipment to Property / Maintenance as soon as possible.',
            'Denied' => 'This request was not approved or was cancelled. Submit a new borrow request if you still need the equipment.',
            default => 'You can check your request status anytime in PaAyo using your employee ID.',
        };

        $latestActualReturn = $lines
            ->pluck('borrowing_actual_return_date')
            ->filter(fn ($v) => filled($v))
            ->sortDesc()
            ->first();

        return [
            'reporter' => $reporter,
            'borrow_from' => self::formatDateTime($first->borrowing_date ?? null),
            'expected_return' => self::formatDateTime($first->borrowing_expected_return_date ?? null),
            'actual_return' => $latestActualReturn ? self::formatDateTime($latestActualReturn) : null,
            'items' => $lines->map(function ($row) {
                $tag = trim((string) ($row->equipment_asset_tag ?? ''));
                $serial = trim((string) ($row->equipment_serial_number ?? ''));
                $brandModel = trim(implode(' ', array_filter([
                    trim((string) ($row->equipment_brand_name ?? '')),
                    trim((string) ($row->equipment_model ?? '')),
                ])));
                $room = trim((string) ($row->source_room_name ?? ''));
                $identity = implode(' · ', array_filter([
                    $tag !== '' ? $tag : null,
                    $serial !== '' ? 'SN '.$serial : null,
                    $brandModel !== '' ? $brandModel : null,
                    $room !== '' ? $room : null,
                ]));
                if ($identity === '' && ! empty($row->borrowing_equipment_id)) {
                    $identity = 'EQ-'.str_pad((string) ((int) $row->borrowing_equipment_id), 6, '0', STR_PAD_LEFT);
                }

                return [
                    'name' => (string) ($row->equipment_name ?: 'Equipment'),
                    'qty' => (int) ($row->borrowing_quantity ?? 1),
                    'identity' => $identity,
                ];
            })->values()->all(),
            'next_step' => $nextStep,
            'app_url' => rtrim((string) config('app.url'), '/'),
        ];
    }

    private static function resolveReporter(object $row): ?object
    {
        if (! Schema::hasTable('reporters_table')) {
            return null;
        }

        $custodianId = (int) ($row->borrowing_borrower_custodian_id ?? 0);
        $custodianEmail = '';
        if ($custodianId > 0 && Schema::hasTable('custodians_table')) {
            $custodian = DB::table('custodians_table')->where('custodian_id', $custodianId)->first();
            if ($custodian) {
                $custodianEmail = trim((string) ($custodian->custodian_email_address ?? ''));
                if (! empty($custodian->custodian_reporter_id)) {
                    $byLink = DB::table('reporters_table')
                        ->where('reporter_id', (int) $custodian->custodian_reporter_id)
                        ->first();
                    if ($byLink) {
                        if (! ReporterPins::canEmail($byLink) && $custodianEmail !== '' && filter_var($custodianEmail, FILTER_VALIDATE_EMAIL)) {
                            $byLink->reporter_email_address = $custodianEmail;
                        }

                        return $byLink;
                    }
                }
                $emp = trim((string) ($custodian->custodian_employee_id ?? ''));
                if ($emp !== '') {
                    $byEmp = ReporterPins::findReporter($emp);
                    if ($byEmp) {
                        if (! ReporterPins::canEmail($byEmp) && $custodianEmail !== '' && filter_var($custodianEmail, FILTER_VALIDATE_EMAIL)) {
                            $byEmp->reporter_email_address = $custodianEmail;
                        }

                        return $byEmp;
                    }
                }
            }
        }

        $name = trim((string) ($row->borrowing_borrower_name ?? ''));
        if ($name !== '') {
            return DB::table('reporters_table')
                ->whereRaw('LOWER(TRIM(reporter_full_name)) = ?', [mb_strtolower($name)])
                ->orderBy('reporter_id')
                ->first();
        }

        return null;
    }

    private static function formatDateTime(mixed $value): string
    {
        if (! $value) {
            return '—';
        }

        try {
            $dt = Carbon::parse($value);
            $raw = trim((string) $value);
            $hasTime = (bool) preg_match('/[T\s]\d{1,2}:\d{2}/', $raw)
                && ! preg_match('/[T\s]00:00(:00)?$/', $raw);

            return $hasTime ? $dt->format('M j, Y g:i A') : $dt->format('M j, Y');
        } catch (Throwable $e) {
            return (string) $value;
        }
    }
}
