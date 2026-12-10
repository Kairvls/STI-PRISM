<?php

namespace App\Support;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Idempotent mobile submits: the app sends a `submission_id` per attempt, so
 * a retry after a lost reply replays the first result instead of creating a
 * second report / borrow slip.
 */
class MobileSubmissions
{
    private const TTL_MINUTES = 15;

    private const LOCK_SECONDS = 120;

    public static function key(string $scope, ?string $employeeId, mixed $submissionId): ?string
    {
        $id = trim((string) $submissionId);
        $employee = strtoupper(trim((string) $employeeId));

        if ($id === '' || $employee === '' || ! preg_match('/^[A-Za-z0-9-]{8,64}$/', $id)) {
            return null;
        }

        return 'mobile-submit:'.$scope.':'.sha1($employee).':'.$id;
    }

    /**
     * Runs $handler once per key. Successful JSON replies are cached and
     * replayed; failures are not, so a corrected retry can go through.
     *
     * @param  Closure(): \Symfony\Component\HttpFoundation\Response  $handler
     */
    public static function once(?string $key, Closure $handler): \Symfony\Component\HttpFoundation\Response
    {
        if ($key === null) {
            return $handler();
        }

        $cached = Cache::get($key);
        if (is_array($cached)) {
            return response()->json($cached + ['replayed' => true]);
        }

        try {
            $lock = Cache::lock($key.':lock', self::LOCK_SECONDS);
            if (! $lock->get()) {
                return response()->json([
                    'success' => false,
                    'code' => 'submission_in_progress',
                    'message' => 'This submission is still being processed. Please wait a moment, then try again.',
                ], 409);
            }
        } catch (Throwable) {
            $lock = null;
        }

        try {
            $response = $handler();

            if ($response instanceof JsonResponse && $response->getStatusCode() === 200) {
                $data = $response->getData(true);
                if (is_array($data) && ($data['success'] ?? false) === true) {
                    Cache::put($key, $data, now()->addMinutes(self::TTL_MINUTES));
                }
            }

            return $response;
        } finally {
            $lock?->release();
        }
    }
}
