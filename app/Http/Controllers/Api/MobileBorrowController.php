<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\BorrowingSubmissionService;
use App\Support\BorrowingDecisionMail;
use App\Support\EventNames;
use App\Support\EventTypes;
use App\Support\ReporterPins;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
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

            return response()->json([
                'success' => true,
                'borrower' => $borrower,
                'caution' => $borrowing->cautionForReporter($reporter),
                'equipment' => $borrowing->borrowableCatalog(),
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

        $result = $borrowing->resolveBorrowableByQr($qr);
        if (! ($result['success'] ?? false)) {
            return response()->json([
                'success' => false,
                'code' => $result['code'] ?? 'error',
                'message' => $result['message'] ?? 'Could not resolve this QR code.',
            ], (int) ($result['status'] ?? 422));
        }

        return response()->json([
            'success' => true,
            'type' => 'equipment',
            'equipment' => $result['equipment'],
        ]);
    }

    public function store(Request $request, BorrowingSubmissionService $borrowing): JsonResponse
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

        ReporterPins::revokeApiToken(ReporterPins::apiTokenFromRequest($request));

        $lineCount = (int) ($result['line_count'] ?? 0);
        $slip = $result['slip_no'] ?? null;
        if ($slip) {
            BorrowingDecisionMail::sendSubmitted((string) $slip);
        }

        $message = $lineCount > 1
            ? "Your request for {$lineCount} items was submitted."
            : 'Your request for 1 item was submitted.';

        return response()->json([
            'success' => true,
            'message' => $message,
            'slip_no' => $slip,
            'line_count' => $lineCount,
            'status' => $result['status'] ?? 'Pending',
            'borrower_name' => $result['borrower_name'] ?? $borrower['name'],
            'borrow_from' => $result['borrow_from'] ?? ($payload['borrowing_date'] ?? null),
            'expected_return' => $result['expected_return'] ?? ($payload['borrowing_expected_return_date'] ?? null),
            'next_step' => 'A confirmation was sent to your email. Wait for the property custodian to review your request — you’ll be notified by email once it’s approved for pickup.',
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
