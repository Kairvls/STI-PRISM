<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\BorrowingSubmissionService;
use App\Support\BorrowerBlocklist;
use App\Support\BorrowingDecisionMail;
use App\Support\BorrowingFees;
use App\Support\EventNames;
use App\Support\EventTypes;
use App\Support\MobileSubmissions;
use App\Support\ReporterPins;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Mobile reporter borrowing — same flows as web landing teacher-borrow
 * (PIN via X-Reporter-Token → bootstrap / submit / status).
 */
class MobileBorrowController extends Controller
{
    public function bootstrap(Request $request, BorrowingSubmissionService $borrowing): JsonResponse
    {
        $reporter = ReporterPins::apiReporter($request);
        if (! $reporter) {
            return response()->json([
                'success' => false,
                'pin_required' => true,
                'message' => 'Your verification expired. Enter your employee ID and PIN again.',
            ], 401);
        }

        try {
            $borrower = $borrowing->borrowerFromReporter($reporter);
            $caution = $borrowing->cautionForReporter($reporter);
            $blockStatus = BorrowerBlocklist::statusForReporter($reporter);
            $overdueRestricted = empty($blockStatus['has_active_pass'])
                && ((int) ($caution['overdue'] ?? 0)) > 0;

            $heldIds = $borrowing->activeHeldEquipmentIdsForBorrower(
                (int) ($borrower['custodian_id'] ?? 0),
                (string) ($borrower['name'] ?? '')
            );

            return response()->json([
                'success' => true,
                'borrower' => $borrower,
                'caution' => $caution,
                'block_status' => $blockStatus,
                'overdue_restricted' => $overdueRestricted,
                'fee_rates' => BorrowingFees::rates(),
                'equipment' => $borrowing->borrowableCatalog(true, $heldIds),
                'upcoming_reservations' => $borrowing->upcomingReservations(50),
                'event_names' => EventNames::options()
                    ->map(fn ($row) => (string) $row->event_name_label)
                    ->values()
                    ->all(),
                'event_types' => EventTypes::options()
                    ->map(fn ($row) => (string) $row->event_type_name)
                    ->values()
                    ->all(),
            ]);
        } catch (Throwable $e) {
            Log::error('Mobile borrow bootstrap failed', [
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Could not load borrowable equipment. Please try again.',
            ], 500);
        }
    }

    public function equipmentByQr(
        Request $request,
        string $qr,
        BorrowingSubmissionService $borrowing
    ): JsonResponse {
        $reporter = ReporterPins::apiReporter($request);
        if (! $reporter) {
            return response()->json([
                'success' => false,
                'pin_required' => true,
                'message' => 'Your verification expired. Enter your employee ID and PIN again.',
            ], 401);
        }

        $borrower = $borrowing->borrowerFromReporter($reporter);
        $heldIds = $borrowing->activeHeldEquipmentIdsForBorrower(
            (int) ($borrower['custodian_id'] ?? 0),
            (string) ($borrower['name'] ?? '')
        );

        $result = $borrowing->resolveBorrowableByQr($qr, true, $heldIds);
        if (! ($result['success'] ?? false)) {
            return response()->json([
                'success' => false,
                'code' => $result['code'] ?? 'error',
                'message' => $result['message'] ?? 'Could not resolve this QR code.',
            ], (int) ($result['status'] ?? 422));
        }

        $eq = $result['equipment'];
        $targetName = mb_strtolower(trim((string) ($eq['name'] ?? '')));
        $targetRoomId = (int) ($eq['roomId'] ?? 0);
        $siblings = array_values(array_filter(
            $borrowing->borrowableCatalog(true, $heldIds),
            static fn (array $item) => (int) ($item['roomId'] ?? 0) === $targetRoomId
                && mb_strtolower(trim((string) ($item['name'] ?? ''))) === $targetName
                && (int) ($item['available'] ?? 0) > 0
        ));

        return response()->json([
            'success' => true,
            'type' => 'equipment',
            'equipment' => $eq,
            'siblings' => $siblings,
        ]);
    }

    public function store(Request $request, BorrowingSubmissionService $borrowing): JsonResponse
    {
        $reporter = ReporterPins::apiReporter($request);
        $key = $reporter
            ? MobileSubmissions::key('borrow', $reporter->reporter_employee_id ?? null, $request->input('submission_id'))
            : null;

        return MobileSubmissions::once($key, fn () => $this->storeBorrow($request, $borrowing));
    }

    private function storeBorrow(Request $request, BorrowingSubmissionService $borrowing): JsonResponse
    {
        $reporter = ReporterPins::apiReporter($request);
        if (! $reporter) {
            return response()->json([
                'success' => false,
                'pin_required' => true,
                'message' => 'Your verification expired. Enter your employee ID and PIN again.',
            ], 401);
        }

        $borrower = $borrowing->borrowerFromReporter($reporter);
        if (blank($borrower['name'] ?? null)) {
            return response()->json([
                'success' => false,
                'message' => 'Your reporter profile is missing a name. Ask the administrator to update it.',
            ], 422);
        }

        $blockStatus = BorrowerBlocklist::statusForReporter($reporter);
        if (! empty($blockStatus['blocked']) && empty($blockStatus['has_active_pass'])) {
            return response()->json([
                'success' => false,
                'blocked' => true,
                'block_status' => $blockStatus,
                'message' => 'Your borrowing access is currently restricted. Submit an urgent borrow request for System Administrator approval.',
            ], 403);
        }

        $caution = $borrowing->cautionForReporter($reporter);
        if (empty($blockStatus['has_active_pass']) && ((int) ($caution['overdue'] ?? 0)) > 0) {
            return response()->json([
                'success' => false,
                'overdue_restricted' => true,
                'caution' => $caution,
                'message' => 'Borrowing is restricted while you have overdue equipment. Return overdue items first to restore borrowing access.',
            ], 403);
        }

        $payload = $request->only([
            'borrowing_date',
            'borrowing_expected_return_date',
            'borrowing_purpose',
            'borrowing_event_name',
            'borrowing_event_type',
            'borrowing_event_location',
            'items',
        ]);

        $payload['borrowing_borrower_name'] = $borrower['name'];
        $payload['borrowing_borrower_department'] = $borrower['department'];
        $payload['borrowing_borrower_custodian_id'] = $borrower['custodian_id'];

        try {
            $result = $borrowing->create($payload, (string) $request->ip(), null, 'online');
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first() ?: 'Please check the borrow form and try again.';

            return response()->json([
                'success' => false,
                'message' => $message,
                'errors' => $e->errors(),
            ], 422);
        } catch (RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $lineCount = (int) ($result['line_count'] ?? 0);
        $slip = $result['slip_no'] ?? null;
        if (
            $slip
            && ! empty($blockStatus['blocked'])
            && ! empty($blockStatus['has_active_pass'])
            && Schema::hasColumn('borrowing_records_table', 'borrowing_is_watched')
        ) {
            DB::table('borrowing_records_table')
                ->where('borrowing_transaction_no', (string) $slip)
                ->update([
                    'borrowing_is_watched' => true,
                    'borrowing_override_request_id' => $blockStatus['pass_override_id'] ?? null,
                ]);
        }
        if ($slip) {
            BorrowingDecisionMail::sendSubmitted((string) $slip);
        }

        $message = $lineCount > 1
            ? "Your request for {$lineCount} items was submitted."
            : 'Your request for 1 item was submitted.';

        $queueMeta = $slip
            ? ($borrowing->queuePositionsForPendingSlips([(string) $slip])[(string) $slip] ?? null)
            : null;

        return response()->json([
            'success' => true,
            'message' => $message,
            'slip_no' => $slip,
            'line_count' => $lineCount,
            'status' => $result['status'] ?? 'Pending',
            'borrower_name' => $result['borrower_name'] ?? $borrower['name'],
            'borrow_from' => $result['borrow_from'] ?? ($payload['borrowing_date'] ?? null),
            'expected_return' => $result['expected_return'] ?? ($payload['borrowing_expected_return_date'] ?? null),
            'queue_position' => $queueMeta ? (int) $queueMeta['position'] : null,
            'queue_total' => $queueMeta ? (int) $queueMeta['total_queued'] : null,
            'waiting_for_return' => $queueMeta ? (bool) $queueMeta['waiting_for_return'] : false,
            'expected_return_label' => $queueMeta['expected_return_label'] ?? null,
            'next_step' => 'A confirmation was sent to your email. Wait for the property custodian to review your request — you’ll be notified by email once it’s approved for pickup.',
        ]);
    }

    public function storeUrgentRequest(Request $request): JsonResponse
    {
        $reporter = ReporterPins::apiReporter($request);
        if (! $reporter) {
            return response()->json([
                'success' => false,
                'pin_required' => true,
                'message' => 'Your verification expired. Enter your employee ID and PIN again.',
            ], 401);
        }

        $validated = $request->validate([
            'urgent_purpose' => ['required', 'string', 'min:10', 'max:800'],
        ], [
            'urgent_purpose.required' => 'Please explain why you urgently need to borrow equipment.',
            'urgent_purpose.min' => 'Please provide a brief explanation (at least 10 characters).',
        ]);

        try {
            $override = BorrowerBlocklist::submitUrgentRequest(
                $reporter,
                $validated['urgent_purpose']
            );
        } catch (RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Your urgent borrow request was sent to the System Administrator. You will receive an email once reviewed.',
            'block_status' => BorrowerBlocklist::statusForReporter($reporter),
            'pending_request' => [
                'override_id' => (int) $override->override_id,
                'urgent_purpose' => (string) $override->urgent_purpose,
                'created_at' => now()->format('M j, Y g:i A'),
            ],
        ]);
    }

    public function update(
        Request $request,
        string $slipNo,
        BorrowingSubmissionService $borrowing
    ): JsonResponse {
        $reporter = ReporterPins::apiReporter($request);
        if (! $reporter) {
            return response()->json([
                'success' => false,
                'pin_required' => true,
                'message' => 'Your verification expired. Enter your employee ID and PIN again.',
            ], 401);
        }

        $payload = $request->only([
            'borrowing_date',
            'borrowing_expected_return_date',
            'borrowing_purpose',
            'borrowing_event_location',
            'items',
        ]);

        try {
            $result = $borrowing->updatePendingOnlineSlip(
                $slipNo,
                $reporter,
                $payload,
                (string) $request->ip()
            );
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first() ?: 'Please check the borrow form and try again.';

            return response()->json([
                'success' => false,
                'message' => $message,
                'errors' => $e->errors(),
            ], 422);
        } catch (RuntimeException $e) {
            $code = (int) $e->getCode();
            $status = in_array($code, [403, 404, 409, 422], true) ? $code : 422;

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], $status);
        }

        return response()->json([
            'success' => true,
            'message' => "Borrow request {$result['slip_no']} updated.",
            'slip_no' => $result['slip_no'],
            'line_count' => $result['line_count'],
            'status' => $result['status'],
            'borrow_from' => $result['borrow_from'],
            'expected_return' => $result['expected_return'],
        ]);
    }

    public function cancel(
        Request $request,
        string $slipNo,
        BorrowingSubmissionService $borrowing
    ): JsonResponse {
        $reporter = ReporterPins::apiReporter($request);
        if (! $reporter) {
            return response()->json([
                'success' => false,
                'pin_required' => true,
                'message' => 'Your verification expired. Enter your employee ID and PIN again.',
            ], 401);
        }

        try {
            $result = $borrowing->cancelPendingOnlineSlip(
                $slipNo,
                $reporter,
                (string) $request->ip()
            );
        } catch (RuntimeException $e) {
            $code = (int) $e->getCode();
            $status = in_array($code, [403, 404, 409, 422], true) ? $code : 422;

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], $status);
        }

        return response()->json([
            'success' => true,
            'message' => "Borrow request {$result['slip_no']} cancelled.",
            'slip_no' => $result['slip_no'],
            'status' => $result['status'],
            'cancelled_count' => $result['cancelled_count'],
        ]);
    }

    public function status(Request $request, BorrowingSubmissionService $borrowing): JsonResponse
    {
        $reporter = ReporterPins::apiReporter($request);
        if (! $reporter) {
            return response()->json([
                'success' => false,
                'pin_required' => true,
                'message' => 'Your verification expired. Enter your employee ID and PIN again.',
            ], 401);
        }

        return response()->json([
            'success' => true,
            'borrower' => $borrowing->borrowerFromReporter($reporter),
            'slips' => $borrowing->onlineSlipsForReporter($reporter),
        ]);
    }
}
