<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PettyCashSettings
{
    public const TABLE = 'petty_cash_settings_table';
    public const LOGS_TABLE = 'petty_cash_setting_logs_table';
    public const DEFAULT_LIMIT = 1000.00;
    public const DEFAULT_FUND_NAME = 'Main Petty Cash Fund';

    private static ?object $cached = null;

    public static function clearCache(): void
    {
        self::$cached = null;
    }

    public static function current(): object
    {
        if (self::$cached !== null) {
            return self::$cached;
        }

        if (! Schema::hasTable(self::TABLE)) {
            return self::$cached = (object) [
                'petty_cash_limit' => self::DEFAULT_LIMIT,
                'petty_cash_fund_name' => self::DEFAULT_FUND_NAME,
                'petty_cash_custodian_name' => null,
                'updated_by' => null,
                'updated_at' => null,
            ];
        }

        $row = DB::table(self::TABLE)->orderBy('id')->first();
        if (! $row) {
            return self::$cached = (object) [
                'petty_cash_limit' => self::DEFAULT_LIMIT,
                'petty_cash_fund_name' => self::DEFAULT_FUND_NAME,
                'petty_cash_custodian_name' => null,
                'updated_by' => null,
                'updated_at' => null,
            ];
        }

        return self::$cached = $row;
    }

    public static function limit(): float
    {
        $val = (float) (self::current()->petty_cash_limit ?? self::DEFAULT_LIMIT);

        return $val > 0 ? round($val, 2) : self::DEFAULT_LIMIT;
    }

    public static function fundName(): string
    {
        $name = trim((string) (self::current()->petty_cash_fund_name ?? ''));

        return $name !== '' ? $name : self::DEFAULT_FUND_NAME;
    }

    public static function custodianName(): string
    {
        return trim((string) (self::current()->petty_cash_custodian_name ?? ''));
    }

    public static function isWithinLimit(float $amount): bool
    {
        return $amount > 0 && round($amount, 2) <= self::limit();
    }

    public static function save(float $limit, string $fundName, ?string $custodianName, ?int $userId): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        $payload = [
            'petty_cash_limit' => round($limit, 2),
            'petty_cash_fund_name' => trim($fundName) !== '' ? trim($fundName) : self::DEFAULT_FUND_NAME,
            'petty_cash_custodian_name' => filled($custodianName) ? trim((string) $custodianName) : null,
            'updated_by' => $userId,
            'updated_at' => now(),
        ];

        $existing = DB::table(self::TABLE)->orderBy('id')->first();
        if ($existing) {
            DB::table(self::TABLE)->where('id', $existing->id)->update($payload);
        } else {
            DB::table(self::TABLE)->insert($payload);
        }

        self::clearCache();
    }

    public static function recordChange(
        float $previousLimit,
        float $newLimit,
        string $reason,
        ?int $userId,
        string $userName
    ): void {
        if (! Schema::hasTable(self::LOGS_TABLE)) {
            return;
        }

        DB::table(self::LOGS_TABLE)->insert([
            'previous_limit' => round($previousLimit, 2),
            'new_limit' => round($newLimit, 2),
            'reason' => trim($reason),
            'changed_by_user_id' => $userId,
            'changed_by_name' => trim($userName) !== '' ? trim($userName) : 'Petty Cash Officer',
            'created_at' => now(),
        ]);
    }

    public static function recentLogs(int $limit = 30): Collection
    {
        if (! Schema::hasTable(self::LOGS_TABLE)) {
            return collect();
        }

        return DB::table(self::LOGS_TABLE)
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }
}
