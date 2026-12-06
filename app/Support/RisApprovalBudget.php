<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RisApprovalBudget
{
    public const DEFAULT_LIMIT = 10000.00;
    public const DEFAULT_EXCESS = 0.00;

    private static ?float $cachedLimit = null;
    private static ?float $cachedExcess = null;

    public static function limit(): float
    {
        if (self::$cachedLimit !== null) {
            return self::$cachedLimit;
        }

        if (! Schema::hasTable('ris_approval_budget_settings_table')) {
            return self::$cachedLimit = self::DEFAULT_LIMIT;
        }

        $val = DB::table('ris_approval_budget_settings_table')
            ->orderBy('ris_approval_budget_setting_id')
            ->value('direct_approve_limit');

        if ($val === null || ! is_numeric($val)) {
            return self::$cachedLimit = self::DEFAULT_LIMIT;
        }

        return self::$cachedLimit = round(max(0.0, (float) $val), 2);
    }

    public static function excessLimit(): float
    {
        if (self::$cachedExcess !== null) {
            return self::$cachedExcess;
        }

        if (
            ! Schema::hasTable('ris_approval_budget_settings_table')
            || ! Schema::hasColumn('ris_approval_budget_settings_table', 'direct_approve_excess_limit')
        ) {
            return self::$cachedExcess = self::DEFAULT_EXCESS;
        }

        $val = DB::table('ris_approval_budget_settings_table')
            ->orderBy('ris_approval_budget_setting_id')
            ->value('direct_approve_excess_limit');

        if ($val === null || ! is_numeric($val)) {
            return self::$cachedExcess = self::DEFAULT_EXCESS;
        }

        return self::$cachedExcess = round(max(0.0, (float) $val), 2);
    }

    public static function maxDirectLimit(?float $limit = null, ?float $excess = null): float
    {
        return round(($limit ?? self::limit()) + ($excess ?? self::excessLimit()), 2);
    }

    public static function saveLimit(float $limit, ?int $userId = null, ?float $excess = null): float
    {
        $clean = round(max(0.0, $limit), 2);
        self::$cachedLimit = $clean;

        $cleanExcess = $excess !== null ? round(max(0.0, $excess), 2) : null;
        if ($cleanExcess !== null) {
            self::$cachedExcess = $cleanExcess;
        }

        if (! Schema::hasTable('ris_approval_budget_settings_table')) {
            return $clean;
        }

        $payload = [
            'direct_approve_limit' => $clean,
            'updated_by' => $userId ?: null,
            'updated_at' => now(),
        ];

        if ($cleanExcess !== null && Schema::hasColumn('ris_approval_budget_settings_table', 'direct_approve_excess_limit')) {
            $payload['direct_approve_excess_limit'] = $cleanExcess;
        }

        $id = DB::table('ris_approval_budget_settings_table')
            ->orderBy('ris_approval_budget_setting_id')
            ->value('ris_approval_budget_setting_id');

        if ($id) {
            DB::table('ris_approval_budget_settings_table')
                ->where('ris_approval_budget_setting_id', $id)
                ->update($payload);
        } else {
            DB::table('ris_approval_budget_settings_table')->insert($payload);
        }

        return $clean;
    }

    public static function recordChange(
        float $previousLimit,
        float $newLimit,
        float $previousExcess,
        float $newExcess,
        ?int $userId = null,
        ?string $userName = null,
        ?string $reason = null
    ): int {
        if (! Schema::hasTable('approval_threshold_logs_table')) {
            return 0;
        }

        $cleanReason = trim((string) ($reason ?? ''));

        return (int) DB::table('approval_threshold_logs_table')->insertGetId([
            'previous_limit' => round(max(0.0, $previousLimit), 2),
            'new_limit' => round(max(0.0, $newLimit), 2),
            'previous_excess' => round(max(0.0, $previousExcess), 2),
            'new_excess' => round(max(0.0, $newExcess), 2),
            'reason' => $cleanReason !== '' ? $cleanReason : null,
            'changed_by_user_id' => $userId ?: null,
            'changed_by_name' => trim((string) ($userName ?? '')) ?: null,
            'created_at' => now(),
        ]);
    }

    /**
     * @return \Illuminate\Support\Collection<int, object>
     */
    public static function recentLogs(int $limit = 30): \Illuminate\Support\Collection
    {
        if (! Schema::hasTable('approval_threshold_logs_table')) {
            return collect();
        }

        return DB::table('approval_threshold_logs_table')
            ->orderByDesc('threshold_log_id')
            ->limit(max(1, $limit))
            ->get();
    }

    public static function risTotal(object|int $risOrId): float
    {
        if (is_object($risOrId)) {
            if (isset($risOrId->ris_calculated_total) && is_numeric($risOrId->ris_calculated_total) && (float) $risOrId->ris_calculated_total > 0) {
                return round((float) $risOrId->ris_calculated_total, 2);
            }
            $risId = (int) ($risOrId->ris_id ?? 0);
        } else {
            $risId = (int) $risOrId;
        }

        if ($risId <= 0 || ! Schema::hasTable('requisition_issue_slip_items_table')) {
            return 0.0;
        }

        $sum = DB::table('requisition_issue_slip_items_table')
            ->where('ris_id', $risId)
            ->selectRaw('SUM(CASE WHEN COALESCE(ris_total_amount, 0) > 0 THEN ris_total_amount ELSE COALESCE(ris_quantity_requested, 0) * COALESCE(ris_unit_cost, 0) END) as total_amt')
            ->value('total_amt');

        return round((float) ($sum ?? 0), 2);
    }

    /**
     * Strictly above (limit + excess) => must forward to President (Direct Approve disabled).
     * Between limit and (limit + excess) => flexible zone (Direct Approve OR Forward to President).
     * At or below limit => Direct Approve only (Forward to President hidden & blocked).
     */
    public static function requiresPresident(float $total, ?float $limit = null, ?float $excess = null): bool
    {
        $ceiling = self::maxDirectLimit($limit, $excess);

        return $total > ($ceiling + 0.0001);
    }

    public static function isWithinExcess(float $total, ?float $limit = null, ?float $excess = null): bool
    {
        $base = $limit ?? self::limit();
        $exc = $excess ?? self::excessLimit();
        if ($exc <= 0.0) {
            return false;
        }

        return $total > ($base + 0.0001) && $total <= ($base + $exc + 0.0001);
    }

    public static function formatPeso(float $amount): string
    {
        return '₱'.number_format($amount, 2);
    }
}
