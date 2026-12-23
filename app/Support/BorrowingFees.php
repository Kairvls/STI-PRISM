<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as EmptyPaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BorrowingFees
{
    /**
     * @return array{late_fee_per_day: float, damage_fee: float, missing_fee: float}
     */
    public static function rates(): array
    {
        if (! Schema::hasTable('borrowing_fee_settings_table')) {
            return ['late_fee_per_day' => 0.0, 'damage_fee' => 0.0, 'missing_fee' => 0.0];
        }

        $row = DB::table('borrowing_fee_settings_table')->orderBy('borrowing_fee_setting_id')->first();

        return [
            'late_fee_per_day' => round((float) ($row->late_fee_per_day ?? 0), 2),
            'damage_fee' => round((float) ($row->damage_fee ?? 0), 2),
            'missing_fee' => round((float) ($row->missing_fee ?? 0), 2),
        ];
    }

    public static function lastUpdatedAt(): ?string
    {
        if (! Schema::hasTable('borrowing_fee_settings_table')) {
            return null;
        }

        $updatedAt = DB::table('borrowing_fee_settings_table')
            ->orderBy('borrowing_fee_setting_id')
            ->value('updated_at');

        return $updatedAt ? (string) $updatedAt : null;
    }

    /**
     * Save borrowing fee rates and append an audit history entry when any rate changes.
     *
     * @return bool True when at least one rate changed and was saved; false if unchanged.
     */
    public static function saveRates(
        float $lateFeePerDay,
        float $damageFee,
        float $missingFee = 0.0,
        ?object $actor = null,
        ?string $reason = null,
        ?string $portal = null
    ): bool {
        if (! Schema::hasTable('borrowing_fee_settings_table')) {
            return false;
        }

        $newLate = round(max(0, $lateFeePerDay), 2);
        $newDamage = round(max(0, $damageFee), 2);
        $newMissing = round(max(0, $missingFee), 2);

        $cleanReason = $reason !== null ? trim($reason) : null;
        if ($cleanReason === '') {
            $cleanReason = null;
        }

        return (bool) DB::transaction(function () use ($newLate, $newDamage, $newMissing, $actor, $cleanReason, $portal) {
            $previous = self::rates();
            $hasMissingCol = Schema::hasColumn('borrowing_fee_settings_table', 'missing_fee');

            $unchanged = $previous['late_fee_per_day'] === $newLate
                && $previous['damage_fee'] === $newDamage
                && (! $hasMissingCol || $previous['missing_fee'] === $newMissing);

            if ($unchanged) {
                return false;
            }

            $now = now();
            $payload = [
                'late_fee_per_day' => $newLate,
                'damage_fee' => $newDamage,
                'updated_at' => $now,
            ];

            if ($hasMissingCol) {
                $payload['missing_fee'] = $newMissing;
            }

            $id = DB::table('borrowing_fee_settings_table')
                ->orderBy('borrowing_fee_setting_id')
                ->value('borrowing_fee_setting_id');

            if ($id) {
                DB::table('borrowing_fee_settings_table')
                    ->where('borrowing_fee_setting_id', $id)
                    ->update($payload);
            } else {
                DB::table('borrowing_fee_settings_table')->insert($payload);
            }

            if (Schema::hasTable('borrowing_fee_history_table')) {
                $actorId = isset($actor->user_id) ? (int) $actor->user_id : null;
                $actorName = trim((string) ($actor->user_full_name ?? $actor->name ?? ''));
                $portalKey = $portal ?: AdminPortal::prefix();
                $roleLabel = $portalKey === AdminPortal::SCHOOL_ADMIN
                    ? 'School Administrator'
                    : 'System Administrator';

                DB::table('borrowing_fee_history_table')->insert([
                    'previous_late_fee_per_day' => $previous['late_fee_per_day'],
                    'new_late_fee_per_day' => $newLate,
                    'previous_damage_fee' => $previous['damage_fee'],
                    'new_damage_fee' => $newDamage,
                    'previous_missing_fee' => $previous['missing_fee'],
                    'new_missing_fee' => $hasMissingCol ? $newMissing : $previous['missing_fee'],
                    'change_reason' => $cleanReason,
                    'changed_by_user_id' => $actorId > 0 ? $actorId : null,
                    'changed_by_name' => $actorName !== '' ? $actorName : 'System',
                    'changed_by_role' => $roleLabel,
                    'portal_source' => $portalKey,
                    'created_at' => $now,
                ]);
            }

            return true;
        });
    }

    public static function history(int $perPage = 15): LengthAwarePaginator
    {
        if (! Schema::hasTable('borrowing_fee_history_table')) {
            return new EmptyPaginator([], 0, $perPage, 1);
        }

        return DB::table('borrowing_fee_history_table')
            ->orderByDesc('borrowing_fee_history_id')
            ->paginate($perPage);
    }

    public static function daysLate(mixed $expectedReturn): int
    {
        if (! $expectedReturn) {
            return 0;
        }

        try {
            $due = Carbon::parse($expectedReturn)->startOfDay();
        } catch (\Throwable $e) {
            return 0;
        }

        $today = now()->startOfDay();
        if ($today->lte($due)) {
            return 0;
        }

        return (int) round($due->diffInDays($today));
    }

    /**
     * @return array{days:int,late_fee_per_day:float,late_fee:float,damage_fee_rate:float,damage_fee:float,total:float,overdue:bool}
     */
    public static function assess(mixed $expectedReturn, bool $chargeDamage): array
    {
        $rates = self::rates();
        $days = self::daysLate($expectedReturn);
        $lateFee = round($days * $rates['late_fee_per_day'], 2);
        $damageFee = $chargeDamage ? $rates['damage_fee'] : 0.0;

        return [
            'days' => $days,
            'late_fee_per_day' => $rates['late_fee_per_day'],
            'late_fee' => $lateFee,
            'damage_fee_rate' => $rates['damage_fee'],
            'damage_fee' => $damageFee,
            'total' => round($lateFee + $damageFee, 2),
            'overdue' => $days > 0,
        ];
    }

    public static function money(float $amount): string
    {
        return '₱'.number_format($amount, 2);
    }
}
